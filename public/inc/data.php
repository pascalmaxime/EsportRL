<?php
/**
 * EsportRL — accès aux données (Liquipedia Rocket League) + cache fichier.
 *
 * Règles Liquipedia respectées :
 *  - User-Agent qui identifie le projet, gzip ;
 *  - au plus 1 requête toutes les 2 s (verrou partagé entre les requêtes PHP) ;
 *  - uniquement l'API MediaWiki (action=query), jamais les pages HTML du site ;
 *  - cache serveur obligatoire : chaque réponse est gardée dans cache/.
 * Si Liquipedia ne répond pas, on sert le dernier cache (voir rl_stale_since()).
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const RL_LP_API      = 'https://liquipedia.net/rocketleague/api.php';
const RL_LP_WIKI     = 'https://liquipedia.net/rocketleague/';
const RL_UA          = 'PortailMaxime-EsportRL/0.1 (https://github.com/pascalmaxime; module perso avec cache serveur)';
const RL_CACHE_DIR   = __DIR__ . '/../cache';
const RL_SERIES_PAGE = 'Rocket League Championship Series';
const RL_TZ          = 'Europe/Paris';
const RL_GAP_SEC     = 2.1;   // écart minimal entre deux appels à Liquipedia

const RL_TTL_EVENTS   = 6 * 3600;   // liste des événements
const RL_TTL_LIVE     = 15 * 60;    // événement en cours
const RL_TTL_UPCOMING = 3600;       // événement à venir
const RL_TTL_PAST     = 24 * 3600;  // événement terminé

/* ------------------------------------------------------------------ */
/*  Cache fichier                                                      */
/* ------------------------------------------------------------------ */

function rl_cache_path(string $key): string
{
    $slug = preg_replace('/[^a-z0-9]+/i', '_', substr($key, 0, 40));
    return RL_CACHE_DIR . '/' . trim((string) $slug, '_') . '-' . substr(sha1($key), 0, 12) . '.json';
}

function rl_cache_read(string $key): ?array
{
    $f = rl_cache_path($key);
    if (!is_file($f)) {
        return null;
    }
    $j = json_decode((string) file_get_contents($f), true);
    return (is_array($j) && isset($j['t'], $j['data'])) ? $j : null;
}

function rl_cache_write(string $key, $data): void
{
    if (!is_dir(RL_CACHE_DIR)) {
        @mkdir(RL_CACHE_DIR, 0775, true);
    }
    $f   = rl_cache_path($key);
    $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode(['t' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE)) !== false) {
        @rename($tmp, $f);
    } else {
        error_log('[EsportRL] cache non inscriptible : ' . RL_CACHE_DIR);
    }
}

/** Date (timestamp) des plus vieilles données servies depuis un cache périmé, ou null. */
function rl_stale_since(): ?int
{
    return $GLOBALS['rl_stale_since'] ?? null;
}

/**
 * Renvoie la donnée en cache si elle a moins de $ttl secondes, sinon appelle $fetch.
 * Si $fetch échoue, renvoie l'ancien cache (marqué « périmé ») ; sans cache, relance l'erreur.
 */
function rl_cached(string $key, int $ttl, callable $fetch)
{
    $c = rl_cache_read($key);
    if ($c !== null && time() - (int) $c['t'] < $ttl) {
        return $c['data'];
    }
    try {
        $data = $fetch();
        rl_cache_write($key, $data);
        return $data;
    } catch (Throwable $e) {
        error_log('[EsportRL] ' . $e->getMessage());
        if ($c !== null) {
            $prev = $GLOBALS['rl_stale_since'] ?? PHP_INT_MAX;
            $GLOBALS['rl_stale_since'] = min($prev, (int) $c['t']);
            return $c['data'];
        }
        throw new RuntimeException('Liquipedia injoignable et aucune donnée en cache.', 0, $e);
    }
}

/* ------------------------------------------------------------------ */
/*  Appel API Liquipedia                                               */
/* ------------------------------------------------------------------ */

