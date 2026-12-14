<?php
// Apé'RAW · le calendrier des publications Instagram, dans l'espace du bureau.
// Les éditions se remplissent toutes seules (la date une semaine avant, les stories la veille et le jour J,
// le récap dans les deux jours, la charte ou les coulisses au milieu du mois), le plan du workshop d'Eliya est posé.
// Tout le bureau le voit. Quentin publie le plus ; Thomas garde ce qui touche au financement et à la décision du workshop.
// Le bureau change qui s'en charge, coche « Prêt » puis « Publié », ajoute ou retire une publication.
// Données : aperaw-donnees/publications.json. Ce fichier n'est jamais servi tel quel (voir .htaccess).
declare(strict_types=1);

const STRATEGIE_INSTA = 'https://claude.ai/artifact/PwH7ieT3ZzmxLUtP4JQP5V';  // le document « Stratégie Instagram, hiver 2027 »
const FORMATS_PUBLI = ['post' => 'Post', 'carrousel' => 'Carrousel', 'reel' => 'Réel', 'story' => 'Story'];
const SUJETS_PUBLI = ['edition' => 'Édition', 'workshop' => 'Workshop', 'asso' => 'L’asso', 'coulisses' => 'Coulisses', 'charte' => 'Charte'];
const STATUTS_PUBLI = ['a-faire' => 'À faire', 'pret' => 'Prêt', 'publie' => 'Publié'];

/*
 * Le plan du workshop d'Eliya (mercredi 10 mars 2027), posé une fois. Le programme :
 * préinscription sans engagement (elle sert à étudier la prise en charge) → réponse début janvier →
 * visio avec Eliya mi-janvier → inscription officielle fin janvier ; il a lieu à partir de 4 inscrits.
 * Les stories du workshop sont dans la direction artistique d'Eliya, pas celle d'Apé'RAW.
 */
