<p class="info-box info">{$mod->Lang('media_intro')|escape}</p>
{form_start action='defaultadmin'}
<input type="hidden" name="{$actionid}siteagent_nonce" value="{$nonce|escape}">
<input type="hidden" name="{$actionid}media_revision" value="{$media_revision|escape}">
<fieldset><legend>{$mod->Lang('media_folders')|escape}</legend>
{foreach $media_areas as $area=>$formats}
<div class="pageoverflow">
  <p class="pagetext"><label><input type="checkbox" name="{$actionid}media_areas[]" value="{$area}"{if in_array($area,$media.areas)} checked{/if}> uploads/{$area}/</label></p>
  <p class="pageinput">{foreach $formats as $fmt}.{$fmt} {/foreach}</p>
</div>
{/foreach}
</fieldset>
<fieldset><legend>{$mod->Lang('media_extensions')|escape}</legend>
{foreach $media_extensions as $ext}
<label><input type="checkbox" name="{$actionid}media_extensions[]" value="{$ext}"{if in_array($ext,$media.extensions)} checked{/if}> .{$ext}</label>
{/foreach}
</fieldset>
<div class="pageoverflow">
  <p class="pagetext"><label for="sa-media-bytes">{$mod->Lang('media_bytes')|escape}</label></p>
  <p class="pageinput"><input id="sa-media-bytes" type="number" name="{$actionid}media_bytes" min="1" max="2097152" value="{$media.bytes|escape}" required> {$mod->Lang('media_effective',$media_limit)|escape}</p>
</div>
<div class="pageoverflow">
  <p class="pagetext"><label for="sa-media-edge">{$mod->Lang('media_edge')|escape}</label></p>
  <p class="pageinput"><input id="sa-media-edge" type="number" name="{$actionid}media_edge" min="0" max="4096" value="{$media.edge|escape}" required></p>
</div>
<div class="pageoverflow"><p class="pageinput">
<label><input type="checkbox" name="{$actionid}media_move" value="1"{if $media.move} checked{/if}> {$mod->Lang('media_move')|escape}</label>
<label><input type="checkbox" name="{$actionid}media_delete" value="1"{if $media.delete} checked{/if}> {$mod->Lang('media_delete')|escape}</label>
</p></div>
<input type="hidden" name="{$actionid}media_complete" value="1">
<p class="pageinput"><input type="submit" class="pagebutton" name="{$actionid}save_media" value="{$mod->Lang('save_media')|escape}"></p>
{form_end}
