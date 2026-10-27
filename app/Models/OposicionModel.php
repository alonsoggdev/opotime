<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class OposicionModel extends Model
{
    protected $table      = 'oposiciones';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'name',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'name' => 'required|max_length[255]|is_unique[oposiciones.name,id,{id}]',
    ];

    public function findAllOrdered(): array
    {
        return $this->select('oposiciones.*, COUNT(u.id) AS user_count')
            ->join('users u', 'u.oposicion_id = oposiciones.id', 'left')
            ->groupBy('oposiciones.id')
            ->orderBy('user_count', 'DESC')
            ->orderBy('oposiciones.name', 'ASC')
            ->findAll();
    }

    /**
     * Score each oposicion by word-level matches against the query.
     * Splits query into meaningful words and checks each against the name,
     * then adds an overall similarity percentage to break ties.
     */
    public function searchSimilar(string $query): array
    {
        $all = $this->findAllOrdered();

        if (empty($all) || trim($query) === '') {
            return $all;
        }

        $stopwords  = ['de', 'del', 'la', 'las', 'el', 'los', 'en', 'y', 'o', 'a', 'e', 'un', 'una', 'por', 'para', 'con'];
        $queryNorm  = mb_strtolower(trim($query));
        $queryWords = array_values(array_filter(
            (array) preg_split('/\s+/', $queryNorm),
            static fn($w) => strlen($w) > 2 && ! in_array($w, $stopwords, true),
        ));

        $scored = [];

        foreach ($all as $oposicion) {
            $name  = mb_strtolower((string) $oposicion['name']);
            $score = 0.0;

            foreach ($queryWords as $word) {
                if (str_contains($name, $word)) {
                    $score += 2.0;
                }
            }

            similar_text($queryNorm, $name, $pct);
            $score += $pct / 100;

            if ($score > 0.0) {
                $oposicion['_score'] = $score;
                $scored[]            = $oposicion;
            }
        }

        usort($scored, static fn($a, $b) => $b['_score'] <=> $a['_score']);

        return array_slice(
            array_map(static function (array $o) {
                unset($o['_score']);
                return $o;
            }, $scored),
            0,
            10,
        );
    }

    /**
     * Find the donor user (with oposicion_id = $id, most topics) and return their topics.
     * Excludes $excludeUserId (the current user).
     */
    public function suggestedTopicsForUser(int $oposicionId, int $excludeUserId): array
    {
        $db = db_connect();

        $donor = $db->query(
            'SELECT u.id, COUNT(ut.topic_id) AS topic_count
             FROM users u
             JOIN user_topics ut ON ut.user_id = u.id
             JOIN topics t ON t.id = ut.topic_id AND t.is_active = 1
             WHERE u.oposicion_id = ? AND u.id != ?
             GROUP BY u.id
             ORDER BY topic_count DESC
             LIMIT 1',
            [$oposicionId, $excludeUserId],
        )->getRowArray();

        if ($donor === null) {
            return [];
        }

        return $db->query(
            'SELECT t.title, t.topic_number, t.category_id, COALESCE(tc.name, t.category) AS category
             FROM topics t
             LEFT JOIN topic_categories tc ON tc.id = t.category_id
             JOIN user_topics ut ON ut.topic_id = t.id
             WHERE ut.user_id = ? AND t.is_active = 1
             ORDER BY t.topic_number ASC',
            [(int) $donor['id']],
        )->getResultArray();
    }

    // Estructura de pruebas sugerida: el proceso activo de otro usuario de la misma oposición con
    // más temas. Cada prueba lleva su configuración, sus temas propios y sus inclusiones por posición.
    public function suggestedProcessForUser(int $oposicionId, int $excludeUserId): array
    {
        $db = db_connect();

        $donor = $db->query(
            'SELECT p.id, COUNT(t.id) AS topic_count
             FROM processes p
             JOIN users u ON u.id = p.user_id
             JOIN exams e ON e.process_id = p.id
             LEFT JOIN topics t ON t.exam_id = e.id AND t.is_active = 1
             WHERE p.is_active = 1 AND COALESCE(p.oposicion_id, u.oposicion_id) = ? AND p.user_id != ?
             GROUP BY p.id
             ORDER BY topic_count DESC, p.id DESC
             LIMIT 1',
            [$oposicionId, $excludeUserId],
        )->getRowArray();

        if ($donor === null) {
            return [];
        }

        $exams     = service('process')->examsForProcess((int) $donor['id']);
        $positions = array_column($exams, 'position', 'id');
        $today     = date('Y-m-d');

        return array_map(static function (array $exam) use ($db, $positions, $today): array {
            $topics = $db->query(
                'SELECT t.title, t.topic_number, t.category_id, COALESCE(tc.name, t.category) AS category
                 FROM topics t
                 LEFT JOIN topic_categories tc ON tc.id = t.category_id
                 WHERE t.exam_id = ? AND t.is_active = 1
                 ORDER BY t.topic_number ASC',
                [$exam['id']],
            )->getResultArray();

            return [
                'name'                    => $exam['name'],
                'type'                    => $exam['type'],
                'position'                => $exam['position'],
                'is_eliminatory'          => $exam['is_eliminatory'],
                // La fecha solo sirve si es de una convocatoria futura
                'exam_date'               => $exam['exam_date'] !== null && $exam['exam_date'] >= $today ? $exam['exam_date'] : null,
                'topics_per_draw'         => $exam['topics_per_draw'],
                'topics_to_develop'       => $exam['topics_to_develop'],
                'test_question_count'     => $exam['test_question_count'],
                'test_options_count'      => $exam['test_options_count'],
                'test_penalty'            => $exam['test_penalty'],
                'test_duration_minutes'   => $exam['test_duration_minutes'],
                'test_block_distribution' => $exam['test_block_distribution'] ? json_decode((string) $exam['test_block_distribution'], true) : null,
                'config'                  => $exam['config'],
                'includes'                => array_map(static fn (array $i): array => [
                    'position'    => $positions[$i['exam_id']] ?? null,
                    'category_id' => $i['category_id'],
                ], $exam['includes']),
                'topics'                  => $topics,
            ];
        }, $exams);
    }
}
