// Chart.js grafikleri: <canvas data-grafik='{"tur":"cizgi|cubuk|yatay","renk":"kobalt|firuze|pirinc","ad":"…","etiketler":[],"veri":[],"ust":100,"ipucu":[]}'>
(function () {
    'use strict';
    if (!window.Chart) return;

    var palette = { kobalt: '#0071E3', firuze: '#248A3D', pirinc: '#FF9F0A' };
    var grid = '#D5DBDD';
    var text = '#4A4458';
    var fontFamily = '"Instrument Sans", system-ui, sans-serif';

    Chart.defaults.font.family = fontFamily;
    Chart.defaults.color = text;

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

        new Chart(canvas, {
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
    });
})();
