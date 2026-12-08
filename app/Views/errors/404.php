<?php
/**
 * Halaman error 404.
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Tidak ditemukan · CyberLab</title>
    <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
</head>
<body>
<div class="backdrop" aria-hidden="true"></div>
<div style="position:relative;z-index:1;min-height:100vh;display:grid;place-items:center;padding:24px">
    <div class="card card-pad" style="max-width:480px;text-align:center">
        <p class="eyebrow">Error 404</p>
        <h1 style="font-size:26px;margin-top:8px">Halaman tidak ditemukan</h1>
        <p class="text-dim mt-2" style="font-size:14px">Alamat yang Anda buka tidak tersedia di workstation ini.</p>
        <a class="btn btn-primary mt-3" href="<?= e(url('/')) ?>">Kembali ke workstation</a>
    </div>
</div>
</body>
</html>
