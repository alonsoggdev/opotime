<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\UserPreferenceModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class PreferenceController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/preferences — todas las preferencias del usuario
    public function index(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $prefs  = (new UserPreferenceModel())->getForUser($userId);

        return $this->respond(['preferences' => $prefs]);
    }

    // PUT /api/preferences/:key — crea o actualiza una preferencia
    public function update(string $key): ResponseInterface
    {
        $user  = $this->request->user;
        $data  = $this->payload();

        if (! isset($data['value'])) {
            return $this->fail('Se requiere el campo value');
        }

        $value = (string) $data['value'];

        (new UserPreferenceModel())->upsert((int) $user['id'], $key, $value);

        return $this->respond(['key' => $key, 'value' => $value]);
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
