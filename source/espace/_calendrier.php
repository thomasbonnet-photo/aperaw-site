<?php
// Apé'RAW · le calendrier de l'asso, dans l'espace du bureau.
// Tout ce qui rythme la vie de l'association : la création (une fois), l'année (assemblée générale,
// comptes, déclarations) et le mois (trésorerie, contrôle du site). Chaque échéance se coche « fait » ;
// la coche est gardée dans aperaw-donnees/calendrier.json. Les mêmes rendez-vous sont dans l'agenda Google de Thomas.
// Ce fichier n'est jamais servi tel quel (voir .htaccess).

/*
 * Chaque échéance : id, titre, qui (président, trésorier, secrétaire, vice-président ou bureau), détail, lien,
 * et quand :
 *   'date'   => '2027-01-18'                                   une seule fois
 *   'an'     => '11-30'                                        chaque année, à date fixe
 *   'an'     => [12, 2, 3]                                     chaque année : mois, rang, jour (1 lundi … 7 dimanche) : le 2e mercredi de décembre
 *   'mois'   => [1, 1]                                         chaque mois : rang, jour : le 1er lundi
 *   'depuis' => '2027-11-01'                                   (facultatif) à partir de cette date
 */
const CALENDRIER_ASSO = [
    // ---------- La création ----------
    ['id' => 'declaration', 'date' => '2026-12-11', 'qui' => 'president', 'titre' => 'Déclarer l’asso en ligne',
        'detail' => 'Sur le compte asso du service public : les statuts et le PV signés le 9 décembre, la liste des dirigeants (nom, profession, adresse et nationalité, aucune date de naissance) et le contrat de domiciliation de WeForge.',
        'lien' => 'https://www.service-public.gouv.fr/associations/vosdroits/F1119'],
    ['id' => 'recepisse', 'date' => '2026-12-17', 'qui' => 'president', 'titre' => 'Le récépissé : numéro RNA et compte bancaire',
        'detail' => 'Le numéro RNA va dans les mentions légales du site. Pour ouvrir le compte de l’asso, la banque demande en général les statuts, le PV, le récépissé et une pièce d’identité. Demander aussi deux ou trois devis d’assurance responsabilité civile (apéros, sorties, workshops).'],
    ['id' => 'helloasso', 'date' => '2027-01-07', 'qui' => 'tresorier', 'titre' => 'HelloAsso et assurance, avant le lancement',
        'detail' => 'Le compte HelloAsso avec le RIB de l’asso, le formulaire d’adhésion à 15 € par an, puis son lien dans Membres › Les cotisations en ligne. L’assurance signée, son attestation rangée dans Documents.'],
    ['id' => 'lancement', 'date' => '2027-01-13', 'qui' => 'bureau', 'titre' => 'Lancement : premier apéro de l’année, adhésions ouvertes',
        'detail' => 'La nouvelle formule : l’asso, la charte, le guide d’accueil, l’écran des soirées.'],
    ['id' => 'joafe', 'date' => '2027-01-18', 'qui' => 'secretaire', 'titre' => 'Vérifier la publication au Journal officiel',
        'detail' => 'La création de l’asso paraît au Journal officiel des associations (gratuit). Télécharger l’extrait et le ranger dans Documents : la banque, les partenaires et les subventions le demandent.',
        'lien' => 'https://www.service-public.gouv.fr/associations/vosdroits/F34722'],
    ['id' => 'decisions', 'date' => '2027-02-09', 'qui' => 'bureau', 'titre' => 'Quatre décisions : exercice comptable, règlement intérieur, marque, données',
        'detail' => '1. L’exercice comptable : proposé du 1er décembre au 30 novembre, pour présenter à l’AG de décembre des comptes bouclés. 2. Le règlement intérieur (article 16) : le bureau l’écrit, l’AG l’approuve ; il reprend le déroulé des apéros, le partage d’images, les avantages des membres, les règles des espaces en ligne. 3. La marque : les classes à protéger à l’INPI (au moins la 41 : événements, ateliers, formation). 4. Les données des membres : une page qui dit ce que l’asso garde, pourquoi, combien de temps et qui y a accès (le registre du RGPD).'],
    ['id' => 'inpi', 'date' => '2027-02-23', 'qui' => 'president', 'titre' => 'Déposer la marque Apé’RAW à l’INPI',
        'detail' => 'Article 15 des statuts : le nom et la marque appartiennent à l’asso, qui les dépose. Dépôt en ligne au nom de l’association, avec son numéro RNA, payé par l’asso. Vérifier le tarif du moment sur le site de l’INPI.',
        'lien' => 'https://www.inpi.fr/tarifs'],

    // ---------- Chaque mois ----------
    ['id' => 'tresorerie', 'mois' => [1, 1], 'depuis' => '2027-02-01', 'qui' => 'tresorier', 'titre' => 'Le point trésorerie du mois',
        'detail' => 'Cinq minutes : le relevé de banque, les versements HelloAsso, la facture de domiciliation de WeForge, les frais à rembourser sur justificatif (article 14).'],
    ['id' => 'site', 'mois' => [1, 1], 'depuis' => '2027-01-01', 'qui' => 'president', 'titre' => 'Le contrôle du site',
        'detail' => 'La surveillance est verte sur GitHub (onglet Actions), le journal n’a pas d’erreur inexpliquée, JetBackup a une sauvegarde récente, une connexion à l’espace membre depuis un téléphone marche.'],

    // ---------- Chaque année ----------
    ['id' => 'debut-annee', 'an' => [1, 2, 1], 'depuis' => '2028-01-01', 'qui' => 'tresorier', 'titre' => 'Début d’année : assurance et documents',
        'detail' => 'L’attestation d’assurance de l’année, le PV de l’AG et les comptes approuvés rangés dans Documents. Le formulaire HelloAsso affiche la cotisation votée.'],
    ['id' => 'declarer-bureau', 'an' => [1, 2, 1], 'depuis' => '2028-01-01', 'qui' => 'president', 'titre' => 'Si le bureau a changé : le déclarer',
        'detail' => 'Dans les trois mois après l’AG, en ligne (e-modification), avec le PV. Pareil si les statuts ou le siège changent. Sans déclaration, l’amende peut aller jusqu’à 1 500 €.',
        'lien' => 'https://www.service-public.gouv.fr/associations/vosdroits/F34797'],
    ['id' => 'ag-preparer', 'an' => [11, 3, 1], 'depuis' => '2027-11-01', 'qui' => 'president', 'titre' => 'Préparer l’assemblée générale',
        'detail' => 'La date (proposé : l’apéro de décembre) et l’ordre du jour : le rapport moral, les comptes, la cotisation de l’année suivante, le bureau de l’année suivante, les conventions avec un membre du bureau (article 19), la liste des antennes (article 20), le règlement intérieur s’il change.'],
    ['id' => 'ag-convocation', 'an' => [11, 3, 5], 'depuis' => '2027-11-01', 'qui' => 'secretaire', 'titre' => 'Envoyer la convocation à l’AG',
        'detail' => 'Au moins quinze jours avant (article 10), par mail ou sur le groupe, avec l’ordre du jour. Chaque membre peut porter un pouvoir.'],
    ['id' => 'comptes', 'an' => '11-30', 'depuis' => '2027-11-01', 'qui' => 'tresorier', 'titre' => 'Boucler les comptes de l’année',
        'detail' => 'Si l’exercice va du 1er décembre au 30 novembre : les recettes et les dépenses, les justificatifs rangés, le solde en banque et sur HelloAsso. Un tableau simple suffit ; il est présenté et voté à l’AG.'],
    ['id' => 'rapport', 'an' => [12, 1, 1], 'depuis' => '2027-11-01', 'qui' => 'president', 'titre' => 'Écrire le rapport moral et d’activité',
        'detail' => 'Une page : les apéros (éditions, présents, premières fois, déjà comptés dans Les éditions), les petits formats et workshops, les partenaires, les projets de l’année suivante.'],
    ['id' => 'ag', 'an' => [12, 2, 3], 'depuis' => '2027-11-01', 'qui' => 'bureau', 'titre' => 'Assemblée générale ordinaire, à l’apéro',
        'detail' => 'Quorum : un quart des membres présents ou représentés (article 21). On vote les comptes et la cotisation ; le bureau dit qui le compose l’année suivante (article 12). Le ou la secrétaire rédige le PV.'],
];

