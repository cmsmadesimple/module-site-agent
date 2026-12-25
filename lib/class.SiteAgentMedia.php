<?php
if (!defined('CMS_VERSION')) exit;

/** Public media only. Paths are relative to the selected area under uploads. */
final class SiteAgentMedia
{
    private const MAX_BYTES = 2097152;
    private const CHUNK = 46080;
    private const DIRECTORY = '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D';
    private const FILE = '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,80}\.[a-z0-9]{2,5}$/iD';
    private const TYPES = ['png'=>IMAGETYPE_PNG,'jpg'=>IMAGETYPE_JPEG,'jpeg'=>IMAGETYPE_JPEG,'webp'=>IMAGETYPE_WEBP,'gif'=>IMAGETYPE_GIF,'avif'=>IMAGETYPE_AVIF];

    private static function limit()
    {
        return SiteAgentMediaSettings::limit();
    }

    private static function tool($name,$description,$properties,$required)
    {
        return ['name'=>'media_'.$name,'description'=>$description,
            'inputSchema'=>['type'=>'object','properties'=>$properties,'required'=>$required,'additionalProperties'=>false]];
    }

    public static function tools()
    {
        $settings=SiteAgentMediaSettings::get();
        $areas=[];
        foreach (SiteAgentMediaSettings::AREAS as $key=>$formats) {
            $allowed=SiteAgentMediaSettings::allowed($key);
            if ($allowed) $areas[$key]=$key.' ('.implode(', ',$allowed).')';
        }
        if (!$areas) return [];
        $area=['area'=>['type'=>'string','enum'=>array_keys($areas),'description'=>'Public uploads folder. Defaults to images. '.implode('; ',$areas)]];
        $path=['type'=>'string','maxLength'=>320,'description'=>'Relative to the selected area, e.g. blog/photo.webp'];
        $file=$area+['path'=>$path];
        $directory=$area+['directory'=>['type'=>'string','maxLength'=>320,'description'=>'Folder relative to the selected area']];
        $offset=['offset'=>['type'=>'integer','minimum'=>0]];
        $expected=['expected'=>['type'=>'string','description'=>'SHA-256 from media_info','pattern'=>'^[a-f0-9]{64}$']];
        $change=$file+$expected+['confirm'=>['type'=>'boolean','description'=>'Set true only after confirming the change']];
        $limit=self::limit();
        $tools=[
            self::tool('upload_image','Upload a JPEG or PNG of up to 45 KiB to the CMS images directory.',[
                'filename'=>['type'=>'string','description'=>'Simple filename ending in .jpg, .jpeg or .png'],
                'data_base64'=>['type'=>'string','maxLength'=>61440]],['filename','data_base64']),
            self::tool('upload',"Publish a public file up to $limit bytes. Re-encodes images and never overwrites.",$file+[
                'data_base64'=>['type'=>'string','maxLength'=>4*(int)ceil($limit/3),'description'=>'Entire file or a chunk of up to 45 KiB. For chunks also supply offset, total_bytes and source_sha256.'],
                'offset'=>['type'=>'integer','minimum'=>0,'description'=>'Byte offset. Zero starts a new upload for this account.'],
                'total_bytes'=>['type'=>'integer','minimum'=>1,'maximum'=>$limit],
                'source_sha256'=>['type'=>'string','description'=>'SHA-256 of the entire original file'],
                'max_edge'=>['type'=>'integer','minimum'=>1,'maximum'=>4096,'description'=>'Images only. Optional longest edge in pixels, preserving aspect ratio']
            ],['path','data_base64']),
            self::tool('list','List up to 100 public file paths and folders. Omit directory for the root.',$directory+$offset,[]),
            self::tool('info','Read URL, MIME type, size, SHA-256 and image dimensions if applicable.',$file,['path']),
            self::tool('download','Read up to 45 KiB as base64 from byte offset. Use next_offset and expected for subsequent chunks.',$file+$offset+$expected,['path']),
            self::tool('mkdir','Create one folder inside the selected area. Parent must exist.',$directory,['directory']),
            self::tool('move','Move a public file without overwriting. Does not update references.',$change+['destination'=>$path],['path','destination','expected','confirm']),
            self::tool('delete','Permanently delete one public file. Check references first.',$change,['path','expected','confirm'])
        ];
        return array_values(array_filter($tools,static function ($tool) use ($settings) {
            if ($tool['name']==='media_upload_image') return (bool)array_intersect(['png','jpg','jpeg'],SiteAgentMediaSettings::allowed('images'));
            if ($tool['name']==='media_move') return $settings['move'];
            if ($tool['name']==='media_delete') return $settings['delete'];
            return true;
        }));
    }

