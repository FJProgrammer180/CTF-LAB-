<?php
/**
 * Halaman error 500 (tanpa detail teknis).
 *
 * @var string|null $errorId
 */
$errorId = $errorId ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Terjadi kesalahan · CyberLab</title>
    <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
</head>
<body>
<div class="backdrop" aria-hidden="true"></div>
<div style="position:relative;z-index:1;min-height:100vh;display:grid;place-items:center;padding:24px">
    <div class="card card-pad" style="max-width:520px;text-align:center">
        <div class="brand-glyph" style="margin:0 auto 18px"><?= icon('warning', 22) ?></div>
        <h1 style="font-size:24px">Terjadi kesalahan pada server</h1>
        <p class="text-dim mt-2" style="font-size:14px">
            Permintaan Anda tidak dapat diselesaikan. Detail teknis sudah dicatat
            pada log server dan tidak ditampilkan di sini.
        </p>
        <p class="text-faint mono mt-2" style="font-size:12px">
            Bila masalah berlanjut, hubungi administrator dan sertakan waktu kejadian.
        </p>
        <a class="btn btn-primary mt-3" href="/login.php">Kembali ke halaman login</a>
    </div>
</div>
</body>
</html>