/** Ce qui n'a pas de date : à faire seulement si le cas se présente. */
const CALENDRIER_SI_BESOIN = [
    ['titre' => 'Demander une subvention', 'detail' => 'Il faut un numéro SIREN (demande gratuite à l’Insee, avec les statuts et l’extrait du Journal officiel) et signer le contrat d’engagement républicain.', 'lien' => 'https://www.insee.fr/fr/information/1948450'],
    ['titre' => 'Vendre à boire pendant un événement', 'detail' => 'Une buvette temporaire demande l’autorisation du maire : cinq par an au plus, boissons sans alcool et de moins de 18°.', 'lien' => 'https://www.justice.fr/fiche/buvette-bar-tenu-association'],
    ['titre' => 'Vendre des goodies, faire payer un atelier', 'detail' => 'Tant que ces recettes restent accessoires et sous la franchise des impôts commerciaux (environ 81 000 € par an), l’asso ne paie ni TVA ni impôt sur les sociétés.', 'lien' => 'https://www.associatheque.fr/fr/fiscalite-des-associations/franchise-d-imposition.html'],
    ['titre' => 'Changer les statuts, le nom ou le siège', 'detail' => 'Les statuts : en assemblée extraordinaire (article 11). Le siège : décision du bureau, ratifiée à l’AG (article 3). Puis déclaration en ligne dans les trois mois.', 'lien' => 'https://www.service-public.gouv.fr/associations/vosdroits/F34797'],
    ['titre' => 'Ouvrir une antenne dans une autre ville', 'detail' => 'Une convention avec l’asso, la charte signée, des référents locaux (article 20). Le bureau tient la liste et la présente à l’AG.'],
    ['titre' => 'Embaucher', 'detail' => 'Il faut un numéro SIREN, demandé par l’Urssaf à l’embauche.'],
];

