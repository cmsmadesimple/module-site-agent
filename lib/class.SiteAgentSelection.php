<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
final class SiteAgentSelection
{
    const PREF = 'mcp_command_selection';
    /** Read-only core commands that are switched on when the module is installed. Only the built-in CMSCLI commands qualify, because other modules may not be installed. */
    const DEFAULT_COMMANDS = ['about','site-info','module-list','template-list','stylesheet-list','design-list'];

    /** True for the keys that are ticked by default: every native tool and the core default commands. Used by the Default button. */
    public static function isDefault($key)
    {
        if ($key==='tool/media_upload_image') return false;
        if (strpos($key,'tool/') === 0) return !self::destructiveTool($key);
        foreach (self::DEFAULT_COMMANDS as $name) {
            if ($key === 'run/CMSCLI/'.$name) return true;
        }
        return false;
    }

    /** Selection written at install: the native tools stay on and the discovered default commands are ticked. */
    public static function defaults($uid)
    {
        $keys = [];
        foreach ((new SiteAgentTools($uid))->available() as $tool) {
            if (self::isDefault('tool/'.$tool['name'])) $keys[] = 'tool/'.$tool['name'];
        }
        foreach (SiteAgentCommandCatalog::read()['modules'] as $module=>$commands) {
            if ($module !== 'CMSCLI') continue;
            foreach ($commands as $cmd) {
                if (!empty($cmd['exposed']) && in_array($cmd['name'],self::DEFAULT_COMMANDS,true)) $keys[] = "run/$module/".$cmd['name'];
            }
        }
        return array_values(array_unique($keys));
    }

    public static function saved()
    {
        $raw = cms_utils::get_module('SiteAgent')->GetPreference(self::PREF,'');
        // Until an administrator saves a selection, preserve existing installations.
        return $raw === '' ? null : (json_decode($raw,true) ?: []);
    }

    public static function enabled($key,$saved)
    {
        // Until an administrator saves a selection, destructive native tools stay off.
        if ($saved === null) return $key!=='tool/media_upload_image' && !self::destructiveTool($key);
        return in_array($key,$saved,true);
    }

    /** True for a native tool whose name says it deletes or removes data, for example tool/pages_delete. */
    public static function destructiveTool($key)
    {
        return strpos($key,'tool/') === 0 && (bool)preg_match('/(^|_)(delete|remove)(_|$)/D',substr($key,5));
    }

    /** True only when an administrator has ticked this key. Discovered commands are off until then. */
    public static function allows($key)
    {
        $saved = self::saved();
        return $saved !== null && in_array($key,$saved,true);
    }

    public static function group($name)
    {
        $prefix = explode('_',$name,2)[0];
        return ['pages'=>'Pages','settings'=>'Preferences','module'=>'Modules'][$prefix] ?? 'Tools';
    }

    public static function subject($provider,$name)
    {
        if ($provider!=='CMSCLI') return $provider;
        $prefix=explode('-',$name,2)[0];
        $subjects=['route'=>'Routes','pref'=>'Preferences','jobs'=>'Jobs','log'=>'Logs','module'=>'Modules',
            'user'=>'Users','group'=>'Users','site'=>'Site management','cache'=>'Site management',
            'cmsms'=>'Site management','config'=>'Configuration','db'=>'Database',
            'design'=>'Designs','template'=>'Templates','stylesheet'=>'Stylesheets','gcb'=>'Global content blocks',
            'udt'=>'User-defined tags','event'=>'Events','mail'=>'Mail'];
        return $subjects[$prefix] ?? 'CMSCLI';
    }

    public static function inventory($inventory,$saved,$uid)
    {
        $modules=[];
        foreach ($inventory['modules'] as $module=>$commands) {
            foreach ($commands as $cmd) {
                if ($module!=='CMSCLI' && empty($cmd['exposed'])) continue;
                if ($module!=='CMSCLI') {
                    if (in_array("run/$module/".$cmd['name'],$saved ?? [],true)) $modules[$module][]=$cmd;
                    continue;
                }
                if (!empty($cmd['exposed']) && $saved!==null) {
                    if ($module==='CMSCLI' && isset(SiteAgentDeployment::PERMISSIONS[$cmd['name']]) &&
                        !SiteAgentDeployment::permitted($uid,$cmd['name'])) continue;
                    if ($module==='CMSCLI' && $cmd['name']==='config-set' && !UserOperations::get_instance()->UserInGroup($uid,1)) continue;
                    if (in_array("run/$module/".$cmd['name'],$saved,true) && check_permission($uid,$cmd['permission'])) $modules[$module][]=$cmd;
                    continue;
                }
                if (self::enabled("cli/$module/".$cmd['name'],$saved)) $modules[$module][]=$cmd;
            }
        }
        $inventory['modules']=(object)$modules;
        return $inventory;
    }
}