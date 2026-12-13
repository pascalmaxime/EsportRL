<?php
/**
 * BOUCHON du config.php du portail — DÉVELOPPEMENT LOCAL UNIQUEMENT.
 * Ne jamais copier sur le NUC : en prod, le module utilise le vrai config.php du portail.
 * Simule un administrateur connecté, sans base de données.
 */
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function require_login(): void
{
    $_SESSION['uid'] = $_SESSION['uid'] ?? 1;   // faux utilisateur n°1
}

/** Faux admin, local uniquement (nom propre au module : ne peut pas exister dans le vrai config.php). */
function rl_dev_is_admin(): bool
{
    return getenv('RL_DEV_DENY') !== '1';   // RL_DEV_DENY=1 ./dev/serve.sh → tester le refus d'accès
}

function db(): PDO
{
    throw new RuntimeException('Pas de base de données en local (bouchon dev/config.php).');
}

function csrf_field(): string
{
    $_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(16));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function csrf_check(): void
{
    if (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('CSRF invalide');
    }
}
