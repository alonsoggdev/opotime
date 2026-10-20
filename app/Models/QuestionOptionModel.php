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

    // Sustituye todas las opciones de una pregunta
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
