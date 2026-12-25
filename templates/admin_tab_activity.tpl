{if $log.entry !== null}
<p><a class="pageback" href="{$log.back|escape}">{$mod->Lang('log_back')|escape}</a></p>
{if !$log.entry}
<p class="warning">{$mod->Lang('log_unavailable')|escape}</p>
{else}
<fieldset id="sa-entry"><legend>SiteAgent #{$log.entry.id}</legend>
{foreach $log.details as $key=>$value}
  {if $value !== ''}
  <div class="pageoverflow"><p class="pagetext">{$mod->Lang($key)|escape}</p><p class="pageinput">{$value|escape}</p></div>
  {/if}
{/foreach}
{if $log.changes}
<table class="pagetable" id="sa-changes">
<caption>{$mod->Lang('log_changes')|escape}</caption>
<thead><tr><th>{$mod->Lang('log_field')|escape}</th><th>{$mod->Lang('log_before')|escape}</th><th>{$mod->Lang('log_after')|escape}</th></tr></thead>
<tbody>
{foreach $log.changes as $change}
<tr><td>{$change.field|escape}</td><td>{$change.before|escape}</td><td>{$change.after|escape}</td></tr>
{/foreach}
</tbody>
</table>
{/if}
<p class="pageinput">
  <button type="button" class="pagebutton" data-copy="sa-summary">{$mod->Lang('log_copy')|escape}</button>
  <button type="button" class="pagebutton" data-copy="sa-link">{$mod->Lang('log_link')|escape}</button>
  <span role="status" data-done="{$mod->Lang('log_copied')|escape}" data-manual="{$mod->Lang('log_manual')|escape}"></span>
</p>
<textarea id="sa-summary" readonly hidden rows="12" cols="72">{$log.summary|escape}</textarea>
<input id="sa-link" readonly hidden size="72" value="{$log.share|escape}">
</fieldset>
<script>
{literal}
document.querySelectorAll('#sa-entry [data-copy]').forEach(function(button) {
    button.addEventListener('click', async function() {
        const source = document.getElementById(button.dataset.copy);
        const status = document.querySelector('#sa-entry [role=status]');
        try {
            await navigator.clipboard.writeText(source.value);
            status.textContent = status.dataset.done;
        } catch (e) {
            source.hidden = false;
            source.select();
            status.textContent = status.dataset.manual;
        }
    });
});
{/literal}
</script>
{/if}
{else}
<h3>{if $log.all}{$mod->Lang('log_all')|escape}{else}{$mod->Lang('log_mine')|escape}{/if}</h3>
{if $log.review}
<p class="pageoptions"><a href="{$log.switch|escape}">{if $log.all}{$mod->Lang('log_mine')|escape}{else}{$mod->Lang('log_all')|escape}{/if}</a></p>
{/if}
{form_start action='defaultadmin'}
<input type="hidden" name="{$actionid}__activetab" value="activity">
<input type="hidden" name="{$actionid}log_scope" value="{$log.filters.log_scope}">
<fieldset class="sa-log-filters"><legend>{$mod->Lang('log_filter')|escape}</legend>
{if $log.all}
<label>{$mod->Lang('log_user')|escape}
<select name="{$actionid}log_user">
<option value="0">{$mod->Lang('log_all')|escape}</option>
{foreach $log.users as $account}
<option value="{$account.user_id}"{if $account.user_id == $log.filters.log_user} selected{/if}>{$account.username|escape} (#{$account.user_id})</option>
{/foreach}
</select></label>
{/if}
{foreach ['log_from','log_to','log_provider','log_command_name','log_client_label'] as $key}
<label>{$mod->Lang($key)|escape}
<input type="{if $key=='log_from' || $key=='log_to'}date{else}text{/if}" size="16" name="{$actionid}{$key}" value="{$log.filters[$key]|escape}"></label>
{/foreach}
<label>{$mod->Lang('log_outcome')|escape}
<select name="{$actionid}log_outcome">
<option value="">{$mod->Lang('log_any')|escape}</option>
{foreach $log_events as $event}
<option value="{$event}"{if $event==$log.filters.log_outcome} selected{/if}>{$mod->Lang("log_$event")|escape}</option>
{/foreach}
</select></label>
<input type="submit" name="{$actionid}filter_log" value="{$mod->Lang('log_filter')|escape}">
<a href="{$log.reset|escape}">{$mod->Lang('log_reset')|escape}</a>
</fieldset>
{form_end}
<table class="pagetable" id="sa-activity">
<thead><tr>
{foreach ['log_time','log_user','log_client_label','log_provider','log_command_name','log_target','log_outcome'] as $key}
<th>{$mod->Lang($key)|escape}</th>
{/foreach}
<th class="pageicon"></th></tr></thead>
<tbody>
{foreach $log.rows as $row}
<tr>
<td>{$row.time}</td><td>{$row.username|escape}</td><td><a href="{$row.agent_url|escape}">{$row.client_label|escape}</a></td>
<td>{$row.provider|escape}</td><td><a href="{$row.url|escape}">{$row.command_name|escape}</a></td>
<td>{$row.target|escape}</td><td>{$mod->Lang("log_{$row.outcome}")|escape}</td>
<td class="pageicon"><a href="{$row.url|escape}" aria-label="{$mod->Lang('log_open')|escape}">{admin_icon icon='icons/extra/info.png'}</a></td>
</tr>
{foreachelse}
<tr><td colspan="8">{$mod->Lang('log_empty')|escape}</td></tr>
{/foreach}
</tbody></table>
<p class="pageoptions">
{if $log.page>1}<a href="{$log.previous|escape}">{$mod->Lang('log_prev')|escape}</a>{/if}
{$mod->Lang('log_page',$log.page,$log.pages,$log.total)|escape}
{if $log.page<$log.pages}<a href="{$log.next|escape}">{$mod->Lang('log_next')|escape}</a>{/if}
</p>
<p class="information">{$mod->Lang('log_client_help')|escape}</p>
{/if}
