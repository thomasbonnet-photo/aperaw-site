// Apé'RAW · essai de bout en bout des photos de soirée des membres, dans un vrai navigateur (téléphone simulé).
// Un membre envoie ses photos d'une soirée pour la com' : choix de la soirée, accord obligatoire, originaux
// vers un faux Drive (le pont de _participant.php), mail au bureau, « bien reçu » au membre. Rien à l'écran.
//   python3 source/build.py && node outils/essai-soiree.js
// Il faut PHP, Python avec Pillow, et Playwright.
const { chromium } = require('playwright');
const { spawn, execSync } = require('child_process');
const fs = require('fs'), path = require('path'), crypto = require('crypto');

const SITE = path.join(__dirname, '..', 'site');
const T = fs.mkdtempSync(path.join(require('os').tmpdir(), 'aperaw-soiree-'));
const DONNEES = path.join(T, 'donnees'), DRIVE = path.join(T, 'drive'), MAILS = path.join(T, 'mails.txt'), LOG = path.join(T, 'php.log');
execSync(`python3 -I -c "
from PIL import Image
import sys, os
for nom, w, h in [('telephone-12mp.jpg', 4032, 3024), ('reflex-24mp.jpg', 6000, 4000), ('petite-1.jpg', 1600, 1067), ('petite-2.jpg', 1600, 1067)]:
    Image.merge('RGB', [Image.effect_noise((w, h), s) for s in (40, 60, 80)]).save(os.path.join(sys.argv[1], nom), quality=92)
open(os.path.join(sys.argv[1], 'pas-une-image.jpg'), 'w').write('bonjour')
" ${T}`);
fs.mkdirSync(DONNEES); fs.mkdirSync(DRIVE);
fs.writeFileSync(path.join(DONNEES, 'premiere-fois.txt'), 'cle-essai-tres-longue-123456');
fs.writeFileSync(path.join(DONNEES, 'drive.json'), JSON.stringify({ cle: 'cle-essai' }));
// Deux soirées passées (dont la RAW’clette) et une à venir. On est le lundi 21 décembre 2026.
fs.writeFileSync(path.join(DONNEES, 'dates.json'), JSON.stringify({ modifie: '2026-12-08T15:00:00+01:00', dates: [
  { id: 'apero-2026-11', type: 'apero', date: '2026-11-11', heure: '19:30', lieu: 'WeForge', titre: 'Apé’RAW', texte: '', bouton: 'aucun' },
  { id: 'apero-2026-12', type: 'apero', date: '2026-12-09', heure: '19:30', lieu: 'WeForge', titre: 'La RAW’clette', texte: '', bouton: 'aucun' },
  { id: 'apero-2027-01', type: 'apero', date: '2027-01-13', heure: '19:30', lieu: 'WeForge', titre: 'Apé’RAW', texte: '', bouton: 'premiere' },
] }));
const PORT = 8896, BASE = `http://127.0.0.1:${PORT}`;
const php = spawn('php', ['-d', 'memory_limit=512M', '-d', 'upload_max_filesize=40M', '-d', 'post_max_size=210M',
  '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${LOG}`, '-S', `127.0.0.1:${PORT}`, '-t', SITE, path.join(__dirname, 'routeur-essai.php')],
  { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', APERAW_DONNEES: DONNEES, APERAW_JOURNAL_MAILS: MAILS, APERAW_SITE: BASE,
    APERAW_AUJOURDHUI: '2026-12-21', APERAW_MAINTENANT: '2026-12-21 23:00' }, stdio: 'ignore' });

const attendre = ms => new Promise(r => setTimeout(r, ms));
const mails = () => fs.existsSync(MAILS) ? fs.readFileSync(MAILS, 'utf8').split('-----\n').filter(Boolean) : [];
const mailsPour = qui => mails().filter(m => m.startsWith('À : ' + qui));
const sha = f => crypto.createHash('sha256').update(fs.readFileSync(f)).digest('hex');
const lire = f => fs.existsSync(path.join(DONNEES, f)) ? JSON.parse(fs.readFileSync(path.join(DONNEES, f), 'utf8')) : {};
async function scriptGoogle(req) {  // comme outils/drive-originaux.gs
  const demander = async m => (await req.post(`${BASE}/espace/?p=drive`, { data: { ...m, cle: 'cle-essai' } })).json();
  const l = await demander({ quoi: 'liste' });
  for (const o of l.originaux) {
    const f = await req.get(o.url);
    const dir = path.join(DRIVE, o.dossier); fs.mkdirSync(dir, { recursive: true });
    fs.writeFileSync(path.join(dir, o.nom), await f.body());
    await demander({ quoi: 'fait', id: o.id, drive: 'essai-' + o.id });
  }
  return l.originaux.length;
}
let ok = 0, ko = 0;
function verif(cond, quoi) { console.log((cond ? '  ✓ ' : '  ✗ ') + quoi); cond ? ok++ : ko++; }

