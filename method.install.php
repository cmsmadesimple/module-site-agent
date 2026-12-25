<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
SiteAgentOAuthClients::install();
SiteAgentActivity::install($this);
$this->CreatePermission(SiteAgent::CONNECT);
$this->CreatePermission(SiteAgent::MANAGE);

// Enable the default native tools and selected read-only built-ins. If discovery fails here the selection stays unset and an administrator chooses later.
try {
    if ($this->GetPreference(SiteAgentSelection::PREF,'') === '') {
        $this->SetPreference(SiteAgentSelection::PREF,json_encode(SiteAgentSelection::defaults((int)get_userid(false))));
    }
} catch (Throwable $e) {
    audit('','SiteAgent','Install: default commands not set: '.get_class($e));
}
