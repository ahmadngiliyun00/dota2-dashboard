/**
 * DOTA 2 Dashboard
 * Frontend logic — OpenDota API integration + Chart.js charts
 * Author: Ahmad Ngiliyun (https://github.com/ahmadngiliyun00)
 */

// ─── Config ──────────────────────────────────────────────────────────────────
const API_BASE = 'api.php';
const ROWS_PER_PAGE = 15;
const MATCHES_PER_PAGE = 25;
const CHART_COLORS = {
    red: '#d23d40',
    redLight: '#e85558',
    green: '#4caf50',
    loss: '#e74c4c',
    blue: '#3b82f6',
    purple: '#a855f7',
    cyan: '#06b6d4',
    orange: '#f59e0b',
    teal: '#14b8a6',
    pink: '#ec4899',
};

const CHART_PALETTE = [
    '#d23d40', '#4caf50', '#3b82f6', '#a855f7', '#06b6d4',
    '#f59e0b', '#ec4899', '#14b8a6', '#ef4444', '#8b5cf6',
    '#f97316', '#22d3ee', '#84cc16', '#e879f9', '#fb923c',
];

// ─── State ──────────────────────────────────────────────────────────────────
let currentAccountId = null;
let allMatches = [];
let matchPage = 1;
let teamLaneData = [];
const charts = {};

// Table pagination state
const tablePagers = {
    heroes: { page: 1, data: [], perPage: ROWS_PER_PAGE },
    'team-lane': { page: 1, data: [], perPage: ROWS_PER_PAGE },
    peers: { page: 1, data: [], perPage: ROWS_PER_PAGE },
    enemies: { page: 1, data: [], perPage: ROWS_PER_PAGE },
    rankings: { page: 1, data: [], perPage: ROWS_PER_PAGE },
    pros: { page: 1, data: [], perPage: ROWS_PER_PAGE },
};

// ─── Chart.js Defaults ──────────────────────────────────────────────────────
Chart.defaults.color = '#6b7280';
Chart.defaults.borderColor = 'rgba(255,255,255,0.05)';
Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.plugins.legend.labels.usePointStyle = true;
Chart.defaults.plugins.legend.labels.pointStyle = 'circle';
Chart.defaults.plugins.legend.labels.padding = 16;
Chart.defaults.plugins.tooltip.backgroundColor = 'rgba(0,0,0,0.9)';
Chart.defaults.plugins.tooltip.cornerRadius = 8;
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.titleFont = { weight: '600' };

// ─── Utilities ──────────────────────────────────────────────────────────────
async function fetchAPI(action, params = {}) {
    let url = `${API_BASE}?action=${action}`;
    if (currentAccountId && !params.account_id) {
        params.account_id = currentAccountId;
    }
    for (const [k, v] of Object.entries(params)) {
        url += `&${k}=${encodeURIComponent(v)}`;
    }
    const res = await fetch(url);
    return res.json();
}

function winRateColor(wr) {
    if (wr >= 55) return CHART_COLORS.green;
    if (wr >= 45) return CHART_COLORS.orange;
    return CHART_COLORS.loss;
}

function createWinRateBarHTML(wr) {
    return `<div class="winrate-bar">
        <div class="bar"><div class="fill" style="width:${wr}%"></div></div>
        <span class="pct" style="color:${winRateColor(wr)}">${wr}%</span>
    </div>`;
}

function createKDAHTML(k, d, a) {
    return `<div class="kda-display">
        <span class="k">${k}</span><span class="sep">/</span>
        <span class="d">${d}</span><span class="sep">/</span>
        <span class="a">${a}</span>
    </div>`;
}

function destroyChart(id) {
    if (charts[id]) { charts[id].destroy(); delete charts[id]; }
}

