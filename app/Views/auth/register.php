<?php
/**
 * Halaman registrasi.
 *
 * Nilai form yang aman (username/email) dipertahankan saat validasi gagal;
 * field password tidak pernah diisi ulang.
 */

$errors = form_errors();
?>
<div class="card card-pad">
    <div class="form-head">
        <p class="eyebrow">Registrasi operator</p>
        <h1>Buat akun <?= e((string) \CyberLab\Support\Config::get('app.name', 'CyberLab')) ?></h1>
        <p>Akun akan menyimpan progres CTF Anda secara permanen di database.</p>
    </div>

    <form method="post" action="<?= e(url('/register.php')) ?>" novalidate id="register-form">
        <?= csrf_field() ?>

        <div class="field">
            <label for="username">
                Username
                <span class="hint">3–24 karakter, huruf/angka/underscore</span>
            </label>
            <input type="text" id="username" name="username" value="<?= e((string) old('username')) ?>"
                   autocomplete="username" autocapitalize="off" spellcheck="false"
                   placeholder="n0va" required <?= isset($errors['username']) ? 'class="has-error" aria-invalid="true"' : '' ?>>
            <?php if (isset($errors['username'])): ?>
                <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['username']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e((string) old('email')) ?>"
                   autocomplete="email" spellcheck="false" placeholder="nama@contoh.id" required
                   <?= isset($errors['email']) ? 'class="has-error" aria-invalid="true"' : '' ?>>
            <?php if (isset($errors['email'])): ?>
                <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['email']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="password">
                Password
                <span class="hint">min. 10 karakter, 3 jenis karakter</span>
            </label>
            <div class="input-wrap">
                <input type="password" id="password" name="password" autocomplete="new-password"
                       placeholder="••••••••••••" required style="padding-right:64px"
                       <?= isset($errors['password']) ? 'class="has-error" aria-invalid="true"' : '' ?>>
                <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Tampilkan password">LIHAT</button>
            </div>
            <div class="progress thin mt-1" aria-hidden="true">
                <span id="pw-strength-bar" style="width:0%"></span>
            </div>
            <div class="text-faint mono" id="pw-strength-label" style="font-size:11px;margin-top:5px">kekuatan: —</div>
            <?php if (isset($errors['password'])): ?>
                <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['password']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="password_confirm">Konfirmasi password</label>
            <div class="input-wrap">
                <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password"
                       placeholder="ulangi password" required style="padding-right:64px"
                       <?= isset($errors['password_confirm']) ? 'class="has-error" aria-invalid="true"' : '' ?>>
                <button type="button" class="pw-toggle" data-pw-toggle="password_confirm" aria-label="Tampilkan password">LIHAT</button>
            </div>
            <?php if (isset($errors['password_confirm'])): ?>
                <div class="field-error"><?= icon('warning', 13) ?><span><?= e($errors['password_confirm']) ?></span></div>
            <?php endif; ?>
        </div>

        <label class="checkline">
            <input type="checkbox" name="terms" value="1" <?= old('terms') ? 'checked' : '' ?>>
            <span>
                Saya menyetujui syarat penggunaan: aktivitas hanya dilakukan pada sistem
                milik sendiri atau yang diizinkan, dan saya memahami akun ini menyimpan
                progres latihan saya.
            </span>
        </label>
        <?php if (isset($errors['terms'])): ?>
            <div class="field-error" style="margin-top:-8px;margin-bottom:12px">
                <?= icon('warning', 13) ?><span><?= e($errors['terms']) ?></span>
            </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary btn-block">Daftar &amp; buat akun</button>
    </form>

    <div class="divider">sudah punya akun?</div>

    <p class="form-footer">
        <a href="<?= e(url('/login.php')) ?>">Masuk ke workstation</a>
    </p>
</div>
