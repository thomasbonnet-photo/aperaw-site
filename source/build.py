"""Fabrique le site Apé'RAW.

    python3 source/build.py            -> le site en ligne, dans site/
    python3 source/build.py --apercu   -> une copie à ouvrir sans serveur, dans apercu/

On modifie les textes dans source/pages/, puis on relance ce script.
"""
import json, os, re, shutil, subprocess, sys
from PIL import Image

# ------------------------------------------------------------------ réglages
SITE = 'https://aperawangers.fr'
WHATSAPP = 'https://chat.whatsapp.com/GCpqntLWd5C5Kh5hYCU9Ll'  # lien d'invitation du groupe
INSTAGRAM = 'https://www.instagram.com/aperawangers/'
EMAIL = 'contact@aperawangers.fr'

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SOURCE = os.path.join(RACINE, 'source')
APERCU = '--apercu' in sys.argv
SORTIE = os.path.join(RACINE, 'apercu' if APERCU else 'site')

# page, titre, description, entrée du menu, indexée par Google
PAGES = [
    ('index', 'Apé’RAW · L’apéro des passionnés d’image à Angers',
     'Le 2e mercredi du mois à WeForge, Angers : photographes et vidéastes, amateurs comme pros, se retrouvent pour partager sans filtre. Gratuit et ouvert à tous.', 'accueil', True),
    ('esprit', 'L’esprit et la charte · Apé’RAW',
     'Apé’RAW remplace la concurrence par l’entraide, et le paraître par le vrai. La charte en huit principes.', 'esprit', True),
    ('premiere-fois', 'Ta première fois · Apé’RAW',
     'Il n’y a pas de niveau. Comment se passe un apéro Apé’RAW à WeForge, Angers : l’accueil, le tour de table, le partage d’images.', 'premiere-fois', True),
    ('agenda', 'Agenda · Apé’RAW',
     'Les prochains apéros, petits formats et workshops d’Apé’RAW à Angers.', 'agenda', True),
    ('galerie', 'Galerie · Apé’RAW',
     'Nos soirées, sans filtre : la planche contact des apéros Apé’RAW.', 'galerie', True),
    ('adherer', 'Adhérer · Apé’RAW',
     'L’apéro reste gratuit. L’adhésion, 15 € par an, fait vivre l’asso et donne quelques bonus.', 'adherer', True),
    ('rejoindre', 'Rejoindre le groupe WhatsApp · Apé’RAW',
     'Les dates, les petits formats, les coups de main entre membres : tout passe par le groupe WhatsApp.', 'rejoindre', True),
    ('contact', 'Contact et FAQ · Apé’RAW',
     'Une question sur Apé’RAW ? Les réponses aux questions fréquentes, et un formulaire pour nous écrire.', 'contact', True),
    ('mentions-legales', 'Mentions légales et données · Apé’RAW',
     'Mentions légales du site Apé’RAW et ce que deviennent tes données.', '', True),
    ('bienvenue', 'Bienvenue · Apé’RAW', 'Merci, c’est noté.', '', False),
    ('merci', 'Merci · Apé’RAW', 'Bien reçu.', '', False),
    ('404', 'Page introuvable · Apé’RAW', 'Cette page n’existe pas.', '', False),
]

MENU = [('esprit', 'L’esprit'), ('premiere-fois', 'Ta première fois'), ('agenda', 'Agenda'),
        ('galerie', 'Galerie'), ('adherer', 'Adhérer')]


def lien(page):
    if APERCU:
        return 'index.html' if page == 'accueil' else page + '.html'
    return '/' if page == 'accueil' else '/' + page


def envoi(type_):
    if APERCU:  # pas de PHP dans l'aperçu : on va directement à la page de remerciement
        return lien('bienvenue' if type_ == 'rejoindre' else 'merci')
    return '/envoi.php'


def racine(chemin):
    return chemin if APERCU else '/' + chemin


def menu(actif):
    liens = '\n'.join(
        f'<a class="lien" href="{lien(p)}"{" aria-current=\"page\"" if p == actif else ""}>{t}</a>'
        for p, t in MENU)
    return f'''<header class="menu">
<nav aria-label="Menu principal">
<a href="{lien('accueil')}" class="logo" aria-label="Apé’RAW, retour à l’accueil"><span>APÉ’RAW</span><span class="coin c1" aria-hidden="true"></span><span class="coin c2" aria-hidden="true"></span><span class="coin c3" aria-hidden="true"></span><span class="coin c4" aria-hidden="true"></span></a>
<button type="button" class="menu-bouton" aria-expanded="false" aria-controls="menu-liens">Menu</button>
<div class="menu-liens" id="menu-liens">
{liens}
<a href="{lien('rejoindre')}" class="bouton-rejoindre">Rejoindre</a>
</div>
</nav>
</header>'''


