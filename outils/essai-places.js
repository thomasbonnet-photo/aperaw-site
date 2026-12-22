// Apé'RAW · essai de la limite du tour de table : 4 personnes au plus présentent leur travail par apéro.
// Les photos de soirée ne comptent pas ; retirer ses images libère sa place ; deux personnes en même temps
// ne peuvent pas prendre la dernière.
//   python3 source/build.py && node outils/essai-places.js
const { chromium } = require('playwright');
const { spawn, execSync } = require('child_process');
const fs = require('fs'), path = require('path');

const SITE = path.join(__dirname, '..', 'site');
const T = fs.mkdtempSync(path.join(require('os').tmpdir(), 'aperaw-places-'));
const DONNEES = path.join(T, 'donnees'), MAILS = path.join(T, 'mails.txt'), LOG = path.join(T, 'php.log');
execSync(`python3 -I -c "
from PIL import Image
import sys, os
for i in range(1, 4):
    Image.merge('RGB', [Image.effect_noise((1600, 1067), s) for s in (40, 60, 80)]).save(os.path.join(sys.argv[1], 'image-%d.jpg' % i), quality=90)
" ${T}`);
const IMG = i => path.join(T, `image-${i}.jpg`);
fs.mkdirSync(DONNEES);
fs.writeFileSync(path.join(DONNEES, 'premiere-fois.txt'), 'cle-essai-tres-longue-123456');
const PORT = 8896, BASE = `http://127.0.0.1:${PORT}`;
const php = spawn('php', ['-d', 'upload_max_filesize=40M', '-d', 'post_max_size=45M', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${LOG}`,
  '-S', `127.0.0.1:${PORT}`, '-t', SITE, path.join(__dirname, 'routeur-essai.php')],
  { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', APERAW_DONNEES: DONNEES, APERAW_JOURNAL_MAILS: MAILS, APERAW_SITE: BASE,
    APERAW_AUJOURDHUI: '2027-01-11', APERAW_MAINTENANT: '2027-01-11 10:00' }, stdio: 'ignore' });

const attendre = ms => new Promise(r => setTimeout(r, ms));
const mails = () => fs.existsSync(MAILS) ? fs.readFileSync(MAILS, 'utf8').split('-----\n').filter(Boolean) : [];
const dossier = path.join(DONNEES, 'partages', 'apero-2027-01');
const presentes = () => {
  const infos = fs.existsSync(path.join(dossier, 'infos.json')) ? JSON.parse(fs.readFileSync(path.join(dossier, 'infos.json'), 'utf8')) : {};
  const ids = new Set((fs.existsSync(dossier) ? fs.readdirSync(dossier) : []).filter(f => /^m[a-f0-9]{12}-/.test(f)).map(f => f.slice(0, 13)));
  return [...ids].filter(id => (infos[id] || {}).usage !== 'soiree').length;
};
let ok = 0, ko = 0;
function verif(cond, quoi) { console.log((cond ? '  ✓ ' : '  ✗ ') + quoi); cond ? ok++ : ko++; }

async function creerParticipant(nav, n) {
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  const email = `p${n}@exemple.fr`;
  await page.goto(`${BASE}/espace/?p=participer`);
  await page.fill('#prenom', 'Participant'); await page.fill('#nom', 'Numéro ' + n); await page.fill('#email', email);
  await page.check('input[name=charte]'); await page.check('input[name=accord]');
  await attendre(3100);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  const lien = (mails().filter(m => m.startsWith('À : ' + email)).pop() || '').match(/http\S+p=mot-de-passe\S+/);
  await page.goto(lien[0]);
  await page.fill('#mdp', 'motdepasse-essai'); await page.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  return page;
}
async function envoyer(page, fichier, formulaire) {
  await page.goto(`${BASE}/espace/?p=partage`);
  await page.setInputFiles(`#${formulaire} input[type=file]`, fichier);
  await Promise.all([page.waitForURL(/ok=/, { timeout: 60000 }), page.click(`#${formulaire} button[type=submit]`)]);
  return page.url();
}
// Comme le script d'envoi : une image, l'original, en direct
async function envoiDirect(page, action) {
  await page.goto(`${BASE}/espace/?p=partage`);
  const jeton = await page.locator('input[name=jeton]').first().inputValue();
  const r = await page.request.post(`${BASE}/espace/?p=partage`, { headers: { 'X-Aperaw': 'envoi' },
    multipart: { action, jeton, original: { name: 'image.jpg', mimeType: 'image/jpeg', buffer: fs.readFileSync(IMG(1)) } } });
  return r.json();
}

(async () => {
  await attendre(900);
  const nav = await chromium.launch();

  console.log('== Le bureau (membre)');
  const bctx = await nav.newContext();
  const bureau = await bctx.newPage();
  await bureau.goto(`${BASE}/espace/?cle=cle-essai-tres-longue-123456`);
  await bureau.fill('#prenom', 'Thomas'); await bureau.fill('#nom', 'Essai'); await bureau.fill('#email', 'thomas@exemple.fr');
  await bureau.fill('#mdp', 'motdepasse-essai'); await bureau.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([bureau.waitForNavigation(), bureau.click('button[type=submit]')]);

  console.log('== Quatre participants présentent leur travail');
  const p = [];
  for (let n = 1; n <= 5; n++) p[n] = await creerParticipant(nav, n);
  await p[1].goto(`${BASE}/espace/?p=partage`);
  verif((await p[1].locator('label.carte-choix', { hasText: 'Mon travail' }).innerText()).includes('aucune n’est encore prise'), 'au début : « 4 personnes au plus par soirée : aucune n’est encore prise »');
  for (let n = 1; n <= 4; n++) {
    const url = await envoyer(p[n], IMG(n % 3 + 1), 'envoi-participant');
    verif(url.includes('ok=participant-images'), `le participant ${n} envoie son travail`);
  }
  verif(presentes() === 4, '4 personnes présentent');

  console.log('== La cinquième personne : le tour de table est complet');
  await p[5].goto(`${BASE}/espace/?p=partage`);
  const travail = p[5].locator('input[name=usage][value=travail]');
  verif(await travail.isDisabled(), '« Mon travail » est grisé');
  verif((await p[5].locator('label.carte-choix', { hasText: 'Mon travail' }).innerText()).includes('Complet pour cet apéro'), 'avec « Complet pour cet apéro »');
  verif(await p[5].locator('input[name=usage][value=soiree]').isChecked(), 'les photos de soirée sont proposées à la place');
  verif((await p[5].locator('.bandeau.erreur').innerText()).includes('Tu peux encore envoyer tes photos d’une soirée'), 'le message le dit');
  verif(await p[5].locator('#envoi-participant').count() === 0, 'pas de formulaire d’envoi tant qu’il n’a pas choisi les photos de soirée');
  const forcer = await p[5].request.post(`${BASE}/espace/?p=partage`, { form: { action: 'participant-infos', jeton: await p[5].locator('input[name=jeton]').first().inputValue(), usage: 'travail', genre: 'images', niveau: '1' }, maxRedirects: 0 });
  verif((forcer.headers()['location'] || '').includes('ok=presentation-complete'), 'choisir « Mon travail » quand même est refusé');
  const direct = await envoiDirect(p[5], 'participant-images');
  verif(direct.plein && direct.erreur.includes('Les 4 places'), 'envoyer une image de travail en direct est refusé : ' + direct.erreur);
  verif(presentes() === 4, 'toujours 4');
  await p[5].check('input[name=usage][value=soiree]');
  await Promise.all([p[5].waitForNavigation(), p[5].click('form:has(input[value=participant-infos]) button[type=submit]')]);
  const url5 = await envoyer(p[5], IMG(1), 'envoi-participant');
  verif(url5.includes('ok=participant-images'), 'ses photos de soirée, elles, passent');
  verif(presentes() === 4, 'et ne prennent pas de place');

  console.log('== Un membre arrive après : complet aussi');
  await bureau.goto(`${BASE}/espace/?p=partage`);
  verif((await bureau.locator('.bandeau.erreur').innerText()).includes('Les 4 places pour présenter son travail à cet apéro sont prises'), 'le membre voit que c’est complet');
  verif(await bureau.locator('#envoi-images').count() === 0, 'sans formulaire d’envoi');
  verif((await envoiDirect(bureau, 'partage')).plein === true, 'un envoi direct est refusé');

  console.log('== Le bureau, et une place qui se libère');
  await bureau.goto(`${BASE}/espace/?p=partages`);
  verif((await bureau.locator('.panneau', { hasText: 'Apé’RAW : le premier de l’année' }).first().innerText()).includes('4 / 4 PRÉSENTATIONS'), 'le bureau voit « 4 / 4 présentations »');
  await p[1].goto(`${BASE}/espace/?p=partage`);
  await Promise.all([p[1].waitForNavigation(), p[1].click('.vignette button:has-text("Retirer")')]);
  verif(presentes() === 3, 'le participant 1 retire son image : 3 sur 4');
  await bureau.goto(`${BASE}/espace/?p=partage`);
  verif((await bureau.locator('.panneau', { hasText: 'Mes images' }).innerText()).includes('3 places sur 4 sont prises'), 'le membre voit « 3 places sur 4 sont prises »');
  const urlB = await envoyer(bureau, IMG(2), 'envoi-images');
  verif(urlB.includes('ok=images') && presentes() === 4, 'le membre prend la place libérée');
  const encore = await envoiDirect(bureau, 'partage');
  verif(encore.ok === true, 'et peut ajouter d’autres images : sa place est à lui');

  console.log('== Deux personnes en même temps pour la dernière place');
  await p[2].goto(`${BASE}/espace/?p=partage`);
  await Promise.all([p[2].waitForNavigation(), p[2].click('.vignette button:has-text("Retirer")')]);
  verif(presentes() === 3, 'une place se libère');
  fs.rmSync(path.join(DONNEES, 'essais.json'), { force: true });  // le site limite à 5 inscriptions d'affilée par adresse : on fait comme si le temps avait passé
  const p6 = await creerParticipant(nav, 6), p7 = await creerParticipant(nav, 7);
  const [r6, r7] = await Promise.all([envoiDirect(p6, 'participant-images'), envoiDirect(p7, 'participant-images')]);
  verif([r6, r7].filter(r => r.ok).length === 1 && [r6, r7].filter(r => r.plein).length === 1, 'un seul des deux l’a');
  verif(presentes() === 4, 'jamais plus de 4');

  const log = fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').split('\n').filter(l => /Fatal|Warning|Notice|Deprecated/.test(l)).join('\n') : '';
  verif(log === '', 'aucune erreur PHP' + (log ? ' :\n' + log : ''));
  await nav.close(); php.kill();
  console.log(`\n${ok} bon${ok > 1 ? 's' : ''}, ${ko} raté${ko > 1 ? 's' : ''}`);
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); php.kill(); process.exit(1); });
