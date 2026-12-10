<?php
// Apé'RAW · l'agenda du site.
// Lit les dates saisies par le bureau dans l'espace privé (/espace) et fabrique :
// les rendez-vous de la page Agenda, le haut de l'accueil (le prochain apéro)
// et la fiche de l'événement pour Google. Les dates passées disparaissent toutes seules.
// Ce fichier n'est jamais servi tel quel (voir .htaccess).

if (!defined('AGENDA_APERCU')) {
    define('AGENDA_APERCU', false);
}
date_default_timezone_set('Europe/Paris');
if (!AGENDA_APERCU && is_file(__DIR__ . '/_journal.php')) {
    require_once __DIR__ . '/_journal.php';
}

const AGENDA_TYPES = ['apero' => 'Apéro', 'petit' => 'Petit format', 'workshop' => 'Workshop'];
const AGENDA_COULEURS = ['apero' => '#EFECE6', 'petit' => '#E5484D', 'workshop' => '#C6E03A'];
const AGENDA_BOUTONS = [
    'premiere' => ['Ta première fois ?', 'premiere-fois'],
    'reserver' => ['Réserver', 'contact'],
    'partant'  => ['Je suis partant', 'contact'],
    'savoir'   => ['En savoir plus', 'contact'],
    'aucun'    => ['', ''],
];
const AGENDA_MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const AGENDA_MOIS_COURT = [1 => 'Janv.', 'Fév.', 'Mars', 'Avril', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
const AGENDA_JOURS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
const AGENDA_JOURS_COURT = [1 => 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
const AGENDA_WEFORGE = 'WeForge · 25 rue Lenepveu, Angers';

// ---------- Les données ----------

function agenda_dossier_donnees(): string
{
    $env = getenv('APERAW_DONNEES');
    return $env ? $env : dirname(__DIR__) . '/aperaw-donnees';
}

function agenda_fichier(): string
{
    return agenda_dossier_donnees() . '/dates.json';
}

function agenda_toutes(): array
{
    foreach ([agenda_fichier(), __DIR__ . '/dates-depart.json'] as $f) {
        if (is_file($f)) {
            $d = json_decode((string) file_get_contents($f), true);
            if (is_array($d) && isset($d['dates']) && is_array($d['dates'])) {
                return $d['dates'];
            }
        }
    }
    return [];
}

function agenda_aujourdhui(): string
{
    $env = getenv('APERAW_AUJOURDHUI');
    return $env ? $env : date('Y-m-d');
}

/** Les rendez-vous à venir : d'abord ceux qui ont une date (dans l'ordre), puis ceux sans date. */
function agenda_a_venir(?array $dates = null): array
{
    $dates = $dates ?? agenda_toutes();
    $auj = agenda_aujourdhui();
    $dates_ok = [];
    $sans_date = [];
    foreach ($dates as $e) {
        if (!is_array($e) || !isset(AGENDA_TYPES[$e['type'] ?? ''])) {
            continue;
        }
        if (($e['date'] ?? '') === '') {
            $sans_date[] = $e;
        } elseif ($e['date'] >= $auj) {
            $dates_ok[] = $e;
        }
    }
    usort($dates_ok, function ($a, $b) {
        return [$a['date'], $a['heure'] ?? ''] <=> [$b['date'], $b['heure'] ?? ''];
    });
    return [$dates_ok, $sans_date];
}

/** Le 2e mercredi du mois à venir (aujourd'hui compris), quand le bureau n'a encore rien saisi. */
function agenda_deuxieme_mercredi(string $depuis): string
{
    $d = new DateTime(substr($depuis, 0, 7) . '-01');
    for ($i = 0; $i < 3; $i++) {
        $m = clone $d;
        while ((int) $m->format('N') !== 3) {
            $m->modify('+1 day');
        }
        $m->modify('+7 days');
        if ($m->format('Y-m-d') >= $depuis) {
            return $m->format('Y-m-d');
        }
        $d->modify('first day of next month');
    }
    return $depuis;
}

function agenda_apero_par_defaut(string $date): array
{
    return [
        'id' => 'auto-' . $date, 'type' => 'apero', 'date' => $date, 'quand' => '',
        'heure' => '19:30', 'heure_fin' => '', 'lieu' => 'WeForge', 'precision' => '',
        'titre' => 'Apé’RAW', 'texte' => 'Gratuit, ouvert à tous.', 'bouton' => 'premiere',
    ];
}

/** Le prochain apéro saisi ; à défaut, le prochain 2e mercredi du mois. */
function agenda_prochain_apero(?array $dates = null): array
{
    [$avec_date] = agenda_a_venir($dates);
    foreach ($avec_date as $e) {
        if ($e['type'] === 'apero') {
            return $e;
        }
    }
    return agenda_apero_par_defaut(agenda_deuxieme_mercredi(agenda_aujourdhui()));
}

// ---------- La mise en forme ----------

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Les apostrophes droites deviennent typographiques, comme sur le reste du site. */
function agenda_typo(string $s): string
{
    return str_replace("'", '’', $s);
}

function agenda_lien(string $page): string
{
    if (AGENDA_APERCU) {
        return $page === 'accueil' ? 'index.html' : $page . '.html';
    }
    return $page === 'accueil' ? '/' : '/' . $page;
}

function agenda_heure(string $hm): string
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $hm, $m)) {
        return '';
    }
    $hh = (int) $m[1];
    return $m[2] === '00' ? $hh . ' h' : $hh . ' h ' . $m[2];
}

