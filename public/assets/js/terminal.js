/* ==========================================================================
   CyberLab — terminal simulator
   Interpreter perintah di sisi klien. Tidak ada eksekusi shell / OS command:
   semua perintah hanya membaca state sesi yang dikirim server (window.CYBERLAB).
   ========================================================================== */

(function () {
    'use strict';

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
    const output = document.getElementById('terminal-output');
    const form = document.getElementById('terminal-form');
    const input = document.getElementById('terminal-input');

    if (!output || !form || !input) return;

    const history = [];
    let historyIndex = -1;

    const stats = () => (window.CyberLab && window.CyberLab.state ? window.CyberLab.state.stats : CL.stats) || {};
    const submissions = () => (window.CyberLab && window.CyberLab.state ? window.CyberLab.state.submissions : CL.submissions) || {};
    const challenges = () => CL.challenges || [];

    function print(text, className) {
        const line = document.createElement('div');
        line.className = 'line ' + (className || '');
        line.textContent = text;
        output.appendChild(line);
        output.scrollTop = output.scrollHeight;
    }

    function printHtml(html) {
        const line = document.createElement('div');
        line.className = 'line';
        line.innerHTML = html;
        output.appendChild(line);
        output.scrollTop = output.scrollHeight;
    }

    function prompt(echo) {
        const span = document.createElement('span');
        span.className = 'prompt';
        span.textContent = 'visitor@cyberlab:~$ ';
        const text = document.createTextNode(echo);
        const line = document.createElement('div');
        line.className = 'line';
        line.appendChild(span);
        line.appendChild(text);
        output.appendChild(line);
        output.scrollTop = output.scrollHeight;
    }

    function banner() {
        print('   ______      __              __          __');
        print('  / ____/_  __/ /_  ___  _____/ /     ____ _/ /_');
        print(' / /   / / / / __ \\/ _ \\/ ___/ /     / __ `/ __ \\');
        print('/ /___/ /_/ / /_/ /  __/ /  / /___  / /_/ / /_/ /');
        print('\\____/\\__, /_.___/\\___/_/  /_____/  \\__,_/_.___/');
        print('     /____/   workstation shell v4 — ketik "help"', 'dim');
        print('');
    }

    function solvedCount() {
        return Object.keys(submissions()).filter((id) => submissions()[id] && submissions()[id].status === 'solved').length;
    }

    function cmdHelp() {
        print('Perintah yang tersedia:', 'ok');
        print('  help                 tampilkan bantuan ini');
        print('  whoami               identitas sesi aktif');
        print('  stats                ringkasan XP, poin, level');
        print('  challenges [kategori] daftar challenge & status');
        print('  solved               challenge yang sudah selesai');
        print('  submit <id> <flag>   kirim flag tanpa meninggalkan terminal');
        print('  hint <id>            buka hint pertama sebuah challenge');
        print('  clear                bersihkan layar');
        print('  banner               tampilkan banner');
        print('  date                 waktu server (dari browser)');
        print('');
        print('Catatan: shell ini adalah simulator, bukan akses ke sistem operasi.', 'dim');
    }

    function cmdWhoami() {
        const user = CL.user || {};
        const s = stats();
        print('user     : @' + (user.username || 'unknown'));
        print('display  : ' + (user.display_name || '-'));
        print('role     : ' + (user.role || 'user'));
        print('level    : ' + (s.current_level || 1));
        print('session  : cookie HttpOnly (tidak dapat dibaca JavaScript)', 'dim');
    }

    function cmdStats() {
        const s = stats();
        const total = (CL.catalog && CL.catalog.total) || challenges().length;
        print('total XP        : ' + (s.total_xp || 0));
        print('total points    : ' + (s.total_points || 0));
        print('current level   : ' + (s.current_level || 1));
        print('challenges      : ' + solvedCount() + '/' + total + ' solved');
        if (s.rank) print('rank            : #' + s.rank);
    }

    function cmdChallenges(arg) {
        const category = (arg || '').trim().toLowerCase();
        const list = challenges().filter((c) => !category || c.category === category);

        if (list.length === 0) {
            print('Tidak ada challenge untuk kategori "' + category + '".', 'err');
            return;
        }

        print('ID                      CATEGORY    PTS   STATUS');
        list.forEach((c) => {
            const row = submissions()[c.id];
            const solved = row && row.status === 'solved';
            const id = c.id.padEnd(23, ' ');
            const cat = c.category.padEnd(11, ' ');
            const pts = String(c.points).padStart(4, ' ');
            const status = solved ? 'solved' : (row && row.attempts ? row.attempts + ' percobaan' : 'unsolved');
            print(id + ' ' + cat + ' ' + pts + '   ' + status, solved ? 'ok' : '');
        });
    }

    function cmdSolved() {
        const solved = challenges().filter((c) => submissions()[c.id] && submissions()[c.id].status === 'solved');
        if (solved.length === 0) {
            print('Belum ada challenge yang diselesaikan.', 'dim');
            return;
        }
        solved.forEach((c) => print('  [x] ' + c.id + '  (' + c.points + ' pts)', 'ok'));
    }

    function findChallenge(id) {
        return challenges().find((c) => c.id === id) || null;
    }

    async function cmdSubmit(id, flag) {
        if (!id || !flag) {
            print('Penggunaan: submit <challenge-id> <flag>', 'err');
            return;
        }
        if (!findChallenge(id)) {
            print('Challenge "' + id + '" tidak ditemukan. Gunakan perintah "challenges".', 'err');
            return;
        }

        print('mengirim flag ke server...', 'dim');

        const response = await fetch(CL.api.submitFlag, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-CSRF-Token': CL.csrf || '',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ challenge_id: id, flag: flag }).toString(),
            credentials: 'same-origin'
        });

        let payload;
        try {
            payload = await response.json();
        } catch (err) {
            print('Respons server tidak dapat dibaca.', 'err');
            return;
        }

        if (payload.ok && payload.code === 'solved') {
            print(payload.message, 'ok');
            if (window.CyberLab && window.CyberLab.refreshStats) {
                window.CyberLab.refreshStats(payload.data);
            }
            // Sinkronkan kartu challenge di tab Challenges.
            const card = document.querySelector('[data-challenge-id="' + id + '"]');
            if (card) {
                card.classList.add('is-solved');
                const badge = card.querySelector('[data-role="status-badge"]');
                if (badge) { badge.textContent = 'Solved'; badge.classList.add('badge-solved'); }
                const field = card.querySelector('input[name="flag"]');
                const button = card.querySelector('button[type="submit"]');
                if (field) field.disabled = true;
                if (button) button.disabled = true;
            }
            (payload.data.new_achievements || []).forEach((a) => print('achievement: ' + a.title, 'ok'));
        } else {
            print(payload.message || 'Flag salah.', 'err');
        }
    }

    async function cmdHint(id) {
        if (!id) {
            print('Penggunaan: hint <challenge-id>', 'err');
            return;
        }

        const row = submissions()[id];
        const used = row && row.hints_used ? row.hints_used : 0;

        const response = await fetch(CL.api.hint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-CSRF-Token': CL.csrf || '',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ challenge_id: id, index: String(used) }).toString(),
            credentials: 'same-origin'
        });

        try {
            const payload = await response.json();
            if (payload.ok) {
                print('hint: ' + payload.data.hint, 'ok');
            } else {
                print(payload.message || 'Hint tidak tersedia.', 'err');
            }
        } catch (err) {
            print('Respons server tidak dapat dibaca.', 'err');
        }
    }

    async function run(raw) {
        const line = raw.trim();
        prompt(raw);

        if (line === '') return;

        history.push(line);
        historyIndex = history.length;

        const parts = line.split(/\s+/);
        const cmd = parts[0].toLowerCase();
        const args = parts.slice(1);

        switch (cmd) {
            case 'help': cmdHelp(); break;
            case 'whoami': cmdWhoami(); break;
            case 'stats':
            case 'progress': cmdStats(); break;
            case 'challenges':
            case 'ls': cmdChallenges(args[0]); break;
            case 'solved': cmdSolved(); break;
            case 'submit': await cmdSubmit(args[0], args.slice(1).join(' ')); break;
            case 'hint': await cmdHint(args[0]); break;
            case 'clear': output.innerHTML = ''; break;
            case 'banner': banner(); break;
            case 'date': print(new Date().toString()); break;
            case 'exit':
            case 'logout':
                print('Gunakan tombol "Keluar" pada sidebar untuk mengakhiri sesi.', 'dim');
                break;
            case 'sudo':
                print('Nice try. Shell simulator ini tidak memiliki hak istimewa.', 'err');
                break;
            case 'cat':
                print('cat: ' + (args[0] || '') + ': Permission denied (simulasi)', 'err');
                break;
            default:
                print(cmd + ': command not found. Ketik "help".', 'err');
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const value = input.value;
        input.value = '';
        await run(value);
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (historyIndex > 0) {
                historyIndex -= 1;
                input.value = history[historyIndex] || '';
            }
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (historyIndex < history.length - 1) {
                historyIndex += 1;
                input.value = history[historyIndex] || '';
            } else {
                historyIndex = history.length;
                input.value = '';
            }
        } else if (event.key === 'Tab') {
            event.preventDefault();
            const value = input.value;
            const matches = ['help', 'whoami', 'stats', 'challenges', 'solved', 'submit', 'hint', 'clear', 'banner', 'date']
                .filter((c) => c.startsWith(value));
            if (matches.length === 1) input.value = matches[0] + ' ';
        }
    });

    banner();
    print('Sesi: @' + ((CL.user && CL.user.username) || 'unknown') + ' — data berasal dari database.', 'dim');
    print('');

    // Fokuskan input saat tab terminal diaktifkan.
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-tab="terminal"]')) {
            setTimeout(() => input.focus(), 120);
        }
    });
})();
