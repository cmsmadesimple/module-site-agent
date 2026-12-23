<?php
if (!defined('CMS_VERSION')) exit;

/** Validate public documents without extracting archives or rendering their contents. */
final class SiteAgentDocuments
{
    const MIME = [
        'pdf'=>'application/pdf','txt'=>'text/plain','csv'=>'text/csv',
        'json'=>'application/json','xml'=>'application/xml',
        'docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
    private const OFFICE = [
        'docx'=>['word/document.xml','document'],
        'xlsx'=>['xl/workbook.xml','workbook'],
        'pptx'=>['ppt/presentation.xml','presentation'],
    ];

    public static function validate($extension,$data)
    {
        if (!isset(self::MIME[$extension]) || $data==='') throw new DomainException('Unsupported or empty document');
        if ($extension==='pdf') {
            self::pdf($data);
        } elseif (isset(self::OFFICE[$extension])) {
            self::office($extension,$data);
        } else {
            if (!preg_match('//u',$data) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$data) ||
                preg_match('/^(%PDF-|PK\x03\x04)/',$data)) throw new DomainException('Expected a UTF-8 text file');
            $text=preg_replace('/^\xEF\xBB\xBF/','',$data);
            if ($extension==='xml') {
                self::xml($text,false);
            } else {
                if (preg_match('/<\?|<\s*(?:!doctype|html|script|svg|iframe|object|embed)\b/i',$text))
                    throw new DomainException('Active markup is not permitted');
                if ($extension==='json') {
                    if (!in_array(substr(ltrim($text),0,1),['{','['],true))
                        throw new DomainException('Expected a JSON object or array');
                    if (PHP_VERSION_ID>=80300) {
                        if (!json_validate($text,64)) throw new DomainException('Invalid JSON');
                    } else {
                        json_decode($text,true,64);
                        if (json_last_error()!==JSON_ERROR_NONE) throw new DomainException('Invalid JSON');
                    }
                } elseif ($extension==='csv') {
                    self::csv($text);
                }
            }
        }
        return self::MIME[$extension];
    }

    private static function csv($text)
    {
        if (substr_count($text,',')+substr_count($text,"\t")+substr_count($text,';')>250000)
            throw new DomainException('Too many CSV fields');
        $fp=fopen('php://temp','w+b');
        try {
            fwrite($fp,$text);
            foreach ([',',";","\t"] as $separator) {
                rewind($fp);
                $columns=0;
                while (($row=fgetcsv($fp,0,$separator,'"',''))!==false) {
                    if ($row===[null]) continue;
                    if (!$columns) $columns=count($row);
                    if ($columns<2 || count($row)!==$columns) continue 2;
                    foreach ($row as $value) {
                        if (preg_match('/^\s*(?:[=@+]|-(?!\d))/',$value))
                            throw new DomainException('Spreadsheet formulas are not allowed in CSV');
                    }
                }
                if ($columns>=2) return;
            }
        } finally {
            fclose($fp);
        }
        throw new DomainException('Expected a CSV table with consistent columns');
    }

    private static function pdf($data)
    {
        if (!preg_match('/^%PDF-(?:1\.[0-7]|2\.0)\s/',$data) || !preg_match('/%%EOF\s*\z/',$data) ||
            preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFile|OpenAction|AA|RichMedia|XFA|SubmitForm|GoToR|Encrypt)\b|/[A-Za-z0-9]*#[a-fA-F0-9]{2}~',$data))
            throw new DomainException('Expected a standalone PDF without active content');
        if (!function_exists('proc_open') || !is_executable('/usr/bin/pdfinfo') || !is_executable('/usr/bin/prlimit'))
            throw new DomainException('PDF validation requires pdfinfo and prlimit');
        $input=tmpfile();
        if (!$input) throw new DomainException('Private staging unavailable');
        try {
            fwrite($input,$data);
            rewind($input);
            $proc=@proc_open(['/usr/bin/prlimit','--cpu=4','--as=268435456','--','/usr/bin/pdfinfo','-'],
                [$input,['pipe','w'],['file','/dev/null','w']],$pipes,null,['LC_ALL'=>'C']);
            if (!$proc) throw new DomainException('PDF validator unavailable');
            $info=stream_get_contents($pipes[1],65536);
            fclose($pipes[1]);
            if (proc_close($proc)!==0 || !preg_match('/^Pages:\s+[1-9]\d*$/m',$info) ||
                !preg_match('/^JavaScript:\s+no$/m',$info) || !preg_match('/^Form:\s+none$/m',$info) ||
                !preg_match('/^Encrypted:\s+no$/m',$info) || preg_match('/^(?:Encrypted|JavaScript):\s+yes/m',$info))
                throw new DomainException('Invalid, encrypted or interactive PDF');
        } finally {
            fclose($input);
        }
    }

