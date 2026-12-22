<?php
// Apé'RAW · espace membre : les outils communs (données, connexion, mails, images, mise en page).
// Les données vivent hors du site, dans le dossier aperaw-donnees (à côté de public_html).
declare(strict_types=1);
require_once dirname(__DIR__) . '/_agenda.php';

const COOKIE = 'aperaw_membre';
const INACTIVITE = 2 * 3600;              // déconnecté après 2 heures sans rien faire dans l'espace
const DUREE_MAX = 12 * 3600;              // et dans tous les cas 12 heures après la connexion
const ESSAIS_MAX = 8;                     // essais ratés par quart d'heure et par adresse
const EXPEDITEUR = 'contact@aperawangers.fr';
const VALIDITE_LIEN = 60 * 60 * 24 * 14;  // un lien d'invitation ou de mot de passe vaut 14 jours
const PARTAGE_MAX = 5;                    // images par personne et par apéro, sans lien entre elles
const PRESENTATEURS_MAX = 4;             // personnes qui présentent leur travail par apéro (les photos de soirée ne comptent pas)
const PARTAGE_SERIE_MAX = 20;             // ou une série annoncée, avec un titre
const PARTAGE_GARDE_JOURS = 30;           // les images partagées sont effacées un mois après l'apéro
const MOTIF_PARTAGE = '/^(m[a-f0-9]{12})-[a-f0-9]{8}\.(jpg|png|webp)$/';  // une image partagée : l'original, tel qu'envoyé
const TYPES_IMAGES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
const FONCTIONS = [                       // la fonction de chaque membre du bureau, affichée partout
    'president' => 'Président', 'presidente' => 'Présidente',
    'vice-president' => 'Vice-président', 'vice-presidente' => 'Vice-présidente',
    'tresorier' => 'Trésorier', 'tresoriere' => 'Trésorière',
    'secretaire' => 'Secrétaire',
];
const NIVEAUX_RETOUR = [                  // comme sur l'écran des soirées
    '1' => ['Je montre, c’est tout.', 'On regarde, on applaudit, pas de commentaire.'],
    '2' => ['Dites-moi ce qui marche.', 'Que du positif.'],
    '3' => ['Allez-y franchement.', 'Ce qui marche, et ce qui peut se creuser.'],
];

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

function creer_dossier(string $dir): void
{
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
}

