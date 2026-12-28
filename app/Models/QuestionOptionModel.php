<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class QuestionOptionModel extends Model
{
    protected $table      = 'question_options';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'question_id',
        'text',
        'is_correct',
        'position',
    ];

    public function findForQuestions(array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }

        return $this->whereIn('question_id', $questionIds)
            ->orderBy('question_id', 'ASC')
            ->orderBy('position', 'ASC')
            ->findAll();
    }

    // Deja la pregunta con estas opciones ({ id (null = nueva), text, is_correct, position }) conservando los IDs que ya existían
    public function syncForQuestion(int $questionId, array $rows): void
    {
        $keep  = array_filter(array_column($rows, 'id'));
        $query = $this->db->table('question_options')->where('question_id', $questionId);
        if ($keep !== []) {
            $query->whereNotIn('id', $keep);
        }
        $query->delete();

        foreach ($rows as $row) {
            $data = array_diff_key($row, ['id' => true]);
            $row['id'] !== null
                ? $this->db->table('question_options')->where('id', $row['id'])->where('question_id', $questionId)->update($data)
                : $this->db->table('question_options')->insert([...$data, 'question_id' => $questionId]);
        }
    }

    // Sustituye todas las opciones de una pregunta, con IDs nuevos: solo para preguntas nuevas (ver syncForQuestion)
    public function replaceForQuestion(int $questionId, array $options): void
    {
        $this->where('question_id', $questionId)->delete();

        foreach (array_values($options) as $i => $option) {
            $this->insert([
                'question_id' => $questionId,
                'text'        => trim((string) $option['text']),
                'is_correct'  => ! empty($option['is_correct']) ? 1 : 0,
                'position'    => $i,
            ]);
        }
    }
}
