<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\SM2HistoryService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

// Reaplica el SM-2 sobre el historial de repasos con las reglas actuales.
//   php spark sm2:recalculate                 → todos los usuarios
//   php spark sm2:recalculate --user 12       → un usuario
//   php spark sm2:recalculate --dry-run       → muestra los cambios sin guardar
class RecalculateSM2 extends BaseCommand
{
    protected $group       = 'app';
    protected $name        = 'sm2:recalculate';
    protected $description = 'Recalcula el SM-2 de los temas reaplicando el historial de repasos con las reglas actuales.';
    protected $usage       = 'sm2:recalculate [--user <id>] [--dry-run]';
    protected $options     = [
        '--user'    => 'Recalcula solo este usuario',
        '--dry-run' => 'Muestra los cambios sin guardarlos',
    ];

    public function run(array $params): void
    {
        $service = new SM2HistoryService();
        $dryRun  = CLI::getOption('dry-run') !== null || array_key_exists('dry-run', $params);
        $userId  = CLI::getOption('user');

        if ($userId !== null) {
            $summary = $service->recalculateUser((int) $userId, $dryRun);
            foreach ($summary as $row) {
                CLI::write(sprintf(
                    'Tema %d: EF %.2f → %.2f · intervalo %d → %d · repasos %d → %d · %s → %s',
                    $row['topic_id'],
                    $row['before']['ease_factor'],
                    $row['after']['ease_factor'],
                    $row['before']['interval_days'],
                    $row['after']['interval_days'],
                    $row['before']['study_count'],
                    $row['after']['study_count'],
                    $row['before']['status'],
                    $row['after']['status'],
                ));
            }
            CLI::write(count($summary) . ' temas ' . ($dryRun ? 'a recalcular (sin guardar).' : 'recalculados.'), 'green');

            return;
        }

        $result = $service->recalculateAll($dryRun);
        CLI::write(sprintf(
            '%d usuarios, %d temas %s',
            count($result),
            array_sum($result),
            $dryRun ? 'a recalcular (sin guardar).' : 'recalculados.',
        ), 'green');
    }
}
