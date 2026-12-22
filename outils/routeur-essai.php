<?php
// Pour les essais : une adresse inconnue répond 404, comme chez o2switch.
// Sans ce routeur, « php -S » renvoie toute adresse inconnue vers le index.php le plus proche, et cache les erreurs d'adresse.
$c = $_SERVER['DOCUMENT_ROOT'] . rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (is_file($c) || is_file(rtrim($c, '/') . '/index.php') || is_file($c . '.php') || is_file($c . '.html')) {
    return false;
}
http_response_code(404);
echo '<!doctype html><title>404</title>Page introuvable';
