<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ProfileRepository;
use CyberLab\Repositories\SettingsRepository;
use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Database;
use CyberLab\Support\Logger;
use CyberLab\Support\Validator;
use PDO;
use PDOException;

/**
 * Pembaruan profil & preferensi pengguna.
 *
 * Email sengaja tidak dapat diubah dari UI (kebijakan: verifikasi email belum
 * tersedia karena aplikasi tidak memiliki layanan pengiriman surel). Perubahan
 * email harus dilakukan administrator melalui database setelah verifikasi.
 */
final class ProfileService
{
    public const AVATARS = ['neon', 'violet', 'ember', 'matrix', 'ice', 'mono'];
    public const THEMES  = ['dark', 'midnight', 'matrix'];
    public const LANGUAGES = ['id', 'en'];

    private PDO $pdo;

    private ProfileRepository $profiles;

    private SettingsRepository $settings;

    private ActivityRepository $activity;

    private UserRepository $users;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo      = $pdo ?? Database::connection();
        $this->profiles = new ProfileRepository($this->pdo);
        $this->settings = new SettingsRepository($this->pdo);
        $this->activity = new ActivityRepository($this->pdo);
        $this->users    = new UserRepository($this->pdo);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool, errors:array<string,string>, message:string}
     */
    public function update(int $userId, array $input): array
    {
        $displayName = trim((string) ($input['display_name'] ?? ''));
        $bio         = trim((string) ($input['bio'] ?? ''));
        $avatar      = (string) ($input['avatar'] ?? 'neon');
        $theme       = (string) ($input['theme'] ?? 'dark');
        $language    = (string) ($input['language'] ?? 'id');
        $reduced     = (bool) ($input['reduced_motion'] ?? false);

        $result = Validator::validate(
            ['display_name' => $displayName, 'bio' => $bio, 'avatar' => $avatar, 'theme' => $theme, 'language' => $language],
            [
                'display_name' => 'required|min:2|max:64',
                'bio'          => 'max:280',
                'avatar'       => 'in:' . implode(',', self::AVATARS),
                'theme'        => 'in:' . implode(',', self::THEMES),
                'language'     => 'in:' . implode(',', self::LANGUAGES),
            ]
        );

        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'message' => 'Periksa kembali data profil Anda.'];
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $displayName) === 1) {
            return [
                'ok'      => false,
                'errors'  => ['display_name' => 'Nama tampilan memuat karakter yang tidak diizinkan.'],
                'message' => 'Nama tampilan tidak valid.',
            ];
        }

        try {
            Database::transaction(function (PDO $pdo) use ($userId, $displayName, $bio, $avatar, $theme, $language, $reduced): void {
                $profiles = new ProfileRepository($pdo);
                $settings = new SettingsRepository($pdo);
                $activity = new ActivityRepository($pdo);

                if ($profiles->findByUserId($userId) === null) {
                    $profiles->create($userId, $displayName, $avatar, $bio === '' ? null : $bio);
                } else {
                    $profiles->update($userId, $displayName, $avatar, $bio === '' ? null : $bio);
                }

                if ($settings->findByUserId($userId) === null) {
                    $settings->createDefault($userId);
                }

                $settings->update($userId, $theme, $language, $reduced);
                $activity->log($userId, 'profile_updated', 'Profil diperbarui');
            });
        } catch (PDOException $e) {
            Logger::exception($e, 'Gagal memperbarui profil');

            return [
                'ok'      => false,
                'errors'  => [],
                'message' => 'Profil tidak dapat disimpan karena gangguan database. Coba lagi.',
            ];
        }

        return ['ok' => true, 'errors' => [], 'message' => 'Profil berhasil diperbarui.'];
    }

    /**
     * Statistik pribadi untuk halaman profil.
     *
     * @return array<string,mixed>
     */
    public function stats(int $userId): array
    {
        $overview = (new DashboardService($this->pdo))->build($userId);

        return [
            'total_points'      => $overview['progress']['total_points'],
            'total_xp'          => $overview['progress']['total_xp'],
            'current_level'     => $overview['progress']['current_level'],
            'challenges_solved' => $overview['progress']['challenges_solved'],
            'rank'              => $overview['rank'],
            'level'             => $overview['level'],
            'achievement_count' => count($overview['achievements']['earned']),
            'categories'        => $overview['categories'],
        ];
    }
}
