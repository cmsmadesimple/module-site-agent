<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;

/** RFC 7591 registration for public clients using authorization code and PKCE. */
final class SiteAgentOAuthClients
{
    private static function table()
    {
        return CMS_DB_PREFIX.'module_siteagent_oauth_clients';
    }

    public static function install()
    {
        $dict = NewDataDictionary(cmsms()->GetDb());
        if (in_array(self::table(), $dict->MetaTables() ?: [], true)) return;
        $sql = $dict->CreateTableSQL(self::table(), 'client_id C(49) KEY, redirect_uris X NOTNULL, issued_at I8 NOTNULL');
        if ($dict->ExecuteSQLArray($sql, false) !== 2) {
            throw new RuntimeException('Could not create the SiteAgent OAuth client table');
        }
    }

    public static function uninstall()
    {
        $dict = NewDataDictionary(cmsms()->GetDb());
        if (!in_array(self::table(), $dict->MetaTables() ?: [], true)) return;
        $dict->ExecuteSQLArray($dict->DropTableSQL(self::table()), false);
    }

    private static function loopback(array $url): bool
    {
        return $url['scheme'] === 'http' && in_array($url['host'], ['127.0.0.1', '[::1]', 'localhost'], true);
    }

    private static function validRedirect($redirect): bool
    {
        if (!is_string($redirect) || strlen($redirect) > 1024 || strpos($redirect, '\\') !== false ||
            preg_match('/[\x00-\x20\x7f]/', $redirect) || !filter_var($redirect, FILTER_VALIDATE_URL)) return false;
        $url = parse_url($redirect);
        if (!isset($url['scheme'], $url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['fragment']) ||
            ($url['scheme'] !== 'https' && !self::loopback($url))) return false;
        if (isset($url['query'])) {
            parse_str($url['query'], $query);
            if (array_intersect(['code', 'state', 'error', 'error_description', 'error_uri', 'iss'], array_keys($query))) return false;
        }
        return true;
    }

    public static function register($client): array
    {
        if (!is_object($client) || ($client->token_endpoint_auth_method ?? 'none') !== 'none' ||
            ($client->response_types ?? ['code']) !== ['code'] ||
            ($client->scope ?? '') !== '') return ['error'=>'invalid_client_metadata'];
        $grants = $client->grant_types ?? ['authorization_code'];
        // Some clients request refresh tokens as well. The response advertises only the supported grant.
        if (!is_array($grants) || !in_array('authorization_code', $grants, true)) return ['error'=>'invalid_client_metadata'];
        foreach ($grants as $grant) {
            if (!in_array($grant, ['authorization_code', 'refresh_token'], true)) return ['error'=>'invalid_client_metadata'];
        }

        $redirects = $client->redirect_uris ?? null;
        if (!is_array($redirects) || !$redirects || count($redirects) > 4) return ['error'=>'invalid_redirect_uri'];
        foreach ($redirects as $redirect) {
            if (!self::validRedirect($redirect)) return ['error'=>'invalid_redirect_uri'];
        }
        $redirects = array_values(array_unique($redirects));
        $id = 'siteagent-client-'.bin2hex(random_bytes(16));
        $issued = time();
        $db = cmsms()->GetDb();
        if (!$db->Execute('INSERT INTO '.self::table().' (client_id,redirect_uris,issued_at) VALUES (?,?,?)',
            [$id, json_encode($redirects, JSON_THROW_ON_ERROR), $issued])) {
            throw new RuntimeException('Could not store the OAuth client registration');
        }
        return ['client_id'=>$id, 'client_id_issued_at'=>$issued, 'redirect_uris'=>$redirects,
            'token_endpoint_auth_method'=>'none', 'grant_types'=>['authorization_code'], 'response_types'=>['code']];
    }

    public static function matches($clientId, $redirect): bool
    {
        if (!is_string($clientId) || !preg_match('/^siteagent-client-[a-f0-9]{32}$/D', $clientId) ||
            !self::validRedirect($redirect)) return false;

        $json = cmsms()->GetDb()->GetOne('SELECT redirect_uris FROM '.self::table().' WHERE client_id=?', [$clientId]);
        $registered = $json ? json_decode($json, true) : null;
        if (!is_array($registered)) return false;
        if (in_array($redirect, $registered, true)) return true;

        // RFC 8252 permits a native application to choose an ephemeral loopback port.
        if (!self::loopback(parse_url($redirect))) return false;
        $withoutPort = static function ($uri) {
            return preg_replace('~^(http://(?:127[.]0[.]0[.]1|localhost|\[::1\])):[0-9]+(?=/|\?|$)~D', '$1', $uri);
        };
        return in_array($withoutPort($redirect), array_map($withoutPort, $registered), true);
    }
}
