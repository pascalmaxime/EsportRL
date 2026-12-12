<?php
/**
 * EsportRL — relais des logos d'équipe (cache 24 h).
 * Liste blanche stricte : uniquement https://liquipedia.net/commons/images/… (png, jpg, gif, webp).
 * Pas un proxy ouvert : l'hôte est fixe et le chemin est validé (rl_logo_path_ok).
 */
declare(strict_types=1);

require __DIR__ . '/inc/access.php';
rl_require_access();
session_write_close();   // libère la session : les logos se chargent en parallèle sans bloquer les pages
require __DIR__ . '/inc/data.php';

$img = rl_logo_get((string) ($_GET['p'] ?? ''));
if ($img === null) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $img['type']);
header('Content-Length: ' . (string) filesize($img['file']));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
readfile($img['file']);