function timeAgo(timestamp) {
    if (!timestamp || timestamp <= 0) return '-';
    const diff = Math.floor(Date.now() / 1000) - timestamp;
    if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
    if (diff < 2592000) return `${Math.floor(diff / 86400)}d ago`;
    return new Date(timestamp * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

// ─── Generic Pagination Renderer ────────────────────────────────────────────
function renderPagination(pagerId, totalItems, currentPage, onPageChange) {
    const el = document.getElementById(`${pagerId}-pagination`);
    if (!el) return;
    const perPage = tablePagers[pagerId]?.perPage || ROWS_PER_PAGE;
    const totalPages = Math.ceil(totalItems / perPage);

    if (totalPages <= 1) {
        el.innerHTML = `<span class="page-info">${totalItems} rows</span>`;
        return;
    }

    let html = `<button ${currentPage <= 1 ? 'disabled' : ''} onclick="tablePageGo('${pagerId}',${currentPage - 1})">‹</button>`;
    for (let p = 1; p <= totalPages; p++) {
        if (totalPages > 7 && Math.abs(p - currentPage) > 2 && p !== 1 && p !== totalPages) {
            if (p === currentPage - 3 || p === currentPage + 3) html += '<span class="page-info">…</span>';
            continue;
        }
        html += `<button class="${p === currentPage ? 'active' : ''}" onclick="tablePageGo('${pagerId}',${p})">${p}</button>`;
    }
    html += `<button ${currentPage >= totalPages ? 'disabled' : ''} onclick="tablePageGo('${pagerId}',${currentPage + 1})">›</button>`;
    html += `<span class="page-info">${totalItems} rows</span>`;
    el.innerHTML = html;
}

window.tablePageGo = function(pagerId, page) {
    if (!tablePagers[pagerId]) return;
    tablePagers[pagerId].page = page;
    switch(pagerId) {
        case 'heroes': renderHeroTable(); break;
        case 'team-lane': renderTeamLaneTable(); break;
        case 'peers': renderPeersTable(); break;
        case 'enemies': renderEnemiesTable(); break;
        case 'rankings': renderRankingsTable(); break;
        case 'pros': renderProsTable(); break;
    }
};

// ─── Counter Animation ──────────────────────────────────────────────────────
function animateCounter(element, endVal, suffix = '', duration = 1200) {
    const isFloat = String(endVal).includes('.');
    const startTime = performance.now();

    function update(currentTime) {
        const elapsed = currentTime - startTime;
        const progress = Math.min(elapsed / duration, 1);
        const ease = progress === 1 ? 1 : 1 - Math.pow(2, -10 * progress);
        const current = endVal * ease;
        element.textContent = (isFloat ? current.toFixed(2) : Math.round(current)) + suffix;
        if (progress < 1) requestAnimationFrame(update);
    }
    requestAnimationFrame(update);
}

function animateAllCounters() {
    document.querySelectorAll('[data-counter]').forEach(el => {
        const val = parseFloat(el.dataset.counter);
        const suffix = el.dataset.suffix || '';
        animateCounter(el, val, suffix);
    });
}

// ─── Theme Toggle ───────────────────────────────────────────────────────────
const themeToggle = document.getElementById('theme-toggle');
const iconDark = document.getElementById('icon-dark');
const iconLight = document.getElementById('icon-light');

function setDarkMode(isDark) {
    document.documentElement.classList.toggle('dark', isDark);
    iconDark.classList.toggle('hidden', isDark);
    iconLight.classList.toggle('hidden', !isDark);
    localStorage.setItem('dota2-theme', isDark ? 'dark' : 'light');
    Chart.defaults.color = isDark ? '#6b7280' : '#9ca3af';
    Chart.defaults.borderColor = isDark ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.06)';
}

if (themeToggle) {
    const saved = localStorage.getItem('dota2-theme');
    if (saved === 'light') setDarkMode(false);
    themeToggle.addEventListener('click', () => {
        setDarkMode(!document.documentElement.classList.contains('dark'));
    });
}

// ─── Navigation ─────────────────────────────────────────────────────────────
document.querySelectorAll('.nav-item').forEach(item => {
    item.addEventListener('click', () => {
        const section = item.dataset.section;
        document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
        item.classList.add('active');
        document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
        const target = document.getElementById(`section-${section}`);
        if (target) target.classList.add('active');

        // Redraw canvases if section needs resolving after becoming visible
        if (section === 'wardmap' && window.wardmapData) {
            // Slight delay to ensure CSS has applied new display block
            setTimeout(() => {
                if (typeof window.drawWards === 'function') {
                    window.drawWards('canvas-obs', window.wardmapData.obs || [], 'rgba(76,175,80', 'obs-count-badge');
                    window.drawWards('canvas-sen', window.wardmapData.sen || [], 'rgba(33,150,243', 'sen-count-badge');
                }
            }, 10);
        }
    });
});

// ─── Logo Home ──────────────────────────────────────────────────────────────
document.getElementById('logo-home')?.addEventListener('click', () => {
    document.getElementById('dashboard-container').classList.add('hidden');
    document.getElementById('search-landing').classList.remove('hidden');
    document.getElementById('header-player-info').classList.add('hidden');
    document.getElementById('header-player-info').classList.remove('flex');
    currentAccountId = null;
});

// ═══════════════════════════════════════════════════════════════════════════════
// SEARCH
// ═══════════════════════════════════════════════════════════════════════════════

const searchInput = document.getElementById('search-input');
const searchBtn = document.getElementById('search-btn');
const searchResults = document.getElementById('search-results');
let searchTimeout = null;

function handleSearch() {
    const query = searchInput.value.trim();
    if (!query) return;

    // If it's a number, load directly as account_id
    if (/^\d+$/.test(query)) {
        loadPlayer(parseInt(query));
        return;
    }

    // Otherwise search by name
    searchByName(query);
}

async function searchByName(query) {
    searchBtn.textContent = '⏳ ...';
    searchBtn.disabled = true;

    try {
        const results = await fetchAPI('search', { q: query, account_id: '' });
        if (!results || results.length === 0) {
            searchResults.innerHTML = '<div class="p-4 text-center text-gray-500 text-sm">Tidak ada hasil ditemukan.</div>';
            searchResults.classList.remove('hidden');
            return;
        }

        searchResults.innerHTML = results.map(p => `
            <div class="search-result-item flex items-center gap-3 px-4 py-3 hover:bg-dota-card cursor-pointer transition-colors border-b border-dota-border/50 last:border-0"
                 onclick="loadPlayer(${p.account_id})">
                <img src="${p.avatarfull || 'img/logo-dota2.svg'}" alt="" class="w-10 h-10 rounded-full border border-dota-border">
                <div class="flex-1 min-w-0">
                    <div class="text-sm font-medium text-gray-200 truncate">${p.personaname || 'Unknown'}</div>
                    <div class="text-xs text-gray-500">ID: ${p.account_id}${p.last_match_time ? ' · Last match: ' + timeAgo(new Date(p.last_match_time).getTime() / 1000) : ''}</div>
                </div>
                <svg class="w-4 h-4 text-gray-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
            </div>
        `).join('');
        searchResults.classList.remove('hidden');
    } catch (err) {
        console.error('Search error:', err);
        searchResults.innerHTML = '<div class="p-4 text-center text-red-500 text-sm">Error mencari player.</div>';
        searchResults.classList.remove('hidden');
    } finally {
        searchBtn.textContent = '🔍 Search';
        searchBtn.disabled = false;
    }
}

searchBtn?.addEventListener('click', handleSearch);
searchInput?.addEventListener('keydown', e => {
    if (e.key === 'Enter') handleSearch();
});

// Close search results on outside click
document.addEventListener('click', e => {
    if (!searchResults.contains(e.target) && e.target !== searchInput) {
        searchResults.classList.add('hidden');
    }
});

// ═══════════════════════════════════════════════════════════════════════════════
// LOAD PLAYER
// ═══════════════════════════════════════════════════════════════════════════════

window.loadPlayer = async function(accountId) {
    currentAccountId = accountId;
    searchResults.classList.add('hidden');

    // Show loading
    const overlay = document.getElementById('loading-overlay');
    overlay.classList.remove('hidden');
    overlay.classList.remove('opacity-0', 'pointer-events-none');
    document.getElementById('loading-text').textContent = `Loading player ${accountId}...`;

    // Switch to dashboard view
    document.getElementById('search-landing').classList.add('hidden');
    document.getElementById('dashboard-container').classList.remove('hidden');

    try {
        // Load profile first
        await renderProfile();

        // Load all sections in parallel
        await Promise.allSettled([
            renderOverview(),
            renderHeroes(),
            renderEnemies(),
            renderTeamLane(),
            renderTimeline(),
            renderPeers(),
            renderPros(),
            renderRankHistory(),
            renderRankings(),
            renderHistograms(),
            renderTimeAnalysis(),
            renderWardmap(),
            renderWordcloud(),
            renderMatches(),
        ]);

        document.getElementById('last-updated').textContent =
            `Updated: ${new Date().toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })}`;

        // Reset to overview tab
        document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
        document.querySelector('.nav-item[data-section="overview"]')?.classList.add('active');
        document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
        document.getElementById('section-overview')?.classList.add('active');

    } catch (err) {
        console.error('Dashboard load error:', err);
    } finally {
        overlay.classList.add('opacity-0', 'pointer-events-none');
        setTimeout(() => overlay.classList.add('hidden'), 600);
    }
};

// ═══════════════════════════════════════════════════════════════════════════════
// SECTION RENDERERS
// ═══════════════════════════════════════════════════════════════════════════════

// ─── Profile ────────────────────────────────────────────────────────────────
async function renderProfile() {
    const data = await fetchAPI('profile');
    if (data.error) {
        console.error('Profile error:', data.error);
        return;
    }

    // Profile card
    document.getElementById('profile-avatar').src = data.avatarfull || 'img/logo-dota2.svg';
    document.getElementById('profile-name').textContent = data.personaname || 'Unknown Player';
    document.getElementById('profile-rank').textContent = `${data.rank_name}${data.rank_stars > 0 ? ' ' + '⭐'.repeat(data.rank_stars) : ''}`;
    document.getElementById('profile-id').textContent = `ID: ${data.account_id}`;
    document.getElementById('profile-wl').innerHTML = `<span class="text-green-400">${data.wins}W</span> / <span class="text-red-400">${data.losses}L</span>`;

    const wrEl = document.getElementById('profile-wr');
    wrEl.textContent = `${data.win_rate}%`;
    wrEl.style.color = winRateColor(data.win_rate);

    // Links
    document.getElementById('profile-steam-link').href = data.profileurl || '#';
    document.getElementById('profile-opendota-link').href = `https://www.opendota.com/players/${data.account_id}`;

    // Header player info
    document.getElementById('header-avatar').src = data.avatarfull || 'img/logo-dota2.svg';
    document.getElementById('header-name').textContent = data.personaname || 'Unknown';
    document.getElementById('header-rank').textContent = data.rank_name || '';
    document.getElementById('header-player-info').classList.remove('hidden');
    document.getElementById('header-player-info').classList.add('flex');
}

// ─── Overview ───────────────────────────────────────────────────────────────
async function renderOverview() {
    const data = await fetchAPI('overview');

    const cards = [
        { label: 'Total Matches', value: data.total_matches, highlight: true },
        { label: 'Win Rate', value: data.win_rate, suffix: '%', sub: `${data.wins}W / ${data.losses}L`, cls: data.win_rate >= 50 ? 'win' : 'loss' },
        { label: 'Avg KDA', value: data.avg_kda, sub: `${data.avg_kills} / ${data.avg_deaths} / ${data.avg_assists}` },
        { label: 'Avg GPM', value: data.avg_gpm, sub: 'Gold Per Minute' },
        { label: 'Avg XPM', value: data.avg_xpm, sub: 'Exp Per Minute' },
        { label: 'Avg Duration', value: data.avg_duration_min, suffix: 'm', sub: 'Minutes per match' },
        { label: 'Win Streak', value: data.win_streak, sub: 'Recent consecutive', cls: 'win' },
        { label: 'Loss Streak', value: data.loss_streak, sub: 'Recent consecutive', cls: 'loss' },
        { label: 'Avg Hero DMG', value: data.avg_hero_damage, sub: 'Damage to heroes' },
        { label: 'Avg Last Hits', value: data.avg_last_hits, sub: 'Farming efficiency' },
        { label: 'Ranked', value: data.ranked_count, sub: 'Ranked matches' },
        { label: 'Turbo', value: data.turbo_count, sub: 'Turbo matches' },
    ];

    const container = document.getElementById('overview-cards');
    container.innerHTML = cards.map(c => `
        <div class="stat-card${c.highlight ? ' highlight' : ''}">
            <div class="label">${c.label}</div>
            <div class="value ${c.cls || ''}" data-counter="${c.value}" data-suffix="${c.suffix || ''}">${c.value}${c.suffix || ''}</div>
            ${c.sub ? `<div class="sub">${c.sub}</div>` : ''}
        </div>
    `).join('');

    animateAllCounters();

    destroyChart('winloss');
    charts['winloss'] = new Chart(document.getElementById('chart-winloss'), {
        type: 'doughnut',
        data: { labels: ['Win', 'Loss'], datasets: [{ data: [data.wins, data.losses], backgroundColor: [CHART_COLORS.green, CHART_COLORS.loss], borderWidth: 0, hoverOffset: 8 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '65%', plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: ctx => ` ${ctx.label}: ${ctx.raw} (${((ctx.raw / (data.wins + data.losses)) * 100).toFixed(1)}%)` } } } }
    });

    destroyChart('matchtype');
    const typeData = [data.ranked_count, data.turbo_count, data.normal_count].filter(v => v > 0);
    const typeLabels = [];
    const typeColors = [];
    if (data.ranked_count > 0) { typeLabels.push('Ranked'); typeColors.push(CHART_COLORS.red); }
    if (data.turbo_count > 0) { typeLabels.push('Turbo'); typeColors.push(CHART_COLORS.cyan); }
    if (data.normal_count > 0) { typeLabels.push('Normal'); typeColors.push(CHART_COLORS.blue); }

    charts['matchtype'] = new Chart(document.getElementById('chart-matchtype'), {
        type: 'doughnut',
        data: { labels: typeLabels, datasets: [{ data: typeData, backgroundColor: typeColors, borderWidth: 0, hoverOffset: 8 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '65%', plugins: { legend: { position: 'bottom' } } }
    });
}

// ─── Heroes ─────────────────────────────────────────────────────────────────
async function renderHeroes() {
    const data = await fetchAPI('heroes');
    tablePagers.heroes.data = data;
    tablePagers.heroes.page = 1;

    document.getElementById('hero-count-badge').textContent = `${data.length} heroes`;

    const top10 = data.slice(0, 10);
    destroyChart('heroes-played');
    charts['heroes-played'] = new Chart(document.getElementById('chart-heroes-played'), {
        type: 'bar',
        data: { labels: top10.map(h => h.hero), datasets: [
            { label: 'Wins', data: top10.map(h => h.wins), backgroundColor: CHART_COLORS.green, borderRadius: 4, barPercentage: 0.7 },
            { label: 'Losses', data: top10.map(h => h.losses), backgroundColor: CHART_COLORS.loss, borderRadius: 4, barPercentage: 0.7 },
        ] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } }, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true } } }
    });

    const qualified = data.filter(h => h.matches >= 3).sort((a, b) => b.win_rate - a.win_rate).slice(0, 10);
    destroyChart('heroes-winrate');
    charts['heroes-winrate'] = new Chart(document.getElementById('chart-heroes-winrate'), {
        type: 'bar',
        data: { labels: qualified.map(h => h.hero), datasets: [{ label: 'Win Rate %', data: qualified.map(h => h.win_rate), backgroundColor: qualified.map(h => winRateColor(h.win_rate)), borderRadius: 4, barPercentage: 0.6 }] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => ` ${ctx.raw}% (${qualified[ctx.dataIndex].matches} matches)` } } }, scales: { x: { max: 100, grid: { display: false } }, y: { grid: { display: false } } } }
    });

    renderHeroTable();
}

