<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
/** Import commands that take their content from the tool call. The administrator's tick and the user's CMSMS permissions are the gates. */
final class SiteAgentDeployment
{
    const MAX_CONTENT = 2097152;

    const PERMISSIONS = [
        'design-import'=>'Manage Designs', 'gcb-set'=>'Modify Templates',
        'stylesheet-import'=>'Manage Stylesheets', 'template-import'=>'Modify Templates',
        'template-file-export'=>'Modify Templates', 'template-file-import'=>'Modify Templates',
        'event-send'=>'Modify Events', 'udt-import'=>'Modify User-defined Tags',
    ];

    public static function permitted($uid,$name)
    {
        if (!check_permission($uid,self::PERMISSIONS[$name])) return false;
        if (in_array($name,['design-import','udt-import'],true) &&
            !UserOperations::get_instance()->UserInGroup($uid,1)) return false;
        return $name!=='design-import' || (check_permission($uid,'Modify Templates') && check_permission($uid,'Manage Stylesheets'));
    }

    public static function schema($name)
    {
        $content=['type'=>'string','minLength'=>1,'maxLength'=>self::MAX_CONTENT,'description'=>'Content to import'];
        $item=['type'=>'string','minLength'=>1,'maxLength'=>255];
        $create=['type'=>'boolean','description'=>'Create the item when it does not exist'];
        switch ($name) {
        case 'template-file-export':
        case 'template-file-import':
            $properties=['name'=>$item+['description'=>'Name of an editable CMSMS template']];
            $required=['name'];
            break;
        case 'design-import':
            $properties=['content'=>$content+['description'=>'Design XML as exported by design-export']];
            $required=['content'];
            break;
        case 'event-send':
            $properties=['name'=>$item+['description'=>'Event as Originator::EventName'],
                'params'=>['type'=>'object','description'=>'Optional event parameters. Values are strings, numbers or booleans',
                    'additionalProperties'=>['type'=>['string','number','boolean']]]];
            $required=['name'];
            break;
        case 'gcb-set': case 'template-import': case 'stylesheet-import': case 'udt-import':
            $properties=['name'=>$item+['description'=>'Name of the item to write'],'content'=>$content,'create'=>$create];
            $required=['name','content'];
            break;
        default:
            return null;
        }
        return ['type'=>'object','properties'=>(object)$properties,'required'=>$required,'additionalProperties'=>false];
    }

    /** Checks the arguments against schema() and returns them. */
    private static function checked($name,$args)
    {
        $schema=self::schema($name);
        if (!$schema || !is_array($args) || array_diff(array_keys($args),array_keys((array)$schema['properties'])) ||
            array_diff($schema['required'],array_keys($args))) throw new DomainException('Invalid arguments');
        foreach (['name','content'] as $key) {
            if (!array_key_exists($key,$args)) continue;
            $max=$key==='content' ? self::MAX_CONTENT : 255;
            if (!is_string($args[$key]) || $args[$key]==='' || strlen($args[$key])>$max ||
                ($key==='name' && preg_match('/[[:cntrl:]]/',$args[$key]))) throw new DomainException('Invalid '.$key);
        }
        if (isset($args['create']) && !is_bool($args['create'])) throw new DomainException('Invalid create');
        if (isset($args['params'])) {
            if (!is_array($args['params']) || count($args['params'])>50) throw new DomainException('Invalid params');
            foreach ($args['params'] as $k=>$v) {
                if (!is_string($k) || !is_scalar($v) || (is_string($v) && strlen($v)>4096)) throw new DomainException('Invalid params');
            }
        }
        return $args;
    }

