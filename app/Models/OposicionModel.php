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
}
