<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
/** Argument and permission tables for CMSCLI built-ins, and the selection-gated runner for commands discovered in sibling modules. */
final class SiteAgentCli
{
    const BUILTINS = [
        'about'=>['View Tag Help',''],
        'udt-export'=>['Modify User-defined Tags','name'],
        'design-export'=>['Manage Designs','name'],
        'module-install'=>['Modify Modules','module'],
        'module-uninstall'=>['Modify Modules','module'],
        'module-upgrade'=>['Modify Modules','module'],
        'mail-info'=>['Modify Site Preferences',''],
        'mail-test'=>['Modify Site Preferences','email'],
        'user-add'=>['Manage Users','user password'],
        'user-del'=>['Manage Users','user'],
        'user-group'=>['Manage Users','user groups remove'],
        'user-password'=>['Manage Users','user password'],
        'user-activate'=>['Manage Users','user'],
        'user-deactivate'=>['Manage Users','user'],
        'user-edit'=>['Manage Users','user firstname lastname'],
        'group-del'=>['Manage Groups','name'],
        'db-dump'=>['Manage Backups',''],
        'event-list'=>['Modify Events','brief originator'],
        'udt-list'=>['Modify User-defined Tags','brief'],
        'gcb-list'=>['Modify Templates','brief'],
        'route-list'=>['Modify Site Preferences','brief module'],
        'route-add'=>['Modify Site Preferences','pattern module key2 key3 absolute'],
        'route-delete'=>['Modify Site Preferences','pattern module'],
        'pref-get'=>['Modify Site Preferences','name'],
        'pref-set'=>['Modify Site Preferences','name value'],
        'jobs-list'=>['Manage Jobs','brief'],
        'jobs-run'=>['Manage Jobs','verbose'],
        'log-list'=>['Modify Site Preferences','limit source user search brief'],
        'log-add'=>['Modify Site Preferences','source action item-id'],
        'log-clear'=>['Clear Admin Log','older-than module'],
        'module-list'=>['Modify Modules','brief'],
        'module-list-hidden'=>['Modify Modules',''],
        'module-activate'=>['Modify Modules','module'],
        'module-deactivate'=>['Modify Modules','module'],
        'user-list'=>['Manage Users','brief emails'],
        'group-add'=>['Manage Groups','name description'],
        'group-list'=>['Manage Groups','brief'],
        'group-perm-list'=>['Manage Groups','name'],
        'cmsms-latestversion'=>['Modify Site Preferences',''],
        'stylesheet-export'=>['Manage Stylesheets','name'],
        'module-hide'=>['Modify Modules','module'],
        'module-unhide'=>['Modify Modules','module'],
        'site-info'=>['Modify Site Preferences',''],
        'site-down'=>['Modify Site Preferences',''],
        'site-up'=>['Modify Site Preferences',''],
        'site-checksum-generate'=>['Modify Site Preferences','core noindexes'],
        'site-checksum-verify'=>['Modify Site Preferences','brief withlang'],
        'cache-clear'=>['Modify Site Preferences',''],
        'config-set'=>['Modify Site Preferences','var value'],
        'config-get'=>['Modify Site Preferences','var'],
        'template-list'=>['Modify Templates','brief design type'],
        'stylesheet-list'=>['Manage Stylesheets','brief'],
        'design-list'=>['Manage Designs','brief'],
    ];

    /** @return array name => [permission, argument names] for the CMSCLI built-ins */
    /** MCP transports content directly, unlike the CLI help for the same commands. */
    private const DESCRIPTIONS = [
        'design-export'=>'Return a design as XML.',
        'design-import'=>'Import design XML supplied in content.',
        'stylesheet-export'=>'Return stylesheet CSS.',
        'stylesheet-import'=>'Save CSS supplied in content.',
        'udt-export'=>'Return the source of a user-defined tag.',
        'udt-import'=>'Validate a user-defined tag body supplied in content. Use preview to check without saving.',
        'template-export'=>'Read a database template by name or ID, including its revision.',
        'template-import'=>'Save template content. Read first and pass the current revision as expected.',
        'gcb-get'=>'Read a generic template by name or ID, including its revision.',
        'gcb-set'=>'Save generic template content. Read first and pass the current revision as expected.',
    ];

    public static function description($cmd)
    {
        return self::DESCRIPTIONS[$cmd->getName()] ?? ($cmd->getShortDescription() ?: $cmd->getDescription());
    }