const PLAN_WORKSHOP = [
    ['id' => 'ws-annonce', 'date' => '2026-12-16', 'format' => 'carrousel', 'qui' => 'Quentin', 'titre' => 'Le premier workshop Apé’RAW, avec Eliya',
        'idee' => 'En post collaboratif avec Eliya (« Inviter un collaborateur ») : il sort aussi sur son compte. 1. Eliya, des deux côtés de l’objectif. 2. Le 10 mars, la photo de modèle en lumière naturelle. 3. Ce qu’on travaille. 4. 6 places, 749 €, déjeuner inclus. 5. Préinscription sans engagement : elle sert à voir si ta journée peut être prise en charge.'],
    ['id' => 'ws-relais', 'date' => '2026-12-17', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Relayer les stories d’Eliya',
        'idee' => 'Partager ses stories du workshop (dans sa DA à elle), avec un sticker lien vers la préinscription.'],
    ['id' => 'ws-eliya', 'date' => '2026-12-20', 'format' => 'reel', 'qui' => 'Quentin', 'titre' => 'Eliya, des deux côtés de l’objectif',
        'idee' => '20 à 30 secondes : Eliya se présente face caméra (vidéo à lui demander), ou un montage de ses images. Modèle depuis 2014, photographe, DA, deux livres de photos-poésies.'],
    ['id' => 'ws-2027', 'date' => '2026-12-30', 'format' => 'carrousel', 'qui' => 'Quentin', 'sujet' => 'asso', 'titre' => '2027 chez Apé’RAW',
        'idee' => 'Ce qui arrive : l’asso, le premier apéro de l’année le 13 janvier, le workshop d’Eliya le 10 mars, les petits formats. Une slide par rendez-vous, des vraies photos des soirées.'],
    ['id' => 'ws-financement', 'date' => '2027-01-05', 'format' => 'post', 'qui' => 'Thomas', 'titre' => 'Tu vis de l’image ? Ta journée peut être prise en charge',
        'idee' => 'La formation est portée via Staffy (Qualiopi). La préinscription, sans engagement, sert à étudier la prise en charge ; la réponse arrive début janvier. Sans prise en charge : en une ou deux fois, avant le 1er mars.'],
    ['id' => 'ws-sondage', 'date' => '2027-01-08', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Sondage : diriger un modèle, ça te bloque ?',
        'idee' => 'Sondage oui / non, puis une boîte à questions. Les réponses servent à la visio avec Eliya.'],
    ['id' => 'ws-apero', 'date' => '2027-01-13', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Ce soir, deux minutes sur le workshop',
        'idee' => 'Au tour de table du premier apéro de l’année. Si Eliya peut passer, une story avec elle (avec son accord).'],
    ['id' => 'ws-questions', 'date' => '2027-01-15', 'format' => 'story', 'qui' => 'Thomas', 'titre' => 'Pose tes questions à Eliya',
        'idee' => 'Boîte à questions avant la visio de mi-janvier ; les réponses en stories le lendemain.'],
    ['id' => 'ws-programme', 'date' => '2027-01-19', 'format' => 'carrousel', 'qui' => 'Quentin', 'titre' => 'La journée, heure par heure',
        'idee' => '8 h 30 café et tour de table, 9 h notions clés, 10 h shooting intérieur (Eliya pose), 12 h déjeuner et débrief, 14 h démo en extérieur, 14 h 30 et 17 h shootings avec deux modèles.'],
    ['id' => 'ws-travail', 'date' => '2027-01-22', 'format' => 'reel', 'qui' => 'Quentin', 'titre' => 'Ce qu’on va travailler',
        'idee' => 'Direction artistique, direction de modèle, composition, créativité : un mot par plan, sur des images d’Eliya. Débutants et confirmés.'],
    ['id' => 'ws-rebours', 'date' => '2027-01-26', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Inscriptions jusqu’au 31 janvier',
        'idee' => 'Sticker compte à rebours vers le 31 janvier, et le lien d’inscription.'],
    ['id' => 'ws-places', 'date' => '2027-01-29', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Plus que … places',
        'idee' => 'Le vrai nombre de places restantes, sans en rajouter. Il faut 4 inscrits pour que le workshop ait lieu.'],
    ['id' => 'ws-decision', 'date' => '2027-02-02', 'format' => 'post', 'qui' => 'Thomas', 'titre' => 'Le workshop : c’est confirmé (ou reporté)',
        'idee' => 'À 4 inscrits, on confirme et on remercie. Sinon, on annonce le report simplement, avec la nouvelle piste de date.'],
    ['id' => 'ws-coulisses', 'date' => '2027-02-17', 'format' => 'post', 'qui' => 'Quentin', 'sujet' => 'coulisses', 'titre' => 'On prépare le workshop',
        'idee' => 'Le lieu, la lumière, les modèles : une ou deux photos de repérage.'],
    ['id' => 'ws-j7', 'date' => '2027-03-03', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Dans une semaine, le workshop',
        'idee' => 'Compte à rebours ; relayer Eliya.'],
    ['id' => 'ws-jour', 'date' => '2027-03-10', 'format' => 'story', 'qui' => 'Quentin', 'titre' => 'Le workshop, en direct',
        'idee' => 'Dans la DA d’Eliya. Seulement avec l’accord des modèles et des participants. Le soir, c’est aussi l’apéro.'],
    ['id' => 'ws-recap', 'date' => '2027-03-12', 'format' => 'carrousel', 'qui' => 'Quentin', 'titre' => 'Le récap du workshop',
        'idee' => 'Des images des participants (créditées, avec leur accord), et deux ou trois mots de leur journée.'],
];

/** Les publications de chaque édition, comptées depuis la date de l'apéro. */
const RYTHME_EDITION = [
    ['cle' => 'annonce', 'jours' => -7, 'format' => 'post', 'sujet' => 'edition', 'qui' => 'Quentin', 'titre' => 'La date de l’apéro du %s',
        'idee' => 'Le modèle « La date » : le jour, l’heure, le lieu, « gratuit, ouvert à tous ». La légende au ton du WhatsApp.'],
    ['cle' => 'veille', 'jours' => -1, 'format' => 'story', 'sujet' => 'edition', 'qui' => 'Quentin', 'titre' => 'C’est demain',
        'idee' => 'Sticker compte à rebours vers 19 h 30, et le rappel du partage d’images (avant midi le jour même).'],
    ['cle' => 'jour', 'jours' => 0, 'format' => 'story', 'sujet' => 'edition', 'qui' => 'Quentin', 'titre' => 'C’est ce soir',
        'idee' => 'L’après-midi : « c’est ce soir ». Pendant la soirée, l’ambiance, les mains, les tirages, jamais quelqu’un qui n’a pas dit oui. Rien de ce qui est montré au partage d’images.'],
    ['cle' => 'recap', 'jours' => 2, 'format' => 'carrousel', 'sujet' => 'edition', 'qui' => 'Quentin', 'titre' => 'Le récap de l’apéro du %s',
        'idee' => '6 à 10 photos de la soirée (celles du bureau et les photos de soirée envoyées via le site), chacune créditée.'],
    ['cle' => 'milieu', 'jours' => 14, 'format' => 'post', 'sujet' => 'charte', 'qui' => 'Quentin', 'titre' => 'Une phrase de la charte, ou des coulisses',
        'idee' => 'Le modèle « Une phrase de la charte », ou une photo de coulisses : préparatifs, tirages, mains. Jamais d’« image du mois ».'],
];

