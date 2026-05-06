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

        // ── User totals ─────────────────────────────────────────────────────────
        $totalUsers    = $db->table('users')->where('role_id !=', $adminRoleId)->countAllResults();
        $newUsersWeek  = $db->table('users')->where('role_id !=', $adminRoleId)->where('created_at >=', date('Y-m-d H:i:s', strtotime('-7 days')))->countAllResults();
        $newUsersMonth = $db->table('users')->where('role_id !=', $adminRoleId)->where('created_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))->countAllResults();

        // Paying subscribers
        $payingSubs = (int) $db->query("
            SELECT COUNT(DISTINCT us.user_id) as cnt
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            AND sp.price > 0
        ")->getRowArray()['cnt'];

        // Free active subs (beta lifetime), excluding VIP/admin
        $freeActiveSubs = (int) $db->query("
            SELECT COUNT(DISTINCT us.user_id) as cnt
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            JOIN users u ON u.id = us.user_id
            WHERE us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            AND sp.price = 0
            AND u.role_id NOT IN (?, ?)
        ", [$adminRoleId, $vipRoleId])->getRowArray()['cnt'];

        $vipUsers = (int) $db->table('users')->where('role_id', $vipRoleId)->countAllResults();

        $subsByPlan = $db->query("
            SELECT sp.name as plan_name, sp.billing_cycle, sp.price, COUNT(*) as cnt
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            GROUP BY us.plan_id
            ORDER BY sp.price DESC
        ")->getResultArray();

        $mrr = 0.0;
        foreach ($subsByPlan as $plan) {
            $price = (float) $plan['price'];
            $count = (int)   $plan['cnt'];
            $mrr  += $plan['billing_cycle'] === 'yearly' ? ($price / 12) * $count : $price * $count;
        }

        $trialCutoff  = date('Y-m-d H:i:s', strtotime('-7 days'));
        $trialUsers   = (int) $db->query("
            SELECT COUNT(*) as cnt FROM users u
            LEFT JOIN user_subscriptions us ON us.user_id = u.id AND us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            WHERE us.id IS NULL AND u.role_id NOT IN (?, ?) AND u.created_at > ?
        ", [$adminRoleId, $vipRoleId, $trialCutoff])->getRowArray()['cnt'];

        $expiredTrials = (int) $db->query("
            SELECT COUNT(*) as cnt FROM users u
            LEFT JOIN user_subscriptions us ON us.user_id = u.id AND us.status = 'active' AND (us.end_date IS NULL OR us.end_date > NOW())
            WHERE us.id IS NULL AND u.role_id NOT IN (?, ?) AND u.created_at <= ?
        ", [$adminRoleId, $vipRoleId, $trialCutoff])->getRowArray()['cnt'];

        $conversionRate = $totalUsers > 0 ? round(($payingSubs / $totalUsers) * 100, 1) : 0.0;

        $openMessages = $db->tableExists('admin_messages')
            ? $db->table('admin_messages')->where('status', 'open')->countAllResults()
            : 0;

        // ── Activity analytics ───────────────────────────────────────────────────
        $hasActivityTable = $db->tableExists('user_activity_logs');

        $dauToday = 0;
        $mauMonth = 0;
        $dauLast30     = [];
        $activityByHour = [];

        if ($hasActivityTable) {
            $dauToday = (int) ($db->query("
                SELECT COUNT(DISTINCT ual.user_id) as cnt
                FROM user_activity_logs ual
                JOIN users u ON u.id = ual.user_id
                WHERE ual.date = CURDATE() AND u.role_id != ?
            ", [$adminRoleId])->getRowArray()['cnt'] ?? 0);

            $mauMonth = (int) ($db->query("
                SELECT COUNT(DISTINCT ual.user_id) as cnt
                FROM user_activity_logs ual
                JOIN users u ON u.id = ual.user_id
                WHERE ual.date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) AND u.role_id != ?
            ", [$adminRoleId])->getRowArray()['cnt'] ?? 0);

            $dauLast30 = $db->query("
                SELECT ual.date, COUNT(DISTINCT ual.user_id) as dau
                FROM user_activity_logs ual
                JOIN users u ON u.id = ual.user_id
                WHERE ual.date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) AND u.role_id != ?
                GROUP BY ual.date
                ORDER BY ual.date ASC
            ", [$adminRoleId])->getResultArray();

            $activityByHour = $db->query("
                SELECT HOUR(ual.last_seen) as hour, COUNT(*) as cnt
                FROM user_activity_logs ual
                JOIN users u ON u.id = ual.user_id
                WHERE ual.date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) AND u.role_id != ?
                GROUP BY HOUR(ual.last_seen)
                ORDER BY hour ASC
            ", [$adminRoleId])->getResultArray();
        }

        // New users per day (last 30 days)
        $newUsersPerDay = $db->query("
            SELECT DATE(created_at) as date, COUNT(*) as cnt
            FROM users
            WHERE role_id != ? AND created_at >= DATE_SUB(NOW(), INTERVAL 29 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date ASC
        ", [$adminRoleId])->getResultArray();

        // Study sessions per day (last 30 days)
        $studySessionsPerDay = $db->query("
            SELECT DATE(ss.started_at) as date,
                   COUNT(*) as sessions,
                   COALESCE(SUM(ss.duration_minutes), 0) as total_minutes
            FROM study_sessions ss
            JOIN users u ON u.id = ss.user_id
            WHERE ss.started_at >= DATE_SUB(NOW(), INTERVAL 29 DAY) AND u.role_id != ?
            GROUP BY DATE(ss.started_at)
            ORDER BY date ASC
        ", [$adminRoleId])->getResultArray();

        // Topic reviews per day (last 30 days)
        $reviewsPerDay = $db->query("
            SELECT DATE(tr.reviewed_at) as date, COUNT(*) as cnt
            FROM topic_reviews tr
            JOIN users u ON u.id = tr.user_id
            WHERE tr.reviewed_at >= DATE_SUB(NOW(), INTERVAL 29 DAY) AND u.role_id != ?
            GROUP BY DATE(tr.reviewed_at)
            ORDER BY date ASC
        ", [$adminRoleId])->getResultArray();

        // Mock exams per day (last 30 days)
        $mockExamsPerDay = $db->query("
            SELECT DATE(mer.created_at) as date, COUNT(DISTINCT me.id) as cnt
            FROM mock_exams me
            JOIN mock_exam_results mer ON mer.mock_exam_id = me.id
            JOIN users u ON u.id = me.user_id
            WHERE mer.created_at >= DATE_SUB(NOW(), INTERVAL 29 DAY) AND u.role_id != ?
            GROUP BY DATE(mer.created_at)
            ORDER BY date ASC
        ", [$adminRoleId])->getResultArray();

        // Average study session duration (all time, completed sessions, non-admin)
        $avgSessionDuration = (float) ($db->query("
            SELECT ROUND(AVG(ss.duration_minutes), 1) as avg_min
            FROM study_sessions ss
            JOIN users u ON u.id = ss.user_id
            WHERE ss.duration_minutes IS NOT NULL AND ss.duration_minutes > 0 AND u.role_id != ?
        ", [$adminRoleId])->getRowArray()['avg_min'] ?? 0);

        // Total study minutes this month (non-admin)
        $totalStudyMinutesMonth = (int) ($db->query("
            SELECT COALESCE(SUM(ss.duration_minutes), 0) as total
            FROM study_sessions ss
            JOIN users u ON u.id = ss.user_id
            WHERE ss.started_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
              AND ss.duration_minutes IS NOT NULL
              AND u.role_id != ?
        ", [$adminRoleId])->getRowArray()['total'] ?? 0);

        // Sessions today (non-admin)
        $sessionsToday = (int) ($db->query("
            SELECT COUNT(*) as cnt
            FROM study_sessions ss
            JOIN users u ON u.id = ss.user_id
            WHERE DATE(ss.started_at) = CURDATE() AND u.role_id != ?
        ", [$adminRoleId])->getRowArray()['cnt'] ?? 0);

        // Reviews today (non-admin)
        $reviewsToday = (int) ($db->query("
            SELECT COUNT(*) as cnt
            FROM topic_reviews tr
            JOIN users u ON u.id = tr.user_id
            WHERE DATE(tr.reviewed_at) = CURDATE() AND u.role_id != ?
        ", [$adminRoleId])->getRowArray()['cnt'] ?? 0);

        // ── Build chart data arrays (filled date range, last 30 days) ────────────
        $dateRange = [];
        for ($i = 29; $i >= 0; $i--) {
            $dateRange[] = date('Y-m-d', strtotime("-{$i} days"));
        }

        $dauByDate       = array_column($dauLast30, 'dau', 'date');
        $newUsersByDate  = array_column($newUsersPerDay, 'cnt', 'date');
        $sessionsByDate  = array_column($studySessionsPerDay, 'sessions', 'date');
        $minutesByDate   = array_column($studySessionsPerDay, 'total_minutes', 'date');
        $reviewsByDate   = array_column($reviewsPerDay, 'cnt', 'date');
        $mockExamsByDate = array_column($mockExamsPerDay, 'cnt', 'date');

        $chartLabels      = [];
        $chartDau         = [];
        $chartNewUsers    = [];
        $chartSessions    = [];
        $chartMinutes     = [];
        $chartReviews     = [];
        $chartMockExams   = [];

        foreach ($dateRange as $date) {
            $chartLabels[]    = date('d/m', strtotime($date));
            $chartDau[]       = (int) ($dauByDate[$date] ?? 0);
            $chartNewUsers[]  = (int) ($newUsersByDate[$date] ?? 0);
            $chartSessions[]  = (int) ($sessionsByDate[$date] ?? 0);
            $chartMinutes[]   = (int) ($minutesByDate[$date] ?? 0);
            $chartReviews[]   = (int) ($reviewsByDate[$date] ?? 0);
            $chartMockExams[] = (int) ($mockExamsByDate[$date] ?? 0);
        }

        // Activity by hour — fill gaps 0-23
        $hourCounts = array_fill(0, 24, 0);
        foreach ($activityByHour as $row) {
            $hourCounts[(int) $row['hour']] = (int) $row['cnt'];
        }

        $chartHourLabels = array_map(fn($h) => sprintf('%02d:00', $h), range(0, 23));
        $chartHourData   = array_values($hourCounts);

        // User status donut
        $chartStatusLabels = ['De pago', 'Beta gratuito', 'VIP', 'En trial', 'Trial expirado'];
        $chartStatusData   = [$payingSubs, $freeActiveSubs, $vipUsers, $trialUsers, $expiredTrials];

        return view('admin/dashboard', [
            'adminEmail'     => session()->get('admin_user_email'),
            'activeNav'      => 'dashboard',
            'openMessages'   => $openMessages,
            // User KPIs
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
            // Activity KPIs
            'dauToday'                => $dauToday,
            'mauMonth'                => $mauMonth,
            'sessionsToday'           => $sessionsToday,
            'reviewsToday'            => $reviewsToday,
            'avgSessionDuration'      => $avgSessionDuration,
            'totalStudyMinutesMonth'  => $totalStudyMinutesMonth,
            // Chart data
            'chartLabels'       => json_encode($chartLabels),
            'chartDau'          => json_encode($chartDau),
            'chartNewUsers'     => json_encode($chartNewUsers),
            'chartSessions'     => json_encode($chartSessions),
            'chartMinutes'      => json_encode($chartMinutes),
            'chartReviews'      => json_encode($chartReviews),
            'chartMockExams'    => json_encode($chartMockExams),
            'chartHourLabels'   => json_encode($chartHourLabels),
            'chartHourData'     => json_encode($chartHourData),
            'chartStatusLabels' => json_encode($chartStatusLabels),
            'chartStatusData'   => json_encode($chartStatusData),
        ]);
    }
}
