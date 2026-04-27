<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ExamModel;
use App\Models\UserExamModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ExamController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/exams — exámenes del usuario autenticado
    public function index(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $exams  = (new UserExamModel())->findForUser($userId);

        return $this->respond([
            'exams' => $exams,
            'total' => count($exams),
        ]);
    }

    // POST /api/exams — crea un examen, lo vincula al usuario y asigna sus temas huérfanos
    public function create(): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        if (! $this->validateData($data, [
            'name'              => 'required|max_length[255]',
            'exam_date'         => 'permit_empty|valid_date[Y-m-d]',
            'topics_per_draw'   => 'permit_empty|integer|greater_than[0]',
            'topics_to_develop' => 'permit_empty|integer|greater_than[0]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $now = date('Y-m-d H:i:s');

        $examModel = new ExamModel();
        $examModel->insert([
            'name'              => trim((string) $data['name']),
            'description'       => $data['description'] ?? null,
            'exam_date'         => ($data['exam_date'] ?? '') ?: null,
            'topics_per_draw'   => ($data['topics_per_draw'] ?? '') !== '' ? (int) $data['topics_per_draw'] : null,
            'topics_to_develop' => ($data['topics_to_develop'] ?? '') !== '' ? (int) $data['topics_to_develop'] : null,
            'is_active'         => 1,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $examId = (int) $examModel->getInsertID();

        (new UserExamModel())->insert([
            'user_id'    => $userId,
            'exam_id'    => $examId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Asigna al nuevo examen todos los temas del usuario que aún no tienen exam_id
        db_connect()->query(
            'UPDATE topics SET exam_id = ?, updated_at = ?
             WHERE exam_id IS NULL
               AND id IN (SELECT topic_id FROM user_topics WHERE user_id = ?)',
            [$examId, $now, $userId],
        );

        return $this->respondCreated(['exam' => $examModel->find($examId)]);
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
