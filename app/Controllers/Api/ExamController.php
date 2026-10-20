<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ExamModel;
use App\Models\TopicCategoryModel;
use App\Models\UserExamModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ExamController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // Validación del formato del examen y de la configuración del ejercicio tipo test
    private const FORMAT_RULES = [
        'exam_format'           => 'permit_empty|in_list[desarrollo,test,ambos]',
        'test_question_count'   => 'permit_empty|integer|greater_than[0]|less_than_equal_to[500]',
        'test_options_count'    => 'permit_empty|integer|greater_than_equal_to[2]|less_than_equal_to[10]',
        'test_penalty'          => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[1]',
        'test_duration_minutes' => 'permit_empty|integer|greater_than[0]',
    ];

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
            ...self::FORMAT_RULES,
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $distribution = $this->distributionFields($data);
        if (is_string($distribution)) {
            return $this->fail($distribution);
        }

        $now = date('Y-m-d H:i:s');

        $examModel = new ExamModel();
        $examModel->insert([
            'name'              => trim((string) $data['name']),
            'description'       => $data['description'] ?? null,
            'exam_date'         => ($data['exam_date'] ?? '') ?: null,
            'topics_per_draw'   => ($data['topics_per_draw'] ?? '') !== '' ? (int) $data['topics_per_draw'] : null,
            'topics_to_develop' => ($data['topics_to_develop'] ?? '') !== '' ? (int) $data['topics_to_develop'] : null,
            'exam_format'       => ($data['exam_format'] ?? '') ?: 'desarrollo',
            ...$this->testFields($data),
            ...$distribution,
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

    // PUT /api/exams/:id — actualiza los campos del examen
    public function update(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        $link = (new UserExamModel())->findByUserAndExam($userId, $id);
        if ($link === null) {
            return $this->failNotFound('Examen no encontrado');
        }

        if (! $this->validateData($data, [
            'name'              => 'permit_empty|max_length[255]',
            'exam_date'         => 'permit_empty|valid_date[Y-m-d]',
            'topics_per_draw'   => 'permit_empty|integer|greater_than[0]',
            'topics_to_develop' => 'permit_empty|integer|greater_than[0]',
            ...self::FORMAT_RULES,
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $examModel = new ExamModel();
        $update    = ['updated_at' => date('Y-m-d H:i:s')];

        if (! empty($data['name'])) {
            $update['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('exam_date', $data)) {
            $update['exam_date'] = ($data['exam_date'] ?? '') ?: null;
        }
        if (array_key_exists('topics_per_draw', $data)) {
            $update['topics_per_draw'] = ($data['topics_per_draw'] !== null && $data['topics_per_draw'] !== '')
                ? (int) $data['topics_per_draw']
                : null;
        }
        if (array_key_exists('topics_to_develop', $data)) {
            $update['topics_to_develop'] = ($data['topics_to_develop'] !== null && $data['topics_to_develop'] !== '')
                ? (int) $data['topics_to_develop']
                : null;
        }

        if (! empty($data['exam_format'])) {
            $update['exam_format'] = $data['exam_format'];
        }
        $update = [...$update, ...$this->testFields($data, true)];

        if (array_key_exists('test_block_distribution', $data)) {
            $distribution = $this->distributionFields($data);
            if (is_string($distribution)) {
                return $this->fail($distribution);
            }
            $update = [...$update, ...$distribution];
        }

        $examModel->update($id, $update);

        return $this->respond(['exam' => $examModel->find($id)]);
    }

    // Extrae los campos del test presentes en el payload. Con $onlyPresent, omite las claves
    // ausentes (actualización parcial); si no, las ausentes se guardan como null.
    private function testFields(array $data, bool $onlyPresent = false): array
    {
        $fields = [];

        foreach (['test_question_count', 'test_options_count', 'test_duration_minutes', 'test_penalty'] as $key) {
            if ($onlyPresent && ! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key] ?? null;

            if ($value === null || $value === '') {
                $fields[$key] = null;
            } else {
                $fields[$key] = $key === 'test_penalty' ? round((float) $value, 4) : (int) $value;
            }
        }

        return $fields;
    }

    // Valida el reparto de preguntas por bloques. Devuelve los campos a guardar o un mensaje de error.
    // Con reparto, el nº de preguntas del test es la suma de los grupos.
    private function distributionFields(array $data): array|string
    {
        $groups = $data['test_block_distribution'] ?? null;

        if ($groups === null || $groups === '' || $groups === []) {
            return ['test_block_distribution' => null];
        }
        if (! is_array($groups)) {
            return 'Reparto por bloques no válido';
        }

        $seen       = [];
        $normalized = [];
        $total      = 0;

        foreach ($groups as $group) {
            $group       = (array) $group;
            $categoryIds = array_values(array_unique(array_map('intval', (array) ($group['category_ids'] ?? []))));
            $count       = (int) ($group['count'] ?? 0);

            if ($categoryIds === [] || $count <= 0) {
                return 'Cada grupo del reparto necesita al menos un bloque y un número de preguntas';
            }

            foreach ($categoryIds as $id) {
                if (isset($seen[$id])) {
                    return 'Un bloque no puede estar en dos grupos del reparto';
                }
                if ((new TopicCategoryModel())->find($id) === null) {
                    return 'Un bloque del reparto no existe';
                }
                $seen[$id] = true;
            }

            $normalized[] = ['category_ids' => $categoryIds, 'count' => $count];
            $total += $count;
        }

        if ($total > 500) {
            return 'El reparto suma más de 500 preguntas';
        }

        return [
            'test_block_distribution' => json_encode($normalized),
            'test_question_count'     => $total,
        ];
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
