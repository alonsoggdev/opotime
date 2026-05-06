<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\TopicCategoryModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class TopicCategoryController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/topic-categories — lista todos los bloques
    public function index(): ResponseInterface
    {
        $categories = (new TopicCategoryModel())->findAllOrdered();

        return $this->respond([
            'categories' => $categories,
            'total'      => count($categories),
        ]);
    }

    // POST /api/topic-categories — crea un bloque (o devuelve el existente)
    public function create(): ResponseInterface
    {
        $data = $this->payload();

        if (! $this->validateData($data, ['name' => 'required|max_length[100]'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $category = (new TopicCategoryModel())->findOrCreateByName(trim((string) $data['name']));

        return $this->respondCreated(['category' => $category]);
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
