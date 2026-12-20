# CI/CD

## L'essentiel

L'**intégration continue**, ou CI, vérifie automatiquement chaque changement sur une machine propre. Le **déploiement continu**, ou CD, publie ensuite le résultat : ce niveau n'en a pas.

**GitHub Actions** exécute un **workflow** décrit dans [.github/workflows/ci.yml](../.github/workflows/ci.yml). Il contient deux **jobs**, des groupes d'étapes qui tournent en parallèle, chacun sur sa machine : `quality` et `docker`.

Le déclenchement, le service PostgreSQL et le seuil de couverture sont expliqués dans [le document de Junior-Nv1](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/ci-cd.md).

Deux règles s'appliquent à toutes les actions : chacune est **épinglée par son SHA complet** (le commentaire donne la version), et `checkout` reçoit `persist-credentials: false`. Aucune étape ne masque un échec.

## Ce qui a changé depuis Junior-Nv3

| Job | Changement | Pourquoi |
|---|---|---|
| `quality` | Les extensions `gd` et `exif`, et une étape « Vérifier GD » | Sans le JPEG, le PNG ou le WebP dans GD, le premier envoi échouerait |
| `quality` | PHPStan avec `--memory-limit=512M` | La limite par défaut, 128 Mo, est dépassée |
| `quality` | Une étape compare `debug:scheduler` en `dev` et en `prod` | La tâche de nettoyage ne doit exister qu'en production |
| `quality` | Plus de `MESSENGER_TRANSPORT_DSN` sur `schema:validate` | Aucune file n'est dans la base |
| `docker` | Le service `scheduler` remplace `worker`, et plus de Mailpit | Voir [docker.md](docker.md) |
| `docker` | `verifier-fichiers.sh` remplace le contrôle de panne | Essayer de vrais fichiers qui mentent |
| `docker` | Le Scheduler doit s'arrêter en moins de 5 secondes | L'extension `pcntl` |

## Le job `quality`

