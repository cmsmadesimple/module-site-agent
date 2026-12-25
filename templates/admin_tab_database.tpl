<p class="info-box info">{$mod->Lang('dump_intro')|escape}</p>
{form_start action='defaultadmin'}
<input type="hidden" name="{$actionid}siteagent_nonce" value="{$nonce|escape}">
<input type="hidden" name="{$actionid}dump_revision" value="{$dump_revision|escape}">
<div class="pageoverflow">
  <p class="pagetext"><label for="sa-dump-client">{$mod->Lang('dump_client')|escape}</label></p>
  <div class="pageinput">
    <select id="sa-dump-client" name="{$actionid}dump_client">
      <option value="auto"{if $dump_choice=='auto'} selected{/if}>{$mod->Lang('dump_auto')|escape}{if $dump_auto} ({$dump_auto|escape}){/if}</option>
      {if $dump_choice!='auto' && !in_array($dump_choice,$dump_clients)}
        <option value="" selected disabled>{$mod->Lang('dump_unavailable')|escape}</option>
      {/if}
      {foreach $dump_clients as $client}
        <option value="{$client|escape}"{if $dump_choice==$client} selected{/if}>{$client|escape}</option>
      {/foreach}
    </select>
    <input type="submit" class="pagebutton" name="{$actionid}test_dump" value="{$mod->Lang('dump_test')|escape}">
    <p>{$mod->Lang('dump_help')|escape}</p>
    {if !$dump_auto}<p class="warning">{$mod->Lang('dump_test_missing')|escape}</p>{/if}
  </div>
</div>
<p class="pageinput"><input type="submit" class="pagebutton" name="{$actionid}save_dump" value="{$mod->Lang('dump_save')|escape}"></p>
{form_end}
