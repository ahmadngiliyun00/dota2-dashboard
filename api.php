<?php
/**
 * DOTA 2 Dashboard API — OpenDota Proxy
 * Proxies requests to OpenDota API with file-based caching.
 *
 * Endpoints: ?action=search|profile|overview|heroes|matches|recent_matches|peers|ratings|rankings|time_analysis|team_lane|constants
 * All player endpoints require: &account_id=XXXXX
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// ─── Environment Loader ────────────────────────────────────────────────────────
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        list($name, $value) = explode('=', $line, 2);
        $_ENV[trim($name)] = trim($value);
        putenv(sprintf('%s=%s', trim($name), trim($value)));
    }
}

loadEnv(__DIR__ . '/.env');

// ─── Configuration ──────────────────────────────────────────────────────────────
define('OPENDOTA_BASE', 'https://api.opendota.com/api');
define('API_KEY', getenv('OPENDOTA_API_KEY') ?: '');
define('CACHE_DIR', __DIR__ . '/' . (getenv('CACHE_DIR') ?: '.cache'));
define('CACHE_TTL', (int)(getenv('CACHE_TTL') ?: 300));
define('ACCOUNT_ID', getenv('ACCOUNT_ID') ?: '');

// Ensure cache directory exists
if (!is_dir(CACHE_DIR)) {
    mkdir(CACHE_DIR, 0755, true);
}

// ─── OpenDota API Fetcher ───────────────────────────────────────────────────────

function fetchOpenDota(string $endpoint, int $cacheTTL = -1): ?array {
    if ($cacheTTL < 0) $cacheTTL = CACHE_TTL;

    // Build URL
    $url = OPENDOTA_BASE . $endpoint;
    if (API_KEY !== '') {
        $separator = strpos($url, '?') !== false ? '&' : '?';
        $url .= $separator . 'api_key=' . API_KEY;
    }

    // Cache key
    $cacheKey = md5($endpoint);
    $cacheFile = CACHE_DIR . '/' . $cacheKey . '.json';

    // Check cache
    if (file_exists($cacheFile)) {
        $cache = json_decode(file_get_contents($cacheFile), true);
        if ($cache && isset($cache['timestamp']) && (time() - $cache['timestamp']) < $cacheTTL) {
            return $cache['data'];
        }
    }

    // Fetch from API
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'follow_location' => true,
            'max_redirects' => 5,
            'timeout' => 15,
            'user_agent' => 'DOTA2Dashboard/1.0',
            'header' => "Accept: application/json\r\n"
        ]
    ]);

    $response = @file_get_contents($url, false, $context);
    if ($response === false) return null;

    $data = json_decode($response, true);
    if ($data === null) return null;

    // Save to cache
    file_put_contents($cacheFile, json_encode([
        'timestamp' => time(),
        'data' => $data
    ]));

    return $data;
}

// ─── Hero Constants (cached heavily) ────────────────────────────────────────────

function getHeroMap(): array {
    static $map = null;
    if ($map !== null) return $map;

    $heroes = fetchOpenDota('/heroes', 86400); // Cache 24 hours
    $map = [];
    if ($heroes) {
        foreach ($heroes as $hero) {
            $map[$hero['id']] = $hero;
        }
    }
    return $map;
}

function heroName(int $heroId): string {
    $map = getHeroMap();
    return $map[$heroId]['localized_name'] ?? "Hero #$heroId";
}

function heroIcon(int $heroId): string {
    $map = getHeroMap();
    $icon = $map[$heroId]['icon'] ?? '';
    if ($icon) return 'https://cdn.cloudflare.steamstatic.com' . $icon;
    return '';
}

function heroImg(int $heroId): string {
    $map = getHeroMap();
    $heroes = fetchOpenDota('/heroStats', 86400);
    if ($heroes) {
        foreach ($heroes as $h) {
            if ($h['id'] === $heroId && isset($h['img'])) {
                return 'https://cdn.cloudflare.steamstatic.com' . $h['img'];
            }
        }
    }
    return '';
}

// ─── Game Constants ─────────────────────────────────────────────────────────────

function getLobbyTypes(): array {
    static $map = null;
    if ($map !== null) return $map;
    $data = fetchOpenDota('/constants/lobby_type', 86400);
    $map = $data ?: [];
    return $map;
}

function getGameModes(): array {
    static $map = null;
    if ($map !== null) return $map;
    $data = fetchOpenDota('/constants/game_mode', 86400);
    $map = $data ?: [];
    return $map;
}

function getItemMap(): array {
    static $map = null;
    if ($map !== null) return $map;
    $data = fetchOpenDota('/constants/items', 86400);
    $map = $data ?: [];
    return $map;
}

function lobbyName(int $type): string {
    $map = getLobbyTypes();
    return $map[$type]['name'] ?? "Lobby #$type";
}

function gameModeName(int $mode): string {
    $map = getGameModes();
    return $map[$mode]['name'] ?? "Mode #$mode";
}

function itemName(int $itemId): string {
    $map = getItemMap();
    foreach ($map as $key => $item) {
        if (isset($item['id']) && $item['id'] === $itemId) {
            return ucwords(str_replace('_', ' ', $key));
        }
    }
    return '';
}

function laneRoleName(?int $role): string {
    $names = [1 => 'Safe Lane', 2 => 'Mid Lane', 3 => 'Off Lane', 4 => 'Jungle'];
    return $names[$role] ?? 'Unknown';
}

function isWin(array $match): bool {
    $playerSlot = $match['player_slot'] ?? 0;
    $radiantWin = $match['radiant_win'] ?? false;
    $isRadiant = $playerSlot < 128;
    return ($isRadiant && $radiantWin) || (!$isRadiant && !$radiantWin);
}

function getTeam(array $match): string {
    $playerSlot = $match['player_slot'] ?? 0;
    return $playerSlot < 128 ? 'Radiant' : 'Dire';
}

// ─── API Actions ────────────────────────────────────────────────────────────────

function actionSearch(): array {
    $q = $_GET['q'] ?? '';
    if (empty($q)) return ['error' => 'Missing search query parameter: q'];

    $data = fetchOpenDota('/search?q=' . urlencode($q), 60);
    if (!$data) return [];

    $results = [];
    foreach (array_slice($data, 0, 15) as $p) {
        $results[] = [
            'account_id' => $p['account_id'] ?? 0,
            'personaname' => $p['personaname'] ?? '',
            'avatarfull' => $p['avatarfull'] ?? '',
            'last_match_time' => $p['last_match_time'] ?? '',
        ];
    }
    return $results;
}

function actionProfile(int $accountId): array {
    $player = fetchOpenDota("/players/$accountId");
    if (!$player) return ['error' => 'Player not found'];

    $wl = fetchOpenDota("/players/$accountId/wl");

    $profile = $player['profile'] ?? [];
    $rankTier = $player['rank_tier'] ?? null;
    $leaderboard = $player['leaderboard_rank'] ?? null;

    // Decode rank tier
    $rankName = 'Unknown';
    $rankStars = 0;
    if ($rankTier) {
        $rankNames = [1 => 'Herald', 2 => 'Guardian', 3 => 'Crusader', 4 => 'Archon', 5 => 'Legend', 6 => 'Ancient', 7 => 'Divine', 8 => 'Immortal'];
        $tier = intdiv($rankTier, 10);
        $rankStars = $rankTier % 10;
        $rankName = $rankNames[$tier] ?? 'Unknown';
        if ($tier === 8) $rankStars = 0; // Immortal has no stars
    }

    return [
        'account_id' => $profile['account_id'] ?? $accountId,
        'personaname' => $profile['personaname'] ?? '',
        'avatar' => $profile['avatar'] ?? '',
        'avatarmedium' => $profile['avatarmedium'] ?? '',
        'avatarfull' => $profile['avatarfull'] ?? '',
        'profileurl' => $profile['profileurl'] ?? '',
        'rank_tier' => $rankTier,
        'rank_name' => $rankName,
        'rank_stars' => $rankStars,
        'leaderboard_rank' => $leaderboard,
        'wins' => $wl['win'] ?? 0,
        'losses' => $wl['lose'] ?? 0,
        'win_rate' => ($wl && ($wl['win'] + $wl['lose']) > 0)
            ? round(($wl['win'] / ($wl['win'] + $wl['lose'])) * 100, 1)
            : 0,
    ];
}

function actionOverview(int $accountId): array {
    $wl = fetchOpenDota("/players/$accountId/wl");
    $totals = fetchOpenDota("/players/$accountId/totals");
    $counts = fetchOpenDota("/players/$accountId/counts");
    $recentMatches = fetchOpenDota("/players/$accountId/recentMatches");

    $wins = $wl['win'] ?? 0;
    $losses = $wl['lose'] ?? 0;
    $total = $wins + $losses;
    $winRate = $total > 0 ? round(($wins / $total) * 100, 1) : 0;

    // Extract totals
    $totalMap = [];
    if ($totals) {
        foreach ($totals as $t) {
            $totalMap[$t['field']] = $t;
        }
    }

    $avgKills = isset($totalMap['kills']) && $totalMap['kills']['n'] > 0
        ? round($totalMap['kills']['sum'] / $totalMap['kills']['n'], 1) : 0;
    $avgDeaths = isset($totalMap['deaths']) && $totalMap['deaths']['n'] > 0
        ? round($totalMap['deaths']['sum'] / $totalMap['deaths']['n'], 1) : 0;
    $avgAssists = isset($totalMap['assists']) && $totalMap['assists']['n'] > 0
        ? round($totalMap['assists']['sum'] / $totalMap['assists']['n'], 1) : 0;
    $avgGPM = isset($totalMap['gold_per_min']) && $totalMap['gold_per_min']['n'] > 0
        ? round($totalMap['gold_per_min']['sum'] / $totalMap['gold_per_min']['n']) : 0;
    $avgXPM = isset($totalMap['xp_per_min']) && $totalMap['xp_per_min']['n'] > 0
        ? round($totalMap['xp_per_min']['sum'] / $totalMap['xp_per_min']['n']) : 0;
    $avgDuration = isset($totalMap['duration']) && $totalMap['duration']['n'] > 0
        ? round(($totalMap['duration']['sum'] / $totalMap['duration']['n']) / 60, 1) : 0;
    $avgKDA = $avgDeaths > 0 ? round(($avgKills + $avgAssists) / $avgDeaths, 2) : 0;

    // Lobby type counts
    $rankedCount = 0;
    $turboCount = 0;
    $normalCount = 0;
    if ($counts && isset($counts['lobby_type'])) {
        foreach ($counts['lobby_type'] as $key => $val) {
            if ($key == '7') $rankedCount = $val['games'] ?? 0;    // Ranked
            if ($key == '0') $normalCount = $val['games'] ?? 0;    // Normal
            if ($key == '23') $turboCount = $val['games'] ?? 0;    // Turbo (lobby_type 23 = not standard, use game_mode)
        }
    }
    // Turbo is game_mode 23
    if ($counts && isset($counts['game_mode'])) {
        foreach ($counts['game_mode'] as $key => $val) {
            if ($key == '23') $turboCount = $val['games'] ?? 0;
        }
    }

    // Win/loss streak from recent matches
    $winStreak = $lossStreak = $curWin = $curLoss = 0;
    if ($recentMatches) {
        foreach ($recentMatches as $m) {
            if (isWin($m)) { $curWin++; $curLoss = 0; }
            else { $curLoss++; $curWin = 0; }
            $winStreak = max($winStreak, $curWin);
            $lossStreak = max($lossStreak, $curLoss);
        }
    }

    // Hero damage & hero healing averages
    $avgHeroDmg = isset($totalMap['hero_damage']) && $totalMap['hero_damage']['n'] > 0
        ? round($totalMap['hero_damage']['sum'] / $totalMap['hero_damage']['n']) : 0;
    $avgHeroHeal = isset($totalMap['hero_healing']) && $totalMap['hero_healing']['n'] > 0
        ? round($totalMap['hero_healing']['sum'] / $totalMap['hero_healing']['n']) : 0;
    $avgLastHits = isset($totalMap['last_hits']) && $totalMap['last_hits']['n'] > 0
        ? round($totalMap['last_hits']['sum'] / $totalMap['last_hits']['n'], 1) : 0;
    $avgDenies = isset($totalMap['denies']) && $totalMap['denies']['n'] > 0
        ? round($totalMap['denies']['sum'] / $totalMap['denies']['n'], 1) : 0;

    return [
        'total_matches' => $total,
        'wins' => $wins,
        'losses' => $losses,
        'win_rate' => $winRate,
        'avg_kda' => $avgKDA,
        'avg_kills' => $avgKills,
        'avg_deaths' => $avgDeaths,
        'avg_assists' => $avgAssists,
        'avg_gpm' => $avgGPM,
        'avg_xpm' => $avgXPM,
        'avg_duration_min' => $avgDuration,
        'ranked_count' => $rankedCount,
        'turbo_count' => $turboCount,
        'normal_count' => $normalCount,
        'win_streak' => $winStreak,
        'loss_streak' => $lossStreak,
        'avg_hero_damage' => $avgHeroDmg,
        'avg_hero_healing' => $avgHeroHeal,
        'avg_last_hits' => $avgLastHits,
        'avg_denies' => $avgDenies,
    ];
}

function actionHeroes(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/heroes");
    if (!$data) return [];

    $result = [];
    foreach ($data as $h) {
        if ($h['games'] < 1) continue;
        $heroId = (int)$h['hero_id'];
        $games = $h['games'];
        $wins = $h['win'];
        $losses = $games - $wins;
        $winRate = $games > 0 ? round(($wins / $games) * 100, 1) : 0;

        // against data
        $againstGames = $h['against_games'] ?? 0;
        $againstWin = $h['against_win'] ?? 0;

        $result[] = [
            'hero_id' => $heroId,
            'hero' => heroName($heroId),
            'icon' => heroIcon($heroId),
            'matches' => $games,
            'wins' => $wins,
            'losses' => $losses,
            'win_rate' => $winRate,
            'against_games' => $againstGames,
            'against_win' => $againstWin,
            'against_win_rate' => $againstGames > 0 ? round(($againstWin / $againstGames) * 100, 1) : 0,
            'last_played' => $h['last_played'] ?? 0,
        ];
    }

    usort($result, fn($a, $b) => $b['matches'] <=> $a['matches']);
    return $result;
}

function actionMatches(int $accountId): array {
    $limit = (int)($_GET['limit'] ?? 200);
    $offset = (int)($_GET['offset'] ?? 0);

    $endpoint = "/players/$accountId/matches?limit=$limit&offset=$offset";

    // Apply filters if provided
    if (isset($_GET['hero_id']) && $_GET['hero_id'] !== '') $endpoint .= '&hero_id=' . (int)$_GET['hero_id'];
    if (isset($_GET['win']) && $_GET['win'] !== '') $endpoint .= '&win=' . (int)$_GET['win'];
    if (isset($_GET['lobby_type']) && $_GET['lobby_type'] !== '') $endpoint .= '&lobby_type=' . (int)$_GET['lobby_type'];
    if (isset($_GET['lane_role']) && $_GET['lane_role'] !== '') $endpoint .= '&lane_role=' . (int)$_GET['lane_role'];

    $data = fetchOpenDota($endpoint);
    if (!$data) return [];

    $result = [];
    foreach ($data as $m) {
        $heroId = $m['hero_id'] ?? 0;
        $won = isWin($m);
        $duration = $m['duration'] ?? 0;
        $durationMin = floor($duration / 60);
        $durationSec = $duration % 60;
        $startTime = $m['start_time'] ?? 0;

        $result[] = [
            'match_id' => $m['match_id'] ?? 0,
            'hero_id' => $heroId,
            'hero' => heroName($heroId),
            'icon' => heroIcon($heroId),
            'result' => $won ? 'Win' : 'Loss',
            'team' => getTeam($m),
            'kills' => $m['kills'] ?? 0,
            'deaths' => $m['deaths'] ?? 0,
            'assists' => $m['assists'] ?? 0,
            'gpm' => $m['gold_per_min'] ?? 0,
            'xpm' => $m['xp_per_min'] ?? 0,
            'duration' => sprintf('%d:%02d', $durationMin, $durationSec),
            'duration_seconds' => $duration,
            'start_time' => $startTime,
            'date' => $startTime > 0 ? date('d/m/Y', $startTime) : '-',
            'time' => $startTime > 0 ? date('H:i', $startTime) : '-',
            'lobby_type' => $m['lobby_type'] ?? 0,
            'lobby_name' => lobbyName($m['lobby_type'] ?? 0),
            'game_mode' => $m['game_mode'] ?? 0,
            'game_mode_name' => gameModeName($m['game_mode'] ?? 0),
            'lane_role' => $m['lane_role'] ?? null,
            'lane_name' => laneRoleName($m['lane_role'] ?? null),
            'skill' => $m['skill'] ?? null,
            'party_size' => $m['party_size'] ?? null,
            'leaver_status' => $m['leaver_status'] ?? 0,
            'is_abandon' => ($m['leaver_status'] ?? 0) >= 2,
            'average_rank' => $m['average_rank'] ?? null,
        ];
    }

    return $result;
}

function actionRecentMatches(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/recentMatches", 120);
    if (!$data) return [];

    $result = [];
    foreach ($data as $m) {
        $heroId = $m['hero_id'] ?? 0;
        $won = isWin($m);
        $duration = $m['duration'] ?? 0;
        $durationMin = floor($duration / 60);
        $durationSec = $duration % 60;
        $startTime = $m['start_time'] ?? 0;

        $result[] = [
            'match_id' => $m['match_id'] ?? 0,
            'hero_id' => $heroId,
            'hero' => heroName($heroId),
            'icon' => heroIcon($heroId),
            'result' => $won ? 'Win' : 'Loss',
            'team' => getTeam($m),
            'kills' => $m['kills'] ?? 0,
            'deaths' => $m['deaths'] ?? 0,
            'assists' => $m['assists'] ?? 0,
            'gpm' => $m['gold_per_min'] ?? 0,
            'xpm' => $m['xp_per_min'] ?? 0,
            'hero_damage' => $m['hero_damage'] ?? 0,
            'hero_healing' => $m['hero_healing'] ?? 0,
            'last_hits' => $m['last_hits'] ?? 0,
            'duration' => sprintf('%d:%02d', $durationMin, $durationSec),
            'duration_seconds' => $duration,
            'start_time' => $startTime,
            'date' => $startTime > 0 ? date('d/m/Y', $startTime) : '-',
            'time' => $startTime > 0 ? date('H:i', $startTime) : '-',
            'lobby_type' => $m['lobby_type'] ?? 0,
            'lobby_name' => lobbyName($m['lobby_type'] ?? 0),
            'game_mode' => $m['game_mode'] ?? 0,
            'game_mode_name' => gameModeName($m['game_mode'] ?? 0),
            'lane_role' => $m['lane_role'] ?? null,
            'lane_name' => laneRoleName($m['lane_role'] ?? null),
            'skill' => $m['skill'] ?? null,
            'party_size' => $m['party_size'] ?? null,
            'is_abandon' => ($m['leaver_status'] ?? 0) >= 2,
        ];
    }

    return $result;
}

function actionPeers(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/peers");
    if (!$data) return [];

    $result = [];
    foreach (array_slice($data, 0, 50) as $p) {
        if (($p['games'] ?? 0) < 1) continue;
        $games = $p['games'];
        $wins = $p['win'];
        $result[] = [
            'account_id' => $p['account_id'] ?? 0,
            'personaname' => $p['personaname'] ?? 'Unknown',
            'avatar' => $p['avatar'] ?? '',
            'avatarfull' => $p['avatarfull'] ?? '',
            'games' => $games,
            'wins' => $wins,
            'losses' => $games - $wins,
            'win_rate' => round(($wins / $games) * 100, 1),
            'last_played' => $p['last_played'] ?? 0,
        ];
    }

    return $result;
}

function actionRatings(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/ratings");
    if (!$data) return [];

    $rankNames = [1 => 'Herald', 2 => 'Guardian', 3 => 'Crusader', 4 => 'Archon', 5 => 'Legend', 6 => 'Ancient', 7 => 'Divine', 8 => 'Immortal'];

    $result = [];
    foreach ($data as $r) {
        $rankTier = $r['rank_tier'] ?? 0;
        $tier = intdiv($rankTier, 10);
        $stars = $rankTier % 10;
        $result[] = [
            'match_id' => $r['match_id'] ?? 0,
            'rank_tier' => $rankTier,
            'rank_name' => ($rankNames[$tier] ?? 'Unknown') . ($tier < 8 && $stars > 0 ? " $stars" : ''),
            'time' => $r['time'] ?? 0,
            'date' => isset($r['time']) && $r['time'] > 0 ? date('d M Y', $r['time']) : '-',
        ];
    }

    return $result;
}

function actionRankings(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/rankings");
    if (!$data) return [];

    $result = [];
    foreach ($data as $r) {
        $heroId = $r['hero_id'] ?? 0;
        $result[] = [
            'hero_id' => $heroId,
            'hero' => heroName($heroId),
            'icon' => heroIcon($heroId),
            'score' => round($r['score'] ?? 0, 2),
            'percent_rank' => round(($r['percent_rank'] ?? 0) * 100, 1),
        ];
    }

    usort($result, fn($a, $b) => $b['percent_rank'] <=> $a['percent_rank']);
    return $result;
}

function actionTeamLane(int $accountId): array {
    // Get matches and compute team + lane role combos
    $matches = fetchOpenDota("/players/$accountId/matches?limit=500");
    if (!$matches) return [];

    $combos = [];
    foreach ($matches as $m) {
        $team = getTeam($m);
        $heroId = $m['hero_id'] ?? 0;
        $hero = heroName($heroId);
        $laneRole = $m['lane_role'] ?? null;
        $laneName = laneRoleName($laneRole);
        $won = isWin($m);

        $key = "$team|$hero|$laneName";
        if (!isset($combos[$key])) {
            $combos[$key] = [
                'team' => $team,
                'hero' => $hero,
                'hero_id' => $heroId,
                'icon' => heroIcon($heroId),
                'role' => $laneName,
                'matches' => 0,
                'wins' => 0,
            ];
        }
        $combos[$key]['matches']++;
        if ($won) $combos[$key]['wins']++;
    }

    $result = [];
    foreach ($combos as $c) {
        $c['losses'] = $c['matches'] - $c['wins'];
        $c['win_rate'] = round(($c['wins'] / $c['matches']) * 100, 1);
        $result[] = $c;
    }

    usort($result, fn($a, $b) => $b['matches'] <=> $a['matches']);
    return $result;
}

function actionTimeline(int $accountId): array {
    $matches = fetchOpenDota("/players/$accountId/matches?limit=500");
    if (!$matches) return [];

    $months = [];
    foreach ($matches as $m) {
        $startTime = $m['start_time'] ?? 0;
        if ($startTime <= 0) continue;

        $key = date('Y-m', $startTime);
        $label = date('M Y', $startTime);
        $won = isWin($m);
        $duration = $m['duration'] ?? 0;

        if (!isset($months[$key])) {
            $months[$key] = [
                'month' => $key,
                'label' => $label,
                'matches' => 0,
                'wins' => 0,
                'losses' => 0,
                'duration_total' => 0,
            ];
        }
        $months[$key]['matches']++;
        if ($won) $months[$key]['wins']++;
        else $months[$key]['losses']++;
        $months[$key]['duration_total'] += $duration;
    }

    ksort($months);
    $result = [];
    foreach ($months as $mo) {
        $n = $mo['matches'];
        $result[] = [
            'month' => $mo['month'],
            'label' => $mo['label'],
            'matches' => $n,
            'wins' => $mo['wins'],
            'losses' => $mo['losses'],
            'win_rate' => round(($mo['wins'] / $n) * 100, 1),
            'avg_duration' => round(($mo['duration_total'] / $n) / 60, 1),
        ];
    }

    return $result;
}

function actionTimeAnalysis(int $accountId): array {
    $matches = fetchOpenDota("/players/$accountId/matches?limit=500");
    if (!$matches) return [];

    // Time slots
    $slots = [];
    $days = [];
    $dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    foreach ($matches as $m) {
        $startTime = $m['start_time'] ?? 0;
        if ($startTime <= 0) continue;
        $won = isWin($m);

        // Time slot (WIB = UTC+7)
        $hour = (int)date('G', $startTime + 7 * 3600);
        if ($hour >= 5 && $hour < 12) $slot = 'Pagi (05-12)';
        elseif ($hour >= 12 && $hour < 17) $slot = 'Siang (12-17)';
        elseif ($hour >= 17 && $hour < 21) $slot = 'Sore (17-21)';
        else $slot = 'Malam (21-05)';

        if (!isset($slots[$slot])) {
            $slots[$slot] = ['slot' => $slot, 'matches' => 0, 'wins' => 0];
        }
        $slots[$slot]['matches']++;
        if ($won) $slots[$slot]['wins']++;

        // Day of week
        $dayIdx = (int)date('w', $startTime + 7 * 3600);
        $dayName = $dayNames[$dayIdx];
        if (!isset($days[$dayName])) {
            $days[$dayName] = ['day' => $dayName, 'order' => $dayIdx, 'matches' => 0, 'wins' => 0];
        }
        $days[$dayName]['matches']++;
        if ($won) $days[$dayName]['wins']++;
    }

    $slotResult = [];
    foreach ($slots as $s) {
        $s['losses'] = $s['matches'] - $s['wins'];
        $s['win_rate'] = round(($s['wins'] / $s['matches']) * 100, 1);
        $slotResult[] = $s;
    }

    $dayResult = [];
    foreach ($days as $d) {
        $d['losses'] = $d['matches'] - $d['wins'];
        $d['win_rate'] = round(($d['wins'] / $d['matches']) * 100, 1);
        $dayResult[] = $d;
    }
    usort($dayResult, fn($a, $b) => $a['order'] <=> $b['order']);

    return ['time_slots' => $slotResult, 'days' => $dayResult];
}

function actionHistograms(int $accountId): array {
    $field = $_GET['field'] ?? 'gold_per_min';
    $allowedFields = ['kills', 'deaths', 'assists', 'gold_per_min', 'xp_per_min', 'duration', 'last_hits', 'hero_damage', 'hero_healing', 'tower_damage', 'level'];
    if (!in_array($field, $allowedFields)) $field = 'gold_per_min';

    $data = fetchOpenDota("/players/$accountId/histograms/$field");
    if (!$data) return ['field' => $field, 'data' => []];

    $result = [];
    foreach ($data as $bin) {
        $x = $bin['x'] ?? 0;
        $games = $bin['games'] ?? 0;
        $wins = $bin['win'] ?? 0;
        if ($games < 1) continue;
        $result[] = [
            'x' => $x,
            'games' => $games,
            'wins' => $wins,
            'losses' => $games - $wins,
        ];
    }

    return ['field' => $field, 'available_fields' => $allowedFields, 'data' => $result];
}

function actionWardmap(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/wardmap");
    if (!$data) return ['obs' => [], 'sen' => []];

    // Flatten coordinate data
    $obs = [];
    if (isset($data['obs'])) {
        foreach ($data['obs'] as $y => $cols) {
            foreach ($cols as $x => $count) {
                $obs[] = ['x' => (int)$x, 'y' => (int)$y, 'count' => (int)$count];
            }
        }
    }

    $sen = [];
    if (isset($data['sen'])) {
        foreach ($data['sen'] as $y => $cols) {
            foreach ($cols as $x => $count) {
                $sen[] = ['x' => (int)$x, 'y' => (int)$y, 'count' => (int)$count];
            }
        }
    }

    return ['obs' => $obs, 'sen' => $sen];
}

function actionWordcloud(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/wordcloud");
    if (!$data) return ['my_words' => [], 'all_words' => []];

    // Sort and limit
    $myWords = [];
    if (isset($data['my_word_counts']) && is_array($data['my_word_counts'])) {
        arsort($data['my_word_counts']);
        $i = 0;
        foreach ($data['my_word_counts'] as $word => $count) {
            if ($i >= 50) break;
            $myWords[] = ['word' => $word, 'count' => (int)$count];
            $i++;
        }
    }

    $allWords = [];
    if (isset($data['all_word_counts']) && is_array($data['all_word_counts'])) {
        arsort($data['all_word_counts']);
        $i = 0;
        foreach ($data['all_word_counts'] as $word => $count) {
            if ($i >= 50) break;
            $allWords[] = ['word' => $word, 'count' => (int)$count];
            $i++;
        }
    }

    return ['my_words' => $myWords, 'all_words' => $allWords];
}

function actionPros(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/pros");
    if (!$data) return [];

    $result = [];
    foreach ($data as $p) {
        if (($p['games'] ?? 0) < 1) continue;
        $games = $p['games'];
        $wins = $p['with_win'] ?? 0;
        $withGames = $p['with_games'] ?? 0;
        $againstGames = $p['against_games'] ?? 0;
        $againstWin = $p['against_win'] ?? 0;

        $result[] = [
            'account_id' => $p['account_id'] ?? 0,
            'name' => $p['name'] ?? $p['personaname'] ?? 'Unknown',
            'personaname' => $p['personaname'] ?? '',
            'team_name' => $p['team_name'] ?? '',
            'team_tag' => $p['team_tag'] ?? '',
            'avatar' => $p['avatar'] ?? '',
            'avatarfull' => $p['avatarfull'] ?? '',
            'country_code' => $p['country_code'] ?? '',
            'games' => $games,
            'with_games' => $withGames,
            'with_win' => $wins,
            'with_win_rate' => $withGames > 0 ? round(($wins / $withGames) * 100, 1) : 0,
            'against_games' => $againstGames,
            'against_win' => $againstWin,
            'against_win_rate' => $againstGames > 0 ? round(($againstWin / $againstGames) * 100, 1) : 0,
            'last_played' => $p['last_played'] ?? 0,
        ];
    }

    usort($result, fn($a, $b) => $b['games'] <=> $a['games']);
    return $result;
}

function getRegions(): array {
    static $map = null;
    if ($map !== null) return $map;
    $data = fetchOpenDota('/constants/region', 86400);
    $map = $data ?: [];
    return $map;
}

function regionName($id): string {
    $map = getRegions();
    return $map[$id] ?? "Region #$id";
}

function actionCountsDetail(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/counts");
    if (!$data) return [];

    $result = [];

    // Game modes
    $gameModes = [];
    if (isset($data['game_mode'])) {
        foreach ($data['game_mode'] as $key => $val) {
            $gameModes[] = [
                'id' => (int)$key,
                'name' => gameModeName((int)$key),
                'games' => $val['games'] ?? 0,
                'wins' => $val['win'] ?? 0,
            ];
        }
        usort($gameModes, fn($a, $b) => $b['games'] <=> $a['games']);
    }
    $result['game_modes'] = $gameModes;

    // Lobby types
    $lobbyTypes = [];
    if (isset($data['lobby_type'])) {
        foreach ($data['lobby_type'] as $key => $val) {
            $lobbyTypes[] = [
                'id' => (int)$key,
                'name' => lobbyName((int)$key),
                'games' => $val['games'] ?? 0,
                'wins' => $val['win'] ?? 0,
            ];
        }
        usort($lobbyTypes, fn($a, $b) => $b['games'] <=> $a['games']);
    }
    $result['lobby_types'] = $lobbyTypes;

    // Lane roles
    $laneRoles = [];
    if (isset($data['lane_role'])) {
        foreach ($data['lane_role'] as $key => $val) {
            $laneRoles[] = [
                'id' => (int)$key,
                'name' => laneRoleName((int)$key),
                'games' => $val['games'] ?? 0,
                'wins' => $val['win'] ?? 0,
            ];
        }
        usort($laneRoles, fn($a, $b) => $b['games'] <=> $a['games']);
    }
    $result['lane_roles'] = $laneRoles;

    // Regions
    $regions = [];
    if (isset($data['region'])) {
        foreach ($data['region'] as $key => $val) {
            $regions[] = [
                'id' => (int)$key,
                'name' => regionName($key),
                'games' => $val['games'] ?? 0,
                'wins' => $val['win'] ?? 0,
            ];
        }
        usort($regions, fn($a, $b) => $b['games'] <=> $a['games']);
    }
    $result['regions'] = $regions;

    // Patch
    $patches = [];
    if (isset($data['patch'])) {
        foreach ($data['patch'] as $key => $val) {
            $patches[] = [
                'id' => (int)$key,
                'name' => "Patch $key",
                'games' => $val['games'] ?? 0,
                'wins' => $val['win'] ?? 0,
            ];
        }
        usort($patches, fn($a, $b) => $b['id'] <=> $a['id']);
    }
    $result['patches'] = $patches;

    // Leaver status
    $leaverStatus = [];
    if (isset($data['leaver_status'])) {
        $leaverNames = [0 => 'Stayed', 1 => 'Left Safely', 2 => 'Disconnected', 3 => 'Abandoned', 4 => 'AFK', 5 => 'Never Connected'];
        foreach ($data['leaver_status'] as $key => $val) {
            $leaverStatus[] = [
                'id' => (int)$key,
                'name' => $leaverNames[(int)$key] ?? "Status #$key",
                'games' => $val['games'] ?? 0,
                'wins' => $val['win'] ?? 0,
            ];
        }
        usort($leaverStatus, fn($a, $b) => $b['games'] <=> $a['games']);
    }
    $result['leaver_status'] = $leaverStatus;

    return $result;
}

function actionAgainstHeroes(int $accountId): array {
    $data = fetchOpenDota("/players/$accountId/heroes");
    if (!$data) return [];

    $result = [];
    foreach ($data as $h) {
        $againstGames = $h['against_games'] ?? 0;
        if ($againstGames < 1) continue;
        $heroId = (int)$h['hero_id'];
        $againstWin = $h['against_win'] ?? 0;

        $result[] = [
            'hero_id' => $heroId,
            'hero' => heroName($heroId),
            'icon' => heroIcon($heroId),
            'against_games' => $againstGames,
            'against_win' => $againstWin,
            'against_loss' => $againstGames - $againstWin,
            'against_win_rate' => round(($againstWin / $againstGames) * 100, 1),
        ];
    }

    usort($result, fn($a, $b) => $b['against_games'] <=> $a['against_games']);
    return $result;
}

function actionConstants(): array {
    return [
        'heroes' => getHeroMap(),
        'default_account_id' => ACCOUNT_ID,
    ];
}

// ─── Router ─────────────────────────────────────────────────────────────────────

$action = $_GET['action'] ?? 'constants';
$accountId = (int)($_GET['account_id'] ?? 0);

// Actions that don't require account_id
if ($action === 'search') {
    echo json_encode(actionSearch());
    exit;
}

if ($action === 'constants') {
    echo json_encode(actionConstants());
    exit;
}

// All other actions require account_id
if ($accountId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing or invalid account_id parameter']);
    exit;
}

switch ($action) {
    case 'profile':
        echo json_encode(actionProfile($accountId));
        break;
    case 'overview':
        echo json_encode(actionOverview($accountId));
        break;
    case 'heroes':
        echo json_encode(actionHeroes($accountId));
        break;
    case 'matches':
        echo json_encode(actionMatches($accountId));
        break;
    case 'recent_matches':
        echo json_encode(actionRecentMatches($accountId));
        break;
    case 'peers':
        echo json_encode(actionPeers($accountId));
        break;
    case 'ratings':
        echo json_encode(actionRatings($accountId));
        break;
    case 'rankings':
        echo json_encode(actionRankings($accountId));
        break;
    case 'team_lane':
        echo json_encode(actionTeamLane($accountId));
        break;
    case 'timeline':
        echo json_encode(actionTimeline($accountId));
        break;
    case 'time_analysis':
        echo json_encode(actionTimeAnalysis($accountId));
        break;
    case 'histograms':
        echo json_encode(actionHistograms($accountId));
        break;
    case 'wardmap':
        echo json_encode(actionWardmap($accountId));
        break;
    case 'wordcloud':
        echo json_encode(actionWordcloud($accountId));
        break;
    case 'pros':
        echo json_encode(actionPros($accountId));
        break;
    case 'counts_detail':
        echo json_encode(actionCountsDetail($accountId));
        break;
    case 'against_heroes':
        echo json_encode(actionAgainstHeroes($accountId));
        break;
    default:
        echo json_encode([
            'error' => 'Unknown action',
            'available' => ['search', 'constants', 'profile', 'overview', 'heroes', 'matches', 'recent_matches', 'peers', 'ratings', 'rankings', 'team_lane', 'timeline', 'time_analysis', 'histograms', 'wardmap', 'wordcloud', 'pros', 'counts_detail', 'against_heroes']
        ]);
}