    public static function builtins()
    {
        $builtins=self::BUILTINS;
        foreach (SiteAgentDeployment::PERMISSIONS as $name=>$permission) $builtins[$name]=[$permission,''];
        return $builtins;
    }

    /** An optional provider hook gates discovery and is checked again with the bound arguments. */
    private static function permitted($uid,$module,$cmd,$args=null)
    {
        $provider=cms_utils::get_module($module);
        if (!$provider || $uid<1) return false;
        if (!method_exists($provider,'canRunSiteAgentCommand')) return true;
        try {
            return $provider->canRunSiteAgentCommand((int)$uid,$cmd,$args)===true;
        } catch (Throwable $e) {
            audit('','SiteAgent','Permission check failed for '.$module.': '.get_class($e));
            return false;
        }
    }

    /**
     * Maps tool argument names to the options and operands the command object itself declares.
     * @return array|null key => ['kind'=>'option'|'operand','object'=>..,'type'=>'boolean'|'string'|'array'], null when unusable
     */
    public static function layout($cmd)
    {
        $layout=[];
        $valid='/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D';
        $local=is_callable([$cmd,'getCliOnlyOptions']) ? $cmd->getCliOnlyOptions() : [];
        foreach ($cmd->getOptions() as $option) {
            $key=$option->getName();
            // Never forward CLI filesystem overrides to a discovered command.
            if (in_array($key,$local,true) || in_array($key,['file','filename','path'],true)) continue;
            if (!is_string($key) || !preg_match($valid,$key) || isset($layout[$key])) return null;
            $mode=$option->getMode();
            $layout[$key]=['kind'=>'option','object'=>$option,
                'type'=>$mode===\GetOpt\GetOpt::NO_ARGUMENT ? 'boolean' : ($mode===\GetOpt\GetOpt::MULTIPLE_ARGUMENT ? 'array' : 'string')];
        }
        $localOperands=is_callable([$cmd,'getCliOnlyOperands']) ? $cmd->getCliOnlyOperands() : [];
        $hidden=false;
        foreach ($cmd->getOperands() as $operand) {
            $key=$operand->getName();
            if (in_array($key,$localOperands,true) && !$operand->isRequired()) {
                $hidden=true;
                continue;
            }
            // Skipping a positional argument in the middle would shift all later values.
            if ($hidden || in_array($key,['file','filename','path'],true)) return null;
            if (!is_string($key) || !preg_match($valid,$key)) return null;
            if (isset($layout[$key])) $key='operand-'.$key;
            if (isset($layout[$key])) return null;
            $layout[$key]=['kind'=>'operand','object'=>$operand,'type'=>$operand->isMultiple() ? 'array' : 'string'];
        }
        return $layout;
    }

    private static function schemaFor($cmd,$layout)
    {
        $properties=[]; $required=[];
        foreach ($layout as $key=>$item) {
            $property=['type'=>$item['type'],'description'=>$item['object']->getDescription()];
            if ($item['type']==='array') $property['items']=['type'=>'string'];
            $properties[$key]=$property;
            if ($item['kind']==='operand' && $item['object']->isRequired()) $required[]=$key;
        }
        return ['type'=>'object','properties'=>(object)$properties,'required'=>$required,'additionalProperties'=>false];
    }

