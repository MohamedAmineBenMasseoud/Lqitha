/* ==========================================================================
   Lqitha — discussion en direct (AJAX : fetch + rafraîchissement toutes les 3 s)
   ========================================================================== */
(function () {
    'use strict';

    // Zone des messages : absente si aucune discussion n'est ouverte (le script s'arrête)
    const box = document.getElementById('chat-messages');
    if (!box) return;

    // Discussion ouverte et dernier message affiché (fournis par PHP dans les attributs data-)
    const claimId = box.dataset.claim;
    let lastId = parseInt(box.dataset.lastId, 10) || 0;
    // polling : évite deux requêtes en même temps
    let polling = false;
    const POLL_MS = 3000;

    // L'utilisateur est-il en bas de la discussion ? (sinon on ne le force pas à descendre)
    const nearBottom = () => box.scrollHeight - box.scrollTop - box.clientHeight < 120;
    const scrollBottom = () => { box.scrollTop = box.scrollHeight; };

    // Les photos se chargent après coup : on reste en bas de la discussion
    box.addEventListener('load', (e) => { if (e.target.tagName === 'IMG' && nearBottom()) scrollBottom(); }, true);
    scrollBottom();

    /* ---------- Rafraîchissement ---------- */
    // Demande au serveur les messages arrivés après lastId
    async function poll(forceScroll = false) {
        if (polling) return;
        polling = true;
        try {
            const r = await fetch(`api/chat_poll.php?c=${encodeURIComponent(claimId)}&after=${lastId}`, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store',
            });
            if (r.status === 401) { location.href = 'auth/login.php'; return; }
            if (!r.ok) return;
            const data = await r.json();

            // On décide avant l'ajout si on doit descendre en bas
            const stick = forceScroll || nearBottom();
            // Ajout des nouveaux messages (HTML déjà échappé et rendu par PHP)
            if (data.html && data.html.trim()) {
                box.insertAdjacentHTML('beforeend', data.html);
            }
            lastId = Math.max(lastId, data.last_id || 0);

            // Propositions de rendez-vous dont le statut a changé
            (data.meetups || []).forEach((m) => {
                const el = document.getElementById('msg-' + m.id);
                if (el && el.outerHTML.trim() !== m.html.trim()) el.outerHTML = m.html;
            });

            // Rendez-vous épinglé
            const pinned = document.getElementById('chat-pinned');
            if (pinned && pinned.innerHTML.trim() !== (data.pinned || '').trim()) pinned.innerHTML = data.pinned;

            // Accusés de lecture (✓✓)
            box.querySelectorAll('.msg-mine[data-id]').forEach((el) => {
                if (parseInt(el.dataset.id, 10) <= data.read_upto) {
                    const tick = el.querySelector('.bi-check2');
                    if (tick) { tick.className = 'bi bi-check2-all text-info'; tick.title = 'Lu'; }
                }
            });

            // L'état a changé (remise confirmée, discussion fermée, annonce clôturée) : on recharge
            if (data.state && box.dataset.state && data.state !== box.dataset.state) location.reload();

            if (stick) scrollBottom();
        } catch (e) {
            /* réseau momentanément indisponible : on réessaiera */
        } finally {
            polling = false;
        }
    }

    // Rafraîchissement toutes les 3 s, seulement si l'onglet est visible
    setInterval(() => { if (!document.hidden) poll(); }, POLL_MS);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

    /* ---------- Envoi des formulaires sans rechargement ---------- */
    document.addEventListener('submit', async (ev) => {
        // Seuls les formulaires marqués data-chat-form sont envoyés en AJAX
        const form = ev.target.closest('[data-chat-form]');
        if (!form || ev.defaultPrevented) return;   // confirmation refusée (app.js)
        ev.preventDefault();

        // Bouton désactivé pendant l'envoi (évite les doubles envois)
        const btn = form.querySelector('button:not([type=button])');
        if (btn) btn.disabled = true;
        try {
            // getAttribute('action') et non form.action : le champ caché name="action"
            // masque la propriété form.action (elle renverrait l'élément <input> lui-même)
            const r = await fetch(form.getAttribute('action'), {
                method: 'POST', body: new FormData(form),
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
            });
            const data = await r.json().catch(() => ({ ok: false, message: 'Erreur inattendue.' }));
            // Erreur renvoyée par chat/action.php
            if (!data.ok) {
                lqDialog.alert(data.message || "Impossible d'envoyer.", { title: 'Envoi impossible', tone: 'danger' });
                return;
            }
            // Annulation ou remise confirmée : la page change d'état, on la recharge
            if (['cancel', 'received'].includes(form.querySelector('[name=action]').value)) { location.reload(); return; }

            // Formulaire vidé, puis affichage immédiat du nouveau message
            if (form.id === 'composer') resetComposer();
            if (form.id === 'meetup-form') { form.reset(); form.classList.add('d-none'); }
            await poll(true);
        } catch (e) {
            lqDialog.alert('Connexion perdue, réessayez.', { title: 'Hors ligne', tone: 'danger' });
        } finally {
            if (btn) btn.disabled = false;
        }
    });

    /* ---------- Zone de saisie ---------- */
    const composer = document.getElementById('composer');
    if (composer) {
        const input = composer.querySelector('.composer-input');
        const fileInput = document.getElementById('composer-photo');
        const preview = document.getElementById('composer-preview');

        // Champ qui s'agrandit avec le texte ; Entrée = envoyer, Maj+Entrée = nouvelle ligne
        const autosize = () => {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 140) + 'px';
            input.style.overflowY = input.scrollHeight > 140 ? 'auto' : 'hidden';   // barre de défilement seulement si nécessaire
        };
        input.addEventListener('input', autosize);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                if (input.value.trim() || fileInput.files.length) composer.requestSubmit();
            }
        });

        // Aperçu de la photo avant l'envoi
        fileInput.addEventListener('change', () => {
            const file = fileInput.files[0];
            if (!file) return;
            if (!file.type.startsWith('image/') || file.size > 3 * 1024 * 1024) {
                lqDialog.alert('Choisissez une image de 3 Mo maximum.', { title: 'Image non valide', tone: 'warning' });
                fileInput.value = '';
                return;
            }
            preview.querySelector('img').src = URL.createObjectURL(file);
            preview.classList.remove('d-none');
            input.focus();
        });
        document.getElementById('composer-preview-remove').addEventListener('click', () => {
            fileInput.value = '';
            preview.classList.add('d-none');
        });

        // Vide le formulaire après l'envoi d'un message
        window.resetComposer = function () {
            composer.reset();
            preview.classList.add('d-none');
            autosize();
            input.focus();
        };
    }
    // Appelée après un envoi réussi
    function resetComposer() { if (window.resetComposer) window.resetComposer(); }

    // Ouvrir / fermer le formulaire de rendez-vous
    document.querySelectorAll('[data-meetup-toggle]').forEach((b) => b.addEventListener('click', () => {
        const f = document.getElementById('meetup-form');
        f.classList.toggle('d-none');
        if (!f.classList.contains('d-none')) {
            const at = f.querySelector('[name=meetup_at]');
            if (at._flatpickr) at._flatpickr.open(); else at.focus();   // calendrier flatpickr si disponible
        }
    }));
})();
