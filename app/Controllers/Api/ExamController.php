<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ExamModel;
use App\Models\TopicCategoryModel;
use App\Services\ProcessService;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Pruebas (tabla exams) del proceso de oposición activo del usuario
class ExamController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const RULES = [
        'name'                  => 'permit_empty|max_length[255]',
        'type'                  => 'permit_empty|in_list[test,desarrollo,mixto,caso_practico,idiomas]',
        'exam_date'             => 'permit_empty|valid_date[Y-m-d]',
        'topics_per_draw'       => 'permit_empty|integer|greater_than[0]',
        'topics_to_develop'     => 'permit_empty|integer|greater_than[0]',
        'test_question_count'   => 'permit_empty|integer|greater_than[0]|less_than_equal_to[500]',
        'test_options_count'    => 'permit_empty|integer|greater_than_equal_to[2]|less_than_equal_to[10]',
        'test_penalty'          => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[1]',
        'test_duration_minutes' => 'permit_empty|integer|greater_than[0]',
        'status'                => 'permit_empty|in_list[pending,done,passed,failed]',
        'result_score'          => 'permit_empty|decimal',
    ];

    // Nombre por defecto de una prueba nueva según su tipo
    private const TYPE_NAMES = [
        'test'          => 'Prueba tipo test',
        'desarrollo'    => 'Prueba de desarrollo',
        'mixto'         => 'Prueba mixta',
        'caso_practico' => 'Caso práctico',
        'idiomas'       => 'Prueba de idioma',
    ];

    private ProcessService $processes;

    public function __construct()
    {
        $this->processes = service('process');
    }

    // GET /api/exams — proceso activo y sus pruebas en orden
    public function index(): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $process = $this->processes->activeProcess($userId);
        $exams   = $process ? $this->processes->examsForProcess((int) $process['id']) : [];

        return $this->respond([
            'process' => $process,
            'exams'   => $exams,
            'total'   => count($exams),
        ]);
    }

    // POST /api/exams — añade una prueba al proceso activo (lo crea si no existe).
    // La primera prueba del proceso se queda con los temas del usuario que aún no tienen prueba.
    public function create(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, self::RULES)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $type   = ($data['type'] ?? '') ?: 'desarrollo';
        $fields = $this->examFields($data, $type, null);
        if (is_string($fields)) {
            return $this->fail($fields);
        }

        $process   = $this->processes->ensureActiveProcess($userId, $data['process_name'] ?? null);
        $processId = (int) $process['id'];
        $examModel = new ExamModel();
        $siblings  = $examModel->findForProcess($processId);
        $now       = date('Y-m-d H:i:s');

        $examModel->insert([
            'process_id' => $processId,
            'name'       => trim((string) ($data['name'] ?? '')) ?: self::TYPE_NAMES[$type],
            'type'       => $type,
            'position'   => count($siblings) + 1,
            'status'     => 'pending',
            'is_active'  => 1,
            ...$fields,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $examId = (int) $examModel->getInsertID();

        if (array_key_exists('includes', $data)) {
            $error = $this->processes->setIncludes($examModel->find($examId), (array) $data['includes']);
            if ($error !== null) {
                $examModel->delete($examId);

                return $this->fail($error);
            }
        }

        if ($siblings === []) {
            db_connect()->query(
                'UPDATE topics SET exam_id = ?, updated_at = ?
                 WHERE exam_id IS NULL
                   AND id IN (SELECT topic_id FROM user_topics WHERE user_id = ?)',
                [$examId, $now, $userId],
            );
        }

        return $this->respondCreated(['exam' => $this->processes->formattedExam($examId)]);
    }

    // PUT /api/exams/:id — actualiza una prueba (datos, configuración, inclusiones, resultado)
    public function update(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        $exam = $this->processes->findOwnedExam($userId, $id);
        if ($exam === null) {
            return $this->failNotFound('Prueba no encontrada');
        }

        if (! $this->validateData($data, self::RULES)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $type   = ($data['type'] ?? '') ?: $exam['type'];
        $fields = $this->examFields($data, $type, $exam);
        if (is_string($fields)) {
            return $this->fail($fields);
        }

        if (array_key_exists('includes', $data)) {
            $error = $this->processes->setIncludes($exam, (array) $data['includes']);
            if ($error !== null) {
                return $this->fail($error);
            }
        }

        (new ExamModel())->update($id, [
            ...$fields,
            'type'       => $type,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->respond(['exam' => $this->processes->formattedExam($id)]);
    }

    // DELETE /api/exams/:id — borra una prueba. Sus temas propios pasan a otra prueba
    // ({ move_topics_to } o la primera que quede): un proceso siempre tiene al menos una.
    public function delete(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        $exam = $this->processes->findOwnedExam($userId, $id);
        if ($exam === null) {
            return $this->failNotFound('Prueba no encontrada');
        }

        $processId = (int) $exam['process_id'];
        $examModel = new ExamModel();
        $others    = array_values(array_filter(
            $examModel->findForProcess($processId),
            static fn (array $e): bool => (int) $e['id'] !== $id,
        ));

        if ($others === []) {
            return $this->fail('Tu proceso necesita al menos una prueba');
        }

        $targetId = (int) ($data['move_topics_to'] ?? $this->request->getGet('move_topics_to') ?? 0);
        if (! in_array($targetId, array_map(static fn (array $e): int => (int) $e['id'], $others), true)) {
            $targetId = (int) $others[0]['id'];
        }

        // topics.exam_id borra en cascada: hay que mover los temas antes de borrar la prueba
        db_connect()->table('topics')->where('exam_id', $id)->update([
            'exam_id'    => $targetId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $examModel->delete($id);
        $this->processes->renumber($processId);

        return $this->respond(['deleted' => $id, 'topics_moved_to' => $targetId]);
    }

    // PUT /api/exams/order — { ids: [...] } con todas las pruebas del proceso activo en el nuevo orden
    public function order(): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $ids     = array_map('intval', (array) ($this->payload()['ids'] ?? []));
        $process = $this->processes->activeProcess($userId);

        if ($process === null) {
            return $this->failNotFound('No tienes ningún proceso activo');
        }

        $examModel = new ExamModel();
        $current   = array_map(static fn (array $e): int => (int) $e['id'], $examModel->findForProcess((int) $process['id']));

        if (count($ids) !== count($current) || array_diff($current, $ids) !== []) {
            return $this->fail('El orden debe incluir todas las pruebas del proceso');
        }

        foreach ($ids as $i => $examId) {
            $examModel->update($examId, ['position' => $i + 1]);
        }

        return $this->respond(['exams' => $this->processes->examsForProcess((int) $process['id'])]);
    }

    // Campos de la prueba presentes en el payload. Con $exam (actualización) solo se tocan las claves
    // recibidas; la configuración que no corresponde al tipo final se limpia siempre.
    private function examFields(array $data, string $type, ?array $exam): array|string
    {
        $partial = $exam !== null;
        $fields  = [];
        $has     = static fn (string $key): bool => ! $partial || array_key_exists($key, $data);
        $intOrNull = static fn ($v): ?int => ($v !== null && $v !== '') ? (int) $v : null;

        if ($partial && ! empty($data['name'])) {
            $fields['name'] = trim((string) $data['name']);
        }
        if ($has('description')) {
            $fields['description'] = ($data['description'] ?? '') ?: null;
        }
        if ($has('exam_date')) {
            $fields['exam_date'] = ($data['exam_date'] ?? '') ?: null;
        }
        if ($has('is_eliminatory')) {
            $fields['is_eliminatory'] = filter_var($data['is_eliminatory'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if ($has('status') && ($data['status'] ?? '') !== '') {
            $fields['status'] = $data['status'];
        }
        if ($has('result_score')) {
            $fields['result_score'] = ($data['result_score'] ?? '') !== '' && $data['result_score'] !== null
                ? round((float) $data['result_score'], 2)
                : null;
        }

        $typeChanged = $partial && $type !== $exam['type'];

        if (in_array($type, ProcessService::DEVELOPMENT_TYPES, true)) {
            foreach (['topics_per_draw', 'topics_to_develop'] as $key) {
                if ($has($key)) {
                    $fields[$key] = $intOrNull($data[$key] ?? null);
                }
            }
        } else {
            $fields['topics_per_draw']   = null;
            $fields['topics_to_develop'] = null;
        }

        if (in_array($type, ProcessService::TEST_TYPES, true)) {
            $fields = [...$fields, ...$this->testFields($data, $partial)];
            if ($has('test_block_distribution')) {
                $distribution = $this->distributionFields($data);
                if (is_string($distribution)) {
                    return $distribution;
                }
                $fields = [...$fields, ...$distribution];
            }
        } else {
            foreach (['test_question_count', 'test_options_count', 'test_penalty', 'test_duration_minutes', 'test_block_distribution'] as $key) {
                $fields[$key] = null;
            }
        }

        if ($has('config') || $typeChanged) {
            $config = $this->processes->normalizeConfig($type, $data['config'] ?? null);
            if (is_string($config)) {
                return $config;
            }
            $fields['config'] = $config === null ? null : json_encode($config);
        }

        return $fields;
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
