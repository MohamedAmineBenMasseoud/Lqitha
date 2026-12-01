<?php
/**
 * Discussions privées : une discussion par réclamation acceptée,
 * entre l'auteur de l'annonce et la personne qui l'a réclamée.
 */

/** Requête de base : une discussion vue par l'utilisateur :me (l'autre participant = u). */
function conversation_select_sql(): string
{
    // IF() choisit l'autre participant : le réclamant si je suis l'auteur, l'auteur sinon.
    // Une discussion existe dès que la réclamation est acceptée (ou qu'un message y a été écrit).
    return "SELECT c.id AS claim_id, c.status AS claim_status, c.claimer_id,
                   p.id AS post_id, p.user_id AS owner_id, p.titre, p.type, p.photo AS post_photo,
                   p.status AS post_status, cat.icone,
                   u.id AS other_id, u.prenom, u.nom, u.avatar, u.email, u.telephone
            FROM claims c
            JOIN posts p ON p.id = c.post_id
            JOIN categories cat ON cat.id = p.category_id
            JOIN users u ON u.id = IF(p.user_id = :me1, c.claimer_id, p.user_id)
            WHERE (p.user_id = :me2 OR c.claimer_id = :me3)
              AND (c.status IN ('acceptee', 'conclue') OR EXISTS (SELECT 1 FROM messages mx WHERE mx.claim_id = c.id))";
}

/**
 * Une discussion, seulement si l'utilisateur y participe (sinon false).
 *   can_write   : on peut encore écrire (demande acceptée, ou objet rendu : messages de remerciement)
 *   can_confirm : l'auteur peut confirmer la remise (demande acceptée et annonce encore ouverte)
 *   can_cancel  : "Ce n'est pas le bon objet" possible (demande acceptée, remise pas encore confirmée)
 */
function get_conversation(PDO $pdo, int $claimId, int $userId)
{
    $stmt = $pdo->prepare(conversation_select_sql() . ' AND c.id = :claim');
    $stmt->execute(['me1' => $userId, 'me2' => $userId, 'me3' => $userId, 'claim' => $claimId]);
    $conv = $stmt->fetch();
    // On calcule les droits de l'utilisateur sur cette discussion
    if ($conv) {
        $conv['is_owner'] = (int) $conv['owner_id'] === $userId;
        $conv['can_write'] = in_array($conv['claim_status'], ['acceptee', 'conclue'], true);
        $conv['can_cancel'] = $conv['claim_status'] === 'acceptee' && $conv['post_status'] === 'ouvert';
        $conv['can_confirm'] = $conv['is_owner'] && $conv['can_cancel'];
    }
    return $conv;
}

/** Libellé du bouton de confirmation selon le type d'annonce (l'auteur récupère / rend l'objet). */
function received_label(string $postType): string
{
    return $postType === 'perdu' ? "J'ai récupéré mon objet" : 'Objet rendu à son propriétaire';
}

/** Toutes mes discussions, la plus récente en premier, avec le dernier message et les non-lus. */
function list_conversations(PDO $pdo, int $userId): array
{
    // conv = mes discussions ; lm = leur dernier message ; unread = messages reçus non lus
    $sql = "SELECT conv.*, lm.kind AS last_kind, lm.body AS last_body, lm.photo AS last_photo,
                   lm.sender_id AS last_sender, lm.created_at AS last_at,
                   (SELECT COUNT(*) FROM messages mu
                    WHERE mu.claim_id = conv.claim_id AND mu.read_at IS NULL
                      AND mu.sender_id IS NOT NULL AND mu.sender_id <> :me4) AS unread
            FROM (" . conversation_select_sql() . ") AS conv
            LEFT JOIN messages lm ON lm.id = (SELECT MAX(m2.id) FROM messages m2 WHERE m2.claim_id = conv.claim_id)
            ORDER BY COALESCE(lm.created_at, '1970-01-01') DESC, conv.claim_id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['me1' => $userId, 'me2' => $userId, 'me3' => $userId, 'me4' => $userId]);
    return $stmt->fetchAll();
}

/** Messages d'une discussion (après l'identifiant $afterId pour le rafraîchissement). */
function fetch_messages(PDO $pdo, int $claimId, int $afterId = 0): array
{
    // LIMIT 500 : protège contre le chargement d'un historique trop long
    $stmt = $pdo->prepare(
        'SELECT m.*, u.prenom, u.avatar
         FROM messages m LEFT JOIN users u ON u.id = m.sender_id
         WHERE m.claim_id = :claim AND m.id > :after
         ORDER BY m.id
         LIMIT 500'
    );
    $stmt->execute(['claim' => $claimId, 'after' => $afterId]);
    return $stmt->fetchAll();
}