/** Réserve un créneau d'appel : 1 requête / RL_GAP_SEC pour tout le serveur. */
function rl_throttle(): void
{
    if (!is_dir(RL_CACHE_DIR)) {
        @mkdir(RL_CACHE_DIR, 0775, true);
    }
    $fh = @fopen(RL_CACHE_DIR . '/.lp-throttle', 'c+');
    if ($fh === false) {
        usleep((int) (RL_GAP_SEC * 1e6));   // pas de verrou possible : on attend par prudence
        return;
    }
    flock($fh, LOCK_EX);
    $last = (float) stream_get_contents($fh);
    $now  = microtime(true);
    $slot = max($now, $last + RL_GAP_SEC);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) $slot);
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    if ($slot > $now) {
        usleep((int) (($slot - $now) * 1e6));
    }
}

/** Appel de l'API MediaWiki (seule l'action « query » est autorisée). */
function rl_api(array $params): array
{
    if (($params['action'] ?? '') !== 'query') {
        throw new InvalidArgumentException('Action API non autorisée');
    }
    $params += ['format' => 'json', 'formatversion' => '2'];
    rl_throttle();

    $ch = curl_init(RL_LP_API . '?' . http_build_query($params));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_USERAGENT      => RL_UA,
        CURLOPT_ENCODING       => 'gzip',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    // pas de curl_close() : inutile depuis PHP 8 et déprécié en 8.5

    if ($body === false || $code !== 200) {
        throw new RuntimeException("Liquipedia : HTTP $code $err");
    }
    $j = json_decode((string) $body, true);
    if (!is_array($j)) {
        throw new RuntimeException('Liquipedia : réponse non JSON');
    }
    if (isset($j['error'])) {
        throw new RuntimeException('Liquipedia : ' . ($j['error']['info'] ?? 'erreur API'));
    }
    return $j;
}

/** Contenu wikitext d'une page (null si elle n'existe pas). */
function rl_fetch_wikitext(string $title): ?string
{
    $j = rl_api([
        'action' => 'query', 'prop' => 'revisions', 'rvprop' => 'content',
        'rvslots' => 'main', 'titles' => $title, 'redirects' => '1',
    ]);
    $page = $j['query']['pages'][0] ?? null;
    if (!is_array($page) || !empty($page['missing'])) {
        return null;
    }
    return $page['revisions'][0]['slots']['main']['content'] ?? null;
}

/* ------------------------------------------------------------------ */
/*  Lecture du wikitext                                                */
/* ------------------------------------------------------------------ */

/** Modèle {{...}} complet commençant à $start (accolades équilibrées), ou null. */
function rl_wt_template_at(string $s, int $start): ?string
{
    $len   = strlen($s);
    $depth = 0;
    $i     = $start;
    while ($i < $len - 1) {
        $two = $s[$i] . $s[$i + 1];
        if ($two === '{{') {
            $depth++;
            $i += 2;
            continue;
        }
        if ($two === '}}') {
            $depth--;
            $i += 2;
            if ($depth === 0) {
                return substr($s, $start, $i - $start);
            }
            continue;
        }
        $i++;
    }
    return null;
}

/** Toutes les occurrences du modèle {{$name ...}} : liste de [offset, texte brut]. */
function rl_wt_find(string $s, string $name): array
{
    $out = [];
    if (!preg_match_all('/\{\{\s*' . preg_quote($name, '/') . '\s*(?=[|}\r\n])/', $s, $m, PREG_OFFSET_CAPTURE)) {
        return $out;
    }
    foreach ($m[0] as [, $off]) {
        $raw = rl_wt_template_at($s, $off);
        if ($raw !== null) {
            $out[] = [$off, $raw];
        }
    }
    return $out;
}

/** Paramètres d'un modèle : ['_name' => ..., '_pos' => [positionnels], clé => valeur]. */
function rl_wt_params(string $tpl): array
{
    $inner = substr($tpl, 2, -2);
    $parts = [];
    $buf   = '';
    $d = $l = 0;
    $len = strlen($inner);
    for ($i = 0; $i < $len; $i++) {
        $two = substr($inner, $i, 2);
        if ($two === '{{' || $two === '[[') {
            $two === '{{' ? $d++ : $l++;
            $buf .= $two;
            $i++;
            continue;
        }
        if ($two === '}}' || $two === ']]') {
            $two === '}}' ? $d-- : $l--;
            $buf .= $two;
            $i++;
            continue;
        }
        if ($inner[$i] === '|' && $d === 0 && $l === 0) {
            $parts[] = $buf;
            $buf = '';
            continue;
        }
        $buf .= $inner[$i];
    }
    $parts[] = $buf;

    $out = ['_name' => trim((string) array_shift($parts)), '_pos' => []];
    foreach ($parts as $p) {
        $eq = strpos($p, '=');
        $br = strpos($p, '{{');
        if ($eq !== false && ($br === false || $eq < $br)) {
            $out[trim(substr($p, 0, $eq))] = trim(substr($p, $eq + 1));
        } else {
            $out['_pos'][] = trim($p);
        }
    }
    return $out;
}

