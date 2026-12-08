<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Support\Logger;

/**
 * Katalog challenge (sumber kebenaran untuk ID, poin, XP, dan hash flag).
 */
final class ChallengeCatalog
{
    /** @var array<int,array<string,mixed>>|null */
    private static ?array $challenges = null;

    /** @var array<string,array<string,mixed>> */
    private static array $extra = [];

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function all(): array
    {
        if (self::$challenges === null) {
            /** @var array<int,array<string,mixed>> $loaded */
            $loaded = require CL_APP . '/Data/challenges.php';
            self::$challenges = self::validate($loaded);
        }

        $all = self::$challenges;

        foreach (self::$extra as $challenge) {
            $all[] = $challenge;
        }

        return $all;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(string $id): ?array
    {
        foreach (self::all() as $challenge) {
            if ($challenge['id'] === $id) {
                return $challenge;
            }
        }

        return null;
    }

    public static function exists(string $id): bool
    {
        return self::find($id) !== null;
    }

    /**
     * Data challenge untuk dikirim ke browser: flag_hash dibuang.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function publicList(): array
    {
        $out = [];

        foreach (self::all() as $challenge) {
            $out[] = self::publicOne($challenge);
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $challenge
     * @return array<string,mixed>
     */
    public static function publicOne(array $challenge): array
    {
        // Hint tidak ikut dikirim: hanya diungkap satu per satu melalui API
        // agar pemakaian hint tercatat di server (dan memengaruhi penalti poin).
        $challenge['hint_count'] = count((array) ($challenge['hints'] ?? []));

        unset($challenge['flag_hash'], $challenge['hints']);

        return $challenge;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function categories(): array
    {
        /** @var array<string,array<string,mixed>> $categories */
        $categories = require CL_APP . '/Data/categories.php';

        return $categories;
    }

    /**
     * @return array<string,int> jumlah challenge per kategori
     */
    public static function countsByCategory(): array
    {
        $counts = [];

        foreach (self::all() as $challenge) {
            $counts[$challenge['category']] = ($counts[$challenge['category']] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @return array<string,int> total poin per kategori
     */
    public static function pointsByCategory(): array
    {
        $points = [];

        foreach (self::all() as $challenge) {
            $points[$challenge['category']] = ($points[$challenge['category']] ?? 0) + (int) $challenge['points'];
        }

        return $points;
    }

    public static function totalCount(): int
    {
        return count(self::all());
    }

    public static function totalPoints(): int
    {
        $sum = 0;

        foreach (self::all() as $challenge) {
            $sum += (int) $challenge['points'];
        }

        return $sum;
    }

    /**
     * Normalisasi flag sebelum hashing: trim + rapatkan spasi internal.
     */
    public static function normalizeFlag(string $flag): string
    {
        $flag = str_replace(["\r\n", "\r", "\t"], ' ', $flag);
        $flag = trim($flag);
        $flag = (string) preg_replace('/\s+/', ' ', $flag);

        return $flag;
    }

    public static function verifyFlag(string $challengeId, string $submitted): bool
    {
        $challenge = self::find($challengeId);

        if ($challenge === null || !isset($challenge['flag_hash'])) {
            return false;
        }

        $hash = hash('sha256', self::normalizeFlag($submitted));

        return hash_equals((string) $challenge['flag_hash'], $hash);
    }

    /**
     * Menambahkan challenge khusus test (tidak pernah dipakai di runtime web).
     *
     * @param array<string,mixed> $challenge
     */
    public static function addForTesting(array $challenge): void
    {
        self::$extra[$challenge['id']] = self::validate([$challenge])[0];
    }

    public static function resetTesting(): void
    {
        self::$extra = [];
    }

    /**
     * @param array<int,array<string,mixed>> $challenges
     * @return array<int,array<string,mixed>>
     */
    private static function validate(array $challenges): array
    {
        $valid   = [];
        $seenIds = [];

        foreach ($challenges as $challenge) {
            foreach (['id', 'title', 'category', 'difficulty', 'points', 'xp', 'flag_hash', 'briefing'] as $field) {
                if (!array_key_exists($field, $challenge)) {
                    Logger::error('Dataset challenge tidak valid', ['missing' => $field, 'id' => $challenge['id'] ?? '?']);
                    continue 2;
                }
            }

            if (isset($seenIds[$challenge['id']])) {
                Logger::error('ID challenge duplikat', ['id' => $challenge['id']]);
                continue;
            }

            $seenIds[$challenge['id']] = true;

            $challenge['points'] = max(0, (int) $challenge['points']);
            $challenge['xp']     = max(0, (int) $challenge['xp']);
            $challenge['hints']  = array_values((array) ($challenge['hints'] ?? []));

            $valid[] = $challenge;
        }

        return $valid;
    }
}
