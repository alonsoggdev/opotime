<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Flujo completo: un asistente de IA se registra por OAuth, el usuario lo aprueba en la app,
 * el asistente consulta los fallos por MCP y deja un mensaje que Oppy muestra.
 *
 * @internal
 */
final class OppyMcpTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private int $userId;
    private string $appToken;
    private array $topicIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'email'      => 'oppy@example.com',
            'password'   => '',
            'role_id'    => (int) $this->db->table('roles')->where('name', 'user')->get()->getRow()?->id
                ?: (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => $now,
        ]);
        $this->userId = (int) $this->db->insertID();

        $this->appToken = bin2hex(random_bytes(16));
        $this->db->table('user_tokens')->insert([
            'user_id'    => $this->userId,
            'token'      => $this->appToken,
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
            'created_at' => $now,
        ]);

        // Dos temas: el 1 se falla mucho, el 2 se acierta
        foreach ([[1, 'Constitución'], [2, 'Procedimiento administrativo']] as [$number, $title]) {
            $this->db->table('topics')->insert([
                'title' => $title, 'topic_number' => $number, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $topicId = (int) $this->db->insertID();
            $this->db->table('user_topics')->insert([
                'user_id' => $this->userId, 'topic_id' => $topicId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->topicIds[$number] = $topicId;
        }

        // 2 tests corregidos: en ambos se fallan las preguntas del tema 1
        $questions = [];
        foreach ([1, 1, 1, 2, 2, 2] as $i => $number) {
            $this->db->table('questions')->insert([
                'user_id' => $this->userId, 'statement' => "Pregunta {$i}", 'topic_id' => $this->topicIds[$number],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $questions[] = [(int) $this->db->insertID(), $number];
        }

        foreach (['-2 days', '-1 day'] as $when) {
            $date = date('Y-m-d H:i:s', strtotime($when));
            $this->db->table('test_attempts')->insert([
                'user_id' => $this->userId, 'mode' => 'full', 'question_count' => 6, 'penalty' => 0,
                'status' => 'completed', 'correct_count' => 3, 'wrong_count' => 2, 'blank_count' => 1, 'score' => 5,
                'started_at' => $date, 'completed_at' => $date, 'created_at' => $date, 'updated_at' => $date,
            ]);
            $attemptId = (int) $this->db->insertID();
            foreach ($questions as $pos => [$qid, $number]) {
                $this->db->table('test_attempt_answers')->insert([
                    'test_attempt_id' => $attemptId, 'question_id' => $qid, 'position' => $pos + 1,
                    'result' => $number === 1 ? ($pos === 0 ? 'blank' : 'wrong') : 'correct', 'created_at' => $date,
                ]);
            }
        }
    }

    public function testWeakTopicsAndTestInsights(): void
    {
        $insights = service('studyInsights', false);

        $weak = $insights->weakTopics($this->userId);
        $this->assertSame($this->topicIds[1], $weak[0]['topic_id']);
        $this->assertSame(0.0, (float) $weak[0]['accuracy']);
        $this->assertSame(100.0, (float) $weak[1]['accuracy']);

        $failed = $insights->mostFailedQuestions($this->userId, 10);
        $this->assertCount(3, $failed);
        $this->assertSame(2, $failed[0]['times_failed']);

        $test = $insights->testInsights($this->userId, (int) $insights->lastCompletedTestId($this->userId));
        $this->assertSame($this->topicIds[1], $test['topics'][0]['topic_id']);
        $this->assertSame(3, $test['topics'][0]['failed']);
        $this->assertCount(3, $test['repeated_failures']);
        $this->assertSame([$this->topicIds[1]], $test['suggested_topic_ids']);
        $this->assertStringContainsString('T1 · Constitución', implode(' ', $test['tips']));
    }

    public function testMcpRequiresToken(): void
    {
        $response = $this->withBodyFormat('json')->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

        $response->assertStatus(401);
        $this->assertStringContainsString('resource_metadata=', $response->response()->getHeaderLine('WWW-Authenticate'));
    }

    public function testOAuthFlowAndMcpTools(): void
    {
        // 1. Registro dinámico del asistente
        $register = $this->withBodyFormat('json')->post('oauth/register', [
            'client_name'                => 'Claude',
            'redirect_uris'              => ['https://claude.ai/api/mcp/auth_callback'],
            'token_endpoint_auth_method' => 'none',
        ]);
        $register->assertStatus(201);
        $clientId = json_decode($register->getJSON(), true)['client_id'];

        // 2. El usuario aprueba en la app (con PKCE)
        $verifier  = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params    = [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz',
        ];

        $authorize = $this->get('oauth/authorize?' . http_build_query($params));
        $authorize->assertRedirect();
        $this->assertStringContainsString('/oauth/authorize?', $authorize->getRedirectUrl());

        $consent = $this->withHeaders(['Authorization' => 'Bearer ' . $this->appToken])
            ->withBodyFormat('json')
            ->post('api/oauth/authorize', [...$params, 'approve' => true]);
        $consent->assertOK();
        parse_str((string) parse_url(json_decode($consent->getJSON(), true)['redirect_url'], PHP_URL_QUERY), $query);
        $this->assertSame('xyz', $query['state']);

        // 3. Canje del código (un PKCE incorrecto falla; el bueno, una sola vez)
        $tokenParams = [
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'redirect_uri' => $params['redirect_uri'], 'code_verifier' => str_repeat('a', 43),
        ];
        $this->withHeaders([])->post('oauth/token', $tokenParams)->assertStatus(400);

        $tokenParams['code_verifier'] = $verifier;
        $token = $this->post('oauth/token', $tokenParams);
        $token->assertOK();
        $tokens = json_decode($token->getJSON(), true);
        $this->assertSame('Bearer', $tokens['token_type']);
        $this->post('oauth/token', $tokenParams)->assertStatus(400);

        // 4. MCP con el token
        $mcp = fn (array $msg) => json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $tokens['access_token']])
            ->withBodyFormat('json')->post('mcp', ['jsonrpc' => '2.0', ...$msg])->getJSON(), true);

        $init = $mcp(['id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']]);
        $this->assertSame('2025-06-18', $init['result']['protocolVersion']);

        $tools = array_column($mcp(['id' => 2, 'method' => 'tools/list'])['result']['tools'], 'name');
        $this->assertContains('get_test_analysis', $tools);
        $this->assertContains('send_oppy_message', $tools);

        $session = $mcp(['id' => 30, 'method' => 'tools/call', 'params' => ['name' => 'get_daily_session']]);
        $this->assertSame(date('Y-m-d'), $session['result']['structuredContent']['date']);

        $analysis = $mcp(['id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'get_test_analysis']]);
        $this->assertSame($this->topicIds[1], $analysis['result']['structuredContent']['topics'][0]['topic_id']);

        $sent = $mcp(['id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'send_oppy_message', 'arguments' => [
            'message' => 'Repasa el tema 1, que se te resiste.', 'topic_ids' => [$this->topicIds[1], 999999],
        ]]]);
        $this->assertTrue($sent['result']['structuredContent']['sent']);
        $this->assertSame([$this->topicIds[1]], $sent['result']['structuredContent']['topic_ids']);

        // 5. Oppy lo muestra en la app, firmado por el asistente
        $oppy = json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->appToken])->get('api/oppy')->getJSON(), true);
        $this->assertSame('Claude', $oppy['notes'][0]['author']);
        $this->assertSame(1, $oppy['mcp']['connections']);

        // 6. El refresco rota el token y el anterior deja de valer
        $refreshed = $this->withHeaders([])->post('oauth/token', [
            'grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId,
        ]);
        $refreshed->assertOK();
        $this->withHeaders(['Authorization' => 'Bearer ' . $tokens['access_token']])
            ->withBodyFormat('json')->post('mcp', ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'ping'])->assertStatus(401);
    }

    public function testRejectsUnknownRedirectUri(): void
    {
        $register = $this->withBodyFormat('json')->post('oauth/register', [
            'client_name' => 'Otro', 'redirect_uris' => ['https://example.com/cb'],
        ]);
        $clientId = json_decode($register->getJSON(), true)['client_id'];

        $this->get('oauth/authorize?' . http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'https://evil.example/cb',
            'code_challenge' => 'x', 'code_challenge_method' => 'S256',
        ]))->assertStatus(400);

        $this->withBodyFormat('json')->post('oauth/register', [
            'client_name' => 'Inseguro', 'redirect_uris' => ['http://example.com/cb'],
        ])->assertStatus(400);
    }

    public function testPersonalTokenAndRevoke(): void
    {
        $created = json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->appToken])
            ->withBodyFormat('json')->post('api/mcp/tokens', ['name' => 'Claude Code'])->getJSON(), true);
        $this->assertStringStartsWith('opo_pat_', $created['token']);

        $ping = fn () => $this->withHeaders(['Authorization' => 'Bearer ' . $created['token']])
            ->withBodyFormat('json')->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);
        $ping()->assertOK();

        $this->withHeaders(['Authorization' => 'Bearer ' . $this->appToken])->delete('api/mcp/connections/' . $created['id'])->assertOK();
        $ping()->assertStatus(401);
    }

    public function testAiKeyIsStoredEncryptedAndNeverReturned(): void
    {
        config('Encryption')->key = random_bytes(32);
        $auth = ['Authorization' => 'Bearer ' . $this->appToken];

        $this->withHeaders($auth)->withBodyFormat('json')
            ->put('api/oppy/ai', ['provider' => 'anthropic'])->assertStatus(400);

        $key   = 'sk-ant-api03-' . str_repeat('x', 40) . 'ABCD';
        $saved = $this->withHeaders($auth)->withBodyFormat('json')->put('api/oppy/ai', ['provider' => 'anthropic', 'api_key' => $key]);
        $saved->assertOK();
        $this->assertStringNotContainsString($key, $saved->getJSON());
        $this->assertSame('…ABCD', json_decode($saved->getJSON(), true)['key_hint']);
        $this->assertSame('claude-opus-5-5', json_decode($saved->getJSON(), true)['model']);

        $row = $this->db->table('user_ai_settings')->where('user_id', $this->userId)->get()->getRowArray();
        $this->assertStringNotContainsString($key, $row['api_key_encrypted']);
        $this->assertSame($key, service('encrypter', null, false)->decrypt(base64_decode($row['api_key_encrypted'])));

        // Cambiar de modelo sin volver a pegar la clave la conserva
        $this->withHeaders($auth)->withBodyFormat('json')
            ->put('api/oppy/ai', ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'])->assertOK();
        $this->assertSame($row['api_key_encrypted'], $this->db->table('user_ai_settings')->get()->getRow()->api_key_encrypted);

        $this->withHeaders($auth)->delete('api/oppy/ai')->assertOK();
        $this->assertSame(0, $this->db->table('user_ai_settings')->countAllResults());
    }

    // Claude y ChatGPT envían /oauth/token como formulario (RFC 6749), no como JSON
    public function testTokenEndpointAcceptsRealFormUrlencodedBody(): void
    {
        $register = $this->withBodyFormat('json')->post('oauth/register', [
            'client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'], 'token_endpoint_auth_method' => 'none',
        ]);
        $clientId = json_decode($register->getJSON(), true)['client_id'];

        $verifier  = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params    = [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's1',
        ];
        $consent = $this->withHeaders(['Authorization' => 'Bearer ' . $this->appToken])
            ->withBodyFormat('json')->post('api/oauth/authorize', [...$params, 'approve' => true]);
        parse_str((string) parse_url(json_decode($consent->getJSON(), true)['redirect_url'], PHP_URL_QUERY), $query);

        // Cuerpo real application/x-www-form-urlencoded, sin rellenar $_POST
        $form = http_build_query([
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'redirect_uri' => $params['redirect_uri'], 'code_verifier' => $verifier,
            'resource' => 'http://localhost:8080/mcp',
        ]);
        // withBodyFormat('') para no arrastrar el formato JSON de las llamadas anteriores del test
        $token = $this->withBodyFormat('')
            ->withHeaders(['Content-Type' => 'application/x-www-form-urlencoded'])
            ->withBody($form)
            ->post('oauth/token');

        $token->assertOK();
        $tokens = json_decode($token->getJSON(), true);
        $this->assertStringStartsWith('opo_at_', $tokens['access_token']);

        $refresh = $this->withHeaders(['Content-Type' => 'application/x-www-form-urlencoded'])
            ->withBody(http_build_query(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId]))
            ->post('oauth/token');
        $refresh->assertOK();
    }

    // Un error inesperado en el chat no puede acabar en un 500 sin explicación
    public function testChatUnexpectedErrorIsReportedNot500(): void
    {
        $failing = new class () extends \App\Services\AiChatService {
            public function chat(int $userId, array $messages, ?int $testId = null): array|string
            {
                throw new \RuntimeException('algo raro');
            }
        };
        \Config\Services::injectMock('aiChat', $failing);

        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $this->appToken])
            ->withBodyFormat('json')
            ->post('api/oppy/chat', ['messages' => [['role' => 'user', 'content' => 'hola']]]);

        $response->assertStatus(502);
        $this->assertStringContainsString('RuntimeException: algo raro', $response->getJSON());
    }

    private function mcpTool(string $token, string $name, array $args): array
    {
        return json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])
            ->getJSON(), true)['result'];
    }

    // El asistente prepara un simulacro de unos temas o bloques con N preguntas y X minutos
    public function testMcpCreatesPracticeTestByTopicsAndBlocks(): void
    {
        $token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];

        $test = $this->mcpTool($token, 'create_practice_test', [
            'topic_ids' => [$this->topicIds[1]], 'question_count' => 5, 'duration_minutes' => 7,
        ])['structuredContent'];
        $this->assertSame(3, $test['question_count']);   // solo hay 3 preguntas del tema 1
        $this->assertSame(7, $test['duration_minutes']);
        $this->assertStringContainsString('/tests?open=' . $test['test_id'], $test['app_url']);
        $this->assertArrayNotHasKey('questions', $test);   // las preguntas se hacen en la app

        $attempt = $this->db->table('test_attempts')->where('id', $test['test_id'])->get()->getRowArray();
        $this->assertSame('in_progress', $attempt['status']);
        $this->assertSame(7, (int) $attempt['duration_minutes']);

        // Oppy avisa en la app con el test enlazado
        $note = $this->db->table('oppy_notes')->get()->getRowArray();
        $this->assertSame($test['test_id'], (int) $note['test_attempt_id']);

        // Por bloque: el tema 2 está en el bloque B
        $this->db->table('topic_categories')->insert(['name' => 'Bloque B', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        $blockId = (int) $this->db->insertID();
        $this->db->table('topics')->where('id', $this->topicIds[2])->update(['category_id' => $blockId]);

        $byBlock = $this->mcpTool($token, 'create_practice_test', ['block_ids' => [$blockId], 'question_count' => 10, 'notify' => false])['structuredContent'];
        $this->assertSame(3, $byBlock['question_count']);
        $this->assertSame(['Procedimiento administrativo'], $byBlock['topics']);
        $this->assertSame(1, $this->db->table('oppy_notes')->countAllResults());

        $this->assertTrue($this->mcpTool($token, 'create_practice_test', ['topic_ids' => [999999]])['isError']);
    }

    private function questionIds(): array
    {
        return array_map('intval', array_column($this->db->table('questions')->select('id')->where('user_id', $this->userId)->orderBy('id')->get()->getResultArray(), 'id'));
    }

    public function testMcpCreatesTestWithExactQuestions(): void
    {
        $token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
        $now   = date('Y-m-d H:i:s');
        $this->db->table('processes')->insert(['user_id' => $this->userId, 'name' => 'Proceso', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->db->table('exams')->insert([
            'process_id' => (int) $this->db->insertID(), 'name' => 'Test', 'type' => 'test', 'position' => 1, 'is_eliminatory' => 1,
            'test_question_count' => 50, 'test_duration_minutes' => 100, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $all = $this->questionIds();
        $ids = [$all[4], $all[0], $all[2]];

        $response = $this->mcpTool($token, 'create_practice_test', ['question_ids' => $ids, 'title' => '  Plazos del recurso ']);
        $test     = $response['structuredContent'];
        $this->assertSame([3, 6, 'Plazos del recurso'], [$test['question_count'], $test['duration_minutes'], $test['title']]);
        $this->assertArrayNotHasKey('questions', $test);
        $this->assertStringNotContainsString('is_correct', json_encode($response));
        $rows = $this->db->table('test_attempt_answers')->where('test_attempt_id', $test['test_id'])->orderBy('position')->get()->getResultArray();
        $this->assertSame($ids, array_map('intval', array_column($rows, 'question_id')));

        // El nombre se ve en la app y en el aviso de Oppy
        $auth = ['Authorization' => 'Bearer ' . $this->appToken];
        $list = json_decode($this->withHeaders($auth)->get('api/tests')->getJSON(), true)['tests'];
        $this->assertSame('Plazos del recurso', array_column($list, 'title', 'id')[$test['test_id']]);
        $detail = json_decode($this->withHeaders($auth)->get("api/tests/{$test['test_id']}")->getJSON(), true);
        $this->assertSame('Plazos del recurso', $detail['test']['title']);
        $note = $this->db->table('oppy_notes')->get()->getRowArray();
        $this->assertSame('«Plazos del recurso»: 3 preguntas en 6 minutos. ¡A por ello!', $note['body']);
        $this->assertSame($test['test_id'], (int) $note['test_attempt_id']);

        // Sin aviso y con otro tiempo. Los filtros vacíos no cuentan como mezcla
        $other = $this->mcpTool($token, 'create_practice_test', [
            'question_ids' => [$all[1]], 'duration_minutes' => 0, 'notify' => false, 'topic_ids' => [], 'only_failed' => false,
        ])['structuredContent'];
        $this->assertSame([1, null], [$other['question_count'], $other['duration_minutes']]);
        $this->assertSame(1, $this->db->table('oppy_notes')->countAllResults());
    }

    public function testMcpRejectsWrongQuestionIds(): void
    {
        $token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
        $now   = date('Y-m-d H:i:s');
        $own   = $this->questionIds();
        $this->db->table('users')->insert([
            'email' => 'otra@example.com', 'password' => '', 'role_id' => (int) $this->db->table('roles')->get()->getRow()->id, 'created_at' => $now,
        ]);
        $this->db->table('questions')->insert(['user_id' => (int) $this->db->insertID(), 'statement' => 'Ajena', 'created_at' => $now, 'updated_at' => $now]);
        $foreign = (int) $this->db->insertID();
        $before  = $this->db->table('test_attempts')->countAllResults();

        // Inexistentes y ajenas: el mismo mensaje
        $this->assertStringContainsString("no están en su banco: {$foreign}, 999999.", $this->rejected($token, ['question_ids' => [$own[0], $foreign, 999999]]));
        $this->assertStringContainsString("repetidas: {$own[0]}.", $this->rejected($token, ['question_ids' => [$own[0], $own[1], $own[0]]]));
        foreach ([[], range(1, 201)] as $ids) {
            $this->assertStringContainsString('entre 1 y 200', $this->rejected($token, ['question_ids' => $ids]));
        }
        foreach (['1,2', ['1'], [1.5], ['a' => 1]] as $ids) {
            $this->assertStringContainsString('números enteros', $this->rejected($token, ['question_ids' => $ids]));
        }
        foreach ([
            'topic_ids' => [$this->topicIds[1]], 'block_ids' => [1], 'only_failed' => true, 'balanced' => true, 'question_count' => 2,
        ] as $filter => $value) {
            $this->assertStringContainsString("combinar con {$filter}:", $this->rejected($token, ['question_ids' => [$own[0], $own[1]], $filter => $value]));
        }
        $this->assertStringContainsString('120', $this->rejected($token, ['question_ids' => [$own[0]], 'title' => str_repeat('ñ', 121)]));
        $this->assertStringContainsString('texto', $this->rejected($token, ['title' => ['x']]));

        $this->assertSame($before, $this->db->table('test_attempts')->countAllResults());
        $this->assertSame(0, $this->db->table('oppy_notes')->countAllResults());
    }

    private function rejected(string $token, array $args): string
    {
        $result = $this->mcpTool($token, 'create_practice_test', $args);
        $this->assertTrue($result['isError'] ?? false, json_encode($args));

        return $result['content'][0]['text'];
    }

    // El aviso de un test preparado se quita al terminarlo o borrarlo; los demás mensajes siguen
    public function testFinishedTestRemovesItsNotice(): void
    {
        $token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
        $ids   = [];
        foreach ([1, 2] as $number) {
            $ids[] = $this->mcpTool($token, 'create_practice_test', ['topic_ids' => [$this->topicIds[$number]]])['structuredContent']['test_id'];
        }
        $this->mcpTool($token, 'send_oppy_message', ['message' => 'Ojo con los plazos', 'test_id' => $ids[0]]);
        $this->mcpTool($token, 'send_oppy_message', ['message' => 'Sin test']);

        $auth  = ['Authorization' => 'Bearer ' . $this->appToken];
        $notes = fn (): array => array_map(
            static fn ($n) => [$n['title'], $n['test_attempt_id']],
            json_decode($this->withHeaders($auth)->get('api/oppy')->getJSON(), true)['notes'],
        );
        $ready = 'Tienes un test preparado';
        $this->assertSame([[null, null], [null, $ids[0]], [$ready, $ids[1]], [$ready, $ids[0]]], $notes());

        $this->withHeaders($auth)->withBodyFormat('json')->post("api/tests/{$ids[0]}/complete", ['answers' => []])->assertStatus(200);
        $this->assertSame([[null, null], [null, $ids[0]], [$ready, $ids[1]]], $notes());

        // Borrar el test sin hacerlo también quita su aviso
        $this->withHeaders($auth)->delete("api/tests/{$ids[1]}")->assertStatus(200);
        $this->assertSame([[null, null], [null, $ids[0]]], $notes());
    }

    // El título también vale para los tests al azar; sin él, todo queda como antes
    public function testMcpTitleInRandomTests(): void
    {
        $token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
        $title = str_repeat('ñ', 120);
        $named = $this->mcpTool($token, 'create_practice_test', ['topic_ids' => [$this->topicIds[1]], 'title' => $title, 'notify' => false])['structuredContent'];
        $plain = $this->mcpTool($token, 'create_practice_test', ['topic_ids' => [$this->topicIds[1]], 'title' => ' '])['structuredContent'];
        $this->assertArrayNotHasKey('title', $plain);

        $row = fn (array $test) => $this->db->table('test_attempts')->where('id', $test['test_id'])->get()->getRowArray();
        $this->assertSame([$title, 'topics'], [$row($named)['title'], $row($named)['mode']]);
        $this->assertSame([null, 'topics'], [$row($plain)['title'], $row($plain)['mode']]);
        $this->assertSame('3 preguntas, sin límite de tiempo. ¡A por ello!', $this->db->table('oppy_notes')->get()->getRow()->body);
    }

    // Preguntas leídas de otra web: se limpian numeración y letras, y no se duplican
    public function testMcpAddsQuestionsWithoutDuplicates(): void
    {
        $token     = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
        $questions = [
            ['statement' => '1. ¿Cuántos artículos tiene la Constitución?', 'explanation' => 'Del 1 al 169.', 'options' => [
                ['text' => 'a) 169', 'is_correct' => true], ['text' => 'b) 150', 'is_correct' => false],
            ]],
            ['statement' => '2) ¿En qué año se aprobó?', 'options' => [
                ['text' => 'A. 1978', 'is_correct' => true], ['text' => 'B. 1980', 'is_correct' => false],
            ]],
        ];

        $added = $this->mcpTool($token, 'add_questions', [
            'topic_id' => $this->topicIds[1], 'source' => 'https://ejemplo.test/test-5', 'questions' => $questions,
        ])['structuredContent'];
        $this->assertSame(2, $added['added']);
        $this->assertSame(0, $added['duplicates']);

        $row = $this->db->table('questions')->where('statement', '¿Cuántos artículos tiene la Constitución?')->get()->getRowArray();
        $this->assertSame($this->topicIds[1], (int) $row['topic_id']);
        $this->assertSame("Del 1 al 169.\n\nFuente: https://ejemplo.test/test-5", $row['explanation']);   // la fuente, detrás
        $options = $this->db->table('question_options')->where('question_id', $row['id'])->orderBy('position')->get()->getResultArray();
        $this->assertSame(['169', '150'], array_column($options, 'text'));
        $this->assertSame('1', (string) $options[0]['is_correct']);

        // Repetir la importación no duplica
        $again = $this->mcpTool($token, 'add_questions', ['topic_id' => $this->topicIds[1], 'questions' => $questions])['structuredContent'];
        $this->assertSame(0, $again['added']);
        $this->assertSame(2, $again['duplicates']);

        // Sin respuesta correcta o con un tema ajeno, error y no se inserta nada
        $before = $this->db->table('questions')->countAllResults();
        $this->assertTrue($this->mcpTool($token, 'add_questions', ['questions' => [
            ['statement' => 'Sin correcta', 'options' => [['text' => 'x', 'is_correct' => false], ['text' => 'y', 'is_correct' => false]]],
        ]])['isError']);
        $this->assertTrue($this->mcpTool($token, 'add_questions', ['topic_id' => 999999, 'questions' => $questions])['isError']);
        $this->assertSame($before, $this->db->table('questions')->countAllResults());
    }
}
