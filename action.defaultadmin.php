<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
if (!$this->CheckPermission(SiteAgent::CONNECT) && !$this->CheckPermission(SiteAgent::MANAGE)) {
    echo '<p>'.htmlspecialchars($this->Lang('error_no_permission'),ENT_QUOTES).'</p>';
    return;
}
if (empty($GLOBALS['CMS_ADMIN_PAGE']) || !get_userid()) return;
$uid = (int)get_userid();
header('Cache-Control: no-store');
$pending = SiteAgentOAuth::pending();
$manage = $this->CheckPermission(SiteAgent::MANAGE);
$connect = $this->CheckPermission(SiteAgent::CONNECT);
if (!$connect && (!$manage || $pending)) {
    echo '<p>'.htmlspecialchars($this->Lang('need_connect_permission'),ENT_QUOTES).'</p>';
    return;
}
$saved = SiteAgentSelection::saved();
$personal = $connect ? SiteAgentSelection::personal($uid) : null;
$siteRows = $myRows = $keys = $myKeys = [];
$addRow = static function ($group,$key,$label,$readonly,$destructive,$eligible) use (
    &$siteRows,&$myRows,&$keys,&$myKeys,$manage,$connect,$saved,$personal
) {
    $enabled = SiteAgentSelection::enabled($key,$saved);
    $row = ['key'=>$key,'name'=>$label,'readonly'=>$readonly,'destructive'=>$destructive,
        'default'=>SiteAgentSelection::isDefault($key),'checked'=>$enabled];
    if ($manage) {
        $siteRows[$group][]=$row;
        $keys[]=$key;
    }
    if ($connect && $enabled && $eligible) {
        $row['checked']=$personal===null || in_array($key,$personal,true);
        $myRows[$group][]=$row;
        $myKeys[]=$key;
    }
};
if (!$pending) {
    foreach ((new SiteAgentTools($uid))->available() as $tool) {
        $name=$tool['name'];
        $key='tool/'.$name;
        $readonly=in_array($name,['module_commands','pages_get','pages_read','pages_list','settings_get',
            'media_info','media_list','media_download'],true);
        $addRow(SiteAgentSelection::group($name),$key,$name,$readonly,SiteAgentSelection::destructiveTool($key),true);
    }
    try {
        $objects=[];
        $inventory=SiteAgentCommandCatalog::read($objects,$uid);
        // Use the MCP permission checks, before applying personal choices, so users can re-enable tools.
        $eligible=$connect ? SiteAgentCli::entries($uid,$saved,$objects) : [];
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
$revision=hash('sha256',serialize(['site',$uid,$saved,$keys]));
$myRevision=hash('sha256',serialize(['personal',$uid,$saved,$personal,$myKeys]));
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
    if ($manage && isset($params['save_media'])) {
        if (SiteAgentMediaSettings::save($this,$params)) {
            $this->SetMessage($this->Lang('media_saved'));
            audit(0,'SiteAgent','Media settings updated by CMSMS user '.(int)$uid);
        } else {
            $this->SetError($this->Lang('media_invalid'));
        }
        $this->RedirectToAdminTab('media');
    }
    $mine=isset($params['save_personal']) || isset($params['inherit_commands']);
    if (!$pending && ($mine ? $connect : ($manage && isset($params['save_commands'])))) {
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
        } else {
            // Preserve site choices the current manager cannot see.
            $chosen=array_values(array_intersect($keys,$posted));
            $saved=array_values(array_unique(array_merge(array_diff($saved ?? [],$keys),$chosen)));
            $this->SetPreference(SiteAgentSelection::PREF,json_encode($saved));
            $this->SetMessage($this->Lang('selection_saved'));
        }
        $this->RedirectToAdminTab($mine ? 'personal' : 'commands');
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
$tpl->assign(['mod'=>$this,'actionid'=>$id,'manage'=>$manage,'connect'=>$connect,
    'site_rows'=>$siteRows,'site_revision'=>$revision,'my_rows'=>$myRows,'my_revision'=>$myRevision,
    'inheriting'=>$personal===null,
    'nonce'=>$_SESSION['siteagent_nonce'],'endpoint'=>$url]);
if ($manage) {
    $areas=SiteAgentMediaSettings::AREAS;
    $tpl->assign(['media'=>SiteAgentMediaSettings::get(),'media_areas'=>$areas,
        'media_extensions'=>array_unique(array_merge(...array_values($areas))),
        'media_revision'=>SiteAgentMediaSettings::revision(),'media_limit'=>SiteAgentMediaSettings::limit()]);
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
$grant = explode(':',cms_userprefs::get_for_user($uid,'siteagent_grant',''),3);
$expiry = (int)$grant[0];
$currentStatus = ($grant[2] ?? '') === 'v2' ? $this->Lang('status_connected') : $this->Lang('status_reauth');
$tpl->assign(['token_status'=>$expiry ? ($expiry > time() ? $currentStatus : $this->Lang('status_expired')) : $this->Lang('status_disconnected'),
    'max_hours'=>SiteAgentOAuth::MAX_HOURS, 'default_hours'=>SiteAgentOAuth::DEFAULT_HOURS,
    'token_expiry'=>$expiry ? gmdate('Y-m-d H:i:s', $expiry).' UTC' : '']);
$tpl->display();
