// jshint esversion:6
/**
 * local_learningtwin/admin_dashboard
 * Admin dashboard AMD module.
 */
define([], function() {
    'use strict';

    var PRIMARY  = '#003152';
    var SECONDARY = '#EC9706';
    var SUCCESS  = '#27ae60';
    var DANGER   = '#e74c3c';
    var WARNING  = '#f39c12';

    function loadChart() {
        return new Promise(function(resolve) {
            if (window.Chart) { resolve(window.Chart); return; }
            var s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js';
            s.onload = function() { resolve(window.Chart); };
            s.onerror = function() { resolve(null); };
            document.head.appendChild(s);
        });
    }

    function initPlatformTrend(Chart, trend) {
        var canvas = document.getElementById('lt-platform-trend');
        if (!canvas || !Chart || !trend || !trend.length) { return; }

        new Chart(canvas, {
            type: 'line',
            data: {
                labels: trend.map(function(d) { return d.day; }),
                datasets: [{
                    label: 'Platform Activity',
                    data: trend.map(function(d) { return d.count; }),
                    borderColor: SECONDARY,
                    backgroundColor: 'rgba(236,151,6,0.08)',
                    borderWidth: 2,
                    tension: 0.4,
                    fill: true,
                    pointRadius: 2,
                    pointBackgroundColor: SECONDARY
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxTicksLimit: 10, font: { size: 11 } }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: { font: { size: 11 } }
                    }
                }
            }
        });
    }

    function initAdminRiskDonut(Chart, risk) {
        var canvas = document.getElementById('lt-admin-risk-donut');
        if (!canvas || !Chart || !risk) { return; }

        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: ['High', 'Medium', 'Low'],
                datasets: [{
                    data: [risk.high || 0, risk.medium || 0, risk.low || 0],
                    backgroundColor: [DANGER, WARNING, SUCCESS],
                    borderWidth: 3,
                    borderColor: '#ffffff',
                    cutout: '65%'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) { return ' ' + ctx.label + ': ' + ctx.parsed; }
                        }
                    }
                }
            }
        });
    }

    function init(config) {
        config = config || {};

        var trend = config.trend || [];
        var risk  = config.risk  || {};

        loadChart().then(function(Chart) {
            if (!Chart) { return; }
            initPlatformTrend(Chart, trend);
            initAdminRiskDonut(Chart, risk);
        });
    }

    return { init: init };
});
