<?php

declare(strict_types=1);

/**
 * Helper global (fungsi prosedural) untuk view dan controller.
 */

use CyberLab\Support\Config;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\SessionManager;
use CyberLab\Support\View;

/**
 * Escape output untuk konteks HTML (atribut maupun teks).
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Escape untuk konteks JSON di dalam atribut HTML.
 *
 * @param mixed $value
 */
function e_json($value): string
{
    return htmlspecialchars(
        json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Mengirim status HTTP dengan aman.
 *
 * Bila output sudah terkirim (CLI/test), pemanggilan dibungkus @ agar warning
 * PHP tidak dipromosikan menjadi exception oleh error handler.
 */
function http_status(int $status): void
{
    if (headers_sent()) {
        @http_response_code($status);

        return;
    }

    http_response_code($status);
}

/**
 * Mengirim header HTTP dengan aman (lihat http_status()).
 */
function http_header(string $header, bool $replace = true, int $status = 0): void
{
    if (headers_sent()) {
        @header($header, $replace, $status);

        return;
    }

    header($header, $replace, $status);
}

/**
 * Header keamanan yang dikirim pada setiap respons HTML.
 *
 * CSP dibuat ketat: tidak ada skrip inline (bootstrap data dikirim sebagai
 * <script type="application/json">) sehingga script-src cukup 'self'.
 * Atribut style inline masih dipakai pada beberapa komponen tampilan,
 * karena itu style-src mengizinkan 'unsafe-inline' (tanpa skrip).
 *
 * @return array<string,string>
 */
function security_headers(): array
{
    return [
        'X-Content-Type-Options'  => 'nosniff',
        'X-Frame-Options'         => 'SAMEORIGIN',
        'Referrer-Policy'         => 'strict-origin-when-cross-origin',
        'Permissions-Policy'      => 'geolocation=(), microphone=(), camera=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Content-Security-Policy' => "default-src 'self'; "
            . "base-uri 'none'; "
            . "object-src 'none'; "
            . "frame-ancestors 'self'; "
            . "form-action 'self'; "
            . "img-src 'self' data:; "
            . "font-src 'self'; "
            . "style-src 'self' 'unsafe-inline'; "
            . "script-src 'self'; "
            . "connect-src 'self'",
    ];
}

/**
 * Mengirim seluruh header keamanan (idempoten).
 */
function send_security_headers(): void
{
    foreach (security_headers() as $name => $value) {
        http_header($name . ': ' . $value);
    }
}

/**
 * Membangun URL internal aplikasi.
 */
function url(string $path = '/'): string
{
    $base = (string) (Config::get('app.base_path', '') ?? '');
    $path = '/' . ltrim($path, '/');

    return $base . ($path === '/' ? '/' : $path);
}

/**
 * URL aset statis dengan cache-busting sederhana.
 */
function asset(string $path): string
{
    $path = '/' . ltrim($path, '/');
    $file = CL_ROOT . '/public' . $path;
    $ver  = is_file($file) ? (string) filemtime($file) : (string) Config::get('app.version', '1');

    return url($path) . '?v=' . substr(md5($ver), 0, 8);
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/**
 * Nilai lama form (hanya field aman, tidak pernah password).
 *
 * @param mixed $default
 * @return mixed
 */
function old(string $key, $default = '')
{
    $old = Flash::oldInput();

    return $old[$key] ?? $default;
}

/**
 * @return array<string,string>
 */
function form_errors(): array
{
    return Flash::errors();
}

function error_for(string $field): ?string
{
    return Flash::errors()[$field] ?? null;
}

/**
 * @param mixed $data
 */
function view(string $template, array $data = []): void
{
    View::render($template, $data);
}

function redirect(string $path, int $status = 302): void
{
    if (defined('CL_TESTING') && CL_TESTING) {
        throw new \CyberLab\Support\HttpException($status, null, 'redirect:' . $path);
    }

    if (!headers_sent()) {
        http_header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)), true, $status);
    }
    exit;
}