    private static function office($extension,$data)
    {
        if (!class_exists('ZipArchive') || !class_exists('XMLReader')) throw new DomainException('Office validation requires ZIP and XMLReader');
        if (substr($data,0,4)!=="PK\x03\x04") throw new DomainException('Invalid Office package');
        $file=tmpfile();
        if (!$file) throw new DomainException('Private staging unavailable');
        $zip=new ZipArchive();
        try {
            fwrite($file,$data);
            fflush($file);
            if ($zip->open(stream_get_meta_data($file)['uri'],ZipArchive::CHECKCONS|ZipArchive::RDONLY)!==true)
                throw new DomainException('Cannot open Office package');
            try {
                if ($zip->numFiles>512) throw new DomainException('Too many Office parts');
                [$main,$root]=self::OFFICE[$extension];
                $total=0;
                $seen=[];
                $flags=[];
                for ($i=0;$i<$zip->numFiles;$i++) {
                    $stat=$zip->statIndex($i);
                    $part=$stat['name'];
                    $key=strtolower($part);
                    $total+=$stat['size'];
                    if (isset($seen[$key]) || $total>16777216 || $stat['size']>4194304 || !empty($stat['encryption_method']) ||
                        !preg_match('~^[a-zA-Z0-9_\[\]. /-]+$~D',$part) || $part[0]==='/' || strpos($part,'..')!==false ||
                        preg_match('~(?:^|/)(?:activex|embeddings|externallinks|macrosheets|customui)/|vbaProject~i',$part))
                        throw new DomainException('Unsafe or oversized Office package');
                    $seen[$key]=true;
                    if (substr($part,-1)==='/') continue;
                    $ext=strtolower(pathinfo($part,PATHINFO_EXTENSION));
                    if (!in_array($ext,['xml','rels','jpg','jpeg','png','gif'],true))
                        throw new DomainException('Unsupported Office attachment');
                    $bytes=$zip->getFromIndex($i,$stat['size']+1);
                    if (!is_string($bytes) || strlen($bytes)!==$stat['size']) throw new DomainException('Unreadable Office part');
                    if ($ext==='xml' || $ext==='rels') {
                        $node=self::xml($bytes,true,$flags,$part,$main,self::MIME[$extension].'.main+xml');
                        if ($part===$main && $node===$root) $flags['main']=true;
                    } elseif (!@getimagesizefromstring($bytes)) {
                        throw new DomainException('Invalid Office image');
                    }
                }
                if (empty($flags['main']) || empty($flags['type']) || empty($flags['link']))
                    throw new DomainException('Office content does not match the extension');
            } finally {
                $zip->close();
            }
        } finally {
            fclose($file);
        }
    }

    private static function xml($data,$office,&$flags=[],$part='',$main='',$mime='')
    {
        if ($data==='' || !class_exists('XMLReader') || !preg_match('//u',$data) || strpos($data,"\0")!==false ||
            preg_match('/<!DOCTYPE|<!ENTITY|<\?(?!xml\s)|<\?xml\s[^>]*encoding\s*=\s*["\'](?!utf-8["\'])/i',$data))
            throw new DomainException('Expected UTF-8 XML without directives or entities');
        $old=libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader=new XMLReader();
        try {
            if (!$reader->XML($data,'UTF-8',LIBXML_NONET)) throw new DomainException('Invalid XML');
            $root=null;
            while ($reader->read()) {
                if ($reader->nodeType!==XMLReader::ELEMENT) continue;
                $tag=$reader->localName;
                if ($root===null) $root=$tag;
                if ($reader->depth>64 || (!$office && ($reader->namespaceURI!=='' ||
                    in_array(strtolower($tag),['html','svg','script','iframe','object','embed','style','link','include'],true))))
                    throw new DomainException('Unsupported XML markup');
                if (!$office) continue;
                $type=$reader->getAttribute('ContentType') ?? '';
                if (preg_match('/macroenabled|vbaproject|activex|oleobject/i',$type) ||
                    strcasecmp($reader->getAttribute('TargetMode') ?? '','External')===0)
                    throw new DomainException('Office macros and external relationships are not supported');
                if ($part==='[Content_Types].xml' && $tag==='Override' &&
                    $reader->getAttribute('PartName')==='/'.$main && $type===$mime) $flags['type']=true;
                if ($part==='_rels/.rels' && $tag==='Relationship' &&
                    preg_match('~/officeDocument$~D',$reader->getAttribute('Type') ?? '') &&
                    ltrim($reader->getAttribute('Target') ?? '','/')===$main) $flags['link']=true;
            }
            if (!$root || libxml_get_last_error()) throw new DomainException('Malformed XML');
            return $root;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
    }
}
