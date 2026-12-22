<?php
// Apé'RAW · les photos de soirée des membres (https://aperawangers.fr/photos-soiree).
// Un membre a fait des photos pendant une soirée, pour la com' de l'asso : il les envoie ici, au lieu de WhatsApp.
// Il choisit la soirée (la dernière d'abord), coche l'accord, et dépose ses originaux, tels quels.
// Ils partent dans le Drive de l'asso par le même pont que ceux des participants (_participant.php) :
// « Originaux envoyés via le site › Prénom Nom · Apé’RAW du 9 décembre 2026 ». Le bureau est prévenu par mail.
// Rien ne passe à l'écran de l'apéro, rien ne compte pour le tour de table.
declare(strict_types=1);

const SOIREE_MAX = 300;            // photos par membre et par soirée : de quoi tout envoyer, sans remplir le serveur
const SOIREE_CHOIX = 8;            // les soirées proposées : les dernières passées

/** Le texte de l'accord, coché à chaque envoi. */
function soiree_accord_texte(): string
{
    return 'J’accepte que ces photos servent à l’association Apé’RAW, à sa communication notamment, toujours créditées à mon nom. Les personnes reconnaissables sur mes photos sont d’accord.';
}

/** Les dernières soirées passées (le jour même compris), de la plus récente à la plus ancienne. */
function soirees_passees(): array
{
    $auj = agenda_aujourdhui();
    $liste = array_values(array_filter(agenda_toutes(), function ($e) use ($auj) {
        return is_array($e) && isset(AGENDA_TYPES[$e['type'] ?? '']) && ($e['date'] ?? '') !== '' && $e['date'] <= $auj && id_sur((string) ($e['id'] ?? ''));
    }));
    usort($liste, function ($a, $b) {
        return strcmp((string) $b['date'], (string) $a['date']);
    });
    if (!$liste) {  // rien de saisi : le dernier 2e mercredi du mois
        $d = agenda_deuxieme_mercredi(substr($auj, 0, 7) . '-01');
        if ($d > $auj) {
            $d = agenda_deuxieme_mercredi((new DateTime(substr($auj, 0, 7) . '-01'))->modify('-1 month')->format('Y-m-d'));
        }
        $liste[] = agenda_apero_par_defaut($d);
    }
    return array_slice($liste, 0, SOIREE_CHOIX);
}

/** La soirée choisie, si elle fait bien partie de celles qu'on propose. */
function soiree_par_id(string $id): ?array
{
    foreach (soirees_passees() as $e) {
        if ((string) $e['id'] === $id) {
            return $e;
        }
    }
    return null;
}

/** « Mercredi 9 décembre · La RAW’clette ». */
function soiree_libelle(array $e): string
{
    $titre = trim((string) ($e['titre'] ?? ''));
    $num = ($e['type'] ?? '') === 'apero' ? numero_edition($e) : '';
    return agenda_date_longue((string) $e['date']) . ' · ' . ($titre !== '' && $titre !== 'Apé’RAW' ? agenda_typo($titre) : AGENDA_TYPES[$e['type']] . ($num !== '' ? ' (' . $num . ')' : ''));
}

/** Les envois de photos de soirée : [id membre . '|' . id soirée => [n, le, accord…]]. */
function soirees_envois(): array
{
    return lire_json(fichier('photos-soiree.json'))['envois'] ?? [];
}

/** Combien de photos ce membre a déjà envoyées pour cette soirée. */
function soiree_deja(string $mid, string $eid): int
{
    return (int) (soirees_envois()[$mid . '|' . $eid]['n'] ?? 0);
}

/**
 * Met une photo de soirée en file pour le Drive, telle qu'envoyée (rien n'est réduit ni recompressé).
 * Renvoie '' si c'est bon, sinon le message d'erreur.
 */
