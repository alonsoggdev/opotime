<?php

declare(strict_types=1);

namespace App\Services;

use Anthropic\Client as AnthropicClient;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

// Chat de Oppy con IA usando la clave de API PROPIA del usuario (opcional).
// Cada usuario paga su propio uso: OpoTime nunca usa una clave suya para esto.
//
// La clave se guarda cifrada (encryption.key) y solo se descifra aquí, para la llamada.
class AiChatService
{
    public const PROVIDERS = ['anthropic', 'openai'];

    public const DEFAULT_MODELS = [
        'anthropic' => 'claude-opus-5-5',
        'openai'    => 'gpt-5-mini',
    ];

    // Mensajes de la conversación que se envían como máximo (los más recientes)
    private const MAX_MESSAGES = 16;

    private const MAX_MESSAGE_CHARS = 4000;

    // ── Ajustes ───────────────────────────────────────────────────────────────

    public function settings(int $userId): ?array
    {
        $row = db_connect()->table('user_ai_settings')->where('user_id', $userId)->get()->getRowArray();

        return $row ?: null;
    }

    // Estado público (sin la clave)
    public function publicSettings(int $userId): array
    {
        $row = $this->settings($userId);

        return [
            'configured'     => $row !== null,
            'provider'       => $row['provider'] ?? null,
            'model'          => $row['model'] ?? null,
            'key_hint'       => $row['key_hint'] ?? null,
            'default_models' => self::DEFAULT_MODELS,
            'available'      => $this->encryptionAvailable(),
        ];
    }

