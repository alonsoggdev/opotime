<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Apuntes del usuario: un documento por (usuario, tema)
class TopicNoteModel extends Model
{
    protected $table         = 'topic_notes';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'topic_id',
        'content',
        'content_text',
        'word_count',
        'revision',
        'created_at',
        'updated_at',
    ];

    public function findForTopic(int $userId, int $topicId): ?array
    {
        $row = $this->where('user_id', $userId)->where('topic_id', $topicId)->first();

        return $row ?: null;
    }

    // Resumen ligero de todas las notas con contenido (sin el documento)
    public function summaryForUser(int $userId): array
    {
        $rows = $this->select('topic_id, word_count, revision, updated_at, SUBSTRING(content_text, 1, 160) AS preview')
            ->where('user_id', $userId)
            ->where('word_count >', 0)
            ->orderBy('updated_at', 'DESC')
            ->findAll();

        return array_map(static fn (array $r): array => [
            'topic_id'   => (int) $r['topic_id'],
            'word_count' => (int) $r['word_count'],
            'updated_at' => $r['updated_at'],
            'preview'    => trim((string) $r['preview']),
        ], $rows);
    }

    // Notas cuyo texto contiene $term (el documento no se carga: solo el texto plano)
    public function search(int $userId, string $term, int $limit = 20): array
    {
        // CodeIgniter declara ESCAPE '!' pero no escapa el término: sin esto, "%" o "_" harían de comodín
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);

        return $this->select('topic_id, content_text, updated_at')
            ->where('user_id', $userId)
            ->like('content_text', $escaped, 'both', true, true)
            ->orderBy('updated_at', 'DESC')
            ->findAll($limit);
    }
}
