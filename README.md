# Lqitha (لقيتها) — objets perdus & trouvés de Bizerte

> « Lqitha » = « je l'ai trouvée » en dialecte tunisien.

**Site en ligne (Live Demo) :** <http://lqithabizerte.infinityfreeapp.com/>

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/MohamedAmineBenMasseoud/Lqitha)

Lqitha est un réseau communautaire où les habitants de Bizerte publient les objets qu'ils ont **perdus** ou **trouvés**
(téléphone, clés, CIN, animal…), avec une photo et leur position sur une carte. Le site **rapproche automatiquement**
les annonces « perdu » et « trouvé » proches dans l'espace et dans le temps, puis le propriétaire **prouve que l'objet
est à lui** en répondant à la question secrète posée par la personne qui l'a trouvé.

Mini-projet *Atelier Développement Web* — DSI2 — ISET Bizerte — 2026/2027.

---

## Aperçu

| Accueil & Correspondances | Fil des annonces |
|---|---|
| ![Accueil](screenshots/02-home-hero.png) | ![Fil des annonces](screenshots/03-home-feed-grid.png) |

| Détails d'une annonce | Correspondance intelligente & Réclamation |
|---|---|
| ![Détails](screenshots/04-post-details.png) | ![Correspondance et réclamation](screenshots/05-smart-match-claim.png) |

| Carte interactive de Bizerte | Discussion privée & Rendez-vous |
|---|---|
| ![Carte interactive](screenshots/06-interactive-map.png) | ![Discussion privée](screenshots/07-private-chat.png) |

| Classement des héros | Connexion |
|---|---|
| ![Classement](screenshots/08-leaderboard.png) | ![Connexion](screenshots/01-login.png) |

| Tableau de bord Admin (KPI & Graphiques) | Statistiques par catégorie & Modération |
|---|---|
| ![Tableau de bord admin](screenshots/09-admin-dashboard.png) | ![Analytique admin](screenshots/10-admin-analytics.png) |

---

## Installation (WAMP)

1. Copier le dossier du projet dans `C:\wamp64\www\lqitha`.
2. Démarrer WAMP, ouvrir **phpMyAdmin** et importer `database/lqitha.sql`
   (le script crée la base `lqitha`, les tables et les données de démonstration).
3. Vérifier les paramètres de connexion dans `config/dbconnect.php`
   (`DB_PORT` : 3306 pour MySQL, 3307 pour MariaDB ; `DB_PASS` si root a un mot de passe).
4. Ouvrir <http://localhost/lqitha/>.

Prérequis : PHP ≥ 8.0 avec les extensions `pdo_mysql`, `fileinfo` et `gd` (activées par défaut dans WAMP).
Une connexion Internet est nécessaire pour les CDN (Bootstrap, Leaflet, Chart.js) et les tuiles de la carte.

### Comptes de démonstration

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Administratrice (Imen Jemmali) | `imenjemmali@lqitha.tn` | `Admin@123` |
| Membre (Hamza Allouche) | `hamza@lqitha.tn` | `Lqitha@123` |
| Membres | `khaled@lqitha.tn`, `amine@lqitha.tn`, `amen@lqitha.tn`, `nefzi@lqitha.tn` | `Lqitha@123` |

---

## Démo en 3 minutes

1. **Connexion** avec Hamza → bandeau « Bonne nouvelle : des correspondances pour vos annonces ! ».
2. Ouvrir son annonce *iPhone bleu trouvé devant le marché central* :
   - la **correspondance** avec l'iPhone perdu par Khaled au Vieux Port (≈ 400 m, score en %) ;
   - la **réclamation** de Khaled avec sa réponse à la question secrète.
3. **Accepter** la demande → une **discussion privée** s'ouvre entre Hamza et Khaled (l'annonce reste ouverte :
   d'autres personnes peuvent encore envoyer une demande, et Hamza peut discuter avec plusieurs en parallèle) :
   messages en direct, envoi de photos, **proposition de rendez-vous** (acceptée/refusée, puis épinglée),
   et « Ce n'est pas le bon objet » qui ferme seulement cette discussion.
   Après la remise réelle, Hamza clique sur **« Objet rendu à son propriétaire »** : l'annonce passe en « Rendu »,
   le héros gagne 10 points et les autres demandes sont clôturées (transaction SQL avec verrou `FOR UPDATE`).
   La discussion de démonstration avec Amine (sac à dos) contient une photo et un rendez-vous confirmé.
4. **Publier** un objet perdu (« J'ai perdu », catégorie *Lunettes*, repère sur la plage de Rimel, date d'il y a 5 jours)
   → redirection directe vers les correspondances trouvées.
5. **Carte** (marqueurs regroupés, filtres perdus/trouvés, « Autour de moi »), **Héros** (podium),
   **affiche imprimable avec QR code**, **mode sombre**.
6. Connexion **admin** → tableau de bord (graphiques Chart.js), gestion des utilisateurs et des catégories.

---

## Cahier des charges → réalisation