def pied():
    methode = 'get' if APERCU else 'post'
    return f'''<footer class="pied">
<div class="haut">
<div class="col large">
<a href="{lien('accueil')}" class="logo" aria-label="Apé’RAW, retour à l’accueil" style="align-self: flex-start"><span>APÉ’RAW</span><span class="coin c1" aria-hidden="true"></span><span class="coin c2" aria-hidden="true"></span><span class="coin c3" aria-hidden="true"></span><span class="coin c4" aria-hidden="true"></span></a>
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: #A39E96">Brasseur de rencontres</p>
<p style="margin: 0; color: #C9C4BB">Le 2<sup>e</sup> mercredi du mois, 19 h 30<br>WeForge, 25 rue Lenepveu, Angers</p>
<p style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-size: 22px; text-transform: uppercase">Rencontrer. Partager. <span style="color: #C6E03A">Grandir.</span></p>
</div>
<nav class="col" aria-label="Le site">
<p class="titre">Le site</p>
<a href="{lien('esprit')}">L’esprit et la charte</a>
<a href="{lien('premiere-fois')}">Ta première fois</a>
<a href="{lien('agenda')}">Agenda</a>
<a href="{lien('galerie')}">Galerie</a>
</nav>
<nav class="col" aria-label="L’asso">
<p class="titre">L’asso</p>
<a href="{lien('adherer')}">Adhérer</a>
<a href="{lien('rejoindre')}">Rejoindre le WhatsApp</a>
<a href="{lien('contact')}">Contact et FAQ</a>
<a href="{racine('espace/')}">Espace membre</a>
<a href="{racine('espace/')}?p=participer">Envoyer tes images</a>
</nav>
<div class="col large" style="gap: 12px">
<p class="titre" style="margin: 0">La lettre du mois</p>
<form method="{methode}" action="{envoi('lettre')}" style="display: flex; flex-direction: column; gap: 8px; margin: 0">
<input type="hidden" name="type" value="lettre"><input type="hidden" name="t" value="">
<p class="piege" aria-hidden="true"><label>Ne pas remplir <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></p>
<label for="lettre" style="color: #C9C4BB">Les dates du mois, une fois par mois. Rien d’autre.</label>
<div style="display: flex; flex-wrap: wrap; gap: 8px">
<input id="lettre" name="email" type="email" required placeholder="ton@email.fr" autocomplete="email">
<button type="submit">Je m’inscris</button>
</div>
</form>
<p style="margin: 8px 0 0; color: #C9C4BB">Instagram : <a href="{INSTAGRAM}" style="color: #EFECE6">@aperawangers</a><br><a href="mailto:{EMAIL}" style="color: #EFECE6">{EMAIL}</a></p>
</div>
</div>
<div class="bas">
<p>Apé’RAW · association loi 1901 · Angers</p>
<p><a href="{lien('esprit')}#charte">La charte</a> · <a href="{lien('mentions-legales')}">Mentions légales</a> · <a href="{lien('mentions-legales')}#donnees">Tes données</a></p>
</div>
</footer>'''


# Pages dont une partie vient des dates saisies dans l'espace du bureau (/espace) :
# elles deviennent des pages PHP sur le serveur ; l'aperçu en garde une photo.
PAGES_PHP = {'index', 'agenda'}


