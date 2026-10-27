<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\UserPreferenceModel;
use App\Models\UserTopicModel;
use App\Services\AccessService;
use App\Services\EmailService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;

// Envía el resumen diario por email: plan de hoy, estado de trial/suscripción y racha.
// Pensado para ejecutarse una vez al día vía cron (ver backend/crontab).
class SendDailyDigest extends BaseCommand
{
    protected $group       = 'app';
    protected $name        = 'digest:send';
    protected $description = 'Envía el resumen diario por email a los usuarios con el digest activado.';

    public function run(array $params): void
    {
        $db = db_connect();

        $adminRoleId = (int) ($db->table('roles')->where('name', 'admin')->get()->getRowArray()['id'] ?? 0);

        $users = $db->table('users')
            ->where('role_id !=', $adminRoleId)
            ->get()->getResultArray();

        $accessService  = new AccessService();
        $emailService    = new EmailService();
        $prefModel       = new UserPreferenceModel();
        $userTopicModel  = new UserTopicModel();

        $sent = 0;

        foreach ($users as $user) {
            try {
                $prefs = $prefModel->getForUser((int) $user['id']);

                if (($prefs['email_daily_digest'] ?? '1') === '0') {
                    continue;
                }

                $topics = $userTopicModel->findForUser((int) $user['id']);
                if (count($topics) === 0) {
                    continue; // aún no ha terminado el onboarding
                }

                $goal       = max(1, (int) ($prefs['daily_topics_goal'] ?? 3));
                $planTitles = array_slice(array_column($this->duePending($topics, (int) $user['id']), 'title'), 0, $goal);

                $accessMessage = $this->buildAccessMessage($accessService->getAccessState($user));
                $streakMessage = $this->buildStreakMessage((int) $user['id']);

                $emailService->sendDailyDigest($user, $planTitles, $accessMessage, $streakMessage);
                $sent++;
            } catch (\Throwable $e) {
                log_message('error', '[SendDailyDigest] Fallo con el usuario ' . $user['id'] . ': ' . $e->getMessage());
            }
        }

        CLI::write("Digest enviado a {$sent} usuarios.", 'green');
    }

    // Mismo criterio de "pendiente hoy" que sortedPlanTopics() en el frontend (modo inteligente):
    // sin next_review_at (no empezado) o con next_review_at vencido, sin los temas de pruebas ya
    // hechas; primero los de la prueba más cercana (a igual fecha, eliminatoria), después los más
    // importantes (sin importancia indicada = media) y por último por nº de tema.
    private function duePending(array $topics, int $userId): array
    {
        $today     = date('Y-m-d');
        $deadlines = service('process')->topicDeadlines($userId);
        $retired   = array_flip(service('process')->retiredTopicIds($userId));

        $due = array_filter($topics, static function (array $t) use ($today, $retired): bool {
            return ! isset($retired[(int) $t['topic_id']])
                && (empty($t['next_review_at']) || substr((string) $t['next_review_at'], 0, 10) <= $today);
        });

        $deadline = static fn (array $t): string => $deadlines[(int) $t['topic_id']]['date'] ?? '9999-12-31';
        $elim     = static fn (array $t): int => (int) ($deadlines[(int) $t['topic_id']]['eliminatory'] ?? false);

        usort($due, static fn (array $a, array $b): int => $deadline($a) <=> $deadline($b)
            ?: $elim($b) <=> $elim($a)
            ?: ((int) ($b['importance'] ?? 2)) <=> ((int) ($a['importance'] ?? 2))
            ?: ((int) $a['topic_number']) <=> ((int) $b['topic_number']));

        return $due;
    }

    private function buildAccessMessage(array $access): string
    {
        if ($access['source'] === 'trial' && $access['trial_ends_at']) {
            $daysLeft = max(0, (int) ceil((strtotime($access['trial_ends_at']) - time()) / 86400));

            return 'Te quedan <strong>' . $daysLeft . ' día' . ($daysLeft === 1 ? '' : 's') . '</strong> de prueba gratuita.';
        }

        if ($access['source'] === 'subscription') {
            return 'Tu suscripción está activa. ¡Sigue así!';
        }

        if (in_array($access['source'], ['vip', 'admin'], true)) {
            return 'Tienes acceso completo a OpoTime.';
        }

        return 'Tu periodo de prueba ha terminado. Activa tu plan para seguir estudiando sin interrupciones.';
    }

    private function buildStreakMessage(int $userId): string
    {
        $db = db_connect();

        $dates = $db->query(
            'SELECT DISTINCT DATE(reviewed_at) as d FROM topic_reviews WHERE user_id = ? ORDER BY d DESC',
            [$userId],
        )->getResultArray();
        $dateSet = array_column($dates, 'd');

        $streak = 0;
        $cursor = new DateTimeImmutable('today');
        // Si hoy aún no ha repasado nada, la racha se cuenta desde ayer hacia atrás
        if (! in_array($cursor->format('Y-m-d'), $dateSet, true)) {
            $cursor = $cursor->modify('-1 day');
        }
        while (in_array($cursor->format('Y-m-d'), $dateSet, true)) {
            $streak++;
            $cursor = $cursor->modify('-1 day');
        }

        $weekCount = (int) ($db->query(
            'SELECT COUNT(*) as cnt FROM topic_reviews WHERE user_id = ? AND reviewed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)',
            [$userId],
        )->getRowArray()['cnt'] ?? 0);

        $streakPart = $streak > 0
            ? 'Llevas <strong>' . $streak . ' día' . ($streak === 1 ? '' : 's') . '</strong> consecutivos estudiando. '
            : '';

        return $streakPart . 'Has repasado <strong>' . $weekCount . '</strong> tema' . ($weekCount === 1 ? '' : 's') . ' en los últimos 7 días.';
    }
}