| Exigence | Où / comment |
|---|---|
| Site dynamique PHP + SQL | Toutes les pages sont générées à partir de la base MySQL |
| **PDO obligatoire** | `config/dbconnect.php` : constantes `define()`, `try/catch`, `FETCH_ASSOC`, `ERRMODE_EXCEPTION` |
| **PHTML obligatoire** | Chaque page = `page.php` (traitement) + `views/page.phtml` (affichage), via `views/layout.phtml` et `$template` |
| CRUD complet | Annonces (ajout, liste, détails, modification, suppression), réclamations, profil, catégories, utilisateurs |
| Authentification | `auth/register.php`, `auth/login.php`, `auth/logout.php`, `$_SESSION`, `password_hash()` / `password_verify()` |
| Photo obligatoire à l'inscription | `auth/register.php` + `upload_image()` (type réel vérifié avec `finfo`) |
| Connexion obligatoire avant de voir les publications | `includes/guards/auth.php` inclus dans toutes les pages ; `includes/guards/guest.php` empêche l'accès au login si connecté ; barre de navigation uniquement si session ouverte |
| Passage de variables entre pages | `posts/details.php?id=…` (`$_GET`), champs cachés (`$_POST`), `$_SESSION` |
| Type date | `date_create()`, `date_diff()` → « il y a 3 jours », dates en français |
| Injection SQL | 100 % requêtes préparées `prepare()` + `execute()` avec paramètres nommés |
| HTML5, CSS3, JavaScript, Bootstrap | Bootstrap 5.3 + Bootstrap Icons + `assets/css/style.css` + `assets/js/*.js` |
| Design responsive | Grilles Bootstrap, menu repliable, testé en 375 px |
| Fichier .sql | `database/lqitha.sql` |

## Bonus (au-delà du cours)

