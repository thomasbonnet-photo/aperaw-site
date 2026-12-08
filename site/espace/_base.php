<?php
// Apé'RAW · espace membre : les outils communs (données, connexion, mails, mise en page).
// Les données vivent hors du site, dans le dossier aperaw-donnees (à côté de public_html).
declare(strict_types=1);
require_once dirname(__DIR__) . '/_agenda.php';

const COOKIE = 'aperaw_membre';
const DUREE = 60 * 60 * 24 * 60;      // on reste connecté 60 jours sur le même appareil
const ESSAIS_MAX = 8;                 // essais ratés par quart d'heure et par adresse
const EXPEDITEUR = 'contact@aperawangers.fr';
const VALIDITE_LIEN = 60 * 60 * 24 * 14;  // un lien d'invitation ou de mot de passe vaut 14 jours

const PRATIQUES = ['photo' => 'Photo', 'video' => 'Vidéo', 'les-deux' => 'Photo et vidéo'];
const NIVEAUX = ['amateur' => 'Amateur', 'pro' => 'Pro (j’en vis)', 'en-route' => 'Je me lance'];

// ---------- Petits outils ----------

function site_url(): string
{
    $e = getenv('APERAW_SITE');
    return $e ? $e : 'https://aperawangers.fr';
}

function fichier(string $nom): string
{
    return agenda_dossier_donnees() . '/' . $nom;
}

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

/** Lit, modifie et réécrit un fichier de données, sous verrou (deux personnes en même temps, pas de perte). */
function modifier_json(string $nom, callable $f)
{
    $dir = agenda_dossier_donnees();
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $verrou = fopen($dir . '/.verrou', 'c');
    flock($verrou, LOCK_EX);
    try {
        $d = lire_json(fichier($nom));
        $resultat = $f($d);
        ecrire_json(fichier($nom), $d);
        return $resultat;
    } finally {
        flock($verrou, LOCK_UN);
        fclose($verrou);
    }
}