function renderHeroTable() {
    const pg = tablePagers.heroes;
    const data = pg.data;
    const start = (pg.page - 1) * pg.perPage;
    const pageData = data.slice(start, start + pg.perPage);

    const tbody = document.querySelector('#table-heroes tbody');
    tbody.innerHTML = pageData.map(h => `
        <tr>
            <td class="td-hero">${h.hero}</td><td>${h.matches}</td>
            <td>${createWinRateBarHTML(h.win_rate)}</td>
            <td><span class="text-green">${h.wins}</span> / <span class="text-red">${h.losses}</span></td>
        </tr>
    `).join('');
    renderPagination('heroes', data.length, pg.page);
}

// ─── Team + Lane ────────────────────────────────────────────────────────────
async function renderTeamLane() {
    teamLaneData = await fetchAPI('team_lane');
    tablePagers['team-lane'].data = teamLaneData;
    tablePagers['team-lane'].page = 1;

    const teams = {};
    teamLaneData.forEach(c => {
        if (!teams[c.team]) teams[c.team] = { matches: 0, wins: 0 };
        teams[c.team].matches += c.matches;
        teams[c.team].wins += c.wins;
    });

    const teamLabels = Object.keys(teams);
    const teamWR = teamLabels.map(t => ((teams[t].wins / teams[t].matches) * 100).toFixed(1));

    destroyChart('team-wr');
    charts['team-wr'] = new Chart(document.getElementById('chart-team-wr'), {
        type: 'bar',
        data: { labels: teamLabels, datasets: [{ label: 'Win Rate %', data: teamWR, backgroundColor: teamLabels.map(t => t === 'Radiant' ? CHART_COLORS.green : CHART_COLORS.loss), borderRadius: 6, barPercentage: 0.5 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => ` ${ctx.raw}% (${teams[teamLabels[ctx.dataIndex]].matches} matches)` } } }, scales: { x: { grid: { display: false } }, y: { max: 100, beginAtZero: true } } }
    });

    const bestCombos = teamLaneData.filter(c => c.matches >= 2).sort((a, b) => b.win_rate - a.win_rate || b.matches - a.matches).slice(0, 10);
    destroyChart('best-combos');
    charts['best-combos'] = new Chart(document.getElementById('chart-best-combos'), {
        type: 'bar',
        data: { labels: bestCombos.map(c => `${c.team} ${c.hero} (${c.role})`), datasets: [{ label: 'Win Rate %', data: bestCombos.map(c => c.win_rate), backgroundColor: bestCombos.map(c => winRateColor(c.win_rate)), borderRadius: 4, barPercentage: 0.6 }] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { max: 100, grid: { display: false } }, y: { grid: { display: false }, ticks: { font: { size: 10 } } } } }
    });

    const roles = [...new Set(teamLaneData.map(c => c.role))].sort();
    const roleSelect = document.getElementById('filter-combo-role');
    roleSelect.innerHTML = '<option value="">All Roles</option>' + roles.map(r => `<option value="${r}">${r}</option>`).join('');
    renderTeamLaneTable();
}

