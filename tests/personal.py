"""Local OAuth + MCP regression for #1 and #6. Run with system Python, requests and bs4."""
import base64
import hashlib
import json
from pathlib import Path
import secrets
import subprocess
from urllib.parse import parse_qs, urlparse

from bs4 import BeautifulSoup
import requests

ROOT = 'https://cmsmadesimple.local'
ADMIN = ROOT + '/admin/moduleinterface.php'
MCP = ROOT + '/siteagent/mcp'
PRODUCTS = 'lisemyproducts_lise-item-list'
ARTICLES = 'lisetestarticles_lise-item-list'
PRODUCT_KEY = 'run/LISEMyProducts/' + PRODUCTS
ARTICLE_KEY = 'run/LISETestArticles/' + ARTICLES
SITE = ['tool/pages_list', 'tool/pages_read', 'tool/pages_create', 'tool/module_commands',
        'run/CMSCLI/site-info', PRODUCT_KEY, ARTICLE_KEY]


class Account:
    def __init__(self, admin=False):
        self.name = 'sa_test_' + secrets.token_hex(6)
        self.records = json.loads(self.fixture('create-admin' if admin else 'create'))

    def fixture(self, action, data=None):
        return subprocess.check_output(['php8.3', Path(__file__).with_name('fixture.php'), action, self.name],
                                       input=data, text=True)

    def admin(self):
        page = self.session.get(ADMIN, params=self.params, timeout=15)
        page.raise_for_status()
        return BeautifulSoup(page.content, 'html.parser')

    def connect(self, client=None):
        self.session = requests.Session()
        verifier = secrets.token_urlsafe(48)
        challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')
        client = client or dict(client_id='siteagent-local', redirect_uri='http://127.0.0.1:49152/callback', resource=MCP)
        self.session.get(ROOT + '/siteagent/authorize', params=dict(client, code_challenge_method='S256',
                         code_challenge=challenge, response_type='code', state=secrets.token_urlsafe(24)), timeout=15)
        self.session.post(ROOT + '/admin/login.php', data=dict(username=self.name, password=self.records['password'],
                          loginsubmit='1'), allow_redirects=False, timeout=15)
        home = self.session.get(ROOT + '/admin/', timeout=15)
        link = BeautifulSoup(home.content, 'html.parser').select_one('a[href*="__c="]')
        self.params = {'mact': 'SiteAgent,m1_,defaultadmin,0', '__c': parse_qs(urlparse(link['href']).query)['__c'][0]}
        consent = self.admin()
        fields = {i['name']: i['value'] for i in consent.select('input[type=hidden][name^="m1_"]')}
        fields.update(m1_approve_oauth='1', m1_duration_hours='1')
        redirect = self.session.post(ADMIN, params=self.params, data=fields, allow_redirects=False, timeout=15)
        assert redirect.status_code == 303
        code = parse_qs(urlparse(redirect.headers['Location']).query)['code'][0]
        self.token = requests.post(ROOT + '/siteagent/token', data=dict(client, grant_type='authorization_code',
                                   code=code, code_verifier=verifier), timeout=15).json()['access_token']
        self.uid = self.token.split('.')[0]

    def form(self, button='save_personal'):
        return self.admin().find('input', attrs={'name': 'm1_' + button}).find_parent('form')

    def save(self, keys, button='save_personal', target=None, form=None):
        form = form or self.form(button)
        data = {i['name']: i['value'] for i in form.select('input[type=hidden][name^="m1_"]')}
        data['m1_' + button] = '1'
        data['m1_commands[]'] = keys
        if target:
            data['m1_user_id'] = target
        response = self.session.post(ADMIN, params=self.params, data=data, timeout=15)
        response.raise_for_status()
        return response.text

    def rpc(self, method, **params):
        return requests.post(MCP, headers={'Authorization': 'Bearer ' + self.token}, timeout=15,
                             json=dict(jsonrpc='2.0', id=1, method=method, params=params)).json()['result']

    def tools(self):
        return {t['name']: t['inputSchema'] for t in self.rpc('tools/list')['tools']}

    def call(self, tool, args=None, denied=False):
        result = self.rpc('tools/call', name=tool, arguments=args or {})
        assert bool(result.get('isError')) == denied, (tool, result.get('isError'), result.get('structuredContent', {}).get('error'))
        return result['structuredContent']['error'] if denied else result['structuredContent']['result']['value']


