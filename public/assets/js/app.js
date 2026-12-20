/* ==========================================================================
   CyberLab V4 — UI controller
   - tab navigation dengan glider animasi
   - submit flag & hint via API (CSRF protected)
   - migrasi progres localStorage atas persetujuan pengguna
   Tidak ada data kredensial yang disimpan di localStorage.
   ========================================================================== */

(function () {
    'use strict';

    /**
     * Data sesi dikirim server sebagai <script type="application/json">,
     * bukan skrip inline, agar Content-Security-Policy dapat melarang
     * eksekusi skrip inline sepenuhnya.
     */
    function readBootstrap() {
        const node = document.getElementById('cyberlab-data');
        if (!node) return {};

        try {
            return JSON.parse(node.textContent || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    const CL = window.CYBERLAB || readBootstrap();
    const state = {
        stats: CL.stats || { total_xp: 0, total_points: 0, current_level: 1, challenges_solved: 0 },
        submissions: CL.submissions || {},
        catalog: CL.catalog || { total: 0, total_points: 0 },
        challenges: CL.challenges || []
    };

    /* ---------------------------- utilities ---------------------------- */
    const $ = (sel, root) => (root || document).querySelector(sel);
    const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));

    function toast(message, kind) {
        const host = $('#toasts');
        if (!host) return;

        const el = document.createElement('div');
        el.className = 'toast ' + (kind || 'info');
        el.setAttribute('role', kind === 'err' ? 'alert' : 'status');
        el.textContent = message;
        host.appendChild(el);

        setTimeout(() => {
            el.classList.add('leaving');
            setTimeout(() => el.remove(), 300);
        }, 4600);
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    async function api(url, data, options) {
        const opts = options || {};
        const headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': CL.csrf || ''
        };

        let body;

        if (opts.json) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(data);
        } else {
            headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8';
            body = new URLSearchParams(data).toString();
        }

        const response = await fetch(url, {
            method: 'POST',
            headers: headers,
            body: body,
            credentials: 'same-origin'
        });

        let payload = null;
        try {
            payload = await response.json();
        } catch (err) {
            payload = { ok: false, message: 'Respons server tidak dapat dibaca.' };
        }

        if (response.status === 419) {
            throw new Error('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        }
        if (response.status === 401) {
            throw new Error('Sesi login berakhir. Silakan login kembali.');
        }

        return payload;
    }

    /* ------------------------------ tabs ------------------------------- */
    function initTabs() {
        const tabs = $$('.tab');
        if (tabs.length === 0) return;

        const glider = $('#tab-glider');
        const panels = $$('.panel');

        function placeGlider(tab) {
            if (!glider || !tab) return;
            const parent = tab.parentElement;
            glider.style.left = (tab.offsetLeft - parent.scrollLeft) + 'px';
            glider.style.width = tab.offsetWidth + 'px';
            glider.style.opacity = '1';
        }

        function activate(name, opts) {
            const options = opts || {};
            let targetTab = null;

            tabs.forEach((tab) => {
                const isActive = tab.dataset.tab === name;
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (isActive) targetTab = tab;
            });

            panels.forEach((panel) => {
                const shouldShow = panel.id === 'panel-' + name;
                if (shouldShow) {
                    panel.hidden = false;
                    panel.classList.remove('is-entering');
                    void panel.offsetWidth;
                    panel.classList.add('is-entering');
                } else {
                    panel.hidden = true;
                }
            });

            if (targetTab) {
                placeGlider(targetTab);
                if (options.scroll) {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
                if (options.focusTerminal) {
                    const input = $('#terminal-input');
                    if (input) input.focus();
                }
            }

            if (options.updateHash !== false) {
                const hash = name === 'overview' ? '' : '#' + name;
                history.replaceState(null, '', window.location.pathname + hash);
            }
        }

        tabs.forEach((tab) => {
            tab.addEventListener('click', () => activate(tab.dataset.tab));
        });

        $$('[data-goto-tab]').forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                activate(link.dataset.gotoTab, { scroll: true });
            });
        });

        const fromHash = window.location.hash.replace('#', '');
        if (fromHash && tabs.some((t) => t.dataset.tab === fromHash)) {
            activate(fromHash, { updateHash: false });
        } else {
            activate('overview', { updateHash: false });
            const active = tabs.find((t) => t.getAttribute('aria-selected') === 'true');
            if (active) placeGlider(active);
        }

        window.addEventListener('resize', () => {
            const active = tabs.find((t) => t.getAttribute('aria-selected') === 'true');
            if (active) placeGlider(active);
        });

        window.CyberLab = window.CyberLab || {};
        window.CyberLab.activateTab = activate;
    }

    /* ------------------------- password helpers ------------------------ */
    function initPasswordToggles() {
        $$('[data-pw-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.pwToggle);
                if (!input) return;

                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.textContent = show ? 'SEMBUNYI' : 'LIHAT';
                button.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
            });
        });
    }

    function initStrengthMeter() {
        const input = $('#password');
        const bar = $('#pw-strength-bar');
        const label = $('#pw-strength-label');
        if (!input || !bar || !label) return;

        input.addEventListener('input', () => {
            const value = input.value;
            let classes = 0;
            if (/[a-z]/.test(value)) classes++;
            if (/[A-Z]/.test(value)) classes++;
            if (/[0-9]/.test(value)) classes++;
            if (/[^A-Za-z0-9]/.test(value)) classes++;

            let score = 0;
            if (value.length >= 10) score += 34;
            else if (value.length >= 6) score += 16;
            if (classes >= 3) score += 40;
            else if (classes === 2) score += 18;
            if (value.length >= 14) score += 20;
            score = Math.min(100, score);

            bar.style.width = score + '%';
            bar.style.background = score >= 70
                ? 'linear-gradient(90deg,#34d399,#22d3ee)'
                : score >= 40
                    ? 'linear-gradient(90deg,#fbbf24,#f472b6)'
                    : 'linear-gradient(90deg,#fb7185,#f472b6)';

            label.textContent = 'kekuatan: ' + (score >= 70 ? 'kuat' : score >= 40 ? 'cukup' : value ? 'lemah' : '—');
        });
    }

    function initAvatarPicker() {
        const picker = $('#avatar-picker');
        const hidden = $('#avatar-value');
        if (!picker || !hidden) return;

        picker.addEventListener('click', (event) => {
            const button = event.target.closest('[data-avatar]');
            if (!button) return;

            hidden.value = button.dataset.avatar;
            $$('[data-avatar]', picker).forEach((el) => {
                const selected = el === button;
                el.classList.toggle('selected', selected);
                el.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
        });
    }

    /* --------------------------- stats refresh ------------------------- */
    function setStatValues(stats) {
        if (!stats) return;
        state.stats = Object.assign({}, state.stats, stats);

        const map = {
            xp: stats.total_xp,
            points: stats.total_points,
            level: stats.current_level !== undefined ? stats.current_level : (stats.level ? stats.level.level : undefined),
            solved: stats.challenges_solved
        };

        Object.keys(map).forEach((key) => {
            if (map[key] === undefined || map[key] === null) return;
            $$('[data-stat="' + key + '"]').forEach((el) => {
                if (key === 'solved' && state.catalog.total) {
                    el.textContent = map[key] + '/' + state.catalog.total;
                } else {
                    el.textContent = map[key];
                }
            });
        });

        const counter = $('#solved-counter');
        if (counter && stats.challenges_solved !== undefined) {
            counter.textContent = stats.challenges_solved;
        }

        window.CyberLab = window.CyberLab || {};
        window.CyberLab.stats = state.stats;
    }

    /* ------------------------- challenge module ------------------------ */
    function markCardSolved(card) {
        if (!card) return;
        card.classList.add('is-solved');
        card.dataset.solved = '1';

        const badge = $('[data-role="status-badge"]', card);
        if (badge) {
            badge.textContent = 'Solved';
            badge.classList.add('badge-solved');
        }

        const input = $('input[name="flag"]', card);
        const submit = $('button[type="submit"]', card);
        const hintBtn = $('[data-hint-btn]', card);
        if (input) input.disabled = true;
        if (submit) submit.disabled = true;
        if (hintBtn) hintBtn.disabled = true;

        state.submissions[card.dataset.challengeId] = Object.assign(
            {}, state.submissions[card.dataset.challengeId] || {}, { status: 'solved' }
        );
    }

    function renderResult(card, message, kind) {
        const line = $('[data-role="result"]', card);
        if (!line) return;
        line.textContent = message;
        line.className = 'result-line result-' + (kind || 'info');
    }

    async function submitFlag(card, flag) {
        const challengeId = card.dataset.challengeId;
        renderResult(card, 'memverifikasi flag...', 'info');

        let payload;
        try {
            payload = await api(CL.api.submitFlag, { challenge_id: challengeId, flag: flag });
        } catch (error) {
            renderResult(card, error.message, 'err');
            return { ok: false, message: error.message };
        }

        if (payload.ok && payload.code === 'solved') {
            markCardSolved(card);
            renderResult(card, payload.message, 'ok');
            setStatValues(payload.data);
            toast(payload.message, 'ok');

            (payload.data.new_achievements || []).forEach((achievement) => {
                setTimeout(() => toast('Achievement terbuka: ' + achievement.title, 'info'), 700);
            });

            if (payload.data.level_up) {
                setTimeout(() => toast('Naik ke level ' + payload.data.current_level + '!', 'info'), 350);
            }
        } else if (payload.ok && payload.code === 'already_solved') {
            markCardSolved(card);
            renderResult(card, payload.message, 'info');
            setStatValues(payload.data);
        } else {
            renderResult(card, payload.message || 'Flag salah.', 'err');
            const attempts = payload.data && payload.data.attempts;
            const meta = $('[data-role="attempts"]', card);
            if (meta && attempts) meta.textContent = attempts + ' percobaan';
            if (payload.data && payload.data.hints_used !== undefined) {
                const hintBtn = $('[data-hint-btn]', card);
                if (hintBtn) hintBtn.dataset.hintsUsed = payload.data.hints_used;
            }
        }

        return payload;
    }

    function initChallenges() {
        const grid = $('#challenge-grid');
        if (!grid) return;

        grid.addEventListener('submit', (event) => {
            const form = event.target.closest('[data-flag-form]');
            if (!form) return;
            event.preventDefault();

            const card = form.closest('.challenge');
            const input = $('input[name="flag"]', form);
            if (!card || !input) return;

            const flag = input.value.trim();
            if (!flag) {
                renderResult(card, 'Masukkan flag terlebih dahulu.', 'err');
                input.focus();
                return;
            }

            submitFlag(card, flag);
        });

        grid.addEventListener('click', async (event) => {
            const hintBtn = event.target.closest('[data-hint-btn]');
            if (!hintBtn || hintBtn.disabled) return;

            const card = hintBtn.closest('.challenge');
            const used = parseInt(hintBtn.dataset.hintsUsed || '0', 10);
            const total = parseInt(hintBtn.dataset.hintCount || '0', 10);

            if (used >= total) {
                renderResult(card, 'Semua hint untuk challenge ini sudah dibuka.', 'info');
                return;
            }

            hintBtn.disabled = true;

            try {
                const payload = await api(CL.api.hint, { challenge_id: card.dataset.challengeId, index: used });

                if (payload.ok) {
                    const host = $('[data-role="hints"]', card);
                    if (host) {
                        const box = document.createElement('div');
                        box.className = 'hint-box';
                        box.innerHTML = '<strong>Hint ' + (used + 1) + '</strong><br>' +
                            escapeHtml(payload.data.hint).replace(/\n/g, '<br>');
                        host.appendChild(box);
                    }

                    hintBtn.dataset.hintsUsed = String(payload.data.hints_used);
                    const label = $('[data-role="hint-label"]', hintBtn);
                    if (label) label.textContent = 'Buka hint (' + (total - payload.data.hints_used) + ' tersisa)';
                    if (payload.data.hints_used >= total) hintBtn.disabled = true;

                    toast(payload.message, 'info');
                } else {
                    renderResult(card, payload.message || 'Hint tidak tersedia.', 'err');
                }
            } catch (error) {
                renderResult(card, error.message, 'err');
            } finally {
                if (!hintBtn.dataset.hintsUsed || parseInt(hintBtn.dataset.hintsUsed, 10) < total) {
                    hintBtn.disabled = false;
                }
            }
        });

        // Filter kategori
        const filters = $('#challenge-filters');
        if (filters) {
            filters.addEventListener('click', (event) => {
                const button = event.target.closest('[data-filter]');
                if (!button) return;

                const filter = button.dataset.filter;

                $$('[data-filter]', filters).forEach((el) => {
                    const active = el === button;
                    el.setAttribute('aria-pressed', active ? 'true' : 'false');
                    el.classList.toggle('chip-cyan', active);
                });

                $$('.challenge', grid).forEach((card) => {
                    const show = filter === 'all' || card.dataset.category === filter;
                    card.hidden = !show;
                    if (show) {
                        card.classList.remove('is-entering');
                        void card.offsetWidth;
                        card.classList.add('is-entering');
                    }
                });
            });
        }
    }

    /* ---------------------- localStorage migration --------------------- */
    function readLocalProgress() {
        const keys = (CL.localImport && CL.localImport.keys) || [];
        const ids = new Set();

        keys.forEach((key) => {
            let raw = null;
            try {
                raw = window.localStorage.getItem(key);
            } catch (err) {
                return;
            }
            if (!raw) return;

            let parsed = null;
            try {
                parsed = JSON.parse(raw);
            } catch (err) {
                return;
            }

            const candidates = Array.isArray(parsed)
                ? parsed
                : (parsed && (parsed.solved || parsed.challenges || parsed.completed)) || [];

            if (Array.isArray(candidates)) {
                candidates.forEach((item) => {
                    if (typeof item === 'string') ids.add(item);
                    else if (item && typeof item === 'object') {
                        const id = item.id || item.challenge_id || item.challengeId;
                        if (typeof id === 'string') ids.add(id);
                    }
                });
            } else if (candidates && typeof candidates === 'object') {
                Object.keys(candidates).forEach((id) => ids.add(id));
            }
        });

        return Array.from(ids);
    }

    function initImportModal() {
        const button = $('#import-local-btn');
        const modal = $('#import-modal');
        if (!button || !modal) return;

        const localIds = readLocalProgress().filter((id) => !state.submissions[id] ||
            state.submissions[id].status !== 'solved');

        if (localIds.length === 0) return;

        if (sessionStorage.getItem('cyberlab_import_dismissed') === '1') {
            button.hidden = false;
            button.addEventListener('click', () => { modal.hidden = false; });
            return;
        }

        const count = $('#import-count');
        if (count) count.textContent = String(localIds.length);
        button.hidden = false;
        modal.hidden = false;

        $('[data-import-skip]', modal).addEventListener('click', () => {
            modal.hidden = true;
            sessionStorage.setItem('cyberlab_import_dismissed', '1');
        });

        $('[data-import-accept]', modal).addEventListener('click', async (event) => {
            const accept = event.currentTarget;
            const resultBox = $('#import-result');
            accept.disabled = true;

            const backupKey = (CL.localImport && CL.localImport.backupKey) || 'cyberlab_progress_backup_v1';
            const keys = (CL.localImport && CL.localImport.keys) || [];

            // Simpan salinan yang dapat dipulihkan SEBELUM mengirim ke server.
            try {
                const backup = {};
                keys.forEach((key) => {
                    const value = window.localStorage.getItem(key);
                    if (value !== null) backup[key] = value;
                });
                window.localStorage.setItem(backupKey, JSON.stringify({
                    createdAt: new Date().toISOString(),
                    data: backup
                }));
            } catch (err) {
                /* localStorage penuh/diblokir: lanjutkan tanpa backup */
            }

            try {
                const payload = await api(CL.api.importLocal, { solved: localIds }, { json: true });

                if (resultBox) {
                    resultBox.hidden = false;
                    resultBox.className = 'alert ' + (payload.ok ? 'alert-ok' : 'alert-warn') + ' mt-2';
                    resultBox.textContent = payload.message;
                }

                if (payload.ok) {
                    toast(payload.message, 'ok');
                    // Salinan cadangan tetap disimpan; kunci asli dibersihkan.
                    keys.forEach((key) => {
                        try { window.localStorage.removeItem(key); } catch (err) { /* noop */ }
                    });
                    sessionStorage.setItem('cyberlab_import_dismissed', '1');

                    setTimeout(() => {
                        modal.hidden = true;
                        window.location.reload();
                    }, 1600);
                } else {
                    accept.disabled = false;
                }
            } catch (error) {
                if (resultBox) {
                    resultBox.hidden = false;
                    resultBox.className = 'alert alert-err mt-2';
                    resultBox.textContent = error.message;
                }
                accept.disabled = false;
            }
        });
    }

    /* ------------------------------- boot ------------------------------ */
    document.addEventListener('DOMContentLoaded', () => {
        initTabs();
        initPasswordToggles();
        initStrengthMeter();
        initAvatarPicker();
        initChallenges();
        initImportModal();

        // Flash server-side juga ditampilkan sebagai toast.
        $$('.alert-ok, .alert-err').forEach((alert) => {
            const text = alert.textContent.trim();
            if (!text) return;
            toast(text, alert.classList.contains('alert-ok') ? 'ok' : 'err');
        });

        window.CyberLab = window.CyberLab || {};
        window.CyberLab.toast = toast;
        window.CyberLab.api = api;
        window.CyberLab.submitFlag = submitFlag;
        window.CyberLab.state = state;
        window.CyberLab.refreshStats = setStatValues;
        window.CyberLab.escapeHtml = escapeHtml;
    });
})();
