<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
SiteAgentActivity::uninstall($this);
SiteAgentOAuthClients::uninstall();
$this->RemovePermission(SiteAgent::CONNECT);
$this->RemovePermission(SiteAgent::MANAGE);
$this->RemovePreference();
cmsms()->GetDb()->Execute('DELETE FROM '.CMS_DB_PREFIX.'userprefs WHERE preference IN (?,?,?)',['siteagent_grant','siteagent_oauth_code',SiteAgentSelection::PERSONAL]);
