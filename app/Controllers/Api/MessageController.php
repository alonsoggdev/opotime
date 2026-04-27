<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Services\EmailService;
use CodeIgniter\HTTP\ResponseInterface;

class MessageController extends BaseController
{
    use \CodeIgniter\API\ResponseTrait;

    public function store(): ResponseInterface
    {
        $json = $this->request->getJSON(true) ?? [];

        $rules = [
            'subject' => 'required|max_length[255]',
            'body'    => 'required',
            'type'    => 'permit_empty|in_list[message,report,bug]',
        ];

        if (!$this->validate($rules, $json)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        \Config\Database::connect()->table('admin_messages')->insert([
            'user_id'    => $this->request->user['id'],
            'subject'    => $json['subject'],
            'body'       => $json['body'],
            'type'       => $json['type'] ?? 'message',
            'status'     => 'open',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        (new EmailService())->notifyAdmin(
            $this->request->user['email'],
            $json['subject'],
            $json['body']
        );

        return $this->respondCreated(['message' => 'Mensaje enviado correctamente.']);
    }

    public function index(): ResponseInterface
    {
        $messages = \Config\Database::connect()
            ->table('admin_messages m')
            ->select('m.id, m.subject, m.type, m.status, m.created_at')
            ->where('m.user_id', $this->request->user['id'])
            ->orderBy('m.created_at', 'DESC')
            ->get()->getResultArray();

        return $this->respond(['messages' => $messages]);
    }
}