def group_form(admin, gid):
    picker = admin.form('choose_group')
    assert picker.select_one(f'option[value="{gid}"]')
    nonce = picker.select_one('input[name=m1_siteagent_nonce]')['value']
    response = admin.session.post(ADMIN, params=admin.params, timeout=15,
        data=dict(m1_siteagent_nonce=nonce, m1_policy_group=gid, m1_choose_group='1'))
    response.raise_for_status()
    form = BeautifulSoup(response.content, 'html.parser').select_one('input[name=m1_save_commands]').find_parent('form')
    assert form.select_one('input[name=m1_policy_group]')['value'] == str(gid)
    return form


def check_groups(admin, editor):
    gid = editor.records['group']
    assert admin.admin().select_one('input[name=m1_save_media]')
    assert not admin.form('choose_group').select_one('option[value="1"]')
    assert not editor.admin().select('input[name=m1_save_media], input[name=m1_choose_group]')
    original = editor.tools()
    policy = editor.fixture('selection-backup')
    stale = editor.form()
    selected = ['tool/pages_list', 'tool/module_commands', ARTICLE_KEY]
    assert 'Group commands saved.' in admin.save(selected, 'save_commands', form=group_form(admin, gid))
    assert set(editor.tools()) == {'pages_list', 'module_commands', ARTICLES}
    assert set(editor.call('module_commands')['modules']) == {'LISETestArticles'}
    editor.call(PRODUCTS, denied=True)
    editor.call('pages_create', denied=True)
    editor.save([], form=stale)
    assert 'pages_list' in editor.tools()
    assert {i['value'] for i in editor.form().select('input[checked]')} == set(selected)
    editor.save(['tool/pages_create'])
    assert 'pages_list' in editor.tools()
    forged = editor.form()
    forged.select_one('input[name=m1_selection_revision]')['name'] = 'm1_policy_group'
    forged.select_one('input[name=m1_policy_group]')['value'] = str(gid)
    editor.save([], 'save_commands', form=forged)
    assert 'pages_list' in editor.tools()
    admin.save(['tool/pages_delete'], 'save_commands', form=group_form(admin, gid))
    assert set(editor.tools()) == {'pages_list', 'module_commands', ARTICLES}
    admin.save([], 'save_commands', form=group_form(admin, admin.records['group']))
    assert 'pages_create' in admin.tools()
    admin.save(['tool/pages_read'])
    assert set(admin.tools()) == {'pages_read'} and 'pages_list' in editor.tools()
    admin.save([], 'inherit_commands')
    editor.save(['tool/pages_list'])
    admin.save([], 'save_commands', form=group_form(admin, gid))
    assert not editor.tools()
    second = int(editor.fixture('second-group'))
    assert set(editor.tools()) == {'pages_list'}  # Personal list still applies to an inheriting group.
    admin.save(['tool/pages_read'], 'save_commands', form=group_form(admin, second))
    assert not editor.tools()
    editor.save([], 'inherit_commands')
    assert set(editor.tools()) == {'pages_read'}
    admin.save(['tool/pages_list'], 'save_commands', form=group_form(admin, gid))
    assert set(editor.tools()) == {'pages_list', 'pages_read'}
    editor.fixture('deactivate-second')
    assert set(editor.tools()) == {'pages_list'}
    admin.save([], 'inherit_group', form=group_form(admin, gid))
    assert editor.tools() == original and editor.fixture('selection-backup') == policy
    print('Group scope, administrator isolation, group union, inactive group, inheritance and direct calls passed.', flush=True)


