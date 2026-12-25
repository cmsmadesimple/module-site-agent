<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;

final class SiteAgentOAuth
{
    const MAX_HOURS = 720;
    const DEFAULT_HOURS = 24;

    // Pre-registered public client for local native applications.
    public static function duration($hours)
    {
        $hours = filter_var($hours, FILTER_VALIDATE_INT, ['options'=>[
            'min_range'=>1, 'max_range'=>self::MAX_HOURS,
        ]]);
        return $hours === false ? null : $hours * 3600;
    }

    const CLIENT = 'siteagent-local';
    const COOKIE = '__Host-SiteAgentRequest';

    public static function root()
    {
        return rtrim(cmsms()->GetConfig()['root_url'], '/');
    }

    public static function nativeClient($redirect)
    {
        if (!is_string($redirect) || !preg_match('~^http://(127[.]0[.]0[.]1|localhost):([1-9][0-9]{0,4})(/(?:oauth/)?callback(?:/[A-Za-z0-9_-]{1,128})?)$~D', $redirect, $parts) ||
            (int)$parts[2] > 65535) return null;
        // A registered native loopback redirect (RFC 8252) may vary only its ephemeral port.
        return 'siteagent-native-'.hash('sha256',self::root().'|'.$parts[1].'|'.$parts[3]);
    }

    private static function preRegisteredClient($redirect)
    {
        if ($redirect === 'https://chatgpt.com/connector_platform_oauth_redirect') {
            return 'siteagent-chatgpt';
        }
        return self::nativeClient($redirect);
    }

    public static function request($args)
    {
        $redirect = $args['redirect_uri'] ?? '';
        $clientId = $args['client_id'] ?? '';
        if (($args['response_type'] ?? '') !== 'code' ||
            ($args['code_challenge_method'] ?? '') !== 'S256' ||
            ($args['resource'] ?? '') !== self::root().'/siteagent/mcp' ||
            !is_string($args['code_challenge'] ?? null) ||
            !preg_match('/^[A-Za-z0-9_-]{43}$/D', $args['code_challenge']) ||
            !is_string($args['state'] ?? '') || strlen($args['state'] ?? '') > 512 ||
            ($args['scope'] ?? '') !== '') return null;

        $preRegistered = self::preRegisteredClient($redirect);
        $legacy = $clientId === self::CLIENT && $preRegistered && preg_match('~/callback(?:/spLV9c6nNwy7)?$~D',$redirect);
        if (!$legacy && (!$preRegistered || $clientId !== $preRegistered) && !SiteAgentOAuthClients::matches($clientId, $redirect)) {
            return null;
        }
        return array_intersect_key($args, array_flip(['client_id','response_type','resource','redirect_uri','code_challenge_method','code_challenge','state']));
    }

    public static function pending()
    {
        $data = json_decode($_COOKIE[self::COOKIE] ?? '', true);
        return is_array($data) ? self::request($data) : null;
    }

    public static function cookie($request)
    {
        setcookie(self::COOKIE, $request ? json_encode($request) : '', [
            'expires'=>time()+($request ? 300 : -3600), 'path'=>'/', 'secure'=>true,
            'httponly'=>true, 'samesite'=>'Lax',
        ]);
    }

    public static function callback($request, array $response)
    {
        $redirect = $request['redirect_uri'];
        return $redirect.(strpos($redirect,'?') === false ? '?' : '&').http_build_query(
            ['iss'=>self::root().'/siteagent','state'=>$request['state']] + $response, '', '&', PHP_QUERY_RFC3986
        );
    }

    public static function approve($uid, $request, $duration)
    {
        $code = $uid.'.'.bin2hex(random_bytes(32));
        cms_userprefs::set_for_user($uid,'siteagent_oauth_code',json_encode([
            'digest'=>hash('sha256',$code), 'expires'=>time()+120,
            'request'=>$request, 'version'=>2, 'duration'=>$duration,
        ]));
        self::cookie(null);
        return self::callback($request, ['code'=>$code]);
    }

    // Identify the approved OAuth connection, never a self-reported MCP client name.
    private static function clientLabel($request)
    {
        $host=strtolower(parse_url($request['redirect_uri'],PHP_URL_HOST));
        $label=['chatgpt.com'=>'ChatGPT','claude.ai'=>'Claude','127.0.0.1'=>'Local',
            '[::1]'=>'Local','localhost'=>'Local'][$host] ?? 'OAuth';
        return $label.' #'.substr(hash('sha256',$request['client_id']),0,10);
    }

    public static function exchange($args)
    {
        $code = $args['code'] ?? '';
        $verifier = $args['code_verifier'] ?? '';
        if (!is_string($code) || !preg_match('/^([1-9][0-9]{0,9})\.[a-f0-9]{64}$/D',$code,$m) ||
            !is_string($verifier) || !preg_match('/^[a-zA-Z0-9._~-]{43,128}$/D',$verifier)) return null;
        $uid = (int)$m[1];
        $raw = cms_userprefs::get_for_user($uid,'siteagent_oauth_code','');
        $record = json_decode($raw,true);
        $challenge = rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
        if (!$record || $record['expires'] <= time() ||
            !hash_equals($record['digest'],hash('sha256',$code)) ||
            !hash_equals($record['request']['code_challenge'],$challenge)) return null;
        foreach (['redirect_uri','client_id','resource'] as $field) {
            if (($args[$field] ?? '') !== $record['request'][$field]) return null;
        }
        $user = UserOperations::get_instance()->LoadUserByID($uid);
        if (($record['version'] ?? null) !== 2 || !$user || !$user->active || !$user->adminaccess || !check_permission($uid,SiteAgent::CONNECT)) return null;
        $db = cmsms()->GetDb();
        $result = $db->Execute('DELETE FROM '.CMS_DB_PREFIX.'userprefs WHERE user_id=? AND preference=? AND value=?',[$uid,'siteagent_oauth_code',$raw]);
        if (!$result || $db->Affected_Rows() !== 1) return null;
        $token = $uid.'.'.bin2hex(random_bytes(32));
        $duration = $record['duration'] ?? 86400;
        cms_userprefs::set_for_user($uid,'siteagent_grant',(time()+$duration).':'.hash('sha256',$token).':v2:'.self::clientLabel($record['request']));
        return ['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>$duration];
    }
}