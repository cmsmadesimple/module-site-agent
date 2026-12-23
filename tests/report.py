"""Verify the authenticated, inline workflows from the SiteAgent 0.5.1 report."""
import json
from pathlib import Path
import secrets
import subprocess
import requests

name = 'sa_test_' + secrets.token_hex(6)
fixture = Path(__file__).with_name('fixture.php')


def manage(action, data=None):
    return subprocess.check_output(['php8.3', fixture, action, name], input=data, text=True)


def rpc(method, params):
    response = requests.post('https://cmsmadesimple.local/siteagent/mcp', timeout=15,
        headers={'Authorization': 'Bearer ' + token},
        json={'id': 1, 'jsonrpc': '2.0', 'method': method, 'params': params})
    response.raise_for_status()
    return response.json()['result']


def call(tool, args, deny=False):
    result = rpc('tools/call', {'name': tool, 'arguments': args})
    assert bool(result.get('isError')) == deny, (tool, result['content'][0]['text'][:140])
    structured = result['structuredContent']
    assert structured['success'] is not deny
    if deny:
        assert structured['error']['message'] == result['content'][0]['text']
        return structured['error']['code']
    assert structured['result'] == json.loads(result['content'][0]['text'])
    return structured['result']


manage('create')
saved = manage('selection-backup')
try:
    token, page_id, restricted = json.loads(manage('report-setup'))
    assert restricted
    keys = ['tool/module_commands', 'tool/pages_read', 'tool/pages_edit',
            'run/CMSCLI/template-export', 'run/CMSCLI/template-import',
            'run/CMSCLI/udt-import', 'run/MAMS/mams-group-list', 'run/MAMS/mams-props-list',
            'run/MAMS/mams-prop-edit', 'run/News/news-edit', 'run/News/news-delete']
    manage('selection-restore', json.dumps(json.dumps(keys)))
    tools = {t['name']: t for t in rpc('tools/list', {})['tools']}
    core = call('module_commands', {'module':'CMSCLI'})['value']['modules']['CMSCLI']
    assert {t['name'] for t in core} == {'template-export', 'template-import'}
    for t in core:
        assert t['inputSchema'] == tools[t['name']]['inputSchema']
        assert 'file' not in t['description'] and 'stdin' not in t['description']
        assert not any(a['name']=='file' for a in t['options'] + t['operands'])
    assert 'udt-import' not in tools
    call('udt-import', {'name':name, 'content':'return 1;', 'preview':True}, True)
    for tool in ('mams-group-list','mams-props-list','mams-prop-edit','news-delete'):
        assert tool not in tools, tool
        assert call(tool, {}, True) == 'TOOL_UNAVAILABLE'
    manage('report-grant')
    tools = {t['name']:t for t in rpc('tools/list', {})['tools']}
    assert 'news-delete' not in tools and 'news-edit' in tools
    assert 'file' not in tools['news-edit']['inputSchema']['properties']
    assert call('news-edit', {'file':'denied'}, True) == 'INVALID_ARGUMENTS'
    assert isinstance(json.loads(call('mams-group-list', {'json':True})['value']), (dict,list))
    assert 'mams-prop-edit' not in tools
    print('Filtered discovery, direct denial, News, UDT and MAMS checks passed.', flush=True)
    try:
        manage('report-props')
        tools = {t['name']:t for t in rpc('tools/list', {})['tools']}
        props = tools['mams-prop-edit']['inputSchema']['properties']
        assert 'filename' not in props and 'definition-json' in props
        params = {'prop':name,'definition-json':json.dumps({'prompt':name+' new','length':25})}
        call('mams-prop-edit', dict(params,filename='denied'), True)
        call('mams-prop-edit', {'prop':name,'definition-json':'{"type":3}'}, True)
        preview = json.loads(call('mams-prop-edit', params)['value'])
        assert preview['status']=='preview' and preview['before']['prompt']==name
        apply = dict(params,expected=preview['revision'],confirm=True)
        call('mams-prop-edit', dict(apply,expected='invalid'), True)
        assert json.loads(call('mams-prop-edit', apply)['value'])['status']=='updated'
        call('mams-prop-edit', apply, True)
        assert name+' new' in call('mams-props-list', {'json':True})['value']
        print('MAMS inline preview, validation, apply, replay rejection and readback passed.', flush=True)
    finally:
        manage('report-props-cleanup')
    original = call('template-export', {'name':name})
    target = {'template_id': original['template_id']}
    assert call('template-export', target) == original
    content = original['value'] + '<!-- reviewed -->'
    update = dict(target, content=content, expected=original['revision'])
    call('template-import', update)
    assert call('template-import', update, True) == 'REVISION_CONFLICT'
    assert call('template-export', target)['value'] == content
    print('Inline template edit, revision conflict and readback passed.', flush=True)
    state = json.loads(manage('protected-state'))
    before = call('pages_read', {'id':page_id})['value']
    assert before['type']=='mams_protected_page'
    edit = {'id':page_id, 'revision':before['revision'], 'title':name+' updated'}
    call('pages_edit', dict(edit,active=True), True)
    call('pages_edit', edit)
    call('pages_edit', edit, True)
    after = call('pages_read', {'id':page_id})['value']
    assert after['title']==edit['title']
    for field in ['body_html','content_blocks','template_id','design_id']:
        assert after[field]==before[field]
    assert json.loads(manage('protected-state'))['access_revision']==state['access_revision']
    print('MAMS edit preserved group restrictions, content, design and template.')
finally:
    manage('selection-restore', saved)
    assert manage('selection-backup') == saved
    manage('cleanup')
