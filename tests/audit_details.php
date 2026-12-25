<?php
/** Standalone tests. Run with php8.3 tests/audit_details.php. */
if (PHP_SAPI!=='cli') exit(1);
define('CMS_VERSION','test');
require __DIR__.'/../lib/class.SiteAgentCommandCatalog.php';
require __DIR__.'/../lib/class.SiteAgentAuditDetails.php';

function checkAudit($condition,$description)
{
    if (!$condition) throw new RuntimeException($description);
}

$provider=new class {
    public $calls=0;
    public $data;
    public function getSiteAgentAuditDetails()
    {
        $this->calls++;
        echo 'untrusted output';
        if ($this->data===false) throw new RuntimeException('private error');
        return $this->data;
    }
};
$read=SiteAgentAuditDetails::provider($provider,'example-list',[]);
$preview=SiteAgentAuditDetails::provider($provider,'example-edit',['preview'=>true]);
checkAudit($read===null && $preview===null && !$provider->calls,'Skip reads and previews');
checkAudit(SiteAgentAuditDetails::provider(new stdClass(),'example-edit',[])===null,'Older modules');
ob_start();
foreach ([false,null,['id'=>7,'operation'=>true],['id'=>'other','operation'=>'delete']] as $invalid) {
    $provider->data=$invalid;
    checkAudit(SiteAgentAuditDetails::provider($provider,'example-edit',[])===null,'Ignore invalid provider');
}
$provider->data=['operation'=>'edit','id'=>7,'changes'=>[
    'status'=>['draft','published'],'password'=>['private','secret'],'active'=>[true,'yes'],
    'template_id'=>['raw',7],'parent_id'=>[5,5],'category_id'=>[8,9],
]];
$json=SiteAgentAuditDetails::provider($provider,'example-edit',[]);
checkAudit(ob_get_clean()==='','Provider output isolated');
checkAudit(json_decode($json,true)===['record_id'=>[7,7],'category_id'=>[8,9],'status'=>['draft','published']],
    'Typed provider fields only');

$before=['type'=>'content','title'=>str_repeat('界',120),'body_html'=>'<p>Secret</p>','metadata'=>'',
    'pagedata'=>'','content_blocks'=>['private'=>'sensitive'],'revision'=>str_repeat('a',64),
    'menu_text'=>'','alias'=>'','page_url'=>''];
$after=array_replace($before,['title'=>str_repeat('書',120),'body_html'=>str_repeat('x',12000),
    'metadata'=>'private tag','content_blocks'=>['form'=>'<form>Private</form>'],'revision'=>str_repeat('b',64)]);
$json=SiteAgentAuditDetails::native('pages_edit',$before,$after,[]);
$changes=json_decode($json,true);
checkAudit(strlen($json)<=2048 && $changes['title_chars']===[120,120] &&
    $changes['body_html_chars']===[13,12000] && $changes['block_chars']===[9,20], 'Bounded source lengths');
checkAudit(!preg_match('/secret|private|form|sensitive/i',$json),'No raw blocks or content');
checkAudit(SiteAgentAuditDetails::native('pages_edit',$before,$before,[])===null,'Skip unchanged page');
$before['type']='mams_protected_page';
$before['title']='Restricted title';
$after['title']='Members only';
$json=SiteAgentAuditDetails::native('pages_edit',$before,$after,[]);
checkAudit(!str_contains($json,'Restricted title') && !str_contains($json,'Members only'),'Protected page titles');
checkAudit(SiteAgentAuditDetails::native('media_upload',[],[],[])===null,'Ignore staging chunks');
checkAudit(SiteAgentAuditDetails::native('media_upload',[],[],[
    'path'=>'photo.png','mime'=>str_repeat('x',2049),'bytes'=>100])===null,'Reject oversized encoded details');
echo "Audit field, provider, privacy and size checks passed\n";