function publications(): array
{
    return lire_json(fichier('publications.json'));
}

/**
 * Ajoute ce qui manque : le plan du workshop, et le rythme de chaque édition des trois prochains mois.
 * Si la date d'un apéro change, ses publications pas encore commencées suivent. Ce qui a été retiré ne revient pas.
 */
function publications_completer(): void
{
    $auj = agenda_aujourdhui();
    $a_poser = [];
    foreach (PLAN_WORKSHOP as $p) {
        $a_poser[$p['id']] = ['id' => $p['id'], 'date' => $p['date'], 'format' => $p['format'], 'sujet' => $p['sujet'] ?? 'workshop',
            'titre' => $p['titre'], 'idee' => $p['idee'], 'qui' => $p['qui']];
    }
    foreach (agenda_toutes() as $e) {
        $date = (string) ($e['date'] ?? '');
        if (($e['type'] ?? '') !== 'apero' || !date_valide($date) || $date < plus_jours($auj, -2) || $date > plus_jours($auj, 100)) {
            continue;
        }
        foreach (RYTHME_EDITION as $r) {
            $pid = 'ed-' . $e['id'] . '-' . $r['cle'];
            $a_poser[$pid] = ['id' => $pid, 'date' => plus_jours($date, $r['jours']), 'format' => $r['format'], 'sujet' => $r['sujet'],
                'titre' => sprintf($r['titre'], agenda_date_longue($date, false)), 'idee' => $r['idee'], 'qui' => $r['qui'], 'edition' => (string) $e['id']];
        }
    }
    $a_faire = function (array $d) use ($a_poser, $auj): bool {
        $connus = [];
        foreach ($d['liste'] ?? [] as $p) {
            $connus[$p['id']] = $p;
        }
        foreach ($a_poser as $id => $p) {
            if (in_array($id, $d['retires'] ?? [], true)) {
                continue;
            }
            if (!isset($connus[$id]) ? $p['date'] >= plus_jours($auj, -2)
                : (!empty($connus[$id]['edition']) && ($connus[$id]['statut'] ?? '') === 'a-faire' && $connus[$id]['date'] !== $p['date'])) {
                return true;
            }
        }
        return false;
    };
    if (!$a_faire(publications())) {
        return;
    }
    modifier_json('publications.json', function (array &$d) use ($a_poser, $auj) {
        $index = [];
        foreach ($d['liste'] ?? [] as $i => $p) {
            $index[$p['id']] = $i;
        }
        foreach ($a_poser as $id => $p) {
            if (in_array($id, $d['retires'] ?? [], true)) {
                continue;
            }
            if (!isset($index[$id])) {
                if ($p['date'] >= plus_jours($auj, -2)) {
                    $d['liste'][] = $p + ['statut' => 'a-faire', 'auto' => true];
                }
            } else {
                $x = &$d['liste'][$index[$id]];
                if (!empty($x['edition']) && ($x['statut'] ?? '') === 'a-faire' && $x['date'] !== $p['date']) {
                    $x['date'] = $p['date'];
                    $x['titre'] = $p['titre'];
                }
                unset($x);
            }
        }
    });
}

/** Les publications triées par date, entre deux dates. */
function publications_entre(string $de, string $a): array
{
    $l = array_values(array_filter(publications()['liste'] ?? [], function ($p) use ($de, $a) {
        return $p['date'] >= $de && $p['date'] <= $a;
    }));
    usort($l, function ($x, $y) {
        return [$x['date'], $x['id']] <=> [$y['date'], $y['id']];
    });
    return $l;
}

/** Ce qui est passé sans être publié (deux derniers mois). */
function publications_en_retard(): array
{
    $auj = agenda_aujourdhui();
    return array_values(array_filter(publications_entre(plus_jours($auj, -60), plus_jours($auj, -1)), function ($p) {
        return ($p['statut'] ?? '') !== 'publie';
    }));
}

