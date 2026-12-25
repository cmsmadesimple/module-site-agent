<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
if (empty($GLOBALS['CMS_ADMIN_PAGE']) || !get_userid()) return;
$uid = (int)get_userid();
header('Cache-Control: no-store');
$memberships = SiteAgentSelection::accessGroups($uid);
if (!$this->CheckPermission(SiteAgent::CONNECT) || !$memberships) {
    echo '<p>'.htmlspecialchars($this->Lang('need_connect_permission'),ENT_QUOTES).'</p>';
    return;
}
// Override the menu-derived title after ShowHeader sets up the module icon and help link.
\CMSMS\HookManager::add_hook('admin_add_footertext', function () {
    cms_utils::get_theme_object()->set_value('pagetitle', $this->GetFriendlyName());
    return '';
});
$pending = SiteAgentOAuth::pending();
$manage = isset($memberships[1]) && $this->CheckPermission(SiteAgent::MANAGE);
$policyGroups = $manage ? SiteAgentSelection::accessGroups() : [];
unset($policyGroups[1]);
natcasesort($policyGroups);
$gid = filter_var($params['policy_group'] ?? '0',FILTER_VALIDATE_INT);
if ($gid!==0 && !isset($policyGroups[$gid])) {
    $this->SetError($this->Lang('selection_stale'));
    $this->RedirectToAdminTab($manage ? 'commands' : 'personal');
}
$groupSelection = $gid ? SiteAgentSelection::groupSelection($gid) : null;
$saved = SiteAgentSelection::saved();
$limit = SiteAgentSelection::groupLimit($memberships,$saved);
$personal = SiteAgentSelection::personal($uid);
$siteRows = $myRows = $keys = $myKeys = [];
$addRow = static function ($group,$key,$label,$readonly,$destructive,$eligible) use (
    &$siteRows,&$myRows,&$keys,&$myKeys,$manage,$saved,$limit,$personal,$gid,$groupSelection
) {
    $enabled = SiteAgentSelection::enabled($key,$saved);
    $row = ['key'=>$key,'name'=>$label,'readonly'=>$readonly,'destructive'=>$destructive,
        'default'=>SiteAgentSelection::isDefault($key),'checked'=>$enabled];
    if ($manage && (!$gid || $enabled)) {
        if ($gid) $row['checked']=$groupSelection===null || in_array($key,$groupSelection,true);
        $siteRows[$group][]=$row;
        $keys[]=$key;
    }
    if ($eligible && SiteAgentSelection::enabled($key,$limit)) {
        $row['checked']=$personal===null || in_array($key,$personal,true);
        $myRows[$group][]=$row;
        $myKeys[]=$key;
    }
};
if (!$pending) {
    foreach ((new SiteAgentTools($uid))->available() as $tool) {
        $name=$tool['name'];
        $key='tool/'.$name;
        $readonly=in_array($name,['pages_get','pages_read','pages_list','settings_get',
            'media_info','media_list','media_download'],true);
        $addRow(SiteAgentSelection::group($name),$key,$name,$readonly,SiteAgentSelection::destructiveTool($key),true);
    }
    try {
        $objects=[];
        $inventory=SiteAgentCommandCatalog::read($objects,$uid);
        // Use the MCP permission checks, before applying personal choices, so users can re-enable tools.
        $eligible=SiteAgentCli::entries($uid,$limit,$objects);
        foreach ($inventory['modules'] as $module=>$commands) {
            foreach ($commands as $cmd) {
                if (empty($cmd['exposed'])) continue;
                $name=$cmd['name'];
                $label=$name;
                if ($module==='CMSCLI' && isset(SiteAgentDeployment::PERMISSIONS[$name])) $label.=' '.$this->Lang('experimental');
                $addRow(SiteAgentSelection::subject($module,$name),"run/$module/$name",$label,
                    !empty($cmd['readonly']),!empty($cmd['destructive']),($eligible[$name]['module'] ?? null)===$module);
            }
        }
    } catch (DomainException $e) {
        echo '<p>'.htmlspecialchars($this->Lang('inventory_unavailable'),ENT_QUOTES).'</p>';
    }
    ksort($siteRows,SORT_NATURAL|SORT_FLAG_CASE);
    ksort($myRows,SORT_NATURAL|SORT_FLAG_CASE);
}
$revision=hash('sha256',serialize(['policy',$uid,$gid,$policyGroups[$gid] ?? null,$groupSelection,$saved,$keys]));
$myRevision=hash('sha256',serialize(['personal',$uid,$limit,$personal,$myKeys]));
// Form fields carry the action id prefix, so they arrive in $params. The one-time nonce stays as a second check.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($params['siteagent_nonce'], $_SESSION['siteagent_nonce']) &&
    hash_equals($_SESSION['siteagent_nonce'], (string)$params['siteagent_nonce'])) {
    unset($_SESSION['siteagent_nonce']);
    $duration = SiteAgentOAuth::duration($params['duration_hours'] ?? null);
    if ($pending && (isset($params['approve_oauth']) || isset($params['cancel_oauth'])) &&
        hash_equals(hash('sha256',json_encode($pending)),(string)($params['request_digest'] ?? ''))) {
        if (isset($params['cancel_oauth'])) {
            SiteAgentOAuth::cookie(null);
            $callback = SiteAgentOAuth::callback($pending, ['error'=>'access_denied']);
            $message = $this->Lang('connection_canceled');
        } elseif ($duration === null) {
            $this->SetError($this->Lang('err_hours',SiteAgentOAuth::MAX_HOURS));
            $this->RedirectToAdminTab('connection');
        } else {
            $callback = SiteAgentOAuth::approve($uid,$pending,$duration);
            $message = $this->Lang('connection_approved');
        }
        if (isset($callback)) {
            if (!headers_sent()) {
                header('Referrer-Policy: no-referrer');
                header('Location: '.$callback, true, 303);
                exit;
            }
            echo '<p>'.htmlspecialchars($message,ENT_QUOTES).' <a rel="noreferrer" href="'.htmlspecialchars($callback,ENT_QUOTES).'">'.htmlspecialchars($this->Lang('return_to_client'),ENT_QUOTES).'</a></p>';
            return;
        }
    }
    if ($manage && !$pending && isset($params['choose_group'])) {
        $this->RedirectToAdminTab('commands',['policy_group'=>$gid]);
    }
    if ($manage && !$pending && (isset($params['test_dump']) || isset($params['save_dump']))) {
        $choice=$params['dump_client'] ?? null;
        $current=$this->GetPreference(SiteAgentDatabaseBackup::PREF,'auto');
        if (isset($params['test_dump'])) {
            $result=SiteAgentDatabaseBackup::testClient($choice);
            if ($result==='ok') $this->SetMessage($this->Lang('dump_test_ok'));
            else $this->SetError($this->Lang('dump_test_'.$result));
        } elseif (($params['dump_revision'] ?? '')!==hash('sha256',$current) ||
            ($choice!=='auto' && !in_array($choice,SiteAgentDatabaseBackup::clients(),true))) {
            $this->SetError($this->Lang('dump_invalid'));
        } else {
            $this->SetPreference(SiteAgentDatabaseBackup::PREF,$choice);
            $this->SetMessage($this->Lang('dump_saved'));
            audit(0,'SiteAgent','Database dump client updated by CMSMS user '.$uid);
        }
        $this->RedirectToAdminTab('database');
    }
    if ($manage && !$pending && isset($params['save_log'])) {
        if (SiteAgentActivity::save($this,$params)) {
            $this->SetMessage($this->Lang('log_saved'));
            audit(0,'SiteAgent','Log settings updated by CMSMS user '.$uid);
        } else {
            $this->SetError($this->Lang('log_invalid'));
        }
        $this->RedirectToAdminTab('logsettings');
    }
    if ($manage && !$pending && isset($params['save_media'])) {
        if (SiteAgentMediaSettings::save($this,$params)) {
            $this->SetMessage($this->Lang('media_saved'));
            audit(0,'SiteAgent','Media settings updated by CMSMS user '.(int)$uid);
        } else {
            $this->SetError($this->Lang('media_invalid'));
        }
        $this->RedirectToAdminTab('media');
    }
    $mine=isset($params['save_personal']) || isset($params['inherit_commands']);
    $policy=$manage && isset($params['policy_group']) &&
        (isset($params['save_commands']) || ($gid && isset($params['inherit_group'])));
    if (!$pending && ($mine || $policy)) {
        $posted=$params['commands'] ?? [];
        $allowed=$mine ? $myKeys : $keys;
        if (!is_array($posted) || array_filter($posted,static function ($v) { return !is_string($v); }) ||
            array_diff($posted,$allowed) || !isset($params['selection_complete']) ||
            ($params['selection_revision'] ?? '') !== ($mine ? $myRevision : $revision)) {
            $this->SetError($this->Lang('selection_stale'));
        } elseif ($mine) {
            if (isset($params['inherit_commands'])) {
                cms_userprefs::remove_for_user($uid,SiteAgentSelection::PERSONAL);
                $this->SetMessage($this->Lang('personal_inherited'));
            } else {
                $value=json_encode(array_values(array_intersect($myKeys,$posted)));
                cms_userprefs::set_for_user($uid,SiteAgentSelection::PERSONAL,$value);
                $this->SetMessage($this->Lang('personal_saved'));
            }
        } elseif ($gid) {
            $pref=SiteAgentSelection::GROUP_PREFIX.$gid;
            if (isset($params['inherit_group'])) {
                $this->RemovePreference($pref);
                $this->SetMessage($this->Lang('group_reset'));
            } else {
                $this->SetPreference($pref,json_encode(array_values(array_intersect($keys,$posted))));
                $this->SetMessage($this->Lang('group_saved'));
            }
            audit(0,'SiteAgent','Group '.$gid.' command settings updated by CMSMS user '.$uid);
        } else {
            // Preserve site choices the current manager cannot see.
            $chosen=array_values(array_intersect($keys,$posted));
            $saved=array_values(array_unique(array_merge(array_diff($saved ?? [],$keys),$chosen)));
            $this->SetPreference(SiteAgentSelection::PREF,json_encode($saved));
            $this->SetMessage($this->Lang('selection_saved'));
        }
        $this->RedirectToAdminTab($mine ? 'personal' : 'commands',$mine ? [] : ['policy_group'=>$gid]);
    } elseif (isset($params['disconnect'])) {
        cms_userprefs::remove_for_user($uid,'siteagent_grant');
        cms_userprefs::remove_for_user($uid,'siteagent_oauth_code');
        $this->SetMessage($this->Lang('client_disconnected'));
        $this->RedirectToAdminTab('connection');
    }
}
$_SESSION['siteagent_nonce'] = bin2hex(random_bytes(24));
$url = rtrim(cmsms()->GetConfig()['root_url'],'/').'/siteagent/mcp';
$smarty=cmsms()->GetSmarty();
$tpl=$smarty->CreateTemplate($this->GetTemplateResource('defaultadmin.tpl'),null,null,$smarty);
$tpl->assign(['mod'=>$this,'actionid'=>$id,'manage'=>$manage,
    'policy_groups'=>$policyGroups,'policy_group'=>$gid,'group_inherits'=>$groupSelection===null,
    'site_rows'=>$siteRows,'site_revision'=>$revision,'my_rows'=>$myRows,'my_revision'=>$myRevision,
    'inheriting'=>$personal===null,
    'nonce'=>$_SESSION['siteagent_nonce'],'endpoint'=>$url]);