function aller(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function champ(string $cle, int $max): string
{
    $v = str_replace(["\r", "\n", "\t", "\0"], ' ', (string) ($_POST[$cle] ?? ''));
    $v = trim((string) preg_replace('/\s+/u', ' ', $v));
    return mb_substr($v, 0, $max);
}

function texte_long(string $cle, int $max): string
{
    $v = str_replace(["\r", "\0"], '', (string) ($_POST[$cle] ?? ''));
    $v = trim((string) preg_replace("/\n{3,}/", "\n\n", $v));
    return mb_substr($v, 0, $max);
}

function date_valide(string $d): bool
{
    $x = DateTime::createFromFormat('!Y-m-d', $d);
    return $x !== false && $x->format('Y-m-d') === $d;
}

function date_courte(string $d): string
{
    if (!date_valide(substr($d, 0, 10))) {
        return '';
    }
    $x = new DateTime(substr($d, 0, 10));
    return ucfirst(AGENDA_JOURS_COURT[(int) $x->format('N')]) . ' ' . $x->format('j') . ' '
        . mb_strtolower(AGENDA_MOIS_COURT[(int) $x->format('n')]) . ' ' . $x->format('Y');
}

function date_simple(string $d): string
{
    if (!date_valide(substr($d, 0, 10))) {
        return '';
    }
    $x = new DateTime(substr($d, 0, 10));
    return ((int) $x->format('j') === 1 ? '1er' : $x->format('j')) . ' ' . AGENDA_MOIS[(int) $x->format('n')] . ' ' . $x->format('Y');
}

function nouvel_id(string $prefixe): string
{
    return $prefixe . bin2hex(random_bytes(6));
}

function reglages(): array
{
    return lire_json(fichier('reglages.json'));
}

function secret(): string
{
    $r = reglages();
    if (!empty($r['secret'])) {
        return (string) $r['secret'];
    }
    return (string) modifier_json('reglages.json', function (array &$d) {
        if (empty($d['secret'])) {
            $d['secret'] = bin2hex(random_bytes(32));
        }
        return $d['secret'];
    });
}

// ---------- Mails ----------

function envoyer_mail(string $a, string $sujet, string $texte): bool
{
    $texte .= "\n\n— Apé’RAW, l’apéro des passionnés d’image · " . site_url() . "\n";
    $journal = getenv('APERAW_JOURNAL_MAILS');  // pour les essais sur un ordinateur, sans serveur de mail
    if ($journal) {
        file_put_contents($journal, "À : $a\nSujet : $sujet\n\n$texte\n-----\n", FILE_APPEND);
        return true;
    }
    mb_internal_encoding('UTF-8');
    $entetes = [
        'From: Apé’RAW <' . EXPEDITEUR . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    return @mail($a, mb_encode_mimeheader($sujet, 'UTF-8'), $texte, implode("\r\n", $entetes), '-f' . EXPEDITEUR);
}

// ---------- Les membres ----------

function membres(): array
{
    return lire_json(fichier('membres.json'))['membres'] ?? [];
}

function membre(string $id): ?array
{
    foreach (membres() as $m) {
        if (($m['id'] ?? '') === $id) {
            return $m;
        }
    }
    return null;
}

function membre_par_email(string $email): ?array
{
    $email = mb_strtolower(trim($email));
    foreach (membres() as $m) {
        if (mb_strtolower((string) ($m['email'] ?? '')) === $email) {
            return $m;
        }
    }
    return null;
}

/** Modifie la liste des membres sous verrou. $f reçoit la liste (par référence). */
function modifier_membres(callable $f)
{
    return modifier_json('membres.json', function (array &$d) use ($f) {
        $liste = $d['membres'] ?? [];
        $r = $f($liste);
        $d['membres'] = array_values($liste);
        return $r;
    });
}

/** Applique $f au membre $id (par référence), sous verrou. */
function modifier_membre(string $id, callable $f)
{
    return modifier_membres(function (array &$liste) use ($id, $f) {
        foreach ($liste as $i => $m) {
            if (($m['id'] ?? '') === $id) {
                return $f($liste[$i]);
            }
        }
        return null;
    });
}

function nom_complet(array $m): string
{
    return trim(($m['prenom'] ?? '') . ' ' . ($m['nom'] ?? ''));
}

function est_bureau(?array $m): bool
{
    return $m !== null && ($m['role'] ?? '') === 'bureau' && ($m['statut'] ?? '') === 'actif';
}

function membres_du_bureau(): array
{
    return array_values(array_filter(membres(), 'est_bureau'));
}

function cotisation_a_jour(array $m): bool
{
    $jusqu = (string) ($m['adhesion']['jusqu_au'] ?? '');
    return $jusqu !== '' && $jusqu >= agenda_aujourdhui();
}

// ---------- Connexion ----------

function signature(array $m, string $quoi): string
{
    return hash_hmac('sha256', $quoi, secret() . ($m['sel'] ?? '') . ($m['hash'] ?? ''));
}

function moi(): ?array
{
    static $fait = false, $moi = null;
    if ($fait) {
        return $moi;
    }
    $fait = true;
    if (!preg_match('/^(m[a-f0-9]{12})\.(\d+)\.([a-f0-9]{64})$/', (string) ($_COOKIE[COOKIE] ?? ''), $x)) {
        return null;
    }
    $m = membre($x[1]);
    if ($m === null || ($m['statut'] ?? '') !== 'actif' || empty($m['hash']) || (int) $x[2] < time()) {
        return null;
    }
    if (!hash_equals(signature($m, 'connexion' . $x[1] . $x[2]), $x[3])) {
        return null;
    }
    $moi = $m;
    return $moi;
}

function connecter(array $m): void
{
    $fin = time() + DUREE;
    setcookie(COOKIE, $m['id'] . '.' . $fin . '.' . signature($m, 'connexion' . $m['id'] . $fin), [
        'expires' => $fin, 'path' => '/espace/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function deconnecter(): void
{
    setcookie(COOKIE, '', ['expires' => time() - 3600, 'path' => '/espace/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function jeton(): string
{
    $m = moi();
    return $m ? signature($m, 'formulaire' . (string) ($_COOKIE[COOKIE] ?? '')) : '';
}

function champ_jeton(): string
{
    return '<input type="hidden" name="jeton" value="' . h(jeton()) . '">';
}

function adresse_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '?');
}

function essais_recents(): array
{
    $limite = time() - 900;
    $tous = [];
    foreach (lire_json(fichier('essais.json')) as $cle => $liste) {
        $liste = array_values(array_filter((array) $liste, function ($t) use ($limite) {
            return (int) $t > $limite;
        }));
        if ($liste) {
            $tous[$cle] = $liste;
        }
    }
    return $tous;
}

function trop_d_essais(string $quoi, int $max = ESSAIS_MAX): bool
{
    return count(essais_recents()[$quoi . '|' . adresse_ip()] ?? []) >= $max;
}

function noter_essai(string $quoi): void
{
    $tous = essais_recents();
    $tous[$quoi . '|' . adresse_ip()][] = time();
    ecrire_json(fichier('essais.json'), $tous);
}

/** Un lien à usage unique (invitation ou nouveau mot de passe) : on ne garde que son empreinte. */
function creer_lien(string $id, string $type): string
{
    $brut = bin2hex(random_bytes(24));
    modifier_membre($id, function (array &$m) use ($brut, $type) {
        $m['lien'] = ['empreinte' => hash('sha256', $brut), 'expire' => time() + VALIDITE_LIEN, 'type' => $type];
    });
    return site_url() . '/espace/?p=mot-de-passe&id=' . rawurlencode($id) . '&t=' . $brut;
}

function lien_valide(?array $m, string $brut): bool
{
    $l = $m['lien'] ?? null;
    return $m !== null && is_array($l) && (int) ($l['expire'] ?? 0) > time()
        && $brut !== '' && hash_equals((string) $l['empreinte'], hash('sha256', $brut));
}

function nouveau_mot_de_passe(array &$m, string $mdp): void
{
    $m['hash'] = password_hash($mdp, PASSWORD_DEFAULT);
    $m['sel'] = bin2hex(random_bytes(16));  // change aussi la clé des autres appareils : ils devront se reconnecter
    unset($m['lien']);
}

function verifier_mdp(array &$erreurs): string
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

// ---------- Les rendez-vous, les inscriptions, les éditions ----------

function enregistrer_dates(array $dates): void
{
    $dir = agenda_dossier_donnees();
    $sauv = $dir . '/sauvegardes';
    if (!is_dir($sauv)) {
        mkdir($sauv, 0700, true);
    }
    $f = agenda_fichier();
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

function trouver(array $liste, string $id): ?int
{
    foreach ($liste as $i => $e) {
        if (($e['id'] ?? '') === $id) {
            return $i;
        }
    }
    return null;
}

function inscriptions(): array
{
    return lire_json(fichier('inscriptions.json'));
}

/** Les inscriptions se ferment le jour même à midi pour un apéro, à l'heure du début sinon. */
function inscription_fermee(array $e): bool
{
    if (($e['date'] ?? '') === '') {
        return false;
    }
    $limite = $e['type'] === 'apero' ? $e['date'] . ' 12:00' : $e['date'] . ' ' . (($e['heure'] ?? '') !== '' ? $e['heure'] : '00:00');
    $maintenant = getenv('APERAW_MAINTENANT') ?: date('Y-m-d H:i');
    return $maintenant >= $limite;
}

function libelle_inscription(array $e): string
{
    return $e['type'] === 'apero' ? 'Je présente mes images' : 'Je m’inscris';
}

/** Le numéro de chaque apéro, à partir d'un repère réglé par le bureau (« l'apéro du 9 décembre 2026 est le n° 59 »). */
function numeros_editions(array $dates): array
{
    $ref = reglages()['edition'] ?? null;
    if (!is_array($ref) || empty($ref['date']) || empty($ref['numero'])) {
        return [];
    }
    $aperos = array_values(array_filter($dates, function ($e) {
        return ($e['type'] ?? '') === 'apero' && ($e['date'] ?? '') !== '';
    }));
    usort($aperos, function ($a, $b) {
        return strcmp($a['date'], $b['date']);
    });
    $numeros = [];
    $ref_date = (string) $ref['date'];
    $n0 = (int) $ref['numero'];
    $apres = array_values(array_filter($aperos, function ($e) use ($ref_date) {
        return $e['date'] > $ref_date;
    }));
    $avant = array_reverse(array_values(array_filter($aperos, function ($e) use ($ref_date) {
        return $e['date'] < $ref_date;
    })));
    foreach ($aperos as $e) {
        if ($e['date'] === $ref_date) {
            $numeros[$e['id']] = $n0;
        }
    }
    foreach ($apres as $i => $e) {
        $numeros[$e['id']] = $n0 + $i + 1;
    }
    foreach ($avant as $i => $e) {
        $numeros[$e['id']] = $n0 - $i - 1;
    }
    return $numeros;
}

// ---------- La mise en page ----------

function bandeau(string $html, bool $erreur = false): string
{
    return '<div class="bandeau' . ($erreur ? ' erreur' : '') . '" role="' . ($erreur ? 'alert' : 'status') . '"><p>' . $html . '</p></div>';
}

function erreurs_html(array $erreurs): string
{
    return $erreurs ? bandeau(implode('<br>', array_map('h', $erreurs)), true) : '';
}

function page(string $titre, string $contenu, string $actif = ''): void
{
    $m = moi();
    $nav = '';
    if ($m) {
        $liens = ['accueil' => ['./', 'Accueil'], 'rendez-vous' => ['?p=rendez-vous', 'Rendez-vous'], 'annuaire' => ['?p=annuaire', 'Annuaire'], 'profil' => ['?p=profil', 'Mon profil']];
        if (est_bureau($m)) {
            $liens['membres'] = ['?p=membres', 'Membres'];
            $liens['dates'] = ['?p=dates', 'Dates'];
        }
        foreach ($liens as $k => [$url, $nom]) {
            $nav .= '<a href="' . $url . '"' . ($k === $actif ? ' aria-current="page"' : '') . '>' . $nom . '</a>';
        }
        $nav .= '<form method="post" action="/espace/" class="sortie"><input type="hidden" name="action" value="deconnexion">' . champ_jeton() . '<button type="submit" class="lien">Sortir</button></form>';
    } else {
        $nav = '<a href="' . h(agenda_lien('accueil')) . '">Le site</a>';
    }
    echo '<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . h($titre) . ' · Espace membre · Apé’RAW</title>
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
.page { max-width: 820px; margin: 0 auto; padding: 20px 20px 80px; }
.haut { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px 20px; padding-bottom: 16px; border-bottom: 2px solid #4A4642; margin-bottom: 28px; }
.marque { font-family: "Anton", Impact, sans-serif; font-size: 26px; text-transform: uppercase; text-decoration: none; }
.marque span { color: #E5484D; }
.haut nav { display: flex; gap: 6px 16px; align-items: center; flex-wrap: wrap; }
.mono, .haut nav a, .lien { font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; }
.haut nav a { text-decoration: none; padding: 6px 0; border-bottom: 2px solid transparent; }
.haut nav a[aria-current] { border-color: #E5484D; }
.lien { background: none; border: 0; color: #EFECE6; text-decoration: underline; cursor: pointer; padding: 0; }
.sortie { margin: 0; display: inline; }
h1 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 40px; line-height: 1.05; text-transform: uppercase; margin: 0 0 8px; }
h2 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 26px; text-transform: uppercase; margin: 40px 0 12px; }
.aide { color: #A39E96; margin: 0 0 20px; }
.bandeau { padding: 14px 16px; margin: 0 0 24px; border-left: 4px solid #C6E03A; background: #1F1D1B; }
.bandeau.erreur { border-color: #E5484D; }
.bandeau p { margin: 0; }
.carte { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; padding: 16px 0; border-bottom: 1px solid #4A4642; }
.carte .quoi { flex: 1 1 320px; min-width: 0; }
.carte .quand, .petit { font-family: "IBM Plex Mono", monospace; font-size: 14px; font-weight: 500; letter-spacing: 1px; color: #A39E96; }
.carte .titre { font-weight: 600; font-size: 19px; }
.tag { display: inline-block; font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; padding: 2px 8px; margin-right: 8px; color: #141312; vertical-align: 2px; background: #EFECE6; }
.tag.rouge { background: #E5484D; } .tag.vert { background: #C6E03A; } .tag.gris { background: #A39E96; }
.actions { display: flex; gap: 10px; flex-wrap: wrap; }
.bouton, button.bouton { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 10px 18px; border: 2px solid #EFECE6; background: transparent; color: #EFECE6; font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; text-decoration: none; cursor: pointer; }
.bouton.plein { background: #E5484D; border-color: #E5484D; color: #141312; font-family: "Anton", Impact, sans-serif; font-size: 20px; letter-spacing: 1px; }
.bouton.vert { background: #C6E03A; border-color: #C6E03A; color: #141312; }
.bouton.danger { border-color: #E5484D; color: #E5484D; }
form.champs { display: flex; flex-direction: column; gap: 18px; }
label, legend { display: block; font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 6px; color: #C9C4BB; }
fieldset { border: 0; padding: 0; margin: 0; }
input[type=text], input[type=email], input[type=tel], input[type=url], input[type=date], input[type=time], input[type=number], input[type=password], select, textarea { width: 100%; min-height: 48px; padding: 10px 12px; border: 2px solid #4A4642; background: #EFECE6; color: #141312; font: inherit; font-size: 17px; border-radius: 0; }
textarea { min-height: 110px; resize: vertical; }
input:focus, select:focus, textarea:focus, .bouton:focus, button:focus, a:focus { outline: 3px solid #C6E03A; outline-offset: 2px; }
.ligne { display: flex; gap: 14px; flex-wrap: wrap; }
.ligne > div { flex: 1 1 180px; }
.choix { display: flex; gap: 10px; flex-wrap: wrap; }
.choix label { display: inline-flex; align-items: center; gap: 8px; min-height: 48px; padding: 8px 14px; border: 2px solid #4A4642; color: #EFECE6; margin: 0; cursor: pointer; text-transform: none; letter-spacing: 0; font-family: "Inter", sans-serif; font-size: 17px; }
.choix input, .case input { width: 20px; height: 20px; accent-color: #E5484D; flex: none; }
.case { display: flex; gap: 10px; align-items: flex-start; text-transform: none; letter-spacing: 0; font-family: "Inter", sans-serif; font-size: 17px; color: #EFECE6; }
.note { color: #A39E96; font-size: 15px; margin: 6px 0 0; }
.boutons { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-top: 8px; }
details { margin-top: 32px; }
summary { cursor: pointer; font-family: "IBM Plex Mono", monospace; font-size: 14px; letter-spacing: 2px; text-transform: uppercase; }
.boite { margin-top: 28px; padding: 20px; border: 2px solid #4A4642; }
.boite h2 { margin-top: 0; }
.grille { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 16px; }
.fiche { padding: 18px; border: 2px solid #4A4642; }
.fiche .nom { font-weight: 600; font-size: 19px; }
.fiche p { margin: 6px 0 0; }
.chiffre { font-family: "Anton", Impact, sans-serif; font-size: 44px; line-height: 1; }
table { width: 100%; border-collapse: collapse; font-size: 16px; }
th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #4A4642; vertical-align: top; }
th { font-family: "IBM Plex Mono", monospace; font-size: 12px; letter-spacing: 2px; text-transform: uppercase; color: #A39E96; font-weight: 500; }
.pied { margin-top: 48px; color: #A39E96; font-size: 15px; }
.cache { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
</style>
</head>
<body>
<div class="page">
<header class="haut">
<a class="marque" href="/espace/">Apé’RAW <span>· membres</span></a>
<nav>' . $nav . '</nav>
</header>
' . $contenu . '
</div>
</body>
</html>';
    exit;
}