/** Les prénoms du bureau, pour « qui s'en charge ». */
function qui_publications(): array
{
    $noms = array_map(function ($m) {
        return (string) $m['prenom'];
    }, membres_du_bureau());
    foreach (publications()['liste'] ?? [] as $p) {
        if (($p['qui'] ?? '') !== '') {
            $noms[] = (string) $p['qui'];
        }
    }
    $noms = array_values(array_unique($noms));
    sort($noms);
    return $noms;
}

function ligne_publication(array $p, string $retour, bool $detail): string
{
    $auj = agenda_aujourdhui();
    $statut = (string) ($p['statut'] ?? 'a-faire');
    $retard = $statut !== 'publie' && $p['date'] < $auj;
    $quand = date_courte($p['date']) . ($p['date'] === $auj ? ' · aujourd’hui' : '') . ($retard ? ' · en retard' : '');
    $couleur = ['workshop' => ' vert', 'edition' => '', 'asso' => ' gris', 'coulisses' => ' gris', 'charte' => ' rouge'][$p['sujet']] ?? '';
    $choix = '<option value="">À répartir</option>';
    foreach (qui_publications() as $n) {
        $choix .= '<option value="' . h($n) . '"' . (($p['qui'] ?? '') === $n ? ' selected' : '') . '>' . h($n) . '</option>';
    }
    $suivant = ['a-faire' => 'pret', 'pret' => 'publie', 'publie' => 'a-faire'][$statut];
    $libelle = ['a-faire' => 'Prêt', 'pret' => 'Publié', 'publie' => 'Pas publié'][$statut];
    $form = '<form method="post" action="/espace/" class="actions actions-publi"><input type="hidden" name="action" value="publication-maj"><input type="hidden" name="id" value="' . h($p['id']) . '"><input type="hidden" name="retour" value="' . h($retour) . '">' . champ_jeton()
        . '<label class="cache" for="qui-' . h($p['id']) . '">Qui s’en charge</label><select id="qui-' . h($p['id']) . '" name="qui" onchange="this.form.submit()">' . $choix . '</select>'
        . '<button type="submit" name="statut" value="' . $suivant . '" class="bouton' . ($statut === 'a-faire' ? '' : ($statut === 'pret' ? ' vert' : '')) . '">' . $libelle . '</button>'
        . '<a class="bouton" href="?p=publication&amp;id=' . rawurlencode($p['id']) . '">Modifier</a></form>';
    return '<div class="ligne-carte' . ($statut === 'publie' ? ' fait' : '') . '"><div class="quoi"><div><div class="quand' . ($retard ? ' en-retard' : '') . '">' . h($quand) . '</div>'
        . '<div class="nom"><span class="tag' . $couleur . '">' . h(SUJETS_PUBLI[$p['sujet']] ?? '') . '</span><span class="tag gris">' . h(FORMATS_PUBLI[$p['format']] ?? '') . '</span>' . h($p['titre']) . '</div>'
        . '<div class="aide">' . h(STATUTS_PUBLI[$statut] ?? '') . (($p['qui'] ?? '') !== '' ? ' · ' . h($p['qui']) : ' · à répartir') . '</div>'
        . ($detail && ($p['idee'] ?? '') !== '' ? '<p class="aide">' . nl2br(h((string) $p['idee'])) . '</p>' : '')
        . '</div></div>' . $form . '</div>';
}

/** Sur le tableau de bord : ce qui est en retard, puis les sept prochains jours. */
function panneau_publications(): string
{
    publications_completer();
    $auj = agenda_aujourdhui();
    $retard = publications_en_retard();
    $semaine = array_values(array_filter(publications_entre($auj, plus_jours($auj, 7)), function ($p) {
        return ($p['statut'] ?? '') !== 'publie';
    }));
    $l = '';
    foreach (array_merge($retard, $semaine) as $p) {
        $l .= ligne_publication($p, 'bureau', false);
    }
    return '<div class="panneau"><h2>Cette semaine sur Insta' . ($retard ? ' · <span class="en-retard">' . count($retard) . ' en retard</span>' : '') . '</h2>'
        . ($l !== '' ? '<div>' . $l . '</div>' : '<p class="aide">Rien de prévu dans les sept prochains jours.</p>')
        . '<p class="mono"><a href="?p=publications">Tout le calendrier des publications →</a></p></div>';
}

