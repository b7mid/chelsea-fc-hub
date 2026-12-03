<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';

function httpGetJson(string $url, int $timeout = 5): ?array {
    $ctx = buildOutboundStreamContext('application/json', $timeout);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function httpGetXml(string $url, int $timeout = 5): ?SimpleXMLElement {
    $ctx = buildOutboundStreamContext('application/rss+xml, application/xml, text/xml', $timeout);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false || $raw === '') {
        return null;
    }
    libxml_use_internal_errors(true);
    $xml = @simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NOCDATA);
    libxml_clear_errors();
    return ($xml instanceof SimpleXMLElement) ? $xml : null;
}

function fetchLiveStandings(): array {
    $json = httpGetJson('https://site.api.espn.com/apis/v2/sports/soccer/eng.1/standings');
    $table = [];
    $chelseaRow = null;

    foreach (($json['children'][0]['standings']['entries'] ?? []) as $entry) {
        $team = $entry['team'] ?? [];
        $statsMap = [];
        foreach (($entry['stats'] ?? []) as $st) {
            $statsMap[$st['name'] ?? ''] = $st['displayValue'] ?? ($st['value'] ?? '');
        }
        $row = [
            'rank'       => (int)($statsMap['rank'] ?? (count($table) + 1)),
            'team'       => (string)($team['displayName'] ?? $team['name'] ?? 'Unknown'),
            'played'     => (int)($statsMap['gamesPlayed'] ?? 0),
            'won'        => (int)($statsMap['wins'] ?? 0),
            'drawn'      => (int)($statsMap['ties'] ?? 0),
            'lost'       => (int)($statsMap['losses'] ?? 0),
            'gf'         => (int)($statsMap['pointsFor'] ?? 0),
            'ga'         => (int)($statsMap['pointsAgainst'] ?? 0),
            'gd'         => (string)($statsMap['pointDifferential'] ?? '0'),
            'points'     => (int)($statsMap['points'] ?? 0),
            'is_chelsea' => ((string)($team['id'] ?? '') === '363' || stripos((string)($team['displayName'] ?? ''), 'Chelsea') !== false)
        ];
        if ($row['is_chelsea']) {
            $chelseaRow = $row;
        }
        $table[] = $row;
    }

    usort($table, static fn(array $a, array $b): int => $a['rank'] <=> $b['rank']);
    return ['chelsea' => $chelseaRow, 'table' => $table];
}

function computeFixtureScale(array $fixture, array $table): array {
    $home = (string)($fixture['home'] ?? '');
    $away = (string)($fixture['away'] ?? '');
    $chelseaIsHome = stripos($home, 'Chelsea') !== false;
    $oppName = $chelseaIsHome ? $away : $home;

    $oppRow = null;
    foreach ($table as $row) {
        $t = (string)($row['team'] ?? '');
        if ($t !== '' && (stripos($t, $oppName) !== false || stripos($oppName, $t) !== false)) {
            $oppRow = $row;
            break;
        }
    }

    $oppRank = $oppRow ? max(1, (int)$oppRow['rank']) : 10;
    $oppPts  = $oppRow ? (int)$oppRow['points'] : 15;
    $oppGd   = $oppRow ? (float)$oppRow['gd'] : 0.0;

    $rankFactor = ((21 - min(20, $oppRank)) / 20.0) * 4.5;
    $ptsFactor  = min(2.5, max(0.0, ($oppPts / 30.0) * 2.5));
    $gdFactor   = min(1.5, max(-0.5, ($oppGd / 12.0) * 1.5));
    $venueAdd   = $chelseaIsHome ? 0.0 : 0.65;

    $score = round(min(10.0, max(5.5, 4.2 + $rankFactor + $ptsFactor + $gdFactor + $venueAdd)), 1);

    if ($score >= 9.0) {
        $tier = 'EXTREME';
        $color = '#ef4444';
    } elseif ($score >= 8.0) {
        $tier = 'VERY HARD';
        $color = '#f97316';
    } elseif ($score >= 7.0) {
        $tier = 'HARD+';
        $color = '#eab308';
    } else {
        $tier = 'HARD';
        $color = '#38bdf8';
    }

    return [
        'opponent'    => $oppName,
        'venue_type'  => $chelseaIsHome ? 'Home' : 'Away',
        'opp_rank'    => $oppRow ? '#' . $oppRank : 'N/A',
        'opp_points'  => $oppRow ? $oppPts . ' PTS' : 'N/A',
        'opp_gd'      => $oppRow ? (string)$oppRow['gd'] : 'N/A',
        'scale_score' => $score,
        'scale_pct'   => (int)round($score * 10),
        'tier'        => $tier,
        'color'       => $color,
        'rationale'   => $oppRow
            ? sprintf('%s (%s, %d PTS, GD %s) · %s match', $oppName, '#' . $oppRank, $oppPts, (string)$oppRow['gd'], $chelseaIsHome ? 'Home' : 'Away')
            : sprintf('%s · %s match', $oppName, $chelseaIsHome ? 'Home' : 'Away')
    ];
}

