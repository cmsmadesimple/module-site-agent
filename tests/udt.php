<?php
// Isolated tests. The tag is never registered in a CMS or executed.
if (PHP_SAPI!=='cli') exit;
define('CMS_VERSION','test');
require __DIR__.'/../lib/class.SiteAgentToolError.php';
require __DIR__.'/../lib/class.SiteAgentDeployment.php';

function check_permission($uid,$name) { return $uid!==10 && $name==='Modify User-defined Tags'; }
function audit(...$args) {}
class UserOperations
{
    static function get_instance() { return new self(); }
    function UserInGroup($uid,$group) { return $uid!==11 && $group===1; }
}
class UserTagOperations
{
    public static $rows=[];
    static function get_instance() { return new self(); }
    function GetUserTag($name) { return self::$rows[$name] ?? null; }
    function SmartyTagExists($name) { return $name==='reserved'; }
    function SetUserTag($name,$code,$description,$id) {
        if ($id!==(self::$rows[$name]['userplugin_id'] ?? null)) return false;
        self::$rows[$name]=['userplugin_id'=>42,'code'=>$code];
        return true;
    }
}

function check($ok) {
    if (!$ok) throw new Exception('UDT regression check failed');
}
function attempt($args,$expectedError=null,$uid=12) {
    $before=UserTagOperations::$rows;
    try {
        $result=SiteAgentDeployment::run($uid,'udt-import',null,$args);
    } catch (DomainException $e) {
        check($expectedError!==null && str_contains($e->getMessage(),$expectedError));
        check(UserTagOperations::$rows===$before);
        return;
    }
    check($expectedError===null);
    check($result['sha256']===hash('sha256',$args['content']));
    if (!empty($args['preview'])) check(UserTagOperations::$rows===$before);
    return $result;
}
$args=['name'=>'example','content'=>'return "Hello {$params[\'name\']}";','create'=>true];
attempt($args,'Insufficient permission',10);
attempt($args,'Insufficient permission',11);
attempt(['name'=>'reserved']+$args,'already in use');
attempt(['preview'=>'true']+$args,'Invalid preview');
$preview=attempt(['preview'=>true]+$args);
check($preview['previous_sha256']===null);
attempt($args);
check(UserTagOperations::$rows['example']['code']===$args['content']);
attempt(['content'=>"return 1;\nif ( ;"]+$args,'line 2');
attempt(['content'=>'return 1; } function another() {']+$args,'function body');
$change=['name'=>'example','content'=>'return 2;'];
$preview=attempt(['preview'=>true]+$change);
check($preview['previous_sha256']===hash('sha256',$args['content']));
attempt($change);
check(UserTagOperations::$rows['example']['code']===$change['content']);
echo "UDT permissions, preview, PHP syntax, readback and checksums passed.\n";
