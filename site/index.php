<?php require __DIR__ . '/_agenda.php'; ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Apé’RAW · L’apéro des passionnés d’image à Angers</title>
<meta name="description" content="Le 2e mercredi du mois à WeForge, Angers : photographes et vidéastes, amateurs comme pros, se retrouvent pour partager sans filtre. Gratuit et ouvert à tous.">
<link rel="canonical" href="https://aperawangers.fr/">
<meta name="theme-color" content="#141312">
<meta property="og:type" content="website">
<meta property="og:locale" content="fr_FR">
<meta property="og:site_name" content="Apé’RAW">
<meta property="og:title" content="Apé’RAW · L’apéro des passionnés d’image à Angers">
<meta property="og:description" content="Le 2e mercredi du mois à WeForge, Angers : photographes et vidéastes, amateurs comme pros, se retrouvent pour partager sans filtre. Gratuit et ouvert à tous.">
<meta property="og:url" content="https://aperawangers.fr/">
<meta property="og:image" content="https://aperawangers.fr/photos/partage.jpg">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/polices/anton-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/site.css">
<script src="/site.js" defer></script>
<?= agenda_jsonld('https://aperawangers.fr') ?>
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
<a class="lien" href="/agenda">Agenda</a>
<a class="lien" href="/galerie">Galerie</a>
<a class="lien" href="/adherer">Adhérer</a>
<span class="menu-boutons"><a href="/espace/" class="bouton-espace">Espace membre</a><a href="/rejoindre" class="bouton-rejoindre">Rejoindre</a></span>
</div>
</nav>
</header>
<main id="contenu">
<header class="hero" style="position: relative; height: min(760px, 92vh); min-height: 560px; overflow: hidden; background: #141312">
<img src="/photos/groupe-tour-de-table-weforge-800.webp" srcset="/photos/groupe-tour-de-table-weforge-800.webp 800w, /photos/groupe-tour-de-table-weforge-1600.webp 1600w" sizes="100vw" decoding="async" width="1600" height="1066" alt="Le groupe réuni pendant un Apé’RAW à WeForge" style="position: absolute; left: 0; top: 0; width: 100%; height: 100%; object-fit: cover">
<img src="/photos/groupe-eclate-de-rire-800.webp" srcset="/photos/groupe-eclate-de-rire-800.webp 800w, /photos/groupe-eclate-de-rire-1600.webp 1600w" sizes="100vw" decoding="async" width="1600" height="1066" alt="Un groupe éclate de rire" style="position: absolute; left: 0; top: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; animation: heroFade 24s infinite; animation-delay: 4s">
<img src="/photos/quatre-personnes-terrasse-800.webp" srcset="/photos/quatre-personnes-terrasse-800.webp 800w, /photos/quatre-personnes-terrasse-1600.webp 1600w" sizes="100vw" decoding="async" width="1600" height="1066" alt="Quatre personnes discutent en terrasse" style="position: absolute; left: 0; top: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; animation: heroFade 24s infinite; animation-delay: 10s">
<img src="/photos/tour-de-table-bar-plein-800.webp" srcset="/photos/tour-de-table-bar-plein-800.webp 800w, /photos/tour-de-table-bar-plein-1600.webp 1600w" sizes="100vw" decoding="async" width="1600" height="1066" alt="Le tour de table dans un bar plein" style="position: absolute; left: 0; top: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; animation: heroFade 24s infinite; animation-delay: 16s">
<div style="position: absolute; left: 0; top: 0; width: 100%; height: 100%; background: linear-gradient(180deg, rgba(20,19,18,0.55) 0%, rgba(20,19,18,0.25) 35%, rgba(20,19,18,0.92) 100%)"></div>
<div style="position: relative; max-width: 1200px; height: 100%; margin: 0 auto; padding: 0 32px 72px; box-sizing: border-box; display: flex; flex-direction: column; justify-content: flex-end; gap: 20px">
<?= agenda_hero_html() ?>
<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 16px 32px; margin-top: 12px">
<a href="/premiere-fois" style="display: inline-flex; align-items: center; min-height: 60px; box-sizing: border-box; padding: 16px 32px; background: #E5484D; color: #141312; font-family: 'Anton', Impact, sans-serif; font-size: 24px; letter-spacing: 1px; text-transform: uppercase; text-decoration: none">Viens à ta première fois →</a>
<a href="/agenda" style="display: inline-flex; align-items: center; min-height: 48px; font-family: 'IBM Plex Mono', monospace; font-size: 15px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: #EFECE6">Tout l’agenda</a>
<p style="margin: 0; font-family: 'Caveat', cursive; font-weight: 700; font-size: 36px; color: #C6E03A; transform: rotate(-3deg)">pro ou amateur, tu as ta place</p>
</div>
</div>
</header>

