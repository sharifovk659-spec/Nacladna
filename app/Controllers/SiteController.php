<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Models\Subscription;
use App\Services\BillingService;
use App\Services\LeadService;
use App\Services\RateLimiter;

/** PHASE 14 — public marketing site (FR-27): ru/tj, server-rendered, pilot signup lands a lead in Super Admin. */
class SiteController
{
    public const PAGES = ['home' => '/site', 'features' => '/features', 'solutions' => '/solutions', 'pricing' => '/pricing', 'demo' => '/demo', 'academy' => '/academy', 'support' => '/help',
        'register' => '/register', 'login' => '/login', 'recover' => '/recover', 'contacts' => '/contacts', 'faq' => '/faq',
        'connect' => '/connect-telegram', 'privacy' => '/privacy', 'terms' => '/terms'];

    public const FEATURES = ['sales', 'clients', 'warehouse', 'agents', 'finance', 'team'];

    /** True when the request came to the dedicated marketing hostname, so "/" is the public site there. */
    public static function isMarketingHost(): bool
    {
        $host = strtolower((string)($_ENV['MARKETING_HOST'] ?? ''));
        return $host !== '' && strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) === $host;
    }

    /**
     * Contact cards of /contacts: only values that are really configured and well formed.
     * CONTACT_* from the environment win; the Super Admin "support channel" setting fills a gap.
     */
    public static function contactChannels(array $env, string $support = ''): array
    {
        $parse = static function (string $type, string $v): ?array {
            $v = trim($v);
            $digits = preg_replace('/\D/', '', $v);
            $isPhone = preg_match('/^\+?[0-9 ()-]{7,20}$/', $v) && strlen($digits) >= 7;
            if ($type === 'telegram') {
                return preg_match('/^(?:@|(?:https?:\/\/)?t\.me\/)([A-Za-z0-9_]{5,32})$/', $v, $m)
                    ? ['type' => $type, 'value' => '@' . $m[1], 'href' => 'https://t.me/' . $m[1]] : null;
            }
            if ($type === 'email') {
                return filter_var($v, FILTER_VALIDATE_EMAIL) ? ['type' => $type, 'value' => $v, 'href' => 'mailto:' . $v] : null;
            }
            if (!$isPhone) { return null; }
            return ['type' => $type, 'value' => $v, 'href' => $type === 'whatsapp' ? 'https://wa.me/' . $digits : 'tel:+' . $digits];
        };
        $out = [];
        $bot = ltrim(trim((string)($env['SUPPORT_BOT_USERNAME'] ?? '')), '@');
        foreach (['telegram', 'whatsapp', 'phone', 'email'] as $type) {
            $c = $type === 'telegram' && $bot !== '' ? $parse($type, '@' . $bot) : null;
            $c = $c ?: $parse($type, (string)($env['CONTACT_' . strtoupper($type)] ?? ''));
            if (!$c) {
                $c = $type === 'whatsapp' ? null : $parse($type, $support);
            }
            if ($c) { $out[] = $c; }
        }
        return $out;
    }

    private static function lang(): string
    {
        $q = $_GET['lang'] ?? null;
        if ($q === 'ru' || $q === 'tj') {
            setcookie('site_lang', $q, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
            return $q;
        }
        return ($_COOKIE['site_lang'] ?? '') === 'tj' ? 'tj' : 'ru';
    }

    private function render(string $page, array $data = []): void
    {
        $lang = self::lang();
        $t = static fn(string $ru, string $tj): string => $lang === 'tj' ? $tj : $ru;
        $h = static fn($v): string => htmlspecialchars((string)$v);
        $bot = ltrim(trim((string)($_ENV['TELEGRAM_BOT_USERNAME'] ?? '')), '@');
        $botUrl = preg_match('/^[A-Za-z0-9_]{5,32}$/', $bot) ? 'https://t.me/' . $bot : '/mini-app';
        $base = isset($_ENV['MARKETING_HOST']) && $_ENV['MARKETING_HOST'] !== ''
            ? 'https://' . $_ENV['MARKETING_HOST'] : rtrim((string)($_ENV['APP_URL'] ?? ''), '/');
        $path = $page === 'home' && self::isMarketingHost() ? '/' : ($page === 'feature' ? '/features/' . $data['slug'] : (self::PAGES[$page] ?? '/site'));
        $gaId = preg_match('/^G-[A-Z0-9]{6,12}$/', (string)($_ENV['MARKETING_GA_ID'] ?? '')) ? $_ENV['MARKETING_GA_ID'] : '';
        $consent = $_COOKIE['site_consent'] ?? '';
        $trialDays = Subscription::trialDays();
        $supportContact = BillingService::setting('support_contact');
        extract($data);
        ob_start();
        require ROOT_DIR . '/views/site/_parts.php';
        require ROOT_DIR . "/views/site/{$page}.php";
        $content = ob_get_clean();
        require ROOT_DIR . '/views/site/layout.php';
    }

    public function home(): void { $this->render('home', ['plans' => BillingService::plans(true)]); }
    public function features(): void { $this->render('features'); }
    public function solutions(): void { $this->render('solutions'); }
    public function pricing(): void { $this->render('pricing', ['plans' => BillingService::plans(true)]); }
    public function demo(): void { $this->render('demo'); }
    public function login(): void { $this->render('login'); }
    public function faq(): void { $this->render('faq'); }
    public function academy(): void { $this->render('academy'); }
    public function support(): void { $this->render('support'); }
    public function feature(string $slug): void
    {
        if (!in_array($slug, self::FEATURES, true)) {
            http_response_code(404);
            $this->render('features');
            return;
        }
        $this->render('feature', ['slug' => $slug]);
    }
    public function connect(): void { $this->render('connect'); }
    public function privacy(): void { $this->render('privacy'); }
    public function terms(): void { $this->render('terms'); }
    public function register(): void { $this->form('register'); }
    public function recover(): void { $this->form('recover'); }
    public function contacts(): void { $this->form('contacts'); }

    private function form(string $page): void
    {
        $error = $_SESSION['site_error'] ?? null;
        $old = $_SESSION['site_old'] ?? [];
        unset($_SESSION['site_error'], $_SESSION['site_old']);
        $this->render($page, ['error' => $error, 'old' => $old, 'sent' => isset($_GET['sent'])]);
    }

    public function submitRegister(): void { $this->lead('pilot', '/register'); }
    public function submitRecover(): void { $this->lead('recovery', '/recover'); }
    public function submitContacts(): void { $this->lead('contact', '/contacts'); }

    private function lead(string $type, string $back): void
    {
        Csrf::verifyRequest();
        // Honeypot: humans never see the field; bots get the same success page and nothing is stored.
        if (trim((string)($_POST['website'] ?? '')) !== '') { Response::redirect($back . '?sent=1'); }
        $r = (new RateLimiter())->consume('lead:' . RateLimiter::clientIp(), (int)($_ENV['RATE_LIMIT_LEAD'] ?? 5), 600);
        try {
            if (!$r['allowed']) { throw new \RuntimeException('rate'); }
            $leadId = LeadService::create($type, $_POST, self::lang());
            if ($type === 'contact') {
                // The lead is already saved; the console copy must never turn a success into an error.
                try { \App\Services\SupportService::fromLead($leadId); } catch (\Throwable $e) { Logger::error('Site request not copied to support: ' . $e->getMessage()); }
            }
        } catch (\RuntimeException $e) {
            if ($e instanceof \PDOException) {
                Logger::error('Lead not stored: ' . $e->getCode());
                $_SESSION['site_error'] = 'server';
            } else {
                $_SESSION['site_error'] = $e->getMessage();
            }
            $_SESSION['site_old'] = array_intersect_key($_POST, array_flip(['name', 'company', 'contact', 'message']));
            Response::redirect($back);
        }
        Response::redirect($back . '?sent=1');
    }

    public function sitemap(): void
    {
        $base = rtrim((string)(!empty($_ENV['MARKETING_HOST']) ? 'https://' . $_ENV['MARKETING_HOST'] : ($_ENV['APP_URL'] ?? '')), '/');
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (self::PAGES as $key => $path) {
            if ($key === 'recover' || $key === 'connect') { continue; }
            if ($key === 'home' && !empty($_ENV['MARKETING_HOST'])) { $path = '/'; }
            foreach (['ru', 'tj'] as $l) { echo '<url><loc>' . htmlspecialchars($base . $path . '?lang=' . $l) . '</loc></url>'; }
        }
        foreach (self::FEATURES as $slug) {
            foreach (['ru', 'tj'] as $l) { echo '<url><loc>' . htmlspecialchars($base . '/features/' . $slug . '?lang=' . $l) . '</loc></url>'; }
        }
        echo '</urlset>';
    }

    public function robots(): void
    {
        $base = rtrim((string)(!empty($_ENV['MARKETING_HOST']) ? 'https://' . $_ENV['MARKETING_HOST'] : ($_ENV['APP_URL'] ?? '')), '/');
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: /admin\nDisallow: /api/\nDisallow: /invoice/public/\nDisallow: /join/\nDisallow: /welcome/\nSitemap: {$base}/sitemap.xml\n";
    }
}
