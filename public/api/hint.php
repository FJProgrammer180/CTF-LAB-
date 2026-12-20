<?php

declare(strict_types=1);

/**
 * API: membuka hint challenge.
 *
 * Pemakaian hint dicatat di server (challenge_submissions.hints_used) dan
 * memengaruhi hadiah poin/XP ketika challenge diselesaikan.
 */

use CyberLab\Middleware\Guard;
use CyberLab\Services\ChallengeService;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

Guard::requirePost();
$user = Guard::requireAuth();
Guard::requireCsrf();

$input       = request_input();
$challengeId = input_string($input, 'challenge_id');
$index       = filter_var($input['index'] ?? 0, FILTER_VALIDATE_INT);

if ($challengeId === '' || !preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $challengeId)) {
    json_response(['ok' => false, 'code' => 'invalid_challenge', 'message' => 'ID challenge tidak valid.'], 422);
}

if ($index === false || $index < 0 || $index > 9) {
    json_response(['ok' => false, 'code' => 'invalid_index', 'message' => 'Index hint tidak valid.'], 422);
}

$result = (new ChallengeService())->revealHint((int) $user['id'], $challengeId, (int) $index);

json_response([
    'ok'      => $result['ok'],
    'message' => $result['message'],
    'data'    => $result['data'],
], $result['ok'] ? 200 : 422);