    // Guarda proveedor, modelo y (si llega) una clave nueva. Devuelve null o un mensaje de error.
    public function saveSettings(int $userId, string $provider, ?string $model, ?string $apiKey): ?string
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            return 'Proveedor no válido';
        }
        if (! $this->encryptionAvailable()) {
            return 'El servidor no tiene configurada la clave de cifrado (encryption.key)';
        }

        $model   = trim((string) $model) ?: self::DEFAULT_MODELS[$provider];
        $current = $this->settings($userId);
        $apiKey  = $apiKey !== null ? trim($apiKey) : null;

        if (($apiKey === null || $apiKey === '') && ($current === null || $current['provider'] !== $provider)) {
            return 'Pega tu clave de API';
        }
        if (! preg_match('/^[A-Za-z0-9._:\-]{2,100}$/', $model)) {
            return 'Modelo no válido';
        }

        $now  = date('Y-m-d H:i:s');
        $data = ['provider' => $provider, 'model' => mb_substr($model, 0, 100), 'updated_at' => $now];

        if ($apiKey !== null && $apiKey !== '') {
            if (! preg_match('/^[\x21-\x7E]{20,300}$/', $apiKey)) {
                return 'La clave de API no tiene un formato válido';
            }
            $data['api_key_encrypted'] = base64_encode(service('encrypter')->encrypt($apiKey));
            $data['key_hint']          = '…' . substr($apiKey, -4);
        }

        $db = db_connect();
        if ($current === null) {
            $db->table('user_ai_settings')->insert([...$data, 'user_id' => $userId, 'created_at' => $now]);
        } else {
            $db->table('user_ai_settings')->where('user_id', $userId)->update($data);
        }

        return null;
    }

    public function deleteSettings(int $userId): void
    {
        db_connect()->table('user_ai_settings')->where('user_id', $userId)->delete();
    }

    // ── Chat ──────────────────────────────────────────────────────────────────

    // $messages: [['role' => 'user'|'assistant', 'content' => string], ...] (el último, del usuario)
    // Devuelve ['reply' => string, 'model' => string] o un mensaje de error.
    public function chat(int $userId, array $messages, ?int $testId = null): array|string
    {
        $settings = $this->settings($userId);
        if ($settings === null) {
            return 'Configura tu clave de API en Ajustes para hablar con Oppy.';
        }

        $messages = $this->cleanMessages($messages);
        if ($messages === [] || end($messages)['role'] !== 'user') {
            return 'Escribe un mensaje.';
        }

        try {
            $apiKey = service('encrypter')->decrypt(base64_decode((string) $settings['api_key_encrypted'], true) ?: '');
        } catch (\Throwable) {
            return 'No se ha podido leer tu clave de API. Vuelve a guardarla en Ajustes.';
        }

        $system = $this->systemPrompt($userId, $testId);

        return $settings['provider'] === 'anthropic'
            ? $this->anthropic($apiKey, (string) $settings['model'], $system, $messages)
            : $this->openai($apiKey, (string) $settings['model'], $system, $messages);
    }

    private function anthropic(string $apiKey, string $model, string $system, array $messages): array|string
    {
        $client = new AnthropicClient(apiKey: $apiKey, requestOptions: ['timeout' => 110, 'maxRetries' => 0]);

        // Los modelos de la generación 5 admiten effort; para chat basta con 'low'
        $outputConfig = preg_match('/^claude-(opus|sonnet|haiku|fable)-5/', $model) ? ['effort' => 'low'] : null;

        try {
            // fallbacks "default": si el modelo rechaza la petición, la API la reintenta con el modelo
            // sustituto que tenga configurado; en modelos sin fallbacks, se ignora.
            $message = $client->beta->messages->create(
                maxTokens: 8000,
                messages: $messages,
                model: $model,
                system: $system,
                outputConfig: $outputConfig,
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            return 'Anthropic ha rechazado tu clave de API. Revísala en Ajustes.';
        } catch (RateLimitException) {
            return 'Has alcanzado el límite de uso de tu cuenta de Anthropic. Prueba en un rato.';
        } catch (APIStatusException $e) {
            log_message('warning', 'Oppy Anthropic {status}: {msg}', ['status' => $e->getCode(), 'msg' => $e->getMessage()]);

            return 'Anthropic ha devuelto un error: ' . $this->apiErrorMessage($e->getMessage())
                . '. Revisa que el modelo de Ajustes exista y tu cuenta tenga saldo.';
        } catch (APITimeoutException) {
            return 'Anthropic ha tardado demasiado en responder. Prueba de nuevo o elige un modelo más rápido en Ajustes.';
        } catch (APIConnectionException $e) {
            log_message('warning', 'Oppy Anthropic conexión: {msg}', ['msg' => $e->getMessage()]);

            return 'No se ha podido conectar con Anthropic. Prueba de nuevo.';
        } catch (AnthropicException $e) {
            log_message('error', 'Oppy Anthropic {class}: {msg}', ['class' => $e::class, 'msg' => $e->getMessage()]);

            return 'Error inesperado al hablar con Anthropic: ' . mb_substr($e->getMessage(), 0, 200);
        }

        if ($message->stopReason === 'refusal') {
            return 'El modelo no ha querido responder a eso. Prueba a preguntarlo de otra forma.';
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return trim($text) === '' ? 'El modelo no ha devuelto respuesta.' : ['reply' => trim($text), 'model' => $message->model];
    }

    private function openai(string $apiKey, string $model, string $system, array $messages): array|string
    {
        try {
            $response = service('curlrequest', ['timeout' => 110, 'http_errors' => false], null, null, false)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'headers' => ['Authorization' => 'Bearer ' . $apiKey, 'Content-Type' => 'application/json'],
                    'body'    => json_encode([
                        'model'    => $model,
                        'messages' => [['role' => 'system', 'content' => $system], ...$messages],
                    ]),
                ]);
        } catch (\Throwable) {
            return 'No se ha podido conectar con OpenAI. Prueba de nuevo.';
        }

        $status = $response->getStatusCode();
        $data   = json_decode((string) $response->getBody(), true);

        if ($status === 401 || $status === 403) {
            return 'OpenAI ha rechazado tu clave de API. Revísala en Ajustes.';
        }
        if ($status === 429) {
            return 'Has alcanzado el límite de uso (o el saldo) de tu cuenta de OpenAI.';
        }
        if ($status >= 400) {
            log_message('warning', 'Oppy OpenAI {status}: {body}', ['status' => $status, 'body' => mb_substr((string) $response->getBody(), 0, 500)]);

            return 'OpenAI ha devuelto un error. Revisa que el modelo de Ajustes exista.';
        }

        $text = trim((string) ($data['choices'][0]['message']['content'] ?? ''));

        return $text === '' ? 'El modelo no ha devuelto respuesta.' : ['reply' => $text, 'model' => (string) ($data['model'] ?? $model)];
    }

    // Instrucciones + datos de estudio del usuario. Los datos van como JSON, no como instrucciones.
    private function systemPrompt(int $userId, ?int $testId): string
    {
        $insights = service('studyInsights');
        $context  = ['resumen' => $insights->overview($userId)];
        if ($testId !== null && ($test = $insights->testInsights($userId, $testId)) !== null) {
            $context['test_actual'] = $test;
        }
        $context['preguntas_mas_falladas'] = $insights->mostFailedQuestions($userId, 10);

        return "Eres Oppy, la mascota de OpoTime, una app para preparar oposiciones. Acompañas al opositor como un "
            . "tutor cercano y animado: le ayudas a entender en qué temas y preguntas falla más, le explicas por qué "
            . "una respuesta es la correcta y le propones qué repasar. Responde en español, de tú, con frases cortas "
            . "y sin rodeos. Si te pregunta por contenido legal o del temario, explícalo con rigor y avisa si no estás "
            . "seguro. Usa solo los datos de abajo para hablar de su progreso; no te inventes cifras.\n\n"
            . "Datos de estudio del opositor (JSON):\n"
            . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function cleanMessages(array $messages): array
    {
        $clean = [];
        foreach ($messages as $m) {
            $m       = (array) $m;
            $role    = $m['role'] ?? '';
            $content = trim((string) ($m['content'] ?? ''));
            if (! in_array($role, ['user', 'assistant'], true) || $content === '') {
                continue;
            }
            $clean[] = ['role' => $role, 'content' => mb_substr($content, 0, self::MAX_MESSAGE_CHARS)];
        }
        $clean = array_slice($clean, -self::MAX_MESSAGES);

        // La conversación tiene que empezar por el usuario
        while ($clean !== [] && $clean[0]['role'] !== 'user') {
            array_shift($clean);
        }

        return $clean;
    }

    // Mensaje legible del error de la API (el SDK incluye el JSON de la respuesta)
    private function apiErrorMessage(string $raw): string
    {
        if (preg_match('/"message"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/', $raw, $m)) {
            $raw = stripcslashes($m[1]);
        }

        return mb_substr(trim($raw), 0, 200);
    }

    private function encryptionAvailable(): bool
    {
        return trim((string) config('Encryption')->key) !== '';
    }
}
