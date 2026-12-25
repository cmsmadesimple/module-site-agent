<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
header_remove('Set-Cookie');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $parts = parse_url(cmsms()->GetConfig()['root_url']);
    $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    if ($_SERVER['HTTP_ORIGIN'] !== $origin) { http_response_code(403); exit; }
}
$headers = array_change_key_case(getallheaders());
$auth = $headers['authorization'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$unauthorized = static function ($reason) {
    audit('','SiteAgent','OAuth rejection: '.$reason);
    header('WWW-Authenticate: Bearer resource_metadata="'.rtrim(cmsms()->GetConfig()['root_url'],'/').'/siteagent/resource"');
    http_response_code(401);
    exit;
};
if (!preg_match('/^Bearer ([1-9][0-9]{0,9})\.([a-f0-9]{64})$/D',$auth,$match)) {
    $unauthorized('missing or malformed bearer');
}
$uid = (int)$match[1];
$user = UserOperations::get_instance()->LoadUserByID($uid);
$grant = explode(':',cms_userprefs::get_for_user($uid,'siteagent_grant',''),4);
if (!$user || !$user->active || !$user->adminaccess) $unauthorized('account unavailable');
if (count($grant)<3) $unauthorized('grant absent');
if ((int)$grant[0]<=time()) $unauthorized('grant expired');
if (!hash_equals($grant[1],hash('sha256',substr($auth,7)))) $unauthorized('grant replaced');
if ($grant[2] !== 'v2') $unauthorized('reauthorization required');
if (!check_permission($uid,SiteAgent::CONNECT)) { http_response_code(403); exit; }
if (strtolower(trim(explode(';',$headers['content-type'] ?? '')[0])) !== 'application/json') { http_response_code(415); exit; }
$raw = file_get_contents('php://input',false,null,0,4194305);
if (strlen($raw)>4194304) { http_response_code(413); exit; }
$msg=json_decode($raw,true);
$id=$msg['id'] ?? null;
$reply=['jsonrpc'=>'2.0','id'=>$id];
try {
    if (json_last_error() !== JSON_ERROR_NONE) throw new DomainException('Invalid JSON',-32700);
    if (($msg['jsonrpc'] ?? '') !== '2.0' || !is_string($msg['method'] ?? null)) throw new DomainException('Invalid request',-32600);
    if (!array_key_exists('id',$msg)) { http_response_code(202); exit; }
    $tools = new SiteAgentTools($uid);
    switch ($msg['method']) {
    case 'initialize':
        $supported=['2025-11-25','2025-06-18','2025-03-26'];
        $version=$msg['params']['protocolVersion'] ?? '';
        $reply['result']=['protocolVersion'=>in_array($version,$supported,true)?$version:$supported[0],
            'serverInfo'=>['name'=>'SiteAgent','version'=>$this->GetVersion()], 'capabilities'=>['tools'=>(object)[]]];
        break;
    case 'ping': $reply['result']=(object)[]; break;
    case 'tools/list': $reply['result']=['tools'=>$tools->catalog()]; break;
    case 'tools/call':
        $username=$user->username;
        $started=microtime(true);
        try {
            $result=$tools->call($msg['params']['name'] ?? '',$msg['params']['arguments'] ?? []);
            $reply['result']=['content'=>[['type'=>'text','text'=>json_encode($result,JSON_THROW_ON_ERROR)]],
                'structuredContent'=>['success'=>true,'result'=>$result]];
        } catch (DomainException $e) {
            $reply['result']=SiteAgentToolError::response($e);
        } catch (Throwable $e) {
            audit('','SiteAgent',get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
            $reply['result']=SiteAgentToolError::response(new SiteAgentToolError(
                'COMMAND_FAILED','SiteAgent could not complete this tool call. Check the CMSMS admin log.'
            ));
        }
        try {
            SiteAgentActivity::record($this,$uid,$username,$grant[3] ?? 'MCP',$tools,
                $msg['params'] ?? [],$reply['result']['structuredContent'],$started);
        } catch (Throwable $e) {
            // A logging failure must never turn a completed operation into a retry.
            audit('','SiteAgent','Activity log unavailable: '.get_class($e));
        }
        break;
    default: throw new DomainException('Unknown method',-32601);
    }
} catch (DomainException $e) {
    $reply['error']=['code'=>$e->getCode(),'message'=>$e->getMessage()];
} catch (Throwable $e) {
    $reply['error']=['code'=>-32603,'message'=>'SiteAgent could not complete the request'];
    audit('','SiteAgent',get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
}
echo json_encode($reply,JSON_INVALID_UTF8_SUBSTITUTE);
exit;