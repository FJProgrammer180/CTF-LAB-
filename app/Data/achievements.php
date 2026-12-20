<?php

declare(strict_types=1);

/**
 * Definisi achievement.
 *
 * `code` disimpan pada tabel user_achievements.achievement_code (unik per user).
 * Syarat kelulusan dievaluasi sepenuhnya di server (AchievementService) dari
 * data database — bukan dari klaim browser.
 */
return [
    'first_blood' => [
        'title'       => 'First Blood',
        'description' => 'Menyelesaikan challenge pertama di CyberLab.',
        'icon'        => 'bolt',
    ],
    'triage' => [
        'title'       => 'Triage Analyst',
        'description' => 'Menyelesaikan 3 challenge.',
        'icon'        => 'layers',
    ],
    'specialist' => [
        'title'       => 'Specialist',
        'description' => 'Menyelesaikan 6 challenge.',
        'icon'        => 'shield',
    ],
    'shadow_runner' => [
        'title'       => 'Shadow Runner',
        'description' => 'Menyelesaikan 10 challenge.',
        'icon'        => 'ghost',
    ],
    'completionist' => [
        'title'       => 'Completionist',
        'description' => 'Menyelesaikan seluruh challenge yang tersedia.',
        'icon'        => 'crown',
    ],
    'crypto_initiate' => [
        'title'       => 'Crypto Initiate',
        'description' => 'Menyelesaikan 2 challenge kategori kriptografi.',
        'icon'        => 'cipher',
    ],
    'web_breaker' => [
        'title'       => 'Web Breaker',
        'description' => 'Menyelesaikan 2 challenge kategori web.',
        'icon'        => 'globe',
    ],
    'forensic_eye' => [
        'title'       => 'Forensic Eye',
        'description' => 'Menyelesaikan 2 challenge kategori forensik.',
        'icon'        => 'magnifier',
    ],
    'reverse_engineer' => [
        'title'       => 'Reverse Engineer',
        'description' => 'Menyelesaikan challenge kategori reverse engineering.',
        'icon'        => 'chip',
    ],
    'purist' => [
        'title'       => 'Purist',
        'description' => 'Menyelesaikan 3 challenge tanpa membuka hint.',
        'icon'        => 'star',
    ],
    'level_five' => [
        'title'       => 'Level Five',
        'description' => 'Mencapai level 5.',
        'icon'        => 'arrow-up',
    ],
    'archivist' => [
        'title'       => 'Archivist',
        'description' => 'Memigrasikan progres localStorage lama ke akun.',
        'icon'        => 'archive',
    ],
];
