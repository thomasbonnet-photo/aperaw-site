<?php
// Apé'RAW · l'espace du bureau : les dates de l'agenda.
// Ce qu'on saisit ici apparaît tout de suite sur la page Agenda et en haut de l'accueil.
// Les données vivent hors du site (dossier aperaw-donnees, à côté de public_html) :
// une mise à jour du site ne les écrase jamais. Chaque modification garde une sauvegarde.
declare(strict_types=1);
require dirname(__DIR__) . '/_agenda.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

const COOKIE = 'aperaw_bureau';
const DUREE = 60 * 60 * 24 * 60;  // on reste connecté 60 jours sur le même appareil
const ESSAIS_MAX = 8;             // mots de passe ratés par quart d'heure et par adresse

$DOSSIER = agenda_dossier_donnees();
$F_ACCES = $DOSSIER . '/acces.json';
$F_CLE = $DOSSIER . '/premiere-fois.txt';
$F_ESSAIS = $DOSSIER . '/essais.json';

// ---------- Outils ----------

function lire_json(string $f): array
{
    if (!is_file($f)) {
        return [];
    }
    $d = json_decode((string) file_get_contents($f), true);
    return is_array($d) ? $d : [];
}

function ecrire_json(string $f, array $d): void
{
    $dir = dirname($f);
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $tmp = $f . '.' . bin2hex(random_bytes(4));
    file_put_contents($tmp, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod($tmp, 0600);
    rename($tmp, $f);
}

function https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function aller(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function champ(string $cle, int $max): string
{
    $v = str_replace(["\r", "\n", "\t", "\0"], ' ', (string) ($_POST[$cle] ?? ''));
    $v = trim((string) preg_replace('/\s+/u', ' ', $v));
    return mb_substr($v, 0, $max);
}

function date_valide(string $d): bool
{
    $x = DateTime::createFromFormat('!Y-m-d', $d);
    return $x !== false && $x->format('Y-m-d') === $d;
}

function date_courte(string $d): string
{
    $x = new DateTime($d);
    return ucfirst(AGENDA_JOURS_COURT[(int) $x->format('N')]) . ' ' . $x->format('j') . ' '
        . mb_strtolower(AGENDA_MOIS_COURT[(int) $x->format('n')]) . ' ' . $x->format('Y');
}

// ---------- Connexion ----------

function acces(): array
{
    global $F_ACCES;
    return lire_json($F_ACCES);
}

function signature(string $quoi): string
{
    $a = acces();
    return hash_hmac('sha256', $quoi, ($a['sel'] ?? '') . ($a['hash'] ?? ''));
}

function connecte(): bool
{
    $a = acces();
    if (empty($a['hash'])) {
        return false;
    }
    if (!preg_match('/^(\d+)\.([a-f0-9]{64})$/', (string) ($_COOKIE[COOKIE] ?? ''), $m)) {
        return false;
    }
    return (int) $m[1] > time() && hash_equals(signature('connexion' . $m[1]), $m[2]);
}

function ouvrir_session(): void
{
    $fin = time() + DUREE;
    setcookie(COOKIE, $fin . '.' . signature('connexion' . $fin), [
        'expires' => $fin, 'path' => '/espace/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function fermer_session(): void
{
    setcookie(COOKIE, '', [
        'expires' => time() - 3600, 'path' => '/espace/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function jeton(): string
{
    return signature('formulaire' . (string) ($_COOKIE[COOKIE] ?? ''));
}

function adresse_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '?');
}

function essais_recents(): array
{
    global $F_ESSAIS;
    $limite = time() - 900;
    $tous = [];
    foreach (lire_json($F_ESSAIS) as $ip => $liste) {
        $liste = array_values(array_filter((array) $liste, function ($t) use ($limite) {
            return (int) $t > $limite;
        }));
        if ($liste) {
            $tous[$ip] = $liste;
        }
    }
    return $tous;
}

function trop_d_essais(): bool
{
    return count(essais_recents()[adresse_ip()] ?? []) >= ESSAIS_MAX;
}

function noter_essai(): void
{
    global $F_ESSAIS;
    $tous = essais_recents();
    $tous[adresse_ip()][] = time();
    ecrire_json($F_ESSAIS, $tous);
}

// ---------- Les dates ----------

function enregistrer(array $dates): void
{
    global $DOSSIER;
    $f = agenda_fichier();
    $sauv = $DOSSIER . '/sauvegardes';
    if (!is_dir($sauv)) {
        mkdir($sauv, 0700, true);
    }
    if (is_file($f)) {
        copy($f, $sauv . '/dates-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(2)) . '.json');
        $liste = glob($sauv . '/dates-*.json') ?: [];
        sort($liste);
        while (count($liste) > 60) {
            unlink(array_shift($liste));
        }
    }
    ecrire_json($f, ['modifie' => date('c'), 'dates' => array_values($dates)]);
}

function trouver(array $dates, string $id): ?int
{
    foreach ($dates as $i => $e) {
        if (($e['id'] ?? '') === $id) {
            return $i;
        }
    }
    return null;
}

function lire_formulaire(array &$erreurs): array
{
    $type = (string) ($_POST['type'] ?? '');
    if (!isset(AGENDA_TYPES[$type])) {
        $erreurs[] = 'Choisis le type de rendez-vous.';
        $type = 'apero';
    }
    $e = [
        'id' => '',
        'type' => $type,
        'date' => champ('date', 10),
        'quand' => champ('quand', 40),
        'heure' => champ('heure', 5),
        'heure_fin' => champ('heure_fin', 5),
        'lieu' => champ('lieu', 80),
        'precision' => champ('precision', 80),
        'titre' => champ('titre', 90),
        'texte' => champ('texte', 500),
        'bouton' => (string) ($_POST['bouton'] ?? 'aucun'),
    ];
    if ($e['date'] !== '' && !date_valide($e['date'])) {
        $erreurs[] = 'La date n’est pas valide.';
    }
    foreach (['heure' => 'L’heure de début', 'heure_fin' => 'L’heure de fin'] as $k => $nom) {
        if ($e[$k] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $e[$k])) {
            $erreurs[] = $nom . ' n’est pas valide (exemple : 19:30).';
        }
    }
    if ($e['titre'] === '') {
        $erreurs[] = 'Il faut un titre.';
    }
    if (!isset(AGENDA_BOUTONS[$e['bouton']])) {
        $e['bouton'] = 'aucun';
    }
    if ($e['date'] === '') {
        if ($e['quand'] === '') {
            $e['quand'] = 'Date à venir';
        }
    } else {
        $e['quand'] = '';
    }
    return $e;
}

/** Le 2e mercredi du mois qui suit le dernier apéro saisi (pour pré-remplir). */
function prochain_mercredi_libre(array $dates): string
{
    $dernier = agenda_aujourdhui();
    foreach ($dates as $e) {
        if (($e['type'] ?? '') === 'apero' && ($e['date'] ?? '') > $dernier) {
            $dernier = $e['date'];
        }
    }
    if ($dernier === agenda_aujourdhui()) {
        return agenda_deuxieme_mercredi($dernier);
    }
    $d = new DateTime($dernier);
    $d->modify('first day of next month');
    return agenda_deuxieme_mercredi($d->format('Y-m-d'));
}

// ---------- Les pages ----------

function page(string $titre, string $contenu, bool $connecte = false): void
{
    $sortie = $connecte
        ? '<form method="post" action="/espace/" class="sortie"><input type="hidden" name="action" value="deconnexion"><input type="hidden" name="jeton" value="' . h(jeton()) . '"><button type="submit" class="lien">Se déconnecter</button></form>'
        : '';
    echo '<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . h($titre) . ' · Espace du bureau · Apé’RAW</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>
@font-face { font-family: "Anton"; font-weight: 400; font-display: swap; src: url("/polices/anton-latin-400-normal.woff2") format("woff2"); }
@font-face { font-family: "Inter"; font-weight: 400; font-display: swap; src: url("/polices/inter-latin-400-normal.woff2") format("woff2"); }
@font-face { font-family: "Inter"; font-weight: 600; font-display: swap; src: url("/polices/inter-latin-600-normal.woff2") format("woff2"); }
@font-face { font-family: "IBM Plex Mono"; font-weight: 500; font-display: swap; src: url("/polices/ibm-plex-mono-latin-500-normal.woff2") format("woff2"); }
*, *::before, *::after { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; }
body { margin: 0; background: #141312; color: #EFECE6; font-family: "Inter", system-ui, sans-serif; font-size: 17px; line-height: 1.5; }
a { color: #EFECE6; }
.page { max-width: 760px; margin: 0 auto; padding: 24px 20px 80px; }
.haut { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; padding-bottom: 20px; border-bottom: 2px solid #4A4642; margin-bottom: 28px; }
.marque { font-family: "Anton", Impact, sans-serif; font-size: 26px; text-transform: uppercase; text-decoration: none; }
.marque span { color: #E5484D; }
.haut nav { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
.mono, .haut nav a, .lien { font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; }
.lien { background: none; border: 0; color: #EFECE6; text-decoration: underline; cursor: pointer; padding: 0; }
.sortie { margin: 0; }
h1 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 40px; line-height: 1.05; text-transform: uppercase; margin: 0 0 8px; }
h2 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 26px; text-transform: uppercase; margin: 40px 0 12px; }
.aide { color: #A39E96; margin: 0 0 20px; }
.bandeau { padding: 14px 16px; margin: 0 0 24px; border-left: 4px solid #C6E03A; background: #1F1D1B; }
.bandeau.erreur { border-color: #E5484D; }
.bandeau p { margin: 0; }
.carte { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; padding: 16px 0; border-bottom: 1px solid #4A4642; }
.carte .quoi { flex: 1 1 320px; min-width: 0; }
.carte .quand { font-family: "IBM Plex Mono", monospace; font-size: 14px; font-weight: 500; letter-spacing: 1px; color: #A39E96; }
.carte .titre { font-weight: 600; font-size: 19px; }
.tag { display: inline-block; font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; padding: 2px 8px; margin-right: 8px; color: #141312; vertical-align: 2px; }
.actions { display: flex; gap: 10px; }
.bouton, button.bouton { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 10px 18px; border: 2px solid #EFECE6; background: transparent; color: #EFECE6; font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; text-decoration: none; cursor: pointer; }
.bouton.plein { background: #E5484D; border-color: #E5484D; color: #141312; font-family: "Anton", Impact, sans-serif; font-size: 20px; letter-spacing: 1px; }
.bouton.danger { border-color: #E5484D; color: #E5484D; }
.ajouter { margin: 8px 0 8px; }
form.champs { display: flex; flex-direction: column; gap: 18px; }
label, legend { display: block; font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 6px; color: #C9C4BB; }
fieldset { border: 0; padding: 0; margin: 0; }
input[type=text], input[type=date], input[type=time], input[type=password], select, textarea { width: 100%; min-height: 48px; padding: 10px 12px; border: 2px solid #4A4642; background: #EFECE6; color: #141312; font: inherit; font-size: 17px; border-radius: 0; }
textarea { min-height: 110px; resize: vertical; }
input:focus, select:focus, textarea:focus, .bouton:focus, button:focus { outline: 3px solid #C6E03A; outline-offset: 2px; }
.ligne { display: flex; gap: 14px; flex-wrap: wrap; }
.ligne > div { flex: 1 1 150px; }
.choix { display: flex; gap: 10px; flex-wrap: wrap; }
.choix label { display: inline-flex; align-items: center; gap: 8px; min-height: 48px; padding: 8px 14px; border: 2px solid #4A4642; color: #EFECE6; margin: 0; cursor: pointer; text-transform: none; letter-spacing: 0; font-family: "Inter", sans-serif; font-size: 17px; }
.choix input { width: 20px; height: 20px; accent-color: #E5484D; }
.note { color: #A39E96; font-size: 15px; margin: 6px 0 0; }
.boutons { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-top: 8px; }
details { margin-top: 32px; }
summary { cursor: pointer; font-family: "IBM Plex Mono", monospace; font-size: 14px; letter-spacing: 2px; text-transform: uppercase; }
.outil { margin-top: 40px; padding: 20px; border: 2px solid #4A4642; }
.outil h2 { margin-top: 0; }
.pied { margin-top: 48px; color: #A39E96; font-size: 15px; }
</style>
</head>
<body>
<div class="page">
<header class="haut">
<a class="marque" href="/espace/">Apé’RAW <span>· bureau</span></a>
<nav><a href="' . h(agenda_lien('agenda')) . '" target="_blank" rel="noopener">Voir l’agenda</a>' . $sortie . '</nav>
</header>
' . $contenu . '
</div>
</body>
</html>';
    exit;
}

function bandeau(string $texte, bool $erreur = false): string
{
    return '<div class="bandeau' . ($erreur ? ' erreur' : '') . '" role="' . ($erreur ? 'alert' : 'status') . '"><p>' . $texte . '</p></div>';
}

function erreurs_html(array $erreurs): string
{
    return $erreurs ? bandeau(implode('<br>', array_map('h', $erreurs)), true) : '';
}

function page_fermee(): void
{
    http_response_code(403);
    page('Fermé', '<h1>Espace du bureau</h1><p class="aide">Cet espace est réservé au bureau d’Apé’RAW.</p>');
}

function page_premiere(string $cle, array $erreurs): void
{
    page('Bienvenue', '<h1>Bienvenue dans l’espace du bureau</h1>
<p class="aide">Choisis le mot de passe que le bureau utilisera pour entrer ici. Au moins 10 caractères ; une petite phrase, c’est parfait. Ce lien ne servira qu’une fois.</p>
' . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="premiere">
<input type="hidden" name="cle" value="' . h($cle) . '">
<div><label for="mdp">Mot de passe du bureau</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required></div>
<div><label for="mdp2">Le même, encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div>
<div class="boutons"><button type="submit" class="bouton plein">Ouvrir l’espace</button></div>
</form>');
}

function page_connexion(string $erreur): void
{
    page('Connexion', '<h1>Espace du bureau</h1>
<p class="aide">Les dates de l’agenda. Ce que tu saisis ici est en ligne tout de suite.</p>
' . ($erreur !== '' ? bandeau(h($erreur), true) : '') . '
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="connexion">
<input type="text" name="identifiant" value="bureau" autocomplete="username" hidden>
<div><label for="mdp">Mot de passe du bureau</label><input type="password" id="mdp" name="mdp" autocomplete="current-password" required autofocus></div>
<div class="boutons"><button type="submit" class="bouton plein">Entrer</button></div>
</form>');
}

function carte_html(array $e): string
{
    $couleur = AGENDA_COULEURS[$e['type']] ?? '#EFECE6';
    $quand = ($e['date'] ?? '') !== ''
        ? date_courte($e['date']) . (agenda_horaire($e) !== '' ? ' · ' . agenda_horaire($e) : '')
        : agenda_typo((string) (($e['quand'] ?? '') ?: 'Date à venir'));
    $id = rawurlencode((string) $e['id']);
    return '<div class="carte"><div class="quoi"><div class="quand">' . h($quand) . '</div>'
        . '<div class="titre"><span class="tag" style="background: ' . $couleur . '">' . h(AGENDA_TYPES[$e['type']] ?? '') . '</span>' . h(agenda_typo((string) $e['titre'])) . '</div></div>'
        . '<div class="actions"><a class="bouton" href="?modifier=' . $id . '">Modifier</a><a class="bouton danger" href="?supprimer=' . $id . '">Retirer</a></div></div>';
}

function page_liste(array $dates, string $flash): void
{
    [$a_venir, $sans_date] = agenda_a_venir($dates);
    $auj = agenda_aujourdhui();
    $passees = array_values(array_filter($dates, function ($e) use ($auj) {
        return ($e['date'] ?? '') !== '' && $e['date'] < $auj;
    }));
    usort($passees, function ($a, $b) {
        return strcmp((string) $b['date'], (string) $a['date']);
    });
    $html = $flash . '<h1>Les dates</h1>
<p class="aide">Ce que tu saisis ici est en ligne tout de suite, sur la page Agenda et en haut de l’accueil. Une date passée disparaît toute seule du site le lendemain.</p>
<p class="ajouter"><a class="bouton plein" href="?ajouter">＋ Ajouter une date</a></p>
<h2>À venir</h2>';
    if (!$a_venir) {
        $html .= '<p class="aide">Aucune date saisie. En attendant, l’accueil annonce tout seul le prochain 2<sup>e</sup> mercredi du mois.</p>';
    }
    foreach ($a_venir as $e) {
        $html .= carte_html($e);
    }
    if ($sans_date) {
        $html .= '<h2>Sans date</h2><p class="aide">Affichés à la fin de l’agenda, avec « Date à venir » ou le texte de ton choix.</p>';
        foreach ($sans_date as $e) {
            $html .= carte_html($e);
        }
    }
    $mois = '';
    foreach ([3, 6, 12] as $n) {
        $mois .= '<option value="' . $n . '"' . ($n === 6 ? ' selected' : '') . '>les ' . $n . ' prochains mois</option>';
    }
    $html .= '<div class="outil"><h2>Les apéros du 2<sup>e</sup> mercredi</h2>
<p class="aide">Ajoute d’un coup les apéros (19 h 30, WeForge), sans doublon. Tu pourras ensuite modifier ou retirer une date, pour l’été par exemple.</p>
<form method="post" action="/espace/" class="ligne">
<input type="hidden" name="action" value="mercredis"><input type="hidden" name="jeton" value="' . h(jeton()) . '">
<div><label for="mois">Pour</label><select id="mois" name="mois">' . $mois . '</select></div>
<div style="align-self: flex-end"><button type="submit" class="bouton">Ajouter les apéros</button></div>
</form></div>';
    if ($passees) {
        $html .= '<details><summary>Dates passées (' . count($passees) . ')</summary>';
        foreach (array_slice($passees, 0, 24) as $e) {
            $html .= carte_html($e);
        }
        $html .= '</details>';
    }
    $modif = lire_json(agenda_fichier())['modifie'] ?? '';
    $html .= '<p class="pied">' . ($modif !== '' ? 'Dernière modification : ' . h(date_courte(substr($modif, 0, 10))) . ' à ' . h(agenda_heure(substr($modif, 11, 5))) . '. ' : '')
        . 'Chaque modification garde une sauvegarde. <a href="?motdepasse">Changer le mot de passe</a></p>';
    page('Les dates', $html, true);
}

function page_formulaire(array $e, array $erreurs, bool $nouveau): void
{
    $types = '';
    foreach (AGENDA_TYPES as $k => $nom) {
        $types .= '<label><input type="radio" name="type" value="' . $k . '"' . ($e['type'] === $k ? ' checked' : '') . '> ' . h($nom) . '</label>';
    }
    $boutons = '';
    foreach (AGENDA_BOUTONS as $k => [$libelle, $vers]) {
        $nom = $libelle === '' ? 'Pas de bouton' : '« ' . $libelle . ' » (vers la page ' . ($vers === 'premiere-fois' ? 'Ta première fois' : ($vers === 'contact' ? 'Contact' : $vers)) . ')';
        $boutons .= '<option value="' . $k . '"' . ($e['bouton'] === $k ? ' selected' : '') . '>' . h($nom) . '</option>';
    }
    $v = function ($k) use ($e) {
        return h((string) ($e[$k] ?? ''));
    };
    $html = '<p><a href="/espace/" class="mono">← Les dates</a></p>
<h1>' . ($nouveau ? 'Ajouter une date' : 'Modifier') . '</h1>
' . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs" id="formulaire">
<input type="hidden" name="action" value="' . ($nouveau ? 'ajouter' : 'modifier') . '">
<input type="hidden" name="id" value="' . $v('id') . '">
<input type="hidden" name="jeton" value="' . h(jeton()) . '">
<fieldset><legend>Type</legend><div class="choix">' . $types . '</div></fieldset>
<div class="ligne">
<div><label for="date">Date</label><input type="date" id="date" name="date" value="' . $v('date') . '"><p class="note">Laisse vide si la date n’est pas encore fixée.</p></div>
<div><label for="quand">Sans date, afficher</label><input type="text" id="quand" name="quand" value="' . $v('quand') . '" placeholder="Date à venir" maxlength="40"></div>
</div>
<div class="ligne">
<div><label for="heure">Début</label><input type="time" id="heure" name="heure" value="' . $v('heure') . '"></div>
<div><label for="heure_fin">Fin (si utile)</label><input type="time" id="heure_fin" name="heure_fin" value="' . $v('heure_fin') . '"></div>
</div>
<div class="ligne">
<div><label for="lieu">Lieu</label><input type="text" id="lieu" name="lieu" value="' . $v('lieu') . '" placeholder="WeForge" maxlength="80"></div>
<div><label for="precision">Précision</label><input type="text" id="precision" name="precision" value="' . $v('precision') . '" placeholder="6 à 8 personnes" maxlength="80"></div>
</div>
<div><label for="titre">Titre</label><input type="text" id="titre" name="titre" value="' . $v('titre') . '" required maxlength="90"></div>
<div><label for="texte">Texte</label><textarea id="texte" name="texte" maxlength="500">' . $v('texte') . '</textarea><p class="note">Une ou deux phrases. Le prix, le nombre de places, comment réserver.</p></div>
<div><label for="bouton">Bouton</label><select id="bouton" name="bouton">' . $boutons . '</select></div>
<div class="boutons"><button type="submit" class="bouton plein">' . ($nouveau ? 'Ajouter' : 'Enregistrer') . '</button><a class="bouton" href="/espace/">Annuler</a></div>
</form>';
    if ($nouveau) {
        $defauts = [
            'apero' => ['heure' => '19:30', 'heure_fin' => '', 'lieu' => 'WeForge', 'precision' => '', 'titre' => 'Apé’RAW', 'texte' => 'Gratuit, ouvert à tous.', 'bouton' => 'premiere'],
            'petit' => ['heure' => '', 'heure_fin' => '', 'lieu' => '', 'precision' => '', 'titre' => '', 'texte' => '', 'bouton' => 'partant'],
            'workshop' => ['heure' => '', 'heure_fin' => '', 'lieu' => 'Angers', 'precision' => '', 'titre' => '', 'texte' => '', 'bouton' => 'reserver'],
        ];
        $html .= '<script>
(function () {
  var defauts = ' . json_encode($defauts, JSON_UNESCAPED_UNICODE) . ';
  var f = document.getElementById("formulaire");
  var touches = {};
  Object.keys(defauts.apero).forEach(function (k) {
    var c = f.elements[k];
    if (c) c.addEventListener("input", function () { touches[k] = true; });
  });
  f.querySelectorAll("input[name=type]").forEach(function (r) {
    r.addEventListener("change", function () {
      var d = defauts[r.value];
      Object.keys(d).forEach(function (k) { if (!touches[k] && f.elements[k]) f.elements[k].value = d[k]; });
    });
  });
})();
</script>';
    }
    page($nouveau ? 'Ajouter une date' : 'Modifier', $html, true);
}

function page_retirer(array $e): void
{
    page('Retirer', '<p><a href="/espace/" class="mono">← Les dates</a></p>
<h1>Retirer cette date ?</h1>
' . carte_html($e) . '
<p class="aide" style="margin-top: 20px">Elle disparaît du site tout de suite. Une sauvegarde est gardée.</p>
<form method="post" action="/espace/" class="boutons">
<input type="hidden" name="action" value="retirer"><input type="hidden" name="id" value="' . h((string) $e['id']) . '"><input type="hidden" name="jeton" value="' . h(jeton()) . '">
<button type="submit" class="bouton plein">Oui, retirer</button><a class="bouton" href="/espace/">Non, garder</a>
</form>', true);
}

function page_mot_de_passe(array $erreurs): void
{
    page('Mot de passe', '<p><a href="/espace/" class="mono">← Les dates</a></p>
<h1>Changer le mot de passe</h1>
<p class="aide">Les autres appareils connectés devront entrer le nouveau.</p>
' . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="motdepasse"><input type="hidden" name="jeton" value="' . h(jeton()) . '">
<input type="text" name="identifiant" value="bureau" autocomplete="username" hidden>
<div><label for="actuel">Mot de passe actuel</label><input type="password" id="actuel" name="actuel" autocomplete="current-password" required></div>
<div><label for="mdp">Nouveau mot de passe</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required></div>
<div><label for="mdp2">Le même, encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div>
<div class="boutons"><button type="submit" class="bouton plein">Changer</button></div>
</form>', true);
}

function verifier_nouveau_mdp(array &$erreurs): string
{
    $m1 = (string) ($_POST['mdp'] ?? '');
    $m2 = (string) ($_POST['mdp2'] ?? '');
    if (mb_strlen($m1) < 10) {
        $erreurs[] = 'Le mot de passe doit faire au moins 10 caractères.';
    } elseif ($m1 !== $m2) {
        $erreurs[] = 'Les deux mots de passe ne sont pas identiques.';
    }
    return $m1;
}

function nouvel_acces(string $mdp): array
{
    return ['hash' => password_hash($mdp, PASSWORD_DEFAULT), 'sel' => bin2hex(random_bytes(32)), 'modifie' => date('c')];
}

// ---------- Aiguillage ----------

$methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_POST['action'] ?? '');
$acces = acces();

// 1. Pas encore de mot de passe : seul le lien unique permet de le choisir.
if (empty($acces['hash'])) {
    $attendue = is_file($F_CLE) ? trim((string) file_get_contents($F_CLE)) : '';
    $cle = (string) ($_POST['cle'] ?? $_GET['cle'] ?? '');
    if (strlen($attendue) < 20 || !hash_equals($attendue, $cle)) {
        page_fermee();
    }
    $erreurs = [];
    if ($methode === 'POST' && $action === 'premiere') {
        $mdp = verifier_nouveau_mdp($erreurs);
        if (!$erreurs) {
            ecrire_json($F_ACCES, nouvel_acces($mdp));
            unlink($F_CLE);
            ouvrir_session();
            aller('/espace/?ok=bienvenue');
        }
    }
    page_premiere($cle, $erreurs);
}

// 2. Pas connecté : le mot de passe.
if (!connecte()) {
    $erreur = '';
    if ($methode === 'POST' && $action === 'connexion') {
        if (trop_d_essais()) {
            $erreur = 'Trop d’essais. Réessaie dans un quart d’heure.';
        } elseif (password_verify((string) ($_POST['mdp'] ?? ''), (string) $acces['hash'])) {
            ouvrir_session();
            aller('/espace/');
        } else {
            noter_essai();
            sleep(1);
            $erreur = 'Ce n’est pas le bon mot de passe.';
        }
    }
    page_connexion($erreur);
}

// 3. Connecté.
$dates = agenda_toutes();

if ($methode === 'POST') {
    if (!hash_equals(jeton(), (string) ($_POST['jeton'] ?? ''))) {
        page('Page expirée', bandeau('La page a expiré. <a href="/espace/">Recharge-la</a> et recommence.', true), true);
    }
    switch ($action) {
        case 'deconnexion':
            fermer_session();
            aller('/espace/');
            break;

        case 'ajouter':
        case 'modifier':
            $erreurs = [];
            $e = lire_formulaire($erreurs);
            $id = champ('id', 40);
            $i = $action === 'modifier' ? trouver($dates, $id) : null;
            if ($action === 'modifier' && $i === null) {
                aller('/espace/?ok=introuvable');
            }
            $e['id'] = $action === 'modifier' ? $id : bin2hex(random_bytes(5));
            if ($erreurs) {
                page_formulaire($e, $erreurs, $action === 'ajouter');
            }
            if ($i === null) {
                $dates[] = $e;
            } else {
                $dates[$i] = $e;
            }
            enregistrer($dates);
            $passe = $e['date'] !== '' && $e['date'] < agenda_aujourdhui();
            aller('/espace/?ok=' . ($passe ? 'passe' : ($action === 'ajouter' ? 'ajoute' : 'modifie')));
            break;

        case 'retirer':
            $i = trouver($dates, champ('id', 40));
            if ($i !== null) {
                array_splice($dates, $i, 1);
                enregistrer($dates);
            }
            aller('/espace/?ok=retire');
            break;

        case 'mercredis':
            $mois = (int) ($_POST['mois'] ?? 6);
            $mois = in_array($mois, [3, 6, 12], true) ? $mois : 6;
            $deja = [];
            foreach ($dates as $e) {
                if (($e['type'] ?? '') === 'apero') {
                    $deja[$e['date'] ?? ''] = true;
                }
            }
            $auj = agenda_aujourdhui();
            $d = new DateTime(substr($auj, 0, 7) . '-01');
            $ajoutes = 0;
            for ($k = 0; $k < $mois; $k++) {
                $jour = agenda_deuxieme_mercredi($d->format('Y-m-d'));
                if ($jour >= $auj && substr($jour, 0, 7) === $d->format('Y-m') && empty($deja[$jour])) {
                    $nouveau = agenda_apero_par_defaut($jour);
                    $nouveau['id'] = bin2hex(random_bytes(5));
                    $dates[] = $nouveau;
                    $ajoutes++;
                }
                $d->modify('first day of next month');
            }
            if ($ajoutes) {
                enregistrer($dates);
            }
            aller('/espace/?ok=mercredis&n=' . $ajoutes);
            break;

        case 'motdepasse':
            $erreurs = [];
            if (!password_verify((string) ($_POST['actuel'] ?? ''), (string) $acces['hash'])) {
                $erreurs[] = 'Le mot de passe actuel n’est pas le bon.';
            }
            $mdp = verifier_nouveau_mdp($erreurs);
            if ($erreurs) {
                page_mot_de_passe($erreurs);
            }
            ecrire_json($F_ACCES, nouvel_acces($mdp));
            ouvrir_session();
            aller('/espace/?ok=mdp');
            break;
    }
    aller('/espace/');
}

if (isset($_GET['ajouter'])) {
    $e = agenda_apero_par_defaut(prochain_mercredi_libre($dates));
    $e['id'] = '';
    page_formulaire($e, [], true);
}
if (isset($_GET['modifier'])) {
    $i = trouver($dates, (string) $_GET['modifier']);
    if ($i === null) {
        aller('/espace/?ok=introuvable');
    }
    $e = $dates[$i] + ['quand' => '', 'heure' => '', 'heure_fin' => '', 'lieu' => '', 'precision' => '', 'texte' => '', 'bouton' => 'aucun'];
    page_formulaire($e, [], false);
}
if (isset($_GET['supprimer'])) {
    $i = trouver($dates, (string) $_GET['supprimer']);
    if ($i === null) {
        aller('/espace/?ok=introuvable');
    }
    page_retirer($dates[$i]);
}
if (isset($_GET['motdepasse'])) {
    page_mot_de_passe([]);
}

$messages = [
    'bienvenue' => 'C’est ouvert. Tu restes connecté 60 jours sur cet appareil.',
    'ajoute' => 'C’est ajouté, et déjà en ligne.',
    'modifie' => 'C’est enregistré, et déjà en ligne.',
    'retire' => 'C’est retiré du site.',
    'passe' => 'C’est enregistré, mais cette date est passée : elle n’apparaît pas sur le site.',
    'mdp' => 'Le mot de passe est changé.',
    'introuvable' => 'Cette date n’existe plus.',
];
$ok = (string) ($_GET['ok'] ?? '');
$flash = '';
if ($ok === 'mercredis') {
    $n = (int) ($_GET['n'] ?? 0);
    $flash = bandeau($n === 0 ? 'Rien à ajouter : ces apéros sont déjà là.' : ($n === 1 ? '1 apéro ajouté.' : $n . ' apéros ajoutés.'));
} elseif (isset($messages[$ok])) {
    $flash = bandeau(h($messages[$ok]), $ok === 'introuvable' || $ok === 'passe');
}
page_liste($dates, $flash);