/**
 * Merender potongan view menjadi string (untuk layout).
 */
function partial(string $template, array $data = []): string
{
    return View::capture($template, $data);
}

function is_authenticated(): bool
{
    return \CyberLab\Auth\Auth::check();
}

function current_user(): ?array
{
    return \CyberLab\Auth\Auth::user();
}

/**
 * Format tanggal ramah-baca (menerima NULL).
 */
function fmt_date(?string $datetime, string $format = 'd M Y, H:i'): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }

    $ts = strtotime($datetime);

    return $ts === false ? '—' : date($format, $ts);
}

function fmt_relative(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }

    $ts   = strtotime($datetime);
    $diff = time() - (int) $ts;

    if ($diff < 60) {
        return 'baru saja';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' jam lalu';
    }
    if ($diff < 2592000) {
        return floor($diff / 86400) . ' hari lalu';
    }

    return date('d M Y', (int) $ts);
}

/**
 * Baca nilai POST sebagai string (selalu string, tidak pernah array).
 *
 * @param mixed $default
 */
/**
 * Menggabungkan input form ($_POST) dengan body JSON bila dikirim sebagai
 * application/json. Endpoint API menerima kedua format, tetapi hanya nilai
 * yang lolos validasi yang dipakai.
 *
 * @return array<string,mixed>
 */
function request_input(): array
{
    static $cached = null;

    if ($cached !== null) {
        return $cached;
    }

    $input = $_POST;

    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));

    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                $input = array_merge($input, $decoded);
            }
        }
    }

    $cached = $input;

    return $cached;
}

/**
 * Membaca nilai string dari input gabungan (form/JSON).
 *
 * @param array<string,mixed> $input
 */
