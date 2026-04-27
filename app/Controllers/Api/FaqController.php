<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class FaqController extends BaseController
{
    use \CodeIgniter\API\ResponseTrait;

    public function index(): ResponseInterface
    {
        $faqs = \Config\Database::connect()
            ->table('faqs')
            ->where('is_active', 1)
            ->orderBy('display_order', 'ASC')
            ->select('id, question, answer')
            ->get()->getResultArray();

        return $this->respond(['faqs' => $faqs]);
    }
}
