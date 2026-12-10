<?php
// Apé'RAW · les formulaires du site (rejoindre, contact, lettre du mois).
// Chaque envoi part par mail au bureau. Rien n'est stocké sur le serveur.
declare(strict_types=1);
date_default_timezone_set('Europe/Paris');
require_once __DIR__ . '/_journal.php';

const DESTINATAIRE = 'aperawangers@gmail.com';
const COPIES       = ['thbphotographie@gmail.com'];  // en copie, demandé par Thomas le 8 déc. 2026
const EXPEDITEUR   = 'contact@aperawangers.fr';

function retour(string $page): void {
    header('Location: /' . $page, true, 303);
    exit;
}

function propre(string $cle, int $max): string {
    $v = trim((string)($_POST[$cle] ?? ''));
    $v = str_replace(["\r", "\0"], '', $v);
    return mb_substr($v, 0, $max);
}

function une_ligne(string $v): string {
    return trim(preg_replace('/\s+/u', ' ', $v) ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    retour('');
}

$type = propre('type', 20);
$page_merci = $type === 'rejoindre' ? 'bienvenue' : 'merci';

// Robots : le champ piège doit rester vide, et un humain met plus de 3 secondes.
if (propre('site_web', 200) !== '') {
    retour($page_merci);
}
$t = (int)propre('t', 20);
if ($t > 0 && (time() - $t) < 3) {
    retour($page_merci);
}

$lignes = [];
$repondre_a = '';

switch ($type) {
    case 'rejoindre':
        $prenom  = une_ligne(propre('prenom', 80));
        $contact = une_ligne(propre('contact', 120));
        $droit   = propre('droit', 5) === 'oui' ? 'oui' : (propre('droit', 5) === 'non' ? 'non' : '');
        $charte  = propre('charte', 5) === 'oui';
        if ($prenom === '' || $contact === '' || $droit === '' || !$charte) {
            retour('rejoindre');
        }
        $sujet = 'Nouveau membre WhatsApp : ' . $prenom;
        $lignes = [
            'Prénom : ' . $prenom,
            'E-mail ou téléphone : ' . $contact,
            'Photos pendant les soirées : ' . ($droit === 'oui' ? 'OUI, d’accord pour apparaître' : 'NON, ne veut pas apparaître'),
            'Charte : acceptée',
        ];
        if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $repondre_a = $contact;
        }
        break;

    case 'contact':
        $prenom  = une_ligne(propre('prenom', 80));
        $email   = une_ligne(propre('email', 120));
        $message = propre('message', 4000);
        if ($prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
            retour('contact');
        }
        $sujet = 'Message du site : ' . $prenom;
        $lignes = ['Prénom : ' . $prenom, 'E-mail : ' . $email, '', $message];
        $repondre_a = $email;
        break;

    case 'lettre':
        $email = une_ligne(propre('email', 120));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            retour('');
        }
        $sujet = 'Lettre du mois : nouvelle inscription';
        $lignes = ['E-mail à ajouter à la lettre du mois : ' . $email];
        $repondre_a = $email;
        break;

    default:
        retour('');
}

$lignes[] = '';
$lignes[] = '— Envoyé depuis aperawangers.fr le ' . date('d/m/Y à H:i');

$entetes = [
    'From: Site Apé’RAW <' . EXPEDITEUR . '>',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
];
if ($repondre_a !== '') {
    $entetes[] = 'Reply-To: ' . $repondre_a;
}

mb_internal_encoding('UTF-8');
foreach (array_merge([DESTINATAIRE], COPIES) as $a) {
    @mail(
        $a,
        mb_encode_mimeheader($sujet, 'UTF-8'),
        implode("\n", $lignes),
        implode("\r\n", $entetes),
        '-f' . EXPEDITEUR
    );
}

retour($page_merci);