/** Wikitext → texte brut (liens, gras, petits modèles d'affichage). */
function rl_wt_plain(string $v): string
{
    $v = preg_replace('/<!--.*?-->/s', '', $v) ?? $v;
    $v = preg_replace('/<ref[^>]*\/>|<ref[^>]*>.*?<\/ref>/s', '', $v) ?? $v;
    $v = str_replace('{{!}}', '|', $v);
    for ($k = 0; $k < 5; $k++) {
        $n = preg_replace_callback('/\{\{([^{}]*)\}\}/', static function (array $m): string {
            $p    = explode('|', $m[1]);
            $name = strtolower(trim($p[0]));
            if (strncmp($name, 'abbr/', 5) === 0) {
                return substr(trim($p[0]), 5);
            }
            if (in_array($name, ['hiddensort', 'nowrap', 'abbr', 'sic'], true)) {
                return $p[1] ?? '';
            }
            return '';
        }, $v) ?? $v;
        if ($n === $v) {
            break;
        }
        $v = $n;
    }
    $v = preg_replace('/\[\[(?:[^|\]]*\|)?([^\]]*)\]\]/', '$1', $v) ?? $v;
    $v = preg_replace('/\[https?:\/\/\S+\s+([^\]]*)\]/', '$1', $v) ?? $v;
    $v = str_replace(["'''", "''"], '', $v);
    $v = html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/u', ' ', $v));
}

/* ------------------------------------------------------------------ */
/*  Dates                                                              */
/* ------------------------------------------------------------------ */

const RL_TZ_ABBR = [
    'UTC' => '+00:00', 'GMT' => '+00:00', 'WET' => '+00:00', 'BST' => '+01:00', 'WEST' => '+01:00',
    'CET' => '+01:00', 'CEST' => '+02:00', 'EET' => '+02:00', 'EEST' => '+03:00', 'MSK' => '+03:00',
    'SAST' => '+02:00', 'AST' => '+03:00', 'GST' => '+04:00', 'PKT' => '+05:00', 'IST' => '+05:30',
    'SGT' => '+08:00', 'CST' => '-06:00', 'CDT' => '-05:00', 'EST' => '-05:00', 'EDT' => '-04:00',
    'MST' => '-07:00', 'MDT' => '-06:00', 'PST' => '-08:00', 'PDT' => '-07:00', 'BRT' => '-03:00',
    'ART' => '-03:00', 'KST' => '+09:00', 'JST' => '+09:00', 'AWST' => '+08:00', 'AEST' => '+10:00',
    'AEDT' => '+11:00', 'NZST' => '+12:00', 'NZDT' => '+13:00',
];

const RL_EN_MONTHS = [
    'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
    'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
];

/**
 * « December 9, 2026 - 15:00 {{Abbr/GMT}} » → ['ts' => int|null, 'hasTime' => bool].
 * Sans heure, ts = midi UTC du jour (sert uniquement au tri et au regroupement par jour).
 */
function rl_parse_date(string $v): array
{
    $t = rl_wt_plain($v);
    if (preg_match('/([A-Za-z]+)\s+(\d{1,2}),\s*(\d{4})(?:\s*-\s*(\d{1,2}):(\d{2}))?\s*([A-Z]{2,5})?/', $t, $m)) {
        $mo = RL_EN_MONTHS[strtolower($m[1])] ?? null;
        if ($mo !== null) {
            $hasTime = isset($m[4]) && $m[4] !== '';
            $off     = RL_TZ_ABBR[$m[6] ?? ''] ?? '+00:00';
            $str     = sprintf('%04d-%02d-%02d %s %s', $m[3], $mo, $m[2], $hasTime ? sprintf('%02d:%s', $m[4], $m[5]) : '12:00', $hasTime ? $off : '+00:00');
            $dt      = DateTimeImmutable::createFromFormat('Y-m-d H:i P', $str);
            return ['ts' => $dt ? $dt->getTimestamp() : null, 'hasTime' => $hasTime && $dt !== false];
        }
    }
    if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $t, $m)) {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i P', "$m[1]-$m[2]-$m[3] 12:00 +00:00");
        return ['ts' => $dt ? $dt->getTimestamp() : null, 'hasTime' => false];
    }
    return ['ts' => null, 'hasTime' => false];
}