const FORMATS_COURTS = ['post' => 'Post', 'carrousel' => 'Carr.', 'reel' => 'Réel', 'story' => 'Story'];
const JOURS_COURTS = [1 => 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];

function mois_de(string $date): string
{
    return substr($date, 0, 7);
}

function nom_du_mois(string $mois): string
{
    return ucfirst(AGENDA_MOIS[(int) substr($mois, 5, 2)]) . ' ' . substr($mois, 0, 4);
}

/** Une case du calendrier : la couleur du sujet, le format, le titre, qui, où on en est. */
function case_publication(array $p): string
{
    $statut = (string) ($p['statut'] ?? 'a-faire');
    $retard = $statut !== 'publie' && $p['date'] < agenda_aujourdhui();
    return '<a class="cal-publi s-' . h($p['sujet']) . ' st-' . h($statut) . ($retard ? ' retard' : '') . '" href="?p=publication&amp;id=' . rawurlencode($p['id']) . '" data-id="' . h($p['id']) . '">'
        . '<span class="cal-format">' . h(FORMATS_COURTS[$p['format']] ?? '') . '</span>'
        . '<span class="cal-txt"><b>' . h($p['titre']) . '</b><span>' . h(($p['qui'] ?? '') !== '' ? $p['qui'] : 'À répartir') . '</span>'
        . '<small>' . ($retard ? 'En retard' : h(STATUTS_PUBLI[$statut] ?? '')) . '</small></span></a>';
}