function soiree_ajouter_photo(array $moi, array $e, ?array $f): string
{
    $code = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        return $code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE ? 'elle dépasse 40 Mo' : 'elle n’est pas arrivée en entier';
    }
    if ((int) $f['size'] > 40 * 1024 * 1024) {
        return 'elle dépasse 40 Mo';
    }
    $info = @getimagesize((string) $f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
    if ($ext === '') {
        journal_noter_si_possible('Photo de soirée refusée (ni JPG, ni PNG, ni WebP) : ' . mb_substr((string) ($f['name'] ?? ''), 0, 80));
        return 'ce n’est pas un JPG, un PNG ou un WebP (une photo d’iPhone en HEIC : exporte-la en JPG)';
    }
    $mid = (string) $moi['id'];
    $eid = (string) $e['id'];
    $compter = function (int $pas) use ($mid, $eid, $e) {
        return modifier_json('photos-soiree.json', function (array &$d) use ($mid, $eid, $e, $pas) {
            $k = $mid . '|' . $eid;
            $x = $d['envois'][$k] ?? ['membre' => $mid, 'soiree' => $eid, 'date' => (string) $e['date'], 'n' => 0, 'premier' => date('c')];
            if ($pas > 0 && (int) $x['n'] >= SOIREE_MAX) {
                return false;
            }
            $x['n'] = max(0, (int) $x['n'] + $pas);
            $x['le'] = date('c');
            $x['accord'] = soiree_accord_texte();  // le texte accepté, gardé avec l'envoi
            $d['envois'][$k] = $x;
            return true;
        });
    };
    if (!$compter(1)) {
        return 'tu as déjà envoyé ' . SOIREE_MAX . ' photos pour cette soirée, le maximum';
    }
    if (!original_ajouter($moi, $e, (string) $f['tmp_name'], (string) ($f['name'] ?? 'photo'), $ext, '')) {
        $compter(-1);  // la copie a raté : on ne la compte pas
        return 'elle n’a pas pu être enregistrée';
    }
    return '';
}

/** Une fois l'envoi fini : un mail au bureau, avec le lien du Drive, et un « bien reçu » au membre. */
function soiree_prevenir(array $moi, array $e, int $n): void
{
    if ($n <= 0) {
        return;
    }
    $quoi = $n > 1 ? $n . ' photos' : '1 photo';
    $soiree = soiree_libelle($e);
    $dossier = dossier_drive($moi, $e);
    foreach (membres_du_bureau() as $b) {
        if (($b['id'] ?? '') === $moi['id'] || empty($b['email'])) {
            continue;
        }
        envoyer_mail((string) $b['email'], nom_complet($moi) . ' a envoyé ' . $quoi . ' de soirée',
            'Bonjour ' . $b['prenom'] . ",\n\n" . nom_complet($moi) . ' a envoyé ' . $quoi . ' de la soirée du ' . $soiree . ".\n\n"
            . "Pour les voir et les télécharger :\n" . site_url() . "/espace/?p=photos-recues\n\n"
            . "Elles arrivent aussi dans le Drive de l’asso d’ici une demi-heure, dans « Originaux envoyés via le site › " . $dossier . " » :\n" . DRIVE_DOSSIER . "\n\n"
            . nom_complet($moi) . " a accepté qu’elles servent à l’association, à sa communication notamment, toujours créditées « " . credit($moi) . " ».\n", (string) ($moi['email'] ?? ''));
    }
    envoyer_mail((string) $moi['email'], 'Tes photos de soirée sont arrivées',
        'Salut ' . $moi['prenom'] . ",\n\nMerci ! " . ($n > 1 ? 'Tes ' . $n . ' photos de la soirée du ' . $soiree . ' sont arrivées.' : 'Ta photo de la soirée du ' . $soiree . ' est arrivée.')
        . "\nElles partent dans le Drive de l’asso, et le bureau est prévenu. Elles serviront à l’association, toujours créditées « " . credit($moi) . " ».\n"
        . "\nTu en as d’autres ? Même lien : " . site_url() . "/photos-soiree\n\n" . signature_bureau());
}

