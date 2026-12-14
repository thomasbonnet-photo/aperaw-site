<?php
// Apé'RAW · l'espace participant.
// Pour ceux qui n'adhèrent pas (ou pas encore) : un compte gratuit, ouvert tout de suite, avec sa photo de profil.
// Il n'apparaît ni dans l'annuaire ni sur le site. Il envoie ses images pour le prochain apéro, comme un membre :
// - son travail, pour le tour de table : montré à l'écran, effacé un mois après, aucun original gardé ;
// - ou ses photos d'une soirée Apé'RAW : montrées aussi, et les originaux partent dans le Drive de l'asso,
//   rangés dans un dossier « Prénom Nom · Apé'RAW du 13 janvier 2027 ».
// Un participant est un compte de membres.json avec le rôle « participant ».
declare(strict_types=1);

const RAPPEL_JOURS_AVANT = 2;         // le mail avant l'apéro : le lundi pour un mercredi
const ORIGINAL_MAX_OCTETS = 40 * 1024 * 1024;
const ORIGINAL_ESSAIS_MAX = 12;       // échecs côté Google : après, l'original reste sur le serveur et le bureau le voit
const DRIVE_DOSSIER = 'https://drive.google.com/drive/folders/1WiSRf6XEHsVbYZyUWNSZgogxw-6FGpyD';

// ======================================================================
// Qui est participant
// ======================================================================

function est_participant(?array $m): bool
{
    return $m !== null && ($m['role'] ?? '') === 'participant';
}

/** Les participants, du plus récent au plus ancien. */
function participants(): array
{
    $liste = array_values(array_filter(membres(), 'est_participant'));
    usort($liste, function ($a, $b) {
        return strcmp((string) ($b['cree'] ?? ''), (string) ($a['cree'] ?? ''));
    });
    return $liste;
}

/** Ceux qui ont demandé à adhérer depuis leur espace participant. */
function participants_qui_veulent_adherer(): array
{
    return array_values(array_filter(participants(), function ($m) {
        return !empty($m['participant']['adhesion_demandee']);
    }));
}

/** Une fois par jour : un compte participant jamais ouvert (mot de passe jamais choisi) est effacé au bout d'un mois. */
function participants_nettoyer(): void
{
    $limite = date('c', strtotime('-30 days'));
    foreach (participants() as $m) {
        if (empty($m['hash']) && (string) ($m['cree'] ?? '') < $limite) {
            retirer_membre_partout((string) $m['id']);
        }
    }
}

/** Le nom sous lequel ses images sont créditées : « Prénom Nom · @compte ». */
function credit(array $m): string
{
    $insta = trim(ltrim(trim((string) ($m['profil']['instagram'] ?? '')), '@'));
    if (preg_match('#instagram\.com/([A-Za-z0-9._]+)#', $insta, $x)) {
        $insta = $x[1];
    }
    return nom_complet($m) . (preg_match('/^[A-Za-z0-9._]{1,30}$/', $insta) ? ' · @' . $insta : '');
}

// ======================================================================
// L'apéro où passeront ses images : le prochain dont le partage est encore ouvert
// ======================================================================

/** Le premier apéro après $date (saisi par le bureau, ou à défaut le 2e mercredi du mois suivant). */
function apero_apres(string $date): array
{
    $mieux = null;
    foreach (agenda_toutes() as $e) {
        if (($e['type'] ?? '') === 'apero' && ($e['date'] ?? '') > $date && (!$mieux || $e['date'] < $mieux['date'])) {
            $mieux = $e;
        }
    }
    $defaut = agenda_apero_par_defaut(agenda_deuxieme_mercredi(plus_jours($date, 1)));
    return $mieux && $mieux['date'] <= $defaut['date'] ? $mieux : ($mieux ?: $defaut);
}

function apero_pour_participant(): array
{
    $e = apero_du_partage();
    return partage_ferme($e) ? apero_apres((string) $e['date']) : $e;
}

/** Le dossier du Drive : « Prénom Nom · Apé’RAW du 13 janvier 2027 ». */
function dossier_drive(array $m, array $e): string
{
    return nom_complet($m) . ' · Apé’RAW du ' . date_simple((string) $e['date']);
}

/** L'envoi d'un participant (le niveau de retour par défaut : « je montre, c'est tout »). */
function envoi_participant(string $eid, string $mid): array
{
    $e = envoi_partage($eid, $mid);
    $e['niveau'] = $e['niveau'] !== '' ? $e['niveau'] : '1';
    return $e;
}

// ======================================================================
// Les originaux : une file d'attente sur le serveur, puis le Drive
// ======================================================================

function originaux(): array
{
    return lire_json(fichier('originaux.json'))['liste'] ?? [];
}

function chemin_original(array $o): string
{
    return fichier('originaux/' . $o['id'] . '.' . $o['ext']);
}

/** Un nom de fichier propre pour le Drive (lettres, chiffres, espaces, . _ -). */
function nom_fichier_propre(string $nom, string $ext): string
{
    $base = pathinfo($nom, PATHINFO_FILENAME);
    $base = preg_replace('/[^\p{L}\p{N} ._-]+/u', ' ', (string) $base);
    $base = trim((string) preg_replace('/\s+/', ' ', (string) $base), ' .-_');
    return mb_substr($base !== '' ? $base : 'image', 0, 80) . '.' . $ext;
}

/** Le type d'un original : on garde le fichier tel quel (JPG, PNG, WebP, TIFF ou HEIC d'iPhone). */
function type_original(string $tmp): string
{
    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_TIFF_II => 'tif', IMAGETYPE_TIFF_MM => 'tif'];
    if ($info && isset($types[$info[2]])) {
        return $types[$info[2]];
    }
    $debut = (string) @file_get_contents($tmp, false, null, 0, 32);
    if (substr($debut, 4, 4) === 'ftyp' && preg_match('/^(heic|heix|hevc|heif|mif1|msf1)/', substr($debut, 8, 4))) {
        return 'heic';
    }
    return '';
}

