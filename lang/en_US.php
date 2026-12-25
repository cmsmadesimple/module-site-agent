<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;

$lang['friendlyname'] = 'Site Agent';
$lang['admindescription'] = 'Connect an agent to this CMSMS administration panel.';
$lang['ask_uninstall'] = 'Uninstalling SiteAgent removes the Use SiteAgent and Manage SiteAgent Commands permissions and deletes personal command selections and ends all connections.';

$lang['tab_connection'] = 'Connection';
$lang['tab_commands'] = 'Group permissions';
$lang['tab_personal'] = 'My commands';
$lang['personal_intro'] = 'Choose which tools your assistant can use. You can choose only tools allowed by your groups and CMSMS permissions. Saving with no boxes checked disables all tools for you.';
$lang['personal_inherited'] = 'You follow your group permissions, including newly enabled tools.';
$lang['personal_active'] = 'Only your selected tools are enabled. New tools stay off until you select them.';
$lang['personal_none'] = 'No tools are currently available to your account.';
$lang['save_personal'] = 'Save my commands';
$lang['inherit_commands'] = 'Follow group permissions';
$lang['personal_saved'] = 'Your personal command selection was saved.';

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

$lang['commands_intro'] = 'Only active CMSMS groups with Use SiteAgent appear here. Members receive the combined commands of their groups. A group following the site limit allows all site-enabled commands. Administrators always have the full site list. CMSMS permissions and personal choices still apply.';
$lang['no_access_groups'] = 'No other groups have access yet. In CMSMS Group Permissions, grant Use SiteAgent to an active group to list it here.';
$lang['policy_for'] = 'Edit permissions for';
$lang['site_limit'] = 'Site-wide limit';
$lang['load_permissions'] = 'Load permissions';
$lang['site_limit_help'] = 'This sets the maximum for everyone, including administrators. Disabling a command here blocks it immediately for all groups.';
$lang['group_inherited'] = 'This group follows the site-wide limit. Save a selection to restrict it. Saving an empty list grants no commands through this group.';
$lang['group_custom'] = 'This group grants only the checked commands. Members may also receive commands from other groups.';
$lang['save_group'] = 'Save group commands';
$lang['inherit_group'] = 'Follow site-wide limit';
$lang['group_reset'] = 'This group now follows the site-wide limit.';
$lang['group_saved'] = 'Group commands saved.';
$lang['select_all'] = 'Select all commands';
$lang['select_none'] = 'Select none';
$lang['save_selection'] = 'Save site commands';

$lang['consent_title'] = 'Connect SiteAgent?';
$lang['consent_client_destination'] = 'Continue to';
$lang['consent_intro'] = 'Allow your local client to manage <strong>%s</strong> with your CMS Made Simple account.';
$lang['consent_command_access'] = 'Command access';
$lang['consent_command_access_text'] = 'Your client can use only commands allowed by the site, your groups, your personal selection and your CMSMS permissions.';
$lang['consent_duration'] = 'Connection duration';
$lang['consent_duration_label'] = 'Connection duration in hours';
$lang['consent_hours'] = 'hours (maximum %d). Access continues after logout until expiry or disconnect. Connecting replaces your previous grant for this site.';
$lang['cancel'] = 'Cancel';
$lang['connect'] = 'Connect';
$lang['tab_media'] = 'Media settings';
$lang['media_intro'] = 'Files in these folders are public. Enable only the folders and formats you need. Each tool must also be enabled under Group permissions. The connected user needs Use FileManager Advanced.';
$lang['media_folders'] = 'Allowed folders and supported formats';
$lang['media_extensions'] = 'Allowed file extensions';
$lang['media_size'] = 'Maximum upload size (up to 2 MB)';
$lang['media_unit'] = 'Upload size unit';
$lang['media_effective'] = 'Current limit including CMS settings: %s';
$lang['media_edge'] = 'Resize images to fit this many pixels on the longest side (0 disables automatic resizing)';
$lang['media_move'] = 'Allow moving files';
$lang['media_delete'] = 'Allow permanent deletion';
$lang['save_media'] = 'Save media settings';
$lang['media_saved'] = 'Media settings saved.';
$lang['media_invalid'] = 'Invalid or outdated settings. Reload this tab and check the values.';
