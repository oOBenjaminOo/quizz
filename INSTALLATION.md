# Quizz autonome

Le dossier `Quizz/` est une application PHP utilisable à la racine d’un site ou dans un sous-dossier. Les animateurs et les administrateurs utilisent les comptes de cette instance. Les participants entrent avec le code de séance et leur code individuel.

## Installation

1. Préparez PHP 8.1 ou supérieur avec PDO MySQL, mbstring, GD pour les logos ainsi que zip, SimpleXML et OpenSSL pour les banques SSIAP, ainsi qu’un serveur MariaDB et un site HTTPS. Si le HTTPS se termine sur un proxy de confiance, exposez la variable d’environnement PHP `QUIZZ_HTTPS=1` sur ce site.
2. Copiez le dossier `Quizz/` dans la racine web. Sur Ubuntu avec Apache exécuté par `www-data`, préparez un dossier de configuration hors racine web et un code d’installation :

   ```sh
   sudo install -d -o www-data -g www-data -m 0700 /etc/quizz-standalone
   sudo -u www-data sh -c 'umask 077 && test ! -e /etc/quizz-standalone/setup.token && openssl rand -hex 32 > /etc/quizz-standalone/setup.token'
   sudo cat /etc/quizz-standalone/setup.token
   ```

   Pour une autre instance, choisissez un dossier dédié et définissez `QUIZZ_CONFIG_FILE` sur le chemin complet de son `config.json`. Placez `setup.token` dans le même dossier.

3. Ouvrez Quizz. L’installateur demande le code d’installation, l’hôte et le port MariaDB, le nom de la base, le compte SQL et le premier administrateur. Choisissez une base dédiée vide déjà créée ou demandez sa création. Les identifiants MariaDB correspondent à un compte existant. Le compte d’exécution doit disposer de SELECT, INSERT, UPDATE et DELETE sur la base choisie. Si ses droits ne couvrent pas la création des tables ou de la base, saisissez aussi un compte SQL d’installation qui possède les droits nécessaires. Les identifiants de ce dernier ne sont pas conservés.
4. Connectez-vous avec le premier compte et ouvrez **Administration > Utilisateurs**. Vous pouvez créer les autres comptes, leur attribuer des permissions, changer leurs mots de passe et les désactiver. Une fois l’installation validée, supprimez le fichier `setup.token`. La présence de `config.json` ferme déjà l’installateur.
5. Si les participants accèdent à Quizz via un autre nom DNS, renseignez l’URL HTTPS de cette instance dans **Administration > Adresse publique**.

## Questionnaires

Un questionnaire public est visible et utilisable par tous les animateurs. Si la protection est activée, seuls l’auteur et les animateurs habilités à tout gérer peuvent le modifier ou le supprimer. Sans protection, tous les animateurs peuvent le modifier ou le supprimer. Un questionnaire privé est réservé à son auteur et aux personnes qui cumulent l’animation et la gestion de tous les questionnaires. L’auteur et ces gestionnaires peuvent changer la visibilité. La suppression conserve les séances passées, qui utilisent leur propre copie des questions.

Le moteur de QR code est inclus sous licence MIT. Le fichier `ops/schema.sql` est utilisé par l’installateur.

## Mettre à jour une instance existante

Appliquez les migrations selon les fonctionnalités déjà installées. Importez `ops/006-public-protege.sql` si la protection des questionnaires publics est absente. Importez `ops/007-exam-files.sql` dans la base Quizz avant de déployer la rubrique **Gestion des fichiers d’examen blanc**. Vous pouvez réexécuter ce script pour corriger le libellé du droit SSIAP. Les attributions existantes sont conservées.

Dans **Administration > Utilisateurs**, attribuez la permission **Gérer les fichiers d’examens blancs SSIAP** aux comptes concernés. Elle permet de déposer, télécharger et supprimer les classeurs `.xlsx` et les fichiers source `.xlsxs` dans **Administration > Examens blancs SSIAP**. Le dépôt conserve chaque fichier tel quel. Le premier compte d’une installation neuve reçoit cette permission avec les autres droits d’administration.

Pour activer les séances générées, importez ensuite `ops/008-exam-sessions.sql`. Dans **Espace animateur > Nouvelle séance**, choisissez **Examen blanc**, le niveau et une banque `.xlsxs` ou `.xlsx`. Le classeur doit contenir neuf feuilles dans l’ordre du barème SSIAP.

Pour les banques `.xlsxs`, placez le fichier privé `ssiap.key` à côté de `config.json` (par défaut `/etc/quizz-standalone/ssiap.key`). Il doit contenir le paramètre de déchiffrement de 16 octets encodé en 32 caractères hexadécimaux. Limitez la lecture au compte exécutant PHP et conservez le fichier hors de la racine web et du dépôt. L’application lit les banques déjà déposées sans modifier les fichiers d’origine.
