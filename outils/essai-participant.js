// Apé'RAW · essai de bout en bout de l'espace participant, dans un vrai navigateur (téléphone simulé).
// Création du compte (charte et accord obligatoires), mot de passe par mail, envoi de photos lourdes
// (5 au plus, 20 pour une série), originaux vers un faux Drive, mails, bureau, passage en membre.
//   python3 source/build.py && node outils/essai-participant.js
// Il faut PHP, Python avec Pillow, et Playwright.
const { chromium } = require('playwright');
const { spawn, execSync } = require('child_process');
const fs = require('fs'), path = require('path'), crypto = require('crypto');

const SITE = path.join(__dirname, '..', 'site');
const T = fs.mkdtempSync(path.join(require('os').tmpdir(), 'aperaw-participant-'));
const DONNEES = path.join(T, 'donnees'), DRIVE = path.join(T, 'drive'), MAILS = path.join(T, 'mails.txt'), LOG = path.join(T, 'php.log');
execSync(`python3 -I -c "
from PIL import Image
import sys, os
for nom, w, h, o in [('telephone-12mp.jpg', 4032, 3024, 6), ('reflex-24mp.jpg', 6000, 4000, 0), ('hybride-45mp.jpg', 8256, 5504, 0)] + [('petite-%d.jpg' % i, 1600, 1067, 0) for i in range(1, 7)]:
    im = Image.merge('RGB', [Image.effect_noise((w, h), s) for s in (40, 60, 80)])
    ex = Image.Exif()
    if o: ex[0x0112] = o
    im.save(os.path.join(sys.argv[1], nom), quality=92, exif=ex.tobytes())
" ${T}`);
fs.mkdirSync(DONNEES); fs.mkdirSync(DRIVE);
fs.writeFileSync(path.join(DONNEES, 'premiere-fois.txt'), 'cle-essai-tres-longue-123456');
fs.writeFileSync(path.join(DONNEES, 'drive.json'), JSON.stringify({ cle: 'cle-essai' }));
const PORT = 8897, BASE = `http://127.0.0.1:${PORT}`;
// Le lundi 11 janvier 2027 à 10 h : deux jours avant l'apéro du 13, le jour du mail aux participants.
const php = spawn('php', ['-d', 'memory_limit=512M', '-d', 'upload_max_filesize=40M', '-d', 'post_max_size=210M',
  '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${LOG}`, '-S', `127.0.0.1:${PORT}`, '-t', SITE, path.join(__dirname, 'routeur-essai.php')],
  { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', APERAW_DONNEES: DONNEES, APERAW_JOURNAL_MAILS: MAILS, APERAW_SITE: BASE,
    APERAW_AUJOURDHUI: '2027-01-11', APERAW_MAINTENANT: '2027-01-11 10:00' }, stdio: 'ignore' });

const attendre = ms => new Promise(r => setTimeout(r, ms));
const mails = () => fs.existsSync(MAILS) ? fs.readFileSync(MAILS, 'utf8').split('-----\n').filter(Boolean) : [];
const mailsPour = qui => mails().filter(m => m.startsWith('À : ' + qui));
const sha = f => crypto.createHash('sha256').update(fs.readFileSync(f)).digest('hex');
// Le script Google, comme outils/drive-originaux.gs : demander la liste, télécharger, ranger, prévenir le site.
async function scriptGoogle(req, cle = 'cle-essai') {
  const demander = async m => { const r = await req.post(`${BASE}/espace/?p=drive`, { data: { ...m, cle } }); return { code: r.status(), corps: await r.json() }; };
  const l = await demander({ quoi: 'liste' });
  if (l.code !== 200) return l;
  for (const o of l.corps.originaux) {
    const f = await req.get(o.url);
    const dir = path.join(DRIVE, o.dossier); fs.mkdirSync(dir, { recursive: true });
    fs.writeFileSync(path.join(dir, o.nom), await f.body());
    await demander({ quoi: 'fait', id: o.id, drive: 'essai-' + o.id });
  }
  return l;
}
let ok = 0, ko = 0;
function verif(cond, quoi) { console.log((cond ? '  ✓ ' : '  ✗ ') + quoi); cond ? ok++ : ko++; }