const QUI_CALENDRIER = [
    'president' => ['president', 'presidente'],
    'vice-president' => ['vice-president', 'vice-presidente'],
    'tresorier' => ['tresorier', 'tresoriere'],
    'secretaire' => ['secretaire'],
];

/** La date du $rang-ième $jour (1 lundi … 7 dimanche) d'un mois. */
function cal_nieme(int $an, int $mois, int $rang, int $jour): string
{
    $d = new DateTime(sprintf('%04d-%02d-01', $an, $mois));
    $d->modify('+' . ((($jour - (int) $d->format('N')) + 7) % 7) . ' days');
    $d->modify('+' . (7 * ($rang - 1)) . ' days');
    return $d->format('Y-m-d');
}

/** Les dates d'une échéance entre $de et $a (comprises). */
function cal_dates(array $e, string $de, string $a): array
{
    $dates = [];
    if (isset($e['date'])) {
        $dates[] = (string) $e['date'];
    } else {
        for ($an = (int) substr($de, 0, 4); $an <= (int) substr($a, 0, 4); $an++) {
            if (isset($e['an'])) {
                $dates[] = is_array($e['an']) ? cal_nieme($an, $e['an'][0], $e['an'][1], $e['an'][2]) : $an . '-' . $e['an'];
            } elseif (isset($e['mois'])) {
                for ($m = 1; $m <= 12; $m++) {
                    $dates[] = cal_nieme($an, $m, $e['mois'][0], $e['mois'][1]);
                }
            }
        }
    }
    $depuis = (string) ($e['depuis'] ?? '');
    return array_values(array_filter($dates, function ($d) use ($de, $a, $depuis) {
        return $d >= $de && $d <= $a && $d >= $depuis;
    }));
}

/** Les échéances entre deux dates, dans l'ordre : [cle, date, e]. */
function calendrier_occurrences(string $de, string $a): array
{
    $liste = [];
    foreach (CALENDRIER_ASSO as $e) {
        foreach (cal_dates($e, $de, $a) as $d) {
            $liste[] = ['cle' => $e['id'] . '@' . $d, 'date' => $d, 'e' => $e];
        }
    }
    usort($liste, function ($x, $y) {
        return strcmp($x['date'], $y['date']);
    });
    return $liste;
}

function calendrier_faits(): array
{
    return lire_json(fichier('calendrier.json'));
}

/** « Thomas · Président », ou la fonction seule si personne ne l'a au bureau. */
function qui_calendrier(string $role): string
{
    if ($role === 'bureau') {
        return 'Le bureau';
    }
    $noms = [];
    foreach (membres_du_bureau() as $m) {
        if (in_array((string) ($m['fonction'] ?? ''), QUI_CALENDRIER[$role] ?? [], true)) {
            $noms[] = (string) $m['prenom'];
        }
    }
    $fonction = FONCTIONS[$role] ?? 'Bureau';
    return $noms ? implode(', ', $noms) . ' · ' . $fonction : $fonction;
}

function ligne_calendrier(array $o, array $faits, string $retour, bool $detail): string
{
    $e = $o['e'];
    $fait = $faits[$o['cle']] ?? null;
    $retard = !$fait && $o['date'] < agenda_aujourdhui();
    $quand = date_courte($o['date']) . ($retard ? ' · en retard' : '') . ($fait ? ' · fait' : '');
    $bouton = '<form method="post" action="/espace/"><input type="hidden" name="action" value="calendrier-fait"><input type="hidden" name="cle" value="' . h($o['cle']) . '"><input type="hidden" name="retour" value="' . h($retour) . '">' . champ_jeton()
        . '<button type="submit" class="bouton' . ($fait ? '' : ' vert') . '">' . ($fait ? 'Pas fait' : 'Fait') . '</button></form>';
    return '<div class="ligne-carte' . ($fait ? ' fait' : '') . '"><div class="quoi"><div><div class="quand' . ($retard ? ' en-retard' : '') . '">' . h($quand) . '</div>'
        . '<div class="nom">' . h($e['titre']) . '</div><div class="aide">' . h(qui_calendrier((string) $e['qui'])) . '</div>'
        . ($detail ? '<p class="aide">' . h($e['detail']) . (!empty($e['lien']) ? ' <a href="' . h($e['lien']) . '" target="_blank" rel="noopener">En savoir plus</a>' : '') . '</p>' : '')
        . '</div></div><div class="actions">' . $bouton . '</div></div>';
}