def page_html(nom, titre, description, actif, indexee):
    corps = open(os.path.join(SOURCE, 'pages', nom + '.html'), encoding='utf-8').read()
    if nom == 'bienvenue':
        if WHATSAPP:
            bloc = (f'<p>Voici le lien du groupe WhatsApp. Un admin valide ensuite ton entrée.</p>\n'
                    f'<p style="margin-top: 24px"><a href="{WHATSAPP}" class="gros-bouton">Ouvrir le groupe WhatsApp</a></p>')
        else:
            bloc = '<p>Le bureau t’envoie le lien du groupe WhatsApp très vite, par le moyen que tu as indiqué. Un admin valide ensuite ton entrée.</p>'
        corps = corps.replace('{{whatsapp}}', bloc)
    corps = re.sub(r'\{\{lien:([\w-]+)\}\}', lambda m: lien(m.group(1)), corps)
    corps = corps.replace('{{espace}}', racine('espace/'))
    corps = re.sub(r'\{\{envoi:(\w+)\}\}', lambda m: envoi(m.group(1)), corps)
    if APERCU:
        corps = corps.replace('method="post"', 'method="get"')
    else:
        corps = corps.replace('"photos/', '"/photos/').replace(', photos/', ', /photos/')
    url = SITE + ('/' if nom == 'index' else '/' + nom)
    robots = '' if indexee else '\n<meta name="robots" content="noindex">'
    canon = f'\n<link rel="canonical" href="{url}">' if indexee else ''
    ld = ''
    if nom == 'index':
        ld = f"\n<?= agenda_jsonld('{SITE}') ?>"
    corps = (corps.replace('{{php:hero}}', '<?= agenda_hero_html() ?>')
                  .replace('{{php:agenda}}', '<?= agenda_articles_html() ?>')
                  .replace('{{php:annee}}', '<?= agenda_annee() ?>'))
    apercu = ' data-apercu' if APERCU else ''
    recherche = ('\n<meta name="claude:search" content="Aperçu du site de l’association Apé’RAW, l’apéro mensuel des passionnés d’image à Angers : '
                 'accueil, esprit et charte, agenda, galerie de photos, adhésion, groupe WhatsApp, contact. Site sombre, typographie Anton en capitales, touches de rouge et de vert acide.">') if APERCU else ''
    return f'''<!doctype html>
<html lang="fr"{apercu}>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{titre}</title>{recherche}
<meta name="description" content="{description}">{robots}{canon}
<meta name="theme-color" content="#141312">
<meta property="og:type" content="website">
<meta property="og:locale" content="fr_FR">
<meta property="og:site_name" content="Apé’RAW">
<meta property="og:title" content="{titre}">
<meta property="og:description" content="{description}">
<meta property="og:url" content="{url}">
<meta property="og:image" content="{SITE}/photos/partage.jpg">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="{racine('favicon.svg')}" type="image/svg+xml">
<link rel="preload" href="{racine('polices/anton-latin-400-normal.woff2')}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{racine('site.css')}">
<script src="{racine('site.js')}" defer></script>{ld}
</head>
<body>
<a class="aller-au-contenu" href="#contenu">Aller au contenu</a>
{menu(actif)}
<main id="contenu">
{corps}</main>
{pied()}
</body>
</html>
'''


