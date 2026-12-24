// Chart.js grafikleri: <canvas data-grafik='{"tur":"cizgi|cubuk|yatay","renk":"kobalt|firuze|pirinc","ad":"…","etiketler":[],"veri":[],"ust":100,"ipucu":[]}'>
(function () {
    'use strict';
    if (!window.Chart) return;

    // Renkler tasarım değişkenlerinden okunur; görünüm (açık/koyu) değişince yeniden uygulanır
    function renk(ad, yedek) {
        var v = getComputedStyle(document.documentElement).getPropertyValue(ad).trim();
        return v || yedek;
    }
    function paletOku() {
        return {
            kobalt: renk('--kobalt', '#0071E3'), firuze: renk('--firuze', '#248A3D'), pirinc: renk('--pirinc-parlak', '#FF9F0A'),
            izgara: renk('--cizgi', '#E5E5EA'), yazi: renk('--mangan-3', '#6E6E73')
        };
    }
    var palette = paletOku();
    var grid = palette.izgara;
    var grafikler = [];

    Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", sans-serif';
    Chart.defaults.color = palette.yazi;

    document.querySelectorAll('canvas[data-grafik]').forEach(function (canvas) {
        var cfg;
        try { cfg = JSON.parse(canvas.dataset.grafik); } catch (e) { return; }
        var color = palette[cfg.renk] || palette.kobalt;
        var horizontal = cfg.tur === 'yatay';
        var line = cfg.tur === 'cizgi';

        var valueAxis = {
            beginAtZero: true,
            grid: { color: grid },
            border: { display: false },
            ticks: { precision: 0 }
        };
        if (cfg.ust) valueAxis.max = cfg.ust;
        var labelAxis = { grid: { display: false }, border: { color: grid }, ticks: { maxRotation: 0, autoSkip: !horizontal } };

        var grafik = new Chart(canvas, {
            type: line ? 'line' : 'bar',
            data: {
                labels: cfg.etiketler,
                datasets: [{
                    label: cfg.ad || '',
                    data: cfg.veri,
                    borderColor: color,
                    backgroundColor: color,
                    borderWidth: line ? 2 : 0,
                    borderRadius: line ? 0 : 3,
                    maxBarThickness: 28,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    tension: 0
                }]
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1D1D1F', padding: 10, cornerRadius: 6, displayColors: false,
                        // ipucu: eksen etiketi kısa kalsın diye uzun açıklama yalnızca üzerine gelince gösterilir
                        callbacks: cfg.ipucu ? { title: function (items) { return cfg.ipucu[items[0].dataIndex] || ''; } } : {}
                    }
                },
                scales: horizontal ? { x: valueAxis, y: labelAxis } : { x: labelAxis, y: valueAxis }
            }
        });
        grafikler.push({ grafik: grafik, renk: cfg.renk });
    });

    document.addEventListener('ahi-tema', function () {
        var p = paletOku();
        grafikler.forEach(function (g) {
            var c = p[g.renk] || p.kobalt, o = g.grafik.options;
            g.grafik.data.datasets[0].borderColor = c;
            g.grafik.data.datasets[0].backgroundColor = c;
            ['x', 'y'].forEach(function (eksen) {
                var s = o.scales[eksen];
                if (s.grid && s.grid.color) s.grid.color = p.izgara;
                if (s.border && s.border.color) s.border.color = p.izgara;
                s.ticks.color = p.yazi;
            });
            g.grafik.update();
        });
    });
})();
