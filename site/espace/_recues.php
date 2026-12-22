<?php
// Apé'RAW · « Photos reçues » (bureau) : les photos de soirée envoyées par les membres et les participants,
// à voir et à télécharger directement ici, sans passer par le Drive (qui reste l'archive).
// Le serveur garde sa copie des originaux ORIGINAL_GARDE_JOURS après l'envoi, avec une vignette, puis l'efface.
declare(strict_types=1);

const ORIGINAL_GARDE_JOURS = 30;             // après, les photos ne sont plus que dans le Drive
const ZIP_PARTIE_MAX = 800 * 1024 * 1024;    // au-delà, le zip est coupé en plusieurs parties

function chemin_vignette_original(string $id): string
{
    return fichier('originaux-petit/' . $id . '.jpg');
}

/** La vignette de 600 px, faite à l'arrivée. Si elle rate, la photo reste téléchargeable. */
function original_vignette(array $o): void
{
    $ignore = '';
    $c = chemin_original($o);
    $img = ouvrir_image_envoyee(['tmp_name' => $c, 'size' => (int) filesize($c), 'error' => UPLOAD_ERR_OK], $ignore);
    if ($img) {
        creer_dossier(fichier('originaux-petit'));
        enregistrer_jpeg($img, chemin_vignette_original((string) $o['id']), 600, false, 80);
        imagedestroy($img);
    }
}

/** Efface du serveur la copie et la vignette d'un original. Celle du Drive reste. */
function original_effacer_copie(array $o): void
{
    foreach ([chemin_original($o), chemin_vignette_original((string) $o['id'])] as $f) {
        if (is_file($f)) {
            unlink($f);
        }
    }
}

/** Une fois par jour : les copies déjà rangées dans le Drive, et envoyées depuis plus d'un mois, sont effacées. */
function originaux_nettoyer(): void
{
    $limite = strtotime('-' . ORIGINAL_GARDE_JOURS . ' days');
    foreach (originaux() as $o) {
        if ($o['statut'] === 'envoye' && strtotime((string) $o['le']) < $limite) {
            original_effacer_copie($o);
        }
    }
}

/** Les envois, du plus récent au plus ancien : [clé => [credit, date, dossier, le, photos…]]. */
function envois_recus(): array
{
    $envois = [];
    foreach (originaux() as $o) {
        $k = $o['membre'] . '~' . $o['eid'];
        $envois[$k] = $envois[$k] ?? ['credit' => (string) $o['credit'], 'date' => (string) $o['date'], 'dossier' => (string) $o['dossier'], 'eid' => (string) $o['eid'], 'le' => '', 'photos' => []];
        $envois[$k]['le'] = max($envois[$k]['le'], (string) $o['le']);
        $envois[$k]['photos'][] = $o;
    }
    uasort($envois, function ($a, $b) {
        return strcmp($b['le'], $a['le']);
    });
    return $envois;
}

/** Les photos encore sur le serveur, en parties de 800 Mo au plus (une seule, le plus souvent). */
function envoi_parties(array $envoi): array
{
    $parties = [];
    $poids = 0;
    foreach ($envoi['photos'] as $o) {
        if (!is_file(chemin_original($o))) {
            continue;
        }
        if (!$parties || $poids + (int) $o['taille'] > ZIP_PARTIE_MAX) {
            $parties[] = [];
            $poids = 0;
        }
        $parties[count($parties) - 1][] = $o;
        $poids += (int) $o['taille'];
    }
    return $parties;
}

function poids_lisible(int $octets): string
{
    return $octets >= 1024 ** 3 ? str_replace('.', ',', (string) round($octets / 1024 ** 3, 1)) . ' Go' : max(1, (int) round($octets / 1024 ** 2)) . ' Mo';
}

