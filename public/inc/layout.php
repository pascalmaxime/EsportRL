<?php
/**
 * EsportRL — mise en page commune, reprise de la DA « Hextech » du module League of Legends :
 * barre du haut (logo, titre, sélecteur en pastille, filet doré), menu à gauche sur grand écran
 * et barre d'onglets en bas sur téléphone, cartes de match, badge de version.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const RL_VERSION = '0.1-dev';

/** Onglets, dans l'ordre du module LoL. Fichier null = pas encore disponible. */
const RL_PAGES = [
    'classement' => ['Classement', null, 'leaderboard'],
    'calendrier' => ['Calendrier', 'index.php', 'calendar'],
    'equipes'    => ['Équipes', null, 'groups'],
    'actus'      => ['Actualités', null, 'article'],
];

const RL_FR_DAYS     = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const RL_FR_MONTHS   = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const RL_FR_MONTHS_S = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/* ------------------------------------------------------------------ */
/*  Icônes (Material Icons, licence Apache 2.0, en SVG inline)          */
/* ------------------------------------------------------------------ */

const RL_ICONS = [
    'back'        => 'M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z',
    'leaderboard' => 'M16 11V3H8v6H2v12h20V11h-6zm-6-6h4v14h-4V5zm-6 6h4v8H4v-8zm16 8h-4v-6h4v6z',
    'calendar'    => 'M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20a2 2 0 0 0 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zM9 14H7v-2h2v2zm4 0h-2v-2h2v2zm4 0h-2v-2h2v2zm-8 4H7v-2h2v2zm4 0h-2v-2h2v2zm4 0h-2v-2h2v2z',
    'groups'      => 'M9 13.75c-2.34 0-7 1.17-7 3.5V19h14v-1.75c0-2.33-4.66-3.5-7-3.5zM4.34 17c.84-.58 2.87-1.25 4.66-1.25s3.82.67 4.66 1.25H4.34zM9 12c1.93 0 3.5-1.57 3.5-3.5S10.93 5 9 5 5.5 6.57 5.5 8.5 7.07 12 9 12zm0-5c.83 0 1.5.67 1.5 1.5S9.83 10 9 10s-1.5-.67-1.5-1.5S8.17 7 9 7zm7.04 6.81c1.16.84 1.96 1.96 1.96 3.44V19h4v-1.75c0-2.02-3.5-3.17-5.96-3.44zM15 12c1.93 0 3.5-1.57 3.5-3.5S16.93 5 15 5c-.54 0-1.04.13-1.5.35.63.89 1 1.98 1 3.15s-.37 2.26-1 3.15c.46.22.96.35 1.5.35z',
    'article'     => 'M19 5v14H5V5h14m0-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-5 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z',
    'day'         => 'M20 3h-1V1h-2v2H7V1H5v2H4c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 18H4V10h16v11zm0-13H4V5h16v3z',
    'trophy'      => 'M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94.63 1.5 1.98 2.63 3.61 2.96V19H7v2h10v-2h-4v-3.1c1.63-.33 2.98-1.46 3.61-2.96C19.08 12.63 21 10.55 21 8V7c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z',
    'shield'      => 'M12 1 3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm7 10c0 4.52-2.98 8.69-7 9.93-4.02-1.24-7-5.41-7-9.93V6.3l7-3.11 7 3.11V11z',
    'more'        => 'M16.59 8.59 12 13.17 7.41 8.59 6 10l6 6 6-6z',
    'info'        => 'M11 7h2v2h-2zm0 4h2v6h-2zm1-9C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8z',
];

function rl_icon(string $name, int $size = 24, string $class = ''): string
{
    return '<svg class="ic ' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . RL_ICONS[$name] . '"/></svg>';
}

/* ------------------------------------------------------------------ */
/*  Dates et libellés                                                  */
/* ------------------------------------------------------------------ */

function rl_dt(int $ts): DateTimeImmutable
{
    return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(RL_TZ));
}

