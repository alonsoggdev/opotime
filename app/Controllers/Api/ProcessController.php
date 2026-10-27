<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ProcessModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Proceso de oposición activo del usuario. Sus pruebas se gestionan en ExamController.
class ProcessController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/process — proceso activo con sus pruebas (process null si aún no tiene)
    public function show(): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $process = service('process')->activeProcess($userId);

        return $this->respond([
            'process' => $process,
            'exams'   => $process ? service('process')->examsForProcess((int) $process['id']) : [],
        ]);
    }

    // PUT /api/process — { name?, finished?: bool }. Terminar el proceso es siempre una acción manual.
    public function update(): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $data    = $this->payload();
        $process = service('process')->activeProcess($userId);

        if ($process === null) {
            return $this->failNotFound('No tienes ningún proceso activo');
        }

        if (! $this->validateData($data, ['name' => 'permit_empty|max_length[255]'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $now    = date('Y-m-d H:i:s');
        $update = ['updated_at' => $now];

        if (! empty($data['name'])) {
            $update['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('finished', $data)) {
            $update['finished_at'] = filter_var($data['finished'], FILTER_VALIDATE_BOOLEAN) ? $now : null;
        }

        $model = new ProcessModel();
        $model->update((int) $process['id'], $update);

        return $this->respond(['process' => $model->find((int) $process['id'])]);
    }

    // POST /api/processes — { name? } nueva convocatoria a partir del proceso activo (ver ProcessService)
    public function create(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, ['name' => 'permit_empty|max_length[255]'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $process = service('process')->startNewProcess($userId, trim((string) ($data['name'] ?? '')) ?: null);

        return $this->respondCreated([
            'process' => $process,
            'exams'   => service('process')->examsForProcess((int) $process['id']),
        ]);
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        if (is_array($json)) {
            return $json;
        }

        $raw = $this->request->getRawInput();

        return is_array($raw) ? $raw : [];
    }
}
