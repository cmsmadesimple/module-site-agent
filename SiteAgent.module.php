<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;

class SiteAgent extends CMSModule
{
    const CONNECT = 'Use SiteAgent';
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

    public function GetVersion() { return '0.5.0'; }
    public function HasAdmin() { return true; }
    public function GetAdminSection() { return 'siteadmin'; }
    public function GetFriendlyName() { return $this->Lang('friendlyname'); }
    public function GetAdminDescription() { return $this->Lang('admindescription'); }
    public function VisibleToAdminUser() { return $this->CheckPermission(self::CONNECT) || $this->CheckPermission(self::MANAGE); }
}

