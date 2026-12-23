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
$groups = [];
$readonlyKeys = [];
$destructiveKeys = [];
if ($manage) {
    $saved = SiteAgentSelection::saved();
    foreach ((new SiteAgentTools($uid))->available() as $tool) {
        $groups[SiteAgentSelection::group($tool['name'])]['MCP tools']['tool/'.$tool['name']]=$tool['name'];
        if (in_array($tool['name'],['media_info','media_list','media_download'],true)) $readonlyKeys['tool/'.$tool['name']]=true;
        if (SiteAgentSelection::destructiveTool('tool/'.$tool['name'])) $destructiveKeys['tool/'.$tool['name']]=true;
    }
    try {
        $inventory=SiteAgentCommandCatalog::read();
        foreach ($inventory['modules'] as $module=>$commands) {
            foreach ($commands as $cmd) {
                if (empty($cmd['exposed'])) continue;
                $label=$cmd['name'];
                if ($module==='CMSCLI' && isset(SiteAgentDeployment::PERMISSIONS[$label])) $label.=' '.$this->Lang('experimental');
                if (!empty($cmd['destructive'])) $destructiveKeys["run/$module/".$cmd['name']]=true;
                $subject=SiteAgentSelection::subject($module,$cmd['name']);
                $groups[$subject]['Callable CLI commands']["run/$module/".$cmd['name']]=$label;
                if (!empty($cmd['readonly'])) $readonlyKeys["run/$module/".$cmd['name']]=true;
            }
        }
    } catch (DomainException $e) {
        echo '<p>'.htmlspecialchars($this->Lang('inventory_unavailable'),ENT_QUOTES).'</p>';
    }
    ksort($groups,SORT_NATURAL|SORT_FLAG_CASE);
    $keys=[];
    foreach ($groups as $sections) foreach ($sections as $items) $keys=array_merge($keys,array_keys($items));
    $revision=hash('sha256',serialize([$saved,$keys]));
}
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
    if (isset($params['save_commands']) && $manage) {
        $posted=$params['commands'] ?? [];
        if (is_array($posted) && !array_filter($posted,function ($v) { return !is_string($v); }) &&
            ($params['selection_revision'] ?? '') === $revision && isset($params['selection_complete'])) {
            $chosen=array_values(array_intersect($keys,$posted));
            $saved=array_values(array_unique(array_merge(array_diff($saved ?? [],$keys),$chosen)));
            $this->SetPreference(SiteAgentSelection::PREF,json_encode($saved));
            $this->SetMessage($this->Lang('selection_saved'));
        } else {
            $this->SetError($this->Lang('selection_stale'));
        }
        $this->RedirectToAdminTab('commands');
    } elseif (isset($params['disconnect'])) {
        cms_userprefs::remove_for_user($uid,'siteagent_grant');
        cms_userprefs::remove_for_user($uid,'siteagent_oauth_code');
        $this->SetMessage($this->Lang('client_disconnected'));
        $this->RedirectToAdminTab('connection');
    }
}
$_SESSION['siteagent_nonce'] = bin2hex(random_bytes(24));
$url = rtrim(cmsms()->GetConfig()['root_url'],'/').'/siteagent/mcp';
$rows=[];
foreach ($groups as $module=>$sections) {
    foreach ($sections as $section=>$items) {
        foreach ($items as $key=>$name) {
            $checked=strpos($key,'run/')===0 ? in_array($key,$saved ?? [],true) : SiteAgentSelection::enabled($key,$saved);
            $rows[$module][]=['key'=>$key,'name'=>$name,'disabled'=>false,'checked'=>$checked,'readonly'=>isset($readonlyKeys[$key]),'default'=>SiteAgentSelection::isDefault($key),'destructive'=>isset($destructiveKeys[$key])];
        }
    }
}
$smarty=cmsms()->GetSmarty();
$tpl=$smarty->CreateTemplate($this->GetTemplateResource('defaultadmin.tpl'),null,null,$smarty);
$tpl->assign(['mod'=>$this,'actionid'=>$id,'manage'=>$manage,'groups'=>$rows,'revision'=>$revision ?? '',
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
