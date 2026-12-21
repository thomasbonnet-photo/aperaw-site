<?php
// Apé'RAW · espace membre : les pages sans compte et les pages de chaque membre.
declare(strict_types=1);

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

function messages_ok(): string
{
    $messages = [
        'bienvenue' => 'Bienvenue ! Par sécurité, tu es déconnecté après 2 heures sans activité, ou en fermant ton navigateur.',
        'profil' => 'Ton profil est enregistré.',
        'photo' => 'Ta photo est en place.',
        'photo-retiree' => 'Ta photo est retirée.',
        'mdp' => 'Ton mot de passe est changé.',
        'inscrit' => 'C’est noté, tu es inscrit.',
        'desinscrit' => 'C’est noté, tu n’es plus inscrit.',
        'complet' => 'Désolé, c’est complet.',
        'ferme' => 'C’est fermé pour ce rendez-vous.',
        'images' => 'Tes images sont arrivées.',
        'image-retiree' => 'L’image est retirée.',
        'infos' => 'C’est noté pour ton passage.',
        'relance' => 'Le rappel de cotisation est parti.',
        'calendrier-fait' => 'C’est coché, merci !',
        'calendrier-rouvert' => 'C’est décoché : l’échéance revient dans la liste.',
        'publication' => 'C’est enregistré.',
        'publication-retiree' => 'La publication est retirée du calendrier.',
        'relance-deja' => 'Ce membre a déjà été relancé aujourd’hui.',
        'cotisation' => 'Les réglages des cotisations sont enregistrés.',
        'niveau' => 'Choisis ton niveau de retour.',
        'presences' => 'Les présents sont notés.',
        'images-erreur' => 'Une image n’a pas pu être gardée (JPG, PNG ou WebP, 40 Mo au plus) ; les autres sont arrivées.',
        'images-partiel' => 'Une partie de tes images n’est pas arrivée (JPG, PNG ou WebP, 40 Mo au plus chacune). Les autres sont là ; réessaie pour les manquantes.',
        'participant-images-partiel' => 'Une partie de tes images n’est pas arrivée (JPG, PNG ou WebP, 40 Mo au plus chacune). Les autres sont là ; réessaie pour les manquantes.',
        'partage-ferme' => 'Le partage est fermé : il ferme à midi, le jour de l’apéro.',
        'trop' => 'Tu as atteint le maximum pour cet apéro : retires-en une pour en mettre une autre, ou annonce une série (jusqu’à ' . PARTAGE_SERIE_MAX . ').',
        'usage-fige' => 'Tu as déjà des images pour cet apéro : retire-les d’abord pour changer ce que tu montres.',
        'presentation-complete' => COMPLET_PRESENTATION . ' Une place se libère si quelqu’un retire ses images ; sinon, ce sera pour l’apéro suivant.',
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
        'envoye' => 'Le message est parti.',
        'reunion' => 'La réunion est posée.',
        'reunion-alerte' => 'La réunion est posée, et le bureau est prévenu par mail.',
        'reunion-retiree' => 'La réunion est retirée.',
        'document' => 'Le document est rangé.',
        'document-retire' => 'Le document est supprimé.',
        'introuvable' => 'Ce n’est plus là.',
        'interdit' => 'Ce n’est pas possible.',
        'dernier' => 'Il faut garder au moins un membre du bureau.',
        'mail' => 'C’est enregistré, mais le mail n’a pas pu partir. Réessaie plus tard.',
        'participant-partiel' => 'Une partie de tes images n’est pas arrivée (une image, 40 Mo au plus). Les autres sont là ; réessaie pour les manquantes.',
        'participant-trop' => 'Tu as atteint le maximum pour cet apéro : retires-en une pour en mettre une autre.',
        'participant-infos' => 'C’est noté pour ton envoi.',
        'serie-titre' => 'Une série a besoin d’un titre.',
        'serie-trop' => 'Tu as déjà plus de ' . PARTAGE_MAX . ' images : retires-en avant de quitter la série.',
        'adhesion-demandee' => 'C’est demandé : le bureau va passer ton compte en membre et te dira comment régler la cotisation.',
        'participant-membre' => 'C’est fait : son compte est maintenant celui d’un membre, et il a reçu un mail.',
        'participant-ferme' => 'Le compte est fermé.',
    ];
    $ok = (string) ($_GET['ok'] ?? '');
    if ($ok === 'mercredis') {
        $n = (int) ($_GET['n'] ?? 0);
        return bandeau($n === 0 ? 'Rien à ajouter : ces apéros sont déjà là.' : ($n === 1 ? '1 apéro ajouté.' : $n . ' apéros ajoutés.'));
    }
    if ($ok === 'participant-images') {
        $n = max(1, (int) ($_GET['n'] ?? 1));
        return bandeau(($n > 1 ? 'Tes ' . $n . ' images sont arrivées' : 'Ton image est arrivée') . ' : tu reçois un mail de confirmation.');
    }
    if ($ok === 'envoye' && isset($_GET['n'])) {
        $n = (int) $_GET['n'];
        return bandeau('Le message est parti à ' . $n . ' personne' . ($n > 1 ? 's' : '') . '.');
    }
    if (!isset($messages[$ok])) {
        return '';
    }
    return bandeau(h($messages[$ok]), in_array($ok, ['introuvable', 'passe', 'interdit', 'dernier', 'complet', 'ferme', 'mail', 'trop', 'participant-partiel', 'participant-trop', 'serie-titre', 'serie-trop', 'usage-fige', 'presentation-complete', 'images-partiel', 'participant-images-partiel'], true));
}

