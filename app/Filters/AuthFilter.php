<?php

declare(strict_types=1);

namespace App\Filters;

use App\HTTP\Request as AppRequest;
use App\Models\UserModel;
use App\Models\UserTokenModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $token = $this->bearerToken($request);

        if ($token === null) {
            return $this->unauthorized();
        }

        $tokenModel = new UserTokenModel();
        $tokenRow = $tokenModel->findValidToken($token);

        if ($tokenRow === null) {
            return $this->unauthorized();
        }

        if (! empty($tokenRow['expires_at']) && strtotime($tokenRow['expires_at']) <= time()) {
            $tokenModel->delete($tokenRow['id']);

            return $this->unauthorized();
        }

        $user = (new UserModel())->findWithRole((int) $tokenRow['user_id']);

        if ($user === null) {
            $tokenModel->delete($tokenRow['id']);

            return $this->unauthorized();
        }

        if ($request instanceof AppRequest) {
            $request->user = $user;
            $request->authToken = $token;
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function bearerToken(RequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');

        if ($header === '') {
            return null;
        }

        if (! preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return null;
        }

        return trim($matches[1]);
    }

    private function unauthorized()
    {
        return service('response')
            ->setStatusCode(401)
            ->setJSON([
                'message' => 'Unauthorized',
            ]);
    }
}