/** Sur le tableau de bord : ce qui est en retard, puis les prochaines échéances (six semaines). */
function panneau_calendrier(): string
{
    $auj = agenda_aujourdhui();
    $faits = calendrier_faits();
    $retard = array_filter(calendrier_occurrences(plus_jours($auj, -120), plus_jours($auj, -1)), function ($o) use ($faits) {
        return !isset($faits[$o['cle']]);
    });
    $prochains = array_slice(calendrier_occurrences($auj, plus_jours($auj, 42)), 0, 5);
    $l = '';
    foreach (array_merge(array_values($retard), $prochains) as $o) {
        $l .= ligne_calendrier($o, $faits, 'bureau', false);
    }
    return '<div class="panneau"><h2>Calendrier de l’asso' . ($retard ? ' · <span class="en-retard">' . count($retard) . ' en retard</span>' : '') . '</h2>'
        . ($l !== '' ? '<div>' . $l . '</div>' : '<p class="aide">Rien dans les six prochaines semaines.</p>')
        . '<p class="mono"><a href="?p=calendrier">Tout le calendrier →</a></p></div>';
}

function page_calendrier(): void
{
    $auj = agenda_aujourdhui();
    $faits = calendrier_faits();
    $html = titre_page('Bureau', 'Calendrier de l’asso', 'Tout ce qui rythme la vie d’Apé’RAW : la création, chaque mois, chaque année. Coche « Fait » quand c’est fait ; les mêmes rendez-vous sont dans l’agenda Google de Thomas.') . messages_ok();
    $retard = array_values(array_filter(calendrier_occurrences(plus_jours($auj, -365), plus_jours($auj, -1)), function ($o) use ($faits) {
        return !isset($faits[$o['cle']]);
    }));
    if ($retard) {
        $l = '';
        foreach ($retard as $o) {
            $l .= ligne_calendrier($o, $faits, 'calendrier', true);
        }
        $html .= '<div class="panneau"><h2 class="en-retard">En retard · ' . count($retard) . '</h2><div>' . $l . '</div></div>';
    }
    $par_mois = [];
    foreach (calendrier_occurrences($auj, plus_jours($auj, 400)) as $o) {
        $par_mois[substr($o['date'], 0, 7)][] = $o;
    }
    foreach ($par_mois as $mois => $liste) {
        $l = '';
        foreach ($liste as $o) {
            $l .= ligne_calendrier($o, $faits, 'calendrier', true);
        }
        $html .= '<div class="panneau"><h2>' . h(ucfirst(AGENDA_MOIS[(int) substr($mois, 5, 2)]) . ' ' . substr($mois, 0, 4)) . '</h2><div>' . $l . '</div></div>';
    }
    $l = '';
    foreach (CALENDRIER_SI_BESOIN as $s) {
        $l .= '<div class="ligne-carte"><div class="quoi"><div><div class="nom">' . h($s['titre']) . '</div><p class="aide">' . h($s['detail'])
            . (!empty($s['lien']) ? ' <a href="' . h($s['lien']) . '" target="_blank" rel="noopener">En savoir plus</a>' : '') . '</p></div></div></div>';
    }
    $html .= '<div class="panneau sombre"><h2>Seulement si besoin</h2><div>' . $l . '</div></div>';
    $recents = array_filter(calendrier_occurrences(plus_jours($auj, -365), plus_jours($auj, -1)), function ($o) use ($faits) {
        return isset($faits[$o['cle']]);
    });
    if ($recents) {
        $l = '';
        foreach (array_reverse($recents) as $o) {
            $l .= ligne_calendrier($o, $faits, 'calendrier', false);
        }
        $html .= '<details class="panneau"><summary><h2 style="display: inline">Déjà fait · ' . count($recents) . '</h2></summary><div>' . $l . '</div></details>';
    }
    page('Calendrier de l’asso', $html, 'calendrier');
}

/** Le nombre d'échéances passées et pas cochées (quatre derniers mois), pour le menu. */
function calendrier_en_retard(): int
{
    $auj = agenda_aujourdhui();
    $faits = calendrier_faits();
    return count(array_filter(calendrier_occurrences(plus_jours($auj, -120), plus_jours($auj, -1)), function ($o) use ($faits) {
        return !isset($faits[$o['cle']]);
    }));
}