function renderTeamLaneTable() {
    const teamFilter = document.getElementById('filter-combo-team').value;
    const roleFilter = document.getElementById('filter-combo-role').value;
    let filtered = teamLaneData;
    if (teamFilter) filtered = filtered.filter(c => c.team === teamFilter);
    if (roleFilter) filtered = filtered.filter(c => c.role === roleFilter);

    tablePagers['team-lane'].data = filtered;
    const pg = tablePagers['team-lane'];
    const totalPages = Math.ceil(filtered.length / pg.perPage);
    if (pg.page > totalPages) pg.page = totalPages || 1;
    const start = (pg.page - 1) * pg.perPage;
    const pageData = filtered.slice(start, start + pg.perPage);

    const tbody = document.querySelector('#table-team-lane tbody');
    tbody.innerHTML = pageData.map(c => `
        <tr>
            <td><span class="badge-team ${c.team.toLowerCase()}">${c.team}</span></td>
            <td class="td-hero">${c.hero}</td><td>${c.role}</td><td>${c.matches}</td>
            <td>${createWinRateBarHTML(c.win_rate)}</td>
            <td><span class="text-green">${c.wins}</span> / <span class="text-red">${c.losses}</span></td>
        </tr>
    `).join('');
    renderPagination('team-lane', filtered.length, pg.page);
}

