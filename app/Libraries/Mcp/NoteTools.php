<?php

declare(strict_types=1);

namespace App\Libraries\Mcp;

use App\Libraries\Notes\NoteMarkdown;
use App\Models\NoteAnnexModel;
use App\Models\TopicNoteModel;
use App\Models\UserTopicModel;
use App\Services\NoteService;

// Herramientas MCP de los apuntes: listar, leer (en Markdown), buscar y modificar los apuntes de cada
// tema y los anexos. Los apuntes se guardan como JSON del editor; aquí se pasan a Markdown y vuelta
// con NoteMarkdown, que conserva intacto todo bloque que el asistente no toque.
class NoteTools
{
    public const NAMES = ['list_notes', 'get_notes', 'search_notes', 'update_notes'];

    private const MAX_EDITS = 50;

    private NoteService $notes;
    private NoteMarkdown $markdown;

    public function __construct(private int $userId)
    {
        $this->notes    = new NoteService();
        $this->markdown = new NoteMarkdown();
    }

    public static function definitions(): array
    {
        $target = [
            'topic_id' => ['type' => 'integer', 'description' => 'Tema cuyos apuntes quieres (topic_id de list_notes o list_topics)'],
            'annex_id' => ['type' => 'integer', 'description' => 'Anexo (annex_id de list_notes), en lugar de un tema'],
        ];

        return [
            [
                'name'        => 'list_notes',
                'title'       => 'Apuntes del opositor',
                'description' => 'Lista los temas del opositor indicando cuáles tienen apuntes (nº de palabras, última '
                    . 'edición y un avance del texto) y sus anexos (fuentes como la Constitución o una ley, que pueden '
                    . 'estar asociados a un tema). Úsalo para localizar el topic_id o annex_id que leer con get_notes.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'get_notes',
                'title'       => 'Leer los apuntes de un tema',
                'description' => 'Devuelve los apuntes de un tema (o de un anexo) en Markdown, con su revision para '
                    . 'modificarlos después con update_notes. Úsalo para estudiar el contenido, generar preguntas tipo '
                    . 'test (luego add_questions) o resúmenes, o corregir y completar los apuntes. Con section devuelve '
                    . 'solo la parte bajo ese título. Los bloques que Markdown no expresa van entre marcadores '
                    . '<!-- opotime:… --> (títulos desplegables, recuadros, desplegables, preguntas falladas) o como '
                    . '![…](opotime:image/N) (imágenes): consérvalos tal cual al editar. format=json da el documento '
                    . 'del editor (TipTap) y format=text, solo el texto.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        ...$target,
                        'format'  => ['type' => 'string', 'enum' => ['markdown', 'text', 'json'], 'description' => 'Por defecto, markdown'],
                        'section' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Título (o parte del título) de la sección que leer'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'search_notes',
                'title'       => 'Buscar en los apuntes',
                'description' => 'Busca un texto en todos los apuntes y anexos del opositor y devuelve dónde aparece, con un fragmento.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => ['query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100]],
                    'required'             => ['query'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'update_notes',
                'title'       => 'Modificar los apuntes de un tema',
                'description' => 'Modifica los apuntes de un tema (o un anexo) en Markdown, que el opositor verá en el '
                    . 'editor de la app. Lee antes con get_notes. Usa UNA de estas formas: '
                    . 'edits (lo preferible para cambios puntuales: reemplaza old_text por new_text en el Markdown de '
                    . 'get_notes; cada old_text debe aparecer una sola vez), '
                    . 'append_markdown (añade al final, o al final de la sección under_heading si la indicas), '
                    . 'markdown (sustituye el documento entero; exige revision) o '
                    . 'content_json (documento TipTap completo; exige revision). '
                    . 'Lo que no cambies se conserva exactamente igual (colores, enlaces, imágenes…). Deja los marcadores '
                    . '<!-- opotime:… --> y su cierre en su sitio: dentro de ellos puedes editar el contenido, pero si '
                    . 'borras un marcador se borra su bloque. Para un recuadro o título desplegable nuevo, usa el marcador '
                    . 'sin número (<!-- opotime:callout icono=💡 --> … <!-- /opotime:callout -->). '
                    . 'Pide confirmación al opositor antes de reescribir o borrar partes de sus apuntes.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        ...$target,
                        'revision' => ['type' => 'integer', 'minimum' => 0, 'description' => 'revision leída con get_notes; si los apuntes han cambiado desde entonces, no se guarda nada'],
                        'edits'    => [
                            'type'     => 'array',
                            'minItems' => 1,
                            'maxItems' => self::MAX_EDITS,
                            'items'    => [
                                'type'       => 'object',
                                'properties' => [
                                    'old_text' => ['type' => 'string', 'minLength' => 1, 'description' => 'Texto exacto del Markdown actual'],
                                    'new_text' => ['type' => 'string', 'description' => 'Texto que lo sustituye (vacío para borrarlo)'],
                                ],
                                'required'             => ['old_text', 'new_text'],
                                'additionalProperties' => false,
                            ],
                        ],
                        'append_markdown' => ['type' => 'string', 'minLength' => 1, 'description' => 'Markdown que añadir'],
                        'under_heading'   => ['type' => 'string', 'maxLength' => 200, 'description' => 'Con append_markdown: título de la sección a cuyo final se añade'],
                        'markdown'        => ['type' => 'string', 'description' => 'Documento completo en Markdown'],
                        'content_json'    => ['type' => 'object', 'description' => 'Documento completo del editor: {"type":"doc","content":[…]}'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];
    }

    public function call(string $name, array $args): array|string
    {
        return match ($name) {
            'list_notes'   => $this->listNotes(),
            'get_notes'    => $this->getNotes($args),
            'search_notes' => $this->search((string) ($args['query'] ?? '')),
            'update_notes' => $this->update($args),
            default        => throw new \InvalidArgumentException("Unknown tool: {$name}"),
        };
    }

    // ── Lectura ──────────────────────────────────────────────────────────────

    private function listNotes(): array
    {
        $notes = [];
        foreach ((new TopicNoteModel())->summaryForUser($this->userId) as $note) {
            $notes[$note['topic_id']] = $note;
        }

        $topics = [];
        foreach ((new UserTopicModel())->findForUser($this->userId) as $t) {
            $note     = $notes[(int) $t['topic_id']] ?? null;
            $topics[] = [
                'topic_id'     => (int) $t['topic_id'],
                'topic_number' => $t['topic_number'] !== null ? (int) $t['topic_number'] : null,
                'title'        => $t['title'],
                'block'        => $t['category'],
                'has_notes'    => $note !== null,
                'word_count'   => $note['word_count'] ?? 0,
                'updated_at'   => $note['updated_at'] ?? null,
                'preview'      => $note['preview'] ?? null,
            ];
        }

        $annexes = array_map(static fn (array $a) => [
            'annex_id'   => $a['id'],
            'title'      => $a['title'],
            'topic_id'   => $a['topic_id'],
            'word_count' => $a['word_count'],
            'updated_at' => $a['updated_at'],
        ], (new NoteAnnexModel())->summaryForUser($this->userId));

        return ['topics' => $topics, 'annexes' => $annexes];
    }

    private function getNotes(array $args): array|string
    {
        $note = $this->load($args);
        if (is_string($note)) {
            return $note;
        }

        $format = in_array($args['format'] ?? null, ['text', 'json'], true) ? $args['format'] : 'markdown';
        $out    = $note['meta'];

        $section = trim((string) ($args['section'] ?? ''));
        if ($format === 'json') {
            if ($section !== '') {
                return 'section solo está disponible con format markdown o text.';
            }
            $out['content'] = $note['doc'];
        } else {
            $md = $this->markdown->toMarkdown($note['doc']);
            if ($section !== '') {
                $range = $this->sectionRange(explode("\n", $md), $section);
                if ($range === null) {
                    return "No hay ningún título que contenga «{$section}» en estos apuntes.";
                }
                $md             = implode("\n", array_slice(explode("\n", $md), $range[0], $range[1] - $range[0]));
                $out['section'] = $section;
            }
            if ($format === 'text') {
                $out['text'] = $this->notes->plainText($this->markdown->fromMarkdown($md, $note['doc']));
            } else {
                $out['markdown'] = $md;
            }
        }

        if ($note['meta']['word_count'] === 0) {
            $out['empty'] = true;
        }

        return $out;
    }

    private function search(string $query): array|string
    {
        $query = mb_substr(trim($query), 0, 100);
        if (mb_strlen($query) < 2) {
            return 'Escribe al menos 2 caracteres para buscar.';
        }

        $titles = [];
        foreach ((new UserTopicModel())->findForUser($this->userId) as $t) {
            $titles[(int) $t['topic_id']] = $t['title'];
        }

        $results = [];
        foreach ((new TopicNoteModel())->search($this->userId, $query) as $row) {
            $results[] = [
                'topic_id' => (int) $row['topic_id'],
                'title'    => $titles[(int) $row['topic_id']] ?? null,
                'snippet'  => $this->notes->snippet((string) $row['content_text'], $query),
            ];
        }
        foreach ((new NoteAnnexModel())->search($this->userId, $query) as $row) {
            $results[] = [
                'annex_id' => (int) $row['id'],
                'title'    => $row['title'],
                'snippet'  => $this->notes->snippet((string) $row['content_text'], $query),
            ];
        }

        return ['query' => $query, 'results' => $results];
    }

    // Apuntes de un tema o anexo del usuario: ['meta' => …, 'doc' => documento] o un error
    private function load(array $args): array|string
    {
        $topicId = isset($args['topic_id']) && is_numeric($args['topic_id']) ? (int) $args['topic_id'] : null;
        $annexId = isset($args['annex_id']) && is_numeric($args['annex_id']) ? (int) $args['annex_id'] : null;

        if (($topicId === null) === ($annexId === null)) {
            return 'Indica topic_id o annex_id (uno de los dos). Consulta list_notes.';
        }

        if ($annexId !== null) {
            $row = (new NoteAnnexModel())->findOwned($this->userId, $annexId);
            if ($row === null) {
                return "No hay ningún anexo con id {$annexId}. Consulta list_notes.";
            }
            $annex = $this->notes->presentAnnex($row);

            return [
                'meta' => [
                    'annex_id'   => $annexId,
                    'title'      => $annex['title'],
                    'topic_id'   => $annex['topic_id'],
                    'revision'   => $annex['revision'],
                    'word_count' => $annex['word_count'],
                    'updated_at' => $annex['updated_at'],
                ],
                'doc' => is_array($annex['content']) ? $annex['content'] : NoteService::emptyDoc(),
            ];
        }

        $topic = (new UserTopicModel())->findByUserAndTopic($this->userId, $topicId);
        if ($topic === null) {
            return "El opositor no tiene el tema {$topicId}. Consulta list_notes.";
        }
        $note  = $this->notes->present($topicId, (new TopicNoteModel())->findForTopic($this->userId, $topicId));
        $title = db_connect()->table('topics')->select('title, topic_number')->where('id', $topicId)->get()->getRowArray();

        $annexes = array_values(array_map(
            static fn (array $a) => ['annex_id' => $a['id'], 'title' => $a['title']],
            array_filter((new NoteAnnexModel())->summaryForUser($this->userId), static fn (array $a) => $a['topic_id'] === $topicId),
        ));

        return [
            'meta' => [
                'topic_id'     => $topicId,
                'topic_number' => isset($title['topic_number']) ? (int) $title['topic_number'] : null,
                'title'        => $title['title'] ?? null,
                'revision'     => $note['revision'],
                'word_count'   => $note['word_count'],
                'updated_at'   => $note['updated_at'],
                'annexes'      => $annexes,
            ],
            'doc' => is_array($note['content']) ? $note['content'] : NoteService::emptyDoc(),
        ];
    }

    // Líneas [desde, hasta) de la sección cuyo título contiene $title: hasta el siguiente título del mismo
    // nivel o superior. Si es un título desplegable, su bloque entero (o su interior, para añadir dentro).
    private function sectionRange(array $lines, string $title, bool $inside = false): ?array
    {
        $needle = mb_strtolower(trim(ltrim(trim($title), '#')));
        $depth  = 0;
        $start  = null;
        $level  = 0;

        foreach ($lines as $i => $line) {
            if (preg_match('/^<!-- opotime:(\w+)(?:\s+\d+)?(.*?)-->$/u', $line, $m) === 1) {
                if ($start !== null && $depth === 0 && $m[1] === 'toggleHeading'
                    && preg_match('/nivel=(\d)/', $m[2], $lm) === 1 && (int) $lm[1] <= $level) {
                    return [$start, $this->trimEnd($lines, $start, $i)];
                }
                // Título desplegable: su primera línea con texto es el título
                if ($start === null && $depth === 0 && $m[1] === 'toggleHeading') {
                    $summary = '';
                    for ($j = $i + 1; $j < count($lines) && $summary === ''; $j++) {
                        $summary = trim($lines[$j]);
                    }
                    if ($this->matchesTitle($summary, $needle)) {
                        $close = $this->closeLine($lines, $i);

                        return $inside ? [$j, $close] : [$i, $close + 1];
                    }
                }
                $depth++;
                continue;
            }
            if (preg_match('/^<!-- \/opotime:/', $line) === 1) {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth > 0 || preg_match('/^(#{1,6})\s+(.*)$/u', $line, $m) !== 1) {
                continue;
            }
            if ($start !== null && strlen($m[1]) <= $level) {
                return [$start, $this->trimEnd($lines, $start, $i)];
            }
            if ($start === null && $this->matchesTitle($line, $needle)) {
                $start = $i;
                $level = strlen($m[1]);
            }
        }

        return $start === null ? null : [$start, $this->trimEnd($lines, $start, count($lines))];
    }

    private function matchesTitle(string $line, string $needle): bool
    {
        $text = mb_strtolower(trim((string) preg_replace('/^#{1,6}\s*/', '', $line)));
        $text = trim((string) preg_replace('/[\\\\*_=~`]/', '', $text));

        return $needle !== '' && str_contains($text, $needle);
    }

    private function closeLine(array $lines, int $open): int
    {
        $depth = 0;
        for ($i = $open; $i < count($lines); $i++) {
            if (preg_match('/^<!-- opotime:/', $lines[$i]) === 1) {
                $depth++;
            } elseif (preg_match('/^<!-- \/opotime:/', $lines[$i]) === 1 && --$depth === 0) {
                return $i;
            }
        }

        return count($lines) - 1;
    }

    // Sin las líneas en blanco del final
    private function trimEnd(array $lines, int $start, int $end): int
    {
        while ($end > $start + 1 && trim($lines[$end - 1]) === '') {
            $end--;
        }

        return $end;
    }

    // ── Escritura ────────────────────────────────────────────────────────────

    private function update(array $args): array|string
    {
        $modes = array_values(array_filter(['edits', 'append_markdown', 'markdown', 'content_json'], static fn ($k) => isset($args[$k])));
        if (count($modes) !== 1) {
            return 'Usa exactamente una de estas formas: edits, append_markdown, markdown o content_json.';
        }
        $mode = $modes[0];

        $note = $this->load($args);
        if (is_string($note)) {
            return $note;
        }
        $current  = (int) $note['meta']['revision'];
        $revision = isset($args['revision']) && is_numeric($args['revision']) ? (int) $args['revision'] : null;

        if ($revision === null && in_array($mode, ['markdown', 'content_json'], true)) {
            return 'Para sustituir el documento entero indica la revision que leíste con get_notes.';
        }
        if ($revision !== null && $revision !== $current) {
            return "Los apuntes han cambiado desde que los leíste (revision actual: {$current}). Vuelve a leerlos con get_notes.";
        }

        $doc = $note['doc'];
        $new = match ($mode) {
            'content_json'    => $args['content_json'],
            'markdown'        => $this->markdown->fromMarkdown((string) $args['markdown'], $doc),
            'edits'           => $this->applyEdits($doc, (array) $args['edits']),
            'append_markdown' => $this->append($doc, (string) $args['append_markdown'], trim((string) ($args['under_heading'] ?? ''))),
        };
        if (is_string($new)) {
            return $new;
        }

        $new = $this->notes->normalize($new);
        if (is_string($new)) {
            return $new;
        }
        if ($new === $doc) {
            return ['saved' => false, 'message' => 'No hay cambios que guardar.', ...$note['meta']];
        }

        $result = isset($note['meta']['annex_id'])
            ? $this->notes->saveAnnex($this->userId, (int) $note['meta']['annex_id'], $new, $current)
            : $this->notes->save($this->userId, (int) $note['meta']['topic_id'], $new, $current);

        if (isset($result['conflict'])) {
            return 'El opositor ha guardado cambios a la vez. Vuelve a leer los apuntes con get_notes y repite el cambio.';
        }
        $saved = $result['note'] ?? $result['annex'];

        $out = [
            'saved'      => true,
            ...(isset($note['meta']['annex_id']) ? ['annex_id' => $note['meta']['annex_id']] : ['topic_id' => $note['meta']['topic_id']]),
            'revision'   => $saved['revision'],
            'word_count' => $saved['word_count'],
        ];

        // Aviso si han desaparecido bloques que el asistente no puede volver a crear
        $lost = [];
        foreach (['failureCard' => 'preguntas falladas', 'image' => 'imágenes'] as $type => $label) {
            $diff = $this->countType($doc, $type) - $this->countType($new, $type);
            if ($diff > 0) {
                $lost[] = "{$diff} {$label}";
            }
        }
        if ($lost !== []) {
            $out['warning'] = 'Se han quitado ' . implode(' y ', $lost) . ' de los apuntes.';
        }

        return $out;
    }

    private function applyEdits(array $doc, array $edits): array|string
    {
        if (count($edits) > self::MAX_EDITS) {
            return 'Máximo ' . self::MAX_EDITS . ' cambios por llamada.';
        }

        $md = $this->markdown->toMarkdown($doc);
        foreach (array_values($edits) as $n => $edit) {
            $old   = (string) (((array) $edit)['old_text'] ?? '');
            $count = $old === '' ? 0 : substr_count($md, $old);
            if ($count !== 1) {
                return sprintf(
                    'Cambio %d: el texto «%s» %s en el Markdown actual. %s',
                    $n + 1,
                    mb_strimwidth($old, 0, 80, '…'),
                    $count === 0 ? 'no aparece' : "aparece {$count} veces",
                    $count === 0 ? 'Cópialo exacto de get_notes.' : 'Incluye más texto alrededor para que sea único.',
                );
            }
            $md = str_replace($old, (string) (((array) $edit)['new_text'] ?? ''), $md);
        }

        return $this->markdown->fromMarkdown($md, $doc);
    }

    private function append(array $doc, string $addition, string $heading): array|string
    {
        if (trim($addition) === '') {
            return 'append_markdown está vacío.';
        }

        $lines = explode("\n", $this->markdown->toMarkdown($doc));
        // El documento vacío por defecto (un párrafo vacío) se sustituye
        if ($lines === ['<br>']) {
            $lines = [];
        }

        if ($heading === '') {
            $lines = [...$lines, '', $addition];
        } else {
            $range = $this->sectionRange($lines, $heading, true);
            if ($range === null) {
                return "No hay ningún título que contenga «{$heading}». Usa get_notes para ver los títulos o añade sin under_heading.";
            }
            array_splice($lines, $range[1], 0, ['', $addition, '']);
        }

        return $this->markdown->fromMarkdown(implode("\n", $lines), $doc);
    }

    private function countType(array $node, string $type): int
    {
        $n = ($node['type'] ?? null) === $type ? 1 : 0;
        foreach ((array) ($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                $n += $this->countType($child, $type);
            }
        }

        return $n;
    }
}