<section style="background: #EFECE6; color: #141312">
<div style="max-width: 1200px; margin: 0 auto; padding: 112px 32px; box-sizing: border-box; display: flex; flex-direction: column; gap: 28px">
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 15px; font-weight: 500; letter-spacing: 4px; text-transform: uppercase; color: #5E5A55">L’esprit, en une phrase</p>
<p style="margin: 0; max-width: 1000px; font-family: 'Anton', Impact, sans-serif; font-size: clamp(36px, 4.6vw, 64px); line-height: 1.05; text-transform: uppercase">Le rendez-vous des passionnés d’image, amateurs comme pros, qui viennent partager <span style="color: #C0392B">sans filtre</span> et grandir ensemble.</p>
<a href="/esprit" style="align-self: flex-start; display: inline-flex; align-items: center; min-height: 48px; font-family: 'IBM Plex Mono', monospace; font-size: 15px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase; color: #C0392B">L’esprit et la charte →</a>
</div>
</section>

<section style="background: #141312">
<div style="max-width: 1200px; margin: 0 auto; padding: 112px 32px; box-sizing: border-box; display: flex; flex-wrap: wrap; gap: 48px">
<div style="flex: 1 1 300px; display: flex; flex-direction: column; gap: 16px; border-top: 2px solid #4A4642; padding-top: 28px">
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 15px; letter-spacing: 3px; color: #E5484D">01</p>
<h2 style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-weight: 400; font-size: 64px; line-height: 1; text-transform: uppercase">Rencontrer.</h2>
<p style="margin: 0; color: #C9C4BB">Le 2<sup>e</sup> mercredi du mois, quelqu’un te présente à quelqu’un dès ton arrivée. Personne ne reste seul dans son coin.</p>
</div>
<div style="flex: 1 1 300px; display: flex; flex-direction: column; gap: 16px; border-top: 2px solid #4A4642; padding-top: 28px">
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 15px; letter-spacing: 3px; color: #E5484D">02</p>
<h2 style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-weight: 400; font-size: 64px; line-height: 1; text-transform: uppercase">Partager.</h2>
<p style="margin: 0; color: #C9C4BB">Tes images, tes astuces, tes galères. Tu montres ce que tu veux, et c’est toi qui choisis le niveau de retour.</p>
</div>
<div style="flex: 1 1 300px; display: flex; flex-direction: column; gap: 16px; border-top: 2px solid #4A4642; padding-top: 28px">
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 15px; letter-spacing: 3px; color: #E5484D">03</p>
<h2 style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-weight: 400; font-size: 64px; line-height: 1; text-transform: uppercase; color: #C6E03A">Grandir.</h2>
<p style="margin: 0; color: #C9C4BB">Sorties photo, lectures de portfolio, workshops : on progresse ensemble, sans classement.</p>
</div>
</div>
</section>