    public static function call($uid,$name,$args,&$media=null)
    {
        if (!check_permission($uid,'Use FileManager Advanced') || !SiteAgentSelection::allows($uid,'tool/'.$name))
            throw new DomainException('Media tool unavailable');
        $schema=array_column(self::tools(),'inputSchema','name')[$name] ?? null;
        if (!$schema || !is_array($args) || array_diff($schema['required'],array_keys($args)) ||
            array_diff(array_keys($args),array_keys($schema['properties']))) throw new DomainException('Invalid media arguments');
        foreach ($args as $key=>$value) {
            $rule=$schema['properties'][$key];
            if (($rule['type']==='string' && (!is_string($value) || strlen($value)>($rule['maxLength'] ?? 64))) ||
                ($rule['type']==='integer' && (!is_int($value) || $value>($rule['maximum'] ?? PHP_INT_MAX) || $value<$rule['minimum'])) ||
                ($rule['type']==='boolean' && $value!==true)) throw new DomainException('Invalid '.$key);
        }

        $area=$args['area'] ?? 'images';
        if (!SiteAgentMediaSettings::allowed($area)) throw new DomainException('Media area disabled');
        $settings=SiteAgentMediaSettings::get();
        $offset=$args['offset'] ?? 0;
        if ($name==='media_list') return ['value'=>self::listing($area,$args['directory'] ?? '',$offset)];
        if ($name==='media_mkdir') {
            $path=$args['directory'];
            $dir=self::resolve($area,$path,true,true);
            if (!@mkdir($dir,0755)) throw new DomainException('Folder unavailable or already exists');
            $result=['area'=>$area,'directory'=>$path];
        } else {
            $path=$args['path'] ?? $args['filename'];
            $writing=$name==='media_upload' || $name==='media_upload_image';
            $file=self::resolve($area,$path,false,$writing);
            if ($writing) {
                $legacy=$name==='media_upload_image';
                if ($legacy && (strpos($path,'/')!==false || !in_array(self::type($path),[IMAGETYPE_PNG,IMAGETYPE_JPEG],true)))
                    throw new DomainException('Use a simple PNG or JPEG filename');
                if (file_exists($file) || is_link($file)) throw new SiteAgentToolError('FILE_EXISTS','Filename already exists');
                $encoded=$args['data_base64'];
                $bytes=base64_decode($encoded,true);
                $limit=$legacy ? min(self::CHUNK,self::limit()) : self::limit();
                if ($bytes===false || $bytes==='' || strlen($bytes)>$limit || (!$legacy && base64_encode($bytes)!==$encoded))
                    throw new DomainException('Invalid or oversized base64 file');
                if (isset($args['offset']) || isset($args['total_bytes']) || isset($args['source_sha256'])) {
                    $next=$offset+strlen($bytes);
                    $bytes=self::appendChunk($uid,$args,$bytes);
                    if ($bytes===null) return ['value'=>['next_offset'=>$next]];
                }
                $edge=$args['max_edge'] ?? null;
                if ($area!=='images' && $edge!==null) throw new DomainException('Only images can be resized');
                if ($area==='images' && $settings['edge']) $edge=min($edge ?? PHP_INT_MAX,$settings['edge']);
                $media=self::upload($area,$path,$file,$bytes,$edge,$legacy);
                $result=$legacy ? ['url'=>$media['url']] : $media;
            } else {
                $data=self::read($file);
                $result=self::metadata($area,$path,$data);
                if (($offset && !isset($args['expected'])) ||
                    (isset($args['expected']) && !hash_equals($result['sha256'],$args['expected'])))
                    throw new SiteAgentToolError('CHECKSUM_CONFLICT','Missing or stale checksum. Read media_info again.');
                if ($name==='media_info') return ['value'=>$result];
                if ($name==='media_download') {
                    if ($offset>=strlen($data)) throw new DomainException('Invalid offset');
                    $chunk=substr($data,$offset,self::CHUNK);
                    $next=$offset+strlen($chunk);
                    return ['value'=>$result+['data_base64'=>base64_encode($chunk),'next_offset'=>$next<strlen($data) ? $next : null]];
                }
                if ($name==='media_move') {
                    $destination=$args['destination'];
                    $target=self::resolve($area,$destination);
                    if (self::type($path)!==self::type($destination) || !@link($file,$target))
                        throw new DomainException('Incompatible or unavailable destination');
                    if (!@unlink($file)) {
                        @unlink($target);
                        throw new DomainException('Could not move file');
                    }
                    $media=['path'=>$result['path']];
                    $result['path']=$destination;
                    $result['url']=self::url($area,$destination);
                    $path.=' to '.$destination;
                } elseif ($name==='media_delete') {
                    if (!@unlink($file)) throw new DomainException('Could not delete file');
                    $result=['area'=>$area,'deleted'=>$path];
                } else throw new DomainException('Unknown media tool');
            }
        }
        audit(0,'SiteAgent',$name.' '.$area.'/'.$path.' by CMSMS user '.(int)$uid);
        return ['value'=>$result];
    }

