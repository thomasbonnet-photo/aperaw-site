# Le site d’Apé’RAW · aperawangers.fr

Le site de l’association Apé’RAW – Brasseur de rencontres, l’apéro des passionnés d’image à Angers.

## Comment c’est rangé

- `site/` : le site tel qu’il est en ligne. C’est ce dossier que le serveur (o2switch) affiche.
- `source/pages/` : le texte de chaque page. **C’est ici qu’on modifie.**
- `source/build.py` : fabrique `site/` à partir des pages (menu, pied de page, photos, polices).
- `source/photos-originales/` : les photos d’origine. Le script en fait des versions légères (`.webp`).
- `source/envoi.php` : les formulaires (rejoindre, contact, lettre du mois). Chaque envoi part par mail à aperawangers@gmail.com (l’adresse affichée, contact@aperawangers.fr, y est redirigée) ; rien n’est gardé sur le serveur.

## Modifier le site

1. Changer le texte dans `source/pages/<page>.html` (ou les réglages en haut de `source/build.py` : lien WhatsApp, e-mail…).
2. Lancer `python3 source/build.py` (il faut Python 3 et Pillow).
3. Enregistrer et envoyer sur GitHub. Le serveur récupère la nouvelle version.

Pour regarder sans serveur : `python3 source/build.py --apercu`, puis ouvrir `apercu/index.html`.

## Mise en ligne chez o2switch

- Le dépôt est cloné dans le cPanel (« Git Version Control ») dans `/home/both7533/aperaw-site`.
- Le fichier `.cpanel.yml` copie le dossier `site/` dans `public_html`, le dossier du domaine aperawangers.fr. Le reste du dépôt (source, photos d’origine) n’est jamais en ligne.
- Pour publier une nouvelle version : dans le cPanel, Git Version Control › Gérer › « Pull or Deploy » : « Update from Remote », puis « Deploy HEAD Commit ».
- Certificat SSL Let’s Encrypt installé dans le cPanel (renouvelé automatiquement par o2switch). Le site redirige toujours vers https://aperawangers.fr.

## À compléter

- Les crédits des photographes (galerie).
- Le numéro RNA dans les mentions légales, dès réception du récépissé.
- La fiche Google (Google Business Profile) d’Apé’RAW, une fois l’asso montée, pour le référencement.
- Le lien HelloAsso, une fois l’association déclarée (page Adhérer).
