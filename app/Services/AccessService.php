<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\UserSubscriptionModel;
use DateTimeImmutable;
use DateTimeZone;

class AccessService
{
    public function hasAccess(array $user): bool
    {
        if (in_array($user['role_name'] ?? null, ['admin', 'vip'], true)) {
            return true;
        }

        if (! empty($user['id']) && $this->hasActiveSubscription((int) $user['id'])) {
            return true;
        }

        return $this->isInTrialPeriod($user['created_at'] ?? null);
    }

    public function getAccessState(array $user): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if (($user['role_name'] ?? null) === 'admin') {
            return [
                'has_access'    => true,
                'source'        => 'admin',
                'trial_ends_at' => null,
                'subscription'  => null,
                'is_beta_alumni'=> false,
            ];
        }

        if (($user['role_name'] ?? null) === 'vip') {
            return [
                'has_access'    => true,
                'source'        => 'vip',
                'trial_ends_at' => null,
                'subscription'  => null,
                'is_beta_alumni'=> false,
            ];
        }

        $subscription = ! empty($user['id']) ? $this->activeSubscription((int) $user['id']) : null;

        if ($subscription) {
            return [
                'has_access'    => true,
                'source'        => 'subscription',
                'trial_ends_at' => null,
                'subscription'  => $subscription,
                'is_beta_alumni'=> false,
            ];
        }

        $trialEndsAt = $this->trialEndsAt($user['created_at'] ?? null);
        $hasAccess   = $trialEndsAt !== null && $trialEndsAt > $now;

        $isBetaAlumni = !$hasAccess && !empty($user['id'])
            && (new UserSubscriptionModel())->getExpiredBetaForUser((int) $user['id']) !== null;

        return [
            'has_access'    => $hasAccess,
            'source'        => $hasAccess ? 'trial' : 'none',
            'trial_ends_at' => $trialEndsAt?->format('Y-m-d H:i:s'),
            'subscription'  => null,
            'is_beta_alumni'=> $isBetaAlumni,
        ];
    }

    private function hasActiveSubscription(int $userId): bool
    {
        return $this->activeSubscription($userId) !== null;
    }

    private function activeSubscription(int $userId): ?array
    {
        return (new UserSubscriptionModel())
            ->getActiveForUser($userId);
    }

    private function isInTrialPeriod(?string $createdAt): bool
    {
        $trialEndsAt = $this->trialEndsAt($createdAt);

        if ($trialEndsAt === null) {
            return false;
        }

        return $trialEndsAt > new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function trialEndsAt(?string $createdAt): ?DateTimeImmutable
    {
        if ($createdAt === null || $createdAt === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($createdAt, new DateTimeZone('UTC')))->modify('+7 days');
        } catch (\Throwable $exception) {
            return null;
        }
    }
}
