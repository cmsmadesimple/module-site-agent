<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;

class SiteAgent extends CMSModule
{
    const CONNECT = 'Use SiteAgent';
    const VIEW_ACTIVITY = 'View All SiteAgent Activity';
    const MANAGE = 'Manage SiteAgent Commands';

    public function GetName() { return 'SiteAgent'; }
    public function GetAuthor() { return 'Pixel Solutions'; }
    public function GetAuthorEmail() { return 'info@pixelsolutions.biz'; }
    public function IsPluginModule() { return false; }
    public function MinimumCMSVersion() { return '2.2.20'; }
    public function GetDependencies() { return []; }
    public function LazyLoadAdmin() { return false; }
    public function LazyLoadFrontend() { return false; }
    public function GetHelp() { $fn = __DIR__.'/docs/help.html'; return is_file($fn) ? @file_get_contents($fn) : ''; }
    public function GetChangeLog() { $fn = __DIR__.'/docs/changelog.inc'; return is_file($fn) ? @file_get_contents($fn) : ''; }
    public function UninstallPreMessage() { return $this->Lang('ask_uninstall'); }

    protected function InitializeAdmin()
    {
        parent::InitializeAdmin();
        // CMSMS can redirect signed-out visitors before saving the requested admin URL.
        // Rebuild only this read-only destination. Never forward a supplied return URL.
        if (empty($GLOBALS['CMS_MODULE_PAGE']) || ($_SERVER['REQUEST_METHOD'] ?? '')!=='GET' ||
            ($_GET['mact'] ?? '')!=='SiteAgent,m1_,defaultadmin,0' || !isset($_GET['m1_activity_link'])) return;
        $entry=filter_var($_GET['m1_activity_link'],FILTER_VALIDATE_INT);
        if (!$entry || $entry<1) return;
        $admin=rtrim(cmsms()->GetConfig()['admin_url'],'/');
        $url='moduleinterface.php?mact=SiteAgent,m1_,defaultadmin,0&m1___activetab=activity&m1_log_scope=all&m1_log_id='.$entry;
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        if (get_userid(false) && !empty($_SESSION[CMS_USER_KEY])) {
            header('Location: '.CmsAdminUtils::get_session_url($admin.'/'.$url.'&[SECURITYTAG]'),true,303);
        } else {
            $_SESSION['login_redirect_to']=parse_url($admin,PHP_URL_PATH).'/'.$url;
            header('Location: '.$admin.'/login.php',true,303);
        }
        exit;
    }

    protected function InitializeFrontend()
    {
        parent::InitializeFrontend();
        $this->RegisterRoute('~^siteagent/mcp$~',['action'=>'mcp']);
        $this->RegisterRoute('~^(?:siteagent/(?:resource|authorize|token|register)|\.well-known/oauth-protected-resource/siteagent/mcp|\.well-known/oauth-authorization-server/siteagent)$~',['action'=>'oauth']);
        \CMSMS\HookManager::add_hook('Core::ContentPreRender',function () {
            // $params is not defined inside this hook, so the mact routing value is read from $_REQUEST.
            if (($_REQUEST['mact'] ?? '')==='SiteAgent,cntnt01,oauth,0') {
                require __DIR__.'/action.oauth.php';
            }
            if (($_REQUEST['mact'] ?? '')==='SiteAgent,cntnt01,mcp,0') {
                require __DIR__.'/action.mcp.php';
            }
        });
    }

    public function GetVersion() { return '0.8.0'; }
    public function HasAdmin() { return true; }
    public function GetAdminSection() { return 'siteadmin'; }
    public function GetFriendlyName() { return $this->Lang('friendlyname'); }
    public function GetAdminMenuItems()
    {
        $items = parent::GetAdminMenuItems();
        if ($items) $items[0]->title .= ' [ ✦ ]';
        return $items;
    }
    public function GetAdminDescription() { return $this->Lang('admindescription'); }
    public function VisibleToAdminUser() { return $this->CheckPermission(self::CONNECT); }
}