/** Propositions de rendez-vous (leur statut peut changer : on les renvoie à chaque rafraîchissement). */
function fetch_meetups(PDO $pdo, int $claimId): array
{
    $stmt = $pdo->prepare(
    // Le kind 'meetup' désigne une proposition de rendez-vous
        "SELECT m.*, u.prenom, u.avatar FROM messages m LEFT JOIN users u ON u.id = m.sender_id
         WHERE m.claim_id = :claim AND m.kind = 'meetup' ORDER BY m.id"
    );
    $stmt->execute(['claim' => $claimId]);
    return $stmt->fetchAll();
}

/** Dernier rendez-vous confirmé (épinglé en haut de la discussion). */
function confirmed_meetup(PDO $pdo, int $claimId)
{
    // On garde seulement le plus récent des rendez-vous acceptés
    $stmt = $pdo->prepare(
        "SELECT * FROM messages WHERE claim_id = :claim AND kind = 'meetup' AND meetup_status = 'accepte'
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute(['claim' => $claimId]);
    return $stmt->fetch();
}

/** Marque comme lus les messages reçus dans une discussion. */
function mark_read(PDO $pdo, int $claimId, int $userId): void
{
    // On ne marque que les messages des AUTRES (sender_id différent de moi, hors messages système)
    $pdo->prepare(
        'UPDATE messages SET read_at = NOW()
         WHERE claim_id = :claim AND read_at IS NULL AND sender_id IS NOT NULL AND sender_id <> :me'
    )->execute(['claim' => $claimId, 'me' => $userId]);
}

/** Nombre total de messages non lus (badge de la barre de navigation). */
function unread_messages_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM messages m
         JOIN claims c ON c.id = m.claim_id
         JOIN posts p ON p.id = c.post_id
         WHERE m.read_at IS NULL AND m.sender_id IS NOT NULL AND m.sender_id <> :me1
           AND (p.user_id = :me2 OR c.claimer_id = :me3)'
    );
    $stmt->execute(['me1' => $userId, 'me2' => $userId, 'me3' => $userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Notifications en direct : nouveaux événements depuis les curseurs $sinceMsg / $sinceClaim.
 *   - message reçu (texte, photo, rendez-vous) dans une de mes discussions ;
 *   - ma réclamation a été acceptée (1er message système de la discussion où je suis le réclamant) ;
 *   - nouvelle réclamation sur une de mes annonces.
 * Retourne ['events' => [...], 'last_msg' => id, 'last_claim' => id].
 */
function live_events(PDO $pdo, int $userId, int $sinceMsg, int $sinceClaim): array
{
    $events = [];

    // Curseurs actuels (les plus grands identifiants qui me concernent)
    // Dernier message de mes discussions
    $stmt = $pdo->prepare(
        'SELECT COALESCE(MAX(m.id), 0) FROM messages m
         JOIN claims c ON c.id = m.claim_id JOIN posts p ON p.id = c.post_id
         WHERE p.user_id = :me1 OR c.claimer_id = :me2'
    );
    $stmt->execute(['me1' => $userId, 'me2' => $userId]);
    $lastMsg = (int) $stmt->fetchColumn();

    // Dernière réclamation reçue sur mes annonces
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(c.id), 0) FROM claims c JOIN posts p ON p.id = c.post_id WHERE p.user_id = :me');
    $stmt->execute(['me' => $userId]);
    $lastClaim = (int) $stmt->fetchColumn();

    // Premier appel (curseur négatif) : on mémorise seulement où on en est
    if ($sinceMsg < 0 || $sinceClaim < 0) {
        return ['events' => [], 'last_msg' => $lastMsg, 'last_claim' => $lastClaim];
    }

    // 1) Messages reçus + acceptation de ma réclamation
    // Messages des autres non lus, ou 1er message système d'une discussion où je suis le réclamant
    $stmt = $pdo->prepare(
        "SELECT m.id, m.claim_id, m.kind, m.body, m.photo,
                TIMESTAMPDIFF(SECOND, m.created_at, NOW()) AS age,
                p.titre, u.prenom, u.nom, u.avatar
         FROM messages m
         JOIN claims c ON c.id = m.claim_id
         JOIN posts p ON p.id = c.post_id
         JOIN users u ON u.id = IF(m.sender_id IS NULL, p.user_id, m.sender_id)
         WHERE m.id > :since
           AND (p.user_id = :me1 OR c.claimer_id = :me2)
           AND (
                (m.sender_id IS NOT NULL AND m.sender_id <> :me3 AND m.read_at IS NULL)
             OR (m.sender_id IS NULL AND c.claimer_id = :me4
                 AND m.id = (SELECT MIN(m2.id) FROM messages m2 WHERE m2.claim_id = m.claim_id))
           )
         ORDER BY m.id
         LIMIT 5"
    );
    $stmt->execute(['since' => $sinceMsg, 'me1' => $userId, 'me2' => $userId, 'me3' => $userId, 'me4' => $userId]);
    // Texte court de la notification selon le type de message
    foreach ($stmt->fetchAll() as $m) {
        if ($m['kind'] === 'system') {
            $text = '🎉 Votre réclamation a été acceptée ! Discutez pour organiser la remise.';
        } elseif ($m['kind'] === 'meetup') {
            $text = '📅 Proposition de rendez-vous';
        } elseif ($m['photo'] && !$m['body']) {
            $text = '📷 Photo';
        } else {
            $text = ($m['photo'] ? '📷 ' : '') . excerpt((string) $m['body'], 90);
        }
    // Événement au format attendu par assets/js/notifications.js
        $events[] = [
            'key'      => 'm' . $m['id'],
            'type'     => $m['kind'] === 'system' ? 'accepted' : 'message',
            'claim_id' => (int) $m['claim_id'],
            'title'    => $m['prenom'] . ' ' . $m['nom'],
            'subtitle' => $m['titre'],
            'text'     => $text,
            'avatar'   => avatar_url($m['avatar']),
            'url'      => 'chat/messages.php?c=' . (int) $m['claim_id'],
            'age'      => (int) $m['age'],
        ];
    }

    // 2) Nouvelles réclamations sur mes annonces
    $stmt = $pdo->prepare(
        "SELECT c.id, c.post_id, c.message, TIMESTAMPDIFF(SECOND, c.created_at, NOW()) AS age,
                p.titre, p.type, u.prenom, u.nom, u.avatar
         FROM claims c
         JOIN posts p ON p.id = c.post_id
         JOIN users u ON u.id = c.claimer_id
         WHERE p.user_id = :me AND c.id > :since AND c.status = 'en_attente'
         ORDER BY c.id
         LIMIT 5"
    );
    $stmt->execute(['me' => $userId, 'since' => $sinceClaim]);
    // Une notification par nouvelle réclamation
    foreach ($stmt->fetchAll() as $c) {
        $events[] = [
            'key'      => 'c' . $c['id'],
            'type'     => 'claim',
            'claim_id' => (int) $c['id'],
            'title'    => $c['prenom'] . ' ' . $c['nom'],
            'subtitle' => $c['titre'],
            'text'     => ($c['type'] === 'trouve' ? '🙋 « C\'est à moi ! » — ' : '🙌 « Je l\'ai trouvé ! » — ') . excerpt($c['message'], 70),
            'avatar'   => avatar_url($c['avatar']),
            'url'      => 'posts/details.php?id=' . (int) $c['post_id'] . '#claims',
            'age'      => (int) $c['age'],
        ];
    }

    return ['events' => $events, 'last_msg' => $lastMsg, 'last_claim' => $lastClaim];
}

/** Ajoute un message automatique (système) dans une discussion. */
function add_system_message(PDO $pdo, int $claimId, string $text): void
{
    // sender_id = NULL : message écrit par l'application et non par un membre
    $pdo->prepare("INSERT INTO messages (claim_id, sender_id, kind, body) VALUES (:claim, NULL, 'system', :body)")
        ->execute(['claim' => $claimId, 'body' => $text]);
}

/**
 * "Ce n'est pas le bon objet" : ferme cette discussion (la demande passe en "refusée").
 * L'annonce reste ouverte pour les autres demandes ; aucun point n'est en jeu à ce stade.
 */
function cancel_handover(PDO $pdo, array $conv, array $user): bool
{
    // La condition status = 'acceptee' empêche d'annuler deux fois (ou une demande déjà conclue)
    $stmt = $pdo->prepare("UPDATE claims SET status = 'refusee' WHERE id = :claim AND status = 'acceptee'");
    $stmt->execute(['claim' => $conv['claim_id']]);
    // Aucune ligne modifiée : la demande n'était plus « acceptée »
    if ($stmt->rowCount() === 0) {
        return false;
    }
    add_system_message($pdo, (int) $conv['claim_id'],
        $user['prenom'] . " a indiqué que ce n'est pas le bon objet. Cette discussion est fermée ; l'annonce reste ouverte.");
    return true;
}

/**
 * L'auteur confirme que l'objet a RÉELLEMENT été remis (après la discussion / le rendez-vous).
 * Tout se fait dans une TRANSACTION :
 *   - cette demande passe en "conclue" et l'annonce en "rendu" ;
 *   - le héros (celui qui avait l'objet entre les mains) gagne ses points ;
 *   - toutes les autres demandes encore ouvertes sont clôturées (avec un message dans leur discussion).
 */
function confirm_received(PDO $pdo, array $conv): bool
{
    try {
        $pdo->beginTransaction();

        // Verrou sur l'annonce : deux confirmations simultanées sont impossibles
        $lock = $pdo->prepare('SELECT status FROM posts WHERE id = :post FOR UPDATE');
        $lock->execute(['post' => $conv['post_id']]);
        $claimLock = $pdo->prepare('SELECT status FROM claims WHERE id = :claim FOR UPDATE');
        $claimLock->execute(['claim' => $conv['claim_id']]);
    // L'annonce doit être encore ouverte et la demande encore acceptée
        if ($lock->fetchColumn() !== 'ouvert' || $claimLock->fetchColumn() !== 'acceptee') {
            $pdo->rollBack();
            return false;
        }

    // Le héros : l'auteur d'une annonce « trouvé », ou le réclamant d'une annonce « perdu »
        $heroId = $conv['type'] === 'trouve' ? (int) $conv['owner_id'] : (int) $conv['claimer_id'];

    // Clôture de la demande et de l'annonce, puis attribution des points
        $pdo->prepare("UPDATE claims SET status = 'conclue' WHERE id = :claim")->execute(['claim' => $conv['claim_id']]);
        $pdo->prepare("UPDATE posts SET status = 'rendu' WHERE id = :post")->execute(['post' => $conv['post_id']]);
        $pdo->prepare('UPDATE users SET points = points + :pts WHERE id = :hero')
            ->execute(['pts' => POINTS_PER_RETURN, 'hero' => $heroId]);

        // Les autres demandes encore ouvertes sur cette annonce sont clôturées
        $others = $pdo->prepare(
            "SELECT id, status FROM claims WHERE post_id = :post AND id <> :claim AND status IN ('en_attente', 'acceptee')"
        );
        $others->execute(['post' => $conv['post_id'], 'claim' => $conv['claim_id']]);
        foreach ($others->fetchAll() as $other) {
            $pdo->prepare("UPDATE claims SET status = 'refusee' WHERE id = :id")->execute(['id' => $other['id']]);
            if ($other['status'] === 'acceptee') {
                add_system_message($pdo, (int) $other['id'], "L'annonce est clôturée : l'objet a été rendu à une autre personne. Merci pour votre aide !");
            }
        }

    // Message de félicitations dans la discussion concernée
        $heroName = $heroId === (int) $conv['owner_id'] ? 'l\'auteur de l\'annonce' : $conv['prenom'];
        add_system_message($pdo, (int) $conv['claim_id'], $conv['type'] === 'perdu'
            ? '🎉 Objet récupéré ! L\'annonce est clôturée. +' . POINTS_PER_RETURN . ' points héros pour ' . $heroName . '.'
            : '🎉 Objet rendu à son propriétaire ! L\'annonce est clôturée. +' . POINTS_PER_RETURN . ' points héros pour ' . $heroName . '.');

    // Tout s'est bien passé : on valide toutes les modifications d'un coup
        $pdo->commit();
        return true;
    // Erreur : on annule tout ce qui a été fait depuis beginTransaction()
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Heure d'un message : "14:32", "Hier 09:10", "12/11 18:00". */
function chat_time(string $datetime): string
{
    $d = date_create($datetime);
    // Aujourd'hui : heure seule
    if ($d->format('Y-m-d') === date('Y-m-d')) {
        return $d->format('H:i');
    }
    // Hier
    if ($d->format('Y-m-d') === date('Y-m-d', strtotime('-1 day'))) {
        return 'Hier ' . $d->format('H:i');
    }
    // Plus ancien : jour/mois et heure
    return $d->format('d/m H:i');
}

/** Aperçu du dernier message dans la liste des discussions. */
function chat_preview(array $conv, int $userId): string
{
    // Discussion sans aucun message pour l'instant
    if (!$conv['last_kind']) {
        return 'Nouvelle discussion';
    }
    // Mes propres messages sont préfixés par « Vous : »
    $prefix = (int) $conv['last_sender'] === $userId ? 'Vous : ' : '';
    if ($conv['last_kind'] === 'meetup') {
        return $prefix . '📅 Proposition de rendez-vous';
    }
    if ($conv['last_kind'] === 'system') {
        return 'ℹ️ ' . excerpt((string) $conv['last_body'], 60);
    }
    if ($conv['last_photo'] && !$conv['last_body']) {
        return $prefix . '📷 Photo';
    }
    return $prefix . ($conv['last_photo'] ? '📷 ' : '') . excerpt((string) $conv['last_body'], 60);
}

/** Rend une liste de messages en HTML (même vue pour la page et l'API). */
function render_messages(array $messages, array $conv, int $userId): string
{
    // ob_start() capture l'affichage du .phtml dans une chaîne au lieu de l'envoyer au navigateur
    ob_start();
    foreach ($messages as $msg) {
        include ROOT_DIR . '/views/partials/chat_message.phtml';
    }
    return ob_get_clean();
}
