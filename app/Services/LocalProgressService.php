<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ImportRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SubmissionRepository;
use CyberLab\Support\Config;
use CyberLab\Support\Database;
use CyberLab\Support\Logger;
use PDO;
use Throwable;

/**
 * Migrasi progres dari localStorage ke akun pengguna.
 *
 * Prinsip:
 * - Total XP/poin dari klien TIDAK dipercaya. Hadiah dihitung ulang dari
 *   dataset server (hash flag tetap tidak pernah dikirim ke klien).
 * - Hanya ID challenge yang ada di dataset yang diterima.
 * - Setiap payload (hash isi) hanya dapat diklaim sekali per akun, sehingga
 *   memanggil endpoint dua kali tidak menambah poin.
 */
final class LocalProgressService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool, status:string, message:string, data:array<string,mixed>}
     */
    public function import(int $userId, array $payload): array
    {
        $rawSolved = $payload['solved'] ?? $payload['challenges'] ?? [];

        if (!is_array($rawSolved)) {
            return [
                'ok'      => false,
                'status'  => 'invalid_payload',
                'message' => 'Format data progres lokal tidak dikenali.',
                'data'    => [],
            ];
        }

        $max = (int) Config::get('app.local_import.max_items', 200);
        $rawSolved = array_slice($rawSolved, 0, $max);

        $requested = [];

        foreach ($rawSolved as $item) {
            if (is_string($item)) {
                $requested[] = $item;
            } elseif (is_array($item) && isset($item['id']) && is_string($item['id'])) {
                $requested[] = $item['id'];
            } elseif (is_array($item) && isset($item['challenge_id']) && is_string($item['challenge_id'])) {
                $requested[] = $item['challenge_id'];
            }
        }

        $requested = array_values(array_unique(array_map('trim', $requested)));

        if ($requested === []) {
            Logger::info('Import progres lokal: tidak ada ID yang dapat diproses', ['user_id' => $userId]);

            return [
                'ok'      => true,
                'status'  => 'nothing_to_import',
                'message' => 'Tidak ada progres lokal yang dapat diimpor.',
                'data'    => ['imported' => 0, 'skipped' => 0],
            ];
        }

        // Validasi terhadap dataset nyata.
        $valid   = [];
        $skipped = 0;

        foreach ($requested as $id) {
            if (ChallengeCatalog::find($id) !== null) {
                $valid[] = $id;
            } else {
                $skipped++;
            }
        }

        sort($valid);
        $payloadHash = hash('sha256', json_encode(['v' => 1, 'ids' => $valid]) ?: '');

        $imports = new ImportRepository($this->pdo);

        if ($imports->find($userId, $payloadHash) !== null) {
            return [
                'ok'      => false,
                'status'  => 'already_imported',
                'message' => 'Progres lokal ini sudah pernah diimpor ke akun Anda. Tidak ada hadiah tambahan.',
                'data'    => ['imported' => 0, 'skipped' => count($valid)],
            ];
        }

        try {
            $result = Database::transaction(function (PDO $pdo) use ($userId, $valid, $skipped, $payloadHash): array {
                $submissions  = new SubmissionRepository($pdo);
                $progressRepo = new ProgressRepository($pdo);
                $importRepo   = new ImportRepository($pdo);
                $activityRepo = new ActivityRepository($pdo);

                $awardedXp     = 0;
                $awardedPoints = 0;
                $imported      = 0;
                $alreadySolved = 0;

                foreach ($valid as $challengeId) {
                    $challenge = ChallengeCatalog::find($challengeId);

                    if ($challenge === null) {
                        $skipped++;
                        continue;
                    }

                    if (!$submissions->markSolved($userId, $challengeId)) {
                        // Sudah pernah diselesaikan: tidak ada hadiah kedua.
                        $alreadySolved++;
                        continue;
                    }

                    $awardedPoints += (int) $challenge['points'];
                    $awardedXp     += (int) $challenge['xp'];
                    $imported++;
                }

                if ($imported > 0) {
                    $progress = $progressRepo->findByUserId($userId);

                    if ($progress === null) {
                        $progressRepo->createDefault($userId);
                        $progress = $progressRepo->findByUserId($userId);
                    }

                    $newXp    = (int) ($progress['total_xp'] ?? 0) + $awardedXp;
                    $newLevel = LevelService::levelForXp($newXp);

                    $progressRepo->addRewards($userId, $awardedXp, $awardedPoints, $imported, $newLevel);

                    (new AchievementService())->evaluate($userId, $pdo);
                    $activityRepo->log($userId, 'local_import', sprintf(
                        'Impor progres lokal: %d challenge, +%d poin, +%d XP',
                        $imported,
                        $awardedPoints,
                        $awardedXp
                    ));
                }

                $importRepo->record($userId, $payloadHash, $imported, $skipped + $alreadySolved, $awardedXp, $awardedPoints);

                return [
                    'imported'       => $imported,
                    'skipped'        => $skipped,
                    'already_solved' => $alreadySolved,
                    'awarded_points' => $awardedPoints,
                    'awarded_xp'     => $awardedXp,
                ];
            });
        } catch (Throwable $e) {
            Logger::exception($e, 'Gagal mengimpor progres lokal');

            return [
                'ok'      => false,
                'status'  => 'storage_error',
                'message' => 'Impor dibatalkan karena gangguan database. Data lokal Anda tetap aman; coba lagi nanti.',
                'data'    => [],
            ];
        }

        return [
            'ok'      => true,
            'status'  => 'imported',
            'message' => sprintf(
                '%d challenge diimpor (%d dilewati, %d sudah pernah selesai). +%d poin, +%d XP.',
                (int) $result['imported'],
                (int) $result['skipped'],
                (int) $result['already_solved'],
                (int) $result['awarded_points'],
                (int) $result['awarded_xp']
            ),
            'data'    => $result,
        ];
    }
}
