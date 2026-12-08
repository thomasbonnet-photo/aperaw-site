<?php require __DIR__ . '/_agenda.php'; ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Agenda · Apé’RAW</title>
<meta name="description" content="Les prochains apéros, petits formats et workshops d’Apé’RAW à Angers.">
<link rel="canonical" href="https://aperawangers.fr/agenda">
<meta name="theme-color" content="#141312">
<meta property="og:type" content="website">
<meta property="og:locale" content="fr_FR">
<meta property="og:site_name" content="Apé’RAW">
<meta property="og:title" content="Agenda · Apé’RAW">
<meta property="og:description" content="Les prochains apéros, petits formats et workshops d’Apé’RAW à Angers.">
<meta property="og:url" content="https://aperawangers.fr/agenda">
<meta property="og:image" content="https://aperawangers.fr/photos/partage.jpg">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/polices/anton-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/site.css">
<script src="/site.js" defer></script>
</head>
<body>
<a class="aller-au-contenu" href="#contenu">Aller au contenu</a>
<header class="menu">
<nav aria-label="Menu principal">
<a href="/" class="logo" aria-label="Apé’RAW, retour à l’accueil"><span>APÉ’RAW</span><span class="coin c1" aria-hidden="true"></span><span class="coin c2" aria-hidden="true"></span><span class="coin c3" aria-hidden="true"></span><span class="coin c4" aria-hidden="true"></span></a>
<button type="button" class="menu-bouton" aria-expanded="false" aria-controls="menu-liens">Menu</button>
<div class="menu-liens" id="menu-liens">
<a class="lien" href="/esprit">L’esprit</a>
<a class="lien" href="/premiere-fois">Ta première fois</a>
<a class="lien" href="/agenda" aria-current="page">Agenda</a>
<a class="lien" href="/galerie">Galerie</a>
<a class="lien" href="/adherer">Adhérer</a>
<span class="menu-boutons"><a href="/espace/" class="bouton-espace">Espace membre</a><a href="/rejoindre" class="bouton-rejoindre">Rejoindre</a></span>
</div>
</nav>
</header>
<main id="contenu">
<section>
<div style="max-width: 1200px; margin: 0 auto; padding: 96px 32px 40px; box-sizing: border-box; display: flex; flex-direction: column; gap: 24px">
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 15px; font-weight: 500; letter-spacing: 4px; text-transform: uppercase; color: #A39E96">Agenda · <?= agenda_annee() ?></p>
<h1 style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-weight: 400; font-size: clamp(48px, 6.4vw, 96px); line-height: 0.98; text-transform: uppercase">Les prochains rendez-vous</h1>
<p style="margin: 0; max-width: 720px; font-size: 20px; color: #C9C4BB">L’apéro, c’est le 2<sup>e</sup> mercredi du mois, gratuit et sans inscription. Les petits formats et les workshops, c’est en petit comité, sur réservation.</p>
<div role="group" aria-label="Filtrer les rendez-vous" style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px">

<button type="button" class="filtre" data-filtre="tout" aria-pressed="true" style="min-height: 44px; padding: 8px 18px; background: #EFECE6; color: #141312; border: 2px solid #EFECE6; font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; cursor: pointer">Tout</button>

<button type="button" class="filtre" data-filtre="apero" aria-pressed="false" style="min-height: 44px; padding: 8px 18px; background: transparent; color: #EFECE6; border: 2px solid #4A4642; font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; cursor: pointer">Les apéros</button>

<button type="button" class="filtre" data-filtre="petit" aria-pressed="false" style="min-height: 44px; padding: 8px 18px; background: transparent; color: #EFECE6; border: 2px solid #4A4642; font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; cursor: pointer">Petits formats</button>

<button type="button" class="filtre" data-filtre="workshop" aria-pressed="false" style="min-height: 44px; padding: 8px 18px; background: transparent; color: #EFECE6; border: 2px solid #4A4642; font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; cursor: pointer">Workshops</button>

</div>
</div>
</section>

<section>
<div style="max-width: 1200px; margin: 0 auto; padding: 0 32px 96px; box-sizing: border-box; display: flex; flex-direction: column">

<?= agenda_articles_html() ?>

<p style="margin: 32px 0 0; font-family: 'Caveat', cursive; font-weight: 700; font-size: 34px; color: #C6E03A; transform: rotate(-2deg); align-self: flex-start">toutes les dates arrivent aussi sur le WhatsApp</p>
</div>
</section>
</main>
<footer class="pied">
<div class="haut">
<div class="col large">
<a href="/" class="logo" aria-label="Apé’RAW, retour à l’accueil" style="align-self: flex-start"><span>APÉ’RAW</span><span class="coin c1" aria-hidden="true"></span><span class="coin c2" aria-hidden="true"></span><span class="coin c3" aria-hidden="true"></span><span class="coin c4" aria-hidden="true"></span></a>
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: #A39E96">Brasseur de rencontres</p>
<p style="margin: 0; color: #C9C4BB">Le 2<sup>e</sup> mercredi du mois, 19 h 30<br>WeForge, 25 rue Lenepveu, Angers</p>
<p style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-size: 22px; text-transform: uppercase">Rencontrer. Partager. <span style="color: #C6E03A">Grandir.</span></p>
</div>
<nav class="col" aria-label="Le site">
<p class="titre">Le site</p>
<a href="/esprit">L’esprit et la charte</a>
<a href="/premiere-fois">Ta première fois</a>
<a href="/agenda">Agenda</a>
<a href="/galerie">Galerie</a>
</nav>
<nav class="col" aria-label="L’asso">
<p class="titre">L’asso</p>
<a href="/adherer">Adhérer</a>
<a href="/rejoindre">Rejoindre le WhatsApp</a>
<a href="/contact">Contact et FAQ</a>
<a href="/espace/">Espace membre</a>
</nav>
<div class="col large" style="gap: 12px">
<p class="titre" style="margin: 0">La lettre du mois</p>
<form method="post" action="/envoi.php" style="display: flex; flex-direction: column; gap: 8px; margin: 0">
<input type="hidden" name="type" value="lettre"><input type="hidden" name="t" value="">
<p class="piege" aria-hidden="true"><label>Ne pas remplir <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></p>
<label for="lettre" style="color: #C9C4BB">Les dates du mois, une fois par mois. Rien d’autre.</label>
<div style="display: flex; flex-wrap: wrap; gap: 8px">
<input id="lettre" name="email" type="email" required placeholder="ton@email.fr" autocomplete="email">
<button type="submit">Je m’inscris</button>
</div>
</form>
<p style="margin: 8px 0 0; color: #C9C4BB">Instagram : <a href="https://www.instagram.com/aperawangers/" style="color: #EFECE6">@aperawangers</a><br><a href="mailto:contact@aperawangers.fr" style="color: #EFECE6">contact@aperawangers.fr</a></p>
</div>
</div>
<div class="bas">
<p>Apé’RAW · association loi 1901 · Angers</p>
<p><a href="/esprit#charte">La charte</a> · <a href="/mentions-legales">Mentions légales</a> · <a href="/mentions-legales#donnees">Tes données</a></p>
</div>
</footer>
</body>
</html>