/** Le script d'envoi : une photo à la fois, l'original, avec la soirée et l'accord ; à la fin, on prévient le bureau. */
function script_envoi_soiree(): string
{
    return '<script>(function () {
  var f = document.getElementById("envoi-soiree");
  if (!f || !window.FormData || !window.XMLHttpRequest || !window.Promise) return;
  var etat = f.querySelector("[role=status]"), bouton = f.querySelector("button[type=submit]"), champ = f.querySelector("input[type=file]");
  var jeton = f.querySelector("input[name=jeton]").value, max = ' . SOIREE_MAX . ';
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
    var soiree = f.querySelector("[name=soiree]").value, accord = f.querySelector("[name=accord]");
    if (!liste.length) return;
    ev.preventDefault();
    if (!accord.checked) { dire("Coche la case d’accord pour envoyer tes photos."); return; }
    if (liste.length > max) { dire(max + " photos au plus par soirée : choisis-en moins."); return; }
    for (var k = 0; k < liste.length; k++) {
      if (liste[k].size > 40 * 1024 * 1024) { dire("« " + liste[k].name + " » dépasse 40 Mo, la limite par photo."); return; }
    }
    bouton.disabled = true;
    var i = 0, arrivees = 0, soucis = [];
    function suivant() {
      if (i >= liste.length) { conclure(); return; }
      var n = "Photo " + (i + 1) + " sur " + liste.length;
      var d = new FormData();
      d.append("action", "soiree-photos");
      d.append("jeton", jeton);
      d.append("soiree", soiree);
      d.append("accord", "oui");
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
      dire("C’est arrivé, on prévient le bureau…");
      var d = new FormData();
      d.append("action", "soiree-fin");
      d.append("jeton", jeton);
      d.append("soiree", soiree);
      d.append("n", String(arrivees));
      poster(d).then(function () {
        window.location = "/espace/?p=photos-soiree&ok=" + (soucis.length ? "soiree-partiel" : "soiree") + "&n=" + arrivees;
      });
    }
    suivant();
  });
})();</script>';
}

/** La page « Photos de soirée ». */
function page_photos_soiree(array $moi): void
{
    $soirees = soirees_passees();
    $choisie = soiree_par_id((string) ($_GET['soiree'] ?? '')) ?? $soirees[0];
    $html = titre_page('Mon espace', 'Envoyer mes photos de soirée', 'Tu as fait des photos pendant une soirée Apé’RAW ? Envoie-les ici, plutôt que sur WhatsApp : elles partent dans le Drive de l’asso, en entier, et le bureau est prévenu. Elles ne passent pas à l’écran de l’apéro.');
    $ok = (string) ($_GET['ok'] ?? '');
    $n = max(0, (int) ($_GET['n'] ?? 0));
    if ($ok === 'soiree') {
        $html .= bandeau(($n > 1 ? 'Tes ' . $n . ' photos sont arrivées' : 'Ta photo est arrivée') . ' : merci ! Le bureau est prévenu, et tu reçois un mail de confirmation.');
    } elseif ($ok === 'soiree-partiel') {
        $html .= bandeau($n . ' photo' . ($n > 1 ? 's sont arrivées' : ' est arrivée') . ', mais une partie n’est pas passée (JPG, PNG ou WebP, 40 Mo au plus chacune). Le bureau est prévenu pour celles qui sont là ; renvoie les manquantes.', true);
    } elseif ($ok === 'soiree-accord') {
        $html .= bandeau('Coche la case d’accord pour envoyer tes photos.', true);
    } elseif ($ok === 'soiree-rien') {
        $html .= bandeau('Rien n’est arrivé : JPG, PNG ou WebP, 40 Mo au plus chacune.', true);
    }
    $options = '';
    foreach ($soirees as $e) {
        $options .= '<option value="' . h((string) $e['id']) . '"' . ($e['id'] === $choisie['id'] ? ' selected' : '') . '>' . h(soiree_libelle($e)) . '</option>';
    }
    $html .= '<form method="post" action="/espace/?p=photos-soiree" enctype="multipart/form-data" class="champs panneau" id="envoi-soiree">
<h2>Mes photos</h2>
<input type="hidden" name="action" value="soiree-photos">' . champ_jeton() . '
<div><label for="soiree">La soirée</label><select id="soiree" name="soiree" required>' . $options . '</select></div>
<div class="depot"><label for="photos">Tes photos</label><input type="file" id="photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required>
<p class="note">Tes originaux, tels quels : JPG, PNG ou WebP, 40 Mo au plus chacun, jusqu’à ' . SOIREE_MAX . ' par soirée. Rien n’est réduit ni recompressé. Elles sont créditées « ' . h(credit($moi)) . ' » : ton Instagram se règle dans <a href="?p=profil">ton profil</a>. En wifi, c’est plus rapide.</p></div>
' . f_case('accord', h(soiree_accord_texte()), false, true) . '
<div class="boutons"><button type="submit" class="bouton plein">Envoyer au bureau</button><span class="aide" id="etat-envoi" role="status"></span></div>
</form>
' . script_envoi_soiree();
    // Ce que j'ai déjà envoyé, et où ça en est (en route vers le Drive, ou rangé).
    $mes = array_filter(soirees_envois(), function ($x) use ($moi) {
        return ($x['membre'] ?? '') === $moi['id'] && (int) ($x['n'] ?? 0) > 0;
    });
    if ($mes) {
        uasort($mes, function ($a, $b) {
            return strcmp((string) ($b['le'] ?? ''), (string) ($a['le'] ?? ''));
        });
        $en_route = [];
        foreach (originaux() as $o) {
            if ($o['membre'] === $moi['id'] && $o['statut'] !== 'envoye') {
                $en_route[$o['eid']] = ($en_route[$o['eid']] ?? 0) + 1;
            }
        }
        $lignes = '';
        foreach (array_slice($mes, 0, 12, true) as $x) {
            $e = null;
            foreach (agenda_toutes() as $y) {
                if (($y['id'] ?? '') === $x['soiree']) {
                    $e = $y;
                }
            }
            $nom = $e ? soiree_libelle($e) : (($x['date'] ?? '') !== '' ? agenda_date_longue((string) $x['date']) : 'Une soirée');
            $r = (int) ($en_route[$x['soiree']] ?? 0);
            $lignes .= '<div class="ligne-carte"><div class="quoi"><div class="nom">' . h($nom) . '</div></div><div class="quand">' . (int) $x['n'] . ' photo' . ((int) $x['n'] > 1 ? 's' : '') . ' · '
                . ($r > 0 ? '<span class="tag gris">' . $r . ' en route vers le Drive</span>' : '<span class="tag vert">Dans le Drive</span>') . '</div></div>';
        }
        $html .= '<div class="panneau"><h2>Mes envois</h2><div>' . $lignes . '</div></div>';
    }
    page('Photos de soirée', $html, 'photos-soiree');
}

