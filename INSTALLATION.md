# Quizz autonome

Le dossier `Quizz/` est une application PHP utilisable à la racine d’un site ou dans un sous-dossier. Les animateurs et les administrateurs utilisent les comptes de cette instance. Les participants entrent avec le code de séance et leur code individuel.

## Installation

1. Préparez PHP 8.1 ou supérieur avec PDO MySQL, mbstring, GD pour les logos, Fileinfo pour les médias ainsi que zip, SimpleXML et OpenSSL pour les banques SSIAP, ainsi qu’un serveur MariaDB et un site HTTPS. Si le HTTPS se termine sur un proxy de confiance, exposez la variable d’environnement PHP `QUIZZ_HTTPS=1` sur ce site.
2. Extrayez l’archive de Quizz dans la racine web. Pour déployer depuis un clone, utilisez un export tel que `git archive` pour laisser `.git` hors de la racine web. Sur Ubuntu avec Apache exécuté par `www-data`, préparez un dossier de configuration hors racine web et un code d’installation :

   ```sh
   sudo install -d -o www-data -g www-data -m 0700 /etc/quizz-standalone
   sudo -u www-data sh -c 'umask 077 && test ! -e /etc/quizz-standalone/setup.token && openssl rand -hex 32 > /etc/quizz-standalone/setup.token'
   sudo cat /etc/quizz-standalone/setup.token
   ```

   Pour une autre instance, choisissez un dossier dédié et définissez `QUIZZ_CONFIG_FILE` sur le chemin complet de son `config.json`. Placez `setup.token` dans le même dossier.

3. Ouvrez Quizz. L’installateur demande le code d’installation, l’hôte et le port MariaDB, le nom de la base, le compte SQL et le premier administrateur. Choisissez une base dédiée vide déjà créée ou demandez sa création. Les identifiants MariaDB correspondent à un compte existant. Le compte d’exécution doit disposer de SELECT, INSERT, UPDATE et DELETE sur la base choisie. Si ses droits ne couvrent pas la création des tables ou de la base, saisissez aussi un compte SQL d’installation qui possède les droits nécessaires. Les identifiants de ce dernier ne sont pas conservés.
4. Connectez-vous avec le premier compte et ouvrez **Administration > Utilisateurs**. Vous pouvez créer les autres comptes, leur attribuer des permissions, changer leurs mots de passe et les désactiver. Une fois l’installation validée, supprimez le fichier `setup.token`. La présence de `config.json` ferme déjà l’installateur.
5. Si les participants accèdent à Quizz via un autre nom DNS, renseignez l’URL HTTPS de cette instance dans **Administration > Adresse publique**.

## Apache et reverse proxy

Laissez la configuration et la clé SSIAP hors de la racine web. Le fichier `.htaccess` interdit le listing et l’accès à `.git`, aux scripts SQL et à plusieurs fichiers sensibles. Si le vhost ignore ce fichier, appliquez ces protections directement dans la configuration Apache.

Si NPM Plus termine le HTTPS, configurez le vhost dédié avec `QUIZZ_HTTPS=1` et activez `mod_remoteip`. Vérifiez que le proxy transmet l’adresse cliente réelle dans `X-Forwarded-For`. Exemple de directives dans le vhost, en remplaçant l’adresse d’exemple par l’adresse source exacte du proxy vue par Apache.

```apache
RemoteIPHeader X-Forwarded-For
RemoteIPInternalProxy 192.0.2.10
```

Avec plusieurs proxys, déclarez les seuls intermédiaires connus. Laissez Apache ignorer les en-têtes de transfert fournis directement par les clients. Vérifiez ensuite que les accès issus de deux réseaux clients différents arrivent dans les journaux Apache avec deux adresses différentes. Quizz utilise l’adresse cliente calculée par Apache et un compteur par compte pour la connexion.

## Questionnaires

Un questionnaire public est visible et utilisable par tous les animateurs. Si la protection est activée, seuls l’auteur et les animateurs habilités à tout gérer peuvent le modifier ou le supprimer. Sans protection, tous les animateurs peuvent le modifier ou le supprimer. Un questionnaire privé est réservé à son auteur et aux personnes qui cumulent l’animation et la gestion de tous les questionnaires. L’auteur et ces gestionnaires peuvent changer la visibilité. La suppression conserve les séances passées, qui utilisent leur propre copie des questions.