if (!$pending) {
    $settings=SiteAgentActivity::settings($this);
    $log=SiteAgentActivity::view($this,$uid,$params,$settings);
    $urlFor=function ($options) use ($id) {
        return html_entity_decode($this->create_url($id,'defaultadmin','',['__activetab'=>'activity']+$options),ENT_QUOTES);
    };
    $state=['log_page'=>$log['page']]+$log['filters'];
    $log['reset']=$urlFor([]);
    $log['back']=$urlFor($state);
    $log['previous']=$urlFor(['log_page'=>$log['page']-1]+$state);
    $log['next']=$urlFor(['log_page'=>$log['page']+1]+$state);
    $log['has_agent_label']=false;
    foreach ($log['rows'] as $i=>$row) {
        $log['rows'][$i]['url']=$urlFor(['log_id'=>$row['id']]+$state);
        if (trim($row['client_label'])!=='') {
            $log['has_agent_label']=true;
            $log['rows'][$i]['agent_url']=$urlFor(['log_client_label'=>$row['client_label']]+$log['filters']);
        }
        $log['rows'][$i]['time']=gmdate('Y-m-d H:i:s',$row['occurred']);
    }
    if ($log['entry']) {
        $entry=$log['entry'];
        // Never copy an admin URL carrying the current session key or filters.
        $log['share']=rtrim(cmsms()->GetConfig()['admin_url'],'/').'/moduleinterface.php?mact=SiteAgent,m1_,defaultadmin,0'.
            '&m1_activity_link='.(int)$entry['id'];
        $action=$entry['provider']==='SiteAgent' && $entry['command_name']!=='unknown'
            ? $this->Lang('log_action_'.$entry['command_name'])
            : $this->Lang('log_run',$entry['provider'],str_replace(['-','_'],' ',$entry['command_name']));
        $log['details']=[
            'log_action'=>$action,
            'log_time'=>gmdate('Y-m-d H:i:s',$entry['occurred']),
            'log_user'=>$entry['username'].' (#'.$entry['user_id'].')',
            'log_client_label'=>$entry['client_label'],
            'log_provider'=>$entry['provider'],
            'log_command_name'=>$entry['command_name'],
            'log_target'=>$entry['target'],
            'log_fields'=>$entry['fields_used'],
            'log_outcome'=>$this->Lang('log_'.$entry['outcome']),
            'log_reason'=>$entry['reason'],
            'log_elapsed'=>$entry['elapsed_ms'].' ms'
        ];
        // Keep the copied summary free of before/after values.
        $log['changes']=[];
        $details=json_decode($entry['changes_json'] ?? '',true);
        $format=static fn($value)=>is_bool($value) ? lang($value ? 'yes' : 'no') : ($value ?? lang('none'));
        foreach (is_array($details) ? $details : [] as $field=>$pair) {
            $log['changes'][]=['field'=>$this->Lang('log_detail_'.$field),
                'before'=>$format($pair[0]),'after'=>$format($pair[1])];
        }
        $lines=['SiteAgent #'.$entry['id']];
        foreach ($log['details'] as $key=>$value) {
            if ($value!=='') $lines[]=$this->Lang($key).'  '.$value;
        }
        $log['summary']=implode("\n",$lines);
    }
    if ($manage) $tpl->assign('log_revision',SiteAgentActivity::revision($settings));
    $tpl->assign(['log'=>$log,'log_settings'=>$settings,'log_events'=>SiteAgentActivity::EVENTS,
        'log_sizes'=>SiteAgentActivity::SIZES]);
}
if ($manage) {
    $clients=SiteAgentDatabaseBackup::clients();
    $choice=$this->GetPreference(SiteAgentDatabaseBackup::PREF,'auto');
    $tpl->assign(['dump_clients'=>$clients,'dump_choice'=>$choice,
        'dump_revision'=>hash('sha256',$choice),'dump_auto'=>$clients[0] ?? '']);
    $areas=SiteAgentMediaSettings::AREAS;
    $media=SiteAgentMediaSettings::get();
    $limit=SiteAgentMediaSettings::displaySize(SiteAgentMediaSettings::limit());
    $tpl->assign(['media'=>$media,'media_areas'=>$areas,
        'media_size'=>SiteAgentMediaSettings::displaySize($media['bytes']),
        'media_extensions'=>array_unique(array_merge(...array_values($areas))),
        'media_revision'=>SiteAgentMediaSettings::revision(),'media_limit'=>$limit['value'].' '.$limit['unit']]);
}
$tpl->assign(['oauth_redirect'=>$pending['redirect_uri'] ?? '', 'oauth_digest'=>hash('sha256',json_encode($pending))]);
if ($pending) {
    $assets = __DIR__.'/assets/';
    $destination = parse_url($pending['redirect_uri']);
    $origin = $destination['scheme'].'://'.$destination['host'].(isset($destination['port']) ? ':'.$destination['port'] : '');
    $tpl->assign([
        'site_host'=>parse_url(SiteAgentOAuth::root(),PHP_URL_HOST),
        'client_origin'=>$origin,
        'consent_css'=>file_get_contents($assets.'consent.css'),
        'cmsms_logo'=>'data:image/png;base64,'.base64_encode(file_get_contents($assets.'cmsms-palm.png')),
        'siteagent_logo'=>'data:image/png;base64,'.base64_encode(file_get_contents($assets.'siteagent.png')),
    ]);
}
$grant = explode(':',cms_userprefs::get_for_user($uid,'siteagent_grant',''),4);
$expiry = (int)$grant[0];
$currentStatus = ($grant[2] ?? '') === 'v2' ? $this->Lang('status_connected') : $this->Lang('status_reauth');
$tpl->assign(['token_status'=>$expiry ? ($expiry > time() ? $currentStatus : $this->Lang('status_expired')) : $this->Lang('status_disconnected'),
    'max_hours'=>SiteAgentOAuth::MAX_HOURS, 'default_hours'=>SiteAgentOAuth::DEFAULT_HOURS,
    'token_expiry'=>$expiry ? gmdate('Y-m-d H:i:s', $expiry).' UTC' : '']);
$tpl->display();
