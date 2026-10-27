<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class UsersController extends BaseController
{
    private function openMessages(): int
    {
        $db = \Config\Database::connect();
        return $db->tableExists('admin_messages')
            ? $db->table('admin_messages')->where('status', 'open')->countAllResults()
            : 0;
    }

    private function adminRoleId(): int
    {
        $db = \Config\Database::connect();
        return (int) ($db->table('roles')->where('name', 'admin')->get()->getRowArray()['id'] ?? 0);
    }

    private function baseViewData(string $pageTitle): array
    {
        return [
            'adminEmail'   => session()->get('admin_user_email'),
            'activeNav'    => 'users',
            'openMessages' => $this->openMessages(),
            'pageTitle'    => $pageTitle,
        ];
    }

    public function index()
    {
        $db           = \Config\Database::connect();
        $adminRoleId  = $this->adminRoleId();

        $search       = trim($this->request->getGet('q') ?? '');
        $roleFilter   = $this->request->getGet('role') ?? '';
        $statusFilter = $this->request->getGet('status') ?? '';
        $page         = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage      = 25;

        if (! in_array($roleFilter, ['user', 'vip', 'admin', ''], true)) {
            $roleFilter = '';
        }
        if (! in_array($statusFilter, ['trial', 'subscribed', 'vip', 'expired', ''], true)) {
            $statusFilter = '';
        }

        $params     = [];
        $conditions = '1 = 1';

        if ($roleFilter !== '') {
            $conditions .= ' AND r.name = ?';
            $params[]    = $roleFilter;
        }

        if ($search !== '') {
            $conditions .= ' AND u.email LIKE ?';
            $params[]    = '%' . $search . '%';
        }

        $statusCond = '';
        if ($statusFilter === 'vip') {
            $statusCond = " AND r.name = 'vip'";
        } elseif ($statusFilter === 'subscribed') {
            $statusCond = " AND us.id IS NOT NULL AND r.name NOT IN ('vip', 'admin')";
        } elseif ($statusFilter === 'trial') {
            $statusCond = " AND us.id IS NULL AND r.name NOT IN ('vip', 'admin') AND u.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)";
        } elseif ($statusFilter === 'expired') {
            $statusCond = " AND us.id IS NULL AND r.name NOT IN ('vip', 'admin') AND u.created_at <= DATE_SUB(NOW(), INTERVAL 7 DAY)";
        }

        $joinSub = "LEFT JOIN user_subscriptions us
                        ON us.user_id = u.id
                        AND us.status = 'active'
                        AND (us.end_date IS NULL OR us.end_date > NOW())";

        $total = (int) $db->query("
            SELECT COUNT(*) as cnt
            FROM users u
            JOIN roles r ON r.id = u.role_id
            $joinSub
            WHERE $conditions $statusCond
        ", $params)->getRowArray()['cnt'];

        $offset = ($page - 1) * $perPage;
        $limitParams = array_merge($params, [$perPage, $offset]);

        $users = $db->query("
            SELECT u.id, u.email, u.created_at, u.provider, r.name as role_name,
                   us.id as sub_id, us.status as sub_status, us.start_date, us.end_date,
                   sp.name as plan_name, sp.billing_cycle,
                   (SELECT MIN(start_date) FROM user_subscriptions WHERE user_id = u.id) as first_sub_date
            FROM users u
            JOIN roles r ON r.id = u.role_id
            $joinSub
            LEFT JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE $conditions $statusCond
            ORDER BY u.created_at DESC
            LIMIT ? OFFSET ?
        ", $limitParams)->getResultArray();

        $trialCutoff = date('Y-m-d H:i:s', strtotime('-7 days'));
        foreach ($users as &$u) {
            $u['trial_ends_at'] = date('Y-m-d H:i:s', strtotime($u['created_at'] . ' +7 days'));
            if ($u['role_name'] === 'admin') {
                $u['access_state'] = 'admin';
            } elseif ($u['role_name'] === 'vip') {
                $u['access_state'] = 'vip';
            } elseif ($u['sub_id']) {
                $u['access_state'] = 'subscribed';
            } elseif ($u['created_at'] > $trialCutoff) {
                $u['access_state'] = 'trial';
            } else {
                $u['access_state'] = 'expired';
            }
        }
        unset($u);

        $stats = $db->query("
            SELECT
                COUNT(*) as total,
                SUM(CASE WHEN r.name = 'vip' THEN 1 ELSE 0 END) as vip_count,
                SUM(CASE WHEN r.name != 'vip' AND us.id IS NOT NULL THEN 1 ELSE 0 END) as subscribed_count,
                SUM(CASE WHEN r.name != 'vip' AND us.id IS NULL
                              AND u.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as trial_count,
                SUM(CASE WHEN r.name != 'vip' AND us.id IS NULL
                              AND u.created_at <= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as expired_count
            FROM users u
            JOIN roles r ON r.id = u.role_id
            $joinSub
            WHERE r.id != ?
        ", [$adminRoleId])->getRowArray();

        return view('admin/users/index', array_merge($this->baseViewData('Usuarios'), [
            'users'       => $users,
            'stats'       => $stats,
            'search'      => $search,
            'roleFilter'  => $roleFilter,
            'statusFilter'=> $statusFilter,
            'page'        => $page,
            'perPage'     => $perPage,
            'total'       => $total,
            'totalPages'  => max(1, (int) ceil($total / $perPage)),
        ]));
    }

    public function create()
    {
        $db    = \Config\Database::connect();
        $plans = $db->table('subscription_plans')->where('is_active', 1)->orderBy('id')->get()->getResultArray();

        return view('admin/users/form', array_merge($this->baseViewData('Nuevo usuario'), [
            'user'        => null,
            'subscription'=> null,
            'subHistory'  => [],
            'plans'       => $plans,
            'activityStats' => null,
            'errors'      => session()->getFlashdata('errors') ?? [],
            'old'         => session()->getFlashdata('old') ?? [],
            'success'     => '',
        ]));
    }

    public function store()
    {
        $email    = trim($this->request->getPost('email') ?? '');
        $password = $this->request->getPost('password') ?? '';
        $role     = $this->request->getPost('role') ?? 'user';

        $errors = [];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'El email no es válido.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'La contraseña debe tener al menos 8 caracteres.';
        }
        if (! in_array($role, ['user', 'vip'], true)) {
            $errors[] = 'Rol no válido.';
        }

        $db = \Config\Database::connect();

        if (empty($errors) && $db->table('users')->where('email', $email)->countAllResults() > 0) {
            $errors[] = 'Ya existe un usuario con ese email.';
        }

        if ($errors) {
            session()->setFlashdata('errors', $errors);
            session()->setFlashdata('old', ['email' => $email, 'role' => $role]);
            return redirect()->to('/admin/users/create');
        }

        $roleId = (int) ($db->table('roles')->where('name', $role)->get()->getRowArray()['id'] ?? 0);
        $db->table('users')->insert([
            'email'      => $email,
            'password'   => password_hash($password, PASSWORD_DEFAULT),
            'role_id'    => $roleId,
            'provider'   => 'email',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $userId = $db->insertID();

        $planId    = (int) ($this->request->getPost('plan_id') ?? 0);
        $subStatus = $this->request->getPost('sub_status') ?? 'active';
        $startDate = $this->request->getPost('start_date') ?? date('Y-m-d');
        $endDate   = trim($this->request->getPost('end_date') ?? '');

        if ($planId > 0) {
            $db->table('user_subscriptions')->insert([
                'user_id'    => $userId,
                'plan_id'    => $planId,
                'start_date' => $startDate . ' 00:00:00',
                'end_date'   => $endDate !== '' ? $endDate . ' 23:59:59' : null,
                'status'     => $subStatus,
            ]);
        }

        return redirect()->to('/admin/users/' . $userId . '/edit')->with('success', 'Usuario creado correctamente.');
    }

    public function edit(int $id)
    {
        $db = \Config\Database::connect();

        $user = $db->query("
            SELECT u.*, r.name as role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.id = ?
        ", [$id])->getRowArray();

        if (! $user) {
            return redirect()->to('/admin/users');
        }

        $subscription = $db->query("
            SELECT us.*, sp.name as plan_name, sp.billing_cycle, sp.price
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.user_id = ? AND us.status = 'active'
              AND (us.end_date IS NULL OR us.end_date > NOW())
            ORDER BY us.id DESC LIMIT 1
        ", [$id])->getRowArray() ?: null;

        $subHistory = $db->query("
            SELECT us.*, sp.name as plan_name, sp.billing_cycle, sp.price
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.user_id = ?
            ORDER BY us.id DESC
        ", [$id])->getResultArray();

        $plans = $db->table('subscription_plans')->where('is_active', 1)->orderBy('id')->get()->getResultArray();

        $activityStats = $db->query("
            SELECT
                (SELECT COUNT(*) FROM user_topics    WHERE user_id = ?) as topic_count,
                (SELECT COUNT(*) FROM study_sessions WHERE user_id = ?) as session_count,
                (SELECT COUNT(*) FROM mock_exams     WHERE user_id = ?) as mock_count,
                (SELECT COUNT(*) FROM topic_reviews  WHERE user_id = ?) as review_count,
                (SELECT MAX(created_at) FROM user_tokens WHERE user_id = ?) as last_seen_at
        ", [$id, $id, $id, $id, $id])->getRowArray();

        return view('admin/users/form', array_merge($this->baseViewData('Editar usuario'), [
            'user'          => $user,
            'subscription'  => $subscription,
            'subHistory'    => $subHistory,
            'plans'         => $plans,
            'activityStats' => $activityStats,
            'errors'        => session()->getFlashdata('errors') ?? [],
            'old'           => session()->getFlashdata('old') ?? [],
            'success'       => session()->getFlashdata('success') ?? '',
        ]));
    }

    public function update(int $id)
    {
        $db = \Config\Database::connect();
        $adminRoleId = $this->adminRoleId();

        $user = $db->table('users')->where('id', $id)->get()->getRowArray();
        if (! $user) {
            return redirect()->to('/admin/users');
        }

        // Admin accounts can be edited, but their role is never changed from here
        $isAdmin = (int) $user['role_id'] === $adminRoleId;

        $email    = trim($this->request->getPost('email') ?? '');
        $password = $this->request->getPost('password') ?? '';
        $role     = $isAdmin ? 'admin' : ($this->request->getPost('role') ?? 'user');

        $errors = [];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'El email no es válido.';
        }
        if (! $isAdmin && ! in_array($role, ['user', 'vip'], true)) {
            $errors[] = 'Rol no válido.';
        }
        if ($password !== '' && strlen($password) < 8) {
            $errors[] = 'La contraseña debe tener al menos 8 caracteres.';
        }
        if (empty($errors) && $db->table('users')->where('email', $email)->where('id !=', $id)->countAllResults() > 0) {
            $errors[] = 'Ya existe otro usuario con ese email.';
        }

        if ($errors) {
            session()->setFlashdata('errors', $errors);
            return redirect()->to('/admin/users/' . $id . '/edit');
        }

        $updateData = ['email' => $email];
        if (! $isAdmin) {
            $updateData['role_id'] = (int) ($db->table('roles')->where('name', $role)->get()->getRowArray()['id'] ?? 0);
        }
        if ($password !== '') {
            $updateData['password'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $db->table('users')->where('id', $id)->update($updateData);

        if ((int) session()->get('admin_user_id') === $id) {
            session()->set('admin_user_email', $email);
        }

        return redirect()->to('/admin/users/' . $id . '/edit')->with('success', 'Usuario actualizado correctamente.');
    }

    public function delete(int $id)
    {
        $db          = \Config\Database::connect();
        $adminRoleId = $this->adminRoleId();

        $user = $db->table('users')->where('id', $id)->where('role_id !=', $adminRoleId)->get()->getRowArray();
        if (! $user) {
            return redirect()->to('/admin/users');
        }

        $studyTables = ['topic_reviews', 'study_sessions', 'user_topics', 'user_exams', 'processes', 'mock_exams', 'user_preferences', 'admin_messages'];
        foreach ($studyTables as $table) {
            if ($db->tableExists($table)) {
                $db->table($table)->where('user_id', $id)->delete();
            }
        }
        $db->table('user_subscriptions')->where('user_id', $id)->delete();
        $db->table('user_tokens')->where('user_id', $id)->delete();
        $db->table('users')->where('id', $id)->delete();

        return redirect()->to('/admin/users')->with('success', 'Usuario eliminado correctamente.');
    }

    public function updateSubscription(int $id)
    {
        $db    = \Config\Database::connect();
        $planId = (int) ($this->request->getPost('plan_id') ?? 0);

        if ($planId <= 0) {
            return redirect()->to('/admin/users/' . $id . '/edit')->with('error', 'Selecciona un plan.');
        }

        $subStatus = $this->request->getPost('sub_status') ?? 'active';
        $startDate = $this->request->getPost('start_date') ?? date('Y-m-d');
        $endDate   = trim($this->request->getPost('end_date') ?? '');
        $subId     = (int) ($this->request->getPost('sub_id') ?? 0);

        $data = [
            'user_id'    => $id,
            'plan_id'    => $planId,
            'start_date' => $startDate . ' 00:00:00',
            'end_date'   => $endDate !== '' ? $endDate . ' 23:59:59' : null,
            'status'     => $subStatus,
        ];

        if ($subId > 0) {
            $db->table('user_subscriptions')->where('id', $subId)->where('user_id', $id)->update($data);
        } else {
            $db->table('user_subscriptions')->insert($data);
        }

        return redirect()->to('/admin/users/' . $id . '/edit')->with('success', 'Suscripción guardada.');
    }

    public function toggleVip(int $id)
    {
        $db          = \Config\Database::connect();
        $adminRoleId = $this->adminRoleId();

        $user = $db->table('users')->where('id', $id)->where('role_id !=', $adminRoleId)->get()->getRowArray();
        if (! $user) {
            return redirect()->to('/admin/users');
        }

        $currentRole = $db->table('roles')->where('id', $user['role_id'])->get()->getRowArray();
        $isVip       = ($currentRole['name'] ?? '') === 'vip';

        $targetRole  = $isVip ? 'user' : 'vip';
        $newRoleId   = (int) ($db->table('roles')->where('name', $targetRole)->get()->getRowArray()['id'] ?? 0);

        if ($newRoleId) {
            $db->table('users')->where('id', $id)->update(['role_id' => $newRoleId]);
        }

        $msg = $isVip ? 'Rol VIP eliminado.' : 'Usuario marcado como VIP.';
        return redirect()->to('/admin/users/' . $id . '/edit')->with('success', $msg);
    }

    public function cancelSubscription(int $id)
    {
        $db    = \Config\Database::connect();
        $subId = (int) ($this->request->getPost('sub_id') ?? 0);

        if ($subId > 0) {
            $db->table('user_subscriptions')
               ->where('id', $subId)
               ->where('user_id', $id)
               ->update(['status' => 'cancelled', 'end_date' => date('Y-m-d H:i:s')]);
        }

        return redirect()->to('/admin/users/' . $id . '/edit')->with('success', 'Suscripción cancelada.');
    }
}
