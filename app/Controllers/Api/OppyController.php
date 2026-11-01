<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\OppyNoteModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Oppy, la mascota que guía el estudio: consejos a partir de los tests, mensajes que deja el
// asistente de IA del usuario (vía MCP) y chat opcional con la clave de API propia del usuario.
class OppyController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/oppy — resumen, consejos, mensajes y estado de la IA
    public function index(): ResponseInterface
    {
        $userId = $this->userId();

        return $this->respond([
            'overview' => service('studyInsights')->overview($userId),
            'notes'    => (new OppyNoteModel())->findForUser($userId, 20),
            'ai'       => service('aiChat')->publicSettings($userId),
            'mcp'      => [
                'url'         => service('oauth')->mcpUrl(),
                'connections' => count(service('oauth')->connections($userId)),
            ],
        ]);
    }

    // GET /api/tests/:id/insights — lo que Oppy tiene que decir de un test corregido
    public function testInsights(int $id): ResponseInterface
    {
        $insights = service('studyInsights')->testInsights($this->userId(), $id);

        return $insights === null
            ? $this->failNotFound('Test no encontrado o sin corregir')
            : $this->respond($insights);
    }

    // POST /api/oppy/notes/read — marca como leídos todos los mensajes (o los ids indicados)
    public function markRead(): ResponseInterface
    {
        $ids     = array_map('intval', (array) ($this->payload()['ids'] ?? []));
        $builder = db_connect()->table('oppy_notes')->where('user_id', $this->userId())->where('read_at', null);
        if ($ids !== []) {
            $builder->whereIn('id', $ids);
        }
        $builder->update(['read_at' => date('Y-m-d H:i:s')]);

        return $this->respond(['ok' => true]);
    }

    // DELETE /api/oppy/notes/:id
    public function deleteNote(int $id): ResponseInterface
    {
        $model = new OppyNoteModel();
        if ($model->findOwned($this->userId(), $id) === null) {
            return $this->failNotFound('Mensaje no encontrado');
        }
        $model->delete($id);

        return $this->respondDeleted(['deleted' => true]);
    }

    // GET /api/oppy/ai
    public function aiSettings(): ResponseInterface
    {
        return $this->respond(service('aiChat')->publicSettings($this->userId()));
    }

    // PUT /api/oppy/ai — { provider, model?, api_key? } (sin api_key se conserva la guardada)
    public function saveAiSettings(): ResponseInterface
    {
        $data  = $this->payload();
        $error = service('aiChat')->saveSettings(
            $this->userId(),
            (string) ($data['provider'] ?? ''),
            isset($data['model']) ? (string) $data['model'] : null,
            isset($data['api_key']) ? (string) $data['api_key'] : null,
        );

        return $error !== null
            ? $this->fail($error)
            : $this->respond(service('aiChat')->publicSettings($this->userId()));
    }

    // DELETE /api/oppy/ai — borra la clave guardada
    public function deleteAiSettings(): ResponseInterface
    {
        service('aiChat')->deleteSettings($this->userId());

        return $this->respondDeleted(['deleted' => true]);
    }

    // POST /api/oppy/chat — { messages: [{role, content}], test_id? }
    public function chat(): ResponseInterface
    {
        // La respuesta del modelo puede tardar más que el límite por defecto de PHP (30 s en Apache)
        if (function_exists('set_time_limit')) {
            @set_time_limit(150);
        }

        $data = $this->payload();

        try {
            $result = service('aiChat')->chat(
                $this->userId(),
                (array) ($data['messages'] ?? []),
                isset($data['test_id']) && $data['test_id'] !== '' ? (int) $data['test_id'] : null,
            );
        } catch (\Throwable $e) {
            // Nunca un 500 mudo: se registra la causa y se le cuenta al usuario
            log_message('error', 'Oppy chat: {class}: {msg} en {file}:{line}', [
                'class' => $e::class, 'msg' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine(),
            ]);

            return $this->fail('Oppy no ha podido responder (' . (new \ReflectionClass($e))->getShortName() . ': '
                . mb_substr($e->getMessage(), 0, 200) . ')', 502);
        }

        return is_string($result) ? $this->fail($result) : $this->respond($result);
    }

    private function userId(): int
    {
        return (int) $this->request->user['id'];
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : [];
    }
}
