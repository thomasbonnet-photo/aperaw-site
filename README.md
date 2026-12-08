# Le site d’Apé’RAW · aperawangers.fr

Le site de l’association Apé’RAW – Brasseur de rencontres, l’apéro des passionnés d’image à Angers.

## Comment c’est rangé

- `site/` : le site tel qu’il est en ligne. C’est ce dossier que le serveur (o2switch) affiche.
- `source/pages/` : le texte de chaque page. **C’est ici qu’on modifie.**
- `source/build.py` : fabrique `site/` à partir des pages (menu, pied de page, photos, polices).
- `source/photos-originales/` : les photos d’origine. Le script en fait des versions légères (`.webp`).
- `source/envoi.php` : les formulaires (rejoindre, contact, lettre du mois). Chaque envoi part par mail à aperawangers@gmail.com (l’adresse affichée, contact@aperawangers.fr, y est redirigée), avec une copie à Thomas (`COPIES`) ; rien n’est gardé sur le serveur.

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

## L’espace membre

- Adresse : https://aperawangers.fr/espace/ — chaque membre a son compte (adhérer = avoir un compte). Le bureau voit en plus sa partie « Bureau ».
- Chaque membre : accueil (prochain apéro et son numéro d’édition, adhésion), partage d’images de l’apéro (5 par personne, jusqu’à midi le jour même), rendez-vous et inscriptions, annuaire, profil avec photo.
- Le bureau : tableau de bord, membres (demandes à accepter ou refuser, invitations, récap des profils, correction de la présentation seulement), dates et éditions, images de l’apéro (diaporama plein écran, zip), écrire aux membres, réunions du bureau (alerte par mail au bureau), documents de l’asso.
- Les dates saisies s’affichent tout de suite sur la page Agenda et en haut de l’accueil ; une date passée disparaît toute seule. Sans date saisie, le site lit `source/dates-depart.json`, puis à défaut annonce le prochain 2e mercredi du mois.
- Les données sont hors du site, dans `/home/both7533/aperaw-donnees/` : `membres.json`, `dates.json`, `inscriptions.json`, `reglages.json` (clé secrète, repère des éditions), `reunions.json`, `documents.json` et `documents/`, `photos/`, `partages/` (effacés un mois après l’apéro), `envois.json`, `sauvegardes/`. Une mise à jour du site ne les touche pas.
- Le code : `source/_agenda.php` (dates), `source/espace/` : `_base.php` (données, connexion, images, mise en page), `_membre.php` (pages des membres), `_bureau.php` (pages du bureau), `index.php` (aiguillage et actions).
- Plus aucun compte du bureau (cas extrême) : créer `premiere-fois.txt` dans `aperaw-donnees` avec une longue clé, puis ouvrir https://aperawangers.fr/espace/?cle=LA-CLE. Un mot de passe oublié, lui, se refait avec « Mot de passe oublié ».
- Tester en local : `APERAW_DONNEES=/tmp/donnees APERAW_JOURNAL_MAILS=/tmp/mails.txt APERAW_SITE=http://127.0.0.1:8899 php -S 127.0.0.1:8899 -t site` après `python3 source/build.py`.

## À compléter

- Les crédits des photographes (galerie).
- Le numéro RNA dans les mentions légales, dès réception du récépissé.
- La fiche Google (Google Business Profile) d’Apé’RAW, une fois l’asso montée, pour le référencement.
- Le lien HelloAsso, une fois l’association déclarée (page Adhérer).
