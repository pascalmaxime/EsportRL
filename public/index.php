<?php
/** EsportRL — Calendrier : matchs en cours, à venir et résultats de l'événement choisi. */
declare(strict_types=1);

require __DIR__ . '/inc/access.php';
rl_require_access();
session_write_close();   // rien à écrire en session ici : libère le verrou pour les logos (img.php)
set_time_limit(60);      // premier affichage : appels Liquipedia espacés de 2 s
require __DIR__ . '/inc/data.php';
require __DIR__ . '/inc/layout.php';

const RL_FILTERS = ['tous' => 'Tous', 'avenir' => 'À venir', 'resultats' => 'Résultats'];

$filter = isset($_GET['f']) && isset(RL_FILTERS[(string) $_GET['f']]) ? (string) $_GET['f'] : 'tous';
$error   = null;
$events  = [];
$event   = null;
$matches = [];
$logos   = ['teams' => [], 'icon' => null];
try {
    $events = rl_events();
    $event  = rl_pick_event($events, isset($_GET['ev']) ? (string) $_GET['ev'] : null);
    if ($event !== null) {
        $matches = rl_event_matches($event);
        $logos   = rl_event_logos($event);
    }
} catch (Throwable $e) {
    error_log('[EsportRL] ' . $e->getMessage());
    $error = 'Liquipedia ne répond pas pour le moment et aucune donnée n\'est en cache. Réessaie dans quelques minutes.';
}
$list = rl_order_matches($matches, $filter);

$states = ['avenir' => ['À VENIR', 'chip-gold'], 'encours' => ['EN COURS', 'chip-gold'], 'termine' => ['TERMINÉ', 'chip-text']];

rl_header('calendrier', $events, $event, $logos['icon'], $filter !== 'tous' ? ['f' => $filter] : []);
?>
<?php if ($error !== null): ?>
  <?= rl_message($error, 'info', true) ?>
<?php elseif ($event === null): ?>
  <?= rl_message('Aucun événement trouvé.') ?>
<?php else: [$stLabel, $stClass] = $states[rl_event_state($event)]; ?>
  <section class="hx-card ev">
    <div class="ev-top">
      <span class="chip <?= e($stClass) ?>"><?= e($stLabel) ?></span>
      <span class="ev-dates"><?= e(rl_fr_range($event['sdate'], $event['edate'])) ?></span>
    </div>
    <h1 class="ev-name"><?= e($event['name']) ?></h1>
    <i class="gold-bar" aria-hidden="true"></i>
    <dl class="ev-facts">
      <?php if ($event['city'] !== '' || $event['venue'] !== ''): ?>
        <div><dt>Lieu</dt><dd><?= e(implode(', ', array_filter([$event['venue'], $event['city']]))) ?></dd></div>
      <?php elseif ($event['type'] === 'online'): ?>
        <div><dt>Lieu</dt><dd>En ligne</dd></div>
      <?php endif; ?>
      <?php if ($event['teams'] !== null): ?>
        <div><dt>Équipes</dt><dd><?= (int) $event['teams'] ?></dd></div>
      <?php endif; ?>
      <?php if ($event['prize'] !== null): ?>
        <div><dt>Cashprize</dt><dd><?= e(number_format($event['prize'], 0, ',', ' ')) ?> $</dd></div>
      <?php endif; ?>
    </dl>
  </section>

  <nav class="hx-filters" aria-label="Filtrer les matchs">
    <?php foreach (RL_FILTERS as $key => $label): ?>
      <a class="pill<?= $key === $filter ? ' is-on' : '' ?>" href="<?= e(rl_url('index.php', $event, $key)) ?>"<?= $key === $filter ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($list): ?>
    <?= rl_matches_by_day($list, $logos) ?>
  <?php elseif (!$matches): ?>
    <?= rl_message('Aucun match programmé avec des équipes connues pour le moment.') ?>
  <?php else: ?>
    <?= rl_message($filter === 'avenir' ? 'Aucun match à venir.' : 'Aucun résultat pour le moment.') ?>
  <?php endif; ?>
<?php endif; ?>
<?php rl_footer($event);