function page_publications(): void
{
    publications_completer();
    $auj = agenda_aujourdhui();
    $mois = (string) ($_GET['mois'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois)) {
        $mois = mois_de($auj);
    }
    $sujet = (string) ($_GET['sujet'] ?? '');
    $sujet = isset(SUJETS_PUBLI[$sujet]) ? $sujet : '';
    $qui = mb_substr((string) ($_GET['qui'] ?? ''), 0, 40);
    $premier = $mois . '-01';
    $dernier = date('Y-m-t', (int) strtotime($premier));
    $debut = plus_jours($premier, 1 - (int) date('N', (int) strtotime($premier)));
    $fin = plus_jours($dernier, 7 - (int) date('N', (int) strtotime($dernier)));
    $lien = function (array $changer) use ($mois, $sujet, $qui): string {
        $q = array_merge(['p' => 'publications', 'mois' => $mois, 'sujet' => $sujet, 'qui' => $qui], $changer);
        return '?' . h(http_build_query(array_filter($q, 'strlen')));
    };

    $grille = publications_entre($debut, $fin);
    $du_mois = array_values(array_filter($grille, function ($p) use ($mois) {
        return mois_de($p['date']) === $mois;
    }));
    $visibles = array_filter($grille, function ($p) use ($sujet, $qui) {
        return ($sujet === '' || $p['sujet'] === $sujet) && ($qui === '' || ($qui === '-' ? ($p['qui'] ?? '') === '' : ($p['qui'] ?? '') === $qui));
    });
    $par_jour = [];
    foreach ($visibles as $p) {
        $par_jour[$p['date']][] = $p;
    }
    $notes = [];
    foreach (agenda_toutes() as $e) {
        $d = (string) ($e['date'] ?? '');
        if (date_valide($d) && $d >= $debut && $d <= $fin && isset(AGENDA_TYPES[$e['type'] ?? ''])) {
            $notes[$d][] = $e;
        }
    }

    // L'en-tête : le mois, la navigation, les filtres
    $html = titre_page('Bureau · @aperawangers', 'On publie quoi ?') . messages_ok();
    $html .= '<div class="large mois-tete"><h2>' . h(nom_du_mois($mois)) . '</h2><div class="mois-nav">'
        . '<a class="rond" href="' . $lien(['mois' => date('Y-m', (int) strtotime($premier . ' -1 month'))]) . '" aria-label="Mois précédent">‹</a>'
        . '<a class="rond" href="' . $lien(['mois' => date('Y-m', (int) strtotime($premier . ' +1 month'))]) . '" aria-label="Mois suivant">›</a>'
        . '<a class="pilule" href="' . $lien(['mois' => mois_de($auj)]) . '">Ce mois-ci</a>'
        . '<a class="pilule noire" href="?p=publication&amp;date=' . h($mois === mois_de($auj) ? $auj : $premier) . '">+ Une publication</a></div></div>';
    $compte = function (callable $f) use ($du_mois): int {
        return count(array_filter($du_mois, $f));
    };
    $puce = function (string $libelle, array $changer, bool $actif, int $n, string $classe = '') use ($lien): string {
        return '<a href="' . $lien($changer) . '"' . ($actif ? ' aria-current="true"' : '') . ($classe !== '' ? ' class="' . $classe . '"' : '') . '>'
            . ($classe !== '' ? '<i class="point"></i>' : '') . h($libelle) . ' <span class="n">' . $n . '</span></a>';
    };
    $f = $puce('Toutes', ['sujet' => '', 'qui' => ''], $sujet === '' && $qui === '', count($du_mois));
    foreach (SUJETS_PUBLI as $k => $v) {
        $n = $compte(function ($p) use ($k) {
            return $p['sujet'] === $k;
        });
        if ($n > 0 || $sujet === $k) {
            $f .= $puce($v, ['sujet' => $k, 'qui' => ''], $sujet === $k, $n, 's-' . $k);
        }
    }
    $f .= '<span class="sep" aria-hidden="true"></span>';
    foreach (array_merge(qui_publications(), ['-']) as $nom) {
        $n = $compte(function ($p) use ($nom) {
            return $nom === '-' ? ($p['qui'] ?? '') === '' : ($p['qui'] ?? '') === $nom;
        });
        if ($n > 0 || $qui === $nom) {
            $f .= $puce($nom === '-' ? 'À répartir' : $nom, ['qui' => $nom, 'sujet' => ''], $qui === $nom, $n);
        }
    }
    $html .= '<nav class="large filtres" aria-label="Filtrer les publications">' . $f . '</nav>';

    // Le mois en une ligne : ses rendez-vous, et où on en est
    $rdv = [];
    foreach ($notes as $d => $liste) {
        if (mois_de($d) === $mois) {
            foreach ($liste as $e) {
                $rdv[] = agenda_typo((string) $e['titre']) . ' le ' . (int) substr($d, 8, 2);
            }
        }
    }
    $statuts = [];
    foreach (STATUTS_PUBLI as $k => $v) {
        $n = $compte(function ($p) use ($k) {
            return ($p['statut'] ?? 'a-faire') === $k;
        });
        if ($n > 0) {
            $statuts[] = $n . ' ' . mb_strtolower($k === 'a-faire' ? 'à faire' : ($k === 'pret' ? ($n > 1 ? 'prêtes' : 'prête') : ($n > 1 ? 'publiées' : 'publiée')));
        }
    }
    $html .= '<p class="large aide">' . h(ucfirst(AGENDA_MOIS[(int) substr($mois, 5, 2)])) . ' : '
        . h($rdv ? implode(', ', $rdv) : 'pas de rendez-vous') . ' · ' . count($du_mois) . ' publication' . (count($du_mois) > 1 ? 's' : '')
        . ($statuts ? ' (' . h(implode(', ', $statuts)) . ')' : '') . '</p>';

    $retard = publications_en_retard();
    if ($retard) {
        $l = [];
        foreach (array_slice($retard, 0, 6) as $p) {
            $l[] = '<a href="?p=publication&amp;id=' . rawurlencode($p['id']) . '">' . h($p['titre']) . '</a> (' . h(date_courte($p['date'])) . ')';
        }
        $html .= '<div class="large alerte-publi" role="status"><p><b>' . count($retard) . ' publication' . (count($retard) > 1 ? 's' : '') . ' en retard.</b> '
            . implode(', ', $l) . (count($retard) > 6 ? '…' : '') . '. Publie-la ou décale sa date.</p></div>';
    }
    $html .= '<div class="large panneau astuce"><p><b>Rien à inventer.</b> Chaque apéro ajoute ses cinq publications tout seul, et le plan du workshop d’Eliya est posé. Clique sur une case pour l’idée, le visuel et la légende, puis passe-la en « Prêt » et en « Publié ».</p>'
        . (STRATEGIE_INSTA !== '' ? '<a class="bouton vert" href="' . h(STRATEGIE_INSTA) . '" target="_blank" rel="noopener">La stratégie</a>' : '') . '</div>';

    // La cal-grille, du lundi au dimanche
    $g = '';
    foreach (JOURS_COURTS as $j) {
        $g .= '<div class="cal-sem">' . h($j) . '</div>';
    }
    for ($d = $debut; $d <= $fin; $d = plus_jours($d, 1)) {
        $dedans = '';
        foreach ($notes[$d] ?? [] as $e) {
            $dedans .= '<p class="cal-note">' . h(agenda_typo((string) $e['titre'])) . (($e['heure'] ?? '') !== '' ? ' · ' . h(agenda_heure((string) $e['heure'])) : '') . '</p>';
        }
        foreach ($par_jour[$d] ?? [] as $p) {
            $dedans .= case_publication($p);
        }
        $n = (int) date('N', (int) strtotime($d));
        $classes = 'cal-jour' . (mois_de($d) !== $mois ? ' hors' : '') . ($d === $auj ? ' auj' : '') . ($dedans === '' ? ' vide' : '');
        $g .= '<div class="' . $classes . '" data-date="' . $d . '"><div class="cal-tete"><span class="cal-num"><span class="cal-nom">' . h(JOURS_COURTS[$n]) . ' </span>' . (int) substr($d, 8, 2) . '</span>'
            . '<a class="cal-plus" href="?p=publication&amp;date=' . $d . '" aria-label="Ajouter une publication le ' . h(date_courte($d)) . '">+</a></div>' . $dedans . '</div>';
    }
    $html .= '<div class="large cal-grille">' . $g . '</div>';
    if (!$visibles) {
        $html .= '<p class="large aide">Rien ce mois-ci' . ($sujet !== '' || $qui !== '' ? ' avec ce filtre' : '') . '.</p>';
    }
    page('Publications', $html, 'publications');
}