document.getElementById('filter-combo-team')?.addEventListener('change', () => { tablePagers['team-lane'].page = 1; renderTeamLaneTable(); });
document.getElementById('filter-combo-role')?.addEventListener('change', () => { tablePagers['team-lane'].page = 1; renderTeamLaneTable(); });

// ─── Timeline ───────────────────────────────────────────────────────────────
async function renderTimeline() {
    const data = await fetchAPI('timeline');

    destroyChart('timeline-wr');
    charts['timeline-wr'] = new Chart(document.getElementById('chart-timeline-wr'), {
        type: 'line',
        data: { labels: data.map(d => d.label), datasets: [
            { label: 'Win Rate %', data: data.map(d => d.win_rate), borderColor: CHART_COLORS.red, backgroundColor: 'rgba(210,61,64,0.1)', fill: true, tension: 0.4, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: CHART_COLORS.red, borderWidth: 2 },
            { label: '50% Line', data: data.map(() => 50), borderColor: 'rgba(255,255,255,0.12)', borderDash: [5, 5], pointRadius: 0, borderWidth: 1, fill: false }
        ] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' }, tooltip: { callbacks: { afterLabel: ctx => { if (ctx.datasetIndex === 0) { return `Matches: ${data[ctx.dataIndex].matches} (${data[ctx.dataIndex].wins}W / ${data[ctx.dataIndex].losses}L)`; } } } } }, scales: { y: { max: 100, min: 0 }, x: { grid: { display: false } } } }
    });

    destroyChart('timeline-count');
    charts['timeline-count'] = new Chart(document.getElementById('chart-timeline-count'), {
        type: 'bar',
        data: { labels: data.map(d => d.label), datasets: [
            { label: 'Matches', data: data.map(d => d.matches), backgroundColor: CHART_COLORS.red, borderRadius: 4, yAxisID: 'y' },
            { label: 'Avg Duration (min)', data: data.map(d => d.avg_duration), type: 'line', borderColor: CHART_COLORS.purple, tension: 0.4, pointRadius: 4, borderWidth: 2, yAxisID: 'y1' },
        ] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, position: 'left' }, y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } } } }
    });
}

// ─── Peers ──────────────────────────────────────────────────────────────────
let allPeers = [];

async function renderPeers() {
    allPeers = await fetchAPI('peers');
    tablePagers.peers.data = allPeers;
    tablePagers.peers.page = 1;

    const top15 = allPeers.slice(0, 15);

    destroyChart('peers-top');
    charts['peers-top'] = new Chart(document.getElementById('chart-peers-top'), {
        type: 'bar',
        data: { labels: top15.map(p => p.personaname), datasets: [
            { label: 'Wins', data: top15.map(p => p.wins), backgroundColor: CHART_COLORS.green, borderRadius: 4, barPercentage: 0.7 },
            { label: 'Losses', data: top15.map(p => p.losses), backgroundColor: CHART_COLORS.loss, borderRadius: 4, barPercentage: 0.7 },
        ] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } }, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, grid: { display: false }, ticks: { font: { size: 11 } } } } }
    });

    renderPeersTable();
}

function renderPeersTable() {
    const pg = tablePagers.peers;
    const data = pg.data;
    const totalPages = Math.ceil(data.length / pg.perPage);
    if (pg.page > totalPages) pg.page = totalPages || 1;
    const start = (pg.page - 1) * pg.perPage;
    const pageData = data.slice(start, start + pg.perPage);

    const tbody = document.querySelector('#table-peers tbody');
    tbody.innerHTML = pageData.map(p => `
        <tr>
            <td>
                <div class="flex items-center gap-2">
                    ${p.avatarfull ? `<img src="${p.avatarfull}" alt="" class="w-6 h-6 rounded-full border border-dota-border">` : ''}
                    <span class="td-hero cursor-pointer hover:text-dota-red transition-colors" onclick="loadPlayer(${p.account_id})">${p.personaname}</span>
                </div>
            </td>
            <td>${p.games}</td>
            <td>${createWinRateBarHTML(p.win_rate)}</td>
            <td><span class="text-green">${p.wins}</span> / <span class="text-red">${p.losses}</span></td>
            <td class="text-gray-500 text-xs">${timeAgo(p.last_played)}</td>
        </tr>
    `).join('');
    renderPagination('peers', data.length, pg.page);
}

