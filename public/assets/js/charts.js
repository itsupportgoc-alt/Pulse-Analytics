/* Chart.js helpers with theme awareness */
(function () {
    'use strict';
    var Pulse = window.Pulse = window.Pulse || {};
    var registry = [];
    var palette = ['#2563eb', '#0ea5e9', '#14b8a6', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#64748b', '#22c55e', '#f97316'];

    function colors() {
        var style = getComputedStyle(document.documentElement);
        return {
            text: style.getPropertyValue('--text').trim() || '#0f172a',
            muted: style.getPropertyValue('--muted').trim() || '#64748b',
            grid: style.getPropertyValue('--border').trim() || '#e2e8f0',
            surface: style.getPropertyValue('--surface').trim() || '#fff'
        };
    }

    Pulse.chartPalette = palette;

    function baseOptions() {
        var c = colors();
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { labels: { color: c.muted, boxWidth: 10, boxHeight: 10, usePointStyle: true, font: { size: 11 } } },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleColor: '#f8fafc',
                    bodyColor: '#e2e8f0',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: true,
                    boxWidth: 8,
                    boxHeight: 8,
                    usePointStyle: true
                }
            },
            scales: {
                x: {
                    ticks: { color: c.muted, font: { size: 10.5 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 },
                    grid: { display: false },
                    border: { color: c.grid }
                },
                y: {
                    beginAtZero: true,
                    ticks: { color: c.muted, font: { size: 10.5 }, precision: 0 },
                    grid: { color: c.grid, drawBorder: false },
                    border: { display: false }
                }
            }
        };
    }

    function register(chart) {
        registry.push(chart);
        return chart;
    }

    Pulse.lineChart = function (id, labels, series, options) {
        var canvas = document.getElementById(id);
        if (!canvas || !window.Chart) { return null; }
        var opts = baseOptions();
        opts = Object.assign(opts, options || {});
        var c = colors();
        var datasets = series.map(function (s, i) {
            return {
                label: s.label,
                data: s.data,
                borderColor: s.color || palette[i % palette.length],
                backgroundColor: (s.color || palette[i % palette.length]) + '22',
                fill: s.fill !== undefined ? s.fill : true,
                tension: 0.35,
                borderWidth: 2,
                pointRadius: 0,
                pointHoverRadius: 4
            };
        });
        return register(new Chart(canvas, {
            type: 'line',
            data: { labels: labels, datasets: datasets },
            options: opts
        }));
    };

    Pulse.barChart = function (id, labels, data, options) {
        var canvas = document.getElementById(id);
        if (!canvas || !window.Chart) { return null; }
        var opts = baseOptions();
        opts = Object.assign(opts, options || {});
        var c = colors();
        return register(new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: (options && options.label) || 'Total',
                    data: data,
                    backgroundColor: (options && options.color) || '#2563eb',
                    borderRadius: 5,
                    maxBarThickness: 34
                }]
            },
            options: opts
        }));
    };

    Pulse.hbarChart = function (id, labels, data, options) {
        var canvas = document.getElementById(id);
        if (!canvas || !window.Chart) { return null; }
        var opts = baseOptions();
        opts.indexAxis = 'y';
        opts.scales = {
            x: { beginAtZero: true, ticks: { color: colors().muted, font: { size: 10.5 }, precision: 0 }, grid: { color: colors().grid, drawBorder: false }, border: { display: false } },
            y: { ticks: { color: colors().text, font: { size: 11 } }, grid: { display: false }, border: { display: false } }
        };
        opts = Object.assign(opts, options || {});
        return register(new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: (options && options.label) || 'Total',
                    data: data,
                    backgroundColor: (options && options.color) || '#2563eb',
                    borderRadius: 5,
                    maxBarThickness: 22
                }]
            },
            options: opts
        }));
    };

    Pulse.doughnutChart = function (id, labels, data, options) {
        var canvas = document.getElementById(id);
        if (!canvas || !window.Chart) { return null; }
        var c = colors();
        var opts = {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '66%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { color: c.muted, boxWidth: 9, boxHeight: 9, usePointStyle: true, font: { size: 11 }, padding: 12 }
                },
                tooltip: {
                    backgroundColor: '#0f172a', titleColor: '#f8fafc', bodyColor: '#e2e8f0',
                    padding: 10, cornerRadius: 8, usePointStyle: true
                }
            }
        };
        if (options) { opts = Object.assign(opts, options); }
        return register(new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{ data: data, backgroundColor: palette, borderWidth: 0, hoverOffset: 4 }]
            },
            options: opts
        }));
    };

    Pulse.chartCount = function () { return registry.length; };

    window.addEventListener('pulse:theme', function () {
        var c = colors();
        registry.forEach(function (chart) {
            if (!chart || !chart.options) { return; }
            if (chart.options.scales) {
                Object.keys(chart.options.scales).forEach(function (key) {
                    var scale = chart.options.scales[key];
                    if (scale.ticks) { scale.ticks.color = c.muted; }
                    if (scale.grid && scale.grid.display !== false) { scale.grid.color = c.grid; }
                    if (scale.border) { scale.border.color = c.grid; }
                });
            }
            if (chart.options.plugins && chart.options.plugins.legend && chart.options.plugins.legend.labels) {
                chart.options.plugins.legend.labels.color = c.muted;
            }
            chart.update('none');
        });
    });
})();
