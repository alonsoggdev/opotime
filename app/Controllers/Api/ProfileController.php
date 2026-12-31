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

    public function updateOposicion(): ResponseInterface
    {
        $user    = $this->request->user;
        $payload = $this->payload();

        $oposicionId = array_key_exists('oposicion_id', $payload)
            ? ($payload['oposicion_id'] !== null ? (int) $payload['oposicion_id'] : null)
            : false;

        if ($oposicionId === false) {
            return $this->failValidationErrors(['oposicion_id' => 'El campo oposicion_id es obligatorio.']);
        }

        if ($oposicionId !== null) {
            $exists = db_connect()->query('SELECT id FROM oposiciones WHERE id = ?', [$oposicionId])->getRowArray();
            if ($exists === null) {
                return $this->failNotFound('Oposición no encontrada');
            }
        }

        (new \App\Models\UserModel())->update((int) $user['id'], ['oposicion_id' => $oposicionId]);

        return $this->respond(['message' => 'Oposición actualizada']);
    }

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

    public function resetData(): ResponseInterface
    {
        $user   = $this->request->user;
        $userId = (int) $user['id'];
        $db     = db_connect();

        // Collect IDs before deleting anything
        $topicIds = array_column(
            $db->query('SELECT topic_id FROM user_topics WHERE user_id = ?', [$userId])->getResultArray(),
            'topic_id'
        );
        $examIds = array_column(
            $db->query(
                'SELECT exam_id FROM user_exams WHERE user_id = ?
                 UNION SELECT e.id FROM exams e JOIN processes p ON p.id = e.process_id WHERE p.user_id = ?',
                [$userId, $userId]
            )->getResultArray(),
            'exam_id'
        );
        $mockExamIds = array_column(
            $db->query('SELECT id FROM mock_exams WHERE user_id = ?', [$userId])->getResultArray(),
            'id'
        );

        if ($mockExamIds) {
            $placeholders = implode(',', array_fill(0, count($mockExamIds), '?'));
            $db->query("DELETE FROM mock_exam_results WHERE mock_exam_id IN ($placeholders)", $mockExamIds);
            $db->query("DELETE FROM mock_exam_topics WHERE mock_exam_id IN ($placeholders)", $mockExamIds);
        }

        $db->query('DELETE FROM mock_exams WHERE user_id = ?', [$userId]);
        $db->query('DELETE taa FROM test_attempt_answers taa JOIN test_attempts ta ON ta.id = taa.test_attempt_id WHERE ta.user_id = ?', [$userId]);
        $db->query('DELETE FROM test_attempts WHERE user_id = ?', [$userId]);
        $db->query('DELETE qo FROM question_options qo JOIN questions q ON q.id = qo.question_id WHERE q.user_id = ?', [$userId]);
        $db->query('DELETE FROM questions WHERE user_id = ?', [$userId]);
        $db->query('DELETE FROM note_annexes WHERE user_id = ?', [$userId]);
        $db->query('DELETE FROM topic_reviews WHERE user_id = ?', [$userId]);
        $db->query('DELETE FROM topic_study_marks WHERE user_id = ?', [$userId]);
        $db->query('DELETE FROM study_sessions WHERE user_id = ?', [$userId]);
        $db->query('DELETE FROM user_topics WHERE user_id = ?', [$userId]);

        if ($topicIds) {
            $placeholders = implode(',', array_fill(0, count($topicIds), '?'));
            $db->query("DELETE FROM topics WHERE id IN ($placeholders)", $topicIds);
        }

        $db->query('DELETE FROM user_exams WHERE user_id = ?', [$userId]);

        if ($examIds) {
            $placeholders = implode(',', array_fill(0, count($examIds), '?'));
            $db->query("DELETE FROM exams WHERE id IN ($placeholders)", $examIds);
        }

        $db->query('DELETE FROM processes WHERE user_id = ?', [$userId]);
        $db->query('DELETE FROM user_preferences WHERE user_id = ?', [$userId]);
        (new \App\Models\UserModel())->update($userId, ['oposicion_id' => null]);

        return $this->respond(['message' => 'Datos eliminados correctamente.']);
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
