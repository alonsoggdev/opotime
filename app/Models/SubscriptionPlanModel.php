<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class SubscriptionPlanModel extends Model
{
    protected $table = 'subscription_plans';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'name',
        'price',
        'billing_cycle',
        'is_active',
    ];

    public function getActivePlans(): array
    {
        return $this->where('is_active', 1)->findAll();
    }
}
