<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Las autoevaluaciones (repasos, prácticas y simulacros de desarrollo) pasan de una nota entera 0–5
// a una nota 0–10 con medios puntos. Las columnas se amplían a DECIMAL(3,1) y las notas guardadas
// se duplican (3/5 → 6/10), de modo que el SM-2 de cada tema queda exactamente igual.
class ConvertScoresToTenPointScale extends Migration
{
    // tabla => [columna => ¿admite null?]
    private const COLUMNS = [
        'topic_reviews'           => ['performance_score' => false],
        'mock_exam_results'       => ['performance_score' => true],
        'practice_sessions'       => ['score' => true],
        'practice_session_topics' => ['score' => false],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $nullable) {
                $this->changeType($table, $column, 'DECIMAL(3,1)', $nullable);
                $this->db->query("UPDATE {$table} SET {$column} = {$column} * 2 WHERE {$column} IS NOT NULL");
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $nullable) {
                // Los medios puntos se redondean al entero más cercano al volver a 0–5
                $this->db->query("UPDATE {$table} SET {$column} = ROUND({$column} / 2) WHERE {$column} IS NOT NULL");
                $this->changeType($table, $column, 'TINYINT UNSIGNED', $nullable);
            }
        }
    }

    // SQLite (base de datos de los tests) no tiene tipos estrictos ni ALTER COLUMN: no hace falta tocarlo.
    private function changeType(string $table, string $column, string $type, bool $nullable): void
    {
        if ($this->db->DBDriver !== 'MySQLi') {
            return;
        }

        $null = $nullable ? 'NULL' : 'NOT NULL';
        $this->db->query("ALTER TABLE {$table} MODIFY {$column} {$type} {$null}");
    }
}
