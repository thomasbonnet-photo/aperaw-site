<?php
// Apé'RAW · espace membre : les pages du bureau.
declare(strict_types=1);

const RUBRIQUES = ['statuts' => 'Statuts et déclaration', 'assurance' => 'Assurance et banque', 'reunions' => 'Réunions et comptes rendus', 'autres' => 'Autres'];
const EXTENSIONS_DOCS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'ods', 'txt', 'csv'];

function etat_membre(array $m): string
{
    if (($m['statut'] ?? '') === 'candidat') {
        return '<span class="tag rouge">Demande</span>';
    }
    $t = tag_bureau($m);
    $t .= empty($m['hash']) ? '<span class="tag gris">Compte pas encore ouvert</span>' : '';
    $t .= cotisation_a_jour($m) ? '<span class="tag vert">À jour</span>' : '<span class="tag gris">Cotisation à régler</span>';
    return $t;
}

/** Le bouton « Relancer » (cotisation à régler), pour le bureau. '' s'il n'a pas lieu d'être. */
function bouton_relance(array $m, string $retour): string
{
    $moi = moi();
    if (($m['statut'] ?? '') !== 'actif' || cotisation_a_jour($m) || !$moi || $m['id'] === $moi['id']) {
        return '';
    }
    $deja = derniere_relance($m) === agenda_aujourdhui();
    return '<form method="post" action="/espace/"><input type="hidden" name="action" value="relancer"><input type="hidden" name="id" value="' . h((string) $m['id']) . '"><input type="hidden" name="retour" value="' . h($retour) . '">' . champ_jeton()
        . '<button type="submit" class="bouton"' . ($deja ? ' disabled title="Déjà relancé aujourd’hui"' : '') . '>' . ($deja ? 'Relancé' : 'Relancer') . '</button></form>';
}

/** Une ligne sous le nom : l'échéance de l'espace et la dernière relance. */
function suivi_cotisation(array $m): string
{
    $bits = [];
    $fe = fin_espace($m);
    if ($fe) {
        $bits[] = ($fe['raison'] === 'renouvellement' ? 'Adhésion finie le ' . date_courte((string) $m['adhesion']['jusqu_au']) . ' · ' : 'À régler avant le ' . date_courte($fe['date']) . ' · ') . 'espace retiré le ' . date_courte($fe['date']);
    }
    if (($r = derniere_relance($m)) !== '') {
        $bits[] = 'relancé le ' . date_courte($r);
    }
    return $bits ? '<div class="quand">' . h(ucfirst(implode(' · ', $bits))) . '</div>' : '';
}

function lien_membre(array $m, string $libelle = 'Ouvrir', string $classe = 'bouton'): string
{
    return '<a class="' . $classe . '" href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">' . $libelle . '</a>';
}

// ---------- Tableau de bord ----------

function page_tableau_bord(): void
{
    $actifs = membres_actifs();
    $a_jour = array_values(array_filter($actifs, 'cotisation_a_jour'));
    $demandes = demandes_en_attente();
    $apero = apero_du_partage();
    $images = images_partagees((string) $apero['id']);
    $nb_images = array_sum(array_map('count', $images));
    $reunion = prochaine_reunion();
    $dernier = dernier_apero();
    $pres = presences();
    $html = titre_page('Bureau', 'Tableau de bord', 'L’essentiel de l’asso, d’un coup d’œil.') . messages_ok();
    if ($dernier && !isset($pres[$dernier['id']]) && ($dernier['date'] < agenda_aujourdhui() || date('H') >= '22')) {
        $html .= bandeau('Combien étiez-vous à « ' . h(agenda_typo((string) $dernier['titre'])) . ' » le ' . h(date_courte($dernier['date'])) . ' ? <a href="?p=editions#e-' . rawurlencode((string) $dernier['id']) . '">Noter les présents</a>');
    }
    $html .= '<div class="chiffres">'
        . '<a class="stat" href="?p=membres"><b>' . count($actifs) . '</b><small>membre' . (count($actifs) > 1 ? 's' : '') . '</small></a>'
        . '<a class="stat" href="?p=recap"><b>' . count($a_jour) . '</b><small>à jour de cotisation, sur ' . count($actifs) . '</small></a>'
        . '<a class="stat' . ($demandes ? ' alerte' : '') . '" href="?p=membres"><b>' . count($demandes) . '</b><small>demande' . (count($demandes) > 1 ? 's' : '') . ' d’adhésion en attente</small></a>'
        . ($dernier && isset($pres[$dernier['id']]['presents']) ? '<a class="stat" href="?p=editions"><b>' . (int) $pres[$dernier['id']]['presents'] . '</b><small>présents au dernier apéro' . (isset($pres[$dernier['id']]['nouveaux']) ? ', dont ' . (int) $pres[$dernier['id']]['nouveaux'] . ' première' . ((int) $pres[$dernier['id']]['nouveaux'] > 1 ? 's' : '') . ' fois' : '') . '</small></a>' : '')
        . '<a class="stat" href="?p=partages"><b>' . $nb_images . '</b><small>image' . ($nb_images > 1 ? 's' : '') . ' pour l’apéro du ' . h(agenda_date_longue($apero['date'], false)) . ', de ' . count($images) . ' membre' . (count($images) > 1 ? 's' : '') . '</small></a>'
        . '</div>';
    $html .= '<div class="panneau sombre"><p class="surtitre" style="color: var(--rouge)">Prochaine réunion du bureau</p>';
    if ($reunion) {
        $html .= '<p class="grand">' . h(agenda_date_longue((string) $reunion['date'])) . '</p><p>' . h(trim(agenda_heure((string) ($reunion['heure'] ?? '')) . (($reunion['lieu'] ?? '') !== '' ? ' · ' . $reunion['lieu'] : ''), ' ·')) . '</p>'
            . (($reunion['odj'] ?? '') !== '' ? '<p class="aide">' . nl2br(h((string) $reunion['odj'])) . '</p>' : '')
            . '<p><a class="bouton" href="?p=reunions">Voir les réunions</a></p>';
    } else {
        $html .= '<p class="aide">Aucune réunion posée. Dès que tu en poses une, le bureau reçoit une alerte par mail.</p><p><a class="bouton" href="?p=reunions">Poser la prochaine réunion</a></p>';
    }
    $html .= '</div>';
    $recus = envois_recus();
    if ($recus) {
        $x = reset($recus);
        $html .= '<div class="panneau"><h2>Photos reçues</h2><p>Dernier envoi : ' . h($x['credit']) . ', ' . count($x['photos']) . ' photo' . (count($x['photos']) > 1 ? 's' : '') . ', le ' . h(date_courte(substr($x['le'], 0, 10))) . '.</p><p><a class="bouton" href="?p=photos-recues">Voir et télécharger</a></p></div>';
    }
    $html .= '<div id="calendrier">' . panneau_calendrier() . '</div>';
    $html .= '<div id="publications">' . panneau_publications() . '</div>';
    if ($demandes) {
        $l = '';
        foreach ($demandes as $m) {
            $l .= '<div class="ligne-carte"><div class="quoi">' . avatar($m) . '<div><div class="nom">' . h(nom_complet($m)) . '</div><div class="quand">Demande du ' . h(date_courte((string) ($m['candidature']['date'] ?? ''))) . '</div></div></div><div class="actions">' . lien_membre($m, 'Voir la demande', 'bouton plein') . '</div></div>';
        }
        $html .= '<div class="panneau"><h2>Demandes d’adhésion</h2><div>' . $l . '</div></div>';
    }
    $sursis = array_values(array_filter($actifs, 'en_sursis'));
    if ($sursis) {
        usort($sursis, function ($a, $b) {
            return strcmp(fin_espace($a)['date'], fin_espace($b)['date']);
        });
        $l = '';
        foreach ($sursis as $m) {
            $l .= '<div class="ligne-carte"><div class="quoi">' . avatar($m) . '<div><div class="nom">' . h(nom_complet($m)) . '</div>' . suivi_cotisation($m) . '</div></div><div class="actions">' . bouton_relance($m, 'bureau') . lien_membre($m, 'Noter le renouvellement') . '</div></div>';
        }
        $html .= '<div class="panneau"><h2>Adhésions finies · ' . count($sursis) . '</h2><p class="aide">Sans renouvellement, l’espace est retiré tout seul un mois après la fin de l’adhésion (le membre reçoit un mail à la fin, puis une semaine avant).</p><div>' . $l . '</div></div>';
    }
    $a_regler = array_values(array_filter($actifs, function ($m) {
        return !cotisation_a_jour($m) && !en_sursis($m);
    }));
    if ($a_regler) {
        $l = '';
        foreach (array_slice($a_regler, 0, 12) as $m) {
            $l .= '<div class="ligne-carte"><div class="quoi">' . avatar($m) . '<div><div class="nom">' . h(nom_complet($m)) . '</div>' . suivi_cotisation($m) . '</div></div><div class="actions">' . bouton_relance($m, 'bureau') . lien_membre($m, 'Noter la cotisation') . '</div></div>';
        }
        $html .= '<div class="panneau"><h2>Cotisations à régler · ' . count($a_regler) . '</h2><p class="aide">' . (date_valide((string) (reglage_cotisation()['ouverture'] ?? '')) ? 'Hors bureau, un membre qui n’a jamais payé a un mois après l’ouverture des paiements (ou son entrée) : il reçoit un mail 15 jours avant, puis son espace est retiré.' : 'Rien d’automatique tant que les paiements en ligne ne sont pas ouverts (réglage dans <a href="?p=membres#cotisations">Membres</a>).') . '</p><div>' . $l . '</div>' . (count($a_regler) > 12 ? '<p class="mono"><a href="?p=recap">Tout le récap →</a></p>' : '') . '</div>';
    }
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ins = inscriptions();
    [$a_venir] = agenda_a_venir($dates);
    $l = '';
    foreach (array_slice($a_venir, 0, 5) as $e) {
        $n = count($ins[$e['id']] ?? []);
        $l .= ligne_rdv($e, $numeros, (!empty($e['inscriptions']) ? '<a class="bouton vert" href="?p=inscrits&amp;id=' . rawurlencode((string) $e['id']) . '">' . $n . ' inscrit' . ($n > 1 ? 's' : '') . '</a>' : '') . '<a class="bouton" href="?p=modifier&amp;id=' . rawurlencode((string) $e['id']) . '">Modifier</a>');
    }
    $html .= '<div class="panneau"><h2>Prochains rendez-vous</h2>' . ($l !== '' ? '<div>' . $l . '</div>' : '<p class="aide">Aucune date saisie.</p>') . '<p class="mono"><a href="?p=dates">Toutes les dates →</a></p></div>';
    page('Tableau de bord', $html, 'bureau');
}

