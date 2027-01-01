<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Mensajes que el asistente de IA del usuario deja a Oppy para que los muestre en la app
class OppyNoteModel extends Model
{
    protected $table         = 'oppy_notes';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'author',
        'title',
        'body',
        'topic_ids',
        'test_attempt_id',
        'read_at',
        'created_at',
    ];

    // Mensajes conservados por usuario: al pasar de este número se borran los más antiguos
    public const MAX_PER_USER = 50;

    // Título del aviso automático de create_practice_test
    public const TEST_READY_TITLE = 'Tienes un test preparado';

    // El aviso de un test preparado deja de salir cuando ya se ha hecho o se ha borrado. Los mensajes que ha escrito el asistente
    // se conservan aunque se refieran a un test corregido.
    public function findForUser(int $userId, int $limit = 20): array
    {
        $rows = $this->where('user_id', $userId)
            ->groupStart()
            ->where('title', null)
            ->orWhere('title <>', self::TEST_READY_TITLE)
            ->orWhere("test_attempt_id IN (SELECT id FROM test_attempts WHERE user_id = {$userId} AND status <> 'completed')", null, false)
            ->groupEnd()
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($limit);

        return array_map(static function (array $n): array {
            $n['id']              = (int) $n['id'];
            $n['topic_ids']       = $n['topic_ids'] !== null ? array_map('intval', (array) json_decode((string) $n['topic_ids'], true)) : [];
            $n['test_attempt_id'] = $n['test_attempt_id'] !== null ? (int) $n['test_attempt_id'] : null;
            unset($n['user_id']);

            return $n;
        }, $rows);
    }

    public function findOwned(int $userId, int $id): ?array
    {
        $row = $this->where('user_id', $userId)->where('id', $id)->first();

        return $row ?: null;
    }

    public function add(int $userId, string $author, ?string $title, string $body, array $topicIds, ?int $testId): int
    {
        $this->insert([
            'user_id'         => $userId,
            'author'          => mb_substr($author, 0, 150),
            'title'           => $title !== null && trim($title) !== '' ? mb_substr(trim($title), 0, 200) : null,
            'body'            => mb_substr(trim($body), 0, 4000),
            'topic_ids'       => $topicIds === [] ? null : json_encode(array_values(array_unique(array_map('intval', $topicIds)))),
            'test_attempt_id' => $testId,
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $this->getInsertID();

        // Poda de los más antiguos
        $keep = $this->select('id')->where('user_id', $userId)->orderBy('id', 'DESC')->findAll(self::MAX_PER_USER);
        if (count($keep) === self::MAX_PER_USER) {
            $this->where('user_id', $userId)->where('id <', (int) end($keep)['id'])->delete();
        }

        return $id;
    }
}
