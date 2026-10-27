<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\OposicionModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class OposicionController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/oposiciones
    public function index(): ResponseInterface
    {
        $oposiciones = (new OposicionModel())->findAllOrdered();

        return $this->respond([
            'oposiciones' => $oposiciones,
            'total'       => count($oposiciones),
        ]);
    }

    // GET /api/oposiciones/search?q=...
    public function search(): ResponseInterface
    {
        $q       = trim((string) ($this->request->getGet('q') ?? ''));
        $results = (new OposicionModel())->searchSimilar($q);

        return $this->respond(['oposiciones' => $results]);
    }

    // POST /api/oposiciones
    public function create(): ResponseInterface
    {
        $data = $this->payload();

        if (! $this->validateData($data, ['name' => 'required|max_length[255]'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $name  = trim((string) $data['name']);
        $model = new OposicionModel();
        $now   = date('Y-m-d H:i:s');

        $existing = $model->where('name', $name)->first();
        if ($existing !== null) {
            return $this->respond(['oposicion' => $existing], 200);
        }

        $model->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);

        return $this->respondCreated(['oposicion' => $model->find((int) $model->getInsertID())]);
    }

    // GET /api/oposiciones/:id/suggested-topics
    public function suggestedTopics(int $id): ResponseInterface
    {
        $currentUserId = (int) $this->request->user['id'];

        $oposicion = (new OposicionModel())->find($id);
        if ($oposicion === null) {
            return $this->failNotFound('Oposición no encontrada');
        }

        $topics = (new OposicionModel())->suggestedTopicsForUser($id, $currentUserId);

        return $this->respond(['topics' => $topics]);
    }

    // GET /api/oposiciones/:id/suggested-process — pruebas habituales de esta oposición con sus temas
    public function suggestedProcess(int $id): ResponseInterface
    {
        if ((new OposicionModel())->find($id) === null) {
            return $this->failNotFound('Oposición no encontrada');
        }

        $pruebas = (new OposicionModel())->suggestedProcessForUser($id, (int) $this->request->user['id']);

        return $this->respond(['pruebas' => $pruebas]);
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