function page_publication(array $p, array $erreurs = []): void
{
    $nouveau = ($p['id'] ?? '') === '';
    $p += ['date' => agenda_aujourdhui(), 'format' => 'post', 'sujet' => 'edition', 'titre' => '', 'idee' => '', 'qui' => '', 'statut' => 'a-faire'];
    $options = function (array $liste, string $valeur): string {
        $o = '';
        foreach ($liste as $k => $v) {
            $o .= '<option value="' . h((string) $k) . '"' . ((string) $k === $valeur ? ' selected' : '') . '>' . h($v) . '</option>';
        }
        return $o;
    };
    $qui = ['' => 'À répartir'];
    foreach (qui_publications() as $n) {
        $qui[$n] = $n;
    }
    $retour = '?p=publications&amp;mois=' . h(mois_de((string) $p['date']));
    $html = '<p class="mono"><a href="' . $retour . '">← ' . h(nom_du_mois(mois_de((string) $p['date']))) . '</a></p>'
        . titre_page('Publications', $nouveau ? 'Ajouter une publication' : (string) $p['titre']) . erreurs_html($erreurs);
    if (!$nouveau) {
        $statut = (string) $p['statut'];
        $html .= '<form method="post" action="/espace/" class="panneau astuce"><input type="hidden" name="action" value="publication-maj"><input type="hidden" name="id" value="' . h((string) $p['id']) . '"><input type="hidden" name="qui" value="' . h((string) $p['qui']) . '">' . champ_jeton()
            . '<p><b>' . h(ucfirst(agenda_date_longue((string) $p['date'], false))) . '</b> · ' . h(SUJETS_PUBLI[$p['sujet']] ?? '') . ' · ' . h(FORMATS_PUBLI[$p['format']] ?? '') . ' · ' . h($p['qui'] !== '' ? $p['qui'] : 'à répartir') . ' · <span class="mono">' . h(STATUTS_PUBLI[$statut] ?? '') . '</span></p>'
            . '<div class="actions">' . ($statut === 'a-faire' ? '<button type="submit" name="statut" value="pret" class="bouton vert">Passer en prêt</button>' : '')
            . ($statut !== 'publie' ? '<button type="submit" name="statut" value="publie" class="bouton">C’est publié</button>' : '<button type="submit" name="statut" value="a-faire" class="bouton">Pas publié</button>') . '</div></form>';
    }
    $html .= '
<form method="post" action="/espace/" class="champs panneau">
<input type="hidden" name="action" value="publication-enregistrer"><input type="hidden" name="id" value="' . h((string) ($p['id'] ?? '')) . '">' . champ_jeton() . '
<div class="ligne">' . f_texte('date', 'Date', (string) $p['date'], 'date', 'required') . '
<div><label for="format">Format</label><select id="format" name="format">' . $options(FORMATS_PUBLI, (string) $p['format']) . '</select></div>
<div><label for="sujet">Sujet</label><select id="sujet" name="sujet">' . $options(SUJETS_PUBLI, (string) $p['sujet']) . '</select></div></div>
' . f_texte('titre', 'Ce qu’on publie', (string) $p['titre'], 'text', 'required maxlength="140"') . '
<div><label for="idee">L’idée, le visuel, la légende</label><textarea id="idee" name="idee" maxlength="2000" rows="7">' . h((string) $p['idee']) . '</textarea></div>
<div class="ligne"><div><label for="qui">Qui s’en charge</label><select id="qui" name="qui">' . $options($qui, (string) $p['qui']) . '</select></div>
<div><label for="statut">Où on en est</label><select id="statut" name="statut">' . $options(STATUTS_PUBLI, (string) $p['statut']) . '</select></div></div>
<div class="boutons"><button type="submit" class="bouton plein">Enregistrer</button><a class="bouton" href="' . $retour . '">Annuler</a></div>
</form>' . ($nouveau ? '' : '<form method="post" action="/espace/" class="panneau"><input type="hidden" name="action" value="publication-retirer"><input type="hidden" name="id" value="' . h((string) $p['id']) . '">' . champ_jeton() . '<button type="submit" class="bouton danger">Retirer cette publication</button></form>');
    page('Publication', $html, 'publications');
}