// ---------- Membres ----------

function page_membres(): void
{
    $candidats = demandes_en_attente();
    $actifs = membres_actifs();
    $a_jour = count(array_filter($actifs, 'cotisation_a_jour'));
    $html = titre_page('Bureau', 'Membres', count($actifs) . ' membre' . (count($actifs) > 1 ? 's' : '') . ', dont ' . $a_jour . ' à jour de cotisation.') . messages_ok()
        . '<p class="boutons"><a class="bouton plein" href="?p=inviter">＋ Inviter quelqu’un</a><a class="bouton" href="?p=recap">Le récap des profils</a></p>';
    $l = '';
    foreach ($candidats as $m) {
        $l .= '<div class="ligne-carte"><div class="quoi">' . avatar($m) . '<div><div class="nom">' . h(nom_complet($m)) . '</div><div class="quand">Demande du ' . h(date_courte((string) ($m['candidature']['date'] ?? ''))) . '</div></div></div><div class="actions">' . lien_membre($m, 'Voir la demande', 'bouton plein') . '</div></div>';
    }
    $html .= '<div class="panneau"><h2>Demandes d’adhésion</h2>' . ($l !== '' ? '<div>' . $l . '</div>' : '<p class="aide">Aucune demande en attente.</p>') . '</div>';
    $l = '';
    foreach ($actifs as $m) {
        $l .= '<div class="ligne-carte"><div class="quoi">' . avatar($m) . '<div><div class="nom">' . h(nom_complet($m)) . '</div><div>' . etat_membre($m) . '</div>' . suivi_cotisation($m) . '</div></div><div class="actions">' . bouton_relance($m, 'membres') . lien_membre($m) . '</div></div>';
    }
    $html .= '<div class="panneau"><h2>Les membres</h2>' . ($l !== '' ? '<div>' . $l . '</div>' : '<p class="aide">Personne pour l’instant.</p>') . '<p class="aide">« Relancer » envoie tout de suite au membre un rappel de cotisation, signé de ton prénom ; sa réponse arrive dans ta boîte.</p></div>';
    $c = reglage_cotisation();
    $html .= '<form method="post" action="/espace/?p=membres" class="champs panneau" id="cotisations"><h2>Les cotisations en ligne</h2>
<p class="aide">Tant qu’aucune date n’est posée, personne n’est relancé ni retiré automatiquement pour une première cotisation. Une fois les paiements ouverts, un membre qui n’a jamais payé (hors bureau) a un mois, à partir de cette date ou de son entrée si elle est plus tardive : il reçoit un mail 15 jours avant la limite, puis son espace est retiré. Les mails et l’espace des membres donnent le lien.</p>
<input type="hidden" name="action" value="cotisation-reglages">' . champ_jeton() . '
<div class="ligne">' . f_texte('ouverture', 'Paiements ouverts à partir du', (string) ($c['ouverture'] ?? ''), 'date') . f_texte('lien', 'Lien HelloAsso', (string) ($c['lien'] ?? ''), 'url', 'placeholder="https://www.helloasso.com/associations/…" maxlength="300"') . '</div>
<p class="note">Aujourd’hui, les membres lisent : « ' . h(cotisation_comment()) . ' »</p>
<div class="boutons"><button type="submit" class="bouton">Enregistrer</button></div>
</form>';
    page('Membres', $html, 'membres');
}

