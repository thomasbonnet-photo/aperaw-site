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
const php = spawn('php', ['-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${LOG}`, '-S', `127.0.0.1:${PORT}`, '-t', SITE, path.join(__dirname, 'routeur-essai.php')],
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

  console.log('== Le calendrier du mois, rempli tout seul');
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(`${BASE}/espace/?p=publications`);
  const d = donnees();
  const ed = d.liste.filter(p => p.edition), ws = d.liste.filter(p => p.id.startsWith('ws-'));
  verif(ws.length === 17, `le plan du workshop est posé (${ws.length} publications)`);
  verif(ed.length === 15, `trois éditions × cinq publications (${ed.length}) : janvier, février, mars ; décembre est passé`);
  const annonce = une('ed-apero-2027-01-annonce');
  verif(annonce && annonce.date === '2027-01-06' && annonce.qui === 'Quentin', 'la date de l’apéro du 13 janvier sort le 6, par Quentin');
  verif(une('ed-apero-2027-01-recap').date === '2027-01-15' && une('ed-apero-2027-01-milieu').date === '2027-01-27', 'le récap le 15, la charte ou les coulisses le 27');
  verif(d.liste.filter(p => p.qui === 'Quentin').length === 29, 'Quentin a presque tout (29 sur 32), Thomas trois');
  verif(!d.liste.some(p => p.id.includes('apero-2027-04')), 'l’apéro d’avril (à plus de 100 jours) n’est pas encore là');
  verif((await page.locator('.mois-tete h2').textContent()) === 'Décembre 2026', 'sans rien demander : le mois en cours');
  verif(await page.locator('.cal-grille .cal-jour').count() === 35, 'cinq semaines, du lundi 30 novembre au dimanche 3 janvier');
  verif(await page.locator('.cal-jour[data-date="2026-12-16"] .cal-publi.s-workshop').count() === 1, 'l’annonce du workshop est dans la case du 16, en couleur workshop');
  verif(await page.locator('.cal-jour[data-date="2026-12-14"].auj').count() === 1, 'aujourd’hui est marqué');
  verif((await page.locator('.cal-jour[data-date="2026-12-09"] .cal-note').textContent()).includes('RAW’clette'), 'les apéros sont notés dans leur case');
  verif(await page.locator('.alerte-publi').count() === 0, 'rien en retard');
  await Promise.all([page.waitForNavigation(), page.click('a[aria-label="Mois suivant"]')]);
  verif((await page.locator('.mois-tete h2').textContent()) === 'Janvier 2027', '› passe à janvier');
  verif((await page.locator('.cal-jour[data-date="2027-01-06"] .cal-publi').innerText()).includes('La date de l’apéro du mercredi 13 janvier'), 'la date de l’apéro, le 6');
  verif(await page.locator('.cal-jour[data-date="2027-01-13"] .cal-publi').count() === 2, 'le 13 : les stories du soir et les deux minutes sur le workshop');
  verif((await page.locator('.filtres a', { hasText: 'Toutes' }).innerText()).includes('13'), 'le filtre « Toutes » compte 13 publications en janvier');
  await page.screenshot({ path: path.join(T, 'janvier-ordinateur.png') });
  await Promise.all([page.waitForNavigation(), page.click('.filtres a.s-workshop')]);
  const wsJanv = await page.locator('.cal-jour:not(.hors) .cal-publi').count();
  verif(wsJanv === 8 && await page.locator('.cal-grille .cal-publi.s-edition').count() === 0, `filtre Workshop : seulement le workshop (${wsJanv})`);
  await Promise.all([page.waitForNavigation(), page.click('.filtres a:has-text("Thomas")')]);
  verif(await page.locator('.cal-jour:not(.hors) .cal-publi').count() === 2, 'filtre Thomas : ses deux publications de janvier');
  await page.goto(`${BASE}/espace/?p=publications&mois=2027-01`);
  await page.setViewportSize({ width: 390, height: 844 });
  verif(await page.locator('.cal-grille .cal-sem').first().isHidden() && await page.locator('.cal-jour.vide').first().isHidden(), 'sur téléphone : une liste des jours qui ont quelque chose');
  verif((await page.locator('.cal-jour[data-date="2027-01-06"] .cal-num').innerText()).startsWith('mer.'), 'avec le nom du jour');
  await page.screenshot({ path: path.join(T, 'janvier-telephone.png'), fullPage: true });

  console.log('== Qui, et où on en est (tableau de bord)');
  await page.goto(`${BASE}/espace/?p=bureau`);
  const ligneBord = titre => page.locator('#publications .ligne-carte', { hasText: titre }).first();
  await Promise.all([page.waitForNavigation(), ligneBord('Relayer les stories d’Eliya').locator('select').selectOption('Thomas')]);
  verif(une('ws-relais').qui === 'Thomas', 'changer « qui » enregistre tout de suite');
  await Promise.all([page.waitForNavigation(), ligneBord('Le premier workshop Apé’RAW').locator('button', { hasText: 'Prêt' }).click()]);
  verif(une('ws-annonce').statut === 'pret', '« Prêt » passe la publication en prêt');
  verif(page.url().includes('p=bureau'), 'et on reste sur le tableau de bord');
  await page.goto(`${BASE}/espace/?p=publications`);
  await Promise.all([page.waitForNavigation(), page.click('.cal-publi[data-id="ws-annonce"]')]);
  verif((await page.locator('h1').textContent()).includes('Le premier workshop'), 'une case ouvre la publication');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("C’est publié")')]);
  verif(une('ws-annonce').statut === 'publie' && page.url().includes('mois=2026-12'), '« C’est publié », retour au bon mois');
  verif(await page.locator('.cal-publi.st-publie[data-id="ws-annonce"]').count() === 1, 'la case est barrée');
  await page.goto(`${BASE}/espace/?p=bureau`);
  verif(!(await page.locator('#publications').innerText()).includes('Le premier workshop'), 'une fois publiée, elle quitte le tableau de bord');

  console.log('== Ajouter, modifier, retirer');
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(`${BASE}/espace/?p=publications`);
  await Promise.all([page.waitForNavigation(), page.click('.cal-jour[data-date="2026-12-10"] .cal-plus')]);
  verif((await page.inputValue('#date')) === '2026-12-10', 'le + d’une case ouvre le formulaire à cette date');
  await page.selectOption('#format', 'reel'); await page.selectOption('#sujet', 'coulisses');
  await page.fill('#titre', 'Les coulisses de la RAW’clette'); await page.fill('#idee', 'Le montage des tirages.');
  await page.selectOption('#qui', 'Quentin');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Enregistrer")')]);
  const ajout = donnees().liste.find(p => p.titre === 'Les coulisses de la RAW’clette');
  verif(ajout && ajout.format === 'reel' && ajout.qui === 'Quentin' && ajout.statut === 'a-faire', 'une publication ajoutée à la main');
  verif((await page.locator('.alerte-publi').innerText()).startsWith('1 publication en retard'), 'passée sans être publiée : elle est « en retard »');
  verif(await page.locator('.cal-publi.retard', { hasText: 'Les coulisses' }).count() === 1, 'et sa case le dit');
  verif((await page.locator('.barre a[href="?p=publications"] .pastille').textContent()) === '1', 'et le menu le signale');
  await page.goto(`${BASE}/espace/?p=publication&id=${ajout.id}`);
  await page.fill('#titre', 'Les coulisses de la RAW’clette, en vrai'); await page.selectOption('#statut', 'publie');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Enregistrer")')]);
  verif(une(ajout.id).titre.endsWith('en vrai') && une(ajout.id).statut === 'publie', 'modifiée');
  verif(await page.locator('.alerte-publi').count() === 0, 'publiée, plus rien en retard');
  await page.goto(`${BASE}/espace/?p=publication&id=ed-apero-2027-02-milieu`);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Retirer cette publication")')]);
  verif(page.url().includes('mois=2027-02'), 'après un retrait, retour au mois de la publication');
  await page.goto(`${BASE}/espace/?p=publications&mois=2027-02`);
  verif(!une('ed-apero-2027-02-milieu') && donnees().retires.includes('ed-apero-2027-02-milieu'), 'une publication d’édition retirée ne revient pas');
  await page.goto(`${BASE}/espace/?p=publication&id=nexiste-pas`);
  verif(page.url().includes('ok=introuvable'), 'un lien vers une publication disparue renvoie au calendrier');
  await page.goto(`${BASE}/espace/?p=publications&mois=n-importe-quoi`);
  verif((await page.locator('.mois-tete h2').textContent()) === 'Décembre 2026', 'un mois mal écrit retombe sur le mois en cours');

  console.log('== Une date d’apéro qui change');
  await page.goto(`${BASE}/espace/?p=publication&id=ed-apero-2027-01-veille`);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("Passer en prêt")')]);
  const dates = JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'source', 'dates-depart.json'), 'utf8'));
  dates.dates.find(e => e.id === 'apero-2027-01').date = '2027-01-20';
  fs.writeFileSync(path.join(DONNEES, 'dates.json'), JSON.stringify(dates));
  await page.goto(`${BASE}/espace/?p=publications&mois=2027-01`);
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
  console.log(`\n${ok} bon${ok > 1 ? 's' : ''}, ${ko} raté${ko > 1 ? 's' : ''} · captures dans ${T}`);
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); php.kill(); process.exit(1); });
