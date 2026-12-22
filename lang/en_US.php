<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;

$lang['friendlyname'] = 'Site Agent';
$lang['admindescription'] = 'Connect an agent to this CMSMS administration panel.';
$lang['ask_uninstall'] = 'Uninstalling SiteAgent removes the Use SiteAgent and Manage SiteAgent Commands permissions and deletes the siteagent_grant and siteagent_oauth_code user preferences for every user, which ends all connections. The saved MCP command selection is kept.';

$lang['tab_connection'] = 'Connection';
$lang['tab_commands'] = 'MCP commands';

$lang['error_no_permission'] = 'You do not have permission to use SiteAgent.';
$lang['need_connect_permission'] = 'Your group needs Use SiteAgent to connect.';
$lang['inventory_unavailable'] = 'Command inventory is unavailable.';
$lang['commands_destructive'] = '(destructive: name suggests it removes data)';
$lang['select_readonly'] = 'Select read-only';
$lang['select_default'] = 'Default';
$lang['experimental'] = '(experimental)';
$lang['err_hours'] = 'Enter a whole number of hours from 1 to %d.';
$lang['connection_canceled'] = 'Connection canceled.';
$lang['connection_approved'] = 'Connection approved.';
$lang['return_to_client'] = 'Return to your local client';
$lang['selection_saved'] = 'Command selection saved.';
$lang['selection_stale'] = 'The command list changed or the form was incomplete. Review the selection and save again.';
$lang['client_disconnected'] = 'Client disconnected.';

$lang['status_connected'] = 'Connected';
$lang['status_reauth'] = 'New OAuth sign-in required';
$lang['status_expired'] = 'Expired';
$lang['status_disconnected'] = 'Disconnected';

$lang['connection_legend'] = 'Your SiteAgent connection';
$lang['status'] = 'Status';
$lang['expires'] = 'Expires';
$lang['disconnect'] = 'Disconnect';
$lang['start_oauth'] = 'Start OAuth sign-in from your client to connect.';
$lang['endpoint'] = 'Endpoint';

$lang['commands_intro'] = 'Choose the commands agents can use on this site. Commands found in installed, active modules are off until you tick them. Your selection decides what an agent can run, and it is checked on every call. Built-in CMSCLI commands also use the connected account\'s CMSMS permissions.';
$lang['select_all'] = 'Select all commands';
$lang['select_none'] = 'Select none';
$lang['save_selection'] = 'Save command selection';

$lang['consent_title'] = 'Connect SiteAgent?';
$lang['consent_intro'] = 'Allow your local client to manage <strong>%s</strong> with your CMS Made Simple account.';
$lang['consent_command_access'] = 'Command access';
$lang['consent_command_access_text'] = 'Your client can run the commands enabled for this site that your CMSMS account has permission to use.';
$lang['consent_duration'] = 'Connection duration';
$lang['consent_duration_label'] = 'Connection duration in hours';
$lang['consent_hours'] = 'hours (maximum %d). Access continues after logout until expiry or disconnect. Connecting replaces your previous grant for this site.';
$lang['cancel'] = 'Cancel';
$lang['connect'] = 'Connect';
