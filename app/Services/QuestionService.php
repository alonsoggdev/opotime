<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuestionModel;
use App\Models\QuestionOptionModel;
use App\Models\TopicCategoryModel;
use App\Models\UserTopicModel;

// Validación e inserción de preguntas del banco. Lo usan la app (QuestionController) y el
// servidor MCP, para que las preguntas que añade el asistente de IA cumplan las mismas reglas.
class QuestionService
{
    public const MAX_OPTIONS = 10;
    public const MAX_IMPORT  = 1000;
    public const MAX_UPDATE  = 100;
    // La columna es TEXT (65.535 bytes): 10.000 caracteres caben siempre, aunque todos ocupen 4 bytes
    public const MAX_EXPLANATION = 10000;

    // Importa un lote. $defaults: topic_id, category_id, exam_id para las preguntas que no los traigan.
    // Con $skipDuplicates no se insertan preguntas cuyo enunciado ya esté en el banco del usuario (ni repetidas en el lote).
    // Devuelve ['imported' => n, 'skipped' => n, 'ids' => [...]] o un mensaje de error (no se inserta nada).
    public function import(int $userId, array $questions, array $defaults = [], bool $skipDuplicates = false): array|string
    {
        if ($questions === []) {
            return 'No hay preguntas que importar';
        }
        if (count($questions) > self::MAX_IMPORT) {
            return 'Máximo ' . self::MAX_IMPORT . ' preguntas por importación';
        }

        $defaultTopic    = $this->nullableId($defaults['topic_id'] ?? null);
        $defaultCategory = $this->nullableId($defaults['category_id'] ?? null);
        $defaultExam     = $this->nullableId($defaults['exam_id'] ?? null);

        // Validar todo antes de insertar nada
        foreach ($questions as $i => &$question) {
            $question = (array) $question;
            $question['topic_id']    ??= $defaultTopic;
            $question['category_id'] ??= $defaultCategory;
            $question['exam_id']     ??= $defaultExam;

            $error = $this->validateQuestion($userId, $question);
            if ($error !== null) {
                return 'Pregunta ' . ($i + 1) . ': ' . $error;
            }
        }
        unset($question);

        $skipped = 0;
        if ($skipDuplicates) {
            $seen = array_flip(array_map(
                fn ($s) => $this->normalize((string) $s),
                array_column(db_connect()->table('questions')->select('statement')->where('user_id', $userId)->get()->getResultArray(), 'statement'),
            ));
            $unique = [];
            foreach ($questions as $question) {
                $key = $this->normalize((string) $question['statement']);
                if (isset($seen[$key])) {
                    $skipped++;

                    continue;
                }
                $seen[$key] = true;
                $unique[]   = $question;
            }
            $questions = $unique;
        }

        $now = date('Y-m-d H:i:s');
        $ids = [];
        $db  = db_connect();
        $db->transStart();
        foreach ($questions as $question) {
            $ids[] = $this->insertQuestion($userId, $question, $now);
        }
        $db->transComplete();

        if ($db->transStatus() === false) {
            return 'No se pudieron importar las preguntas';
        }

        return ['imported' => count($ids), 'skipped' => $skipped, 'ids' => $ids];
    }

