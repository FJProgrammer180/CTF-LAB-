<?php
/**
 * Menampilkan pesan flash (sekali tampil).
 */
$success = \CyberLab\Support\Flash::successMessage();
$error   = \CyberLab\Support\Flash::errorMessage();
$info    = \CyberLab\Support\Flash::infoMessage();
$errors  = form_errors();
?>
<?php if ($success !== null): ?>
    <div class="alert alert-ok" role="status"><?= icon('check', 16) ?><span><?= e($success) ?></span></div>
<?php endif; ?>

<?php if ($error !== null): ?>
    <div class="alert alert-err" role="alert"><?= icon('warning', 16) ?><span><?= e($error) ?></span></div>
<?php endif; ?>

<?php if ($info !== null): ?>
    <div class="alert alert-info" role="status"><?= icon('info', 16) ?><span><?= e($info) ?></span></div>
<?php endif; ?>

<?php if ($errors !== [] && $error === null): ?>
    <div class="alert alert-err" role="alert">
        <?= icon('warning', 16) ?>
        <span>Periksa kembali isian formulir di bawah ini.</span>
    </div>
<?php endif; ?>
