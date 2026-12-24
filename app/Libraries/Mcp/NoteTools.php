<?php

declare(strict_types=1);

namespace App\Libraries\Mcp;

use App\Libraries\Notes\NoteMarkdown;
use App\Models\NoteAnnexModel;
use App\Models\QuestionModel;
use App\Models\TopicNoteModel;
use App\Models\UserTopicModel;
use App\Services\NoteService;
use App\Services\QuestionScheduleService;

// Herramientas MCP de los apuntes: listar, leer (en Markdown), buscar y modificar los apuntes de cada
// tema y los anexos. Los apuntes se guardan como JSON del editor; aquí se pasan a Markdown y vuelta
// con NoteMarkdown, que conserva intacto todo bloque que el asistente no toque.
class NoteTools
{
    public const NAMES = ['list_notes', 'get_notes', 'search_notes', 'update_notes', 'get_note_failures', 'reinforce_notes', 'get_failure_progress', 'clean_learned_failures'];

    private const MAX_EDITS = 50;

    private const MAX_FAILURE_TOPICS = 5;

    private const MAX_PROGRESS_QUESTIONS = 50;

    // Cómo integrar los fallos en los apuntes (va con los datos y en el prompt reforzar_apuntes)
    private const REINFORCE_GUIDE = 'Para cada pregunta: 1) busca en los apuntes (y en sus anexos, si los hay) dónde se '
        . 'explica lo que pregunta y compara la opción elegida con la correcta para entender la confusión; una en blanco '
        . 'es algo que no se sabía. 2) Mejora esa explicación en su sitio: aclárala, amplíala y añade el dato exacto que '
        . 'faltaba, con lo que la distingue de la opción con la que se confundió; destaca lo clave con **negrita** o '
        . '==resaltado== y, si es una trampa típica, con un recuadro <!-- opotime:callout icono=⚠️ preguntas=12,34 --> … '
        . '<!-- /opotime:callout --> justo detrás, poniendo en preguntas los question_id que explica (así se podrá retirar '
        . 'cuando las tenga aprendidas; un recuadro por confusión, no uno que mezcle varias). Si no se explica en ninguna parte, añádelo en la sección que le '
        . 'corresponda. 3) Escribe apuntes, no copies la pregunta ni sus opciones, y junta en una sola mejora las que '
        . 'fallan por lo mismo. Mantén el estilo de los apuntes, no quites nada de lo que ya dicen y conserva literal la '
        . 'nota del opositor (user_note) si la hay. 4) Si no estás seguro de un dato, o la respuesta marcada como '
        . 'correcta parece equivocada o contradice los apuntes, no integres esa pregunta: déjala y coméntaselo. '
        . '5) Guarda con reinforce_notes, una llamada por tema, y resume qué has reforzado y dónde.';

    private NoteService $notes;
    private NoteMarkdown $markdown;

    public function __construct(private int $userId)
    {
        $this->notes    = new NoteService();
        $this->markdown = new NoteMarkdown();
    }

    // Prompt listo para usar desde el asistente (en Claude, en el menú del conector)
    public static function prompts(): array
    {
        return [[
            'name'        => 'reforzar_apuntes',
            'title'       => 'Reforzar mis apuntes con mis fallos',
            'description' => 'Revisa las preguntas falladas que hay en tus apuntes y mejora la explicación de cada una en su sitio.',
            'arguments'   => [['name' => 'temas', 'description' => 'Números de tema, separados por comas. Vacío: todos los que tengan fallos', 'required' => false]],
        ]];
    }

