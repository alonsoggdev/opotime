<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Banco de preguntas tipo test del usuario. Las opciones viven en question_options.
class QuestionModel extends Model
{
    protected $table      = 'questions';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'exam_id',
        'statement',
        'explanation',
        'topic_id',
        'category_id',
        'created_at',
        'updated_at',
    ];

    // Preguntas del usuario (o solo una, con $id) con info de tema/bloque y estadísticas de respuesta
    public function findForUser(int $userId, ?int $id = null): array
    {
        $stats = '(SELECT COUNT(*) FROM test_attempt_answers taa'
            . ' JOIN test_attempts ta ON ta.id = taa.test_attempt_id'
            . " WHERE taa.question_id = questions.id AND ta.status = 'completed') AS times_answered,"
            . ' (SELECT COUNT(*) FROM test_attempt_answers taa'
            . ' JOIN test_attempts ta ON ta.id = taa.test_attempt_id'
            . " WHERE taa.question_id = questions.id AND ta.status = 'completed' AND taa.result = 'correct') AS times_correct";

        if ($id !== null) {
            $this->where('questions.id', $id);
        }

        $questions = $this->select("questions.*, topics.title AS topic_title, topics.topic_number, COALESCE(tc.name, tc_topic.name) AS category_name, {$stats}")
            ->join('topics', 'topics.id = questions.topic_id', 'left')
            ->join('topic_categories tc', 'tc.id = questions.category_id', 'left')
            ->join('topic_categories tc_topic', 'tc_topic.id = topics.category_id', 'left')
            ->where('questions.user_id', $userId)
            ->orderBy('questions.created_at', 'DESC')
            ->orderBy('questions.id', 'DESC')
            ->findAll();

        return $this->attachOptions($questions);
    }

    public function findOwned(int $userId, int $id): ?array
    {
        $row = $this->where('user_id', $userId)->where('id', $id)->first();

        return $row ?: null;
    }

    // Añade la clave 'options' a cada pregunta (ordenadas por posición)
    public function attachOptions(array $questions): array
    {
        if ($questions === []) {
            return [];
        }

        $ids     = array_map(static fn ($q) => (int) $q['id'], $questions);
        $options = (new QuestionOptionModel())->findForQuestions($ids);

        $byQuestion = [];
        foreach ($options as $option) {
            $byQuestion[(int) $option['question_id']][] = $option;
        }

        foreach ($questions as &$question) {
            $question['options'] = $byQuestion[(int) $question['id']] ?? [];
        }

        return $questions;
    }

    // Desvincula las preguntas del usuario de temas que se han borrado
    public function unlinkTopics(int $userId, array $topicIds): void
    {
        if ($topicIds === []) {
            return;
        }

        $this->set(['topic_id' => null, 'updated_at' => date('Y-m-d H:i:s')])
            ->where('user_id', $userId)
            ->whereIn('topic_id', $topicIds)
            ->update();
    }

    // Borra una pregunta con sus opciones (las respuestas de tests pasados se conservan)
    public function deleteWithOptions(int $id): void
    {
        $this->db->table('question_options')->where('question_id', $id)->delete();
        $this->delete($id);
    }
}