function page_recap(): void
{
    $lignes = '';
    foreach (membres_actifs() as $m) {
        $p = $m['profil'] ?? [];
        $adh = $m['adhesion'] ?? [];
        $lignes .= '<tr><td>' . avatar($m) . '<a href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">' . h(nom_complet($m)) . '</a>' . (est_bureau($m) ? ' ' . tag_bureau($m) : '') . '<br><span class="quand">' . h((string) ($p['ville'] ?? '')) . '</span></td>'
            . '<td>' . h((string) $m['email']) . '<br>' . h((string) ($p['telephone'] ?? '')) . '</td>'
            . '<td>' . h(implode(' · ', array_filter([PRATIQUES[$p['pratique'] ?? ''] ?? '', NIVEAUX[$p['niveau'] ?? ''] ?? '']))) . '</td>'
            . '<td>' . (($p['photos'] ?? 'oui') === 'non' ? '<strong>Non</strong>' : 'Oui') . '</td>'
            . '<td>' . (!empty($p['annuaire']) ? 'Oui' : 'Non') . '</td>'
            . '<td>' . (!empty($adh['depuis']) ? h(date_simple((string) $adh['depuis'])) : '') . '</td>'
            . '<td>' . (cotisation_a_jour($m) ? 'Jusqu’au ' . h(date_simple((string) $adh['jusqu_au'])) : '<strong>À régler</strong>') . '</td></tr>';
    }
    page('Récap des profils', '<p class="mono"><a href="?p=membres">← Membres</a></p>' . titre_page('Bureau', 'Le récap des profils', 'Tous les membres, d’un coup d’œil. Pour corriger une présentation ou noter une cotisation, ouvre le membre.')
        . '<div class="panneau defile"><table><tr><th>Membre</th><th>Contact</th><th>Pratique</th><th>Photos</th><th>Annuaire</th><th>Membre depuis</th><th>Cotisation</th></tr>' . $lignes . '</table></div>', 'membres');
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
    $html = '<p class="mono"><a href="?p=membres">← Membres</a></p>' . messages_ok() . erreurs_html($erreurs)
        . '<div class="photo-profil">' . avatar($m) . '<div>' . titre_page(($m['statut'] ?? '') === 'candidat' ? 'Demande d’adhésion' : 'Membre', nom_complet($m)) . '<div>' . etat_membre($m) . '</div></div></div>';
    if (($m['statut'] ?? '') === 'candidat') {
        $mot = trim((string) ($m['candidature']['message'] ?? ''));
        $html .= '<div class="panneau sombre"><h2>Sa demande</h2><p class="quand" style="color: #A39E96">Reçue le ' . h(date_courte((string) ($m['candidature']['date'] ?? ''))) . '</p>'
            . ($mot !== '' ? '<p>« ' . nl2br(h($mot)) . ' »</p>' : '')
            . '<div class="boutons"><form method="post" action="/espace/"><input type="hidden" name="action" value="accepter"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton plein">Accepter</button></form>'
            . '<a class="bouton" href="?p=refuser&amp;id=' . $id . '">Refuser</a></div>'
            . '<p class="aide">Accepter : la personne reçoit un mail pour choisir son mot de passe. La cotisation se note ensuite ici.</p></div>';
    }
    $html .= '<div class="panneau"><h2>Profil</h2><table>' . $table . '</table></div>';
    $html .= '<form method="post" action="/espace/?p=membre&amp;id=' . $id . '" class="champs panneau"><h2>Présentation</h2><p class="aide">Ce que le membre écrit dans l’annuaire. Le bureau peut la corriger ou la raccourcir ; le reste du profil appartient au membre.</p>
<input type="hidden" name="action" value="moderer"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
<textarea name="presentation" maxlength="400" aria-label="Présentation">' . h((string) ($p['presentation'] ?? '')) . '</textarea>
<div class="boutons"><button type="submit" class="bouton">Corriger la présentation</button></div>
</form>';
    if (($m['statut'] ?? '') === 'actif') {
        $adh = $m['adhesion'] ?? [];
        $html .= '<form method="post" action="/espace/?p=membre&amp;id=' . $id . '" class="champs panneau"><h2>Adhésion et rôle</h2>
<input type="hidden" name="action" value="membre-maj"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
' . (($fe = fin_espace($m)) ? bandeau(($fe['raison'] === 'renouvellement' ? 'Adhésion finie le ' . h(date_simple((string) $adh['jusqu_au'])) . ' : sans renouvellement' : 'Première cotisation pas encore réglée : sans elle') . ', son espace sera retiré le ' . h(date_simple($fe['date'])) . '. Quand c’est payé, note la date ci-dessous.', true) : (est_bureau($m) ? '<p class="aide">Membre du bureau : son espace n’est jamais retiré automatiquement.</p>' : '<p class="aide">Sans renouvellement, l’espace est retiré tout seul un mois après la fin de l’adhésion.</p>')) . (($r = derniere_relance($m)) !== '' ? '<p class="aide">Dernière relance le ' . h(date_simple($r)) . '.</p>' : '') . '
<div class="ligne">' . f_texte('depuis', 'Membre depuis', (string) ($adh['depuis'] ?? ''), 'date') . f_texte('jusqu_au', 'Cotisation payée jusqu’au', (string) ($adh['jusqu_au'] ?? ''), 'date', '', 'Par exemple le 31 décembre de l’année payée.') . '</div>
' . f_texte('note', 'Note du bureau (le membre ne la voit pas)', (string) ($adh['note'] ?? ''), 'text', 'maxlength="200" placeholder="Payé en espèces le 13 janvier…"') . '
' . f_choix('role', 'Rôle', ['membre' => 'Membre', 'bureau' => 'Bureau (voit et gère tout)'], (string) ($m['role'] ?? 'membre')) . '
' . f_choix('fonction', 'Fonction au bureau', ['' => '—'] + FONCTIONS, (string) ($m['fonction'] ?? '')) . '
<div class="boutons"><button type="submit" class="bouton plein">Enregistrer</button></div>
</form>';
        $html .= '<div class="boutons">' . bouton_relance($m, 'membre');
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
    page('Refuser', '<p class="mono"><a href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">← La demande</a></p>'
        . titre_page('Demande d’adhésion', 'Refuser la demande de ' . nom_complet($m) . ' ?', 'La demande est effacée, avec les informations qu’elle contenait.') . '
<form method="post" action="/espace/" class="champs panneau">
<input type="hidden" name="action" value="refuser"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
' . f_case('prevenir', 'Lui envoyer un mail : « Merci pour ta demande. Le bureau ne peut pas y donner suite pour l’instant ; l’apéro reste ouvert à tous, au plaisir de t’y voir. »', true) . '
<div class="boutons"><button type="submit" class="bouton danger">Refuser</button><a class="bouton" href="?p=membres">Annuler</a></div>
</form>', 'membres');
}

function page_retirer_membre(array $m): void
{
    page('Retirer', '<p class="mono"><a href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">← ' . h(nom_complet($m)) . '</a></p>'
        . titre_page('Membre', 'Retirer ' . nom_complet($m) . ' de l’espace ?', 'Son compte, sa photo, ses images partagées et ses inscriptions sont effacés. Il ne pourra plus se connecter. Pense à garder son adhésion dans le registre de l’asso si elle compte.') . '
<form method="post" action="/espace/" class="boutons panneau">
<input type="hidden" name="action" value="retirer-membre"><input type="hidden" name="id" value="' . h((string) $m['id']) . '">' . champ_jeton() . '
<button type="submit" class="bouton danger">Oui, retirer</button><a class="bouton" href="?p=membre&amp;id=' . rawurlencode((string) $m['id']) . '">Non</a>
</form>', 'membres');
}

function page_inviter(array $erreurs = []): void
{
    page('Inviter', '<p class="mono"><a href="?p=membres">← Membres</a></p>' . titre_page('Bureau', 'Inviter quelqu’un', 'La personne reçoit un mail avec un lien pour choisir son mot de passe (valable 14 jours). Elle complète ensuite son profil elle-même.')
        . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=inviter" class="champs panneau">
<input type="hidden" name="action" value="inviter">' . champ_jeton() . '
<div class="ligne">' . f_texte('prenom', 'Prénom', champ('prenom', 60), 'text', 'required') . f_texte('nom', 'Nom', champ('nom', 60), 'text', 'required') . '</div>
' . f_texte('email', 'E-mail', champ('email', 120), 'email', 'required') . '
<div class="ligne">' . f_texte('depuis', 'Membre depuis (facultatif)', champ('depuis', 10), 'date') . f_texte('jusqu_au', 'Cotisation payée jusqu’au (facultatif)', champ('jusqu_au', 10), 'date') . '</div>
' . f_choix('role', 'Rôle', ['membre' => 'Membre', 'bureau' => 'Bureau (voit et gère tout)'], (string) ($_POST['role'] ?? 'membre')) . '
' . f_choix('fonction', 'Fonction au bureau (si bureau)', ['' => '—'] + FONCTIONS, (string) ($_POST['fonction'] ?? '')) . '
<div class="boutons"><button type="submit" class="bouton plein">Inviter</button></div>
</form>', 'membres');
}

// ---------- Dates et éditions ----------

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
    $ligne = function (array $e) use ($numeros, $ins) {
        $id = rawurlencode((string) $e['id']);
        $n = count($ins[$e['id']] ?? []);
        return ligne_rdv($e, $numeros, (!empty($e['inscriptions']) || $n ? '<a class="bouton vert" href="?p=inscrits&amp;id=' . $id . '">' . $n . ' inscrit' . ($n > 1 ? 's' : '') . '</a>' : '')
            . '<a class="bouton" href="?p=modifier&amp;id=' . $id . '">Modifier</a><a class="bouton danger" href="?p=retirer&amp;id=' . $id . '">Retirer</a>');
    };
    $html = titre_page('Bureau', 'Dates et éditions', 'Ce que tu saisis ici est en ligne tout de suite, sur la page Agenda et en haut de l’accueil. Une date passée disparaît toute seule du site le lendemain.') . messages_ok()
        . '<p class="boutons"><a class="bouton plein" href="?p=ajouter">＋ Ajouter une date</a><a class="bouton" href="?p=editions">Les éditions</a></p>';
    $html .= '<div class="panneau"><h2>À venir</h2>' . ($a_venir ? '<div>' . implode('', array_map($ligne, $a_venir)) . '</div>' : '<p class="aide">Aucune date saisie. En attendant, l’accueil annonce tout seul le prochain 2<sup>e</sup> mercredi du mois.</p>') . '</div>';
    if ($sans_date) {
        $html .= '<div class="panneau"><h2>Sans date</h2><p class="aide">Affichés à la fin de l’agenda, avec « Date à venir » ou le texte de ton choix.</p><div>' . implode('', array_map($ligne, $sans_date)) . '</div></div>';
    }
    $mois = '';
    foreach ([3, 6, 12] as $n) {
        $mois .= '<option value="' . $n . '"' . ($n === 6 ? ' selected' : '') . '>les ' . $n . ' prochains mois</option>';
    }
    $html .= '<form method="post" action="/espace/?p=dates" class="panneau"><h2>Les apéros du 2<sup>e</sup> mercredi</h2>
<p class="aide">Ajoute d’un coup les apéros (19 h 30, WeForge), sans doublon. Tu pourras ensuite modifier ou retirer une date, pour l’été par exemple.</p>
<input type="hidden" name="action" value="mercredis">' . champ_jeton() . '
<div class="ligne"><div><label for="mois">Pour</label><select id="mois" name="mois">' . $mois . '</select></div>
<div style="align-self: flex-end"><button type="submit" class="bouton">Ajouter les apéros</button></div></div>
</form>';
    if ($passees) {
        $html .= '<details class="panneau"><summary>Dates passées (' . count($passees) . ')</summary><div>' . implode('', array_map($ligne, array_slice($passees, 0, 36))) . '</div></details>';
    }
    $modif = lire_json(agenda_fichier())['modifie'] ?? '';
    $html .= '<p class="aide">' . ($modif !== '' ? 'Dernière modification : ' . h(date_courte(substr($modif, 0, 10))) . ' à ' . h(agenda_heure(substr($modif, 11, 5))) . '. ' : '') . 'Chaque modification garde une sauvegarde.</p>';
    page('Dates et éditions', $html, 'dates');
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
    $html = '<p class="mono"><a href="?p=dates">← Les dates</a></p>' . titre_page('Bureau', $nouveau ? 'Ajouter une date' : 'Modifier') . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=dates" class="champs panneau" id="formulaire">
<input type="hidden" name="action" value="' . ($nouveau ? 'ajouter' : 'modifier') . '"><input type="hidden" name="id" value="' . h($v('id')) . '">' . champ_jeton() . '
<fieldset><legend>Type</legend><div class="choix">' . $types . '</div></fieldset>
<div class="ligne">' . f_texte('date', 'Date', $v('date'), 'date', '', 'Laisse vide si la date n’est pas encore fixée.') . f_texte('quand', 'Sans date, afficher', $v('quand'), 'text', 'placeholder="Date à venir" maxlength="40"') . '</div>
<div class="ligne">' . f_texte('heure', 'Début', $v('heure'), 'time') . f_texte('heure_fin', 'Fin (si utile)', $v('heure_fin'), 'time') . '</div>
<div class="ligne">' . f_texte('lieu', 'Lieu', $v('lieu'), 'text', 'placeholder="WeForge" maxlength="80"') . f_texte('precision', 'Précision', $v('precision'), 'text', 'placeholder="6 à 8 personnes" maxlength="80"') . '</div>
' . f_texte('titre', 'Titre', $v('titre'), 'text', 'required maxlength="90"') . '
<div><label for="texte">Texte</label><textarea id="texte" name="texte" maxlength="500">' . h($v('texte')) . '</textarea><p class="note">Une ou deux phrases. Le prix, le nombre de places, comment réserver.</p></div>
<div><label for="bouton">Bouton sur le site</label><select id="bouton" name="bouton">' . $boutons . '</select></div>
<fieldset><legend>Inscriptions des membres</legend>
' . f_case('inscriptions', 'Les membres peuvent s’inscrire depuis leur espace (utile pour les petits formats et les workshops).', !empty($e['inscriptions'])) . '
<div style="margin-top: 12px; max-width: 220px">' . f_texte('places', 'Places (0 = sans limite)', (string) ((int) ($e['places'] ?? 0)), 'number', 'min="0" max="999"') . '</div></fieldset>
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
            $lignes .= '<tr><td>' . avatar($m) . h(nom_complet($m)) . '</td><td><a href="mailto:' . h((string) $m['email']) . '">' . h((string) $m['email']) . '</a></td><td>' . h(date_courte((string) $quand)) . '</td></tr>';
        }
    }
    $places = (int) ($e['places'] ?? 0);
    page('Inscrits', '<p class="mono"><a href="?p=dates">← Les dates</a></p>' . titre_page('Inscrits', agenda_typo((string) $e['titre']), h((($e['date'] ?? '') !== '' ? date_courte($e['date']) : '') . ' · ' . count($ins) . ' inscrit' . (count($ins) > 1 ? 's' : '') . ($places > 0 ? ' sur ' . $places . ' places' : '')))
        . '<div class="panneau defile">' . ($lignes !== '' ? '<table><tr><th>Membre</th><th>E-mail</th><th>Inscrit le</th></tr>' . $lignes . '</table>' : '<p class="aide">Personne pour l’instant.</p>')
        . ($lignes !== '' ? '<p><a class="bouton" href="?p=ecrire&amp;a=rdv-' . rawurlencode((string) $e['id']) . '">Écrire aux inscrits</a></p>' : '') . '</div>', 'dates');
}

function page_retirer_date(array $e): void
{
    page('Retirer', '<p class="mono"><a href="?p=dates">← Les dates</a></p>' . titre_page('Bureau', 'Retirer cette date ?', 'Elle disparaît du site tout de suite, avec ses inscriptions. Une sauvegarde est gardée. Pour un apéro, les numéros d’édition suivants se recalent.')
        . '<div class="panneau">' . ligne_rdv($e, numeros_editions(agenda_toutes()), '') . '
<form method="post" action="/espace/?p=dates" class="boutons">
<input type="hidden" name="action" value="retirer"><input type="hidden" name="id" value="' . h((string) $e['id']) . '">' . champ_jeton() . '
<button type="submit" class="bouton plein">Oui, retirer</button><a class="bouton" href="?p=dates">Non, garder</a>
</form></div>', 'dates');
}

function page_editions(array $erreurs = []): void
{
    $dates = agenda_toutes();
    $numeros = numeros_editions($dates);
    $ref = reglages()['edition'] ?? [];
    $pres = presences();
    $auj = agenda_aujourdhui();
    $aperos = array_values(array_filter($dates, function ($e) {
        return ($e['type'] ?? '') === 'apero' && ($e['date'] ?? '') !== '';
    }));
    usort($aperos, function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    $champ = function (string $nom, $valeur, string $label) {
        return '<label class="mini"><span>' . $label . '</span><input type="number" name="' . $nom . '" min="0" max="999" value="' . ($valeur === null ? '' : (int) $valeur) . '" inputmode="numeric"></label>';
    };
    $lignes = '';
    foreach ($aperos as $e) {
        $p = $pres[$e['id']] ?? [];
        $passe = $e['date'] <= $auj;
        $lignes .= '<tr id="e-' . h((string) $e['id']) . '"><td class="grand" style="font-size: 26px">' . (isset($numeros[$e['id']]) ? h((string) $numeros[$e['id']]) : '—') . '</td><td>' . h(date_courte($e['date'])) . '<br><span class="quand">' . h(agenda_typo((string) $e['titre'])) . '</span></td><td>'
            . ($passe
                ? '<form method="post" action="/espace/?p=editions" class="presences"><input type="hidden" name="action" value="presences"><input type="hidden" name="id" value="' . h((string) $e['id']) . '">' . champ_jeton()
                    . $champ('presents', $p['presents'] ?? null, 'Présents') . $champ('membres', $p['membres'] ?? null, 'dont membres') . $champ('nouveaux', $p['nouveaux'] ?? null, 'dont 1<sup>res</sup> fois')
                    . '<button type="submit" class="bouton">Noter</button></form>'
                : '<span class="quand">À venir</span>')
            . '</td></tr>';
    }
    // Le suivi : moyenne, record, et les derniers apéros en barres.
    $notes = [];
    foreach ($aperos as $e) {
        if (isset($pres[$e['id']]['presents'])) {
            $notes[] = ['e' => $e, 'n' => (int) $pres[$e['id']]['presents'], 'nouveaux' => $pres[$e['id']]['nouveaux'] ?? null];
        }
    }
    $suivi = '';
    if ($notes) {
        $total = array_sum(array_column($notes, 'n'));
        $record = $notes[0];
        foreach ($notes as $x) {
            if ($x['n'] > $record['n']) {
                $record = $x;
            }
        }
        $max = max(1, $record['n']);
        $barres = '';
        foreach (array_reverse(array_slice($notes, 0, 12)) as $x) {
            $num = $numeros[$x['e']['id']] ?? '';
            $barres .= '<div class="barre-pres" title="' . h(date_courte($x['e']['date']) . ' : ' . $x['n'] . ' présents') . '"><span class="val">' . $x['n'] . '</span><i style="height: ' . max(4, (int) round($x['n'] / $max * 120)) . 'px"></i><span class="lbl">' . h($num !== '' ? $num . 'e' : substr($x['e']['date'], 5, 5)) . '</span></div>';
        }
        $suivi = '<div class="panneau"><h2>Les présents</h2><div class="chiffres">'
            . '<div class="stat"><b>' . number_format($total / count($notes), 0, ',', ' ') . '</b><small>présents en moyenne, sur ' . count($notes) . ' apéro' . (count($notes) > 1 ? 's' : '') . ' notés</small></div>'
            . '<div class="stat"><b>' . $record['n'] . '</b><small>le record, le ' . h(date_courte($record['e']['date'])) . '</small></div>'
            . '<div class="stat"><b>' . $notes[0]['n'] . '</b><small>au dernier noté, le ' . h(date_courte($notes[0]['e']['date'])) . ($notes[0]['nouveaux'] !== null ? ', dont ' . (int) $notes[0]['nouveaux'] . ' première' . ((int) $notes[0]['nouveaux'] > 1 ? 's' : '') . ' fois' : '') . '</small></div>'
            . '</div>' . (count($notes) > 1 ? '<div class="barres-pres">' . $barres . '</div>' : '') . '</div>';
    }
    $html = '<p class="mono"><a href="?p=dates">← Les dates</a></p>' . titre_page('Bureau', 'Les éditions', 'Chaque apéro saisi dans les dates reçoit son numéro tout seul, à partir d’un repère : un apéro dont vous connaissez le numéro. Un apéro retiré (annulé) ne compte pas : les suivants se recalent. Après chaque apéro, notez combien vous étiez : c’est le suivi de l’asso.')
        . messages_ok() . erreurs_html($erreurs) . $suivi . '
<div class="panneau"><h2>Toutes les éditions</h2>' . ($lignes !== '' ? '<div class="defile"><table class="editions"><tr><th>N°</th><th>Date</th><th>Combien étiez-vous ?</th></tr>' . $lignes . '</table></div><p class="aide">Seuls les présents comptent ; « dont membres » et « dont premières fois » sont facultatifs. Laisser tout vide et noter efface le chiffre.</p>' : '<p class="aide">Aucun apéro saisi.</p>') . '</div>
<form method="post" action="/espace/?p=editions" class="champs panneau">
<h2>Le repère</h2>
<input type="hidden" name="action" value="editions">' . champ_jeton() . '
<div class="ligne">' . f_texte('date', 'L’apéro du', (string) ($ref['date'] ?? '2026-12-09'), 'date', 'required') . f_texte('numero', 'est l’édition n°', (string) ($ref['numero'] ?? ''), 'number', 'min="1" max="999" required') . '</div>
<p class="note">Même si cet apéro n’est pas dans les dates, ceux d’après se comptent à partir de lui.</p>
<div class="boutons"><button type="submit" class="bouton">Régler le compteur</button></div>
</form>';
    page('Les éditions', $html, 'dates');
}

// ---------- Images de l'apéro ----------

/** Les apéros dont on a des images : le prochain, puis ceux du dernier mois. */
function aperos_avec_images(): array
{
    $liste = [];
    $prochain = apero_du_partage();
    $liste[(string) $prochain['id']] = $prochain;
    $par_id = [];
    foreach (agenda_toutes() as $e) {
        $par_id[(string) ($e['id'] ?? '')] = $e;
    }
    foreach (glob(fichier('partages') . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $eid = basename($dir);
        if (isset($par_id[$eid]) && ($par_id[$eid]['date'] ?? '') !== '') {
            $liste[$eid] = $par_id[$eid];
        } elseif (preg_match('/^auto-(\d{4}-\d{2}-\d{2})$/', $eid, $x)) {
            $liste[$eid] = agenda_apero_par_defaut($x[1]);
        }
    }
    uasort($liste, function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    return $liste;
}

function page_partages(): void
{
    nettoyer_partages();
    $html = titre_page('Bureau', 'Images de l’apéro', 'Les images déposées par les membres et les participants, en originaux. Le partage ferme à midi le jour de l’apéro : téléchargez le zip après, pour la soirée. Les images sont effacées du site un mois après.') . messages_ok();
    foreach (aperos_avec_images() as $eid => $e) {
        $par = images_partagees((string) $eid);
        $infos = infos_partage((string) $eid);
        $total = array_sum(array_map('count', $par));
        $num = numero_edition($e);
        $html .= '<div class="panneau"><p class="surtitre">' . h(trim(date_courte($e['date']) . ($num !== '' ? ' · ' . $num : ''))) . '</p><h2>' . h(agenda_typo((string) $e['titre'])) . ' · ' . $total . ' image' . ($total > 1 ? 's' : '') . '</h2>';
        if ($total) {
            $np = count(presentateurs((string) $eid));
            $html .= '<p><span class="tag' . ($np >= PRESENTATEURS_MAX ? ' rouge' : ' vert') . '">' . $np . ' / ' . PRESENTATEURS_MAX . ' présentations</span> Le tour de table est limité à ' . PRESENTATEURS_MAX . ' personnes par soirée ; les photos de soirée ne comptent pas. Retirer les images de quelqu’un libère sa place.</p>';
            $html .= '<p class="aide">Dans l’ordre de passage : le premier qui a déposé passe le premier. Le zip contient les originaux, tels qu’envoyés, numérotés dans cet ordre, avec un fichier « Ordre de passage ».</p><p class="boutons"><a class="bouton plein" href="?p=zip&amp;id=' . rawurlencode((string) $eid) . '">Télécharger les originaux (.zip)</a><a class="bouton" href="?p=ecran&amp;id=' . rawurlencode((string) $eid) . '" target="_blank" rel="noopener">Aperçu en diaporama</a></p>';
            foreach ($par as $mid => $noms) {
                $m = membre((string) $mid);
                $html .= '<div class="ligne-carte"><div class="quoi">' . ($m ? avatar($m) . '<div class="nom">' . (est_participant($m) ? '<span class="tag gris">Participant</span>' . h(credit($m)) : h(nom_complet($m))) . (!empty($infos[$mid]['serie']) ? ' <span class="tag vert">Série</span>' : '') . (($infos[$mid]['usage'] ?? '') === 'soiree' ? ' <span class="tag">Photos de soirée · originaux au Drive</span>' : '') . '</div>' : '<div class="nom">Ancien membre</div>') . '</div><div class="quand">' . count($noms) . ' image' . (count($noms) > 1 ? 's' : '') . '</div></div>'
                    . '<p>' . niveau_html($infos[$mid] ?? null) . '</p>' . (($infos[$mid]['texte'] ?? '') !== '' ? '<p class="aide">' . nl2br(h((string) $infos[$mid]['texte'])) . '</p>' : '')
                    . '<div class="vignettes">';
                foreach ($noms as $nom) {
                    $html .= '<div class="vignette"><img src="?p=image&amp;quoi=partage&amp;e=' . rawurlencode((string) $eid) . '&amp;f=' . rawurlencode($nom) . '&amp;petit=1" alt="" loading="lazy"><form method="post" action="/espace/?p=partages"><input type="hidden" name="action" value="partage-retirer-bureau"><input type="hidden" name="e" value="' . h((string) $eid) . '"><input type="hidden" name="f" value="' . h($nom) . '">' . champ_jeton() . '<button type="submit">Retirer</button></form></div>';
                }
                $html .= '</div>';
            }
        } else {
            $html .= '<p class="aide">Aucune image pour l’instant.</p>';
        }
        $html .= '</div>';
    }
    page('Images de l’apéro', $html, 'partages');
}

function page_ecran(string $eid): void
{
    $e = null;
    foreach (aperos_avec_images() as $id => $x) {
        if ((string) $id === $eid) {
            $e = $x;
        }
    }
    if (!$e) {
        aller('/espace/?p=partages&ok=introuvable');
    }
    $diapos = [];
    $infos = infos_partage($eid);
    foreach (images_partagees($eid) as $mid => $noms) {
        $m = membre((string) $mid);
        $niv = (string) ($infos[$mid]['niveau'] ?? '');
        $qui = $m ? (est_participant($m) ? credit($m) : nom_complet($m)) : '';
        $diapos[] = ['carte' => true, 'qui' => $qui, 'n' => count($noms) . ' image' . (count($noms) > 1 ? 's' : '') . (!empty($infos[$mid]['serie']) ? ' · une série' : ''),
            'niveau' => isset(NIVEAUX_RETOUR[$niv]) ? 'Niveau ' . $niv . ' · « ' . NIVEAUX_RETOUR[$niv][0] . ' »' : '',
            'detail' => isset(NIVEAUX_RETOUR[$niv]) ? NIVEAUX_RETOUR[$niv][1] : '', 'texte' => (string) ($infos[$mid]['texte'] ?? '')];
        foreach ($noms as $i => $nom) {
            $diapos[] = ['src' => '?p=image&quoi=partage&e=' . rawurlencode($eid) . '&f=' . rawurlencode($nom), 'qui' => $qui, 'n' => ($i + 1) . '/' . count($noms)];
        }
    }
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Diaporama · Apé’RAW</title>
<style>' . css_espace() . '
html, body { height: 100%; } body { background: #000; color: #EFECE6; overflow: hidden; }
#scene { position: fixed; inset: 0; display: grid; place-items: center; }
#scene img { max-width: 100vw; max-height: 100vh; object-fit: contain; }
#legende { position: fixed; left: 28px; bottom: 22px; display: flex; gap: 16px; align-items: baseline; text-shadow: 0 1px 8px rgba(0,0,0,.8); }
#legende b { font-family: "Anton", Impact, sans-serif; font-weight: 400; font-size: 34px; text-transform: uppercase; }
#legende span { font-family: "IBM Plex Mono", monospace; font-size: 14px; letter-spacing: 2px; }
#aide { position: fixed; right: 20px; bottom: 22px; font-family: "IBM Plex Mono", monospace; font-size: 12px; letter-spacing: 2px; text-transform: uppercase; color: #8C867E; }
#vide { font-family: "Anton", Impact, sans-serif; font-size: 40px; text-transform: uppercase; }
#carte { position: fixed; inset: 0; display: none; flex-direction: column; justify-content: center; padding: 0 10vw; gap: 2.2vh; background: #141312; }
#carte .ctit { font-family: "Anton", Impact, sans-serif; font-size: 9vw; line-height: .95; text-transform: uppercase; }
#carte .cniv { font-family: "IBM Plex Mono", monospace; font-size: 2vw; letter-spacing: .15em; text-transform: uppercase; color: #E5484D; }
#carte .cdet { font-size: 2vw; color: #A39E96; }
#carte .ctxt { font-size: 2.6vw; max-width: 60ch; line-height: 1.35; }
#carte .cn { font-family: "IBM Plex Mono", monospace; font-size: 1.4vw; letter-spacing: .2em; text-transform: uppercase; color: #8C867E; }
</style></head><body>
<div id="scene">' . ($diapos ? '<img id="img" alt="">' : '<p id="vide">Aucune image</p>') . '</div>
<div id="carte"><p class="cn" id="cn"></p><p class="ctit" id="ctit"></p><p class="cniv" id="cniv"></p><p class="cdet" id="cdet"></p><p class="ctxt" id="ctxt"></p></div>
<div id="legende"><b id="qui"></b><span id="n"></span></div>
<div id="aide">← → pour naviguer · F plein écran · <span id="pos"></span></div>
<script>
(function () {
  var d = ' . json_encode($diapos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ', i = 0, img = document.getElementById("img");
  if (!d.length) return;
  var carte = document.getElementById("carte"), legende = document.getElementById("legende");
  function montre() {
    var x = d[i];
    document.getElementById("pos").textContent = (i + 1) + " / " + d.length;
    if (x.carte) {
      carte.style.display = "flex"; legende.style.display = "none";
      document.getElementById("cn").textContent = x.n;
      document.getElementById("ctit").textContent = x.qui;
      document.getElementById("cniv").textContent = x.niveau;
      document.getElementById("cdet").textContent = x.detail;
      document.getElementById("ctxt").textContent = x.texte;
    } else {
      carte.style.display = "none"; legende.style.display = "flex";
      img.src = x.src;
      document.getElementById("qui").textContent = x.qui;
      document.getElementById("n").textContent = x.n;
    }
    for (var k = i + 1; k < Math.min(d.length, i + 3); k++) { if (d[k].src) { var p = new Image(); p.src = d[k].src; } }
  }
  function va(k) { i = (i + k + d.length) % d.length; montre(); }
  document.addEventListener("keydown", function (e) {
    if (e.key === "ArrowRight" || e.key === " " || e.key === "PageDown") va(1);
    else if (e.key === "ArrowLeft" || e.key === "PageUp") va(-1);
    else if (e.key === "f" || e.key === "F") { if (!document.fullscreenElement) document.documentElement.requestFullscreen(); else document.exitFullscreen(); }
  });
  document.addEventListener("click", function (e) { va(e.clientX < window.innerWidth / 3 ? -1 : 1); });
  montre();
})();
</script></body></html>';
    exit;
}

function envoyer_zip(string $eid): void
{
    $par = images_partagees($eid);
    if (!$par || !class_exists('ZipArchive')) {
        aller('/espace/?p=partages&ok=introuvable');
    }
    @set_time_limit(300);  // des originaux : plusieurs centaines de Mo pour un apéro chargé
    creer_dossier(fichier('tmp'));
    $tmp = fichier('tmp/zip-' . bin2hex(random_bytes(6)) . '.zip');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE);
    $infos = infos_partage($eid);
    $ordre = "Ordre de passage\n\n";
    $k = 1;
    foreach ($par as $mid => $noms) {
        $m = membre((string) $mid);
        $niv = (string) ($infos[$mid]['niveau'] ?? '');
        $genre = (!empty($infos[$mid]['serie']) ? ' · une série' : '') . (($infos[$mid]['usage'] ?? '') === 'soiree' ? ' · photos de soirée' : '') . ($m && est_participant($m) ? ' · participant' : '');
        $ordre .= sprintf('%02d', $k) . ' · ' . ($m ? (est_participant($m) ? credit($m) : nom_complet($m)) : 'membre') . ' · ' . count($noms) . ' image(s)' . $genre . "\n"
            . '   ' . (isset(NIVEAUX_RETOUR[$niv]) ? 'Niveau ' . $niv . ' : « ' . NIVEAUX_RETOUR[$niv][0] . ' » ' . NIVEAUX_RETOUR[$niv][1] : 'Niveau pas choisi') . "\n"
            . (($infos[$mid]['texte'] ?? '') !== '' ? '   « ' . str_replace("\n", ' ', (string) $infos[$mid]['texte']) . " »\n" : '') . "\n";
        $k++;
    }
    $zip->addFromString('00 Ordre de passage.txt', $ordre);
    $k = 1;
    foreach ($par as $mid => $noms) {
        $m = membre((string) $mid);
        $qui = $m ? nom_complet($m) : 'membre';
        $qui = trim((string) preg_replace('/[^\p{L}\p{N} \'’-]+/u', '', $qui));
        foreach ($noms as $i => $nom) {
            $dans = sprintf('%02d %s - %02d.%s', $k, $qui, $i + 1, pathinfo($nom, PATHINFO_EXTENSION));
            $zip->addFile(dossier_partage($eid) . '/' . $nom, $dans);
            $zip->setCompressionName($dans, ZipArchive::CM_STORE);  // les images sont rangées telles quelles, sans être recompressées
        }
        $k++;
    }
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($tmp));
    header('Content-Disposition: attachment; filename="aperaw-images-' . $eid . '.zip"');
    readfile($tmp);
    unlink($tmp);
    exit;
}

// ---------- Écrire aux membres ----------

/** Les groupes à qui écrire : clé => [libellé, liste de membres]. */
function groupes_destinataires(): array
{
    $actifs = array_values(array_filter(membres_actifs(), function ($m) {
        return !empty($m['hash']) || !empty($m['lien']);
    }));
    $groupes = [
        'tous' => ['Tous les membres', $actifs],
        'bureau' => ['Le bureau', array_values(array_filter($actifs, 'est_bureau'))],
        'cotisation' => ['Les membres dont la cotisation est à régler', array_values(array_filter($actifs, function ($m) {
            return !cotisation_a_jour($m);
        }))],
    ];
    $apero = apero_du_partage();
    $partagent = array_keys(images_partagees((string) $apero['id']));
    $groupes['partage'] = ['Ceux qui partagent des images au prochain apéro', array_values(array_filter($actifs, function ($m) use ($partagent) {
        return in_array($m['id'], $partagent, true);
    }))];
    $ins = inscriptions();
    [$a_venir] = agenda_a_venir();
    foreach ($a_venir as $e) {
        if (!empty($e['inscriptions'])) {
            $ids = array_keys($ins[$e['id']] ?? []);
            $groupes['rdv-' . $e['id']] = ['Les inscrits : ' . agenda_typo((string) $e['titre']) . ' (' . date_courte($e['date']) . ')', array_values(array_filter($actifs, function ($m) use ($ids) {
                return in_array($m['id'], $ids, true);
            }))];
        }
    }
    return $groupes;
}

function page_ecrire(array $moi, array $erreurs = []): void
{
    $groupes = groupes_destinataires();
    $choisi = (string) ($_POST['a'] ?? $_GET['a'] ?? 'tous');
    $options = '';
    foreach ($groupes as $k => [$libelle, $liste]) {
        $options .= '<option value="' . h($k) . '"' . ($k === $choisi ? ' selected' : '') . '>' . h($libelle) . ' · ' . count($liste) . '</option>';
    }
    $historique = '';
    foreach (array_slice(array_reverse(lire_json(fichier('envois.json'))['envois'] ?? []), 0, 15) as $x) {
        $historique .= '<tr><td>' . h(date_courte((string) $x['le'])) . '</td><td>' . h((string) $x['sujet']) . '</td><td>' . h((string) $x['a']) . ' · ' . (int) $x['nombre'] . '</td><td>' . h((string) $x['par']) . '</td></tr>';
    }
    page('Écrire aux membres', titre_page('Bureau', 'Écrire aux membres', 'Un mail part à chaque personne, séparément : personne ne voit les adresses des autres. Les réponses arrivent dans ta boîte (' . h((string) $moi['email']) . ').')
        . messages_ok() . erreurs_html($erreurs) . '
<form method="post" action="/espace/?p=ecrire" class="champs panneau">
<input type="hidden" name="action" value="ecrire">' . champ_jeton() . '
<div><label for="a">À qui</label><select id="a" name="a">' . $options . '</select></div>
' . f_texte('sujet', 'Sujet', champ('sujet', 120), 'text', 'required maxlength="120"') . '
<div><label for="message">Message</label><textarea id="message" name="message" required maxlength="5000" style="min-height: 220px" placeholder="Bonjour à tous,…">' . h(texte_long('message', 5000)) . '</textarea><p class="note">Chaque mail commence par « Bonjour Prénom, » ; signe comme tu veux à la fin.</p></div>
<div class="boutons"><button type="submit" class="bouton plein">Envoyer</button></div>
</form>' . ($historique !== '' ? '<div class="panneau defile"><h2>Derniers envois</h2><table><tr><th>Le</th><th>Sujet</th><th>À</th><th>Par</th></tr>' . $historique . '</table></div>' : ''), 'ecrire');
}

// ---------- Réunions du bureau ----------

function lien_agenda_google(array $r): string
{
    $debut = new DateTime($r['date'] . ' ' . (($r['heure'] ?? '') !== '' ? $r['heure'] : '19:00'), new DateTimeZone('Europe/Paris'));
    $fin = (clone $debut)->modify('+2 hours');
    $debut->setTimezone(new DateTimeZone('UTC'));
    $fin->setTimezone(new DateTimeZone('UTC'));
    return 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' . rawurlencode('Réunion du bureau Apé’RAW')
        . '&dates=' . $debut->format('Ymd\THis\Z') . '/' . $fin->format('Ymd\THis\Z')
        . '&details=' . rawurlencode(trim((string) ($r['odj'] ?? '')) . "\n\n" . site_url() . '/espace/?p=reunions')
        . '&location=' . rawurlencode((string) ($r['lieu'] ?? ''));
}

function page_reunions(array $erreurs = [], array $r = []): void
{
    $reunions = reunions();
    $auj = agenda_aujourdhui();
    $a_venir = array_values(array_filter($reunions, function ($x) use ($auj) {
        return ($x['date'] ?? '') >= $auj;
    }));
    $passees = array_reverse(array_values(array_filter($reunions, function ($x) use ($auj) {
        return ($x['date'] ?? '') < $auj;
    })));
    $modif = ($r['id'] ?? '') !== '';
    $ligne = function (array $x, bool $actions) {
        return '<div class="ligne-carte"><div class="quoi"><div><div class="quand">' . h(date_courte((string) $x['date']) . (($x['heure'] ?? '') !== '' ? ' · ' . agenda_heure((string) $x['heure']) : '') . (($x['lieu'] ?? '') !== '' ? ' · ' . $x['lieu'] : '')) . '</div>'
            . (($x['odj'] ?? '') !== '' ? '<p>' . nl2br(h((string) $x['odj'])) . '</p>' : '') . '</div></div>'
            . ($actions ? '<div class="actions"><a class="bouton" href="' . h(lien_agenda_google($x)) . '" target="_blank" rel="noopener">Ajouter à mon agenda</a><a class="bouton" href="?p=reunions&amp;modifier=' . rawurlencode((string) $x['id']) . '">Modifier</a>'
                . '<form method="post" action="/espace/?p=reunions"><input type="hidden" name="action" value="reunion-retirer"><input type="hidden" name="id" value="' . h((string) $x['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton danger">Retirer</button></form></div>' : '')
            . '</div>';
    };
    $html = titre_page('Bureau', 'Réunions du bureau', 'Dès qu’une réunion est posée, chaque membre du bureau reçoit une alerte par mail, avec un lien pour l’ajouter à son agenda.') . messages_ok();
    $html .= '<div class="panneau"><h2>À venir</h2>' . ($a_venir ? '<div>' . implode('', array_map(function ($x) use ($ligne) {
        return $ligne($x, true);
    }, $a_venir)) . '</div>' : '<p class="aide">Aucune réunion posée.</p>') . '</div>';
    $html .= erreurs_html($erreurs) . '<form method="post" action="/espace/?p=reunions" class="champs panneau" id="reunion">
<h2>' . ($modif ? 'Modifier la réunion' : 'Poser la prochaine réunion') . '</h2>
<input type="hidden" name="action" value="reunion"><input type="hidden" name="id" value="' . h((string) ($r['id'] ?? '')) . '">' . champ_jeton() . '
<div class="ligne">' . f_texte('date', 'Date', (string) ($r['date'] ?? ''), 'date', 'required') . f_texte('heure', 'Heure', (string) ($r['heure'] ?? ''), 'time') . f_texte('lieu', 'Lieu', (string) ($r['lieu'] ?? ''), 'text', 'maxlength="100" placeholder="WeForge, en visio…"') . '</div>
<div><label for="odj">Ordre du jour</label><textarea id="odj" name="odj" maxlength="2000" placeholder="1. Bilan de l’apéro de janvier&#10;2. Workshop d’Eliya&#10;3. …">' . h((string) ($r['odj'] ?? '')) . '</textarea></div>
' . f_case('prevenir', 'Prévenir le bureau par mail', true) . '
<div class="boutons"><button type="submit" class="bouton plein">' . ($modif ? 'Enregistrer' : 'Poser la réunion') . '</button>' . ($modif ? '<a class="bouton" href="?p=reunions">Annuler</a>' : '') . '</div>
</form>';
    if ($passees) {
        $html .= '<details class="panneau"><summary>Réunions passées (' . count($passees) . ')</summary><div>' . implode('', array_map(function ($x) use ($ligne) {
            return $ligne($x, false);
        }, $passees)) . '</div><p class="aide">Les comptes rendus se rangent dans <a href="?p=documents">Documents</a>, rubrique « Réunions et comptes rendus ».</p></details>';
    }
    page('Réunions', $html, 'reunions');
}

// ---------- Documents de l'asso ----------

function documents(): array
{
    return lire_json(fichier('documents.json'))['documents'] ?? [];
}

function taille_lisible(int $o): string
{
    return $o >= 1048576 ? number_format($o / 1048576, 1, ',', ' ') . ' Mo' : max(1, (int) round($o / 1024)) . ' Ko';
}

function page_documents(string $erreur = ''): void
{
    $docs = documents();
    $html = titre_page('Bureau', 'Documents de l’asso', 'Statuts, récépissé, assurance, comptes rendus : rangés ici, visibles par le bureau seulement.') . messages_ok() . ($erreur !== '' ? bandeau(h($erreur), true) : '');
    $reunion = prochaine_reunion();
    $html .= '<div class="panneau sombre"><p class="surtitre" style="color: var(--rouge)">Prochaine réunion du bureau</p>'
        . ($reunion ? '<p class="grand">' . h(agenda_date_longue((string) $reunion['date'])) . '</p><p>' . h(trim(agenda_heure((string) ($reunion['heure'] ?? '')) . (($reunion['lieu'] ?? '') !== '' ? ' · ' . $reunion['lieu'] : ''), ' ·')) . '</p>' : '<p class="aide">Aucune réunion posée.</p>')
        . '<p><a class="bouton" href="?p=reunions">' . ($reunion ? 'Voir les réunions' : 'Poser la prochaine réunion') . '</a></p></div>';
    foreach (RUBRIQUES as $k => $nom) {
        $liste = array_values(array_filter($docs, function ($d) use ($k) {
            return ($d['rubrique'] ?? 'autres') === $k;
        }));
        if (!$liste) {
            continue;
        }
        usort($liste, function ($a, $b) {
            return strcmp((string) $b['le'], (string) $a['le']);
        });
        $html .= '<div class="panneau"><h2>' . h($nom) . '</h2><div>';
        foreach ($liste as $d) {
            $ext = strtolower((string) $d['ext']);
            $html .= '<div class="fichier"><span class="type' . ($ext === 'pdf' ? ' pdf' : '') . '">' . h($ext) . '</span><div><a href="?p=document&amp;id=' . rawurlencode((string) $d['id']) . '" target="_blank" rel="noopener">' . h((string) $d['nom']) . '</a><div class="quand">' . h(date_courte((string) $d['le']) . ' · ' . taille_lisible((int) $d['taille']) . ' · ' . $d['par']) . '</div></div>'
                . '<a class="bouton danger" href="?p=retirer-document&amp;id=' . rawurlencode((string) $d['id']) . '">Supprimer</a></div>';
        }
        $html .= '</div></div>';
    }
    if (!$docs) {
        $html .= '<div class="panneau"><p class="aide">Aucun document pour l’instant.</p></div>';
    }
    $options = '';
    foreach (RUBRIQUES as $k => $nom) {
        $options .= '<option value="' . $k . '">' . h($nom) . '</option>';
    }
    $html .= '<form method="post" action="/espace/?p=documents" enctype="multipart/form-data" class="champs panneau"><h2>Ranger un document</h2>
<input type="hidden" name="action" value="document">' . champ_jeton() . '
<div class="depot"><label for="fichier">Le fichier</label><input type="file" id="fichier" name="fichier" required><p class="note">PDF, image, Word, Excel ou texte. 30 Mo au plus.</p></div>
<div class="ligne"><div><label for="rubrique">Rubrique</label><select id="rubrique" name="rubrique">' . $options . '</select></div>' . f_texte('nom', 'Nom affiché (facultatif)', '', 'text', 'maxlength="120" placeholder="Statuts signés du 9 décembre 2026"') . '</div>
<div class="boutons"><button type="submit" class="bouton plein">Ranger</button></div>
</form>';
    page('Documents', $html, 'documents');
}

function page_retirer_document(array $d): void
{
    page('Supprimer', '<p class="mono"><a href="?p=documents">← Documents</a></p>' . titre_page('Documents', 'Supprimer « ' . $d['nom'] . ' » ?', 'Le fichier est effacé du serveur. Garde-en une copie ailleurs s’il compte.') . '
<form method="post" action="/espace/?p=documents" class="boutons panneau">
<input type="hidden" name="action" value="document-retirer"><input type="hidden" name="id" value="' . h((string) $d['id']) . '">' . champ_jeton() . '
<button type="submit" class="bouton danger">Oui, supprimer</button><a class="bouton" href="?p=documents">Non</a>
</form>', 'documents');
}
