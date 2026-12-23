<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
$root = SiteAgentOAuth::root();
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$base = rtrim(parse_url($root,PHP_URL_PATH) ?? '', '/');
$endpoint = substr($path,strlen($base));
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Content-Type: application/json');
$method = $_SERVER['REQUEST_METHOD'];
if (in_array($endpoint, ['/siteagent/resource','/.well-known/oauth-protected-resource/siteagent/mcp'], true) && $method === 'GET') {
    $out = ['resource'=>$root.'/siteagent/mcp','authorization_servers'=>[$root.'/siteagent']];
} elseif ($endpoint === '/.well-known/oauth-authorization-server/siteagent' && $method === 'GET') {
    $out = ['issuer'=>$root.'/siteagent','authorization_endpoint'=>$root.'/siteagent/authorize',
        'registration_endpoint'=>$root.'/siteagent/register',
        'token_endpoint'=>$root.'/siteagent/token','response_types_supported'=>['code'],
        'grant_types_supported'=>['authorization_code'],'code_challenge_methods_supported'=>['S256'],
        'authorization_response_iss_parameter_supported'=>true,
        'token_endpoint_auth_methods_supported'=>['none']];
} elseif ($endpoint === '/siteagent/register' && $method === 'POST') {
    $raw = file_get_contents('php://input',false,null,0,8193);
    if ($raw === false || strlen($raw) > 8192) {
        http_response_code(400);
        $out = ['error'=>'invalid_client_metadata'];
    } else {
        try {
            $out = SiteAgentOAuthClients::register(json_decode($raw));
            http_response_code(isset($out['error']) ? 400 : 201);
        } catch (Throwable $e) {
            audit('','SiteAgent','OAuth client registration failed: '.get_class($e));
            http_response_code(503);
            $out = ['error'=>'temporarily_unavailable'];
        }
    }
} elseif ($endpoint === '/siteagent/authorize' && $method === 'GET') {
    try {
        $request = SiteAgentOAuth::request($_GET);
    } catch (Throwable $e) {
        audit('','SiteAgent','OAuth authorization failed: '.get_class($e));
        http_response_code(503);
        echo json_encode(['error'=>'temporarily_unavailable']);
        exit;
    }
    if ($request) {
        SiteAgentOAuth::cookie($request);
        $admin = rtrim(cmsms()->GetConfig()['admin_url'],'/');
        $returnTo = $admin.'/moduleinterface.php?mact=SiteAgent,m1_,defaultadmin,0';
        $_SESSION['login_redirect_to'] = $returnTo;
        header('Location: '.$returnTo, true, 303);
        exit;
    }
    http_response_code(400);
    $out = ['error'=>'invalid_request'];
} elseif ($endpoint === '/siteagent/token' && $method === 'POST') {
    $out = ($_POST['grant_type'] ?? '') === 'authorization_code' ? SiteAgentOAuth::exchange($_POST) : null;
    if (!$out) { http_response_code(400); $out = ['error'=>'invalid_grant']; }
} else { http_response_code(404); $out = ['error'=>'invalid_request']; }
echo json_encode($out);
exit;