function agenda_horaire(array $e): string
{
    $debut = agenda_heure($e['heure'] ?? '');
    $fin = agenda_heure($e['heure_fin'] ?? '');
    if ($debut && $fin) {
        return $debut . ' à ' . $fin;
    }
    return $debut;
}

function agenda_etiquette(array $e): string
{
    $parts = [AGENDA_TYPES[$e['type']]];
    foreach ([agenda_horaire($e), $e['lieu'] ?? '', $e['precision'] ?? ''] as $p) {
        if (trim($p) !== '') {
            $parts[] = agenda_typo(trim($p));
        }
    }
    return implode(' · ', $parts);
}

/** « Mercredi 13 janvier ». */
function agenda_date_longue(string $date, bool $majuscule = true): string
{
    $d = new DateTime($date);
    $jour = AGENDA_JOURS[(int) $d->format('N')];
    $texte = ($majuscule ? mb_strtoupper(mb_substr($jour, 0, 1)) . mb_substr($jour, 1) : $jour)
        . ' ' . ((int) $d->format('j') === 1 ? '1er' : $d->format('j')) . ' ' . AGENDA_MOIS[(int) $d->format('n')];
    return $texte;
}

/** Un rendez-vous de la page Agenda (même dessin que la maquette). */
function agenda_article_html(array $e): string
{
    $couleur = AGENDA_COULEURS[$e['type']];
    if (($e['date'] ?? '') !== '') {
        $d = new DateTime($e['date']);
        $grand = $d->format('j');
        $petit = AGENDA_MOIS_COURT[(int) $d->format('n')] . ' · ' . AGENDA_JOURS_COURT[(int) $d->format('N')];
        $grand_couleur = $couleur;
    } else {
        $grand = '—';
        $petit = agenda_typo(trim($e['quand'] ?? '') !== '' ? $e['quand'] : 'Date à venir');
        $grand_couleur = '#E5484D';
    }
    $bouton = '';
    [$libelle, $page] = AGENDA_BOUTONS[$e['bouton'] ?? 'aucun'] ?? AGENDA_BOUTONS['aucun'];
    if ($libelle !== '') {
        $bouton = '<a href="' . h(agenda_lien($page)) . '" style="flex: 0 0 auto; display: inline-flex; align-items: center; min-height: 48px; box-sizing: border-box; padding: 10px 20px; border: 2px solid #EFECE6; color: #EFECE6; font-family: \'IBM Plex Mono\', monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; text-decoration: none">' . h($libelle) . '</a>' . "\n";
    }
    $texte = trim($e['texte'] ?? '') !== ''
        ? '<p style="margin: 0; color: #C9C4BB">' . h(agenda_typo($e['texte'])) . '</p>' . "\n"
        : '';
    return '<article data-cat="' . h($e['type']) . '" style="display: flex; flex-wrap: wrap; align-items: center; gap: 16px 40px; padding: 28px 0; border-bottom: 2px solid #4A4642">' . "\n"
        . '<div style="width: 140px; flex: none; display: flex; flex-direction: column">' . "\n"
        . '<p style="margin: 0; font-family: \'Anton\', Impact, sans-serif; font-size: 56px; line-height: 1; color: ' . $grand_couleur . '">' . h($grand) . '</p>' . "\n"
        . '<p style="margin: 4px 0 0; font-family: \'IBM Plex Mono\', monospace; font-size: 13px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: #A39E96">' . h($petit) . '</p>' . "\n"
        . '</div>' . "\n"
        . '<div style="flex: 999 1 420px; min-width: 0; display: flex; flex-direction: column; gap: 6px">' . "\n"
        . '<p style="margin: 0; font-family: \'IBM Plex Mono\', monospace; font-size: 13px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: #E5484D">' . h(agenda_etiquette($e)) . '</p>' . "\n"
        . '<h2 style="margin: 0; font-family: \'Anton\', Impact, sans-serif; font-weight: 400; font-size: 34px; line-height: 1.05; text-transform: uppercase">' . h(agenda_typo($e['titre'] ?? '')) . '</h2>' . "\n"
        . $texte
        . '</div>' . "\n"
        . $bouton
        . '</article>' . "\n";
}

