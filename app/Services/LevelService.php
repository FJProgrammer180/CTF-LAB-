<?php

declare(strict_types=1);

namespace CyberLab\Services;

/**
 * Kurva level berbasis XP.
 *
 * XP kumulatif yang dibutuhkan untuk mencapai level L adalah 100 * (L-1)^2.
 * Contoh: level 2 = 100 XP, level 3 = 400 XP, level 5 = 1600 XP.
 * Formula ini deterministik sehingga level selalu dapat dihitung ulang dari XP
 * (tidak pernah disimpan sebagai nilai yang dikirim browser).
 */
final class LevelService
{
    public const MAX_LEVEL = 30;

    public static function xpRequiredForLevel(int $level): int
    {
        if ($level <= 1) {
            return 0;
        }

        $level = min($level, self::MAX_LEVEL);

        return 100 * ($level - 1) * ($level - 1);
    }

    public static function levelForXp(int $totalXp): int
    {
        $totalXp = max(0, $totalXp);

        $level = (int) floor(sqrt($totalXp / 100)) + 1;

        return max(1, min(self::MAX_LEVEL, $level));
    }

    /**
     * @return array{level:int, level_start_xp:int, next_level_xp:int, xp_into_level:int, xp_needed:int, percent:int}
     */
    public static function progress(int $totalXp): array
    {
        $totalXp = max(0, $totalXp);
        $level   = self::levelForXp($totalXp);

        $start = self::xpRequiredForLevel($level);
        $next  = $level >= self::MAX_LEVEL ? $start : self::xpRequiredForLevel($level + 1);
        $span  = max(1, $next - $start);

        $into    = max(0, $totalXp - $start);
        $percent = $level >= self::MAX_LEVEL ? 100 : (int) min(100, floor(($into / $span) * 100));

        return [
            'level'          => $level,
            'level_start_xp' => $start,
            'next_level_xp'  => $next,
            'xp_into_level'  => $into,
            'xp_needed'      => max(0, $next - $totalXp),
            'percent'        => $percent,
        ];
    }
}
