<!DOCTYPE html>
<html lang="id" class="dark">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description"
    content="Dashboard analisis statistik personal DOTA 2 — Visualisasi data match, hero performance, dan lainnya via OpenDota API.">
  <meta name="keywords" content="DOTA 2, Stats, Dashboard, Personal, Analytics, Hero Performance, Match History, OpenDota">
  <meta name="author" content="Ahmad Ngiliyun">
  <meta name="creator" content="Ahmad Ngiliyun (https://github.com/ahmadngiliyun00)">
  <meta name="robots" content="noindex, nofollow">
  <meta property="og:title" content="DOTA 2 Dashboard">
  <meta property="og:description"
    content="Dashboard analisis statistik personal DOTA 2 — Visualisasi data match, hero performance, dan lainnya via OpenDota API.">
  <meta property="og:type" content="website">
  <meta property="og:image" content="img/logo-dota2.svg">
  <title>DOTA 2 Dashboard</title>
  <link rel="icon" type="image/x-icon" href="img/logo-dota2.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500;700;900&family=Inter:wght@300;400;500;600;700&display=swap"
    rel="stylesheet">
  <link rel="stylesheet" href="css/style.css">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
  tailwind.config = {
    darkMode: 'class',
    theme: {
      extend: {
        colors: {
          dota: {
            red: '#d23d40',
            'red-light': '#e85558',
            'red-dark': '#a82e30',
            black: '#000000',
            dark: '#0a0a0a',
            card: '#111111',
            'card-hover': '#1a1a1a',
            surface: '#161616',
            border: '#2a2a2a',
          },
          win: '#4caf50',
          loss: '#e74c4c',
        },
        fontFamily: {
          trajan: ['Trajan Bold', 'Georgia', 'serif'],
          stat: ['Orbitron', 'monospace'],
          body: ['Inter', 'system-ui', 'sans-serif'],
        },
        animation: {
          'fade-in': 'fadeIn 0.5s ease-out',
          'slide-up': 'slideUp 0.5s ease-out',
          'counter': 'counter 1.5s ease-out forwards',
          'pulse-dot': 'pulseDot 2s ease-in-out infinite',
          'glow': 'glow 2s ease-in-out infinite alternate',
        },
        keyframes: {
          fadeIn: {
            '0%': { opacity: '0' },
            '100%': { opacity: '1' },
          },
          slideUp: {
            '0%': { opacity: '0', transform: 'translateY(20px)' },
            '100%': { opacity: '1', transform: 'translateY(0)' },
          },
          pulseDot: {
            '0%, 100%': { opacity: '1' },
            '50%': { opacity: '0.3' },
          },
          glow: {
            '0%': { boxShadow: '0 0 5px rgba(210,61,64,0.3)' },
            '100%': { boxShadow: '0 0 20px rgba(210,61,64,0.5)' },
          },
        },
      }
    }
  }
  </script>
</head>