/** Les actions du bureau sur le calendrier des publications. */
function actions_publications(string $action): void
{
    $id = champ('id', 80);
    switch ($action) {
        case 'publication-maj':
            $qui = champ('qui', 40);
            $statut = (string) ($_POST['statut'] ?? '');
            $date = '';
            modifier_json('publications.json', function (array &$d) use ($id, $qui, $statut, &$date) {
                foreach ($d['liste'] ?? [] as $i => $p) {
                    if ($p['id'] === $id) {
                        $date = (string) $p['date'];
                        $d['liste'][$i]['qui'] = $qui;
                        if (isset(STATUTS_PUBLI[$statut])) {
                            $d['liste'][$i]['statut'] = $statut;
                        }
                    }
                }
            });
            if ($date === '') {
                aller('/espace/?p=publications&ok=introuvable');
            }
            aller(($_POST['retour'] ?? '') === 'bureau' ? '/espace/?p=bureau&ok=publication' : '/espace/?p=publications&mois=' . mois_de($date) . '&ok=publication');
            break;

        case 'publication-enregistrer':
            $p = ['id' => $id, 'date' => champ('date', 10), 'format' => (string) ($_POST['format'] ?? ''), 'sujet' => (string) ($_POST['sujet'] ?? ''),
                'titre' => champ('titre', 140), 'idee' => texte_long('idee', 2000), 'qui' => champ('qui', 40), 'statut' => (string) ($_POST['statut'] ?? '')];
            $erreurs = [];
            if (!date_valide($p['date'])) {
                $erreurs[] = 'La date n’est pas valide.';
            }
            if ($p['titre'] === '') {
                $erreurs[] = 'Dis en quelques mots ce qu’on publie.';
            }
            $p['format'] = isset(FORMATS_PUBLI[$p['format']]) ? $p['format'] : 'post';
            $p['sujet'] = isset(SUJETS_PUBLI[$p['sujet']]) ? $p['sujet'] : 'edition';
            $p['statut'] = isset(STATUTS_PUBLI[$p['statut']]) ? $p['statut'] : 'a-faire';
            if ($erreurs) {
                page_publication($p, $erreurs);
            }
            modifier_json('publications.json', function (array &$d) use ($p) {
                foreach ($d['liste'] ?? [] as $i => $x) {
                    if ($p['id'] !== '' && $x['id'] === $p['id']) {
                        $d['liste'][$i] = array_merge($x, $p);
                        return;
                    }
                }
                $p['id'] = nouvel_id('p');
                $d['liste'][] = $p;
            });
            aller('/espace/?p=publications&mois=' . mois_de($p['date']) . '&ok=publication');
            break;

        case 'publication-retirer':
            $date = '';
            modifier_json('publications.json', function (array &$d) use ($id, &$date) {
                $d['liste'] = array_values(array_filter($d['liste'] ?? [], function ($p) use ($id, &$date) {
                    if ($p['id'] === $id) {
                        $date = (string) $p['date'];
                        return false;
                    }
                    return true;
                }));
                $d['retires'][] = $id;  // une publication de l'édition ou du plan ne revient pas
            });
            aller('/espace/?p=publications' . ($date !== '' ? '&mois=' . mois_de($date) : '') . '&ok=publication-retiree');
            break;
    }
}
