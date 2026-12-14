// Apé'RAW · essai du calendrier des publications Insta, dans l'espace du bureau (téléphone simulé).
// Le remplissage tout seul (éditions et plan du workshop), le tableau de bord, « qui » et le statut,
// l'ajout, la modification, le retrait (qui ne revient pas), une date d'apéro qui change.
//   python3 source/build.py && node outils/essai-publications.js
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const fs = require('fs'), path = require('path');

const SITE = path.join(__dirname, '..', 'site');
const T = fs.mkdtempSync(path.join(require('os').tmpdir(), 'aperaw-publi-')), DONNEES = path.join(T, 'donnees'), LOG = path.join(T, 'php.log');
fs.mkdirSync(DONNEES);
fs.writeFileSync(path.join(DONNEES, 'premiere-fois.txt'), 'cle-essai-tres-longue-123456');
const PORT = 8897, BASE = `http://127.0.0.1:${PORT}`;
const php = spawn('php', ['-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${LOG}`, '-S', `127.0.0.1:${PORT}`, '-t', SITE],
  { env: { ...process.env, APERAW_DONNEES: DONNEES, APERAW_JOURNAL_MAILS: path.join(T, 'mails.txt'), APERAW_SITE: BASE, APERAW_AUJOURDHUI: '2026-12-14' }, stdio: 'ignore' });

const attendre = ms => new Promise(r => setTimeout(r, ms));
const donnees = () => JSON.parse(fs.readFileSync(path.join(DONNEES, 'publications.json'), 'utf8'));
const une = id => donnees().liste.find(p => p.id === id);
let ok = 0, ko = 0;
function verif(cond, quoi) { console.log((cond ? '  ✓ ' : '  ✗ ') + quoi); cond ? ok++ : ko++; }

(async () => {
  await attendre(800);
  const nav = await chromium.launch();
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  const ligne = titre => page.locator('.ligne-carte', { hasText: titre }).first();

  await page.goto(`${BASE}/espace/?cle=cle-essai-tres-longue-123456`);
  await page.fill('#prenom', 'Thomas'); await page.fill('#nom', 'Essai'); await page.fill('#email', 'thomas@exemple.fr');
  await page.fill('#mdp', 'motdepasse-essai'); await page.fill('#mdp2', 'motdepasse-essai');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);

  console.log('== Le tableau de bord');
  await page.goto(`${BASE}/espace/?p=bureau`);
  const panneau = page.locator('#publications');
  verif(await panneau.locator('h2', { hasText: 'Cette semaine sur Insta' }).count() === 1, 'le panneau « Cette semaine sur Insta » est là');
  const semaine = await panneau.locator('.ligne-carte .nom').allInnerTexts();
  verif(semaine.length === 3, `3 publications dans les 7 jours (${semaine.length})`);
  verif(semaine.some(t => t.includes('Le premier workshop Apé’RAW')), 'dont l’annonce du workshop le 16 décembre');
  verif(await page.locator('.barre a[href="?p=publications"]').count() === 1, 'le menu du bureau a « Publications Insta »');

  console.log('== La page, remplie toute seule');
  await page.goto(`${BASE}/espace/?p=publications`);
  const d = donnees();
  const ed = d.liste.filter(p => p.edition), ws = d.liste.filter(p => p.id.startsWith('ws-'));
  verif(ws.length === 17, `le plan du workshop est posé (${ws.length} publications)`);
  verif(ed.length === 15, `trois éditions × cinq publications (${ed.length}) : janvier, février, mars ; décembre est passé`);
  const annonce = une('ed-apero-2027-01-annonce');
  verif(annonce && annonce.date === '2027-01-06' && annonce.qui === 'Quentin', 'la date de l’apéro du 13 janvier sort le 6, par Quentin');
  verif(une('ed-apero-2027-01-recap').date === '2027-01-15' && une('ed-apero-2027-01-milieu').date === '2027-01-27', 'le récap le 15, la charte ou les coulisses le 27');
  verif(!d.liste.some(p => p.id.includes('apero-2027-04')), 'l’apéro d’avril (à plus de 100 jours) n’est pas encore là');
  const mois = await page.locator('.panneau h2').allTextContents();
  verif(['Décembre 2026', 'Janvier 2027', 'Février 2027', 'Mars 2027'].every(m => mois.some(t => t.startsWith(m))), 'rangé par mois, de décembre à mars');
  verif(await ligne('Le premier workshop Apé’RAW').locator('.tag', { hasText: 'Workshop' }).count() === 1, 'chaque ligne dit le sujet et le format');
  verif((await ligne('Le premier workshop Apé’RAW').innerText()).includes('post collaboratif'), 'l’idée est écrite sous le titre');

  console.log('== Qui, et où on en est');
  await Promise.all([page.waitForNavigation(), ligne('Relayer les stories d’Eliya').locator('select').selectOption('Thomas')]);
  verif(une('ws-relais').qui === 'Thomas', 'changer « qui » enregistre tout de suite');
  await Promise.all([page.waitForNavigation(), ligne('Le premier workshop Apé’RAW').locator('button', { hasText: 'Prêt' }).click()]);
  verif(une('ws-annonce').statut === 'pret', '« Prêt » passe la publication en prêt');
  await Promise.all([page.waitForNavigation(), ligne('Le premier workshop Apé’RAW').locator('button', { hasText: 'Publié' }).click()]);
  verif(une('ws-annonce').statut === 'publie', 'puis « Publié »');
  verif(await page.locator('.bandeau', { hasText: 'C’est enregistré' }).count() === 1, 'avec un message');
  await page.goto(`${BASE}/espace/?p=bureau`);
  verif(!(await page.locator('#publications').innerText()).includes('Le premier workshop'), 'une fois publiée, elle quitte le tableau de bord');

  console.log('== Ajouter, modifier, retirer');
  await page.goto(`${BASE}/espace/?p=publication`);
  await page.fill('#date', '2026-12-10'); await page.selectOption('#format', 'reel'); await page.selectOption('#sujet', 'coulisses');
  await page.fill('#titre', 'Les coulisses de la RAW’clette'); await page.fill('#idee', 'Le montage des tirages.');
  await page.selectOption('#qui', 'Quentin');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Enregistrer")')]);
  const ajout = donnees().liste.find(p => p.titre === 'Les coulisses de la RAW’clette');
  verif(ajout && ajout.format === 'reel' && ajout.qui === 'Quentin' && ajout.statut === 'a-faire', 'une publication ajoutée à la main');
  verif(await page.locator('.panneau h2.en-retard', { hasText: 'En retard · 1' }).count() === 1, 'passée sans être publiée : elle est « en retard »');
  verif((await page.locator('.barre a[href="?p=publications"] .pastille').textContent()) === '1', 'et le menu le signale');
  await page.goto(`${BASE}/espace/?p=publication&id=${ajout.id}`);
  await page.fill('#titre', 'Les coulisses de la RAW’clette, en vrai'); await page.selectOption('#statut', 'publie');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Enregistrer")')]);
  verif(une(ajout.id).titre.endsWith('en vrai') && une(ajout.id).statut === 'publie', 'modifiée');
  verif(await page.locator('h2.en-retard').count() === 0, 'publiée, plus rien en retard');
  await page.goto(`${BASE}/espace/?p=publication&id=ed-apero-2027-02-milieu`);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Retirer cette publication")')]);
  await page.goto(`${BASE}/espace/?p=publications`);
  verif(!une('ed-apero-2027-02-milieu') && donnees().retires.includes('ed-apero-2027-02-milieu'), 'une publication d’édition retirée ne revient pas');
  await page.goto(`${BASE}/espace/?p=publication&id=nexiste-pas`);
  verif(page.url().includes('ok=introuvable'), 'un lien vers une publication disparue renvoie à la liste');

  console.log('== Une date d’apéro qui change');
  await Promise.all([page.waitForNavigation(), ligne('C’est demain').locator('button', { hasText: 'Prêt' }).click()]);
  const dates = JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'source', 'dates-depart.json'), 'utf8'));
  dates.dates.find(e => e.id === 'apero-2027-01').date = '2027-01-20';
  fs.writeFileSync(path.join(DONNEES, 'dates.json'), JSON.stringify(dates));
  await page.goto(`${BASE}/espace/?p=publications`);
  verif(une('ed-apero-2027-01-annonce').date === '2027-01-13' && une('ed-apero-2027-01-annonce').titre.includes('20 janvier'), 'l’annonce pas commencée suit la nouvelle date');
  verif(une('ed-apero-2027-01-veille').date === '2027-01-12', 'celle déjà prête garde sa date (au bureau de la déplacer)');
  verif(une('ws-annonce').statut === 'publie' && une('ws-relais').qui === 'Thomas', 'le reste n’a pas bougé');

  console.log('== Sans être du bureau');
  const ctx2 = await nav.newContext();
  const p2 = await ctx2.newPage();
  const r = await p2.request.post(`${BASE}/espace/`, { form: { action: 'publication-maj', id: 'ws-eliya', statut: 'publie' }, maxRedirects: 0 });
  verif(r.status() >= 300 && r.status() < 400 && une('ws-eliya').statut === 'a-faire', 'une action sans session ne change rien');

  const log = fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').trim() : '';
  verif(log === '', 'aucune erreur PHP' + (log ? ' :\n' + log : ''));
  await nav.close(); php.kill();
  console.log(`\n${ok} bon${ok > 1 ? 's' : ''}, ${ko} raté${ko > 1 ? 's' : ''}`);
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); php.kill(); process.exit(1); });