def check(a, b, admin):
    for user in (a, b):
        user.fixture('personal-grant')
        user.connect()
    assert not a.admin().select('input[name=m1_save_commands],input[name=m1_save_media]')
    admin.connect()
    check_groups(admin, b)
    assert a.tools() == b.tools()
    site_before = a.fixture('selection-backup')
    schema = b.tools()['pages_create']
    assert schema['required'] == ['title'] and 'alias' not in schema['properties']
    assert 'body_html' not in schema['properties']
    args = dict(title=b.name + '_child', parent_id=b.records['page'], body_text='Fixture body')
    assert b.call('pages_create', dict(args, alias='forbidden'), True)['details']['unknown'] == ['alias']
    assert b.call('pages_create', {}, True)['details']['missing'] == ['title']
    b.call('pages_create', dict(args, parent_id=a.records['page']), True)
    b.call('pages_create', dict(title=args['title']), True)
    child = b.call('pages_create', args)
    assert child['alias'] and not child['active'] and child['owner_id'] == int(b.uid)
    assert b.call('pages_read', {'id': child['id']})['body_html'] == 'Fixture body'
    print('Restricted editor, generated alias, parent checks and persisted content passed.', flush=True)

    assert {i['value'] for i in a.form().select('input[checked]')} == set(SITE)
    assert 'personal command selection was saved' in a.save(['tool/pages_list'], target=b.uid)
    assert set(a.tools()) == {'pages_list'} and 'pages_create' in b.tools()
    a.call('pages_read', {'id': a.records['page']}, True)
    a.call('site-info', denied=True)
    b.save(['tool/pages_create', 'tool/module_commands', ARTICLE_KEY, 'run/CMSCLI/site-info'])
    expected = {'pages_create', 'module_commands', ARTICLES, 'site-info'}
    assert set(b.tools()) == expected and set(a.tools()) == {'pages_list'}
    assert a.fixture('selection-backup') == site_before
    modules = b.call('module_commands')['modules']
    assert set(modules) == {'LISETestArticles', 'CMSCLI'}
    assert b.call('module_commands', {'module':'LISEMyProducts'})['modules'] == {}
    b.call(PRODUCTS, denied=True)
    b.call(ARTICLES)
    for user in (a, b):
        user.session.get(ROOT + '/admin/logout.php', params={'__c':user.params['__c']}, timeout=15)
        user.connect()
    assert set(a.tools()) == {'pages_list'} and set(b.tools()) == expected
    print('Independent saves, ignored submitted user ID, reconnect, LISE inventory and direct calls passed.', flush=True)

    b.fixture('personal-restrict')
    assert not b.admin().select('input[name=m1_save_commands]')
    b.save(['tool/pages_list'], button='save_commands', form=b.form())
    b.save(['tool/pages_delete'])
    assert set(b.tools()) == expected
    assert b.fixture('selection-backup') == site_before
    stale = b.form()
    admin.save([k for k in SITE if k != 'run/CMSCLI/site-info'], button='save_commands')
    assert 'site-info' not in b.tools()
    b.call('site-info', denied=True)
    b.save([], form=stale)
    assert 'pages_create' in b.tools()
    b.fixture('personal-revoke')
    assert set(b.tools()) == {'module_commands'}
    b.call('pages_create', args, True)
    b.call(ARTICLES, denied=True)
    assert b.call('module_commands')['modules'] == {}
    assert 'personal command selection was saved' in b.save([])
    b.connect()
    assert not b.tools()
    b.call('module_commands', denied=True)
    b.save([], button='inherit_commands')
    assert 'pages_list' in b.tools() and 'pages_create' not in b.tools()
    assert set(a.tools()) == {'pages_list'}
    a.fixture('media-grant')
    admin.save(SITE + ['tool/media_list'], button='save_commands')
    assert set(a.tools()) == {'pages_list'}
    a.call('media_list', denied=True)
    assert 'site-info' in b.tools()
    a.save(['tool/pages_create'])
    assert set(a.tools()) == {'pages_create'}
    assert 'alias' in a.tools()['pages_create']['required']
    a.call('pages_create', {'title':'Missing alias'}, True)
    print('Site policy, stale form, revoked permissions, empty list, inheritance and manager alias checks passed.')


if __name__ == "__main__":
    first = Account()
    try:
        second = Account()
        try:
            original = first.fixture('selection-backup')
            try:
                first.fixture('selection-restore', json.dumps(json.dumps(SITE)))
                administrator = Account(admin=True)
                try:
                    check(first, second, administrator)
                finally:
                    administrator.fixture('cleanup')
            finally:
                first.fixture('selection-restore', original)
                assert first.fixture('selection-backup') == original
        finally:
            second.fixture('cleanup')
    finally:
        first.fixture('cleanup')
