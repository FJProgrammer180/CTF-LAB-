<?php
/**
 * Halaman login.
 *
 * @var string $csrf
 * @var string|null $intended
 */

$errors = form_errors();
?>
<div class="card card-pad">
    <div class="form-head">
        <p class="eyebrow">Akses workstation</p>
        <h1>Masuk ke <?= e((string) \CyberLab\Support\Config::get('app.name', 'CyberLab')) ?></h1>
        <p>Gunakan username atau email yang terdaftar.</p>
    </div>

    <form method="post" action="<?= e(url('/login.php')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="field">
            <label for="login">Username atau email</label>
            <input type="text" id="login" name="login" value="<?= e((string) old('login')) ?>"
                   autocomplete="username" autocapitalize="off" spellcheck="false"
                   placeholder="n0va atau n0va@contoh.id" required autofocus
                   <?= isset($errors['login']) ? 'aria-invalid="true" class="has-error"' : '' ?>>
            <?php if (isset($errors['login'])): ?>
                <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['login']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="password">Password</label>
            <div class="input-wrap">
                <input type="password" id="password" name="password" autocomplete="current-password"
                       placeholder="••••••••••" required style="padding-right:64px"
                       <?= isset($errors['password']) ? 'aria-invalid="true" class="has-error"' : '' ?>>
                <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Tampilkan password">LIHAT</button>
            </div>
            <?php if (isset($errors['password'])): ?>
                <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['password']) ?></span></div>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Masuk ke workstation</button>
    </form>

    <div class="divider">belum punya akses?</div>

    <p class="form-footer">
        <a href="<?= e(url('/register.php')) ?>">Buat akun baru</a>
    </p>
</div>

<p class="text-faint mono mt-2" style="font-size:11.5px;text-align:center">
    Sesi dilindungi HttpOnly + SameSite=Lax · percobaan login dibatasi
</p>
