<?php
// Apé'RAW · l'espace membre (https://aperawangers.fr/espace/).
// Devenir membre ici, c'est adhérer à l'asso. Chaque membre a son compte : profil et photo, adhésion,
// partage d'images de l'apéro, photos de soirée pour le Drive de l'asso, inscriptions, annuaire. Le bureau a en plus : tableau de bord, membres,
// dates et éditions, images de l'apéro, écrire aux membres, réunions, documents.
declare(strict_types=1);
require __DIR__ . '/_base.php';
require __DIR__ . '/_membre.php';
require __DIR__ . '/_bureau.php';
require __DIR__ . '/_calendrier.php';
require __DIR__ . '/_publications.php';
require __DIR__ . '/_participant.php';
require __DIR__ . '/_soiree.php';
require __DIR__ . '/_recues.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' data: blob:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_POST['action'] ?? '');
$p = (string) ($_GET['p'] ?? '');

entretien_quotidien();
rappels_participants();

// Les originaux des participants : le script Google vient les chercher (avec la clé), puis les télécharge par un lien signé.
if ($p === 'drive') {
    drive_repondre();
}
if ($p === 'original') {
    original_servir();
}
// Pour la surveillance (GitHub, tous les quarts d'heure) : où en sont les originaux, en nombres.
if ($p === 'originaux') {
    repondre_json(originaux_etat());
}

