<?php
/**
 * EsportRL — contrôle d'accès portail.
 * À inclure en tout premier dans chaque page, puis appeler rl_require_access().
 *
 * Autorisé : un administrateur, ou un utilisateur qui a une ligne dans `acces`
 * pour l'app `rocketleague`. Sinon 403, même en tapant l'URL à la main.
 *
 * Schéma du portail (confirmé le 13/12/2026, base suivi_conges) :
 *   users(id, role enum('admin','user'), statut enum('actif','desactive'), …)
 *   acces(user_id, app_id) + apps(id, cle, …)
 * Un compte désactivé est refusé, même admin. Si une requête échoue, l'accès est REFUSÉ
 * et l'erreur part dans le log PHP.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const RL_APP_KEY = 'rocketleague';

// config.php du portail : à la racine web (prod : /var/www/html/config.php,
// local : /tmp/rl-test/config.php = dev/config.php).
(static function (): void {
    $candidates = [
        rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/config.php',
        dirname(__DIR__, 2) . '/config.php',
    ];
    foreach ($candidates as $f) {
        if ($f !== '/config.php' && is_file($f)) {
            require_once $f;
            return;
        }
    }
    http_response_code(500);
    exit('config.php du portail introuvable.');
})();

function rl_user_allowed(): bool
{
    // Uniquement en local : le bouchon dev/config.php définit cette fonction (jamais le vrai portail).
    if (function_exists('rl_dev_is_admin')) {
        return rl_dev_is_admin();
    }
    $uid = $_SESSION['uid'] ?? null;
    if ($uid === null) {
        return false;
    }
    try {
        $pdo = db();
        $st  = $pdo->prepare('SELECT role, statut FROM users WHERE id = ?');
        $st->execute([$uid]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($user) || $user['statut'] !== 'actif') {
            return false;
        }
        if ($user['role'] === 'admin') {
            return true;
        }
        $st = $pdo->prepare('SELECT 1 FROM acces a JOIN apps p ON p.id = a.app_id WHERE a.user_id = ? AND p.cle = ? LIMIT 1');
        $st->execute([$uid, RL_APP_KEY]);
        return (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('[EsportRL] contrôle d\'accès : ' . $e->getMessage());
        return false;
    }
}

function rl_require_access(): void
{
    require_login();
    if (!rl_user_allowed()) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Accès refusé</title>'
           . '<p style="font-family:system-ui;padding:2rem">Accès refusé à Rocket League. '
           . '<a href="/menu.php">← Portail</a></p>';
        exit;
    }
}
