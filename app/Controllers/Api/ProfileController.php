<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ProfileController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    public function changePassword(): ResponseInterface
    {
        $user = $this->request->user;

        if ($user === null) {
            return $this->failUnauthorized('Unauthorized');
        }

        $payload = $this->payload();
        $currentPassword = (string) ($payload['current_password'] ?? '');
        $newPassword     = (string) ($payload['new_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '') {
            return $this->failValidationErrors(['message' => 'Se requieren la contraseña actual y la nueva.']);
        }

        if (strlen($newPassword) < 8) {
            return $this->failValidationErrors(['message' => 'La nueva contraseña debe tener al menos 8 caracteres.']);
        }

        $userModel = new UserModel();
        $fresh     = $userModel->find((int) $user['id']);

        if ($fresh === null) {
            return $this->failNotFound('User not found');
        }

        if (! password_verify($currentPassword, (string) $fresh['password'])) {
            return $this->fail('La contraseña actual no es correcta.', 422);
        }

        $userModel->update((int) $user['id'], [
            'password' => password_hash($newPassword, PASSWORD_DEFAULT),
        ]);

        return $this->respond(['message' => 'Contraseña actualizada correctamente.']);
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
