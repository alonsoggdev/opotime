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

    // POST /api/daily-session/review-test — crea (o reutiliza) el repaso mixto de hoy
    public function reviewTest(): ResponseInterface
    {
        return $this->created(service('dailySession')->createReviewTest($this->userId()));
    }

    // POST /api/daily-session/closing-test — crea (o reutiliza) el test de los temas nuevos de hoy
    public function closingTest(): ResponseInterface
    {
        return $this->created(service('dailySession')->createClosingTest($this->userId()));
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