/** Met un original en file d'attente pour le Drive. $image : le nom de la version allégée de l'apéro. */
function original_ajouter(array $m, array $e, string $tmp, string $nom, string $ext, string $image): void
{
    $id = nouvel_id('o');
    $o = ['id' => $id, 'membre' => (string) $m['id'], 'eid' => (string) $e['id'], 'date' => (string) $e['date'],
        'dossier' => dossier_drive($m, $e), 'nom' => nom_fichier_propre($nom, $ext), 'ext' => $ext,
        'taille' => (int) filesize($tmp), 'image' => $image, 'credit' => credit($m), 'le' => date('c'),
        'statut' => 'attente', 'essais' => 0, 'prochain' => 0];
    creer_dossier(fichier('originaux'));
    $dest = chemin_original($o);
    if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : rename($tmp, $dest))) {
        journal_noter_si_possible('Original pas enregistré : ' . $o['nom']);
        return;
    }
    chmod($dest, 0600);
    modifier_json('originaux.json', function (array &$d) use ($o) {
        $d['liste'][] = $o;
    });
}

/** Retire de la file les originaux pas encore partis (une image retirée, un compte fermé). Ceux du Drive restent. */
function originaux_retirer(callable $quels): void
{
    $partis = modifier_json('originaux.json', function (array &$d) use ($quels) {
        $garde = [];
        $retires = [];
        foreach ($d['liste'] ?? [] as $o) {
            ($o['statut'] !== 'envoye' && $quels($o)) ? $retires[] = $o : $garde[] = $o;
        }
        $d['liste'] = $garde;
        return $retires;
    });
    foreach ($partis as $o) {
        if (is_file(chemin_original($o))) {
            unlink(chemin_original($o));
        }
    }
}

function originaux_retirer_membre(string $mid): void
{
    if (is_file(fichier('originaux.json'))) {
        originaux_retirer(function ($o) use ($mid) {
            return $o['membre'] === $mid;
        });
    }
}

/** Le lien que le script Google suit pour récupérer un original : signé, valable une heure. */
function original_lien(array $o): string
{
    $exp = time() + 3600;
    return site_url() . '/espace/?p=original&id=' . rawurlencode((string) $o['id']) . '&exp=' . $exp . '&s=' . hash_hmac('sha256', 'original' . $o['id'] . '.' . $exp, secret());
}

/** Sert un original au script Google (sans compte : c'est la signature qui ouvre). */
function original_servir(): void
{
    $id = (string) ($_GET['id'] ?? '');
    $exp = (int) ($_GET['exp'] ?? 0);
    $s = (string) ($_GET['s'] ?? '');
    if (!preg_match('/^o[a-f0-9]{12}$/', $id) || $exp < time() || !hash_equals(hash_hmac('sha256', 'original' . $id . '.' . $exp, secret()), $s)) {
        http_response_code(403);
        exit;
    }
    foreach (originaux() as $o) {
        if ($o['id'] === $id && $o['statut'] !== 'envoye') {
            $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'tif' => 'image/tiff', 'heic' => 'image/heic'];
            servir_fichier(chemin_original($o), $types[$o['ext']] ?? 'application/octet-stream', (string) $o['nom'], true);
        }
    }
    http_response_code(404);
    exit;
}

/** Le pont vers le Drive : la clé partagée avec le script Google (fichier drive.json, hors du site). */
function drive_cle(): string
{
    return (string) (lire_json(fichier('drive.json'))['cle'] ?? '');
}

/** Le dernier passage du script Google (horodatage), ou 0. */
function drive_dernier_passage(): int
{
    $f = fichier('.drive-passage');
    return is_file($f) ? (int) filemtime($f) : 0;
}

/** Branché : une clé, et le script est passé depuis moins d'une heure (il passe tous les quarts d'heure). */
function drive_branche(): bool
{
    return drive_cle() !== '' && drive_dernier_passage() > time() - 3600;
}

/**
 * Ce que le script Google demande au site, tous les quarts d'heure (POST, JSON, avec la clé) :
 * - « liste » : les originaux qui attendent, avec pour chacun un lien signé pour le télécharger ;
 * - « fait » : un original est rangé dans le Drive (le serveur l'efface), ou n'a pas pu l'être.
 * Le site n'appelle jamais Google : c'est le script, au nom de Thomas, qui vient chercher.
 */
function drive_repondre(): void
{
    if (trop_d_essais('drive', 20)) {
        http_response_code(429);
        repondre_json(['ok' => false, 'erreur' => 'trop d’essais']);
    }
    $m = json_decode((string) file_get_contents('php://input'), true);
    $cle = drive_cle();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_array($m) || $cle === '' || !hash_equals($cle, (string) ($m['cle'] ?? ''))) {
        noter_essai('drive');
        http_response_code(403);
        repondre_json(['ok' => false, 'erreur' => 'clé refusée']);
    }
    touch(fichier('.drive-passage'));
    if (($m['quoi'] ?? '') === 'liste') {
        $liste = [];
        foreach (originaux() as $o) {
            if ($o['statut'] === 'attente' && is_file(chemin_original($o)) && count($liste) < 10) {
                $liste[] = ['id' => $o['id'], 'url' => original_lien($o), 'dossier' => $o['dossier'], 'nom' => $o['nom'], 'taille' => $o['taille'], 'credit' => $o['credit']];
            }
        }
        repondre_json(['ok' => true, 'originaux' => $liste]);
    }
    if (($m['quoi'] ?? '') === 'fait') {
        $id = (string) ($m['id'] ?? '');
        $drive = (string) ($m['drive'] ?? '');
        $erreur = mb_substr((string) ($m['erreur'] ?? ''), 0, 200);
        $o = modifier_json('originaux.json', function (array &$d) use ($id, $drive, $erreur) {
            foreach ($d['liste'] ?? [] as $i => $x) {
                if ($x['id'] !== $id || $x['statut'] === 'envoye') {
                    continue;
                }
                if ($drive !== '') {
                    $d['liste'][$i] = array_merge($x, ['statut' => 'envoye', 'drive' => $drive, 'envoye_le' => date('c')]);
                    unset($d['liste'][$i]['erreur']);
                } else {
                    $n = (int) $x['essais'] + 1;
                    $d['liste'][$i] = array_merge($x, ['essais' => $n, 'erreur' => $erreur !== '' ? $erreur : 'inconnue', 'statut' => $n >= ORIGINAL_ESSAIS_MAX ? 'bloque' : 'attente']);
                }
                // On ne garde la trace des originaux partis que trois mois.
                $limite = date('c', strtotime('-90 days'));
                $d['liste'] = array_values(array_filter($d['liste'], function ($y) use ($limite) {
                    return $y['statut'] !== 'envoye' || (string) ($y['envoye_le'] ?? '') > $limite;
                }));
                return $x;
            }
            return null;
        });
        if ($o && $drive !== '' && is_file(chemin_original($o))) {
            unlink(chemin_original($o));
        }
        if ($o && $drive === '') {
            journal_noter_si_possible('Drive : ' . $o['nom'] . ' pas rangé (' . ($erreur !== '' ? $erreur : 'inconnue') . ')');
        }
        repondre_json(['ok' => (bool) $o]);
    }
    repondre_json(['ok' => false, 'erreur' => 'demande inconnue']);
}

