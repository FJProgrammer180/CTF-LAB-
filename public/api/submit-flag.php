<?php

declare(strict_types=1);

/**
 * API: submit flag.
 *
 * Klien hanya mengirim challenge_id + flag. Poin, XP, status, dan user id
 * seluruhnya ditentukan server dari sesi terautentikasi dan dataset.
 */

use CyberLab\Middleware\Guard;
use CyberLab\Services\ChallengeService;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

Guard::requirePost();
$user = Guard::requireAuth();
Guard::requireCsrf();

$input       = request_input();
$challengeId = input_string($input, 'challenge_id');
$flag        = input_string($input, 'flag');

// Validasi tipe & ukuran input sebelum diproses lebih lanjut.
if ($challengeId === '' || !preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $challengeId)) {
    json_response(['ok' => false, 'code' => 'invalid_challenge', 'message' => 'ID challenge tidak valid.'], 422);
}

if (trim($flag) === '') {
    json_response(['ok' => false, 'code' => 'empty_flag', 'message' => 'Flag tidak boleh kosong.'], 422);
}

if (strlen($flag) > 256) {
    json_response(['ok' => false, 'code' => 'flag_too_long', 'message' => 'Flag terlalu panjang.'], 422);
}

$service = new ChallengeService();
$result  = $service->submit((int) $user['id'], $challengeId, $flag);

$status = match ($result['status']) {
    'solved'            => 200,
    'already_solved'    => 200,
    'incorrect'         => 422,
    'unknown_challenge' => 404,
    default             => 500,
};

json_response([
    'ok'      => $result['ok'],
    'code'    => $result['status'],
    'message' => $result['message'],
    'data'    => $result['data'],
], $status);