<section style="background: #141312; border-top: 2px solid #4A4642">
<div style="max-width: 1200px; margin: 0 auto; padding: 112px 32px; box-sizing: border-box; display: flex; flex-direction: column; gap: 40px">
<div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 16px">
<div style="display: flex; flex-direction: column; gap: 12px">
<p style="margin: 0; font-family: 'IBM Plex Mono', monospace; font-size: 15px; font-weight: 500; letter-spacing: 4px; text-transform: uppercase; color: #A39E96">La planche contact</p>
<h2 style="margin: 0; font-family: 'Anton', Impact, sans-serif; font-weight: 400; font-size: clamp(40px, 5vw, 72px); line-height: 1; text-transform: uppercase">De vraies soirées, de vraies photos</h2>
</div>
<a href="/galerie" style="display: inline-flex; align-items: center; min-height: 48px; font-family: 'IBM Plex Mono', monospace; font-size: 15px; font-weight: 500; letter-spacing: 3px; text-transform: uppercase">Toute la galerie →</a>
</div>
<div style="display: flex; flex-wrap: wrap; gap: 20px">
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>01A</span><span>+/</span></div><img src="/photos/deux-participantes-eclatent-de-rire-800.webp" srcset="/photos/deux-participantes-eclatent-de-rire-800.webp 800w, /photos/deux-participantes-eclatent-de-rire-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Deux participantes éclatent de rire" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px; position: relative"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>02A</span><span style="color: #E5484D">+/</span></div><img src="/photos/sortie-photo-en-groupe-800.webp" srcset="/photos/sortie-photo-en-groupe-800.webp 800w, /photos/sortie-photo-en-groupe-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Une sortie photo en groupe, en extérieur" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"><svg aria-hidden="true" viewBox="0 0 310 205" preserveAspectRatio="none" style="position: absolute; left: -7%; top: -10%; width: 114%; height: 120%; overflow: visible"><path d="M34,112 C22,52 112,14 196,22 C262,28 296,70 284,118 C272,168 196,190 128,184 C60,178 18,150 22,104 C26,62 84,30 150,26" fill="none" stroke="#E5484D" stroke-width="5" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>03A</span><span>+/</span></div><img src="/photos/toit-coucher-de-soleil-800.webp" srcset="/photos/toit-coucher-de-soleil-800.webp 800w, /photos/toit-coucher-de-soleil-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Un toit au coucher du soleil" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>04A</span><span>+/</span></div><img src="/photos/albums-photo-weforge-800.webp" srcset="/photos/albums-photo-weforge-800.webp 800w, /photos/albums-photo-weforge-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Des albums photo sur la table" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>05A</span><span>+/</span></div><img src="/photos/membres-lunettes-eclipse-800.webp" srcset="/photos/membres-lunettes-eclipse-800.webp 800w, /photos/membres-lunettes-eclipse-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Des membres avec des lunettes d’éclipse" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>06A</span><span>+/</span></div><img src="/photos/deux-participants-discussion-800.webp" srcset="/photos/deux-participants-discussion-800.webp 800w, /photos/deux-participants-discussion-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Deux participants en pleine discussion" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>07A</span><span>+/</span></div><img src="/photos/deux-personnes-sur-un-toit-800.webp" srcset="/photos/deux-personnes-sur-un-toit-800.webp 800w, /photos/deux-personnes-sur-un-toit-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Deux personnes sur un toit" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
<figure style="flex: 1 1 240px; margin: 0; background: #1B1A19; border: 2px solid #4A4642; padding: 8px 8px 10px; display: flex; flex-direction: column; gap: 6px"><div style="display: flex; justify-content: space-between; font-family: 'IBM Plex Mono', monospace; font-size: 13px; color: #A39E96"><span>08A</span><span>+/</span></div><img src="/photos/photographe-sourit-800.webp" srcset="/photos/photographe-sourit-800.webp 800w, /photos/photographe-sourit-1600.webp 1600w" sizes="(max-width: 700px) 100vw, 600px" loading="lazy" decoding="async" width="1600" height="1066" alt="Un photographe sourit" style="display: block; width: 100%; aspect-ratio: 3 / 2; object-fit: cover"></figure>
</div>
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
