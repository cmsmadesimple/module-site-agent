{if $mine}
<p class="info-box info">{$mod->Lang('personal_intro')|escape}</p>
<p>{if $inheriting}{$mod->Lang('personal_inherited')|escape}{else}{$mod->Lang('personal_active')|escape}{/if}</p>
{if !$groups}<p class="warning">{$mod->Lang('personal_none')|escape}</p>{/if}
{else}
<p class="info-box info">{$mod->Lang('commands_intro')|escape}</p>
{/if}
{form_start action='defaultadmin'}
<input type="hidden" name="{$actionid}siteagent_nonce" value="{$nonce|escape}">
<input type="hidden" name="{$actionid}selection_revision" value="{$revision|escape}">
<div class="pageoverflow">
  <p class="pageinput">
    {if $mine}
    <input type="submit" class="pagebutton" name="{$actionid}save_personal" value="{$mod->Lang('save_personal')|escape}">
    {if !$inheriting}<input type="submit" class="pagebutton" name="{$actionid}inherit_commands" value="{$mod->Lang('inherit_commands')|escape}">{/if}
    {else}
    <input type="submit" class="pagebutton" name="{$actionid}save_commands" value="{$mod->Lang('save_selection')|escape}">
    {/if}
    <input type="button" class="pagebutton" value="{$mod->Lang('select_all')|escape}" onclick="for (const item of this.form.elements) {literal}{ if (item.name === {/literal}'{$actionid}commands[]'{literal}) item.checked = true; }{/literal}">
    <input type="button" class="pagebutton" value="{$mod->Lang('select_none')|escape}" onclick="for (const item of this.form.elements) {literal}{ if (item.name === {/literal}'{$actionid}commands[]'{literal}) item.checked = false; }{/literal}">
    <input type="button" class="pagebutton" value="{$mod->Lang('select_readonly')|escape}" onclick="for (const item of this.form.elements) {literal}{ if (item.name === {/literal}'{$actionid}commands[]'{literal}) item.checked = item.dataset.readonly === '1'; }{/literal}">
    <input type="button" class="pagebutton" value="{$mod->Lang('select_default')|escape}" onclick="for (const item of this.form.elements) {literal}{ if (item.name === {/literal}'{$actionid}commands[]'{literal}) item.checked = item.dataset.default === '1'; }{/literal}">
  </p>
</div>
<div class="sa-columns">
{foreach $groups as $module=>$items}
<fieldset><legend>{$module|escape}</legend>
{foreach $items as $item}
<div class="pageoverflow"><label><input type="checkbox" name="{$actionid}commands[]" value="{$item.key|escape}"{if $item.checked} checked{/if}{if $item.readonly} data-readonly="1"{/if}{if $item.default} data-default="1"{/if}> {$item.name|escape}{if $item.destructive} <span class="sa-danger" title="{$mod->Lang('commands_destructive')|escape}" aria-label="{$mod->Lang('commands_destructive')|escape}" role="img">&#9888;</span>{/if}</label></div>
{/foreach}
</fieldset>
{/foreach}
</div>
<input type="hidden" name="{$actionid}selection_complete" value="1">
{form_end}
