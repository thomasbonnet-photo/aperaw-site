<?php
// Apé'RAW · l'espace membre (https://aperawangers.fr/espace/).
// Devenir membre ici, c'est adhérer à l'asso. Chaque membre a son compte : profil, adhésion, inscriptions, annuaire.
// Le bureau a en plus : les demandes d'adhésion, le récap des membres, les dates de l'agenda, le compte des éditions.
declare(strict_types=1);
require __DIR__ . '/_base.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_POST['action'] ?? '');
$p = (string) ($_GET['p'] ?? '');

// ======================================================================
// Morceaux de formulaires
// ======================================================================

function f_texte(string $nom, string $label, string $valeur, string $type = 'text', string $attrs = '', string $note = ''): string
{
    return '<div><label for="' . $nom . '">' . $label . '</label><input type="' . $type . '" id="' . $nom . '" name="' . $nom . '" value="' . h($valeur) . '" ' . $attrs . '>'
        . ($note !== '' ? '<p class="note">' . $note . '</p>' : '') . '</div>';
}

function f_choix(string $nom, string $legende, array $options, string $valeur): string
{
    $html = '';
    foreach ($options as $k => $libelle) {
        $html .= '<label><input type="radio" name="' . $nom . '" value="' . h((string) $k) . '"' . ((string) $k === $valeur ? ' checked' : '') . '> ' . h($libelle) . '</label>';
    }
    return '<fieldset><legend>' . $legende . '</legend><div class="choix">' . $html . '</div></fieldset>';
}

function f_case(string $nom, string $texte, bool $coche, bool $requis = false): string
{
    return '<label class="case"><input type="checkbox" name="' . $nom . '" value="oui"' . ($coche ? ' checked' : '') . ($requis ? ' required' : '') . '> <span>' . $texte . '</span></label>';
}