(async () => {
  await attendre(900);
  const nav = await chromium.launch();

  console.log('== Le bureau ouvre l’espace et invite Claire');
  const bureau = await (await nav.newContext()).newPage();
  await bureau.goto(`${BASE}/espace/?cle=cle-essai-tres-longue-123456`);
  await bureau.fill('#prenom', 'Thomas'); await bureau.fill('#nom', 'Essai'); await bureau.fill('#email', 'thomas@exemple.fr');
  await bureau.fill('#mdp', 'motdepasse-essai'); await bureau.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([bureau.waitForNavigation(), bureau.click('button[type=submit]')]);
  await bureau.goto(`${BASE}/espace/?p=inviter`);
  await bureau.fill('#prenom', 'Claire'); await bureau.fill('#nom', 'Durand'); await bureau.fill('#email', 'claire@exemple.fr');
  await Promise.all([bureau.waitForNavigation(), bureau.click('form:has(input[value=inviter]) button[type=submit]')]);
  const invitation = (mailsPour('claire@exemple.fr').pop() || '').match(/http\S+p=mot-de-passe\S+/);
  verif(!!invitation, 'Claire reçoit son invitation');

  console.log('== Le lien court, sans être connectée : connexion, puis la page des photos de soirée');
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  await page.goto(invitation[0]);
  await page.fill('#mdp', 'motdepasse-essai'); await page.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  verif((await page.textContent('body')).includes('Envoyer mes photos de soirée'), 'l’accueil propose « Envoyer mes photos de soirée »');
  verif((await page.textContent('nav')).includes('Photos de soirée'), 'le menu a « Photos de soirée »');
  await page.click('form:has(input[value=deconnexion]) button');
  await page.goto(`${BASE}/espace/?p=photos-soiree`);
  await page.fill('#email', 'claire@exemple.fr'); await page.fill('#mdp', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  verif(page.url().includes('p=photos-soiree'), 'après la connexion, elle arrive sur la page des photos de soirée');
  const htaccess = fs.readFileSync(path.join(SITE, '.htaccess'), 'utf8');
  verif(/RewriteRule \^photos-soiree\/\?\$ \/espace\/\?p=photos-soiree/.test(htaccess), 'le lien court /photos-soiree est dans le .htaccess');

  console.log('== La page');
  const options = await page.$$eval('#soiree option', o => o.map(x => [x.value, x.textContent, x.selected]));
  verif(options.length === 2 && options[0][0] === 'apero-2026-12' && options[0][2] && options[0][1].includes('RAW’clette'), 'la RAW’clette est proposée d’abord : ' + options.map(o => o[1]).join(' / '));
  verif(!options.some(o => o[0] === 'apero-2027-01'), 'l’apéro à venir n’est pas proposé');
  verif((await page.textContent('main')).includes('Claire Durand'), 'la page dit le crédit');

  console.log('== Sans cocher l’accord : refusé');
  await page.setInputFiles('#photos', [path.join(T, 'petite-1.jpg')]);
  await page.evaluate(() => document.querySelector('input[name=accord]').removeAttribute('required'));
  await page.click('#envoi-soiree button[type=submit]');
  await attendre(300);
  verif((await page.textContent('#etat-envoi')).includes('Coche la case'), 'le navigateur demande de cocher la case');
  const r0 = await page.request.post(`${BASE}/espace/?p=photos-soiree`, { headers: { 'X-Aperaw': 'envoi' }, multipart: {
    action: 'soiree-photos', jeton: await page.inputValue('input[name=jeton]'), soiree: 'apero-2026-12',
    original: { name: 'a.jpg', mimeType: 'image/jpeg', buffer: fs.readFileSync(path.join(T, 'petite-1.jpg')) } } });
  verif((await r0.json()).erreur === 'coche la case d’accord', 'le serveur refuse aussi sans l’accord');
  const r1 = await page.request.post(`${BASE}/espace/?p=photos-soiree`, { headers: { 'X-Aperaw': 'envoi' }, multipart: {
    action: 'soiree-photos', jeton: await page.inputValue('input[name=jeton]'), soiree: 'apero-2027-01', accord: 'oui',
    original: { name: 'a.jpg', mimeType: 'image/jpeg', buffer: fs.readFileSync(path.join(T, 'petite-1.jpg')) } } });
  verif(/pas dans la liste/.test((await r1.json()).erreur || ''), 'une soirée pas encore passée est refusée');
  verif((lire('originaux.json').liste || []).length === 0, 'rien n’est parti');

  console.log('== Trois photos lourdes et un faux fichier, avec l’accord');
  await page.reload();
  await page.setInputFiles('#photos', ['telephone-12mp.jpg', 'reflex-24mp.jpg', 'petite-2.jpg', 'pas-une-image.jpg'].map(f => path.join(T, f)));
  await page.check('input[name=accord]');
  await Promise.all([page.waitForURL(/ok=soiree/, { timeout: 120000 }), page.click('#envoi-soiree button[type=submit]')]);
  verif(/ok=soiree-partiel&n=3/.test(page.url()), 'trois arrivées, le faux fichier refusé : ' + page.url().split('?')[1]);
  verif((await page.textContent('main')).includes('3 photos sont arrivées'), 'la page le dit');
  const file = (lire('originaux.json').liste || []);
  verif(file.length === 3 && file.every(o => o.dossier === 'Claire Durand · Apé’RAW du 9 décembre 2026' && o.eid === 'apero-2026-12'), 'trois originaux en route, dossier « Claire Durand · Apé’RAW du 9 décembre 2026 »');
  const env = lire('photos-soiree.json').envois || {};
  const k = Object.keys(env)[0] || '';
  verif(env[k] && env[k].n === 3 && /communication/.test(env[k].accord), 'l’envoi est noté, avec le texte de l’accord');
  verif(!fs.existsSync(path.join(DONNEES, 'partages', 'apero-2026-12')) && !fs.existsSync(path.join(DONNEES, 'partages', 'apero-2027-01')), 'rien ne passe à l’écran (aucune image partagée)');

  console.log('== Les mails');
  const auBureau = mailsPour('thomas@exemple.fr').filter(m => m.includes('a envoyé'));
  verif(auBureau.length === 1 && auBureau[0].includes('Claire Durand a envoyé 3 photos de soirée') && auBureau[0].includes('RAW’clette') && auBureau[0].includes('drive.google.com'), 'le bureau reçoit un seul mail, avec la soirée et le lien du Drive');
  verif(auBureau[0] && auBureau[0].includes('Répondre à : claire@exemple.fr'), 'le bureau peut répondre directement à Claire');
  verif(mailsPour('claire@exemple.fr').filter(m => m.includes('Tes photos de soirée sont arrivées')).length === 1, 'Claire reçoit « Tes photos de soirée sont arrivées »');
  verif((await page.textContent('main')).includes('en route vers le Drive'), '« Mes envois » : en route vers le Drive');

  console.log('== Le pont vers le Drive');
  const n = await scriptGoogle(page.request);
  const dossier = path.join(DRIVE, 'Claire Durand · Apé’RAW du 9 décembre 2026');
  verif(n === 3 && fs.readdirSync(dossier).length === 3, 'les trois sont dans le Drive');
  verif(sha(path.join(dossier, 'reflex-24mp.jpg')) === sha(path.join(T, 'reflex-24mp.jpg')), 'l’original est identique, octet pour octet');

  console.log('== « Photos reçues », côté bureau');
  fs.unlinkSync(path.join(DONNEES, 'originaux-petit', fs.readdirSync(path.join(DONNEES, 'originaux-petit'))[0]));  // une vignette manque : elle se refait toute seule
  await bureau.goto(`${BASE}/espace/?p=bureau`);
  verif((await bureau.textContent('main')).includes('Dernier envoi : Claire Durand, 3 photos'), 'le tableau de bord annonce l’envoi');
  await bureau.click('main a[href="?p=photos-recues"]');
  await bureau.waitForSelector('.vignettes');
  await bureau.evaluate(() => Promise.all([...document.images].map(i => { i.loading = 'eager'; return i.decode().catch(() => {}); })));
  verif(await bureau.evaluate(() => { const v = [...document.querySelectorAll('.vignettes img')]; return v.length === 3 && v.every(i => i.naturalWidth > 100); }), 'les trois aperçus s’affichent, même une fois dans le Drive');
  if (process.env.CAPTURE) await bureau.screenshot({ path: process.env.CAPTURE });
  const zip = await bureau.request.get(`${BASE}/espace/` + await bureau.getAttribute('a[href*="zip-recues"]', 'href'));
  fs.writeFileSync(path.join(T, 'recues.zip'), await zip.body());
  fs.mkdirSync(path.join(T, 'dezip'));
  execSync(`python3 -I -m zipfile -e ${T}/recues.zip ${T}/dezip`);
  verif(fs.readdirSync(path.join(T, 'dezip')).length === 3 && sha(path.join(T, 'dezip', 'reflex-24mp.jpg')) === sha(path.join(T, 'reflex-24mp.jpg')), 'le zip contient les trois originaux, à l’octet près');
  const lienPhoto = await bureau.getAttribute('.vignettes a', 'href');
  const une = await bureau.request.get(`${BASE}/espace/${lienPhoto}`);
  verif(/attachment/.test(une.headers()['content-disposition'] || '') && une.headers()['content-type'] === 'image/jpeg', 'une photo se télécharge seule');
  const indiscret = await page.request.get(`${BASE}/espace/${lienPhoto}`);
  verif(!/^image/.test(indiscret.headers()['content-type'] || ''), 'un simple membre ne peut pas la prendre');
  await page.goto(`${BASE}/espace/?p=photos-recues`);
  verif(!(await page.textContent('body')).includes('Tout télécharger'), 'ni ouvrir la page');
  await page.goto(`${BASE}/espace/?p=photos-soiree`);
  const j = lire('originaux.json'); j.liste.forEach(o => { o.le = '2026-10-01T10:00:00+02:00'; });
  const avant = fs.readFileSync(path.join(DONNEES, 'originaux.json'));
  fs.writeFileSync(path.join(DONNEES, 'originaux.json'), JSON.stringify(j));
  await bureau.goto(`${BASE}/espace/?p=photos-recues`);
  verif(fs.readdirSync(path.join(DONNEES, 'originaux')).length === 0 && fs.readdirSync(path.join(DONNEES, 'originaux-petit')).length === 0 && (await bureau.textContent('main')).includes('Dans le Drive seulement'), 'au bout d’un mois, la copie du serveur s’efface et la page renvoie au Drive');
  fs.writeFileSync(path.join(DONNEES, 'originaux.json'), avant);
  await page.reload();
  verif((await page.textContent('main')).includes('Dans le Drive'), '« Mes envois » : dans le Drive');

  console.log('== Sans JavaScript (vieux téléphone) : tout part d’un coup');
  const sansjs = await nav.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 844 } });
  const p2 = await sansjs.newPage();
  await p2.goto(`${BASE}/espace/?p=photos-soiree`);
  await p2.fill('#email', 'claire@exemple.fr'); await p2.fill('#mdp', 'motdepasse-essai');
  await Promise.all([p2.waitForNavigation(), p2.click('button[type=submit]')]);
  await p2.selectOption('#soiree', 'apero-2026-11');
  await p2.setInputFiles('#photos', ['petite-1.jpg', 'petite-2.jpg'].map(f => path.join(T, f)));
  await p2.check('input[name=accord]');
  await Promise.all([p2.waitForNavigation(), p2.click('#envoi-soiree button[type=submit]')]);
  verif(/ok=soiree&n=2/.test(p2.url()), 'deux photos de l’apéro de novembre arrivées');
  verif(mailsPour('thomas@exemple.fr').filter(m => m.includes('a envoyé 2 photos')).length === 1, 'et le bureau est prévenu');
  verif((lire('originaux.json').liste || []).some(o => o.dossier === 'Claire Durand · Apé’RAW du 11 novembre 2026'), 'dans un dossier pour l’apéro de novembre');

  console.log('== Un participant passe par son « Envoyer mes images »');
  const p3 = await (await nav.newContext()).newPage();
  await p3.goto(`${BASE}/espace/?p=participer`);
  await p3.fill('#prenom', 'Julie'); await p3.fill('#nom', 'Martin'); await p3.fill('#email', 'julie@exemple.fr');
  await p3.check('input[name=charte]'); await p3.check('input[name=accord]');
  await attendre(3100);
  await Promise.all([p3.waitForNavigation(), p3.click('button[type=submit]')]);
  await p3.goto((mailsPour('julie@exemple.fr').pop() || '').match(/http\S+p=mot-de-passe\S+/)[0]);
  await p3.fill('#mdp', 'motdepasse-essai'); await p3.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([p3.waitForNavigation(), p3.click('button[type=submit]')]);
  await p3.goto(`${BASE}/espace/?p=photos-soiree`);
  verif(p3.url().includes('p=partage'), 'renvoyé vers « Envoyer mes images »');

  await nav.close();
  php.kill();
  console.log(`\n${ok} réussis, ${ko} ratés`);
  console.log('== Erreurs PHP du serveur : ' + (fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').split('\n').filter(l => /Fatal|Warning|Notice|Deprecated/.test(l)).join('\n') || 'aucune' : 'aucune'));
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); php.kill(); process.exit(2); });