Il vérifie le code directement sur un **runner**, la machine temporaire prêtée par GitHub.

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Installer PHP | PHP 8.5, `intl`, `pdo_pgsql`, `gd`, `exif`, Composer et `pcov` | Version ou extension indisponible |
| Vérifier GD | `gd_info()` doit annoncer JPEG, PNG et WebP | GD du runner sans l'un des trois formats |
| Repérer, puis restaurer le cache Composer | Réutilise les paquets déjà téléchargés | Composer n'est pas utilisable |
| Valider composer.json | `composer validate --strict` | Fichier invalide, ou `composer.lock` pas à jour |
| Installer les dépendances | `composer install` | Paquet introuvable, ou extension de PHP absente |
| Linter la configuration YAML | `lint:yaml config` | Erreur de syntaxe dans `config/` |
| Linter les templates Twig | `lint:twig templates` | Erreur de syntaxe dans un template |
| Linter le conteneur | `lint:container` | Une valeur injectée n'a pas le bon type |
| Vérifier le style du code | PHP-CS-Fixer, sans rien modifier | Un fichier est mal mis en forme |
| Chauffer le cache | `cache:warmup` | La configuration est invalide |
| Analyser le code avec PHPStan | PHPStan au niveau 8, avec 512 Mo | Une erreur de type, sans lancer le code |
| Comparer la planification en dev et en prod | Voir [plus bas](#la-planification) | La tâche est planifiée en dev, ou absente en prod |
| Créer la base de test | `doctrine:database:create --env=test` | PostgreSQL ne répond pas |
| Appliquer les migrations | `doctrine:migrations:migrate --env=test` | SQL refusé par PostgreSQL |
| Valider le schéma contre PostgreSQL | `doctrine:schema:validate --env=test` | Une entité a changé sans migration |
| Lancer les tests avec la couverture | PHPUnit, avec `pcov` | Un test échoue |
| Vérifier le seuil de couverture | [tests/verifier-couverture.php](../tests/verifier-couverture.php) | Moins de 90 % des lignes de `src/` sont exécutées |
| Auditer les dépendances PHP | `composer audit` | Une faille connue touche un paquet |

### La planification

```bash
php bin/console debug:scheduler > var/scheduler-dev.txt
php bin/console debug:scheduler --env=prod > var/scheduler-prod.txt
```

La tâche `#[AsCronTask(…, env: 'prod')]` n'existe qu'en production : sans cette étape, un `env` oublié ou une faute de frappe passerait inaperçu, car **aucun test ne tourne en prod**. L'étape échoue si `app:storage:cleanup` apparaît en `dev`, ou si la ligne `15 3 * * *` manque en `prod`. [ScheduleTest](../tests/Scheduler/ScheduleTest.php) dit la même chose depuis PHPUnit. Voir [la fiche 7](formations/07-scheduler.md).

## Le job `docker`

Il vérifie que le site et le Scheduler marchent dans les conteneurs décrits par [Dockerfile](../Dockerfile) et [compose.yaml](../compose.yaml), avec le vrai PHP de l'image.

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Démarrer la base, le site et le scheduler | Construit l'image, attend que les trois services soient prêts | Erreur dans le `Dockerfile` (GD sans WebP, par exemple), ou base qui ne démarre pas |
| Appliquer les migrations | Crée les tables dans la base `app` | SQL refusé |
| Vérifier le schéma contre PostgreSQL | `doctrine:schema:validate`, puis `doctrine:migrations:up-to-date` | Une migration manque |
| Charger les fixtures dans PostgreSQL | **Vide `album` et `photo`**, puis crée trois albums et neuf photos | Une donnée ou une image refusée |
| Vérifier le site contre PostgreSQL | [tests/verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Le site ne fait pas ce qui est attendu |
| Vérifier les fichiers sur le vrai serveur | [tests/verifier-fichiers.sh](../tests/verifier-fichiers.sh) | Un fichier dangereux est gardé, ou un envoi mal expliqué |
| Arrêter le scheduler en moins de 5 secondes | `docker compose stop scheduler` | Sans `pcntl`, Docker le tue au bout de 10 secondes |
| Préparer la base de test dans le conteneur | Crée `app_test` et ses tables | La base ne répond pas |
| Lancer les tests dans le conteneur | Les mêmes tests, dans l'image | Différence entre l'image et le runner |
| Vérifier que les contrôles n'ont touché ni la base de l'application, ni le volume des photos | Trois albums, neuf photos, 27 fichiers | Un contrôle ou un test a écrit au mauvais endroit |
| Afficher les journaux en cas d'échec | Seulement si une étape a échoué | Sans effet sur le code |
| Arrêter les conteneurs | Toujours, avec les volumes | Sans effet sur le code |

Les 27 fichiers sont ceux des fixtures : trois albums, neuf photos, et pour chacune un original et deux miniatures. Les tests écrivent dans `var/storage_test`, jamais dans le volume.

**Trois tests sont sautés dans ce job.** Le conteneur tourne en `root`, qui passe outre les droits des dossiers : les tests qui bloquent un dossier par `chmod` ne prouveraient rien. Ils sont lancés par le job `quality`. Le conteneur saute donc 3 tests que le job `quality` exécute.

## Les deux contrôles du site

Ces scripts parlent au site avec `curl`, comme un vrai client. PHPUnit ne les lance pas : ils ont besoin du site démarré, et d'un vrai PHP dans l'image.

### Le contrôle de la galerie

```bash
bash tests/verifier-postgresql.sh http://localhost:8080
```

| Partie | Ce qui est exigé |
|---|---|
| Galerie | La page d'accueil répond 200 |
| Connexion | 302 avec le bon mot de passe |
| Album privé | Création, puis envoi d'un JPEG : 303 |
| Fichier servi | Le type, `nosniff`, la taille de l'image, la miniature en `image/webp` |
| Sans connexion | L'original, la page de la photo et l'album répondent 404 |
| Schéma | Le mapping et le schéma de PostgreSQL s'accordent |

### Le contrôle des fichiers qui mentent

```bash
bash tests/verifier-fichiers.sh http://localhost:8080
```

| Partie | Ce qui est exigé |
|---|---|
| 1. Un script PHP nommé `.jpg` | 422, le message de refus, aucune ligne en base, aucun fichier ajouté |
| 2. Un JPEG suivi de code PHP | 303 ; `grep -rlF '<?php' var/storage` ne trouve rien |
| 3. Un envoi de 70 Mo | 422 avec le message de taille, ni erreur 500 ni erreur CSRF |
| 3 bis. Six fichiers de 10 Mo | Ils passent la limite de PHP : chaque fichier est refusé seul |
| 4. Un fichier orphelin | Celui de deux heures est supprimé, celui de quelques secondes reste |

La partie 3 bis existe parce que 70 Mo dépassent aussi une limite trop basse : sans elle, abaisser `post_max_size` à 8M ne ferait échouer aucun contrôle. Elle a été ajoutée après cet essai.

Les deux scripts s'arrêtent au premier écart, avec la valeur attendue et la valeur reçue. Ils suppriment ensuite ce qu'ils ont créé : albums « controle-… », photos, fichiers et orphelins. **Ils vident le compteur des envois** (`cache.rate_limiter`) avant de commencer.

**Ce qu'ils ne prouvent pas** : que les pages marchent dans un navigateur, ni qu'un vrai téléphone envoie des photos qui passent.

## Lire un échec

1. Sur GitHub, ouvrez l'onglet **Actions**, ou le lien **Details** de la pull request.
2. Ouvrez le job en rouge, puis l'étape en rouge : c'est la première qui a échoué.
3. Lisez la fin de son journal, puis remontez jusqu'à la première erreur.
4. Reproduisez la commande sur votre machine.

| Étape en échec | Commande à relancer en local |
|---|---|
| Valider composer.json | `composer validate --strict` |
| Linter la configuration YAML, les templates, le conteneur | `php bin/console lint:yaml config`, `php bin/console lint:twig templates`, `php bin/console lint:container` |
| Vérifier le style du code | `vendor/bin/php-cs-fixer check --diff`, puis `vendor/bin/php-cs-fixer fix` pour corriger |
| Analyser le code avec PHPStan | `php bin/console cache:warmup`, puis `vendor/bin/phpstan analyse --memory-limit=512M` |
| Comparer la planification | `symfony console debug:scheduler`, puis la même commande avec `--env=prod` |
| Valider le schéma contre PostgreSQL | `symfony console doctrine:schema:validate` |
| Lancer les tests | `symfony php bin/phpunit`, ou `docker compose exec app php bin/phpunit` |
| Vérifier le seuil de couverture | Les deux commandes de couverture [du README](../README.md#les-contrôles-de-qualité) |
| Auditer les dépendances PHP | `composer audit` |
| Vérifier le site, ou les fichiers | Les deux commandes `bash` ci-dessus, avec les trois conteneurs démarrés |

Un audit peut échouer sans changement de votre part : une faille vient d'être publiée.

## Ce qui viendra plus tard

Ce niveau vérifie le code, sans rien publier. La publication d'une image arrive au palier Junior++.
