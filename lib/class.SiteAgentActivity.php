<?php
if (!defined('CMS_VERSION')) exit;

/** A separate, deliberately limited record of authenticated MCP tool calls. */
final class SiteAgentActivity
{
    const PREF='activity_settings';
    const EVENTS=['success','denied','failed'];
    const SIZES=[10,25,50,100];
    const LEVELS=['basic','standard','detailed'];
    const DEFAULTS=['events'=>self::EVENTS,'days'=>30,'size'=>25,'level'=>'standard'];

    private static function table()
    {
        return CMS_DB_PREFIX.'module_siteagent_activity';
    }

    public static function install($module)
    {
        $dict=NewDataDictionary(cmsms()->GetDb());
        $table=self::table();
        if (!in_array($table,$dict->MetaTables() ?: [],true)) {
            $sql=$dict->CreateTableSQL($table,'id I8 KEY AUTO, occurred I8 NOTNULL, user_id I NOTNULL,
                username C(255) NOTNULL, client_label C(48) NOTNULL, provider C(255) NOTNULL,
                command_name C(80) NOTNULL, outcome C(12) NOTNULL, reason C(32) NOTNULL,
                target C(100) NOTNULL, fields_used C(512) NOTNULL, elapsed_ms I NOTNULL, changes_json X');
            $sql=array_merge($sql,$dict->CreateIndexSQL('sa_user_time',$table,'user_id,occurred,id'),
                $dict->CreateIndexSQL('sa_time',$table,'occurred,id'));
            if ($dict->ExecuteSQLArray($sql,false)!==2) throw new RuntimeException('Cannot create SiteAgent activity log');
        } elseif (!in_array('changes_json',cmsms()->GetDb()->GetCol('SHOW COLUMNS FROM '.$table),true)) {
            if ($dict->ExecuteSQLArray($dict->AddColumnSQL($table,'changes_json X'),false)!==2) {
                throw new RuntimeException('Cannot add SiteAgent audit details');
            }
        }
        $module->CreatePermission(SiteAgent::VIEW_ACTIVITY);
    }

    public static function uninstall($module)
    {
        $dict=NewDataDictionary(cmsms()->GetDb());
        if (in_array(self::table(),$dict->MetaTables() ?: [],true)) {
            $dict->ExecuteSQLArray($dict->DropTableSQL(self::table()),false);
        }
        $module->RemovePermission(SiteAgent::VIEW_ACTIVITY);
    }

    public static function settings($module)
    {
        $raw=$module->GetPreference(self::PREF,'');
        if ($raw==='') return self::DEFAULTS;
        $settings=json_decode($raw,true);
        if (is_bool($settings['detail'] ?? null)) {
            $settings['level']=$settings['detail'] ? 'standard' : 'basic';
            unset($settings['detail']);
        }
        if (!is_array($settings) || !is_array($settings['events'] ?? null) ||
            !in_array($settings['size'] ?? null,self::SIZES,true) || !in_array($settings['level'] ?? null,self::LEVELS,true) ||
            !is_int($settings['days'] ?? null) || $settings['days']<1 || $settings['days']>365) {
            return ['events'=>[],'level'=>'basic']+self::DEFAULTS;
        }
        return $settings;
    }

    public static function revision($settings)
    {
        return hash('sha256',json_encode($settings));
    }

    public static function save($module,$params)
    {
        $days=filter_var($params['log_days'] ?? '',FILTER_VALIDATE_INT);
        $size=filter_var($params['log_size'] ?? '',FILTER_VALIDATE_INT);
        $events=$params['log_events'] ?? [];
        $level=$params['log_level'] ?? '';
        if (!in_array($level,self::LEVELS,true)) return false;
        if (($params['log_revision'] ?? '')!==self::revision(self::settings($module))) return false;
        if (empty($params['log_complete']) || $days<1 || $days>365 || !in_array($size,self::SIZES,true)
            || !is_array($events) || array_filter($events,static fn($v)=>!in_array($v,self::EVENTS,true))) return false;
        $module->SetPreference(self::PREF,json_encode(['days'=>$days,'size'=>$size,
            'events'=>array_values(array_intersect(self::EVENTS,$events)),'level'=>$level]));
        self::prune($module,$days,true);
        return true;
    }

    private static function prune($module,$days,$force=false)
    {
        $now=time();
        if (!$force && (int)$module->GetPreference('activity_cleanup',0)>$now-86400) return;
        if (cmsms()->GetDb()->Execute('DELETE FROM '.self::table().' WHERE occurred < ?',[$now-86400*$days])) {
            $module->SetPreference('activity_cleanup',$now);
        }
    }

    // Never log arbitrary strings submitted as the name of an unavailable tool.
    private static function deniedCommand($name)
    {
        if (is_string($name)) {
            if (isset(SiteAgentCli::builtins()[$name])) return ['CMSCLI',$name];
            if (in_array($name,['settings_get','settings_update','pages_get','pages_update',
                'pages_list','pages_create','pages_read','pages_edit','pages_delete','media_info','media_list',
                'media_download','media_mkdir','media_move','media_delete','media_upload','media_upload_image'],true)) {
                return ['SiteAgent',$name];
            }
            foreach (SiteAgentSelection::saved() ?? [] as $key) {
                $parts=explode('/',$key);
                if ($parts[0]==='run' && ($parts[2] ?? null)===$name) return [$parts[1],$name];
            }
        }
        return ['SiteAgent','unknown'];
    }

    // Only fixed field names and typed identifiers. Never store arbitrary arguments or output.
    private static function describe($provider,$name,$args,$value)
    {
        if ($name==='unknown') return ['',''];
        $fields=[];
        $target='';
        if ($provider==='SiteAgent' && str_starts_with($name,'pages_')) {
            $id=$name==='pages_create' ? ($value['id'] ?? null) : ($args['id'] ?? null);
            if (is_int($id) && $id>0) $target='Page #'.$id;
            $fields=SiteAgentPages::activityFields($args);
            if ($name==='pages_update') $fields=['title'];
        } elseif ($provider==='SiteAgent' && str_starts_with($name,'media_')) {
            $area=$args['area'] ?? 'images';
            if (is_string($area) && isset(SiteAgentMediaSettings::AREAS[$area])) $target='uploads/'.$area;
        } elseif ($provider==='SiteAgent' && str_starts_with($name,'settings_')) {
            $target='sitename';
        } else {
            foreach (['id','article','article_id','item','item_id','category_id','template_id'] as $field) {
                $id=$args[$field] ?? null;
                if ((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)) {
                    $target=$field.' #'.$id;
                    break;
                }
            }
            if (($args['preview'] ?? false)===true) $fields[]='preview';
        }
        return [$target,implode(', ',$fields)];
    }

    public static function record($module,$uid,$username,$client,SiteAgentTools $tools,$params,$response,$started)
    {
        $settings=self::settings($module);
        $code=$response['error']['code'] ?? '';
        $outcome=$response['success'] ? 'success' :
            (in_array($code,['PERMISSION_DENIED','TOOL_UNAVAILABLE'],true) ? 'denied' : 'failed');
        if (!in_array($outcome,$settings['events'],true)) {
            self::prune($module,$settings['days']);
            return;
        }
        if (!in_array($code,['','PERMISSION_DENIED','TOOL_UNAVAILABLE','INVALID_ARGUMENTS','REVISION_CONFLICT',
            'CHECKSUM_CONFLICT','FILE_EXISTS','PAGE_LOCKED','COMMAND_FAILED','PHP_SYNTAX_ERROR',
            'UNSUPPORTED_CONTENT_TYPE','UNSUPPORTED_FIELDS'],true)) $code='REQUEST_REJECTED';
        [$provider,$name]=$tools->activityCommand() ?? self::deniedCommand($params['name'] ?? null);
        $args=$params['arguments'] ?? [];
        $value=$response['result']['value'] ?? null;
        $args=is_array($args) ? $args : [];
        [$target,$fields]=$settings['level']!=='basic'
            ? self::describe($provider,$name,$args,$value) : ['',''];
        $elapsed=(int)round(1000*(microtime(true)-$started));
        $changes=null;
        if ($settings['level']==='detailed' && $outcome==='success') {
            try {
                $changes=$tools->auditDetails($args,$value);
            } catch (Throwable $e) {
                // Optional detail failures must not discard the authenticated event.
                $changes=null;
            }
        }
        $db=cmsms()->GetDb();
        if (!$db->Execute('INSERT INTO '.self::table().' (occurred,user_id,username,client_label,provider,
                command_name,outcome,reason,target,fields_used,elapsed_ms,changes_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [time(),$uid,$username,$client,$provider,$name,$outcome,$code,$target,$fields,
                 $elapsed,$changes])) {
            throw new RuntimeException('Cannot write SiteAgent activity');
        }
        // Keep cleanup independent of who is allowed to review the activity log.
        self::prune($module,$settings['days']);
    }

    /** Apply the same account boundary to all queries, including independently opened links. */
    public static function view($module,$uid,$params,$settings)
    {
        $db=cmsms()->GetDb();
        $review=(bool)SiteAgentSelection::accessGroups($uid,SiteAgent::VIEW_ACTIVITY);
        $where=['occurred >= ?'];
        $values=[time()-86400*$settings['days']];
        self::prune($module,$settings['days']);
        $user=(int)$uid;
        if ($review && ($params['log_scope'] ?? '')!=='mine') {
            $user=max(0,(int)($params['log_user'] ?? 0));
        }
        if (!$review || $user) {
            $where[]='user_id=?';
            $values[]=$user;
        }
        $from=' FROM '.self::table().' WHERE ';
        $filters=['log_user'=>$review ? $user : 0];
        $view=['review'=>$review,'users'=>[],'entry'=>null,'rows'=>[]];
        if (isset($params['log_id'])) {
            $entry=$db->GetRow('SELECT *'.$from.implode(' AND ',$where).' AND id=?',
                array_merge($values,[(int)$params['log_id']]));
            $view['entry']=$entry ?: false;
        } elseif ($review) {
            // Include accounts without activity and retain deleted accounts while their entries exist.
            $accounts=CMS_DB_PREFIX.'users';
            $view['users']=$db->GetArray('SELECT user_id,username FROM '.$accounts.
                ' UNION ALL SELECT a.user_id,MAX(a.username) AS username FROM '.self::table().' a'.
                ' LEFT JOIN '.$accounts.' u ON u.user_id=a.user_id'.
                ' WHERE a.occurred >= ? AND u.user_id IS NULL GROUP BY a.user_id ORDER BY username',[$values[0]]);
        }
        if (!isset($params['log_id'])) {
            // Use the account and retention limits before applying individual field filters.
            $scope=$from.implode(' AND ',$where);
            $choices=['log_provider'=>[],'log_command_name'=>[],'log_client_label'=>[]];
            $providers=[];
            foreach ($db->GetArray('SELECT DISTINCT provider,command_name'.$scope,$values) as $pair) {
                $name=$pair['command_name'];
                $choices['log_provider'][$pair['provider']]=$pair['provider'];
                $choices['log_command_name'][$name]=$name;
                $providers[$name][]=$pair['provider'];
            }
            $choices['log_client_label']=$db->GetCol('SELECT DISTINCT client_label'.$scope,$values);
            foreach ($choices as $key=>$items) {
                $items=array_filter($items,'strlen');
                natcasesort($items);
                $view['choices'][$key]=array_values($items);
            }
            $view['providers']=json_encode($providers,JSON_INVALID_UTF8_SUBSTITUTE);
        }
        foreach (['provider','command_name','outcome','client_label'] as $key) {
            $value=$params['log_'.$key] ?? '';
            $filters['log_'.$key]=is_string($value) ? trim(mb_substr($value,0,255)) : '';
            if ($filters['log_'.$key]!=='') {
                $where[]=$key.'=?';
                $values[]=$filters['log_'.$key];
            }
        }
        foreach (['from','to'] as $key) {
            $date=$params['log_'.$key] ?? '';
            $stamp=is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) ? strtotime($date.' UTC') : false;
            $filters['log_'.$key]='';
            if ($stamp!==false && gmdate('Y-m-d',$stamp)===$date) {
                $filters['log_'.$key]=$date;
                $where[]=$key==='from' ? 'occurred >= ?' : 'occurred < ?';
                $values[]=$key==='from' ? $stamp : $stamp+86400;
            }
        }
        $page=max(1,(int)($params['log_page'] ?? 1));
        if (!isset($params['log_id'])) {
            $query=$from.implode(' AND ',$where);
            $total=(int)$db->GetOne('SELECT COUNT(*)'.$query,$values);
            $size=(int)$settings['size'];
            $pages=max(1,(int)ceil($total/$size));
            $page=min($pages,$page);
            $view['rows']=$db->GetArray('SELECT id,occurred,username,client_label,provider,command_name,target,outcome'.$query.' ORDER BY occurred DESC,id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size),$values);
            $view+=compact('total','pages');
        }
        $view['filtered']=(bool)array_filter($filters,
            static function ($value) { return $value!==0 && $value!==''; });
        return $view+compact('page','filters');
    }
}