    private static function validFile($area,$name)
    {
        return preg_match(self::FILE,$name) && in_array(self::extension($name),SiteAgentMediaSettings::allowed($area),true);
    }

    private static function resolve($area,$path,$folder=false,$create=false)
    {
        $parts=explode('/',$path);
        $leaf=array_pop($parts);
        if (!($folder ? preg_match(self::DIRECTORY,$leaf) : self::validFile($area,$leaf)))
            throw new DomainException('Invalid or disabled file type or name for this area');
        return self::directory($area,$parts,$create).'/'.$leaf;
    }

    private static function directory($area,$parts,$create=false)
    {
        $root=realpath(cmsms()->GetConfig()['uploads_path']);
        if (!$root || !isset(SiteAgentMediaSettings::AREAS[$area])) throw new DomainException('Uploads unavailable');
        $dir=$root.'/'.$area;
        if ($create && !file_exists($dir) && !is_link($dir) && !@mkdir($dir,0755))
            throw new DomainException('Cannot create media area');
        $dir=$root;
        foreach (array_merge([$area],$parts) as $part) {
            if (!preg_match(self::DIRECTORY,$part)) throw new DomainException('Invalid folder name');
            $dir.='/'.$part;
            if (realpath($dir)!==$dir || !is_dir($dir) || file_exists($dir.'/.htaccess'))
                throw new DomainException('Folder unavailable');
        }
        return $dir;
    }

    private static function listing($area,$directory,$offset)
    {
        $dir=self::directory($area,$directory==='' ? [] : explode('/',$directory));
        $skip=$offset;
        if (!is_readable($dir)) throw new DomainException('Cannot list folder');
        $items=[];
        foreach (new DirectoryIterator($dir) as $entry) {
            if ($entry->isLink() || $entry->isDot()) continue;
            $name=$entry->getFilename();
            $folder=$entry->isDir();
            if (!($folder ? preg_match(self::DIRECTORY,$name) : self::validFile($area,$name))) continue;
            if ($folder ? file_exists($entry->getPathname().'/.htaccess') : !$entry->isFile()) continue;
            if ($skip>0) { --$skip; continue; }
            if (count($items)===100) return ['items'=>$items,'next_offset'=>100+$offset];
            $items[]=['path'=>($directory==='' ? '' : $directory.'/').$name,'directory'=>$folder];
        }
        return ['items'=>$items,'next_offset'=>null];
    }

    private static function extension($path)
    {
        return strtolower(pathinfo($path,PATHINFO_EXTENSION));
    }

    private static function type($path)
    {
        $ext=self::extension($path);
        return self::TYPES[$ext] ?? $ext;
    }

    private static function read($file)
    {
        if (is_link($file) || !is_file($file) || realpath($file)!==$file || (@stat($file)['nlink'] ?? 0)!==1)
            throw new DomainException('File unavailable');
        $data=@file_get_contents($file,false,null,0,self::MAX_BYTES+1);
        if ($data===false || $data==='' || strlen($data)>self::MAX_BYTES) throw new DomainException('File unavailable or too large');
        return $data;
    }

    private static function dimensions($path,$data)
    {
        $info=@getimagesizefromstring($data);
        if (!$info || $info[2]!==self::type($path) || !$info[0] || !$info[1] || max($info[0],$info[1])>16384 || $info[0]*$info[1]>8000000)
            throw new DomainException('Invalid image, mismatched extension or more than eight million pixels');
        return $info;
    }

