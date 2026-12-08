<?php
/**
 * Workstation / dashboard.
 *
 * @var array<string,mixed> $dashboard
 * @var array<int,array<string,mixed>> $challenges
 * @var array<string,mixed> $bootstrap
 */

$user      = $dashboard['user'];
$profile   = $dashboard['profile'];
$progress  = $dashboard['progress'];
$level     = $dashboard['level'];
$subs      = $dashboard['submissions'];
$earned    = $dashboard['achievements']['earned'];
$locked    = $dashboard['achievements']['locked'];
$categories = $dashboard['categories'];
$catalog   = $dashboard['catalog'];
$displayName = (string) $profile['display_name'];
$avatar    = (string) $profile['avatar'];
$initials  = strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]/', ' ', $displayName) ?: $displayName, 0, 2));

$solvedIds = [];
foreach ($subs as $id => $row) {
    if (($row['status'] ?? '') === 'solved') {
        $solvedIds[] = (string) $id;
    }
}

$categoryMeta = \CyberLab\Services\ChallengeCatalog::categories();
?>

<header class="topbar">
    <div>
        <p class="eyebrow">Workstation · <?= e(date('d M Y')) ?></p>
        <h1>Selamat datang, <span class="gradient-text"><?= e($displayName) ?></span></h1>
        <p class="lead">
            <span class="mono text-faint">@<?= e((string) $user['username']) ?></span> ·
            level <?= (int) $level['level'] ?> ·
            peringkat #<?= (int) $dashboard['rank'] ?> ·
            terakhir login <?= e(fmt_relative($user['last_login_at'] ?? null)) ?>
        </p>
    </div>
    <div class="topbar-actions">
        <span class="chip chip-cyan"><?= icon('bolt', 14) ?> <strong><?= (int) $progress['total_xp'] ?></strong> XP</span>
        <span class="chip chip-violet"><?= icon('flag', 14) ?> <strong><?= (int) $progress['total_points'] ?></strong> poin</span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/profile.php')) ?>"><?= icon('user', 15) ?> Profil</a>
    </div>
</header>

<div class="stat-grid">
    <div class="stat stat-xp">
        <div class="label"><?= icon('bolt', 13) ?> Total XP</div>
        <div class="value" data-stat="xp"><?= (int) $progress['total_xp'] ?></div>
        <div class="meta"><?= (int) $level['xp_needed'] ?> XP lagi ke level <?= (int) $level['level'] + 1 ?></div>
    </div>
    <div class="stat stat-points">
        <div class="label"><?= icon('flag', 13) ?> CTF Points</div>
        <div class="value" data-stat="points"><?= (int) $progress['total_points'] ?></div>
        <div class="meta">dari maksimal <?= (int) $catalog['total_points'] ?> poin</div>
    </div>
    <div class="stat stat-level">
        <div class="label"><?= icon('star', 13) ?> Level</div>
        <div class="value" data-stat="level"><?= (int) $level['level'] ?></div>
        <div class="meta"><?= (int) $level['percent'] ?>% menuju level berikutnya</div>
    </div>
    <div class="stat stat-solved">
        <div class="label"><?= icon('check', 13) ?> Challenges Solved</div>
        <div class="value" data-stat="solved"><?= (int) $progress['challenges_solved'] ?>/<?= (int) $catalog['total'] ?></div>
        <div class="meta"><?= count($earned) ?> achievement terbuka</div>
    </div>
</div>

<div class="row-between mb-2" style="margin-bottom:18px">
    <div class="tabs" role="tablist" aria-label="Bagian workstation">
        <span class="tab-glider" id="tab-glider" aria-hidden="true"></span>
        <button class="tab" role="tab" id="tab-overview" aria-controls="panel-overview" aria-selected="true" data-tab="overview">Overview</button>
        <button class="tab" role="tab" id="tab-challenges" aria-controls="panel-challenges" aria-selected="false" data-tab="challenges">Challenges</button>
        <button class="tab" role="tab" id="tab-terminal" aria-controls="panel-terminal" aria-selected="false" data-tab="terminal">Terminal</button>
        <button class="tab" role="tab" id="tab-achievements" aria-controls="panel-achievements" aria-selected="false" data-tab="achievements">Pencapaian</button>
    </div>
    <button type="button" class="btn btn-ghost btn-sm" id="import-local-btn" hidden>
        <?= icon('archive', 15) ?> Impor progres lama
    </button>
</div>

