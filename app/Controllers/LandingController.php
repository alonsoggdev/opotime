<?php

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class LandingController extends BaseController
{
    private const SUPPORTED = ['es', 'en'];
    private const DEFAULT   = 'es';

    public function redirect(): RedirectResponse
    {
        return redirect()->to('/' . $this->detectLocale());
    }

    public function index(string $locale): RedirectResponse|string
    {
        if (!in_array($locale, self::SUPPORTED, true)) {
            return redirect()->to('/' . self::DEFAULT);
        }

        \Config\Services::language()->setLocale($locale);

        $db    = \Config\Database::connect();
        $plans = $db->table('subscription_plans')
            ->whereIn('name', ['monthly', 'yearly'])
            ->get()->getResultArray();

        $prices = [];
        foreach ($plans as $plan) {
            $prices[$plan['name']] = (float) $plan['price'];
        }

        $monthly = $prices['monthly'] ?? 9.99;
        $yearly  = $prices['yearly']  ?? 99.99;

        $yearlyEquiv   = $yearly / 12;
        $yearlySavings = ($monthly * 12) - $yearly;

        $appUrl = ENVIRONMENT === 'production'
            ? 'https://app.opotime.com'
            : 'http://localhost:5173';

        return view('landing/index', [
            'locale'        => $locale,
            'monthlyPrice'  => $monthly,
            'yearlyPrice'   => $yearly,
            'yearlyEquiv'   => $yearlyEquiv,
            'yearlySavings' => $yearlySavings,
            'appUrl'        => $appUrl,
            'betaEndDate'   => $this->getBetaEndDate($locale),
        ]);
    }

    public function privacy(string $locale): RedirectResponse|string
    {
        if (!in_array($locale, self::SUPPORTED, true)) {
            return redirect()->to('/' . self::DEFAULT . '/privacy');
        }
        \Config\Services::language()->setLocale($locale);
        return view('landing/privacy', ['locale' => $locale]);
    }

    public function terms(string $locale): RedirectResponse|string
    {
        if (!in_array($locale, self::SUPPORTED, true)) {
            return redirect()->to('/' . self::DEFAULT . '/terms');
        }
        \Config\Services::language()->setLocale($locale);
        return view('landing/terms', [
            'locale'      => $locale,
            'betaEndDate' => $this->getBetaEndDate($locale),
        ]);
    }

    private function getBetaEndDate(string $locale): string
    {
        $db      = \Config\Database::connect();
        $setting = $db->table('app_settings')->where('key', 'beta_end_date')->get()->getRowArray();
        $rawDate = $setting['value'] ?? '2026-07-01';

        $pattern   = $locale === 'en' ? 'MMMM d, yyyy' : "d 'de' MMMM 'de' yyyy";
        $formatter = new \IntlDateFormatter(
            $locale,
            \IntlDateFormatter::LONG,
            \IntlDateFormatter::NONE,
            null,
            null,
            $pattern
        );

        return $formatter->format(new \DateTime($rawDate));
    }

    private function detectLocale(): string
    {
        $header = $this->request->getHeaderLine('Accept-Language');

        preg_match_all('/([a-z]{2})(?:-[A-Z]{2})?(?:;q=[\d.]+)?/i', $header, $matches);

        foreach ($matches[1] as $lang) {
            $lang = strtolower($lang);
            if (in_array($lang, self::SUPPORTED, true)) {
                return $lang;
            }
        }

        return self::DEFAULT;
    }
}
