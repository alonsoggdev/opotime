<?php

declare(strict_types=1);

namespace App\Services;

// Servidor de autorización OAuth 2.1 mínimo para el MCP de OpoTime.
//
// - Registro dinámico de clientes (RFC 7591): los asistentes (Claude, ChatGPT…) se dan de alta solos.
// - Solo clientes públicos con authorization_code + PKCE S256 y refresh_token rotatorio.
// - Tokens personales sin caducidad para clientes que solo admiten una cabecera Authorization.
// - En base de datos solo se guardan hashes SHA-256 de códigos y tokens.
//
// Cada usuario autoriza a SU asistente con SU cuenta de OpoTime: el asistente (y su suscripción)
// son del usuario, y OpoTime solo le da acceso a los datos de estudio de ese usuario.
class OAuthService
{
    public const ACCESS_TTL  = 3600;            // 1 hora
    public const REFRESH_TTL = 60 * 24 * 3600;  // 60 días
    public const CODE_TTL    = 600;             // 10 minutos
    public const SCOPE       = 'study';

    // URL pública del backend, sin barra final (p. ej. https://opotime.com)
    public function issuer(): string
    {
        $configured = trim((string) env('MCP_PUBLIC_URL', ''));

        return rtrim($configured !== '' ? $configured : base_url(), '/');
    }

    public function mcpUrl(): string
    {
        return $this->issuer() . '/mcp';
    }

    // URL de la app (frontend) donde el usuario aprueba la conexión
    public function frontendUrl(): string
    {
        $default = ENVIRONMENT === 'production' ? 'https://opotime.com/app' : 'http://localhost:5173/app';

        return rtrim((string) env('FRONTEND_URL', $default), '/');
    }

    public function authorizationServerMetadata(): array
    {
        $issuer = $this->issuer();

        return [
            'issuer'                                => $issuer,
            'authorization_endpoint'                => $issuer . '/oauth/authorize',
            'token_endpoint'                        => $issuer . '/oauth/token',
            'registration_endpoint'                 => $issuer . '/oauth/register',
            'revocation_endpoint'                   => $issuer . '/oauth/revoke',
            'response_types_supported'              => ['code'],
            'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported'      => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported'                      => [self::SCOPE],
        ];
    }

    public function protectedResourceMetadata(): array
    {
        return [
            'resource'                 => $this->mcpUrl(),
            'authorization_servers'    => [$this->issuer()],
            'scopes_supported'         => [self::SCOPE],
            'bearer_methods_supported' => ['header'],
            'resource_name'            => 'OpoTime',
        ];
    }

    // ── Clientes ──────────────────────────────────────────────────────────────

    // Registro dinámico. Devuelve el cliente creado o un mensaje de error.
    public function registerClient(array $data): array|string
    {
        $uris = array_values(array_filter(array_map('strval', (array) ($data['redirect_uris'] ?? []))));
        if ($uris === [] || count($uris) > 10) {
            return 'redirect_uris es obligatorio (máximo 10)';
        }
        foreach ($uris as $uri) {
            if (! $this->validRedirectUri($uri)) {
                return "redirect_uri no válida: {$uri}";
            }
        }

        // Todos los clientes son públicos con PKCE: si piden otro método de autenticación se registran
        // igualmente y la respuesta indica 'none' (RFC 7591 permite al servidor cambiar lo pedido).

        $name     = mb_substr(trim((string) ($data['client_name'] ?? '')), 0, 150) ?: 'Asistente de IA';
        $clientId = 'opo_' . bin2hex(random_bytes(16));
        $now      = time();

        db_connect()->table('oauth_clients')->insert([
            'client_id'     => $clientId,
            'client_name'   => $name,
            'redirect_uris' => json_encode($uris, JSON_UNESCAPED_SLASHES),
            'created_at'    => date('Y-m-d H:i:s', $now),
        ]);

        return [
            'client_id'                  => $clientId,
            'client_id_issued_at'        => $now,
            'client_name'                => $name,
            'redirect_uris'              => $uris,
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => 'none',
            'scope'                      => self::SCOPE,
        ];
    }

    public function findClient(string $clientId): ?array
    {
        if ($clientId === '') {
            return null;
        }
        $row = db_connect()->table('oauth_clients')->where('client_id', $clientId)->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $row['redirect_uris'] = (array) json_decode((string) $row['redirect_uris'], true);

        return $row;
    }