async function creerParticipant(page, prenom, nom, email, insta) {
  await page.goto(`${BASE}/espace/?p=participer`);
  await page.fill('#prenom', prenom); await page.fill('#nom', nom); await page.fill('#email', email);
  if (insta) await page.fill('#instagram', insta);
  await page.check('input[name=charte]'); await page.check('input[name=accord]');
  await attendre(3100);  // le formulaire refuse les envois de robots, trop rapides
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  const lien = (mailsPour(email).pop() || '').match(/http\S+p=mot-de-passe\S+/);
  await page.goto(lien[0]);
  await page.fill('#mdp', 'motdepasse-essai'); await page.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
}

(async () => {
  await attendre(900);
  const nav = await chromium.launch();

  console.log('== Le bureau ouvre l’espace');
  const bctx = await nav.newContext();
  const bureau = await bctx.newPage();
  await bureau.goto(`${BASE}/espace/?cle=cle-essai-tres-longue-123456`);
  await bureau.fill('#prenom', 'Thomas'); await bureau.fill('#nom', 'Essai'); await bureau.fill('#email', 'thomas@exemple.fr');
  await bureau.fill('#mdp', 'motdepasse-essai'); await bureau.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([bureau.waitForNavigation(), bureau.click('button[type=submit]')]);
  verif((await bureau.textContent('nav')).includes('Participants'), 'le menu du bureau a « Participants »');

  console.log('== Créer son compte participant, depuis un téléphone');
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  await page.goto(`${BASE}/espace/`);
  verif(await page.locator('a', { hasText: 'Créer mon compte participant' }).count() === 1, 'la page de connexion propose le compte participant');
  await page.click('a:has-text("Créer mon compte participant")');
  await page.fill('#prenom', 'Julie'); await page.fill('#nom', 'Martin'); await page.fill('#email', 'julie@exemple.fr'); await page.fill('#instagram', '@julie.photo');
  await attendre(3100);
  await page.evaluate(() => document.querySelectorAll('input[required]').forEach(i => i.removeAttribute('required')));
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  const refus = await page.textContent('main, body');
  verif(refus.includes('Il faut accepter la charte') && refus.includes('créditées à ton nom'), 'sans la charte ni l’accord, le compte est refusé');
  await page.check('input[name=charte]'); await page.check('input[name=accord]');
  await attendre(3100);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  verif((await page.textContent('body')).includes('Regarde tes mails'), 'avec la charte et l’accord : « Regarde tes mails »');
  const bienvenue = mailsPour('julie@exemple.fr').pop() || '';
  verif(/Ton compte participant/.test(bienvenue) && /p=mot-de-passe/.test(bienvenue), 'le mail avec le lien pour choisir son mot de passe est parti');
  await page.goto(bienvenue.match(/http\S+p=mot-de-passe\S+/)[0]);
  await page.fill('#mdp', 'motdepasse-essai'); await page.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  const accueil = await page.textContent('body');
  verif(accueil.includes('Espace participant') && accueil.includes('Salut Julie') && accueil.includes('Mercredi 13 janvier'), 'accueil participant : le prochain apéro, le 13 janvier');
  verif(accueil.includes('Les prochaines dates'), 'les prochaines dates sont sur l’accueil');
  const menu = await page.textContent('nav');
  verif(!menu.includes('Annuaire') && !menu.includes('Rendez-vous') && menu.includes('Envoyer mes images'), 'le menu n’a ni annuaire ni rendez-vous');
  await page.goto(`${BASE}/espace/?p=annuaire`);
  verif(!page.url().includes('annuaire'), 'l’annuaire lui est fermé (renvoyé à l’accueil)');

  console.log('== Le mail avant l’apéro (lundi 11 janvier, 10 h)');
  const rappels = mailsPour('julie@exemple.fr').filter(m => m.includes('Le prochain Apé’RAW'));
  verif(rappels.length === 1 && rappels[0].includes('mercredi 13 janvier'), 'un mail « le prochain Apé’RAW, c’est mercredi 13 janvier »');
  await page.goto(`${BASE}/espace/`); await page.goto(`${BASE}/espace/`);
  verif(mailsPour('julie@exemple.fr').filter(m => m.includes('Le prochain Apé’RAW')).length === 1, 'il ne part qu’une fois');

  console.log('== Ses photos d’une soirée : 5 au plus, originaux gardés');
  await page.goto(`${BASE}/espace/?p=partage`);
  verif((await page.textContent('main')).includes('Julie Martin · @julie.photo'), 'la page dit le crédit : « Julie Martin · @julie.photo »');
  verif(await page.locator('#envoi-participant').getAttribute('data-usage') === 'travail', 'par défaut, c’est son travail pour le tour de table');
  await page.check('input[name=usage][value=soiree]');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value="participant-infos"]) button[type=submit]')]);
  verif(await page.locator('#envoi-participant').getAttribute('data-usage') === 'soiree', 'elle choisit « mes photos d’une soirée »');
  await page.setInputFiles('#images', [1, 2, 3, 4, 5, 6].map(i => path.join(T, `petite-${i}.jpg`)));
  await page.click('#envoi-participant button[type=submit]');
  verif((await page.textContent('#etat-envoi')).includes('encore en envoyer 5'), 'à 6 images, le navigateur dit « tu peux encore en envoyer 5 »');
  const lourdes = ['telephone-12mp.jpg', 'reflex-24mp.jpg', 'hybride-45mp.jpg'].map(f => path.join(T, f));
  await page.setInputFiles('#images', lourdes);
  const etats = new Set();
  const suivi = setInterval(async () => { try { etats.add(await page.textContent('#etat-envoi')); } catch (e) {} }, 150);
  const t0 = Date.now();
  await Promise.all([page.waitForURL(/ok=participant-(images|partiel)/, { timeout: 180000 }), page.click('#envoi-participant button[type=submit]')]);
  clearInterval(suivi);
  verif(page.url().includes('ok=participant-images&n=3'), `3 photos lourdes (12, 24, 45 Mpx) envoyées en ${((Date.now() - t0) / 1000).toFixed(1)} s`);
  console.log('    messages vus : ' + [...etats].filter(Boolean).slice(0, 8).join(' | '));
  const recu = mailsPour('julie@exemple.fr').filter(m => m.includes('Tes images sont bien arrivées')).pop() || '';
  verif(recu.includes('Tes 3 images sont bien arrivées') && recu.includes('mercredi 13 janvier 2027') && recu.includes('Julie Martin · @julie.photo') && recu.includes('archives de l’asso'), 'mail « bien reçu » : 3 images, l’apéro du 13 janvier 2027, le crédit, les archives');
  const eid = 'apero-2027-01';
  const versions = fs.readdirSync(path.join(DONNEES, 'partages', eid)).filter(f => f.endsWith('.jpg'));
  verif(versions.length === 3 && lourdes.every(f => versions.some(g => sha(path.join(DONNEES, 'partages', eid, g)) === sha(f))), '3 images pour l’écran de l’apéro du 13 janvier : les originaux, à l’octet près');
  const enAttente = fs.readdirSync(path.join(DONNEES, 'originaux'));
  verif(enAttente.length === 3, '3 originaux en attente sur le serveur');

  console.log('== Le script Google passe et range les originaux dans le Drive');
  const etatAvant = await (await page.request.get(`${BASE}/espace/?p=originaux`)).json();
  verif(etatAvant.attente === 3 && !etatAvant.branche, 'avant son passage, la surveillance voit 3 en attente : ' + JSON.stringify(etatAvant));
  const faux = await scriptGoogle(page.request, 'mauvaise-cle');
  verif(faux.code === 403, 'avec une mauvaise clé, le site refuse (HTTP ' + faux.code + ')');
  const passage = await scriptGoogle(page.request);
  verif(passage.corps.originaux.length === 3, 'avec la bonne clé, le script reçoit 3 originaux à ranger');
  const etat = await (await page.request.get(`${BASE}/espace/?p=originaux`)).json();
  verif(etat.attente === 0 && etat.bloques === 0 && etat.branche, 'plus rien en attente : ' + JSON.stringify(etat));
  const dossier = path.join(DRIVE, 'Julie Martin · Apé’RAW du 13 janvier 2027');
  const ranges = fs.existsSync(dossier) ? fs.readdirSync(dossier).sort() : [];
  verif(ranges.length === 3, 'dans le Drive : « Julie Martin · Apé’RAW du 13 janvier 2027 » avec ' + ranges.join(', '));
  verif(lourdes.every(f => ranges.some(g => sha(path.join(dossier, g)) === sha(f))), 'ce sont les originaux, à l’octet près (EXIF compris)');
  verif(fs.readdirSync(path.join(DONNEES, 'originaux')).length === 3, 'le serveur garde sa copie un mois, pour « Photos reçues »');
  const interdit = await page.request.get(`${BASE}/espace/?p=original&id=o000000000000&exp=9999999999&s=faux`);
  verif(interdit.status() === 403, 'un original ne se télécharge pas sans signature (HTTP ' + interdit.status() + ')');

  console.log('== Une série : 20 au plus, avec un titre');
  await page.goto(`${BASE}/espace/?p=partage`);
  await page.check('input[name=genre][value=serie]');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value="participant-infos"]) button[type=submit]')]);
  verif(page.url().includes('ok=serie-titre'), 'une série sans titre est refusée');
  await page.check('input[name=genre][value=serie]');
  await page.fill('#texte', 'La RAW’clette, côté cuisine');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value="participant-infos"]) button[type=submit]')]);
  verif((await page.textContent('main')).includes('Mes images · 3 sur 20'), 'annoncée comme série : « 3 sur 20 »');
  await page.setInputFiles('#images', [1, 2, 3, 4, 5, 6].map(i => path.join(T, `petite-${i}.jpg`)));
  await Promise.all([page.waitForURL(/ok=participant-(images|partiel)/, { timeout: 120000 }), page.click('#envoi-participant button[type=submit]')]);
  verif((await page.textContent('main')).includes('Mes images · 9 sur 20'), '6 de plus : « 9 sur 20 »');
  await page.check('input[name=genre][value=images]');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value="participant-infos"]) button[type=submit]')]);
  verif(page.url().includes('ok=serie-trop'), 'à 9 images, on ne peut pas repasser à « images différentes »');
  await Promise.all([page.waitForNavigation(), page.locator('.vignette button', { hasText: 'Retirer' }).first().click()]);
  verif((await page.textContent('main')).includes('Mes images · 8 sur 20'), 'retirer une image : « 8 sur 20 »');
  await page.evaluate(() => document.querySelectorAll('input[name=usage]').forEach(i => { i.disabled = false; }));
  await page.check('input[name=usage][value=travail]');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value="participant-infos"]) button[type=submit]')]);
  verif(page.url().includes('ok=usage-fige'), 'avec des images déjà envoyées, on ne change pas ce qu’on montre');

  console.log('== Sans le script (vieux navigateur)');
  const ctx2 = await nav.newContext({ javaScriptEnabled: false, storageState: await ctx.storageState() });
  const p2 = await ctx2.newPage();
  await p2.goto(`${BASE}/espace/?p=partage`);
  await p2.setInputFiles('#images', [path.join(T, 'reflex-24mp.jpg')]);
  await Promise.all([p2.waitForNavigation({ timeout: 120000 }), p2.click('#envoi-participant button[type=submit]')]);
  verif(p2.url().includes('ok=participant-images&n=1'), 'une photo de 24 Mpx part, le serveur fait la version allégée');
  await ctx2.close();

  console.log('== Je veux adhérer');
  await page.goto(`${BASE}/espace/`);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Je veux adhérer")')]);
  verif((await page.textContent('main')).includes('C’est demandé'), 'la demande part');
  verif(mailsPour('thomas@exemple.fr').some(m => m.includes('Un participant veut adhérer : Julie Martin')), 'le bureau reçoit un mail');

  console.log('== Le bureau');
  await bureau.goto(`${BASE}/espace/?p=participants`);
  const pp = await bureau.textContent('main');
  verif(pp.includes('Julie Martin · @julie.photo') && pp.includes('Veut adhérer') && pp.includes('Branché') && pp.includes('en attente'), 'page Participants : Julie, « veut adhérer », Drive branché, des originaux en attente');
  await scriptGoogle(bureau.request);
  await bureau.goto(`${BASE}/espace/?p=participants`);
  verif(!(await bureau.textContent('main')).includes('en attente'), 'après un passage du script, plus rien en attente');
  verif((await bureau.locator('nav a[href="?p=participants"] .pastille').textContent()) === '1', 'le menu compte 1 demande');
  await bureau.goto(`${BASE}/espace/?p=partages`);
  const pi = await bureau.textContent('main');
  verif(pi.includes('Participant') && pi.includes('Julie Martin · @julie.photo') && pi.includes('Série'), 'Images de l’apéro : « Participant », le crédit, « Série »');
  const z = await bureau.request.get(`${BASE}/espace/?p=zip&id=${eid}`);
  const zipf = path.join(T, 'apero.zip'); fs.writeFileSync(zipf, await z.body());
  const contenu = JSON.parse(execSync(`python3 -I -c "
import zipfile, hashlib, sys, json
z = zipfile.ZipFile(sys.argv[1])
print(json.dumps({i.filename: [i.compress_type, hashlib.sha256(z.read(i)).hexdigest()] for i in z.infolist()}))
" ${zipf}`).toString());
  const noms = Object.keys(contenu);
  verif(noms.includes('00 Ordre de passage.txt') && noms.some(n => /^01 Julie Martin - 01\.jpg$/.test(n)), 'le zip : « 00 Ordre de passage.txt », puis « 01 Julie Martin - 01.jpg »…');
  const sources = new Set(fs.readdirSync(T).filter(f => f.endsWith('.jpg')).map(f => sha(path.join(T, f))));
  const images = Object.entries(contenu).filter(([n]) => !n.endsWith('.txt'));
  verif(images.length === 9 && images.every(([, [, h]]) => sources.has(h)), `le zip contient les ${images.length} originaux, à l’octet près`);
  verif(Object.entries(contenu).filter(([n]) => !n.endsWith('.txt')).every(([, [c]]) => c === 0), 'les images y sont rangées telles quelles, sans recompression');
  await bureau.goto(`${BASE}/espace/?p=ecran&id=${eid}`);
  verif((await bureau.content()).includes('Julie Martin · @julie.photo'), 'le diaporama crédite « Julie Martin · @julie.photo »');
  await bureau.goto(`${BASE}/espace/?p=annuaire`);
  verif(!(await bureau.textContent('main')).includes('Julie'), 'Julie n’est pas dans l’annuaire');
  await bureau.goto(`${BASE}/espace/?p=participants`);
  await Promise.all([bureau.waitForNavigation(), bureau.click('button:has-text("Passer en membre")')]);
  verif(bureau.url().includes('ok=participant-membre'), 'le bureau passe Julie en membre');
  verif(mailsPour('julie@exemple.fr').some(m => m.includes('Le bureau a passé ton compte en membre')), 'Julie reçoit « bienvenue dans Apé’RAW »');
  await page.goto(`${BASE}/espace/`);
  verif((await page.textContent('nav')).includes('Annuaire') && !(await page.textContent('body')).includes('Espace participant'), 'Julie a maintenant l’espace d’un membre');

  console.log('== Fermer un compte participant');
  const ctx3 = await nav.newContext();
  const p3 = await ctx3.newPage();
  await creerParticipant(p3, 'Paul', 'Durand', 'paul@exemple.fr', '');
  await p3.goto(`${BASE}/espace/?p=partage`);
  const originauxAvant = fs.readdirSync(path.join(DONNEES, 'originaux')).length;
  await p3.setInputFiles('#images', [path.join(T, 'reflex-24mp.jpg')]);
  const envoyes = [];
  p3.on('request', r => { if (r.method() === 'POST') envoyes.push(r.headerValue('content-length').then(v => parseInt(v || '0', 10))); });
  await Promise.all([p3.waitForURL(/ok=participant-(images|partiel)/, { timeout: 60000 }), p3.click('#envoi-participant button[type=submit]')]);
  verif(p3.url().includes('ok=participant-images&n=1'), 'Paul présente son travail : l’image est arrivée');
  const tailles = await Promise.all(envoyes), plusGros = Math.max(0, ...tailles);
  verif(plusGros > fs.statSync(path.join(T, 'reflex-24mp.jpg')).size, `l’original est parti en entier (${(plusGros / 1048576).toFixed(1)} Mo), sans compression`);
  verif(fs.readdirSync(path.join(DONNEES, 'originaux')).length === originauxAvant, 'aucun original gardé pour son travail');
  verif((mailsPour('paul@exemple.fr').pop() || '').includes('l’asso ne garde rien'), 'son mail dit que l’asso ne garde rien');
  await bureau.goto(`${BASE}/espace/?p=participants`);
  await bureau.click('.ligne-carte:has-text("Paul Durand") a:has-text("Fermer le compte")');
  await Promise.all([bureau.waitForNavigation(), bureau.click('button:has-text("Oui, fermer")')]);
  verif(bureau.url().includes('ok=participant-ferme') && !(await bureau.textContent('main')).includes('Paul Durand'), 'le compte de Paul est fermé');
  verif(fs.readdirSync(path.join(DONNEES, 'partages', eid)).filter(f => f.endsWith('.jpg')).length === 9, 'son image est retirée de l’apéro');
  await p3.goto(`${BASE}/espace/`);
  verif((await p3.textContent('body')).includes('Mot de passe oublié'), 'Paul ne peut plus entrer');
  await ctx3.close();

  console.log('== Les membres aussi : 5 images, ou une série de 20');
  await bureau.goto(`${BASE}/espace/?p=partage`);
  verif((await bureau.textContent('main')).includes('Mes images · 0 sur 5'), 'Thomas, membre : « 0 sur 5 »');
  await bureau.check('input[name=genre][value=serie]'); await bureau.check('input[name=niveau][value="2"]');
  await bureau.fill('#texte', 'Portraits de la RAW’clette');
  await Promise.all([bureau.waitForNavigation(), bureau.click('form:has(input[value="partage-infos"]) button[type=submit]')]);
  verif((await bureau.textContent('main')).includes('Mes images · 0 sur 20'), 'annoncée comme série : « 0 sur 20 »');
  await bureau.setInputFiles('#images', [1, 2, 3, 4, 5, 6].map(i => path.join(T, `petite-${i}.jpg`)));
  await Promise.all([bureau.waitForURL(/ok=images/, { timeout: 120000 }), bureau.click('#envoi-images button[type=submit]')]);
  verif((await bureau.textContent('main')).includes('Mes images · 6 sur 20'), '6 images envoyées : « 6 sur 20 »');

  console.log('== Après midi le jour de l’apéro, les images vont au suivant');
  const out = execSync(`php -r 'require "${SITE}/espace/_base.php"; require "${SITE}/espace/_participant.php"; $e = apero_pour_participant(); echo $e["date"];'`,
    { env: { ...process.env, APERAW_DONNEES: DONNEES, APERAW_AUJOURDHUI: '2027-01-13', APERAW_MAINTENANT: '2027-01-13 12:05' } }).toString().trim();
  const avant = execSync(`php -r 'require "${SITE}/espace/_base.php"; require "${SITE}/espace/_participant.php"; $e = apero_pour_participant(); echo $e["date"];'`,
    { env: { ...process.env, APERAW_DONNEES: DONNEES, APERAW_AUJOURDHUI: '2027-01-13', APERAW_MAINTENANT: '2027-01-13 11:55' } }).toString().trim();
  verif(avant === '2027-01-13' && out > '2027-01-13', `le 13 janvier à 11 h 55 : ${avant} ; à 12 h 05 : ${out}`);

  await nav.close();
  php.kill();
  console.log(`\n${ok} réussis, ${ko} ratés`);
  console.log('== Erreurs PHP du serveur : ' + (fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').split('\n').filter(l => /Fatal|Warning|Notice|Deprecated/.test(l)).join('\n') || 'aucune' : 'aucune'));
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); php.kill(); process.exit(2); });
