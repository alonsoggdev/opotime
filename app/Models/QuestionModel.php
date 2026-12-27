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

    // Preguntas del usuario (o solo una, con $id) con info de tema/bloque y estadísticas de respuesta.
    // $filters (opcional): filter (all|untagged|topic:ID|block:ID), search. $limit/$offset paginan.
    public function findForUser(int $userId, ?int $id = null, array $filters = [], ?int $limit = null, int $offset = 0): array
    {
        if ($id !== null) {
            $this->where('questions.id', $id);
        }

        $this->applyFilters($userId, $filters);

        if ($limit !== null) {
            $this->limit($limit, $offset);
        }

        $questions = $this->select('questions.*, topics.title AS topic_title, topics.topic_number, COALESCE(tc.name, tc_topic.name) AS category_name')
            ->join('topics', 'topics.id = questions.topic_id', 'left')
            ->join('topic_categories tc', 'tc.id = questions.category_id', 'left')
            ->join('topic_categories tc_topic', 'tc_topic.id = topics.category_id', 'left')
            ->orderBy('questions.created_at', 'DESC')
            ->orderBy('questions.id', 'DESC')
            ->findAll();

        return $this->attachOptions($this->attachStats($questions));
    }

    // ¿El texto de una opción depende de la posición/letra de las demás?
    public static function referencesOtherOptions(string $text): bool
    {
        $patterns = [
            '/\b(todas|ninguna|ambas|cualquiera)\b.*\b(anteriores|dos primeras|dos últimas)\b/iu',
            '/\bambas\b|\blas\s+dos\b|\blas\s+tres\b/iu',
            '/\b(la|las|opci[oó]n|opciones|respuestas?|apartados?|letras?|incisos?)\s+\(?[a-e]\)?(?![\p{L}])/iu',
            '/(?<![\p{L}])[a-e]\)?\s*(,|y|e|o|\+)\s*(la\s+|las\s+)?[a-e]\)?(?![\p{L}])/iu',
        ];
        foreach ($patterns as $re) {
            if (preg_match($re, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    // Nº de preguntas del usuario que cumplen los filtros
    public function countForUser(int $userId, array $filters = []): int
    {
        $this->applyFilters($userId, $filters);

        return (int) $this->join('topics', 'topics.id = questions.topic_id', 'left')->countAllResults();
    }

    // Filtros del banco. Un bloque es el de la pregunta o, si no tiene, el de su tema.
    private function applyFilters(int $userId, array $filters): void
    {
        $this->where('questions.user_id', $userId);

        $filter = (string) ($filters['filter'] ?? 'all');
        if ($filter === 'untagged') {
            $this->where('questions.topic_id', null)->where('questions.category_id', null);
        } elseif (str_starts_with($filter, 'topic:')) {
            $this->where('questions.topic_id', (int) substr($filter, 6));
        } elseif (str_starts_with($filter, 'block:')) {
            $this->whereBlock((int) substr($filter, 6));
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = $this->db->escapeLikeString($search);
            $this->groupStart()
                ->like('questions.statement', $search)
                ->orWhere("EXISTS (SELECT 1 FROM question_options qo WHERE qo.question_id = questions.id AND qo.text LIKE '%{$like}%')", null, false)
                ->groupEnd();
        }
    }

    private function whereBlock(int $blockId): void
    {
        $this->groupStart()
            ->groupStart()->where('questions.topic_id', null)->where('questions.category_id', $blockId)->groupEnd()
            ->orGroupStart()->where('questions.topic_id IS NOT NULL', null, false)->where('topics.category_id', $blockId)->groupEnd()
            ->groupEnd();
    }

    // Explicación vacía, y explicación con solo líneas "Fuente: …" (sin barras invertidas: vale en MySQL y MariaDB)
    private const EMPTY_EXPLANATION_RE  = '^[[:space:]]*$';
    private const SOURCE_EXPLANATION_RE = "^[[:space:]]*(Fuentes?[[:space:]]*:[^\r\n]*[[:space:]]*)+$";
    // Una "Fuente: …" más larga lleva algo más que la referencia (add_questions la limita a 300 caracteres)
    private const MAX_SOURCE_EXPLANATION = 400;

    // Banco por question_id ascendente, para recorrerlo entero: a partir de $afterId (cursor), con sus opciones.
    // $filters (opcional): topic_id, block_id, without_topic, explanation_status (all|missing|source_only), search (enunciado).
    public function pageForUser(int $userId, array $filters, int $limit, int $afterId = 0): array
    {
        $this->applyListFilters($userId, $filters);

        $questions = $this->select('questions.id, questions.statement, questions.explanation, questions.topic_id, topics.topic_number')
            ->select('IF(questions.topic_id IS NULL, questions.category_id, topics.category_id) AS block_id', false)
            ->join('topics', 'topics.id = questions.topic_id', 'left')
            ->where('questions.id >', $afterId)
            ->orderBy('questions.id', 'ASC')
            ->findAll($limit);

        return $this->attachOptions($questions);
    }

    // Nº de preguntas que cumplen los filtros de pageForUser (en todo el banco, sin contar el cursor)
    public function countForList(int $userId, array $filters): int
    {
        $this->applyListFilters($userId, $filters);

        return (int) $this->join('topics', 'topics.id = questions.topic_id', 'left')->countAllResults();
    }

    private function applyListFilters(int $userId, array $filters): void
    {
        $this->where('questions.user_id', $userId);

        if (($filters['topic_id'] ?? null) !== null) {
            $this->where('questions.topic_id', (int) $filters['topic_id']);
        }
        if (($filters['block_id'] ?? null) !== null) {
            $this->whereBlock((int) $filters['block_id']);
        }
        if (! empty($filters['without_topic'])) {
            $this->where('questions.topic_id', null);
        }

        $status = $filters['explanation_status'] ?? 'all';
        if ($status !== 'all') {
            $empty  = $this->db->escape(self::EMPTY_EXPLANATION_RE);
            $source = $this->db->escape(self::SOURCE_EXPLANATION_RE);
            $this->groupStart()
                ->where('questions.explanation', null)
                ->orWhere("questions.explanation REGEXP {$empty}", null, false);
            if ($status === 'source_only') {
                $this->orWhere('(CHAR_LENGTH(questions.explanation) <= ' . self::MAX_SOURCE_EXPLANATION
                    . " AND questions.explanation REGEXP {$source})", null, false);
            }
            $this->groupEnd();
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            // like() no escapa los comodines (usa ESCAPE '!')
            $this->like('questions.statement', strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']));
        }
    }

    // Añade times_answered y times_correct con una sola consulta agregada
    private function attachStats(array $questions): array
    {
        if ($questions === []) {
            return [];
        }

        $ids  = array_map(static fn ($q) => (int) $q['id'], $questions);
        $rows = $this->db->table('test_attempt_answers taa')
            ->select("taa.question_id, COUNT(*) AS answered, SUM(taa.result = 'correct') AS correct", false)
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('ta.status', 'completed')
            ->whereIn('taa.question_id', $ids)
            ->groupBy('taa.question_id')
            ->get()
            ->getResultArray();

        $stats = [];
        foreach ($rows as $row) {
            $stats[(int) $row['question_id']] = $row;
        }

        foreach ($questions as &$question) {
            $row                        = $stats[(int) $question['id']] ?? null;
            $question['times_answered'] = $row ? (int) $row['answered'] : 0;
            $question['times_correct']  = $row ? (int) $row['correct'] : 0;
        }

        return $questions;
    }

    // Versión ligera de todo el banco (sin enunciado ni opciones): para contar por tema/bloque
    public function summaryForUser(int $userId): array
    {
        return $this->select('questions.id, questions.exam_id, questions.topic_id, questions.category_id, tc.name AS category_name')
            ->join('topic_categories tc', 'tc.id = questions.category_id', 'left')
            ->where('questions.user_id', $userId)
            ->findAll();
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
