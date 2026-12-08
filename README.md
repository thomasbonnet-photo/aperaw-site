# Le site d’Apé’RAW · aperawangers.fr

Le site de l’association Apé’RAW – Brasseur de rencontres, l’apéro des passionnés d’image à Angers.

## Comment c’est rangé

- `site/` : le site tel qu’il est en ligne. C’est ce dossier que le serveur (o2switch) affiche.
- `source/pages/` : le texte de chaque page. **C’est ici qu’on modifie.**
- `source/build.py` : fabrique `site/` à partir des pages (menu, pied de page, photos, polices).
- `source/photos-originales/` : les photos d’origine. Le script en fait des versions légères (`.webp`).
- `source/envoi.php` : les formulaires (rejoindre, contact, lettre du mois). Chaque envoi part par mail à aperawangers@gmail.com ; rien n’est gardé sur le serveur.

## Modifier le site

1. Changer le texte dans `source/pages/<page>.html` (ou les réglages en haut de `source/build.py` : lien WhatsApp, e-mail…).
2. Lancer `python3 source/build.py` (il faut Python 3 et Pillow).
3. Enregistrer et envoyer sur GitHub. Le serveur récupère la nouvelle version.

Pour regarder sans serveur : `python3 source/build.py --apercu`, puis ouvrir `apercu/index.html`.

## Mise en ligne chez o2switch

- Le dépôt est cloné dans le cPanel (« Git Version Control »).
- Le domaine aperawangers.fr pointe sur le dossier `site/` du dépôt.
- Pour publier une nouvelle version : « Update from Remote » dans le cPanel, ou automatiquement par une tâche cron (`git pull`).
- Quand le certificat SSL est en place, activer la redirection https dans `source/build.py` (bloc HTACCESS) et relancer la fabrication.

## À compléter

- Le lien d’invitation du groupe WhatsApp (`WHATSAPP` dans `source/build.py`).
- Le tarif et le nombre de places du workshop d’Eliya (page Agenda).
- Les crédits des photographes (galerie).
- Le lien HelloAsso, une fois l’association déclarée (page Adhérer).
