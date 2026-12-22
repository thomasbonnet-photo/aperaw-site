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
- Chaque membre : accueil (prochain apéro et son numéro d’édition, adhésion), partage d’images de l’apéro (5 par personne, ou une série de 20 avec un titre, jusqu’à midi le jour même), photos de soirée pour le Drive de l’asso (voir plus bas), rendez-vous et inscriptions, annuaire, profil avec photo.
- Le bureau : tableau de bord, membres (demandes à accepter ou refuser, invitations, récap des profils, correction de la présentation seulement), dates et éditions, images de l’apéro (diaporama plein écran, zip), écrire aux membres, réunions du bureau (alerte par mail au bureau), documents de l’asso.
- Les dates saisies s’affichent tout de suite sur la page Agenda et en haut de l’accueil ; une date passée disparaît toute seule. Sans date saisie, le site lit `source/dates-depart.json`, puis à défaut annonce le prochain 2e mercredi du mois.
- Les données sont hors du site, dans `/home/both7533/aperaw-donnees/` : `membres.json`, `dates.json`, `inscriptions.json`, `reglages.json` (clé secrète, repère des éditions), `reunions.json`, `documents.json` et `documents/`, `photos/`, `partages/` (effacés un mois après l’apéro), `envois.json`, `sauvegardes/`. Une mise à jour du site ne les touche pas.
- Le code : `source/_agenda.php` (dates), `source/espace/` : `_base.php` (données, connexion, images, mise en page), `_membre.php` (pages des membres), `_bureau.php` (pages du bureau), `index.php` (aiguillage et actions).
- Plus aucun compte du bureau (cas extrême) : créer `premiere-fois.txt` dans `aperaw-donnees` avec une longue clé, puis ouvrir https://aperawangers.fr/espace/?cle=LA-CLE. Un mot de passe oublié, lui, se refait avec « Mot de passe oublié ».
- Tester en local : `APERAW_DONNEES=/tmp/donnees APERAW_JOURNAL_MAILS=/tmp/mails.txt APERAW_SITE=http://127.0.0.1:8899 php -S 127.0.0.1:8899 -t site` après `python3 source/build.py`.
- Après connexion, on revient à la page demandée ; sinon le bureau arrive sur son tableau de bord. Sur téléphone, l'accueil du bureau a aussi les boutons « Tableau de bord » et « Images de l'apéro » (le menu y est replié).
- Le calendrier de l'asso (bureau › Calendrier de l'asso, et un résumé sur le tableau de bord) : la création, chaque mois (trésorerie, contrôle du site), chaque année (AG à l'apéro de décembre, comptes, convocation, déclarations), et ce qui ne vient que si besoin (subvention, buvette, statuts…). Chaque échéance se coche « Fait » (`aperaw-donnees/calendrier.json`) ; le menu compte celles en retard. La liste se modifie dans `source/espace/_calendrier.php`. Les mêmes rendez-vous sont dans l'agenda Google de Thomas.
- Les images partagées pour l’apéro sont gardées telles qu’envoyées : rien n’est réduit ni recompressé, c’est l’original qui passe à l’écran (JPG, PNG ou WebP, 40 Mo au plus chacune). Le navigateur les envoie une à la fois, avec l’avancement affiché et un message clair si la connexion coupe ; le serveur fait seulement une vignette de 600 px pour les listes. Le zip du bureau contient les originaux. Seule la photo de profil est réduite (un carré de 480 px).

## Les photos de soirée des membres

- Pour la com’ de l’asso : un membre a fait des photos pendant une soirée et les envoie au bureau, au lieu de WhatsApp. Le lien court à donner : https://aperawangers.fr/photos-soiree (ou `/espace/?p=photos-soiree` ; sans être connecté, on y revient après la connexion). Le menu des membres a « Photos de soirée », et l’accueil un bouton.
- Le membre choisit la soirée (les 8 dernières passées, la plus récente d’abord), dépose ses originaux tels quels (JPG, PNG ou WebP, 40 Mo au plus chacun, 300 par soirée, `SOIREE_MAX`) et coche l’accord : les photos servent à l’association, à sa communication notamment, toujours créditées à son nom, et les personnes reconnaissables sont d’accord. Le serveur refuse tout envoi sans l’accord.
- Les originaux partent dans le Drive par le même pont que ceux des participants (voir plus bas) : « Originaux envoyés via le site › Prénom Nom · Apé’RAW du 9 décembre 2026 ». Rien ne passe à l’écran, rien ne compte pour le tour de table.
- À la fin d’un envoi : un seul mail aux autres membres du bureau (qui envoie, combien, quelle soirée, le lien du Drive ; « Répondre » écrit au membre), et un « bien reçu » au membre. La page montre ses envois : « en route vers le Drive » ou « dans le Drive ».
- Chaque envoi est noté dans `aperaw-donnees/photos-soiree.json` (membre, soirée, nombre, date, texte de l’accord accepté).
- Un participant qui ouvre le lien est renvoyé vers son « Envoyer mes images », où il choisit déjà « mes photos d’une soirée ».
- Le code : `source/espace/_soiree.php`. L’essai : `node outils/essai-soiree.js`.

## L’espace participant

- Pour ceux qui envoient leurs images d’une soirée sans adhérer : https://aperawangers.fr/participer (ou `/espace/?p=participer`). Le compte s’ouvre tout de suite, après avoir accepté la charte et l’accord pour les images (montrées à l’écran et dans la communication, toujours créditées « Prénom Nom · @compte »). Un mail donne le lien pour choisir le mot de passe ; un compte jamais ouvert s’efface au bout d’un mois.
- Un participant a son accueil (le prochain apéro, les prochaines dates), « Envoyer mes images » et son profil (photo, nom, Instagram). Pas d’annuaire, pas de rendez-vous, rien sur le site. Dans `membres.json`, c’est le rôle `participant`.
- Ses images vont au prochain apéro dont le partage est ouvert (il ferme à midi le jour même ; après, c’est le suivant), comme celles des membres : 5 au plus, ou 20 s’il annonce une série, avec un titre. Elles passent dans « Images de l’apéro » et le diaporama, créditées. Il choisit ce qu’il montre : son travail, pour le tour de table (montré tel quel, effacé un mois après ; rien n’est gardé), ou ses photos d’une soirée Apé’RAW (les originaux partent au Drive et peuvent servir à la com’ de l’asso, créditées).
- Mails : « bien reçu » après chaque envoi, et un rappel deux jours avant chaque apéro (à partir de 9 h).
- Le tour de table : 4 personnes au plus présentent leur travail par apéro (`PRESENTATEURS_MAX`), membres et participants ensemble, dans l’ordre d’arrivée de leur première image. Les photos de soirée ne comptent pas. Quand c’est complet, la 5e personne le voit avant d’envoyer (un participant peut encore envoyer ses photos de soirée) ; retirer ses images libère sa place. La place est vérifiée sous verrou (`.places` dans le dossier de l’apéro). L’essai : `node outils/essai-places.js`.
- Le bureau : page « Participants » (la liste, « Passer en membre » quand quelqu’un clique « Je veux adhérer », « Fermer le compte », l’état du Drive).
- Le code : `source/espace/_participant.php`. L’essai : `node outils/essai-participant.js`.

### Les originaux dans le Drive

- Pour les photos de soirée seulement, une copie de l’original attend dans `aperaw-donnees/originaux/` (liste : `originaux.json`), puis part dans le Drive de l’asso : « Apé’RAW Photo › Originaux envoyés via le site › Prénom Nom · Apé’RAW du 13 janvier 2027 ». Le serveur garde sa copie 30 jours après l’envoi (`ORIGINAL_GARDE_JOURS`), pour la page « Photos reçues » du bureau (`source/espace/_recues.php` : aperçus, une photo ou tout en zip, coupé en parties de 800 Mo), puis l’efface.
- Le pont est un script Google (`outils/drive-originaux.gs`), installé avec le compte de Thomas (projet « Apé'RAW · originaux vers le Drive » sur script.google.com). Tous les quarts d’heure, il demande au site ce qui attend (`POST /espace/?p=drive`, avec la clé), télécharge chaque original par un lien signé (valable une heure), le range, puis prévient le site. Le script n’a pas d’adresse publique : le site ne l’appelle jamais. La clé est dans `aperaw-donnees/drive.json` (`cle`) et dans le script ; jamais sur GitHub.
- Un original qui échoue est réessayé au passage suivant ; après 12 échecs, il reste sur le serveur et la surveillance passe au rouge. Si des originaux attendent depuis plus de 2 heures (le script ne passe plus), la surveillance alerte. Pour relancer le script : script.google.com › le projet › Déclencheurs (icône du réveil), ou exécuter de nouveau « installer ».

## Les publications Insta

Dans l’espace du bureau, menu « Publications Insta » : le calendrier de @aperawangers, en mois (lundi → dimanche), comme le générateur de Thomas. Tout le bureau le voit.

- Chaque apéro saisi dans « Dates et éditions » ajoute ses cinq publications toutes seules, jusqu’à 100 jours à l’avance : la date une semaine avant, les stories la veille et le jour J, le récap deux jours après, la charte ou les coulisses au milieu du mois. Si la date d’un apéro change, celles encore « à faire » suivent.
- Le plan du workshop d’Eliya (16 décembre → 12 mars) est dans `source/espace/_publications.php` (`PLAN_WORKSHOP`).
- Quentin est en charge par défaut ; Thomas garde la prise en charge, les questions pour Eliya et l’annonce « confirmé ou reporté ». Chacun change le nom, passe en « Prêt » puis « Publié ».
- Une publication retirée ne revient pas. Ce qui est passé sans être publié remonte en rouge (page, menu, tableau de bord).
- La stratégie : https://claude.ai/artifact/PwH7ieT3ZzmxLUtP4JQP5V
- Données : `aperaw-donnees/publications.json`. Essai : `node outils/essai-publications.js`.

## Maintenance

- **Avant chaque mise en ligne** : `python3 source/build.py`, puis `node outils/essai-espace.js`, `node outils/essai-participant.js` et `node outils/essai-soiree.js` (il faut Playwright). L'essai joue l'espace membre sur un téléphone simulé : connexion, partage de photos de 12 à 45 Mpx, photo de profil, envoi trop lourd, page qui plante. Tout doit être vert. Le serveur d'essai passe par `outils/routeur-essai.php` : une adresse inconnue y répond 404, comme en ligne.
- **La surveillance** (`.github/workflows/surveillance.yml`, `outils/surveiller.sh`) : toutes les 15 minutes, GitHub ouvre l'accueil, l'agenda, la galerie, l'espace membre, une photo et la page de santé, et vérifie la redirection https et le certificat. Si quelque chose ne va pas, la vérification passe au rouge et GitHub envoie un mail. Le test de sécurité d’o2switch (la page « Test de sécurité / Security check », la protection anti-robots de l’hébergeur) arrête parfois le robot de GitHub : toutes les pages répondent alors 503, ce n’est pas une panne. La vérification le reconnaît (code 3 de `outils/surveiller.sh`), reste verte avec un avertissement, et ne prévient qu’à la 3e vérification bloquée d’affilée, soit environ trois quarts d’heure sans pouvoir vérifier le site (compteur `.blocages`, gardé dans le cache de GitHub). À la main : onglet Actions › Surveillance du site › Run workflow. Sur un dépôt public, GitHub met en pause les tâches planifiées après 60 jours sans changement : il suffit alors de la réactiver dans l'onglet Actions.
- **La page de santé** : https://aperawangers.fr/sante répond `ok`, ou le nom de ce qui coince (`donnees`, `fichiers`, `agenda`, `images`, `zip`, `mails`, `disque`, `erreurs`). Elle ne montre aucune donnée.
- **Le journal** : `aperaw-donnees/journal/erreurs.log`. `ERREUR` : une page a planté (le visiteur voit « Oups, cette page a calé » au lieu d'une page blanche, et la santé passe en alerte pendant une heure). `INFO` : un envoi refusé (trop lourd, image illisible), pour comprendre ce qu'un membre a vécu.
- **Les réglages PHP de l'espace membre** : `site/espace/.user.ini` (mémoire 512 Mo, envois jusqu'à 40 Mo par image). Si o2switch ne les prend pas, les mêmes valeurs se règlent dans le cPanel, « Sélectionner une version de PHP » › Options.
- **Les sauvegardes** : JetBackup, dans le cPanel, sauvegarde tout le compte chaque jour et garde 45 jours, `aperaw-donnees` compris (une restauration se fait depuis le cPanel, fichier par fichier si besoin). Le code, lui, est sur GitHub.
- **Une fois par mois (5 minutes)** : la surveillance est verte dans l'onglet Actions ; le journal n'a pas d'`ERREUR` inexpliquée ; JetBackup a une sauvegarde de moins de 24 h ; une connexion à l'espace membre depuis un téléphone marche.

## À compléter

- Les crédits des photographes (galerie).
- Le numéro RNA dans les mentions légales, dès réception du récépissé.
- La fiche Google (Google Business Profile) d’Apé’RAW, une fois l’asso montée, pour le référencement.
- Le lien HelloAsso, une fois l’association déclarée (page Adhérer).