/** L'état des originaux, pour la surveillance : rien de personnel, des nombres. */
function originaux_etat(): array
{
    $l = originaux();
    $plus_vieux = '';
    foreach ($l as $o) {
        if ($o['statut'] === 'attente' && ($plus_vieux === '' || $o['le'] < $plus_vieux)) {
            $plus_vieux = $o['le'];
        }
    }
    $passage = drive_dernier_passage();
    return [
        'branche' => drive_branche(),
        'attente' => count(array_filter($l, function ($o) {
            return $o['statut'] === 'attente';
        })),
        'attente_heures' => $plus_vieux === '' ? 0 : (int) floor((time() - strtotime($plus_vieux)) / 3600),
        'bloques' => count(array_filter($l, function ($o) {
            return $o['statut'] === 'bloque';
        })),
        'passage_minutes' => $passage ? (int) floor((time() - $passage) / 60) : -1,
    ];
}

// ======================================================================
// Les actions d'un participant connecté
// ======================================================================

/** Répond au script d'envoi (JSON) ; ne revient pas. */
function repondre_json(array $r): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Ajoute une image. $original : le fichier tel qu'envoyé (absent pour le tour de table, où le navigateur n'envoie
 * que la version allégée) ; $leger : la version allégée faite par le navigateur. Sans elle, le serveur la fait.
 * $garder : photos de soirée, l'original part au Drive. Renvoie '' si c'est bon, sinon le message d'erreur.
 */
