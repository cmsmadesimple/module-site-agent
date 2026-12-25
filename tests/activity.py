"""Run on a disposable cmsmadesimple.local with an empty SiteAgent log."""
from contextlib import ExitStack
from datetime import datetime, timezone
import base64
import hashlib
import json
import secrets
import subprocess
from urllib.parse import urljoin

from bs4 import BeautifulSoup
import requests

from personal import ADMIN, MCP, ROOT, Account


def admin(account, link=None, **options):
    params = {} if link else account.params.copy()
    params.update({'m1_log_' + name: value for name, value in options.items()})
    page = account.session.get(urljoin(ADMIN, link or ADMIN), params=params, timeout=15)
    page.raise_for_status()
    return BeautifulSoup(page.content, 'html.parser')


def settings(account, events, days=30, level='standard', revision=None):
    page = account.admin()
    if revision is None:
        revision = page.select_one('[name=m1_log_revision]')['value']
    form = page.select_one('[name=m1_save_personal]').find_parent('form')
    data = dict(m1_save_log=1, m1_log_complete=1, m1_log_days=days, m1_log_size=10,
                m1_siteagent_nonce=form.select_one('[name=m1_siteagent_nonce]')['value'])
    data['m1_log_revision'] = revision
    data['m1_log_events[]'] = events
    data['m1_log_level'] = level
    page = account.session.post(ADMIN, params=account.params, data=data, timeout=15)
    page.raise_for_status()
    return 'Log settings saved.' in page.text


def records(account):
    return json.loads(account.fixture('activity-list'))


