<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class SettingsController extends BaseController
{
    public function index()
    {
        $db = \Config\Database::connect();

        $rawSettings = $db->table('app_settings')->get()->getResultArray();
        $settings    = array_column($rawSettings, 'value', 'key');

        $plans = $db->table('subscription_plans')->orderBy('id', 'ASC')->get()->getResultArray();

        $betaEnd    = $settings['beta_end_date'] ?? '2026-07-01';
        $betaActive = date('Y-m-d') <= $betaEnd;

        return view('admin/settings', [
            'adminEmail'   => session()->get('admin_user_email'),
            'activeNav'    => 'settings',
            'openMessages' => $db->tableExists('admin_messages')
                ? $db->table('admin_messages')->where('status', 'open')->countAllResults()
                : 0,
            'settings'     => $settings,
            'plans'        => $plans,
            'betaEnd'      => $betaEnd,
            'betaActive'   => $betaActive,
            'saved'        => $this->request->getGet('saved') === '1',
        ]);
    }

    public function save()
    {
        $db = \Config\Database::connect();

        // Beta settings
        $betaEndDate       = $this->request->getPost('beta_end_date') ?? '';
        $betaAlumniPrice   = (float) ($this->request->getPost('beta_alumni_price') ?? '3.99');

        if ($betaEndDate) {
            $this->upsert($db, 'beta_end_date', $betaEndDate);
        }
        $this->upsert($db, 'beta_alumni_price', number_format($betaAlumniPrice, 2, '.', ''));

        // Update beta_alumni plan price
        $db->table('subscription_plans')
            ->where('name', 'beta_alumni')
            ->update(['price' => number_format($betaAlumniPrice, 2, '.', '')]);

        // Plan prices
        $planPrices = $this->request->getPost('plan_price') ?? [];
        foreach ($planPrices as $planId => $price) {
            $price = (float) $price;
            if ($price >= 0) {
                $db->table('subscription_plans')
                    ->where('id', (int) $planId)
                    ->update(['price' => number_format($price, 2, '.', '')]);
            }
        }

        return redirect()->to('/admin/settings?saved=1');
    }

    private function upsert(\CodeIgniter\Database\BaseConnection $db, string $key, string $value): void
    {
        $exists = $db->table('app_settings')->where('key', $key)->countAllResults();
        if ($exists) {
            $db->table('app_settings')->where('key', $key)->update(['value' => $value, 'updated_at' => date('Y-m-d H:i:s')]);
        } else {
            $db->table('app_settings')->insert(['key' => $key, 'value' => $value, 'updated_at' => date('Y-m-d H:i:s')]);
        }
    }
}