function input_string(array $input, string $key, string $default = ''): string
{
    $value = $input[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

function post_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function wants_json(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xhr    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

    return str_contains($accept, 'application/json') || strtolower($xhr) === 'xmlhttprequest';
}

/**
 * Mengirim respons JSON lalu berhenti.
 *
 * @param mixed $payload
 */
function json_response($payload, int $status = 200): void
{
    if (defined('CL_TESTING') && CL_TESTING) {
        throw new \CyberLab\Support\HttpException(
            $status,
            is_array($payload) ? $payload : ['payload' => $payload],
            'json:' . $status
        );
    }

    if (!headers_sent()) {
        http_status($status);
        http_header('Content-Type: application/json; charset=UTF-8');
        http_header('X-Content-Type-Options: nosniff');
        http_header('Cache-Control: no-store');
    }

    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Session helper.
 *
 * @param mixed $default
 * @return mixed
 */
function session_get(string $key, $default = null)
{
    return SessionManager::get($key, $default);
}

/**
 * Ikon SVG inline (stroke-based, 24x24) agar tidak ada request tambahan
 * dan tidak bergantung pada ikon font eksternal.
 */
function icon(string $name, int $size = 18, string $class = ''): string
{
    static $paths = [
        'grid'      => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'flag'      => '<path d="M4 21V4"/><path d="M4 4h11l-1.5 4L15 12H4"/>',
        'terminal'  => '<rect x="2.5" y="4" width="19" height="16" rx="2.5"/><path d="M6.5 9.5 9 12l-2.5 2.5"/><path d="M11.5 15h6"/>',
        'user'      => '<circle cx="12" cy="8" r="3.6"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>',
        'shield'    => '<path d="M12 3 5 6v6c0 4.2 2.9 7.6 7 9 4.1-1.4 7-4.8 7-9V6l-7-3Z"/><path d="m9.2 12 2 2 3.6-3.8"/>',
        'logout'    => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h9"/>',
        'bolt'      => '<path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z"/>',
        'layers'    => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
        'ghost'     => '<path d="M5 20V10a7 7 0 0 1 14 0v10l-2.3-1.6L14.3 20l-2.3-1.6L9.7 20l-2.4-1.6L5 20Z"/><path d="M9.5 10h.01M14.5 10h.01"/>',
        'crown'     => '<path d="M3 17h18l-1.5-9-4.5 3.5L12 5 9 11.5 4.5 8 3 17Z"/>',
        'cipher'    => '<rect x="4" y="10" width="16" height="10" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path d="M12 14v2"/>',
        'globe'     => '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17"/><path d="M12 3.5c2.5 2.4 2.5 14.6 0 17-2.5-2.4-2.5-14.6 0-17Z"/>',
        'magnifier' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'chip'      => '<rect x="7" y="7" width="10" height="10" rx="2"/><path d="M10 3v2M14 3v2M10 19v2M14 19v2M3 10h2M3 14h2M19 10h2M19 14h2"/>',
        'puzzle'    => '<path d="M10 4a2 2 0 1 1 4 0v1h3a1 1 0 0 1 1 1v3h1a2 2 0 1 1 0 4h-1v3a1 1 0 0 1-1 1h-3v1a2 2 0 1 1-4 0v-1H6a1 1 0 0 1-1-1v-3H4a2 2 0 1 1 0-4h1V6a1 1 0 0 1 1-1h4V4Z"/>',
        'star'      => '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1.1 5.9L12 17l-5.3 2.7 1.1-5.9L3.5 9.7l5.9-.8L12 3.5Z"/>',
        'arrow-up'  => '<path d="M12 20V5"/><path d="m5.5 11.5 6.5-6.5 6.5 6.5"/>',
        'archive'   => '<rect x="3" y="4" width="18" height="4" rx="1.5"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/>',
        'lock'      => '<rect x="4.5" y="10.5" width="15" height="10" rx="2.4"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>',
        'check'     => '<path d="m4.5 12.5 5 5 10-11"/>',
        'x'         => '<path d="M6 6l12 12M18 6 6 18"/>',
        'eye'       => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'   => '<path d="M4 4l16 16"/><path d="M9.9 5.9A9.4 9.4 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-3.2 3.9"/><path d="M6.2 7.6A17 17 0 0 0 2.5 12S6 18.5 12 18.5c1.3 0 2.5-.3 3.6-.7"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'search'    => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'settings'  => '<circle cx="12" cy="12" r="3.2"/><path d="M19.4 14.5a7.6 7.6 0 0 0 0-5l1.6-1.2-1.8-3.1-1.9.8a7.7 7.7 0 0 0-4.3-2.5L12.6 1h-3.2l-.4 2.5A7.7 7.7 0 0 0 4.7 6l-1.9-.8L1 8.3l1.6 1.2a7.6 7.6 0 0 0 0 5L1 15.7 2.8 18.8l1.9-.8a7.7 7.7 0 0 0 4.3 2.5l.4 2.5h3.2l.4-2.5a7.7 7.7 0 0 0 4.3-2.5l1.9.8 1.8-3.1-1.6-1.2Z"/>',
        'refresh'   => '<path d="M20 12a8 8 0 1 1-2.6-5.9"/><path d="M20 4v5h-5"/>',
        'clock'     => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'download'  => '<path d="M12 4v10"/><path d="m7.5 10.5 4.5 4.5 4.5-4.5"/><path d="M5 19h14"/>',
        'users'     => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3 19.5a6 6 0 0 1 12 0"/><path d="M16 6.2a3.2 3.2 0 0 1 0 6.1"/><path d="M17.5 19.5a5.6 5.6 0 0 0-2-4.3"/>',
        'activity'  => '<path d="M3 12h4l2.5-6 4 12L16 12h5"/>',
        'warning'   => '<path d="M12 4 2.8 20h18.4L12 4Z"/><path d="M12 10v4"/><path d="M12 17h.01"/>',
        'info'      => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5"/><path d="M12 8h.01"/>',
    ];

    $body = $paths[$name] ?? $paths['info'];

    return sprintf(
        '<svg class="ic %s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
        e($class),
        $size,
        $size,
        $body
    );
}
