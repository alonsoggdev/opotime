<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Sesión de estudio de hoy (la lógica vive en DailySessionService)
class DailySessionController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/daily-session
    public function show(): ResponseInterface
    {
        return $this->respond(service('dailySession')->state($this->userId()));
    }

    // PUT /api/daily-session/topics — cambia los temas de hoy (topic_ids: la lista completa) y devuelve la sesión
    public function topics(): ResponseInterface
    {
        $ids = $this->topicIds();
        if ($ids === null) {
            return $this->fail('topic_ids debe ser una lista de temas');
        }
        $result = service('dailySession')->setTopics($this->userId(), $ids);

        return is_string($result) ? $this->fail($result) : $this->respond($result);
    }

    // POST /api/daily-session/review-test — crea (o reutiliza) el repaso mixto de hoy
    public function reviewTest(): ResponseInterface
    {
        return $this->created(service('dailySession')->createReviewTest($this->userId()));
    }

    // POST /api/daily-session/closing-test — crea (o reutiliza) el test de cierre de los temas de hoy
    public function closingTest(): ResponseInterface
    {
        return $this->created(service('dailySession')->createClosingTest($this->userId()));
    }

    // POST /api/daily-session/topic-test — crea (o reutiliza) el test de un tema de hoy (topic_id)
    public function topicTest(): ResponseInterface
    {
        return $this->created(service('dailySession')->createTopicTest($this->userId(), (int) ($this->request->getJSON(true)['topic_id'] ?? 0)));
    }

    // POST /api/daily-session/free-test — crea el test de un tema de la sesión libre o el final, con varios (topic_ids)
    public function freeTest(): ResponseInterface
    {
        $ids = $this->topicIds();

        return $ids === null ? $this->fail('topic_ids debe ser una lista de temas') : $this->created(service('dailySession')->createFreeTest($this->userId(), $ids));
    }

    private function topicIds(): ?array
    {
        $ids = $this->request->getJSON(true)['topic_ids'] ?? null;

        return is_array($ids) && array_filter($ids, static fn ($id) => ! is_numeric($id)) === [] ? $ids : null;
    }

    private function created(array|string $result): ResponseInterface
    {
        return is_string($result) ? $this->fail($result) : $this->respondCreated($result);
    }

    private function userId(): int
    {
        return (int) $this->request->user['id'];
    }
}
