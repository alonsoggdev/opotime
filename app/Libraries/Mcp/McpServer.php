<?php

declare(strict_types=1);

namespace App\Libraries\Mcp;

use App\Models\OppyNoteModel;
use App\Models\QuestionModel;
use App\Models\TopicCategoryModel;
use App\Services\ProcessService;
use App\Services\QuestionService;
use App\Models\UserTopicModel;
use App\Services\StudyInsightsService;
use App\Services\StudyPlanService;
use App\Services\TestService;

// Servidor MCP (Model Context Protocol) de OpoTime, transporte "Streamable HTTP" sin SSE:
// cada POST lleva un mensaje JSON-RPC 2.0 (o un lote) y se responde con JSON.
//
// Herramientas: leen los datos de estudio del usuario autenticado; las de escritura dejan mensajes de
// Oppy, preparan tests, añaden preguntas o cambian su explicación, ajustan el calendario o modifican los apuntes (NoteTools).
class McpServer
{
    public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    private const EXPLANATION_STATUSES = ['all', 'missing', 'source_only'];

    private StudyInsightsService $insights;

    public function __construct(private int $userId, private string $connectionName)
    {
        $this->insights = service('studyInsights');
    }

    // Procesa el cuerpo de la petición. Devuelve la respuesta (array) o null si solo había notificaciones.
    public function handle(mixed $payload): ?array
    {
        if (is_array($payload) && array_is_list($payload) && $payload !== []) {
            $responses = array_values(array_filter(array_map(fn ($m) => $this->handleMessage($m), $payload)));

            return $responses === [] ? null : $responses;
        }

        return $this->handleMessage($payload);
    }

