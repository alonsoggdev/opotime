<?php

declare(strict_types=1);

namespace App\Controllers\Mcp;

use App\Controllers\BaseController;
use App\Libraries\Mcp\McpServer;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

// POST /mcp — servidor MCP de OpoTime (Streamable HTTP, respuestas JSON sin SSE).
// Autenticación: Bearer con un token emitido por el OAuth de OpoTime o un token personal.
class McpController extends BaseController
{
    public function handle(): ResponseInterface
    {
        $oauth = service('oauth');
        $token = $this->bearer();
        $userId = $token !== null ? $oauth->userIdForAccessToken($token) : null;

        if ($userId === null) {
            return $this->response->setStatusCode(401)
                ->setHeader('WWW-Authenticate', sprintf(
                    'Bearer resource_metadata="%s/.well-known/oauth-protected-resource/mcp"',
                    $oauth->issuer(),
                ))
                ->setJSON(['error' => 'invalid_token', 'error_description' => 'Conecta tu cuenta de OpoTime']);
        }

        $user = (new UserModel())->findWithRole($userId);
        if ($user === null || ! service('access')->hasAccess($user)) {
            return $this->response->setStatusCode(403)
                ->setJSON(['error' => 'insufficient_scope', 'error_description' => 'Tu cuenta de OpoTime no tiene acceso activo']);
        }

        $payload = json_decode((string) $this->request->getBody(), true);
        if ($payload === null) {
            return $this->response->setStatusCode(400)
                ->setJSON(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
        }

        $server   = new McpServer($userId, $oauth->connectionNameForAccessToken($token));
        $response = $server->handle($payload);

        // Solo notificaciones o respuestas: 202 sin cuerpo
        if ($response === null) {
            return $this->response->setStatusCode(202);
        }

        return $this->response->setJSON($response);
    }

    // GET/DELETE /mcp — este servidor no abre flujos SSE ni mantiene sesiones
    public function notAllowed(): ResponseInterface
    {
        return $this->response->setStatusCode(405)->setHeader('Allow', 'POST');
    }

    private function bearer(): ?string
    {
        if (preg_match('/^Bearer\s+(.+)$/i', $this->request->getHeaderLine('Authorization'), $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