function fetchLiveScheduleAndResults(array $table = []): array {
    $json = httpGetJson('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/teams/363/schedule');
    $results = [];
    $fixtures = [];

    foreach (($json['events'] ?? []) as $ev) {
        $comp = $ev['competitions'][0] ?? [];
        $competitors = $comp['competitors'] ?? [];
        if (count($competitors) < 2) {
            continue;
        }

        $home = $competitors[0];
        $away = $competitors[1];
        foreach ($competitors as $c) {
            if (($c['homeAway'] ?? '') === 'home') $home = $c;
            if (($c['homeAway'] ?? '') === 'away') $away = $c;
        }

        $homeName = (string)($home['team']['displayName'] ?? 'Home');
        $awayName = (string)($away['team']['displayName'] ?? 'Away');
        $homeScore = $home['score']['displayValue'] ?? ($home['score']['value'] ?? null);
        $awayScore = $away['score']['displayValue'] ?? ($away['score']['value'] ?? null);
        $completed = (bool)($comp['status']['type']['completed'] ?? false);
        $stateStr  = (string)($comp['status']['type']['state'] ?? 'pre');
        $dateIso   = (string)($ev['date'] ?? '');
        $ts        = $dateIso !== '' ? strtotime($dateIso) : false;
        $venue     = (string)($comp['venue']['fullName'] ?? 'TBD');
        $league    = (string)($ev['season']['displayName'] ?? 'Premier League');

        if ($completed || $stateStr === 'post') {
            $chelseaIsHome = ((string)($home['team']['id'] ?? '') === '363' || stripos($homeName, 'Chelsea') !== false);
            $cScore = (int)($chelseaIsHome ? $homeScore : $awayScore);
            $oScore = (int)($chelseaIsHome ? $awayScore : $homeScore);
            $outcome = $cScore > $oScore ? 'W' : ($cScore < $oScore ? 'L' : 'D');

            $results[] = [
                'ts'      => $ts ?: 0,
                'date'    => $ts ? gmdate('Y-m-d', $ts) : $dateIso,
                'comp'    => $league,
                'home'    => $homeName,
                'away'    => $awayName,
                'score'   => "{$homeScore} - {$awayScore}",
                'outcome' => $outcome,
                'venue'   => $venue
            ];
        } else {
            $baseFix = [
                'ts'    => $ts ?: PHP_INT_MAX,
                'date'  => $ts ? gmdate('Y-m-d H:i', $ts) . ' UTC' : $dateIso,
                'comp'  => $league,
                'home'  => $homeName,
                'away'  => $awayName,
                'venue' => $venue
            ];
            $baseFix['scale'] = computeFixtureScale($baseFix, $table);
            $fixtures[] = $baseFix;
        }
    }

    usort($results, static fn(array $a, array $b): int => $b['ts'] <=> $a['ts']);
    usort($fixtures, static fn(array $a, array $b): int => $a['ts'] <=> $b['ts']);

    $scaleMeter = $fixtures;
    usort($scaleMeter, static fn(array $a, array $b): int => ($a['scale']['scale_score'] <=> $b['scale']['scale_score']) ?: ($a['ts'] <=> $b['ts']));

    return [
        'results'     => array_slice($results, 0, 12),
        'fixtures'    => array_slice($fixtures, 0, 10),
        'scale_meter' => array_slice($scaleMeter, 0, 8)
    ];
}

function fetchLiveSquadStats(): array {
    $json = httpGetJson('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/teams/363/roster');
    $players = [];
    foreach (($json['athletes'] ?? []) as $ath) {
        $stats = [];
        foreach (($ath['statistics']['splits']['categories'] ?? []) as $cat) {
            foreach (($cat['stats'] ?? []) as $st) {
                $stats[$st['name'] ?? ''] = $st['value'] ?? 0;
            }
        }
        $players[] = [
            'number'  => (string)($ath['jersey'] ?? '-'),
            'name'    => (string)($ath['displayName'] ?? 'Player'),
            'pos'     => (string)($ath['position']['abbreviation'] ?? '-'),
            'age'     => (int)($ath['age'] ?? 0),
            'apps'    => (int)($stats['appearances'] ?? 0),
            'goals'   => (int)($stats['totalGoals'] ?? 0),
            'assists' => (int)($stats['goalAssists'] ?? 0)
        ];
    }
    usort($players, static fn(array $a, array $b): int => ($b['goals'] <=> $a['goals']) ?: ($b['assists'] <=> $a['assists']) ?: ($b['apps'] <=> $a['apps']));
    return array_slice($players, 0, 18);
}

