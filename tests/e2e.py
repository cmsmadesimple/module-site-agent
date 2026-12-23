"""Run with system Python on the local WSL CMSMS development installation."""
import html
import json
import re
import secrets
import subprocess
import sys
from pathlib import Path
from urllib.parse import urlparse, parse_qs, parse_qsl

import requests

ROOT = 'https://cmsmadesimple.local'
MCP = ROOT + '/siteagent/mcp'
name = 'sa_test_' + secrets.token_hex(6)
fixture = str(Path(__file__).with_name('fixture.php'))
def manage(action, data=None):
    return subprocess.check_output(['php8.3', fixture, action, name], input=data, text=True)

def require(condition, message):
    if not condition:
        raise RuntimeError(message)

CLIENT_CALLBACKS = {
    '--claude-web': 'https://claude.ai/api/mcp/auth_callback',
    '--chatgpt-web': 'https://chatgpt.com/connector_platform_oauth_redirect',
    '--other-client': 'https://client.example.org/oauth/return?tenant=example',
    '--native-client': 'http://127.0.0.1:49153/native/return',
}
registered_ids = []
try:
    records = json.loads(manage('create'))
    session = requests.Session()
    import base64
    import hashlib
    verifier = secrets.token_urlsafe(48)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')
    public = dict(client_id='siteagent-local', redirect_uri='http://127.0.0.1:49152/callback', resource=MCP)
    state = secrets.token_urlsafe(24)
    client_mode = next((mode for mode in CLIENT_CALLBACKS if mode in sys.argv), None)
    authorize = dict(public, response_type='code', code_challenge_method='S256', code_challenge=challenge, state=state)
    metadata = requests.get(ROOT+'/.well-known/oauth-authorization-server/siteagent').json()
    if client_mode:
        callback_url = CLIENT_CALLBACKS[client_mode]
        registration = metadata['registration_endpoint']
        for invalid_url in ('http://client.example.org/callback', 'https://user@client.example.org/callback',
                            'https://client.example.org/callback#fragment', 'https://client.example.org/callback?code=old'):
            denied = requests.post(registration, json={'redirect_uris': [invalid_url], 'token_endpoint_auth_method': 'none'})
            require(denied.status_code == 400 and denied.json()['error'] == 'invalid_redirect_uri',
                    'Unsafe callback was registered')

        redirects = [callback_url]
        if client_mode == '--other-client':
            redirects.append('https://client.example.org/oauth/second')
        def register():
            response = requests.post(registration, json={'client_name': 'SiteAgent fixture '+name,
                'redirect_uris': redirects, 'token_endpoint_auth_method': 'none',
                'grant_types': ['authorization_code', 'refresh_token'], 'response_types': ['code']})
            require(response.status_code == 201, 'Client registration rejected: '+str(response.status_code))
            client = response.json()
            registered_ids.append(client['client_id'])
            require(client['redirect_uris'] == redirects and client['grant_types'] == ['authorization_code'] and
                    client['token_endpoint_auth_method'] == 'none' and 'client_secret' not in client,
                    'Unexpected client registration metadata')
            return client['client_id']

        client_id = register()
        require(client_id != register(), 'Registrations shared the same client ID')
        if client_mode == '--native-client':
            callback_url = callback_url.replace(':49153', ':49154')
        public.update(client_id=client_id, redirect_uri=callback_url)
        authorize.update(public)
        for override in ({'client_id':'siteagent-client-'+'0'*32}, {'redirect_uri':'https://other.example.net/redirect'},
                         {'redirect_uri':callback_url+'/'}, {'resource':ROOT+'/other/mcp'}):
            rejected = requests.get(metadata['authorization_endpoint'], params=dict(authorize, **override),
                                    allow_redirects=False)
            require(rejected.status_code == 400 and not rejected.is_redirect,
                    'Mismatched or unknown client registration accepted')
        print('Dynamic registration and exact client, callback and resource checks passed for '+client_mode, flush=True)
    response = session.get(metadata['authorization_endpoint'], params=authorize)
    require(response.ok, 'Authorization request rejected')
    require(urlparse(response.url).path.endswith('/login.php'), 'Expected native CMSMS login')
    response = session.post(ROOT + '/admin/login.php', data={'username': name, 'password': records.pop('password'), 'loginsubmit': '1'}, allow_redirects=False)
    location = response.headers.get('Location','')
    require(urlparse(location).path.endswith('/moduleinterface.php'), 'CMSMS did not resume SiteAgent: '+urlparse(location).path)
    query = parse_qs(urlparse(location).query)
    if '__c' not in query:
        home=session.get(ROOT+'/admin/')
        match=re.search(r'[?&]__c=([a-zA-Z0-9]+)',html.unescape(home.text))
        if match:
            query['__c']=[match[1]]
    require('__c' in query, f'Login status {response.status_code}, route {urlparse(location).path}, parameters {list(query)}')
    admin = ROOT + '/admin/moduleinterface.php'
    params = {'mact':'SiteAgent,m1_,defaultadmin,0','__c':query['__c'][0]}
    # Module actions receive fields bearing the module action ID.
    prefix = 'm1_'
    def form_data(**fields):
        return {prefix + key: value for key, value in fields.items()}

    def form():
        page = session.get(admin, params=params)
        nonce = re.search(r'name="m1_siteagent_nonce" value="([a-f0-9]+)"',page.text)
        require(nonce, 'CMSMS authorization form unavailable')
        return nonce[1]
    page = session.get(admin, params=params)
    digest = re.search(r'name="m1_request_digest" value="([a-f0-9]+)"',page.text)
    require(digest, 'Consent form unavailable')
    callback_origin = urlparse(public['redirect_uri'])
    require(callback_origin.scheme+'://'+callback_origin.netloc in html.unescape(page.text),
            'Consent page did not identify the callback destination')
    logos = re.findall(r'<img src="data:image/png;base64,([^"]+)"', page.text)
    require(len(logos)==2 and all(base64.b64decode(logo).startswith(b'\x89PNG') for logo in logos), 'Consent logos unavailable')
    require('<style>' in page.text and '.sa-dialog' in page.text, 'Consent styles unavailable')
    canceled = session.post(admin, params=params, data=form_data(siteagent_nonce=form(),cancel_oauth='1',request_digest=digest[1]),allow_redirects=False)
    require(canceled.status_code == 303, 'Cancel must return to the client')
    expected_query = dict(parse_qs(urlparse(public['redirect_uri']).query),
                          iss=[ROOT+'/siteagent'], error=['access_denied'], state=[state])
    require(parse_qs(urlparse(canceled.headers['Location']).query) == expected_query, 'Cancel callback failed')
    require('name="m1_approve_oauth"' not in session.get(admin,params=params).text, 'Canceled request still pending')
    def connect():
        verifier = secrets.token_urlsafe(48)
        state = secrets.token_urlsafe(24)
        challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')
        authorize = dict(public, response_type='code', code_challenge_method='S256', code_challenge=challenge, state=state)
        session.get(metadata['authorization_endpoint'], params=authorize)
        page = session.get(admin,params=params)
        digest = re.search(r'name="m1_request_digest" value="([a-f0-9]+)"',page.text)
        require(digest, 'Second consent request unavailable')

        response = session.post(admin,params=params,data=form_data(siteagent_nonce=form(),approve_oauth='1',duration_hours='37',request_digest=digest[1]),allow_redirects=False)
        require(response.status_code == 303, 'Consent must return to the client')
        target = response.headers['Location']
        expected = urlparse(public['redirect_uri'])
        actual = urlparse(target)
        require(actual._replace(query='') == expected._replace(query=''), 'Incorrect callback destination')
        callback = parse_qs(actual.query)
        for key, value in parse_qsl(expected.query):
            require(callback[key] == [value], 'Callback lost a registered query parameter')
        require(callback['state']==[state], 'OAuth state changed')
        grant = dict(public, grant_type='authorization_code',code=callback['code'][0],code_verifier=verifier)
        token_url = metadata['token_endpoint']
        require(requests.post(token_url,data=dict(grant,code_verifier='a'*48)).status_code==400,'Invalid verifier accepted')
        if client_mode:
            other_uri = 'https://other.example.net/redirect'
            require(requests.post(token_url,data=dict(grant,redirect_uri=other_uri)).status_code==400,
                    'Token exchanged for a different callback')
            require(requests.post(token_url,data=dict(grant,client_id=registered_ids[-1])).status_code==400,
                    'Token exchanged by a different client')
        response = requests.post(token_url,data=grant)
        require(response.status_code==200,'Token exchange failed: HTTP '+str(response.status_code))
        require(response.json().get('expires_in')==37*3600, 'Grant lifetime differs from consent')
        headers={'Authorization':'Bearer '+response.json()['access_token'],'Accept':'application/json, text/event-stream'}
        require(requests.post(token_url,data=grant).status_code==400,'OAuth code reused')
        return headers
    headers = connect()
    print('OAuth discovery, consent, PKCE exchange and replay rejection passed.',flush=True)
    agent=requests.Session()
    def rpc(method,params=None):
        response=agent.post(MCP,headers=headers,json={'jsonrpc':'2.0','id':1,'method':method,'params':params or {}},timeout=20)
        require(response.status_code==200,'HTTP '+str(response.status_code))
        if not response.text.lstrip().startswith('{'):
            raise RuntimeError(f"Unexpected {response.headers.get('Content-Type')} from {urlparse(response.url).path}, prefix {response.text[:100]!r}")
        data=response.json()
        require('result' in data, str(data.get('error')))
        return data['result']
    def call(tool,args):
        result=rpc('tools/call',{'name':tool,'arguments':args})
        require(not result.get('isError'),result['content'][0]['text'])
        return json.loads(result['content'][0]['text'])['value']
    require(rpc('initialize',{'protocolVersion':'2025-03-26'})['protocolVersion']=='2025-03-26','Handshake failed')
    print('Native login, token issue and MCP initialize passed.',flush=True)
    connected = session.get(admin,params=params).text
    require('<strong>Connected</strong>' in connected and ' UTC' in connected and 'name="m1_disconnect"' in connected, 'Missing connection details')
    require('name="issue"' not in connected and 'Replace token' not in connected, 'Manual issuance still visible')
    previous_headers = headers.copy()
    disconnected = session.post(admin,params=params,data=form_data(siteagent_nonce=form(),disconnect='1'))
    require('<strong>Disconnected</strong>' in disconnected.text and 'name="m1_disconnect"' not in disconnected.text, 'Disconnect status incorrect')
    require(requests.post(MCP,headers=previous_headers,json={}).status_code==401,'Disconnected token accepted')
    headers = connect()
    require(rpc('initialize',{'protocolVersion':'2025-03-26'})['protocolVersion']=='2025-03-26','Reconnect handshake failed')
    rpc('tools/list')
    require(requests.post(MCP,headers=previous_headers,json={}).status_code==401,'Reconnect revived old grant')
    require('<strong>Connected</strong>' in session.get(admin,params=params).text,'Reconnected status missing')
    print('Admin status, expiry, disconnect and fresh OAuth reconnect passed.',flush=True)
    denied=rpc('tools/call',{'name':'pages_get','arguments':{'id':1}})
    require(denied.get('isError'), 'Unowned page unexpectedly available')
    print('Unowned page denied.',flush=True)
    names=[t['name'] for t in rpc('tools/list')['tools']]
    if client_mode or '--oauth-smoke' in sys.argv:
        saved = manage('selection-backup')
        try:
            manage('selection-restore', json.dumps(json.dumps(['tool/pages_list'])))
            names = [tool['name'] for tool in rpc('tools/list')['tools']]
            require('pages_list' in names, 'No page listing tool available to the test account')
            require({int(row['content_id']) for row in call('pages_list', {})} == {records['page']},
                    'The OAuth grant listed unexpected pages')
        finally:
            manage('selection-restore', saved)
            require(manage('selection-backup') == saved, 'SiteAgent selection was not restored')
        manage('remove-access')
        revoked = requests.post(MCP, headers=headers, json={'jsonrpc':'2.0','id':1,'method':'tools/list'})
        require(revoked.status_code==403, 'MCP access survived removal of Use SiteAgent')
        print('OAuth grant reached the read-only tool and was denied when Use SiteAgent was removed.', flush=True)
        raise SystemExit(0)
    if '--oauth-lifetime' in sys.argv:
        session.get(ROOT+'/admin/logout.php', params={'__c':params['__c']})
        require(urlparse(session.get(admin,params=params).url).path.endswith('/login.php'),'Admin session still active')
        require(isinstance(call('settings_get',{}),str),'Settings read after logout failed')
        manage('hide-provider')
        require(rpc('tools/call',{'name':'settings_get','arguments':{}}).get('isError'),'Permission removal ignored')
        rpc('ping')
        manage('remove-access')
        require(requests.post(MCP,headers=headers,json={}).status_code==403,'Group access removal ignored')
        print('Same OAuth grant survived CMSMS logout and enforced subsequent permission removal.')
        raise SystemExit(0)
    inventory = call('module_commands',{})
    core={cmd['name'] for cmd in inventory['modules']['CMSCLI']}
    require({'site-down','site-up','site-info','config-set','config-get','site-checksum-generate','site-checksum-verify','cache-clear','template-list','db-dump','db-import','db-reset'} <= core,'Incomplete CMSCLI inventory')
    print(f'{len(core)} installed CMSCLI built-ins discovered.',flush=True)
    # Discovered provider commands are off until ticked, so they are checked after the selection is saved below.
    parent = records['page']
    create = {'title':'Integration test','alias':name+'_child','parent_id':parent,'body_text':'First body'}
    def denied_tool(tool,args):
        require(rpc('tools/call',{'name':tool,'arguments':args}).get('isError'),tool+' unexpectedly allowed')
    denied_tool('pages_create',create)
    manage('grant-create')
    denied_tool('pages_create',dict(create,parent_id=1))
    denied_tool('pages_create',{k:v for k,v in create.items() if k!='parent_id'})
    initial = call('pages_list',{})
    require({int(row['content_id']) for row in initial}=={parent},'Listing leaked unrelated pages')
    child = call('pages_create',create)
    require(child['owner_id']==int(headers['Authorization'].removeprefix('Bearer ').split('.')[0]) and not child['active'],'Incorrect creator or visibility')
    denied_tool('pages_create',create)
    listed = call('pages_list',{'parent_id':parent})
    require([int(row['content_id']) for row in listed]==[child['id']],'Created page missing from list')
    saved = call('pages_read',{'id':child['id']})
    require(saved['body_html']=='First body' and saved['parent_id']==parent,'Create did not persist')
    edit={'id':child['id'],'revision':saved['revision'],'title':'Updated title','body_text':'Second body'}
    denied_tool('pages_edit',dict(edit,id=1))
    call('pages_edit',edit)
    denied_tool('pages_edit',edit)
    saved=call('pages_read',{'id':child['id']})
    require(saved['title']=='Updated title' and saved['body_html']=='Second body','Edit did not persist')
    print('CMSCLI page listing, creation, editing, ownership, permission changes and conflict checks passed.',flush=True)
    for area in ('pages','settings'):
        args={'id':records['page']} if area!='settings' else {}
        require(area+'_update' in names,'Missing '+area+' tool')
        original=call(area+'_get',args)
        edited='Site Agent '+name
        try:
            call(area+'_update',dict(args,expected=original,value=edited))
            require(call(area+'_get',args)==edited,area+' did not persist')
            stale=rpc('tools/call',{'name':area+'_update','arguments':dict(args,expected=original,value=original)})
            require(stale.get('isError'),area+' accepted a stale write')
        finally:
            if call(area+'_get',args)==edited:
                call(area+'_update',dict(args,expected=edited,value=original))
        require(call(area+'_get',args)==original,area+' restoration failed')
        print(area+' write, independent read and restore passed.',flush=True)
    call_site_name=call('settings_get',{})
    previous=manage('selection-backup')
    try:
        page=session.get(admin,params=params).text
        require(all(f'<legend>{subject}</legend>' in page for subject in ('Pages','Routes','Preferences','Jobs','Logs','Modules','Users')),'Missing module groups')
        keys=re.findall(r'name="commands\[\]" value="([^"]+)"',page)
        require(keys and all(k.startswith(('run/','tool/')) for k in keys) and 'Discovery only' not in page,'Non-executable checkbox')
        for key in ('db-dump','event-list','udt-list','gcb-list'):
            require('run/CMSCLI/'+key in keys,'Missing executable '+key)
        def save_selection(chosen):
            current=session.get(admin,params=params).text
            data={'siteagent_nonce':re.search(r'name="m1_siteagent_nonce" value="([^"]+)"',current)[1],
                  'selection_revision':re.search(r'name="selection_revision" value="([^"]+)"',current)[1],
                  'save_commands':'1','selection_complete':'1','commands[]':chosen}
            require('Command selection saved.' in session.post(admin,params=params,data=data).text,'Settings save failed')
        # Pick any discovered sibling provider from the page itself. Names are not known to this test.
        provider_keys=[k for k in keys if k.startswith('run/') and not k.startswith('run/CMSCLI/')]
        sample=read_cmd=write_cmd=None
        if provider_keys:
            sample=provider_keys[0].split('/')[1]
            mine=[k.split('/')[2] for k in provider_keys if k.split('/')[1]==sample]
            safe=[c for c in mine if not re.search(r'(^|-)(delete|remove|del)(-|$)',c)]
            read_cmd=next((c for c in safe if re.search(r'(list|get|info|show)$',c)),safe[0] if safe else None)
            write_cmd=next((c for c in safe if c!=read_cmd),None)
            if not (read_cmd and write_cmd): sample=None
            else:
                for c in (read_cmd,write_cmd):
                    ticked=re.search(r'value="run/'+re.escape(sample)+'/'+re.escape(c)+r'"[^>]*checked',page)
                    if not ticked:
                        require(c not in names,'Discovered command exposed before an administrator ticked it')
                        denied_tool(c,{})
        base_keys=['run/CMSCLI/db-dump','run/CMSCLI/site-info','run/CMSCLI/config-get','run/CMSCLI/config-set','run/CMSCLI/template-list','tool/module_commands']
        base_keys.extend('run/CMSCLI/'+cmd for cmd in ['route-list','pref-get','jobs-list','log-list','module-list','user-list'])
        save_selection(base_keys+(['run/'+sample+'/'+read_cmd,'run/'+sample+'/'+write_cmd] if sample else []))
        require({t['name'] for t in rpc('tools/list')['tools']}=={'route-list','pref-get','log-list','site-info','config-get','module_commands',*([read_cmd,write_cmd] if sample else [])},'Wrong enabled MCP tools')
        denied_tool('db-dump',{})
        for cmd in ('module-list','jobs-list','user-list'):
            denied_tool(cmd,{})
        manage('grant-subjects')
        denied_tool('db-dump',{'file':'output.sql'})
        receipt=call('db-dump',{})
        backup=Path(receipt['server_path'])
        require(re.fullmatch(r'\d{8}-\d{6}-[a-f0-9]{16}\.sql',backup.name) and backup.parent.parent==Path('/tmp') and backup.parent.name.startswith('siteagent-'),'Unexpected backup location')
        try:
            require(backup.stat().st_size==receipt['bytes'] and receipt['bytes']>0 and backup.stat().st_mode & 0o077==0,'Invalid backup receipt or permissions')
            with backup.open('rb') as stream:
                require(any(line.startswith(b'CREATE TABLE ') for line in stream),'Missing table definitions')
        finally:
            backup.unlink()
        print('Authorized server-side backup verified and test file removed.',flush=True)
        require(name in call('user-list',{'brief':True}),'Missing test user')
        require('SiteAgent' in call('module-list',{'brief':True}),'Missing installed module')
        call('jobs-list',{'brief':True})
        call('route-list',{'brief':True})
        call('log-list',{'limit':'2','brief':True})
        require(call('pref-get',{'name':'sitename'})==call_site_name,'Wrong site name')
        denied_tool('pref-get',{'name':'sitemask'})
        print('All six subject groups, MCP calls and permission checks passed.',flush=True)
        # Discovered sibling commands: off by default, runnable only while ticked, denied by name otherwise.
        if sample:
            tools_now={t['name']:t for t in rpc('tools/list')['tools']}
            require(read_cmd in tools_now and write_cmd in tools_now,'Ticked provider commands missing from tools/list')
            require('confirm' not in tools_now[read_cmd]['inputSchema'].get('properties',{}),'Unexpected confirm argument')
            if not tools_now[read_cmd]['inputSchema'].get('required'):
                call(read_cmd,{})
            listed={cmd['name'] for cmd in call('module_commands',{})['modules'].get(sample,[])}
            require({read_cmd,write_cmd} <= listed,'Ticked commands missing from the inventory')
            denied_tool(read_cmd,{'no-such-argument':'x'})
            save_selection([k for k in base_keys])
            require(read_cmd not in {t['name'] for t in rpc('tools/list')['tools']},'Unticked command still listed')
            denied_tool(read_cmd,{})
            denied_tool(write_cmd,{})
            require(sample not in call('module_commands',{})['modules'],'Unticked provider still in the inventory')
            print('Provider commands ran only while ticked.',flush=True)
        require('Schema Version' in call('site-info',{}),'Missing site information')
        require(call('config-get',{'var':'root_url'})==ROOT,'Incorrect config-get value')
        denied_tool('config-get',{'var':'db_password'})
        denied_tool('config-set',{'var':'db_prefix','value':'test_'})
        denied_tool('template-list',{})
        visible=call('module_commands',{})['modules']
        print('Selection-gated provider discovery, default-off, direct denial and unticking passed.',flush=True)
        print('Module-grouped settings, saved selection, direct denial and filtered inventory passed.',flush=True)
    finally:
        subprocess.run(['php8.3',fixture,'selection-restore',name],input=previous,text=True,check=True)
    require(requests.post(MCP,headers=headers,json={'jsonrpc':'2.0','id':1,'method':'tools/list'}).status_code in (200,401),'Unexpected status after selection restore')
    session.post(admin,params=params,data=form_data(siteagent_nonce=form(),disconnect='1'))
    require(requests.post(MCP,headers=headers,json={}).status_code==401,'Revocation failed')
    print('Revoked token rejected.',flush=True)
finally:
    try:
        if registered_ids:
            manage('oauth-clients-cleanup', json.dumps(registered_ids))
    finally:
        manage('cleanup')