// ─── Rank History ───────────────────────────────────────────────────────────
async function renderRankHistory() {
    const data = await fetchAPI('ratings');

    if (!data || data.length === 0) {
        document.getElementById('chart-rank-history').parentElement.innerHTML =
            '<div class="text-center text-gray-500 py-12">No rank history data available.</div>';
        document.querySelector('#table-rank-history tbody').innerHTML =
            '<tr><td colspan="3" class="text-center text-gray-500 py-4">No data</td></tr>';
        return;
    }

    destroyChart('rank-history');
    charts['rank-history'] = new Chart(document.getElementById('chart-rank-history'), {
        type: 'line',
        data: { labels: data.map(d => d.date), datasets: [{
            label: 'Rank Tier',
            data: data.map(d => d.rank_tier),
            borderColor: CHART_COLORS.red,
            backgroundColor: 'rgba(210,61,64,0.1)',
            fill: true,
            tension: 0.4,
            pointRadius: 4,
            pointHoverRadius: 8,
            pointBackgroundColor: CHART_COLORS.red,
            borderWidth: 2,
        }] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ctx => ` ${data[ctx.dataIndex].rank_name} (${ctx.raw})` } }
            },
            scales: {
                y: { beginAtZero: false, ticks: { callback: val => { const names = { 10:'H1', 20:'G1', 30:'C1', 40:'A1', 50:'L1', 60:'An1', 70:'D1', 80:'Imm' }; return names[Math.floor(val/10)*10] || val; } } },
                x: { grid: { display: false }, ticks: { maxTicksLimit: 10, font: { size: 10 } } }
            }
        }
    });

    const tbody = document.querySelector('#table-rank-history tbody');
    tbody.innerHTML = data.slice().reverse().slice(0, 20).map(r => `
        <tr>
            <td>${r.date}</td>
            <td class="font-semibold">${r.rank_name}</td>
            <td class="text-gray-500 text-xs">${r.rank_tier}</td>
        </tr>
    `).join('');
}

