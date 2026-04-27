<?php

declare(strict_types=1);

namespace App\Filters;

use App\Services\AccessService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AccessFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = $this->requestUser($request);

        if ($user === null) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'message' => 'Unauthorized',
                ]);
        }

        if (! service('access')->hasAccess($user)) {
            return service('response')
                ->setStatusCode(403)
                ->setJSON([
                    'message' => 'Forbidden',
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function requestUser(RequestInterface $request): ?array
    {
        return property_exists($request, 'user') ? $request->user : null;
    }
}
