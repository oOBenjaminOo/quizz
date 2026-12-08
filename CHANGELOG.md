# Changelog

## 1.0.7 - 2026-12-08

- Choix d’un logo issu de la bibliothèque dans **Nouvelle séance**, avec aperçu à droite du menu. Le logo configuré dans l’administration reste la valeur proposée par défaut.
- Le logo choisi est enregistré pour cette séance et utilisé dans le QR code de la salle d’attente projetée.
- La permission **Choisir le logo du QR code d’une séance** est attribuable aux comptes animateurs.
- La mise à jour des instances existantes nécessite la migration 014. Les installations neuves intègrent le schéma à jour.

## 1.0.6 - 2026-12-08

- Ajout d’un média facultatif par question dans les questionnaires personnalisés, avec aperçu, remplacement et retrait. Les séances conservent leurs médias pour la correction et sa reprojection.
- En projection, agrandissement du média à gauche sur écran large et affichage en colonne sur écran étroit. Le chronomètre reste superposé et translucide.
- Import des banques **Questions du site** en Excel ou ZIP, avec association des médias par la colonne C et vérification avant ajout. La trame Excel contient un exemple et le ZIP téléchargeable fournit un GIF déjà associé.
- Correction du bouton **Vérifier la banque** dans Chrome : la demande d’aperçu utilise l’adresse du formulaire même si celui-ci contient un champ nommé `action`.
- Stockage des médias dans un répertoire privé configurable, avec conservation pour les séances déjà jouées.

## 1.0.5 - 2026-12-06

- La salle d’attente projetée affiche le code de séance au-dessus du QR code et le code individuel à côté de chaque participant en attente.
- Le QR code de la salle d’attente projetée est agrandi et s’adapte à la taille de l’écran.
- Chaque code participant est à usage unique et disparaît après la première connexion. L’animateur peut réémettre un code privé et révoquer l’ancien appareil tout en conservant les réponses.
- Limitation des tentatives de connexion et d’entrée participant. Configuration du proxy documentée pour préserver l’adresse cliente.
- Révocation des sessions des comptes lors d’un changement de mot de passe ou de statut. Appliquez la [migration 013](ops/013-security.sql) avant la mise à jour. Une reconnexion des comptes est requise.
- Blocage HTTP des fichiers internes de Git et contrôle de la taille décompressée des banques Excel avant analyse.
- Le chronomètre de la salle animateur utilise le même cadran circulaire segmenté que la projection.
- Le chronomètre des télécommandes reprend les mêmes couleurs proportionnelles que la projection.
- Cadran de projection décalé à gauche et affiché en surimpression. Le chiffre et l’anneau passent au jaune, à l’orange et au rouge à 75 %, 50 % et 25 % de temps restant.
- Minuteur circulaire en projection, avec un anneau segmenté et un décompte central qui suivent la durée de la question.

- Examens blancs SSIAP 1, 2 et 3 avec une question garantie par thème non vide et affichage des limites de la banque sélectionnée.
- Projection adaptative avec le compte à rebours en filigrane et le compteur de participants ayant répondu sous les propositions.

- Chronomètre en filigrane dans le coin supérieur droit de la projection. Le texte de la question passe au premier plan sur toute la surface disponible.

- Affichage des réponses des apprenants et de leur résultat sous les choix de réponse pendant la correction projetée, en séance et depuis l’historique. Les vignettes se répartissent sur plusieurs lignes dans l’espace disponible.

- Affichage adaptatif de la question et de ses choix pendant la correction projetée, en séance et depuis l’historique.
- Filigrane orange « PAUSE » sur la projection pendant la suspension d’une séance.

- Pendant une séance, la projection affiche uniquement la question et ses choix de réponse. Le texte s’adapte à la fenêtre et garde une marge sur les bords.

- Tuiles utilisateurs allégées. Les permissions attribuées se consultent dans le formulaire de modification.

- Regroupement des permissions par thème dans l’administration des utilisateurs.

- Historique paginé côté serveur à 10 séances par défaut, avec des options à 25 et 50.
- Ajout de la [migration 012](ops/012-history-permissions.sql) et de la permission de supprimer les séances terminées des autres animateurs. L’attribution et la suppression exigent la permission d’historique global.

- Affichage de l’animateur dans l’historique et relecture des séances terminées question par question, avec projection synchronisée dans le même navigateur.
- Ajout de la [migration 011](ops/011-history-replay.sql) pour mémoriser le nom de l’animateur.

- Ajout de la permission `quizz.history.view_all` pour voir toutes les séances et consulter les notes des séances terminées en lecture seule.
- Projection en pleine largeur avec cartes adaptatives dans la salle d’attente et pendant la correction.
- Navigation de correction à position fixe et pause avec reprise du temps restant.
- Activation et désactivation des banques avec la permission `quizz.exams.toggle`. Les banques désactivées disparaissent des nouvelles séances.
- Nouveau style des boutons de gestion des banques et sélection de plusieurs thèmes du site par tirage.
- Ajout de la [migration 010](ops/010-projection-pause-history.sql) pour les installations existantes.

- Ajout de **Questions du site** avec une trame Excel et des banques privées par animateur.
- Tirage dans un thème choisi ou dans toute la banque avec au moins une question par thème et sans doublon dans la séance.
- Ajout de la [migration des banques du site](ops/009-site-banks.sql) pour les installations existantes.
- Ajout de trois banques d’exemple au format `.xlsx` et d’un guide pour créer ses propres banques. Le modèle SSIAP 1 contient 30 questions et les modèles SSIAP 2 et 3 en contiennent 40 chacun.
- La salle animateur affiche en temps réel qui a répondu à la question en cours. Les cases passent du gris au vert à l’enregistrement d’une réponse, quelle que soit sa justesse, et reviennent au gris à chaque nouvelle question. Le compteur reste visible en projection.
- Gestion des banques SSIAP `.xlsxs` et `.xlsx` dans l’administration et génération de séances d’examen blanc pour les niveaux 1, 2 et 3 selon les barèmes par thème.
- Correction du libellé de la permission de gestion des fichiers SSIAP pour les installations existantes.

## 1.0.4 - 2026-11-29

- Nouvelle icône Quizz avec un point d’interrogation rouge et une bordure transparente, utilisée comme favicon et comme logo par défaut des QR codes.
- Les logos personnalisés et le choix « Sans logo » restent disponibles dans les paramètres du QR code.

## 1.0.3 - 2026-11-29

- Page Utilisateurs repensée avec des cartes qui affichent le statut et les accès de chaque compte.
- Création et modification des comptes dans une fenêtre modale.
- Suppression avec confirmation et transfert des questionnaires et des séances au gestionnaire. Le compte connecté est protégé contre sa propre suppression.

## 1.0.2 - 2026-11-29

- Boutons compacts + et - pour gérer les propositions de chaque question.

## 1.0.1 - 2026-11-29

- Boutons radio pour choisir la visibilité d’un questionnaire.
- Protection facultative des questionnaires publics contre la modification et la suppression par les autres animateurs.
- Questions repliables dans le formulaire de création et d’édition.

## 1.0.0 - 2026-11-29

Première version de Quizz autonome.

- Assistant de première installation pour MariaDB et création du premier compte administrateur.
- Gestion des utilisateurs, de leur état et de leurs permissions.
- Création, édition et suppression des questionnaires avec visibilité publique ou privée et permission de gestion globale.
- Animation en direct avec salle d’attente, codes de participation, chronomètre, projection et boîtier virtuel.
- Correction question par question et historique indépendant de la suppression d’un questionnaire.
- Personnalisation du QR code et import de logos.