    public static function prompt(string $name, array $args): array
    {
        if ($name !== 'reforzar_apuntes') {
            throw new \InvalidArgumentException("Unknown prompt: {$name}");
        }
        $topics = mb_substr(trim((string) ($args['temas'] ?? '')), 0, 200);
        $text   = 'Refuerza mis apuntes de OpoTime con las preguntas de test que he fallado o dejado en blanco, '
            . ($topics !== '' ? "solo en los temas: {$topics}. " : 'en todos los temas que tengan. ')
            . 'Llama a get_note_failures sin argumentos para ver qué temas tienen y su topic_id, y luego con topic_ids para leerlos. '
            . self::REINFORCE_GUIDE;

        return [
            'description' => self::prompts()[0]['description'],
            'messages'    => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]],
        ];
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
                'name'        => 'get_note_failures',
                'title'       => 'Fallos pendientes de integrar en los apuntes',
                'description' => 'Preguntas de test que el opositor falló o dejó en blanco y envió a sus apuntes, donde están '
                    . 'como tarjetas sueltas. Sin topic_ids, lista los temas que tienen y cuántas. Con topic_ids, devuelve de '
                    . 'cada tema los apuntes en Markdown, su revision y cada pregunta con sus opciones, lo que respondió, la '
                    . 'correcta y cuántas veces la ha fallado. Úsalo cuando pida mejorar o reforzar sus apuntes con sus '
                    . 'fallos, y después guarda con reinforce_notes. ' . self::REINFORCE_GUIDE,
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => self::MAX_FAILURE_TOPICS, 'description' => 'Temas que leer (topic_id)'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'reinforce_notes',
                'title'       => 'Reforzar los apuntes con los fallos',
                'description' => 'Mejora las explicaciones de los apuntes de un tema a partir de sus preguntas falladas y '
                    . 'retira las tarjetas de las preguntas ya integradas, todo a la vez. Lee antes con get_note_failures. '
                    . 'edits reemplaza old_text por new_text, como en update_notes; no edites las tarjetas ni las borres tú. '
                    . 'Pon en integrated_question_ids solo las preguntas cuya explicación queda reforzada con estos cambios. '
                    . 'No se guarda nada si los apuntes quedan con menos texto o se pierden imágenes, otras tarjetas o notas del opositor. Que el opositor pida reforzar sus '
                    . 'apuntes ya es permiso para usarla.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'topic_id' => $target['topic_id'],
                        'revision' => ['type' => 'integer', 'minimum' => 0, 'description' => 'revision leída con get_note_failures'],
                        'edits'    => [
                            'type'     => 'array',
                            'minItems' => 1,
                            'maxItems' => self::MAX_EDITS,
                            'items'    => [
                                'type'       => 'object',
                                'properties' => [
                                    'old_text' => ['type' => 'string', 'minLength' => 1, 'description' => 'Texto exacto del Markdown actual; tiene que aparecer una sola vez'],
                                    'new_text' => ['type' => 'string', 'description' => 'Ese texto ya mejorado'],
                                ],
                                'required'             => ['old_text', 'new_text'],
                                'additionalProperties' => false,
                            ],
                        ],
                        'integrated_question_ids' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'integer'], 'description' => 'question_id de las preguntas integradas'],
                    ],
                    'required'             => ['topic_id', 'revision', 'edits', 'integrated_question_ids'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name'        => 'get_failure_progress',
                'title'       => 'Todos los fallos y cómo van',
                'description' => 'Todas las preguntas que el opositor ha fallado o dejado en blanco alguna vez, estén o no en '
                    . 'sus apuntes, y cómo va cada una. Tras un fallo, la pregunta vuelve a salir a los 1, 3, 7 y 21 días: step '
                    . 'son los aciertos espaciados que lleva desde el último fallo y, con todos, está aprendida (learned). '
                    . 'Sin topic_id, el recuento por tema. Con topic_id, cada pregunta con sus opciones, la correcta, lo que '
                    . 'marcó la última vez que la falló y dónde está en los apuntes (in_notes: card = tarjeta suelta en «Mis '
                    . 'fallos», callout = recuadro enlazado, null = sin enlazar). Úsalo para explicarle sus fallos y cómo '
                    . 'recordar la respuesta. Para enlazar con sus preguntas un recuadro que ya las explicaba, cambia con '
                    . 'update_notes su marcador de apertura y añádele preguntas=12,34. Las aprendidas se retiran con '
                    . 'clean_learned_failures.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'topic_id'        => ['type' => 'integer', 'description' => 'Tema cuyos fallos leer'],
                        'include_learned' => ['type' => 'boolean', 'description' => 'Incluir también las ya aprendidas (por defecto, no)'],
                        'limit'           => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PROGRESS_QUESTIONS, 'description' => 'Preguntas por llamada (por defecto, 50)'],
                        'offset'          => ['type' => 'integer', 'minimum' => 0, 'description' => 'Para pedir las siguientes (ver total)'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'clean_learned_failures',
                'title'       => 'Quitar de los apuntes los fallos aprendidos',
                'description' => 'Quita de los apuntes de un tema las tarjetas de las preguntas ya aprendidas y los recuadros '
                    . 'enlazados (preguntas=…) cuyas preguntas están todas aprendidas. No toca la explicación, los recuadros sin '
                    . 'enlazar ni las tarjetas donde el opositor haya escrito una nota (las devuelve en kept_with_note). Úsalo '
                    . 'solo si pide limpiar sus apuntes de fallos superados.',
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => ['topic_id' => $target['topic_id']],
                    'required'             => ['topic_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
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
            'get_note_failures' => $this->failures((array) ($args['topic_ids'] ?? [])),
            'reinforce_notes'   => $this->reinforce($args),
            'get_failure_progress'   => $this->progress($args),
            'clean_learned_failures' => $this->cleanLearned($args),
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

    private function failures(array $topicIds): array|string
    {
        $topicIds = array_values(array_unique(array_map('intval', $topicIds)));
        if (count($topicIds) > self::MAX_FAILURE_TOPICS) {
            return 'Máximo ' . self::MAX_FAILURE_TOPICS . ' temas por llamada.';
        }

        if ($topicIds === []) {
            $counts = [];
            foreach ((new TopicNoteModel())->select('topic_id, content')->where('user_id', $this->userId)->like('content', '"failureCard"')->findAll() as $row) {
                $counts[(int) $row['topic_id']] = count($this->notes->failureCards((array) json_decode((string) $row['content'], true)));
            }
            $topics = [];
            foreach ((new UserTopicModel())->findForUser($this->userId) as $t) {
                if (($counts[(int) $t['topic_id']] ?? 0) > 0) {
                    $topics[] = [
                        'topic_id'     => (int) $t['topic_id'],
                        'topic_number' => $t['topic_number'] !== null ? (int) $t['topic_number'] : null,
                        'title'        => $t['title'],
                        'failures'     => $counts[(int) $t['topic_id']],
                    ];
                }
            }

            return ['topics' => $topics];
        }

        $topics = [];
        foreach ($topicIds as $id) {
            $note = $this->load(['topic_id' => $id]);
            if (is_string($note)) {
                return $note;
            }
            $cards   = $this->notes->failureCards($note['doc']);
            $history = $this->failureHistory(array_map(static fn ($c) => (int) ($c['attrs']['questionId'] ?? 0), $cards));
            $topics[] = [
                ...$note['meta'],
                'markdown' => $this->markdown->toMarkdown($note['doc']),
                'failures' => array_map(function (array $card) use ($history): array {
                    $a       = (array) $card['attrs'];
                    $options = array_map(static fn ($o) => (array) $o, (array) ($a['options'] ?? []));
                    $texts   = static fn (string $key): array => array_values(array_column(array_filter($options, static fn ($o) => ! empty($o[$key])), 'text'));

                    return [
                        'question_id'     => (int) ($a['questionId'] ?? 0),
                        'statement'       => (string) ($a['statement'] ?? ''),
                        'options'         => array_column($options, 'text'),
                        'correct_options' => $texts('correct'),
                        // Vacío: la dejó en blanco
                        'user_options'    => $texts('selected'),
                        'result'          => $a['result'] ?? null,
                        'explanation'     => $a['explanation'] ?? null,
                        'user_note'       => $this->cardNote($card) ?: null,
                        ...($history[(int) ($a['questionId'] ?? 0)] ?? ['times_answered' => 0, 'times_wrong' => 0, 'times_blank' => 0]),
                    ];
                }, $cards),
            ];
        }

        return ['topics' => $topics, 'instructions' => self::REINFORCE_GUIDE];
    }

    // Veces que se ha contestado, fallado y dejado en blanco cada pregunta en tests corregidos
    private function failureHistory(array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }
        $rows = db_connect()->table('test_attempt_answers taa')
            ->select("taa.question_id, COUNT(*) AS answered, SUM(taa.result = 'wrong') AS wrong, SUM(taa.result = 'blank') AS blank", false)
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('ta.user_id', $this->userId)->where('ta.status', 'completed')->whereIn('taa.question_id', $questionIds)
            ->groupBy('taa.question_id')->get()->getResultArray();

        $history = [];
        foreach ($rows as $r) {
            $history[(int) $r['question_id']] = ['times_answered' => (int) $r['answered'], 'times_wrong' => (int) $r['wrong'], 'times_blank' => (int) $r['blank']];
        }

        return $history;
    }

    // Fallos de todos los tests y cómo va cada uno: recuento por tema o, con topic_id, las preguntas
    private function progress(array $args): array|string
    {
        $db   = db_connect();
        $base = fn () => $db->table('question_schedules qs')->join('questions q', 'q.id = qs.question_id')->where('qs.user_id', $this->userId);

        if (! isset($args['topic_id'])) {
            $counts = array_column($base()
                ->select('q.topic_id, SUM(qs.due_date IS NOT NULL) AS pending, SUM(qs.due_date IS NULL) AS learned', false)
                ->groupBy('q.topic_id')->get()->getResultArray(), null, 'topic_id');
            $topics = [];
            foreach ((new UserTopicModel())->findForUser($this->userId) as $t) {
                $count = $counts[$t['topic_id']] ?? null;
                if ($count !== null) {
                    $topics[] = [
                        'topic_id'     => (int) $t['topic_id'],
                        'topic_number' => $t['topic_number'] !== null ? (int) $t['topic_number'] : null,
                        'title'        => $t['title'],
                        'pending'      => (int) $count['pending'],
                        'learned'      => (int) $count['learned'],
                    ];
                }
            }

            return ['topics' => $topics];
        }

        $note = $this->load(['topic_id' => $args['topic_id']]);
        if (is_string($note)) {
            return $note;
        }
        $limit  = max(1, min(self::MAX_PROGRESS_QUESTIONS, (int) ($args['limit'] ?? self::MAX_PROGRESS_QUESTIONS)));
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $query  = $base()->where('q.topic_id', (int) $args['topic_id']);
        if (empty($args['include_learned'])) {
            $query->where('qs.due_date IS NOT NULL', null, false);
        }
        $total = $query->countAllResults(false);
        $rows  = $query->select('q.id, q.statement, q.explanation, qs.step, qs.due_date, qs.lapses')
            ->orderBy('qs.lapses', 'DESC')->orderBy('q.id')->limit($limit, $offset)->get()->getResultArray();

        $rows     = (new QuestionModel())->attachOptions($rows);
        $selected = $this->lastWrongSelection(array_map('intval', array_column($rows, 'id')));
        $cards    = $this->notes->questionIds($note['doc']);
        $callouts = $this->notes->calloutQuestionIds($note['doc']);

        return [
            'topic_id'     => $note['meta']['topic_id'],
            'topic_number' => $note['meta']['topic_number'],
            'title'        => $note['meta']['title'],
            'total'        => $total,
            'questions'    => array_map(static function (array $r) use ($selected, $cards, $callouts): array {
                $id    = (int) $r['id'];
                $texts = static fn (callable $keep): array => array_values(array_column(array_filter($r['options'], $keep), 'text'));

                return [
                    'question_id'     => $id,
                    'statement'       => $r['statement'],
                    'options'         => array_column($r['options'], 'text'),
                    'correct_options' => $texts(static fn ($o) => (int) $o['is_correct'] === 1),
                    // Vacío: la dejó en blanco
                    'last_wrong_options' => $texts(static fn ($o) => in_array((int) $o['id'], $selected[$id] ?? [], true)),
                    'explanation'     => $r['explanation'],
                    ...QuestionScheduleService::present($r),
                    'in_notes'        => in_array($id, $cards, true) ? 'card' : (in_array($id, $callouts, true) ? 'callout' : null),
                ];
            }, $rows),
        ];
    }

    // Opciones marcadas la última vez que se falló (o se dejó en blanco) cada pregunta
    private function lastWrongSelection(array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }
        $rows = db_connect()->table('test_attempt_answers taa')
            ->select('taa.question_id, taa.selected_option_ids')
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('ta.user_id', $this->userId)->where('ta.status', 'completed')
            ->whereIn('taa.result', ['wrong', 'blank'])->whereIn('taa.question_id', $questionIds)
            ->orderBy('ta.completed_at')->orderBy('taa.id')->get()->getResultArray();

        $selected = [];
        foreach ($rows as $r) {
            $selected[(int) $r['question_id']] = array_map('intval', (array) json_decode((string) $r['selected_option_ids'], true));
        }

        return $selected;
    }

    // Lo que el opositor ha escrito en la tarjeta ("por qué fallé")
    private function cardNote(array $card): string
    {
        return $this->notes->plainText(['type' => 'doc', 'content' => (array) ($card['content'] ?? [])]);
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

        return $this->store($note, $new);
    }

    // Guarda el documento nuevo de unos apuntes leídos con load(), si no han cambiado mientras tanto
    private function store(array $note, mixed $new): array|string
    {
        $doc     = $note['doc'];
        $current = (int) $note['meta']['revision'];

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

    // Mejora las explicaciones y retira las tarjetas de las preguntas integradas. Solo puede sumar: si se pierde
    // algo de lo que había escrito el opositor, no guarda nada.
    private function reinforce(array $args): array|string
    {
        $note = $this->load(['topic_id' => $args['topic_id'] ?? null]);
        if (is_string($note)) {
            return $note;
        }
        $revision = (int) $note['meta']['revision'];
        if (! is_numeric($args['revision'] ?? null) || (int) $args['revision'] !== $revision) {
            return "Los apuntes han cambiado desde que los leíste (revision actual: {$revision}). Vuelve a leerlos con get_note_failures.";
        }
        $ids   = array_values(array_unique(array_map('intval', (array) ($args['integrated_question_ids'] ?? []))));
        $edits = (array) ($args['edits'] ?? []);
        if ($ids === [] || $edits === []) {
            return 'Indica los cambios (edits) y las preguntas que integran (integrated_question_ids).';
        }

        $doc     = $note['doc'];
        $cards   = $this->notes->failureCards($doc);
        $cardId  = static fn (array $c): int => (int) ($c['attrs']['questionId'] ?? 0);
        $unknown = array_diff($ids, array_map($cardId, $cards));
        if ($unknown !== []) {
            return 'Estas preguntas no tienen tarjeta en los apuntes del tema: ' . implode(', ', $unknown) . '.';
        }

        $edited = $this->applyEdits($doc, $edits);
        if (is_string($edited)) {
            return $edited;
        }
        if ($this->notes->failureCards($edited) !== $cards) {
            return 'Los cambios modifican o borran tarjetas de preguntas falladas. Edita solo la explicación: las tarjetas integradas se retiran solas.';
        }

        $all    = array_map($cardId, $cards);
        $before = $this->notes->plainText($this->notes->removeFailureCards($doc, $all));
        $after  = $this->notes->plainText($this->notes->removeFailureCards($edited, $all));
        if ($before === $after && $this->notes->removeFailureCards($doc, $all) === $this->notes->removeFailureCards($edited, $all)) {
            return 'Los cambios no modifican la explicación de los apuntes.';
        }
        if ($this->notes->wordCount($after) < $this->notes->wordCount($before)) {
            return 'Los apuntes quedarían con menos texto que antes. Refuerza la explicación sin quitar lo que ya decía.';
        }
        $new = $this->notes->removeFailureCards($edited, $ids);
        if ($this->countType($new, 'image') < $this->countType($doc, 'image')) {
            return 'Se perderían imágenes de los apuntes. Déjalas en su sitio o no integres la pregunta que las tiene.';
        }
        foreach ($cards as $card) {
            $own = $this->cardNote($card);
            if ($own !== '' && in_array($cardId($card), $ids, true) && ! str_contains($this->comparable($after), $this->comparable($own))) {
                return "El opositor escribió esta nota en la pregunta {$cardId($card)}: «{$own}». Inclúyela literal junto a la explicación para que no se pierda.";
            }
        }

        $saved = $this->store($note, $new);

        // El aviso de tarjetas quitadas sobra: es justo lo que se pedía
        return is_string($saved) ? $saved : [...array_diff_key($saved, ['warning' => true]), 'integrated' => count($ids), 'pending_failures' => count($this->notes->failureCards($new))];
    }

    // Quita las tarjetas y los recuadros enlazados de las preguntas ya aprendidas
    private function cleanLearned(array $args): array|string
    {
        $note = $this->load(['topic_id' => $args['topic_id'] ?? null]);
        if (is_string($note)) {
            return $note;
        }
        $doc     = $note['doc'];
        $learned = array_keys(array_filter($this->notes->failureProgress($this->userId, $doc), static fn (array $p) => $p['learned']));

        $cards = [];
        $kept  = [];
        foreach ($this->notes->failureCards($doc) as $card) {
            $id = (int) ($card['attrs']['questionId'] ?? 0);
            if (in_array($id, $learned, true)) {
                $this->cardNote($card) === '' ? $cards[] = $id : $kept[] = $id;
            }
        }

        $new      = $this->notes->removeLearnedCallouts($doc, $learned);
        $callouts = $this->countType($doc, 'callout') - $this->countType($new, 'callout');
        if ($cards !== []) {
            $new = $this->notes->removeFailureCards($new, $cards);
        }
        $out = ['removed_cards' => count($cards), 'removed_callouts' => $callouts, 'kept_with_note' => $kept];
        if ($cards === [] && $callouts === 0) {
            return ['saved' => false, 'message' => 'No hay fallos aprendidos que quitar de estos apuntes.', ...$out];
        }

        $saved = $this->store($note, $new);

        // El aviso de tarjetas quitadas sobra: es justo lo que se pedía
        return is_string($saved) ? $saved : [...array_diff_key($saved, ['warning' => true]), ...$out];
    }

    // Texto sin formato, mayúsculas ni signos, para comprobar que una nota sigue estando
    private function comparable(string $text): string
    {
        return ' ' . trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text))) . ' ';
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
