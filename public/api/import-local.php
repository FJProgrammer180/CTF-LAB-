<?php

declare(strict_types=1);

/**
 * API: impor progres localStorage (dengan persetujuan pengguna).
 *
 * Body: JSON { "solved": ["challenge-id", ...] }
 * Total XP/poin yang dikirim klien diabaikan sepenuhnya.
 */

use CyberLab\Middleware\Guard;
use CyberLab\Services\LocalProgressService;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

Guard::requirePost();
$user = Guard::requireAuth();
Guard::requireCsrf();

$raw = file_get_contents('php://input');
$raw = is_string($raw) ? $raw : '';

if ($raw === '') {
    // Dukungan form-encoded: solved[] = id
    $payload = ['solved' => $_POST['solved'] ?? []];
} else {
    if (strlen($raw) > 20000) {
        json_response(['ok' => false, 'code' => 'payload_too_large', 'message' => 'Data terlalu besar.'], 413);
    }

    $decoded = json_decode($raw, true);

    if (!is_array($decoded)) {
        json_response(['ok' => false, 'code' => 'invalid_json', 'message' => 'Data tidak valid.'], 422);
    }

    $payload = $decoded;
}

$result = (new LocalProgressService())->import((int) $user['id'], $payload);

json_response([
    'ok'      => $result['ok'],
    'code'    => $result['status'],
    'message' => $result['message'],
    'data'    => $result['data'],
], $result['ok'] ? 200 : 422);