    // Comprueba los parámetros de /authorize. Devuelve [cliente, null] o [null, mensaje].
    // Si el cliente o la redirect_uri no son válidos NO se debe redirigir (se muestra el error).
    public function validateAuthorizeRequest(array $params): array
    {
        $client = $this->findClient((string) ($params['client_id'] ?? ''));
        if ($client === null) {
            return [null, 'La aplicación que intenta conectarse no está registrada.'];
        }
        $redirect = (string) ($params['redirect_uri'] ?? '');
        if (! in_array($redirect, $client['redirect_uris'], true)) {
            return [null, 'La dirección de vuelta (redirect_uri) no coincide con la registrada.'];
        }

        return [$client, null];
    }

    // Errores que sí se devuelven al cliente por redirección (RFC 6749 §4.1.2.1)
    public function authorizeParamsError(array $params): ?string
    {
        if (($params['response_type'] ?? '') !== 'code') {
            return 'unsupported_response_type';
        }
        if (($params['code_challenge'] ?? '') === '' || ($params['code_challenge_method'] ?? '') !== 'S256') {
            return 'invalid_request';
        }

        return null;
    }

    // ── Códigos y tokens ──────────────────────────────────────────────────────

    public function createAuthCode(int $userId, array $client, string $redirectUri, string $codeChallenge, ?string $scope): string
    {
        $code = bin2hex(random_bytes(32));
        $now  = time();

        db_connect()->table('oauth_auth_codes')->insert([
            'code_hash'      => $this->hash($code),
            'client_id'      => $client['client_id'],
            'user_id'        => $userId,
            'redirect_uri'   => $redirectUri,
            'code_challenge' => mb_substr($codeChallenge, 0, 128),
            'scope'          => $scope,
            'expires_at'     => date('Y-m-d H:i:s', $now + self::CODE_TTL),
            'created_at'     => date('Y-m-d H:i:s', $now),
        ]);

        return $code;
    }

    // grant_type=authorization_code. Devuelve la respuesta de tokens o un código de error OAuth.
    public function exchangeCode(string $code, string $clientId, string $redirectUri, string $verifier): array|string
    {
        $db  = db_connect();
        $row = $db->table('oauth_auth_codes')->where('code_hash', $this->hash($code))->get()->getRowArray();

        if (! $row || $row['used_at'] !== null || strtotime($row['expires_at']) <= time()) {
            return 'invalid_grant';
        }
        if ($row['client_id'] !== $clientId || $row['redirect_uri'] !== $redirectUri) {
            return 'invalid_grant';
        }
        if (! $this->verifyPkce($verifier, $row['code_challenge'])) {
            return 'invalid_grant';
        }

        // Un solo uso: se marca antes de emitir tokens (si dos peticiones compiten, solo una gana)
        $db->table('oauth_auth_codes')
            ->where('id', $row['id'])
            ->where('used_at', null)
            ->update(['used_at' => date('Y-m-d H:i:s')]);
        if ($db->affectedRows() !== 1) {
            return 'invalid_grant';
        }

        $client = $this->findClient($clientId);

        return $this->issueTokens((int) $row['user_id'], $clientId, $client['client_name'] ?? 'Asistente de IA');
    }

    // grant_type=refresh_token. Rota el token de refresco (el anterior deja de valer).
    public function refresh(string $refreshToken, string $clientId): array|string
    {
        $db  = db_connect();
        $row = $db->table('mcp_tokens')
            ->where('refresh_hash', $this->hash($refreshToken))
            ->where('revoked_at', null)
            ->get()
            ->getRowArray();

        if (! $row || ($clientId !== '' && $row['client_id'] !== $clientId)) {
            return 'invalid_grant';
        }
        if ($row['refresh_expires_at'] !== null && strtotime($row['refresh_expires_at']) <= time()) {
            return 'invalid_grant';
        }

        [$access, $refresh] = [$this->newToken('opo_at_'), $this->newToken('opo_rt_')];
        $now = time();

        $db->table('mcp_tokens')
            ->where('id', $row['id'])
            ->where('refresh_hash', $row['refresh_hash'])
            ->update([
                'access_hash'        => $this->hash($access),
                'refresh_hash'       => $this->hash($refresh),
                'access_expires_at'  => date('Y-m-d H:i:s', $now + self::ACCESS_TTL),
                'refresh_expires_at' => date('Y-m-d H:i:s', $now + self::REFRESH_TTL),
            ]);
        if ($db->affectedRows() !== 1) {
            return 'invalid_grant';
        }

        return $this->tokenResponse($access, $refresh);
    }

