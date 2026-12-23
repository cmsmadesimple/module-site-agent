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
        'template-export'=>'Modify Templates', 'gcb-get'=>'Modify Templates',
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
        case 'template-export': case 'gcb-get': case 'gcb-set': case 'template-import':
            $properties=['name'=>$item+['description'=>'Exact template name, unless template_id is supplied'],
                'template_id'=>['type'=>'integer','minimum'=>1,'description'=>'Design Manager ID instead of name']];
            $required=[];
            if (in_array($name,['template-import','gcb-set'],true)) {
                $properties+=['content'=>$content,'create'=>$create,
                    'expected'=>['type'=>'string','description'=>'Revision returned by template-export or gcb-get. Required for updates.']];
                $required=['content'];
            }
            break;
        case 'stylesheet-import': case 'udt-import':
            $properties=['name'=>$item+['description'=>'Name of the item to write'],'content'=>$content,'create'=>$create];
            if ($name==='udt-import') {
                $properties['preview']=['type'=>'boolean','description'=>'Check the PHP body and return hashes without saving or executing it.'];
            }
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
            array_diff($schema['required'],array_keys($args))) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        foreach (['name','content'] as $key) {
            if (!array_key_exists($key,$args)) continue;
            $max=$key==='content' ? self::MAX_CONTENT : 255;
            if (!is_string($args[$key]) || $args[$key]==='' || strlen($args[$key])>$max ||
                ($key==='name' && preg_match('/[[:cntrl:]]/',$args[$key]))) throw new DomainException('Invalid '.$key);
        }
        if (isset($args['create']) && !is_bool($args['create'])) throw new DomainException('Invalid create');
        if (array_key_exists('preview',$args) && !is_bool($args['preview'])) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid preview');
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
        if (!self::permitted($uid,$name)) throw new SiteAgentToolError('PERMISSION_DENIED','Insufficient permission');
        $args=self::checked($name,$args);
        if (in_array($name,['template-export','gcb-get','template-import','gcb-set'],true)) {
            return self::template($uid,$name,$args);
        }
        if ($name==='udt-import') return self::userTag($uid,$args);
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
            if ($name==='stylesheet-import') {
                $id=cmsms()->GetDb()->GetOne('SELECT id FROM '.CMS_DB_PREFIX.'layout_stylesheets WHERE name=?',[$target]);
                if (!$id && empty($args['create'])) throw new DomainException('Stylesheet unavailable. Set create to add it.');
                $sheet=$id ? CmsLayoutStylesheet::load($id) : new CmsLayoutStylesheet();
                if (!$id) $sheet->set_name($target);
                $sheet->set_content($args['content']);
                $sheet->save();
                $result='Stylesheet saved';
            } else {
                // The native design XML reader takes a filename, so stage the content in a private temporary file.
                $stream=tmpfile();
                if (!$stream) throw new RuntimeException('Private staging file unavailable');
                try {
                    $content=$args['content'];
                    if (fwrite($stream,$content)!==strlen($content) || !fflush($stream)) throw new RuntimeException('Could not stage import');
                    $file=stream_get_meta_data($stream)['uri'];
                    $cmd->getOperand('file')->setValue($file);
                    $result=self::output($cmd);
                } finally { fclose($stream); }
            }
        }
        audit(0,'SiteAgent',$name.' '.$detail.' by CMSMS user '.(int)$uid);
        return ['value'=>$result];
    }

    /** Parse the same function body CMSMS uses, without evaluating the submitted PHP. */
    private static function userTag($uid,$args)
    {
        $name=$args['name'];
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$name)) throw new DomainException('Invalid tag name');
        if (!function_exists('token_get_all')) throw new DomainException('PHP tokenizer is required for tag validation');
        $source=$args['content'];
        $body=$source;
        if (str_starts_with($body,'<?php')) $body=substr($body,5);
        if (str_ends_with($body,'?>')) $body=substr($body,0,-2);
        if (trim($body)==='') throw new DomainException('Tag code is empty');
        try {
            $tokens=token_get_all('<?php function cms_user_tag_'.$name.'($params,$smarty) {'.$body."\n}",TOKEN_PARSE);
        } catch (ParseError $e) {
            $line=min($e->getLine(),1+substr_count($body,"\n"));
            throw new SiteAgentToolError('PHP_SYNTAX_ERROR','PHP syntax error on line '.$line.': '.$e->getMessage(),['line'=>$line]);
        }
        // A syntactically valid program must still fit inside one CMSMS tag body.
        $depth=0;
        foreach ($tokens as $i=>$token) {
            if (is_array($token)) {
                if ($token[0]===T_CLOSE_TAG || $token[0]===T_HALT_COMPILER) throw new DomainException('Supply a PHP function body only');
                if ($token[0]===T_CURLY_OPEN || $token[0]===T_DOLLAR_OPEN_CURLY_BRACES) ++$depth;
            } elseif ($token==='{') {
                ++$depth;
            } elseif ($token==='}' && --$depth===0 && $i!==count($tokens)-1) {
                throw new DomainException('Supply a PHP function body only');
            }
        }
        $ops=UserTagOperations::get_instance();
        $row=$ops->GetUserTag($name);
        if (!$row && empty($args['create'])) throw new DomainException('Tag not found. Set create to add it.');
        if (!$row && $ops->SmartyTagExists($name)) throw new DomainException('Tag name already in use');
        $digest=hash('sha256',$source);
        $previous=$row ? hash('sha256',$row['code']) : null;
        if (!empty($args['preview'])) {
            return ['value'=>'Syntax valid. No changes saved.','sha256'=>$digest,'previous_sha256'=>$previous];
        }
        if (!$ops->SetUserTag($name,$source,'',$row['userplugin_id'] ?? null)) {
            throw new DomainException('Could not save tag');
        }
        $stored=$ops->GetUserTag($name);
        if (!$stored || $stored['code']!==$source) throw new DomainException('Could not verify the saved tag. Read it again.');
        audit(0,'SiteAgent','udt-import '.$name.' by CMSMS user '.(int)$uid.' sha256 '.substr($digest,0,16));
        return ['value'=>($row ? 'Updated' : 'Created')." UDT '$name'",'sha256'=>$digest];
    }

    private static function output($cmd)
    {
        ob_start();
        try { $cmd->handle(); return trim(ob_get_contents()); }
        finally { ob_end_clean(); }
    }

    private static function template($uid,$name,$args)
    {
        $byId=array_key_exists('template_id',$args);
        if ($byId===isset($args['name']) || ($byId && (!is_int($args['template_id']) || $args['template_id']<1))) {
            throw new DomainException('Specify either name or a positive template_id');
        }
        $read=in_array($name,['template-export','gcb-get'],true);
        $generic=in_array($name,['gcb-get','gcb-set'],true);
        $db=cmsms()->GetDb();
        $id=$byId ? $args['template_id'] : $db->GetOne('SELECT id FROM '.CMS_DB_PREFIX.'layout_templates WHERE name=?',[$args['name']]);
        // permitted() already requires Modify Templates, as in Design Manager.
        if ($id) {
            try { $tpl=CmsLayoutTemplate::load((int)$id); }
            catch (CmsDataNotFoundException $e) { throw new DomainException('Template not found'); }
            if (!$tpl) throw new DomainException('Template not found');
            if (!empty($args['create'])) throw new DomainException('Template already exists');
            $type=$tpl->get_type();
            if ($generic && ($type->get_originator()!=='__CORE__' || $type->get_name()!=='generic')) {
                throw new DomainException('Generic template required');
            }
            $state=self::templateState($tpl);
            if ($read) return ['value'=>$tpl->get_content()]+$state;
            if (!$state['editable']) throw new DomainException('Template uses a content file');
            if (!is_string($args['expected'] ?? null) || !hash_equals($state['revision'],$args['expected'])) {
                throw new SiteAgentToolError('REVISION_CONFLICT','Missing or stale revision. Read the template again before editing.');
            }
        } else {
            if ($read || empty($args['create']) || array_key_exists('expected',$args)) throw new DomainException('Template not found');
            if (!check_permission($uid,'Add Templates')) throw new DomainException('Template creation unavailable');
            $type=$db->GetOne('SELECT id FROM '.CMS_DB_PREFIX.'layout_tpl_type WHERE originator=? AND name=?',['__CORE__','generic']);
            if (!$type) throw new DomainException('Generic template type unavailable');
            $tpl=new CmsLayoutTemplate();
            $tpl->set_name($args['name']);
            $tpl->set_owner($uid);
            $tpl->set_type($type);
        }
        $tpl->set_content($args['content']);
        $tpl->save();
        audit($tpl->get_id(),'SiteAgent',$name.' by CMSMS user '.(int)$uid.' sha256 '.substr(hash('sha256',$tpl->get_content()),0,16));
        return ['value'=>'Template saved']+self::templateState($tpl);
    }

    private static function templateState($tpl)
    {
        $type=$tpl->get_type();
        $state=['template_id'=>(int)$tpl->get_id(),'name'=>$tpl->get_name(),'owner'=>(int)$tpl->get_owner_id(),
            'originator'=>$type->get_originator(),'type'=>$type->get_name(),'editable'=>!$tpl->has_content_file()];
        $state['revision']=hash('sha256',json_encode($state).':'.$tpl->get_content());
        return $state;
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