    public static function entries($uid,$saved,$objects=null)
    {
        $entries=[];
        if (!$saved || !array_filter($saved,function($key){return strpos($key,'run/')===0;})) return [];
        if ($objects===null) {
            $objects=[];
            SiteAgentCommandCatalog::read($objects,$uid);
        }
        $builtins=self::builtins();
        foreach ($objects as $module=>$commands) {
            foreach ($commands as $name=>$cmd) {
                if (!in_array('run/'.$module.'/'.$name,$saved,true)) continue;
                if ($module!=='CMSCLI') {
                    if (!self::permitted($uid,$module,$cmd)) continue;
                    $layout=self::layout($cmd);
                    if ($layout===null || isset($entries[$name]) || isset($builtins[$name])) continue;
                    $description=$cmd->getShortDescription() ?: $cmd->getDescription();
                    if ($name !== $cmd->getName()) {
                        unset($layout['instance']);
                        $description .= ' ('.$module.')';
                    }
                    $entries[$name]=['module'=>$module,'key'=>'run/'.$module.'/'.$name,'command'=>$cmd,
                        'tool'=>['name'=>$name,'description'=>$description,
                        'inputSchema'=>self::schemaFor($cmd,$layout)]];
                    continue;
                }
                if (!isset($builtins[$name])) continue;
                [$permission,$fields]=$builtins[$name];
                if (!check_permission($uid,$permission)) continue;
                if (in_array($name,['user-group','user-password'],true) && !UserOperations::get_instance()->UserInGroup($uid,1)) continue;
                if ($name==='design-export' && !UserOperations::get_instance()->UserInGroup($uid,1)) continue;
                if (in_array($name,['mail-info','mail-test'],true) && !cms_utils::get_module('CMSMailer')) continue;
                if ($name==='log-clear' && !check_permission($uid,'Modify Site Preferences')) continue;
                if (strpos($name,'jobs-')===0 && !cms_utils::get_module('CmsJobManager')) continue;
                if ($name==='config-set' && !UserOperations::get_instance()->UserInGroup($uid,1)) continue;
                if (isset(SiteAgentDeployment::PERMISSIONS[$name])) {
                    if (!SiteAgentDeployment::permitted($uid,$name)) continue;
                    $schema=SiteAgentDeployment::schema($name);
                    if (!$schema) continue;
                    $entries[$name]=['module'=>$module,'command'=>$cmd,'tool'=>['name'=>$name,
                        'description'=>self::description($cmd),
                        'inputSchema'=>$schema]];
                    continue;
                }
                $properties=[]; $required=[];
                foreach (($fields==='' ? [] : explode(' ',$fields)) as $key) {
                    $option=$cmd->getOption($key);
                    $operand=$cmd->getOperand($key);
                    if (!$option && !$operand) continue 2;
                    $flag=$option && $option->getMode()===\GetOpt\GetOpt::NO_ARGUMENT;
                    $properties[$key]=['type'=>$flag?'boolean':'string','description'=>($option ?: $operand)->getDescription()];
                    if ($operand && $operand->isRequired()) $required[]=$key;
                }
                $entries[$name]=['module'=>$module,'command'=>$cmd,'tool'=>['name'=>$name,'description'=>self::description($cmd),
                    'inputSchema'=>['type'=>'object','properties'=>(object)$properties,'required'=>$required,'additionalProperties'=>false]]];
            }
        }
        return $entries;
    }
    public static function execute($uid,$name,$entry,$args)
    {
        $cmd=$entry['command'];
        $module=$entry['module'] ?? null;
        if (!is_string($module)) throw new SiteAgentToolError('TOOL_UNAVAILABLE','Tool unavailable or permission denied');
        if ($module!=='CMSCLI') return self::runDiscovered($uid,$name,$entry,$args);
        if ($module==='CMSCLI' && isset(SiteAgentDeployment::PERMISSIONS[$name])) {
            return SiteAgentDeployment::run($uid,$name,$cmd,$args);
        }
        $schema=$entry['tool']['inputSchema'];
        $props=(array)$schema['properties'];
        if (!is_array($args) || array_diff(array_keys($args),array_keys($props)) ||
            array_diff($schema['required'],array_keys($args))) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        foreach ($args as $key=>$v) {
            if ($props[$key]['type']==='boolean' ? !is_bool($v) : !is_string($v)) throw new DomainException('Invalid '.$key);
        }
        if (in_array($name,['module-hide','module-unhide','module-install','module-uninstall','module-upgrade'],true) &&
            !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D',$args['module'])) {
            throw new DomainException('Invalid CMSMS module name');
        }
        if ($name === 'about') {
            $text = file_get_contents(SiteAgentCliRuntime::aboutFile($cmd));
            if ($text === false) throw new DomainException('CMSCLI help is unavailable');
            return ['value'=>trim($text)];
        }
        if ($name === 'design-export' && !UserOperations::get_instance()->UserInGroup($uid,1)) {
            throw new DomainException('Administrator group required to export a complete design');
        }
        if ($name === 'user-add') {
            if (!preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D',$args['user']) || $args['password'] === '') {
                throw new DomainException('Invalid username or password');
            }
            $ops = UserOperations::get_instance();
            if ($ops->LoadUserByUsername($args['user'],'',false,false)) throw new DomainException('Username already exists');
            $user = new User();
            $user->username = $args['user'];
            $user->SetPassword($args['password']);
            $user->active = true;
            if (!$user->Save()) throw new DomainException('Could not create user');
            audit($user->id,'SiteAgent',$name.' by CMSMS user '.(int)$uid);
            return ['value'=>['id'=>(int)$user->id]];
        }
        if (in_array($name,['user-edit','user-activate','user-deactivate','user-del','user-password','user-group'],true)) {
            $ops = UserOperations::get_instance();
            $user = $ops->LoadUserByUsername($args['user'],'',false);
            if (!$user || (int)$user->id === 1 || $ops->UserInGroup($user->id,1) ||
                (in_array($name,['user-deactivate','user-del'],true) && (int)$user->id === (int)$uid)) {
                throw new DomainException('Account unavailable');
            }
            if ($name === 'user-group') {
                $group = null;
                foreach (GroupOperations::get_instance()->LoadGroups() as $candidate) {
                    if ($candidate->name === $args['groups']) $group = $candidate;
                }
                if (!$group || (int)$group->id === 1) throw new DomainException('Choose one non-administrator group');
                $member = $ops->UserInGroup($user->id,$group->id);
                if (!empty($args['remove']) && $member) {
                    $ok = cmsms()->GetDb()->Execute('DELETE FROM '.CMS_DB_PREFIX.'user_groups WHERE user_id=? AND group_id=?',[$user->id,$group->id]);
                    if (!$ok) throw new DomainException('Could not remove group membership');
                }
                elseif (empty($args['remove']) && !$member) $ops->AddMemberGroup($user->id,$group->id);
                audit($user->id,'SiteAgent',$name.' by CMSMS user '.(int)$uid);
                return ['value'=>'Group membership updated'];
            }
            foreach (['firstname','lastname'] as $field) {
                if (isset($args[$field]) && (mb_strlen($args[$field]) > 80 || preg_match('/[<>{}[:cntrl:]]/u',$args[$field]))) {
                    throw new DomainException('Invalid account name');
                }
            }
        }
        if ($name === 'group-del') {
            $admin = Group::load(1);
            if (!$admin || $args['name'] === $admin->name) throw new DomainException('Protected group');
        }
        if ($name === 'mail-test' && (!filter_var($args['email'],FILTER_VALIDATE_EMAIL) ||
            preg_match('/[[:cntrl:]]/',$args['email']))) throw new DomainException('Invalid email address');
        if ($name==='db-dump') {
            $receipt=SiteAgentDatabaseBackup::create();
            audit(0,'SiteAgent','db-dump '.$receipt['filename'].' by CMSMS user '.(int)$uid);
            return ['value'=>$receipt];
        }
        if (in_array($name,['pref-get','pref-set'],true)) {
            if (!in_array($args['name'] ?? '', ['sitename','defaultdateformat'],true)) throw new DomainException('Unsupported site preference');
            if ($name==='pref-set' && (trim($args['value'])==='' || mb_strlen($args['value'])>120 || preg_match('/[<>{}\\x00-\\x1f]/u',$args['value']))) throw new DomainException('Invalid preference value');
            if ($name==='pref-set') {
                cms_siteprefs::set($args['name'],$args['value']);
                audit(0,'SiteAgent',$name.' '.$args['name'].' by CMSMS user '.(int)$uid);
                return ['value'=>cms_siteprefs::get($args['name'])];
            }
        }
        if ($name==='log-clear' && (empty($args['module']) && empty($args['older-than']))) throw new DomainException('Specify a source or retention period');
        if (isset($args['older-than']) && (!ctype_digit($args['older-than']) || (int)$args['older-than']<1)) throw new DomainException('Invalid retention period');
        if ($name==='config-set') {
            // These are host configuration edits. Restrict writes to the CMSMS admin group.
            if (!UserOperations::get_instance()->UserInGroup($uid,1)) throw new DomainException('Administrator group required');
            $allowed=['url_rewriting'=>['none','internal','mod_rewrite'],'default_encoding'=>['utf-8','UTF-8']];
            if (!in_array($args['value'],$allowed[$args['var']] ?? [],true)) throw new DomainException('Unsupported configuration change');
        }
        if ($name==='config-get' && !in_array($args['var'],['root_url','db_prefix','url_rewriting','default_encoding'],true)) throw new DomainException('Configuration key unavailable');
        if (in_array($name,['site-checksum-generate','site-checksum-verify'],true)) {
            $cmd->getOperand('file')->setValue(TMP_CACHE_LOCATION.'/siteagent-checksum.dat');
        }
        if (isset($args['limit']) && (!ctype_digit($args['limit']) || (int)$args['limit']<1 || (int)$args['limit']>500)) throw new DomainException('Limit must be 1 to 500');
        return self::invoke($uid,$name,$cmd,$args,$props);
    }

