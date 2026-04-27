<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class UserSubscriptionModel extends Model
{
    protected $table = 'user_subscriptions';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'plan_id',
        'start_date',
        'end_date',
        'status',
    ];

    public function getExpiredBetaForUser(int $userId): ?array
    {
        $sub = $this->select('user_subscriptions.*, subscription_plans.name AS plan_name')
            ->join('subscription_plans', 'subscription_plans.id = user_subscriptions.plan_id', 'left')
            ->where('user_subscriptions.user_id', $userId)
            ->where('subscription_plans.name', 'beta')
            ->where('user_subscriptions.end_date <', date('Y-m-d H:i:s'))
            ->orderBy('user_subscriptions.id', 'DESC')
            ->first();

        return $sub ?: null;
    }

    public function getActiveForUser(int $userId): ?array
    {
        $subscription = $this->select(
            'user_subscriptions.*, subscription_plans.name AS plan_name, subscription_plans.billing_cycle, subscription_plans.price',
        )
            ->join('subscription_plans', 'subscription_plans.id = user_subscriptions.plan_id', 'left')
            ->where('user_subscriptions.user_id', $userId)
            ->where('user_subscriptions.status', 'active')
            ->groupStart()
            ->where('user_subscriptions.end_date IS NULL', null, false)
            ->orWhere('user_subscriptions.end_date >=', date('Y-m-d H:i:s'))
            ->groupEnd()
            ->orderBy('user_subscriptions.id', 'DESC')
            ->first();

        return $subscription ?: null;
    }
}
