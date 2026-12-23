"""Run against the local CMSMS fixture using system Python with requests."""
import base64
import hashlib
import json
from pathlib import Path
import secrets
import subprocess
import requests

fixture = Path(__file__).with_name('fixture.php')
name = 'sa_test_' + secrets.token_hex(6)
image = fixture.resolve().parents[3] / 'uploads/images' / (name + '.png')

def manage(action, data=None):
    return subprocess.check_output(['php8.3', fixture, action, name], input=data, text=True)

def call(tool, args, denied=False):
    response = requests.post('https://cmsmadesimple.local/siteagent/mcp', timeout=20,
        headers={'Authorization': 'Bearer ' + token},
        json={'id': 1, 'jsonrpc': '2.0', 'method': 'tools/call',
              'params': {'name': tool, 'arguments': args}})
    response.raise_for_status()
    result = response.json()['result']
    assert bool(result.get('isError')) == denied, (tool, result)
    if not denied:
        return json.loads(result['content'][0]['text'])['value']

def check_media():
    directory = image.parent / name
    path = name + '/test.png'
    target = name + '/moved.png'
    # Generate a PNG large enough for multiple requests without an external image dependency.
    data = subprocess.check_output(['php8.3', '-r',
        '$im=imagecreatetruecolor(200,150);'
        'for($i=0;$i<30000;$i++) imagesetpixel($im,$i%200,intdiv($i,200),mt_rand(0,16777215));'
        'imagepng($im);'])
    assert len(data) > 46080
    encoded = base64.b64encode(data).decode()
    upload = dict(path=path, data_base64=encoded)
    call('media_mkdir', {'directory':name})
    try:
        call('media_upload', dict(upload, path='../'+name+'.png'), True)
        call('media_upload', dict(upload, path=name+'/wrong.webp'), True)
        params = dict(path=path, total_bytes=len(data), source_sha256=hashlib.sha256(data).hexdigest())
        for offset in range(0, len(data), 46080):
            chunk = data[offset:offset+46080]
            args = dict(params, offset=offset, data_base64=base64.b64encode(chunk).decode())
            if offset:
                call('media_upload', dict(args, offset=offset-1), True)
            result = call('media_upload', args)
            if offset+len(chunk) < len(data):
                assert result['next_offset'] == offset+len(chunk) and not (directory/'test.png').exists()
        call('media_upload', upload, True)
        assert call('media_list', {'directory':name})['items'] == [{'path':path,'directory':False}]
        assert call('media_info', {'path':path}) == result
        downloaded = bytearray()
        while True:
            part = call('media_download', dict(path=path, expected=result['sha256'], offset=len(downloaded)))
            downloaded.extend(base64.b64decode(part['data_base64']))
            if part['next_offset'] is None:
                break
            assert part['next_offset'] == len(downloaded)
        assert hashlib.sha256(downloaded).hexdigest() == result['sha256']
        change = dict(path=path, expected=result['sha256'], confirm=True)
        call('media_move', dict(change, destination=target, expected='0'*64), True)
        call('media_move', dict(change, destination=target))
        change['path'] = target
        call('media_delete', dict(change, confirm=False), True)
        call('media_delete', change)
        assert not (directory/'moved.png').exists()
    finally:
        for filename in ['test.png','moved.png','wrong.webp']:
            (directory/filename).unlink(missing_ok=True)
        directory.rmdir()

records = json.loads(manage('create'))
saved = manage('selection-backup')
version = manage('media-version')
try:
    token = manage('media-setup')
    page = {'id': records['page']}
    before = call('pages_read', page)
    edit = dict(page, revision=before['revision'], body_html=before['body_html'].replace('Old copy','New copy'))
    png = subprocess.check_output(['php8.3','-r','ob_start(); imagepng(imagecreatetruecolor(2,2)); echo base64_encode(ob_get_clean());'],text=True)
    upload = {'filename': image.name, 'data_base64': png}
    call('pages_edit', edit, True)
    call('media_upload_image', upload, True)
    manage('media-grant')
    child = call('pages_create', {'title':'HTML fixture','alias':name+'_child','parent_id':page['id'],
        'template_id':before['template_id'],'body_html':'<article data-test="create">Body</article>',
        'content_blocks_html':{'sidebar':'<strong>Aside</strong>'}})
    assert child['body_html']=='<article data-test="create">Body</article>' and child['content_blocks']['sidebar']=='<strong>Aside</strong>'
    call('pages_edit', edit)
    after = call('pages_read', page)
    assert after['body_html'] == edit['body_html']
    assert after['content_blocks'] == before['content_blocks'] == {'sidebar':'<b>Sidebar</b>', 'footer':'<em>Footer</em>'}
    call('pages_edit', edit, True)
    current = dict(page, revision=after['revision'])
    call('pages_edit', dict(current, body_html='{some_new_plugin}'), True)
    changed = call('pages_edit', dict(current, content_blocks_html={'sidebar':'<i>New</i>'}, body_text='<plain>'))
    assert changed['body_html']=='&lt;plain&gt;' and changed['content_blocks']=={'sidebar':'<i>New</i>', 'footer':'<em>Footer</em>'}
    call('media_upload_image', dict(upload, data_base64=base64.b64encode(b'wrong format').decode()), True)
    call('media_upload_image', dict(upload, filename='../'+image.name), True)
    url = call('media_upload_image', upload)['url']
    assert url.endswith('/images/'+image.name) and image.read_bytes().startswith(bytes.fromhex('89504e470d0a1a0a'))
    call('media_upload_image', upload, True)
    call('media_list', {}, True)
    selected = json.loads(json.loads(manage('selection-backup')))
    selected.extend('tool/media_'+op for op in ['list','info','mkdir','upload','download','move','delete'])
    manage('selection-restore', json.dumps(json.dumps(selected)))
    check_media()
    print('Authenticated media transfer, checksum, folder and confirmation checks passed.')
    print('Local MCP page HTML, widget, named blocks, plain text, permissions, revision and image upload checks passed.')
finally:
    image.unlink(missing_ok=True)
    manage('selection-restore',saved)
    manage('restore-version',version)
    manage('cleanup')
