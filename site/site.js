// Apé'RAW · petits comportements du site. Tout marche aussi sans JavaScript.
document.documentElement.classList.add('js');

document.addEventListener('DOMContentLoaded', function () {
  // Menu sur téléphone
  var menu = document.querySelector('.menu');
  var bouton = document.querySelector('.menu-bouton');
  if (menu && bouton) {
    bouton.addEventListener('click', function () {
      var ouvert = menu.classList.toggle('ouvert');
      bouton.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
    });
  }

  // Agenda : les filtres
  var filtres = document.querySelectorAll('.filtre');
  filtres.forEach(function (f) {
    f.addEventListener('click', function () {
      var choix = f.getAttribute('data-filtre');
      filtres.forEach(function (g) {
        var on = g === f;
        g.setAttribute('aria-pressed', on ? 'true' : 'false');
        g.style.background = on ? '#EFECE6' : 'transparent';
        g.style.color = on ? '#141312' : '#EFECE6';
        g.style.borderColor = on ? '#EFECE6' : '#4A4642';
      });
      document.querySelectorAll('article[data-cat]').forEach(function (a) {
        a.hidden = !(choix === 'tout' || a.getAttribute('data-cat') === choix);
      });
    });
  });

  // Galerie : une vignette remplace la grande vue
  var vue = document.getElementById('vue');
  var vueImg = document.getElementById('vue-img');
  if (vue && vueImg) {
    document.querySelectorAll('.vignette').forEach(function (v) {
      v.addEventListener('click', function (e) {
        e.preventDefault();
        var img = v.querySelector('img');
        vueImg.src = img.getAttribute('src').replace('-800.webp', '-1600.webp');
        vueImg.removeAttribute('srcset');
        var texte = v.getAttribute('aria-label').replace('Agrandir : ', '');
        vueImg.alt = texte;
        var spans = vue.querySelectorAll('figcaption span');
        if (spans[0]) spans[0].textContent = texte;
        var code = vue.querySelector('div span');
        if (code) code.textContent = v.getAttribute('data-code');
        document.querySelectorAll('.vignette').forEach(function (w) {
          w.style.borderColor = w === v ? '#E5484D' : '#4A4642';
        });
        vue.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
  }

  // Dans l'aperçu (sans serveur), les formulaires mènent directement à la page de remerciement
  if (document.documentElement.hasAttribute('data-apercu')) {
    document.querySelectorAll('form').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        window.location.href = f.getAttribute('action');
      });
    });
  }

  // Formulaires : on note l'heure d'ouverture (contre les robots)
  document.querySelectorAll('input[name="t"]').forEach(function (t) {
    t.value = String(Math.floor(Date.now() / 1000));
  });
});
