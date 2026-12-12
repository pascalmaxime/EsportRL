<?php
/** EsportRL — Calendrier : matchs à venir + résultats de l'événement choisi. */
declare(strict_types=1);

require __DIR__ . '/inc/access.php';
rl_require_access();
require __DIR__ . '/inc/data.php';
require __DIR__ . '/inc/layout.php';

$error   = null;
$events  = [];
$event   = null;
$matches = [];
try {
    $events = rl_events();
    $event  = rl_pick_event($events, isset($_GET['ev']) ? (string) $_GET['ev'] : null);
    if ($event !== null) {
        $matches = rl_event_matches($event);
    }
} catch (Throwable $e) {
    error_log('[EsportRL] ' . $e->getMessage());
    $error = 'Liquipedia ne répond pas pour le moment et aucune donnée n\'est en cache. Réessaie dans quelques minutes.';
}
[$upcoming, $results] = rl_split_matches($matches);

$states = ['avenir' => 'À venir', 'encours' => 'En cours', 'termine' => 'Terminé'];

rl_header('calendrier', $events, $event);
?>
<h1 class="sr-only">Calendrier</h1>

<?php if ($error !== null): ?>
  <section class="card empty" role="alert"><p><?= e($error) ?></p></section>
<?php elseif ($event === null): ?>
  <section class="card empty"><p>Aucun événement trouvé.</p></section>
<?php else: $state = rl_event_state($event); ?>
  <section class="card event">
    <div class="event-top">
      <span class="pill pill-<?= e($state) ?>"><?= e($states[$state]) ?></span>
      <span class="event-dates"><?= e(rl_fr_range($event['sdate'], $event['edate'])) ?></span>
    </div>
    <h2><?= e($event['name']) ?></h2>
    <ul class="facts">
      <?php if ($event['city'] !== '' || $event['venue'] !== ''): ?>
        <li><span>Lieu</span><?= e(implode(', ', array_filter([$event['venue'], $event['city']]))) ?></li>
      <?php elseif ($event['type'] === 'online'): ?>
        <li><span>Lieu</span>En ligne</li>
      <?php endif; ?>
      <?php if ($event['teams'] !== null): ?>
        <li><span>Équipes</span><?= (int) $event['teams'] ?></li>
      <?php endif; ?>
      <?php if ($event['prize'] !== null): ?>
        <li><span>Cashprize</span><?= e(number_format($event['prize'], 0, ',', ' ')) ?> $</li>
      <?php endif; ?>
    </ul>
  </section>

  <nav class="jump" aria-label="Dans cette page">
    <a href="#avenir">À venir <b><?= count($upcoming) ?></b></a>
    <a href="#resultats">Résultats <b><?= count($results) ?></b></a>
  </nav>

  <section class="card" id="avenir">
    <h2 class="sec">À venir</h2>
    <?php if ($upcoming): ?>
      <?= rl_matches_by_day($upcoming) ?>
    <?php else: ?>
      <p class="muted"><?= $state === 'termine' ? 'Événement terminé.' : 'Aucun match programmé avec des équipes connues pour l\'instant.' ?></p>
    <?php endif; ?>
  </section>

  <section class="card" id="resultats">
    <h2 class="sec">Résultats</h2>
    <?php if ($results): ?>
      <?= rl_matches_by_day($results) ?>
    <?php else: ?>
      <p class="muted">Aucun résultat pour l'instant.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php rl_footer($event);