function participant_ajouter_image(array $moi, array $e, ?array $original, ?array $leger, bool $garder): string
{
    $recu = function (?array $f): bool {
        return $f !== null && (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
    };
    if ($garder || !$recu($leger)) {
        if (!$recu($original)) {
            return (int) ($original['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'elle dépasse 40 Mo' : 'elle n’est pas arrivée en entier';
        }
        if ((int) $original['size'] > ORIGINAL_MAX_OCTETS) {
            return 'elle dépasse 40 Mo';
        }
    }
    $ext = '';
    if ($garder) {
        $ext = type_original((string) $original['tmp_name']);
        if ($ext === '') {
            journal_noter_si_possible('Original refusé (pas une image) : ' . mb_substr((string) ($original['name'] ?? ''), 0, 80));
            return 'ce n’est pas une image (JPG, PNG, WebP, TIFF ou HEIC)';
        }
    }
    $erreur = '';
    $img = ouvrir_image_envoyee($recu($leger) ? $leger : $original, $erreur);
    if (!$img) {
        return $ext === 'heic' ? 'ton navigateur n’a pas su la lire : envoie-la en JPG' : mb_strtolower(rtrim($erreur, '.'));
    }
    $eid = (string) $e['id'];
    $nom = $moi['id'] . '-' . bin2hex(random_bytes(4)) . '.jpg';
    enregistrer_jpeg($img, dossier_partage($eid) . '/' . $nom, 2560, false, 88);
    enregistrer_jpeg($img, dossier_partage($eid) . '/petit/' . $nom, 600, false, 80);
    imagedestroy($img);
    if ($garder) {
        original_ajouter($moi, $e, (string) $original['tmp_name'], (string) ($original['name'] ?? 'image'), $ext, $nom);
    }
    return '';
}

/** Les actions propres au participant. Ne revient que pour les actions communes (photo, mot de passe, sortir…). */
function actions_participant(array $moi, string $action): void
{
    $e = apero_pour_participant();
    $eid = (string) $e['id'];
    $mid = (string) $moi['id'];
    switch ($action) {
        case 'participant-infos':
            $usage = ($_POST['usage'] ?? '') === 'soiree' ? 'soiree' : 'travail';
            $avant = envoi_participant($eid, $mid);
            if ($usage !== $avant['usage'] && count(images_partagees($eid)[$mid] ?? []) > 0) {
                aller('/espace/?p=partage&ok=usage-fige');
            }
            $serie = ($_POST['genre'] ?? '') === 'serie';
            $texte = texte_long('texte', 300);
            $niveau = isset(NIVEAUX_RETOUR[(string) ($_POST['niveau'] ?? '')]) ? (string) $_POST['niveau'] : '1';
            if ($serie && $texte === '') {
                aller('/espace/?p=partage&ok=serie-titre');
            }
            if (!$serie && count(images_partagees($eid)[$mid] ?? []) > PARTAGE_MAX) {
                aller('/espace/?p=partage&ok=serie-trop');
            }
            creer_dossier(dossier_partage($eid));
            modifier_json('partages/' . $eid . '/infos.json', function (array &$d) use ($mid, $niveau, $texte, $serie, $usage) {
                $d[$mid] = ['niveau' => $niveau, 'texte' => $texte, 'serie' => $serie, 'usage' => $usage, 'le' => date('c')];
            });
            aller('/espace/?p=partage&ok=participant-infos');
            break;

        case 'participant-images':
            $ajax = ($_SERVER['HTTP_X_APERAW'] ?? '') === 'envoi';
            $envoi = envoi_participant($eid, $mid);
            $garder = $envoi['usage'] === 'soiree';
            $max = max_images($envoi);
            $deja = count(images_partagees($eid)[$mid] ?? []);
            if ($ajax) {
                if ($deja >= $max) {
                    repondre_json(['erreur' => 'tu as atteint le maximum pour cet apéro', 'plein' => true]);
                }
                $erreur = participant_ajouter_image($moi, $e, $_FILES['original'] ?? null, $_FILES['leger'] ?? null, $garder);
                repondre_json($erreur === '' ? ['ok' => true] : ['erreur' => $erreur]);
            }
            // Sans le script : le formulaire part en entier, le serveur fait tout.
            $n = 0;
            $resultat = 'participant-images';
            foreach (fichiers_envoyes('images') as $f) {
                if ($deja >= $max) {
                    $resultat = 'participant-trop';
                    break;
                }
                if (participant_ajouter_image($moi, $e, $f, null, $garder) !== '') {
                    $resultat = 'participant-partiel';
                    continue;
                }
                $deja++;
                $n++;
            }
            if ($n > 0) {
                mail_images_recues($moi, $e, $n);
            }
            aller('/espace/?p=partage&ok=' . ($n === 0 && $resultat === 'participant-images' ? 'participant-partiel' : $resultat) . '&n=' . $n);
            break;

        case 'participant-fin':
            $n = (int) ($_POST['n'] ?? 0);
            if ($n > 0) {
                mail_images_recues($moi, $e, $n);
            }
            repondre_json(['ok' => true]);
            break;

        case 'participant-retirer':
            $f = (string) ($_POST['f'] ?? '');
            if (preg_match('/^' . $mid . '-[a-f0-9]{8}\.jpg$/', $f)) {
                effacer_image_partagee($eid, $f);
                originaux_retirer(function ($o) use ($eid, $f) {
                    return $o['eid'] === $eid && $o['image'] === $f;
                });
            }
            aller('/espace/?p=partage&ok=image-retiree');
            break;

        case 'participant-adherer':
            modifier_membre($mid, function (array &$x) {
                $x['participant']['adhesion_demandee'] = date('c');
            });
            foreach (membres_du_bureau() ?: [['email' => EXPEDITEUR, 'prenom' => '']] as $b) {
                envoyer_mail((string) $b['email'], 'Un participant veut adhérer : ' . nom_complet($moi), 'Bonjour' . ($b['prenom'] !== '' ? ' ' . $b['prenom'] : '') . ",\n\n" . nom_complet($moi) . ' (' . $moi['email'] . ') a un compte participant et veut adhérer à l’asso.'
                    . "\n\nPour passer son compte en membre, en un clic :\n" . site_url() . "/espace/?p=participants\n\nIl recevra un mail avec la façon de régler la cotisation.", (string) $moi['email']);
            }
            aller('/espace/?ok=adhesion-demandee');
            break;

        case 'profil-participant':
            $erreurs = [];
            $prenom = champ('prenom', 60);
            $nom = champ('nom', 60);
            $email = mb_strtolower(champ('email', 120));
            $insta = champ('instagram', 80);
            if ($prenom === '' || $nom === '') {
                $erreurs[] = 'Il faut ton prénom et ton nom : ils créditent tes images.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreurs[] = 'L’e-mail n’est pas valide.';
            } elseif (($autre = membre_par_email($email)) && $autre['id'] !== $mid) {
                $erreurs[] = 'Cet e-mail est déjà celui d’un autre compte.';
            }
            if ($insta !== '' && instagram_url($insta) === '') {
                $erreurs[] = 'Le compte Instagram n’est pas valide (exemple : @aperawangers).';
            }
            if ($erreurs) {
                page_profil_participant(array_merge($moi, ['prenom' => $prenom, 'nom' => $nom, 'email' => $email, 'profil' => ['instagram' => $insta] + ($moi['profil'] ?? [])]), $erreurs);
            }
            modifier_membre($mid, function (array &$x) use ($prenom, $nom, $email, $insta) {
                $x['prenom'] = $prenom;
                $x['nom'] = $nom;
                $x['email'] = $email;
                $x['profil']['instagram'] = $insta;
            });
            aller('/espace/?p=profil&ok=profil');
            break;
    }
}

// ======================================================================
// Les mails
// ======================================================================

function lieu_horaire(array $e): string
{
    return trim(agenda_horaire($e) . ' · ' . agenda_typo((string) (($e['lieu'] ?? '') ?: 'WeForge')), ' ·');
}

/** Le mail « bien reçu », après un envoi d'images. */
function mail_images_recues(array $m, array $e, int $n): void
{
    $total = count(images_partagees((string) $e['id'])[$m['id']] ?? []);
    $envoi = envoi_participant((string) $e['id'], (string) $m['id']);
    envoyer_mail((string) $m['email'], 'Tes images sont bien arrivées', 'Bonjour ' . $m['prenom'] . ",\n\n"
        . ($n > 1 ? "Tes $n images sont bien arrivées" : 'Ton image est bien arrivée') . ($total > $n ? " ($total en tout pour cet apéro)" : '') . '. '
        . 'Elles passeront à l’écran de l’Apé’RAW du ' . agenda_date_longue((string) $e['date'], false) . ' ' . substr((string) $e['date'], 0, 4) . ' (' . lieu_horaire($e) . '), créditées à ton nom : ' . credit($m) . ".\n\n"
        . ($envoi['serie'] ? 'Ta série : « ' . $envoi['titre'] . " ».\n\n" : '')
        . 'Tu peux en retirer ou en ajouter jusqu’au jour même, midi : ' . site_url() . "/espace/?p=partage\n\n"
        . ($envoi['usage'] === 'soiree' ? "Ce sont des photos de soirée : leurs originaux sont rangés dans les archives de l’asso, et elles pourront servir à sa communication, toujours créditées.\n\n"
            : "Elles sont montrées à l’écran, puis effacées un mois après la soirée : l’asso ne garde rien.\n\n")
        . "À mercredi peut-être,\n" . signature_bureau());
}

/** Le mail avant chaque apéro, à chaque participant (une fois par apéro). */
function rappels_participants(): void
{
    $e = apero_du_partage();
    $auj = agenda_aujourdhui();
    if ($auj !== plus_jours((string) $e['date'], -RAPPEL_JOURS_AVANT) || (int) substr(maintenant(), 11, 2) < 9) {
        return;
    }
    $eid = (string) $e['id'];
    $par = null;
    foreach (participants() as $m) {
        if (($m['statut'] ?? '') !== 'actif' || empty($m['hash']) || ($m['participant']['rappel'] ?? '') === $eid) {
            continue;
        }
        // On note d'abord (sous verrou) : deux visites en même temps n'envoient pas deux mails.
        $a_envoyer = modifier_membre((string) $m['id'], function (array &$x) use ($eid) {
            if (($x['participant']['rappel'] ?? '') === $eid) {
                return false;
            }
            $x['participant']['rappel'] = $eid;
            return true;
        });
        if (!$a_envoyer) {
            continue;
        }
        $par = $par ?? images_partagees($eid);
        $n = count($par[$m['id']] ?? []);
        envoyer_mail((string) $m['email'], 'Apé’RAW ' . agenda_date_longue((string) $e['date'], false), 'Bonjour ' . $m['prenom'] . ",\n\n"
            . 'Le prochain Apé’RAW, c’est ' . agenda_date_longue((string) $e['date'], false) . ' (' . lieu_horaire($e) . "). Gratuit, ouvert à tous.\n\n"
            . ($n > 0 ? ($n > 1 ? "Tes $n images passeront" : 'Ton image passera') . ' à l’écran ce soir-là.'
                : 'Tu as des images d’une soirée ? Envoie-les avant le jour même, midi : elles passeront à l’écran.')
            . "\n" . site_url() . "/espace/?p=partage\n\n" . signature_bureau());
    }
}

// ======================================================================
// Les pages
// ======================================================================

function texte_accord(): string
{
    return 'J’accepte qu’Apé’RAW montre les images que j’envoie à l’écran des apéros, toujours en me créditant. Mes photos d’une soirée Apé’RAW pourront aussi servir à sa communication, toujours créditées. Les personnes reconnaissables sur mes images sont d’accord.';
}

function page_participer(array $erreurs, bool $envoyee): void
{
    if ($envoyee) {
        page('Compte créé', titre_page('Espace participant', 'Regarde tes mails', 'Un mail vient de partir avec un lien pour choisir ton mot de passe (valable 14 jours). Ensuite, tu pourras envoyer tes images. Pense à regarder dans les indésirables.'));
    }
    page('Participer', titre_page('Espace participant', 'Envoyer tes images', 'Tu veux présenter ton travail au tour de table du prochain apéro ? Ou tu as fait des photos pendant une soirée ? Crée ton compte participant, gratuit : tes images passeront à l’écran, créditées à ton nom. Ce n’est pas une adhésion : tu n’apparais ni dans l’annuaire ni sur le site.')
        . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=participer" class="champs panneau">
<input type="hidden" name="action" value="participer"><input type="hidden" name="t" value="' . time() . '">
<p class="cache" aria-hidden="true"><label for="site_web">Ne pas remplir</label><input type="text" id="site_web" name="site_web" tabindex="-1" autocomplete="off"></p>
<div class="ligne">' . f_texte('prenom', 'Prénom', champ('prenom', 60), 'text', 'autocomplete="given-name" required maxlength="60"') . f_texte('nom', 'Nom', champ('nom', 60), 'text', 'autocomplete="family-name" required maxlength="60"') . '</div>
' . f_texte('email', 'Ton e-mail', champ('email', 120), 'email', 'autocomplete="email" required maxlength="120"') . '
' . f_texte('instagram', 'Ton Instagram (facultatif)', champ('instagram', 80), 'text', 'placeholder="@ton.compte" maxlength="80"', 'Pour te créditer : « Prénom Nom · @ton.compte ».') . '
' . f_case('charte', 'J’ai lu et j’accepte <a href="' . h(agenda_lien('esprit')) . '#charte" target="_blank" rel="noopener">la charte Apé’RAW</a>.', ($_POST['charte'] ?? '') === 'oui', true) . '
' . f_case('accord', h(texte_accord()), ($_POST['accord'] ?? '') === 'oui', true) . '
<p class="note">Ton nom, ton e-mail et ta photo de profil restent sur le serveur du site, en France ; seul le bureau les voit. Ton travail est seulement montré, puis effacé un mois après ; seules tes photos de soirée sont gardées, dans les archives de l’asso. Le détail : <a href="' . h(agenda_lien('mentions-legales')) . '#donnees">tes données</a>.</p>
<div class="boutons"><button type="submit" class="bouton plein">Créer mon compte</button><a class="mono" href="/espace/">J’ai déjà un compte</a></div>
</form>');
}

function page_accueil_participant(array $moi): void
{
    $e = apero_pour_participant();
    $num = numero_edition($e);
    $n = count(images_partagees((string) $e['id'])[$moi['id']] ?? []);
    $envoi = envoi_participant((string) $e['id'], (string) $moi['id']);
    $html = titre_page('Espace participant', 'Salut ' . $moi['prenom']) . messages_ok();
    if (!is_file(photo_profil((string) $moi['id']))) {
        $html .= bandeau('Ajoute <a href="?p=profil">ta photo de profil</a> : le bureau saura qui a envoyé quoi.');
    }
    $html .= '<div class="grille"><div class="panneau sombre"><p class="surtitre" style="color: var(--rouge)">' . h($num !== '' ? 'Prochain apéro · ' . $num : 'Prochain apéro') . '</p>'
        . '<p class="grand">' . h(agenda_date_longue((string) $e['date'])) . '</p><p>' . h(lieu_horaire($e)) . '</p>'
        . '<p class="aide">' . ($n > 0 ? 'Tu as envoyé ' . $n . ' image' . ($n > 1 ? 's' : '') . ' sur ' . max_images($envoi) . ' pour cet apéro.' : 'Ton travail pour le tour de table, ou tes photos d’une soirée : envoie-les avant le jour même, midi, elles passeront à l’écran ce soir-là.') . '</p>'
        . '<p><a class="bouton" href="?p=partage">Envoyer mes images</a></p></div>';
    $demande = !empty($moi['participant']['adhesion_demandee']);
    $html .= '<div class="panneau"><p class="surtitre">Adhérer ?</p><p class="aide">L’apéro reste gratuit. Adhérer, c’est soutenir l’asso et avoir l’annuaire des membres, la priorité sur les petits formats et le premier accès aux workshops. Ton compte devient celui d’un membre, sans rien perdre.</p>'
        . ($demande ? '<p><span class="tag vert">Demandé</span>le bureau te répond vite.</p>'
            : '<form method="post" action="/espace/"><input type="hidden" name="action" value="participant-adherer">' . champ_jeton() . '<button type="submit" class="bouton">Je veux adhérer</button></form>')
        . '</div></div>';
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    [$a_venir] = agenda_a_venir($dates);
    $lignes = '';
    foreach (array_slice($a_venir, 0, 6) as $x) {
        $lignes .= ligne_rdv($x, $numeros, '');
    }
    $html .= '<div class="panneau"><h2>Les prochaines dates</h2>' . ($lignes !== '' ? '<div>' . $lignes . '</div>' : '<p class="aide">Les prochaines dates arrivent bientôt.</p>')
        . '<p class="aide">Le détail et les inscriptions : <a href="' . h(agenda_lien('agenda')) . '">l’agenda du site</a>. Avant chaque apéro, tu reçois un petit mail.</p></div>';
    page('Accueil', $html, 'accueil');
}

function page_envoi_participant(array $moi): void
{
    $e = apero_pour_participant();
    $eid = (string) $e['id'];
    $num = numero_edition($e);
    $mes = images_partagees($eid)[$moi['id']] ?? [];
    $envoi = envoi_participant($eid, (string) $moi['id']);
    $max = max_images($envoi);
    $html = titre_page('Espace participant', 'Envoyer mes images', 'Pour l’Apé’RAW du ' . h(agenda_date_longue((string) $e['date'], false)) . ($num !== '' ? ' (' . h($num) . ')' : '') . ', jusqu’au jour même, midi : ton travail pour le tour de table, ou tes photos d’une soirée. '
        . PARTAGE_MAX . ' images au plus, ou ' . PARTAGE_SERIE_MAX . ' si c’est une série. Elles passent à l’écran créditées à ton nom : <b>' . h(credit($moi)) . '</b>.') . messages_ok();
    $choix = '';
    foreach (NIVEAUX_RETOUR as $k => [$titre, $detail]) {
        $choix .= '<label class="carte-choix"><input type="radio" name="niveau" value="' . $k . '"' . ($envoi['niveau'] === (string) $k ? ' checked' : '') . '><span><b>Niveau ' . $k . ' · « ' . h($titre) . ' »</b><br>' . h($detail) . '</span></label>';
    }
    $soiree = $envoi['usage'] === 'soiree';
    $fige = count($mes) > 0;
    $usages = '';
    foreach (['travail' => ['Mon travail, pour le tour de table', 'Montré à l’écran, puis effacé un mois après. L’asso ne garde rien.'],
        'soiree' => ['Mes photos d’une soirée Apé’RAW', 'Montrées à l’écran ; les originaux sont gardés dans les archives de l’asso, et peuvent servir à sa communication, toujours créditées.']] as $k => [$titre, $detail]) {
        $usages .= '<label class="carte-choix"><input type="radio" name="usage" value="' . $k . '"' . ($envoi['usage'] === $k ? ' checked' : '') . ($fige && $envoi['usage'] !== $k ? ' disabled' : '') . '><span><b>' . h($titre) . '</b><br>' . h($detail) . '</span></label>';
    }
    $html .= '<form method="post" action="/espace/?p=partage" class="champs panneau"><h2>Ton envoi</h2>
<input type="hidden" name="action" value="participant-infos">' . champ_jeton() . '
<fieldset><legend>Ce que tu montres</legend><div class="choix-colonne">' . $usages . '</div>' . ($fige ? '<p class="note">Pour changer, retire d’abord tes images.</p>' : '') . '</fieldset>
<fieldset><legend>Combien</legend><div class="choix-colonne">
<label class="carte-choix"><input type="radio" name="genre" value="images"' . ($envoi['serie'] ? '' : ' checked') . '><span><b>Des images différentes</b><br>' . PARTAGE_MAX . ' au plus, sans lien entre elles.</span></label>
<label class="carte-choix"><input type="radio" name="genre" value="serie"' . ($envoi['serie'] ? ' checked' : '') . '><span><b>Une série</b><br>' . PARTAGE_SERIE_MAX . ' au plus, avec un titre, présentées ensemble.</span></label>
</div></fieldset>
<div><label for="texte">Le titre de ta série, ou ce que tu as voulu raconter</label><textarea id="texte" name="texte" maxlength="300" placeholder="La RAW’clette, côté cuisine…">' . h($envoi['titre']) . '</textarea><p class="note">Affiché à l’écran avant tes images. Obligatoire pour une série.</p></div>
<fieldset><legend>Si tu es là ce soir-là : ton niveau de retour</legend><div class="choix-colonne">' . $choix . '</div></fieldset>
<div class="boutons"><button type="submit" class="bouton">Enregistrer</button></div>
</form>';
    $vignettes = '';
    foreach ($mes as $nom) {
        $vignettes .= '<div class="vignette"><img src="?p=image&amp;quoi=partage&amp;e=' . rawurlencode($eid) . '&amp;f=' . rawurlencode($nom) . '&amp;petit=1" alt="Une de tes images">'
            . '<form method="post" action="/espace/?p=partage"><input type="hidden" name="action" value="participant-retirer"><input type="hidden" name="f" value="' . h($nom) . '">' . champ_jeton() . '<button type="submit">Retirer</button></form></div>';
    }
    $html .= '<div class="panneau"><h2>Mes images · ' . count($mes) . ' sur ' . $max . '</h2>' . ($vignettes !== '' ? '<div class="vignettes">' . $vignettes . '</div>' : '<p class="aide">Aucune image pour l’instant.</p>') . '</div>';
    $reste = $max - count($mes);
    if ($reste > 0) {
        $html .= '<form method="post" action="/espace/?p=partage" enctype="multipart/form-data" class="panneau" id="envoi-participant" data-reste="' . $reste . '" data-usage="' . $envoi['usage'] . '">
<h2>Ajouter des images</h2>
<input type="hidden" name="action" value="participant-images">' . champ_jeton() . '
<div class="depot"><label for="images">Tes images (encore ' . $reste . ' possible' . ($reste > 1 ? 's' : '') . ')</label><input type="file" id="images" name="images[]" accept="image/*" multiple required>
<p class="note">' . ($soiree ? 'Des photos de soirée : envoie les originaux, 40 Mo au plus chacun. Une version allégée passe à l’écran, et l’original part dans les archives de l’asso. En wifi, c’est plus rapide.' : 'Ton travail : ton navigateur l’allège pour l’écran, tes originaux restent chez toi.') . ' Le format paysage remplit mieux l’écran.</p></div>
<div class="boutons"><button type="submit" class="bouton plein">Envoyer</button><span class="aide" id="etat-envoi" role="status"></span></div>
</form>' . script_envoi_originaux();
    } else {
        $html .= bandeau('Tu as envoyé le maximum pour cet apéro. Retires-en une pour en mettre une autre' . ($envoi['serie'] ? '.' : ', ou annonce une série (jusqu’à ' . PARTAGE_SERIE_MAX . ').'));
    }
    page('Envoyer mes images', $html, 'partage');
}

/**
 * Le script d'envoi des participants : une image à la fois, l'original en entier et, à côté,
 * une version allégée faite par le navigateur (le serveur n'a pas à ouvrir un fichier de 45 Mpx).
 * Sans navigateur récent, le formulaire part normalement et le serveur fait la version allégée.
 */
function script_envoi_originaux(): string
{
    return <<<'JS'
<script>
(function () {
  var f = document.getElementById("envoi-participant");
  if (!f || !window.FormData || !window.XMLHttpRequest || !window.Promise || !window.URL || !document.createElement("canvas").toBlob) return;
  var etat = document.getElementById("etat-envoi"), bouton = f.querySelector("button[type=submit]"), champ = f.querySelector("input[type=file]");
  var reste = parseInt(f.getAttribute("data-reste"), 10) || 0, garder = f.getAttribute("data-usage") === "soiree";
  function dire(t) { etat.textContent = t; }
  function rate(t) { dire(t); bouton.disabled = false; }
  function alleger(fichier) {
    return new Promise(function (ok) {
      var url = URL.createObjectURL(fichier), img = new Image();
      img.onload = function () {
        try {
          var r = Math.min(1, 2560 / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement("canvas");
          c.width = Math.max(1, Math.round(img.naturalWidth * r)); c.height = Math.max(1, Math.round(img.naturalHeight * r));
          var x = c.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url);
          c.toBlob(function (b) { c.width = c.height = 0; ok(b); }, "image/jpeg", 0.88);
        } catch (e) { URL.revokeObjectURL(url); ok(null); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); ok(null); };
      img.src = url;
    });
  }
  function poster(d, suivi) {
    return new Promise(function (ok) {
      var xhr = new XMLHttpRequest();
      xhr.open("POST", f.action);
      xhr.setRequestHeader("X-Aperaw", "envoi");
      xhr.timeout = 300000;
      if (suivi) xhr.upload.onprogress = function (e) { if (e.lengthComputable) suivi(Math.round(e.loaded / e.total * 100)); };
      xhr.onload = function () { var r = null; try { r = JSON.parse(xhr.responseText); } catch (e) {} ok(r || { erreur: "Le serveur n’a pas accepté l’envoi (code " + xhr.status + ")." }); };
      xhr.onerror = function () { ok({ erreur: "La connexion a coupé pendant l’envoi. Réessaie, si possible en wifi." }); };
      xhr.ontimeout = function () { ok({ erreur: "L’envoi est trop long : la connexion est lente. Réessaie en wifi." }); };
      xhr.send(d);
    });
  }
  f.addEventListener("submit", function (ev) {
    var liste = Array.prototype.slice.call(champ.files || []);
    if (!liste.length) return;
    ev.preventDefault();
    if (liste.length > reste) { dire("Tu peux encore en envoyer " + reste + " : choisis-en moins."); return; }
    for (var k = 0; garder && k < liste.length; k++) {
      if (liste[k].size > 40 * 1024 * 1024) { dire("« " + liste[k].name + " » dépasse 40 Mo. Choisis une version plus légère."); return; }
    }
    bouton.disabled = true;
    var i = 0, arrivees = 0, soucis = [];
    function suivant() {
      if (i >= liste.length) { fin(); return; }
      var n = "Image " + (i + 1) + " sur " + liste.length;
      dire(n + " : préparation…");
      alleger(liste[i]).then(function (leger) {
        var d = new FormData();
        d.append("action", "participant-images");
        d.append("jeton", f.querySelector("input[name=jeton]").value);
        if (leger) d.append("leger", leger, "leger.jpg");
        if (garder || !leger) {
          if (liste[i].size > 40 * 1024 * 1024) return { erreur: "elle dépasse 40 Mo" };
          d.append("original", liste[i], liste[i].name);
        }
        return poster(d, function (p) { dire(n + " : envoi " + p + " %"); });
      }).then(function (r) {
        if (r && r.ok) { arrivees++; } else { soucis.push("« " + liste[i].name + " » : " + ((r && r.erreur) || "pas arrivée")); }
        if (r && r.plein) { i = liste.length; } else { i++; }
        suivant();
      });
    }
    function fin() {
      if (!arrivees) { rate(soucis.join(" ") || "Rien n’est arrivé. Réessaie."); return; }
      dire("C’est arrivé, on vérifie…");
      var d = new FormData();
      d.append("action", "participant-fin");
      d.append("jeton", f.querySelector("input[name=jeton]").value);
      d.append("n", String(arrivees));
      poster(d).then(function () {
        window.location = "/espace/?p=partage&ok=" + (soucis.length ? "participant-partiel" : "participant-images") + "&n=" + arrivees;
      });
    }
    suivant();
  });
})();
</script>
JS;
}

function page_profil_participant(array $moi, array $erreurs = [], array $erreurs_mdp = [], string $erreur_photo = ''): void
{
    $a_photo = is_file(photo_profil((string) $moi['id']));
    $html = titre_page('Espace participant', 'Mon profil', 'Seul le bureau voit ton profil. Tes images passent à l’écran créditées à ton nom : <b>' . h(credit($moi)) . '</b>.') . messages_ok();
    $html .= '<div class="panneau"><h2>Ma photo</h2>' . ($erreur_photo !== '' ? bandeau(h($erreur_photo), true) : '') . '
<div class="photo-profil">' . avatar($moi) . '
<form method="post" action="/espace/?p=profil" enctype="multipart/form-data" class="champs" style="flex: 1 1 260px" id="envoi-photo">
<input type="hidden" name="action" value="photo">' . champ_jeton() . '
<div><label for="photo">' . ($a_photo ? 'Changer de photo' : 'Ajouter une photo') . '</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" required><p class="note">Une photo de toi, visage bien visible. Elle est recadrée en carré, au centre.</p></div>
<div class="boutons"><button type="submit" class="bouton plein">Envoyer</button><span class="aide" role="status"></span></div>
</form>' . script_envoi_images() . '<script>aperawEnvoi(document.getElementById("envoi-photo"), 1200, 0.88);</script>' . ($a_photo ? '<form method="post" action="/espace/?p=profil"><input type="hidden" name="action" value="photo-retirer">' . champ_jeton() . '<button type="submit" class="lien">Retirer ma photo</button></form>' : '') . '
</div></div>';
    $html .= '<form method="post" action="/espace/?p=profil" class="champs panneau">' . erreurs_html($erreurs) . '
<h2>Mes infos</h2>
<input type="hidden" name="action" value="profil-participant">' . champ_jeton() . '
<div class="ligne">' . f_texte('prenom', 'Prénom', (string) $moi['prenom'], 'text', 'autocomplete="given-name" required maxlength="60"') . f_texte('nom', 'Nom', (string) $moi['nom'], 'text', 'autocomplete="family-name" required maxlength="60"') . '</div>
' . f_texte('email', 'E-mail (sert aussi à te connecter)', (string) $moi['email'], 'email', 'autocomplete="email" required maxlength="120"') . '
' . f_texte('instagram', 'Instagram', (string) ($moi['profil']['instagram'] ?? ''), 'text', 'placeholder="@ton.compte" maxlength="80"', 'Pour te créditer.') . '
<div class="boutons"><button type="submit" class="bouton plein">Enregistrer</button></div>
</form>
<form method="post" action="/espace/?p=profil" class="champs panneau">' . erreurs_html($erreurs_mdp) . '
<h2>Mot de passe</h2>
<input type="hidden" name="action" value="changer-mdp">' . champ_jeton() . '
<input type="text" name="identifiant" value="' . h((string) $moi['email']) . '" autocomplete="username" hidden>
<div><label for="actuel">Mot de passe actuel</label><input type="password" id="actuel" name="actuel" autocomplete="current-password" required></div>
<div class="ligne"><div><label for="mdp">Nouveau</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required></div><div><label for="mdp2">Encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div></div>
<div class="boutons"><button type="submit" class="bouton">Changer</button></div>
</form>
<p class="aide">Tu as accepté la charte et l’accord pour tes images le ' . h(date_simple(substr((string) ($moi['participant']['accord'] ?? $moi['cree'] ?? ''), 0, 10))) . '. <a href="?p=quitter">Supprimer mon compte</a></p>';
    page('Mon profil', $html, 'profil');
}

// ---------- Le bureau ----------

function page_participants(): void
{
    $html = titre_page('Bureau', 'Participants', 'Ceux qui envoient leurs images sans adhérer. Leur compte s’ouvre tout de suite ; ils n’apparaissent ni dans l’annuaire ni sur le site. Leurs images passent dans « Images de l’apéro », et leurs originaux partent dans le Drive.') . messages_ok();
    $liste = originaux();
    $attente = count(array_filter($liste, function ($o) {
        return $o['statut'] === 'attente';
    }));
    $bloques = array_values(array_filter($liste, function ($o) {
        return $o['statut'] === 'bloque';
    }));
    $partis = count(array_filter($liste, function ($o) {
        return $o['statut'] === 'envoye';
    }));
    $html .= '<div class="panneau"><h2>Les originaux dans le Drive</h2>'
        . (drive_branche() ? '<p><span class="tag vert">Branché</span>' . $partis . ' rangé' . ($partis > 1 ? 's' : '') . ' ces trois derniers mois' . ($attente ? ', ' . $attente . ' en attente (le script passe tous les quarts d’heure)' : '') . '.</p>'
            : '<p><span class="tag rouge">Pas encore branché</span>' . ($attente ? $attente . ' original' . ($attente > 1 ? 'aux attendent' : ' attend') . ' sur le serveur ; ils partiront dès que le Drive sera branché.' : 'Les originaux attendront sur le serveur.') . '</p>')
        . ($bloques ? bandeau(count($bloques) . ' original' . (count($bloques) > 1 ? 'aux ne partent' : ' ne part') . ' pas : « ' . h((string) $bloques[0]['erreur']) . ' ». Ils restent sur le serveur, dans aperaw-donnees/originaux.', true) : '')
        . '<p><a class="bouton" href="' . DRIVE_DOSSIER . '" target="_blank" rel="noopener">Ouvrir le dossier du Drive</a></p></div>';
    $ps = participants();
    $e = apero_pour_participant();
    $par = images_partagees((string) $e['id']);
    $lignes = '';
    foreach ($ps as $m) {
        $n = count($par[$m['id']] ?? []);
        $etat = empty($m['hash']) ? '<span class="tag gris">Pas encore entré</span>' : '';
        $demande = !empty($m['participant']['adhesion_demandee']);
        $lignes .= '<div class="ligne-carte"><div class="quoi">' . avatar($m) . '<div><div class="nom">' . h(credit($m)) . '</div><div class="quand">' . h((string) $m['email']) . ' · depuis le ' . h(date_simple(substr((string) ($m['cree'] ?? ''), 0, 10))) . ($n ? ' · ' . $n . ' image' . ($n > 1 ? 's' : '') . ' pour le prochain apéro' : '') . '</div>'
            . '<div>' . $etat . ($demande ? '<span class="tag vert">Veut adhérer</span>' : '') . '</div></div></div><div class="actions">'
            . ($demande ? '<form method="post" action="/espace/"><input type="hidden" name="action" value="participant-membre"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton plein">Passer en membre</button></form>' : '')
            . '<a class="bouton" href="?p=fermer-participant&amp;id=' . rawurlencode((string) $m['id']) . '">Fermer le compte</a></div></div>';
    }
    $html .= '<div class="panneau"><h2>' . count($ps) . ' participant' . (count($ps) > 1 ? 's' : '') . '</h2>' . ($lignes !== '' ? '<div>' . $lignes . '</div>' : '<p class="aide">Personne pour l’instant. Le lien à donner : <b>' . h(site_url()) . '/espace/?p=participer</b></p>') . '</div>';
    page('Participants', $html, 'participants');
}

function page_fermer_participant(array $m): void
{
    page('Fermer le compte', '<p class="mono"><a href="?p=participants">← Participants</a></p>'
        . titre_page('Participant', 'Fermer le compte de ' . nom_complet($m) . ' ?', 'Son compte, sa photo et ses images de l’apéro sont effacés ; il ne pourra plus se connecter. Les originaux déjà rangés dans le Drive y restent.') . '
<form method="post" action="/espace/" class="boutons panneau">
<input type="hidden" name="action" value="fermer-participant"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
<button type="submit" class="bouton danger">Oui, fermer</button><a class="bouton" href="?p=participants">Non</a>
</form>', 'participants');
}
