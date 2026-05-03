<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index()
    {
        $db = \Config\Database::connect();

        $adminRoleId = (int) ($db->table('roles')->where('name', 'admin')->get()->getRowArray()['id'] ?? 0);
        $vipRoleId   = (int) ($db->table('roles')->where('name', 'vip')->get()->getRowArray()['id'] ?? 0);

        // Total non-admin users (includes VIP, beta, trial, etc.)
        $totalUsers    = $db->table('users')->where('role_id !=', $adminRoleId)->countAllResults();
        $newUsersWeek  = $db->table('users')->where('role_id !=', $adminRoleId)->where('created_at >=', date('Y-m-d H:i:s', strtotime('-7 days')))->countAllResults();
        $newUsersMonth = $db->table('users')->where('role_id !=', $adminRoleId)->where('created_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))->countAllResults();

        // Paying subscribers: active sub with price > 0
        $payingSubs = (int) $db->query("
            SELECT COUNT(DISTINCT us.user_id) as cnt
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            AND sp.price > 0
        ")->getRowArray()['cnt'];

        // Free active subs: active sub with price = 0 (beta lifetime), user is not VIP/admin
        $freeActiveSubs = (int) $db->query("
            SELECT COUNT(DISTINCT us.user_id) as cnt
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            JOIN users u ON u.id = us.user_id
            WHERE us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            AND sp.price = 0
            AND u.role_id NOT IN (?, ?)
        ", [$adminRoleId, $vipRoleId])->getRowArray()['cnt'];

        // VIP users
        $vipUsers = (int) $db->table('users')->where('role_id', $vipRoleId)->countAllResults();

        // Subscriptions breakdown by plan (all active, for the plan table)
        $subsByPlan = $db->query("
            SELECT sp.name as plan_name, sp.billing_cycle, sp.price, COUNT(*) as cnt
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            GROUP BY us.plan_id
            ORDER BY sp.price DESC
        ")->getResultArray();

        // MRR — only paying plans (price > 0)
        $mrr = 0.0;
        foreach ($subsByPlan as $plan) {
            $price = (float) $plan['price'];
            $count = (int)   $plan['cnt'];
            $mrr  += $plan['billing_cycle'] === 'yearly' ? ($price / 12) * $count : $price * $count;
        }

        // Trial: no active sub, not VIP, not admin, registered < 7 days ago
        $trialCutoff  = date('Y-m-d H:i:s', strtotime('-7 days'));
        $trialUsers   = (int) $db->query("
            SELECT COUNT(*) as cnt FROM users u
            LEFT JOIN user_subscriptions us ON us.user_id = u.id AND us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            WHERE us.id IS NULL AND u.role_id NOT IN (?, ?) AND u.created_at > ?
        ", [$adminRoleId, $vipRoleId, $trialCutoff])->getRowArray()['cnt'];

        // Expired: no active sub, not VIP, not admin, registered > 7 days ago
        $expiredTrials = (int) $db->query("
            SELECT COUNT(*) as cnt FROM users u
            LEFT JOIN user_subscriptions us ON us.user_id = u.id AND us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            WHERE us.id IS NULL AND u.role_id NOT IN (?, ?) AND u.created_at <= ?
        ", [$adminRoleId, $vipRoleId, $trialCutoff])->getRowArray()['cnt'];

        // Conversion: paying subscribers / total non-admin users
        $conversionRate = $totalUsers > 0 ? round(($payingSubs / $totalUsers) * 100, 1) : 0.0;

        // Last 15 users
        $recentUsers = $db->query("
            SELECT u.id, u.email, u.created_at, r.name as role_name,
                   us.status as sub_status, sp.name as plan_name, sp.price as plan_price
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN user_subscriptions us ON us.user_id = u.id AND us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            LEFT JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE u.role_id != ?
            ORDER BY u.created_at DESC
            LIMIT 15
        ", [$adminRoleId])->getResultArray();

        // Open messages
        $openMessages = $db->tableExists('admin_messages')
            ? $db->table('admin_messages')->where('status', 'open')->countAllResults()
            : 0;

        return view('admin/dashboard', [
            'adminEmail'     => session()->get('admin_user_email'),
            'activeNav'      => 'dashboard',
            'openMessages'   => $openMessages,
            'totalUsers'     => $totalUsers,
            'newUsersWeek'   => $newUsersWeek,
            'newUsersMonth'  => $newUsersMonth,
            'payingSubs'     => $payingSubs,
            'freeActiveSubs' => $freeActiveSubs,
            'vipUsers'       => $vipUsers,
            'subsByPlan'     => $subsByPlan,
            'mrr'            => $mrr,
            'arr'            => $mrr * 12,
            'trialUsers'     => $trialUsers,
            'expiredTrials'  => $expiredTrials,
            'conversionRate' => $conversionRate,
            'recentUsers'    => $recentUsers,
        ]);
    }
}
