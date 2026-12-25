<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
final class SiteAgentSelection
{
    const PREF = 'mcp_command_selection';
    const PERSONAL = 'siteagent_commands';
    const GROUP_PREFIX = 'mcp_commands_group_';
    /** Read-only core commands that are switched on when the module is installed. Only the built-in CMSCLI commands qualify, because other modules may not be installed. */
    const DEFAULT_COMMANDS = ['about','site-info','module-list','template-list','stylesheet-list','design-list'];

    /** Selection used by the Default button and installation. */
    public static function isDefault($key)
    {
        if (strpos($key,'tool/media_')===0) return false;
        if (strpos($key,'tool/') === 0) return !self::destructiveTool($key);
        foreach (self::DEFAULT_COMMANDS as $name) {
            if ($key === 'run/CMSCLI/'.$name) return true;
        }
        return false;
    }

    /** Only enable defaults available on this installation. */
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
        return $raw === '' ? null : self::decode($raw);
    }

    private static function decode($raw)
    {
        $keys = json_decode($raw);
        return is_array($keys) && count(array_filter($keys,'is_string'))===count($keys) ? $keys : [];
    }

    /** Missing means inherit. A saved empty or invalid list permits nothing. */
    public static function personal($uid)
    {
        $raw = cms_userprefs::get_for_user($uid,self::PERSONAL,null);
        return $raw === null ? null : self::decode($raw);
    }

    /** Only active CMSMS groups granting the requested permission participate. Group 1 is Administrators. */
    public static function accessGroups($uid=null,$permission=SiteAgent::CONNECT)
    {
        $members = $uid===null ? null : array_flip(UserOperations::get_instance()->GetMemberGroups($uid) ?: []);
        $groups = [];
        foreach (Group::load_all() ?: [] as $group) {
            if (!$group->active || ($members!==null && !isset($members[$group->id]))) continue;
            if ($group->id===1 || $group->HasPermission($permission)) {
                $groups[$group->id]=$group->name;
            }
        }
        return $groups;
    }

    /** Missing means inherit the site list. A saved empty list grants no tools. */
    public static function groupSelection($gid)
    {
        $raw = cms_utils::get_module('SiteAgent')->GetPreference(self::GROUP_PREFIX.(int)$gid,null);
        return $raw===null ? null : self::decode($raw);
    }

    private static function narrow($allowed,$selected)
    {
        if ($selected===null) return $allowed;
        return array_values(array_filter($selected,static function ($key) use ($allowed) {
            return self::enabled($key,$allowed);
        }));
    }

    /** As in CMSMS, permissions from multiple groups add together within the site limit. */
    public static function groupLimit($groups,$site)
    {
        if (isset($groups[1])) return $site;
        $combined = [];
        foreach ($groups as $gid=>$name) {
            $selected = self::groupSelection($gid);
            if ($selected===null) return $site;
            $combined = array_merge($combined,$selected);
        }
        return self::narrow($site,array_unique($combined));
    }

    public static function effective($uid)
    {
        $limit = self::groupLimit(self::accessGroups($uid),self::saved());
        return self::narrow($limit,self::personal($uid));
    }

    public static function enabled($key,$saved)
    {
        // Until an administrator saves a selection, destructive native tools stay off.
        if ($saved === null) return strpos($key,'tool/')===0 && strpos($key,'tool/media_')!==0 && !self::destructiveTool($key);
        return in_array($key,$saved,true);
    }

    /** True for a native tool whose name says it deletes or removes data, for example tool/pages_delete. */
    public static function destructiveTool($key)
    {
        return $key==='tool/media_move' || strpos($key,'tool/') === 0 && (bool)preg_match('/(^|_)(delete|remove)(_|$)/D',substr($key,5));
    }

    public static function allows($uid,$key)
    {
        return self::enabled($key,self::effective($uid));
    }

    public static function group($name)
    {
        $prefix = explode('_',$name,2)[0];
        return ['media'=>'Media','pages'=>'Pages','settings'=>'Preferences','module'=>'Modules'][$prefix] ?? 'Tools';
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

    /** Use exactly the entries allowed by tools/list, including its user-specific checks. */
    public static function inventory($inventory,$entries,$filter=null)
    {
        $modules=[];
        foreach ($inventory['modules'] as $module=>$commands) {
            if ($filter!==null && $module!==$filter) continue;
            foreach ($commands as $cmd) {
                $entry=$entries[$cmd['name']] ?? null;
                if (!$entry || $entry['module']!==$module) continue;
                $schema=$entry['tool']['inputSchema'];
                $cmd['description']=$entry['tool']['description'];
                // CLI file and stdin options are not part of the MCP contract.
                if ($module==='CMSCLI') {
                    foreach (['options','operands'] as $kind) {
                        $cmd[$kind]=array_values(array_filter($cmd[$kind],static function ($arg) use ($schema) {
                            return isset($schema['properties']->{$arg['name']});
                        }));
                    }
                }
                if ($filter!==null) $cmd['inputSchema']=$schema;
                $modules[$module][]=$cmd;
            }
        }
        if ($filter!==null) {
            $inventory['unavailable']=array_values(array_intersect($inventory['unavailable'],[$filter]));
            if (isset($modules[$filter]) && $filter!=='CMSCLI') {
                $inventory['version']=cms_utils::get_module($filter)->GetVersion();
            }
        }
        $inventory['modules']=(object)$modules;
        return $inventory;
    }
}
