# Laravel_sgsis

Application Laravel de gestion et de suivi des infrastructures scolaires, avec une interface React/Inertia.

## Contrat des listes API

Les endpoints qui renvoient une liste paginée exposent au premier niveau JSON les clés du paginateur Laravel : `data`, `current_page`, `per_page`, `total`, `links` et les URL de navigation. Les détails contenant une pagination imbriquée (par exemple les messages d'une discussion) gardent cette pagination dans leur propriété correspondante.

## Tests et CI

SQLite n'est pas un moteur requis par l'application; il est configuré dans `phpunit.xml` comme option locale légère pour les tests. Le workflow GitHub Actions exécute la suite complète sur un service PostgreSQL isolé afin de vérifier le même moteur que celui utilisé par l'application. Ce service de test ne contient pas les données locales et est détruit à la fin du job.

## Consultation des rapports

L'API `GET /api/annual-reports` accepte les filtres `etablissement_id` et `arrondissement`. Le parametre `submission_order=asc|desc` trie les rapports par la date de leur derniere transmission a la DSE. La reponse inclut cette date dans `submitted_at` et l'arrondissement de l'etablissement.

Les listes et l'acces direct aux rapports sont limites selon la fonction de l'administrateur : la DSE suit les rapports soumis dans son circuit, la DGSS voit ceux qui lui sont transmis et les rapports approuves. Le Superadmin conserve une vue complete pour l'audit.

## Rapports annuels

Les rapports approuvés sont téléchargeables en PDF, Word et Excel. Les exports reprennent les rubriques enregistrées, y compris leurs listes et champs imbriqués, via `GET /api/annual-reports/{annualReport}/export/pdf`, `GET /api/annual-reports/{annualReport}/export/word` et `GET /api/annual-reports/{annualReport}/export/excel`. Les totaux des effectifs d’élèves et des EDI par niveau et par cycle sont calculés lors de l’export à partir des nombres saisis. Pour le secondaire, les totaux des enseignants par statut, sexe et postes à pourvoir sont dérivés des lignes par discipline; ceux du personnel administratif sont calculés par fonction, statut d’emploi et sexe, ceux des personnels spécifiques par catégorie et sexe, et ceux des personnels d’appui et de soutien par fonction, statut d’emploi et sexe. Ces résultats calculés ne sont pas ajoutés aux données enregistrées du rapport.

Les rapports de rentrée et de sortie sont enregistrés en brouillon puis suivent un workflow de soumission et de validation. Les règles de saisie varient selon le type de structure scolaire.

## Historique des établissements

Les créations, modifications, activations/désactivations, suppressions et affectations/retraits d’agents sont historisés avec l’acteur et les changements. Seuls les comptes Admin et Superadmin peuvent consulter cet historique via `GET /api/etablissement-events?etablissement_id={id}`. Les événements restent consultables par identifiant d’établissement après sa suppression; ils ne bloquent donc pas la suppression d’une structure sans rapport annuel.

## Import groupé des établissements

Les comptes Admin et Superadmin peuvent importer un fichier CSV ou Excel `.xlsx` dans le module Établissements via `POST /api/etablissements/import` (multipart : `file`, `dry_run`). Par défaut, `dry_run` vaut `true` : l’API vérifie et prévisualise jusqu’à 1 000 lignes sans rien enregistrer. Après correction des erreurs, le client renvoie le fichier avec `dry_run=false` pour créer le lot. L’import est atomique : si une ligne est invalide ou si un code administratif existe déjà, aucune structure n’est créée. Chaque établissement importé reçoit une entrée d’audit.

Dans l’interface web, les Admins et Superadmins ouvrent le module à `/admin/etablissements`. Ils peuvent y créer une structure individuellement, consulter la première page des établissements ou télécharger un modèle CSV, lancer l’aperçu du lot puis confirmer son import.

Le fichier utilise une première feuille pour Excel, ou des colonnes séparées par virgules ou points-virgules pour CSV. Les en-têtes sont `code`, `nom`, `type`, `statut`, `arrondissement`, `adresse`, `latitude`, `longitude`, `telephone`, `email`, `actif`. Seuls `code`, `nom`, `type` (`primaire` ou `secondaire`) et `statut` (`public` ou `prive`) sont obligatoires. Le code administratif doit être conservé comme texte dans Excel afin de préserver les zéros initiaux. La taille maximale est de 10 Mo.

La mise à jour d'un brouillon via `PUT` ou `PATCH /api/annual-reports/{annualReport}` accepte des rubriques et champs partiels. Les objets imbriqués conservent les champs non transmis; chaque liste explicitement envoyée remplace entièrement l'ancienne liste. Une rubrique ou une liste omise reste inchangée.

Les établissements portent un statut public ou privé, défini par l’administration. Les fiches historiques peuvent rester sans statut jusqu’à leur mise à jour. La rubrique financière du rapport annuel est disponible uniquement pour un établissement public (primaire ou secondaire) et compare l’exercice précédent aux prévisions de l’exercice en cours.

Pour les rapports secondaires, la soumission exige le code administratif et une localisation avec région, province, commune, arrondissement et secteur ou village. Les autres champs du formulaire (distance, boîte postale, rue et contacts) sont enregistrés s’ils sont renseignés et contrôlés selon leur type. Le profil général exige au moins un type d’enseignement parmi laïc, franco-arabe, catholique, protestant ou islamique. Chaque type porte ses propres choix de polyvalence et, pour un établissement privé, de conventionnement, conformément au tableau du formulaire. Le statut public ou privé reste celui de la fiche établissement.

Les effectifs d’élèves déplacés internes (EDI) sont saisis par niveau et par filles/garçons. Pour le secondaire, ils sont aussi rapprochés de la série. Un effectif EDI doit correspondre à une ligne d’effectifs généraux et ne peut pas dépasser le nombre d’élèves du même niveau (et de la même série au secondaire).

Les brouillons primaires valident aussi les partenariats (type, partenaire, domaines d’action, date, responsable et contact) ainsi que l’organisation propre de l’école (devise, charte, règlement intérieur spécifique et projet d’établissement).

Les rubriques d’identification et de localisation acceptent les références d’ouverture, les coordonnées géographiques administratives et les contacts de l’établissement et de sa direction. Le statut public ou privé provient uniquement de la fiche d’établissement ; il n’est pas modifiable dans le rapport annuel.

### Rubrique VIII — Préparation et déroulement de la rentrée

Pour les établissements secondaires, le rapport complet exige les activités prévues du formulaire. Pour les écoles primaires, l’agent peut renseigner uniquement les activités qui concernent son école. Une activité comprend sa réalisation, sa date ou période et, si nécessaire, une observation. L’agent peut aussi ajouter une activité libre.

Pour le primaire, la rubrique « Rentrée pédagogique » comprend également la date effective de début des cours.

### Rubrique IX — Organes de gestion

Les brouillons des deux types de structure acceptent les instances de gestion prévues par le formulaire. Pour soumettre un rapport secondaire, les huit instances de la rubrique IX doivent chacune indiquer Oui ou Non ; toute réponse Non exige un motif. Les compositions des rubriques X et XI sont enregistrées séparément : une structure porte la catégorie `statutaire` ou `autre`, son nom et ses membres (nom complet, titre, statut, contact). Une structure déclarée doit avoir au moins un membre complet. La présence d’une structure dans cette liste n’est pas encore imposée à la soumission.

### Organisation pédagogique (primaire)

Les brouillons peuvent enregistrer un emploi du temps par classe primaire (CP1 à CM2), du lundi au samedi, sur les créneaux 7h–12h puis 14h–17h30. Les périodes sont 7h–8h, 8h–9h, 9h–10h, 10h–11h, 11h–12h, 14h–15h, 15h–16h et 16h–17h30. Chaque cellule peut contenir une matière ou activité. Les nombres hebdomadaires d’heures dues et assurées sont saisis par classe. La liste des enseignants de la classe par matière peut également être renseignée.

### Organisation pédagogique (secondaire)

Les brouillons peuvent enregistrer un emploi du temps par classe secondaire, du lundi au samedi, sur les créneaux 7h–12h puis 15h–18h. La grille secondaire rejette les créneaux propres au primaire, notamment 14h–15h et 16h–17h30.

Les fiches de professeurs peuvent contenir les informations d’identification, le statut, les disciplines enseignées et un emploi du temps hebdomadaire avec les mêmes jours et créneaux secondaires. Les heures dues et assurées sont saisies séparément ; les champs sont contrôlés et bornés par le backend.

Les professeurs principaux sont reliés à leur classe, les matières spécifiques sont saisies sous forme de liste, et la rubrique des cours du soir couvre son existence, ses références, son organisateur, son responsable et les effectifs par niveau, série et sexe.

La soumission d'un rapport secondaire exige un emploi du temps renseigné pour chaque classe déclarée dans les effectifs, avec correspondance du niveau et, au secondaire, de la série. Les brouillons peuvent rester incomplets.

Les affectations d’élèves par l’État ont un format différent selon le statut de l’établissement secondaire. Pour le public, les nouveaux élèves sont dénombrés par type d’admission et mode d’affectation. Pour le privé, les effectifs anciens et nouveaux sont ventilés par niveau, série et sexe. Les totaux restent calculables à partir de ces nombres de base afin d’éviter les écarts de saisie.

### Difficultés et solutions

Les brouillons primaires peuvent décrire les difficultés et solutions envisagées par domaine (pédagogique, ressources humaines, financier, matières d’œuvre, infrastructures et équipements), ainsi qu’ajouter un domaine libre.

La soumission des rapports primaires est autorisée seulement lorsque les six niveaux sont renseignés (zéro est accepté), que les effectifs EDI respectent les effectifs totaux, que chaque classe recensée possède un emploi du temps et que la date effective de rentrée pédagogique est fournie. Le rapport de sortie requiert les résultats CEP. Les rubriques financières sont exigées pour les établissements publics.

Pour les résultats d’examens de sortie, le rapport distingue le nombre de candidats présentés et le nombre d’admis, ventilés par filles et garçons. Le contrôle métier refuse un nombre d’admis supérieur au nombre de candidats présentés.

Chaque examen ne peut apparaître qu’une fois dans un même rapport, sans distinction entre majuscules et minuscules.

## Echeances de depot des rapports

Les comptes Admin et Superadmin peuvent programmer une echeance par annee scolaire et par type de rapport (rentree ou sortie). La portee couvre tous les agents (`all_agents`) ou une fonction (`proviseur` ou `directeur_ecole`). Si une echeance specifique et une echeance generale sont actives pour le meme rapport, celle de la fonction est prioritaire. Une echeance peut etre modifiee ou desactivee.

Sans echeance active pour l'annee scolaire, le type de rapport et la fonction de l'agent, le depot est ferme. Il ne s'ouvre qu'apres activation d'une echeance correspondante. La creation et la modification des brouillons restent possibles.

La date `due_at` utilise le format `YYYY-MM-DDTHH:mm` et le fuseau de l application (`UTC`, identique a l heure de Ouagadougou). L agent consulte son echeance via `GET /api/annual-report-deadlines/current` avec `school_year` et `report_type`. Un Admin fournit aussi `agent_function_scope`.

Une echeance depassee ferme automatiquement la section de depot aux nouvelles soumissions et aux rapports qui n avaient pas ete soumis a temps. Un rapport soumis avant l echeance puis retourne a l agent pour correction peut etre soumis a nouveau apres la fermeture. Un Admin ou Superadmin peut rouvrir la section avec `is_submission_reopened`; une fois rouverte, les soumissions tardives redeviennent possibles. L etat effectif est consultable dans `GET /api/annual-report-deadlines/current`.

Le depot reste ouvert jusqu a l heure exacte de l echeance incluse ; il ferme ensuite si la section n a pas ete rouverte.
La reponse de l API expose `is_submission_reopened` et `submission_reopened_at` pour les Admins et les agents concernes. Elle n expose pas l identifiant du compte qui a effectue la reouverture.
L API conserve aussi un historique immuable des creations, changements d echeance, activations/desactivations et ouvertures/fermetures de section, avec l acteur et les valeurs avant/apres. Cet historique est accessible aux Admins et Superadmins dans le detail de l echeance ; les agents ne le recoivent pas.

## Gestion des comptes

La double authentification est obligatoire pour les comptes Superadmin et Admin. Après connexion, un compte privilégié qui ne l’a pas encore activée et confirmée est redirigé vers `settings/security` ; seules cette configuration, la confirmation du mot de passe, la vérification de l’adresse e-mail et la déconnexion restent accessibles. La désactivation de la 2FA est refusée pour ces deux rôles. Les Agents et Usagers peuvent continuer à l’activer de façon facultative. Pour l’API, `POST /api/login` renvoie `403` avec le code `two_factor_setup_required` et l’URL de configuration tant qu’un compte privilégié n’a pas confirmé sa 2FA ; aucun jeton Sanctum n’est émis.

Les passkeys sont désactivées et ne sont pas proposées comme méthode de connexion ou de confirmation. À la connexion web, les Admins et Superadmins peuvent choisir entre leur code TOTP et un code OTP envoyé à leur adresse e-mail vérifiée. Le code e-mail expire après 10 minutes, est à usage unique et autorise cinq tentatives ; il peut être redemandé une fois par minute, jusqu’à cinq demandes par heure. L’API conserve le défi TOTP existant.

Les Admins et Superadmins peuvent lister les comptes relevant de leurs droits via `GET /api/users`. Un Admin peut gerer les comptes Agent et Usager ; le Superadmin peut gerer les comptes Admin, Agent et Usager. Aucun compte Superadmin ne peut etre suspendu via cette API, et un administrateur ne peut pas suspendre son propre compte.

Les adresses e-mail des comptes sont enregistrees en minuscules et leur unicite ne depend pas de la casse. La migration de normalisation s'arrete si des comptes existants partagent la meme adresse avec des casses differentes, afin qu'ils soient resolus explicitement avant le deploiement.

L'API renvoie les informations de profil necessaires (`id`, nom, e-mail, role, fonction et statut actif) depuis `POST /api/login` et `GET /api/user`, sans serialiser directement les autres attributs du modele utilisateur.

Pour un compte ayant active la 2FA, `POST /api/login` renvoie `202` avec un defi valable cinq minutes, sans jeton Sanctum. Le client le termine via `POST /api/two-factor-challenge` avec un code TOTP ou un code de recuperation ; un jeton n'est emis qu'apres verification. Le defi est a usage unique et limite a cinq tentatives.

La suspension et la reactivation passent par `PATCH /api/users/{user}/access` et exigent un motif. Les evenements sont conserves dans `user_access_events` et consultables par `GET /api/users/{user}/access-events`. Chaque changement d acces revoque les jetons API et invalide les anciennes sessions web, y compris apres une reactivation.

La suppression definitive d un compte depuis le profil est desactivee afin de preserver l historique des rapports et des actions administratives. L oubli du mot de passe se traite par le lien de reinitialisation envoye a l adresse e-mail du compte.

Pour remplacer un Superadmin provisoire, lancer `php artisan sgsis:replace-superadmin <email-actuel>` depuis un terminal interactif. Si l adresse du compte est deja verifiee ou si sa 2FA est confirmee, le compte est considere comme operationnel : la commande exige aussi l option `--emergency` et la confirmation exacte `REMPLACER LE SUPERADMIN ACTIF`. L action recontrole cette condition sous verrou dans la transaction. La commande demande de retaper l adresse actuelle, desactive l ancien compte, invalide ses sessions, jetons, passkeys et facteurs 2FA, conserve son identifiant pour preserver les historiques, puis cree un nouveau Superadmin. L evenement d audit indique une origine console sans attribuer l action au compte remplace. L ancien compte ne peut plus se connecter, mais n est pas physiquement supprime de la base afin de garder les references historiques intactes. Le nouveau compte doit verifier son adresse et configurer la 2FA avant d acceder aux fonctions privilegiees.

Si l envoi du message de verification echoue apres le remplacement, le compte de remplacement est deja cree et l ancien compte deja desactive : ne pas relancer la commande. Corriger la configuration SMTP, puis utiliser le bouton de renvoi sur l ecran de verification d adresse du nouveau compte.

### Recuperation d'un compte dont l'adresse e-mail est perdue

Un utilisateur Admin, Agent ou Usager peut envoyer une demande via `POST /api/account-recovery-requests` en indiquant son nom, l'adresse actuellement associee au compte, une nouvelle adresse et un motif. La reponse est identique que le compte existe ou non. Les demandes ne sont visibles que par les Superadmins via `GET /api/account-recovery-requests`; les Admins ne peuvent ni les consulter ni les traiter.

Le Superadmin verifie l'identite hors plateforme, puis approuve ou rejette la demande via `POST /api/account-recovery-requests/{accountRecoveryRequest}/review`, avec un commentaire. Une approbation envoie un lien signe a duree limitee a la nouvelle adresse. Le Superadmin peut annuler une demande approuvee via `POST /api/account-recovery-requests/{accountRecoveryRequest}/cancel` si elle semble suspecte; cela invalide immediatement son lien. En cas d'echec d'envoi ou d'expiration du lien, le Superadmin peut le renvoyer via `POST /api/account-recovery-requests/{accountRecoveryRequest}/resend-contact-verification` tant que la demande est encore ouverte. L'ouverture du lien ne modifie rien; le client doit confirmer par `POST` avec le meme lien signe. Apres confirmation, l'adresse est remplacee et marquee comme verifiee, le mot de passe existant est remplace par une valeur aleatoire inconnue, les jetons API et sessions web sont invalides, puis un lien Fortify pour definir un nouveau mot de passe est envoye. Le lien de verification du nouveau contact ne peut finaliser la demande qu'une seule fois.

Les comptes Superadmin ne sont pas recuperables par cette API : leur reprise doit passer par la procedure d'exploitation et de verification de l'organisation. Aucun document d'identite n'est televerse ni stocke par SGSIS dans ce parcours. La recuperation ne reactive pas un compte suspendu. Une fois l'adresse confirmee, les anciens facteurs 2FA et passkeys sont supprimes pour permettre a l'utilisateur de les reconfigurer ; cette reinitialisation est inscrite dans l'audit du compte.

### Recuperation du second facteur d'un Admin

Un Admin actif dont l'adresse e-mail est verifiee peut demander la reinitialisation de sa 2FA via `POST /api/two-factor-recovery-requests`. La reponse ne revele pas si le compte existe; les demandes en double restent fusionnees pendant qu'une demande est ouverte. Seul un Superadmin peut consulter les demandes et les approuver ou les rejeter. Apres approbation, un lien signe valable 30 minutes est envoye a l'adresse actuelle et verifiee du compte; l'ouverture du lien ne modifie rien. Le POST de confirmation exige le mot de passe actuel. La confirmation supprime le secret et les codes de recuperation 2FA, les passkeys, les jetons API et invalide les sessions web. L'Admin doit ensuite se reconnecter et configurer une nouvelle 2FA. La demande et les decisions sont historisees. La recuperation du compte Superadmin reste une procedure operationnelle hors plateforme.