function rl_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(RL_TZ)))->format('Y-m-d');
}

/* ------------------------------------------------------------------ */
/*  Événements (sélecteur)                                             */
/* ------------------------------------------------------------------ */

/** Titre de page Liquipedia → est-ce un événement principal (pas un open, pas une région) ? */
function rl_is_event_title(string $t): bool
{
    $p = explode('/', $t);
    if ($p[0] !== RL_SERIES_PAGE) {
        return false;
    }
    if (count($p) === 3 && preg_match('/^\d{4}/', $p[1])) {
        return true;                                   // RLCS/2026/Paris Major
    }
    return count($p) === 4 && $p[1] === 'Club Championship' && preg_match('/^\d{4}$/', $p[2]) === 1;
}

/** Saison affichée pour un titre (« 2026 », « 2027 », « 2021-22 »). */
function rl_season_of(string $t): string
{
    $p = explode('/', $t);
    return preg_match('/^\d{4}/', $p[1] ?? '') ? $p[1] : ($p[2] ?? '?');
}

/** Liste des événements RLCS (3v3), du plus récent au plus ancien. */
function rl_events(): array
{
    return rl_cached('events-v1', RL_TTL_EVENTS, static function (): array {
        // 1) liens de la page de la série
        $titles = [];
        $cont   = [];
        for ($n = 0; $n < 4; $n++) {
            $j = rl_api(['action' => 'query', 'prop' => 'links', 'titles' => RL_SERIES_PAGE,
                         'plnamespace' => '0', 'pllimit' => 'max'] + $cont);
            foreach ($j['query']['pages'][0]['links'] ?? [] as $l) {
                if (rl_is_event_title((string) $l['title'])) {
                    $titles[] = (string) $l['title'];
                }
            }
            if (empty($j['continue']['plcontinue'])) {
                break;
            }
            $cont = ['plcontinue' => (string) $j['continue']['plcontinue'], 'continue' => (string) ($j['continue']['continue'] ?? '')];
        }
        $titles = array_values(array_unique($titles));
        if (!$titles) {
            throw new RuntimeException('Liquipedia : aucun événement trouvé');
        }

        // 2) infobox (section 0) par paquets de 50
        $events = [];
        foreach (array_chunk($titles, 50) as $chunk) {
            $j = rl_api(['action' => 'query', 'prop' => 'revisions', 'rvprop' => 'content',
                         'rvslots' => 'main', 'rvsection' => '0', 'titles' => implode('|', $chunk)]);
            foreach ($j['query']['pages'] ?? [] as $page) {
                $wt = $page['revisions'][0]['slots']['main']['content'] ?? '';
                $ev = rl_parse_infobox((string) $page['title'], (string) $wt);
                if ($ev !== null) {
                    $events[] = $ev;
                }
            }
        }
        usort($events, static fn(array $a, array $b): int => [$b['sdate'], $b['title']] <=> [$a['sdate'], $a['title']]);
        return $events;
    });
}

