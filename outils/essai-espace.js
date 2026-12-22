// Apé'RAW · essai de bout en bout de l'espace membre, dans un vrai navigateur (téléphone simulé).
// Connexion, arrivée du bureau, partage de photos lourdes, photo de profil, envoi trop lourd,
// page de santé, page qui plante. À lancer avant chaque mise en ligne :
//   python3 source/build.py && node outils/essai-espace.js
// Il faut PHP, Python avec Pillow, et Playwright (npm install playwright && npx playwright install chromium).
const { chromium } = require('playwright');
const { spawn, execSync } = require('child_process');
const fs = require('fs'), path = require('path');

const SITE = path.join(__dirname, '..', 'site');
const T = fs.mkdtempSync(path.join(require('os').tmpdir(), 'aperaw-essai-')), DONNEES = path.join(T, 'donnees'), LOG = path.join(T, 'php.log');
// Des photos de la taille de vrais fichiers : téléphone 12 Mpx (tournée par l'EXIF), reflex 24 Mpx, hybride 45 Mpx
execSync(`python3 -I -c "
from PIL import Image
import sys, os
for nom, w, h, o in [('telephone-12mp.jpg', 4032, 3024, 6), ('reflex-24mp.jpg', 6000, 4000, 0), ('hybride-45mp.jpg', 8256, 5504, 0)]:
    im = Image.merge('RGB', [Image.effect_noise((w, h), s) for s in (40, 60, 80)])
    ex = Image.Exif()
    if o: ex[0x0112] = o
    im.save(os.path.join(sys.argv[1], nom), quality=92, exif=ex.tobytes())
" ${T}`);
const PORT = 8898, BASE = `http://127.0.0.1:${PORT}`;
fs.rmSync(DONNEES, { recursive: true, force: true }); fs.mkdirSync(DONNEES);
fs.writeFileSync(path.join(DONNEES, 'premiere-fois.txt'), 'cle-essai-tres-longue-123456');
try { fs.unlinkSync(LOG); } catch (e) {}