/** Tous les rendez-vous à venir de la page Agenda. Le prochain apéro y figure toujours. */
function agenda_articles_html(): string
{
    [$avec_date, $sans_date] = agenda_a_venir();
    $a_un_apero = false;
    foreach ($avec_date as $e) {
        if ($e['type'] === 'apero') {
            $a_un_apero = true;
            break;
        }
    }
    if (!$a_un_apero) {
        $avec_date = array_merge([agenda_prochain_apero([])], $avec_date);
        usort($avec_date, function ($a, $b) {
            return [$a['date'], $a['heure'] ?? ''] <=> [$b['date'], $b['heure'] ?? ''];
        });
    }
    $html = '';
    foreach (array_merge($avec_date, $sans_date) as $e) {
        $html .= "\n" . agenda_article_html($e);
    }
    return $html;
}

/** « Agenda · 2027 » : l'année du prochain rendez-vous. */
function agenda_annee(): string
{
    return substr(agenda_prochain_apero()['date'], 0, 4);
}

/** Le haut de l'accueil : le prochain apéro, en grand. */
function agenda_hero_html(): string
{
    $e = agenda_prochain_apero();
    $ce_soir = $e['date'] === agenda_aujourdhui();
    $lieu = trim($e['lieu'] ?? '');
    if ($lieu === '' || (stripos($lieu, 'weforge') !== false && stripos($lieu, 'lenepveu') === false)) {
        $lieu = AGENDA_WEFORGE;
    }
    $infos = array_filter([agenda_horaire($e), agenda_typo($lieu), 'Gratuit']);
    $date = agenda_date_longue($e['date']);
    $date = preg_replace('/ /', '<br>', h($date), 1);
    return '<p style="margin: 0; font-family: \'IBM Plex Mono\', monospace; font-size: 16px; font-weight: 500; letter-spacing: 4px; text-transform: uppercase; color: #E5484D">'
        . ($ce_soir ? 'Apé’RAW · c’est ce soir' : 'Prochain Apé’RAW') . '</p>' . "\n"
        . '<h1 style="margin: 0; font-family: \'Anton\', Impact, sans-serif; font-weight: 400; font-size: clamp(64px, 10vw, 150px); line-height: 0.95; text-transform: uppercase">' . $date . '</h1>' . "\n"
        . '<p style="margin: 0; font-family: \'IBM Plex Mono\', monospace; font-size: 18px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase">' . h(implode(' · ', $infos)) . '</p>';
}

/** La fiche de l'événement pour Google (le prochain apéro). */
function agenda_jsonld(string $site): string
{
    $e = agenda_prochain_apero();
    $debut = new DateTime($e['date'] . ' ' . (($e['heure'] ?? '') !== '' ? $e['heure'] : '19:30'));
    $titre = agenda_typo($e['titre'] ?? 'Apé’RAW');
    if ($titre === 'Apé’RAW') {
        $titre = 'Apé’RAW, l’apéro des passionnés d’image';
    }
    $lieu = trim($e['lieu'] ?? '');
    if ($lieu === '' || stripos($lieu, 'weforge') !== false) {
        $place = ['@type' => 'Place', 'name' => 'WeForge', 'address' => [
            '@type' => 'PostalAddress', 'streetAddress' => '25 rue Lenepveu', 'postalCode' => '49100',
            'addressLocality' => 'Angers', 'addressCountry' => 'FR']];
    } else {
        $place = ['@type' => 'Place', 'name' => agenda_typo($lieu), 'address' => [
            '@type' => 'PostalAddress', 'addressLocality' => 'Angers', 'addressCountry' => 'FR']];
    }
    $ld = [
        '@context' => 'https://schema.org', '@type' => 'Event',
        'name' => $titre,
        'startDate' => $debut->format('c'),
        'eventStatus' => 'https://schema.org/EventScheduled',
        'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        'isAccessibleForFree' => true,
        'description' => 'L’apéro des passionnés d’image, amateurs comme pros, photo et vidéo. Gratuit, ouvert à tous.',
        'image' => [$site . '/photos/partage.jpg'],
        'location' => $place,
        'organizer' => ['@type' => 'Organization', 'name' => 'Apé’RAW', 'url' => $site],
    ];
    return '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
}