- 🧠 **Correspondances intelligentes** : distance calculée **en SQL avec la formule de Haversine**, cohérence des dates, score de 0 à 100 % (`includes/posts.php` → `find_matches()`). Le lieu est facultatif pour un objet perdu : sans repère, la correspondance se fait sur la catégorie et la date (score réduit).
- 🔐 **Preuve de propriété** : photo obligatoire pour un objet trouvé + question secrète facultative posée par la personne qui l'a trouvé ; les coordonnées ne sont partagées qu'après acceptation.
- 💬 **Discussion privée en direct** après l'acceptation d'une réclamation : rafraîchissement AJAX toutes les 3 s (`api/chat_poll.php`), accusés de lecture, badge de messages non lus, **photos privées** (stockées dans `uploads/chat`, accès direct interdit, servies par `chat/photo.php` uniquement aux deux participants), **propositions de rendez-vous** et annulation « Ce n'est pas le bon objet » (transaction : annonce rouverte, points retirés).
- 🔔 **Notifications en direct** sur toutes les pages (`api/notifications.php` + `assets/js/notifications.js`, toutes les 5 s) : nouveau message, réclamation reçue ou acceptée → notification en bas à droite, badges et titre de l'onglet mis à jour sans recharger, liste des discussions actualisée ; aucune notification en double grâce à un curseur partagé entre les onglets (`localStorage`).
- 🗺️ **Cartes Leaflet / OpenStreetMap** : choix du lieu par clic ou **géolocalisation**, carte globale avec regroupement de marqueurs.
- ⚡ **AJAX** : recherche et filtres en direct avec `fetch()` vers une **API JSON** (`api/search.php`), pagination sans rechargement, repli sans JavaScript.
- 💳 **Transactions PDO** (`beginTransaction` / `commit` / `rollBack`) + verrou `SELECT … FOR UPDATE` lors de l'acceptation d'une réclamation.
- 🏆 **Gamification** : points héros, badges, classement avec podium.
- 📄 **Affiche A4 imprimable avec QR code** menant à l'annonce.
- 📊 **Tableau de bord admin** avec **Chart.js** (activité sur 6 mois, catégories, taux de résolution, zones actives), gestion des rôles et des catégories.
- 🔑 **« Se souvenir de moi »** (case décochée par défaut) : jeton par appareil valable **7 jours glissants** (table `remember_tokens`, cookie `selector:validator` `HttpOnly` + `SameSite`, seul le **hash SHA-256** est stocké, jeton remplacé à chaque reconnexion, supprimé à la déconnexion ; changer son mot de passe déconnecte tous les autres appareils).
- 🛡️ **Sécurité** : jetons **CSRF** sur tous les formulaires, `session_regenerate_id()`, cookie `HttpOnly` + `SameSite`, protection **anti force brute** (5 essais / 5 min par IP), échappement XSS à l'affichage, vérification du **vrai type MIME** des images, noms de fichiers aléatoires, `.htaccess` interdisant l'exécution de scripts dans `uploads/` et l'accès direct à `config/`, `includes/`, `views/`.
- 🖼️ **Redimensionnement des images avec GD** (max 1200 px, correction de l'orientation EXIF).
- 🌙 **Mode sombre** mémorisé (`localStorage`), indicateur de robustesse du mot de passe, aperçu des images avant l'envoi, partage du lien (Web Share API).
- 🔗 **Clés étrangères** (`ON DELETE CASCADE` / `RESTRICT`) et index sur les demandes (une seule demande en cours par personne et par annonce, vérifiée en PHP).

---

## Structure

Le projet est rangé **par fonctionnalité**. Chaque page `.php` (traitement) a sa vue `.phtml` (affichage)
au même emplacement dans `views/`, et toutes les vues sont affichées dans `views/layout.phtml` via `$template`.

```
lqitha/
├── index.php                  Accueil : liste des annonces (recherche, filtres, pagination)
│
├── auth/                      Authentification
│   ├── login.php              Connexion (anti force brute)
│   ├── register.php           Inscription (photo obligatoire)
│   └── logout.php             Déconnexion
├── posts/                     Annonces
│   ├── add.php · edit.php     Publier / modifier (formulaire commun)
│   ├── details.php            Détails + correspondances + demandes
│   ├── delete.php · resolve.php
│   ├── map.php                Carte de toutes les annonces
│   └── poster.php             Affiche A4 avec QR code
├── claims/                    Demandes « C'est à moi ! » / « Je l'ai trouvé ! »
│   ├── create.php             Envoyer une demande
│   └── action.php             Accepter / refuser
├── chat/                      Discussions privées
│   ├── messages.php           Liste + discussion ouverte
│   ├── action.php             Envoyer, rendez-vous, confirmer la remise, fermer
│   └── photo.php              Photos privées (servies aux 2 participants uniquement)
├── users/                     Membres
│   ├── profile.php            Profil, mes annonces, mes demandes, paramètres
│   └── leaderboard.php        Classement des héros
├── admin/                     Administration (rôle admin)
│   ├── dashboard.php          Statistiques (Chart.js) + modération
│   ├── users.php              Gestion des membres
│   └── categories.php         CRUD des catégories
├── api/                       API JSON (AJAX)
│   ├── search.php             Recherche en direct
│   ├── chat_poll.php          Nouveaux messages d'une discussion
│   └── notifications.php      Notifications en direct
│
├── config/dbconnect.php       Connexion PDO (constantes, try/catch)
├── includes/                  Code partagé (accès direct interdit)
│   ├── bootstrap.php          Inclus en tête de chaque page : session, PDO, fonctions, BASE_URL
│   ├── functions.php          Fonctions utilitaires (test_input, CSRF, upload, dates...)
│   ├── posts.php              Requêtes des annonces (recherche, correspondances Haversine)
│   ├── chat.php               Requêtes des discussions et notifications
│   └── guards/                auth.php · admin.php · guest.php (contrôle d'accès)
├── views/                     Affichage (.phtml, accès direct interdit)
│   ├── layout.phtml           Structure commune (<head>, navbar, notifications, scripts)
│   ├── index.phtml
│   ├── auth/ posts/ chat/ users/ admin/     ← une vue par page, mêmes dossiers que les .php
│   └── partials/              Morceaux réutilisés : navbar, footer, cartes, bulles de discussion...
├── assets/                    css/ · js/ · img/
├── uploads/                   avatars/ · posts/ · chat/ (privé)
└── database/lqitha.sql        Base de données + données de démonstration
```

Les liens sont relatifs à la racine du projet grâce à la balise `<base href>` du layout (`BASE_URL`, calculée
dans `includes/bootstrap.php`) : le site fonctionne aussi bien dans `http://localhost/lqitha/` qu'à la racine d'un serveur.

Les photos des annonces de démonstration proviennent de Wikimedia Commons (licences libres) : voir [PHOTO_CREDITS.md](PHOTO_CREDITS.md).

---

## Déploiement en ligne & ouverture depuis GitHub

GitHub Pages ne peut pas exécuter PHP ni MySQL, mais vous pouvez ouvrir ou héberger le projet de trois façons :

1. **Directement depuis GitHub (GitHub Codespaces)** : sur la page du dépôt GitHub, cliquez sur **Code → Codespaces → Create codespace** (utilise `.devcontainer/devcontainer.json` et `docker-compose.yml` pour démarrer PHP 8.2, Apache, MariaDB et importer `database/lqitha.sql` automatiquement).
2. **En local avec Docker** : `docker compose up --build`, puis ouvrir <http://localhost:8080/>.
3. **Hébergement PHP/MySQL ou Cloud (Docker)** :
   - Sur un hébergeur PHP/MySQL classique (ex. InfinityFree), importer `database/lqitha.sql` et renseigner `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` dans `config/dbconnect.php` (ou via variables d'environnement).
   - Sur un hébergeur Docker connecté à GitHub (ex. Render, Railway), déployer avec le `Dockerfile` fourni et configurer les variables `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` (ou `MYSQL_URL` / `DATABASE_URL`) : le conteneur importe automatiquement `database/lqitha.sql` si la base est vide.
   - Ajoutez ensuite l'URL obtenue dans la section **About → Website** de votre dépôt GitHub pour l'ouvrir en un clic.

