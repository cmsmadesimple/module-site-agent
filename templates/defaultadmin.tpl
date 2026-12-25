{if $oauth_redirect}
{include file='module_file_tpl:SiteAgent;consent.tpl'}
{else}
<style>
{literal}.sa-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; }
.sa-columns { column-count: 2; column-gap: 20px; }
.sa-columns fieldset { margin: 0 0 15px; min-width: 0; break-inside: avoid; page-break-inside: avoid; display: inline-block; width: 100%; box-sizing: border-box; }
.sa-log-filters label { display: inline-block; margin: 0 8px 4px 0; }
.sa-row--1 { grid-template-columns: minmax(0, 1fr); }
.sa-danger { color: #c0392b; cursor: help; font-size: 1.1em; }
@media (max-width: 900px) { .sa-row { grid-template-columns: minmax(0, 1fr); } .sa-columns { column-count: 1; } }{/literal}
</style>
{$mod->StartTabHeaders()}
{$mod->SetTabHeader('connection',$mod->Lang('tab_connection'))}
{$mod->SetTabHeader('personal',$mod->Lang('tab_personal'))}
{$mod->SetTabHeader('activity',$mod->Lang('tab_activity'))}
{if $manage}{$mod->SetTabHeader('commands',$mod->Lang('tab_commands'))}
{$mod->SetTabHeader('media',$mod->Lang('tab_media'))}
{$mod->SetTabHeader('logsettings',$mod->Lang('tab_logsettings'))}{/if}
{$mod->EndTabHeaders()}
{$mod->StartTabContent()}
{$mod->StartTab('connection')}
{include file='module_file_tpl:SiteAgent;admin_tab_connection.tpl'}
{$mod->EndTab()}
{$mod->StartTab('personal')}
{include file='module_file_tpl:SiteAgent;admin_tab_commands.tpl' mine=true groups=$my_rows revision=$my_revision}
{$mod->EndTab()}
{$mod->StartTab('activity')}
{include file='module_file_tpl:SiteAgent;admin_tab_activity.tpl'}
{$mod->EndTab()}
{if $manage}
{$mod->StartTab('commands')}
{include file='module_file_tpl:SiteAgent;admin_tab_commands.tpl' mine=false groups=$site_rows revision=$site_revision}
{$mod->EndTab()}
{$mod->StartTab('media')}
{include file='module_file_tpl:SiteAgent;admin_tab_media.tpl'}
{$mod->EndTab()}
{$mod->StartTab('logsettings')}
{include file='module_file_tpl:SiteAgent;admin_tab_logsettings.tpl'}
{$mod->EndTab()}
{/if}
{$mod->EndTabContent()}
{/if}
