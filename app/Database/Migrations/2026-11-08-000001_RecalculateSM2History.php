<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Services\SM2HistoryService;
use CodeIgniter\Database\Migration;

// Aplica la nueva conversión de aciertos a nota SM-2 (un 70 % cuenta como 4) a los tests ya hechos
// y reencadena el resto de repasos sobre ese resultado. Equivale a `php spark sm2:recalculate`.
class RecalculateSM2History extends Migration
{
    public function up(): void
    {
        (new SM2HistoryService())->recalculateAll();
    }

    public function down(): void
    {
        // Sin vuelta atrás: los valores anteriores salían de las reglas antiguas.
    }
}