    public function insertQuestion(int $userId, array $data, string $now): int
    {
        $model = new QuestionModel();
        $model->insert([
            'user_id'     => $userId,
            'exam_id'     => $this->nullableId($data['exam_id'] ?? null),
            'statement'   => trim((string) $data['statement']),
            'explanation' => $this->nullableText($data['explanation'] ?? null),
            'topic_id'    => $this->nullableId($data['topic_id'] ?? null),
            'category_id' => $this->nullableId($data['category_id'] ?? null),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        $id = (int) $model->getInsertID();

        (new QuestionOptionModel())->replaceForQuestion($id, (array) $data['options']);

        return $id;
    }

    // Cambia solo la explicación de preguntas del usuario. $items: [['question_id' => n, 'explanation' => '…'], …].
    // La guarda tal cual. Los elementos no válidos van a 'errors' sin impedir el resto; repetir la llamada da lo mismo.
    // Devuelve ['updated_ids' => [...], 'errors' => [...]] o un mensaje de error (no se cambia nada).
    public function updateExplanations(int $userId, array $items): array|string
    {
        if ($items === []) {
            return 'No hay preguntas que actualizar';
        }
        if (count($items) > self::MAX_UPDATE) {
            return 'Máximo ' . self::MAX_UPDATE . ' preguntas por llamada; envíalas en varios lotes';
        }

        $ids = [];
        foreach ($items as $item) {
            $id = filter_var(((array) $item)['question_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[] = $id;
            }
        }
        $current = $ids === [] ? [] : array_column(
            (new QuestionModel())->select('id, explanation')->where('user_id', $userId)->whereIn('id', $ids)->findAll(),
            'explanation',
            'id',
        );

        $updates = [];
        $errors  = [];
        foreach ($items as $item) {
            $item        = (array) $item;
            $rawId       = $item['question_id'] ?? null;
            $id          = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $explanation = $item['explanation'] ?? null;

            // Una pregunta ajena da el mismo motivo que una que no existe
            $reason = match (true) {
                $id === false                                            => 'question_id no es válido',
                ! array_key_exists($id, $current)                        => 'La pregunta no existe',
                ! is_string($explanation) || trim($explanation) === ''   => 'La explicación es obligatoria',
                mb_strlen($explanation) > self::MAX_EXPLANATION          => 'La explicación supera los ' . self::MAX_EXPLANATION . ' caracteres',
                array_key_exists($id, $updates)                          => 'La pregunta está repetida en el lote; se ha usado la primera explicación válida',
                default                                                  => null,
            };
            if ($reason !== null) {
                $errors[] = ['question_id' => $id !== false ? $id : $rawId, 'reason' => $reason];

                continue;
            }
            $updates[$id] = $explanation;
        }

        $now = date('Y-m-d H:i:s');
        $db  = db_connect();
        $db->transStart();
        foreach ($updates as $id => $explanation) {
            if ($current[$id] !== $explanation) {
                (new QuestionModel())->set(['explanation' => $explanation, 'updated_at' => $now])
                    ->where('user_id', $userId)
                    ->where('id', $id)
                    ->update();
            }
        }
        $db->transComplete();

        if ($db->transStatus() === false) {
            return 'No se pudieron actualizar las preguntas';
        }

        return ['updated_ids' => array_keys($updates), 'errors' => $errors];
    }

    // Devuelve un mensaje de error o null si la pregunta es válida
    public function validateQuestion(int $userId, array $data, bool $checkOptions = true): ?string
    {
        if (trim((string) ($data['statement'] ?? '')) === '') {
            return 'El enunciado es obligatorio';
        }

        if ($checkOptions) {
            $options = $data['options'] ?? null;
            if (! is_array($options) || count($options) < 2) {
                return 'Cada pregunta necesita al menos 2 respuestas';
            }
            if (count($options) > self::MAX_OPTIONS) {
                return 'Máximo ' . self::MAX_OPTIONS . ' respuestas por pregunta';
            }

            $hasCorrect = false;
            foreach ($options as $option) {
                $option = (array) $option;
                if (trim((string) ($option['text'] ?? '')) === '') {
                    return 'Hay respuestas vacías';
                }
                $hasCorrect = $hasCorrect || ! empty($option['is_correct']);
            }
            if (! $hasCorrect) {
                return 'Marca al menos una respuesta correcta';
            }
        }

        $examId = $this->nullableId($data['exam_id'] ?? null);
        if ($examId !== null && service('process')->findOwnedExam($userId, $examId) === null) {
            return 'La prueba no existe';
        }

        return $this->validateLinks(
            $userId,
            $this->nullableId($data['topic_id'] ?? null),
            $this->nullableId($data['category_id'] ?? null),
        );
    }

    public function validateLinks(int $userId, ?int $topicId, ?int $categoryId): ?string
    {
        if ($topicId !== null && (new UserTopicModel())->findByUserAndTopic($userId, $topicId) === null) {
            return 'El tema no existe';
        }
        if ($categoryId !== null && (new TopicCategoryModel())->find($categoryId) === null) {
            return 'El bloque no existe';
        }

        return null;
    }

    public function nullableId(mixed $value): ?int
    {
        return ($value === null || $value === '' || (int) $value <= 0) ? null : (int) $value;
    }

    public function nullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    // Enunciado comparable: sin mayúsculas, espacios repetidos ni numeración inicial ("12. ", "3) ")
    private function normalize(string $statement): string
    {
        $s = mb_strtolower(trim($statement));
        $s = preg_replace('/^\s*\d+\s*[\.\)\-:]\s*/u', '', $s) ?? $s;

        return preg_replace('/\s+/u', ' ', $s) ?? $s;
    }
}