function page_photos_recues(): void
{
    originaux_nettoyer();
    $html = titre_page('Bureau', 'Photos reçues', 'Les photos de soirée envoyées par les membres et les participants, en originaux. Clique sur une photo pour la télécharger, ou prends tout d’un coup. Elles restent ici ' . ORIGINAL_GARDE_JOURS . ' jours, et dans le Drive ensuite.') . messages_ok();
    $envois = envois_recus();
    foreach ($envois as $k => $x) {
        $parties = envoi_parties($x);
        $ici = array_merge([], ...$parties);
        $n = count($x['photos']);
        $e = null;
        foreach (agenda_toutes() as $y) {
            if (($y['id'] ?? '') === $x['eid']) {
                $e = $y;
            }
        }
        $html .= '<div class="panneau"><p class="surtitre">' . h($e ? soiree_libelle($e) : agenda_date_longue($x['date'])) . '</p><h2>' . h($x['credit']) . ' · ' . $n . ' photo' . ($n > 1 ? 's' : '') . '</h2>';
        $manque = $n - count($ici);
        if ($ici) {
            $html .= '<p class="boutons">';
            foreach ($parties as $i => $partie) {
                $html .= '<a class="bouton plein" href="?p=zip-recues&amp;envoi=' . rawurlencode((string) $k) . '&amp;partie=' . ($i + 1) . '">' . (count($parties) > 1 ? 'Partie ' . ($i + 1) . ' sur ' . count($parties) : 'Tout télécharger') . ' (.zip, ' . poids_lisible((int) array_sum(array_column($partie, 'taille'))) . ')</a>';
            }
            $html .= '</p><div class="vignettes">';
            foreach ($ici as $o) {
                $html .= '<a class="vignette" href="?p=photo-recue&amp;id=' . rawurlencode((string) $o['id']) . '" title="Télécharger ' . h((string) $o['nom']) . '"><img src="?p=photo-recue&amp;id=' . rawurlencode((string) $o['id']) . '&amp;petit=1" alt="Télécharger ' . h((string) $o['nom']) . '" loading="lazy"></a>';
            }
            $html .= '</div>';
        }
        if ($manque > 0) {
            $html .= '<p class="aide">' . ($ici ? $manque . ' autre' . ($manque > 1 ? 's sont' : ' est') . ' seulement dans le Drive' : 'Dans le Drive seulement') . ', dossier « ' . h($x['dossier']) . ' ». <a href="' . DRIVE_DOSSIER . '" target="_blank" rel="noopener">Ouvrir le Drive</a></p>';
        }
        $html .= '</div>';
    }
    if (!$envois) {
        $html .= '<div class="panneau"><p class="aide">Aucune photo reçue ces trois derniers mois. Le lien à donner aux membres : <b>' . h(site_url()) . '/photos-soiree</b></p></div>';
    }
    $html .= '<p class="mono"><a href="' . DRIVE_DOSSIER . '" target="_blank" rel="noopener">Toutes les archives, dans le Drive →</a></p>';
    page('Photos reçues', $html, 'photos-recues');
}

/** Une photo reçue : la vignette, ou l'original à télécharger (bureau seulement, vérifié par index.php). */
function servir_photo_recue(string $id, bool $petit): void
{
    foreach (originaux() as $o) {
        if ($o['id'] === $id) {
            if ($petit) {
                if (!is_file(chemin_vignette_original($id)) && is_file(chemin_original($o))) {
                    original_vignette($o);  // envoyée avant cette page, ou vignette ratée à l'arrivée : on la fait maintenant
                }
                servir_fichier(chemin_vignette_original($id), 'image/jpeg');
            }
            if (is_file(chemin_original($o))) {
                servir_fichier(chemin_original($o), TYPES_IMAGES[$o['ext']] ?? 'application/octet-stream', (string) $o['nom'], true);
            }
        }
    }
    aller('/espace/?p=photos-recues&ok=introuvable');
}

function envoyer_zip_recues(string $k, int $partie): void
{
    $x = envois_recus()[$k] ?? null;
    $photos = $x ? (envoi_parties($x)[$partie - 1] ?? []) : [];
    if (!$photos || !class_exists('ZipArchive')) {
        aller('/espace/?p=photos-recues&ok=introuvable');
    }
    @set_time_limit(600);
    ignore_user_abort(true);  // si le téléchargement est coupé, le fichier temporaire est quand même effacé
    creer_dossier(fichier('tmp'));
    $tmp = fichier('tmp/zip-' . bin2hex(random_bytes(6)) . '.zip');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE);
    $pris = [];
    foreach ($photos as $o) {
        $nom = (string) $o['nom'];
        for ($i = 2; isset($pris[mb_strtolower($nom)]); $i++) {  // deux photos du même nom : la deuxième devient « … (2) »
            $nom = pathinfo((string) $o['nom'], PATHINFO_FILENAME) . ' (' . $i . ').' . $o['ext'];
        }
        $pris[mb_strtolower($nom)] = true;
        $zip->addFile(chemin_original($o), $nom);
        $zip->setCompressionName($nom, ZipArchive::CM_STORE);
    }
    if (!$zip->close()) {
        journal_noter_si_possible('Zip des photos reçues : pas fabriqué');
        aller('/espace/?p=photos-recues&ok=introuvable');
    }
    $titre = trim((string) preg_replace('/[^\p{L}\p{N} _-]+/u', ' ', $x['dossier'])) . ($partie > 1 ? ' partie ' . $partie : '') . '.zip';
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($tmp));
    header('Content-Disposition: attachment; filename="aperaw-photos.zip"; filename*=UTF-8\'\'' . rawurlencode($titre));
    readfile($tmp);
    unlink($tmp);
    exit;
}
