"""Run as the web user on cmsmadesimple.local with Python requests, Pillow and OpenPyXL."""
import base64
import hashlib
import io
import json
from pathlib import Path
import re
import secrets
import subprocess
from urllib.parse import urlparse, parse_qs
from zipfile import ZipFile

import requests
from PIL import Image
from openpyxl import Workbook

ROOT = 'https://cmsmadesimple.local'
site = Path('/home/pixelsolutions/sites/cmsmadesimple.local')
name = 'sa_test_' + secrets.token_hex(6)
fixture = site/'modules/SiteAgent/tests/fixture.php'
def manage(action, data=None):
    return subprocess.check_output(['php8.3', fixture, action, name], input=data, text=True)

def rpc(method, params):
    response = requests.post(ROOT+'/siteagent/mcp', json={'id':1,'jsonrpc':'2.0','method':method,'params':params},
                             headers={'Authorization':'Bearer '+token}, timeout=20)
    response.raise_for_status()
    return response.json()['result']

def call(tool, denied=False, **args):
    result = rpc('tools/call', {'name':'media_'+tool, 'arguments':args})
    assert bool(result.get('isError')) == denied, (tool,args.get('path'),result['content'][0]['text'][:150])
    if not denied:
        return json.loads(result['content'][0]['text'])['value']

def office(ext, macro=False):
    if ext=='xlsx':
        out = io.BytesIO()
        workbook = Workbook()
        workbook.active.append(['Title','Date'])
        workbook.save(out)
        return out.getvalue()
    path, kind, tag = {
        'docx':('word/document.xml','wordprocessingml.document','document'),
        'pptx':('ppt/presentation.xml','presentationml.presentation','presentation')
    }[ext]
    ns = 'http://schemas.openxmlformats.org'
    mime = 'application/vnd.openxmlformats-officedocument.'+kind+'.main+xml'
    out = io.BytesIO()
    with ZipFile(out, 'w') as archive:
        archive.writestr('[Content_Types].xml', f'<Types xmlns="{ns}/package/2006/content-types"><Override PartName="/{path}" ContentType="{mime}"/></Types>')
        archive.writestr('_rels/.rels', f'<Relationships xmlns="{ns}/package/2006/relationships"><Relationship Id="rId1" Type="{ns}/officeDocument/2006/relationships/officeDocument" Target="{path}"/></Relationships>')
        archive.writestr(path, f'<{tag} xmlns="{ns}/{kind.split(".")[0]}/2006/main"/>')
        if macro:
            archive.writestr('word/vbaProject.bin', b'dummy')
    return out.getvalue()

def upload(area, ext, data, denied=False, **options):
    return call('upload',denied,area=area,path=name+'.'+ext,data_base64=base64.b64encode(data).decode(),**options)

def admin_form():
    response = browser.get(admin,params=params)
    assert response.status_code==200, response.status_code
    fields = dict(re.findall(r'name="m1_(siteagent_nonce|media_revision)" value="([^"]+)"', response.text))
    if 'name="m1_choose_group"' not in response.text:
        assert 'No other groups have access yet.' in response.text
    assert len(fields)==2 and 'Media settings' in response.text, (fields.keys(),re.findall(r'name="([^"]*(?:nonce|revision))"',response.text),'Media settings' in response.text)
    return fields

def save(**changes):
    values = dict(admin_form(), media_complete='1', save_media='1',media_size='292.969',media_unit='KB',media_edge='48')
    values['media_areas[]'] = list(formats)
    values['media_extensions[]'] = ['png','jpg','jpeg','webp'] + [ext for area in formats.values() for ext in area]
    values.update(changes)
    return browser.post(admin,params=params,data={"m1_"+k:v for k,v in values.items()}).text

pdf = io.BytesIO()
pdf.write(b'%PDF-1.4\n')
offsets = []
for number, part in enumerate([b'/Type /Catalog /Pages 2 0 R',b'/Type /Pages /Count 1 /Kids [3 0 R]',b'/Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >>'],1):
    offsets.append(pdf.tell())
    pdf.write(str(number).encode()+b' 0 obj\n<< '+part+b' >>\nendobj\n')
xref = pdf.tell()
pdf.write(b'xref\n0 4\n0000000000 65535 f \n')
for offset in offsets:
    pdf.write(f'{offset:010d} 00000 n \n'.encode())
