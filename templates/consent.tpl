<style>{$consent_css nofilter}</style>
<section class="sa-consent" aria-labelledby="sa-consent-title">
  <div class="sa-dialog">
    <div class="sa-heading">
      <div class="sa-pair">
        <figure><span class="sa-logo sa-cms"><img src="{$cmsms_logo|escape}" alt="" width="44" height="44"></span><figcaption>CMS Made Simple</figcaption></figure>
        <span class="sa-connection" aria-hidden="true"><span>&#8644;</span></span>
        <figure><span class="sa-logo sa-agent"><img src="{$siteagent_logo|escape}" alt="" width="60" height="60"></span><figcaption>SiteAgent</figcaption></figure>
      </div>
      <h2 id="sa-consent-title">{$mod->Lang('consent_title')|escape}</h2>
      <p>{$mod->Lang('consent_intro',$site_host|escape)}</p>
    </div>
    <div class="sa-body">
      <dl class="sa-permissions">
        <div><dt>{$mod->Lang('consent_client_destination')|escape}</dt><dd>{$client_origin|escape}</dd></div>
        <div><dt><span class="sa-glyph sa-sliders" aria-hidden="true"></span>{$mod->Lang('consent_command_access')|escape}</dt><dd>{$mod->Lang('consent_command_access_text')|escape}</dd></div>
        <div><dt><span class="sa-glyph sa-clock" aria-hidden="true"></span><label for="sa-hours">{$mod->Lang('consent_duration')|escape}</label></dt><dd><input id="sa-hours" name="{$actionid}duration_hours" type="number" value="{$default_hours|escape}" min="1" max="{$max_hours|escape}" step="1" required form="sa-approval" aria-label="{$mod->Lang('consent_duration_label')|escape}"> {$mod->Lang('consent_hours',$max_hours)|escape}</dd></div>
      </dl>
      {form_start action='defaultadmin' class='sa-actions' id='sa-approval' enctype='application/x-www-form-urlencoded'}
        <input type="hidden" name="{$actionid}siteagent_nonce" value="{$nonce|escape}">
        <input type="hidden" name="{$actionid}request_digest" value="{$oauth_digest|escape}">
        <button type="submit" class="sa-cancel" formnovalidate name="{$actionid}cancel_oauth" value="1">{$mod->Lang('cancel')|escape}</button>
        <button type="submit" class="sa-connect" name="{$actionid}approve_oauth" value="1">{$mod->Lang('connect')|escape}</button>
      {form_end}
    </div>
  </div>
</section>