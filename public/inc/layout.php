<?php
/**
 * EsportRL — mise en page commune (en-tête, navigation, sélecteur d'événement, pied de page)
 * et petits helpers d'affichage.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const RL_VERSION = '0.1-dev';

const RL_PAGES = [
    'calendrier' => ['Calendrier', 'index.php'],
    'classement' => ['Classement', null],    // null = pas encore disponible
    'equipes'    => ['Équipes', null],
    'actus'      => ['Actualités', null],
];

const RL_FR_DAYS   = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const RL_FR_MONTHS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

function rl_dt(int $ts): DateTimeImmutable
{
    return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(RL_TZ));
}

/** « mercredi 9 décembre » (+ année si ce n'est pas l'année en cours) */
function rl_fr_day(int $ts): string
{
    $d   = rl_dt($ts);
    $txt = RL_FR_DAYS[(int) $d->format('w')] . ' ' . (int) $d->format('j') . ' ' . RL_FR_MONTHS[(int) $d->format('n')];
    return $d->format('Y') === date('Y') ? $txt : $txt . ' ' . $d->format('Y');
}

/** « 9 → 13 déc. 2026 » à partir de deux dates Y-m-d */
function rl_fr_range(string $s, string $e): string
{
    [$sy, $sm, $sd] = array_map('intval', explode('-', $s));
    [$ey, $em, $ed] = array_map('intval', explode('-', $e));
    $mo = static fn(int $m): string => RL_FR_MONTHS[$m];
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
        'Upper Bracket Semifinals'    => 'Demi-finales (haut)',
        'Upper Bracket Final'         => 'Finale du tableau haut',
        'Lower Bracket Quarterfinals' => 'Quarts de finale (bas)',
        'Lower Bracket Semifinals'    => 'Demi-finales (bas)',
        'Lower Bracket Final'         => 'Finale du tableau bas',
        'Upper Bracket Round'         => 'Tableau haut, tour',
        'Lower Bracket Round'         => 'Tableau bas, tour',
        'Upper Bracket'               => 'Tableau haut',
        'Lower Bracket'               => 'Tableau bas',
        'Grand Final'                 => 'Grande finale',
        'Grand Finals'                => 'Grande finale',
        'Semifinals'                  => 'Demi-finales',
        'Quarterfinals'               => 'Quarts de finale',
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

/** URL de la page courante avec un autre paramètre ?ev= */
function rl_url(string $page, ?array $ev): string
{
    return $page . ($ev ? '?ev=' . rawurlencode($ev['title']) : '');
}

function rl_header(string $active, array $events, ?array $event): void
{
    $self = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(RL_PAGES[$active][0]) ?> · Rocket League</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Space+Grotesk:wght@500;600;700&amp;display=swap">
<link rel="stylesheet" href="assets/rl.css?v=<?= e(RL_VERSION) ?>">
</head>
<body>
<a class="skip" href="#contenu">Aller au contenu</a>
<header class="topbar">
  <div class="topbar-in">
    <a class="back" href="/menu.php">← Portail</a>
    <span class="brand"><span class="brand-dot" aria-hidden="true"></span>Rocket League <small>esport</small></span>
  </div>
  <nav class="tabs" aria-label="Sections">
    <?php foreach (RL_PAGES as $key => [$label, $file]): ?>
      <?php if ($file === null): ?>
        <span class="tab tab-off" title="Bientôt disponible"><?= e($label) ?></span>
      <?php else: ?>
        <a class="tab<?= $key === $active ? ' is-on' : '' ?>" href="<?= e(rl_url($file, $event)) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
</header>
<main id="contenu" class="wrap">
<?php if ($events): ?>
  <form class="picker" method="get" action="<?= e($self) ?>">
    <label for="ev">Événement</label>
    <select id="ev" name="ev" onchange="this.form.submit()">
      <?php
      $season = null;
      foreach ($events as $ev):
          if ($ev['season'] !== $season):
              if ($season !== null) { echo '</optgroup>'; }
              $season = $ev['season'];
              echo '<optgroup label="Saison ' . e($season) . '">';
          endif; ?>
        <option value="<?= e($ev['title']) ?>"<?= $event && $ev['title'] === $event['title'] ? ' selected' : '' ?>><?= e($ev['name']) ?></option>
      <?php endforeach; if ($season !== null) { echo '</optgroup>'; } ?>
    </select>
    <noscript><button type="submit">Afficher</button></noscript>
  </form>
<?php endif; ?>
<?php
}

function rl_footer(?array $event): void
{
    $stale = rl_stale_since();
    $src   = RL_LP_WIKI . ($event ? str_replace('%2F', '/', rawurlencode(str_replace(' ', '_', $event['title']))) : '');
    ?>
</main>
<footer class="foot">
  <?php if ($stale !== null): ?>
    <p class="stale" role="status">Liquipedia ne répond pas : données du <?= e(rl_dt($stale)->format('d/m H:i')) ?>.</p>
  <?php endif; ?>
  <p>Données : <a href="<?= e($src) ?>" rel="noopener" target="_blank">Liquipedia</a>, sous licence
     <a href="https://creativecommons.org/licenses/by-sa/3.0/" rel="noopener license" target="_blank">CC BY-SA 3.0</a>.
     Heures de Paris.</p>
  <p class="ver">EsportRL v<?= e(RL_VERSION) ?></p>
</footer>
</body>
</html>
<?php
}

/** Une ligne de match. */
function rl_match_row(array $m): string
{
    $time = $m['ts'] !== null && $m['hasTime'] ? rl_dt($m['ts'])->format('H:i') : '—';
    $w    = $m['winner'];
    $live = !$m['finished'] && $m['ts'] !== null && $m['hasTime'] && $m['ts'] <= time();
    $score = ($m['s1'] !== '' || $m['s2'] !== '')
        ? '<span class="sc' . ($w === 1 ? ' win' : '') . '">' . e($m['s1'] ?: '0') . '</span><span class="sep">–</span><span class="sc' . ($w === 2 ? ' win' : '') . '">' . e($m['s2'] ?: '0') . '</span>'
        : '<span class="vs">vs</span>';

    $html  = '<li class="match' . ($m['finished'] ? ' done' : '') . '">';
    $html .= '<div class="m-meta"><time>' . e($time) . '</time>';
    $stage = rl_stage_label($m);
    if ($stage !== '') {
        $html .= '<span class="stage">' . e($stage) . '</span>';
    }
    if ($live) {
        $html .= '<span class="badge-wait">en attente du résultat</span>';
    }
    $html .= '</div>';
    $html .= '<div class="m-body">';
    $html .= '<span class="team t1' . ($w === 1 ? ' win' : ($w === 2 ? ' lose' : '')) . '">' . e($m['o1']) . '</span>';
    $html .= '<span class="score">' . $score . '</span>';
    $html .= '<span class="team t2' . ($w === 2 ? ' win' : ($w === 1 ? ' lose' : '')) . '">' . e($m['o2']) . '</span>';
    $html .= '</div>';
    if ($m['games']) {
        $html .= '<details class="games"><summary>Détail des manches</summary><ol>';
        foreach ($m['games'] as $i => $g) {
            $html .= '<li><span>Manche ' . ($i + 1) . '</span><b>' . (int) $g['s1'] . ' – ' . (int) $g['s2'] . '</b>'
                   . ($g['ot'] ? '<em>prol.</em>' : '') . '</li>';
        }
        $html .= '</ol></details>';
    }
    return $html . '</li>';
}

/** Matchs regroupés par jour (heure de Paris). */
function rl_matches_by_day(array $matches): string
{
    $html = '';
    $day  = null;
    foreach ($matches as $m) {
        $label = $m['ts'] !== null ? rl_fr_day($m['ts']) : 'Date non communiquée';
        if ($label !== $day) {
            if ($day !== null) {
                $html .= '</ul>';
            }
            $html .= '<h3 class="day">' . e(ucfirst($label)) . '</h3><ul class="matches">';
            $day = $label;
        }
        $html .= rl_match_row($m);
    }
    return $day === null ? '' : $html . '</ul>';
}
