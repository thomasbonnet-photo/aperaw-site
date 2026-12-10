<?php
// Apé'RAW · la santé du site (https://aperawangers.fr/sante).
// Lue toutes les 15 minutes par la surveillance (GitHub). Répond « ok », ou le nom des contrôles qui coincent.
// Elle ne montre jamais de données, de chemins ni de versions : seulement ok / pas ok.
declare(strict_types=1);
require __DIR__ . '/_agenda.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$controles = [];

// Le dossier des données existe et accepte d'écrire (membres, dates, images).
$dossier = agenda_dossier_donnees();
$essai = $dossier . '/.sante-' . bin2hex(random_bytes(4));
$controles['donnees'] = is_dir($dossier) && @file_put_contents($essai, 'ok') === 2 && @unlink($essai);

// Les fichiers de données se lisent (un fichier abîmé casserait l'espace membre).
$lisibles = true;
foreach (['membres.json', 'dates.json', 'reglages.json', 'inscriptions.json', 'reunions.json', 'documents.json'] as $f) {
    $c = $dossier . '/' . $f;
    if (is_file($c) && !is_array(json_decode((string) file_get_contents($c), true))) {
        $lisibles = false;
    }
}
$controles['fichiers'] = $lisibles;

// L'agenda trouve ses dates.
$controles['agenda'] = count(agenda_toutes()) > 0;

// Ce qu'il faut à PHP : les images (GD), les zip du bureau, l'envoi des mails.
$controles['images'] = function_exists('imagecreatefromstring') && function_exists('imagejpeg');
$controles['zip'] = class_exists('ZipArchive');
$controles['mails'] = function_exists('mail');

// De la place sur le disque (au moins 500 Mo), quand le serveur sait le dire.
$libre = function_exists('disk_free_space') ? @disk_free_space($dossier) : false;
$controles['disque'] = $libre === false || $libre > 500 * 1024 * 1024;

// Aucune page n'a planté dans la dernière heure.
$erreurs_heure = function_exists('journal_recentes') ? count(journal_recentes(1)) : 0;
$erreurs_jour = function_exists('journal_recentes') ? count(journal_recentes(24)) : 0;
$controles['erreurs'] = $erreurs_heure === 0;

$problemes = array_keys(array_filter($controles, function ($ok) {
    return !$ok;
}));
http_response_code($problemes ? 503 : 200);
echo json_encode([
    'etat' => $problemes ? 'probleme' : 'ok',
    'problemes' => $problemes,
    'erreurs_24h' => $erreurs_jour,
    'heure' => date('c'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
