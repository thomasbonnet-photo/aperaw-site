// Apé'RAW · le pont vers le Drive (Google Apps Script).
// Tous les quarts d'heure, ce script demande au site les originaux envoyés par les participants,
// les télécharge (lien signé, valable une heure) et les range dans le Drive de l'asso :
//   Originaux envoyés via le site / Prénom Nom · Apé’RAW du 13 janvier 2027 / image.jpg
// Puis il dit au site que c'est rangé : le serveur garde sa copie un mois pour le bureau, puis l'efface.
// Le script n'a pas d'adresse publique : c'est lui qui va chercher, le site ne l'appelle jamais.
//
// Installation (une fois, avec le compte Google qui possède le dossier) :
// 1. script.google.com › Nouveau projet, nommé « Apé'RAW · originaux vers le Drive ». Coller ce fichier.
// 2. Remplacer METTRE_LA_CLE_ICI par la clé de aperaw-donnees/drive.json (la même des deux côtés).
// 3. Choisir la fonction « installer » en haut, puis Exécuter. Autoriser l'accès quand Google le demande.
//    Le rangement se lance alors tous les quarts d'heure (Déclencheurs, l'icône du réveil, pour le voir).
// La clé ne doit jamais être mise sur GitHub.

const CLE = 'METTRE_LA_CLE_ICI';
const SITE = 'https://aperawangers.fr';
const DOSSIER_PARENT = '1WiSRf6XEHsVbYZyUWNSZgogxw-6FGpyD';  // « Originaux envoyés via le site »

/** À lancer une fois : le rangement tous les quarts d'heure, et un premier passage tout de suite. */
function installer() {
  ScriptApp.getProjectTriggers().forEach(function (t) { ScriptApp.deleteTrigger(t); });
  ScriptApp.newTrigger('ranger').timeBased().everyMinutes(15).create();
  Logger.log('Dossier : ' + DriveApp.getFolderById(DOSSIER_PARENT).getName());
  ranger();
}

/** Demande au site ce qui attend, et le range. S'arrête au bout de 4 minutes (Google en permet 6). */
function ranger() {
  const debut = Date.now();
  const verrou = LockService.getScriptLock();
  if (!verrou.tryLock(1000)) return;  // un passage est déjà en cours
  try {
    const parent = DriveApp.getFolderById(DOSSIER_PARENT);
    const vus = {};  // un original qui échoue attend le prochain passage
    while (Date.now() - debut < 4 * 60 * 1000) {
      const liste = (demander({ quoi: 'liste' }).originaux || []).filter(function (o) { return !vus[o.id]; });
      if (!liste.length) break;
      liste.forEach(function (o) { vus[o.id] = true; });
      for (let i = 0; i < liste.length && Date.now() - debut < 4 * 60 * 1000; i++) {
        const o = liste[i];
        let message;
        try {
          message = { quoi: 'fait', id: o.id, drive: rangerUn(parent, o) };
        } catch (err) {
          message = { quoi: 'fait', id: o.id, erreur: String(err).slice(0, 200) };
        }
        try {
          demander(message);
        } catch (err) {  // le site n'a pas pu être prévenu : le prochain passage le fera, sans ranger l'image deux fois
          Logger.log(o.nom + ' : ' + err);
        }
      }
    }
  } finally {
    verrou.releaseLock();
  }
}

function rangerUn(parent, o) {
  const nomDossier = String(o.dossier || 'Sans nom').slice(0, 200);
  const trouves = parent.getFoldersByName(nomDossier);
  const dossier = trouves.hasNext() ? trouves.next() : parent.createFolder(nomDossier);
  // Déjà rangé (un passage coupé avant de prévenir le site) : on ne le met pas deux fois.
  const memes = dossier.getFilesByName(String(o.nom));
  while (memes.hasNext()) {
    const f = memes.next();
    if ((f.getDescription() || '').indexOf(String(o.id)) !== -1) return f.getId();
  }
  const r = chercher(String(o.url), {});
  if (r.getResponseCode() !== 200) throw new Error('téléchargement : HTTP ' + r.getResponseCode());
  const fichier = dossier.createFile(r.getBlob().setName(String(o.nom)));
  fichier.setDescription('Envoyé via aperawangers.fr · ' + String(o.credit || '') + ' · ' + String(o.id));
  return fichier.getId();
}

function demander(message) {
  message.cle = CLE;
  const r = chercher(SITE + '/espace/?p=drive', { method: 'post', contentType: 'application/json', payload: JSON.stringify(message) });
  if (r.getResponseCode() !== 200) throw new Error('le site répond HTTP ' + r.getResponseCode());
  return JSON.parse(r.getContentText());
}

// La protection d'o2switch (Tiger Protect) renvoie d'abord un cookie et redirige vers la même adresse,
// comme pour un navigateur : on garde le cookie et on refait la demande avec lui.
// Google change parfois d'adresse d'une demande à l'autre : le cookie n'est alors plus reconnu, et le site
// redirige de nouveau. Dans ce cas on repart de zéro, sans cookie, après une petite pause.
const REPRISES = 8;
let COOKIES = {};
function chercher(url, options) {
  for (let k = 0; k < REPRISES; k++) {
    const r = chercherUneFois(url, options);
    if (r && r.getResponseCode() !== 503) return r;  // 503 : le « test de sécurité » d'o2switch
    COOKIES = {};
    Utilities.sleep(500 + 500 * k);
  }
  throw new Error('la protection d’o2switch bloque le script (' + REPRISES + ' essais)');
}

function chercherUneFois(url, options) {
  for (let essai = 0; essai < 4; essai++) {
    const entetes = Object.assign({}, options.headers || {});
    const c = Object.keys(COOKIES).map(function (k) { return k + '=' + COOKIES[k]; }).join('; ');
    if (c) entetes.Cookie = c;
    const r = UrlFetchApp.fetch(url, Object.assign({}, options, { headers: entetes, muteHttpExceptions: true, followRedirects: false }));
    const code = r.getResponseCode();
    const h = r.getAllHeaders();
    [].concat(h['Set-Cookie'] || h['set-cookie'] || []).forEach(function (sc) {
      const kv = String(sc).split(';')[0];
      const i = kv.indexOf('=');
      if (i > 0) COOKIES[kv.slice(0, i).trim()] = kv.slice(i + 1).trim();
    });
    if ([301, 302, 303, 307, 308].indexOf(code) === -1) return r;
    const loc = h.Location || h.location;
    if (loc) url = loc.indexOf('http') === 0 ? loc : SITE + loc;
  }
  return null;  // redirigé sans fin
}