function lien_externe(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

function instagram_url(string $pseudo): string
{
    $pseudo = trim(ltrim(trim($pseudo), '@'));
    if ($pseudo === '') {
        return '';
    }
    if (preg_match('#instagram\.com/([A-Za-z0-9._]+)#', $pseudo, $x)) {
        $pseudo = $x[1];
    }
    return preg_match('/^[A-Za-z0-9._]{1,30}$/', $pseudo) ? 'https://www.instagram.com/' . $pseudo . '/' : '';
}

function profil_depuis_post(array $profil, array &$erreurs): array
{
    $profil['telephone'] = champ('telephone', 30);
    $profil['ville'] = champ('ville', 60);
    $pr = (string) ($_POST['pratique'] ?? '');
    $profil['pratique'] = isset(PRATIQUES[$pr]) ? $pr : '';
    $ni = (string) ($_POST['niveau'] ?? '');
    $profil['niveau'] = isset(NIVEAUX[$ni]) ? $ni : '';
    $profil['instagram'] = champ('instagram', 80);
    if ($profil['instagram'] !== '' && instagram_url($profil['instagram']) === '') {
        $erreurs[] = 'Le compte Instagram n’est pas valide (exemple : @aperawangers).';
    }
    $profil['site'] = champ('site', 200);
    if ($profil['site'] !== '' && lien_externe($profil['site']) === '') {
        $erreurs[] = 'L’adresse du site n’est pas valide.';
    }
    $profil['presentation'] = texte_long('presentation', 400);
    $profil['photos'] = ($_POST['photos'] ?? '') === 'non' ? 'non' : 'oui';
    return $profil;
}

function champs_profil(array $p): string
{
    return '<div class="ligne">'
        . f_texte('telephone', 'Téléphone (facultatif)', (string) ($p['telephone'] ?? ''), 'tel', 'autocomplete="tel" maxlength="30"')
        . f_texte('ville', 'Ville', (string) ($p['ville'] ?? ''), 'text', 'autocomplete="address-level2" maxlength="60"')
        . '</div>'
        . f_choix('pratique', 'Ta pratique', PRATIQUES, (string) ($p['pratique'] ?? ''))
        . f_choix('niveau', 'Tu en es où', NIVEAUX, (string) ($p['niveau'] ?? ''))
        . '<div class="ligne">'
        . f_texte('instagram', 'Instagram', (string) ($p['instagram'] ?? ''), 'text', 'placeholder="@ton.compte" maxlength="80"')
        . f_texte('site', 'Ton site', (string) ($p['site'] ?? ''), 'text', 'placeholder="tonsite.fr" maxlength="200" inputmode="url"')
        . '</div>'
        . '<div><label for="presentation">En deux mots</label><textarea id="presentation" name="presentation" maxlength="400" placeholder="Ce que tu photographies ou filmes, ce que tu cherches ici…">' . h((string) ($p['presentation'] ?? '')) . '</textarea></div>'
        . f_choix('photos', 'Les photos des soirées', ['oui' => 'Je veux bien apparaître', 'non' => 'Je préfère ne pas apparaître'], (string) ($p['photos'] ?? 'oui'));
}

// ======================================================================
// Pages sans compte : première ouverture, connexion, demande d'adhésion, mot de passe
// ======================================================================

function page_connexion(string $erreur = '', string $info = ''): void
{
    page('Connexion', '<h1>Espace membre</h1>
<p class="aide">Ton profil, ton adhésion, tes inscriptions et l’annuaire des membres d’Apé’RAW.</p>
' . ($info !== '' ? bandeau(h($info)) : '') . ($erreur !== '' ? bandeau(h($erreur), true) : '') . '
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="connexion">
' . f_texte('email', 'Ton e-mail', champ('email', 120), 'email', 'autocomplete="username" required autofocus') . '
<div><label for="mdp">Mot de passe</label><input type="password" id="mdp" name="mdp" autocomplete="current-password" required></div>
<div class="boutons"><button type="submit" class="bouton plein">Entrer</button><a href="?p=oubli" class="mono">Mot de passe oublié ?</a></div>
</form>
<div class="boite"><h2>Pas encore membre ?</h2><p class="aide">L’apéro reste gratuit et ouvert à tous. Devenir membre, c’est adhérer à l’asso (15 € par an) : tu as ton espace ici, la priorité sur les petits formats et le premier accès aux workshops.</p><a class="bouton" href="?p=candidature">Demander à adhérer</a></div>');
}

function page_premiere(string $cle, array $erreurs): void
{
    page('Ouverture', '<h1>Ouvrir l’espace membre</h1>
<p class="aide">Tu crées le premier compte, celui d’un membre du bureau. Ensuite, tu pourras inviter les autres. Ce lien ne servira qu’une fois.</p>
' . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="premiere"><input type="hidden" name="cle" value="' . h($cle) . '">
<div class="ligne">' . f_texte('prenom', 'Prénom', champ('prenom', 60), 'text', 'autocomplete="given-name" required') . f_texte('nom', 'Nom', champ('nom', 60), 'text', 'autocomplete="family-name" required') . '</div>
' . f_texte('email', 'Ton e-mail', champ('email', 120), 'email', 'autocomplete="email" required') . '
<div><label for="mdp">Mot de passe</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required><p class="note">Au moins 10 caractères ; une petite phrase, c’est parfait.</p></div>
<div><label for="mdp2">Le même, encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div>
<div class="boutons"><button type="submit" class="bouton plein">Ouvrir l’espace</button></div>
</form>');
}

function page_candidature(array $erreurs, bool $envoyee): void
{
    if ($envoyee) {
        page('Demande envoyée', '<h1>Bien reçu !</h1><p class="aide">Ta demande d’adhésion est partie au bureau. Dès qu’elle est acceptée, tu reçois un mail pour choisir ton mot de passe et entrer dans l’espace membre. Pense à regarder dans les indésirables.</p><p><a class="bouton" href="' . h(agenda_lien('accueil')) . '">Retour au site</a></p>');
    }
    $ignore = [];
    $profil = profil_depuis_post([], $ignore);
    page('Adhérer', '<h1>Adhérer à Apé’RAW</h1>
<p class="aide">L’apéro reste gratuit. Devenir membre, c’est adhérer à l’asso : 15 € par an, réglés sur place à l’apéro. Le bureau valide chaque demande, puis tu reçois un mail pour choisir ton mot de passe et entrer dans ton espace.</p>
' . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=candidature" class="champs">
<input type="hidden" name="action" value="candidature"><input type="hidden" name="t" value="' . time() . '">
<p class="cache" aria-hidden="true"><label for="site_web">Ne pas remplir</label><input type="text" id="site_web" name="site_web" tabindex="-1" autocomplete="off"></p>
<div class="ligne">' . f_texte('prenom', 'Prénom', champ('prenom', 60), 'text', 'autocomplete="given-name" required') . f_texte('nom', 'Nom', champ('nom', 60), 'text', 'autocomplete="family-name" required') . '</div>
' . f_texte('email', 'Ton e-mail', champ('email', 120), 'email', 'autocomplete="email" required') . '
' . champs_profil($profil) . '
<div><label for="message">Un mot pour le bureau (facultatif)</label><textarea id="message" name="message" maxlength="1000" placeholder="Comment tu as connu Apé’RAW, ce que tu viens y chercher…">' . h(texte_long('message', 1000)) . '</textarea></div>
' . f_case('charte', 'J’ai lu et j’accepte <a href="' . h(agenda_lien('esprit')) . '#charte" target="_blank" rel="noopener">la charte Apé’RAW</a>.', ($_POST['charte'] ?? '') === 'oui', true) . '
<p class="note">Tes informations servent seulement à la vie de l’asso ; elles sont gardées sur le serveur du site, en France. Le détail : <a href="' . h(agenda_lien('mentions-legales')) . '#donnees">tes données</a>.</p>
<div class="boutons"><button type="submit" class="bouton plein">Envoyer ma demande</button></div>
</form>');
}

function page_oubli(bool $envoye): void
{
    if ($envoye) {
        page('Mot de passe oublié', '<h1>C’est parti</h1><p class="aide">Si un compte existe avec cette adresse, un mail vient de partir avec un lien pour choisir un nouveau mot de passe. Pense à regarder dans les indésirables.</p><p><a class="bouton" href="/espace/">Retour</a></p>');
    }
    page('Mot de passe oublié', '<h1>Mot de passe oublié</h1>
<p class="aide">Indique ton e-mail : tu reçois un lien pour en choisir un nouveau.</p>
<form method="post" action="/espace/?p=oubli" class="champs">
<input type="hidden" name="action" value="oubli">
' . f_texte('email', 'Ton e-mail', '', 'email', 'autocomplete="username" required autofocus') . '
<div class="boutons"><button type="submit" class="bouton plein">Recevoir le lien</button><a href="/espace/" class="mono">Retour</a></div>
</form>');
}

function page_nouveau_mdp(array $m, string $t, array $erreurs): void
{
    $invitation = ($m['lien']['type'] ?? '') === 'invitation';
    page('Mot de passe', '<h1>' . ($invitation ? 'Bienvenue, ' . h((string) $m['prenom']) . ' !' : 'Nouveau mot de passe') . '</h1>
<p class="aide">' . ($invitation ? 'Choisis ton mot de passe pour entrer dans l’espace membre d’Apé’RAW.' : 'Choisis un nouveau mot de passe.') . ' Au moins 10 caractères ; une petite phrase, c’est parfait.</p>
' . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="nouveau-mdp"><input type="hidden" name="id" value="' . h((string) $m['id']) . '"><input type="hidden" name="t" value="' . h($t) . '">
<input type="text" name="identifiant" value="' . h((string) $m['email']) . '" autocomplete="username" hidden>
<div><label for="mdp">Mot de passe</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required autofocus></div>
<div><label for="mdp2">Le même, encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div>
<div class="boutons"><button type="submit" class="bouton plein">' . ($invitation ? 'Entrer' : 'Enregistrer') . '</button></div>
</form>');
}

// ======================================================================
// Pages des membres
// ======================================================================

function messages_ok(): string
{
    $messages = [
        'bienvenue' => 'Bienvenue ! Tu restes connecté 60 jours sur cet appareil.',
        'profil' => 'Ton profil est enregistré.',
        'mdp' => 'Ton mot de passe est changé.',
        'inscrit' => 'C’est noté, tu es inscrit.',
        'desinscrit' => 'C’est noté, tu n’es plus inscrit.',
        'complet' => 'Désolé, c’est complet.',
        'ferme' => 'Les inscriptions sont fermées pour ce rendez-vous.',
        'accepte' => 'Demande acceptée : le nouveau membre a reçu son lien par mail.',
        'refuse' => 'Demande refusée et effacée.',
        'invite' => 'Invitation envoyée par mail.',
        'renvoye' => 'Le lien est reparti par mail.',
        'membre' => 'C’est enregistré.',
        'modere' => 'La présentation est corrigée.',
        'supprime' => 'Le membre est retiré de l’espace.',
        'ajoute' => 'C’est ajouté, et déjà en ligne.',
        'modifie' => 'C’est enregistré, et déjà en ligne.',
        'retire' => 'C’est retiré du site.',
        'passe' => 'C’est enregistré, mais cette date est passée : elle n’apparaît pas sur le site.',
        'editions' => 'Le compteur des éditions est réglé.',
        'introuvable' => 'Ce n’est plus là.',
        'interdit' => 'Ce n’est pas possible.',
        'dernier' => 'Il faut garder au moins un membre du bureau.',
        'mail' => 'C’est enregistré, mais le mail n’a pas pu partir. Réessaie plus tard.',
    ];
    $ok = (string) ($_GET['ok'] ?? '');
    if ($ok === 'mercredis') {
        $n = (int) ($_GET['n'] ?? 0);
        return bandeau($n === 0 ? 'Rien à ajouter : ces apéros sont déjà là.' : ($n === 1 ? '1 apéro ajouté.' : $n . ' apéros ajoutés.'));
    }
    if (!isset($messages[$ok])) {
        return '';
    }
    return bandeau(h($messages[$ok]), in_array($ok, ['introuvable', 'passe', 'interdit', 'dernier', 'complet', 'ferme', 'mail'], true));
}

function carte_rdv(array $e, array $numeros, string $droite): string
{
    $quand = ($e['date'] ?? '') !== ''
        ? date_courte($e['date']) . (agenda_horaire($e) !== '' ? ' · ' . agenda_horaire($e) : '')
        : agenda_typo((string) (($e['quand'] ?? '') ?: 'Date à venir'));
    $couleur = ['apero' => '', 'petit' => ' rouge', 'workshop' => ' vert'][$e['type']] ?? '';
    $numero = isset($numeros[$e['id'] ?? '']) ? ' · ' . $numeros[$e['id']] . 'e édition' : '';
    return '<div class="carte"><div class="quoi"><div class="quand">' . h($quand . $numero) . '</div>'
        . '<div class="titre"><span class="tag' . $couleur . '">' . h(AGENDA_TYPES[$e['type']] ?? '') . '</span>' . h(agenda_typo((string) $e['titre'])) . '</div></div>'
        . '<div class="actions">' . $droite . '</div></div>';
}

function numero_prochain(array $prochain, array $dates): string
{
    $numeros = numeros_editions(trouver($dates, (string) $prochain['id']) === null ? array_merge($dates, [$prochain]) : $dates);
    return isset($numeros[$prochain['id']]) ? $numeros[$prochain['id']] . 'e édition' : 'Prochain Apé’RAW';
}

function page_accueil(array $moi): void
{
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ins = inscriptions();
    [$a_venir] = agenda_a_venir($dates);
    $html = messages_ok() . '<h1>Salut ' . h((string) $moi['prenom']) . '</h1>';
    if (est_bureau($moi)) {
        $attente = array_filter(membres(), function ($m) {
            return ($m['statut'] ?? '') === 'candidat';
        });
        if ($attente) {
            $n = count($attente);
            $html .= bandeau('<strong>' . $n . ' demande' . ($n > 1 ? 's' : '') . ' d’adhésion</strong> attend' . ($n > 1 ? 'ent' : '') . ' le bureau. <a href="?p=membres">Les voir</a>');
        }
    }
    if (($moi['profil']['pratique'] ?? '') === '') {
        $html .= bandeau('Ton profil est presque vide : <a href="?p=profil">complète-le</a>, les autres membres te trouveront dans l’annuaire.');
    }
    $prochain = agenda_prochain_apero($dates);
    $html .= '<div class="grille" style="margin-top: 24px">';
    $html .= '<div class="fiche"><p class="petit">' . h(numero_prochain($prochain, $dates)) . '</p><p class="chiffre">' . h(agenda_date_longue($prochain['date'])) . '</p><p>' . h(agenda_horaire($prochain) . ' · ' . agenda_typo((string) ($prochain['lieu'] ?: 'WeForge'))) . '</p></div>';
    $adh = $moi['adhesion'] ?? [];
    $statut_cotis = cotisation_a_jour($moi)
        ? 'Cotisation à jour jusqu’au ' . date_simple((string) $adh['jusqu_au']) . '.'
        : 'Cotisation à régler : 15 € par an, sur place, à l’apéro.';
    $html .= '<div class="fiche"><p class="petit">Mon adhésion</p><p class="nom">' . (!empty($adh['depuis']) ? 'Membre depuis le ' . h(date_simple((string) $adh['depuis'])) : 'Membre d’Apé’RAW') . '</p><p>' . h($statut_cotis) . '</p></div>';
    $html .= '</div>';
    $miennes = '';
    foreach ($a_venir as $e) {
        if (isset($ins[$e['id']][$moi['id']])) {
            $miennes .= carte_rdv($e, $numeros, '<a class="bouton" href="?p=rendez-vous">Gérer</a>');
        }
    }
    $html .= '<h2>Mes inscriptions</h2>' . ($miennes !== '' ? $miennes : '<p class="aide">Aucune pour l’instant. <a href="?p=rendez-vous">Voir les rendez-vous ouverts aux inscriptions</a>.</p>');
    page('Accueil', $html, 'accueil');
}

function page_rendez_vous(array $moi): void
{
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ins = inscriptions();
    [$a_venir] = agenda_a_venir($dates);
    $html = messages_ok() . '<h1>Rendez-vous</h1><p class="aide">Les rendez-vous où l’on s’inscrit : partage d’images à l’apéro (jusqu’au jour même, midi), petits formats et workshops.</p>';
    $liste = '';
    foreach ($a_venir as $e) {
        if (empty($e['inscriptions'])) {
            continue;
        }
        $inscrits = $ins[$e['id']] ?? [];
        $places = (int) ($e['places'] ?? 0);
        $restantes = $places > 0 ? max(0, $places - count($inscrits)) : null;
        $info = $places > 0 ? ($restantes === 0 ? 'Complet' : $restantes . ' place' . ($restantes > 1 ? 's' : '') . ' sur ' . $places) : count($inscrits) . ' inscrit' . (count($inscrits) > 1 ? 's' : '');
        $form = function (string $quoi, string $libelle, string $classe) use ($e) {
            return '<form method="post" action="/espace/"><input type="hidden" name="action" value="' . $quoi . '"><input type="hidden" name="id" value="' . h((string) $e['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton' . $classe . '">' . $libelle . '</button></form>';
        };
        if (isset($inscrits[$moi['id']])) {
            $droite = '<span class="tag vert">Inscrit</span>' . (inscription_fermee($e) ? '' : $form('desinscrire', 'Me désinscrire', ''));
        } elseif (inscription_fermee($e)) {
            $droite = '<span class="petit">Inscriptions fermées</span>';
        } elseif ($restantes === 0) {
            $droite = '<span class="petit">Complet</span>';
        } else {
            $droite = $form('inscrire', h(libelle_inscription($e)), ' plein');
        }
        $liste .= carte_rdv($e, $numeros, '<span class="petit">' . h($info) . '</span>' . $droite);
    }
    $html .= $liste !== '' ? $liste : '<p class="aide">Aucun rendez-vous ouvert aux inscriptions pour l’instant. Le bureau les ouvre au fil de l’agenda.</p>';
    $html .= '<p class="pied"><a href="' . h(agenda_lien('agenda')) . '">Tout l’agenda sur le site</a></p>';
    page('Rendez-vous', $html, 'rendez-vous');
}

function fiche_annuaire(array $m): string
{
    $p = $m['profil'] ?? [];
    $infos = array_filter([PRATIQUES[$p['pratique'] ?? ''] ?? '', NIVEAUX[$p['niveau'] ?? ''] ?? '', (string) ($p['ville'] ?? '')]);
    $liens = [];
    if (($u = instagram_url((string) ($p['instagram'] ?? ''))) !== '') {
        $liens[] = '<a href="' . h($u) . '" target="_blank" rel="noopener nofollow">Instagram</a>';
    }
    if (($u = lien_externe((string) ($p['site'] ?? ''))) !== '') {
        $liens[] = '<a href="' . h($u) . '" target="_blank" rel="noopener nofollow">Site</a>';
    }
    return '<div class="fiche"><div class="nom">' . h(nom_complet($m)) . (est_bureau($m) ? ' <span class="tag rouge">Bureau</span>' : '') . '</div>'
        . ($infos ? '<p class="petit">' . h(implode(' · ', $infos)) . '</p>' : '')
        . (($p['presentation'] ?? '') !== '' ? '<p>' . nl2br(h((string) $p['presentation'])) . '</p>' : '')
        . ($liens ? '<p class="mono">' . implode(' · ', $liens) . '</p>' : '') . '</div>';
}

function page_annuaire(array $moi): void
{
    $liste = array_values(array_filter(membres(), function ($m) {
        return ($m['statut'] ?? '') === 'actif' && !empty($m['profil']['annuaire']);
    }));
    usort($liste, function ($a, $b) {
        return strcmp(mb_strtolower(nom_complet($a)), mb_strtolower(nom_complet($b)));
    });
    $html = '<h1>Annuaire</h1><p class="aide">Les membres qui ont choisi d’y figurer, pour s’entraider entre deux apéros. ' . (empty($moi['profil']['annuaire']) ? 'Tu n’y es pas : <a href="?p=profil">ajoute-toi depuis ton profil</a>.' : 'Tu y es ; tu peux en sortir depuis <a href="?p=profil">ton profil</a>.') . '</p><div class="grille">';
    foreach ($liste as $m) {
        $html .= fiche_annuaire($m);
    }
    $html .= '</div>' . ($liste ? '' : '<p class="aide">Personne pour l’instant.</p>');
    page('Annuaire', $html, 'annuaire');
}

function page_profil(array $moi, array $erreurs = [], array $erreurs_mdp = []): void
{
    $p = $moi['profil'] ?? [];
    $html = messages_ok() . '<h1>Mon profil</h1>' . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=profil" class="champs">
<input type="hidden" name="action" value="profil">' . champ_jeton() . '
<div class="ligne">' . f_texte('prenom', 'Prénom', (string) $moi['prenom'], 'text', 'autocomplete="given-name" required maxlength="60"') . f_texte('nom', 'Nom', (string) $moi['nom'], 'text', 'autocomplete="family-name" required maxlength="60"') . '</div>
' . f_texte('email', 'E-mail (sert aussi à te connecter)', (string) $moi['email'], 'email', 'autocomplete="email" required maxlength="120"') . '
' . champs_profil($p) . '
' . f_case('annuaire', 'Je figure dans l’annuaire des membres (nom, pratique, ville, présentation et liens ; jamais ton e-mail ni ton téléphone).', !empty($p['annuaire'])) . '
<p class="note">Le bureau voit ton profil en entier et peut corriger ta présentation si besoin.</p>
<div class="boutons"><button type="submit" class="bouton plein">Enregistrer</button></div>
</form>
<div class="boite"><h2>Mot de passe</h2>' . erreurs_html($erreurs_mdp) . '
<form method="post" action="/espace/?p=profil" class="champs">
<input type="hidden" name="action" value="changer-mdp">' . champ_jeton() . '
<input type="text" name="identifiant" value="' . h((string) $moi['email']) . '" autocomplete="username" hidden>
<div><label for="actuel">Mot de passe actuel</label><input type="password" id="actuel" name="actuel" autocomplete="current-password" required></div>
<div class="ligne"><div><label for="mdp">Nouveau</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required></div><div><label for="mdp2">Encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div></div>
<div class="boutons"><button type="submit" class="bouton">Changer</button></div>
</form></div>
<p class="pied">Tes données restent sur le serveur du site et ne servent qu’à la vie de l’asso. <a href="?p=quitter">Supprimer mon compte</a></p>';
    page('Mon profil', $html, 'profil');
}

function page_quitter(array $moi, string $erreur = ''): void
{
    page('Supprimer mon compte', '<p><a href="?p=profil" class="mono">← Mon profil</a></p><h1>Supprimer mon compte ?</h1>
<p class="aide">Ton profil, tes inscriptions et ta place dans l’annuaire sont effacés. Ton adhésion à l’asso, elle, reste valable : le bureau garde le registre des adhérents.</p>' . ($erreur !== '' ? bandeau(h($erreur), true) : '') . '
<form method="post" action="/espace/?p=quitter" class="champs">
<input type="hidden" name="action" value="quitter">' . champ_jeton() . '
<input type="text" name="identifiant" value="' . h((string) $moi['email']) . '" autocomplete="username" hidden>
<div><label for="mdp">Ton mot de passe, pour confirmer</label><input type="password" id="mdp" name="mdp" autocomplete="current-password" required></div>
<div class="boutons"><button type="submit" class="bouton danger">Oui, supprimer mon compte</button><a class="bouton" href="?p=profil">Non, garder</a></div>
</form>', 'profil');
}

// ======================================================================
// Pages du bureau : membres
// ======================================================================

function etat_membre(array $m): string
{
    if (($m['statut'] ?? '') === 'candidat') {
        return '<span class="tag rouge">Demande</span>';
    }
    $t = est_bureau($m) ? '<span class="tag rouge">Bureau</span>' : '';
    $t .= empty($m['hash']) ? '<span class="tag gris">Compte pas encore ouvert</span>' : '';
    $t .= cotisation_a_jour($m) ? '<span class="tag vert">À jour</span>' : '<span class="tag gris">Cotisation à régler</span>';
    return $t;
}

function page_membres(): void
{
    $tous = membres();
    $candidats = array_values(array_filter($tous, function ($m) {
        return ($m['statut'] ?? '') === 'candidat';
    }));
    $actifs = array_values(array_filter($tous, function ($m) {
        return ($m['statut'] ?? '') === 'actif';
    }));
    usort($actifs, function ($a, $b) {
        return strcmp(mb_strtolower(nom_complet($a)), mb_strtolower(nom_complet($b)));
    });
    $a_jour = count(array_filter($actifs, 'cotisation_a_jour'));
    $html = messages_ok() . '<h1>Membres</h1><p class="aide">' . count($actifs) . ' membre' . (count($actifs) > 1 ? 's' : '') . ', dont ' . $a_jour . ' à jour de cotisation.</p>
<p class="boutons"><a class="bouton plein" href="?p=inviter">＋ Inviter quelqu’un</a><a class="bouton" href="?p=recap">Le récap des profils</a></p>';
    $html .= '<h2>Demandes d’adhésion</h2>';
    if (!$candidats) {
        $html .= '<p class="aide">Aucune demande en attente.</p>';
    }
    foreach ($candidats as $m) {
        $html .= '<div class="carte"><div class="quoi"><div class="quand">Demande du ' . h(date_courte((string) ($m['candidature']['date'] ?? ''))) . '</div><div class="titre">' . h(nom_complet($m)) . '</div></div>'
            . '<div class="actions"><a class="bouton plein" href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">Voir la demande</a></div></div>';
    }
    $html .= '<h2>Les membres</h2>';
    foreach ($actifs as $m) {
        $html .= '<div class="carte"><div class="quoi"><div class="titre">' . h(nom_complet($m)) . '</div><div>' . etat_membre($m) . '</div></div>'
            . '<div class="actions"><a class="bouton" href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">Ouvrir</a></div></div>';
    }
    page('Membres', $html, 'membres');
}

function page_recap(): void
{
    $actifs = array_values(array_filter(membres(), function ($m) {
        return ($m['statut'] ?? '') === 'actif';
    }));
    usort($actifs, function ($a, $b) {
        return strcmp(mb_strtolower(nom_complet($a)), mb_strtolower(nom_complet($b)));
    });
    $lignes = '';
    foreach ($actifs as $m) {
        $p = $m['profil'] ?? [];
        $adh = $m['adhesion'] ?? [];
        $lignes .= '<tr><td><a href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">' . h(nom_complet($m)) . '</a>' . (est_bureau($m) ? ' <span class="tag rouge">Bureau</span>' : '') . '<br><span class="petit">' . h((string) ($p['ville'] ?? '')) . '</span></td>'
            . '<td>' . h((string) $m['email']) . '<br>' . h((string) ($p['telephone'] ?? '')) . '</td>'
            . '<td>' . h(implode(' · ', array_filter([PRATIQUES[$p['pratique'] ?? ''] ?? '', NIVEAUX[$p['niveau'] ?? ''] ?? '']))) . '</td>'
            . '<td>' . (($p['photos'] ?? 'oui') === 'non' ? '<strong>Non</strong>' : 'Oui') . '</td>'
            . '<td>' . (!empty($p['annuaire']) ? 'Oui' : 'Non') . '</td>'
            . '<td>' . (!empty($adh['depuis']) ? h(date_simple((string) $adh['depuis'])) : '') . '</td>'
            . '<td>' . (cotisation_a_jour($m) ? 'Jusqu’au ' . h(date_simple((string) $adh['jusqu_au'])) : '<strong>À régler</strong>') . '</td></tr>';
    }
    page('Récap des profils', '<p><a href="?p=membres" class="mono">← Membres</a></p><h1>Le récap des profils</h1>
<p class="aide">Tous les membres, d’un coup d’œil. Pour corriger une présentation, ouvre le membre.</p>
<div style="overflow-x: auto"><table><tr><th>Membre</th><th>Contact</th><th>Pratique</th><th>Photos</th><th>Annuaire</th><th>Membre depuis</th><th>Cotisation</th></tr>' . $lignes . '</table></div>', 'membres');
}

function page_membre(array $moi, array $m, array $erreurs = []): void
{
    $p = $m['profil'] ?? [];
    $id = rawurlencode((string) $m['id']);
    $infos = [
        'E-mail' => '<a href="mailto:' . h((string) $m['email']) . '">' . h((string) $m['email']) . '</a>',
        'Téléphone' => h((string) ($p['telephone'] ?? '')),
        'Ville' => h((string) ($p['ville'] ?? '')),
        'Pratique' => h(PRATIQUES[$p['pratique'] ?? ''] ?? ''),
        'Où il en est' => h(NIVEAUX[$p['niveau'] ?? ''] ?? ''),
        'Instagram' => ($u = instagram_url((string) ($p['instagram'] ?? ''))) !== '' ? '<a href="' . h($u) . '" target="_blank" rel="noopener">' . h((string) $p['instagram']) . '</a>' : '',
        'Site' => ($u = lien_externe((string) ($p['site'] ?? ''))) !== '' ? '<a href="' . h($u) . '" target="_blank" rel="noopener">' . h((string) $p['site']) . '</a>' : '',
        'Photos des soirées' => ($p['photos'] ?? 'oui') === 'non' ? '<strong>Ne veut pas apparaître</strong>' : 'D’accord pour apparaître',
        'Annuaire' => !empty($p['annuaire']) ? 'Y figure' : 'N’y figure pas',
    ];
    $table = '';
    foreach ($infos as $k => $v) {
        if ($v !== '') {
            $table .= '<tr><th>' . h($k) . '</th><td>' . $v . '</td></tr>';
        }
    }
    $html = '<p><a href="?p=membres" class="mono">← Membres</a></p>' . messages_ok() . erreurs_html($erreurs) . '<h1>' . h(nom_complet($m)) . '</h1><div>' . etat_membre($m) . '</div>';
    if (($m['statut'] ?? '') === 'candidat') {
        $mot = trim((string) ($m['candidature']['message'] ?? ''));
        $html .= '<div class="boite"><h2>Demande d’adhésion</h2><p class="petit">Reçue le ' . h(date_courte((string) ($m['candidature']['date'] ?? ''))) . '</p>'
            . ($mot !== '' ? '<p>« ' . nl2br(h($mot)) . ' »</p>' : '')
            . '<div class="boutons"><form method="post" action="/espace/"><input type="hidden" name="action" value="accepter"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton plein">Accepter</button></form>'
            . '<a class="bouton danger" href="?p=refuser&amp;id=' . $id . '">Refuser</a></div>'
            . '<p class="note">Accepter : la personne reçoit un mail pour choisir son mot de passe. La cotisation se note ensuite ici.</p></div>';
    }
    $html .= '<h2>Profil</h2><table>' . $table . '</table>';
    $html .= '<div class="boite"><h2>Présentation</h2><p class="aide">Ce que le membre écrit dans l’annuaire. Le bureau peut la corriger ou la raccourcir ; le reste du profil appartient au membre.</p>
<form method="post" action="/espace/?p=membre&amp;id=' . $id . '" class="champs">
<input type="hidden" name="action" value="moderer"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
<textarea name="presentation" maxlength="400" aria-label="Présentation">' . h((string) ($p['presentation'] ?? '')) . '</textarea>
<div class="boutons"><button type="submit" class="bouton">Corriger la présentation</button></div>
</form></div>';
    if (($m['statut'] ?? '') === 'actif') {
        $adh = $m['adhesion'] ?? [];
        $html .= '<div class="boite"><h2>Adhésion et rôle</h2>
<form method="post" action="/espace/?p=membre&amp;id=' . $id . '" class="champs">
<input type="hidden" name="action" value="membre-maj"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
<div class="ligne">' . f_texte('depuis', 'Membre depuis', (string) ($adh['depuis'] ?? ''), 'date') . f_texte('jusqu_au', 'Cotisation payée jusqu’au', (string) ($adh['jusqu_au'] ?? ''), 'date', '', 'Par exemple le 31 décembre de l’année payée.') . '</div>
' . f_texte('note', 'Note du bureau (le membre ne la voit pas)', (string) ($adh['note'] ?? ''), 'text', 'maxlength="200" placeholder="Payé en espèces le 13 janvier…"') . '
' . f_choix('role', 'Rôle', ['membre' => 'Membre', 'bureau' => 'Bureau (voit et gère tout)'], (string) ($m['role'] ?? 'membre')) . '
<div class="boutons"><button type="submit" class="bouton plein">Enregistrer</button></div>
</form></div>';
        $html .= '<div class="boutons" style="margin-top: 24px">';
        if (empty($m['hash']) || !empty($m['lien'])) {
            $html .= '<form method="post" action="/espace/"><input type="hidden" name="action" value="renvoyer"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton">Renvoyer le lien d’accès</button></form>';
        }
        if ($m['id'] !== $moi['id']) {
            $html .= '<a class="bouton danger" href="?p=retirer-membre&amp;id=' . $id . '">Retirer de l’espace</a>';
        }
        $html .= '</div>';
    }
    page(nom_complet($m), $html, 'membres');
}

function page_refuser(array $m): void
{
    page('Refuser', '<p><a href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '" class="mono">← La demande</a></p>
<h1>Refuser la demande de ' . h(nom_complet($m)) . ' ?</h1>
<p class="aide">La demande est effacée, avec les informations qu’elle contenait.</p>
<form method="post" action="/espace/" class="champs">
<input type="hidden" name="action" value="refuser"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
' . f_case('prevenir', 'Lui envoyer un mail : « Merci pour ta demande. Le bureau ne peut pas y donner suite pour l’instant ; l’apéro reste ouvert à tous, au plaisir de t’y voir. »', true) . '
<div class="boutons"><button type="submit" class="bouton danger">Refuser</button><a class="bouton" href="?p=membres">Annuler</a></div>
</form>', 'membres');
}

function page_retirer_membre(array $m): void
{
    page('Retirer', '<p><a href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '" class="mono">← ' . h(nom_complet($m)) . '</a></p>
<h1>Retirer ' . h(nom_complet($m)) . ' de l’espace ?</h1>
<p class="aide">Son compte, son profil et ses inscriptions sont effacés. Il ne pourra plus se connecter. Pense à garder son adhésion dans le registre de l’asso si elle compte.</p>
<form method="post" action="/espace/" class="boutons">
<input type="hidden" name="action" value="retirer-membre"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
<button type="submit" class="bouton danger">Oui, retirer</button><a class="bouton" href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">Non</a>
</form>', 'membres');
}

function page_inviter(array $erreurs = []): void
{
    page('Inviter', '<p><a href="?p=membres" class="mono">← Membres</a></p><h1>Inviter quelqu’un</h1>
<p class="aide">La personne reçoit un mail avec un lien pour choisir son mot de passe (valable 14 jours). Elle complète ensuite son profil elle-même.</p>' . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=inviter" class="champs">
<input type="hidden" name="action" value="inviter">' . champ_jeton() . '
<div class="ligne">' . f_texte('prenom', 'Prénom', champ('prenom', 60), 'text', 'required') . f_texte('nom', 'Nom', champ('nom', 60), 'text', 'required') . '</div>
' . f_texte('email', 'E-mail', champ('email', 120), 'email', 'required') . '
<div class="ligne">' . f_texte('depuis', 'Membre depuis (facultatif)', champ('depuis', 10), 'date') . f_texte('jusqu_au', 'Cotisation payée jusqu’au (facultatif)', champ('jusqu_au', 10), 'date') . '</div>
' . f_choix('role', 'Rôle', ['membre' => 'Membre', 'bureau' => 'Bureau (voit et gère tout)'], (string) ($_POST['role'] ?? 'membre')) . '
<div class="boutons"><button type="submit" class="bouton plein">Inviter</button></div>
</form>', 'membres');
}

// ======================================================================
// Pages du bureau : dates et éditions
// ======================================================================

function lire_formulaire_date(array &$erreurs): array
{
    $type = (string) ($_POST['type'] ?? '');
    if (!isset(AGENDA_TYPES[$type])) {
        $erreurs[] = 'Choisis le type de rendez-vous.';
        $type = 'apero';
    }
    $e = [
        'id' => '', 'type' => $type, 'date' => champ('date', 10), 'quand' => champ('quand', 40),
        'heure' => champ('heure', 5), 'heure_fin' => champ('heure_fin', 5), 'lieu' => champ('lieu', 80),
        'precision' => champ('precision', 80), 'titre' => champ('titre', 90), 'texte' => champ('texte', 500),
        'bouton' => (string) ($_POST['bouton'] ?? 'aucun'),
        'inscriptions' => ($_POST['inscriptions'] ?? '') === 'oui',
        'places' => max(0, min(999, (int) ($_POST['places'] ?? 0))),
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
    if ($e['inscriptions'] && $e['date'] === '') {
        $erreurs[] = 'Pour ouvrir les inscriptions, il faut une date.';
    }
    if (!isset(AGENDA_BOUTONS[$e['bouton']])) {
        $e['bouton'] = 'aucun';
    }
    if ($e['date'] === '') {
        $e['quand'] = $e['quand'] !== '' ? $e['quand'] : 'Date à venir';
    } else {
        $e['quand'] = '';
    }
    return $e;
}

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

function page_dates(): void
{
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ins = inscriptions();
    [$a_venir, $sans_date] = agenda_a_venir($dates);
    $auj = agenda_aujourdhui();
    $passees = array_values(array_filter($dates, function ($e) use ($auj) {
        return ($e['date'] ?? '') !== '' && $e['date'] < $auj;
    }));
    usort($passees, function ($a, $b) {
        return strcmp((string) $b['date'], (string) $a['date']);
    });
    $carte = function (array $e) use ($numeros, $ins) {
        $id = rawurlencode((string) $e['id']);
        $n = count($ins[$e['id']] ?? []);
        $droite = (!empty($e['inscriptions']) || $n ? '<a class="bouton vert" href="?p=inscrits&amp;id=' . $id . '">' . $n . ' inscrit' . ($n > 1 ? 's' : '') . '</a>' : '')
            . '<a class="bouton" href="?p=modifier&amp;id=' . $id . '">Modifier</a><a class="bouton danger" href="?p=retirer&amp;id=' . $id . '">Retirer</a>';
        return carte_rdv($e, $numeros, $droite);
    };
    $html = messages_ok() . '<h1>Les dates</h1>
<p class="aide">Ce que tu saisis ici est en ligne tout de suite, sur la page Agenda et en haut de l’accueil. Une date passée disparaît toute seule du site le lendemain.</p>
<p class="boutons"><a class="bouton plein" href="?p=ajouter">＋ Ajouter une date</a><a class="bouton" href="?p=editions">Les éditions</a></p>
<h2>À venir</h2>';
    if (!$a_venir) {
        $html .= '<p class="aide">Aucune date saisie. En attendant, l’accueil annonce tout seul le prochain 2<sup>e</sup> mercredi du mois.</p>';
    }
    foreach ($a_venir as $e) {
        $html .= $carte($e);
    }
    if ($sans_date) {
        $html .= '<h2>Sans date</h2><p class="aide">Affichés à la fin de l’agenda, avec « Date à venir » ou le texte de ton choix.</p>';
        foreach ($sans_date as $e) {
            $html .= $carte($e);
        }
    }
    $mois = '';
    foreach ([3, 6, 12] as $n) {
        $mois .= '<option value="' . $n . '"' . ($n === 6 ? ' selected' : '') . '>les ' . $n . ' prochains mois</option>';
    }
    $html .= '<div class="boite"><h2>Les apéros du 2<sup>e</sup> mercredi</h2>
<p class="aide">Ajoute d’un coup les apéros (19 h 30, WeForge), sans doublon. Tu pourras ensuite modifier ou retirer une date, pour l’été par exemple.</p>
<form method="post" action="/espace/" class="ligne">
<input type="hidden" name="action" value="mercredis">' . champ_jeton() . '
<div><label for="mois">Pour</label><select id="mois" name="mois">' . $mois . '</select></div>
<div style="align-self: flex-end"><button type="submit" class="bouton">Ajouter les apéros</button></div>
</form></div>';
    if ($passees) {
        $html .= '<details><summary>Dates passées (' . count($passees) . ')</summary>';
        foreach (array_slice($passees, 0, 36) as $e) {
            $html .= $carte($e);
        }
        $html .= '</details>';
    }
    $modif = lire_json(agenda_fichier())['modifie'] ?? '';
    $html .= '<p class="pied">' . ($modif !== '' ? 'Dernière modification : ' . h(date_courte(substr($modif, 0, 10))) . ' à ' . h(agenda_heure(substr($modif, 11, 5))) . '. ' : '') . 'Chaque modification garde une sauvegarde.</p>';
    page('Les dates', $html, 'dates');
}

function page_formulaire_date(array $e, array $erreurs, bool $nouveau): void
{
    $types = '';
    foreach (AGENDA_TYPES as $k => $nom) {
        $types .= '<label><input type="radio" name="type" value="' . $k . '"' . ($e['type'] === $k ? ' checked' : '') . '> ' . h($nom) . '</label>';
    }
    $boutons = '';
    foreach (AGENDA_BOUTONS as $k => [$libelle, $vers]) {
        $nom = $libelle === '' ? 'Pas de bouton' : '« ' . $libelle . ' » (vers la page ' . ($vers === 'premiere-fois' ? 'Ta première fois' : 'Contact') . ')';
        $boutons .= '<option value="' . $k . '"' . (($e['bouton'] ?? '') === $k ? ' selected' : '') . '>' . h($nom) . '</option>';
    }
    $v = function ($k) use ($e) {
        return (string) ($e[$k] ?? '');
    };
    $html = '<p><a href="?p=dates" class="mono">← Les dates</a></p>
<h1>' . ($nouveau ? 'Ajouter une date' : 'Modifier') . '</h1>' . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=dates" class="champs" id="formulaire">
<input type="hidden" name="action" value="' . ($nouveau ? 'ajouter' : 'modifier') . '"><input type="hidden" name="id" value="' . h($v('id')) . '">' . champ_jeton() . '
<fieldset><legend>Type</legend><div class="choix">' . $types . '</div></fieldset>
<div class="ligne">' . f_texte('date', 'Date', $v('date'), 'date', '', 'Laisse vide si la date n’est pas encore fixée.') . f_texte('quand', 'Sans date, afficher', $v('quand'), 'text', 'placeholder="Date à venir" maxlength="40"') . '</div>
<div class="ligne">' . f_texte('heure', 'Début', $v('heure'), 'time') . f_texte('heure_fin', 'Fin (si utile)', $v('heure_fin'), 'time') . '</div>
<div class="ligne">' . f_texte('lieu', 'Lieu', $v('lieu'), 'text', 'placeholder="WeForge" maxlength="80"') . f_texte('precision', 'Précision', $v('precision'), 'text', 'placeholder="6 à 8 personnes" maxlength="80"') . '</div>
' . f_texte('titre', 'Titre', $v('titre'), 'text', 'required maxlength="90"') . '
<div><label for="texte">Texte</label><textarea id="texte" name="texte" maxlength="500">' . h($v('texte')) . '</textarea><p class="note">Une ou deux phrases. Le prix, le nombre de places, comment réserver.</p></div>
<div><label for="bouton">Bouton sur le site</label><select id="bouton" name="bouton">' . $boutons . '</select></div>
<div class="boite" style="margin-top: 0"><h2>Inscriptions des membres</h2>
' . f_case('inscriptions', 'Les membres peuvent s’inscrire depuis leur espace (pour un apéro : le partage d’images, jusqu’au jour même à midi).', !empty($e['inscriptions'])) . '
<div style="margin-top: 14px; max-width: 220px">' . f_texte('places', 'Places (0 = sans limite)', (string) ((int) ($e['places'] ?? 0)), 'number', 'min="0" max="999"') . '</div></div>
<div class="boutons"><button type="submit" class="bouton plein">' . ($nouveau ? 'Ajouter' : 'Enregistrer') . '</button><a class="bouton" href="?p=dates">Annuler</a></div>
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
    page($nouveau ? 'Ajouter une date' : 'Modifier', $html, 'dates');
}

function page_inscrits(array $e): void
{
    $ins = inscriptions()[$e['id']] ?? [];
    asort($ins);
    $lignes = '';
    foreach ($ins as $mid => $quand) {
        $m = membre((string) $mid);
        if ($m) {
            $lignes .= '<tr><td>' . h(nom_complet($m)) . '</td><td><a href="mailto:' . h((string) $m['email']) . '">' . h((string) $m['email']) . '</a></td><td>' . h(date_courte((string) $quand)) . '</td></tr>';
        }
    }
    $places = (int) ($e['places'] ?? 0);
    page('Inscrits', '<p><a href="?p=dates" class="mono">← Les dates</a></p><h1>' . h(agenda_typo((string) $e['titre'])) . '</h1>
<p class="aide">' . h(($e['date'] ?? '') !== '' ? date_courte($e['date']) : '') . ' · ' . count($ins) . ' inscrit' . (count($ins) > 1 ? 's' : '') . ($places > 0 ? ' sur ' . $places . ' places' : '') . '</p>'
        . ($lignes !== '' ? '<table><tr><th>Membre</th><th>E-mail</th><th>Inscrit le</th></tr>' . $lignes . '</table>' : '<p class="aide">Personne pour l’instant.</p>'), 'dates');
}

function page_retirer_date(array $e): void
{
    page('Retirer', '<p><a href="?p=dates" class="mono">← Les dates</a></p><h1>Retirer cette date ?</h1>
' . carte_rdv($e, numeros_editions(agenda_toutes()), '') . '
<p class="aide" style="margin-top: 20px">Elle disparaît du site tout de suite, avec ses inscriptions. Une sauvegarde est gardée. Pour un apéro, les numéros d’édition suivants se recalent.</p>
<form method="post" action="/espace/?p=dates" class="boutons">
<input type="hidden" name="action" value="retirer"><input type="hidden" name="id" value="' . h((string) $e['id']) . '">' . champ_jeton() . '
<button type="submit" class="bouton plein">Oui, retirer</button><a class="bouton" href="?p=dates">Non, garder</a>
</form>', 'dates');
}

function page_editions(array $erreurs = []): void
{
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ref = reglages()['edition'] ?? [];
    $aperos = array_values(array_filter($dates, function ($e) {
        return ($e['type'] ?? '') === 'apero' && ($e['date'] ?? '') !== '';
    }));
    usort($aperos, function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    $lignes = '';
    $auj = agenda_aujourdhui();
    foreach ($aperos as $e) {
        $lignes .= '<tr><td class="chiffre" style="font-size: 28px">' . (isset($numeros[$e['id']]) ? h((string) $numeros[$e['id']]) : '—') . '</td><td>' . h(date_courte($e['date'])) . '</td><td>' . h(agenda_typo((string) $e['titre'])) . '</td><td class="petit">' . ($e['date'] < $auj ? 'Passée' : 'À venir') . '</td></tr>';
    }
    $html = '<p><a href="?p=dates" class="mono">← Les dates</a></p>' . messages_ok() . '<h1>Les éditions</h1>
<p class="aide">Chaque apéro saisi dans les dates reçoit son numéro tout seul, à partir d’un repère : un apéro dont vous connaissez le numéro. Un apéro retiré (annulé) ne compte pas : les suivants se recalent. Les apéros passés restent ici : c’est la trace de toutes les éditions.</p>' . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=editions" class="champs boite">
<input type="hidden" name="action" value="editions">' . champ_jeton() . '
<div class="ligne">' . f_texte('date', 'L’apéro du', (string) ($ref['date'] ?? '2026-12-09'), 'date', 'required') . f_texte('numero', 'est l’édition n°', (string) ($ref['numero'] ?? ''), 'number', 'min="1" max="999" required') . '</div>
<p class="note">Même si cet apéro n’est pas dans les dates, ceux d’après se comptent à partir de lui.</p>
<div class="boutons"><button type="submit" class="bouton plein">Régler le compteur</button></div>
</form>
<h2>Toutes les éditions saisies</h2>' . ($lignes !== '' ? '<table><tr><th>N°</th><th>Date</th><th>Titre</th><th></th></tr>' . $lignes . '</table>' : '<p class="aide">Aucun apéro saisi.</p>');
    page('Les éditions', $html, 'dates');
}

// ======================================================================
// Aiguillage
// ======================================================================

$moi = moi();

// 1. Première ouverture : aucun compte du bureau, seul le lien unique permet d'en créer un.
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

// 2. Ce qui se fait sans être connecté.
if (!$moi) {
    if ($methode === 'POST') {
        switch ($action) {
            case 'connexion':
                if (trop_d_essais('connexion')) {
                    page_connexion('Trop d’essais. Réessaie dans un quart d’heure.');
                }
                $m = membre_par_email(champ('email', 120));
                if ($m && ($m['statut'] ?? '') === 'actif' && !empty($m['hash']) && password_verify((string) ($_POST['mdp'] ?? ''), (string) $m['hash'])) {
                    connecter($m);
                    aller('/espace/');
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
    page_connexion('', $p === 'membre' ? 'Connecte-toi pour voir cette demande.' : '');
}

// 3. Connecté.
$bureau = est_bureau($moi);

if ($methode === 'POST') {
    if (!hash_equals(jeton(), (string) ($_POST['jeton'] ?? ''))) {
        page('Page expirée', bandeau('La page a expiré. <a href="/espace/">Recharge-la</a> et recommence.', true));
    }
    $id = champ('id', 40);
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
            modifier_membres(function (array &$liste) use ($moi) {
                $liste = array_values(array_filter($liste, function ($m) use ($moi) {
                    return $m['id'] !== $moi['id'];
                }));
            });
            modifier_json('inscriptions.json', function (array &$d) use ($moi) {
                foreach (array_keys($d) as $e) {
                    unset($d[$e][$moi['id']]);
                }
            });
            deconnecter();
            page('Compte supprimé', '<h1>C’est fait</h1><p class="aide">Ton compte est supprimé. Au plaisir de te voir à l’apéro !</p><p><a class="bouton" href="' . h(agenda_lien('accueil')) . '">Retour au site</a></p>');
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

    // Les actions du bureau.
    switch ($action) {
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
            $ok = envoyer_mail((string) $m['email'], 'Bienvenue dans Apé’RAW !', "Bonjour {$m['prenom']},\n\nLe bureau a accepté ta demande d’adhésion : bienvenue dans Apé’RAW !\n\nChoisis ton mot de passe pour entrer dans l’espace membre (lien valable 14 jours) :\n$lien\n\nTu y trouveras ton profil, ton adhésion, les inscriptions aux petits formats et aux workshops, et l’annuaire des membres.\nLa cotisation (15 € par an) se règle sur place, à l’apéro.\n\nÀ très vite,\nLe bureau d’Apé’RAW");
            aller('/espace/?p=membre&id=' . rawurlencode($id) . '&ok=' . ($ok ? 'accepte' : 'mail'));
            break;

        case 'refuser':
            $m = membre($id);
            if (!$m || ($m['statut'] ?? '') !== 'candidat') {
                aller('/espace/?p=membres&ok=introuvable');
            }
            modifier_membres(function (array &$liste) use ($id) {
                $liste = array_values(array_filter($liste, function ($x) use ($id) {
                    return $x['id'] !== $id;
                }));
            });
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
            modifier_membres(function (array &$liste) use ($nid, $prenom, $nom, $email, $role, $depuis, $jusqu, $moi) {
                $liste[] = ['id' => $nid, 'email' => $email, 'prenom' => $prenom, 'nom' => $nom, 'role' => $role, 'statut' => 'actif',
                    'cree' => date('c'), 'valide' => ['le' => date('c'), 'par' => $moi['id']], 'profil' => ['photos' => 'oui', 'annuaire' => false],
                    'adhesion' => array_filter(['depuis' => $depuis !== '' ? $depuis : agenda_aujourdhui(), 'jusqu_au' => $jusqu])];
            });
            $lien = creer_lien($nid, 'invitation');
            $ok = envoyer_mail($email, 'Ton espace membre Apé’RAW', "Bonjour $prenom,\n\n{$moi['prenom']} t’ouvre ton espace membre sur le site d’Apé’RAW.\n\nChoisis ton mot de passe pour y entrer (lien valable 14 jours) :\n$lien\n\nTu y trouveras ton profil, ton adhésion, les inscriptions aux petits formats et aux workshops, et l’annuaire des membres.\n\nÀ très vite,\nLe bureau d’Apé’RAW");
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
            modifier_membre($id, function (array &$x) use ($depuis, $jusqu, $role, $note) {
                $x['adhesion'] = ['depuis' => $depuis, 'jusqu_au' => $jusqu, 'note' => $note];
                $x['role'] = $role;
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
    }
    aller('/espace/');
}

$id = (string) ($_GET['id'] ?? '');
switch ($p) {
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
        case 'membres':
            page_membres();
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
    }
}

page_accueil($moi);