pdf.write(f'trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n'.encode())
gif = io.BytesIO()
Image.new('RGB',(96,64),'blue').save(gif,'GIF')
animated = io.BytesIO()
Image.new('RGB',(16,16),'blue').save(animated,'GIF',save_all=True,append_images=[Image.new('RGB',(16,16),'red')])
avif = subprocess.check_output(['php8.3','-r','$i=new Imagick();$i->newImage(96,64,"blue","avif");echo $i->getImageBlob();'])
formats = {
    'images':{'gif':gif.getvalue(),'avif':avif},
    'documents':{'pdf':pdf.getvalue(), **{ext:office(ext) for ext in ('docx','xlsx','pptx')}},
    'imports':{'txt':b'plain text','csv':b'key,value\none,1\n','json':b'[{"title":"Test"}]','xml':b'<items><title>Test</title></items>'}
}
imports = site/'uploads/imports'
existing = imports.exists()
records = json.loads(manage('create-admin'))
saved = manage('selection-backup')
settings = manage('media-settings-backup')
try:
    token = manage('media-setup')
    manage('media-grant')
    keys = ['tool/media_'+v for v in ['list','info','mkdir','upload','download','move','delete','upload_image']]
    manage('selection-restore',json.dumps(json.dumps(keys)))
    assert rpc('initialize',{'protocolVersion':'2025-03-26'})['protocolVersion']=='2025-03-26'
    upload('documents','pdf',pdf.getvalue(),True)
    browser = requests.Session()
    admin = ROOT+'/admin/moduleinterface.php'
    login = browser.post(ROOT+'/admin/login.php',data={'username':name,'password':records.pop('password'),'loginsubmit':'1'},allow_redirects=False)
    query = parse_qs(urlparse(login.headers.get('Location','')).query)
    if '__c' not in query:
        query['__c'] = [re.search(r'[?&]__c=([a-zA-Z0-9]+)',browser.get(ROOT+'/admin/').text)[1]]
    params={'mact':'SiteAgent,m1_,defaultadmin,0','__c':query['__c'][0]}
    for size,unit in [('0','KB'),('-1','MB'),('2049','KB'),('2.01','MB'),('1','GB'),('oops','KB')]:
        assert 'Invalid or outdated settings' in save(media_size=size, media_unit=unit)
    for size,unit,expected in [('2','MB',2097152),('1.5','MB',1572864),('0.0205','KB',21),('292.9688','KB',300000),('512','KB',524288)]:
        response = save(media_size=size, media_unit=unit)
        assert 'Media settings saved.' in response
        assert 'name="m1_media_size"' in response and f'value="{size}" required' in response
        assert f'<option value="{unit}" selected>' in response
        assert json.loads(json.loads(manage('media-settings-backup')))['bytes'] == expected
    revision = admin_form()['media_revision']
    assert 'Media settings saved.' in save()
    assert 'Invalid or outdated settings' in save(media_revision=revision,media_size='111')
    assert 'Invalid or outdated settings' in save(**{'media_extensions[]':['php']})
    assert 'Invalid or outdated settings' in save(**{'media_areas[]':['../other']})
    assert 'media_delete' not in {t['name'] for t in rpc('tools/list',{})['tools']}
    call('move',True,area='images',path=name+'.gif',destination='other.gif',expected='0'*64,confirm=True)
    upload('imports','txt',b'x'*300001,True)
    upload('images','pdf',pdf.getvalue(),True)
    upload('documents','pdf',b'%PDF-1.7\nfake\n%%EOF',True)
    upload('documents','docx',office('docx',True),True)
    upload('documents','xlsx',office('docx'),True)
    upload('imports','json',b'{broken',True)
    upload('imports','xml',b'<!DOCTYPE test><test/>',True)
    upload('imports','xml',b'<svg/>',True)
    upload('imports','csv',b'a,b\n1,=formula',True)
    upload('imports','txt',b'bad\x00data',True)
    upload('images','gif',avif,True)
    upload('images','gif',animated.getvalue(),True)
    upload('documents','pdf',pdf.getvalue().replace(b'/Catalog',b'/Catalog /OpenAction'),True)
    upload('imports','xml',b'<?xml-stylesheet href="file.xsl"?><test/>',True)
    upload('imports','txt',b'<?php echo 1;',True)
    print('Settings and rejected uploads passed',flush=True)
    for area, files in formats.items():
        for ext, data in files.items():
            result = upload(area,ext,data)
            path = name+'.'+ext
            assert result['area']==area
            assert result['url']=='/uploads/'+area+'/'+path
            info = call('info',area=area,path=path)
            assert result==info
            raw=base64.b64decode(call('download',area=area,path=path)['data_base64'])
            assert hashlib.sha256(raw).hexdigest()==result['sha256']
            if area=='images':
                assert (result['width'],result['height'])==(48,32)
            else:
                assert data==raw
            print(ext,result['mime'],flush=True)
    assert 'Media settings saved.' in save(media_move='1',media_delete='1',**{'media_areas[]':['documents'],'media_extensions[]':['pdf']})
    call('info',True,area='documents',path=name+'.docx')
    call('list',True,area='images')
    info=call('info',area='documents',path=name+'.pdf')
    args=dict(area='documents',path=name+'.pdf',expected=info['sha256'],confirm=True)
    call('move',destination=name+'moved.pdf',**args)
    args['path']=name+'moved.pdf'
    call('delete',**args)
    assert 'Media settings saved.' in save(**{'media_areas[]':['images'],'media_extensions[]':['png']})
    upload('images','gif',gif.getvalue(),True)
    call('upload_image',True,filename=name+'.jpg',data_base64=base64.b64encode(gif.getvalue()).decode())
    print('Folder, extension and move/delete switches passed')
finally:
    manage('media-settings-restore',settings)
    manage('selection-restore',saved)
    for area,files in formats.items():
        for ext in files:
            (site/'uploads'/area/(name+'.'+ext)).unlink(missing_ok=True)
    (site/'uploads/documents'/(name+'moved.pdf')).unlink(missing_ok=True)
    if not existing and imports.is_dir() and not any(imports.iterdir()):
        imports.rmdir()
    assert manage('selection-backup')==saved and manage('media-settings-backup')==settings
    manage('cleanup')