    // Token personal (sin caducidad). Devuelve el token en claro: solo se muestra una vez.
    public function createPersonalToken(int $userId, string $name): array
    {
        $token = $this->newToken('opo_pat_');

        db_connect()->table('mcp_tokens')->insert([
            'user_id'     => $userId,
            'client_id'   => null,
            'name'        => mb_substr(trim($name), 0, 150) ?: 'Token personal',
            'access_hash' => $this->hash($token),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        return ['id' => (int) db_connect()->insertID(), 'token' => $token];
    }

    // Usuario dueño de un token de acceso válido, o null
    public function userIdForAccessToken(string $token): ?int
    {
        $db  = db_connect();
        $row = $db->table('mcp_tokens')
            ->where('access_hash', $this->hash($token))
            ->where('revoked_at', null)
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }
        if ($row['access_expires_at'] !== null && strtotime($row['access_expires_at']) <= time()) {
            return null;
        }

        // Se actualiza como mucho cada 5 minutos para no escribir en cada llamada
        if ($row['last_used_at'] === null || strtotime($row['last_used_at']) < time() - 300) {
            $db->table('mcp_tokens')->where('id', $row['id'])->update(['last_used_at' => date('Y-m-d H:i:s')]);
        }

        return (int) $row['user_id'];
    }

    // Nombre del asistente al que pertenece un token (para firmar las notas de Oppy)
    public function connectionNameForAccessToken(string $token): string
    {
        $row = db_connect()->table('mcp_tokens')->select('name')->where('access_hash', $this->hash($token))->get()->getRowArray();

        return $row['name'] ?? 'Tu asistente de IA';
    }

    // Revoca por token (RFC 7009). Siempre "funciona" para no revelar si existía.
    public function revokeToken(string $token): void
    {
        $hash = $this->hash($token);
        db_connect()->table('mcp_tokens')
            ->groupStart()->where('access_hash', $hash)->orWhere('refresh_hash', $hash)->groupEnd()
            ->where('revoked_at', null)
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);
    }

    // Conexiones activas del usuario (OAuth vigentes y tokens personales)
    public function connections(int $userId): array
    {
        $now  = date('Y-m-d H:i:s');
        $rows = db_connect()->table('mcp_tokens')
            ->select('id, client_id, name, last_used_at, created_at')
            ->where('user_id', $userId)
            ->where('revoked_at', null)
            ->groupStart()
                ->where('client_id', null)
                ->orWhere('refresh_expires_at >', $now)
                ->orWhere('access_expires_at >', $now)
            ->groupEnd()
            ->orderBy('created_at', 'DESC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $r) => [
            'id'           => (int) $r['id'],
            'name'         => $r['name'],
            'type'         => $r['client_id'] === null ? 'token' : 'oauth',
            'last_used_at' => $r['last_used_at'],
            'created_at'   => $r['created_at'],
        ], $rows);
    }

    public function revokeConnection(int $userId, int $id): bool
    {
        $db = db_connect();
        $db->table('mcp_tokens')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->where('revoked_at', null)
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);

        return $db->affectedRows() === 1;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function verifyPkce(string $verifier, string $challenge): bool
    {
        // RFC 7636: 43-128 caracteres no reservados
        if (! preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)) {
            return false;
        }
        $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($challenge, $computed);
    }

    // https siempre; http solo en localhost (clientes de escritorio). Sin fragmentos.
    public function validRedirectUri(string $uri): bool
    {
        $parts = parse_url($uri);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || isset($parts['fragment'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        $host   = strtolower($parts['host']);

        return $scheme === 'https'
            || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true));
    }

    private function issueTokens(int $userId, string $clientId, string $name): array
    {
        [$access, $refresh] = [$this->newToken('opo_at_'), $this->newToken('opo_rt_')];
        $now = time();

        db_connect()->table('mcp_tokens')->insert([
            'user_id'            => $userId,
            'client_id'          => $clientId,
            'name'               => mb_substr($name, 0, 150),
            'access_hash'        => $this->hash($access),
            'refresh_hash'       => $this->hash($refresh),
            'access_expires_at'  => date('Y-m-d H:i:s', $now + self::ACCESS_TTL),
            'refresh_expires_at' => date('Y-m-d H:i:s', $now + self::REFRESH_TTL),
            'created_at'         => date('Y-m-d H:i:s', $now),
        ]);

        return $this->tokenResponse($access, $refresh);
    }

    private function tokenResponse(string $access, string $refresh): array
    {
        return [
            'access_token'  => $access,
            'token_type'    => 'Bearer',
            'expires_in'    => self::ACCESS_TTL,
            'refresh_token' => $refresh,
            'scope'         => self::SCOPE,
        ];
    }

    private function newToken(string $prefix): string
    {
        return $prefix . bin2hex(random_bytes(32));
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