    private static function url($area,$path)
    {
        $url=parse_url(cmsms()->GetConfig()['uploads_url'],PHP_URL_PATH);
        return rtrim((string)$url,'/').'/'.$area.'/'.$path;
    }

    private static function metadata($area,$path,$data)
    {
        if ($area==='images') {
            $info=self::dimensions($path,$data);
            $details=['mime'=>$info['mime'],'width'=>$info[0],'height'=>$info[1]];
        } else {
            $details=['mime'=>SiteAgentDocuments::validate(self::extension($path),$data)];
        }
        return ['area'=>$area,'path'=>$path,'url'=>self::url($area,$path),
            'bytes'=>strlen($data),'sha256'=>hash('sha256',$data)]+$details;
    }

    /** One bounded, private staging file per site and user. Only a verified complete file reaches uploads. */
    private static function appendChunk($uid,$args,$bytes)
    {
        if (!isset($args['offset'],$args['total_bytes'],$args['source_sha256']) ||
            !preg_match('/^[a-f0-9]{64}$/D',$args['source_sha256']) || strlen($bytes)>self::CHUNK ||
            $args['offset']>$args['total_bytes']-strlen($bytes)) throw new DomainException('Invalid upload chunk');
        $root=realpath(cmsms()->GetConfig()['root_path']);
        $tmp=realpath(sys_get_temp_dir());
        if (!$root || !$tmp || $tmp===$root || strpos($tmp,$root.'/')===0 || !function_exists('posix_geteuid'))
            throw new DomainException('Private temporary storage unavailable');
        $dir=$tmp.'/siteagent-media-'.substr(hash('sha256',$root),0,24);
        if (!is_dir($dir) && !@mkdir($dir,0700)) throw new DomainException('Cannot stage upload');
        if (realpath($dir)!==$dir || fileowner($dir)!==posix_geteuid() || (fileperms($dir)&0077))
            throw new DomainException('Temporary directory is not private');
        $path=$dir.'/'.(int)$uid.'.part';
        $offset=$args['offset'];
        $header=hash('sha256',json_encode([$args['area'] ?? 'images',$args['path'],$args['total_bytes'],$args['source_sha256'],$args['max_edge'] ?? null]));
        if (is_link($path)) throw new DomainException('Invalid staging file');
        $stream=@fopen($path,$offset===0 ? 'c+b' : 'r+b');
        if (!$stream) throw new DomainException('Start the upload at offset zero');
        try {
            if (!flock($stream,LOCK_EX)) throw new DomainException('Cannot lock upload');
            clearstatcache(true,$path);
            $stat=fstat($stream);
            if ($stat['nlink']!==1 || @fileinode($path)!==$stat['ino']) throw new DomainException('Upload changed');
            if ($offset===0) {
                if (!ftruncate($stream,0) || fwrite($stream,$header)!==strlen($header))
                    throw new DomainException('Cannot start upload');
            } elseif ($stat['mtime']<time()-900) {
                unlink($path);
                throw new DomainException('Upload expired. Restart at offset zero.');
            } elseif ($stat['size']!==strlen($header)+$offset || fread($stream,strlen($header))!==$header) {
                throw new DomainException('Incorrect upload offset or parameters');
            }
            if (fseek($stream,0,SEEK_END)!==0 || fwrite($stream,$bytes)!==strlen($bytes) || !fflush($stream))
                throw new DomainException('Cannot save upload chunk');
            if ($offset+strlen($bytes)<$args['total_bytes']) return null;
            $data=stream_get_contents($stream,$args['total_bytes'],strlen($header));
            unlink($path);
            if ($data===false || !hash_equals($args['source_sha256'],hash('sha256',$data)))
                throw new DomainException('Upload checksum mismatch');
            return $data;
        } finally {
            fclose($stream);
        }
    }

