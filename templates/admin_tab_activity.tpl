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
{form_start action='defaultadmin'}
<input type="hidden" name="{$actionid}__activetab" value="activity">
<div class="sa-filter-panel">
<input type="checkbox" id="sa-view-filter" aria-controls="sa-log-filters" autocomplete="off">
<label for="sa-view-filter">{$mod->Lang('log_view_filter')|escape}{if $log.filtered} <strong class="sa-filter-applied">({$mod->Lang('log_applied')|escape})</strong>{/if}</label>
{if $log.filtered}<a class="sa-filter-reset" href="{$log.reset|escape}">{$mod->Lang('log_reset')|escape}</a>{/if}
<fieldset id="sa-log-filters" aria-labelledby="sa-filter-title">
<legend id="sa-filter-title">{$mod->Lang('log_view_filter')|escape}</legend>
<div class="sa-filter-fields">
{if $log.review}
<label>{$mod->Lang('log_user')|escape}
<select name="{$actionid}log_user">
<option value="0">{$mod->Lang('log_all')|escape}</option>
{foreach $log.users as $account}
<option value="{$account.user_id}"{if $account.user_id == $log.filters.log_user} selected{/if}>{$account.username|escape} (#{$account.user_id})</option>
{/foreach}
</select></label>
{/if}
{foreach ['log_from','log_to'] as $key}
<label>{$mod->Lang($key)|escape}
<input type="date" id="sa-{$key}" name="{$actionid}{$key}" value="{$log.filters[$key]|escape}"></label>
{/foreach}
<div class="sa-date-shortcuts" hidden>
<button type="button" data-ui-icon="ui-icon-calendar" data-days="1">{$mod->Lang('log_today')|escape}</button>
<button type="button" data-ui-icon="ui-icon-calendar" data-days="7">{$mod->Lang('log_week')|escape}</button>
<button type="button" data-ui-icon="ui-icon-calendar" data-days="30">{$mod->Lang('log_month')|escape}</button>
</div>
{foreach $log.choices as $key=>$items}
<label>{$mod->Lang($key)|escape}
<select id="sa-{$key}" name="{$actionid}{$key}"{if $key=='log_command_name'} data-providers="{$log.providers|escape}"{/if}>
<option value="">{$mod->Lang('log_any')|escape}</option>
{if $log.filters[$key]!=='' && !in_array($log.filters[$key],$items,true)}
<option selected value="{$log.filters[$key]|escape}">{$log.filters[$key]|escape}</option>
{/if}
{foreach $items as $item}
<option value="{$item|escape}"{if $item===$log.filters[$key]} selected{/if}>{$item|escape}</option>
{/foreach}
</select></label>
{/foreach}
<label>{$mod->Lang('log_outcome')|escape}
<select name="{$actionid}log_outcome">
<option value="">{$mod->Lang('log_any')|escape}</option>
{foreach $log_events as $event}
<option value="{$event}"{if $event==$log.filters.log_outcome} selected{/if}>{$mod->Lang("log_$event")|escape}</option>
{/foreach}
</select></label>
<input type="submit" name="{$actionid}filter_log" value="{$mod->Lang('log_filter')|escape}">
</div>
</fieldset>
</div>
{form_end}
<script>
{literal}
(function () {
    const module = document.getElementById('sa-log_provider');
    const command = document.getElementById('sa-log_command_name');
    const providers = new Map(Object.entries(JSON.parse(command.dataset.providers)));
    const options = Array.from(command.options);
    function narrow(keepSelection) {
        const selected = command.value;
        const matching = options.filter(option => !option.value || !module.value ||
            (keepSelection && option.value === selected) ||
            (providers.get(option.value) || []).includes(module.value));
        command.replaceChildren(...matching);
        command.value = matching.some(option => option.value === selected) ? selected : '';
    }
    module.addEventListener('change', () => narrow(false));
    narrow(true);

    const shortcuts = document.querySelector('#sa-log-filters .sa-date-shortcuts');
    shortcuts.hidden = false;
    // OneEleven replaces icon buttons during initialization.
    shortcuts.addEventListener('click', event => {
        const button = event.target.closest('[data-days]');
        if (!button) return;
        const date = new Date();
        document.getElementById('sa-log_to').value = date.toISOString().slice(0, 10);
        date.setUTCDate(date.getUTCDate() - Number(button.dataset.days) + 1);
        document.getElementById('sa-log_from').value = date.toISOString().slice(0, 10);
    });
})();
{/literal}
</script>
<table class="pagetable" id="sa-activity">
<thead><tr>
{foreach ['log_time','log_user','log_client_label','log_provider','log_command_name','log_target','log_outcome'] as $key}
<th>{$mod->Lang($key)|escape}</th>
{/foreach}
<th class="pageicon"></th></tr></thead>
<tbody>
{foreach $log.rows as $row}
<tr>
<td>{$row.time}</td><td>{$row.username|escape}</td><td>{if isset($row.agent_url)}<a href="{$row.agent_url|escape}">{$row.client_label|escape}</a>{/if}</td>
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
{if $log.has_agent_label}<p class="information">{$mod->Lang('log_client_help')|escape}</p>{/if}
{/if}
