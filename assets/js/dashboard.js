/* ==========================================================================
   Lqitha — graphiques du tableau de bord (Chart.js)
   ========================================================================== */
(function () {
    'use strict';
    // Données préparées par admin/dashboard.php (window.LQ_STATS) ; rien à faire sans Chart.js
    const data = window.LQ_STATS;
    if (!data || !window.Chart) return;

    // Couleurs du site : vermillon = perdu, vert = trouvé, bleu = résolu
    const LOST = '#d9472b';
    const FOUND = '#157a5b';
    const SEA = '#1f58c7';
    const charts = [];

    /** Couleurs du texte et de la grille selon le thème clair / sombre. */
    function themeColors() {
        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        return { text: dark ? 'rgba(236,229,214,.7)' : 'rgba(19,33,59,.65)', grid: dark ? 'rgba(236,229,214,.07)' : 'rgba(19,33,59,.07)' };
    }

    /** (Re)construit les trois graphiques. */
    function build() {
        // On détruit d'abord les anciens graphiques (lors d'un changement de thème)
        charts.forEach((c) => c.destroy());
        charts.length = 0;
        const c = themeColors();
        Chart.defaults.font.family = '"Instrument Sans", system-ui, sans-serif';
        Chart.defaults.color = c.text;

        // Axes communs : nombres entiers à partir de 0
        const scales = {
            x: { grid: { display: false } },
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: c.grid } },
        };

        // 1. Courbes : activité des 6 derniers mois
        charts.push(new Chart(document.getElementById('chart-months'), {
            type: 'line',
            data: {
                labels: data.months.labels,
                datasets: [
                    { label: 'Perdus', data: data.months.perdu, borderColor: LOST, backgroundColor: 'rgba(217,71,43,.1)', fill: true, tension: .35 },
                    { label: 'Trouvés', data: data.months.trouve, borderColor: FOUND, backgroundColor: 'rgba(21,122,91,.1)', fill: true, tension: .35 },
                    { label: 'Résolus', data: data.months.rendu, borderColor: SEA, borderDash: [6, 4], tension: .35 },
                ],
            },
            options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales, plugins: { legend: { position: 'bottom' } } },
        }));

        // 2. Barres empilées : perdus / trouvés par catégorie
        charts.push(new Chart(document.getElementById('chart-categories'), {
            type: 'bar',
            data: {
                labels: data.categories.labels,
                datasets: [
                    { label: 'Perdus', data: data.categories.perdus, backgroundColor: LOST, borderRadius: 6 },
                    { label: 'Trouvés', data: data.categories.trouves, backgroundColor: FOUND, borderRadius: 6 },
                ],
            },
            options: {
                maintainAspectRatio: false,
                scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 }, grid: { color: c.grid } } },
                plugins: { legend: { position: 'bottom' } },
            },
        }));

        // 3. Anneau : annonces en cours / rendues
        charts.push(new Chart(document.getElementById('chart-status'), {
            type: 'doughnut',
            data: {
                labels: ['En cours', 'Rendus'],
                datasets: [{ data: data.status, backgroundColor: ['#d99a1e', FOUND], borderWidth: 0 }],
            },
            options: { maintainAspectRatio: false, cutout: '70%', plugins: { legend: { position: 'bottom' } } },
        }));
    }

    build();
    document.addEventListener('lq:theme', build);   // couleurs adaptées au mode sombre
})();