// ─── Time Analysis ──────────────────────────────────────────────────────────
async function renderTimeAnalysis() {
    const data = await fetchAPI('time_analysis');
    if (!data || !data.time_slots || !data.days) return;

    destroyChart('time-slots');
    charts['time-slots'] = new Chart(document.getElementById('chart-time-slots'), {
        type: 'bar',
        data: { labels: data.time_slots.map(s => s.slot), datasets: [
            { label: 'Wins', data: data.time_slots.map(s => s.wins), backgroundColor: CHART_COLORS.green, borderRadius: 4 },
            { label: 'Losses', data: data.time_slots.map(s => s.losses), backgroundColor: CHART_COLORS.loss, borderRadius: 4 },
        ] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' }, tooltip: { callbacks: { afterLabel: ctx => `Win Rate: ${data.time_slots[ctx.dataIndex].win_rate}%` } } }, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true } } }
    });

    destroyChart('day-week');
    charts['day-week'] = new Chart(document.getElementById('chart-day-week'), {
        type: 'bar',
        data: { labels: data.days.map(d => d.day), datasets: [
            { label: 'Wins', data: data.days.map(d => d.wins), backgroundColor: CHART_COLORS.green, borderRadius: 4 },
            { label: 'Losses', data: data.days.map(d => d.losses), backgroundColor: CHART_COLORS.loss, borderRadius: 4 },
        ] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' }, tooltip: { callbacks: { afterLabel: ctx => `Win Rate: ${data.days[ctx.dataIndex].win_rate}%` } } }, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true } } }
    });
}

// ─── Histograms ─────────────────────────────────────────────────────────────
async function renderHistograms(field = null) {
    if (!field) field = document.getElementById('histogram-field')?.value || 'gold_per_min';
    const data = await fetchAPI('histograms', { field });
    if (!data || !data.data || data.data.length === 0) {
        document.getElementById('chart-histogram')?.parentElement && (document.getElementById('chart-histogram').parentElement.innerHTML =
            '<div class="text-center text-gray-500 py-12">No histogram data available.</div>');
        return;
    }

    const fieldNames = {
        gold_per_min: 'Gold Per Min', xp_per_min: 'XP Per Min', kills: 'Kills',
        deaths: 'Deaths', assists: 'Assists', duration: 'Duration (sec)',
        last_hits: 'Last Hits', hero_damage: 'Hero Damage', hero_healing: 'Hero Healing',
        tower_damage: 'Tower Damage', level: 'Level',
    };

    destroyChart('histogram');
    charts['histogram'] = new Chart(document.getElementById('chart-histogram'), {
        type: 'bar',
        data: {
            labels: data.data.map(d => d.x),
            datasets: [
                { label: 'Wins', data: data.data.map(d => d.wins), backgroundColor: CHART_COLORS.green, borderRadius: 2, barPercentage: 0.9 },
                { label: 'Losses', data: data.data.map(d => d.losses), backgroundColor: CHART_COLORS.loss, borderRadius: 2, barPercentage: 0.9 },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top' }, title: { display: true, text: fieldNames[field] || field, color: '#d23d40' } },
            scales: { x: { stacked: true, grid: { display: false }, title: { display: true, text: fieldNames[field] || field } }, y: { stacked: true, beginAtZero: true, title: { display: true, text: 'Games' } } }
        }
    });

    // Also render counts detail
    await renderCountsDetail();
}

document.getElementById('histogram-field')?.addEventListener('change', (e) => {
    renderHistograms(e.target.value);
});

// ─── Counts Detail ──────────────────────────────────────────────────────────
async function renderCountsDetail() {
    const data = await fetchAPI('counts_detail');
    if (!data || Object.keys(data).length === 0) return;

    function makeDoughnut(canvasId, items, maxItems = 8) {
        if (!items || items.length === 0) return;
        const top = items.slice(0, maxItems);
        const rest = items.slice(maxItems);
        const labels = top.map(i => i.name);
        const vals = top.map(i => i.games);
        if (rest.length > 0) {
            labels.push('Others');
            vals.push(rest.reduce((s, i) => s + i.games, 0));
        }
        destroyChart(canvasId);
        const canvas = document.getElementById(`chart-${canvasId}`);
        if (!canvas) return;
        charts[canvasId] = new Chart(canvas, {
            type: 'doughnut',
            data: { labels, datasets: [{ data: vals, backgroundColor: CHART_PALETTE.slice(0, labels.length), borderWidth: 0, hoverOffset: 6 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '55%', plugins: { legend: { position: 'bottom', labels: { font: { size: 10 }, padding: 8 } } } }
        });
    }

    makeDoughnut('counts-gamemode', data.game_modes);
    makeDoughnut('counts-lobby', data.lobby_types);
    makeDoughnut('counts-lane', data.lane_roles, 5);
    makeDoughnut('counts-region', data.regions, 6);
    makeDoughnut('counts-leaver', data.leaver_status, 6);

    // Patches table
    if (data.patches && data.patches.length > 0) {
        const tbody = document.querySelector('#table-patches tbody');
        if (tbody) {
            tbody.innerHTML = data.patches.map(p => {
                const wr = p.games > 0 ? ((p.wins / p.games) * 100).toFixed(1) : 0;
                return `<tr><td>${p.name}</td><td>${p.games}</td><td class="text-green">${p.wins}</td><td style="color:${winRateColor(wr)}">${wr}%</td></tr>`;
            }).join('');
        }
    }
}

// ─── Enemies (Against Heroes) ───────────────────────────────────────────────
let allEnemies = [];

async function renderEnemies() {
    allEnemies = await fetchAPI('against_heroes');
    tablePagers.enemies.data = allEnemies;
    tablePagers.enemies.page = 1;

    document.getElementById('enemies-count-badge').textContent = `${allEnemies.length} heroes`;

    const top15 = allEnemies.slice(0, 15);
    destroyChart('enemies');
    charts['enemies'] = new Chart(document.getElementById('chart-enemies'), {
        type: 'bar',
        data: {
            labels: top15.map(h => h.hero),
            datasets: [
                { label: 'Win', data: top15.map(h => h.against_win), backgroundColor: CHART_COLORS.green, borderRadius: 4, barPercentage: 0.7 },
                { label: 'Loss', data: top15.map(h => h.against_loss), backgroundColor: CHART_COLORS.loss, borderRadius: 4, barPercentage: 0.7 },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top' }, tooltip: { callbacks: { afterLabel: ctx => `WR: ${top15[ctx.dataIndex].against_win_rate}%` } } },
            scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true } }
        }
    });

    renderEnemiesTable();
}

function renderEnemiesTable() {
    const pg = tablePagers.enemies;
    const data = pg.data;
    const start = (pg.page - 1) * pg.perPage;
    const pageData = data.slice(start, start + pg.perPage);

    const tbody = document.querySelector('#table-enemies tbody');
    tbody.innerHTML = pageData.map(h => `
        <tr>
            <td class="td-hero">${h.hero}</td>
            <td>${h.against_games}</td>
            <td>${createWinRateBarHTML(h.against_win_rate)}</td>
            <td><span class="text-green">${h.against_win}</span> / <span class="text-red">${h.against_loss}</span></td>
        </tr>
    `).join('');
    renderPagination('enemies', data.length, pg.page);
}

// ─── Wardmap ────────────────────────────────────────────────────────────────
window.wardmapData = null;

window.drawWards = function(canvasId, wards, color, badgeId) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    const totalCount = wards.reduce((s, w) => s + w.count, 0);
    const badge = document.getElementById(badgeId);
    if (badge) badge.textContent = totalCount;

    const rect = canvas.parentElement.getBoundingClientRect();
    if (rect.width === 0) return; // Skip drawing if tab is hidden

    canvas.width = rect.width;
    canvas.height = rect.height;

    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, canvas.width, canvas.height);

    if (wards.length === 0) {
        ctx.fillStyle = '#6b7280';
        ctx.font = '14px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('No ward data available', canvas.width / 2, canvas.height / 2);
        return;
    }

    const maxCount = Math.max(...wards.map(w => w.count));
    const scaleX = canvas.width / 192;
    const scaleY = canvas.height / 192;

    wards.forEach(w => {
        const x = w.x * scaleX;
        const y = w.y * scaleY;
        const alpha = Math.max(0.2, Math.min(0.9, w.count / maxCount));
        const radius = Math.max(3, Math.min(12, (w.count / maxCount) * 12));

        ctx.beginPath();
        ctx.arc(x, y, radius, 0, Math.PI * 2);
        ctx.fillStyle = color.replace(')', `,${alpha})`);
        ctx.fill();
        ctx.strokeStyle = color.replace(')', ',0.8)');
        ctx.lineWidth = 1;
        ctx.stroke();
    });
};

async function renderWardmap() {
    const data = await fetchAPI('wardmap');
    window.wardmapData = data;

    // First attempt to draw (might be skipped if tab is hidden)
    window.drawWards('canvas-obs', data.obs || [], 'rgba(76,175,80', 'obs-count-badge');
    window.drawWards('canvas-sen', data.sen || [], 'rgba(59,130,246', 'sen-count-badge');
}

// ─── Wordcloud ──────────────────────────────────────────────────────────────
async function renderWordcloud() {
    const data = await fetchAPI('wordcloud');

    function fillWordTable(tableId, words) {
        const tbody = document.querySelector(`#${tableId} tbody`);
        if (!tbody) return;
        if (!words || words.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-gray-500 py-4">No chat data available.</td></tr>';
            return;
        }

        const maxCount = words[0].count;
        tbody.innerHTML = words.map((w, i) => {
            const pct = ((w.count / maxCount) * 100).toFixed(0);
            return `<tr>
                <td class="text-gray-500">${i + 1}</td>
                <td class="td-hero">${w.word}</td>
                <td>${w.count}</td>
                <td><div class="winrate-bar"><div class="bar" style="background:#2a2a2a"><div class="fill" style="width:${pct}%;background:${CHART_COLORS.cyan}"></div></div></div></td>
            </tr>`;
        }).join('');
    }

    fillWordTable('table-my-words', data.my_words || []);
    fillWordTable('table-all-words', data.all_words || []);
}

// ─── Pro Players ────────────────────────────────────────────────────────────
let allPros = [];

async function renderPros() {
    allPros = await fetchAPI('pros');
    tablePagers.pros.data = allPros;
    tablePagers.pros.page = 1;
    renderProsTable();
}

function renderProsTable() {
    const pg = tablePagers.pros;
    const data = pg.data;
    const start = (pg.page - 1) * pg.perPage;
    const pageData = data.slice(start, start + pg.perPage);

    const tbody = document.querySelector('#table-pros tbody');
    if (!tbody) return;
    if (!data || data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-gray-500 py-4">No pro player encounters found.</td></tr>';
        return;
    }

    tbody.innerHTML = pageData.map(p => `
        <tr>
            <td>
                <div class="flex items-center gap-2">
                    ${p.avatarfull ? `<img src="${p.avatarfull}" alt="" class="w-6 h-6 rounded-full border border-dota-border">` : ''}
                    <span class="td-hero">${p.name || p.personaname}</span>
                </div>
            </td>
            <td class="text-xs">${p.team_name ? `${p.team_name}` : '-'}</td>
            <td>${p.with_games > 0 ? `<span class="text-green">${p.with_win}</span>/${p.with_games}` : '-'}</td>
            <td>${p.against_games > 0 ? `<span class="text-red">${p.against_win}</span>/${p.against_games}` : '-'}</td>
            <td>${p.games}</td>
        </tr>
    `).join('');
    renderPagination('pros', data.length, pg.page);
}

// ─── Rankings ───────────────────────────────────────────────────────────────
let allRankings = [];

async function renderRankings() {
    allRankings = await fetchAPI('rankings');
    tablePagers.rankings.data = allRankings;
    tablePagers.rankings.page = 1;
    renderRankingsTable();
}

function renderRankingsTable() {
    const pg = tablePagers.rankings;
    const data = pg.data;
    const start = (pg.page - 1) * pg.perPage;
    const pageData = data.slice(start, start + pg.perPage);

    const tbody = document.querySelector('#table-rankings tbody');
    if (!tbody) return;
    if (!data || data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="text-center text-gray-500 py-4">No ranking data available.</td></tr>';
        return;
    }

    tbody.innerHTML = pageData.map(r => {
        const color = r.percent_rank >= 90 ? CHART_COLORS.green : r.percent_rank >= 50 ? CHART_COLORS.orange : CHART_COLORS.loss;
        return `<tr>
            <td class="td-hero">${r.hero}</td>
            <td>${createWinRateBarHTML(r.percent_rank)}</td>
            <td style="color:${color}">${r.score}</td>
        </tr>`;
    }).join('');
    renderPagination('rankings', data.length, pg.page);
}

// ─── Match History ──────────────────────────────────────────────────────────
async function renderMatches() {
    allMatches = await fetchAPI('matches');
    matchPage = 1;
    renderMatchTable();
}

function renderMatchTable() {
    const heroFilter = document.getElementById('filter-hero')?.value?.toLowerCase() || '';
    const resultFilter = document.getElementById('filter-result')?.value || '';
    const laneFilter = document.getElementById('filter-lane')?.value || '';

    let filtered = allMatches;
    if (heroFilter) filtered = filtered.filter(m => m.hero.toLowerCase().includes(heroFilter));
    if (resultFilter) filtered = filtered.filter(m => m.result === resultFilter);
    if (laneFilter) filtered = filtered.filter(m => m.lane_name === laneFilter);

    const totalPages = Math.ceil(filtered.length / MATCHES_PER_PAGE);
    if (matchPage > totalPages) matchPage = totalPages || 1;
    const start = (matchPage - 1) * MATCHES_PER_PAGE;
    const pageData = filtered.slice(start, start + MATCHES_PER_PAGE);

    const tbody = document.getElementById('matches-body');
    tbody.innerHTML = pageData.map(m => {
        const resultClass = m.is_abandon ? 'td-abandon' : (m.result === 'Win' ? 'td-win' : 'td-loss');
        return `<tr>
            <td class="text-xs">${m.date}<br><span class="text-gray-600">${m.time}</span></td>
            <td class="td-hero">${m.hero}</td>
            <td class="${resultClass}">${m.is_abandon ? 'Abandon' : m.result}</td>
            <td><span class="badge-team ${m.team.toLowerCase()}">${m.team}</span></td>
            <td class="text-xs">${m.lane_name}</td>
            <td>${createKDAHTML(m.kills, m.deaths, m.assists)}</td>
            <td>${m.duration}</td>
            <td class="text-xs">${m.lobby_name}</td>
        </tr>`;
    }).join('');

    const pagEl = document.getElementById('matches-pagination');
    if (totalPages <= 1) { pagEl.innerHTML = `<span class="page-info">${filtered.length} matches</span>`; return; }

    let pHTML = `<button ${matchPage <= 1 ? 'disabled' : ''} onclick="matchPageGo(${matchPage - 1})">‹</button>`;
    for (let p = 1; p <= totalPages; p++) {
        if (totalPages > 7 && Math.abs(p - matchPage) > 2 && p !== 1 && p !== totalPages) {
            if (p === matchPage - 3 || p === matchPage + 3) pHTML += '<span class="page-info">…</span>';
            continue;
        }
        pHTML += `<button class="${p === matchPage ? 'active' : ''}" onclick="matchPageGo(${p})">${p}</button>`;
    }
    pHTML += `<button ${matchPage >= totalPages ? 'disabled' : ''} onclick="matchPageGo(${matchPage + 1})">›</button>`;
    pHTML += `<span class="page-info">${filtered.length} matches</span>`;
    pagEl.innerHTML = pHTML;
}

window.matchPageGo = function(p) { matchPage = p; renderMatchTable(); };

['filter-hero', 'filter-result', 'filter-lane'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener(el.type === 'text' ? 'input' : 'change', () => { matchPage = 1; renderMatchTable(); });
});

// ═══════════════════════════════════════════════════════════════════════════════
// INITIALIZATION
// ═══════════════════════════════════════════════════════════════════════════════
async function init() {
    try {
        // Load constants and check for default account ID
        const constants = await fetchAPI('constants', { account_id: '' });
        const defaultId = constants.default_account_id;

        if (defaultId && defaultId !== '') {
            searchInput.value = defaultId;
        }
    } catch (err) {
        console.error('Init error:', err);
    }
}

init();