    public static function run($uid,$name,$cmd,$args)
    {
        if (!self::permitted($uid,$name)) throw new DomainException('Insufficient permission');
        $args=self::checked($name,$args);
        $target=$args['name'] ?? '';
        $detail=$target;
        if ($name==='template-file-export' || $name==='template-file-import') {
            $result=self::templateFile($uid,$name,$target);
        } elseif ($name==='event-send') {
            if (!preg_match('/^([A-Za-z][A-Za-z0-9_]*)::([A-Za-z][A-Za-z0-9_]*)$/D',$target,$parts)) {
                throw new DomainException('Use Originator::EventName');
            }
            $db=cmsms()->GetDb();
            if (!$db->GetOne('SELECT event_id FROM '.CMS_DB_PREFIX.'events WHERE originator=? AND event_name=?',[$parts[1],$parts[2]])) {
                throw new DomainException('Event unavailable');
            }
            Events::SendEvent($parts[1],$parts[2],$args['params'] ?? []);
            $result='Event sent';
        } else {
            $detail.=' sha256 '.substr(hash('sha256',$args['content']),0,16);
            if ($name==='gcb-set' || $name==='template-import') {
                $result=self::template($uid,$name,$args);
            } elseif ($name==='stylesheet-import') {
                $id=cmsms()->GetDb()->GetOne('SELECT id FROM '.CMS_DB_PREFIX.'layout_stylesheets WHERE name=?',[$target]);
                if (!$id && empty($args['create'])) throw new DomainException('Stylesheet unavailable. Set create to add it.');
                $sheet=$id ? CmsLayoutStylesheet::load($id) : new CmsLayoutStylesheet();
                if (!$id) $sheet->set_name($target);
                $sheet->set_content($args['content']);
                $sheet->save();
                $result='Stylesheet saved';
            } else {
                // The native XML and UDT readers take filenames, so stage the content in a private temporary file.
                $stream=tmpfile();
                if (!$stream) throw new RuntimeException('Private staging file unavailable');
                try {
                    $content=$args['content'];
                    if (fwrite($stream,$content)!==strlen($content) || !fflush($stream)) throw new RuntimeException('Could not stage import');
                    $file=stream_get_meta_data($stream)['uri'];
                    if ($name==='udt-import') {
                        $cmd->getOperand('name')->setValue($target);
                        $cmd->getOption('file')->setValue($file);
                        if (!empty($args['create'])) $cmd->getOption('create')->setValue();
                    } else {
                        $cmd->getOperand('file')->setValue($file);
                    }
                    $result=self::output($cmd);
                } finally { fclose($stream); }
            }
        }
        audit(0,'SiteAgent',$name.' '.$detail.' by CMSMS user '.(int)$uid);
        return ['value'=>$result];
    }

    private static function output($cmd)
    {
        ob_start();
        try { $cmd->handle(); return trim(ob_get_contents()); }
        finally { ob_end_clean(); }
    }

    private static function template($uid,$name,$args)
    {
        $target=$args['name'];
        $db=cmsms()->GetDb();
        $id=$db->GetOne('SELECT id FROM '.CMS_DB_PREFIX.'layout_templates WHERE name=?',[$target]);
        if ($id) {
            if (!CmsLayoutTemplate::user_can_edit($id,$uid)) throw new DomainException('Template unavailable');
            $tpl=CmsLayoutTemplate::load($id);
            if ($tpl->has_content_file()) throw new DomainException('Template uses a content file');
        } else {
            if (empty($args['create']) || !check_permission($uid,'Add Templates')) throw new DomainException('Template creation unavailable');
            $tpl=new CmsLayoutTemplate();
            $tpl->set_name($target);
            $tpl->set_owner($uid);
        }
        if (!$id || $name==='gcb-set') {
            $type=$db->GetOne('SELECT id FROM '.CMS_DB_PREFIX.'layout_tpl_type WHERE originator=? AND name=?',['__CORE__','generic']);
            if (!$type || ($id && (int)$tpl->get_type_id()!==(int)$type)) throw new DomainException('Generic template required');
            if (!$id) $tpl->set_type($type);
        }
        $tpl->set_content($args['content']);
        $tpl->save();
        return 'Template saved';
    }

    private static function templateFile($uid,$name,$target)
    {
        if (!CmsLayoutTemplate::user_can_edit($target,$uid)) throw new DomainException('Template unavailable');
        $tpl=CmsLayoutTemplate::load($target);
        $path=$tpl->get_content_filename();
        $dir=cmsms()->GetConfig()['assets_path'].'/templates';
        if (dirname($path)!==$dir || basename($path)!==munge_string_to_url($tpl->get_name()).'.'.$tpl->get_id().'.tpl' ||
            realpath(dirname($dir))!==dirname($dir) || is_link($dir) || is_link($path)) throw new DomainException('Invalid template file');
        if ($name==='template-file-export') {
            if (!is_dir($dir) && !mkdir($dir,0755) && !is_dir($dir)) throw new DomainException('Template directory unavailable');
            if (file_exists($path)) throw new DomainException('Template file already exists');
            $temp=tempnam($dir,'.siteagent-');
            if (!$temp) throw new RuntimeException('Cannot stage template');
            try {
                $content=$tpl->get_content();
                if (dirname($temp)!==$dir || file_put_contents($temp,$content)!==strlen($content) || !link($temp,$path)) {
                    throw new DomainException('Template file could not be exported');
                }
            } finally { unlink($temp); }
            return 'Template file exported';
        }
        if (!is_file($path) || filesize($path)>self::MAX_CONTENT) throw new DomainException('Template file unavailable');
        $content=file_get_contents($path,false,null,0,self::MAX_CONTENT+1);
        if (!is_string($content) || strlen($content)>self::MAX_CONTENT) throw new DomainException('Template file unavailable');
        $tpl->set_content($content);
        $tpl->save();
        return 'Template imported; source file retained';
    }
}
