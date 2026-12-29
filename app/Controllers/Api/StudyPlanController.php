<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Services\StudyPlanService;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Calendario de estudio: plan día a día hasta el examen, generado a partir del temario, los tests y el progreso.
// La lógica vive en StudyPlanService (la comparte el servidor MCP).
class StudyPlanController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/study-plan — plan y resumen (o plan: null si aún no hay)
    public function show(): ResponseInterface
    {
        return $this->respond($this->plans()->state($this->userId()));
    }

    // GET /api/study-plan/calendar?from=&to= — días de un rango
    public function calendar(): ResponseInterface
    {
        $from = (string) ($this->request->getGet('from') ?? '');
        $to   = (string) ($this->request->getGet('to') ?? '');

        return $this->result($this->plans()->calendar($this->userId(), $from, $to));
    }

    // GET /api/study-plan/days/(fecha|today)
    public function day(string $date): ResponseInterface
    {
        $plans = $this->plans();

        if ($date === 'today') {
            // Para "Hoy": sin plan o sin día planificado hoy no es un error
            $day = $plans->day($this->userId(), $plans->today());

            return is_string($day) ? $this->response->setContentType('application/json')->setBody('null') : $this->respond($day);
        }

        return $this->result($plans->day($this->userId(), $date));
    }

    // PUT /api/study-plan/days/(fecha) — { status?, checklist?, note?, reset?, types?, blocks?, add_topic_ids?, ... }
    public function updateDay(string $date): ResponseInterface
    {
        return $this->result($this->plans()->updateDay($this->userId(), $date, $this->payload()));
    }

    // POST /api/study-plan/days/(fecha)/test — { type? }: crea (o reutiliza) el test del día o el de una de sus actividades
    public function dayTest(string $date): ResponseInterface
    {
        return $this->result($this->plans()->createDayTest($this->userId(), $date, isset($this->payload()['type']) ? (string) $this->payload()['type'] : null), 201);
    }

    // POST /api/study-plan — { start_date?, start_from_scratch?, settings? }
    public function create(): ResponseInterface
    {
        return $this->result($this->plans()->create($this->userId(), $this->payload()), 201);
    }

    // PUT /api/study-plan/settings — { start_date?, settings? }
    public function settings(): ResponseInterface
    {
        return $this->result($this->plans()->updateSettings($this->userId(), $this->payload()));
    }

    // POST /api/study-plan/regenerate — { reason? }
    public function regenerate(): ResponseInterface
    {
        $userId = $this->userId();
        $plans  = $this->plans();
        $reason = trim((string) ($this->payload()['reason'] ?? '')) ?: 'Regenerado a mano';
        if ($plans->plan($userId) === null) {
            return $this->failNotFound('Aún no tienes calendario de estudio');
        }
        $result = $plans->regenerate($userId, mb_substr($reason, 0, 255));

        return $this->result(is_string($result) ? $result : $plans->state($userId));
    }

    // PUT /api/study-plan/paces/(bloque) — { comfort?, topics_per_day? }
    public function pace(int $blockId): ResponseInterface
    {
        $data    = $this->payload();
        $comfort = isset($data['comfort']) ? (string) $data['comfort'] : null;

        return $this->result($this->plans()->setBlockPace(
            $this->userId(),
            $blockId,
            $comfort,
            $data['topics_per_day'] ?? null,
            array_key_exists('topics_per_day', $data),
        ));
    }

    // POST /api/study-plan/exceptions — { date, until?, type, reason? }
    public function addException(): ResponseInterface
    {
        $data = $this->payload();

        return $this->result($this->plans()->addException(
            $this->userId(),
            (string) ($data['date'] ?? ''),
            isset($data['until']) && $data['until'] !== '' ? (string) $data['until'] : null,
            (string) ($data['type'] ?? 'festivo'),
            isset($data['reason']) ? (string) $data['reason'] : null,
        ), 201);
    }

    // DELETE /api/study-plan/exceptions/(fecha)
    public function removeException(string $date): ResponseInterface
    {
        return $this->result($this->plans()->removeException($this->userId(), $date));
    }

    // DELETE /api/study-plan — borra el calendario (se puede volver a crear)
    public function delete(): ResponseInterface
    {
        if (! $this->plans()->delete($this->userId())) {
            return $this->failNotFound('Aún no tienes calendario de estudio');
        }

        return $this->respondDeleted(['deleted' => true]);
    }

    private function result(array|string $result, int $status = 200): ResponseInterface
    {
        if (is_string($result)) {
            return $this->failValidationErrors($result);
        }

        return $this->respond($result, $status);
    }

    private function plans(): StudyPlanService
    {
        return service('studyPlan');
    }

    private function userId(): int
    {
        return (int) $this->request->user['id'];
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : [];
    }
}