/** Infobox league → fiche événement (null si ce n'est pas un tournoi 3v3 daté). */
function rl_parse_infobox(string $title, string $wt): ?array
{
    $found = rl_wt_find($wt, 'Infobox league');
    if (!$found) {
        return null;
    }
    $p     = rl_wt_params($found[0][1]);
    $sdate = rl_wt_plain($p['sdate'] ?? '');
    $edate = rl_wt_plain($p['edate'] ?? '') ?: $sdate;
    $mode  = strtolower(rl_wt_plain($p['mode'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sdate) || ($mode !== '' && $mode !== '3v3')) {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $edate)) {
        $edate = $sdate;
    }
    $prize = preg_replace('/[^\d]/', '', rl_wt_plain($p['prizepoolusd'] ?? ''));
    return [
        'title'   => $title,
        'season'  => rl_season_of($title),
        'name'    => rl_wt_plain($p['name'] ?? '') ?: substr($title, strrpos($title, '/') + 1),
        'short'   => rl_wt_plain($p['tickername'] ?? ''),
        'sdate'   => $sdate,
        'edate'   => $edate,
        'city'    => rl_wt_plain($p['city'] ?? ''),
        'country' => rl_wt_plain($p['country'] ?? ''),
        'venue'   => rl_wt_plain($p['venue'] ?? ''),
        'type'    => strtolower(rl_wt_plain($p['type'] ?? '')),
        'prize'   => $prize !== '' ? (int) $prize : null,
        'teams'   => ctype_digit(rl_wt_plain($p['team_number'] ?? '')) ? (int) rl_wt_plain($p['team_number']) : null,
    ];
}

/** Événement demandé s'il existe, sinon le plus récent déjà commencé. */
function rl_pick_event(array $events, ?string $wanted): ?array
{
    if ($wanted !== null) {
        foreach ($events as $ev) {
            if ($ev['title'] === $wanted) {
                return $ev;
            }
        }
    }
    $today = rl_today();
    foreach ($events as $ev) {
        if ($ev['sdate'] <= $today) {
            return $ev;
        }
    }
    return $events[count($events) - 1] ?? null;
}

/** 'avenir' | 'encours' | 'termine' */
function rl_event_state(array $ev): string
{
    $today = rl_today();
    if ($today < $ev['sdate']) {
        return 'avenir';
    }
    return $today <= $ev['edate'] ? 'encours' : 'termine';
}

/* ------------------------------------------------------------------ */
/*  Matchs d'un événement                                              */
/* ------------------------------------------------------------------ */

function rl_event_matches(array $ev): array
{
    $state = rl_event_state($ev);
    $ttl   = $state === 'encours' ? RL_TTL_LIVE : ($state === 'avenir' ? RL_TTL_UPCOMING : RL_TTL_PAST);
    return rl_cached('matches-v1-' . $ev['title'], $ttl, static function () use ($ev): array {
        $wt = rl_fetch_wikitext($ev['title']);
        if ($wt === null) {
            throw new RuntimeException('Liquipedia : page introuvable ' . $ev['title']);
        }
        return rl_parse_matches($wt);
    });
}

/** Adversaire {{TeamOpponent|Nom|score=N}} → ['name','score'] ; null si vide ou TBD. */
function rl_parse_opponent(string $v): ?array
{
    $v = trim($v);
    if (strncmp($v, '{{', 2) !== 0) {
        return null;
    }
    $raw = rl_wt_template_at($v, 0);
    if ($raw === null) {
        return null;
    }
    $p    = rl_wt_params($raw);
    $name = rl_wt_plain($p['_pos'][0] ?? ($p['template'] ?? ($p['name'] ?? '')));
    if ($name === '' || in_array(strtoupper($name), ['TBD', 'TBA', 'BYE'], true)) {
        return null;
    }
    return ['name' => $name, 'score' => strtoupper(rl_wt_plain($p['score'] ?? ''))];
}

/**
 * Wikitext d'une page d'événement → liste de matchs.
 * Chaque match : stage, round, ts, hasTime, finished, o1, o2, s1, s2, winner (0|1|2), games.
 */