/** Une ligne de rendez-vous (dates, inscriptions, éditions). */
function ligne_rdv(array $e, array $numeros, string $droite): string
{
    $quand = ($e['date'] ?? '') !== ''
        ? date_courte($e['date']) . (agenda_horaire($e) !== '' ? ' · ' . agenda_horaire($e) : '')
        : agenda_typo((string) (($e['quand'] ?? '') ?: 'Date à venir'));
    $couleur = ['apero' => '', 'petit' => ' rouge', 'workshop' => ' vert'][$e['type']] ?? '';
    $numero = isset($numeros[$e['id'] ?? '']) ? ' · ' . $numeros[$e['id']] . 'e édition' : '';
    return '<div class="ligne-carte"><div class="quoi"><div><div class="quand">' . h($quand . $numero) . '</div>'
        . '<div class="nom"><span class="tag' . $couleur . '">' . h(AGENDA_TYPES[$e['type']] ?? '') . '</span>' . h(agenda_typo((string) $e['titre'])) . '</div></div></div>'
        . '<div class="actions">' . $droite . '</div></div>';
}

// ======================================================================
// Pages sans compte
// ======================================================================

function page_connexion(string $erreur = '', string $info = ''): void
{
    page('Connexion', titre_page('Apé’RAW', 'Espace membre', 'Ton profil, ton adhésion, le partage d’images de l’apéro, tes inscriptions et l’annuaire des membres.')
        . ($info !== '' ? bandeau(h($info)) : '') . ($erreur !== '' ? bandeau(h($erreur), true) : '') . '
<form method="post" action="/espace/" class="champs panneau">
<input type="hidden" name="action" value="connexion"><input type="hidden" name="retour" value="' . h(retour_sur((string) ($_POST['retour'] ?? $_SERVER['QUERY_STRING'] ?? ''))) . '">
' . f_texte('email', 'Ton e-mail', champ('email', 120), 'email', 'autocomplete="username" required autofocus') . '
<div><label for="mdp">Mot de passe</label><input type="password" id="mdp" name="mdp" autocomplete="current-password" required></div>
<div class="boutons"><button type="submit" class="bouton plein">Entrer</button><a href="?p=oubli" class="mono">Mot de passe oublié ?</a></div>
</form>
<div class="panneau sombre"><h2>Pas encore membre ?</h2><p class="aide">L’apéro reste gratuit et ouvert à tous. Devenir membre, c’est adhérer à l’asso (15 € par an) : tu as ton espace ici, la priorité sur les petits formats et le premier accès aux workshops.</p><p><a class="bouton" href="?p=candidature">Demander à adhérer</a></p></div>
<div class="panneau"><h2>Des images d’une soirée ?</h2><p class="aide">Sans adhérer, crée un compte participant, gratuit : tes images passent à l’écran du prochain apéro, créditées à ton nom.</p><p><a class="bouton" href="?p=participer">Créer mon compte participant</a></p></div>');
}

function page_premiere(string $cle, array $erreurs): void
{
    page('Ouverture', titre_page('Première ouverture', 'Ouvrir l’espace membre', 'Tu crées le premier compte, celui d’un membre du bureau. Ensuite, tu pourras inviter les autres. Ce lien ne servira qu’une fois.')
        . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs panneau">
<input type="hidden" name="action" value="premiere"><input type="hidden" name="cle" value="' . h($cle) . '">
<div class="ligne">' . f_texte('prenom', 'Prénom', champ('prenom', 60), 'text', 'autocomplete="given-name" required') . f_texte('nom', 'Nom', champ('nom', 60), 'text', 'autocomplete="family-name" required') . '</div>
' . f_texte('email', 'Ton e-mail', champ('email', 120), 'email', 'autocomplete="email" required', 'C’est là qu’arriveront les demandes d’adhésion et les alertes du bureau.') . '
<div><label for="mdp">Mot de passe</label><input type="password" id="mdp" name="mdp" autocomplete="new-password" minlength="10" required><p class="note">Au moins 10 caractères ; une petite phrase, c’est parfait.</p></div>
<div><label for="mdp2">Le même, encore une fois</label><input type="password" id="mdp2" name="mdp2" autocomplete="new-password" minlength="10" required></div>
<div class="boutons"><button type="submit" class="bouton plein">Ouvrir l’espace</button></div>
</form>');
}

function page_candidature(array $erreurs, bool $envoyee): void
{
    if ($envoyee) {
        page('Demande envoyée', titre_page('Adhérer', 'Bien reçu !', 'Ta demande d’adhésion est partie au bureau. Dès qu’elle est acceptée, tu reçois un mail pour choisir ton mot de passe et entrer dans l’espace membre. Pense à regarder dans les indésirables.'));
    }
    $ignore = [];
    $profil = profil_depuis_post([], $ignore);
    page('Adhérer', titre_page('Adhérer', 'Adhérer à Apé’RAW', 'L’apéro reste gratuit. Devenir membre, c’est adhérer à l’asso : ' . cotisation_comment() . ' Le bureau valide chaque demande, puis tu reçois un mail pour choisir ton mot de passe et entrer dans ton espace.')
        . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=candidature" class="champs panneau">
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
        page('Mot de passe oublié', titre_page('Mot de passe oublié', 'C’est parti', 'Si un compte existe avec cette adresse, un mail vient de partir avec un lien pour choisir un nouveau mot de passe. Pense à regarder dans les indésirables.') . '<p><a class="bouton" href="/espace/">Retour</a></p>');
    }
    page('Mot de passe oublié', titre_page('Espace membre', 'Mot de passe oublié', 'Indique ton e-mail : tu reçois un lien pour en choisir un nouveau.') . '
<form method="post" action="/espace/?p=oubli" class="champs panneau">
<input type="hidden" name="action" value="oubli">
' . f_texte('email', 'Ton e-mail', '', 'email', 'autocomplete="username" required autofocus') . '
<div class="boutons"><button type="submit" class="bouton plein">Recevoir le lien</button><a href="/espace/" class="mono">Retour</a></div>
</form>');
}

function page_nouveau_mdp(array $m, string $t, array $erreurs): void
{
    $invitation = ($m['lien']['type'] ?? '') === 'invitation';
    page('Mot de passe', titre_page('Espace membre', $invitation ? 'Bienvenue, ' . $m['prenom'] . ' !' : 'Nouveau mot de passe', ($invitation ? 'Choisis ton mot de passe pour entrer dans l’espace membre d’Apé’RAW.' : 'Choisis un nouveau mot de passe.') . ' Au moins 10 caractères ; une petite phrase, c’est parfait.')
        . erreurs_html($erreurs) . '
<form method="post" action="/espace/" class="champs panneau">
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

function page_accueil(array $moi): void
{
    if (est_participant($moi)) {
        page_accueil_participant($moi);
    }
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ins = inscriptions();
    [$a_venir] = agenda_a_venir($dates);
    $html = titre_page('Mon espace', 'Salut ' . $moi['prenom']) . messages_ok();
    if (est_bureau($moi)) {  // sur téléphone, le menu est replié : le tableau de bord reste à portée de pouce
        $html .= '<p class="boutons"><a class="bouton plein" href="?p=bureau">Tableau de bord du bureau</a><a class="bouton" href="?p=partages">Images de l’apéro</a></p>';
    }
    if (est_bureau($moi) && ($n = count(demandes_en_attente())) > 0) {
        $html .= bandeau('<strong>' . $n . ' demande' . ($n > 1 ? 's' : '') . ' d’adhésion</strong> attend' . ($n > 1 ? 'ent' : '') . ' le bureau. <a href="?p=membres">Les voir</a>');
    }
    $sans_photo = !is_file(photo_profil((string) $moi['id']));
    $sans_mots = ($moi['profil']['pratique'] ?? '') === '' && ($moi['profil']['presentation'] ?? '') === '';
    if ($sans_photo || $sans_mots) {
        $manque = $sans_photo && $sans_mots ? 'ajoute ta photo et quelques mots' : ($sans_photo ? 'ajoute ta photo' : 'ajoute quelques mots sur ta pratique');
        $html .= bandeau('Ton profil n’est pas complet : <a href="?p=profil">' . $manque . '</a>, les autres membres te reconnaîtront dans l’annuaire.');
    }
    $fe = fin_espace($moi);
    if ($fe && $fe['raison'] === 'renouvellement') {
        $html .= bandeau('<strong>Ton adhésion est finie depuis le ' . h(date_simple((string) $moi['adhesion']['jusqu_au'])) . '.</strong> Renouvelle-la avant le ' . h(date_simple($fe['date'])) . ' pour garder ton espace, ta photo et tes images : ' . cotisation_comment(true), true);
    } elseif ($fe && $fe['date'] <= plus_jours(agenda_aujourdhui(), 15)) {
        $html .= bandeau('<strong>Ta cotisation n’est pas encore réglée.</strong> Sans elle, ton adhésion ne sera plus valable le ' . h(date_simple($fe['date'])) . ' et ton espace sera retiré : ' . cotisation_comment(true), true);
    }
    $apero = apero_du_partage();
    $mes_images = count(images_partagees((string) $apero['id'])[$moi['id']] ?? []);
    $num = numero_edition($apero);
    $html .= '<div class="grille">';
    $html .= '<div class="panneau sombre"><p class="surtitre" style="color: var(--rouge)">' . h($num !== '' ? 'Prochain apéro · ' . $num : 'Prochain apéro') . '</p><p class="grand">' . h(agenda_date_longue($apero['date'])) . '</p><p>' . h(agenda_horaire($apero) . ' · ' . agenda_typo((string) (($apero['lieu'] ?? '') ?: 'WeForge'))) . '</p>'
        . (partage_ferme($apero) ? '' : '<p class="aide">Partage d’images ouvert jusqu’au jour même, midi. ' . ($mes_images ? 'Tu as déposé ' . $mes_images . ' image' . ($mes_images > 1 ? 's' : '') . '.' : '') . '</p><p><a class="bouton" href="?p=partage">Partager mes images</a></p>')
        . '</div>';
    $adh = $moi['adhesion'] ?? [];
    $html .= '<div class="panneau"><p class="surtitre">Mon adhésion</p><p class="nom">' . (!empty($adh['depuis']) ? 'Membre depuis le ' . h(date_simple((string) $adh['depuis'])) : 'Membre d’Apé’RAW') . '</p>'
        . (cotisation_a_jour($moi) ? '<p><span class="tag vert">À jour</span>jusqu’au ' . h(date_simple((string) $adh['jusqu_au'])) . '</p>' : '<p><span class="tag rouge">À régler</span>' . cotisation_comment(true) . '</p>' . ($fe ? '<p class="aide">À régler avant le ' . h(date_simple($fe['date'])) . '.</p>' : ''))
        . '</div></div>';
    $miennes = '';
    foreach ($a_venir as $e) {
        if (isset($ins[$e['id']][$moi['id']])) {
            $miennes .= ligne_rdv($e, $numeros, '<a class="bouton" href="?p=rendez-vous">Gérer</a>');
        }
    }
    $html .= '<div class="panneau"><h2>Des photos d’une soirée ?</h2><p class="aide">Tu as shooté pendant un apéro ? Envoie tes photos au bureau, plutôt que sur WhatsApp : elles partent en entier dans le Drive de l’asso.</p><p><a class="bouton" href="?p=photos-soiree">Envoyer mes photos de soirée</a></p></div>';
    $html .= '<div class="panneau"><h2>Mes inscriptions</h2>' . ($miennes !== '' ? '<div>' . $miennes . '</div>' : '<p class="aide">Aucune pour l’instant. <a href="?p=rendez-vous">Voir les rendez-vous ouverts aux inscriptions</a>.</p>') . '</div>';
    page('Accueil', $html, 'accueil');
}

function page_partage(array $moi): void
{
    if (est_participant($moi)) {
        page_envoi_participant($moi);
    }
    $e = apero_du_partage();
    $num = numero_edition($e);
    $mes = images_partagees((string) $e['id'])[$moi['id']] ?? [];
    $ferme = partage_ferme($e);
    $envoi = envoi_partage((string) $e['id'], (string) $moi['id']);
    $max = max_images($envoi);
    $place = place_pour_presenter((string) $e['id'], (string) $moi['id']);
    $html = titre_page('Mon espace', 'Partage d’images', 'Pour l’apéro du ' . h(agenda_date_longue($e['date'], false)) . ($num !== '' ? ' (' . h($num) . ')' : '') . ' : dépose jusqu’à ' . PARTAGE_MAX . ' images, ou une série de ' . PARTAGE_SERIE_MAX . ' avec un titre, avant midi le jour même. Le soir, dans la salle d’à côté : 10 minutes pour tes images, 5 minutes de questions, et c’est toi qui choisis ton niveau de retour.') . messages_ok();
    if ($ferme) {
        $html .= bandeau('Le partage est fermé depuis midi. ' . ($e['date'] === agenda_aujourdhui() ? 'Rendez-vous ce soir !' : ''), false);
    } elseif (!$place) {
        $html .= bandeau(COMPLET_PRESENTATION . ' Une place se libère si quelqu’un retire ses images ; sinon, ce sera pour l’apéro suivant.', true);
    }
    $vignettes = '';
    foreach ($mes as $nom) {
        $vignettes .= '<div class="vignette"><img src="?p=image&amp;quoi=partage&amp;e=' . rawurlencode((string) $e['id']) . '&amp;f=' . rawurlencode($nom) . '&amp;petit=1" alt="Une de tes images">'
            . ($ferme ? '' : '<form method="post" action="/espace/?p=partage"><input type="hidden" name="action" value="partage-retirer"><input type="hidden" name="f" value="' . h($nom) . '">' . champ_jeton() . '<button type="submit">Retirer</button></form>')
            . '</div>';
    }
    $html .= '<div class="panneau"><h2>Mes images · ' . count($mes) . ' sur ' . $max . '</h2>' . ($vignettes !== '' ? '<div class="vignettes">' . $vignettes . '</div>' : '<p class="aide">Aucune image pour l’instant.</p>')
        . '<p class="aide">Ce soir-là, ' . PRESENTATEURS_MAX . ' personnes au plus présentent leur travail : ' . h(texte_places((string) $e['id'])) . '.</p></div>';
    $info = infos_partage((string) $e['id'])[$moi['id']] ?? [];
    if ($ferme || !$place) {
        if ($mes) {
            $html .= '<div class="panneau"><h2>Ton passage</h2><p>' . niveau_html($info) . ($envoi['serie'] ? ' <span class="tag vert">Série</span>' : '') . '</p>' . (($info['texte'] ?? '') !== '' ? '<p class="aide">' . nl2br(h((string) $info['texte'])) . '</p>' : '') . '</div>';
        }
    } else {
        $choix = '';
        foreach (NIVEAUX_RETOUR as $n => [$titre, $detail]) {
            $choix .= '<label class="carte-choix"><input type="radio" name="niveau" value="' . $n . '"' . ((string) ($info['niveau'] ?? '') === (string) $n ? ' checked' : '') . ' required><span><b>Niveau ' . $n . ' · « ' . h($titre) . ' »</b><br>' . h($detail) . '</span></label>';
        }
        $html .= '<form method="post" action="/espace/?p=partage" class="champs panneau"><h2>Ton passage</h2>
<input type="hidden" name="action" value="partage-infos">' . champ_jeton() . '
<fieldset><legend>Combien</legend><div class="choix-colonne">
<label class="carte-choix"><input type="radio" name="genre" value="images"' . ($envoi['serie'] ? '' : ' checked') . '><span><b>Des images différentes</b><br>' . PARTAGE_MAX . ' au plus, sans lien entre elles.</span></label>
<label class="carte-choix"><input type="radio" name="genre" value="serie"' . ($envoi['serie'] ? ' checked' : '') . '><span><b>Une série</b><br>' . PARTAGE_SERIE_MAX . ' au plus, avec un titre, présentées ensemble.</span></label>
</div></fieldset>
<fieldset><legend>Ton niveau de retour</legend><div class="choix-colonne">' . $choix . '</div></fieldset>
<div><label for="texte">Le titre de ta série, ou ce que tu as voulu raconter</label><textarea id="texte" name="texte" maxlength="300" placeholder="Une série sur mon grand-père, au jardin…">' . h((string) ($info['texte'] ?? '')) . '</textarea><p class="note">Affiché avant tes images, le soir. Obligatoire pour une série.</p></div>
<div class="boutons"><button type="submit" class="bouton">Enregistrer</button></div>
</form>';
    }
    if (!$ferme && $place && count($mes) < $max) {
        $html .= '<form method="post" action="/espace/?p=partage" enctype="multipart/form-data" class="panneau" id="envoi-images" data-reste="' . ($max - count($mes)) . '">
<h2>Ajouter des images</h2>
<input type="hidden" name="action" value="partage">' . champ_jeton() . '
<div class="depot"><label for="images">Tes images (encore ' . ($max - count($mes)) . ' possible' . ($max - count($mes) > 1 ? 's' : '') . ')</label><input type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required>
<p class="note">Tes originaux, tels quels : JPG, PNG ou WebP, 40 Mo au plus chacun. Rien n’est réduit ni recompressé, c’est ton fichier qui passe à l’écran ; il est effacé un mois après l’apéro. Le format paysage remplit mieux l’écran. En wifi, c’est plus rapide.</p></div>
<div class="boutons"><button type="submit" class="bouton plein">Envoyer</button><span class="aide" id="etat-envoi" role="status"></span></div>
</form>
' . script_envoi_originaux('envoi-images', 'images');
    }
    page('Partage d’images', $html, 'partage');
}

function page_rendez_vous(array $moi): void
{
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ins = inscriptions();
    [$a_venir] = agenda_a_venir($dates);
    $html = titre_page('Mon espace', 'Rendez-vous', 'Les petits formats et les workshops où l’on s’inscrit. Le bureau ouvre les inscriptions au fil de l’agenda.') . messages_ok();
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
            return '<form method="post" action="/espace/?p=rendez-vous"><input type="hidden" name="action" value="' . $quoi . '"><input type="hidden" name="id" value="' . h((string) $e['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton' . $classe . '">' . $libelle . '</button></form>';
        };
        if (isset($inscrits[$moi['id']])) {
            $droite = '<span class="tag vert">Inscrit</span>' . (inscription_fermee($e) ? '' : $form('desinscrire', 'Me désinscrire', ''));
        } elseif (inscription_fermee($e)) {
            $droite = '<span class="quand">Inscriptions fermées</span>';
        } elseif ($restantes === 0) {
            $droite = '<span class="quand">Complet</span>';
        } else {
            $droite = $form('inscrire', 'Je m’inscris', ' plein');
        }
        $liste .= ligne_rdv($e, $numeros, '<span class="quand">' . h($info) . '</span>' . $droite);
    }
    $html .= '<div class="panneau">' . ($liste !== '' ? '<div>' . $liste . '</div>' : '<p class="aide">Aucun rendez-vous ouvert aux inscriptions pour l’instant.</p>')
        . '<p class="mono"><a href="' . h(agenda_lien('agenda')) . '">Tout l’agenda sur le site →</a></p></div>';
    page('Rendez-vous', $html, 'rendez-vous');
}

function carte_membre(array $m, bool $lien_bureau = false): string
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
    return '<div class="membre-carte">' . avatar($m) . '<div class="nom">' . h(nom_complet($m)) . '</div>'
        . (est_bureau($m) ? '<p>' . tag_bureau($m) . '</p>' : '')
        . ($infos ? '<p class="quand">' . h(implode(' · ', $infos)) . '</p>' : '')
        . (($p['presentation'] ?? '') !== '' ? '<p>' . nl2br(h((string) $p['presentation'])) . '</p>' : '')
        . ($liens ? '<p class="mono">' . implode(' · ', $liens) . '</p>' : '')
        . ($lien_bureau ? '<p><a class="bouton" href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">Ouvrir</a></p>' : '') . '</div>';
}

function page_annuaire(array $moi): void
{
    $liste = array_values(array_filter(membres_actifs(), function ($m) {
        return !empty($m['profil']['annuaire']);
    }));
    $html = titre_page('Mon espace', 'Annuaire', 'Les membres qui ont choisi d’y figurer, pour s’entraider entre deux apéros. ' . (empty($moi['profil']['annuaire']) ? 'Tu n’y es pas : <a href="?p=profil">ajoute-toi depuis ton profil</a>.' : 'Tu y es ; tu peux en sortir depuis <a href="?p=profil">ton profil</a>.'));
    $html .= $liste ? '<div class="annuaire">' . implode('', array_map('carte_membre', $liste)) . '</div>' : '<div class="panneau"><p class="aide">Personne pour l’instant.</p></div>';
    page('Annuaire', $html, 'annuaire');
}

function page_profil(array $moi, array $erreurs = [], array $erreurs_mdp = [], string $erreur_photo = ''): void
{
    if (est_participant($moi)) {
        page_profil_participant($moi, $erreurs, $erreurs_mdp, $erreur_photo);
    }
    $p = $moi['profil'] ?? [];
    $a_photo = is_file(photo_profil((string) $moi['id']));
    $html = titre_page('Mon espace', 'Mon profil', 'Ce que les autres membres voient dans l’annuaire, si tu choisis d’y figurer. Le bureau voit ton profil en entier et peut corriger ta présentation si besoin.') . messages_ok();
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
<input type="hidden" name="action" value="profil">' . champ_jeton() . '
<div class="ligne">' . f_texte('prenom', 'Prénom', (string) $moi['prenom'], 'text', 'autocomplete="given-name" required maxlength="60"') . f_texte('nom', 'Nom', (string) $moi['nom'], 'text', 'autocomplete="family-name" required maxlength="60"') . '</div>
' . f_texte('email', 'E-mail (sert aussi à te connecter)', (string) $moi['email'], 'email', 'autocomplete="email" required maxlength="120"') . '
' . champs_profil($p) . '
' . f_case('annuaire', 'Je figure dans l’annuaire des membres (photo, nom, pratique, ville, présentation et liens ; jamais ton e-mail ni ton téléphone).', !empty($p['annuaire'])) . '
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
<p class="aide">Tes données restent sur le serveur du site et ne servent qu’à la vie de l’asso. <a href="?p=quitter">Supprimer mon compte</a></p>';
    page('Mon profil', $html, 'profil');
}

function page_quitter(array $moi, string $erreur = ''): void
{
    page('Supprimer mon compte', titre_page('Mon profil', 'Supprimer mon compte ?', est_participant($moi) ? 'Ton compte, ta photo et tes images pour le prochain apéro sont effacés. Les originaux déjà rangés dans les archives de l’asso y restent ; pour les faire retirer, écris à contact@aperawangers.fr.' : 'Ton profil, ta photo, tes images partagées, tes inscriptions et ta place dans l’annuaire sont effacés. Ton adhésion à l’asso, elle, reste valable : le bureau garde le registre des adhérents.')
        . ($erreur !== '' ? bandeau(h($erreur), true) : '') . '
<form method="post" action="/espace/?p=quitter" class="champs panneau">
<input type="hidden" name="action" value="quitter">' . champ_jeton() . '
<input type="text" name="identifiant" value="' . h((string) $moi['email']) . '" autocomplete="username" hidden>
<div><label for="mdp">Ton mot de passe, pour confirmer</label><input type="password" id="mdp" name="mdp" autocomplete="current-password" required></div>
<div class="boutons"><button type="submit" class="bouton danger">Oui, supprimer mon compte</button><a class="bouton" href="?p=profil">Non, garder</a></div>
</form>', 'profil');
}