def detailed(manager, editor):
    outcomes = ['success', 'denied', 'failed']
    assert all(not row['changes_json'] for row in records(editor) + records(manager))
    assert not settings(manager, outcomes, level='invalid')
    manager.call('pages_update', dict(id=manager.records['page'], expected=manager.name, value='Services'))
    assert settings(manager, outcomes, level='detailed')
    assert manager.admin().select_one('[name=m1_log_level][value=detailed][checked]')
    page = manager.records['page']
    start = manager.call('pages_read', {'id': page})
    assert not records(manager)[-1]['changes_json']
    html = '<p>Private copy for audit test</p>'
    title = 'Services and Consulting'
    update = dict(id=page, revision=start['revision'], title=title, body_html=html, show_in_menu=True)
    saved = manager.call('pages_edit', update)
    row = records(manager)[-1]
    changes = json.loads(row['changes_json'])
    assert changes['title'] == [start['title'], title]
    assert changes['show_in_menu'] == [False, True]
    assert changes['body_html_chars'] == [len(start['body_html']), len(saved['body_html'])]
    assert changes['revision'] == [start['revision'][:12], saved['revision'][:12]]
    assert 'Private copy' not in str(row) and start['revision'] not in str(row)
    entry = admin(manager, id=row['id'])
    assert title in entry.select_one('#sa-changes').get_text()
    assert title not in entry.select_one('#sa-summary').get_text()
    assert 'Private copy' not in entry.get_text()
    assert not admin(editor, entry.select_one('#sa-link')['value']).select_one('#sa-changes')
    manager.call('pages_edit', update, denied=True)
    assert not records(manager)[-1]['changes_json']
    editor.call('pages_delete', {'id':page}, denied=True)
    assert not records(editor)[-1]['changes_json']
    manager.call('pages_update', dict(id=page, expected=title, value=title))
    assert not records(manager)[-1]['changes_json']
    manager.call('pages_update', dict(id=page, expected=title, value='Consulting'))
    assert json.loads(records(manager)[-1]['changes_json'])['title'] == [title, 'Consulting']
    manager.call('pages_update', dict(id=page, expected='Consulting', value='secret_token_123'))
    assert 'secret_token_123' not in str(records(manager))
    child = manager.call('pages_create', dict(parent_id=page,title='Example child',
                         alias=manager.name + '_child',body_text='Hidden draft'))
    assert json.loads(records(manager)[-1]['changes_json']) == {'record_id':[None,child['id']]}
    fresh = manager.call('pages_read', {'id':child['id']})
    manager.call('pages_delete', dict(id=child['id'], revision=fresh['revision']))
    assert json.loads(records(manager)[-1]['changes_json'])['record_id'] == [child['id'],None]
    assert 'Hidden draft' not in str(records(manager))
    print('Detailed creation, edit, deletion, revisions, safe summaries and rejected changes passed.')

    data = subprocess.check_output(['php8.3','-r','imagepng(imagecreatetruecolor(5,5));'])
    filename = 'demo-' + ''.join(secrets.choice('abcdefghijkmnpqrstuvwxyz') for _ in range(10)) + '.png'
    encoded = base64.b64encode(data).decode()
    for tool in ['media_upload','media_upload_image']:
        request = {'data_base64':encoded, ('filename' if tool=='media_upload_image' else 'path'):filename}
        if tool == 'media_upload':
            chunk = dict(path=filename,total_bytes=len(data),source_sha256=hashlib.sha256(data).hexdigest())
            manager.call(tool, dict(chunk,offset=0,data_base64=base64.b64encode(data[:24]).decode()))
            assert not records(manager)[-1]['changes_json']
            request = dict(chunk,offset=24,data_base64=base64.b64encode(data[24:]).decode())
        result = manager.call(tool,request)
        try:
            if tool=='media_upload_image':
                assert list(result) == ['url']
            row = records(manager)[-1]
            details = json.loads(row['changes_json'])
            assert details['filename'] == [None,filename]
            assert details['file_type'] == [None,'image/png']
            assert details['file_bytes'][1] > 0 and encoded not in str(row)
            if tool=='media_upload':
                target = 'new-' + filename
                manager.call('media_move',dict(path=filename,destination=target,expected=result['sha256'],confirm=True))
                original, filename = filename, target
                assert json.loads(records(manager)[-1]['changes_json'])['filename'] == [original,filename]
        finally:
            media = manager.call('media_info', {'path':filename})
            manager.call('media_delete', dict(path=filename, expected=media['sha256'], confirm=True))
        assert details['file_bytes'][1] == media['bytes']
        assert json.loads(records(manager)[-1]['changes_json'])['filename'] == [filename,None]
    assert all(len((r['changes_json'] or '').encode()) <= 2048 for r in records(manager))
    assert settings(manager, outcomes, level='standard')
    manager.call('pages_update', dict(id=page, expected='secret_token_123', value=manager.name))
    assert not records(manager)[-1]['changes_json']
    print('Completed uploads, legacy output, file metadata, byte limit and opt-out passed.')