    /** Skip GIF palettes and length-prefixed data blocks. GD would discard subsequent frames. */
    private static function checkGif($data)
    {
        $size=strlen($data);
        $pos=13;
        $frames=0;
        $palette=ord($data[10] ?? "\0");
        if ($palette & 128) $pos+=6 << ($palette & 7);
        while ($pos<$size) {
            $marker=ord($data[$pos++]);
            if ($marker===0x3b && $frames===1) return;
            if ($marker===0x2c && $pos+9<$size) {
                if (++$frames>1) throw new DomainException('Animated GIF uploads are not supported');
                $palette=ord($data[$pos+8]);
                $pos+=10; // Image descriptor and LZW minimum code size
                if ($palette & 128) $pos+=6 << ($palette & 7);
            } elseif ($marker===0x21) {
                ++$pos; // Extension label
            } else break;
            while ($pos<$size) {
                $length=ord($data[$pos++]);
                if (!$length) break;
                $pos+=$length;
            }
        }
        throw new DomainException('Malformed GIF');
    }

    private static function encodeImage($path,$bytes,$edge,$legacy,$temp)
    {
        $info=self::dimensions($path,$bytes);
        if ($info[2]===IMAGETYPE_GIF) self::checkGif($bytes);
        if ($legacy && $info[0]*$info[1]>4000000) throw new DomainException('Image too large');
        if ($info[2]===IMAGETYPE_WEBP && !function_exists('imagewebp')) throw new DomainException('WebP unavailable');
        // Some GD builds advertise AVIF but ship without a working encoder.
        if ($info[2]===IMAGETYPE_AVIF && class_exists('Imagick') && Imagick::queryFormats('AVIF')) {
            $avif=new Imagick();
            try {
                $avif->setFormat('AVIF');
                $avif->readImageBlob($bytes);
                if ($avif->getNumberImages()!==1 || $avif->getImageFormat()!=='AVIF' ||
                    $avif->getImageWidth()!==$info[0] || $avif->getImageHeight()!==$info[1])
                    throw new DomainException('Expected a single AVIF image');
                $avif->stripImage();
                if ($edge!==null && max($info[0],$info[1])>$edge) $avif->thumbnailImage($edge,$edge,true);
                $avif->setImageFormat('AVIF');
                $blob=$avif->getImageBlob();
                return $blob!=='' && file_put_contents($temp,$blob)===strlen($blob);
            } catch (ImagickException $e) {
                throw new DomainException('Invalid or unsupported AVIF image');
            } finally {
                $avif->clear();
            }
        }
        if ($info[2]===IMAGETYPE_AVIF && !function_exists('imageavif')) throw new DomainException('AVIF unavailable');
        $image=@imagecreatefromstring($bytes);
        if (!$image) throw new DomainException('Invalid image');
        if ($edge!==null && max($info[0],$info[1])>$edge) {
            $scale=$edge/max($info[0],$info[1]);
            $width=max(1,(int)round($info[0]*$scale));
            $height=max(1,(int)round($info[1]*$scale));
            $scaled=imagecreatetruecolor($width,$height);
            imagealphablending($scaled,false);
            if (!imagecopyresampled($scaled,$image,0,0,0,0,$width,$height,$info[0],$info[1]))
                throw new DomainException('Image resize failed');
            $image=$scaled;
        }
        imagesavealpha($image,true);
        switch ($info[2]) {
            case IMAGETYPE_PNG: return imagepng($image,$temp);
            case IMAGETYPE_WEBP: return imagewebp($image,$temp,90);
            case IMAGETYPE_GIF: return imagegif($image,$temp);
            case IMAGETYPE_AVIF: return imageavif($image,$temp,80);
            default: return imagejpeg($image,$temp,90);
        }
    }

    private static function upload($area,$path,$file,$bytes,$edge,$legacy)
    {
        if ($area!=='images') $result=self::metadata($area,$path,$bytes);
        $dir=dirname($file);
        $temp=@tempnam($dir,'.siteagent-');
        if (!$temp) throw new DomainException('Could not stage file');
        try {
            if (dirname($temp)!==$dir) throw new DomainException('Media directory unavailable');
            if ($area==='images') {
                if (!self::encodeImage($path,$bytes,$edge,$legacy,$temp)) throw new DomainException('Image encoding failed');
                $stored=self::read($temp);
                if (strlen($stored)>self::limit()) throw new DomainException('Encoded image exceeds the upload limit');
                $result=self::metadata($area,$path,$stored);
            } elseif (file_put_contents($temp,$bytes)!==strlen($bytes)) {
                throw new DomainException('Could not stage document');
            }
            if (!chmod($temp,0644) || !@link($temp,$file)) throw new DomainException('Filename unavailable or file write failed');
            return $result;
        } finally {
            unlink($temp);
        }
    }
}
