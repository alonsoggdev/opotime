<?php

declare(strict_types=1);

namespace App\Libraries\Mcp;

use App\Models\OppyNoteModel;
use App\Models\UserTopicModel;
use App\Services\StudyInsightsService;

// Servidor MCP (Model Context Protocol) de OpoTime, transporte "Streamable HTTP" sin SSE:
// cada POST lleva un mensaje JSON-RPC 2.0 (o un lote) y se responde con JSON.
//
// Herramientas: solo leen los datos de estudio del usuario autenticado, salvo send_oppy_message,
// que deja un mensaje para que Oppy lo muestre en la app.
class McpServer
{
    public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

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
            'capabilities'    => ['tools' => ['listChanged' => false]],
            'serverInfo'      => ['name' => 'opotime', 'title' => 'OpoTime', 'version' => '1.0.0'],
            'instructions'    => 'Datos de estudio de un opositor en OpoTime: sus tests corregidos, los temas y preguntas en '
                . 'los que más falla y su temario. Úsalos para guiarle como un tutor: explica sus fallos, propón qué '
                . 'repasar y, cuando tengas una recomendación concreta, déjasela con send_oppy_message para que '
                . 'Oppy, la mascota de la app, se la muestre. Responde en español.',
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
                'description' => 'Temas del opositor con su número, título, bloque, estado de estudio y próxima fecha de repaso.',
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
            'list_topics'               => ['topics' => $this->topics()],
            'send_oppy_message'         => $this->sendOppyMessage($args),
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
        return array_map(static fn (array $t) => [
            'topic_id'       => (int) $t['topic_id'],
            'topic_number'   => $t['topic_number'] !== null ? (int) $t['topic_number'] : null,
            'title'          => $t['title'],
            'block'          => $t['category'],
            'status'         => $t['status'],
            'study_count'    => (int) $t['study_count'],
            'last_studied_at' => $t['last_studied_at'],
            'next_review_at' => $t['next_review_at'],
        ], (new UserTopicModel())->findForUser($this->userId));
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
