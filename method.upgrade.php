<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
if (version_compare($oldversion,'0.2.0','<')) require __DIR__.'/method.install.php';
else {
    SiteAgentOAuthClients::install();
    if (version_compare($oldversion,'0.8.0','<')) SiteAgentActivity::install($this);
}
