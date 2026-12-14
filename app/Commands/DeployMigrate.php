<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

// Aplica las migraciones pendientes para el despliegue (deploy.sh).
//   php spark deploy:migrate
// A diferencia de `php spark migrate`, sale con código 1 si algo falla,
// para que el despliegue se detenga en vez de seguir con la base de datos a medias.
class DeployMigrate extends BaseCommand
{
    protected $group       = 'app';
    protected $name        = 'deploy:migrate';
    protected $description = 'Aplica las migraciones pendientes y sale con error si alguna falla.';
    protected $usage       = 'deploy:migrate';

    public function run(array $params): int
    {
        $runner = service('migrations');
        $runner->clearCliMessages();

        try {
            $ok = $runner->latest();
        } catch (Throwable $e) {
            CLI::error('Migración fallida: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        foreach ($runner->getCliMessages() as $message) {
            CLI::write($message);
        }

        if (! $ok) {
            CLI::error('Migración fallida.');

            return EXIT_ERROR;
        }

        CLI::write('Migraciones al día.', 'green');

        return EXIT_SUCCESS;
    }
}
