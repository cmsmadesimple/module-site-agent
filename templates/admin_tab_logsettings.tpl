<p class="information">{$mod->Lang('log_intro')|escape}</p>
{form_start action='defaultadmin'}
<input type="hidden" name="{$actionid}siteagent_nonce" value="{$nonce|escape}">
<input type="hidden" name="{$actionid}log_revision" value="{$log_revision|escape}">
<fieldset><legend>{$mod->Lang('log_events')|escape}</legend>
{foreach $log_events as $event}
<label><input type="checkbox" name="{$actionid}log_events[]" value="{$event}"{if in_array($event,$log_settings.events)} checked{/if}> {$mod->Lang("log_$event")|escape}</label>
{/foreach}
</fieldset>
<fieldset><legend>{$mod->Lang('log_level')|escape}</legend>
{foreach ['basic','standard','detailed'] as $level}
<p><label><input type="radio" name="{$actionid}log_level" value="{$level}"{if $level==$log_settings.level} checked{/if} required>
<strong>{$mod->Lang("log_level_$level")|escape}</strong> {$mod->Lang("log_help_$level")|escape}</label></p>
{/foreach}
</fieldset>
<div class="pageoverflow">
<p class="pagetext"><label for="sa-days">{$mod->Lang('log_days')|escape}</label></p>
<p class="pageinput"><input id="sa-days" type="number" min="1" max="365" name="{$actionid}log_days" value="{$log_settings.days}" required>
{$mod->Lang('log_retention')|escape}</p>
</div>
<div class="pageoverflow">
<p class="pagetext"><label for="sa-size">{$mod->Lang('log_size')|escape}</label></p>
<p class="pageinput"><select id="sa-size" name="{$actionid}log_size">
{foreach $log_sizes as $size}
<option value="{$size}"{if $size==$log_settings.size} selected{/if}>{$size}</option>
{/foreach}
</select></p>
</div>
<input type="hidden" name="{$actionid}log_complete" value="1">
<p class="pageinput"><input type="submit" name="{$actionid}save_log" value="{$mod->Lang('log_save')|escape}"></p>
{form_end}
