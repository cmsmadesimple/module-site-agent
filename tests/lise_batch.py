'''Authenticated CMSMS local test. Requires LISETestArticles with no existing field definitions.'''
import base64
import hashlib
import io
from PIL import Image
import json
from pathlib import Path
import secrets
import subprocess
import requests

name = 'sa_test_' + secrets.token_hex(6)
fixture = Path(__file__).with_name('fixture.php')
image_path = fixture.resolve().parents[3] / 'uploads/images' / (name+'.webp')
url = 'https://cmsmadesimple.local/siteagent/mcp'
prefix = 'lisetestarticles_lise-items-'

def manage(action, data=None, user=name):
    return subprocess.check_output(['php8.3', fixture, action, user], input=data, text=True)

def rpc(method, params):
    response = requests.post(url, headers={'Authorization':'Bearer '+token},
        json={'jsonrpc':'2.0','id':1,'method':method,'params':params}, timeout=15)
    response.raise_for_status()
    return response.json()['result']

def call(cmd, args, deny=False):
    result = rpc('tools/call', {'name':cmd, 'arguments':args})
    assert bool(result.get('isError')) == deny, (cmd, result['content'][0]['text'][:160])
    if not deny:
        return json.loads(result['content'][0]['text'])['value']

def batch(cmd, params, deny=False):
    result = call(prefix+cmd, params, deny)
    if not deny:
        return json.loads(result)

def request(rows):
    return {'items-json':json.dumps(rows)}

def counts():
    return int(manage('batch-count'))