function rl_parse_matches(string $wt): array
{
    $wt = preg_replace('/<!--.*?-->/s', '', $wt) ?? $wt;

    // titres de section (pour savoir dans quelle phase on est)
    preg_match_all('/^(={2,5})\s*(.*?)\s*\1\s*$/m', $wt, $hm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    $headings = [];
    foreach ($hm as $h) {
        $headings[] = [$h[0][1], rl_wt_plain($h[2][0])];
    }
    // débuts de brackets + en-têtes de rounds (R5M1header=Grand Final)
    $brackets = array_map(static fn(array $b): int => $b[0], rl_wt_find($wt, 'Bracket'));
    preg_match_all('/\|\s*R(\d+)M(\d+)header\s*=\s*([^\n|]*)/', $wt, $rh, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

    $matches = [];
    foreach (rl_wt_find($wt, 'Match') as [$off, $raw]) {
        $p  = rl_wt_params($raw);
        $o1 = rl_parse_opponent($p['opponent1'] ?? '');
        $o2 = rl_parse_opponent($p['opponent2'] ?? '');
        if ($o1 === null || $o2 === null) {
            continue;                                   // équipe pas encore connue
        }

        // phase = dernier titre de section avant le match
        $stage = '';
        foreach ($headings as [$hOff, $hTxt]) {
            if ($hOff > $off) {
                break;
            }
            $stage = $hTxt;
        }

        // round = en-tête du bracket (même colonne, dernier en-tête au-dessus)
        $round = '';
        $back  = substr($wt, max(0, $off - 40), min(40, $off));
        if (preg_match('/\|\s*R(\d+)M(\d+)\s*=\s*$/', $back, $km)) {
            $bStart = 0;
            foreach ($brackets as $b) {
                if ($b < $off) {
                    $bStart = $b;
                }
            }
            $best = -1;
            foreach ($rh as $h) {
                $hr = (int) $h[1][0];
                $hm2 = (int) $h[2][0];
                if ($h[0][1] >= $bStart && $h[0][1] < $off && $hr === (int) $km[1] && $hm2 <= (int) $km[2] && $hm2 > $best) {
                    $best  = $hm2;
                    $round = rl_wt_plain($h[3][0]);
                }
            }
        }

        // manches
        $games = [];
        for ($g = 1; $g <= 9; $g++) {
            $mv = trim($p['map' . $g] ?? '');
            if (strncmp($mv, '{{', 2) !== 0) {
                continue;
            }
            $mp = rl_wt_params((string) rl_wt_template_at($mv, 0));
            $a  = trim($mp['score1'] ?? '');
            $b  = trim($mp['score2'] ?? '');
            if (ctype_digit($a) && ctype_digit($b)) {
                $ot = strtolower(trim($mp['ot'] ?? ''));
                $games[] = ['s1' => (int) $a, 's2' => (int) $b, 'ot' => $ot !== '' && $ot !== 'false' && $ot !== '0'];
            }
        }

        $s1 = $o1['score'];
        $s2 = $o2['score'];
        if ($s1 === '' && $s2 === '' && $games) {        // score série absent : on compte les manches
            $s1 = (string) count(array_filter($games, static fn(array $x): bool => $x['s1'] > $x['s2']));
            $s2 = (string) count(array_filter($games, static fn(array $x): bool => $x['s2'] > $x['s1']));
        }
        $finished = in_array(strtolower(trim($p['finished'] ?? '')), ['true', 'yes', '1'], true);
        $winner   = 0;
        if ($finished) {
            if ($s1 === 'W' || in_array($s2, ['FF', 'L', 'DQ'], true)) {
                $winner = 1;
            } elseif ($s2 === 'W' || in_array($s1, ['FF', 'L', 'DQ'], true)) {
                $winner = 2;
            } elseif (is_numeric($s1) && is_numeric($s2) && $s1 !== $s2) {
                $winner = (int) $s1 > (int) $s2 ? 1 : 2;
            }
        }
        $date = rl_parse_date($p['date'] ?? '');

        $matches[] = [
            'stage'    => $stage,
            'round'    => $round,
            'ts'       => $date['ts'],
            'hasTime'  => $date['hasTime'],
            'finished' => $finished,
            'o1'       => $o1['name'],
            'o2'       => $o2['name'],
            's1'       => $s1,
            's2'       => $s2,
            'winner'   => $winner,
            'games'    => $games,
        ];
    }
    return $matches;
}

/** Sépare en [à venir (chronologique), résultats (du plus récent au plus ancien)]. */
function rl_split_matches(array $matches): array
{
    $up  = array_values(array_filter($matches, static fn(array $m): bool => !$m['finished']));
    $res = array_values(array_filter($matches, static fn(array $m): bool => $m['finished']));
    usort($up, static fn(array $a, array $b): int => [$a['ts'] === null, $a['ts']] <=> [$b['ts'] === null, $b['ts']]);
    usort($res, static fn(array $a, array $b): int => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));
    return [$up, $res];
}
