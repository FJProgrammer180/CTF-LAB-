<?php
/**
 * Halaman profil.
 *
 * @var array<string,mixed> $dashboard
 * @var array<string,mixed> $stats
 * @var array<string,mixed> $authUser
 */

use CyberLab\Services\ProfileService;

$profile  = $dashboard['profile'];
$settings = $dashboard['settings'];
$user     = $dashboard['user'];
$level    = $dashboard['level'];
$errors   = form_errors();

$displayName = (string) $profile['display_name'];
$avatar      = (string) $profile['avatar'];
$initials    = strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]/', ' ', $displayName) ?: $displayName, 0, 2));

$avatarLabels = [
    'neon'   => 'Neon',
    'violet' => 'Violet',
    'ember'  => 'Ember',
    'matrix' => 'Matrix',
    'ice'    => 'Ice',
    'mono'   => 'Mono',
];
?>

<header class="topbar">
    <div>
        <p class="eyebrow">Akun</p>
        <h1>Pengaturan profil</h1>
        <p class="lead">Kelola identitas tampilan, preferensi, dan keamanan akun Anda.</p>
    </div>
    <div class="topbar-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/')) ?>"><?= icon('grid', 15) ?> Kembali ke workstation</a>
    </div>
</header>

<div class="grid-2">
    <div class="stack">
        <div class="card card-pad">
            <div class="row" style="gap:18px;align-items:center">
                <span class="avatar avatar-lg av-<?= e($avatar) ?>"><?= e($initials !== '' ? $initials : '??') ?></span>
                <div style="min-width:0">
                    <h2 style="font-size:20px"><?= e($displayName) ?></h2>
                    <p class="mono text-faint" style="font-size:12.6px">@<?= e((string) $user['username']) ?> · <?= e((string) $user['role']) ?></p>
                    <div class="row mt-1">
                        <span class="chip chip-cyan"><?= icon('bolt', 13) ?> <?= (int) $stats['total_xp'] ?> XP</span>
                        <span class="chip chip-violet"><?= icon('flag', 13) ?> <?= (int) $stats['total_points'] ?> poin</span>
                        <span class="chip chip-amber"><?= icon('star', 13) ?> level <?= (int) $stats['current_level'] ?></span>
                    </div>
                </div>
            </div>

            <?php if (!empty($profile['bio'])): ?>
                <p class="text-dim mt-2" style="font-size:13.6px"><?= e((string) $profile['bio']) ?></p>
            <?php endif; ?>

            <div class="grid-2-even mt-3">
                <div>
                    <p class="eyebrow">Detail akun</p>
                    <div class="list mt-1">
                        <div class="list-row"><span class="grow text-dim">Username</span><span class="mono"><?= e((string) $user['username']) ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Email</span><span class="mono"><?= e((string) $user['email']) ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Role</span><span class="badge"><?= e((string) $user['role']) ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Terdaftar</span><span class="mono"><?= e(fmt_date((string) $user['created_at'])) ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Login terakhir</span><span class="mono"><?= e(fmt_date($user['last_login_at'] ?? null)) ?></span></div>
                    </div>
                </div>
                <div>
                    <p class="eyebrow">Statistik CTF</p>
                    <div class="list mt-1">
                        <div class="list-row"><span class="grow text-dim">Challenge solved</span><span class="mono"><?= (int) $stats['challenges_solved'] ?>/<?= (int) $dashboard['catalog']['total'] ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Peringkat</span><span class="mono">#<?= (int) $stats['rank'] ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Achievement</span><span class="mono"><?= (int) $stats['achievement_count'] ?></span></div>
                        <div class="list-row"><span class="grow text-dim">Progres level</span><span class="mono"><?= (int) $level['percent'] ?>%</span></div>
                    </div>
                    <div class="progress thin mt-1"><span style="width: <?= (int) $level['percent'] ?>%"></span></div>
                    <p class="text-faint mt-1" style="font-size:11.8px">
                        Email tidak dapat diubah sendiri karena aplikasi belum memiliki layanan
                        verifikasi email. Hubungi administrator untuk perubahan email.
                    </p>
                </div>
            </div>
        </div>

        <div class="card card-pad">
            <div class="card-title">
                <h2>Edit profil</h2>
                <span class="sub">tersimpan ke tabel user_profiles</span>
            </div>

            <form method="post" action="<?= e(url('/profile.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">

                <div class="field">
                    <label for="display_name">Nama tampilan</label>
                    <input type="text" id="display_name" name="display_name" maxlength="64" required
                           value="<?= e((string) old('display_name', $displayName)) ?>">
                    <?php if (isset($errors['display_name'])): ?>
                        <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['display_name']) ?></span></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="bio">Bio <span class="hint">opsional, maks. 280 karakter</span></label>
                    <textarea id="bio" name="bio" maxlength="280" rows="3"
                              placeholder="Minat: web exploitation, forensics..."><?= e((string) old('bio', (string) ($profile['bio'] ?? ''))) ?></textarea>
                    <?php if (isset($errors['bio'])): ?>
                        <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['bio']) ?></span></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label>Avatar</label>
                    <input type="hidden" name="avatar" id="avatar-value" value="<?= e((string) old('avatar', $avatar)) ?>">
                    <div class="avatar-picker" id="avatar-picker">
                        <?php foreach (ProfileService::AVATARS as $option): ?>
                            <button type="button"
                                    class="avatar avatar-option av-<?= e($option) ?> <?= $option === $avatar ? 'selected' : '' ?>"
                                    data-avatar="<?= e($option) ?>"
                                    aria-label="Pilih avatar <?= e($avatarLabels[$option] ?? $option) ?>"
                                    aria-pressed="<?= $option === $avatar ? 'true' : 'false' ?>"></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="grid-2-even">
                    <div class="field">
                        <label for="theme">Tema</label>
                        <select id="theme" name="theme">
                            <?php foreach (ProfileService::THEMES as $themeOption): ?>
                                <option value="<?= e($themeOption) ?>" <?= $themeOption === ($settings['theme'] ?? 'dark') ? 'selected' : '' ?>>
                                    <?= e(ucfirst($themeOption)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="language">Bahasa</label>
                        <select id="language" name="language">
                            <?php foreach (ProfileService::LANGUAGES as $lang): ?>
                                <option value="<?= e($lang) ?>" <?= $lang === ($settings['language'] ?? 'id') ? 'selected' : '' ?>>
                                    <?= $lang === 'id' ? 'Bahasa Indonesia' : 'English' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <label class="checkline">
                    <input type="checkbox" name="reduced_motion" value="1" <?= (int) ($settings['reduced_motion'] ?? 0) === 1 ? 'checked' : '' ?>>
                    <span>Kurangi animasi (reduced motion) — berguna untuk kenyamanan visual.</span>
                </label>

                <button type="submit" class="btn btn-primary"><?= icon('check', 15) ?> Simpan perubahan</button>
            </form>
        </div>
    </div>

    <div class="stack">
        <div class="card card-pad">
            <div class="card-title">
                <h2>Keamanan</h2>
                <span class="sub">password_hash / bcrypt</span>
            </div>

            <p class="text-dim" style="font-size:13.2px">
                Password saat ini wajib diverifikasi sebelum password baru disimpan.
                Setelah berhasil, semua sesi aktif diakhiri dan Anda harus login kembali.
            </p>

            <form method="post" action="<?= e(url('/profile.php')) ?>" class="mt-2" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="field">
                    <label for="current_password">Password saat ini</label>
                    <div class="input-wrap">
                        <input type="password" id="current_password" name="current_password" autocomplete="current-password"
                               required style="padding-right:64px">
                        <button type="button" class="pw-toggle" data-pw-toggle="current_password">LIHAT</button>
                    </div>
                    <?php if (isset($errors['current_password'])): ?>
                        <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['current_password']) ?></span></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="new_password">Password baru <span class="hint">min. 10 karakter</span></label>
                    <div class="input-wrap">
                        <input type="password" id="new_password" name="new_password" autocomplete="new-password"
                               required style="padding-right:64px">
                        <button type="button" class="pw-toggle" data-pw-toggle="new_password">LIHAT</button>
                    </div>
                    <?php if (isset($errors['new_password'])): ?>
                        <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['new_password']) ?></span></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="new_password_confirm">Konfirmasi password baru</label>
                    <input type="password" id="new_password_confirm" name="new_password_confirm" autocomplete="new-password" required>
                    <?php if (isset($errors['new_password_confirm'])): ?>
                        <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['new_password_confirm']) ?></span></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-ghost"><?= icon('lock', 15) ?> Ubah password</button>
            </form>
        </div>

        <div class="card card-pad">
            <div class="card-title">
                <h2>Progres per kategori</h2>
                <span class="sub"><?= (int) $stats['challenges_solved'] ?> solved</span>
            </div>
            <div class="stack" style="gap:12px">
                <?php foreach ($stats['categories'] as $category): ?>
                    <div>
                        <div class="row-between" style="margin-bottom:5px">
                            <span style="font-size:13px"><?= e((string) $category['label']) ?></span>
                            <span class="mono text-faint" style="font-size:11.6px"><?= (int) $category['solved'] ?>/<?= (int) $category['total'] ?></span>
                        </div>
                        <div class="progress thin">
                            <span style="width: <?= (int) $category['percent'] ?>%; background: linear-gradient(90deg, <?= e((string) $category['color']) ?>, #8b5cf6)"></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card card-pad">
            <div class="card-title">
                <h2>Sesi &amp; keamanan</h2>
            </div>
            <div class="list">
                <div class="list-row"><span class="grow text-dim">Cookie sesi</span><span class="mono">HttpOnly · SameSite=Lax</span></div>
                <div class="list-row"><span class="grow text-dim">Regenerasi ID</span><span class="mono">saat login &amp; logout</span></div>
                <div class="list-row"><span class="grow text-dim">Proteksi CSRF</span><span class="mono">token per sesi</span></div>
                <div class="list-row"><span class="grow text-dim">Throttling login</span><span class="mono">aktif</span></div>
            </div>
        </div>
    </div>
</div>
