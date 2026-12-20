<?php

declare(strict_types=1);

/**
 * Test kurva level, achievement bertingkat, dan agregasi dashboard.
 */

use CyberLab\Repositories\AchievementRepository;
use CyberLab\Services\ChallengeService;
use CyberLab\Services\DashboardService;
use CyberLab\Services\LevelService;
use CyberLab\Tests\TestCase as T;

return [

    'kurva level sesuai rumus 100*(L-1)^2 dan dibatasi level maksimum' => function (): void {
        T::assertSame(1, LevelService::levelForXp(0));
        T::assertSame(1, LevelService::levelForXp(99));
        T::assertSame(2, LevelService::levelForXp(100));
        T::assertSame(2, LevelService::levelForXp(399));
        T::assertSame(3, LevelService::levelForXp(400));
        T::assertSame(5, LevelService::levelForXp(1600));

        T::assertSame(0, LevelService::xpRequiredForLevel(1));
        T::assertSame(100, LevelService::xpRequiredForLevel(2));
        T::assertSame(400, LevelService::xpRequiredForLevel(3));
        T::assertSame(1600, LevelService::xpRequiredForLevel(5));

        // Di atas batas: tetap level maksimum.
        T::assertSame(LevelService::MAX_LEVEL, LevelService::levelForXp(PHP_INT_MAX));

        $progress = LevelService::progress(250);

        T::assertSame(2, $progress['level']);
        T::assertSame(100, $progress['level_start_xp']);
        T::assertSame(400, $progress['next_level_xp']);
        T::assertSame(150, $progress['xp_into_level']);
        T::assertSame(150, $progress['xp_needed']);
        T::assertSame(50, $progress['percent']);

        $maxed = LevelService::progress(LevelService::xpRequiredForLevel(LevelService::MAX_LEVEL) + 5000);
        T::assertSame(LevelService::MAX_LEVEL, $maxed['level']);
        T::assertSame(100, $maxed['percent'], 'Level maksimum menampilkan progres penuh');
        T::assertSame(0, $maxed['xp_needed']);
    },

    'achievement kategori dan jumlah terbuka sesuai aturan database' => function (): void {
        $user    = test_create_user();
        $service = new ChallengeService();

        $solved = [];

        for ($i = 0; $i < 3; $i++) {
            $challenge = test_challenge(['category' => 'crypto', 'points' => 100, 'xp' => 120]);
            $result    = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);

            T::assertTrue($result['ok']);
            $solved = array_merge($solved, array_column($result['data']['new_achievements'], 'code'));
        }

        $codes = (new AchievementRepository(test_pdo()))->codes((int) $user['id']);

        T::assertTrue(in_array('first_blood', $codes, true));
        T::assertTrue(in_array('triage', $codes, true), '3 challenge harus membuka Triage Analyst');
        T::assertTrue(in_array('crypto_initiate', $codes, true), '2 challenge crypto harus membuka Crypto Initiate');
        T::assertFalse(in_array('specialist', $codes, true), '6 challenge belum tercapai');

        // Achievements tidak pernah diduplikasi.
        T::assertSame(count($codes), count(array_unique($codes)));

        // Submission ulang tidak menambah achievement baru.
        $challenge = test_challenge(['id' => 'level-fixture-1', 'points' => 500, 'xp' => 600]);
        $service->submit((int) $user['id'], 'level-fixture-1', (string) $challenge['flag']);

        $countQuery = static fn (): int => (int) test_pdo()
            ->query('SELECT COUNT(*) FROM user_achievements')
            ->fetchColumn();

        $before = $countQuery();
        $service->submit((int) $user['id'], 'level-fixture-1', (string) $challenge['flag']);
        T::assertSame($before, $countQuery());
    },

    'XP besar membuka achievement level lima dan menaikkan level dengan benar' => function (): void {
        $user    = test_create_user();
        $service = new ChallengeService();

        // 4 challenge × 400 XP = 1600 XP → level 5.
        for ($i = 0; $i < 4; $i++) {
            $challenge = test_challenge(['category' => 'misc', 'points' => 300, 'xp' => 400]);
            $result    = $service->submit((int) $user['id'], (string) $challenge['id'], (string) $challenge['flag']);
            T::assertTrue($result['ok']);
        }

        $progress = test_progress((int) $user['id']);

        T::assertSame(1600, (int) $progress['total_xp']);
        T::assertSame(5, (int) $progress['current_level'], 'Level harus dihitung ulang dari XP');

        $codes = (new AchievementRepository(test_pdo()))->codes((int) $user['id']);
        T::assertTrue(in_array('level_five', $codes, true), 'Level 5 harus membuka achievement level_five');
    },

    'dashboard mengagregasi progres per kategori dari submission nyata' => function (): void {
        $user    = test_create_user();
        $service = new ChallengeService();

        $web = test_challenge(['category' => 'web', 'points' => 100, 'xp' => 100]);
        $service->submit((int) $user['id'], (string) $web['id'], (string) $web['flag']);

        // Challenge yang belum selesai hanya menambah attempt.
        $pending = test_challenge(['category' => 'forensics']);
        $service->submit((int) $user['id'], (string) $pending['id'], 'CYBERLAB{salah}');

        $dashboard = (new DashboardService())->build((int) $user['id']);

        $categories = [];

        foreach ($dashboard['categories'] as $row) {
            $categories[(string) $row['key']] = $row;
        }

        // 'solved' menghitung submission nyata; 'total' & 'points_total'
        // berasal dari katalog challenge (bukan dari klien).
        T::assertSame(1, (int) $categories['web']['solved']);
        T::assertSame(0, (int) $categories['forensics']['solved']);

        // Katalog sudah mencakup fixture di atas.
        $catalogWebPoints = 0;
        $catalogWebTotal  = 0;

        foreach (\CyberLab\Services\ChallengeCatalog::all() as $entry) {
            if ($entry['category'] === 'web') {
                $catalogWebPoints += (int) $entry['points'];
                $catalogWebTotal++;
            }
        }

        T::assertSame($catalogWebPoints, (int) $categories['web']['points_total']);
        T::assertSame($catalogWebTotal, (int) $categories['web']['total']);
        T::assertSame((int) floor((1 / $catalogWebTotal) * 100), (int) $categories['web']['percent']);
        T::assertGreaterThan(0, (int) $categories['forensics']['total'], 'Kategori harus terisi dari katalog');

        T::assertSame(1, (int) $dashboard['progress']['challenges_solved']);
        T::assertSame(100, (int) $dashboard['progress']['total_points']);

        // Aktivitas tercatat dan terbaca dari database.
        T::assertGreaterThan(0, count($dashboard['activity'] ?? []));
        T::assertSame('challenge_attempt', (string) ($dashboard['activity'][0]['event_type'] ?? ''));
    },

    'progres dan level pengguna tidak berubah karena data kiriman klien' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge(['points' => 50, 'xp' => 60]);

        // Klien mengirim kolom tambahan yang harus diabaikan sepenuhnya.
        $_POST['total_points'] = 99999;
        $_POST['total_xp']     = 99999;
        $_POST['current_level'] = 30;
        $_POST['status']       = 'solved';

        $result = (new ChallengeService())->submit(
            (int) $user['id'],
            (string) $challenge['id'],
            (string) $challenge['flag']
        );

        T::assertTrue($result['ok']);
        T::assertSame(50, $result['data']['awarded_points']);
        T::assertSame(60, $result['data']['awarded_xp']);

        $progress = test_progress((int) $user['id']);

        T::assertSame(50, (int) $progress['total_points']);
        T::assertSame(60, (int) $progress['total_xp']);
        T::assertSame(1, (int) $progress['current_level']);

        $_POST = [];
    },

];
