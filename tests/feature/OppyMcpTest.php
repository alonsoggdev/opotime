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
}
