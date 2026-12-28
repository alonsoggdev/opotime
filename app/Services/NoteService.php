<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NoteAnnexModel;
use App\Models\QuestionModel;
use App\Models\TestAttemptModel;
use App\Models\TopicNoteModel;
use App\Models\UserTopicModel;

// Apuntes por tema. El documento es el JSON del editor (ProseMirror/TipTap): aquí se valida y
// sanea, se extrae el texto para buscar y se añaden las tarjetas de "preguntas falladas".
class NoteService
{
    // Tamaño máximo del documento serializado, nodos y profundidad (un tema largo cabe de sobra)
    public const MAX_BYTES = 2_000_000;
    public const MAX_NODES = 40_000;
    public const MAX_DEPTH = 40;

    // Sección donde se acumulan las preguntas falladas enviadas a los apuntes
    public const FAILURES_HEADING = 'Mis fallos';
    public const MAX_FAILURES_PER_REQUEST = 100;

    // Imagen pegada (data URI) más grande que esto se descarta: el cliente ya las reduce por debajo
    private const MAX_INLINE_IMAGE = 1_000_000;
    // Enlaces entre apuntes: texto citado y contexto que lo localiza en el documento de destino
    private const MAX_QUOTE   = 500;
    private const MAX_CONTEXT = 60;
    private const MAX_STATEMENT = 4000;
    private const MAX_OPTION    = 1000;

    // Enlaces permitidos en los apuntes (nada de javascript:, data:…)
    private const SAFE_HREF = '#^(https?://|mailto:|tel:|/|\#)#i';

