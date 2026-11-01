<?php

declare(strict_types=1);

namespace App\Controllers\Mcp;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

// Endpoints públicos OAuth 2.1 que usan los asistentes de IA para conectarse al MCP.
// El consentimiento lo da el usuario en la app (frontend), ya identificado con su cuenta.
class OAuthController extends BaseController
{
    // GET /.well-known/oauth-authorization-server
    public function authorizationServer(): ResponseInterface
    {
        return $this->json(service('oauth')->authorizationServerMetadata());
    }

    // GET /.well-known/oauth-protected-resource[/mcp]
    public function protectedResource(): ResponseInterface
    {
        return $this->json(service('oauth')->protectedResourceMetadata());
    }

    // POST /oauth/register — registro dinámico de clientes (RFC 7591)
    public function register(): ResponseInterface
    {
        $result = service('oauth')->registerClient($this->body());

        if (is_string($result)) {
            return $this->json(['error' => 'invalid_client_metadata', 'error_description' => $result], 400);
        }

        return $this->json($result, 201);
    }

    // GET /oauth/authorize — valida y manda al usuario a la pantalla de consentimiento de la app
    public function authorize(): ResponseInterface
    {
        $params = $this->request->getGet();
        $oauth  = service('oauth');

        [$client, $error] = $oauth->validateAuthorizeRequest($params);
        if ($client === null) {
            return $this->response->setStatusCode(400)
                ->setContentType('text/html')
                ->setBody('<!doctype html><meta charset="utf-8"><title>OpoTime</title><p style="font-family:sans-serif">'
                    . esc($error) . '</p>');
        }

        if (($code = $oauth->authorizeParamsError($params)) !== null) {
            return $this->response->redirect($this->withQuery($params['redirect_uri'], array_filter([
                'error' => $code,
                'error_description' => $code === 'invalid_request' ? 'Se requiere PKCE con S256' : null,
                'state' => $params['state'] ?? null,
            ])));
        }

        $keep = array_intersect_key($params, array_flip([
            'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource',
        ]));

        return $this->response->redirect($oauth->frontendUrl() . '/oauth/authorize?' . http_build_query($keep));
    }

    // POST /oauth/token
    public function token(): ResponseInterface
    {
        $data  = $this->body();
        $oauth = service('oauth');
        $grant = (string) ($data['grant_type'] ?? '');

        // client_secret_basic: el client_id llega en la cabecera Authorization (el secreto se ignora)
        if (($data['client_id'] ?? '') === ''
            && preg_match('/^Basic\s+(.+)$/i', $this->request->getHeaderLine('Authorization'), $m)
            && ($decoded = base64_decode($m[1], true)) !== false) {
            $data['client_id'] = urldecode(explode(':', $decoded, 2)[0]);
        }

        $result = match ($grant) {
            'authorization_code' => $oauth->exchangeCode(
                (string) ($data['code'] ?? ''),
                (string) ($data['client_id'] ?? ''),
                (string) ($data['redirect_uri'] ?? ''),
                (string) ($data['code_verifier'] ?? ''),
            ),
            'refresh_token' => $oauth->refresh((string) ($data['refresh_token'] ?? ''), (string) ($data['client_id'] ?? '')),
            default         => 'unsupported_grant_type',
        };

        if (is_string($result)) {
            return $this->json(['error' => $result], 400);
        }

        return $this->json($result)->setHeader('Cache-Control', 'no-store')->setHeader('Pragma', 'no-cache');
    }

    // POST /oauth/revoke (RFC 7009)
    public function revoke(): ResponseInterface
    {
        $token = (string) ($this->body()['token'] ?? '');
        if ($token !== '') {
            service('oauth')->revokeToken($token);
        }

        return $this->response->setStatusCode(200);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    // Acepta application/x-www-form-urlencoded (lo normal en OAuth) y JSON
    // Ojo: getJSON() lanza una excepción si el cuerpo no es JSON, así que solo se usa con ese Content-Type.
    private function body(): array
    {
        if (str_contains(strtolower($this->request->getHeaderLine('Content-Type')), 'json')) {
            try {
                $json = $this->request->getJSON(true);
            } catch (\Throwable) {
                $json = null;
            }

            return is_array($json) ? $json : [];
        }

        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }

        // Formulario en el cuerpo sin $_POST (p. ej. PUT o peticiones internas)
        parse_str((string) $this->request->getBody(), $parsed);

        return $parsed;
    }

    private function json(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)
            ->setHeader('Access-Control-Allow-Origin', '*')
            ->setJSON($data);
    }

    private function withQuery(string $url, array $query): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }
}
