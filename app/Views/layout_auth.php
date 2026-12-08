<?php
/**
 * Layout untuk halaman login / registrasi.
 *
 * @var string $content
 * @var string $title
 * @var string $subtitle
 */

$appName = (string) \CyberLab\Support\Config::get('app.name', 'CyberLab');
$title   = $title ?? 'Masuk';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · <?= e($appName) ?></title>
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#0b1220"/><path d="M16 5l8 3.5v7.2c0 5-3.4 9-8 10.3-4.6-1.3-8-5.3-8-10.3V8.5L16 5z" fill="none" stroke="#22d3ee" stroke-width="2"/><path d="M12 16.5l3 3 5-6" fill="none" stroke="#a78bfa" stroke-width="2" stroke-linecap="round"/></svg>') ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
</head>
<body>
<div class="backdrop" aria-hidden="true"></div>

<div class="auth-shell">
    <section class="auth-brandside">
        <div class="brand-mark">
            <span class="brand-glyph"><?= icon('shield', 20) ?></span>
            <span><?= e($appName) ?> · v<?= e((string) \CyberLab\Support\Config::get('app.version', '4.0')) ?></span>
        </div>

        <div>
            <h1 class="auth-headline">
                Latihan keamanan siber<br>
                <span class="gradient-text">di workstation nyata.</span>
            </h1>
            <p class="auth-sub">
                Tantangan CTF, simulator terminal, dan pelacakan progres yang tersimpan
                di database — bukan sekadar simulasi di browser.
            </p>

            <div class="auth-stats">
                <div class="auth-stat">
                    <strong data-stat="challenges">12</strong>
                    <span>Challenge</span>
                </div>
                <div class="auth-stat">
                    <strong data-stat="categories">5</strong>
                    <span>Kategori</span>
                </div>
                <div class="auth-stat">
                    <strong>MySQL</strong>
                    <span>Persistent</span>
                </div>
            </div>

            <div class="auth-terminal" aria-hidden="true">
                <div class="term-bar">
                    <span class="dot red"></span><span class="dot amber"></span><span class="dot green"></span>
                </div>
                <div class="term-body">
                    <div><span class="cmd">$</span> cyberlab auth --status</div>
                    <div class="ok">[ok] session store : php-session (HttpOnly, SameSite=Lax)</div>
                    <div class="ok">[ok] password hash : password_hash() / bcrypt</div>
                    <div class="ok">[ok] database      : PDO + prepared statements</div>
                    <div><span class="cmd">$</span> <span class="term-caret"></span></div>
                </div>
            </div>
        </div>

        <p class="text-faint mono" style="font-size:11.5px">
            Gunakan hanya untuk latihan pada sistem milik Anda sendiri.
        </p>
    </section>

    <section class="auth-formside">
        <div class="auth-card">
            <?= partial('partials/flash') ?>
            <?= $content ?>
        </div>
    </section>
</div>

<div class="toasts" id="toasts" aria-live="polite" aria-atomic="true"></div>
<script src="<?= e(asset('/assets/js/app.js')) ?>" defer></script>
</body>
</html>