<div class="tab-panels">
    <!-- ================= OVERVIEW ================= -->
    <section class="panel" id="panel-overview" role="tabpanel" aria-labelledby="tab-overview">
        <div class="grid-2">
            <div class="stack">
                <div class="card card-pad">
                    <div class="card-title">
                        <h2>Progres level</h2>
                        <span class="sub">level <?= (int) $level['level'] ?> / <?= (int) \CyberLab\Services\LevelService::MAX_LEVEL ?></span>
                    </div>
                    <div class="progress"><span style="width: <?= (int) $level['percent'] ?>%"></span></div>
                    <div class="row-between mt-1">
                        <span class="text-faint mono" style="font-size:12px">
                            <?= (int) $progress['total_xp'] ?> XP total ·
                            <?= (int) $level['xp_into_level'] ?>/<?= (int) max(1, $level['next_level_xp'] - $level['level_start_xp']) ?> XP pada level ini
                        </span>
                        <span class="chip chip-amber"><?= icon('arrow-up', 13) ?> <?= (int) $level['xp_needed'] ?> XP lagi</span>
                    </div>

                    <div class="card-title mt-3 mb-2">
                        <h3>Progres per kategori</h3>
                        <span class="sub"><?= (int) $progress['challenges_solved'] ?> solved</span>
                    </div>

                    <div class="stack" style="gap:13px">
                        <?php foreach ($categories as $category): ?>
                            <div>
                                <div class="row-between" style="margin-bottom:6px">
                                    <span class="row" style="gap:8px">
                                        <span style="color: <?= e((string) $category['color']) ?>"><?= icon((string) $category['icon'], 15) ?></span>
                                        <span style="font-size:13.4px"><?= e((string) $category['label']) ?></span>
                                    </span>
                                    <span class="mono text-faint" style="font-size:12px">
                                        <?= (int) $category['solved'] ?>/<?= (int) $category['total'] ?> ·
                                        <?= (int) $category['points_total'] ?> poin
                                    </span>
                                </div>
                                <div class="progress thin">
                                    <span style="width: <?= (int) $category['percent'] ?>%; background: linear-gradient(90deg, <?= e((string) $category['color']) ?>, #8b5cf6)"></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card card-pad">
                    <div class="card-title">
                        <h2>Aktivitas challenge terbaru</h2>
                        <span class="sub">dari tabel challenge_submissions</span>
                    </div>
                    <?php if ($dashboard['recent'] === []): ?>
                        <div class="empty">Belum ada challenge yang diselesaikan. Mulai dari tab Challenges.</div>
                    <?php else: ?>
                        <div class="list">
                            <?php foreach ($dashboard['recent'] as $item): ?>
                                <?php $meta = $categoryMeta[$item['category']] ?? ['label' => $item['category'], 'color' => '#22d3ee', 'icon' => 'flag']; ?>
                                <div class="list-row">
                                    <span style="color: <?= e((string) $meta['color']) ?>"><?= icon((string) $meta['icon'], 16) ?></span>
                                    <span class="grow">
                                        <span style="display:block"><?= e((string) $item['title']) ?></span>
                                        <span class="muted">
                                            <?= e((string) $meta['label']) ?> ·
                                            <?= (int) $item['attempts'] ?> percobaan ·
                                            <?= (int) $item['hints_used'] ?> hint
                                        </span>
                                    </span>
                                    <span class="muted"><?= e(fmt_relative($item['solved_at'])) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="stack">
                <div class="card card-pad">
                    <div class="card-title">
                        <h2>Papan peringkat</h2>
                        <span class="sub">peringkat Anda #<?= (int) $dashboard['rank'] ?></span>
                    </div>
                    <?php if ($dashboard['leaderboard'] === []): ?>
                        <div class="empty">Belum ada data peringkat.</div>
                    <?php else: ?>
                        <div class="list">
                            <?php foreach ($dashboard['leaderboard'] as $index => $row): ?>
                                <div class="list-row">
                                    <span class="mono" style="width:22px;color:var(--text-faint)"><?= $index + 1 ?></span>
                                    <span class="avatar avatar-sm av-neon" style="width:26px;height:26px;border-radius:8px;font-size:11px">
                                        <?= e(strtoupper(mb_substr((string) ($row['display_name'] ?: $row['username']), 0, 2))) ?>
                                    </span>
                                    <span class="grow">
                                        <span style="display:block;font-size:13px"><?= e((string) ($row['display_name'] ?: $row['username'])) ?></span>
                                        <span class="muted">@<?= e((string) $row['username']) ?></span>
                                    </span>
                                    <span class="mono" style="color:var(--violet);font-size:12.6px"><?= (int) $row['total_points'] ?> pts</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card card-pad">
                    <div class="card-title">
                        <h2>Log aktivitas</h2>
                        <span class="sub">activity_events</span>
                    </div>
                    <?php if ($dashboard['activity'] === []): ?>
                        <div class="empty">Belum ada aktivitas tercatat.</div>
                    <?php else: ?>
                        <div class="list">
                            <?php foreach ($dashboard['activity'] as $event): ?>
                                <div class="list-row">
                                    <span class="text-faint"><?= icon('activity', 15) ?></span>
                                    <span class="grow">
                                        <span style="display:block;font-size:13px"><?= e((string) ($event['detail'] ?? $event['event_type'])) ?></span>
                                        <span class="muted"><?= e((string) $event['event_type']) ?></span>
                                    </span>
                                    <span class="muted"><?= e(fmt_relative((string) $event['created_at'])) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card card-pad">
                    <div class="card-title">
                        <h2>Achievement terbaru</h2>
                        <a class="sub" href="#achievements" data-goto-tab="achievements">lihat semua</a>
                    </div>
                    <?php if ($earned === []): ?>
                        <div class="empty">Selesaikan challenge pertama untuk membuka achievement.</div>
                    <?php else: ?>
                        <div class="achievement-grid">
                            <?php foreach (array_slice($earned, -4) as $achievement): ?>
                                <div class="achievement earned">
                                    <span class="icon"><?= icon((string) $achievement['icon'], 17) ?></span>
                                    <span>
                                        <span class="title"><?= e((string) $achievement['title']) ?></span>
                                        <span class="desc"><?= e((string) $achievement['description']) ?></span>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= CHALLENGES ================= -->
    <section class="panel" id="panel-challenges" role="tabpanel" aria-labelledby="tab-challenges" hidden>
        <div class="row-between mb-2">
            <div class="row" id="challenge-filters">
                <button type="button" class="chip chip-cyan" data-filter="all" aria-pressed="true">Semua (<?= count($challenges) ?>)</button>
                <?php foreach ($categories as $category): ?>
                    <button type="button" class="chip" data-filter="<?= e((string) $category['key']) ?>" aria-pressed="false">
                        <span style="color: <?= e((string) $category['color']) ?>"><?= icon((string) $category['icon'], 13) ?></span>
                        <?= e((string) $category['short']) ?> (<?= (int) $category['total'] ?>)
                    </button>
                <?php endforeach; ?>
            </div>
            <span class="chip"><?= icon('check', 13) ?> <span id="solved-counter"><?= count($solvedIds) ?></span>/<?= (int) $catalog['total'] ?> solved</span>
        </div>

        <div class="challenge-grid" id="challenge-grid">
            <?php foreach ($challenges as $challenge): ?>
                <?php
                $cid       = (string) $challenge['id'];
                $row       = $subs[$cid] ?? null;
                $isSolved  = ($row['status'] ?? '') === 'solved';
                $hintsUsed = (int) ($row['hints_used'] ?? 0);
                $attempts  = (int) ($row['attempt_count'] ?? 0);
                $meta      = $categoryMeta[(string) $challenge['category']] ?? ['label' => $challenge['category'], 'color' => '#22d3ee'];
                ?>
                <article class="challenge <?= $isSolved ? 'is-solved' : '' ?>"
                         data-challenge-id="<?= e($cid) ?>"
                         data-category="<?= e((string) $challenge['category']) ?>"
                         data-solved="<?= $isSolved ? '1' : '0' ?>">
                    <div class="challenge-top">
                        <div style="min-width:0">
                            <h3><?= e((string) $challenge['title']) ?></h3>
                            <div class="meta">
                                <span class="badge badge-cat" style="--cat-color: <?= e((string) $meta['color']) ?>">
                                    <?= e((string) $meta['label']) ?>
                                </span>
                                <span class="badge badge-<?= e((string) $challenge['difficulty']) ?>"><?= e(ucfirst((string) $challenge['difficulty'])) ?></span>
                                <span class="badge <?= $isSolved ? 'badge-solved' : '' ?>" data-role="status-badge">
                                    <?= $isSolved ? 'Solved' : 'Unsolved' ?>
                                </span>
                            </div>
                        </div>
                        <span class="points-pill"><?= (int) $challenge['points'] ?> pts</span>
                    </div>

                    <div class="challenge-body">
                        <div class="briefing" tabindex="0"><?= e((string) $challenge['briefing']) ?></div>

                        <div data-role="hints"></div>

                        <form class="flag-form" data-flag-form>
                            <input type="text" class="flag-input" name="flag" placeholder="CYBERLAB{...}"
                                   autocomplete="off" spellcheck="false"
                                   aria-label="Flag untuk <?= e((string) $challenge['title']) ?>"
                                   <?= $isSolved ? 'disabled' : '' ?>>
                            <button type="submit" class="btn btn-primary btn-sm" <?= $isSolved ? 'disabled' : '' ?>>
                                Kirim
                            </button>
                        </form>

                        <div class="result-line" data-role="result" role="status" aria-live="polite"></div>

                        <div class="challenge-foot">
                            <button type="button" class="btn btn-ghost btn-sm" data-hint-btn
                                    data-hints-used="<?= $hintsUsed ?>" data-hint-count="<?= (int) ($challenge['hint_count'] ?? 0) ?>"
                                    <?= $isSolved ? 'disabled' : '' ?>>
                                <?= icon('info', 14) ?>
                                <span data-role="hint-label">Buka hint (<?= (int) ($challenge['hint_count'] ?? 0) ?>)</span>
                            </button>
                            <span class="mono text-faint" style="font-size:11.5px" data-role="attempts">
                                <?= $attempts > 0 ? $attempts . ' percobaan' : 'belum dicoba' ?>
                                <?= $hintsUsed > 0 ? ' · ' . $hintsUsed . ' hint' : '' ?>
                            </span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- ================= TERMINAL ================= -->
    <section class="panel" id="panel-terminal" role="tabpanel" aria-labelledby="tab-terminal" hidden>
        <div class="terminal-shell">
            <div class="term-head">
                <span class="dot red"></span><span class="dot amber"></span><span class="dot green"></span>
                <span style="margin-left:6px">cyberlab@workstation — shell simulator</span>
                <span style="margin-left:auto" class="text-faint">ketik <span class="kbd">help</span></span>
            </div>
            <div class="term-out" id="terminal-output" tabindex="0" aria-live="polite"></div>
            <form class="term-input-row" id="terminal-form" autocomplete="off">
                <span class="sigil">visitor@cyberlab:~$</span>
                <label class="sr-only" for="terminal-input">Perintah terminal</label>
                <input type="text" id="terminal-input" spellcheck="false" autocapitalize="off"
                       placeholder="help, whoami, stats, challenges, solve <id>, clear">
            </form>
        </div>
        <p class="text-faint mt-1" style="font-size:12px">
            Terminal ini adalah simulator edukasi: perintah dijalankan oleh interpreter JavaScript
            di browser dan tidak mengeksekusi perintah sistem operasi.
            Data yang ditampilkan (XP, poin, challenge) berasal dari sesi login Anda.
        </p>
    </section>

    <!-- ================= ACHIEVEMENTS ================= -->
    <section class="panel" id="panel-achievements" role="tabpanel" aria-labelledby="tab-achievements" hidden>
        <div class="grid-2-even">
            <div class="card card-pad">
                <div class="card-title">
                    <h2>Terbuka</h2>
                    <span class="sub"><?= count($earned) ?> achievement</span>
                </div>
                <?php if ($earned === []): ?>
                    <div class="empty">Belum ada achievement terbuka.</div>
                <?php else: ?>
                    <div class="achievement-grid">
                        <?php foreach ($earned as $achievement): ?>
                            <div class="achievement earned">
                                <span class="icon"><?= icon((string) $achievement['icon'], 17) ?></span>
                                <span>
                                    <span class="title"><?= e((string) $achievement['title']) ?></span>
                                    <span class="desc"><?= e((string) $achievement['description']) ?></span>
                                    <span class="desc mono" style="opacity:.7"><?= e(fmt_date((string) $achievement['earned_at'])) ?></span>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card card-pad">
                <div class="card-title">
                    <h2>Belum terbuka</h2>
                    <span class="sub"><?= count($locked) ?> tersisa</span>
                </div>
                <?php if ($locked === []): ?>
                    <div class="empty">Semua achievement sudah terbuka. Luar biasa.</div>
                <?php else: ?>
                    <div class="achievement-grid">
                        <?php foreach ($locked as $achievement): ?>
                            <div class="achievement locked">
                                <span class="icon"><?= icon('lock', 16) ?></span>
                                <span>
                                    <span class="title"><?= e((string) $achievement['title']) ?></span>
                                    <span class="desc"><?= e((string) $achievement['description']) ?></span>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<!-- Modal impor progres lokal -->
<div class="modal-backdrop" id="import-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="import-modal-title">
        <div class="modal-head">
            <p class="eyebrow">Migrasi data</p>
            <h3 id="import-modal-title">Impor progres dari localStorage?</h3>
        </div>
        <div class="modal-body">
            <p>
                Kami menemukan data progres CyberLab versi lama di browser ini
                (<span class="mono" id="import-count">0</span> challenge). Data tersebut belum
                tersimpan di akun Anda.
            </p>
            <p class="mt-2 text-faint" style="font-size:12.6px">
                Jika diimpor, server akan memvalidasi setiap ID challenge terhadap dataset resmi
                dan menghitung ulang hadiahnya. Total XP/poin dari browser tidak dipercaya.
                Salinan cadangan tetap disimpan di localStorage sampai impor berhasil.
            </p>
            <div class="alert alert-info mt-2" id="import-result" hidden></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" data-import-skip>Nanti saja</button>
            <button type="button" class="btn btn-primary" data-import-accept><?= icon('archive', 15) ?> Impor sekarang</button>
        </div>
    </div>
</div>
