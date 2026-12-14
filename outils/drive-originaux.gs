// Apé'RAW · le pont vers le Drive (Google Apps Script).
// Le site lui envoie un petit message pour chaque original d'un participant ; ce script récupère le fichier
// par un lien signé du site (valable une heure) et le range dans le Drive de l'asso :
//   Originaux envoyés via le site / Prénom Nom · Apé’RAW du 13 janvier 2027 / image.jpg
//
// Installation (une fois, avec le compte Google qui possède le dossier) :
// 1. script.google.com › Nouveau projet, nommé « Apé'RAW · originaux vers le Drive ». Coller ce fichier.
// 2. Remplacer METTRE_LA_CLE_ICI par la clé de aperaw-donnees/drive.json (la même des deux côtés).
// 3. Déployer › Nouveau déploiement › Application Web : exécuter en tant que « Moi », accès « Tout le monde ».
//    Autoriser l'accès au Drive quand Google le demande.
// 4. Copier l'adresse de l'application Web (…/exec) dans aperaw-donnees/drive.json, champ « url ».
// La clé ne doit jamais être mise sur GitHub.

const CLE = 'METTRE_LA_CLE_ICI';
const DOSSIER_PARENT = '1WiSRf6XEHsVbYZyUWNSZgogxw-6FGpyD';  // « Originaux envoyés via le site »

function doPost(e) {
  let m;
  try {
    m = JSON.parse(e.postData.contents);
  } catch (err) {
    return repondre({ ok: false, erreur: 'message illisible' });
  }
  if (!m || m.cle !== CLE || CLE === 'METTRE_LA_CLE_ICI') {
    return repondre({ ok: false, erreur: 'clé refusée' });
  }
  if (m.test) {
    return repondre({ ok: true, test: true, dossier: DriveApp.getFolderById(DOSSIER_PARENT).getName() });
  }
  const verrou = LockService.getScriptLock();
  verrou.waitLock(30000);
  try {
    const parent = DriveApp.getFolderById(DOSSIER_PARENT);
    const nomDossier = String(m.dossier || 'Sans nom').slice(0, 200);
    const trouves = parent.getFoldersByName(nomDossier);
    const dossier = trouves.hasNext() ? trouves.next() : parent.createFolder(nomDossier);
    // Déjà rangé (un envoi répété après une coupure) : on ne le met pas deux fois.
    const memes = dossier.getFilesByName(String(m.nom));
    while (memes.hasNext()) {
      const f = memes.next();
      if (f.getDescription() && f.getDescription().indexOf(String(m.id)) !== -1) {
        return repondre({ ok: true, id: f.getId(), deja: true });
      }
    }
    const r = UrlFetchApp.fetch(String(m.url), { muteHttpExceptions: true, followRedirects: true });
    if (r.getResponseCode() !== 200) {
      return repondre({ ok: false, erreur: 'téléchargement : HTTP ' + r.getResponseCode() });
    }
    const fichier = dossier.createFile(r.getBlob().setName(String(m.nom)));
    fichier.setDescription('Envoyé via aperawangers.fr · ' + String(m.credit || '') + ' · ' + String(m.id));
    return repondre({ ok: true, id: fichier.getId() });
  } catch (err) {
    return repondre({ ok: false, erreur: String(err).slice(0, 200) });
  } finally {
    verrou.releaseLock();
  }
}

function repondre(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}