    private function handleMessage(mixed $message): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! isset($message['method'])) {
            return $this->error($message['id'] ?? null, -32600, 'Invalid Request');
        }

        $id     = $message['id'] ?? null;
        $method = (string) $message['method'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        // Notificaciones (sin id): no llevan respuesta
        if (! array_key_exists('id', $message)) {
            return null;
        }

        try {
            return match ($method) {
                'initialize' => $this->result($id, $this->initialize($params)),
                'ping'       => $this->result($id, new \stdClass()),
                'tools/list' => $this->result($id, ['tools' => $this->tools()]),
                'tools/call' => $this->result($id, $this->callTool($params)),
                'prompts/list' => $this->result($id, ['prompts' => NoteTools::prompts()]),
                'prompts/get'  => $this->result($id, NoteTools::prompt((string) ($params['name'] ?? ''), (array) ($params['arguments'] ?? []))),
                default      => $this->error($id, -32601, "Method not found: {$method}"),
            };
        } catch (\InvalidArgumentException $e) {
            return $this->error($id, -32602, $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'MCP error: {msg}', ['msg' => $e->getMessage()]);

            return $this->error($id, -32603, 'Internal error');
        }
    }

    private function initialize(array $params): array
    {
        $requested = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
            'capabilities'    => ['tools' => ['listChanged' => false], 'prompts' => ['listChanged' => false]],
            'serverInfo'      => ['name' => 'opotime', 'title' => 'OpoTime', 'version' => '1.0.0'],
            'instructions'    => 'Datos de estudio de un opositor en OpoTime: sus tests corregidos, los temas y preguntas en '
                . 'los que más falla y su temario. Úsalos para guiarle como un tutor: explica sus fallos, propón qué '
                . 'repasar y, cuando tengas una recomendación concreta, déjasela con send_oppy_message para que '
                . 'Oppy, la mascota de la app, se la muestre. Puedes prepararle simulacros con create_practice_test '
                . '(al azar o, con question_ids, solo de lo que acaba de estudiar) y añadir a su banco preguntas que leas de otras webs con add_questions. Todo su banco se recorre con '
                . 'list_questions y se corrige con update_questions (explicación, enunciado, opciones, respuesta correcta o tema); '
                . 'pídele confirmación antes de cambiar una respuesta correcta. Su calendario de estudio '
                . '(qué toca cada día hasta el examen) está en get_calendar_plan y get_calendar_day, y su sesión de hoy en get_daily_session; ajústalo con '
                . 'update_calendar_day, set_block_pace y add_calendar_exception, y da temas por estudiados con mark_topics_studied. Sus apuntes de cada tema se listan con '
                . 'list_notes, se leen en Markdown con get_notes (por ejemplo, para generar preguntas sobre ellos y '
                . 'añadirlas con add_questions) y se modifican con update_notes. Todos sus fallos y cómo va cada uno están en get_failure_progress, y los ya aprendidos se quitan de los apuntes con clean_learned_failures. Las preguntas falladas que tiene en los apuntes se leen con '
                . 'get_note_failures y se integran en la explicación con reinforce_notes. Responde en español.',
        ];
    }

    // ── Herramientas ──────────────────────────────────────────────────────────

    private function tools(): array
    {
        $readOnly = ['readOnlyHint' => true, 'openWorldHint' => false];

        return [
            [
                'name'        => 'get_study_overview',
                'title'       => 'Resumen de estudio',
                'description' => 'Resumen del progreso del opositor: tests hechos, nota media, % de aciertos, últimos tests, temas y bloques más flojos y preguntas más falladas. Empieza por aquí.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'get_weak_topics',
                'title'       => 'Temas con más fallos',
                'description' => 'Temas ordenados de peor a mejor % de aciertos en los tests corregidos, con aciertos, fallos y blancos.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'limit'       => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Número de temas (por defecto 10)'],
                        'min_answers' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Respuestas mínimas para incluir un tema (por defecto 3)'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'get_most_failed_questions',
                'title'       => 'Preguntas más falladas',
                'description' => 'Preguntas que el opositor ha fallado o dejado en blanco más veces, con sus opciones, cuál es la correcta y la explicación si la hay.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Número de preguntas (por defecto 10)'],
                        'topic_id' => ['type' => 'integer', 'description' => 'Solo preguntas de este tema (ver list_topics)'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'list_tests',
                'title'       => 'Últimos tests',
                'description' => 'Últimos tests corregidos con su nota sobre 10, aciertos, fallos, blancos y penalización.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Número de tests (por defecto 10)']],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'get_test_analysis',
                'title'       => 'Análisis de un test',
                'description' => 'Análisis de un test corregido: fallos por tema, preguntas falladas que ya se habían fallado antes, aciertos con dudas, comparación con la media y consejos. Sin test_id, analiza el último.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => ['test_id' => ['type' => 'integer', 'description' => 'ID del test (ver list_tests)']],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'list_topics',
                'title'       => 'Temario',
                'description' => 'Temas del opositor (topic_id, número, título, bloque con block_id, estado de estudio y próxima fecha de repaso) y la lista de bloques.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'send_oppy_message',
                'title'       => 'Dejar mensaje a Oppy',
                'description' => 'Deja un mensaje breve para el opositor que Oppy, la mascota de OpoTime, le mostrará en la app. Úsalo para recomendaciones concretas (qué repasar, en qué falla). Si indicas topic_ids, la app le ofrecerá un test de repaso de esos temas.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'message'   => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Texto del mensaje, en segunda persona y en español'],
                        'title'     => ['type' => 'string', 'maxLength' => 120, 'description' => 'Título corto opcional'],
                        'topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10, 'description' => 'Temas que recomiendas repasar con un test'],
                        'test_id'   => ['type' => 'integer', 'description' => 'Test al que se refiere el mensaje, si es el caso'],
                    ],
                    'required'             => ['message'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name'        => 'create_practice_test',
                'title'       => 'Preparar un simulacro tipo test',
                'description' => 'Crea un simulacro tipo test en OpoTime con preguntas al azar del banco del opositor, de los '
                    . 'temas y/o bloques que elijas (ver list_topics), con N preguntas y X minutos. Sin temas ni bloques, entra '
                    . 'todo el temario. Usa question_ids para un test solo de lo que se acaba de estudiar; los ID salen de '
                    . 'list_questions. No se combina con los filtros por tema o bloque y no da el tema por estudiado: cuenta para '
                    . 'las estadísticas y los fallos, pero no completa nada del calendario ni de la sesión de hoy. '
                    . 'Sin duration_minutes, el tiempo es proporcional al del examen real (0 = sin límite). '
                    . 'El test queda listo en la app y Oppy le avisa con un botón para empezarlo; las soluciones no se devuelven.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'question_ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => TestService::MAX_CUSTOM_QUESTIONS, 'uniqueItems' => true, 'description' => 'Preguntas exactas del test, en este orden (question_id de list_questions). No se combina con topic_ids, block_ids, only_failed, balanced ni question_count'],
                        'title'            => ['type' => 'string', 'maxLength' => TestService::MAX_TITLE, 'description' => 'Nombre del test en la app y en el aviso de Oppy, p. ej. «Tema 4: plazos del recurso». Vale para cualquier test'],
                        'topic_ids'        => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 100, 'description' => 'Temas del test (topic_id de list_topics)'],
                        'block_ids'        => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 50, 'description' => 'Bloques enteros del test (block_id de list_topics)'],
                        'question_count'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Número de preguntas (por defecto, las del examen real o 20)'],
                        'duration_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 600, 'description' => 'Tiempo límite en minutos. Por defecto, proporcional al examen real; 0 = sin límite'],
                        'only_failed'      => ['type' => 'boolean', 'description' => 'Solo preguntas que falló o dejó en blanco la última vez'],
                        'balanced'         => ['type' => 'boolean', 'description' => 'Repartir las preguntas a partes iguales entre los temas (por defecto, al azar). Si un tema no tiene suficientes, las completan los demás. Úsalo para el test de cierre del día, que tiene que llevar todos sus temas'],
                        'notify'           => ['type' => 'boolean', 'description' => 'Avisar al opositor en la app con Oppy (por defecto, sí)'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name'        => 'add_questions',
                'title'       => 'Añadir preguntas al banco',
                'description' => 'Añade preguntas tipo test al banco del opositor, asignadas a un tema o bloque. Úsalo, por '
                    . 'ejemplo, tras leer en el navegador un test ya corregido de otra web: copia cada enunciado y sus '
                    . 'opciones tal cual, marca con is_correct la respuesta correcta (o varias, si la pregunta tiene más de una) '
                    . 'e incluye la explicación si la web la muestra. Pregunta al opositor a qué tema corresponde si no lo '
                    . 'ha dicho. Las preguntas cuyo enunciado ya existe en su banco se omiten. Máximo 200 por llamada.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'topic_id'  => ['type' => 'integer', 'description' => 'Tema de las preguntas (topic_id de list_topics)'],
                        'block_id'  => ['type' => 'integer', 'description' => 'Bloque, si las preguntas no son de un tema concreto'],
                        'source'    => ['type' => 'string', 'maxLength' => 300, 'description' => 'De dónde salen (URL o nombre de la web), para la explicación'],
                        'questions' => [
                            'type'     => 'array',
                            'minItems' => 1,
                            'maxItems' => 200,
                            'items'    => [
                                'type'       => 'object',
                                'properties' => [
                                    'statement'   => ['type' => 'string', 'description' => 'Enunciado, sin el número de pregunta'],
                                    'options'     => [
                                        'type'     => 'array',
                                        'minItems' => 2,
                                        'maxItems' => 10,
                                        'items'    => [
                                            'type'       => 'object',
                                            'properties' => [
                                                'text'       => ['type' => 'string', 'description' => 'Texto de la opción, sin la letra (a), b)…)'],
                                                'is_correct' => ['type' => 'boolean'],
                                            ],
                                            'required'             => ['text', 'is_correct'],
                                            'additionalProperties' => false,
                                        ],
                                    ],
                                    'explanation' => ['type' => 'string', 'description' => 'Explicación o artículo de referencia, si lo hay'],
                                ],
                                'required'             => ['statement', 'options'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required'             => ['questions'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'list_questions',
                'title'       => 'Preguntas del banco',
                'description' => 'Lista las preguntas del banco del opositor, incluidas las que nunca han salido en un test, con '
                    . 'su tema, bloque, opciones (con su option_id), cuál es la correcta y la explicación completa. Con explanation_status: '
                    . 'source_only encuentra las que no explican nada (vacías o solo «Fuente: …»), para reescribirlas con '
                    . 'update_questions. Van por question_id ascendente: para seguir, repite la llamada con los mismos '
                    . 'filtros y cursor = next_cursor, hasta que sea null. total cuenta todas las que cumplen el filtro.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'topic_id'           => ['type' => 'integer', 'description' => 'Solo preguntas de este tema (ver list_topics)'],
                        'block_id'           => ['type' => 'integer', 'description' => 'Solo preguntas de este bloque o de sus temas (ver list_topics)'],
                        'without_topic'      => ['type' => 'boolean', 'description' => 'Solo preguntas sin tema asignado'],
                        'explanation_status' => ['type' => 'string', 'enum' => self::EXPLANATION_STATUSES, 'description' => 'all: todas (por defecto); missing: sin explicación; source_only: sin explicación o solo con la fuente («Fuente: …»)'],
                        'search'             => ['type' => 'string', 'description' => 'Texto que debe aparecer en el enunciado'],
                        'limit'              => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Número de preguntas (por defecto 50)'],
                        'cursor'             => ['type' => 'integer', 'minimum' => 0, 'description' => 'next_cursor de la llamada anterior'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
            ],
            [
                'name'        => 'update_questions',
                'title'       => 'Corregir preguntas del banco',
                'description' => 'Corrige preguntas que ya están en el banco del opositor (question_id de list_questions): la '
                    . 'explicación, el enunciado, las opciones, la respuesta correcta o el tema. Envía solo lo que cambia: lo omitido '
                    . 'queda igual. ANTES DE CAMBIAR LA RESPUESTA CORRECTA enséñale al opositor la actual, la nueva y en qué te basas, y '
                    . 'espera a que lo confirme. Al cambiarla, los tests ya hechos conservan su nota y el repaso espaciado de la '
                    . 'pregunta empieza de nuevo; los demás cambios no tocan los repasos. options es la lista completa y en su orden: '
                    . 'incluye también las que no cambian, con su option_id, para no romper el historial; las que falten se quitan, '
                    . 'salvo que aparezcan en tests ya hechos (da error). Los textos se guardan tal cual, sin formato, y reemplazan a '
                    . 'los anteriores: si quieres conservar la fuente de la explicación, inclúyela al final. updated dice, por '
                    . 'pregunta, qué ha cambiado (changed vacío = ya estaba así); si trae notes_to_review, los apuntes de esos temas '
                    . 'tienen una tarjeta o un recuadro de la pregunta con la respuesta antigua: ofrécele corregirlos. Cada pregunta '
                    . 'se guarda entera o no se guarda: las que fallan salen en errors y el resto se guarda. Máximo 100 por llamada.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'questions' => [
                            'type'     => 'array',
                            'minItems' => 1,
                            'maxItems' => QuestionService::MAX_UPDATE,
                            'items'    => [
                                'type'          => 'object',
                                'minProperties' => 2,
                                'properties'    => [
                                    'question_id' => ['type' => 'integer', 'description' => 'ID de la pregunta (ver list_questions)'],
                                    'explanation' => ['type' => 'string', 'minLength' => 1, 'maxLength' => QuestionService::MAX_EXPLANATION, 'description' => 'Nueva explicación completa'],
                                    'statement'   => ['type' => 'string', 'minLength' => 1, 'maxLength' => QuestionService::MAX_STATEMENT, 'description' => 'Nuevo enunciado completo. No puede ser el de otra pregunta del banco'],
                                    'topic_id'    => ['type' => 'integer', 'description' => 'Tema al que se mueve (ver list_topics). Su bloque pasa a ser el de ese tema'],
                                    'options'     => [
                                        'type'        => 'array',
                                        'minItems'    => 2,
                                        'maxItems'    => QuestionService::MAX_OPTIONS,
                                        'description' => 'Todas las opciones, con al menos una correcta',
                                        'items'       => [
                                            'type'       => 'object',
                                            'properties' => [
                                                'option_id'  => ['type' => 'integer', 'description' => 'ID de la opción si ya existía (ver list_questions); sin él, es nueva'],
                                                'text'       => ['type' => 'string', 'minLength' => 1, 'maxLength' => QuestionService::MAX_OPTION, 'description' => 'Texto de la opción, sin la letra'],
                                                'is_correct' => ['type' => 'boolean'],
                                            ],
                                            'required'             => ['text', 'is_correct'],
                                            'additionalProperties' => false,
                                        ],
                                    ],
                                ],
                                'required'             => ['question_id'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required'             => ['questions'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            ...$this->calendarTools(),
            ...NoteTools::definitions(),
        ];
    }

    private function calendarTools(): array
    {
        $date      = ['type' => 'string', 'format' => 'date', 'description' => 'Fecha YYYY-MM-DD'];
        $types     = array_values(array_diff(array_keys(StudyPlanService::TYPE_LABELS), ['examen']));
        $writes    = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

        return [
            [
                'name'        => 'get_calendar_plan',
                'title'       => 'Calendario de estudio',
                'description' => 'Calendario de estudio del opositor hasta el examen: resumen (temas cubiertos y pendientes, '
                    . 'si va adelantado o atrasado, fin del temario, ritmo de cada bloque, festivos) y los días entre from y to, '
                    . 'cada uno con su tipo (nuevo, repaso, simulacro_bloque, repaso_bloque, simulacro_parcial, repaso_fallos, '
                    . 'caso_practico, descanso, festivo, examen; si junta varios, todos están en types y activities), temas, nº de preguntas y estado (done, pending, missed, upcoming). '
                    . 'Por defecto, de hoy a 14 días. El plan se recalcula solo si cambia la fecha del examen o el progreso real.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'from' => [...$date, 'description' => 'Desde (YYYY-MM-DD). Por defecto, hoy'],
                        'to'   => [...$date, 'description' => 'Hasta (YYYY-MM-DD). Por defecto, from + 14 días; máximo un año'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'get_daily_session',
                'title'       => 'Sesión de hoy',
                'description' => 'Sesión de estudio de hoy tal como la ve el opositor en la app: repaso mixto (temas que tocan, los más '
                    . 'atrasados primero, y preguntas falladas que vuelven a los 1, 3, 7 y 21 días), temas de hoy con su test (si hay varios), en los días de repaso los temas a releer con su test (review_topics) antes del test del día, test de cierre, '
                    . 'fallos de hoy, minutos disponibles y si ya está completa.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'mark_topics_studied',
                'title'       => 'Marcar temas como estudiados',
                'description' => 'Marca temas como estudiados o repasados en la sesión de un día (hoy o anterior), con el mismo efecto que '
                    . 'hacer el test suelto de cada uno: su test queda hecho, cuentan en el calendario y se programa su próximo repaso. '
                    . 'Úsalo solo si el opositor dice que los ha estudiado o si los ha trabajado en un test de varios temas; en ese caso '
                    . 'pasa su test_id (corregido ese mismo día y con preguntas de todos esos temas) para que la nota salga de sus aciertos. '
                    . 'Sin test_id cuentan con un 8, salvo los que ya tengan nota ese día, que la conservan; si después hace un test, manda '
                    . 'el test. No da por hecho el test de cierre de un día con varios temas. No se puede deshacer.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'date'      => $date,
                        'topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100, 'description' => 'Temas (topic_id de list_topics o get_daily_session)'],
                        'test_id'   => ['type' => 'integer', 'description' => 'Test corregido con el que los ha trabajado (ver list_tests)'],
                    ],
                    'required'             => ['date', 'topic_ids'],
                    'additionalProperties' => false,
                ],
                'annotations' => $writes,
            ],
            [
                'name'        => 'get_calendar_day',
                'title'       => 'Día del calendario',
                'description' => 'Qué toca un día concreto del calendario: tipos (types: puede juntar varios), temas con su bloque, '
                    . 'checklist, estado y, en activities, cada cosa que hay que hacer con su bloque, si está hecha y los argumentos de '
                    . 'create_practice_test para preparar su test. Sin date, hoy.',
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => ['date' => $date],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'regenerate_calendar_plan',
                'title'       => 'Recalcular el calendario',
                'description' => 'Recalcula el calendario de hoy en adelante, sin tocar los días pasados ni los editados a mano. '
                    . 'Con exam_date cambia antes la fecha de la prueba en Mi proceso (el plan siempre sale de ahí). '
                    . 'Si el opositor aún no tiene calendario, lo crea empezando mañana.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'exam_date' => [...$date, 'description' => 'Nueva fecha del examen (YYYY-MM-DD), si ha cambiado'],
                        'reason'    => ['type' => 'string', 'maxLength' => 255, 'description' => 'Motivo, para el historial del plan'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name'        => 'update_calendar_day',
                'title'       => 'Cambiar un día del calendario',
                'description' => 'Cambia un día del calendario. status marca el día como hecho (done), pendiente, saltado '
                    . '(skipped) o vuelve al estado automático (auto). Un mismo día puede juntar varios tipos, por ejemplo temas nuevos, un '
                    . 'simulacro de bloque y un caso práctico: pasa en types la lista completa (los que falten se quitan). Solo descanso y '
                    . 'festivo van solos. Los temas se añaden con add_new_topic_ids o add_review_topic_ids, sin cambiar types; si el tema ya '
                    . 'está en el día, cambia de nuevo a repaso o al revés. Los cambios de contenido (types, type, blocks, question_counts, add_topic_ids, add_new_topic_ids, add_review_topic_ids, '
                    . 'remove_topic_ids, move_topic_ids con move_to, question_count) dejan el día fijo y el resto del plan se '
                    . 'reorganiza alrededor; reset lo devuelve al plan automático. Los días pasados solo admiten status, '
                    . 'checklist y note.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'date'             => $date,
                        'status'           => ['type' => 'string', 'enum' => ['done', 'pending', 'skipped', 'auto']],
                        'type'             => ['type' => 'string', 'enum' => $types, 'description' => 'Único tipo del día (quita los demás). Para juntar varios, types'],
                        'types'            => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $types], 'minItems' => 1, 'maxItems' => count($types), 'description' => 'Todos los tipos del día'],
                        'blocks'           => [
                            'type'                 => 'object',
                            'properties'           => array_fill_keys(['repaso_bloque', 'simulacro_bloque'], ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1]),
                            'additionalProperties' => false,
                            'description'          => 'Bloques (block_id de list_topics) del repaso o del simulacro de bloque del día',
                        ],
                        'question_counts'  => ['type' => 'object', 'additionalProperties' => ['type' => 'integer', 'minimum' => 5, 'maximum' => 200], 'description' => 'Nº de preguntas de cada tipo del día (tipo → nº)'],
                        'add_topic_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10, 'description' => 'Temas que añadir (topic_id de list_topics). Los ya vistos otro día entran como repaso; los que no, según el tipo del día'],
                        'add_new_topic_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10, 'description' => 'Temas que añadir para estudiarlos como nuevos'],
                        'add_review_topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10, 'description' => 'Temas que añadir para repasarlos'],
                        'remove_topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10],
                        'move_topic_ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10, 'description' => 'Temas que pasar a move_to (por defecto, todos los nuevos del día)'],
                        'move_to'          => [...$date, 'description' => 'Día al que mover los temas (YYYY-MM-DD)'],
                        'question_count'   => ['type' => 'integer', 'minimum' => 5, 'maximum' => 200, 'description' => 'Preguntas del test del tipo principal (type)'],
                        'checklist'        => ['type' => 'object', 'additionalProperties' => ['type' => 'boolean'], 'description' => 'Tareas de la checklist marcadas (clave → true/false)'],
                        'note'             => ['type' => 'string', 'maxLength' => 500],
                        'reset'            => ['type' => 'boolean', 'description' => 'Quitar la edición manual del día'],
                    ],
                    'required'             => ['date'],
                    'additionalProperties' => false,
                ],
                'annotations' => $writes,
            ],
            [
                'name'        => 'set_block_pace',
                'title'       => 'Ritmo de un bloque',
                'description' => 'Ajusta cuántos temas nuevos al día se estudian de un bloque (block_id de list_topics). '
                    . 'comfort: comodo (2/día), normal (1/día), dificil (1/día, nunca se acelera) o auto (lo decide el plan '
                    . 'según los aciertos en tests y el tiempo hasta el examen). topics_per_day fija el número (1-3; null = '
                    . 'según comfort). Recalcula el calendario.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'block_id'       => ['type' => 'integer'],
                        'comfort'        => ['type' => 'string', 'enum' => ['auto', 'comodo', 'normal', 'dificil']],
                        'topics_per_day' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 3],
                    ],
                    'required'             => ['block_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $writes,
            ],
            [
                'name'        => 'add_calendar_exception',
                'title'       => 'Festivo o descanso en el calendario',
                'description' => 'Marca un día (o de date a until, como un viaje) como festivo personal o descanso, y el plan '
                    . 'reparte lo que tocaba en los días siguientes. Los festivos nacionales ya vienen puestos. Con remove: true '
                    . 'quita la excepción de esas fechas.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'date'   => $date,
                        'until'  => [...$date, 'description' => 'Último día (YYYY-MM-DD), para varios días seguidos'],
                        'type'   => ['type' => 'string', 'enum' => ['festivo', 'descanso'], 'description' => 'Por defecto, festivo'],
                        'reason' => ['type' => 'string', 'maxLength' => 255],
                        'remove' => ['type' => 'boolean', 'description' => 'Quitar la excepción en vez de añadirla'],
                    ],
                    'required'             => ['date'],
                    'additionalProperties' => false,
                ],
                'annotations' => $writes,
            ],
        ];
    }

    private function callTool(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        $data = match ($name) {
            'get_study_overview'        => $this->insights->overview($this->userId),
            'get_weak_topics'           => ['topics' => $this->insights->weakTopics(
                $this->userId,
                $this->intArg($args, 'limit', 10, 1, 50),
                $this->intArg($args, 'min_answers', StudyInsightsService::MIN_ANSWERS, 1, 1000),
            )],
            'get_most_failed_questions' => ['questions' => $this->insights->mostFailedQuestions(
                $this->userId,
                $this->intArg($args, 'limit', 10, 1, 50),
                isset($args['topic_id']) ? (int) $args['topic_id'] : null,
            )],
            'list_tests'                => ['tests' => $this->insights->recentTests($this->userId, $this->intArg($args, 'limit', 10, 1, 50))],
            'get_test_analysis'         => $this->testAnalysis($args),
            'list_topics'               => $this->topics(),
            'send_oppy_message'         => $this->sendOppyMessage($args),
            'create_practice_test'      => $this->createPracticeTest($args),
            'add_questions'             => $this->addQuestions($args),
            'list_questions'            => $this->listQuestions($args),
            'update_questions'          => $this->updateQuestions($args),
            'get_calendar_plan'         => $this->calendarPlan($args),
            'get_calendar_day'          => $this->plans()->day($this->userId, $this->dateArg($args, 'date') ?? $this->plans()->today()),
            'get_daily_session'         => service('dailySession')->state($this->userId),
            'mark_topics_studied'       => service('dailySession')->markStudied(
                $this->userId,
                (string) ($args['date'] ?? ''),
                array_values((array) ($args['topic_ids'] ?? [])),
                isset($args['test_id']) ? (int) $args['test_id'] : null,
            ),
            'regenerate_calendar_plan'  => $this->regenerateCalendar($args),
            'update_calendar_day'       => $this->plans()->updateDay($this->userId, (string) ($args['date'] ?? ''), array_diff_key($args, ['date' => true])),
            'set_block_pace'            => $this->plans()->setBlockPace(
                $this->userId,
                (int) ($args['block_id'] ?? 0),
                isset($args['comfort']) ? (string) $args['comfort'] : null,
                $args['topics_per_day'] ?? null,
                array_key_exists('topics_per_day', $args),
            ),
            'add_calendar_exception'    => $this->calendarException($args),
            'list_notes', 'get_notes', 'search_notes', 'update_notes', 'get_note_failures', 'reinforce_notes',
            'get_failure_progress', 'clean_learned_failures' => (new NoteTools($this->userId))->call($name, $args),
            default                     => throw new \InvalidArgumentException("Unknown tool: {$name}"),
        };

        if (is_string($data)) {
            return ['content' => [['type' => 'text', 'text' => $data]], 'isError' => true];
        }

        return [
            'content'           => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
            'structuredContent' => $data,
        ];
    }

    // ── Calendario de estudio ─────────────────────────────────────────────────

    private function plans(): StudyPlanService
    {
        return service('studyPlan');
    }

    private function dateArg(array $args, string $key): ?string
    {
        $value = $args[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function calendarPlan(array $args): array|string
    {
        $from = $this->dateArg($args, 'from') ?? $this->plans()->today();
        $to   = $this->dateArg($args, 'to');
        if ($to === null) {
            $time = strtotime($from . ' +14 days');
            $to   = $time !== false ? date('Y-m-d', $time) : $from;
        }

        return $this->plans()->calendar($this->userId, $from, $to);
    }

    private function regenerateCalendar(array $args): array|string
    {
        $plans    = $this->plans();
        $examDate = $this->dateArg($args, 'exam_date');
        if ($examDate !== null) {
            $error = $plans->setExamDate($this->userId, $examDate);
            if ($error !== null) {
                return $error;
            }
        }
        if ($plans->plan($this->userId) === null) {
            return $plans->create($this->userId);
        }
        $reason = trim((string) ($args['reason'] ?? ''));
        $reason = $reason !== '' ? $reason : ($examDate !== null ? "Nueva fecha de examen: {$examDate}" : 'Recalculado por el asistente');
        $result = $plans->regenerate($this->userId, mb_substr($reason, 0, 255));

        return is_string($result) ? $result : $plans->state($this->userId);
    }

    private function calendarException(array $args): array|string
    {
        $date  = (string) ($args['date'] ?? '');
        $until = $this->dateArg($args, 'until');
        if (! empty($args['remove'])) {
            return $this->plans()->removeException($this->userId, $date, $until);
        }

        return $this->plans()->addException(
            $this->userId,
            $date,
            $until,
            (string) ($args['type'] ?? 'festivo'),
            isset($args['reason']) ? (string) $args['reason'] : null,
        );
    }

    private function testAnalysis(array $args): array|string
    {
        $testId = isset($args['test_id']) ? (int) $args['test_id'] : $this->insights->lastCompletedTestId($this->userId);
        if ($testId === null) {
            return 'El opositor todavía no ha corregido ningún test.';
        }

        return $this->insights->testInsights($this->userId, $testId)
            ?? "No hay ningún test corregido con id {$testId}.";
    }

    private function topics(): array
    {
        $rows   = (new UserTopicModel())->findForUser($this->userId);
        $blocks = [];
        foreach ($rows as $t) {
            if ($t['category_id'] !== null) {
                $blocks[(int) $t['category_id']] = ['block_id' => (int) $t['category_id'], 'name' => $t['category']];
            }
        }

        return [
            'topics' => array_map(static fn (array $t) => [
                'topic_id'        => (int) $t['topic_id'],
                'topic_number'    => $t['topic_number'] !== null ? (int) $t['topic_number'] : null,
                'title'           => $t['title'],
                'block_id'        => $t['category_id'] !== null ? (int) $t['category_id'] : null,
                'block'           => $t['category'],
                'status'          => $t['status'],
                'study_count'     => (int) $t['study_count'],
                'last_studied_at' => $t['last_studied_at'],
                'next_review_at'  => $t['next_review_at'],
            ], $rows),
            'blocks' => array_values($blocks),
        ];
    }

    private function sendOppyMessage(array $args): array|string
    {
        $message = trim((string) ($args['message'] ?? ''));
        if ($message === '') {
            return 'El mensaje no puede estar vacío.';
        }

        // Solo temas y tests del propio usuario
        $ownTopics = array_map(static fn ($t) => (int) $t['topic_id'], (new UserTopicModel())->findForUser($this->userId));
        $topicIds  = array_values(array_intersect(array_map('intval', (array) ($args['topic_ids'] ?? [])), $ownTopics));
        $testId    = isset($args['test_id']) ? (int) $args['test_id'] : null;
        if ($testId !== null && (new \App\Models\TestAttemptModel())->findOwned($this->userId, $testId) === null) {
            $testId = null;
        }

        $id = (new OppyNoteModel())->add(
            $this->userId,
            $this->connectionName,
            isset($args['title']) ? (string) $args['title'] : null,
            $message,
            array_slice($topicIds, 0, 10),
            $testId,
        );

        return ['sent' => true, 'message_id' => $id, 'topic_ids' => $topicIds];
    }

    private function createPracticeTest(array $args): array|string
    {
        $questionIds = $args['question_ids'] ?? null;
        $title       = $args['title'] ?? null;
        $error       = $this->customTestError($args, $questionIds) ?? $this->titleError($title);
        if ($error !== null) {
            return $error;
        }

        // Solo temas del propio usuario
        $ownTopics = array_map(static fn ($t) => (int) $t['topic_id'], (new UserTopicModel())->findForUser($this->userId));
        $requested = array_map('intval', (array) ($args['topic_ids'] ?? []));
        $topicIds  = array_values(array_intersect($requested, $ownTopics));
        if ($requested !== [] && $topicIds === []) {
            return 'Ninguno de esos temas es del opositor. Consulta list_topics.';
        }
        $blockIds = array_values(array_filter(
            array_unique(array_map('intval', (array) ($args['block_ids'] ?? []))),
            static fn (int $id) => $id > 0 && (new TopicCategoryModel())->find($id) !== null,
        ));
        if (($args['block_ids'] ?? []) !== [] && $blockIds === []) {
            return 'Esos bloques no existen. Consulta list_topics.';
        }

        $result = service('tests')->createPractice($this->userId, [
            'topic_ids'        => $topicIds,
            'block_ids'        => $blockIds,
            'question_count'   => $args['question_count'] ?? null,
            'only_failed'      => ! empty($args['only_failed']),
            'balanced'         => ! empty($args['balanced']),
            'duration_minutes' => array_key_exists('duration_minutes', $args) ? (int) $args['duration_minutes'] : null,
            'question_ids'     => $questionIds,
            'title'            => trim((string) $title) !== '' ? trim((string) $title) : null,
        ]);
        if (is_string($result)) {
            return $result;
        }

        if (($args['notify'] ?? true) !== false) {
            $this->notifyTest($result);
        }

        return $result;
    }

    // Qué falla en question_ids, o null si vale (o no viene). Un filtro vacío o a false no filtra nada y se admite.
    private function customTestError(array $args, mixed $ids): ?string
    {
        if ($ids === null) {
            return null;
        }
        $mixed = array_filter(
            ['topic_ids', 'block_ids', 'only_failed', 'balanced', 'question_count'],
            static fn (string $key) => ! in_array($args[$key] ?? null, [null, false, []], true),
        );
        if ($mixed !== []) {
            return 'question_ids no se puede combinar con ' . implode(', ', $mixed) . ': el test lleva exactamente esas preguntas.';
        }
        if (! is_array($ids) || ! array_is_list($ids) || array_filter($ids, static fn ($id) => ! is_int($id)) !== []) {
            return 'question_ids tiene que ser una lista de números enteros.';
        }
        if ($ids === [] || count($ids) > TestService::MAX_CUSTOM_QUESTIONS) {
            return 'question_ids tiene que llevar entre 1 y ' . TestService::MAX_CUSTOM_QUESTIONS . ' preguntas.';
        }
        $repeated = array_keys(array_filter(array_count_values($ids), static fn (int $n) => $n > 1));

        return $repeated === [] ? null : 'question_ids tiene preguntas repetidas: ' . implode(', ', $repeated) . '.';
    }

    private function titleError(mixed $title): ?string
    {
        return match (true) {
            $title === null                                  => null,
            ! is_string($title)                              => 'title tiene que ser un texto.',
            mb_strlen(trim($title)) > TestService::MAX_TITLE => 'title puede tener como mucho ' . TestService::MAX_TITLE . ' caracteres.',
            default                                          => null,
        };
    }

    // Oppy avisa en la app de que hay un test preparado, con un botón para empezarlo
    private function notifyTest(array $test): void
    {
        $minutes = (int) ($test['duration_minutes'] ?? 0);
        (new OppyNoteModel())->add(
            $this->userId,
            $this->connectionName,
            OppyNoteModel::TEST_READY_TITLE,
            (isset($test['title']) ? "«{$test['title']}»: " : '') . sprintf('%d preguntas%s. ¡A por ello!', $test['question_count'], $minutes > 0 ? " en {$minutes} minutos" : ', sin límite de tiempo'),
            [],
            (int) $test['test_id'],
        );
    }

    private function addQuestions(array $args): array|string
    {
        $questionsService = service('questions');
        $topicId          = $questionsService->nullableId($args['topic_id'] ?? null);
        $blockId          = $questionsService->nullableId($args['block_id'] ?? null);
        if (($error = $questionsService->validateLinks($this->userId, $topicId, $blockId)) !== null) {
            return $error . '. Consulta list_topics.';
        }
        // Las preguntas sin tema ni bloque se quedan en la prueba tipo test principal
        $examId = $topicId === null && $blockId === null
            ? (service('process')->defaultExam($this->userId, ProcessService::TEST_TYPES)['id'] ?? null)
            : null;

        $source = trim((string) ($args['source'] ?? ''));
        $items  = (array) ($args['questions'] ?? []);
        if (count($items) > 200) {
            return 'Máximo 200 preguntas por llamada; envíalas en varios lotes.';
        }

        $questions = [];
        foreach ($items as $item) {
            $item        = (array) $item;
            $explanation = trim((string) ($item['explanation'] ?? ''));
            if ($source !== '') {
                $explanation = trim($explanation . "\n\nFuente: " . mb_substr($source, 0, 300));
            }
            $questions[] = [
                // Sin numeración inicial ("12. ") ni letras en las opciones ("a) ")
                'statement'   => preg_replace('/^\s*\d+\s*[\.\)\-:]\s*/u', '', trim((string) ($item['statement'] ?? ''))) ?? '',
                'explanation' => $explanation,
                'options'     => array_map(static fn ($o) => [
                    'text'       => preg_replace('/^\s*[a-jA-J]\s*[\)\.\-:]\s+/u', '', trim((string) (((array) $o)['text'] ?? ''))) ?? '',
                    'is_correct' => ! empty(((array) $o)['is_correct']),
                ], (array) ($item['options'] ?? [])),
            ];
        }

        $result = $questionsService->import(
            $this->userId,
            $questions,
            ['topic_id' => $topicId, 'category_id' => $blockId, 'exam_id' => $examId],
            true,
        );
        if (is_string($result)) {
            return $result;
        }

        return [
            'added'      => $result['imported'],
            'duplicates' => $result['skipped'],
            'topic_id'   => $topicId,
            'block_id'   => $blockId,
            'total_in_bank' => (int) db_connect()->table('questions')->where('user_id', $this->userId)->countAllResults(),
        ];
    }

    private function listQuestions(array $args): array|string
    {
        $questionsService = service('questions');
        $topicId          = $questionsService->nullableId($args['topic_id'] ?? null);
        $blockId          = $questionsService->nullableId($args['block_id'] ?? null);
        if (($error = $questionsService->validateLinks($this->userId, $topicId, $blockId)) !== null) {
            return $error . '. Consulta list_topics.';
        }
        $withoutTopic = ! empty($args['without_topic']);
        if ($withoutTopic && $topicId !== null) {
            return 'Usa topic_id o without_topic, no los dos.';
        }
        $status = $args['explanation_status'] ?? 'all';
        if (! in_array($status, self::EXPLANATION_STATUSES, true)) {
            return 'explanation_status debe ser ' . implode(', ', self::EXPLANATION_STATUSES) . '.';
        }
        // Un cursor no válido es un error: empezar de cero en silencio repetiría preguntas
        $cursor = filter_var($args['cursor'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($cursor === false) {
            return 'cursor no es válido: usa el next_cursor de la llamada anterior.';
        }

        $filters = [
            'topic_id'           => $topicId,
            'block_id'           => $blockId,
            'without_topic'      => $withoutTopic,
            'explanation_status' => $status,
            'search'             => $args['search'] ?? '',
        ];
        $limit = $this->intArg($args, 'limit', 50, 1, 200);
        $model = new QuestionModel();
        $rows  = $model->pageForUser($this->userId, $filters, $limit + 1, $cursor);   // una de más para saber si hay otra página
        $more  = count($rows) > $limit;
        $rows  = array_slice($rows, 0, $limit);

        return [
            'questions' => array_map(static fn (array $q) => [
                'question_id'  => (int) $q['id'],
                'statement'    => $q['statement'],
                'topic_id'     => $q['topic_id'] !== null ? (int) $q['topic_id'] : null,
                'topic_number' => $q['topic_number'] !== null ? (int) $q['topic_number'] : null,
                'block_id'     => $q['block_id'] !== null ? (int) $q['block_id'] : null,
                'explanation'  => $q['explanation'],
                'options'      => array_map(static fn (array $o) => [
                    'option_id'  => (int) $o['id'],
                    'text'       => $o['text'],
                    'is_correct' => (int) $o['is_correct'] === 1,
                ], $q['options']),
            ], $rows),
            'total'       => $model->countForList($this->userId, $filters),
            'next_cursor' => $more ? (int) $rows[$limit - 1]['id'] : null,
        ];
    }

    private function updateQuestions(array $args): array|string
    {
        $result = service('questions')->updateQuestions($this->userId, (array) ($args['questions'] ?? []));
        if (is_string($result)) {
            return $result . '.';
        }

        return ['updated_count' => count($result['updated_ids']), ...$result];
    }

    private function intArg(array $args, string $key, int $default, int $min, int $max): int
    {
        if (! isset($args[$key]) || ! is_numeric($args[$key])) {
            return $default;
        }

        return max($min, min($max, (int) $args[$key]));
    }

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
