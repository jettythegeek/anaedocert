<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/vendor/autoload.php';

date_default_timezone_set('Africa/Lagos');

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['_csrf_token']) || !hash_equals($_SESSION['_csrf_token'], $token)) {
        http_response_code(403);
        exit('Invalid or expired security token. Please refresh and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function base_url(string $path = ''): string
{
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $dir = str_replace('\\', '/', dirname($scriptName));
        // Normalize when called from /admin or /api subdirectories
        $dir = preg_replace('#/(admin|api)(/.*)?$#', '', $dir);
        $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim((string) $dir, '/');
    } else {
        $base = APP_URL;
    }

    if ($path === '') {
        return rtrim($base, '/');
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

function portal_base_url(): string
{
    $configured = trim((string) \App\Settings::get('portal_url', ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        return base_url();
    }
    return rtrim(APP_URL, '/');
}

function format_award_date(string $ymd): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', trim($ymd));
    if (!$dt) {
        try {
            $dt = new DateTimeImmutable($ymd);
        } catch (Throwable) {
            return 'Awarded on ' . $ymd;
        }
    }
    $day = (int) $dt->format('j');
    $suffix = 'th';
    if (!in_array($day % 100, [11, 12, 13], true)) {
        $suffix = match ($day % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
    return sprintf('Awarded this %d%s day of %s, %s', $day, $suffix, $dt->format('F'), $dt->format('Y'));
}

function format_human_date(string $ymd): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', trim($ymd));
    if (!$dt) {
        return $ymd;
    }
    return $dt->format('j M Y');
}

function slugify_filename(string $value): string
{
    $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($value));
    $clean = trim((string) $clean, '_.-');
    return $clean !== '' ? $clean : 'file';
}
