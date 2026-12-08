<?php
/**
 * Panel admin.
 *
 * @var array<string,mixed> $overview
 * @var array{items:array<int,array<string,mixed>>,total:int} $users
 * @var int $page
 * @var int $totalPages
 * @var string $search
 * @var array<string,mixed> $authUser
 */
?>

<header class="topbar">
    <div>
        <p class="eyebrow">Administrasi</p>
        <h1>Panel admin</h1>
        <p class="lead">Kelola akun, status, dan role. Hak akses diverifikasi dari database pada setiap request.</p>
    </div>
    <div class="topbar-actions">
        <span class="chip chip-amber"><?= icon('shield', 14) ?> <?= e((string) $authUser['username']) ?></span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/')) ?>"><?= icon('grid', 15) ?> Workstation</a>
    </div>
</header>

<div class="stat-grid">
    <div class="stat">
        <div class="label"><?= icon('users', 13) ?> Total akun</div>
        <div class="value"><?= (int) $overview['total_users'] ?></div>
        <div class="meta"><?= (int) $overview['active_users'] ?> aktif · <?= (int) $overview['admins'] ?> admin</div>
    </div>
    <div class="stat">
        <div class="label"><?= icon('flag', 13) ?> Submission solved</div>
        <div class="value"><?= (int) $overview['total_solved'] ?></div>
        <div class="meta">dari <?= (int) $overview['catalog_total'] ?> challenge</div>
    </div>
    <div class="stat">
        <div class="label"><?= icon('bolt', 13) ?> Total XP tersimpan</div>
        <div class="value"><?= (int) $overview['total_xp'] ?></div>
        <div class="meta">agregat seluruh akun</div>
    </div>
    <div class="stat">
        <div class="label"><?= icon('star', 13) ?> Total poin</div>
        <div class="value"><?= (int) $overview['total_points'] ?></div>
        <div class="meta">tabel user_progress</div>
    </div>
</div>

<div class="card card-pad mb-2">
    <div class="row-between mb-2">
        <div class="card-title" style="margin:0">
            <h2>Daftar akun</h2>
            <span class="sub"><?= (int) $users['total'] ?> akun</span>
        </div>
        <form method="get" action="<?= e(url('/admin/index.php')) ?>" class="row" style="gap:8px">
            <label class="sr-only" for="q">Cari akun</label>
            <input type="search" id="q" name="q" value="<?= e($search) ?>" placeholder="cari username / email" style="width:230px">
            <button type="submit" class="btn btn-ghost btn-sm"><?= icon('search', 14) ?> Cari</button>
        </form>
    </div>

    <?php if ($users['items'] === []): ?>
        <div class="empty">Tidak ada akun yang cocok.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Akun</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Progres</th>
                    <th>Terdaftar</th>
                    <th>Login terakhir</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users['items'] as $row): ?>
                    <?php $isSelf = (int) $row['id'] === (int) $authUser['id']; ?>
                    <tr>
                        <td class="mono text-faint">#<?= (int) $row['id'] ?></td>
                        <td>
                            <span style="display:block"><?= e((string) ($row['display_name'] ?: $row['username'])) ?></span>
                            <span class="mono text-faint" style="font-size:11.5px">@<?= e((string) $row['username']) ?> · <?= e((string) $row['email']) ?></span>
                        </td>
                        <td>
                            <form method="post" action="<?= e(url('/admin/index.php')) ?>" class="row" style="gap:6px">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="set_role">
                                <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                <input type="hidden" name="page" value="<?= (int) $page ?>">
                                <label class="sr-only" for="role-<?= (int) $row['id'] ?>">Role untuk <?= e((string) $row['username']) ?></label>
                                <select id="role-<?= (int) $row['id'] ?>" name="role" style="padding:6px 9px;font-size:12.5px;width:auto"
                                        <?= $isSelf ? 'disabled' : '' ?>>
                                    <option value="user" <?= $row['role'] === 'user' ? 'selected' : '' ?>>user</option>
                                    <option value="admin" <?= $row['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                                </select>
                                <?php if (!$isSelf): ?>
                                    <button type="submit" class="btn btn-ghost btn-sm">Simpan</button>
                                <?php endif; ?>
                            </form>
                        </td>
                        <td>
                            <span class="status-dot <?= (int) $row['is_active'] === 1 ? 'on' : 'off' ?>"></span>
                            <?= (int) $row['is_active'] === 1 ? 'aktif' : 'nonaktif' ?>
                        </td>
                        <td class="mono" style="font-size:12.3px">
                            <?= (int) ($row['challenges_solved'] ?? 0) ?> solved ·
                            <?= (int) ($row['total_points'] ?? 0) ?> pts ·
                            L<?= (int) ($row['current_level'] ?? 1) ?>
                        </td>
                        <td class="mono text-faint" style="font-size:12px"><?= e(fmt_date((string) $row['created_at'], 'd M Y')) ?></td>
                        <td class="mono text-faint" style="font-size:12px"><?= e(fmt_date($row['last_login_at'] ?? null, 'd M Y H:i')) ?></td>
                        <td>
                            <?php if (!$isSelf): ?>
                                <form method="post" action="<?= e(url('/admin/index.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                    <input type="hidden" name="activate" value="<?= (int) $row['is_active'] === 1 ? '0' : '1' ?>">
                                    <input type="hidden" name="page" value="<?= (int) $page ?>">
                                    <button type="submit" class="btn btn-sm <?= (int) $row['is_active'] === 1 ? 'btn-danger' : 'btn-ghost' ?>">
                                        <?= (int) $row['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-faint mono" style="font-size:11.5px">akun Anda</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="row mt-2" style="justify-content:center">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>"
                       href="<?= e(url('/admin/index.php')) ?>?page=<?= $i ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="grid-2-even">
    <div class="card card-pad">
        <div class="card-title">
            <h2>Pendaftaran terbaru</h2>
            <span class="sub">8 terakhir</span>
        </div>
        <?php if ($overview['recent_users'] === []): ?>
            <div class="empty">Belum ada akun.</div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($overview['recent_users'] as $recent): ?>
                    <div class="list-row">
                        <span class="grow">
                            <span style="display:block"><?= e((string) $recent['username']) ?></span>
                            <span class="muted"><?= e((string) $recent['email']) ?></span>
                        </span>
                        <span class="badge"><?= e((string) $recent['role']) ?></span>
                        <span class="muted"><?= e(fmt_relative((string) $recent['created_at'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card card-pad">
        <div class="card-title">
            <h2>Penyelesaian terbaru</h2>
            <span class="sub">challenge_submissions</span>
        </div>
        <?php if ($overview['recent_solves'] === []): ?>
            <div class="empty">Belum ada challenge yang diselesaikan.</div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($overview['recent_solves'] as $solve): ?>
                    <div class="list-row">
                        <span class="grow">
                            <span style="display:block mono" style="font-size:12.6px"><?= e((string) $solve['challenge_id']) ?></span>
                            <span class="muted">oleh @<?= e((string) $solve['username']) ?></span>
                        </span>
                        <span class="muted"><?= e(fmt_relative((string) $solve['solved_at'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<p class="text-faint mono mt-2" style="font-size:11.6px">
    Aksi admin tidak dapat dijalankan lewat GET dan tidak tersedia untuk role user.
    Administrator aktif terakhir tidak dapat diturunkan atau dinonaktifkan.
</p>
