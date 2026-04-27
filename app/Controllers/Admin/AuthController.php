<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class AuthController extends BaseController
{
    public function login()
    {
        if (session()->get('admin_user_id')) {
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

            return redirect()->to('/admin/dashboard');
        }

        return view('admin/login');
    }

    public function logout()
    {
        session()->destroy();
        return redirect()->to('/admin/login');
    }
}
