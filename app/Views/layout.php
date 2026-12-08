<?php
/**
 * Layout aplikasi (setelah login).
 *
 * @var string $content
 * @var string $title
 * @var array<string,mixed>|null $authUser
 * @var array<string,mixed>|null $authProfile
 * @var array<string,mixed>|null $authSettings
 * @var string $active
 * @var array<string,mixed>|null $bootstrap
 */

$appName  = (string) \CyberLab\Support\Config::get('app.name', 'CyberLab');
$title    = $title ?? 'Workstation';
$active   = $active ?? 'overview';
$authUser = $authUser ?? null;
$authProfile = $authProfile ?? null;
$authSettings = $authSettings ?? null;

$displayName = (string) ($authProfile['display_name'] ?? $authUser['username'] ?? '');
$avatar      = (string) ($authProfile['avatar'] ?? 'neon');
$initials    = strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]/', ' ', $displayName) ?: $displayName, 0, 2));
$role        = (string) ($authUser['role'] ?? 'user');
$reduced     = (int) ($authSettings['reduced_motion'] ?? 0) === 1;

$navItems = [
    ['key' => 'overview',  'label' => 'Overview',      'href' => '/',            'icon' => 'grid'],
    ['key' => 'challenges','label' => 'Challenges',    'href' => '/#challenges', 'icon' => 'flag'],
    ['key' => 'terminal',  'label' => 'Terminal',      'href' => '/#terminal',   'icon' => 'terminal'],
    ['key' => 'profile',   'label' => 'Profil',        'href' => '/profile.php', 'icon' => 'user'],
];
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
<body class="<?= $reduced ? 'reduced-motion' : '' ?>" data-theme="<?= e((string) ($authSettings['theme'] ?? 'dark')) ?>">
<div class="backdrop" aria-hidden="true"></div>

<div class="app-shell">
    <aside class="sidebar">
        <a class="side-brand" href="<?= e(url('/')) ?>">
            <span class="brand-glyph"><?= icon('shield', 20) ?></span>
            <span>
                <span class="name"><?= e($appName) ?></span>
                <span class="role">v<?= e((string) \CyberLab\Support\Config::get('app.version', '4.0')) ?> workstation</span>
            </span>
        </a>

        <nav class="side-nav" aria-label="Navigasi utama">
            <?php foreach ($navItems as $item): ?>
                <?php if ($item['key'] === 'profile' || $active !== ''): ?>
                    <a class="side-link <?= $active === $item['key'] ? 'active' : '' ?>"
                       href="<?= e(url($item['href'])) ?>">
                        <?= icon($item['icon'], 17) ?><span><?= e($item['label']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($role === 'admin'): ?>
                <a class="side-link <?= $active === 'admin' ? 'active' : '' ?>" href="<?= e(url('/admin/index.php')) ?>">
                    <?= icon('settings', 17) ?><span>Admin</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="side-foot">
            <div class="side-user">
                <span class="avatar avatar-sm av-<?= e($avatar) ?>"><?= e($initials !== '' ? $initials : '??') ?></span>
                <span style="min-width:0">
                    <span class="uname" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                        <?= e($displayName) ?>
                    </span>
                    <span class="uid">@<?= e((string) ($authUser['username'] ?? '')) ?></span>
                </span>
            </div>
            <form method="post" action="<?= e(url('/logout.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm btn-block">
                    <?= icon('logout', 15) ?> Keluar
                </button>
            </form>
        </div>
    </aside>

    <main class="main" id="main">
        <?= partial('partials/flash') ?>
        <?= $content ?>
    </main>
</div>

<div class="toasts" id="toasts" aria-live="polite" aria-atomic="true"></div>

<?php if (isset($bootstrap)): ?>
    <script type="application/json" id="cyberlab-data"><?= e_json($bootstrap) ?></script>
<?php endif; ?>
<script src="<?= e(asset('/assets/js/app.js')) ?>" defer></script>
<?php if (!empty($includeTerminal)): ?>
    <script src="<?= e(asset('/assets/js/terminal.js')) ?>" defer></script>
<?php endif; ?>
</body>
</html>
