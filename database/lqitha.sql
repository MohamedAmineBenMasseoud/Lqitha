-- =====================================================================
--  Lqitha (لقيتها) — Réseau d'objets perdus & trouvés de Bizerte
--  Base de données MySQL / MariaDB
--
--  Comptes de démonstration :
--    imenjemmali@lqitha.tn  / Admin@123    (administratrice — Imen Jemmali)
--    khaled@lqitha.tn       / Lqitha@123   (Khaled Ben Abdallah)
--    hamza@lqitha.tn        / Lqitha@123   (Hamza Allouche)
--    amine@lqitha.tn        / Lqitha@123   (Amine Ben Massaoud)
--    amen@lqitha.tn         / Lqitha@123   (Amen Arfaoui)
--    nefzi@lqitha.tn        / Lqitha@123   (Ahmed Nefzi)
-- =====================================================================

-- Réinstallation propre : on supprime la base si elle existe, puis on la recrée en UTF-8 (utf8mb4 : accents, arabe, emojis)
DROP DATABASE IF EXISTS lqitha;
CREATE DATABASE lqitha CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lqitha;

-- ---------------------------------------------------------------------
-- Utilisateurs
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom         VARCHAR(60)  NOT NULL,
    prenom      VARCHAR(60)  NOT NULL,
    email       VARCHAR(120) NOT NULL UNIQUE,
    telephone   VARCHAR(20)  NULL,
    password    VARCHAR(255) NOT NULL,              -- hash password_hash()
    avatar      VARCHAR(255) NOT NULL,              -- photo obligatoire à l'inscription
    role        ENUM('user','admin') NOT NULL DEFAULT 'user',
    points      INT UNSIGNED NOT NULL DEFAULT 0,    -- points "héros"
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Catégories d'objets
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom    VARCHAR(60) NOT NULL UNIQUE,
    icone  VARCHAR(50) NOT NULL DEFAULT 'bi-box-seam'  -- classe Bootstrap Icons
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Annonces (les "publications")
-- ---------------------------------------------------------------------
CREATE TABLE posts (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL,
    category_id      INT UNSIGNED NOT NULL,
    type             ENUM('perdu','trouve') NOT NULL,
    titre            VARCHAR(120) NOT NULL,
    description      TEXT NOT NULL,
    photo            VARCHAR(255) NULL,
    lieu             VARCHAR(150) NULL,             -- facultatif pour un objet perdu (lieu inconnu)
    lat              DECIMAL(9,6) NULL,             -- NULL = pas de repère sur la carte
    lng              DECIMAL(9,6) NULL,
    date_event       DATE NOT NULL,                 -- date de perte / de découverte
    secret_question  VARCHAR(255) NULL,             -- question de preuve (objets trouvés)
    status           ENUM('ouvert','rendu') NOT NULL DEFAULT 'ouvert',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    -- Supprimer un membre supprime ses annonces ; une catégorie utilisée ne peut pas être supprimée
    CONSTRAINT fk_posts_user     FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE,
    CONSTRAINT fk_posts_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    -- Index pour accélérer les filtres de la page d'accueil et le tri par date
    INDEX idx_posts_type_status (type, status),
    INDEX idx_posts_created (created_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Réclamations ("C'est à moi !" / "Je l'ai trouvé !")
-- ---------------------------------------------------------------------
CREATE TABLE claims (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id     INT UNSIGNED NOT NULL,
    claimer_id  INT UNSIGNED NOT NULL,
    reponse     VARCHAR(255) NULL,                  -- réponse à la question secrète
    message     TEXT NOT NULL,
    status      ENUM('en_attente','acceptee','conclue','refusee') NOT NULL DEFAULT 'en_attente',
                -- acceptee = discussion ouverte ; conclue = l'auteur a confirmé la remise de l'objet
    seen_at     DATETIME NULL,                      -- vue par l'auteur de l'annonce (éteint la cloche)
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Supprimer une annonce ou un membre supprime aussi les réclamations liées
    CONSTRAINT fk_claims_post    FOREIGN KEY (post_id)    REFERENCES posts(id) ON DELETE CASCADE,
    CONSTRAINT fk_claims_claimer FOREIGN KEY (claimer_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_claims_post_claimer (post_id, claimer_id)   -- plusieurs demandes possibles (une seule en cours à la fois, vérifié en PHP)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Messages : discussion privée ouverte entre l'auteur de l'annonce et
-- le réclamant dès que la réclamation est acceptée (1 discussion = 1 réclamation)
-- ---------------------------------------------------------------------
CREATE TABLE messages (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    claim_id       INT UNSIGNED NOT NULL,
    sender_id      INT UNSIGNED NULL,                 -- NULL = message automatique du système
    kind           ENUM('text','meetup','system') NOT NULL DEFAULT 'text',
    body           TEXT NULL,
    photo          VARCHAR(255) NULL,                 -- photo privée (uploads/chat, servie par chat/photo.php)
    meetup_at      DATETIME NULL,                     -- proposition de rendez-vous
    meetup_place   VARCHAR(150) NULL,
    meetup_status  ENUM('propose','accepte','refuse') NULL,
    read_at        DATETIME NULL,                     -- lu par le destinataire
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Supprimer une réclamation supprime sa discussion
    CONSTRAINT fk_messages_claim  FOREIGN KEY (claim_id)  REFERENCES claims(id) ON DELETE CASCADE,
    CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES users(id)  ON DELETE CASCADE,
    -- Index pour charger rapidement les messages d'une discussion, dans l'ordre
    INDEX idx_messages_claim (claim_id, id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Tentatives de connexion (protection anti force brute)
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45)  NOT NULL,
    email         VARCHAR(120) NULL,
    attempted_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Index pour compter rapidement les échecs récents d'une adresse IP
    INDEX idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- « Se souvenir de moi » : un jeton par appareil, valable 7 jours glissants
-- Cookie = selector:validator. On ne stocke que le hash SHA-256 du validator :
-- une fuite de la base ne permet donc pas de fabriquer un cookie valide.
-- ---------------------------------------------------------------------
CREATE TABLE remember_tokens (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    selector    CHAR(24)     NOT NULL UNIQUE,      -- identifiant public du jeton (recherche)
    token_hash  CHAR(64)     NOT NULL,             -- hash('sha256', validator)
    user_agent  VARCHAR(255) NULL,                 -- navigateur, pour information
    expires_at  DATETIME     NOT NULL,             -- repoussé de 7 jours à chaque visite
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Supprimer un membre supprime ses jetons (il est déconnecté de tous ses appareils)
    CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_remember_expires (expires_at)
) ENGINE=InnoDB;

-- =====================================================================
-- Données de démonstration
-- =====================================================================

-- Catégories (avec leur icône Bootstrap Icons)
INSERT INTO categories (id, nom, icone) VALUES
(1,  'Téléphone',          'bi-phone'),
(2,  'Clés',               'bi-key'),
(3,  'Portefeuille',       'bi-wallet2'),
(4,  'Papiers d''identité', 'bi-person-vcard'),
(5,  'Sac',                'bi-backpack2'),
(6,  'Animal',             'bi-heart'),
(7,  'Bijoux',             'bi-gem'),
(8,  'Lunettes',           'bi-eyeglasses'),
(9,  'Électronique',       'bi-laptop'),
(10, 'Accessoires',        'bi-umbrella'),
(11, 'Autre',              'bi-box-seam');

-- Mots de passe : Admin@123 (admin) / Lqitha@123 (les autres)
INSERT INTO users (id, nom, prenom, email, telephone, password, avatar, role, points, created_at) VALUES
-- Téléphones au format accepté par l'application : 8 chiffres commençant par 2 à 9 (72 = fixe de Bizerte)
-- Points : Khaled a rendu le portefeuille (réclamation 3), Hamza la CIN et le sac (réclamations 2 et 4)
(1, 'Jemmali',      'Imen',   'imenjemmali@lqitha.tn', '72431500', '$2y$10$wJqToT7MnVcIshXM8Z319eabv7BiN.OkY/fwFvmLGwE6zTmDLf4J6', 'demo_imen.svg',   'admin', 0,  DATE_SUB(NOW(), INTERVAL 150 DAY)),
(2, 'Ben Abdallah', 'Khaled', 'khaled@lqitha.tn',      '98412365', '$2y$10$IGTCESIq.swUESe8SO5mwuPqLcSc0yVOk7zqNWx3cz.zcx5VRHKFy', 'demo_khaled.svg', 'user',  10, DATE_SUB(NOW(), INTERVAL 140 DAY)),
(3, 'Allouche',     'Hamza',  'hamza@lqitha.tn',       '55210478', '$2y$10$IGTCESIq.swUESe8SO5mwuPqLcSc0yVOk7zqNWx3cz.zcx5VRHKFy', 'demo_hamza.svg',  'user',  20, DATE_SUB(NOW(), INTERVAL 135 DAY)),
(4, 'Ben Massaoud', 'Amine',  'amine@lqitha.tn',       '24689103', '$2y$10$IGTCESIq.swUESe8SO5mwuPqLcSc0yVOk7zqNWx3cz.zcx5VRHKFy', 'demo_amine.svg',  'user',  0,  DATE_SUB(NOW(), INTERVAL 120 DAY)),
(5, 'Arfaoui',      'Amen',   'amen@lqitha.tn',        '50987214', '$2y$10$IGTCESIq.swUESe8SO5mwuPqLcSc0yVOk7zqNWx3cz.zcx5VRHKFy', 'demo_amen.svg',   'user',  0,  DATE_SUB(NOW(), INTERVAL 90 DAY)),
(6, 'Nefzi',        'Ahmed',  'nefzi@lqitha.tn',       NULL,       '$2y$10$IGTCESIq.swUESe8SO5mwuPqLcSc0yVOk7zqNWx3cz.zcx5VRHKFy', 'demo_ahmed.svg',  'user',  0,  DATE_SUB(NOW(), INTERVAL 145 DAY));

-- Annonces : dates calculées par rapport à aujourd'hui (DATE_SUB) pour que la démo reste toujours récente
INSERT INTO posts (id, user_id, category_id, type, titre, description, photo, lieu, lat, lng, date_event, secret_question, status, created_at) VALUES
(1, 2, 1, 'perdu', 'iPhone 13 bleu avec coque transparente',
 'J''ai perdu mon iPhone 13 bleu (coque transparente, une carte de bus glissée derrière) en me promenant au Vieux Port vers 18h. Il était presque déchargé. Petite récompense pour la personne qui le retrouve !',
 NULL, 'Vieux Port, Bizerte', 37.274400, 9.873300, DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 46 HOUR)),

(2, 3, 1, 'trouve', 'iPhone bleu trouvé devant le marché central',
 'Trouvé un iPhone bleu par terre devant l''entrée du marché central. Je le garde en sécurité. Prouvez qu''il est à vous en répondant à la question secrète !',
 NULL, 'Marché central, Bizerte', 37.272200, 9.869400, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Quel est le fond d''écran de l''écran de verrouillage ?', 'ouvert', DATE_SUB(NOW(), INTERVAL 22 HOUR)),

(3, 4, 2, 'perdu', 'Trousseau de 3 clés perdu sur la Corniche',
 'Perdu mon trousseau (clés de la maison, de la boîte aux lettres et d''un cadenas) pendant mon jogging du matin sur la Corniche, entre l''hôtel et la plage.',
 NULL, 'La Corniche, Bizerte', 37.290500, 9.860300, DATE_SUB(CURDATE(), INTERVAL 3 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 70 HOUR)),

(4, 5, 2, 'trouve', 'Trousseau de clés trouvé sur un banc de la Corniche',
 'Un trousseau de clés avec un porte-clé coloré était posé sur un banc face à la mer. Je l''ai récupéré pour éviter qu''il ne disparaisse.',
 NULL, 'La Corniche, Bizerte', 37.292100, 9.857800, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Quelle est la couleur du porte-clé ?', 'ouvert', DATE_SUB(NOW(), INTERVAL 40 HOUR)),

(5, 6, 4, 'perdu', 'Carte d''identité nationale perdue près de la gare',
 'Ma CIN est tombée de ma poche près de la gare de Bizerte. Indispensable pour mes démarches, merci d''avance !',
 NULL, 'Gare ferroviaire, Bizerte', 37.268000, 9.867500, DATE_SUB(CURDATE(), INTERVAL 40 DAY), NULL, 'rendu', DATE_SUB(NOW(), INTERVAL 40 DAY)),

(6, 3, 6, 'trouve', 'Chat siamois aux yeux bleus',
 'Un chat siamois très calme et visiblement domestique erre dans notre rue depuis deux jours. Il a un collier. Je le nourris en attendant de retrouver sa famille.',
 NULL, 'Aïn Mariem, Bizerte', 37.283400, 9.851700, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'Comment s''appelle le chat et de quelle couleur est son collier ?', 'ouvert', DATE_SUB(NOW(), INTERVAL 4 DAY)),

(7, 2, 3, 'trouve', 'Portefeuille marron trouvé à la faculté',
 'Portefeuille en cuir marron trouvé dans l''amphithéâtre après le cours de 10h. Il contient des cartes.',
 NULL, 'Faculté des Sciences, Zarzouna', 37.266500, 9.885500, DATE_SUB(CURDATE(), INTERVAL 70 DAY), 'Quel nom est écrit sur la carte étudiant ?', 'rendu', DATE_SUB(NOW(), INTERVAL 70 DAY)),

(8, 5, 8, 'perdu', 'Lunettes de vue noires',
 'J''ai oublié mes lunettes de vue (monture noire, dans leur étui) sur la plage de Rimel en fin d''après-midi. Sans elles je ne vois plus rien !',
 NULL, 'Plage de Rimel', 37.259500, 9.913500, DATE_SUB(CURDATE(), INTERVAL 5 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 5 DAY)),

(9, 4, 5, 'perdu', 'Sac à dos noir avec mes cours de DSI',
 'Oublié mon sac à dos noir dans un louage Tunis → Bizerte. Il contient tous mes cours et un chargeur de PC.',
 NULL, 'Station de louages, Bizerte', 37.266800, 9.870200, DATE_SUB(CURDATE(), INTERVAL 100 DAY), NULL, 'rendu', DATE_SUB(NOW(), INTERVAL 100 DAY)),

(10, 6, 9, 'trouve', 'Écouteurs sans fil dans leur boîtier blanc',
 'Trouvé des écouteurs sans fil dans leur boîtier blanc sur un banc de l''avenue Habib Bourguiba, devant la pharmacie.',
 NULL, 'Avenue Habib Bourguiba, Bizerte', 37.274800, 9.871200, CURDATE(), 'Quel nom apparaît quand on les connecte en Bluetooth ?', 'ouvert', DATE_SUB(NOW(), INTERVAL 3 HOUR)),

(11, 5, 7, 'perdu', 'Bracelet en argent gravé',
 'Bracelet fin en argent avec une gravure à l''intérieur. Grande valeur sentimentale, c''était un cadeau de ma grand-mère.',
 NULL, 'Zarzouna', 37.256000, 9.888000, DATE_SUB(CURDATE(), INTERVAL 12 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 12 DAY)),

(12, 3, 10, 'perdu', 'Parapluie rouge oublié dans un louage',
 'Parapluie rouge pliable oublié dans un louage arrivé à Bizerte vers 8h. Pas cher mais je l''aime bien !',
 NULL, 'Station de louages, Bizerte', 37.266800, 9.870200, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 20 HOUR)),

(13, 6, 2, 'trouve', 'Clé de voiture Kia trouvée au parking',
 'Clé de voiture Kia avec télécommande trouvée au parking près de la médina.',
 NULL, 'Parking de la Médina, Bizerte', 37.275200, 9.872000, DATE_SUB(CURDATE(), INTERVAL 130 DAY), 'De quelle couleur est la voiture ?', 'rendu', DATE_SUB(NOW(), INTERVAL 130 DAY)),

(14, 4, 1, 'trouve', 'Samsung Galaxy trouvé dans un taxi',
 'Le chauffeur de taxi m''a confié un Samsung Galaxy oublié sur la banquette arrière.',
 NULL, 'Bizerte centre', 37.273500, 9.870500, DATE_SUB(CURDATE(), INTERVAL 65 DAY), 'Quel est le fond d''écran du téléphone ?', 'rendu', DATE_SUB(NOW(), INTERVAL 65 DAY)),

(15, 2, 6, 'perdu', 'Chien berger allemand « Rex »',
 'Notre chien Rex (berger allemand, 3 ans, très gentil) s''est échappé du jardin. Il porte un collier marron. Appelez-nous si vous le voyez !',
 NULL, 'Menzel Jemil', 37.239300, 9.915000, DATE_SUB(CURDATE(), INTERVAL 20 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 20 DAY)),

(16, 6, 3, 'perdu', 'Portefeuille noir avec permis de conduire',
 'Portefeuille noir perdu en sortant d''un café du centre-ville. Il contient mon permis de conduire et ma carte bancaire (déjà bloquée).',
 NULL, 'Bizerte centre', 37.273000, 9.874000, DATE_SUB(CURDATE(), INTERVAL 6 DAY), NULL, 'ouvert', DATE_SUB(NOW(), INTERVAL 6 DAY)),

(17, 4, 8, 'trouve', 'Lunettes de vue trouvées sur la plage',
 'Des lunettes de vue dans un étui étaient posées sur le sable près du poste de secours de Rimel.',
 NULL, 'Plage de Rimel', 37.260100, 9.912000, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'Qu''est-ce qui est gravé à l''intérieur des branches ?', 'ouvert', DATE_SUB(NOW(), INTERVAL 4 DAY));

-- Photos de démonstration (uploads/posts/seed_<id>.jpg — Wikimedia Commons, voir PHOTO_CREDITS.md).
-- L'annonce 5 (CIN) n'a volontairement pas de photo : on ne publie pas la photo d'une pièce d'identité.
-- (updated_at est remis à NULL explicitement, sinon ON UPDATE marquerait les annonces comme "modifiées")
UPDATE posts SET photo = CONCAT('seed_', id, '.jpg'), updated_at = NULL WHERE id <> 5;

-- Réclamations : en attente, acceptées (discussion ouverte) ou conclues (objet rendu)
INSERT INTO claims (id, post_id, claimer_id, reponse, message, status, created_at) VALUES
(1, 2, 2, 'Une photo de mon chat roux sur la plage de Sidi Salem',
 'Bonjour ! Je pense que c''est mon téléphone, je l''ai perdu au Vieux Port avant-hier. Merci infiniment de l''avoir gardé.',
 'en_attente', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(2, 5, 3, NULL,
 'J''ai trouvé une CIN à votre nom sur un banc devant la gare. Je peux vous la déposer au centre-ville.',
 'conclue', DATE_SUB(NOW(), INTERVAL 39 DAY)),
(3, 7, 4, 'Amine Ben Massaoud — DSI21',
 'C''est mon portefeuille ! Je l''ai perdu en sortant de l''amphi.',
 'conclue', DATE_SUB(NOW(), INTERVAL 69 DAY)),
(4, 9, 3, NULL,
 'Un sac à dos noir a été oublié dans le louage où j''étais, il contient des cours de DSI. Je l''ai gardé.',
 'conclue', DATE_SUB(NOW(), INTERVAL 99 DAY)),
(5, 4, 4, 'Jaune et noir, c''est un porte-clé du CAB',
 'Ce sont mes clés, perdues pendant mon jogging ! Mon annonce est aussi sur Lqitha.',
 'en_attente', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 6, 6, 'Il s''appelle Simba, collier bleu',
 'Je crois que c''est le chat de ma voisine, je peux passer le voir ?',
 'en_attente', DATE_SUB(NOW(), INTERVAL 2 DAY));

-- Discussions de démonstration (réclamations acceptées 2, 3 et 4)
-- Réclamation 2 : CIN d'Ahmed (6) retrouvée par Hamza (3) — rendez-vous confirmé
INSERT INTO messages (claim_id, sender_id, kind, body, photo, meetup_at, meetup_place, meetup_status, read_at, created_at) VALUES
(2, NULL, 'system', 'Réclamation acceptée ! Utilisez cette discussion pour vérifier l''objet et organiser la remise.', NULL, NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 2 HOUR),
(2, 3, 'text', 'Bonjour Ahmed ! J''ai bien votre carte. Juste pour être sûr : quelle ville de naissance est indiquée dessus ?', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 150 MINUTE, DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 140 MINUTE),
(2, 6, 'text', 'Bonjour Hamza, merci infiniment ! C''est Bizerte 😊', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 170 MINUTE, DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 160 MINUTE),
(2, 3, 'meetup', 'Je peux vous la rendre demain en fin de journée.', NULL,
 DATE(DATE_SUB(NOW(), INTERVAL 38 DAY)) + INTERVAL 18 HOUR, 'Café de la gare, Bizerte', 'accepte',
 DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 190 MINUTE, DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 175 MINUTE),
(2, NULL, 'system', 'Rendez-vous confirmé.', NULL, NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 191 MINUTE),
(2, 6, 'text', 'Parfait, à demain !', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 200 MINUTE, DATE_SUB(NOW(), INTERVAL 39 DAY) + INTERVAL 192 MINUTE),
(2, 6, 'text', 'Merci encore Hamza, vous m''avez évité des semaines de démarches 🙏', NULL, NULL, NULL, NULL,
 NULL, DATE_SUB(NOW(), INTERVAL 38 DAY) + INTERVAL 3 HOUR),

-- Réclamation 4 : sac d'Amine (4) retrouvé par Hamza (3) — avec photo
(4, NULL, 'system', 'Réclamation acceptée ! Utilisez cette discussion pour vérifier l''objet et organiser la remise.', NULL, NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 1 HOUR),
(4, 3, 'text', 'Voici une photo du sac pour être sûr que c''est le bon :', 'seed_chat_1.jpg', NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 80 MINUTE, DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 70 MINUTE),
(4, 4, 'text', 'Oui c''est bien le mien ! Il y a un classeur bleu avec « Atelier Web » écrit dessus ?', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 95 MINUTE, DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 85 MINUTE),
(4, 3, 'text', 'Exactement 😄', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 100 MINUTE, DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 96 MINUTE),
(4, 4, 'meetup', NULL, NULL,
 DATE(DATE_SUB(NOW(), INTERVAL 98 DAY)) + INTERVAL 8 HOUR, 'Station de louages, Bizerte', 'accepte',
 DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 120 MINUTE, DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 110 MINUTE),
(4, NULL, 'system', 'Rendez-vous confirmé.', NULL, NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 99 DAY) + INTERVAL 121 MINUTE),

-- Réclamation 3 : portefeuille d'Amine (4) retrouvé par Khaled (2)
(3, NULL, 'system', 'Réclamation acceptée ! Utilisez cette discussion pour vérifier l''objet et organiser la remise.', NULL, NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 69 DAY) + INTERVAL 1 HOUR),
(3, 4, 'text', 'Merci Khaled ! Je peux passer le récupérer demain à la fac ?', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 69 DAY) + INTERVAL 90 MINUTE, DATE_SUB(NOW(), INTERVAL 69 DAY) + INTERVAL 80 MINUTE),
(3, 2, 'text', 'Avec plaisir, devant l''amphi A à 10h 👍', NULL, NULL, NULL, NULL,
 DATE_SUB(NOW(), INTERVAL 69 DAY) + INTERVAL 100 MINUTE, DATE_SUB(NOW(), INTERVAL 69 DAY) + INTERVAL 95 MINUTE);

-- Confirmation de la remise par l'auteur de l'annonce (clôture les annonces 5, 7 et 9)
INSERT INTO messages (claim_id, sender_id, kind, body, created_at) VALUES
(2, NULL, 'system', '🎉 Objet récupéré ! L''annonce est clôturée. +10 points héros pour Hamza.',
 DATE_SUB(NOW(), INTERVAL 38 DAY) + INTERVAL 2 HOUR),
(4, NULL, 'system', '🎉 Objet récupéré ! L''annonce est clôturée. +10 points héros pour Hamza.',
 DATE(DATE_SUB(NOW(), INTERVAL 98 DAY)) + INTERVAL 8 HOUR + INTERVAL 20 MINUTE),
(3, NULL, 'system', '🎉 Objet rendu à son propriétaire ! L''annonce est clôturée. +10 points héros pour l''auteur de l''annonce.',
 DATE_SUB(NOW(), INTERVAL 68 DAY) + INTERVAL 10 HOUR);
