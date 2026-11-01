<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Conexiones de asistentes de IA (Claude, ChatGPT…) al MCP de OpoTime, desde la app:
// consentimiento OAuth, lista de conexiones, tokens personales y desconexión.
class AiConnectionController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/mcp/connections
    public function index(): ResponseInterface
    {
        return $this->respond([
            'url'         => service('oauth')->mcpUrl(),
            'connections' => service('oauth')->connections($this->userId()),
        ]);
    }

    // POST /api/mcp/tokens — { name } → token personal (solo se muestra esta vez)
    public function createToken(): ResponseInterface
    {
        $name = trim((string) ($this->payload()['name'] ?? ''));

        return $this->respondCreated([
            ...service('oauth')->createPersonalToken($this->userId(), $name !== '' ? $name : 'Token personal'),
            'url' => service('oauth')->mcpUrl(),
        ]);
    }

    // DELETE /api/mcp/connections/:id
    public function revoke(int $id): ResponseInterface
    {
        return service('oauth')->revokeConnection($this->userId(), $id)
            ? $this->respondDeleted(['deleted' => true])
            : $this->failNotFound('Conexión no encontrada');
    }

    // GET /api/oauth/authorize?client_id&redirect_uri… — datos para la pantalla de consentimiento
    public function consentInfo(): ResponseInterface
    {
        $params = $this->request->getGet();
        $oauth  = service('oauth');

        [$client, $error] = $oauth->validateAuthorizeRequest($params);
        if ($client === null) {
            return $this->fail($error);
        }
        if ($oauth->authorizeParamsError($params) !== null) {
            return $this->fail('La petición de conexión no es válida (falta PKCE).');
        }

        return $this->respond([
            'client_name'  => $client['client_name'],
            'redirect_host' => parse_url((string) $params['redirect_uri'], PHP_URL_HOST),
        ]);
    }

    // POST /api/oauth/authorize — { ...parámetros de /authorize, approve: bool } → { redirect_url }
    public function consent(): ResponseInterface
    {
        $data  = $this->payload();
        $oauth = service('oauth');

        [$client, $error] = $oauth->validateAuthorizeRequest($data);
        if ($client === null) {
            return $this->fail($error);
        }

        $redirect = (string) $data['redirect_uri'];
        $state    = isset($data['state']) && $data['state'] !== '' ? (string) $data['state'] : null;

        if (($code = $oauth->authorizeParamsError($data)) !== null) {
            return $this->respond(['redirect_url' => $this->withQuery($redirect, array_filter(['error' => $code, 'state' => $state]))]);
        }
        if (empty($data['approve'])) {
            return $this->respond(['redirect_url' => $this->withQuery($redirect, array_filter(['error' => 'access_denied', 'state' => $state]))]);
        }

        $authCode = $oauth->createAuthCode(
            $this->userId(),
            $client,
            $redirect,
            (string) $data['code_challenge'],
            isset($data['scope']) ? mb_substr((string) $data['scope'], 0, 255) : null,
        );

        return $this->respond(['redirect_url' => $this->withQuery($redirect, array_filter([
            'code'  => $authCode,
            'state' => $state,
            'iss'   => $oauth->issuer(),
        ]))]);
    }

    private function withQuery(string $url, array $query): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    private function userId(): int
    {
        return (int) $this->request->user['id'];
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : [];
    }
}
