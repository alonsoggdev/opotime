<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\Exceptions\PageNotFoundException;

class FaqController extends BaseController
{
    public function index()
    {
        $db   = \Config\Database::connect();
        $faqs = $db->table('faqs')->orderBy('display_order', 'ASC')->get()->getResultArray();

        return view('admin/faqs/index', [
            'adminEmail'   => session()->get('admin_user_email'),
            'activeNav'    => 'faqs',
            'openMessages' => $db->table('admin_messages')->where('status', 'open')->countAllResults(),
            'faqs'         => $faqs,
        ]);
    }

    public function create()
    {
        $db = \Config\Database::connect();
        return view('admin/faqs/form', [
            'adminEmail'   => session()->get('admin_user_email'),
            'activeNav'    => 'faqs',
            'openMessages' => $db->table('admin_messages')->where('status', 'open')->countAllResults(),
            'faq'          => null,
        ]);
    }

    public function store()
    {
        $question = trim($this->request->getPost('question') ?? '');
        $answer   = trim($this->request->getPost('answer') ?? '');
        $order    = (int) ($this->request->getPost('display_order') ?? 0);
        $active   = (int) ($this->request->getPost('is_active') ?? 1);

        if ($question !== '' && $answer !== '') {
            \Config\Database::connect()->table('faqs')->insert([
                'question'      => $question,
                'answer'        => $answer,
                'display_order' => $order,
                'is_active'     => $active,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        }

        return redirect()->to('/admin/faqs');
    }

    public function edit(int $id)
    {
        $db  = \Config\Database::connect();
        $faq = $db->table('faqs')->where('id', $id)->get()->getRowArray();

        if (!$faq) {
            throw new PageNotFoundException("FAQ #$id no encontrada");
        }

        return view('admin/faqs/form', [
            'adminEmail'   => session()->get('admin_user_email'),
            'activeNav'    => 'faqs',
            'openMessages' => $db->table('admin_messages')->where('status', 'open')->countAllResults(),
            'faq'          => $faq,
        ]);
    }

    public function update(int $id)
    {
        $question = trim($this->request->getPost('question') ?? '');
        $answer   = trim($this->request->getPost('answer') ?? '');
        $order    = (int) ($this->request->getPost('display_order') ?? 0);
        $active   = (int) ($this->request->getPost('is_active') ?? 0);

        if ($question !== '' && $answer !== '') {
            \Config\Database::connect()->table('faqs')->where('id', $id)->update([
                'question'      => $question,
                'answer'        => $answer,
                'display_order' => $order,
                'is_active'     => $active,
            ]);
        }

        return redirect()->to('/admin/faqs');
    }

    public function delete(int $id)
    {
        \Config\Database::connect()->table('faqs')->where('id', $id)->delete();
        return redirect()->to('/admin/faqs');
    }
}
