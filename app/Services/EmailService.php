<?php

namespace App\Services;

class EmailService
{
    private \CodeIgniter\Email\Email $mailer;

    public function __construct()
    {
        $this->mailer = \Config\Services::email();
    }

    public function notifyAdmin(string $userEmail, string $subject, string $body): void
    {
        $adminEmail = $this->getAdminEmail();
        if (empty($adminEmail)) {
            return;
        }

        $html = '<p><strong>Nuevo mensaje de:</strong> ' . esc($userEmail) . '</p>'
            . '<p><strong>Asunto:</strong> ' . esc($subject) . '</p>'
            . '<hr>'
            . '<p>' . nl2br(esc($body)) . '</p>'
            . '<hr><small><a href="' . base_url('admin/messages') . '">Ver en el panel de administración</a></small>';

        $this->send($adminEmail, 'Nuevo mensaje de usuario: ' . $subject, $html);
    }

    public function notifyUser(string $toEmail, string $adminReply, string $originalSubject): void
    {
        $html = '<p>Has recibido una respuesta a tu consulta <strong>' . esc($originalSubject) . '</strong>:</p>'
            . '<hr>'
            . '<p>' . nl2br(esc($adminReply)) . '</p>'
            . '<hr><small>Si quieres continuar la conversación, responde a este email o vuelve a la sección de Ayuda en la app.</small>';

        $this->send($toEmail, 'Re: ' . $originalSubject, $html);
    }

    private function send(string $to, string $subject, string $html): void
    {
        try {
            $this->mailer->clear();
            $this->mailer->setFrom(
                env('email.fromEmail', 'noreply@oposmanager.com'),
                env('email.fromName', 'OpoTime')
            );
            $this->mailer->setTo($to);
            $this->mailer->setSubject($subject);
            $this->mailer->setMailType('html');
            $this->mailer->setMessage($html);
            $this->mailer->send();
        } catch (\Throwable $e) {
            log_message('error', '[EmailService] Failed to send to ' . $to . ': ' . $e->getMessage());
        }
    }

    private function getAdminEmail(): string
    {
        $db = \Config\Database::connect();
        $adminRole = $db->table('roles')->where('name', 'admin')->get()->getRowArray();
        if (!$adminRole) {
            return '';
        }
        $admin = $db->table('users')
            ->where('role_id', $adminRole['id'])
            ->orderBy('id', 'ASC')
            ->get()->getRowArray();

        return $admin['email'] ?? '';
    }
}
