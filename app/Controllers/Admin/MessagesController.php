<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\Exceptions\PageNotFoundException;

class MessagesController extends BaseController
{
    public function index()
    {
        $db     = \Config\Database::connect();
        $status = $this->request->getGet('status') ?? 'open';
        if (!in_array($status, ['open', 'closed'], true)) {
            $status = 'open';
        }

        $messages = $db->query("
            SELECT m.*, u.email as user_email,
                   (SELECT COUNT(*) FROM admin_message_replies r WHERE r.message_id = m.id) as reply_count
            FROM admin_messages m
            JOIN users u ON u.id = m.user_id
            WHERE m.status = ?
            ORDER BY m.created_at DESC
        ", [$status])->getResultArray();

        $openCount   = $db->table('admin_messages')->where('status', 'open')->countAllResults();
        $closedCount = $db->table('admin_messages')->where('status', 'closed')->countAllResults();

        return view('admin/messages/index', [
            'adminEmail'  => session()->get('admin_user_email'),
            'activeNav'   => 'messages',
            'openMessages' => $openCount,
            'messages'    => $messages,
            'status'      => $status,
            'openCount'   => $openCount,
            'closedCount' => $closedCount,
        ]);
    }

    public function thread(int $id)
    {
        $db = \Config\Database::connect();

        $message = $db->query("
            SELECT m.*, u.email as user_email
            FROM admin_messages m
            JOIN users u ON u.id = m.user_id
            WHERE m.id = ?
        ", [$id])->getRowArray();

        if (!$message) {
            throw new PageNotFoundException("Mensaje #$id no encontrado");
        }

        $replies = $db->table('admin_message_replies')
            ->where('message_id', $id)
            ->orderBy('created_at', 'ASC')
            ->get()->getResultArray();

        $openMessages = $db->table('admin_messages')->where('status', 'open')->countAllResults();

        return view('admin/messages/thread', [
            'adminEmail'   => session()->get('admin_user_email'),
            'activeNav'    => 'messages',
            'openMessages' => $openMessages,
            'message'      => $message,
            'replies'      => $replies,
        ]);
    }

    public function reply(int $id)
    {
        $body = trim($this->request->getPost('body') ?? '');
        if ($body !== '') {
            $db = \Config\Database::connect();
            $db->table('admin_message_replies')->insert([
                'message_id' => $id,
                'from_admin' => 1,
                'body'       => $body,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            $message = $db->query(
                'SELECT m.subject, u.email FROM admin_messages m JOIN users u ON u.id = m.user_id WHERE m.id = ?',
                [$id]
            )->getRowArray();

            if ($message) {
                (new \App\Services\EmailService())->notifyUser($message['email'], $body, $message['subject']);
            }
        }
        return redirect()->to("/admin/messages/$id");
    }

    public function close(int $id)
    {
        \Config\Database::connect()->table('admin_messages')->where('id', $id)->update(['status' => 'closed']);
        return redirect()->to("/admin/messages/$id");
    }

    public function reopen(int $id)
    {
        \Config\Database::connect()->table('admin_messages')->where('id', $id)->update(['status' => 'open']);
        return redirect()->to("/admin/messages/$id");
    }
}
