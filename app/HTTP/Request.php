<?php

declare(strict_types=1);

namespace App\HTTP;

use CodeIgniter\HTTP\IncomingRequest;

class Request extends IncomingRequest
{
    public ?array $user = null;

    public ?string $authToken = null;
}
