<?php
/**
 * Halaman error 403.
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Akses ditolak · CyberLab</title>
    <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
</head>
<body>
<div class="backdrop" aria-hidden="true"></div>
<div style="position:relative;z-index:1;min-height:100vh;display:grid;place-items:center;padding:24px">
    <div class="card card-pad" style="max-width:480px;text-align:center">
        <div class="brand-glyph" style="margin:0 auto 18px"><?= icon('lock', 22) ?></div>
        <h1 style="font-size:24px">Akses ditolak</h1>
        <p class="text-dim mt-2" style="font-size:14px">
            Akun Anda tidak memiliki izin untuk membuka halaman ini.
        </p>
        <a class="btn btn-ghost mt-3" href="<?= e(url('/')) ?>">Kembali ke workstation</a>
    </div>
</div>
</body>
</html>
