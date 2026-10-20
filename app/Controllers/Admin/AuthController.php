<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Filters\AdminAuthFilter;
use App\Models\UserTokenModel;

class AuthController extends BaseController
{
    public function login()
    {
        if (session()->get('admin_user_id') || AdminAuthFilter::restoreFromRememberCookie($this->request)) {
            return redirect()->to('/admin/dashboard');
        }

        if ($this->request->getMethod() === 'POST') {
            $email    = trim($this->request->getPost('email') ?? '');
            $password = $this->request->getPost('password') ?? '';

            $db   = \Config\Database::connect();
            $user = $db->table('users u')
                ->select('u.id, u.email, u.password, r.name as role_name')
                ->join('roles r', 'r.id = u.role_id')
                ->where('u.email', $email)
                ->where('r.name', 'admin')
                ->get()->getRowArray();

            if (!$user || !password_verify($password, $user['password'])) {
                return view('admin/login', ['error' => 'Credenciales incorrectas.']);
            }

            session()->set([
                'admin_user_id'    => $user['id'],
                'admin_user_email' => $user['email'],
            ]);

            $response = redirect()->to('/admin/dashboard');

            if ($this->request->getPost('remember')) {
                $token = bin2hex(random_bytes(64));

                (new UserTokenModel())->insert([
                    'user_id'    => $user['id'],
                    'token'      => $token,
                    'expires_at' => date('Y-m-d H:i:s', time() + AdminAuthFilter::REMEMBER_TTL),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);

                $response->setCookie(AdminAuthFilter::REMEMBER_COOKIE, $token, AdminAuthFilter::REMEMBER_TTL);
            }

            return $response;
        }

        return view('admin/login');
    }

    public function logout()
    {
        $token = (string) $this->request->getCookie(AdminAuthFilter::REMEMBER_COOKIE);

        if ($token !== '') {
            (new UserTokenModel())->where('token', $token)->delete();
        }

        session()->destroy();
        return redirect()->to('/admin/login')->deleteCookie(AdminAuthFilter::REMEMBER_COOKIE);
    }
}
