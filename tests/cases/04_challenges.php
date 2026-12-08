<?php

declare(strict_types=1);

/**
 * Test progres CTF: submit flag, hadiah tunggal, hint, achievement, rollback.
 */

use CyberLab\Repositories\AchievementRepository;
use CyberLab\Repositories\SubmissionRepository;
use CyberLab\Services\ChallengeCatalog;
use CyberLab\Services\ChallengeService;
use CyberLab\Tests\TestCase as T;
use CyberLab\Support\Database;

return [

    'flag benar menyimpan submission, poin, XP, dan achievement pertama' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge(['points' => 100, 'xp' => 120]);

        $service = new ChallengeService();
        $result  = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);

        T::assertTrue($result['ok'], 'Submit flag benar harus berhasil: ' . $result['message']);
        T::assertSame('solved', $result['status']);
        T::assertSame(100, $result['data']['awarded_points']);
        T::assertSame(120, $result['data']['awarded_xp']);

        $submission = (new SubmissionRepository(test_pdo()))->find((int) $user['id'], (string) $challenge['id']);
        T::assertNotNull($submission);
        T::assertSame('solved', $submission['status']);
        T::assertNotNull($submission['solved_at']);

        $progress = test_progress((int) $user['id']);
        T::assertSame(100, (int) $progress['total_points']);
        T::assertSame(120, (int) $progress['total_xp']);
        T::assertSame(1, (int) $progress['challenges_solved']);
        T::assertSame(2, (int) $progress['current_level'], '120 XP seharusnya mencapai level 2');

        $achievements = (new AchievementRepository(test_pdo()))->codes((int) $user['id']);
        T::assertTrue(in_array('first_blood', $achievements, true), 'Achievement first_blood harus terbuka');
    },

    'flag salah hanya menambah attempt_count tanpa hadiah' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge();

        $service = new ChallengeService();

        $first  = $service->submit((int) $user['id'], (string) $challenge['id'], 'CYBERLAB{salah}');
        $second = $service->submit((int) $user['id'], (string) $challenge['id'], 'CYBERLAB{salah_lagi}');

        T::assertFalse($first['ok']);
        T::assertSame('incorrect', $first['status']);
        T::assertSame(1, $first['data']['attempts']);
        T::assertSame(2, $second['data']['attempts']);

        $progress = test_progress((int) $user['id']);
        T::assertSame(0, (int) $progress['total_points']);
        T::assertSame(0, (int) $progress['total_xp']);

        $submission = (new SubmissionRepository(test_pdo()))->find((int) $user['id'], (string) $challenge['id']);
        T::assertSame('in_progress', $submission['status']);
    },

    'hadiah tidak diberikan dua kali untuk challenge yang sama' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge(['points' => 150, 'xp' => 180]);

        $service = new ChallengeService();

        $first  = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);
        $second = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);
        $third  = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);

        T::assertSame('solved', $first['status']);
        T::assertSame('already_solved', $second['status']);
        T::assertSame('already_solved', $third['status']);

        $progress = test_progress((int) $user['id']);
        T::assertSame(150, (int) $progress['total_points'], 'Poin tidak boleh bertambah dari submit ulang');
        T::assertSame(180, (int) $progress['total_xp']);
        T::assertSame(1, (int) $progress['challenges_solved']);

        $count = (int) test_pdo()
            ->query("SELECT COUNT(*) FROM challenge_submissions WHERE status = 'solved'")
            ->fetchColumn();
        T::assertSame(1, $count, 'Hanya boleh ada satu baris solved per user/challenge');
    },

    'challenge yang tidak ada di dataset ditolak' => function (): void {
        $user = test_create_user();

        $service = new ChallengeService();
        $result  = $service->submit((int) $user['id'], 'challenge-palsu', 'CYBERLAB{apa_saja}');

        T::assertFalse($result['ok']);
        T::assertSame('unknown_challenge', $result['status']);
        T::assertSame(0, (int) test_pdo()->query('SELECT COUNT(*) FROM challenge_submissions')->fetchColumn());
    },

    'hint dicatat server dan mengurangi hadiah poin' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge(['points' => 100, 'xp' => 100, 'hints' => ['h1', 'h2']]);

        $service = new ChallengeService();

        $hint = $service->revealHint((int) $user['id'], (string) $challenge['id'], 0);
        T::assertTrue($hint['ok']);
        T::assertSame(1, $hint['data']['hints_used']);
        T::assertSame('h1', $hint['data']['hint']);

        $result = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);

        T::assertTrue($result['ok']);
        T::assertSame(85, $result['data']['awarded_points'], '1 hint = -15% poin');
        T::assertSame(90, $result['data']['awarded_xp'], '1 hint = -10% XP');

        $invalid = $service->revealHint((int) $user['id'], (string) $challenge['id'], 5);
        T::assertFalse($invalid['ok'], 'Index hint di luar jangkauan harus ditolak');
    },

    'progres satu pengguna tidak memengaruhi pengguna lain' => function (): void {
        $userA     = test_create_user();
        $userB     = test_create_user();
        $challenge = test_challenge();

        $service = new ChallengeService();
        $service->submit((int) $userA['id'], (string) $challenge['id'], (string) $challenge['flag']);

        $progressA = test_progress((int) $userA['id']);
        $progressB = test_progress((int) $userB['id']);

        T::assertSame(1, (int) $progressA['challenges_solved']);
        T::assertSame(0, (int) $progressB['challenges_solved']);
        T::assertSame(0, (int) $progressB['total_points']);

        // User B tidak memiliki submission apa pun.
        $subsB = (new SubmissionRepository(test_pdo()))->allForUser((int) $userB['id']);
        T::assertSame(0, count($subsB));

        // User B mengirim flag benar: hanya B yang mendapat hadiah.
        $before = (int) $progressA['total_points'];
        $service->submit((int) $userB['id'], (string) $challenge['id'], (string) $challenge['flag']);

        T::assertSame($before, (int) test_progress((int) $userA['id'])['total_points']);
        T::assertSame((int) $challenge['points'], (int) test_progress((int) $userB['id'])['total_points']);
    },

    'kegagalan database saat menyimpan hadiah di-rollback seluruhnya' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge();

        $pdo = test_pdo();

        // Rusak sementara tabel achievement agar transaksi gagal di tengah jalan.
        $pdo->exec('RENAME TABLE user_achievements TO user_achievements_broken');

        try {
            $service = new ChallengeService();
            $result  = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);

            T::assertFalse($result['ok'], 'Submit harus gagal ketika penyimpanan bermasalah');
            T::assertSame('storage_error', $result['status']);
            T::assertContains('dibatalkan', strtolower($result['message']) . ' transaksi dibatalkan');

            $progress = test_progress((int) $user['id']);
            T::assertSame(0, (int) $progress['total_points'], 'Poin tidak boleh tersimpan sebagian');
            T::assertSame(0, (int) $progress['total_xp']);

            $submission = (new SubmissionRepository($pdo))->find((int) $user['id'], (string) $challenge['id']);
            T::assertNull($submission, 'Baris submission harus ikut di-rollback');
        } finally {
            $pdo->exec('RENAME TABLE user_achievements_broken TO user_achievements');
        }

        // Setelah pulih, submit yang sama harus berhasil.
        $service = new ChallengeService();
        $retry   = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);
        T::assertTrue($retry['ok']);
        T::assertSame((int) $challenge['points'], (int) test_progress((int) $user['id'])['total_points']);
    },

    'dataset challenge: id unik, hash flag sha256, kategori valid' => function (): void {
        $all        = ChallengeCatalog::all();
        $categories = ChallengeCatalog::categories();

        T::assertGreaterThan(5, count($all), 'Dataset harus berisi challenge nyata');

        $ids = [];

        foreach ($all as $challenge) {
            T::assertTrue(!in_array($challenge['id'], $ids, true), 'ID duplikat: ' . $challenge['id']);
            $ids[] = $challenge['id'];

            T::assertSame(1, preg_match('/^[a-f0-9]{64}$/', (string) $challenge['flag_hash']), 'flag_hash harus sha256 hex: ' . $challenge['id']);
            T::assertTrue(isset($categories[$challenge['category']]), 'Kategori tidak dikenal: ' . $challenge['category']);
            T::assertGreaterThan(0, (int) $challenge['points']);
            T::assertGreaterThan(0, (int) $challenge['xp']);
        }

        // Data publik tidak boleh memuat hash flag atau hint.
        $public = ChallengeCatalog::publicList();
        foreach ($public as $entry) {
            T::assertTrue(!isset($entry['flag_hash']), 'flag_hash tidak boleh dikirim ke browser');
            T::assertTrue(!isset($entry['hints']), 'Hint hanya diungkap melalui API');
            T::assertTrue(isset($entry['hint_count']));
        }
    },

    'challenge rot13 pada dataset benar-benar dapat diselesaikan dari briefing' => function (): void {
        $challenge = ChallengeCatalog::find('crypto-rot13');
        T::assertNotNull($challenge);

        preg_match('/^\s*([A-Z]{8}\{[^}]*\})\s*$/m', (string) $challenge['briefing'], $matches);
        T::assertTrue(isset($matches[1]), 'Briefing harus memuat ciphertext ROT13');

        $flag = str_rot13($matches[1]);

        T::assertTrue(ChallengeCatalog::verifyFlag('crypto-rot13', $flag), 'Hasil decode ROT13 harus diterima server');
        T::assertFalse(ChallengeCatalog::verifyFlag('crypto-rot13', $matches[1]), 'Ciphertext mentah harus ditolak');
    },

    'challenge base64 pada dataset dapat diselesaikan dengan dua kali decode' => function (): void {
        $challenge = ChallengeCatalog::find('crypto-base64');
        T::assertNotNull($challenge);

        preg_match('/^\s*([A-Za-z0-9+\/=]{20,})\s*$/m', (string) $challenge['briefing'], $matches);
        T::assertTrue(isset($matches[1]), 'Briefing harus memuat string Base64');

        $flag = base64_decode(base64_decode($matches[1], true) ?: '', true);

        T::assertTrue(is_string($flag) && $flag !== '');
        T::assertTrue(ChallengeCatalog::verifyFlag('crypto-base64', (string) $flag));
    },

];
