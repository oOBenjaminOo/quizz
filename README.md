# Quizz

Quizz est une application web autonome pour animer des questionnaires en direct. L’animateur projette les questions et les participants répondent depuis leur téléphone. Pour rejoindre la séance, ils scannent le QR code ou saisissent le code de séance, puis entrent le code individuel affiché à côté de leur nom dans la salle d’attente. Ce code est à usage unique. L’animateur peut en émettre un nouveau en cas de changement d’appareil.

## Fonctionnalités

- Questions à choix unique ou multiple et chronomètre configurable.
- Salle d’attente, codes individuels à six chiffres, boîtier virtuel et correction question par question.
- Suivi des réponses dans la salle animateur pendant la séance. Une case grise indique une réponse attendue et une case verte une réponse enregistrée. La justesse est affichée au moment de la correction.
- Examens blancs SSIAP 1, 2 et 3 générés à partir des banques déposées dans l’administration, avec un nombre de questions configurable et au moins une question par thème non vide, puis une répartition selon le barème SSIAP.
- Historique des séances et résultats de chaque participant. Nom de l’animateur, notes et relecture projetable des séances terminées. La permission `quizz.history.view_all` donne accès à la relecture des séances des autres animateurs.
- Projection en pleine largeur, cartes adaptatives en salle d’attente et pendant la correction, et navigation de correction à position fixe.
- Pause et reprise d’une question avec conservation du temps restant.
- Questionnaires publics ou privés, comptes et permissions propres à l’instance.
- Personnalisation du QR code et choix du logo par séance avec aperçu, selon les permissions.

## Banques d’exemple SSIAP

Les trois classeurs sont modifiables et s’importent sans clé.

- [Banque d’exemple SSIAP 1 (.xlsx)](examples/banque-exemple-ssiap-1.xlsx) · 30 questions
- [Banque d’exemple SSIAP 2 (.xlsx)](examples/banque-exemple-ssiap-2.xlsx) · 40 questions
- [Banque d’exemple SSIAP 3 (.xlsx)](examples/banque-exemple-ssiap-3.xlsx) · 40 questions

[Instructions d’import et format du classeur](INSTALLATION.md#essayer-et-créer-une-banque-xlsx).

## Questions du site

Importez un classeur Excel par thème ou un ZIP de 2 Mo maximum avec le classeur et ses médias à la racine. Indiquez le nom du média en colonne C, sur la ligne du libellé. **Vérifier la banque** affiche les associations avant l’ajout. Les classeurs sans média s’importent directement.

- [Trame Excel avec onglet d’exemple](ops/trame-questions-du-site.xlsx)
- [Trame ZIP avec un GIF déjà associé](ops/trame-questions-du-site-avec-medias.zip)
- [Guide d’import et de tirage](INSTALLATION.md#questions-du-site)

## Médias des questions

Les questionnaires personnalisés acceptent un média facultatif par question, avec aperçu, remplacement et retrait. Les formats JPEG, PNG, WebP, GIF et MP4 sont limités à 1,9 Mo par fichier et les vidéos à 10 secondes.

En projection et en correction, le média apparaît à gauche sur écran large. L’énoncé et les réponses sont à droite. Sur écran étroit, le contenu s’affiche en colonne. Pendant la question, le chronomètre translucide est superposé au texte. [Configurer le stockage des médias](INSTALLATION.md#médias-des-questions).

## Installation

Prérequis : PHP 8.1 ou supérieur avec PDO MySQL et mbstring, GD pour l’import des logos, MariaDB et un site servi en HTTPS. Le moteur de QR code est inclus. Pour les examens blancs SSIAP, consultez aussi [les prérequis et la configuration de la clé](INSTALLATION.md#examens-blancs-ssiap).

1. Déployez une archive du dépôt dans le dossier servi par votre serveur web. Si vous travaillez avec un clone Git, exportez les fichiers vers la racine web sans copier le dossier `.git`.
2. Préparez le dossier de configuration hors racine web et le code d’installation en suivant [INSTALLATION.md](INSTALLATION.md).
3. Ouvrez l’application. L’assistant installe les tables dans une base MariaDB vide ou crée la base si le compte SQL en a les droits. Il crée aussi le premier administrateur de Quizz.
4. Connectez-vous et ouvrez **Utilisateurs** pour créer les autres comptes. Dans **Paramètres**, configurez l’URL publique si les téléphones rejoignent la séance depuis un autre nom DNS.

## Comptes et partage

| Permission | Accès |
| --- | --- |
| `quizz.animate` | Créer des questionnaires, animer les séances et accéder à l’historique de ses séances |
| `quizz.questionnaires.manage_all` | Avec la permission d’animation, voir, modifier et supprimer tous les questionnaires |
| `quizz.users.manage` | Créer, modifier, désactiver ou supprimer des comptes, gérer leurs permissions et leurs mots de passe |
| `quizz.config.update` | Modifier l’adresse HTTPS publique |
| `quizz.config.qr` | Gérer les logos et la présentation du QR code |
| `quizz.sessions.qr_logo` | Choisir le logo du QR code d’une séance |
| `quizz.exams.manage` | Gérer les fichiers d’examens blancs SSIAP |
| `quizz.exams.toggle` | Activer ou désactiver les banques de questions accessibles |
| `quizz.history.view_all` | Voir toutes les séances et consulter la correction des séances terminées |
| `quizz.history.delete_all` | Supprimer les séances terminées des autres animateurs, avec la permission d’historique global |

L’historique affiche 10 séances par page par défaut. Le menu permet de passer à 25 ou 50 séances par page.

Un gestionnaire peut modifier son nom affiché et son mot de passe. Ses propres permissions et le statut de son compte sont protégés. La suppression d’un autre compte transfère ses questionnaires et ses séances au gestionnaire qui confirme l’action.

Dans **Administration → Utilisateurs**, cliquez sur **Modifier** pour consulter les accès attribués à un compte. Les permissions sont regroupées par thème dans le formulaire.

Lors de la création, la visibilité par défaut est **Privé**. Un questionnaire **Public** peut être utilisé par tout animateur. Si l’auteur active la protection, seuls l’auteur et les gestionnaires peuvent le modifier ou le supprimer. Sans protection, tous les animateurs peuvent le modifier ou le supprimer. Un questionnaire **Privé** est réservé à son auteur et aux animateurs habilités à gérer tous les questionnaires. L’auteur et ces gestionnaires peuvent en modifier la visibilité. La bibliothèque affiche le statut près du titre.

Les séances gardent leur propre copie des questions et leur historique après la modification ou la suppression d’un questionnaire. Les participants rejoignent les séances sans compte Quizz.

Pour une instance existante, suivez [les instructions de mise à jour](INSTALLATION.md#mettre-à-jour-une-instance-existante).

## Versions et licence

Chaque [release GitHub](https://github.com/oOBenjaminOo/quizz/releases/latest) à partir de la version 1.0.7 propose un ZIP pour installer Quizz et un ZIP pour mettre à jour la version précédente. Consultez le [guide](INSTALLATION.md) pour appliquer les migrations.

Les changements de l’édition autonome sont décrits dans [CHANGELOG.md](CHANGELOG.md). Quizz est distribué sous [licence MIT](LICENSE). La licence du moteur de QR code figure dans [script/vendor](script/vendor/qr-code-styling.LICENSE.txt).
