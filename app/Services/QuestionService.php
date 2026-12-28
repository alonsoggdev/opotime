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
    public const MAX_STATEMENT   = 10000;
    public const MAX_OPTION      = 10000;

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

    // Corrige preguntas del usuario. Cada elemento trae question_id y lo que cambia: explanation, statement, topic_id y
    // options (lista completa de { option_id?, text, is_correct }). Lo omitido queda igual y los textos se guardan tal cual.
    // Cada pregunta se guarda entera o no se guarda; las que fallan van a 'errors' sin impedir el resto.
    // Los tests ya corregidos no cambian. Si cambia la respuesta correcta, el repaso espaciado de la pregunta empieza de nuevo.
    // Devuelve ['updated_ids' => [...], 'updated' => [...], 'errors' => [...]] o un mensaje de error (no se cambia nada).
    public function updateQuestions(int $userId, array $items): array|string
    {
        if ($items === []) {
            return 'No hay preguntas que actualizar';
        }
        if (count($items) > self::MAX_UPDATE) {
            return 'Máximo ' . self::MAX_UPDATE . ' preguntas por llamada; envíalas en varios lotes';
        }

        $updated    = [];
        $errors     = [];
        $statements = null;   // enunciados del banco, para no repetirlos: solo se leen si alguno cambia
        foreach ($items as $item) {
            $item   = (array) $item;
            $rawId  = $item['question_id'] ?? null;
            $id     = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $result = match (true) {
                $id === false        => 'question_id no es válido',
                isset($updated[$id]) => 'La pregunta está repetida en el lote; se ha usado la primera versión válida',
                default              => $this->updateOne($userId, $id, $item, $statements),
            };
            if (is_string($result)) {
                $errors[] = ['question_id' => $id !== false ? $id : $rawId, 'reason' => $result];
            } else {
                $updated[$id] = ['question_id' => $id, ...$result];
            }
        }

        $corrected = array_keys(array_filter($updated, static fn (array $u) => $u['correct_answer_changed']));
        foreach ((new NoteService())->topicsWithQuestions($userId, $corrected) as $id => $topicIds) {
            $updated[$id]['notes_to_review'] = $topicIds;
        }

        return ['updated_ids' => array_keys($updated), 'updated' => array_values($updated), 'errors' => $errors];
    }

    // Guarda los cambios de una pregunta en su propia transacción. Devuelve qué ha cambiado o el motivo por el que no se guarda.
    private function updateOne(int $userId, int $id, array $item, ?array &$statements): array|string
    {
        $db = db_connect();
        $db->transBegin();
        try {
            $result = $this->applyUpdate($userId, $id, $item, $statements);
            is_string($result) ? $db->transRollback() : $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'No se pudo actualizar la pregunta {id}: {error}', ['id' => $id, 'error' => $e->getMessage()]);

            return 'No se pudo guardar la pregunta';
        }
        if (is_array($result) && $statements !== null && isset($item['statement'])) {
            $statements[$id] = $this->normalize($item['statement']);
        }

        return $result;
    }

    private function applyUpdate(int $userId, int $id, array $item, ?array &$statements): array|string
    {
        $db       = db_connect();
        $question = $db->query('SELECT * FROM questions WHERE id = ? AND user_id = ? FOR UPDATE', [$id, $userId])->getRowArray();
        if ($question === null) {
            return 'La pregunta no existe';   // el mismo motivo si es de otra persona
        }
        if (array_intersect(['explanation', 'statement', 'options', 'topic_id'], array_keys($item)) === []) {
            return 'Indica al menos un campo que cambiar: explanation, statement, options o topic_id';
        }

        $changes = [];
        if (array_key_exists('explanation', $item)) {
            $explanation = $item['explanation'];
            if (! is_string($explanation) || trim($explanation) === '') {
                return 'La explicación es obligatoria';
            }
            if (mb_strlen($explanation) > self::MAX_EXPLANATION) {
                return 'La explicación supera los ' . self::MAX_EXPLANATION . ' caracteres';
            }
            if ($explanation !== $question['explanation']) {
                $changes['explanation'] = $explanation;
            }
        }

        if (array_key_exists('statement', $item)) {
            if (! is_string($item['statement']) || trim($item['statement']) === '') {
                return 'El enunciado es obligatorio';
            }
            $statement = trim($item['statement']);
            if (mb_strlen($statement) > self::MAX_STATEMENT) {
                return 'El enunciado supera los ' . self::MAX_STATEMENT . ' caracteres';
            }
            if ($statement !== $question['statement']) {
                $statements ??= $this->bankStatements($userId);
                $same         = array_search($this->normalize($statement), array_diff_key($statements, [$id => true]), true);
                if ($same !== false) {
                    return "Ya hay otra pregunta con ese enunciado (question_id {$same})";
                }
                $changes['statement'] = $statement;
            }
        }

        if (array_key_exists('topic_id', $item)) {
            $topicId = filter_var($item['topic_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($topicId === false) {
                return 'topic_id no es válido';
            }
            if (($error = $this->validateLinks($userId, $topicId, null)) !== null) {
                return $error;
            }
            if ($topicId !== (int) $question['topic_id']) {
                // Su bloque pasa a ser el del tema nuevo; la prueba solo se usa en las preguntas sin tema
                $changes += ['topic_id' => $topicId, 'category_id' => null, 'exam_id' => null];
            }
        }

        $options = null;
        if (array_key_exists('options', $item)) {
            $options = $this->planOptions($id, $item['options']);
            if (is_string($options)) {
                return $options;
            }
        }

        return $this->saveChanges($userId, $question, $changes, $options);
    }

    // Guarda desde el editor de la app: $changes son columnas ya validadas y $options, la lista completa (null = no se tocan).
    // Mismo cuidado con el historial que updateQuestions. Devuelve un mensaje de error o null.
    public function updateFromEditor(int $userId, int $id, array $changes, ?array $options): ?string
    {
        $db = db_connect();
        $db->transBegin();
        try {
            $question = $db->query('SELECT * FROM questions WHERE id = ? AND user_id = ? FOR UPDATE', [$id, $userId])->getRowArray();
            $plan     = $question === null ? 'La pregunta no existe' : ($options === null ? null : $this->planOptions($id, $options));
            if (is_string($plan)) {
                $db->transRollback();

                return $plan;
            }
            $this->saveChanges($userId, $question, $changes, $plan);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return null;
    }

    // $changes: columnas de la pregunta; $options: resultado de planOptions (null = no se tocan). Va dentro de una transacción.
    private function saveChanges(int $userId, array $question, array $changes, ?array $options): array
    {
        $db = db_connect();
        $id = (int) $question['id'];

        // Los tests ya corregidos recuerdan cómo era la pregunta
        if (array_key_exists('topic_id', $changes) && (int) $changes['topic_id'] !== (int) $question['topic_id']) {
            $this->rememberInTests($id, 'past_topic_id', (int) $question['topic_id']);
        }
        $correctChanged = $options !== null && $options['correct_before'] !== null;
        if ($correctChanged) {
            $this->rememberInTests($id, 'past_correct_option_ids', json_encode($options['correct_before']));
        }

        $now = date('Y-m-d H:i:s');
        if ($options !== null && $options['changed']) {
            (new QuestionOptionModel())->syncForQuestion($id, $options['rows']);
        }
        $changed = [...array_keys(array_diff_key($changes, ['category_id' => 1, 'exam_id' => 1])), ...($options !== null && $options['changed'] ? ['options'] : [])];
        if ($changed !== []) {
            $db->table('questions')->where('id', $id)->update([...$changes, 'updated_at' => $now]);
        }

        return [
            'changed'                => $changed,
            'correct_answer_changed' => $correctChanged,
            'review_restarted'       => $correctChanged && service('questionSchedule')->restart($userId, $id, substr($now, 0, 10)),
        ];
    }

    // Empareja las opciones nuevas con las que ya tiene la pregunta, para conservar sus IDs (los tests guardan el ID de lo
    // que se marcó). Devuelve ['rows', 'changed', 'correct_before' (null = la correcta no cambia)] o un mensaje de error.
    private function planOptions(int $questionId, mixed $options): array|string
    {
        if (($error = $this->validateOptions($options)) !== null) {
            return $error;
        }
        $current = array_column((new QuestionOptionModel())->findForQuestions([$questionId]), null, 'id');

        $rows = [];
        $used = [];
        foreach (array_values($options) as $position => $option) {
            $option = (array) $option;
            if (! is_string($option['text'])) {
                return 'El texto de cada respuesta tiene que ser texto';
            }
            if (mb_strlen($option['text']) > self::MAX_OPTION) {
                return 'Hay respuestas que superan los ' . self::MAX_OPTION . ' caracteres';
            }
            // Un "false" de texto contaría como verdadero y cambiaría la correcta sin querer
            if (! in_array($option['is_correct'] ?? null, [true, false, 0, 1], true)) {
                return 'Indica is_correct (true o false) en cada respuesta';
            }
            $optionId = null;
            if (isset($option['option_id'])) {
                $optionId = filter_var($option['option_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($optionId === false || ! isset($current[$optionId])) {
                    return 'Hay un option_id que no es de esta pregunta';
                }
                if (isset($used[$optionId])) {
                    return "El option_id {$optionId} está repetido";
                }
                $used[$optionId] = true;
            }
            $rows[] = ['id' => $optionId, 'text' => trim($option['text']), 'is_correct' => (int) $option['is_correct'], 'position' => $position];
        }
        // Sin option_id pero con el mismo texto es la misma opción
        foreach ($rows as &$row) {
            foreach ($row['id'] === null ? $current : [] as $optionId => $option) {
                if (! isset($used[$optionId]) && trim((string) $option['text']) === $row['text']) {
                    $row['id']       = $optionId;
                    $used[$optionId] = true;
                    break;
                }
            }
        }
        unset($row);

        $inTests = $this->optionsInTests($questionId);
        $before  = array_keys(array_filter($current, static fn (array $o) => (int) $o['is_correct'] === 1));
        foreach (array_diff_key($current, $used) as $optionId => $option) {
            if (isset($inTests['options'][$optionId]) || ($inTests['answered'] && in_array($optionId, $before, true))) {
                return 'La respuesta «' . mb_strimwidth((string) $option['text'], 0, 60, '…') . '» aparece en tests ya hechos '
                    . 'y no se puede quitar, pero sí puedes cambiar su texto';
            }
        }

        $changed = count($rows) !== count($current);
        foreach ($rows as $row) {
            $old     = $current[$row['id']] ?? null;
            $changed = $changed || $old === null || trim((string) $old['text']) !== $row['text']
                || (int) $old['is_correct'] !== $row['is_correct'] || (int) $old['position'] !== $row['position'];
        }
        // Una opción nueva todavía no tiene ID (0): si es correcta, la respuesta cambia
        $after = array_map(static fn (array $r) => (int) $r['id'], array_filter($rows, static fn (array $r) => $r['is_correct'] === 1));
        sort($before);
        sort($after);

        return ['rows' => $rows, 'changed' => $changed, 'correct_before' => $before === $after ? null : $before];
    }

    // Opciones marcadas (o que eran la correcta) en tests ya corregidos: ['answered' => bool, 'options' => [id => true]]
    private function optionsInTests(int $questionId): array
    {
        $rows = db_connect()->table('test_attempt_answers taa')
            ->select('taa.selected_option_ids, taa.possible_option_ids, taa.past_correct_option_ids')
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('ta.status', 'completed')->where('taa.question_id', $questionId)
            ->get()->getResultArray();

        $ids = [];
        foreach ($rows as $row) {
            foreach ($row as $json) {
                $ids += array_fill_keys(array_map('intval', (array) json_decode((string) $json, true)), true);
            }
        }

        return ['answered' => $rows !== [], 'options' => $ids];
    }

    // Apunta un dato antiguo de la pregunta en los tests ya corregidos que no tuvieran ya el suyo
    private function rememberInTests(int $questionId, string $column, int|string $value): void
    {
        db_connect()->query(
            "UPDATE test_attempt_answers taa JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             SET taa.{$column} = ? WHERE taa.question_id = ? AND ta.status = 'completed' AND taa.{$column} IS NULL",
            [$value, $questionId],
        );
    }

    // Enunciados comparables de todo el banco: [question_id => enunciado]
    private function bankStatements(int $userId): array
    {
        return array_map(
            fn ($s) => $this->normalize((string) $s),
            array_column(db_connect()->table('questions')->select('id, statement')->where('user_id', $userId)->get()->getResultArray(), 'statement', 'id'),
        );
    }

    // Devuelve un mensaje de error o null si la pregunta es válida
    public function validateQuestion(int $userId, array $data, bool $checkOptions = true): ?string
    {
        if (trim((string) ($data['statement'] ?? '')) === '') {
            return 'El enunciado es obligatorio';
        }

        if ($checkOptions) {
            $error = $this->validateOptions($data['options'] ?? null);
            if ($error !== null) {
                return $error;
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

    private function validateOptions(mixed $options): ?string
    {
        if (! is_array($options) || count($options) < 2) {
            return 'Cada pregunta necesita al menos 2 respuestas';
        }
        if (count($options) > self::MAX_OPTIONS) {
            return 'Máximo ' . self::MAX_OPTIONS . ' respuestas por pregunta';
        }

        $hasCorrect = false;
        foreach ($options as $option) {
            $option = (array) $option;
            $text   = $option['text'] ?? '';
            if (! is_scalar($text) || trim((string) $text) === '') {
                return 'Hay respuestas vacías';
            }
            $hasCorrect = $hasCorrect || ! empty($option['is_correct']);
        }

        return $hasCorrect ? null : 'Marca al menos una respuesta correcta';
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