/** Les actions de la page (membres et bureau). Ne revient pas. */
function actions_soiree(array $moi, string $action): void
{
    $ajax = ($_SERVER['HTTP_X_APERAW'] ?? '') === 'envoi';
    $e = soiree_par_id((string) ($_POST['soiree'] ?? ''));
    if (!$e) {
        $ajax ? repondre_json(['erreur' => 'cette soirée n’est pas dans la liste : recharge la page', 'plein' => true]) : aller('/espace/?p=photos-soiree');
    }
    if ($action === 'soiree-fin') {
        soiree_prevenir($moi, $e, min(SOIREE_MAX, max(0, (int) ($_POST['n'] ?? 0))));
        repondre_json(['ok' => true]);
    }
    if (($_POST['accord'] ?? '') !== 'oui') {
        $ajax ? repondre_json(['erreur' => 'coche la case d’accord', 'plein' => true]) : aller('/espace/?p=photos-soiree&ok=soiree-accord&soiree=' . rawurlencode((string) $e['id']));
    }
    if ($ajax) {  // le script : une photo à la fois
        $erreur = soiree_ajouter_photo($moi, $e, $_FILES['original'] ?? null);
        repondre_json($erreur === '' ? ['ok' => true] : ['erreur' => $erreur, 'plein' => soiree_deja((string) $moi['id'], (string) $e['id']) >= SOIREE_MAX]);
    }
    // Sans le script : le formulaire part en entier, le serveur fait tout.
    $n = 0;
    $rates = 0;
    foreach (fichiers_envoyes('photos') as $f) {
        soiree_ajouter_photo($moi, $e, $f) === '' ? $n++ : $rates++;
    }
    soiree_prevenir($moi, $e, $n);
    aller('/espace/?p=photos-soiree&ok=' . ($n === 0 ? 'soiree-rien' : ($rates > 0 ? 'soiree-partiel' : 'soiree')) . '&n=' . $n);
}