function fetchLiveNews(): array {
    $feeds = [
        'BBC Sport'      => 'https://feeds.bbci.co.uk/sport/football/teams/chelsea/rss.xml',
        'Sky Sports'     => 'https://www.skysports.com/rss/12040',
        'Google News FC' => 'https://news.google.com/rss/search?q=Chelsea+FC+when:3d&hl=en-GB&gl=GB&ceid=GB:en'
    ];
    $items = [];
    $seen = [];

    foreach ($feeds as $sourceName => $url) {
        $xml = httpGetXml($url, 4);
        if (!$xml || !isset($xml->channel->item)) {
            continue;
        }
        foreach ($xml->channel->item as $item) {
            $title = html_entity_decode(trim((string)$item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $link  = trim((string)$item->link);
            $pub   = trim((string)$item->pubDate);
            $desc  = trim(strip_tags(html_entity_decode((string)$item->description, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            if ($title === '' || isset($seen[mb_strtolower($title)])) {
                continue;
            }
            if ($sourceName === 'Sky Sports' && stripos($title . ' ' . $desc, 'Chelsea') === false) {
                continue;
            }
            $seen[mb_strtolower($title)] = true;
            $ts = $pub !== '' ? strtotime($pub) : time();

            $items[] = [
                'ts'        => $ts ?: time(),
                'title'     => $title,
                'summary'   => mb_strlen($desc) > 170 ? mb_substr($desc, 0, 167) . '...' : $desc,
                'url'       => $link !== '' ? $link : 'https://www.chelseafc.com/en/news',
                'published' => $ts ? gmdate('Y-m-d H:i', $ts) . ' UTC' : 'Live',
                'source'    => (string)($item->source ?? $sourceName)
            ];
        }
    }

    usort($items, static fn(array $a, array $b): int => $b['ts'] <=> $a['ts']);
    return array_slice($items, 0, 10);
}

function getChelseaState(bool $forceSync = false): array {
    $dataFile = __DIR__ . '/../data/chelsea_state.json';
    $ttl = 180;

    $previous = [];
    if (file_exists($dataFile)) {
        $decoded = json_decode((string)file_get_contents($dataFile), true);
        if (is_array($decoded)) {
            $previous = $decoded;
            if (!$forceSync && isset($decoded['last_sync_epoch']) && (time() - (int)$decoded['last_sync_epoch']) < $ttl) {
                return $decoded;
            }
        }
    }

    $standings = fetchLiveStandings();
    $sched     = fetchLiveScheduleAndResults($standings['table'] ?? []);
    $squad     = fetchLiveSquadStats();
    $news      = fetchLiveNews();

    $finalStandings = count($standings['table']) > 0 ? $standings : ($previous['standings'] ?? ['chelsea' => null, 'table' => []]);
    $finalResults   = count($sched['results']) > 0 ? $sched['results'] : ($previous['results'] ?? []);
    $finalFixtures  = count($sched['fixtures']) > 0 ? $sched['fixtures'] : ($previous['fixtures'] ?? []);
    $finalScale     = count($sched['scale_meter']) > 0 ? $sched['scale_meter'] : ($previous['scale_meter'] ?? []);
    $finalSquad     = count($squad) > 0 ? $squad : ($previous['squad'] ?? []);
    $finalNews      = count($news) > 0 ? $news : ($previous['news'] ?? []);

    $state = [
        'club' => [
            'name'    => 'Chelsea Football Club',
            'founded' => 1905,
            'stadium' => 'Stamford Bridge · Fulham Road, London',
            'motto'   => 'Nisi Dominus Frustra · Pride of London',
            'license' => 'MIT License'
        ],
        'standings'   => $finalStandings,
        'results'     => $finalResults,
        'fixtures'    => $finalFixtures,
        'scale_meter' => $finalScale,
        'squad'       => $finalSquad,
        'news'        => $finalNews,
        'media' => [
            'matchday' => 'https://upload.wikimedia.org/wikipedia/commons/8/8f/London_Stamford_Bridge.jpg',
            'scale'    => 'https://upload.wikimedia.org/wikipedia/commons/thumb/3/3e/Stamford_Bridge_interior%2C_London.jpg/1280px-Stamford_Bridge_interior%2C_London.jpg',
            'table'    => 'https://upload.wikimedia.org/wikipedia/commons/thumb/6/60/Stamford_Bridge_West_Stand.jpg/1280px-Stamford_Bridge_West_Stand.jpg',
            'squad'    => 'https://upload.wikimedia.org/wikipedia/commons/thumb/9/9e/Football_pitch_stadium.jpg/1280px-Football_pitch_stadium.jpg',
            'news'     => 'https://upload.wikimedia.org/wikipedia/commons/thumb/4/49/Fulham_Broadway_station_London.jpg/1280px-Fulham_Broadway_station_London.jpg',
            'history'  => 'https://upload.wikimedia.org/wikipedia/commons/thumb/8/8f/London_Stamford_Bridge.jpg/1280px-London_Stamford_Bridge.jpg',
            'account'  => 'https://upload.wikimedia.org/wikipedia/commons/thumb/3/3e/Stamford_Bridge_interior%2C_London.jpg/1280px-Stamford_Bridge_interior%2C_London.jpg'
        ],
        'trophies'  => [
            ['title' => 'UEFA Champions League', 'count' => 2, 'years' => '2012, 2021'],
            ['title' => 'First Division / Premier League', 'count' => 6, 'years' => '1955, 2005, 2006, 2010, 2015, 2017'],
            ['title' => 'FA Cup', 'count' => 8, 'years' => '1970, 1997, 2000, 2007, 2009, 2010, 2012, 2018'],
            ['title' => 'EFL League Cup', 'count' => 5, 'years' => '1965, 1998, 2005, 2007, 2015'],
            ['title' => 'UEFA Europa League', 'count' => 2, 'years' => '2013, 2019'],
            ['title' => 'UEFA Conference League', 'count' => 1, 'years' => '2025'],
            ['title' => 'FIFA Club World Cup', 'count' => 2, 'years' => '2021, 2025'],
            ['title' => 'Cup Winners Cup & Super Cup', 'count' => 4, 'years' => '1971, 1998 · 1998, 2021']
        ],
        'history' => [
            ['year' => '1905', 'era' => 'Foundation at The Rising Sun', 'desc' => 'Gus Mears acquires Stamford Bridge athletics stadium and founds Chelsea Football Club on March 10, 1905.'],
            ['year' => '1955', 'era' => 'Ted Drake & First League Title', 'desc' => 'Ted Drake modernizes the club and captures Chelsea’s first-ever top-flight English League championship.'],
            ['year' => '1970–71', 'era' => 'Osgood, Bonetti & European Glory', 'desc' => 'Chelsea wins the 1970 FA Cup replay at Old Trafford and defeats Real Madrid in Athens for the 1971 European Cup Winners’ Cup.'],
            ['year' => '1997–2000', 'era' => 'The Continental Renaissance', 'desc' => 'Gullit, Vialli, and Zola lead Chelsea to two FA Cups, a League Cup, and the 1998 Cup Winners’ Cup & Super Cup.'],
            ['year' => '2004–2010', 'era' => 'The Stamford Bridge Fortress', 'desc' => 'Back-to-back Premier League crowns (conceding just 15 goals in 2004–05) and the historic 103-goal Double in 2009–10.'],
            ['year' => '2012 & 2021', 'era' => 'Kings of Europe: Munich & Porto', 'desc' => 'Drogba’s Munich miracle in 2012 and Havertz’s winner in Porto in 2021 secure two UEFA Champions League titles.'],
            ['year' => '2025–Present', 'era' => 'Full European Set & Modern Era', 'desc' => 'Chelsea becomes the first club to win every major UEFA club trophy alongside the expanded FIFA Club World Cup.']
        ],
        'legends' => [
            ['name' => 'Frank Lampard', 'role' => 'All-Time Top Scorer', 'stat' => '211 Goals · 648 Appearances'],
            ['name' => 'Didier Drogba', 'role' => 'King of Finals', 'stat' => '164 Goals · 10 Final Goals'],
            ['name' => 'John Terry', 'role' => 'Captain, Leader, Legend', 'stat' => '717 Appearances · 17 Major Trophies'],
            ['name' => 'Gianfranco Zola', 'role' => 'The Magic Box', 'stat' => '80 Goals · Voted Greatest Ever'],
            ['name' => 'Eden Hazard', 'role' => 'Stamford Bridge Virtuoso', 'stat' => '110 Goals · 352 Appearances'],
            ['name' => 'Peter Osgood', 'role' => 'The King of Stamford Bridge', 'stat' => '150 Goals · 1970 FA Cup Icon']
        ],
        'telemetry' => [
            'last_sync_utc'   => gmdate('Y-m-d H:i:s') . ' UTC',
            'last_sync_epoch' => time(),
            'results_count'   => count($finalResults),
            'fixtures_count'  => count($finalFixtures),
            'scale_count'     => count($finalScale),
            'news_count'      => count($finalNews),
            'table_count'     => count($finalStandings['table'] ?? []),
            'squad_count'     => count($finalSquad)
        ],
        'last_sync_epoch' => time()
    ];

    @file_put_contents($dataFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $state;
}
