/* ==========================================================================
   Lqitha — cartes interactives (Leaflet + OpenStreetMap)
   ========================================================================== */
(function () {
    'use strict';

    // Centre de Bizerte (latitude, longitude), fond de carte OpenStreetMap et mention obligatoire
    const BIZERTE = [37.2744, 9.8739];
    const TILES = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
    const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

    /** Échappe le texte saisi par les utilisateurs avant de l'insérer en HTML (anti-XSS). */
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /** Crée une carte Leaflet ; le zoom à la molette n'est activé qu'après un clic (pour ne pas gêner le défilement). */
    function baseMap(el, center, zoom) {
        const map = L.map(el, { scrollWheelZoom: false }).setView(center, zoom);
        L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);
        map.on('focus click', () => map.scrollWheelZoom.enable());
        return map;
    }

    /** Repère personnalisé (HTML + CSS) : couleur selon le type, icône de la catégorie. */
    function pin(type, icon, mine) {
        return L.divIcon({
            className: '',
            html: `<div class="lq-pin lq-pin-${type}${mine ? ' lq-pin-mine' : ''}"><i class="bi ${esc(icon || (type === 'perdu' ? 'bi-search' : 'bi-hand-thumbs-up'))}"></i></div>`,
            iconSize: [34, 34],
            iconAnchor: [17, 34],
            popupAnchor: [0, -32],
        });
    }

    // Point bleu « Vous êtes ici »
    const meIcon = L.divIcon({ className: '', html: '<div class="lq-pin lq-pin-me"></div>', iconSize: [18, 18], iconAnchor: [9, 9] });

    /** Géolocalisation du navigateur (l'utilisateur doit l'autoriser). */
    function locate(map, onFound) {
        if (!navigator.geolocation) { lqDialog.alert("La géolocalisation n'est pas disponible sur ce navigateur.", { title: 'Position indisponible', tone: 'warning' }); return; }
        navigator.geolocation.getCurrentPosition(
            (pos) => onFound([pos.coords.latitude, pos.coords.longitude]),
            () => lqDialog.alert("Impossible d'obtenir votre position (autorisez la localisation).", { title: 'Position indisponible', tone: 'warning' }),
            { enableHighAccuracy: true, timeout: 8000 }
        );
    }

    /* ---------- 1. Sélecteur de lieu (formulaire d'annonce) ---------- */
    const pickerEl = document.getElementById('picker-map');
    if (pickerEl) {
        // Champs cachés lat / lng du formulaire ; position actuelle s'il y en a une, sinon centre de Bizerte
        const latInput = document.getElementById('lat');
        const lngInput = document.getElementById('lng');
        const hasPoint = latInput.value !== '' && lngInput.value !== '';
        const start = hasPoint ? [parseFloat(latInput.value), parseFloat(lngInput.value)] : BIZERTE;
        const map = baseMap(pickerEl, start, hasPoint ? 16 : 13);
        const clearBtn = document.getElementById('clear-pin');
        let marker = null;

        // Type d'annonce coché (pour la couleur du repère)
        const typeNow = () => (document.querySelector('input[name=type]:checked') || {}).value || 'perdu';
        // Place (ou déplace) le repère et remplit les champs cachés (6 décimales ≈ 10 cm)
        const place = (latlng, pan) => {
            const ll = L.latLng(latlng);
            latInput.value = ll.lat.toFixed(6);
            lngInput.value = ll.lng.toFixed(6);
            if (!marker) {
                marker = L.marker(ll, { draggable: true, icon: pin(typeNow()) }).addTo(map);
                marker.on('dragend', () => place(marker.getLatLng(), false));
            } else {
                marker.setLatLng(ll);
            }
            pickerEl.classList.remove('map-invalid');
            clearBtn?.classList.remove('d-none');
            if (pan) map.setView(ll, Math.max(map.getZoom(), 16));
        };

        // Retirer le repère (lieu inconnu, possible pour un objet perdu)
        clearBtn?.addEventListener('click', () => {
            if (marker) { map.removeLayer(marker); marker = null; }
            latInput.value = '';
            lngInput.value = '';
            clearBtn.classList.add('d-none');
        });

        // Repère existant en modification ; un clic sur la carte place le repère
        if (hasPoint) place(start, false);
        map.on('click', (e) => place(e.latlng, false));
        // Le repère change de couleur si on change le type d'annonce
        document.querySelectorAll('input[name=type]').forEach((r) => r.addEventListener('change', () => {
            if (marker) marker.setIcon(pin(typeNow()));
        }));
        // Bouton « Ma position »
        document.getElementById('locate-me')?.addEventListener('click', () => locate(map, (ll) => place(ll, true)));

        // Leaflet doit recalculer sa taille quand la colonne change de hauteur
        setTimeout(() => map.invalidateSize(), 200);

        // Repère obligatoire pour un objet trouvé (facultatif pour un objet perdu)
        document.getElementById('post-form').addEventListener('submit', (ev) => {
            if (typeNow() === 'trouve' && (!latInput.value || !lngInput.value)) {
                ev.preventDefault();
                pickerEl.classList.add('map-invalid');
                pickerEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }

    /* ---------- 2. Mini-carte (détails d'une annonce) ---------- */
    const detailEl = document.getElementById('detail-map');
    if (detailEl) {
        // Coordonnées lues dans les attributs data- de la vue
        const ll = [parseFloat(detailEl.dataset.lat), parseFloat(detailEl.dataset.lng)];
        const map = baseMap(detailEl, ll, 15);
        // Repère et cercle de 150 m autour du lieu
        L.marker(ll, { icon: pin(detailEl.dataset.type) }).addTo(map);
        L.circle(ll, { radius: 150, color: detailEl.dataset.type === 'perdu' ? '#d9472b' : '#157a5b', weight: 1, fillOpacity: .08 }).addTo(map);
    }

    /* ---------- 3. Grande carte de toutes les annonces ---------- */
    const fullEl = document.getElementById('full-map');
    if (fullEl && Array.isArray(window.LQ_MARKERS)) {
        // Un groupe de repères par type : les repères proches sont regroupés (markercluster)
        const map = baseMap(fullEl, BIZERTE, 13);
        const groups = { perdu: L.markerClusterGroup({ showCoverageOnHover: false }), trouve: L.markerClusterGroup({ showCoverageOnHover: false }) };
        const bounds = [];

        // Un repère par annonce, avec une bulle (popup) : texte toujours échappé avec esc()
        window.LQ_MARKERS.forEach((m) => {
            const popup = `
                <div class="map-popup">
                    ${m.photo ? `<img src="${esc(m.photo)}" alt="">` : ''}
                    <div class="popup-type" style="color:${m.type === 'perdu' ? '#d9472b' : '#157a5b'}">${m.type === 'perdu' ? 'Perdu' : 'Trouvé'} · ${esc(m.categorie)}${m.mine ? ' · Mon annonce' : ''}</div>
                    <div class="fw-bold my-1">${esc(m.titre)}</div>
                    <div class="small text-body-secondary mb-2"><i class="bi bi-geo-alt"></i> ${esc(m.lieu)} · ${esc(m.date)}</div>
                    <a href="posts/details.php?id=${encodeURIComponent(m.id)}" class="btn btn-sm btn-primary rounded-pill w-100">Voir l'annonce</a>
                </div>`;
            L.marker([m.lat, m.lng], { icon: pin(m.type, m.icone, m.mine) }).bindPopup(popup).addTo(groups[m.type]);
            bounds.push([m.lat, m.lng]);
        });

        // Ajout des groupes, puis zoom pour voir tous les repères
        groups.perdu.addTo(map);
        groups.trouve.addTo(map);
        if (bounds.length > 1) map.fitBounds(bounds, { padding: [40, 40], maxZoom: 15 });

        // Cases à cocher « Perdus » / « Trouvés » : affichent ou masquent un groupe
        ['perdu', 'trouve'].forEach((type) => {
            document.getElementById('show-' + type)?.addEventListener('change', (e) => {
                e.target.checked ? groups[type].addTo(map) : map.removeLayer(groups[type]);
            });
        });

        // Bouton « Autour de moi »
        let meMarker = null;
        document.getElementById('map-locate')?.addEventListener('click', () => locate(map, (ll) => {
            if (meMarker) meMarker.setLatLng(ll); else meMarker = L.marker(ll, { icon: meIcon }).addTo(map).bindPopup('Vous êtes ici');
            map.setView(ll, 15);
            meMarker.openPopup();
        }));
    }
})();