    public static function emptyDoc(): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
    }

    // ── Validación ───────────────────────────────────────────────────────────

    // Devuelve el documento saneado o un mensaje de error
    public function normalize(mixed $doc): array|string
    {
        if (! is_array($doc) || ($doc['type'] ?? null) !== 'doc' || ! isset($doc['content']) || ! is_array($doc['content'])) {
            return 'El documento no es válido';
        }

        $count = 0;
        $clean = $this->cleanNode($doc, 0, $count);

        if ($clean === null) {
            return 'El documento es demasiado grande o tiene una estructura no válida';
        }

        if (strlen((string) json_encode($clean, JSON_UNESCAPED_UNICODE)) > self::MAX_BYTES) {
            return 'El documento es demasiado grande';
        }

        if ($clean['content'] === []) {
            $clean['content'] = [['type' => 'paragraph']];
        }

        return $clean;
    }

    // Copia el nodo quitando lo que no es seguro (enlaces con esquemas raros). null = estructura inválida.
    private function cleanNode(array $node, int $depth, int &$count): ?array
    {
        if ($depth > self::MAX_DEPTH || ++$count > self::MAX_NODES || ! is_string($node['type'] ?? null)) {
            return null;
        }

        $out = ['type' => $node['type']];

        if (isset($node['attrs'])) {
            if (! is_array($node['attrs'])) {
                return null;
            }
            $out['attrs'] = $this->cleanAttrs($node['type'], $node['attrs']);
        }

        if (isset($node['text'])) {
            if (! is_string($node['text'])) {
                return null;
            }
            $out['text'] = $node['text'];
        }

        if (isset($node['marks'])) {
            if (! is_array($node['marks'])) {
                return null;
            }
            $marks = [];
            foreach ($node['marks'] as $mark) {
                if (! is_array($mark) || ! is_string($mark['type'] ?? null)) {
                    return null;
                }
                if ($mark['type'] === 'noteLink') {
                    $mark = $this->cleanNoteLink($mark);
                    if ($mark === null) {
                        continue;
                    }
                }
                if ($mark['type'] === 'link') {
                    $href = (string) ($mark['attrs']['href'] ?? '');
                    if (preg_match(self::SAFE_HREF, $href) !== 1) {
                        continue;
                    }
                }
                $marks[] = $mark;
            }
            if ($marks !== []) {
                $out['marks'] = $marks;
            }
        }

        if (isset($node['content'])) {
            if (! is_array($node['content'])) {
                return null;
            }
            $children = [];
            foreach ($node['content'] as $child) {
                if (! is_array($child)) {
                    return null;
                }
                $cleaned = $this->cleanNode($child, $depth + 1, $count);
                if ($cleaned === null) {
                    return null;
                }
                $children[] = $cleaned;
            }
            $out['content'] = $children;
        }

        return $out;
    }

    // Enlace a otro apunte: solo a un tema o a un anexo, con el texto citado acotado. null = marca inválida.
    private function cleanNoteLink(array $mark): ?array
    {
        $attrs = (array) ($mark['attrs'] ?? []);
        $id    = $attrs['id'] ?? null;

        if (! in_array($attrs['kind'] ?? null, ['topic', 'annex'], true) || ! is_numeric($id) || (int) $id < 1) {
            return null;
        }

        $mark['attrs'] = [
            'kind'   => $attrs['kind'],
            'id'     => (int) $id,
            'quote'  => mb_substr((string) ($attrs['quote'] ?? ''), 0, self::MAX_QUOTE),
            'prefix' => mb_substr((string) ($attrs['prefix'] ?? ''), 0, self::MAX_CONTEXT),
            'suffix' => mb_substr((string) ($attrs['suffix'] ?? ''), 0, self::MAX_CONTEXT),
        ];

        return $mark;
    }

    private function cleanAttrs(string $type, array $attrs): array
    {
        // Las imágenes solo pueden venir de una URL http(s) o ir dentro del documento (data:image en base64,
        // que es lo que genera el editor al pegar una captura) con un tamaño razonable
        if ($type === 'image') {
            $src = (string) ($attrs['src'] ?? '');
            $ok  = preg_match('#^https?://#i', $src) === 1
                || (strlen($src) <= self::MAX_INLINE_IMAGE && preg_match('#^data:image/(png|jpe?g|webp|gif);base64,[A-Za-z0-9+/=]+$#', $src) === 1);

            if (! $ok) {
                $attrs['src'] = '';
            }
        }
        if ($type === 'callout' && isset($attrs['questionIds'])) {
            $attrs['questionIds'] = array_values(array_unique(array_filter(array_map('intval', array_filter((array) $attrs['questionIds'], 'is_numeric')), static fn (int $id) => $id > 0)));
            if ($attrs['questionIds'] === []) {
                unset($attrs['questionIds']);
            }
        }

        return $attrs;
    }

    // ── Texto ────────────────────────────────────────────────────────────────

    // Texto plano del documento (un salto de línea entre bloques)
    public function plainText(array $doc): string
    {
        $out = '';
        $this->collectText($doc, $out);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $out));
    }

    private function collectText(array $node, string &$out): void
    {
        if (isset($node['text']) && is_string($node['text'])) {
            $out .= $node['text'];

            return;
        }

        $type = (string) ($node['type'] ?? '');

        if ($type === 'hardBreak') {
            $out .= ' ';

            return;
        }

        if ($type === 'failureCard') {
            $out .= (string) ($node['attrs']['statement'] ?? '') . "\n";
        }

        foreach ($node['content'] ?? [] as $child) {
            if (is_array($child)) {
                $this->collectText($child, $out);
            }
        }

        // Los contenedores (listas, tablas…) no añaden salto propio: lo hacen sus párrafos y celdas
        if (in_array($type, ['paragraph', 'heading', 'codeBlock', 'tableCell', 'tableHeader', 'detailsSummary', 'toggleHeadingSummary', 'failureCard'], true)) {
            $out .= "\n";
        }
    }

    // Fragmento de texto alrededor de la primera aparición del término
    public function snippet(string $text, string $term): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $pos  = mb_stripos($text, $term);

        if ($pos === false) {
            return mb_substr($text, 0, 120);
        }

        $start   = max(0, $pos - 50);
        $snippet = mb_substr($text, $start, 140);

        return ($start > 0 ? '…' : '') . $snippet . (mb_strlen($text) > $start + 140 ? '…' : '');
    }

    public function wordCount(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }

    // IDs de las preguntas que tienen tarjeta en el documento
    public function questionIds(array $doc): array
    {
        $ids = [];
        $this->collectQuestionIds($doc, $ids);

        return array_values(array_unique($ids));
    }

    private function collectQuestionIds(array $node, array &$ids): void
    {
        if (($node['type'] ?? null) === 'failureCard' && isset($node['attrs']['questionId']) && is_numeric($node['attrs']['questionId'])) {
            $ids[] = (int) $node['attrs']['questionId'];
        }

        foreach ($node['content'] ?? [] as $child) {
            if (is_array($child)) {
                $this->collectQuestionIds($child, $ids);
            }
        }
    }

    // ── Tarjetas de preguntas falladas ───────────────────────────────────────

    // Tarjeta (nodo failureCard) con una copia de la pregunta, la respuesta del usuario y la correcta.
    // $question: fila de questions con 'options'. $answer: fila de test_attempt_answers o null.
    public function failureCard(array $question, ?array $answer, ?int $testId, string $date): array
    {
        $selected = $answer !== null && $answer['selected_option_ids'] !== null
            ? array_map('intval', (array) json_decode((string) $answer['selected_option_ids'], true))
            : [];

        $options = [];
        foreach (array_slice((array) ($question['options'] ?? []), 0, QuestionService::MAX_OPTIONS) as $option) {
            $options[] = [
                'text'     => mb_substr((string) $option['text'], 0, self::MAX_OPTION),
                'correct'  => (int) $option['is_correct'] === 1,
                'selected' => in_array((int) $option['id'], $selected, true),
            ];
        }

        $explanation = trim((string) ($question['explanation'] ?? ''));

        return [
            'type'    => 'failureCard',
            'attrs'   => [
                'questionId'  => (int) $question['id'],
                'testId'      => $testId,
                'date'        => $date,
                'statement'   => mb_substr(trim((string) $question['statement']), 0, self::MAX_STATEMENT),
                'options'     => $options,
                'result'      => $answer['result'] ?? null,
                'explanation' => $explanation === '' ? null : mb_substr($explanation, 0, self::MAX_STATEMENT),
            ],
            // Hueco editable para "por qué fallé"
            'content' => [['type' => 'paragraph']],
        ];
    }

    // Añade las tarjetas al final de la sección "Mis fallos" (la crea si no existe)
    public function appendFailureCards(array $doc, array $cards): array
    {
        if ($cards === []) {
            return $doc;
        }

        $nodes   = array_values($doc['content'] ?? []);
        $heading = null;

        foreach ($nodes as $i => $node) {
            if (($node['type'] ?? null) === 'heading' && (int) ($node['attrs']['level'] ?? 0) === 2
                && trim($this->plainText($node)) === self::FAILURES_HEADING) {
                $heading = $i;
                break;
            }
        }

        // El documento vacío por defecto (un único párrafo vacío) se sustituye
        if ($heading === null && count($nodes) === 1 && $this->plainText($nodes[0]) === '' && ($nodes[0]['type'] ?? null) === 'paragraph') {
            $nodes = [];
        }

        if ($heading === null) {
            $nodes[] = [
                'type'    => 'heading',
                'attrs'   => ['level' => 2],
                'content' => [['type' => 'text', 'text' => self::FAILURES_HEADING]],
            ];
            $insertAt = count($nodes);
        } else {
            // Fin de la sección: el siguiente título de nivel 1 o 2, o el final del documento
            $insertAt = count($nodes);
            for ($i = $heading + 1; $i < count($nodes); $i++) {
                if (($nodes[$i]['type'] ?? null) === 'heading' && (int) ($nodes[$i]['attrs']['level'] ?? 9) <= 2) {
                    $insertAt = $i;
                    break;
                }
            }
            // Los párrafos vacíos que cierran la sección quedan detrás de las tarjetas nuevas
            while ($insertAt - 1 > $heading && $this->isEmptyParagraph($nodes[$insertAt - 1])) {
                $insertAt--;
            }
        }

        array_splice($nodes, $insertAt, 0, $cards);

        // Siempre queda un párrafo al final para poder seguir escribiendo
        if (($nodes[count($nodes) - 1]['type'] ?? null) === 'failureCard') {
            $nodes[] = ['type' => 'paragraph'];
        }

        $doc['content'] = $nodes;

        return $doc;
    }

    // Tarjetas de preguntas falladas del documento, estén donde estén
    public function failureCards(array $doc): array
    {
        $cards = [];
        foreach ((array) ($doc['content'] ?? []) as $child) {
            if (is_array($child)) {
                array_push($cards, ...(($child['type'] ?? null) === 'failureCard' ? [$child] : $this->failureCards($child)));
            }
        }

        return $cards;
    }

    // Preguntas que explican los recuadros del documento (las que se integraron en la explicación)
    public function calloutQuestionIds(array $node): array
    {
        $ids = ($node['type'] ?? null) === 'callout' ? array_map('intval', (array) ($node['attrs']['questionIds'] ?? [])) : [];
        foreach ((array) ($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                array_push($ids, ...$this->calloutQuestionIds($child));
            }
        }

        return array_values(array_unique($ids));
    }

    // Progreso de cada pregunta fallada que está en el documento, como tarjeta o en un recuadro
    public function failureProgress(int $userId, array $doc): array
    {
        return (new QuestionScheduleService())->progress($userId, array_values(array_unique([...$this->questionIds($doc), ...$this->calloutQuestionIds($doc)])));
    }

    // Temas cuyos apuntes tienen una tarjeta o un recuadro de estas preguntas: [question_id => [topic_id, …]]
    public function topicsWithQuestions(int $userId, array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }
        $topics = [];
        foreach ((new TopicNoteModel())->select('topic_id, content')->where('user_id', $userId)->like('content', '"questionId')->findAll() as $row) {
            $doc = (array) json_decode((string) $row['content'], true);
            foreach (array_intersect($questionIds, [...$this->questionIds($doc), ...$this->calloutQuestionIds($doc)]) as $id) {
                $topics[$id][] = (int) $row['topic_id'];
            }
        }

        return $topics;
    }

    // Quita los recuadros cuyas preguntas están todas aprendidas (con una pendiente, el recuadro sigue haciendo falta)
    public function removeLearnedCallouts(array $node, array $learnedIds): array
    {
        if (empty($node['content'])) {
            return $node;
        }
        $children = [];
        foreach ($node['content'] as $child) {
            $ids = ($child['type'] ?? null) === 'callout' ? array_map('intval', (array) ($child['attrs']['questionIds'] ?? [])) : [];
            if ($ids !== [] && array_diff($ids, $learnedIds) === []) {
                continue;
            }
            $children[] = $this->removeLearnedCallouts($child, $learnedIds);
        }
        $node['content'] = $children === [] ? [['type' => 'paragraph']] : $children;

        return $node;
    }

    // Quita las tarjetas de esas preguntas y, si se queda vacía, la sección "Mis fallos"
    public function removeFailureCards(array $doc, array $questionIds): array
    {
        $doc   = $this->withoutCards($doc, $questionIds);
        $nodes = $doc['content'];

        foreach ($nodes as $i => $node) {
            if (($node['type'] ?? null) !== 'heading' || trim($this->plainText($node)) !== self::FAILURES_HEADING) {
                continue;
            }
            $end = $i + 1;
            while (isset($nodes[$end]) && $this->isEmptyParagraph($nodes[$end])) {
                $end++;
            }
            $next = $nodes[$end] ?? null;
            if ($next === null || ($next['type'] === 'heading' && (int) ($next['attrs']['level'] ?? 9) <= (int) ($node['attrs']['level'] ?? 2))) {
                array_splice($nodes, $i, $end - $i, $next === null ? [['type' => 'paragraph']] : []);
            }
            break;
        }
        $doc['content'] = $nodes;

        return $doc;
    }

    private function withoutCards(array $node, array $questionIds): array
    {
        $children = [];
        foreach ($node['content'] as $child) {
            if (($child['type'] ?? null) === 'failureCard' && in_array((int) ($child['attrs']['questionId'] ?? 0), $questionIds, true)) {
                continue;
            }
            $children[] = isset($child['content']) ? $this->withoutCards($child, $questionIds) : $child;
        }
        // Un desplegable o un recuadro no puede quedarse sin contenido
        $node['content'] = $children === [] && $node['content'] !== [] ? [['type' => 'paragraph']] : $children;

        return $node;
    }

    private function isEmptyParagraph(array $node): bool
    {
        return ($node['type'] ?? null) === 'paragraph' && empty($node['content']);
    }

    // ── Persistencia ─────────────────────────────────────────────────────────

    // Nota completa de un tema (sin fila = nota vacía con revision 0)
    public function present(int $topicId, ?array $row): array
    {
        return [
            'topic_id'   => $topicId,
            'content'    => $row !== null && $row['content'] !== null ? json_decode((string) $row['content'], true) : null,
            'revision'   => $row !== null ? (int) $row['revision'] : 0,
            'word_count' => $row !== null ? (int) $row['word_count'] : 0,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    // Guarda el documento de un tema si la revisión coincide. ['note' => meta] o ['conflict' => nota actual].
    public function save(int $userId, int $topicId, array $doc, int $expectedRevision, bool $force = false): array
    {
        $model  = new TopicNoteModel();
        $result = $this->persist(
            'topic_notes',
            $model->findForTopic($userId, $topicId),
            ['user_id' => $userId, 'topic_id' => $topicId],
            $doc,
            $expectedRevision,
            $force,
            fn () => $model->findForTopic($userId, $topicId),
        );

        if (isset($result['conflict'])) {
            return ['conflict' => $this->present($topicId, $result['conflict'])];
        }

        $this->syncQuestionIndex($userId, $topicId, $doc);

        return ['note' => ['topic_id' => $topicId, ...$result['saved']]];
    }

    // Igual que save() para el documento de un anexo (que siempre existe: se crea vacío)
    public function saveAnnex(int $userId, int $annexId, array $doc, int $expectedRevision, bool $force = false): array
    {
        $model  = new NoteAnnexModel();
        $result = $this->persist(
            'note_annexes',
            $model->findOwned($userId, $annexId),
            ['user_id' => $userId, 'id' => $annexId],
            $doc,
            $expectedRevision,
            $force,
            fn () => $model->findOwned($userId, $annexId),
        );

        if (isset($result['conflict'])) {
            return ['conflict' => $this->presentAnnex($result['conflict'])];
        }

        return ['annex' => ['id' => $annexId, ...$result['saved']]];
    }

    // Anexo completo con su documento
    public function presentAnnex(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'topic_id'   => $row['topic_id'] !== null ? (int) $row['topic_id'] : null,
            'title'      => $row['title'],
            'content'    => $row['content'] !== null ? json_decode((string) $row['content'], true) : null,
            'revision'   => (int) $row['revision'],
            'word_count' => (int) $row['word_count'],
            'updated_at' => $row['updated_at'],
        ];
    }

    // Escritura con control de revisión común a apuntes y anexos.
    // Devuelve ['saved' => [revision, word_count, updated_at]] o ['conflict' => fila actual].
    private function persist(string $table, ?array $existing, array $keys, array $doc, int $expectedRevision, bool $force, callable $reload): array
    {
        $db      = db_connect();
        $text    = $this->plainText($doc);
        $now     = date('Y-m-d H:i:s');
        $payload = [
            'content'      => json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'content_text' => $text,
            'word_count'   => $this->wordCount($text),
            'updated_at'   => $now,
        ];

        if ($existing === null) {
            try {
                $db->table($table)->insert([...$payload, ...$keys, 'revision' => 1, 'created_at' => $now]);
            } catch (\Throwable) {
                // Otra petición creó la fila a la vez
                return ['conflict' => $reload()];
            }
            $revision = 1;
        } else {
            $current = (int) $existing['revision'];

            if (! $force && $current !== $expectedRevision) {
                return ['conflict' => $existing];
            }

            $db->table($table)
                ->where('id', (int) $existing['id'])
                ->where('revision', $current)
                ->update([...$payload, 'revision' => $current + 1]);

            if ($db->affectedRows() < 1) {
                return ['conflict' => $reload()];
            }
            $revision = $current + 1;
        }

        return ['saved' => ['revision' => $revision, 'word_count' => $payload['word_count'], 'updated_at' => $now]];
    }

    // Deja en topic_note_questions exactamente las preguntas que tienen tarjeta en el documento
    private function syncQuestionIndex(int $userId, int $topicId, array $doc): void
    {
        $db  = db_connect();
        $ids = $this->questionIds($doc);

        $valid = [];
        if ($ids !== []) {
            $rows = $db->table('questions')->select('id')->where('user_id', $userId)->whereIn('id', $ids)->get()->getResultArray();
            $valid = array_map('intval', array_column($rows, 'id'));
        }

        $builder = $db->table('topic_note_questions')->where('user_id', $userId)->where('topic_id', $topicId);
        if ($valid !== []) {
            $builder->whereNotIn('question_id', $valid);
        }
        $builder->delete();

        $now = date('Y-m-d H:i:s');
        foreach ($valid as $questionId) {
            $db->query(
                'INSERT INTO topic_note_questions (user_id, topic_id, question_id, created_at) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE topic_id = VALUES(topic_id)',
                [$userId, $topicId, $questionId, $now],
            );
        }
    }

    // Envía preguntas falladas a los apuntes de su tema. $testId: test del que sale la respuesta
    // (sin él se usa la última vez que se contestó la pregunta).
    // Devuelve ['added' => [[question_id, topic_id]], 'skipped' => [[question_id, reason]]] o un error.
    public function addFailures(int $userId, array $questionIds, ?int $testId): array|string
    {
        $questionIds = array_values(array_unique(array_filter(array_map('intval', $questionIds), static fn (int $id) => $id > 0)));

        if ($questionIds === []) {
            return 'No se indicó ninguna pregunta';
        }
        if (count($questionIds) > self::MAX_FAILURES_PER_REQUEST) {
            return 'Máximo ' . self::MAX_FAILURES_PER_REQUEST . ' preguntas por envío';
        }

        if ($testId !== null && (new TestAttemptModel())->findOwned($userId, $testId) === null) {
            return 'Test no encontrado';
        }

        $db        = db_connect();
        $questions = [];
        foreach ((new QuestionModel())->where('user_id', $userId)->whereIn('id', $questionIds)->findAll() as $q) {
            $questions[(int) $q['id']] = $q;
        }
        $questions = array_column((new QuestionModel())->attachOptions(array_values($questions)), null, 'id');

        $already = array_map('intval', array_column(
            $db->table('topic_note_questions')->select('question_id')->where('user_id', $userId)->whereIn('question_id', $questionIds)->get()->getResultArray(),
            'question_id',
        ));

        $answers = $this->answersFor($userId, $questionIds, $testId);
        $linked  = [];
        $skipped = [];
        $byTopic = [];
        $today   = date('Y-m-d');

        foreach ($questionIds as $questionId) {
            $question = $questions[$questionId] ?? null;

            if ($question === null) {
                $skipped[] = ['question_id' => $questionId, 'reason' => 'not_found'];
                continue;
            }
            if (in_array($questionId, $already, true)) {
                $skipped[] = ['question_id' => $questionId, 'reason' => 'already'];
                continue;
            }

            $topicId = $question['topic_id'] !== null ? (int) $question['topic_id'] : 0;
            $linked[$topicId] ??= $topicId > 0 && (new UserTopicModel())->findByUserAndTopic($userId, $topicId) !== null;

            if (! $linked[$topicId]) {
                $skipped[] = ['question_id' => $questionId, 'reason' => 'no_topic'];
                continue;
            }

            $byTopic[$topicId][] = $this->failureCard($question, $answers[$questionId] ?? null, $testId, $today);
        }

        $added = [];
        $model = new TopicNoteModel();

        $db->transStart();
        foreach ($byTopic as $topicId => $cards) {
            $row = $model->findForTopic($userId, $topicId);
            $doc = $row !== null && $row['content'] !== null ? (json_decode((string) $row['content'], true) ?: self::emptyDoc()) : self::emptyDoc();
            $doc = $this->appendFailureCards($doc, $cards);

            $this->save($userId, $topicId, $doc, $row !== null ? (int) $row['revision'] : 0, true);

            foreach ($cards as $card) {
                $added[] = ['question_id' => (int) $card['attrs']['questionId'], 'topic_id' => $topicId];
            }
        }
        $db->transComplete();

        return ['added' => $added, 'skipped' => $skipped];
    }

    // Última respuesta de cada pregunta (la del test indicado o la más reciente de un test corregido)
    private function answersFor(int $userId, array $questionIds, ?int $testId): array
    {
        $builder = db_connect()->table('test_attempt_answers taa')
            ->select('taa.question_id, taa.selected_option_ids, taa.result')
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('ta.user_id', $userId)
            ->whereIn('taa.question_id', $questionIds)
            ->orderBy('taa.id', 'ASC');

        if ($testId !== null) {
            $builder->where('taa.test_attempt_id', $testId);
        } else {
            $builder->where('ta.status', 'completed')->where('taa.result IS NOT NULL', null, false);
        }

        $answers = [];
        foreach ($builder->get()->getResultArray() as $row) {
            // Al ir ordenado de más antigua a más reciente, la última fila gana
            $answers[(int) $row['question_id']] = $row;
        }

        return $answers;
    }
}