function ecrire_json(string $f, array $d): void
{
    creer_dossier(dirname($f));
    $tmp = $f . '.' . bin2hex(random_bytes(4));
    file_put_contents($tmp, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod($tmp, 0600);
    rename($tmp, $f);
}

/** Lit, modifie et réécrit un fichier de données, sous verrou (deux personnes en même temps, pas de perte). */
function modifier_json(string $nom, callable $f)
{
    $dir = agenda_dossier_donnees();
    creer_dossier($dir);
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

function supprimer_dossier(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $c = $dir . '/' . $f;
        is_dir($c) ? supprimer_dossier($c) : unlink($c);
    }
    rmdir($dir);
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

function maintenant(): string
{
    $e = getenv('APERAW_MAINTENANT');
    return $e ? $e : date('Y-m-d H:i');
}

// ---------- Mails ----------

function envoyer_mail(string $a, string $sujet, string $texte, string $repondre_a = ''): bool
{
    $texte .= "\n\n— Apé’RAW, l’apéro des passionnés d’image · " . site_url() . "\n";
    $journal = getenv('APERAW_JOURNAL_MAILS');  // pour les essais sur un ordinateur, sans serveur de mail
    if ($journal) {
        file_put_contents($journal, "À : $a\nSujet : $sujet\n" . ($repondre_a !== '' ? "Répondre à : $repondre_a\n" : '') . "\n$texte\n-----\n", FILE_APPEND);
        return true;
    }
    mb_internal_encoding('UTF-8');
    $entetes = [
        'From: Apé’RAW <' . EXPEDITEUR . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if ($repondre_a !== '' && filter_var($repondre_a, FILTER_VALIDATE_EMAIL)) {
        $entetes[] = 'Reply-To: ' . $repondre_a;
    }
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

function membres_actifs(): array
{
    $liste = array_values(array_filter(membres(), function ($m) {
        return ($m['statut'] ?? '') === 'actif' && ($m['role'] ?? '') !== 'participant';
    }));
    usort($liste, function ($a, $b) {
        return strcmp(mb_strtolower(nom_complet($a)), mb_strtolower(nom_complet($b)));
    });
    return $liste;
}

function membres_du_bureau(): array
{
    return array_values(array_filter(membres(), 'est_bureau'));
}

function demandes_en_attente(): array
{
    return array_values(array_filter(membres(), function ($m) {
        return ($m['statut'] ?? '') === 'candidat';
    }));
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

/** Vrai si la personne avait une session, finie faute d'activité : on le lui dit sur la page de connexion. */
function session_expiree(?bool $valeur = null): bool
{
    static $expiree = false;
    if ($valeur !== null) {
        $expiree = $valeur;
    }
    return $expiree;
}

/**
 * Le membre connecté. Le cookie porte l'heure de connexion et celle de la dernière activité, signées :
 * il ne vaut plus rien après INACTIVITE sans activité, ni DUREE_MAX après la connexion.
 * C'est un cookie de session : il disparaît aussi quand on ferme le navigateur.
 */
function moi(): ?array
{
    static $fait = false, $moi = null;
    if ($fait) {
        return $moi;
    }
    $fait = true;
    if (!preg_match('/^(m[a-f0-9]{12})\.(\d+)\.(\d+)\.([a-f0-9]{64})$/', (string) ($_COOKIE[COOKIE] ?? ''), $x)) {
        return null;
    }
    $m = membre($x[1]);
    if ($m === null || ($m['statut'] ?? '') !== 'actif' || empty($m['hash'])) {
        return null;
    }
    [$debut, $vu] = [(int) $x[2], (int) $x[3]];
    if (!hash_equals(signature($m, 'connexion' . $x[1] . '.' . $debut . '.' . $vu), $x[4])) {
        return null;
    }
    $maintenant = time();
    if ($maintenant - $vu > INACTIVITE || $maintenant - $debut > DUREE_MAX) {
        session_expiree(true);
        deconnecter();
        return null;
    }
    if ($maintenant - $vu > 60 && !headers_sent()) {
        poser_cookie($m, $debut, $maintenant);
    }
    $moi = $m + ['_debut' => $debut];
    return $moi;
}

function poser_cookie(array $m, int $debut, int $vu): void
{
    setcookie(COOKIE, $m['id'] . '.' . $debut . '.' . $vu . '.' . signature($m, 'connexion' . $m['id'] . '.' . $debut . '.' . $vu), [
        'path' => '/espace/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function connecter(array $m): void
{
    poser_cookie($m, time(), time());
}

function deconnecter(): void
{
    setcookie(COOKIE, '', ['expires' => time() - 3600, 'path' => '/espace/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** La page où revenir après la connexion (« p=partages », « p=membre&id=… »), ou '' si elle n'est pas sûre. */
function retour_sur(string $q): string
{
    if (!preg_match('/^p=([a-z-]{1,30})(&(id|e)=[A-Za-z0-9-]{1,60})*$/', $q, $x)) {
        return '';
    }
    return in_array($x[1], ['image', 'oubli', 'candidature', 'mot-de-passe', 'zip', 'photo-recue', 'zip-recues'], true) ? '' : $q;
}

function jeton(): string
{
    $m = moi();
    return $m ? signature($m, 'formulaire' . $m['id'] . '.' . $m['_debut']) : '';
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

// ---------- Les images (photos de profil, partage de l'apéro) ----------

/** Note au journal un envoi refusé (niveau INFO : pas d'alerte, mais une trace pour comprendre). */
function journal_noter_si_possible(string $message): void
{
    if (function_exists('journal_noter')) {
        journal_noter($message, 'INFO');
    }
}

/** En octets, la limite de mémoire de PHP (-1 : sans limite). */
function limite_memoire(): int
{
    $v = trim((string) ini_get('memory_limit'));
    if ($v === '' || $v === '-1') {
        return -1;
    }
    $n = (int) $v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        // continue
        case 'm': $n *= 1024;
        // continue
        case 'k': $n *= 1024;
    }
    return $n;
}

/** Vrai si PHP a (ou obtient) assez de mémoire pour ouvrir puis retourner une image de $w x $h pixels. */
function memoire_pour_image(int $w, int $h, int $poids): bool
{
    $besoin = memory_get_usage() + $poids + $w * $h * 10 + 48 * 1024 * 1024;
    $limite = limite_memoire();
    if ($limite === -1 || $limite >= $besoin) {
        return true;
    }
    $mo = (int) ceil($besoin / 1048576 / 64) * 64;
    @ini_set('memory_limit', min($mo, 1024) . 'M');
    $limite = limite_memoire();
    return $limite === -1 || $limite >= $besoin;
}

/** Ouvre une image envoyée (JPG, PNG ou WebP), remise à l'endroit. */
function ouvrir_image_envoyee(array $f, string &$erreur)
{
    if ((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $erreur = (int) ($f['error'] ?? 0) === UPLOAD_ERR_NO_FILE ? 'Choisis une image.' : 'L’image n’est pas arrivée en entier. Réessaie.';
        return null;
    }
    if ((int) $f['size'] > 40 * 1024 * 1024) {
        $erreur = 'Cette image est trop lourde (40 Mo au plus).';
        return null;
    }
    $info = @getimagesize((string) $f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        $erreur = 'Ce fichier n’est pas une image JPG, PNG ou WebP.';
        return null;
    }
    if ($info[0] * $info[1] > 80000000) {
        $erreur = 'Cette image est trop grande.';
        return null;
    }
    // Ouvrir une image prend environ 5 octets par pixel, et autant encore pour la remettre à l'endroit :
    // on demande assez de mémoire, et si le serveur refuse, un message clair plutôt qu'une page blanche.
    if (!memoire_pour_image((int) $info[0], (int) $info[1], (int) $f['size'])) {
        journal_noter_si_possible('Image trop lourde pour la mémoire : ' . $info[0] . ' x ' . $info[1] . ' px');
        $erreur = 'Cette image est trop lourde pour le serveur. Réduis-la à 4000 pixels de côté, ou envoie-la depuis un navigateur récent, qui la réduit tout seul.';
        return null;
    }
    $img = @imagecreatefromstring((string) file_get_contents((string) $f['tmp_name']));
    if (!$img) {
        $erreur = 'Cette image n’a pas pu être lue.';
        return null;
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data((string) $f['tmp_name']);
        $angle = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        if ($angle !== 0) {
            $tourne = imagerotate($img, $angle, 0);
            if ($tourne) {
                imagedestroy($img);
                $img = $tourne;
            }
        }
    }
    return $img;
}

/** Enregistre une image en JPEG : en carré recadré au centre, ou réduite à $max pixels de côté. */
function enregistrer_jpeg($img, string $dest, int $max, bool $carre, int $qualite = 86): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    if ($carre) {
        $c = min($w, $h);
        $t = min($max, $c);
        $out = imagecreatetruecolor($t, $t);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, intdiv($w - $c, 2), intdiv($h - $c, 2), $t, $t, $c, $c);
    } else {
        $r = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $r));
        $nh = max(1, (int) round($h * $r));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    }
    creer_dossier(dirname($dest));
    $tmp = $dest . '.' . bin2hex(random_bytes(3)) . '.tmp';
    imagejpeg($out, $tmp, $qualite);
    chmod($tmp, 0600);
    rename($tmp, $dest);
    imagedestroy($out);
}

/**
 * Le script d'envoi des images, commun au partage et à la photo de profil.
 * Le navigateur réduit chaque image avant l'envoi (une à la fois, pour ne pas saturer un téléphone),
 * envoie en montrant l'avancement, et dit clairement ce qui coince : connexion coupée, trop lente, refus du serveur.
 * Sans navigateur récent, le formulaire part normalement et le serveur réduit lui-même.
 */
function script_envoi_images(): string
{
    static $deja = false;
    if ($deja) {
        return '';
    }
    $deja = true;
    return <<<'JS'
<script>
window.aperawEnvoi = function (f, max, qualite) {
  if (!f || !window.FormData || !window.XMLHttpRequest || !window.Promise || !window.URL || !document.createElement("canvas").toBlob) return;
  var etat = f.querySelector("[role=status]"), bouton = f.querySelector("button[type=submit]"), champ = f.querySelector("input[type=file]");
  if (!champ || !FormData.prototype.delete) return;
  function dire(t) { if (etat) etat.textContent = t; }
  function rate(t) { dire(t); bouton.disabled = false; }
  function reduire(fichier) {
    return new Promise(function (ok) {
      var url = URL.createObjectURL(fichier), img = new Image();
      img.onload = function () {
        try {
          var r = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement("canvas");
          c.width = Math.max(1, Math.round(img.naturalWidth * r)); c.height = Math.max(1, Math.round(img.naturalHeight * r));
          var x = c.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url);
          c.toBlob(function (b) {
            c.width = c.height = 0;
            ok(b && b.size < fichier.size ? new File([b], (fichier.name || "image").replace(/\.[^.]+$/, "") + ".jpg", { type: "image/jpeg" }) : fichier);
          }, "image/jpeg", qualite);
        } catch (e) { URL.revokeObjectURL(url); ok(fichier); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); ok(fichier); };
      img.src = url;
    });
  }
  f.addEventListener("submit", function (ev) {
    var liste = Array.prototype.slice.call(champ.files || []);
    if (!liste.length) return;
    ev.preventDefault();
    bouton.disabled = true;
    var prets = [], i = 0;
    function suivant() {
      if (i >= liste.length) { envoyer(); return; }
      dire(liste.length > 1 ? "Préparation de l’image " + (i + 1) + " sur " + liste.length + "…" : "Préparation de l’image…");
      reduire(liste[i]).then(function (x) { prets.push(x); i++; suivant(); });
    }
    function envoyer() {
      for (var k = 0; k < prets.length; k++) {
        if (prets[k].size > 38 * 1024 * 1024) { rate("Une image dépasse 40 Mo, même allégée. Choisis-en une plus légère."); return; }
      }
      var d = new FormData(f);
      d.delete(champ.name);
      prets.forEach(function (x) { d.append(champ.name, x, x.name); });
      var xhr = new XMLHttpRequest();
      xhr.open("POST", f.getAttribute("action"));  // pas f.action : le champ caché « action » prendrait sa place
      xhr.timeout = 180000;
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) dire("Envoi… " + Math.round(e.loaded / e.total * 100) + " %"); };
      xhr.onload = function () {
        var u = xhr.responseURL || "";
        if (xhr.status < 400 && /[?&]ok=/.test(u)) { window.location = u; return; }
        if (/<html/i.test(xhr.responseText || "")) { document.open(); document.write(xhr.responseText); document.close(); return; }
        rate("Le serveur n’a pas accepté l’envoi (code " + xhr.status + "). Réessaie dans un instant.");
      };
      xhr.onerror = function () { rate("La connexion a coupé pendant l’envoi. Réessaie, si possible en wifi."); };
      xhr.ontimeout = function () { rate("L’envoi est trop long : la connexion est lente. Réessaie avec moins d’images à la fois."); };
      dire("Envoi…");
      xhr.send(d);
    }
    suivant();
  });
};
</script>
JS;
}

/**
 * Le script d'envoi des images partagées, pour les membres comme pour les participants : les originaux, tels quels,
 * une image à la fois (pas de limite d'envoi atteinte, et un pourcentage par image), sans rien réduire ni recompresser.
 * Le formulaire porte data-reste (combien on peut encore en envoyer), et data-fin (l'action à appeler à la fin, si besoin).
 * Sans navigateur récent, le formulaire part normalement, avec toutes les images d'un coup.
 */
function script_envoi_originaux(string $id_form, string $ok): string
{
    return '<script>(function () {
  var f = document.getElementById(' . json_encode($id_form) . '), ok = ' . json_encode($ok) . ';
  if (!f || !window.FormData || !window.XMLHttpRequest || !window.Promise) return;
  var etat = f.querySelector("[role=status]"), bouton = f.querySelector("button[type=submit]"), champ = f.querySelector("input[type=file]");
  var reste = parseInt(f.getAttribute("data-reste"), 10) || 0, fin = f.getAttribute("data-fin") || "";
  var action = f.querySelector("input[name=action]").value, jeton = f.querySelector("input[name=jeton]").value;
  function dire(t) { etat.textContent = t; }
  function rate(t) { dire(t); bouton.disabled = false; }
  function poster(d, suivi) {
    return new Promise(function (fait) {
      var xhr = new XMLHttpRequest();
      xhr.open("POST", f.getAttribute("action"));  // pas f.action : le champ caché « action » prendrait sa place
      xhr.setRequestHeader("X-Aperaw", "envoi");
      xhr.timeout = 600000;
      if (suivi) xhr.upload.onprogress = function (e) { if (e.lengthComputable) suivi(Math.round(e.loaded / e.total * 100)); };
      xhr.onload = function () { var r = null; try { r = JSON.parse(xhr.responseText); } catch (e) {} fait(r || { erreur: "le serveur ne l’a pas acceptée (code " + xhr.status + ")" }); };
      xhr.onerror = function () { fait({ erreur: "la connexion a coupé pendant l’envoi" }); };
      xhr.ontimeout = function () { fait({ erreur: "l’envoi est trop long, la connexion est lente" }); };
      xhr.send(d);
    });
  }
  f.addEventListener("submit", function (ev) {
    var liste = Array.prototype.slice.call(champ.files || []);
    if (!liste.length) return;
    ev.preventDefault();
    if (liste.length > reste) { dire("Tu peux encore en envoyer " + reste + " : choisis-en moins."); return; }
    for (var k = 0; k < liste.length; k++) {
      if (liste[k].size > 40 * 1024 * 1024) { dire("« " + liste[k].name + " » dépasse 40 Mo, la limite par image."); return; }
    }
    bouton.disabled = true;
    var i = 0, arrivees = 0, soucis = [];
    function suivant() {
      if (i >= liste.length) { conclure(); return; }
      var n = "Image " + (i + 1) + " sur " + liste.length;
      var d = new FormData();
      d.append("action", action);
      d.append("jeton", jeton);
      d.append("original", liste[i], liste[i].name);
      dire(n + " : envoi…");
      poster(d, function (p) { dire(n + " : envoi " + p + " %"); }).then(function (r) {
        if (r && r.ok) { arrivees++; } else { soucis.push("« " + liste[i].name + " » : " + ((r && r.erreur) || "pas arrivée")); }
        i = r && r.plein ? liste.length : i + 1;
        suivant();
      });
    }
    function conclure() {
      if (!arrivees) { rate("Rien n’est arrivé. " + soucis.join(" ")); return; }
      var aller = function () { window.location = "/espace/?p=partage&ok=" + (soucis.length ? ok + "-partiel" : ok) + "&n=" + arrivees; };
      if (!fin) { aller(); return; }
      dire("C’est arrivé, on vérifie…");
      var d = new FormData();
      d.append("action", fin);
      d.append("jeton", jeton);
      d.append("n", String(arrivees));
      poster(d).then(aller);
    }
    suivant();
  });
})();</script>';
}

function servir_fichier(string $chemin, string $type, string $nom = '', bool $telecharger = false): void
{
    if (!is_file($chemin)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($chemin));
    header('Cache-Control: private, max-age=86400');
    if ($nom !== '') {
        header('Content-Disposition: ' . ($telecharger ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $nom) . '"; filename*=UTF-8\'\'' . rawurlencode($nom));
    }
    readfile($chemin);
    exit;
}

function photo_profil(string $id): string
{
    return fichier('photos/' . $id . '.jpg');
}

function avatar(array $m, string $classe = 'av'): string
{
    $f = photo_profil((string) $m['id']);
    if (is_file($f)) {
        return '<img class="' . $classe . '" src="/espace/?p=image&amp;quoi=profil&amp;id=' . rawurlencode((string) $m['id']) . '&amp;v=' . filemtime($f) . '" alt="" loading="lazy">';
    }
    $initiales = mb_strtoupper(mb_substr((string) ($m['prenom'] ?? ''), 0, 1) . mb_substr((string) ($m['nom'] ?? ''), 0, 1));
    return '<span class="' . $classe . ' initiales" aria-hidden="true">' . h($initiales) . '</span>';
}

/** L'apéro dont on partage les images : le prochain (même calculé, s'il n'est pas encore saisi). */
function apero_du_partage(): array
{
    return agenda_prochain_apero();
}

function partage_ferme(array $e): bool
{
    return maintenant() >= $e['date'] . ' 12:00';
}

function dossier_partage(string $eid): string
{
    return fichier('partages/' . $eid);
}

function id_sur(string $id): bool
{
    return (bool) preg_match('/^[a-z0-9-]{1,40}$/', $id);
}

/** Les images d'un apéro : [id membre => [noms de fichiers, dans l'ordre d'envoi]]. */
function images_partagees(string $eid): array
{
    $dir = dossier_partage($eid);
    $par = [];
    foreach (glob($dir . '/m*.*') ?: [] as $f) {
        $nom = basename($f);
        if (preg_match(MOTIF_PARTAGE, $nom, $x)) {
            $par[$x[1]][$nom] = filemtime($f);
        }
    }
    uasort($par, function ($a, $b) {
        return min($a) <=> min($b);
    });
    foreach ($par as $mid => $liste) {
        asort($liste);
        $par[$mid] = array_keys($liste);
    }
    return $par;
}

/**
 * Ce que quelqu'un a dit de son envoi pour un apéro : série ou images sans lien, titre, niveau de retour,
 * et pour un participant, l'usage : son travail (montré à l'écran, rien n'est gardé) ou des photos d'une soirée (originaux au Drive).
 */
function envoi_partage(string $eid, string $mid): array
{
    $info = infos_partage($eid)[$mid] ?? [];
    return [
        'serie' => !empty($info['serie']),
        'titre' => (string) ($info['texte'] ?? ''),
        'niveau' => (string) ($info['niveau'] ?? ''),
        'usage' => ($info['usage'] ?? '') === 'soiree' ? 'soiree' : 'travail',
    ];
}

/**
 * Ceux qui présentent leur travail à un apéro, dans l'ordre d'arrivée de leur première image :
 * les membres, et les participants qui montrent leur travail. Les photos de soirée ne prennent pas de place.
 */
function presentateurs(string $eid): array
{
    $infos = infos_partage($eid);
    return array_values(array_filter(array_keys(images_partagees($eid)), function ($mid) use ($infos) {
        return ($infos[$mid]['usage'] ?? '') !== 'soiree';
    }));
}

/** Une place pour présenter : la sienne si on présente déjà, sinon une des PRESENTATEURS_MAX. */
function place_pour_presenter(string $eid, string $mid): bool
{
    $p = presentateurs($eid);
    return in_array($mid, $p, true) || count($p) < PRESENTATEURS_MAX;
}

/**
 * Ajoute une image qui compte comme une présentation : la place est vérifiée sous verrou,
 * pour que deux personnes n'aient pas la dernière en même temps. Renvoie null si c'est complet, sinon ce que renvoie $ajout.
 */
function avec_place_pour_presenter(string $eid, string $mid, callable $ajout)
{
    if (in_array($mid, presentateurs($eid), true)) {
        return $ajout();
    }
    creer_dossier(dossier_partage($eid));
    $verrou = fopen(dossier_partage($eid) . '/.places', 'c');
    flock($verrou, LOCK_EX);
    try {
        return count(presentateurs($eid)) < PRESENTATEURS_MAX ? $ajout() : null;
    } finally {
        flock($verrou, LOCK_UN);
        fclose($verrou);
    }
}

/** « 3 places sur 4 sont prises », pour dire où on en est. */
function texte_places(string $eid): string
{
    $n = count(presentateurs($eid));
    return $n === 0 ? 'aucune n’est encore prise' : ($n === 1 ? '1 place sur ' . PRESENTATEURS_MAX . ' est prise' : $n . ' places sur ' . PRESENTATEURS_MAX . ' sont prises');
}

const COMPLET_PRESENTATION = 'Les ' . PRESENTATEURS_MAX . ' places pour présenter son travail à cet apéro sont prises.';

/** 5 images au plus, ou 20 pour une série annoncée. */
function max_images(array $envoi): int
{
    return $envoi['serie'] ? PARTAGE_SERIE_MAX : PARTAGE_MAX;
}

/** La vignette d'une image partagée (pour les listes du bureau et de chacun) : toujours un petit JPEG. */
function nom_vignette(string $nom): string
{
    return (string) preg_replace('/\.[a-z]+$/', '.jpg', $nom);
}

/**
 * Garde une image partagée telle qu'envoyée, sans la recompresser ni la réduire : c'est l'original qui passe à l'écran.
 * Seule une vignette de 600 px est faite à côté, pour les listes. JPG, PNG ou WebP, ce que les navigateurs affichent.
 * Renvoie le nom de l'image gardée, ou '' avec $erreur.
 */
function partage_ajouter_original(array $m, array $e, ?array $f, string &$erreur): string
{
    $code = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        $erreur = $code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE ? 'elle dépasse 40 Mo' : 'elle n’est pas arrivée en entier';
        return '';
    }
    if ((int) $f['size'] > 40 * 1024 * 1024) {
        $erreur = 'elle dépasse 40 Mo';
        return '';
    }
    $info = @getimagesize((string) $f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
    if ($ext === '') {
        journal_noter_si_possible('Image partagée refusée (ni JPG, ni PNG, ni WebP) : ' . mb_substr((string) ($f['name'] ?? ''), 0, 80));
        $erreur = 'ce n’est pas un JPG, un PNG ou un WebP (une photo d’iPhone en HEIC : exporte-la en JPG)';
        return '';
    }
    $dir = dossier_partage((string) $e['id']);
    creer_dossier($dir);
    $nom = $m['id'] . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!(is_uploaded_file((string) $f['tmp_name']) ? move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $nom) : copy((string) $f['tmp_name'], $dir . '/' . $nom))) {
        $erreur = 'elle n’a pas pu être enregistrée';
        return '';
    }
    chmod($dir . '/' . $nom, 0600);
    $ignore = '';
    $img = ouvrir_image_envoyee(['tmp_name' => $dir . '/' . $nom, 'size' => filesize($dir . '/' . $nom), 'error' => UPLOAD_ERR_OK], $ignore);
    if ($img) {
        enregistrer_jpeg($img, $dir . '/petit/' . nom_vignette($nom), 600, false, 80);
        imagedestroy($img);
    }
    return $nom;
}

/** Efface les images partagées un mois après l'apéro. */
function nettoyer_partages(): void
{
    $limite = (new DateTime(agenda_aujourdhui()))->modify('-' . PARTAGE_GARDE_JOURS . ' days')->format('Y-m-d');
    $dates = [];
    foreach (agenda_toutes() as $e) {
        $dates[(string) ($e['id'] ?? '')] = (string) ($e['date'] ?? '');
    }
    foreach (glob(fichier('partages') . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $eid = basename($dir);
        $date = $dates[$eid] ?? (preg_match('/^auto-(\d{4}-\d{2}-\d{2})$/', $eid, $x) ? $x[1] : '');
        $vieux = $date !== '' ? $date < $limite : filemtime($dir) < strtotime('-' . PARTAGE_GARDE_JOURS . ' days');
        if ($vieux) {
            supprimer_dossier($dir);
        }
    }
}

// ---------- Les rendez-vous, les inscriptions, les éditions ----------

function enregistrer_dates(array $dates): void
{
    $sauv = agenda_dossier_donnees() . '/sauvegardes';
    creer_dossier($sauv);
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

/** Les inscriptions se ferment à l'heure du début (ou le matin du jour, sans heure). */
function inscription_fermee(array $e): bool
{
    if (($e['date'] ?? '') === '') {
        return false;
    }
    return maintenant() >= $e['date'] . ' ' . (($e['heure'] ?? '') !== '' ? $e['heure'] : '00:00');
}

/** Le numéro de chaque apéro, à partir d'un repère réglé par le bureau (« l'apéro du 9 décembre 2026 est le n° 57 »). */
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

function numero_edition(array $e): string
{
    $dates = agenda_toutes();
    $numeros = numeros_editions(trouver($dates, (string) $e['id']) === null ? array_merge($dates, [$e]) : $dates);
    return isset($numeros[$e['id']]) ? $numeros[$e['id']] . 'e édition' : '';
}

// ---------- Les réunions du bureau ----------

function reunions(): array
{
    $liste = lire_json(fichier('reunions.json'))['reunions'] ?? [];
    usort($liste, function ($a, $b) {
        return strcmp(($a['date'] ?? '') . ($a['heure'] ?? ''), ($b['date'] ?? '') . ($b['heure'] ?? ''));
    });
    return $liste;
}

function prochaine_reunion(): ?array
{
    foreach (reunions() as $r) {
        if (($r['date'] ?? '') >= agenda_aujourdhui()) {
            return $r;
        }
    }
    return null;
}

/** Le niveau de retour et le mot de chaque membre pour un apéro : [id membre => ['niveau' => '2', 'texte' => '…']]. */
function infos_partage(string $eid): array
{
    return lire_json(dossier_partage($eid) . '/infos.json');
}

function niveau_html(?array $info): string
{
    $n = (string) ($info['niveau'] ?? '');
    if (!isset(NIVEAUX_RETOUR[$n])) {
        return '<span class="tag gris">Niveau pas choisi</span>';
    }
    return '<span class="tag">Niveau ' . $n . '</span> « ' . h(NIVEAUX_RETOUR[$n][0]) . ' »';
}

// ---------- Les présents ----------

function presences(): array
{
    return lire_json(fichier('presences.json'));
}

/** Le dernier apéro passé (ou celui du jour) qui est dans les dates. */
function dernier_apero(): ?array
{
    $dernier = null;
    $auj = agenda_aujourdhui();
    foreach (agenda_toutes() as $e) {
        if (($e['type'] ?? '') === 'apero' && ($e['date'] ?? '') !== '' && $e['date'] <= $auj && (!$dernier || $e['date'] > $dernier['date'])) {
            $dernier = $e;
        }
    }
    return $dernier;
}

// ---------- Retirer un membre, et l'entretien de chaque jour ----------

/** Efface la photo et les images partagées d'un membre. */
function effacer_images_membre(string $id): void
{
    if (!preg_match('/^m[a-f0-9]{12}$/', $id)) {
        return;
    }
    if (is_file(photo_profil($id))) {
        unlink(photo_profil($id));
    }
    foreach ([fichier('partages') . '/*/' . $id . '-*.*', fichier('partages') . '/*/petit/' . $id . '-*.jpg'] as $motif) {
        foreach (glob($motif) ?: [] as $f) {
            unlink($f);
        }
    }
    foreach (glob(fichier('partages') . '/*/infos.json') ?: [] as $f) {
        $d = lire_json($f);
        if (isset($d[$id])) {
            unset($d[$id]);
            ecrire_json($f, $d);
        }
    }
}

/** Retire un membre de partout : compte, inscriptions, photo, images partagées. */
function retirer_membre_partout(string $id): void
{
    modifier_membres(function (array &$liste) use ($id) {
        $liste = array_values(array_filter($liste, function ($x) use ($id) {
            return $x['id'] !== $id;
        }));
    });
    modifier_json('inscriptions.json', function (array &$d) use ($id) {
        foreach (array_keys($d) as $e) {
            unset($d[$e][$id]);
        }
    });
    effacer_images_membre($id);
    if (function_exists('originaux_retirer_membre')) {
        originaux_retirer_membre($id);
    }
}

/** La même date, un mois plus tard (le 31 janvier donne le 28 février, pas le 3 mars). */
function plus_un_mois(string $date): string
{
    $d = new DateTime($date);
    $m = (clone $d)->modify('first day of next month');
    $m->setDate((int) $m->format('Y'), (int) $m->format('n'), min((int) $d->format('j'), (int) $m->format('t')));
    return $m->format('Y-m-d');
}

function plus_jours(string $date, int $n): string
{
    return (new DateTime($date))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
}

/** Les cotisations en ligne : ['ouverture' => date à partir de laquelle on peut payer, 'lien' => lien HelloAsso]. */
function reglage_cotisation(): array
{
    return reglages()['cotisation'] ?? [];
}

function paiement_ouvert(): bool
{
    $c = reglage_cotisation();
    return date_valide((string) ($c['ouverture'] ?? '')) && $c['ouverture'] <= agenda_aujourdhui() && ($c['lien'] ?? '') !== '';
}

/** Comment régler sa cotisation, en une phrase (texte simple, ou HTML pour les pages). */
function cotisation_comment(bool $html = false): string
{
    $c = reglage_cotisation();
    if (paiement_ouvert()) {
        return $html ? '15 € par an, en ligne : <a href="' . h((string) $c['lien']) . '" target="_blank" rel="noopener">régler ma cotisation</a>.' : '15 € par an, en ligne : ' . $c['lien'];
    }
    $quand = date_valide((string) ($c['ouverture'] ?? '')) ? 'à partir du ' . date_simple((string) $c['ouverture']) : 'dès début 2027';
    return '15 € par an, en ligne sur HelloAsso ' . $quand . ' : on t’enverra le lien. Rien à payer d’ici là.';
}

/** Adhésion finie : un mois plus tard, l'espace est retiré s'il n'est pas renouvelé. '' si rien n'est prévu. */
function date_retrait(array $m): string
{
    $fin = (string) ($m['adhesion']['jusqu_au'] ?? '');
    if (!date_valide($fin) || est_bureau($m) || ($m['statut'] ?? '') !== 'actif') {
        return '';
    }
    return plus_jours(plus_un_mois($fin), 1);
}

/** Adhésion finie, pas encore renouvelée. */
function en_sursis(array $m): bool
{
    return date_retrait($m) !== '' && (string) $m['adhesion']['jusqu_au'] < agenda_aujourdhui();
}

/**
 * Jamais payé (hors bureau) : la première cotisation est due dans le mois qui suit l'entrée,
 * ou l'ouverture des paiements en ligne si elle vient après. '' tant que les paiements ne sont pas ouverts.
 */
function limite_premiere_cotisation(array $m): string
{
    if (($m['statut'] ?? '') !== 'actif' || est_bureau($m) || date_valide((string) ($m['adhesion']['jusqu_au'] ?? ''))) {
        return '';
    }
    $ouverture = (string) (reglage_cotisation()['ouverture'] ?? '');
    if (!date_valide($ouverture)) {
        return '';
    }
    $entree = (string) ($m['adhesion']['depuis'] ?? '');
    if (!date_valide($entree)) {
        $entree = substr((string) ($m['cree'] ?? $ouverture), 0, 10);
    }
    return plus_un_mois(max($entree, $ouverture));
}

/**
 * Le jour où l'espace d'un membre sera retiré, et pourquoi : null si rien n'est prévu.
 * Le membre est toujours prévenu avant : 7 jours au moins pour un renouvellement, 15 pour une première cotisation.
 */
function fin_espace(array $m): ?array
{
    $auj = agenda_aujourdhui();
    $r = $m['rappels'] ?? [];
    if (en_sursis($m)) {
        $fin = (string) $m['adhesion']['jusqu_au'];
        $prevenu = ($r['retrait'] ?? '') === $fin ? (string) ($r['retrait_le'] ?? '') : '';
        return ['raison' => 'renouvellement', 'date' => max(date_retrait($m), plus_jours($prevenu !== '' ? $prevenu : $auj, 7)), 'prevenu' => $prevenu];
    }
    $limite = limite_premiere_cotisation($m);
    if ($limite !== '') {
        $prevenu = ($r['paiement'] ?? '') === $limite ? (string) ($r['paiement_le'] ?? '') : '';
        return ['raison' => 'paiement', 'date' => max($limite, plus_jours($prevenu !== '' ? $prevenu : $auj, 15)), 'limite' => $limite, 'prevenu' => $prevenu];
    }
    return null;
}

/** « Président », « Trésorière »… pour un membre du bureau ; « Bureau » sans fonction ; « Membre » sinon. */
function titre_bureau(array $m): string
{
    if (($m['role'] ?? '') === 'participant') {
        return 'Participant';
    }
    if (!est_bureau($m)) {
        return 'Membre';
    }
    return FONCTIONS[$m['fonction'] ?? ''] ?? 'Bureau';
}

function tag_bureau(array $m): string
{
    return est_bureau($m) ? '<span class="tag rouge">' . h(titre_bureau($m)) . '</span>' : '';
}

function signature_bureau(): string
{
    return 'Le bureau d’Apé’RAW';
}

/** Le mail de relance de cotisation, envoyé par un membre du bureau (bouton « Relancer ») : vrai s'il est parti. */
function relancer_cotisation(array $m, array $par): bool
{
    $fe = fin_espace($m);
    if (en_sursis($m)) {
        $corps = 'Petit rappel du bureau : ton adhésion à Apé’RAW est finie depuis le ' . date_simple((string) $m['adhesion']['jusqu_au']) . ".\n\nPour la renouveler : " . cotisation_comment();
    } else {
        $corps = 'Petit rappel du bureau : ta cotisation à Apé’RAW n’est pas encore réglée.' . "\n\nPour la régler : " . cotisation_comment();
    }
    if ($fe) {
        $corps .= "\n\nSans cotisation, ton adhésion ne sera plus valable le " . date_simple($fe['date']) . ', et ton espace membre sera retiré, avec ta photo et tes images.';
    }
    $qui = isset(FONCTIONS[$par['fonction'] ?? '']) ? mb_strtolower(FONCTIONS[$par['fonction']]) . ' d’Apé’RAW' : 'pour le bureau d’Apé’RAW';
    $corps .= "\n\nL’apéro, lui, reste gratuit et ouvert à tous. Merci de soutenir l’asso !\n\n" . $par['prenom'] . ', ' . $qui;
    $ok = envoyer_mail((string) $m['email'], 'Ta cotisation Apé’RAW', 'Bonjour ' . $m['prenom'] . ",\n\n" . $corps, (string) $par['email']);
    if ($ok) {
        modifier_membre((string) $m['id'], function (array &$x) use ($par) {
            $x['relances'][] = ['le' => date('c'), 'jour' => agenda_aujourdhui(), 'par' => nom_complet($par)];
            $x['relances'] = array_slice($x['relances'], -10);
        });
    }
    return $ok;
}

function derniere_relance(array $m): string
{
    $l = $m['relances'] ?? [];
    return $l ? (string) end($l)['jour'] : '';
}

function retirer_espace_expire(array $m, string $raison): void
{
    retirer_membre_partout((string) $m['id']);
    $pourquoi = $raison === 'paiement' ? 'sa première cotisation n’a pas été réglée' : 'son adhésion, finie le ' . date_simple((string) $m['adhesion']['jusqu_au']) . ', n’a pas été renouvelée';
    foreach (membres_du_bureau() as $b) {
        envoyer_mail((string) $b['email'], 'Espace membre retiré : ' . nom_complet($m), 'Bonjour ' . $b['prenom'] . ",\n\nL’espace membre de " . nom_complet($m) . ' (' . $m['email'] . ') vient d’être retiré : ' . $pourquoi . ".\n\nS’il revient, il suffit de l’inviter de nouveau depuis l’espace du bureau.\n\n" . site_url() . '/espace/?p=membres');
    }
    envoyer_mail((string) $m['email'], 'Ton espace membre Apé’RAW est retiré', 'Bonjour ' . $m['prenom'] . ",\n\nComme annoncé, ton espace membre est retiré : " . ($raison === 'paiement' ? 'ta cotisation n’a pas été réglée' : 'ton adhésion n’a pas été renouvelée') . ". Ta photo et tes images sont effacées.\n\nL’apéro reste gratuit et ouvert à tous : au plaisir de t’y voir. Et pour adhérer de nouveau : " . site_url() . "/adherer\n\n" . signature_bureau());
}

/**
 * Une fois par jour, à la première visite de l'espace (le bureau n'est jamais concerné) :
 * - adhésion finie : un mail à la fin, un rappel une semaine avant, puis l'espace est retiré un mois après la fin ;
 * - jamais payé, une fois les paiements en ligne ouverts : un mail 15 jours avant la limite, puis l'espace est retiré.
 * Un membre est toujours prévenu avant : si la date est déjà passée, le retrait attend 7 ou 15 jours après le mail.
 */
function entretien_quotidien(): void
{
    $auj = agenda_aujourdhui();
    if ((reglages()['entretien'] ?? '') === $auj) {
        return;
    }
    modifier_json('reglages.json', function (array &$r) use ($auj) {
        $r['entretien'] = $auj;
    });
    if (function_exists('participants_nettoyer')) {
        participants_nettoyer();
    }
    if (function_exists('originaux_nettoyer')) {
        originaux_nettoyer();
    }
    $repondre = ($b = membres_du_bureau()) ? (string) $b[0]['email'] : '';
    foreach (membres_actifs() as $m) {
        $fe = fin_espace($m);
        if (!$fe) {
            continue;
        }
        $r = $m['rappels'] ?? [];
        if ($fe['prevenu'] !== '' && $auj >= $fe['date']) {
            retirer_espace_expire($m, $fe['raison']);
            continue;
        }
        $maj = [];
        $texte = '';
        $sujet = '';
        if ($fe['raison'] === 'renouvellement') {
            $fin = (string) $m['adhesion']['jusqu_au'];
            if ($fe['prevenu'] === '' && $auj >= plus_jours(date_retrait($m), -7)) {
                $sujet = 'Ton espace membre Apé’RAW sera bientôt retiré';
                $texte = 'Petit rappel : ton adhésion à Apé’RAW est finie depuis le ' . date_simple($fin) . '.';
                $maj = ['retrait' => $fin, 'retrait_le' => $auj, 'fin' => $fin];
            } elseif ($auj > $fin && ($r['fin'] ?? '') !== $fin) {
                $sujet = 'Ton adhésion à Apé’RAW est arrivée à son terme';
                $texte = 'Ton adhésion à Apé’RAW est arrivée à son terme le ' . date_simple($fin) . '. Merci de l’avoir soutenue !';
                $maj = ['fin' => $fin];
            }
            if ($texte !== '') {
                $date = $maj === ['fin' => $fin] ? date_retrait($m) : $fe['date'];
                $texte .= "\n\nPour la renouveler : " . cotisation_comment() . "\n\nSans renouvellement, ton espace membre sera retiré le " . date_simple($date) . ', avec ta photo et tes images. Si tu renouvelles, tout est gardé.';
            }
        } elseif ($fe['prevenu'] === '' && $auj >= plus_jours($fe['limite'], -15)) {
            $jours = (int) round((strtotime($fe['date']) - strtotime($auj)) / 86400);
            $sujet = 'Attention : ton adhésion à Apé’RAW expire dans ' . $jours . ' jours';
            $texte = 'Attention : dans ' . $jours . ' jours, le ' . date_simple($fe['date']) . ', ton adhésion à Apé’RAW ne sera plus valable, car ta cotisation n’est pas encore réglée.'
                . "\n\nPour la régler : " . cotisation_comment() . "\n\nSans cotisation, ton espace membre sera retiré ce jour-là, avec ta photo et tes images.";
            $maj = ['paiement' => $fe['limite'], 'paiement_le' => $auj];
        }
        if ($texte === '') {
            continue;
        }
        envoyer_mail((string) $m['email'], $sujet, 'Bonjour ' . $m['prenom'] . ",\n\n" . $texte . "\n\nL’apéro, lui, reste gratuit et ouvert à tous.\n\n" . signature_bureau(), $repondre);
        modifier_membre((string) $m['id'], function (array &$x) use ($maj) {
            $x['rappels'] = array_merge($x['rappels'] ?? [], $maj);
        });
    }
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

function titre_page(string $surtitre, string $titre, string $intro = ''): string
{
    return '<header class="titre"><p class="surtitre">' . h($surtitre) . '</p><h1>' . h($titre) . '</h1>' . ($intro !== '' ? '<p class="intro">' . $intro . '</p>' : '') . '</header>';
}

function css_espace(): string
{
    return '
@font-face { font-family: "Anton"; font-weight: 400; font-display: swap; src: url("/polices/anton-latin-400-normal.woff2") format("woff2"); }
@font-face { font-family: "Inter"; font-weight: 400; font-display: swap; src: url("/polices/inter-latin-400-normal.woff2") format("woff2"); }
@font-face { font-family: "Inter"; font-weight: 600; font-display: swap; src: url("/polices/inter-latin-600-normal.woff2") format("woff2"); }
@font-face { font-family: "IBM Plex Mono"; font-weight: 500; font-display: swap; src: url("/polices/ibm-plex-mono-latin-500-normal.woff2") format("woff2"); }
:root { --noir: #141312; --creme: #EFECE6; --blanc: #FFFFFF; --encre: #1F1D1B; --gris: #6F6A63; --trait: #DDD6CB; --rouge: #E5484D; --rouge-fonce: #B3262B; --vert: #C6E03A; --vert-fonce: #4E6B0A; --vert-fond: #EEF5D3; }
*, *::before, *::after { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; }
body { margin: 0; background: var(--creme); color: var(--encre); font-family: "Inter", system-ui, sans-serif; font-size: 16px; line-height: 1.55; }
a { color: var(--encre); text-underline-offset: 3px; }
h1, h2, h3 { margin: 0; }
p { margin: 0; }
.app { display: grid; grid-template-columns: 270px minmax(0, 1fr); min-height: 100vh; background: linear-gradient(to right, var(--noir) 270px, transparent 270px); }
.barre { background: var(--noir); color: var(--creme); padding: 24px 18px; display: flex; flex-direction: column; gap: 22px; position: sticky; top: 0; height: 100vh; overflow-y: auto; }
.barre a { color: var(--creme); }
.logo { position: relative; display: inline-block; align-self: flex-start; padding: 8px 14px 6px; text-decoration: none; }
.logo b { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 28px; line-height: 1; letter-spacing: .5px; }
.logo i { position: absolute; width: 10px; height: 10px; border: 0 solid var(--rouge); }
.logo .c1 { left: 0; top: 0; border-top-width: 3px; border-left-width: 3px; } .logo .c2 { right: 0; top: 0; border-top-width: 3px; border-right-width: 3px; }
.logo .c3 { left: 0; bottom: 0; border-bottom-width: 3px; border-left-width: 3px; } .logo .c4 { right: 0; bottom: 0; border-bottom-width: 3px; border-right-width: 3px; }
.sous-logo { font-family: "IBM Plex Mono", monospace; font-size: 12px; letter-spacing: 3px; text-transform: uppercase; color: #A39E96; margin-top: -12px; }
.qui { display: flex; gap: 12px; align-items: center; padding: 12px; background: #24221F; }
.qui small { display: block; font-family: "IBM Plex Mono", monospace; font-size: 11px; letter-spacing: 2px; text-transform: uppercase; color: var(--rouge); }
.qui b { font-weight: 600; }
.av { width: 44px; height: 44px; border-radius: 50%; object-fit: cover; flex: none; background: var(--rouge); color: var(--noir); display: inline-grid; place-items: center; font-family: "Anton", Impact, sans-serif; font-size: 17px; }
.menu summary { display: none; }
.menu nav { display: grid; gap: 20px; }
.groupe h4 { margin: 0 0 6px 10px; font-family: "IBM Plex Mono", monospace; font-size: 11px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; color: #8C867E; }
.groupe a { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 9px 10px; text-decoration: none; font-size: 15px; border-left: 3px solid transparent; }
.groupe a:hover { background: #24221F; }
.groupe a[aria-current="page"] { background: var(--creme); color: var(--noir); border-left-color: var(--rouge); font-weight: 600; }
.pastille { background: var(--rouge); color: var(--noir); font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; padding: 1px 8px; border-radius: 999px; }
.bas-barre { margin-top: auto; display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: center; padding-top: 12px; border-top: 1px solid #3A3733; }
.mono, .lien { font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; }
.lien { background: none; border: 0; color: inherit; text-decoration: underline; cursor: pointer; padding: 0; }
.bas-barre form { margin: 0; }
main { padding: 36px 40px 80px; min-width: 0; }
.vue { max-width: 980px; margin: 0 auto; display: grid; gap: 22px; }
.titre { display: grid; gap: 6px; }
.surtitre { font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: var(--rouge-fonce); }
h1 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: clamp(32px, 4vw, 46px); line-height: 1.02; text-transform: uppercase; }
.intro { color: var(--gris); max-width: 46em; }
.panneau { background: var(--blanc); border: 1px solid var(--trait); padding: 24px; display: grid; gap: 16px; min-width: 0; }
.panneau h2 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 24px; text-transform: uppercase; line-height: 1.1; }
.panneau.sombre { background: var(--noir); color: var(--creme); border-color: var(--noir); }
.panneau.sombre .aide { color: #A39E96; }
.aide { color: var(--gris); font-size: 15px; }
.bandeau { padding: 14px 16px; border-left: 4px solid var(--vert-fonce); background: var(--vert-fond); }
.bandeau.erreur { border-color: var(--rouge-fonce); background: #FBE7E7; }
.grille { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
.chiffres { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; }
.stat { background: var(--blanc); border: 1px solid var(--trait); padding: 16px 18px; display: grid; gap: 4px; text-decoration: none; }
.stat b { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 40px; line-height: 1; }
.stat small { color: var(--gris); font-size: 14px; }
.stat.alerte { border-color: var(--rouge); box-shadow: inset 4px 0 0 var(--rouge); }
.grand { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 40px; line-height: 1; text-transform: uppercase; }
.ligne-carte { display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; justify-content: space-between; padding: 14px 0; border-bottom: 1px solid var(--trait); }
.ligne-carte:last-child { border-bottom: 0; }
.ligne-carte.fait .nom { text-decoration: line-through; opacity: .6; }
.en-retard { color: var(--rouge-fonce); }
.ligne-carte .quoi { flex: 1 1 300px; min-width: 0; display: flex; gap: 12px; align-items: center; }
.quand { font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 500; letter-spacing: 1px; color: var(--gris); }
.nom { font-weight: 600; font-size: 17px; }
.tag { display: inline-block; font-family: "IBM Plex Mono", monospace; font-size: 11px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; padding: 2px 8px; margin-right: 6px; vertical-align: 2px; background: var(--noir); color: var(--creme); }
.tag.rouge { background: var(--rouge); color: var(--noir); } .tag.vert { background: var(--vert); color: var(--noir); } .tag.gris { background: var(--trait); color: var(--encre); }
.actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.actions form { margin: 0; }
.actions-publi select { width: auto; min-width: 120px; }
/* Le calendrier des publications, en mois */
.vue:has(> .large) { max-width: 1320px; }
.s-edition { --c: #E5484D; } .s-workshop { --c: #9DB82A; } .s-asso { --c: #141312; } .s-coulisses { --c: #A39E96; } .s-charte { --c: #E8A33D; }
.mois-tete { display: flex; flex-wrap: wrap; gap: 12px 20px; justify-content: space-between; align-items: center; }
.mois-tete h2 { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 34px; line-height: 1; text-transform: uppercase; }
.mois-nav { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.rond { width: 44px; height: 44px; border-radius: 50%; border: 1px solid var(--trait); background: var(--blanc); display: inline-grid; place-items: center; text-decoration: none; font-size: 22px; line-height: 1; }
.pilule, .filtres a { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 8px 18px; border: 1px solid var(--trait); border-radius: 999px; background: var(--blanc); text-decoration: none; font-weight: 600; font-size: 15px; }
.rond:hover, .pilule:hover, .filtres a:hover { border-color: var(--noir); }
.pilule.noire { background: var(--noir); border-color: var(--noir); color: var(--creme); }
.filtres { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.filtres a[aria-current] { border: 2px solid var(--noir); padding: 7px 17px; }
.filtres .n { background: #F3EAD0; border-radius: 999px; padding: 0 8px; font-size: 13px; font-weight: 600; }
.filtres .point { width: 10px; height: 10px; border-radius: 50%; background: var(--c); }
.filtres .sep { width: 1px; height: 28px; background: var(--trait); margin: 0 6px; }
.alerte-publi { padding: 14px 18px; border-left: 4px solid var(--rouge); background: #FBE7E7; }
.astuce { display: flex; flex-wrap: wrap; gap: 14px 24px; justify-content: space-between; align-items: center; }
.astuce p { flex: 1 1 420px; }
.cal-grille { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); background: var(--blanc); border: 1px solid var(--trait); }
.cal-grille .cal-sem { padding: 10px 12px; border-bottom: 1px solid var(--trait); border-right: 1px solid var(--trait); background: #FAF8F4; font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; color: var(--gris); }
.cal-jour { min-height: 150px; padding: 8px; border-right: 1px solid var(--trait); border-bottom: 1px solid var(--trait); display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.cal-grille > :nth-child(7n) { border-right: 0; }
.cal-jour.hors { background: #F6F3EE; } .cal-jour.hors .cal-num { color: #A39E96; }
.cal-tete { display: flex; justify-content: space-between; align-items: center; gap: 6px; }
.cal-num { font-weight: 600; font-size: 15px; padding: 0 2px; }
.cal-jour.auj .cal-num { background: var(--rouge); color: var(--noir); border-radius: 999px; padding: 0 9px; }
.cal-nom { display: none; }
.cal-plus { width: 28px; height: 28px; border-radius: 50%; border: 1px dashed #C9C1B4; display: inline-grid; place-items: center; text-decoration: none; color: var(--gris); font-size: 17px; line-height: 1; }
.cal-plus:hover { border-style: solid; border-color: var(--noir); color: var(--noir); }
.cal-note { font-size: 12px; line-height: 1.35; color: var(--gris); border-left: 2px solid var(--trait); padding-left: 6px; }
.cal-publi { display: flex; gap: 6px; align-items: flex-start; padding: 6px; border: 1px solid var(--trait); border-left: 4px solid var(--c); border-radius: 6px; background: var(--blanc); text-decoration: none; min-width: 0; }
.cal-publi:hover { border-color: var(--noir); border-left-color: var(--c); }
.cal-format { flex: none; width: 40px; height: 40px; border: 1px dashed #C9C1B4; border-radius: 3px; display: grid; place-items: center; font-family: "IBM Plex Mono", monospace; font-size: 8px; letter-spacing: .5px; text-transform: uppercase; color: var(--gris); background: #FAF8F4; }
.cal-publi .cal-txt { min-width: 0; display: grid; line-height: 1.3; }
.cal-publi b { font-size: 13px; font-weight: 600; overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow-wrap: break-word; hyphens: auto; }
.cal-publi .cal-txt > span { font-size: 12px; color: var(--gris); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cal-publi small { font-family: "IBM Plex Mono", monospace; font-size: 10px; font-weight: 500; letter-spacing: 1.5px; text-transform: uppercase; color: var(--gris); }
.cal-publi.st-pret small { color: var(--vert-fonce); }
.cal-publi.st-publie { opacity: .55; } .cal-publi.st-publie b { text-decoration: line-through; }
.cal-publi.retard small { color: var(--rouge-fonce); }
@media (max-width: 1180px) {
  .cal-grille { display: block; }
  .cal-grille .cal-sem, .cal-jour.hors, .cal-jour.vide { display: none; }
  .cal-jour { min-height: 0; border-right: 0; padding: 12px; }
  .cal-nom { display: inline; }
  .cal-publi b { -webkit-line-clamp: 4; } .cal-publi .cal-txt > span { white-space: normal; }
}
.bouton, button.bouton { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 8px 16px; border: 2px solid var(--noir); background: transparent; color: var(--noir); font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; text-decoration: none; cursor: pointer; }
.bouton:hover { background: var(--noir); color: var(--creme); }
.bouton.plein { background: var(--rouge); border-color: var(--rouge); color: var(--noir); font-family: "Anton", Impact, sans-serif; font-size: 19px; letter-spacing: 1px; }
.bouton.plein:hover { background: var(--noir); border-color: var(--noir); color: var(--creme); }
.bouton.vert { background: var(--vert); border-color: var(--vert); color: var(--noir); }
.bouton.danger { border-color: var(--rouge-fonce); color: var(--rouge-fonce); }
.bouton.danger:hover { background: var(--rouge-fonce); color: var(--blanc); }
.panneau.sombre .bouton { border-color: var(--creme); color: var(--creme); }
form.champs { display: grid; gap: 18px; }
label, legend { display: block; font-family: "IBM Plex Mono", monospace; font-size: 12px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 6px; color: #4A4642; }
fieldset { border: 0; padding: 0; margin: 0; }
input[type=text], input[type=email], input[type=tel], input[type=url], input[type=date], input[type=time], input[type=number], input[type=password], select, textarea { width: 100%; min-height: 46px; padding: 10px 12px; border: 1px solid #C9C1B4; background: var(--blanc); color: var(--encre); font: inherit; font-size: 16px; border-radius: 0; }
input[type=file] { font: inherit; font-size: 15px; max-width: 100%; }
textarea { min-height: 120px; resize: vertical; }
input:focus, select:focus, textarea:focus, .bouton:focus-visible, button:focus-visible, a:focus-visible { outline: 3px solid var(--vert-fonce); outline-offset: 2px; }
.ligne { display: flex; gap: 14px; flex-wrap: wrap; }
.ligne > div { flex: 1 1 200px; }
.choix { display: flex; gap: 8px; flex-wrap: wrap; }
.choix label { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 8px 14px; border: 1px solid #C9C1B4; background: var(--blanc); margin: 0; cursor: pointer; text-transform: none; letter-spacing: 0; font-family: "Inter", sans-serif; font-size: 16px; color: var(--encre); }
.choix input, .case input { width: 20px; height: 20px; accent-color: var(--rouge); flex: none; }
.case { display: flex; gap: 10px; align-items: flex-start; text-transform: none; letter-spacing: 0; font-family: "Inter", sans-serif; font-size: 16px; color: var(--encre); margin: 0; }
.note { color: var(--gris); font-size: 14px; margin-top: 6px; }
.boutons { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
details > summary { cursor: pointer; font-family: "IBM Plex Mono", monospace; font-size: 13px; letter-spacing: 2px; text-transform: uppercase; }
.annuaire { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px; }
.membre-carte { background: var(--blanc); border: 1px solid var(--trait); padding: 20px; display: grid; gap: 6px; justify-items: center; text-align: center; align-content: start; }
.membre-carte .av { width: 96px; height: 96px; font-size: 32px; }
.membre-carte p { font-size: 14px; }
.photo-profil { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
.photo-profil .av { width: 112px; height: 112px; font-size: 38px; }
table { width: 100%; border-collapse: collapse; font-size: 15px; }
th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--trait); vertical-align: top; }
th { font-family: "IBM Plex Mono", monospace; font-size: 11px; letter-spacing: 2px; text-transform: uppercase; color: var(--gris); font-weight: 500; white-space: nowrap; }
td .av { width: 34px; height: 34px; font-size: 13px; vertical-align: middle; margin-right: 8px; }
.defile { overflow-x: auto; }
.presences { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
.presences .bouton { padding: 8px 14px; }
.mini { display: grid; gap: 4px; font-family: "IBM Plex Mono", monospace; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; color: var(--gris); }
.mini input { width: 84px; padding: 8px 10px; }
table.editions td { vertical-align: middle; }
.barres-pres { display: flex; gap: 10px; align-items: flex-end; margin-top: 18px; overflow-x: auto; padding-bottom: 4px; }
.barre-pres { display: grid; justify-items: center; gap: 4px; min-width: 38px; }
.barre-pres i { display: block; width: 26px; background: var(--rouge); }
.barre-pres .val { font-family: "Anton", Impact, sans-serif; font-size: 16px; }
.barre-pres .lbl { font-family: "IBM Plex Mono", monospace; font-size: 10px; color: var(--gris); }
.choix-colonne { display: grid; gap: 10px; }
.carte-choix { display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px; border: 1px solid var(--trait); background: #fff; cursor: pointer; line-height: 1.45; font-family: "Inter", system-ui, sans-serif; font-size: 15px; letter-spacing: 0; text-transform: none; color: var(--encre); }
.carte-choix b { font-weight: 600; }
.carte-choix input { margin-top: 4px; }
.carte-choix:has(input:checked) { border-color: var(--noir); box-shadow: inset 3px 0 0 var(--rouge); }
.vignettes { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; }
.vignette { position: relative; background: var(--noir); aspect-ratio: 3 / 2; overflow: hidden; }
.vignette img { width: 100%; height: 100%; object-fit: cover; display: block; }
.vignette form { position: absolute; right: 6px; top: 6px; margin: 0; }
.vignette button { background: var(--blanc); border: 0; padding: 4px 8px; font-family: "IBM Plex Mono", monospace; font-size: 11px; letter-spacing: 1px; text-transform: uppercase; cursor: pointer; }
.depot { border: 2px dashed #C9C1B4; padding: 18px; background: #FAF8F4; display: grid; gap: 12px; min-width: 0; } .depot > * { min-width: 0; overflow-wrap: anywhere; } .depot input[type=file] { max-width: 100%; }
.fichier { display: grid; grid-template-columns: auto 1fr auto; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--trait); }
.fichier:last-child { border-bottom: 0; }
.fichier .type { font-family: "IBM Plex Mono", monospace; font-size: 11px; font-weight: 500; letter-spacing: 1px; text-transform: uppercase; color: var(--creme); background: var(--noir); padding: 3px 6px; min-width: 44px; text-align: center; }
.fichier .type.pdf { background: var(--rouge-fonce); }
.cache { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
.seul { min-height: 100vh; display: grid; place-items: start center; padding: 48px 20px; }
.seul .boite-seule { width: 100%; max-width: 620px; display: grid; gap: 22px; }
.seul .logo { color: var(--noir); }
@media (max-width: 900px) {
  .app { grid-template-columns: 1fr; background: none; }
  .barre { position: static; height: auto; padding: 16px; gap: 14px; }
  .menu summary { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border: 1px solid #4A4642; }
  .menu nav { margin-top: 14px; }
  .bas-barre { margin-top: 0; }
  main { padding: 24px 16px 64px; }
  .panneau { padding: 18px; }
}';
}

function logo_html(): string
{
    return '<a class="logo" href="/espace/" aria-label="Espace membre Apé’RAW"><b>APÉ’RAW</b><i class="c1"></i><i class="c2"></i><i class="c3"></i><i class="c4"></i></a>';
}

function debut_html(string $titre): string
{
    return '<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . h($titre) . ' · Espace membre · Apé’RAW</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>' . css_espace() . '</style>
</head>
<body>';
}

/** Une page de l'espace, avec la barre latérale (membre connecté) ou centrée (connexion, demande d'adhésion…). */
function page(string $titre, string $contenu, string $actif = ''): void
{
    $m = moi();
    if (!$m) {
        echo debut_html($titre) . '<div class="seul"><div class="boite-seule">' . logo_html() . $contenu
            . '<p class="mono"><a href="' . h(agenda_lien('accueil')) . '">← Le site d’Apé’RAW</a></p></div></div></body></html>';
        exit;
    }
    $participant = ($m['role'] ?? '') === 'participant';
    $groupes = [
        'Mon espace' => $participant ? [
            'accueil' => ['/espace/', 'Accueil', 0],
            'partage' => ['?p=partage', 'Envoyer mes images', 0],
            'profil' => ['?p=profil', 'Mon profil', 0],
        ] : [
            'accueil' => ['/espace/', 'Accueil', 0],
            'partage' => ['?p=partage', 'Partage d’images', 0],
            'photos-soiree' => ['?p=photos-soiree', 'Photos de soirée', 0],
            'rendez-vous' => ['?p=rendez-vous', 'Rendez-vous', 0],
            'annuaire' => ['?p=annuaire', 'Annuaire', 0],
            'profil' => ['?p=profil', 'Mon profil', 0],
        ],
    ];
    if (est_bureau($m)) {
        $groupes['Bureau'] = [
            'bureau' => ['?p=bureau', 'Tableau de bord', 0],
            'calendrier' => ['?p=calendrier', 'Calendrier de l’asso', function_exists('calendrier_en_retard') ? calendrier_en_retard() : 0],
            'publications' => ['?p=publications', 'Publications Insta', function_exists('publications_en_retard') ? count(publications_en_retard()) : 0],
            'membres' => ['?p=membres', 'Membres', count(demandes_en_attente())],
            'participants' => ['?p=participants', 'Participants', function_exists('participants_qui_veulent_adherer') ? count(participants_qui_veulent_adherer()) : 0],
            'dates' => ['?p=dates', 'Dates et éditions', 0],
            'partages' => ['?p=partages', 'Images de l’apéro', 0],
            'photos-recues' => ['?p=photos-recues', 'Photos reçues', 0],
            'ecrire' => ['?p=ecrire', 'Écrire aux membres', 0],
            'reunions' => ['?p=reunions', 'Réunions', 0],
            'documents' => ['?p=documents', 'Documents', 0],
        ];
    }
    $nav = '';
    foreach ($groupes as $nom => $liens) {
        $nav .= '<div class="groupe"><h4>' . h($nom) . '</h4>';
        foreach ($liens as $k => [$url, $libelle, $n]) {
            $nav .= '<a href="' . $url . '"' . ($k === $actif ? ' aria-current="page"' : '') . '><span>' . h($libelle) . '</span>' . ($n > 0 ? '<span class="pastille">' . $n . '</span>' : '') . '</a>';
        }
        $nav .= '</div>';
    }
    echo debut_html($titre) . '
<div class="app">
<aside class="barre">
' . logo_html() . '<p class="sous-logo">' . ($participant ? 'Espace participant' : 'Espace membre') . '</p>
<div class="qui">' . avatar($m) . '<div><small>' . h(titre_bureau($m)) . '</small><b>' . h(nom_complet($m)) . '</b></div></div>
<details class="menu" open><summary class="mono">Menu</summary><nav aria-label="Menu de l’espace membre">' . $nav . '</nav></details>
<div class="bas-barre"><a class="mono" href="' . h(agenda_lien('accueil')) . '">Le site</a><form method="post" action="/espace/"><input type="hidden" name="action" value="deconnexion">' . champ_jeton() . '<button type="submit" class="lien">Sortir</button></form></div>
</aside>
<main><div class="vue">' . $contenu . '</div></main>
</div>
<script>
if (window.matchMedia("(max-width: 900px)").matches) { var d = document.querySelector(".menu"); if (d) d.removeAttribute("open"); }
</script>
</body>
</html>';
    exit;
}
