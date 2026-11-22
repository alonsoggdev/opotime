<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Models\QuestionModel;
use CodeIgniter\Database\Migration;

// Corrige preguntas cuyas opciones se refieren a otras por letra ("La a y la b son correctas",
// "Ambas", "Todas/Ninguna de las anteriores"...) pero están guardadas en una posición donde esa
// referencia no tiene sentido (p. ej. "La a y la b" como opción a). Se reordenan dejando las
// opciones normales primero y las que se refieren a otras al final ("todas/ninguna de las
// anteriores" las últimas), respetando el orden relativo original.
class FixReferencingQuestionOptions extends Migration
{
    public function up(): void
    {
        $rows = $this->db->table('question_options')->orderBy('question_id')->orderBy('position')->orderBy('id')->get()->getResultArray();

        $byQuestion = [];
        foreach ($rows as $row) {
            $byQuestion[(int) $row['question_id']][] = $row;
        }

        foreach ($byQuestion as $options) {
            $refs = array_map(static fn (array $o): bool => QuestionModel::referencesOtherOptions((string) $o['text']), $options);
            if (! in_array(true, $refs, true)) {
                continue;
            }

            $rank = static function (array $o, bool $ref): int {
                if (! $ref) {
                    return 0;
                }

                return preg_match('/\b(todas|ninguna)\b.*\banteriores\b/iu', (string) $o['text']) === 1 ? 2 : 1;
            };

            $indexed = [];
            foreach ($options as $i => $o) {
                $indexed[] = ['o' => $o, 'rank' => $rank($o, $refs[$i]), 'i' => $i];
            }
            usort($indexed, static fn ($a, $b) => [$a['rank'], $a['i']] <=> [$b['rank'], $b['i']]);

            foreach ($indexed as $pos => $item) {
                if ((int) $item['o']['position'] !== $pos) {
                    $this->db->table('question_options')->where('id', $item['o']['id'])->update(['position' => $pos]);
                }
            }
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás: no se guarda el orden anterior.
    }
}
