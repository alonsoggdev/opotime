<?php

namespace App\Filters;

use App\Models\UserTokenModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminAuthFilter implements FilterInterface
{
    public const REMEMBER_COOKIE = 'admin_remember';
    public const REMEMBER_TTL    = 30 * 24 * 60 * 60;

    public function before(RequestInterface $request, $arguments = null)
    {
        if (!session()->get('admin_user_id') && !self::restoreFromRememberCookie($request)) {
            return redirect()->to('/admin/login');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void {}

    /**
     * Rebuilds the admin session from the "remember me" cookie, if it holds a valid admin token.
     */
    public static function restoreFromRememberCookie(RequestInterface $request): bool
    {
        $token = (string) $request->getCookie(self::REMEMBER_COOKIE);

        if ($token === '') {
            return false;
        }

        $tokenModel = new UserTokenModel();
        $tokenRow   = $tokenModel->findValidToken($token);

        if ($tokenRow === null) {
            return false;
        }

        if (strtotime($tokenRow['expires_at']) <= time()) {
            $tokenModel->delete($tokenRow['id']);
            return false;
        }

        $user = \Config\Database::connect()->table('users u')
            ->select('u.id, u.email')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $tokenRow['user_id'])
            ->where('r.name', 'admin')
            ->get()->getRowArray();

        if (!$user) {
            return false;
        }

        session()->set([
            'admin_user_id'    => $user['id'],
            'admin_user_email' => $user['email'],
        ]);

        return true;
    }
}