/** « Mercredi 9 décembre 2026 » (comme le module LoL) */
function rl_fr_day(int $ts): string
{
    $d = rl_dt($ts);
    return ucfirst(RL_FR_DAYS[(int) $d->format('w')]) . ' ' . (int) $d->format('j') . ' ' . RL_FR_MONTHS[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/** « 9 → 13 déc. 2026 » à partir de deux dates Y-m-d */
function rl_fr_range(string $s, string $e): string
{
    [$sy, $sm, $sd] = array_map('intval', explode('-', $s));
    [$ey, $em, $ed] = array_map('intval', explode('-', $e));
    $mo = static fn(int $m): string => RL_FR_MONTHS_S[$m];
    if ($s === $e) {
        return "$sd {$mo($sm)} $sy";
    }
    if ($sy === $ey && $sm === $em) {
        return "$sd → $ed {$mo($em)} $ey";
    }
    if ($sy === $ey) {
        return "$sd {$mo($sm)} → $ed {$mo($em)} $ey";
    }
    return "$sd {$mo($sm)} $sy → $ed {$mo($em)} $ey";
}

/** Traduction des intitulés de phase de Liquipedia (texte fixe, aucune donnée inventée). */
function rl_tr(string $s): string
{
    return strtr($s, [
        'Upper Bracket Quarterfinals' => 'Quarts de finale (haut)',
        'Upper Bracket Quarterfinal'  => 'Quart de finale (haut)',
        'Upper Bracket Semifinals'    => 'Demi-finales (haut)',
        'Upper Bracket Semifinal'     => 'Demi-finale (haut)',
        'Upper Bracket Final'         => 'Finale du tableau haut',
        'Lower Bracket Quarterfinals' => 'Quarts de finale (bas)',
        'Lower Bracket Quarterfinal'  => 'Quart de finale (bas)',
        'Lower Bracket Semifinals'    => 'Demi-finales (bas)',
        'Lower Bracket Semifinal'     => 'Demi-finale (bas)',
        'Lower Bracket Final'         => 'Finale du tableau bas',
        'Upper Bracket Round'         => 'Tableau haut, tour',
        'Lower Bracket Round'         => 'Tableau bas, tour',
        'Upper Bracket'               => 'Tableau haut',
        'Lower Bracket'               => 'Tableau bas',
        'Grand Finals'                => 'Grande finale',
        'Grand Final'                 => 'Grande finale',
        'Semifinals'                  => 'Demi-finales',
        'Semifinal'                   => 'Demi-finale',
        'Quarterfinals'               => 'Quarts de finale',
        'Quarterfinal'                => 'Quart de finale',
        'Third Place Match'           => 'Match pour la 3e place',
        'Group Stage'                 => 'Phase de groupes',
        'Swiss Stage'                 => 'Phase suisse',
        'Double Elimination'          => 'Double élimination',
        'Playoffs'                    => 'Phase finale',
        'Tiebreaker'                  => 'Départage',
        'Showmatch'                   => 'Match exhibition',
        'Group'                       => 'Groupe',
        'Round'                       => 'Tour',
        'Results'                     => 'Résultats',
    ]);
}

/** Libellé de phase d'un match : « Groupe A » ou « Phase finale · Grande finale ». */
function rl_stage_label(array $m): string
{
    $parts = [];
    if ($m['stage'] !== '' && $m['stage'] !== 'Results') {
        $parts[] = rl_tr($m['stage']);
    }
    if ($m['round'] !== '') {
        $parts[] = rl_tr($m['round']);
    }
    return implode(' · ', $parts);
}

/** URL d'une page du module avec l'événement et le filtre courants. */
function rl_url(string $page, ?array $ev, ?string $filter = null): string
{
    $q = [];
    if ($ev) {
        $q['ev'] = $ev['title'];
    }
    if ($filter !== null && $filter !== 'tous') {
        $q['f'] = $filter;
    }
    return $page . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
}

/**
 * Libellé de l'étape pour la pastille, comme « Split 2 » dans le module LoL :
 * « RLCS 2027 - Kick-Off » → « Kick-Off » (la saison est déjà dans le sous-titre et les groupes).
 */
function rl_event_label(array $ev): string
{
    $full = $ev['short'] !== '' ? $ev['short'] : $ev['name'];
    $pos  = strrpos($full, ' - ');
    return $pos !== false ? substr($full, $pos + 3) : $full;
}

/* ------------------------------------------------------------------ */
/*  Squelette de page                                                  */
/* ------------------------------------------------------------------ */

/** Tuile sombre bordée d'or avec un logo (ou l'icône de repli). */
function rl_logo_tile(?string $path, string $class, string $fallback = 'shield'): string
{
    $html = '<span class="' . e($class) . '">' . rl_icon($fallback, 24, 'tile-fallback');
    if ($path !== null && $path !== '') {
        $html .= '<img src="' . e('img.php?p=' . rawurlencode($path)) . '" alt="" loading="lazy" decoding="async" onerror="this.remove()">';
    }
    return $html . '</span>';
}

function rl_header(string $active, array $events, ?array $event, ?string $eventIcon = null, array $keep = []): void
{
    $self = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0A1428">
<title><?= e(RL_PAGES[$active][0]) ?> · Rocket League</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;600;700;800;900&amp;display=swap">
<link rel="stylesheet" href="assets/rl.css?v=<?= e(RL_VERSION) ?>">
</head>
<body>
<a class="skip" href="#contenu">Aller au contenu</a>
<header class="hx-bar">
  <div class="hx-bar-in">
    <a class="hx-iconbtn" href="/menu.php" title="Retour au portail" aria-label="Retour au portail"><?= rl_icon('back', 22) ?></a>
    <?= rl_logo_tile($eventIcon, 'hx-logo', 'trophy') ?>
    <div class="hx-titles">
      <span class="hx-title">Rocket League</span>
      <span class="hx-sub"><?= e($event ? 'RLCS · Saison ' . $event['season'] : 'RLCS') ?></span>
    </div>
    <?php if ($events): ?>
    <form class="hx-picker" method="get" action="<?= e($self) ?>">
      <?php foreach ($keep as $k => $v): ?>
        <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
      <?php endforeach; ?>
      <label class="sr-only" for="ev">Changer d'événement</label>
      <select id="ev" name="ev" onchange="this.form.submit()" title="Changer d'événement">
        <?php
        $season = null;
        foreach ($events as $ev):
            if ($ev['season'] !== $season):
                if ($season !== null) { echo '</optgroup>'; }
                $season = $ev['season'];
                echo '<optgroup label="Saison ' . e($season) . '">';
            endif; ?>
          <option value="<?= e($ev['title']) ?>"<?= $event && $ev['title'] === $event['title'] ? ' selected' : '' ?>><?= e(rl_event_label($ev)) ?></option>
        <?php endforeach; if ($season !== null) { echo '</optgroup>'; } ?>
      </select>
      <?= rl_icon('more', 20, 'hx-picker-ic') ?>
      <noscript><button type="submit">OK</button></noscript>
    </form>
    <?php endif; ?>
  </div>
</header>
<div class="hx-body">
  <nav class="hx-nav" aria-label="Sections">
    <?php foreach (RL_PAGES as $key => [$label, $file, $icon]):
        $on = $key === $active; ?>
      <?php if ($file === null): ?>
        <span class="hx-nav-item is-off" aria-disabled="true" title="Bientôt disponible">
          <span class="hx-nav-ic"><?= rl_icon($icon) ?></span><span class="hx-nav-lb"><?= e($label) ?></span>
        </span>
      <?php else: ?>
        <a class="hx-nav-item<?= $on ? ' is-on' : '' ?>" href="<?= e(rl_url($file, $event)) ?>"<?= $on ? ' aria-current="page"' : '' ?>>
          <span class="hx-nav-ic"><?= rl_icon($icon) ?></span><span class="hx-nav-lb"><?= e($label) ?></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
  <main id="contenu" class="hx-main">
    <div class="hx-content">
<?php
}

function rl_footer(?array $event): void
{
    $stale = rl_stale_since();
    $src   = RL_LP_WIKI . ($event ? str_replace('%2F', '/', rawurlencode(str_replace(' ', '_', $event['title']))) : '');
    ?>
      <footer class="hx-foot">
        <?php if ($stale !== null): ?>
          <p class="hx-stale" role="status">Liquipedia ne répond pas : données du <?= e(rl_dt($stale)->format('d/m H:i')) ?>.</p>
        <?php endif; ?>
        <div class="hx-version" aria-label="Version <?= e(RL_VERSION) ?>">
          <i class="ln ln-l"></i><i class="dm"></i>
          <span class="hx-version-pill" aria-hidden="true"><small>VERSION</small><b><?= e(RL_VERSION) ?></b></span>
          <i class="dm"></i><i class="ln ln-r"></i>
        </div>
        <p>Données : <a href="<?= e($src) ?>" rel="noopener" target="_blank">Liquipedia</a>, licence
           <a href="https://creativecommons.org/licenses/by-sa/3.0/" rel="noopener license" target="_blank">CC BY-SA 3.0</a> · heures de Paris</p>
      </footer>
    </div>
  </main>
</div>
</body>
</html>
<?php
}

/** Message centré (erreur, liste vide), comme HexMessage. */
function rl_message(string $text, string $icon = 'info', bool $alert = false): string
{
    return '<div class="hx-msg"' . ($alert ? ' role="alert"' : '') . '>' . rl_icon($icon, 40) . '<p>' . e($text) . '</p></div>';
}

/* ------------------------------------------------------------------ */
/*  Cartes de match (MatchCard du module LoL)                          */
/* ------------------------------------------------------------------ */

function rl_team_side(string $name, array $info, string $side, int $winner, int $me, bool $done): string
{
    $win  = $done && $winner === $me;
    $lose = $done && $winner !== 0 && $winner !== $me;
    $short = $info['short'] ?? null;
    $cls  = 'mc-side mc-' . $side . ($win ? ' is-win' : '') . ($lose ? ' is-lose' : '');
    $html = '<div class="' . $cls . '">' . rl_logo_tile($info['logo'] ?? null, 'tlogo');
    $html .= '<span class="nm"><span class="nm-full' . ($short ? ' has-short' : '') . '">' . e($name) . '</span>';
    if ($short) {
        $html .= '<span class="nm-short">' . e($short) . '</span>';
    }
    $html .= '</span>';
    if ($win) {
        $html .= rl_icon('trophy', 15, 'mc-trophy');
    }
    return $html . '</div>';
}

function rl_match_card(array $m, array $logos): string
{
    $status = $m['status'] ?? rl_match_status($m);
    $done   = $status === 'done';
    $w      = $m['winner'];
    $time   = $m['ts'] !== null && $m['hasTime'] ? rl_dt($m['ts'])->format('H:i') : null;

    // phrase lue par les lecteurs d'écran
    if ($done && $w !== 0) {
        [$wn, $ln, $ws, $ls] = $w === 1 ? [$m['o1'], $m['o2'], $m['s1'], $m['s2']] : [$m['o2'], $m['o1'], $m['s2'], $m['s1']];
        $sr = "$wn bat $ln, $ws à $ls";
    } else {
        $sr = $m['o1'] . ' contre ' . $m['o2'] . ($status === 'live' ? ', en cours' : '') . ($time && $status === 'upcoming' ? ', à ' . $time : '');
    }

    $chip = match ($status) {
        'live'    => '<span class="chip chip-live"><i></i>EN COURS</span>',
        'pending' => '<span class="chip chip-text">RÉSULTAT ATTENDU</span>',
        'done'    => '<span class="chip chip-text">TERMINÉ</span>',
        default   => '<span class="chip chip-gold">' . e($time ?? 'À VENIR') . '</span>',
    };

    $hasScore = $status !== 'upcoming' && ($m['s1'] !== '' || $m['s2'] !== '');
    if ($hasScore) {
        $score = '<span class="sc' . ($done && $w === 1 ? ' is-win' : '') . '">' . e($m['s1'] !== '' ? $m['s1'] : '0') . '</span>'
               . '<span class="sc-sep">–</span>'
               . '<span class="sc' . ($done && $w === 2 ? ' is-win' : '') . '">' . e($m['s2'] !== '' ? $m['s2'] : '0') . '</span>';
    } else {
        $score = '<span class="vs">VS</span>' . ($time && $status === 'upcoming' ? '<span class="vs-time">' . e($time) . '</span>' : '');
    }

    $html  = '<article class="mc mc-' . e($status) . '">';
    $html .= '<p class="sr-only">' . e($sr) . '</p>';
    $html .= '<div class="mc-head" aria-hidden="true"><span class="mc-label">' . e(rl_stage_label($m)) . '</span>' . $chip . '</div>';
    $html .= '<div class="mc-row" aria-hidden="true">'
           . rl_team_side($m['o1'], rl_team_info($logos, $m['o1']), 'l', $w, 1, $done)
           . '<div class="mc-score' . ($hasScore ? '' : ' is-vs') . '">' . $score . '</div>'
           . rl_team_side($m['o2'], rl_team_info($logos, $m['o2']), 'r', $w, 2, $done)
           . '</div>';
    if ($m['games']) {
        $html .= '<details class="mc-games"><summary>Détail des manches</summary><ol>';
        foreach ($m['games'] as $i => $g) {
            $html .= '<li><span>M' . ($i + 1) . '</span><b>' . (int) $g['s1'] . ' – ' . (int) $g['s2'] . '</b>'
                   . ($g['ot'] ? '<em>prol.</em>' : '') . '</li>';
        }
        $html .= '</ol></details>';
    }
    return $html . '</article>';
}

/** Matchs regroupés par jour (en-tête « Mercredi 9 décembre 2026 · 4 matchs »), en cours en premier. */
function rl_matches_by_day(array $matches, array $logos): string
{
    $groups = [];
    foreach ($matches as $m) {
        $key = ($m['status'] ?? '') === 'live' ? 'En cours' : ($m['ts'] !== null ? rl_fr_day($m['ts']) : 'Date à confirmer');
        $groups[$key][] = $m;
    }
    $html = '';
    foreach ($groups as $label => $list) {
        $n     = count($list);
        $live  = $label === 'En cours';
        $html .= '<h2 class="hx-day' . ($live ? ' is-live' : '') . '">'
               . ($live ? '<i class="live-dot"></i>' : rl_icon('day', 16))
               . '<span>' . e($label) . '</span><small>· ' . $n . ' match' . ($n > 1 ? 's' : '') . '</small><i class="ln"></i></h2>';
        $html .= '<div class="hx-grid">';
        foreach ($list as $m) {
            $html .= rl_match_card($m, $logos);
        }
        $html .= '</div>';
    }
    return $html;
}
