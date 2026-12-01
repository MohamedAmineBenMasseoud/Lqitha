/* ==========================================================================
   Lqitha — notifications en direct (sur toutes les pages, utilisateur connecté)
   Interroge api/notifications.php toutes les 5 s :
     - met à jour les badges (messages non lus, réclamations en attente) et le titre de l'onglet ;
     - affiche une notification en bas à droite pour chaque nouveau message / réclamation ;
     - sur la page Discussions, met à jour la liste des conversations.
   ========================================================================== */
(function () {
    'use strict';

    // Script réservé aux pages d'un membre connecté (data-user-id sur <body>)
    const userId = document.body.dataset.userId;
    const container = document.getElementById('live-toasts');
    if (!userId || !container) return;

    const VISIBLE_MS = 5000;     // onglet affiché
    const HIDDEN_MS = 15000;     // onglet en arrière-plan : on ralentit
    const RECENT_S = 120;        // au chargement, on ne notifie que les événements récents (< 2 min)
    const STORE_KEY = 'lqitha-notif-' + userId;
    // Titre de l'onglet sans le compteur « (3) »
    const baseTitle = document.title.replace(/^\(\d+\)\s*/, '');

    /* ---------- Curseurs (partagés entre les onglets : pas de doublons) ---------- */
    // Curseurs = derniers identifiants déjà notifiés (m = messages, c = réclamations)
    function readCursor() {
        try {
            const c = JSON.parse(localStorage.getItem(STORE_KEY) || 'null');
            if (c && Number.isInteger(c.m) && Number.isInteger(c.c)) return c;
        } catch (e) { /* stockage indisponible */ }
        return null;
    }
    function writeCursor(c) {
        try { localStorage.setItem(STORE_KEY, JSON.stringify(c)); } catch (e) { /* ignoré */ }
    }
    let cursor = readCursor() || { m: -1, c: -1 };   // -1 = premier appel : on mémorise seulement l'état actuel
    let firstPoll = true;
    let timer = null;

    /* ---------- Badges + titre de l'onglet ---------- */
    // Met à jour tous les badges d'un type (barre de navigation, onglet du profil)
    function setBadges(kind, count) {
        document.querySelectorAll(`[data-live-badge="${kind}"]`).forEach((b) => {
            b.textContent = count;
            b.classList.toggle('d-none', count <= 0);
        });
    }
    // Nombre de messages non lus affiché devant le titre de l'onglet : « (2) Annonces · Lqitha »
    function setTitle(unread) {
        document.title = unread > 0 ? `(${unread}) ${baseTitle}` : baseTitle;
    }

    /* ---------- Notification (construite avec textContent : aucun risque XSS) ---------- */
    function showToast(ev) {
    // Conteneur du toast Bootstrap
        const el = document.createElement('div');
        el.className = 'toast live-toast border-0';
        el.setAttribute('role', 'status');

    // Toute la notification est un lien vers la discussion ou l'annonce
        const link = document.createElement('a');
        link.href = ev.url;
        link.className = 'live-toast-link';

    // Avatar de l'expéditeur
        const img = document.createElement('img');
        img.src = ev.avatar;
        img.alt = '';
        img.className = 'avatar avatar-md';

    // Nom, type d'événement et aperçu du texte
        const body = document.createElement('div');
        body.className = 'live-toast-body';

        const head = document.createElement('div');
        head.className = 'live-toast-head';
        const name = document.createElement('strong');
        name.textContent = ev.title;
        const when = document.createElement('small');
        when.textContent = "à l'instant";
        head.append(name, when);

        const kind = document.createElement('div');
        kind.className = 'live-toast-kind';
        // Icône selon le type d'événement ; le texte est ajouté comme nœud texte (jamais interprété en HTML)
        const icon = { message: 'bi-chat-dots-fill', accepted: 'bi-check-circle-fill', claim: 'bi-hand-index-thumb-fill' }[ev.type] || 'bi-bell-fill';
        kind.innerHTML = `<i class="bi ${icon}"></i> `;
        kind.append(document.createTextNode(ev.subtitle));

        const text = document.createElement('div');
        text.className = 'live-toast-text';
        text.textContent = ev.text;

        body.append(head, kind, text);
        link.append(img, body);

        // Bouton de fermeture
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close btn-close-sm';
        close.setAttribute('data-bs-dismiss', 'toast');
        close.setAttribute('aria-label', 'Fermer');

        el.append(link, close);
        container.append(el);

        // 3 notifications au maximum à l'écran
        while (container.children.length > 3) container.firstElementChild.remove();

        // Affichage, puis suppression du DOM une fois masquée
        const toast = bootstrap.Toast.getOrCreateInstance(el, { delay: 6000 });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        toast.show();
    }

    /* ---------- Page Discussions : mise à jour de la liste ---------- */
    function updateConversationList(ev) {
        // Ligne de la conversation concernée (absente si on n'est pas sur la page Discussions)
        const item = document.querySelector(`.chat-item[data-claim="${ev.claim_id}"]`);
        if (!item) return;

        // Aperçu du dernier message
        const preview = item.querySelector('.chat-item-preview');
        if (preview) preview.textContent = ev.text;

        // Heure du dernier message (créée si elle n'existait pas)
        let time = item.querySelector('.chat-item-time');
        if (!time) {
            time = document.createElement('span');
            time.className = 'chat-item-time';
            item.querySelector('.chat-item-name').after(time);
        }
        time.textContent = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });

        // Badge de non-lus, sauf pour la discussion actuellement ouverte
        if (!item.classList.contains('active')) {
            item.classList.add('unread');
            let badge = item.querySelector('.badge.bg-danger');
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'badge rounded-pill bg-danger';
                badge.textContent = '0';
                preview.after(badge);
            }
            badge.textContent = (parseInt(badge.textContent, 10) || 0) + 1;
        }
        item.parentElement.prepend(item);   // la conversation remonte en haut de la liste
    }

    /* ---------- Interrogation du serveur ---------- */
    async function poll() {
        clearTimeout(timer);
        try {
            // Un autre onglet a peut-être déjà notifié : on repart du curseur partagé
            const stored = readCursor();
            if (stored && !firstPoll) cursor = stored;

            // Appel de l'API avec les curseurs actuels
            const r = await fetch(`api/notifications.php?m=${cursor.m}&c=${cursor.c}`, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store',
            });
            if (r.status === 401) return;   // session terminée : on arrête
            if (r.ok) {
                // Mise à jour des compteurs
                const data = await r.json();
                setBadges('messages', data.unread_messages);
                setBadges('claims', data.pending_claims);
                setTitle(data.unread_messages);

                // Discussion actuellement ouverte (pour ne pas la notifier)
                const openChat = document.getElementById('chat-messages');
                const openClaim = openChat ? parseInt(openChat.dataset.claim, 10) : 0;
                const latest = readCursor();

                // Traitement de chaque nouvel événement
                (data.events || []).forEach((ev) => {
                    const id = parseInt(ev.key.slice(1), 10);
                    const kindCursor = ev.key[0] === 'm' ? 'm' : 'c';
                    if (latest && id <= latest[kindCursor] && !firstPoll) return;   // déjà notifié ailleurs
                    if (firstPoll && ev.age > RECENT_S) return;                      // trop ancien
                    if (ev.type !== 'claim') updateConversationList(ev);
                    // Pas de notification pour la discussion actuellement ouverte et visible
                    if (ev.type !== 'claim' && ev.claim_id === openClaim && !document.hidden) return;
                    showToast(ev);
                });

                // On avance les curseurs et on les partage avec les autres onglets
                cursor = { m: data.last_msg, c: data.last_claim };
                writeCursor(cursor);
                firstPoll = false;
            }
        } catch (e) {
            /* réseau momentanément indisponible : on réessaiera */
        }
        // Prochain appel : plus espacé quand l'onglet est en arrière-plan
        timer = setTimeout(poll, document.hidden ? HIDDEN_MS : VISIBLE_MS);
    }

    // Au retour sur l'onglet : vérification immédiate
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    // Premier appel dès le chargement de la page
    poll();
})();
