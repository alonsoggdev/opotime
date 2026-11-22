<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Anexos del usuario (fuentes de información que amplían los temas)
class NoteAnnexModel extends Model
{
    protected $table         = 'note_annexes';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'topic_id',
        'title',
        'content',
        'content_text',
        'word_count',
        'revision',
        'created_at',
        'updated_at',
    ];

    // Máximo de anexos por usuario
    public const MAX_PER_USER = 300;

    public function findOwned(int $userId, int $id): ?array
    {
        $row = $this->where('user_id', $userId)->where('id', $id)->first();

        return $row ?: null;
    }

    // Lista ligera (sin el documento): los de cada tema juntos y por título
    public function summaryForUser(int $userId): array
    {
        $rows = $this->select('id, topic_id, title, word_count, updated_at, SUBSTRING(content_text, 1, 160) AS preview')
            ->where('user_id', $userId)
            ->orderBy('title', 'ASC')
            ->findAll();

        return array_map(static fn (array $r): array => [
            'id'         => (int) $r['id'],
            'topic_id'   => $r['topic_id'] !== null ? (int) $r['topic_id'] : null,
            'title'      => $r['title'],
            'word_count' => (int) $r['word_count'],
            'updated_at' => $r['updated_at'],
            'preview'    => trim((string) $r['preview']),
        ], $rows);
    }

    // Anexos cuyo título o texto contiene $term
    public function search(int $userId, string $term, int $limit = 20): array
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);

        return $this->select('id, title, content_text, updated_at')
            ->where('user_id', $userId)
            ->groupStart()
                ->like('content_text', $escaped, 'both', true, true)
                ->orLike('title', $escaped, 'both', true, true)
            ->groupEnd()
            ->orderBy('updated_at', 'DESC')
            ->findAll($limit);
    }
}