def exercise(first, second, manager):
    for account in [first, second, manager]:
        account.connect()
        assert 'pages_get' in account.tools()
    assert manager.admin().select_one('[name=m1_save_log]')
    assert manager.admin().select_one('[name=m1_log_level][value=standard][checked]')
    assert not first.admin().select_one('[name=m1_save_log]')
    original = manager.admin().select_one('[name=m1_log_revision]')['value']
    assert not settings(first, [], revision=original)
    assert not settings(manager, [], days=0)
    assert settings(manager, ['success', 'denied', 'failed'])
    assert not settings(manager, [], revision=original)
    secret = 'never_log_this_secret'
    for account in [first, second]:
        page = account.records['page']
        account.call('pages_get', {'id': page})
        account.call('pages_delete', {'id': page, 'revision': secret}, denied=True)
        account.call('pages_edit', {'id': page, 'body_text': secret}, denied=True)
        events = records(account)
        assert [r['outcome'] for r in events] == ['success','denied','failed']
        assert all(r['username'] == account.name and r['client_label'].startswith('Local #') for r in events)
        assert events[0]['target'] == 'Page #' + str(page)
        assert events[1]['command_name'] == 'pages_delete'
        assert events[2]['fields_used'] == 'body_text'
        assert secret not in str(events) and account.token not in str(events)
        assert account.admin().select_one('#sa-activity').get_text().count(account.name) == 3
    page = first.records['page']
    first.call('pages_update', {'id': page, 'expected': first.name, 'value': secret})
    assert first.call('pages_get', {'id': page}) == secret
    first.call('pages_update', {'id': page, 'expected': secret, 'value': first.name})
    first.call(secret, {'password': secret, 'user_id': manager.uid}, denied=True)
    assert records(first)[-1]['command_name'] == 'unknown'
    assert secret not in str(records(first))
    assert requests.post(MCP, json={}, headers={'Authorization': 'Bearer ' + first.uid + '.' + 'a'*64},
                         timeout=15).status_code == 401
    assert len(records(first)) == 7
    print('Authenticated reads, writes, failures, denials, invalid bearer and private fields passed.')

    scope = admin(manager)
    users = scope.select_one('select[name=m1_log_user]')
    assert users.find('option', value='0').get_text() == 'All users'
    assert manager.name in users.find('option', value=str(manager.uid)).get_text()
    assert 'No matching activity' in admin(manager, user=manager.uid).get_text()
    assert all(a.name in scope.select_one('#sa-activity').get_text() for a in [first, second])
    forged = admin(second, scope='all', user=first.uid)
    assert not forged.select_one('[name=m1_log_user]')
    assert first.name not in forged.get_text() and '3 entries' in forged.get_text()
    entry = admin(first, id=records(first)[2]['id'])
    summary = entry.select_one('#sa-summary').get_text()
    assert all(item in summary for item in [first.name, 'Failed', 'pages_edit', 'body_text', 'Page #'])
    assert secret not in summary
    link = entry.select_one('#sa-link')['value']
    assert '__c' not in link and first.params['__c'] not in link
    assert 'This entry is unavailable' in admin(second, link).get_text()
    assert admin(manager, link).select_one('#sa-summary').get_text() == summary
    session = requests.Session()
    login = session.get(link, timeout=15)
    assert login.url.split('?')[0].endswith('/login.php')
    opened = session.post(login.url, data=dict(username=first.name, password=first.records['password'],
                          loginsubmit='1'), timeout=15)
    assert BeautifulSoup(opened.content, 'html.parser').select_one('#sa-summary').get_text()==summary
    assert 'Edit a page' in summary
    assert admin(manager, link).select_one('#page_tabs #activity.active')
    second.fixture('activity-review')
    assert admin(second, link).select_one('#sa-summary').get_text() == summary
    current = manager.admin().select_one('[name=m1_log_revision]')['value']
    assert not settings(second, [], revision=current)
    second.fixture('activity-revoke')
    assert 'This entry is unavailable' in admin(second, link).get_text()
    print('Personal scope, admin scope, direct links, permission revocation and settings controls passed.')

    for _ in range(10):
        first.call('pages_get', {'id': page})
    today = datetime.now(timezone.utc).date().isoformat()
    query = {'scope':'all', 'user':first.uid, 'provider':'SiteAgent', 'command_name':'pages_get',
             'client_label':records(first)[0]['client_label'], 'outcome':'success', 'from':today, 'to':today}
    listing = admin(manager, **query)
    for field in ('provider', 'command_name', 'client_label'):
        select = listing.select_one(f'select[name=m1_log_{field}]')
        assert select.select_one('option[selected]')['value'] == query[field]
    assert listing.select_one('#sa-view-filter:not([checked])')
    assert listing.select_one('.sa-filter-applied')
    cleared = admin(manager, listing.select_one('.sa-filter-reset')['href'])
    assert not cleared.select_one('[name=m1_log_user] option[selected]')
    assert not cleared.select_one('.sa-filter-applied')
    for field in ('provider', 'command_name', 'client_label'):
        options = cleared.select(f'select[name=m1_log_{field}] option')
        assert query[field] in [option['value'] for option in options]
    assert 'Page 1 of 2 (12 entries)' in listing.get_text()
    assert len(listing.select('#sa-activity tbody tr')) == 10
    last = admin(manager, listing.find('a', string='Next')['href'])
    assert 'Page 2 of 2 (12 entries)' in last.get_text()
    detail = admin(manager, last.select_one('#sa-activity a[href*="m1_log_id="]')['href'])
    back = admin(manager, detail.find('a', string='Back to audit log')['href'])
    assert back.select_one('.sa-filter-applied')
    assert 'Page 2 of 2 (12 entries)' in back.get_text()
    assert second.name not in back.select_one('#sa-activity').get_text()
    assert 'No matching activity' in admin(manager, scope='all', to='2001-01-01').get_text()
    print('Combined filters, counts and pagination through details passed.')

    manager.call('news-list', {'limit':'1'})
    manager.call('site-info')
    assert [row['provider'] for row in records(manager)] == ['News','CMSCLI']
    manager.connect(dict(client_id='siteagent-chatgpt',
                         redirect_uri='https://chatgpt.com/connector_platform_oauth_redirect',resource=MCP))
    manager.call('pages_list')
    assert records(manager)[-1]['client_label'].startswith('ChatGPT #')
    callback = 'https://claude.ai/api/mcp/auth_callback'
    registration = requests.post(ROOT + '/siteagent/register', timeout=15, json=dict(
        redirect_uris=[callback], client_name=secret, token_endpoint_auth_method='none')).json()
    client_id = registration['client_id']
    try:
        manager.connect(dict(client_id=client_id,redirect_uri=callback,resource=MCP))
        manager.call('pages_list')
        assert records(manager)[-1]['client_label'].startswith('Claude #')
        assert secret not in str(records(manager)) and client_id not in str(records(manager))
        selected = admin(manager, manager.admin().select_one('a[href*="m1_log_client_label=Claude"]')['href'])
        assert 'ChatGPT #' not in selected.select_one('#sa-activity').get_text()
        manager.fixture('activity-legacy')
        manager.call('pages_list')
        assert records(manager)[-1]['client_label'] == 'MCP'
    finally:
        manager.fixture('oauth-clients-cleanup', json.dumps([client_id]))
    print('News, built-in commands, distinct OAuth client labels and legacy grants passed.')
    detailed(manager, first)
    second.fixture('activity-age')
    assert settings(manager, ['failed'], days=1, level='basic')
    assert not records(second)
    second.call('pages_list')
    second.call('pages_delete', denied=True)
    second.call('pages_edit', {'id': second.records['page'], 'body_text':secret}, denied=True)
    rows=records(second)
    assert len(rows)==1 and rows[0]['outcome']=='failed'
    assert not rows[0]['target'] and not rows[0]['fields_used']
    assert settings(manager, [])
    second.call('pages_edit', denied=True)
    assert len(records(second))==1
    print('Retention, event selection, minimal detail and recording disabled passed.')


if __name__ == '__main__':
    with ExitStack() as cleanup:
        accounts = []
        for is_admin in [False,False,True]:
            account = Account(admin=is_admin)
            cleanup.callback(account.fixture, 'cleanup')
            accounts.append(account)
        cleanup.callback(account.fixture,'activity-restore',account.fixture('activity-backup'))
        cleanup.callback(account.fixture,'selection-restore',account.fixture('selection-backup'))
        keys=['tool/pages_'+name for name in ['list','get','update','edit','read']]
        keys += ['run/News/news-list','run/CMSCLI/site-info','tool/pages_create','tool/pages_delete',
                 'tool/media_upload','tool/media_upload_image','tool/media_info','tool/media_delete','tool/media_move']
        account.fixture('selection-restore',json.dumps(json.dumps(keys)))
        exercise(*accounts)
