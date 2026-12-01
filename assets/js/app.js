/* ==========================================================================
   Lqitha — scripts communs
   ========================================================================== */
// Fonction exécutée immédiatement (IIFE) : les variables restent privées à ce fichier
(function () {
    // Mode strict : interdit les erreurs silencieuses (variables non déclarées...)
    'use strict';

    // Raccourcis : $ = un élément, $$ = tous les éléments (sous forme de tableau)
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    /* ---------- Thème clair / sombre (mémorisé dans localStorage) ---------- */
    // Applique le thème, met à jour l'icône du bouton et prévient les autres scripts (carte, graphiques)
    function applyTheme(theme) {
        document.documentElement.setAttribute('data-bs-theme', theme);
        $$('#theme-toggle i').forEach((i) => {
            i.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
        });
        document.dispatchEvent(new CustomEvent('lq:theme', { detail: theme }));
    }
    // Thème déjà choisi dans le <head> du layout (avant l'affichage)
    applyTheme(document.documentElement.getAttribute('data-bs-theme') || 'light');
    // Clic : on inverse le thème et on le mémorise
    $$('#theme-toggle').forEach((btn) => btn.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('lqitha-theme', next); } catch (e) { /* stockage indisponible */ }
        applyTheme(next);
    }));

    /* ---------- Mode « verre liquide » (mémorisé dans localStorage) ---------- */
    // Active / désactive le mode et met à jour l'état du bouton (accessibilité : aria-pressed)
    function applyGlass(on) {
        if (on) document.documentElement.setAttribute('data-glass', 'on');
        else document.documentElement.removeAttribute('data-glass');
        $$('#glass-toggle').forEach((btn) => {
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.setAttribute('aria-label', on ? 'Désactiver le mode verre liquide' : 'Activer le mode verre liquide');
            btn.classList.toggle('is-active', on);
            btn.querySelector('i').className = on ? 'bi bi-droplet-fill' : 'bi bi-droplet-half';
        });
    }
    applyGlass(document.documentElement.getAttribute('data-glass') === 'on');
    $$('#glass-toggle').forEach((btn) => btn.addEventListener('click', () => {
        const on = document.documentElement.getAttribute('data-glass') !== 'on';
        try { localStorage.setItem('lqitha-glass', on ? 'on' : 'off'); } catch (e) { /* stockage indisponible */ }
        // Fondu doux entre les deux modes
        document.documentElement.classList.add('glass-switching');
        applyGlass(on);
        setTimeout(() => document.documentElement.classList.remove('glass-switching'), 600);
    }));

    /* ---------- Messages flash (toasts Bootstrap) ---------- */
    // Les messages flash générés par PHP s'affichent dès le chargement
    $$('.toast').forEach((el) => bootstrap.Toast.getOrCreateInstance(el).show());

    /* ---------- Boîte de dialogue aux couleurs du site (remplace alert / confirm) ----------
       lqDialog.alert(message, options)   → Promise (résolue à la fermeture)
       lqDialog.confirm(message, options) → Promise<boolean>
       options : { title, ok, cancel, tone: 'info' | 'danger' | 'success' | 'warning' } */
    const ICONS = { info: 'bi-info-circle', danger: 'bi-exclamation-triangle', success: 'bi-check2-circle', warning: 'bi-exclamation-circle' };
    let dialogEl = null;
    function buildDialog() {
        dialogEl = document.createElement('dialog');
        dialogEl.className = 'lq-dialog';
        dialogEl.setAttribute('aria-labelledby', 'lq-dialog-title');
        dialogEl.setAttribute('aria-describedby', 'lq-dialog-msg');
        dialogEl.innerHTML =
            '<form method="dialog" class="lq-dialog-box">' +
                '<div class="lq-dialog-icon"><i class="bi"></i></div>' +
                '<h2 class="lq-dialog-title" id="lq-dialog-title"></h2>' +
                '<p class="lq-dialog-msg" id="lq-dialog-msg"></p>' +
                '<div class="lq-dialog-actions">' +
                    '<button type="submit" value="cancel" class="btn btn-outline-secondary lq-dialog-cancel"></button>' +
                    '<button type="submit" value="ok" class="btn lq-dialog-ok"></button>' +
                '</div>' +
            '</form>';
        document.body.appendChild(dialogEl);
        // Clic sur le fond (en dehors de la boîte) : comme « Annuler »
        dialogEl.addEventListener('click', (ev) => { if (ev.target === dialogEl) dialogEl.close('cancel'); });
    }
    function openDialog(message, opts, withCancel) {
        if (!dialogEl) buildDialog();
        if (dialogEl.open) dialogEl.close('cancel');
        const tone = opts.tone || (withCancel ? 'warning' : 'info');
        dialogEl.dataset.tone = tone;
        $('.lq-dialog-icon i', dialogEl).className = 'bi ' + (ICONS[tone] || ICONS.info);
        $('.lq-dialog-title', dialogEl).textContent = opts.title || (withCancel ? 'Confirmation' : 'Information');
        $('.lq-dialog-msg', dialogEl).textContent = message;
        const ok = $('.lq-dialog-ok', dialogEl);
        const cancel = $('.lq-dialog-cancel', dialogEl);
        ok.textContent = opts.ok || (withCancel ? 'Confirmer' : 'Compris');
        ok.className = 'btn lq-dialog-ok ' + (tone === 'danger' ? 'btn-danger' : tone === 'success' ? 'btn-success' : 'btn-primary');
        cancel.textContent = opts.cancel || 'Annuler';
        cancel.hidden = !withCancel;
        dialogEl.returnValue = '';
        dialogEl.showModal();
        (withCancel && tone === 'danger' ? cancel : ok).focus();   // action destructrice : le focus reste sur « Annuler »
        return new Promise((resolve) => {
            dialogEl.addEventListener('close', () => resolve(dialogEl.returnValue === 'ok'), { once: true });
        });
    }
    window.lqDialog = {
        alert: (message, opts = {}) => openDialog(message, opts, false),
        confirm: (message, opts = {}) => openDialog(message, opts, true),
    };

    /* ---------- Confirmation avant les actions sensibles ---------- */
    // Tout formulaire avec data-confirm="..." demande une confirmation avant l'envoi.
    // La couleur et le libellé viennent du bouton du formulaire (rouge = suppression, vert = validation).
    document.addEventListener('submit', (ev) => {
        const form = ev.target;
        if (!form.dataset.confirm) return;
        if (form.dataset.confirmed) { delete form.dataset.confirmed; return; }   // déjà confirmé : envoi normal
        ev.preventDefault();
        const submitter = ev.submitter || $('button:not([type=button])', form);
        const cls = submitter ? submitter.className : '';
        const tone = /danger|lost/.test(cls) ? 'danger' : /success|found/.test(cls) ? 'success' : 'warning';
        const label = submitter ? (submitter.textContent.trim() || submitter.title || '') : '';
        lqDialog.confirm(form.dataset.confirm, {
            tone,
            title: form.dataset.confirmTitle || (tone === 'danger' ? 'Êtes-vous sûr ?' : 'Confirmation'),
            ok: label && label.length <= 32 ? label : 'Confirmer',
        }).then((yes) => {
            if (!yes) return;
            form.dataset.confirmed = '1';
            if (form.requestSubmit) form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            else form.submit();
        });
    });

    /* ---------- Aperçu d'une image avant l'envoi ---------- */
    // Champ fichier avec data-preview : on affiche l'image choisie sans attendre l'envoi
    $$('input[type=file][data-preview]').forEach((input) => {
        input.addEventListener('change', () => {
            const file = input.files && input.files[0];
            const img = $(input.dataset.preview);
            const empty = input.dataset.previewEmpty ? $(input.dataset.previewEmpty) : null;
            // Vérifications côté navigateur (le serveur vérifie à nouveau)
            if (!file || !img) return;
            if (!file.type.startsWith('image/')) {
                lqDialog.alert('Veuillez choisir une image (JPG, PNG, WebP…).', { title: 'Fichier non pris en charge', tone: 'warning' });
                input.value = '';
                return;
            }
            if (file.size > 3 * 1024 * 1024) {
                lqDialog.alert("L'image ne doit pas dépasser 3 Mo.", { title: 'Image trop lourde', tone: 'warning' });
                input.value = '';
                return;
            }
            // URL temporaire vers le fichier local, utilisée comme source de l'image
            img.src = URL.createObjectURL(file);
            img.classList.remove('d-none');
            if (empty) empty.classList.add('d-none');
        });
    });

    /* ---------- Afficher / masquer le mot de passe ---------- */
    // Bouton œil : bascule le champ entre type="password" et type="text"
    $$('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = $(btn.dataset.togglePassword);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });
    });

    /* ---------- Indicateur de robustesse du mot de passe ---------- */
    $$('[data-strength]').forEach((input) => {
    // Jauge reliée par data-strength ; 5 niveaux : [largeur, couleur, libellé]
        const meter = $(input.dataset.strength);
        const label = meter && $('.strength-label', meter);
        const levels = [
            ['0%', 'var(--bs-danger)', '8 caractères min., lettres et chiffres'],
            ['25%', '#d9472b', 'Très faible'],
            ['50%', '#d99a1e', 'Moyen'],
            ['75%', '#1f58c7', 'Bon'],
            ['100%', '#157a5b', 'Excellent'],
        ];
        // Un point par critère : longueur, majuscules + minuscules, chiffre, caractère spécial (ou 12 caractères)
        input.addEventListener('input', () => {
            const v = input.value;
            let score = 0;
            if (v.length >= 8) score++;
            if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
            if (/\d/.test(v)) score++;
            if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) score++;
            if (!v) score = 0;
            const [width, color, text] = levels[score];
            meter.style.setProperty('--strength', width);
            meter.style.setProperty('--strength-color', color);
            if (label) label.textContent = text;
        });
    });

    /* ---------- Aperçu de l'icône (admin catégories) ---------- */
    // Le champ « icône » met à jour l'aperçu dès que la classe saisie est valide
    $$('[data-icon-preview]').forEach((input) => {
        input.addEventListener('input', () => {
            const icon = $(input.dataset.iconPreview);
            if (icon && /^bi-[a-z0-9-]+$/.test(input.value)) icon.className = 'bi ' + input.value;
        });
    });

    /* ---------- Réclamations reçues : vues à l'ouverture de l'onglet → la cloche s'éteint ---------- */
    // On n'envoie la requête qu'une fois par affichage de l'onglet
    let claimsSeenSent = false;
    function markClaimsSeen() {
        if (claimsSeenSent) return;
        // Le jeton CSRF est lu dans n'importe quel formulaire de la page
        const token = $('input[name=csrf_token]');
        const bell = $('[data-live-badge="claims"]');
        if (!token || !bell || bell.classList.contains('d-none')) return;   // rien de nouveau
        claimsSeenSent = true;
        // Envoi POST en arrière-plan vers l'API (jeton CSRF joint)
        const body = new FormData();
        body.append('csrf_token', token.value);
        fetch('api/claims_seen.php', { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (!data || !data.ok) { claimsSeenSent = false; return; }
                $$('[data-live-badge="claims"]').forEach((b) => {
                    b.classList.add('is-clearing');                             // petite animation de sortie
                    setTimeout(() => { b.textContent = '0'; b.classList.add('d-none'); b.classList.remove('is-clearing'); }, 300);
                });
            })
            .catch(() => { claimsSeenSent = false; });
    }
    const receivedTab = $('[data-bs-toggle="pill"][data-bs-target="#claims-received"]');
    if (receivedTab) {
        // Une réclamation arrivée après l'affichage de la page n'est pas dans la liste :
        // elle garde la cloche allumée jusqu'au prochain affichage de l'onglet.
        receivedTab.addEventListener('shown.bs.tab', () => { claimsSeenSent = false; markClaimsSeen(); });
    }

    /* ---------- Onglet ouvert via l'URL (#settings, #claims-received...) ---------- */
    // Si l'URL contient #settings par exemple, on affiche directement cet onglet
    const showHashTab = () => {
        if (!location.hash) return;
        const trigger = $(`[data-bs-toggle="pill"][data-bs-target="${CSS.escape(location.hash)}"]`);
        if (trigger) bootstrap.Tab.getOrCreateInstance(trigger).show();
    };
    showHashTab();
    window.addEventListener('hashchange', showHashTab);   // ex. clic sur la cloche depuis le profil
    if ($('#claims-received.active')) markClaimsSeen();

    /* ---------- Partage du lien d'une annonce ---------- */
    // Partage natif (mobile) si disponible, sinon copie du lien dans le presse-papiers
    $$('[data-share]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = location.href.split('#')[0];
            try {
                if (navigator.share) {
                    await navigator.share({ title: btn.dataset.share + ' — Lqitha', url });
                } else {
                    await navigator.clipboard.writeText(url);
                    btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Lien copié !';
                    setTimeout(() => { btn.innerHTML = '<i class="bi bi-share me-1"></i>Partager le lien'; }, 2000);
                }
            } catch (e) { /* partage annulé */ }
        });
    });

    /* ---------- Calendriers (flatpickr, habillé dans style.css) ----------
       La valeur envoyée au serveur garde le format natif (Y-m-d ou Y-m-d\TH:i) ;
       l'utilisateur voit une date en français dans un champ « alt ». */
    if (window.flatpickr) {
        // Calendrier en français
        if (flatpickr.l10ns && flatpickr.l10ns.fr) flatpickr.localize(flatpickr.l10ns.fr);
        // Chaque champ date / date-heure est remplacé par un calendrier
        $$('input[type=date], input[type=datetime-local]').forEach((input) => {
            const withTime = input.type === 'datetime-local';
            const label = input.labels && input.labels[0];   // à lire avant que flatpickr ne masque le champ
            const fp = flatpickr(input, {
                dateFormat: withTime ? 'Y-m-d\\TH:i' : 'Y-m-d',
                altInput: true,
                altFormat: withTime ? 'l j F Y · H:i' : 'l j F Y',
                enableTime: withTime,
                time_24hr: true,
                minuteIncrement: 5,
                minDate: input.min || null,
                maxDate: input.max || null,
                disableMobile: true,          // même calendrier sur téléphone
                monthSelectorType: 'static',
            });
            fp.altInput.classList.add('lq-date');
            fp.altInput.setAttribute('aria-label', input.getAttribute('aria-label') || (label ? label.textContent.trim() : 'Date'));
            if (label) {                                       // le label ouvre le calendrier visible
                fp.altInput.id = (input.id || input.name) + '-alt';
                label.htmlFor = fp.altInput.id;
            }
        });
        // Champ obligatoire resté vide : on bloque l'envoi et on ouvre le calendrier
        document.addEventListener('submit', (ev) => {
            const empty = $$('input', ev.target).find((i) => i._flatpickr && i.required && !i.value);
            if (empty) {
                ev.preventDefault();
                ev.stopImmediatePropagation();
                empty._flatpickr.altInput.classList.add('is-invalid');
                empty._flatpickr.open();
            }
        }, true);
        document.addEventListener('change', (ev) => {
            if (ev.target._flatpickr && ev.target.value) ev.target._flatpickr.altInput.classList.remove('is-invalid');
        });
        // form.reset() (ex. formulaire de rendez-vous) vide aussi le calendrier
        document.addEventListener('reset', (ev) => {
            setTimeout(() => $$('input', ev.target).forEach((i) => { if (i._flatpickr) i._flatpickr.clear(); }));
        });
    }

    // Préférences de l'utilisateur : animations réduites, souris (et non écran tactile)
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    /* ---------- Compteurs animés (démarrent quand ils deviennent visibles) ---------- */
    // Compte de 0 jusqu'à la valeur de data-count en 1,1 s (ralentissement en fin de course)
    const countUp = (el) => {
        const target = parseInt(el.dataset.count, 10) || 0;
        const start = performance.now();
        const step = (now) => {
            const p = Math.min(1, (now - start) / 1100);
            el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    };
    // Seulement les compteurs non nuls
    const counters = $$('[data-count]').filter((el) => (parseInt(el.dataset.count, 10) || 0) > 0);
    const arriving = document.documentElement.classList.contains('lq-arriving');
    const startCounters = () => {
        // IntersectionObserver : déclenche le comptage quand l'élément entre à l'écran
        if ('IntersectionObserver' in window) {
            const io = new IntersectionObserver((entries) => entries.forEach((en) => {
                if (en.isIntersecting) { io.unobserve(en.target); countUp(en.target); }
            }), { threshold: .4 });
            counters.forEach((el) => io.observe(el));
        } else {
            counters.forEach(countUp);
        }
    };
    if (!reduceMotion && counters.length) {
        counters.forEach((el) => { el.textContent = '0'; });
        // Après la connexion, on attend que l'écran de chargement s'efface avant de compter
        if (arriving) document.addEventListener('lq:arrived', startCounters, { once: true });
        else startCounters();
    }

    /* ---------- Écran de chargement : sortie sur la page d'arrivée ---------- */
    // La page a été ouverte juste après la connexion : on retire l'écran de chargement une fois prête
    if (arriving) {
        const shownAt = performance.now();
        const leave = () => {
            const wait = Math.max(0, 900 - (performance.now() - shownAt));   // reste visible au moins ~0,9 s
            setTimeout(() => {
                const html = document.documentElement;
                html.classList.add('lq-leaving');
                html.classList.remove('lq-arriving');
                try { sessionStorage.removeItem('lq-arrival'); } catch (e) { /* stockage indisponible */ }
                document.dispatchEvent(new CustomEvent('lq:arrived'));
                setTimeout(() => html.classList.remove('lq-leaving'), 800);
            }, wait);
        };
        if (document.readyState === 'complete') leave();
        else {
            window.addEventListener('load', leave, { once: true });
            setTimeout(leave, 2500);   // sécurité : on ne bloque jamais l'utilisateur
        }
    }

    /* ---------- Connexion en arrière-plan : animations erreur / succès ----------
       Sans JavaScript (ou si la réponse n'est pas du JSON), le formulaire est envoyé normalement. */
    const loginForm = $('#login-form');
    if (loginForm && window.fetch && window.FormData) {
        const card = loginForm.closest('.auth-card');
        const btn = $('#login-submit', loginForm);
        const label = $('.login-label', btn);
        const alertBox = $('#login-alert');
        const password = $('#password', loginForm);
        let busy = false;

        // Affiche le message d'erreur, fait trembler la carte et vide le mot de passe
        const showError = (message) => {
            $('.auth-alert-text', alertBox).textContent = message;
            alertBox.classList.remove('d-none');
            card.classList.remove('is-error');
            void card.offsetWidth;                 // relance l'animation de secousse
            card.classList.add('is-error');
            password.value = '';
            password.focus();
        };

        // Succès : on mémorise le prénom (affiché sur la page suivante) puis on redirige après l'animation
        const goWithLoader = (prenom, url) => {
            try { sessionStorage.setItem('lq-arrival', prenom || ''); } catch (e) { /* stockage indisponible */ }
            $('#lq-loader-name').textContent = prenom || '';
            document.documentElement.classList.add('lq-loading');
            setTimeout(() => { window.location.href = url; }, 1300);
        };

        // Envoi du formulaire en AJAX au lieu du rechargement de la page
        loginForm.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            if (busy) return;
            busy = true;
            // Bouton en état « chargement »
            card.classList.remove('is-error', 'is-success');
            btn.classList.remove('is-success');
            btn.classList.add('is-loading');
            btn.disabled = true;
            label.textContent = 'Connexion…';

            const minimum = new Promise((r) => setTimeout(r, 500));   // l'anneau de chargement a le temps d'apparaître
            let data = null;
            // Requête POST en JSON vers auth/login.php
            try {
                const res = await fetch(loginForm.action, {
                    method: 'POST',
                    body: new FormData(loginForm),
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                data = await res.json();
            } catch (e) { data = null; }
            await minimum;

            if (!data) { loginForm.submit(); return; }   // repli : envoi classique

            // Réponse reçue : succès (coche, puis redirection) ou erreur (secousse)
            btn.classList.remove('is-loading');
            if (data.ok) {
                btn.classList.add('is-success');
                card.classList.add('is-success');
                alertBox.classList.add('d-none');
                label.textContent = 'Bienvenue !';
                setTimeout(() => goWithLoader(data.prenom, data.redirect), 750);
            } else {
                btn.disabled = false;
                busy = false;
                label.textContent = 'Se connecter';
                showError((data.errors || []).join(' ') || 'Email ou mot de passe incorrect.');
            }
        });
    }

    /* ---------- Projecteur qui suit la souris (bandeau d'accueil, connexion) ---------- */
    if (!reduceMotion && finePointer) {
        // Les coordonnées de la souris sont passées au CSS (--mx, --my) qui dessine le halo
        $$('[data-spotlight]').forEach((zone) => {
            let frame = 0;
            zone.addEventListener('pointermove', (ev) => {
            // requestAnimationFrame : au plus une mise à jour par image (fluidité)
                cancelAnimationFrame(frame);
                frame = requestAnimationFrame(() => {
                    const r = zone.getBoundingClientRect();
                    zone.style.setProperty('--mx', (ev.clientX - r.left) + 'px');
                    zone.style.setProperty('--my', (ev.clientY - r.top) + 'px');
                    zone.classList.add('is-lit');
                });
            });
            zone.addEventListener('pointerleave', () => zone.classList.remove('is-lit'));
        });
    }

    /* ---------- Cartes d'annonce : légère inclinaison 3D vers la souris ----------
       Délégation d'événements : fonctionne aussi pour les cartes rechargées en AJAX. */
    if (!reduceMotion && finePointer) {
        let tilted = null;
        // Remet la carte à plat
        const reset = (card) => {
            card.classList.remove('is-tilting');
            card.style.removeProperty('--rx');
            card.style.removeProperty('--ry');
        };
        // Angle d'inclinaison calculé selon la position de la souris sur la carte
        document.addEventListener('pointermove', (ev) => {
            const card = ev.target.closest ? ev.target.closest('.post-card') : null;
            if (tilted && tilted !== card) { reset(tilted); tilted = null; }
            if (!card) return;
            const r = card.getBoundingClientRect();
            const x = (ev.clientX - r.left) / r.width;    // 0 → 1
            const y = (ev.clientY - r.top) / r.height;
            card.style.setProperty('--ry', ((x - .5) * 7).toFixed(2) + 'deg');
            card.style.setProperty('--rx', ((.5 - y) * 6).toFixed(2) + 'deg');
            card.style.setProperty('--gx', (x * 100).toFixed(1) + '%');
            card.style.setProperty('--gy', (y * 100).toFixed(1) + '%');
            card.classList.add('is-tilting');
            tilted = card;
        }, { passive: true });
        document.addEventListener('pointerleave', () => { if (tilted) { reset(tilted); tilted = null; } });
    }

    /* ---------- Type perdu / trouvé dans le formulaire d'annonce ---------- */
    const postForm = $('#post-form');
    if (postForm) {
        const secretBox = $('#secret-box');
        const dateLabel = $('#date-label');
        const photoHint = $('#photo-hint');
        // Adapte le formulaire au type choisi (perdu ou trouvé)
        const update = () => {
            const found = (postForm.querySelector('input[name=type]:checked') || {}).value === 'trouve';
            secretBox.classList.toggle('d-none', !found);          // question secrète (facultative)
            dateLabel.textContent = found ? 'Trouvé le' : 'Perdu le';
            photoHint.textContent = found ? '(obligatoire)' : '(facultative)';   // photo obligatoire si trouvé
            photoHint.className = found ? 'text-danger' : 'text-body-secondary';
            $$('.location-hint').forEach((el) => el.classList.toggle('d-none', found));  // lieu facultatif si perdu
        };
        $$('input[name=type]', postForm).forEach((r) => r.addEventListener('change', update));
        update();

        // Vérification rapide côté navigateur (le serveur vérifie aussi)
        postForm.addEventListener('submit', (ev) => {
            const found = (postForm.querySelector('input[name=type]:checked') || {}).value === 'trouve';
            const hasNew = $('#photo').files.length > 0;
            const hasCurrent = !$('#photo-preview').classList.contains('d-none') && !($('#remove_photo') && $('#remove_photo').checked);
            if (found && !hasNew && !hasCurrent) {
                ev.preventDefault();
                $('.photo-drop').classList.add('border-danger');
                $('.photo-drop').scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }

    /* ---------- Recherche en direct (AJAX + API JSON) ---------- */
    const filters = $('#filters');
    const results = $('#results');
    if (filters && results) {
        let timer = null;
        let controller = null;

        // Charge les résultats d'une page avec les filtres actuels
        const load = (page = 1) => {
            const params = new URLSearchParams(new FormData(filters));
            if (page > 1) params.set('page', page);
            // Annule la requête précédente si elle n'est pas terminée
            if (controller) controller.abort();
            controller = new AbortController();
            results.classList.add('is-loading');

            // Appel de l'API qui renvoie le HTML de la liste
            fetch('api/search.php?' + params.toString(), {
                signal: controller.signal,
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            })
                .then((r) => {
                    if (r.status === 401) { location.href = 'auth/login.php'; throw new Error('auth'); }
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
            // On remplace la liste par le nouveau HTML
                .then((data) => {
                    results.innerHTML = data.html;
                    history.replaceState(null, '', data.url);   // URL partageable
                })
                .catch((err) => {
                    if (err.name !== 'AbortError' && err.message !== 'auth') filters.submit();   // repli : rechargement classique
                })
                .finally(() => results.classList.remove('is-loading'));
        };

        // Tout changement de filtre relance la recherche (300 ms après la dernière frappe pour le mot-clé)
        filters.addEventListener('input', (ev) => {
            clearTimeout(timer);
            timer = setTimeout(() => load(1), ev.target.type === 'search' ? 300 : 0);
        });
        filters.addEventListener('submit', (ev) => { ev.preventDefault(); load(1); });

        // Pagination sans rechargement
        results.addEventListener('click', (ev) => {
            const link = ev.target.closest('.pagination a[data-page]');
            if (!link || link.closest('.disabled')) return;
            ev.preventDefault();
            load(parseInt(link.dataset.page, 10));
            filters.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    /* ---------- QR code de l'affiche ---------- */
    // Génère le QR code de l'adresse de l'annonce (bibliothèque qrcode.js)
    const qr = $('#qrcode');
    if (qr && window.QRCode) {
        new QRCode(qr, { text: qr.dataset.url, width: 300, height: 300, correctLevel: QRCode.CorrectLevel.M });
    }
})();