def photos():
    dest = os.path.join(SORTIE, 'photos')
    os.makedirs(dest, exist_ok=True)
    origine = os.path.join(SOURCE, 'photos-originales')
    if not os.path.isdir(origine):  # pas d'originaux : on garde les photos déjà prêtes dans site/photos
        return
    for f in sorted(os.listdir(origine)):
        if not f.lower().endswith(('.jpg', '.jpeg', '.png')):
            continue
        nom = os.path.splitext(f)[0]
        im = Image.open(os.path.join(origine, f)).convert('RGB')
        for largeur, qualite in ((800, 76), (1600, 80)):
            cible = os.path.join(dest, f'{nom}-{largeur}.webp')
            if os.path.exists(cible) and os.path.getmtime(cible) > os.path.getmtime(os.path.join(origine, f)):
                continue
            copie = im.copy()
            copie.thumbnail((largeur, largeur * 2))
            copie.save(cible, 'WEBP', quality=qualite, method=6)
    # l'image de partage (réseaux sociaux), 1200 x 630
    im = Image.open(os.path.join(origine, 'groupe-tour-de-table-weforge.jpg')).convert('RGB')
    w, h = im.size
    hauteur = int(w * 630 / 1200)
    haut = max(0, (h - hauteur) // 2)
    im.crop((0, haut, w, haut + hauteur)).resize((1200, 630)).save(os.path.join(dest, 'partage.jpg'), 'JPEG', quality=82, optimize=True)


FAVICON = '''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#141312"/><path d="M6 18V6h12M46 6h12v12M58 46v12H46M18 58H6V46" fill="none" stroke="#E5484D" stroke-width="5"/><text x="32" y="44" font-family="Anton, Impact, sans-serif" font-size="34" text-anchor="middle" fill="#EFECE6">A</text></svg>
'''

HTACCESS = '''# Apé'RAW · réglages du serveur (o2switch)
Options -Indexes
DirectoryIndex index.php index.html
ErrorDocument 404 /404.html
AddDefaultCharset UTF-8
AddType image/webp .webp
AddType font/woff2 .woff2

RewriteEngine On

# Toujours en https, sans www (le certificat se renouvelle via /.well-known)
RewriteCond %{REQUEST_URI} !^/\\.well-known/
RewriteCond %{HTTPS} off [OR]
RewriteCond %{HTTP_HOST} ^www\\. [NC]
RewriteRule ^ https://aperawangers.fr%{REQUEST_URI} [L,R=301]

# Les fichiers de fabrication ne sont jamais servis
RewriteRule ^(\\.git|source|apercu|README)(/|$) - [R=404,L]
RewriteRule (^|/)(_[^/]*|dates-depart\\.json|\\.user\\.ini)$ - [R=404,L]

# Le lien court à donner aux participants
RewriteRule ^participer/?$ /espace/?p=participer [R=302,L]

# Le lien court à donner aux membres pour leurs photos de soirée
RewriteRule ^photos-soiree/?$ /espace/?p=photos-soiree [R=302,L]

# /agenda.html -> /agenda
RewriteCond %{THE_REQUEST} \\s/([^.?\\s]+)\\.html[\\s?]
RewriteRule ^ /%1 [R=301,L]

# /agenda -> agenda.php (pages qui lisent les dates du bureau)
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME}.php -f
RewriteRule ^(.+)$ $1.php [L]

# /esprit -> esprit.html
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME}.html -f
RewriteRule ^(.+)$ $1.html [L]

<IfModule mod_expires.c>
  ExpiresActive On
  ExpiresByType image/webp "access plus 1 year"
  ExpiresByType image/jpeg "access plus 1 year"
  ExpiresByType font/woff2 "access plus 1 year"
  ExpiresByType text/css "access plus 1 week"
  ExpiresByType application/javascript "access plus 1 week"
  ExpiresByType text/html "access plus 0 seconds"
</IfModule>

<IfModule mod_headers.c>
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set X-Frame-Options "SAMEORIGIN"
</IfModule>
'''


def main():
    os.makedirs(SORTIE, exist_ok=True)
    photos()
    if os.path.isdir(os.path.join(SOURCE, 'polices')):
        shutil.copytree(os.path.join(SOURCE, 'polices'), os.path.join(SORTIE, 'polices'), dirs_exist_ok=True)
    for f in ('site.css', 'site.js'):
        shutil.copy(os.path.join(SOURCE, f), SORTIE)
    open(os.path.join(SORTIE, 'favicon.svg'), 'w').write(FAVICON)
    for f in ('_agenda.php', '_journal.php', 'dates-depart.json'):
        shutil.copy(os.path.join(SOURCE, f), SORTIE)
    for nom, titre, description, actif, indexee in PAGES:
        html = page_html(nom, titre, description, actif, indexee)
        if nom not in PAGES_PHP:
            open(os.path.join(SORTIE, nom + '.html'), 'w', encoding='utf-8').write(html)
            continue
        if not APERCU:
            open(os.path.join(SORTIE, nom + '.php'), 'w', encoding='utf-8').write(
                "<?php require __DIR__ . '/_agenda.php'; ?>\n" + html)
            continue
        # Aperçu (sans serveur) : on fait tourner le PHP ici et on garde la page obtenue.
        tmp = os.path.join(SORTIE, '_apercu-' + nom + '.php')
        open(tmp, 'w', encoding='utf-8').write(
            "<?php define('AGENDA_APERCU', true); require __DIR__ . '/_agenda.php'; ?>\n" + html)
        rendu = subprocess.run(['php', tmp], capture_output=True, text=True, check=True).stdout
        os.remove(tmp)
        open(os.path.join(SORTIE, nom + '.html'), 'w', encoding='utf-8').write(rendu)
    if APERCU:
        for f in ('_agenda.php', '_journal.php', 'dates-depart.json'):
            os.remove(os.path.join(SORTIE, f))
    if not APERCU:
        shutil.copy(os.path.join(SOURCE, 'envoi.php'), SORTIE)
        shutil.copy(os.path.join(SOURCE, 'sante.php'), SORTIE)
        shutil.copytree(os.path.join(SOURCE, 'espace'), os.path.join(SORTIE, 'espace'), dirs_exist_ok=True)
        for ancien in ('index.html', 'agenda.html'):  # remplacés par les pages PHP
            if os.path.exists(os.path.join(SORTIE, ancien)):
                os.remove(os.path.join(SORTIE, ancien))
        open(os.path.join(SORTIE, '.htaccess'), 'w').write(HTACCESS)
        open(os.path.join(SORTIE, 'robots.txt'), 'w').write(f'User-agent: *\nAllow: /\nDisallow: /espace/\n\nSitemap: {SITE}/sitemap.xml\n')
        urls = ''.join(f'  <url><loc>{SITE}{"/" if n == "index" else "/" + n}</loc></url>\n'
                       for n, _, _, _, idx in PAGES if idx)
        open(os.path.join(SORTIE, 'sitemap.xml'), 'w').write(
            '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + urls + '</urlset>\n')
    print('Site fabriqué dans', SORTIE)


if __name__ == '__main__':
    main()