/** Les fichiers envoyés sous un même nom (name="images[]"), un par un. */
function fichiers_envoyes(string $cle): array
{
    $f = $_FILES[$cle] ?? null;
    if (!$f) {
        return [];
    }
    if (!is_array($f['name'] ?? null)) {
        return [$f];
    }
    $liste = [];
    foreach (array_keys($f['name']) as $i) {
        $liste[] = ['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $liste;
}

function effacer_image_partagee(string $eid, string $f): void
{
    foreach ([dossier_partage($eid) . '/' . $f, dossier_partage($eid) . '/petit/' . nom_vignette($f)] as $c) {
        if (is_file($c)) {
            unlink($c);
        }
    }
}

// ======================================================================
// 1. Première ouverture : aucun compte du bureau, seul le lien unique permet d'en créer un.
// ======================================================================

$moi = moi();

if (!$moi && !membres_du_bureau()) {
    $attendue = is_file(fichier('premiere-fois.txt')) ? trim((string) file_get_contents(fichier('premiere-fois.txt'))) : '';
    $cle = (string) ($_POST['cle'] ?? $_GET['cle'] ?? '');
    if (strlen($attendue) >= 20 && hash_equals($attendue, $cle)) {
        $erreurs = [];
        if ($methode === 'POST' && $action === 'premiere') {
            $prenom = champ('prenom', 60);
            $nom = champ('nom', 60);
            $email = mb_strtolower(champ('email', 120));
            if ($prenom === '' || $nom === '') {
                $erreurs[] = 'Il faut ton prénom et ton nom.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreurs[] = 'L’e-mail n’est pas valide.';
            }
            $mdp = verifier_mdp($erreurs);
            if (!$erreurs) {
                $id = nouvel_id('m');
                modifier_membres(function (array &$liste) use ($id, $prenom, $nom, $email, $mdp) {
                    $m = ['id' => $id, 'email' => $email, 'prenom' => $prenom, 'nom' => $nom, 'role' => 'bureau', 'statut' => 'actif',
                        'cree' => date('c'), 'profil' => ['photos' => 'oui', 'annuaire' => true], 'adhesion' => ['depuis' => agenda_aujourdhui()]];
                    nouveau_mot_de_passe($m, $mdp);
                    $liste[] = $m;
                });
                unlink(fichier('premiere-fois.txt'));
                connecter(membre($id));
                aller('/espace/?ok=bienvenue');
            }
        }
        page_premiere($cle, $erreurs);
    }
}

// ======================================================================
// 2. Ce qui se fait sans être connecté.
// ======================================================================

if (!$moi) {
    if ($p === 'image') {
        http_response_code(403);
        exit;
    }
    if ($methode === 'POST') {
        switch ($action) {
            case 'connexion':
                if (trop_d_essais('connexion')) {
                    page_connexion('Trop d’essais. Réessaie dans un quart d’heure.');
                }
                $m = membre_par_email(champ('email', 120));
                if ($m && ($m['statut'] ?? '') === 'actif' && !empty($m['hash']) && password_verify((string) ($_POST['mdp'] ?? ''), (string) $m['hash'])) {
                    connecter($m);
                    // On revient à la page demandée ; sinon, le bureau arrive sur son tableau de bord.
                    $retour = retour_sur((string) ($_POST['retour'] ?? ''));
                    aller($retour !== '' ? '/espace/?' . $retour : (est_bureau($m) ? '/espace/?p=bureau' : '/espace/'));
                }
                noter_essai('connexion');
                sleep(1);
                page_connexion('L’e-mail ou le mot de passe ne correspond pas.');
                break;

            case 'candidature':
                if (champ('site_web', 200) !== '' || (time() - (int) ($_POST['t'] ?? 0)) < 3) {
                    aller('/espace/?p=candidature&envoyee=1');  // un robot : on ne garde rien
                }
                $erreurs = [];
                if (trop_d_essais('candidature', 5)) {
                    $erreurs[] = 'Trop de demandes depuis cette connexion. Réessaie dans un quart d’heure.';
                }
                $prenom = champ('prenom', 60);
                $nom = champ('nom', 60);
                $email = mb_strtolower(champ('email', 120));
                if ($prenom === '' || $nom === '') {
                    $erreurs[] = 'Il faut ton prénom et ton nom.';
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $erreurs[] = 'L’e-mail n’est pas valide.';
                }
                if (($_POST['charte'] ?? '') !== 'oui') {
                    $erreurs[] = 'Il faut accepter la charte.';
                }
                $profil = profil_depuis_post([], $erreurs);
                if ($erreurs) {
                    page_candidature($erreurs, false);
                }
                noter_essai('candidature');
                $deja = membre_par_email($email);
                if ($deja && est_participant($deja)) {
                    envoyer_mail($email, 'Ton adhésion à Apé’RAW', "Bonjour {$deja['prenom']},\n\nTu as déjà un compte participant avec cette adresse. Pour adhérer, connecte-toi et clique sur « Je veux adhérer » : le bureau passera ton compte en membre, sans rien perdre.\n" . site_url() . "/espace/\n\n" . signature_bureau());
                    aller('/espace/?p=candidature&envoyee=1');
                }
                if ($deja) {
                    envoyer_mail($email, 'Ton compte Apé’RAW', "Bonjour,\n\nUne demande d’adhésion vient d’être faite avec cette adresse, mais elle est déjà connue de l’espace membre.\n\n"
                        . (($deja['statut'] ?? '') === 'candidat' ? "Ta demande est déjà entre les mains du bureau : tu recevras un mail dès qu’elle est acceptée." : "Tu peux te connecter ici (ou demander un nouveau mot de passe) : " . site_url() . "/espace/")
                        . "\n\nSi ce n’est pas toi, ignore ce message.");
                    aller('/espace/?p=candidature&envoyee=1');
                }
                $id = nouvel_id('m');
                $message = texte_long('message', 1000);
                modifier_membres(function (array &$liste) use ($id, $prenom, $nom, $email, $profil, $message) {
                    $liste[] = ['id' => $id, 'email' => $email, 'prenom' => $prenom, 'nom' => $nom, 'role' => 'membre', 'statut' => 'candidat',
                        'cree' => date('c'), 'profil' => $profil + ['annuaire' => false],
                        'candidature' => ['date' => date('c'), 'message' => $message, 'charte' => true]];
                });
                $detail = "Prénom et nom : $prenom $nom\nE-mail : $email\n"
                    . ($profil['telephone'] !== '' ? "Téléphone : {$profil['telephone']}\n" : '')
                    . ($profil['ville'] !== '' ? "Ville : {$profil['ville']}\n" : '')
                    . (isset(PRATIQUES[$profil['pratique']]) ? 'Pratique : ' . PRATIQUES[$profil['pratique']] . "\n" : '')
                    . (isset(NIVEAUX[$profil['niveau']]) ? 'Où il en est : ' . NIVEAUX[$profil['niveau']] . "\n" : '')
                    . ($profil['instagram'] !== '' ? "Instagram : {$profil['instagram']}\n" : '')
                    . 'Photos des soirées : ' . ($profil['photos'] === 'non' ? 'ne veut pas apparaître' : 'd’accord') . "\n"
                    . ($message !== '' ? "\nSon mot :\n$message\n" : '');
                $destinataires = array_map(function ($m) {
                    return (string) $m['email'];
                }, membres_du_bureau());
                foreach ($destinataires ?: [EXPEDITEUR] as $a) {
                    envoyer_mail($a, 'Demande d’adhésion : ' . $prenom . ' ' . $nom, "Une nouvelle demande d’adhésion attend le bureau.\n\n$detail\nPour l’accepter ou la refuser, en un clic :\n" . site_url() . '/espace/?p=membre&id=' . $id);
                }
                aller('/espace/?p=candidature&envoyee=1');
                break;

            case 'participer':
                if (champ('site_web', 200) !== '' || (time() - (int) ($_POST['t'] ?? 0)) < 3) {
                    aller('/espace/?p=participer&envoyee=1');  // un robot : on ne garde rien
                }
                $erreurs = [];
                if (trop_d_essais('participer', 5)) {
                    $erreurs[] = 'Trop de demandes depuis cette connexion. Réessaie dans un quart d’heure.';
                }
                $prenom = champ('prenom', 60);
                $nom = champ('nom', 60);
                $email = mb_strtolower(champ('email', 120));
                $insta = champ('instagram', 80);
                if ($prenom === '' || $nom === '') {
                    $erreurs[] = 'Il faut ton prénom et ton nom : ils créditent tes images.';
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $erreurs[] = 'L’e-mail n’est pas valide.';
                }
                if ($insta !== '' && instagram_url($insta) === '') {
                    $erreurs[] = 'Le compte Instagram n’est pas valide (exemple : @aperawangers).';
                }
                if (($_POST['charte'] ?? '') !== 'oui') {
                    $erreurs[] = 'Il faut accepter la charte.';
                }
                if (($_POST['accord'] ?? '') !== 'oui') {
                    $erreurs[] = 'Il faut accepter que tes images soient montrées, créditées à ton nom.';
                }
                if ($erreurs) {
                    page_participer($erreurs, false);
                }
                noter_essai('participer');
                if ($deja = membre_par_email($email)) {
                    envoyer_mail($email, 'Ton compte Apé’RAW', "Bonjour,\n\nUn compte participant vient d’être demandé avec cette adresse, mais elle a déjà un compte sur l’espace d’Apé’RAW.\n\n"
                        . (($deja['statut'] ?? '') === 'candidat' ? 'Ta demande d’adhésion est entre les mains du bureau : tu recevras un mail dès qu’elle est acceptée.' : 'Tu peux te connecter (ou demander un nouveau mot de passe) ici : ' . site_url() . '/espace/')
                        . "\n\nSi ce n’est pas toi, ignore ce message.");
                    aller('/espace/?p=participer&envoyee=1');
                }
                $id = nouvel_id('m');
                modifier_membres(function (array &$liste) use ($id, $prenom, $nom, $email, $insta) {
                    $liste[] = ['id' => $id, 'email' => $email, 'prenom' => $prenom, 'nom' => $nom, 'role' => 'participant', 'statut' => 'actif',
                        'cree' => date('c'), 'profil' => ['instagram' => $insta, 'annuaire' => false, 'photos' => 'oui'],
                        'participant' => ['charte' => date('c'), 'accord' => date('c'), 'accord_texte' => texte_accord()]];
                });
                $lien = creer_lien($id, 'invitation');
                envoyer_mail($email, 'Ton compte participant Apé’RAW', "Bonjour $prenom,\n\nTon compte participant est prêt. Choisis ton mot de passe pour y entrer (lien valable 14 jours) :\n$lien\n\n"
                    . 'Ensuite, tu pourras envoyer tes images pour le prochain Apé’RAW : ton travail pour le tour de table, ou tes photos d’une soirée. ' . PARTAGE_MAX . ' images au plus, ou une série de ' . PARTAGE_SERIE_MAX . '. Elles passeront à l’écran, créditées à ton nom.'
                    . "\n\nSi ce n’est pas toi, ignore ce message : le compte s’effacera tout seul.\n\n" . signature_bureau());
                aller('/espace/?p=participer&envoyee=1');
                break;

            case 'oubli':
                if (!trop_d_essais('oubli', 5)) {
                    noter_essai('oubli');
                    $m = membre_par_email(champ('email', 120));
                    if ($m && ($m['statut'] ?? '') === 'actif') {
                        $lien = creer_lien((string) $m['id'], empty($m['hash']) ? 'invitation' : 'reset');
                        envoyer_mail((string) $m['email'], 'Ton mot de passe Apé’RAW', "Bonjour {$m['prenom']},\n\nPour choisir un nouveau mot de passe, ouvre ce lien (valable 14 jours, une seule fois) :\n$lien\n\nSi tu n’as rien demandé, ignore ce message : ton mot de passe actuel reste valable.");
                    }
                }
                aller('/espace/?p=oubli&envoye=1');
                break;

            case 'nouveau-mdp':
                $id = champ('id', 20);
                $t = (string) ($_POST['t'] ?? '');
                $m = membre($id);
                if (!lien_valide($m, $t) || ($m['statut'] ?? '') !== 'actif') {
                    page_connexion('Ce lien n’est plus valable. Demande-en un nouveau avec « Mot de passe oublié ».');
                }
                $erreurs = [];
                $mdp = verifier_mdp($erreurs);
                if ($erreurs) {
                    page_nouveau_mdp($m, $t, $erreurs);
                }
                modifier_membre($id, function (array &$x) use ($mdp) {
                    nouveau_mot_de_passe($x, $mdp);
                });
                connecter(membre($id));
                aller('/espace/?ok=bienvenue');
                break;
        }
        aller('/espace/');
    }
    switch ($p) {
        case 'participer':
            page_participer([], isset($_GET['envoyee']));
            break;
        case 'candidature':
            page_candidature([], isset($_GET['envoyee']));
            break;
        case 'oubli':
            page_oubli(isset($_GET['envoye']));
            break;
        case 'mot-de-passe':
            $m = membre((string) ($_GET['id'] ?? ''));
            $t = (string) ($_GET['t'] ?? '');
            if (!lien_valide($m, $t) || ($m['statut'] ?? '') !== 'actif') {
                page_connexion('Ce lien n’est plus valable. Demande-en un nouveau avec « Mot de passe oublié ».');
            }
            page_nouveau_mdp($m, $t, []);
            break;
    }
    page_connexion('', session_expiree() ? 'Tu as été déconnecté après 2 heures sans activité. Reconnecte-toi pour continuer.' : ($p === 'membre' ? 'Connecte-toi pour voir cette demande.' : ''));
}

// ======================================================================
// 3. Connecté.
// ======================================================================

$bureau = est_bureau($moi);

// Les images (photos de profil, images partagées) : servies seulement aux membres connectés.
if ($p === 'image') {
    $quoi = (string) ($_GET['quoi'] ?? '');
    $qui = (string) ($_GET['id'] ?? '');
    if ($quoi === 'profil' && preg_match('/^m[a-f0-9]{12}$/', $qui)) {
        servir_fichier(photo_profil($qui), 'image/jpeg');
    }
    $eid = (string) ($_GET['e'] ?? '');
    $f = (string) ($_GET['f'] ?? '');
    if ($quoi === 'partage' && id_sur($eid) && preg_match(MOTIF_PARTAGE, $f, $x) && ($x[1] === $moi['id'] || $bureau)) {
        $vignette = dossier_partage($eid) . '/petit/' . nom_vignette($f);
        if (isset($_GET['petit']) && is_file($vignette)) {
            servir_fichier($vignette, 'image/jpeg');
        }
        servir_fichier(dossier_partage($eid) . '/' . $f, TYPES_IMAGES[$x[2]]);  // l'original, tel qu'envoyé
    }
    http_response_code(404);
    exit;
}

if ($methode === 'POST') {
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // Au-delà de post_max_size, PHP jette tout l'envoi : on le dit, au lieu de « page expirée ».
        journal_noter_si_possible('Envoi trop lourd : ' . round((int) $_SERVER['CONTENT_LENGTH'] / 1048576, 1) . ' Mo (limite ' . ini_get('post_max_size') . ')');
        if (($_SERVER['HTTP_X_APERAW'] ?? '') === 'envoi') {
            repondre_json(['erreur' => 'elle est trop lourde pour le serveur']);
        }
        page('Envoi trop lourd', bandeau('Ton envoi était trop lourd pour le serveur. Envoie moins d’images à la fois, ou des images plus légères. <a href="javascript:history.back()">Revenir</a>', true));
    }
    if (!hash_equals(jeton(), (string) ($_POST['jeton'] ?? ''))) {
        if (($_SERVER['HTTP_X_APERAW'] ?? '') === 'envoi') {
            repondre_json(['erreur' => 'la page a expiré : recharge-la et recommence']);
        }
        page('Page expirée', bandeau('La page a expiré. <a href="/espace/">Recharge-la</a> et recommence.', true));
    }
    $id = champ('id', 40);

    // ---------- Les actions d'un participant ----------
    if (est_participant($moi)) {
        actions_participant($moi, $action);
        if (!in_array($action, ['deconnexion', 'photo', 'photo-retirer', 'changer-mdp', 'quitter'], true)) {
            aller('/espace/');
        }
    }

    // ---------- Les actions de chaque membre ----------
    switch ($action) {
        case 'deconnexion':
            deconnecter();
            aller('/espace/');
            break;

        case 'profil':
            $erreurs = [];
            $prenom = champ('prenom', 60);
            $nom = champ('nom', 60);
            $email = mb_strtolower(champ('email', 120));
            if ($prenom === '' || $nom === '') {
                $erreurs[] = 'Il faut ton prénom et ton nom.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreurs[] = 'L’e-mail n’est pas valide.';
            } elseif (($autre = membre_par_email($email)) && $autre['id'] !== $moi['id']) {
                $erreurs[] = 'Cet e-mail est déjà celui d’un autre membre.';
            }
            $profil = profil_depuis_post($moi['profil'] ?? [], $erreurs);
            $profil['annuaire'] = ($_POST['annuaire'] ?? '') === 'oui';
            if ($erreurs) {
                page_profil(array_merge($moi, ['prenom' => $prenom, 'nom' => $nom, 'email' => $email, 'profil' => $profil]), $erreurs);
            }
            modifier_membre((string) $moi['id'], function (array &$m) use ($prenom, $nom, $email, $profil) {
                $m['prenom'] = $prenom;
                $m['nom'] = $nom;
                $m['email'] = $email;
                $m['profil'] = $profil;
            });
            aller('/espace/?p=profil&ok=profil');
            break;

        case 'photo':
            $erreur = '';
            $img = ouvrir_image_envoyee($_FILES['photo'] ?? [], $erreur);
            if (!$img) {
                page_profil($moi, [], [], $erreur);
            }
            enregistrer_jpeg($img, photo_profil((string) $moi['id']), 480, true, 85);
            aller('/espace/?p=profil&ok=photo');
            break;

        case 'photo-retirer':
            if (is_file(photo_profil((string) $moi['id']))) {
                unlink(photo_profil((string) $moi['id']));
            }
            aller('/espace/?p=profil&ok=photo-retiree');
            break;

        case 'changer-mdp':
            $erreurs = [];
            if (!password_verify((string) ($_POST['actuel'] ?? ''), (string) $moi['hash'])) {
                $erreurs[] = 'Le mot de passe actuel n’est pas le bon.';
            }
            $mdp = verifier_mdp($erreurs);
            if ($erreurs) {
                page_profil($moi, [], $erreurs);
            }
            modifier_membre((string) $moi['id'], function (array &$m) use ($mdp) {
                nouveau_mot_de_passe($m, $mdp);
            });
            connecter(membre((string) $moi['id']));
            aller('/espace/?p=profil&ok=mdp');
            break;

        case 'quitter':
            if (!password_verify((string) ($_POST['mdp'] ?? ''), (string) $moi['hash'])) {
                page_quitter($moi, 'Ce n’est pas le bon mot de passe.');
            }
            if ($bureau && count(membres_du_bureau()) <= 1) {
                page_quitter($moi, 'Tu es le dernier membre du bureau : donne d’abord ce rôle à quelqu’un d’autre.');
            }
            retirer_membre_partout((string) $moi['id']);
            deconnecter();
            page('Compte supprimé', '<h1>C’est fait</h1><p class="aide">Ton compte est supprimé, avec ta photo et tes images. Au plaisir de te voir à l’apéro !</p><p><a class="bouton" href="' . h(agenda_lien('accueil')) . '">Retour au site</a></p>');
            break;

        case 'soiree-photos':
        case 'soiree-fin':
            actions_soiree($moi, $action);
            break;

        case 'partage':
            $e = apero_du_partage();
            if (partage_ferme($e)) {
                aller('/espace/?p=partage&ok=partage-ferme');
            }
            $eid = (string) $e['id'];
            $deja = count(images_partagees($eid)[$moi['id']] ?? []);
            $max = max_images(envoi_partage($eid, (string) $moi['id']));
            if (($_SERVER['HTTP_X_APERAW'] ?? '') === 'envoi') {  // le script : une image à la fois, l'original
                if ($deja >= $max) {
                    repondre_json(['erreur' => 'tu as atteint le maximum pour cet apéro', 'plein' => true]);
                }
                $erreur = '';
                $nom = avec_place_pour_presenter($eid, (string) $moi['id'], function () use ($moi, $e, &$erreur) {
                    return partage_ajouter_original($moi, $e, $_FILES['original'] ?? null, $erreur);
                });
                if ($nom === null) {
                    repondre_json(['erreur' => COMPLET_PRESENTATION, 'plein' => true]);
                }
                repondre_json($nom !== '' ? ['ok' => true] : ['erreur' => $erreur]);
            }
            $resultat = 'images';
            foreach (fichiers_envoyes('images') as $f) {
                if ($deja >= $max) {
                    $resultat = 'trop';
                    break;
                }
                $erreur = '';
                $nom = avec_place_pour_presenter($eid, (string) $moi['id'], function () use ($moi, $e, $f, &$erreur) {
                    return partage_ajouter_original($moi, $e, $f, $erreur);
                });
                if ($nom === null) {
                    $resultat = 'presentation-complete';
                    break;
                }
                if ($nom === '') {
                    $resultat = 'images-erreur';
                    continue;
                }
                $deja++;
            }
            aller('/espace/?p=partage&ok=' . $resultat);
            break;

        case 'partage-retirer':
            $e = apero_du_partage();
            $f = (string) ($_POST['f'] ?? '');
            if (!partage_ferme($e) && preg_match(MOTIF_PARTAGE, $f, $x) && $x[1] === $moi['id']) {
                effacer_image_partagee((string) $e['id'], $f);
            }
            aller('/espace/?p=partage&ok=image-retiree');
            break;

        case 'partage-infos':
            $e = apero_du_partage();
            if (partage_ferme($e)) {
                aller('/espace/?p=partage&ok=partage-ferme');
            }
            $niveau = (string) ($_POST['niveau'] ?? '');
            $texte = texte_long('texte', 300);
            $serie = ($_POST['genre'] ?? '') === 'serie';
            if (!isset(NIVEAUX_RETOUR[$niveau])) {
                aller('/espace/?p=partage&ok=niveau');
            }
            if ($serie && $texte === '') {
                aller('/espace/?p=partage&ok=serie-titre');
            }
            $eid = (string) $e['id'];
            if (!place_pour_presenter($eid, (string) $moi['id'])) {
                aller('/espace/?p=partage&ok=presentation-complete');
            }
            if (!$serie && count(images_partagees($eid)[$moi['id']] ?? []) > PARTAGE_MAX) {
                aller('/espace/?p=partage&ok=serie-trop');
            }
            creer_dossier(dossier_partage($eid));
            modifier_json('partages/' . $eid . '/infos.json', function (array &$d) use ($moi, $niveau, $texte, $serie) {
                $d[$moi['id']] = ['niveau' => $niveau, 'texte' => $texte, 'serie' => $serie, 'le' => date('c')];
            });
            aller('/espace/?p=partage&ok=infos');
            break;

        case 'inscrire':
        case 'desinscrire':
            $dates = agenda_toutes();
            $i = trouver($dates, $id);
            if ($i === null || empty($dates[$i]['inscriptions'])) {
                aller('/espace/?p=rendez-vous&ok=introuvable');
            }
            $e = $dates[$i];
            if (inscription_fermee($e)) {
                aller('/espace/?p=rendez-vous&ok=ferme');
            }
            $resultat = modifier_json('inscriptions.json', function (array &$d) use ($e, $moi, $action) {
                $liste = $d[$e['id']] ?? [];
                if ($action === 'desinscrire') {
                    unset($liste[$moi['id']]);
                    $d[$e['id']] = $liste;
                    return 'desinscrit';
                }
                if (!isset($liste[$moi['id']])) {
                    $places = (int) ($e['places'] ?? 0);
                    if ($places > 0 && count($liste) >= $places) {
                        return 'complet';
                    }
                    $liste[$moi['id']] = date('c');
                }
                $d[$e['id']] = $liste;
                return 'inscrit';
            });
            aller('/espace/?p=rendez-vous&ok=' . $resultat);
            break;
    }

    if (!$bureau) {
        aller('/espace/?ok=interdit');
    }

    // ---------- Les actions du bureau ----------
    if (strpos($action, 'publication-') === 0) {
        actions_publications($action);
    }
    switch ($action) {
        case 'participant-membre':
            $m = membre($id);
            if (!est_participant($m)) {
                aller('/espace/?p=participants&ok=introuvable');
            }
            modifier_membre($id, function (array &$x) use ($moi) {
                $x['role'] = 'membre';
                $x['valide'] = ['le' => date('c'), 'par' => $moi['id']];
                $x['adhesion'] = ($x['adhesion'] ?? []) + ['depuis' => agenda_aujourdhui()];
                $x['participant']['membre_le'] = date('c');
                unset($x['participant']['adhesion_demandee']);
            });
            envoyer_mail((string) $m['email'], 'Bienvenue dans Apé’RAW !', "Bonjour {$m['prenom']},\n\nLe bureau a passé ton compte en membre : bienvenue dans Apé’RAW !\n\nTon espace s’agrandit : ton adhésion, l’annuaire des membres (si tu choisis d’y figurer), les inscriptions aux petits formats et aux workshops.\n" . site_url() . "/espace/\n\nLa cotisation : " . cotisation_comment() . "\n\nÀ très vite,\n" . signature_bureau());
            aller('/espace/?p=membre&id=' . rawurlencode($id) . '&ok=participant-membre');
            break;

        case 'fermer-participant':
            $m = membre($id);
            if (!est_participant($m)) {
                aller('/espace/?p=participants&ok=introuvable');
            }
            retirer_membre_partout($id);
            aller('/espace/?p=participants&ok=participant-ferme');
            break;

        case 'accepter':
            $m = membre($id);
            if (!$m || ($m['statut'] ?? '') !== 'candidat') {
                aller('/espace/?p=membres&ok=introuvable');
            }
            modifier_membre($id, function (array &$x) use ($moi) {
                $x['statut'] = 'actif';
                $x['valide'] = ['le' => date('c'), 'par' => $moi['id']];
                $x['adhesion'] = ($x['adhesion'] ?? []) + ['depuis' => agenda_aujourdhui()];
            });
            $lien = creer_lien($id, 'invitation');
            $ok = envoyer_mail((string) $m['email'], 'Bienvenue dans Apé’RAW !', "Bonjour {$m['prenom']},\n\nLe bureau a accepté ta demande d’adhésion : bienvenue dans Apé’RAW !\n\nChoisis ton mot de passe pour entrer dans l’espace membre (lien valable 14 jours) :\n$lien\n\nTu y trouveras ton profil, ton adhésion, le partage d’images de l’apéro, les inscriptions aux petits formats et aux workshops, et l’annuaire des membres.\nLa cotisation : " . cotisation_comment() . "\n\nÀ très vite,\nLe bureau d’Apé’RAW");
            aller('/espace/?p=membre&id=' . rawurlencode($id) . '&ok=' . ($ok ? 'accepte' : 'mail'));
            break;

        case 'refuser':
            $m = membre($id);
            if (!$m || ($m['statut'] ?? '') !== 'candidat') {
                aller('/espace/?p=membres&ok=introuvable');
            }
            retirer_membre_partout($id);
            if (($_POST['prevenir'] ?? '') === 'oui') {
                envoyer_mail((string) $m['email'], 'Ta demande d’adhésion à Apé’RAW', "Bonjour {$m['prenom']},\n\nMerci pour ta demande. Le bureau ne peut pas y donner suite pour l’instant ; l’apéro reste ouvert à tous, au plaisir de t’y voir.\n\nLe bureau d’Apé’RAW");
            }
            aller('/espace/?p=membres&ok=refuse');
            break;

        case 'inviter':
            $erreurs = [];
            $prenom = champ('prenom', 60);
            $nom = champ('nom', 60);
            $email = mb_strtolower(champ('email', 120));
            $depuis = champ('depuis', 10);
            $jusqu = champ('jusqu_au', 10);
            $role = ($_POST['role'] ?? '') === 'bureau' ? 'bureau' : 'membre';
            if ($prenom === '' || $nom === '') {
                $erreurs[] = 'Il faut le prénom et le nom.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreurs[] = 'L’e-mail n’est pas valide.';
            } elseif (membre_par_email($email)) {
                $erreurs[] = 'Cet e-mail est déjà dans l’espace.';
            }
            foreach ([$depuis, $jusqu] as $d) {
                if ($d !== '' && !date_valide($d)) {
                    $erreurs[] = 'Une des dates n’est pas valide.';
                }
            }
            if ($erreurs) {
                page_inviter($erreurs);
            }
            $nid = nouvel_id('m');
            $fonction = $role === 'bureau' && isset(FONCTIONS[$_POST['fonction'] ?? '']) ? (string) $_POST['fonction'] : '';
            modifier_membres(function (array &$liste) use ($nid, $prenom, $nom, $email, $role, $fonction, $depuis, $jusqu, $moi) {
                $liste[] = ['id' => $nid, 'email' => $email, 'prenom' => $prenom, 'nom' => $nom, 'role' => $role, 'fonction' => $fonction, 'statut' => 'actif',
                    'cree' => date('c'), 'valide' => ['le' => date('c'), 'par' => $moi['id']], 'profil' => ['photos' => 'oui', 'annuaire' => false],
                    'adhesion' => array_filter(['depuis' => $depuis !== '' ? $depuis : agenda_aujourdhui(), 'jusqu_au' => $jusqu])];
            });
            $lien = creer_lien($nid, 'invitation');
            $ok = envoyer_mail($email, 'Ton espace membre Apé’RAW', "Bonjour $prenom,\n\n{$moi['prenom']} t’ouvre ton espace membre sur le site d’Apé’RAW.\n\nChoisis ton mot de passe pour y entrer (lien valable 14 jours) :\n$lien\n\nTu y trouveras ton profil, ton adhésion, le partage d’images de l’apéro, les inscriptions aux petits formats et aux workshops, et l’annuaire des membres.\n\nÀ très vite,\nLe bureau d’Apé’RAW");
            aller('/espace/?p=membres&ok=' . ($ok ? 'invite' : 'mail'));
            break;

        case 'renvoyer':
            $m = membre($id);
            if (!$m || ($m['statut'] ?? '') !== 'actif') {
                aller('/espace/?p=membres&ok=introuvable');
            }
            $lien = creer_lien($id, empty($m['hash']) ? 'invitation' : 'reset');
            $ok = envoyer_mail((string) $m['email'], 'Ton espace membre Apé’RAW', "Bonjour {$m['prenom']},\n\nVoici ton lien pour choisir ton mot de passe et entrer dans l’espace membre d’Apé’RAW (valable 14 jours) :\n$lien\n\nLe bureau d’Apé’RAW");
            aller('/espace/?p=membre&id=' . rawurlencode($id) . '&ok=' . ($ok ? 'renvoye' : 'mail'));
            break;

        case 'moderer':
            if (!membre($id)) {
                aller('/espace/?p=membres&ok=introuvable');
            }
            $texte = texte_long('presentation', 400);
            modifier_membre($id, function (array &$x) use ($texte, $moi) {
                $x['profil']['presentation'] = $texte;
                $x['profil']['modere'] = ['le' => date('c'), 'par' => $moi['id']];
            });
            aller('/espace/?p=membre&id=' . rawurlencode($id) . '&ok=modere');
            break;

        case 'membre-maj':
            $m = membre($id);
            if (!$m) {
                aller('/espace/?p=membres&ok=introuvable');
            }
            $erreurs = [];
            $depuis = champ('depuis', 10);
            $jusqu = champ('jusqu_au', 10);
            foreach ([$depuis, $jusqu] as $d) {
                if ($d !== '' && !date_valide($d)) {
                    $erreurs[] = 'Une des dates n’est pas valide.';
                }
            }
            $role = ($_POST['role'] ?? '') === 'bureau' ? 'bureau' : 'membre';
            if ($role === 'membre' && est_bureau($m) && count(membres_du_bureau()) <= 1) {
                $erreurs[] = 'Il faut garder au moins un membre du bureau.';
            }
            if ($erreurs) {
                page_membre($moi, $m, $erreurs);
            }
            $note = champ('note', 200);
            $fonction = $role === 'bureau' && isset(FONCTIONS[$_POST['fonction'] ?? '']) ? (string) $_POST['fonction'] : '';
            modifier_membre($id, function (array &$x) use ($depuis, $jusqu, $role, $note, $fonction) {
                $x['adhesion'] = ['depuis' => $depuis, 'jusqu_au' => $jusqu, 'note' => $note];
                $x['role'] = $role;
                $x['fonction'] = $fonction;
            });
            aller('/espace/?p=membre&id=' . rawurlencode($id) . '&ok=membre');
            break;

        case 'retirer-membre':
            $m = membre($id);
            if (!$m || $id === $moi['id']) {
                aller('/espace/?p=membres&ok=interdit');
            }
            if (est_bureau($m) && count(membres_du_bureau()) <= 1) {
                aller('/espace/?p=membres&ok=dernier');
            }
            retirer_membre_partout($id);
            aller('/espace/?p=membres&ok=supprime');
            break;

        case 'ajouter':
        case 'modifier':
            $erreurs = [];
            $e = lire_formulaire_date($erreurs);
            $dates = agenda_toutes();
            $i = $action === 'modifier' ? trouver($dates, $id) : null;
            if ($action === 'modifier' && $i === null) {
                aller('/espace/?p=dates&ok=introuvable');
            }
            $e['id'] = $action === 'modifier' ? $id : bin2hex(random_bytes(5));
            if ($erreurs) {
                page_formulaire_date($e, $erreurs, $action === 'ajouter');
            }
            if ($i === null) {
                $dates[] = $e;
            } else {
                $dates[$i] = $e;
            }
            enregistrer_dates($dates);
            $passe = $e['date'] !== '' && $e['date'] < agenda_aujourdhui();
            aller('/espace/?p=dates&ok=' . ($passe ? 'passe' : ($action === 'ajouter' ? 'ajoute' : 'modifie')));
            break;

        case 'retirer':
            $dates = agenda_toutes();
            $i = trouver($dates, $id);
            if ($i !== null) {
                array_splice($dates, $i, 1);
                enregistrer_dates($dates);
                modifier_json('inscriptions.json', function (array &$d) use ($id) {
                    unset($d[$id]);
                });
            }
            aller('/espace/?p=dates&ok=retire');
            break;

        case 'mercredis':
            $mois = (int) ($_POST['mois'] ?? 6);
            $mois = in_array($mois, [3, 6, 12], true) ? $mois : 6;
            $dates = agenda_toutes();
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
                enregistrer_dates($dates);
            }
            aller('/espace/?p=dates&ok=mercredis&n=' . $ajoutes);
            break;

        case 'editions':
            $date = champ('date', 10);
            $numero = (int) ($_POST['numero'] ?? 0);
            if (!date_valide($date) || $numero < 1 || $numero > 999) {
                page_editions(['Il faut une date et un numéro entre 1 et 999.']);
            }
            modifier_json('reglages.json', function (array &$r) use ($date, $numero) {
                $r['edition'] = ['date' => $date, 'numero' => $numero];
            });
            aller('/espace/?p=editions&ok=editions');
            break;

        case 'calendrier-fait':
            $cle = champ('cle', 80);
            $url = (string) ($_POST['retour'] ?? '') === 'calendrier' ? '/espace/?p=calendrier' : '/espace/?p=bureau';
            $connue = false;
            if (preg_match('/^[a-z-]{1,40}@(\d{4}-\d{2}-\d{2})$/', $cle, $x)) {
                foreach (calendrier_occurrences($x[1], $x[1]) as $o) {
                    $connue = $connue || $o['cle'] === $cle;
                }
            }
            if (!$connue) {
                aller($url . '&ok=introuvable');
            }
            $fait = modifier_json('calendrier.json', function (array &$d) use ($cle, $moi) {
                if (isset($d[$cle])) {
                    unset($d[$cle]);
                    return false;
                }
                $d[$cle] = ['par' => $moi['id'], 'le' => date('c')];
                return true;
            });
            aller($url . '&ok=' . ($fait ? 'calendrier-fait' : 'calendrier-rouvert') . ($url === '/espace/?p=bureau' ? '#calendrier' : ''));
            break;

        case 'relancer':
            $m = membre($id);
            $retour = (string) ($_POST['retour'] ?? '');
            $url = $retour === 'bureau' ? '/espace/?p=bureau' : ($retour === 'membre' ? '/espace/?p=membre&id=' . rawurlencode($id) : '/espace/?p=membres');
            if (!$m || ($m['statut'] ?? '') !== 'actif' || $id === $moi['id'] || cotisation_a_jour($m)) {
                aller($url . '&ok=introuvable');
            }
            if (derniere_relance($m) === agenda_aujourdhui()) {
                aller($url . '&ok=relance-deja');
            }
            aller($url . '&ok=' . (relancer_cotisation($m, $moi) ? 'relance' : 'mail'));
            break;

        case 'cotisation-reglages':
            $ouverture = champ('ouverture', 10);
            $lien = champ('lien', 300);
            $erreurs = [];
            if ($ouverture !== '' && !date_valide($ouverture)) {
                $erreurs[] = 'La date n’est pas valide.';
            }
            if ($lien !== '' && !preg_match('#^https://#', $lien)) {
                $erreurs[] = 'Le lien doit commencer par https://';
            }
            if ($erreurs) {
                aller('/espace/?p=membres&ok=introuvable');
            }
            modifier_json('reglages.json', function (array &$r) use ($ouverture, $lien) {
                $r['cotisation'] = array_filter(['ouverture' => $ouverture, 'lien' => $lien]);
            });
            aller('/espace/?p=membres&ok=cotisation#cotisations');
            break;

        case 'presences':
            $dates = agenda_toutes();
            $i = trouver($dates, $id);
            if ($i === null || ($dates[$i]['type'] ?? '') !== 'apero' || ($dates[$i]['date'] ?? '') > agenda_aujourdhui()) {
                aller('/espace/?p=editions&ok=introuvable');
            }
            $nombre = function (string $k) {
                $v = trim((string) ($_POST[$k] ?? ''));
                return $v === '' ? null : max(0, min(999, (int) $v));
            };
            $presents = $nombre('presents');
            $membres = $nombre('membres');
            $nouveaux = $nombre('nouveaux');
            modifier_json('presences.json', function (array &$d) use ($id, $presents, $membres, $nouveaux, $moi) {
                if ($presents === null && $membres === null && $nouveaux === null) {
                    unset($d[$id]);
                    return;
                }
                $d[$id] = ['presents' => $presents, 'membres' => $membres, 'nouveaux' => $nouveaux, 'par' => nom_complet($moi), 'le' => date('c')];
            });
            aller('/espace/?p=editions&ok=presences#e-' . rawurlencode($id));
            break;

        case 'partage-retirer-bureau':
            $eid = (string) ($_POST['e'] ?? '');
            $f = (string) ($_POST['f'] ?? '');
            if (id_sur($eid) && preg_match(MOTIF_PARTAGE, $f)) {
                effacer_image_partagee($eid, $f);
                originaux_retirer(function ($o) use ($eid, $f) {
                    return $o['eid'] === $eid && $o['image'] === $f;
                });
            }
            aller('/espace/?p=partages&ok=image-retiree');
            break;

        case 'ecrire':
            $groupes = groupes_destinataires();
            $a = (string) ($_POST['a'] ?? '');
            $sujet = champ('sujet', 120);
            $message = texte_long('message', 5000);
            $erreurs = [];
            if (!isset($groupes[$a])) {
                $erreurs[] = 'Choisis à qui écrire.';
            } elseif (!$groupes[$a][1]) {
                $erreurs[] = 'Personne dans ce groupe pour l’instant.';
            }
            if ($sujet === '' || $message === '') {
                $erreurs[] = 'Il faut un sujet et un message.';
            }
            if ($erreurs) {
                page_ecrire($moi, $erreurs);
            }
            $n = 0;
            foreach ($groupes[$a][1] as $m) {
                if (envoyer_mail((string) $m['email'], $sujet, 'Bonjour ' . $m['prenom'] . ",\n\n" . $message, (string) $moi['email'])) {
                    $n++;
                }
            }
            modifier_json('envois.json', function (array &$d) use ($moi, $groupes, $a, $sujet, $n) {
                $d['envois'][] = ['le' => date('c'), 'par' => nom_complet($moi), 'a' => $groupes[$a][0], 'sujet' => $sujet, 'nombre' => $n];
                $d['envois'] = array_slice($d['envois'], -200);
            });
            aller('/espace/?p=ecrire&ok=envoye&n=' . $n);
            break;

        case 'reunion':
            $r = [
                'id' => champ('id', 20),
                'date' => champ('date', 10),
                'heure' => champ('heure', 5),
                'lieu' => champ('lieu', 100),
                'odj' => texte_long('odj', 2000),
            ];
            $erreurs = [];
            if (!date_valide($r['date'])) {
                $erreurs[] = 'Il faut une date valide.';
            }
            if ($r['heure'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $r['heure'])) {
                $erreurs[] = 'L’heure n’est pas valide (exemple : 19:30).';
            }
            if ($erreurs) {
                page_reunions($erreurs, $r);
            }
            $r['id'] = preg_match('/^r[a-f0-9]{10}$/', $r['id']) ? $r['id'] : 'r' . bin2hex(random_bytes(5));
            $r['par'] = nom_complet($moi);
            $r['le'] = date('c');
            modifier_json('reunions.json', function (array &$d) use ($r) {
                $liste = $d['reunions'] ?? [];
                $i = trouver($liste, $r['id']);
                if ($i === null) {
                    $liste[] = $r;
                } else {
                    $liste[$i] = $r;
                }
                $d['reunions'] = array_values($liste);
            });
            $alerte = ($_POST['prevenir'] ?? '') === 'oui';
            if ($alerte) {
                $quand = agenda_date_longue($r['date']) . ($r['heure'] !== '' ? ', ' . agenda_heure($r['heure']) : '');
                $corps = $moi['prenom'] . " a posé la prochaine réunion du bureau.\n\nQuand : $quand\n" . ($r['lieu'] !== '' ? "Où : {$r['lieu']}\n" : '')
                    . ($r['odj'] !== '' ? "\nOrdre du jour :\n{$r['odj']}\n" : '')
                    . "\nL’ajouter à ton agenda Google :\n" . lien_agenda_google($r) . "\n\nToutes les réunions : " . site_url() . '/espace/?p=reunions';
                foreach (membres_du_bureau() as $b) {
                    envoyer_mail((string) $b['email'], 'Réunion du bureau : ' . $quand, 'Bonjour ' . $b['prenom'] . ",\n\n" . $corps, (string) $moi['email']);
                }
            }
            aller('/espace/?p=reunions&ok=' . ($alerte ? 'reunion-alerte' : 'reunion'));
            break;

        case 'reunion-retirer':
            modifier_json('reunions.json', function (array &$d) use ($id) {
                $d['reunions'] = array_values(array_filter($d['reunions'] ?? [], function ($r) use ($id) {
                    return ($r['id'] ?? '') !== $id;
                }));
            });
            aller('/espace/?p=reunions&ok=reunion-retiree');
            break;

        case 'document':
            $f = $_FILES['fichier'] ?? [];
            $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
            if ((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
                page_documents('Le fichier n’est pas arrivé en entier. Réessaie.');
            }
            if ((int) $f['size'] > 30 * 1024 * 1024) {
                page_documents('Ce fichier est trop lourd (30 Mo au plus).');
            }
            if (!in_array($ext, EXTENSIONS_DOCS, true)) {
                page_documents('Ce type de fichier n’est pas accepté : PDF, image, Word, Excel ou texte.');
            }
            $did = 'd' . bin2hex(random_bytes(6));
            creer_dossier(fichier('documents'));
            $dest = fichier('documents/' . $did . '.' . $ext);
            if (!move_uploaded_file((string) $f['tmp_name'], $dest)) {
                page_documents('Le fichier n’a pas pu être rangé. Réessaie.');
            }
            chmod($dest, 0600);
            $nom = champ('nom', 120);
            if ($nom === '') {
                $nom = mb_substr(trim((string) preg_replace('/[\s_]+/u', ' ', pathinfo((string) $f['name'], PATHINFO_FILENAME))), 0, 120);
                $nom = $nom !== '' ? $nom : 'Document';
            }
            $rubrique = isset(RUBRIQUES[$_POST['rubrique'] ?? '']) ? (string) $_POST['rubrique'] : 'autres';
            modifier_json('documents.json', function (array &$d) use ($did, $nom, $ext, $f, $rubrique, $moi) {
                $d['documents'][] = ['id' => $did, 'nom' => $nom, 'ext' => $ext, 'taille' => (int) $f['size'], 'rubrique' => $rubrique, 'le' => date('c'), 'par' => nom_complet($moi)];
            });
            aller('/espace/?p=documents&ok=document');
            break;

        case 'document-retirer':
            $docs = documents();
            $i = trouver($docs, $id);
            if ($i !== null) {
                $c = fichier('documents/' . $docs[$i]['id'] . '.' . $docs[$i]['ext']);
                if (is_file($c)) {
                    unlink($c);
                }
                modifier_json('documents.json', function (array &$d) use ($id) {
                    $d['documents'] = array_values(array_filter($d['documents'] ?? [], function ($x) use ($id) {
                        return ($x['id'] ?? '') !== $id;
                    }));
                });
            }
            aller('/espace/?p=documents&ok=document-retire');
            break;
    }
    aller('/espace/');
}

// ---------- Les pages ----------

$id = (string) ($_GET['id'] ?? '');
if (est_participant($moi) && !in_array($p, ['', 'partage', 'profil', 'quitter'], true)) {
    aller($p === 'photos-soiree' ? '/espace/?p=partage' : '/espace/');  // ses photos de soirée passent par « Envoyer mes images »
}
switch ($p) {
    case 'partage':
        page_partage($moi);
        break;
    case 'photos-soiree':
        page_photos_soiree($moi);
        break;
    case 'rendez-vous':
        page_rendez_vous($moi);
        break;
    case 'annuaire':
        page_annuaire($moi);
        break;
    case 'profil':
        page_profil($moi);
        break;
    case 'quitter':
        page_quitter($moi);
        break;
}

if ($bureau) {
    switch ($p) {
        case 'bureau':
            nettoyer_partages();
            page_tableau_bord();
            break;
        case 'membres':
            page_membres();
            break;
        case 'participants':
            page_participants();
            break;
        case 'fermer-participant':
            $m = membre($id);
            if (!est_participant($m)) {
                aller('/espace/?p=participants&ok=introuvable');
            }
            page_fermer_participant($m);
            break;
        case 'recap':
            page_recap();
            break;
        case 'inviter':
            page_inviter();
            break;
        case 'membre':
        case 'refuser':
        case 'retirer-membre':
            $m = membre($id);
            if (!$m) {
                aller('/espace/?p=membres&ok=introuvable');
            }
            if ($p === 'refuser' && ($m['statut'] ?? '') === 'candidat') {
                page_refuser($m);
            }
            if ($p === 'retirer-membre' && $m['id'] !== $moi['id']) {
                page_retirer_membre($m);
            }
            page_membre($moi, $m);
            break;
        case 'dates':
            page_dates();
            break;
        case 'editions':
            page_editions();
            break;
        case 'ajouter':
            $e = agenda_apero_par_defaut(prochain_mercredi_libre(agenda_toutes()));
            $e['id'] = '';
            page_formulaire_date($e, [], true);
            break;
        case 'modifier':
        case 'retirer':
        case 'inscrits':
            $dates = agenda_toutes();
            $i = trouver($dates, $id);
            if ($i === null) {
                aller('/espace/?p=dates&ok=introuvable');
            }
            $e = $dates[$i] + ['quand' => '', 'heure' => '', 'heure_fin' => '', 'lieu' => '', 'precision' => '', 'texte' => '', 'bouton' => 'aucun', 'inscriptions' => false, 'places' => 0];
            if ($p === 'modifier') {
                page_formulaire_date($e, [], false);
            }
            if ($p === 'retirer') {
                page_retirer_date($e);
            }
            page_inscrits($e);
            break;
        case 'partages':
            page_partages();
            break;
        case 'photos-recues':
            page_photos_recues();
            break;
        case 'photo-recue':
            servir_photo_recue($id, isset($_GET['petit']));
            break;
        case 'zip-recues':
            envoyer_zip_recues((string) ($_GET['envoi'] ?? ''), (int) ($_GET['partie'] ?? 1));
            break;
        case 'ecran':
            page_ecran($id);
            break;
        case 'zip':
            if (id_sur($id)) {
                envoyer_zip($id);
            }
            aller('/espace/?p=partages&ok=introuvable');
            break;
        case 'ecrire':
            page_ecrire($moi);
            break;
        case 'reunions':
            $r = [];
            if (isset($_GET['modifier'])) {
                $liste = reunions();
                $i = trouver($liste, (string) $_GET['modifier']);
                $r = $i !== null ? $liste[$i] : [];
            }
            page_reunions([], $r);
            break;
        case 'documents':
            page_documents();
            break;
        case 'calendrier':
            page_calendrier();
            break;
        case 'publications':
            page_publications();
            break;
        case 'publication':
            $p = [];
            if ($id !== '') {
                foreach (publications()['liste'] ?? [] as $x) {
                    if ($x['id'] === $id) {
                        $p = $x;
                    }
                }
                if (!$p) {
                    aller('/espace/?p=publications&ok=introuvable');
                }
            } elseif (date_valide((string) ($_GET['date'] ?? ''))) {
                $p = ['date' => (string) $_GET['date']];
            }
            page_publication($p);
            break;
        case 'document':
        case 'retirer-document':
            $docs = documents();
            $i = trouver($docs, $id);
            if ($i === null) {
                aller('/espace/?p=documents&ok=introuvable');
            }
            $d = $docs[$i];
            if ($p === 'retirer-document') {
                page_retirer_document($d);
            }
            $types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/csv; charset=utf-8'];
            $ext = (string) $d['ext'];
            servir_fichier(fichier('documents/' . $d['id'] . '.' . $ext), $types[$ext] ?? 'application/octet-stream', $d['nom'] . '.' . $ext, !isset($types[$ext]));
            break;
    }
}

page_accueil($moi);