const php = spawn('php', ['-d', 'memory_limit=128M', '-d', 'upload_max_filesize=40M', '-d', 'post_max_size=45M',
  '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${LOG}`, '-S', `127.0.0.1:${PORT}`, '-t', SITE, path.join(__dirname, 'routeur-essai.php')],
  { env: { ...process.env, APERAW_DONNEES: DONNEES, APERAW_JOURNAL_MAILS: path.join(T, 'mails.txt'), APERAW_SITE: BASE, APERAW_AUJOURDHUI: '2027-01-05' }, stdio: 'ignore' });

const attendre = ms => new Promise(r => setTimeout(r, ms));
let ok = 0, ko = 0;
function verif(cond, quoi) { console.log((cond ? '  ✓ ' : '  ✗ ') + quoi); cond ? ok++ : ko++; }

(async () => {
  await attendre(800);
  const nav = await chromium.launch();
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });  // un téléphone
  const page = await ctx.newPage();

  console.log('== Première ouverture et connexion');
  await page.goto(`${BASE}/espace/?cle=cle-essai-tres-longue-123456`);
  await page.fill('#prenom', 'Thomas'); await page.fill('#nom', 'Essai'); await page.fill('#email', 'thomas@exemple.fr');
  await page.fill('#mdp', 'motdepasse-essai'); await page.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  verif(await page.locator('a.bouton.plein', { hasText: 'Tableau de bord du bureau' }).count() === 1, 'sur l’accueil, le bouton « Tableau de bord du bureau » est visible sur téléphone');

  // Déconnexion, puis connexion : le bureau arrive sur son tableau de bord
  await ctx.clearCookies();
  await page.goto(`${BASE}/espace/`);
  await page.fill('#email', 'thomas@exemple.fr'); await page.fill('#mdp', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  verif(page.url().includes('p=bureau'), 'après connexion, le bureau arrive sur le tableau de bord (' + page.url().replace(BASE, '') + ')');

  // Session perdue sur la page des images : après connexion, on y revient
  await ctx.clearCookies();
  await page.goto(`${BASE}/espace/?p=partages`);
  await page.fill('#email', 'thomas@exemple.fr'); await page.fill('#mdp', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  verif(page.url().includes('p=partages'), 'après reconnexion, retour sur la page demandée (' + page.url().replace(BASE, '') + ')');

  console.log('== Calendrier de l’asso (on fait comme si on était le 5 janvier 2027)');
  await page.goto(`${BASE}/espace/?p=bureau`);
  const panneau = page.locator('#calendrier');
  verif(await panneau.count() === 1 && (await panneau.textContent()).includes('Calendrier de l’asso'), 'le tableau de bord montre le calendrier de l’asso');
  const retard = await panneau.locator('.quand.en-retard').count();
  verif(retard === 3, `les échéances passées sont en retard : ${retard} (déclaration, récépissé, contrôle du site)`);
  verif((await page.locator('nav .pastille').allTextContents()).includes('3'), 'le menu affiche 3 en retard à côté de « Calendrier de l’asso »');
  await Promise.all([page.waitForNavigation(), panneau.locator('button', { hasText: 'Fait' }).first().click()]);
  verif(page.url().includes('ok=calendrier-fait') && await page.locator('#calendrier .ligne-carte.fait').count() === 0 && await page.locator('#calendrier .quand.en-retard').count() === 2, 'cocher « Fait » retire l’échéance des retards');
  await page.goto(`${BASE}/espace/?p=calendrier`);
  const texte = await page.textContent('main');
  verif(texte.includes('Seulement si besoin') && texte.includes('Décembre 2027') && texte.includes('Assemblée générale ordinaire') && texte.includes('Déjà fait · 1'), 'la page du calendrier : mois par mois, l’AG en décembre 2027, « si besoin », « déjà fait »');
  await page.click('details.panneau summary');
  await Promise.all([page.waitForNavigation(), page.locator('details button', { hasText: 'Pas fait' }).first().click()]);
  verif(page.url().includes('ok=calendrier-rouvert'), 'on peut décocher');

  console.log('== Partage : 3 photos lourdes (12, 24 et 45 Mpx) envoyées depuis le téléphone');
  await page.goto(`${BASE}/espace/?p=partage`);
  await page.check('input[name=niveau][value="1"]').catch(() => {});
  const fichiers = ['telephone-12mp.jpg', 'reflex-24mp.jpg', 'hybride-45mp.jpg'].map(f => path.join(T, f));
  await page.setInputFiles('#images', fichiers);
  const etats = new Set();
  const suivi = setInterval(async () => { try { etats.add(await page.textContent('#etat-envoi')); } catch (e) {} }, 150);
  const t0 = Date.now();
  await Promise.all([page.waitForURL(/ok=/, { timeout: 120000 }), page.click('#envoi-images button[type=submit]')]);
  clearInterval(suivi);
  verif(page.url().includes('ok=images'), `envoi réussi en ${((Date.now() - t0) / 1000).toFixed(1)} s (${page.url().replace(BASE, '')})`);
  console.log('    messages vus : ' + [...etats].filter(Boolean).join(' | '));
  const dir = fs.readdirSync(path.join(DONNEES, 'partages'))[0];
  const imgs = fs.readdirSync(path.join(DONNEES, 'partages', dir)).filter(f => f.endsWith('.jpg'));
  verif(imgs.length === 3, `3 images enregistrées`);
  const sha = f => require('crypto').createHash('sha256').update(fs.readFileSync(f)).digest('hex');
  verif(fichiers.every(f => imgs.some(g => sha(path.join(DONNEES, 'partages', dir, g)) === sha(f))), 'ce sont les originaux, à l’octet près : rien n’est réduit ni recompressé');
  const vignettes = fs.readdirSync(path.join(DONNEES, 'partages', dir, 'petit'));
  verif(vignettes.length === 3, '3 vignettes de 600 px pour les listes');
  const portrait = execSync(`python3 -I -c "from PIL import Image; import glob,sys; print(sum(1 for f in glob.glob(sys.argv[1]+'/*.jpg') if Image.open(f).size[1] > Image.open(f).size[0]))" ${path.join(DONNEES, 'partages', dir, 'petit')}`).toString().trim();
  verif(portrait === '1', 'la vignette de la photo de téléphone tournée (EXIF) est bien en portrait');
  const vue = await page.request.get(`${BASE}/espace/?p=image&quoi=partage&e=${dir}&f=${imgs[0]}`);
  verif(sha(path.join(DONNEES, 'partages', dir, imgs[0])) === require('crypto').createHash('sha256').update(await vue.body()).digest('hex'), 'l’écran reçoit l’original tel quel');

  console.log('== Photo de profil');
  await page.goto(`${BASE}/espace/?p=profil`);
  await page.setInputFiles('#photo', path.join(T, 'reflex-24mp.jpg'));
  await Promise.all([page.waitForURL(/ok=photo/, { timeout: 60000 }), page.click('#envoi-photo button[type=submit]')]);
  verif(page.url().includes('ok=photo'), 'photo de profil en place');

  console.log('== Sans le script (vieux navigateur) : une photo de 24 Mpx part aussi');
  const ctx2 = await nav.newContext({ javaScriptEnabled: false, storageState: await ctx.storageState() });
  const p2 = await ctx2.newPage();
  await p2.goto(`${BASE}/espace/?p=partage`);
  await p2.setInputFiles('#images', [path.join(T, 'reflex-24mp.jpg')]);
  await Promise.all([p2.waitForNavigation(), p2.click('#envoi-images button[type=submit]')]);
  verif(p2.url().includes('ok=images'), 'elle est gardée telle quelle (' + p2.url().replace(BASE, '') + ')');

  console.log('== Envoi plus lourd que la limite du serveur (45 Mo ici)');
  await p2.goto(`${BASE}/espace/?p=partage`);
  await p2.setInputFiles('#images', [path.join(T, 'reflex-24mp.jpg'), path.join(T, 'hybride-45mp.jpg')]);
  await Promise.all([p2.waitForNavigation(), p2.click('#envoi-images button[type=submit]')]);
  verif((await p2.content()).includes('trop lourd'), 'message « envoi trop lourd » au lieu de « page expirée »');
  await ctx2.close();

  console.log('== Page de santé');
  const r = await page.request.get(`${BASE}/sante.php`);  // en local, pas de .htaccess : l'adresse /sante passe par Apache en ligne
  const sante = await r.json();
  verif(r.status() === 200 && sante.etat === 'ok', `santé : ${r.status()} ${JSON.stringify(sante)}`);

  console.log('== Une page qui plante est notée au journal');
  fs.writeFileSync(path.join(SITE, '_essai-plantage.php'), "<?php require __DIR__ . '/_agenda.php'; $x = str_repeat('a', 300 * 1024 * 1024);");
  const rp = await page.request.get(`${BASE}/_essai-plantage.php`);
  fs.unlinkSync(path.join(SITE, '_essai-plantage.php'));
  const txt = await rp.text();
  verif(rp.status() === 500 && txt.includes('Oups'), `page « Oups » au lieu d’une page blanche (HTTP ${rp.status()})`);
  const journal = fs.readFileSync(path.join(DONNEES, 'journal', 'erreurs.log'), 'utf8');
  verif(journal.includes('Allowed memory size'), 'erreur notée : ' + journal.trim().split('\n').pop().slice(0, 110));
  const r2 = await page.request.get(`${BASE}/sante.php`);
  const s2 = await r2.json();
  verif(r2.status() === 503 && s2.problemes.includes('erreurs'), `santé passe en alerte : ${r2.status()} ${JSON.stringify(s2)}`);

  await nav.close();
  php.kill();
  console.log(`\n${ok} réussis, ${ko} ratés`);
  console.log('== Erreurs PHP du serveur : ' + (fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').split('\n').filter(l => /Fatal|Warning|Notice|Deprecated/.test(l) && !/Allowed memory/.test(l)).join('\n') || 'aucune (hors plantage volontaire)' : 'aucune'));
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); php.kill(); process.exit(2); });