    /** Runs a command discovered in a sibling module. Recheck the site and account selections here. */
    private static function runDiscovered($uid,$name,$entry,$args)
    {
        $key=$entry['key'] ?? null;
        if (!is_string($key) || $key!=='run/'.$entry['module'].'/'.$name || !SiteAgentSelection::allows($uid,$key)) {
            throw new SiteAgentToolError('TOOL_UNAVAILABLE','Tool unavailable or permission denied');
        }
        $cmd=$entry['command'] ?? null;
        if (!$cmd instanceof \CMSMS\CLI\GetOptExt\Command) throw new SiteAgentToolError('TOOL_UNAVAILABLE','Tool unavailable or permission denied');
        $layout=self::layout($cmd);
        if ($layout===null || !is_array($args)) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        if ($name !== $cmd->getName()) {
            if (array_key_exists('instance',$args)) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
            $args['instance']=$entry['module'];
        }
        if (array_diff(array_keys($args),array_keys($layout))) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        foreach ($layout as $k=>$item) {
            if ($item['kind']==='operand' && $item['object']->isRequired() && !array_key_exists($k,$args)) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        }
        $options=[]; $operands=[]; $gap=false;
        foreach ($layout as $key=>$item) {
            if (!array_key_exists($key,$args)) {
                if ($item['kind']==='operand') $gap=true;
                continue;
            }
            $value=$args[$key];
            if ($item['type']==='boolean') {
                if (!is_bool($value)) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
                if ($value && $item['kind']==='option') {
                    $options[]=$item['object']->getLong() ? '--'.$item['object']->getLong() : '-'.$item['object']->getShort();
                }
                continue;
            }
            $parts=$item['type']==='array' ? $value : [$value];
            if (!is_array($parts) || !array_is_list($parts) || count($parts)>100) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
            foreach ($parts as $v) {
                if (!is_string($v) || strlen($v)>65536) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
            }
            if ($item['kind']==='operand') {
                if ($gap) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
                foreach ($parts as $v) $operands[]=$v;
                continue;
            }
            foreach ($parts as $v) {
                if ($item['object']->getLong()) $options[]='--'.$item['object']->getLong().'='.$v;
                elseif ($v!=='') $options[]='-'.$item['object']->getShort().$v;
                else throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
            }
        }
        // An argv array goes to the command's own option parser. Nothing here reaches a shell.
        $argv=array_merge([$cmd->getName()],$options,$operands ? array_merge(['--'],$operands) : []);
        $parser=new \CMSMS\CLI\GetOptExt\GetOpt();
        $parser->set(\GetOpt\GetOpt::SETTING_STRICT_OPERANDS,true);
        $parser->addCommand($cmd);
        try {
            $parser->process($argv);
        } catch (\GetOpt\ArgumentException $e) {
            throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        }
        if (!self::permitted($uid,$entry['module'],$cmd,$args)) {
            throw new SiteAgentToolError('PERMISSION_DENIED','Permission denied for this operation.');
        }
        ob_start();
        try {
            if (method_exists($cmd, 'setAuthenticatedUserId') && is_callable([$cmd, 'setAuthenticatedUserId'])) {
                $cmd->setAuthenticatedUserId((int) $uid);
            }
            $cmd->handle();
            $output=ob_get_contents();
        } catch (RuntimeException $e) {
            throw new SiteAgentToolError('COMMAND_FAILED','CMSCLI could not complete this command. Check the target and arguments.');
        } finally {
            ob_end_clean();
        }
        audit(0,'SiteAgent',$name.' by CMSMS user '.(int)$uid);
        return ['value'=>trim($output)];
    }

    private static function invoke($uid,$name,$cmd,$args,$props)
    {
        foreach ($args as $key=>$v) {
            $option=$cmd->getOption($key);
            if (!$option) $cmd->getOperand($key)->setValue($v);
            elseif ($props[$key]['type']==='boolean') { if ($v) $option->setValue(); }
            else $option->setValue($v);
        }
        ob_start();
        try {
            $cmd->handle();
            $output=ob_get_contents();
        } catch (RuntimeException $e) {
            throw new SiteAgentToolError('COMMAND_FAILED','CMSCLI could not complete this command. Check the target and arguments.');
        } finally {
            ob_end_clean();
        }
        audit(0,'SiteAgent',$name.' by CMSMS user '.(int)$uid);
        return ['value'=>trim($output)];
    }
}