manage('create')
saved = manage('selection-backup')
try:
    token, blue = json.loads(manage('batch-setup'))
    assert rpc('initialize', {'protocolVersion':'2025-03-26'})['protocolVersion']=='2025-03-26'
    keys = ['run/LISETestArticles/'+prefix+k for k in ('import','export','rollback')]
    keys.extend(['run/LISE/lise-item-list','tool/module_commands','tool/media_upload','tool/media_info','run/LISETestArticles/lisetestarticles_lise-item-edit'])
    keys.extend('run/LISETestArticles/lisetestarticles_lise-item-'+op for op in ('list','view','delete'))
    manage('selection-restore', json.dumps(json.dumps(keys)))
    def visible():
        return {i['name']:i for i in rpc('tools/list',{})['tools']}
    assert not any(key.startswith('lisetestarticles_') for key in visible())
    batch('import',{'items-json':'[{"title":"Test"}]'},True)
    batch('export',{},True)
    manage('batch-write')
    tools=visible()
    assert prefix+'rollback' not in tools and 'lisetestarticles_lise-item-delete' not in tools
    assert json.loads(call('lisetestarticles_lise-item-list',{'output-json':True})) == []
    assert json.loads(call('lise-item-list',{'instance':'LISETestArticles','output-json':True})) == []
    call('lise-item-list',{'instance':'LISEMyProducts','output-json':True},True)
    catalog=call('module_commands',{'module':'LISETestArticles'})
    assert catalog['version'] and list(catalog['modules'])==['LISETestArticles']
    for command in catalog['modules']['LISETestArticles']:
        assert command['inputSchema']==tools[command['name']]['inputSchema']
    assert call('module_commands',{'module':'LISEMyProducts'})['modules']=={}
    call('module_commands',{'module':'../invalid'},True)
    for op in ('import','export'):
        schema=tools[prefix+op]['inputSchema']['properties']
        assert not {'instance','import-file','export-file','import-update','export-format'}.intersection(schema)
    batch('export',{'export-file':'denied'},True)
    batch('import',{'import-file':'denied'},True)
    batch('import',{'instance':'LISEMyProducts'},True)
    assert batch('export',{})['items']==[]
    # A realistic-size image exceeds the legacy upload limit.
    buffer=io.BytesIO()
    Image.effect_noise((640,420),65).convert('RGB').save(buffer,'WEBP',quality=85)
    data=buffer.getvalue()
    assert len(data)>46080
    for offset in range(0,len(data),46080):
        chunk=data[offset:offset+46080]
        image=call('media_upload',{'path':name+'.webp','offset':offset,'total_bytes':len(data),
            'source_sha256':hashlib.sha256(data).hexdigest(),'data_base64':base64.b64encode(chunk).decode()})
        if offset+len(chunk)<len(data):
            assert image['next_offset']==offset+len(chunk)
    assert image['url']=='/uploads/images/'+name+'.webp'
    a=dict(title='First',alias=name+'more',url='blog/'+name+'more',categories=[name+'red',int(blue)],fields={name+'note':'a=b',name+'image':'images/'+name+'.webp'},create_time='2021-01-02 12:00:00',modified_time='2022-01-02 12:00:00')
    b=dict(title='Second',alias=name,url='blog/'+name,categories=[name+'red'],fields={name+'note':'0'})
    rows=[a,b]
    batch('import',request([a]*26),True)
    for invalid in [
        dict(b,modified_time='invalid'), dict(b,active='1'), dict(b,alias=a['alias']),
        dict(b,url=a['url']), dict(b,owner=1), dict(b,active=True), dict(b,categories=['missing']),
        dict(b,fields={'missing':'x'}), dict(b,create_time='2020-02-31 00:00:00'),
        dict(b,fields={name+'image':'images/missing.png'})
    ]:
        batch('import',request([a,invalid]),True)
    preview=batch('import',request(rows))
    assert preview['status']=='preview'
    assert counts()==0 and len(preview['create'][0]['category_ids'])==2
    approved=dict(request(rows),**{'preview-id':preview['preview_id'],'confirm':True})
    batch('import',dict(approved,confirm=False),True)
    batch('import',dict(approved,**request([a])),True)
    assert counts()==0
    applied=batch('import',approved)
    assert applied['status']=='created' and len(applied['item_ids'])==2
    assert counts()==2
    batch('import',approved,True)
    batch('import',request([a]),True)
    batch('import',request([dict(a,alias=name+'alt')]),True)
    exported=batch('export',{})
    assert batch('export',{'after-id':str(applied['item_ids'][-1])})['items']==[]
    assert len(exported['items'])==2 and exported['items'][1]['fields']==b['fields']
    first=exported['items'][0]
    for key in ['fields','url','create_time','modified_time']:
        assert first[key] == a[key]
    assert set(first['categories']) == {name+'red', name+'blue'}
    target={'item':str(applied['item_ids'][0])}
    assert json.loads(call('lisetestarticles_lise-item-view',target))['alias']==a['alias']
    other='sa_test_'+secrets.token_hex(6)
    owner_token=token
    manage('create',user=other)
    try:
        token=manage('batch-second-user',user=other)
        assert 'lisetestarticles_lise-item-delete' in visible()
        assert json.loads(call('lisetestarticles_lise-item-list',{'output-json':True}))==[]
        call('lisetestarticles_lise-item-view',target,True)
        call('lisetestarticles_lise-item-delete',target,True)
        assert counts()==2
        print('LISE instance and cross-account ownership checks passed.',flush=True)
    finally:
        token=owner_token
        manage('cleanup',user=other)
    rollback={'rollback-id':applied['rollback_id'],'confirm':True}
    batch('rollback',rollback,True)
    manage('batch-remove')
    tools=visible()
    assert 'lisetestarticles_lise-item-delete' in tools
    assert 'instance' not in tools[prefix+'rollback']['inputSchema']['properties']
    batch('rollback',dict(rollback,confirm=False),True)
    assert batch('rollback',rollback)['status']=='rolled_back'
    assert counts()==0
    batch('rollback',rollback,True)
    again=batch('import',request(rows))
    applied=batch('import',dict(approved,**{'preview-id':again['preview_id']}))
    call('lisetestarticles_lise-item-edit',{'item':name,'item-title':'Later change'})
    batch('rollback',{'rollback-id':applied['rollback_id'],'confirm':True},True)
    assert counts()==2
    print('rollback, replay and changed-item rejection passed')

    # Model the LinkedIn migration with two existing fixtures and thirteen new items.
    # After the test permissions are assigned, all transfers, writes and checks use MCP.
    manage('batch-approve')
    before={r['alias']:r for r in batch('export',{})['items']}
    assert call('media_info',{'path':name+'.webp'})['sha256']==image['sha256']
    articles=[dict(a,alias=name+str(i),title='Article '+str(i),active=True,
                   url='blog/'+name+str(i)) for i in range(13)]
    data=request(articles)
    preview=batch('import',data)
    assert len(preview['create'])==13 and batch('export',{})['items']==list(before.values())
    result=batch('import',dict(data,**{'preview-id':preview['preview_id'],'confirm':True}))
    assert len(result['item_ids'])==13
    call('lisetestarticles_lise-item-edit',{'item':name,'item-title':'Updated article',
        'item-active':'1','category':name+'blue','create-time':a['create_time'],
        'modified-time':a['modified_time'],'item-url':'blog/'+name+'updated'})
    after={r['alias']:r for r in batch('export',{})['items']}
    assert len(after)==15 and sum(r['active'] for r in after.values())==14
    assert after[a['alias']]==before[a['alias']]
    assert after[name]==dict(before[name],title='Updated article',active=1,categories=[name+'blue'],
        create_time=a['create_time'],modified_time=a['modified_time'],url='blog/'+name+'updated')
    for article in articles:
        row=after[article['alias']]
        assert set(row['categories'])=={name+'red',name+'blue'}
        assert all(row[field]==article[field] for field in article if field!='categories')
    batch('rollback',{'rollback-id':result['rollback_id'],'confirm':True})
    assert batch('export',{})['items']==[after[k] for k in before]
    print('MCP migration passed: 13 new, 1 updated, 1 skipped, 14 active, new rows rolled back.')

finally:
    manage('selection-restore', saved)
    image_path.unlink(missing_ok=True)
    manage('batch-cleanup')
    assert manage('selection-backup') == saved and counts() == 0
    manage('cleanup')