Le moteur de QR code est inclus sous licence MIT. Le fichier `ops/schema.sql` est utilisé par l’installateur.

## Mettre à jour une instance existante

### De Quizz 1.0.6 vers 1.0.7

1. Sauvegardez la base, les fichiers de l’application, la configuration et le dossier des médias.
2. Téléchargez le ZIP **Mise à jour 1.0.6 vers 1.0.7** depuis la release. Importez [la migration 014](ops/014-session-qr-logos.sql) dans la base Quizz avec un compte habilité à créer des tables.
3. Copiez le contenu du dossier `Quizz/` du ZIP dans le dossier de l’instance existante.
4. Dans **Administration → Utilisateurs**, attribuez **Choisir le logo du QR code d’une séance** aux comptes animateurs concernés. Dans **Nouvelle séance**, ces comptes peuvent choisir un logo de la bibliothèque et voir son aperçu.

Le ZIP **Installation neuve** contient le schéma complet. Suivez la section [Installation](#installation). L’installateur crée la table des logos par séance et la permission.

### Migrations antérieures

Appliquez les migrations selon les fonctionnalités déjà installées. Importez `ops/006-public-protege.sql` si la protection des questionnaires publics est absente. Importez `ops/007-exam-files.sql` dans la base Quizz avant de déployer la rubrique **Gestion des fichiers d’examen blanc**. Vous pouvez réexécuter ce script pour corriger le libellé du droit SSIAP. Les attributions existantes sont conservées.

Pour activer les séances d’examen blanc sur une instance existante, importez ensuite `ops/008-exam-sessions.sql`. Une installation neuve crée directement ces tables à partir de `ops/schema.sql`.

Avant de déployer le correctif de sécurité, importez [la migration 013](ops/013-security.sql) après la migration 012. La première ouverture après la mise à jour demandera aux animateurs et administrateurs de se reconnecter. Les participants déjà connectés conservent leur boîtier.

## Reconnexion d’un participant

Dans la salle d’attente projetée, les participants scannent le QR code ou saisissent le code de séance, puis entrent les six chiffres affichés à côté de leur nom. Après la première connexion, ce code disparaît de la projection et de la salle d’attente animateur. Le même navigateur peut rouvrir le lien de la séance avec son cookie. En cas de changement d’appareil, l’animateur peut utiliser **Nouveau code** à côté du participant dans la salle d’attente ou pendant la séance. Communiquez ce code au participant en privé. La réémission coupe l’accès de l’ancien appareil et conserve les réponses déjà enregistrées.

## Examens blancs SSIAP

Dans **Administration > Utilisateurs**, attribuez la permission **Gérer les fichiers d’examens blancs SSIAP** aux comptes concernés. Elle permet de déposer, télécharger et supprimer les classeurs `.xlsx` et les fichiers source `.xlsxs` dans **Administration → Gestion des banques de questions**. Le dépôt valide le classeur avant de conserver le fichier original. Installez la clé avant le premier import `.xlsxs`. Les classeurs sont limités à 2 Mo à l’envoi, 32 Mo après décompression et 512 ressources internes. Le premier compte d’une installation neuve reçoit cette permission avec les autres droits d’administration.

Dans **Espace animateur > Nouvelle séance**, choisissez **Examen blanc**, le niveau, la banque et le nombre de questions. Les valeurs par défaut sont de 30 pour le SSIAP 1 et de 40 pour les SSIAP 2 et 3. La banque doit comporter neuf feuilles dans l’ordre du barème SSIAP. Le nombre minimal correspond aux thèmes qui contiennent des questions complètes, soit neuf lorsque tous les onglets sont renseignés. Le formulaire affiche ce minimum et le maximum disponible pour la banque sélectionnée.

### Essayer et créer une banque `.xlsx`

Choisissez le modèle de votre niveau. Chaque classeur est modifiable, contient neuf onglets dans l’ordre du barème et s’importe sans clé.

| Niveau | Questions disponibles | Classeur à télécharger |
| --- | ---: | --- |
| SSIAP 1 | 30 | [Banque d’exemple SSIAP 1 (.xlsx)](examples/banque-exemple-ssiap-1.xlsx) |
| SSIAP 2 | 40 | [Banque d’exemple SSIAP 2 (.xlsx)](examples/banque-exemple-ssiap-2.xlsx) |
| SSIAP 3 | 40 | [Banque d’exemple SSIAP 3 (.xlsx)](examples/banque-exemple-ssiap-3.xlsx) |

1. Déposez le classeur dans **Administration → Gestion des banques de questions** en sélectionnant son niveau.
2. Dans **Espace animateur > Nouvelle séance**, choisissez **Examen blanc**, puis le même niveau et la banque importée. Choisissez de 9 à 30 questions pour le SSIAP 1 ou de 9 à 40 pour les SSIAP 2 et 3.
3. Pour créer votre banque, dupliquez le modèle du niveau souhaité et conservez l’ordre de ses neuf onglets. Quizz applique les quotas selon leur position. Ajoutez vos questions en dupliquant un bloc complet dans l’onglet du thème.

La colonne A contient les libellés attendus par Quizz. La colonne B contient le texte et les valeurs à modifier.

| Colonne A | Colonne B |
| --- | --- |
| `Question` | Un numéro pour repérer le bloc dans le classeur |
| `Libellé` | Le texte de la question |
| `Réponse 1`, `Réponse 2`, etc. | Une proposition par ligne, avec au moins deux propositions |
| `La bonne réponse` | Le numéro de la bonne proposition, par exemple `2`, ou les numéros séparés par des virgules pour une question à choix multiple, par exemple `1, 3` |

Enregistrez votre copie en `.xlsx` et choisissez son niveau au moment du dépôt. Les questions du modèle illustrent le format. Les références utilisées pour les rédiger sont disponibles auprès de l’[INRS](https://www.inrs.fr/risques/incendie-lieu-travail/conditions-survenue.html) et sur [Légifrance pour les ERP](https://www.legifrance.gouv.fr/loda/id/LEGISCTA000020303904/2025-03-28), [les IGH](https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000043819083/), [le règlement de sécurité des IGH](https://www.legifrance.gouv.fr/loda/id/JORFTEXT000025167121) et [les référentiels d’emploi SSIAP](https://www.legifrance.gouv.fr/loda/article_lc/LEGIARTI000023141347/).

### Installer la clé des banques chiffrées

Pour lire les banques `.xlsxs`, récupérez le fichier `ssiap.key` auprès de la personne qui fournit ces banques. Les mainteneurs habilités disposent d’une copie dans le dépôt privé. Utilisez la clé correspondant aux banques. Le fichier contient le paramètre de déchiffrement de 16 octets encodé en 32 caractères hexadécimaux. Les classeurs `.xlsx` ordinaires se lisent sans clé.

Si PHP s’exécute sous le compte `www-data`, installez le fichier depuis le répertoire privé où vous l’avez récupéré.

```sh
sudo install -o root -g www-data -m 0640 ./ssiap.key /etc/quizz-standalone/ssiap.key
sudo -u www-data test -r /etc/quizz-standalone/ssiap.key
```

Si `QUIZZ_CONFIG_FILE` utilise un chemin personnalisé, placez `ssiap.key` dans le même dossier que `config.json`. Ce dossier doit rester hors de la racine web. Conservez une copie privée de la clé pour les réinstallations et transférez-la séparément du code.

Pour vérifier l’installation, créez une séance d’examen blanc à partir d’une banque `.xlsxs` et contrôlez que le niveau et le nombre de questions attendus sont proposés.

## Questions du site

Sur une instance existante, importez [la migration des banques du site](ops/009-site-banks.sql) dans la base dédiée à Quizz avant de déployer les fichiers. L’installateur crée la table automatiquement pour une installation neuve.

1. Avec un compte doté de la permission `quizz.animate`, ouvrez **Administration → Gestion des banques de questions → Questions du site**. Téléchargez la [trame Excel](ops/trame-questions-du-site.xlsx) ou la [trame ZIP avec un GIF déjà associé](ops/trame-questions-du-site-avec-medias.zip). L’onglet **Exemple média** sert de guide et son exemple n’est pas importé.
2. Enregistrez une copie en `.xlsx` et remplacez les exemples fictifs. Renommez les onglets selon vos thèmes. Conservez un onglet par thème et dupliquez les blocs complets `Question`, `Libellé`, `Réponse 1`, etc. et `La bonne réponse`. Indiquez les numéros des bonnes réponses, séparés par des virgules pour les réponses multiples.
3. Pour chaque question illustrée, saisissez le nom exact du fichier avec son extension dans la **colonne C**, sur la ligne du libellé. Placez le classeur et les fichiers média côte à côte, à la racine du ZIP. Le fichier importé, classeur seul ou ZIP, est limité à 2 Mo. [Voir les formats et limites des médias](#médias-des-questions).
4. Cliquez sur **Vérifier la banque**. Contrôlez les associations affichées, puis cliquez sur **Confirmer l’ajout**. Chaque animateur accède aux banques privées qu’il a importées et peut télécharger les fichiers d’origine.
5. Dans **Espace animateur → Nouvelle séance → Examen blanc**, choisissez **Questions du site**, puis votre fichier. Sélectionnez tous les thèmes ou une sélection de thèmes, puis indiquez le nombre de questions. La séance conserve sa propre copie du tirage et les médias restent disponibles pour la correction.

## Médias des questions

Les formats JPEG, PNG, WebP, GIF et MP4 sont limités à 1,9 Mo par fichier. Les images peuvent mesurer jusqu’à 4 096 pixels par côté et les vidéos durer jusqu’à 10 secondes. Le module PHP Fileinfo vérifie le format du fichier.

Les médias sont conservés dans le sous-répertoire privé `question-media` situé à côté de `config.json`. Quizz crée ce sous-répertoire au premier enregistrement. Si PHP peut lire la configuration mais ne peut pas écrire dans son répertoire, préparez le dossier avec les droits du service PHP. Exemple pour `www-data` et la configuration par défaut.

```sh
sudo install -d -o www-data -g www-data -m 0700 /etc/quizz-standalone/question-media
```

La clé optionnelle `question_media_path` dans `config.json` permet d’utiliser un autre chemin absolu hors de la racine web. Pour préparer une sauvegarde, conservez le répertoire de médias avec la base Quizz, car les séances existantes réutilisent ces fichiers lors des corrections. Aucune migration SQL supplémentaire n’est requise pour les médias.

## Projection, pause, banques et historique

Pour une instance existante, importez [la migration 010](ops/010-projection-pause-history.sql) dans la base Quizz, après les migrations 007 à 009 et avant de copier les nouveaux fichiers. Les banques déjà déposées sont actives par défaut. L’installateur crée les colonnes et permissions lors d’une installation neuve.

Dans **Administration → Utilisateurs**, cochez **Activer ou désactiver les banques de questions** (`quizz.exams.toggle`) ou **Voir l’historique de toutes les séances** (`quizz.history.view_all`) sur les comptes concernés. Pour changer l’état d’une banque, ouvrez **Gestion des banques de questions**. Désactiver une banque la retire des choix pour les nouvelles séances. Les séances déjà créées conservent leurs questions.

Dans **Historique des séances**, un animateur voit ses séances. Avec la permission d’historique global, le compte voit toutes les séances. Cliquez sur une séance terminée pour voir les notes, les questions, les bonnes réponses et les réponses des participants. **Projeter la correction** ouvre un onglet qui suit la navigation dans le même navigateur. La relecture conserve les réponses, les notes et la position de correction de la séance d’origine.

Pour afficher les noms des animateurs sur une instance existante, importez [la migration 011](ops/011-history-replay.sql) après la migration 010. Elle mémorise le nom associé aux séances existantes lorsqu’un compte peut être retrouvé. Les nouvelles séances enregistrent le nom de leur animateur à leur création.

Importez ensuite [la migration 012](ops/012-history-permissions.sql) pour ajouter **Supprimer les séances des autres animateurs** au catalogue des permissions. Dans **Administration → Utilisateurs**, cochez cette permission et **Voir l’historique de toutes les séances**. Le bouton **Supprimer** apparaît alors sur les séances terminées des autres animateurs. La migration ajoute la permission au catalogue sans l’attribuer aux comptes existants.

Depuis la salle animateur, **Ouvrir la projection** affiche une vue en pleine largeur avec des cartes qui s’adaptent à la longueur des noms. **Mettre en pause** fige le chronomètre et suspend la validation des réponses. **Reprendre** relance la même question avec le temps restant. Après la séance, **Correction précédente** reste à gauche et **Correction suivante** à droite.

## Vérifier le suivi des réponses

Lancez une séance de test avec deux participants et ouvrez la salle animateur ainsi que la projection. Faites répondre un participant et vérifiez que seule sa case passe au vert, quelle que soit sa réponse. La projection affiche le nombre de réponses. Passez à la question suivante pour vérifier que les cases redeviennent grises. La justesse s’affiche lors de la correction.

La mise à jour de cet affichage ne nécessite aucune migration SQL.