<body class="bg-black text-gray-200 font-body min-h-screen antialiased flex flex-col">

  <!-- Loading Overlay -->
  <div id="loading-overlay"
    class="fixed inset-0 bg-black z-[9999] flex flex-col items-center justify-center transition-opacity duration-500 hidden">
    <img src="img/logo-dota2.svg" alt="DOTA 2" class="w-20 h-20 mb-6 animate-pulse">
    <div class="w-10 h-10 border-3 border-dota-border border-t-dota-red rounded-full animate-spin mb-4"></div>
    <div class="text-gray-500 text-sm tracking-widest uppercase" id="loading-text">Loading player data...</div>
  </div>

  <!-- Header -->
  <header class="sticky top-0 z-50 bg-black/90 backdrop-blur-xl border-b border-dota-red/20">
    <div class="px-4 sm:px-6 lg:px-16 xl:px-24 2xl:px-32 py-3 flex items-center justify-between">
      <!-- Left: Logo -->
      <div class="flex items-center gap-3 cursor-pointer" id="logo-home">
        <img src="img/logo-dota2.svg" alt="DOTA 2" class="w-8 h-8 sm:w-10 sm:h-10">
        <div>
          <h1 class="font-trajan text-lg sm:text-xl text-dota-red tracking-wider leading-tight">DOTA 2 DASHBOARD</h1>
          <p class="text-[10px] sm:text-xs text-gray-500 tracking-[3px] uppercase">Powered by OpenDota</p>
        </div>
      </div>
      <!-- Center: Player Info (hidden until loaded) -->
      <div id="header-player-info" class="hidden items-center gap-3">
        <img id="header-avatar" src="" alt="" class="w-8 h-8 rounded-full border border-dota-red/30">
        <div class="hidden sm:block">
          <div id="header-name" class="text-sm font-semibold text-gray-200 leading-tight"></div>
          <div id="header-rank" class="text-[10px] text-gray-500"></div>
        </div>
      </div>
      <!-- Right: Status + Theme -->
      <div class="flex items-center gap-3">
        <div
          class="hidden sm:flex items-center gap-2 px-3 py-1.5 bg-dota-red/10 border border-dota-red/20 rounded-full text-xs text-dota-red">
          <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse-dot"></span>
          <span id="data-source-label">OpenDota</span>
        </div>
        <span class="text-[10px] text-gray-600 hidden md:block" id="last-updated"></span>
        <button id="theme-toggle"
          class="p-2 rounded-lg bg-dota-surface border border-dota-border text-gray-400 hover:text-dota-red hover:border-dota-red/30 transition-all"
          title="Toggle Light/Dark Mode">
          <svg id="icon-dark" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
          </svg>
          <svg id="icon-light" class="w-4 h-4 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
          </svg>
        </button>
      </div>
    </div>
  </header>

  <!-- ═══ Search / Landing Page ═══ -->
  <section id="search-landing" class="flex-1 flex flex-col items-center justify-center px-4 py-16 sm:py-24">
    <img src="img/logo-dota2.svg" alt="DOTA 2" class="w-24 h-24 mb-8 opacity-80">
    <h2 class="font-trajan text-2xl sm:text-3xl text-dota-red tracking-widest mb-2 text-center">DOTA 2 DASHBOARD</h2>
    <p class="text-gray-500 text-sm mb-8 text-center max-w-md">Masukkan Account ID atau nama player untuk melihat statistik DOTA 2 secara lengkap.</p>

    <div class="w-full max-w-lg relative">
      <div class="flex gap-2">
        <input type="text" id="search-input"
          class="flex-1 px-4 py-3 bg-dota-surface border border-dota-border rounded-lg text-gray-200 placeholder-gray-600 focus:outline-none focus:border-dota-red/50 focus:ring-1 focus:ring-dota-red/30 transition-all text-sm"
          placeholder="Account ID (contoh: 339237135) atau nama player...">
        <button id="search-btn"
          class="px-6 py-3 bg-dota-red hover:bg-dota-red-light text-white font-semibold rounded-lg transition-all hover:shadow-lg hover:shadow-dota-red/30 text-sm whitespace-nowrap">
          🔍 Search
        </button>
      </div>
      <!-- Search Results Dropdown -->
      <div id="search-results"
        class="absolute top-full left-0 right-0 mt-2 bg-dota-surface border border-dota-border rounded-lg overflow-hidden z-50 hidden shadow-2xl shadow-black/50">
      </div>
    </div>

    <p class="text-gray-600 text-xs mt-4">Powered by <a href="https://www.opendota.com" target="_blank" class="text-dota-red hover:underline">OpenDota API</a> ·
      Data dari Valve / Steam</p>
  </section>

  <!-- ═══ Dashboard (hidden until player loaded) ═══ -->
  <div id="dashboard-container" class="hidden flex-1 flex flex-col">

    <!-- Player Profile Card -->
    <div class="px-4 sm:px-6 lg:px-16 xl:px-24 2xl:px-32 py-4">
      <div id="profile-card" class="card flex flex-col sm:flex-row items-center gap-4 sm:gap-6 p-4 sm:p-6">
        <img id="profile-avatar" src="" alt="" class="w-20 h-20 sm:w-24 sm:h-24 rounded-full border-2 border-dota-red/40 shadow-lg shadow-dota-red/20">
        <div class="flex-1 text-center sm:text-left">
          <h2 id="profile-name" class="font-trajan text-xl sm:text-2xl text-dota-red tracking-wider mb-1"></h2>
          <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2 mb-2">
            <span id="profile-rank" class="badge text-xs"></span>
            <span id="profile-id" class="text-xs text-gray-600"></span>
          </div>
          <div class="flex flex-wrap items-center justify-center sm:justify-start gap-4 text-sm">
            <span id="profile-wl" class="text-gray-400"></span>
            <span id="profile-wr" class="font-stat text-sm"></span>
          </div>
        </div>
        <div class="flex gap-2">
          <a id="profile-steam-link" href="" target="_blank" rel="noopener noreferrer"
            class="px-3 py-2 bg-dota-surface border border-dota-border rounded-lg text-xs text-gray-400 hover:text-dota-red hover:border-dota-red/30 transition-all">
            🎮 Steam
          </a>
          <a id="profile-opendota-link" href="" target="_blank" rel="noopener noreferrer"
            class="px-3 py-2 bg-dota-surface border border-dota-border rounded-lg text-xs text-gray-400 hover:text-dota-red hover:border-dota-red/30 transition-all">
            📊 OpenDota
          </a>
        </div>
      </div>
    </div>

    <!-- Navigation -->
    <nav class="bg-dota-dark border-b border-dota-border overflow-x-auto scrollbar-hide sticky top-[57px] sm:top-[61px] z-40">
      <div class="px-4 sm:px-6 lg:px-16 xl:px-24 2xl:px-32 flex gap-0" id="nav-bar">
        <button class="nav-item active" data-section="overview">📊 Overview</button>
        <button class="nav-item" data-section="heroes">⚔️ Heroes</button>
        <button class="nav-item" data-section="enemies">👹 Enemies</button>
        <button class="nav-item" data-section="team-lane">🏰 Team & Lane</button>
        <button class="nav-item" data-section="timeline">📈 Timeline</button>
        <button class="nav-item" data-section="peers">🤝 Peers</button>
        <button class="nav-item" data-section="rank-history">🏅 Rank</button>
        <button class="nav-item" data-section="stats">📉 Stats</button>
        <button class="nav-item" data-section="time-analysis">🕐 Waktu</button>
        <button class="nav-item" data-section="wardmap">🗺️ Wardmap</button>
        <button class="nav-item" data-section="wordcloud">💬 Chat</button>
        <button class="nav-item" data-section="matches">📋 Matches</button>
      </div>
    </nav>

    <!-- Main Content -->
    <main class="px-4 sm:px-6 lg:px-16 xl:px-24 2xl:px-32 py-6 pb-12 flex-1">

      <!-- ═══ Overview Section ═══ -->
      <section class="section active" id="section-overview">
        <div class="section-title">📊 Overview</div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3 sm:gap-4 mb-6"
          id="overview-cards"></div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="card">
            <div class="card-title">Win / Loss Distribution</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-winloss"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">Match Type Distribution</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-matchtype"></canvas>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══ Heroes Section ═══ -->
      <section class="section" id="section-heroes">
        <div class="section-title">⚔️ Hero Performance</div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
          <div class="card">
            <div class="card-title">Most Played Heroes <span class="badge" id="hero-count-badge">-</span></div>
            <div class="chart-container h-[320px]">
              <canvas id="chart-heroes-played"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">Best Win Rate (min. 3 matches)</div>
            <div class="chart-container h-[320px]">
              <canvas id="chart-heroes-winrate"></canvas>
            </div>
          </div>
        </div>
        <div class="card">
          <div class="card-title">Hero Stats Table</div>
          <div class="table-wrapper">
            <table id="table-heroes">
              <thead>
                <tr>
                  <th>Hero</th>
                  <th>Matches</th>
                  <th>Win Rate</th>
                  <th>W/L</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="pagination" id="heroes-pagination"></div>
        </div>
      </section>

      <!-- ═══ Team & Lane Section ═══ -->
      <section class="section" id="section-team-lane">
        <div class="section-title">🏰 Team & Lane Analysis</div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
          <div class="card">
            <div class="card-title">Win Rate by Team</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-team-wr"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">Best Combos (Team + Hero + Lane)</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-best-combos"></canvas>
            </div>
          </div>
        </div>
        <div class="card">
          <div class="card-title">Full Team + Hero + Lane Breakdown</div>
          <div class="flex flex-wrap gap-2 mb-4">
            <select class="filter-input" id="filter-combo-team">
              <option value="">All Teams</option>
              <option value="Radiant">Radiant</option>
              <option value="Dire">Dire</option>
            </select>
            <select class="filter-input" id="filter-combo-role">
              <option value="">All Roles</option>
            </select>
          </div>
          <div class="table-wrapper">
            <table id="table-team-lane">
              <thead>
                <tr>
                  <th>Team</th>
                  <th>Hero</th>
                  <th>Lane/Role</th>
                  <th>Matches</th>
                  <th>Win Rate</th>
                  <th>W/L</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="pagination" id="team-lane-pagination"></div>
        </div>
      </section>

      <!-- ═══ Timeline Section ═══ -->
      <section class="section" id="section-timeline">
        <div class="section-title">📈 Match Timeline</div>
        <div class="card mb-4">
          <div class="card-title">Monthly Win Rate Trend</div>
          <div class="chart-container h-[320px]">
            <canvas id="chart-timeline-wr"></canvas>
          </div>
        </div>
        <div class="card">
          <div class="card-title">Monthly Match Count & Avg Duration</div>
          <div class="chart-container h-[320px]">
            <canvas id="chart-timeline-count"></canvas>
          </div>
        </div>
      </section>

      <!-- ═══ Peers Section ═══ -->
      <section class="section" id="section-peers">
        <div class="section-title">🤝 Peers — Teman Bermain</div>
        <div class="card mb-4">
          <div class="card-title">Top Peers by Games Played</div>
          <div class="chart-container h-[400px]">
            <canvas id="chart-peers-top"></canvas>
          </div>
        </div>
        <div class="card">
          <div class="card-title">Peers Stats Table</div>
          <div class="table-wrapper">
            <table id="table-peers">
              <thead>
                <tr>
                  <th>Player</th>
                  <th>Games</th>
                  <th>Win Rate</th>
                  <th>W/L</th>
                  <th>Last Played</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="pagination" id="peers-pagination"></div>
        </div>
        <!-- Pro Players Sub-section -->
        <div class="card mt-4">
          <div class="card-title">🌟 Pro Players Encountered</div>
          <div class="table-wrapper">
            <table id="table-pros">
              <thead>
                <tr>
                  <th>Player</th>
                  <th>Team</th>
                  <th>With</th>
                  <th>Against</th>
                  <th>Total Games</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="pagination" id="pros-pagination"></div>
        </div>
      </section>

      <!-- ═══ Rank History Section ═══ -->
      <section class="section" id="section-rank-history">
        <div class="section-title">🏅 Rank History</div>
        <div class="card mb-4">
          <div class="card-title">Rank Progression</div>
          <div class="chart-container h-[320px]">
            <canvas id="chart-rank-history"></canvas>
          </div>
        </div>
        <div class="card">
          <div class="card-title">Rank Changes</div>
          <div class="table-wrapper">
            <table id="table-rank-history">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Rank</th>
                  <th>Medal Tier</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <!-- Hero Rankings Sub-section -->
        <div class="card mt-4">
          <div class="card-title">🎯 Hero Rankings — Percentile</div>
          <div class="table-wrapper">
            <table id="table-rankings">
              <thead>
                <tr>
                  <th>Hero</th>
                  <th>Percentile</th>
                  <th>Score</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="pagination" id="rankings-pagination"></div>
        </div>
      </section>

      <!-- ═══ Time Analysis Section ═══ -->
      <section class="section" id="section-time-analysis">
        <div class="section-title">🕐 Waktu Bermain</div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <div class="card">
            <div class="card-title">Win Rate by Time Slot</div>
            <div class="chart-container h-[320px]">
              <canvas id="chart-time-slots"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">Win Rate by Day of Week</div>
            <div class="chart-container h-[320px]">
              <canvas id="chart-day-week"></canvas>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══ Stats / Histograms Section ═══ -->
      <section class="section" id="section-stats">
        <div class="section-title">📉 Distribusi Statistik</div>
        <div class="card mb-4">
          <div class="card-title">Histogram
            <select class="filter-input" id="histogram-field" style="margin-left:auto;">
              <option value="gold_per_min">Gold Per Min</option>
              <option value="xp_per_min">XP Per Min</option>
              <option value="kills">Kills</option>
              <option value="deaths">Deaths</option>
              <option value="assists">Assists</option>
              <option value="duration">Duration</option>
              <option value="last_hits">Last Hits</option>
              <option value="hero_damage">Hero Damage</option>
              <option value="hero_healing">Hero Healing</option>
              <option value="tower_damage">Tower Damage</option>
              <option value="level">Level</option>
            </select>
          </div>
          <div class="chart-container h-[400px]">
            <canvas id="chart-histogram"></canvas>
          </div>
        </div>
        <!-- Counts Detail -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div class="card">
            <div class="card-title">🎮 Game Modes</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-counts-gamemode"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">🏠 Lobby Types</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-counts-lobby"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">🛣️ Lane Roles</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-counts-lane"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">🌏 Regions</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-counts-region"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">📦 Patches</div>
            <div class="table-wrapper" style="max-height:250px;overflow-y:auto;">
              <table id="table-patches">
                <thead><tr><th>Patch</th><th>Games</th><th>Wins</th><th>WR%</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="card">
            <div class="card-title">🚪 Leaver Status</div>
            <div class="chart-container h-[250px]">
              <canvas id="chart-counts-leaver"></canvas>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══ Enemies Section ═══ -->
      <section class="section" id="section-enemies">
        <div class="section-title">👹 Heroes yang Dilawan</div>
        <div class="card mb-4">
          <div class="card-title">Most Faced Heroes <span class="badge" id="enemies-count-badge">-</span></div>
          <div class="chart-container h-[400px]">
            <canvas id="chart-enemies"></canvas>
          </div>
        </div>
        <div class="card">
          <div class="card-title">Win Rate Against Heroes Table</div>
          <div class="table-wrapper">
            <table id="table-enemies">
              <thead>
                <tr>
                  <th>Hero</th>
                  <th>Games Against</th>
                  <th>Win Rate</th>
                  <th>W/L</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="pagination" id="enemies-pagination"></div>
        </div>
      </section>

      <!-- ═══ Wardmap Section ═══ -->
      <section class="section" id="section-wardmap">
        <div class="section-title">🗺️ Ward Placement Map</div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <div class="card">
            <div class="card-title">🟢 Observer Wards <span class="badge" id="obs-count-badge">0</span></div>
            <div class="relative" style="aspect-ratio:1;max-width:500px;margin:0 auto;">
              <div id="wardmap-bg-obs" class="w-full h-full rounded-lg" style="background:linear-gradient(135deg, #1a2e1a 0%, #0d1b0d 40%, #1a1a2e 60%, #2e1a1a 100%);position:absolute;inset:0;opacity:0.7;"></div>
              <canvas id="canvas-obs" class="absolute inset-0 w-full h-full rounded-lg"></canvas>
            </div>
          </div>
          <div class="card">
            <div class="card-title">🔵 Sentry Wards <span class="badge" id="sen-count-badge">0</span></div>
            <div class="relative" style="aspect-ratio:1;max-width:500px;margin:0 auto;">
              <div id="wardmap-bg-sen" class="w-full h-full rounded-lg" style="background:linear-gradient(135deg, #1a2e1a 0%, #0d1b0d 40%, #1a1a2e 60%, #2e1a1a 100%);position:absolute;inset:0;opacity:0.7;"></div>
              <canvas id="canvas-sen" class="absolute inset-0 w-full h-full rounded-lg"></canvas>
            </div>
          </div>
        </div>
        <p class="text-gray-600 text-xs mt-4 text-center">⚠️ Data wardmap hanya tersedia untuk match yang sudah di-parse oleh OpenDota.</p>
      </section>

      <!-- ═══ Wordcloud Section ═══ -->
      <section class="section" id="section-wordcloud">
        <div class="section-title">💬 Chat Word Frequency</div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <div class="card">
            <div class="card-title">🗣️ My Words</div>
            <div class="table-wrapper" style="max-height:500px;overflow-y:auto;">
              <table id="table-my-words">
                <thead><tr><th>#</th><th>Word</th><th>Count</th><th>Bar</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="card">
            <div class="card-title">👥 All Chat Words</div>
            <div class="table-wrapper" style="max-height:500px;overflow-y:auto;">
              <table id="table-all-words">
                <thead><tr><th>#</th><th>Word</th><th>Count</th><th>Bar</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>
        <p class="text-gray-600 text-xs mt-4 text-center">⚠️ Data chat hanya tersedia untuk match yang sudah di-parse oleh OpenDota.</p>
      </section>

      <!-- ═══ Match History Section ═══ -->
      <section class="section" id="section-matches">
        <div class="section-title">📋 Match History</div>
        <div class="card">
          <div class="flex flex-wrap gap-2 mb-4">
            <input type="text" class="filter-input" id="filter-hero" placeholder="Search hero...">
            <select class="filter-input" id="filter-result">
              <option value="">All Results</option>
              <option value="Win">Win</option>
              <option value="Loss">Loss</option>
            </select>
            <select class="filter-input" id="filter-lane">
              <option value="">All Lanes</option>
              <option value="Safe Lane">Safe Lane</option>
              <option value="Mid Lane">Mid Lane</option>
              <option value="Off Lane">Off Lane</option>
              <option value="Jungle">Jungle</option>
            </select>
          </div>
          <div class="table-wrapper">
            <table id="table-matches">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Hero</th>
                  <th>Result</th>
                  <th>Team</th>
                  <th>Lane</th>
                  <th>K/D/A</th>
                  <th>Duration</th>
                  <th>Mode</th>
                </tr>
              </thead>
              <tbody id="matches-body"></tbody>
            </table>
          </div>
          <div class="pagination" id="matches-pagination"></div>
        </div>
      </section>

    </main>

    <!-- Footer -->
    <footer class="border-t border-dota-border py-4 px-4 sm:px-6 lg:px-16 xl:px-24 2xl:px-32 text-center mt-auto">
      <p class="text-xs text-gray-600">
        Built by <a href="https://github.com/ahmadngiliyun00" target="_blank" class="text-dota-red hover:underline">Ahmad
          Ngiliyun</a> · DOTA 2 Dashboard · Powered by <a href="https://www.opendota.com" target="_blank" class="text-dota-red hover:underline">OpenDota</a>
      </p>
    </footer>
  </div>

  <!-- Scripts -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
  <script src="js/dashboard.js"></script>

</body>

</html>