{if $oauth_redirect}
{include file='module_file_tpl:SiteAgent;consent.tpl'}
{else}
<style>
{literal}.sa-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; }
.sa-columns { column-count: 2; column-gap: 20px; }
.sa-columns fieldset { margin: 0 0 15px; min-width: 0; break-inside: avoid; page-break-inside: avoid; display: inline-block; width: 100%; box-sizing: border-box; }
.sa-filter-panel { margin: 12px 0; }
.sa-filter-panel label[for="sa-view-filter"] { cursor: pointer; }
.sa-filter-applied { color: #236728; }
.sa-filter-reset { margin-left: 12px; }
#sa-view-filter:not(:checked) ~ #sa-log-filters { display: none; }
#sa-log-filters { min-width: 0; margin-top: 10px; }
.sa-filter-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: 12px; align-items: end; }
.sa-date-shortcuts { grid-column: 1 / -1; }
.sa-filter-fields label { display: grid; gap: 4px; min-width: 0; }
.sa-filter-fields label input, .sa-filter-fields select { box-sizing: border-box; width: 100%; min-width: 0; }
.sa-filter-fields input[type="submit"] { justify-self: start; }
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
{$mod->SetTabHeader('database',$mod->Lang('tab_database'))}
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
{$mod->StartTab('database')}
{include file='module_file_tpl:SiteAgent;admin_tab_database.tpl'}
{$mod->EndTab()}
{$mod->StartTab('logsettings')}
{include file='module_file_tpl:SiteAgent;admin_tab_logsettings.tpl'}
{$mod->EndTab()}
{/if}
{$mod->EndTabContent()}
{/if}
