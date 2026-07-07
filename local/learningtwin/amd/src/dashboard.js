// jshint esversion:6
/**
 * local_learningtwin/dashboard
 * Learner dashboard AMD module.
 * Data is passed via js_call_amd config — NOT window globals.
 */
define(['core/ajax', 'core/notification'], function(Ajax, Notification) {
    'use strict';

    var PRIMARY   = '#003152';
    var SECONDARY = '#EC9706';
    var SUCCESS   = '#27ae60';
    var DANGER    = '#e74c3c';
    var WARNING   = '#f39c12';

    var _config = {};

    // ── Chart.js loader ───────────────────────────────────────────────────────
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

    // ── Engagement trend line chart ───────────────────────────────────────────
    function initEngagementChart(Chart, data) {
        var canvas = document.getElementById('lt-engagement-chart');
        if (!canvas || !Chart || !data || !data.length) { return; }

        new Chart(canvas, {
            type: 'line',
            data: {
                labels: data.map(function(d) { return d.day; }),
                datasets: [{
                    label: 'Activity',
                    data: data.map(function(d) { return d.count; }),
                    borderColor: PRIMARY,
                    backgroundColor: 'rgba(0,49,82,0.07)',
                    borderWidth: 2,
                    tension: 0.4,
                    fill: true,
                    pointRadius: 2,
                    pointBackgroundColor: PRIMARY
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
                        grid: { color: 'rgba(0,0,0,0.05)' },
                        ticks: { font: { size: 11 } }
                    }
                }
            }
        });
    }

    // ── Skill radar chart ─────────────────────────────────────────────────────
    function initSkillRadar(Chart, skills) {
        var canvas = document.getElementById('lt-skill-radar');
        if (!canvas || !Chart || !skills || !skills.length) { return; }

        var sliced = skills.slice(0, 8);

        new Chart(canvas, {
            type: 'radar',
            data: {
                labels: sliced.map(function(s) { return s.topic; }),
                datasets: [{
                    label: 'Mastery %',
                    data: sliced.map(function(s) { return s.mastery; }),
                    borderColor: PRIMARY,
                    backgroundColor: 'rgba(0,49,82,0.1)',
                    borderWidth: 2,
                    pointBackgroundColor: SECONDARY,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    r: {
                        min: 0,
                        max: 100,
                        ticks: { stepSize: 25, font: { size: 10 } },
                        grid: { color: 'rgba(0,0,0,0.07)' }
                    }
                }
            }
        });
    }

    // ── Twin score gauge ──────────────────────────────────────────────────────
    function initGauge(Chart, score) {
        var canvas = document.getElementById('lt-gauge-chart');
        if (!canvas || !Chart) { return; }

        var color = score >= 70 ? SUCCESS : (score >= 40 ? WARNING : DANGER);

        new Chart(canvas, {
            type: 'doughnut',
            data: {
                datasets: [{
                    data: [score, 100 - score],
                    backgroundColor: [color, 'rgba(0,0,0,0.06)'],
                    borderWidth: 0,
                    cutout: '78%'
                }]
            },
            options: {
                responsive: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { enabled: false }
                }
            }
        });
    }

    // ── Dismiss recommendation ────────────────────────────────────────────────
    function bindDismissButtons(ajaxurl, sesskey) {
        var btns = document.querySelectorAll('[data-dismiss-id]');
        btns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = btn.getAttribute('data-dismiss-id');
                if (!id) { return; }

                var body = new URLSearchParams({
                    action:  'dismiss_recommendation',
                    id:      id,
                    sesskey: sesskey || (window.M && M.cfg ? M.cfg.sesskey : '')
                });

                fetch(ajaxurl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        var el = document.getElementById('lt-reco-' + id);
                        if (el) {
                            el.style.transition = 'opacity 0.3s';
                            el.style.opacity = '0';
                            setTimeout(function() { el.remove(); }, 300);
                        }
                    }
                })
                .catch(function() {});
            });
        });
    }

    // ── Init ──────────────────────────────────────────────────────────────────
    function init(config) {
        _config = config || {};

        var engagement = _config.engagement || [];
        var skills     = _config.skills     || [];
        var gauge      = _config.gauge      || 0;
        var ajaxurl    = _config.ajaxurl    || (window.M && M.cfg ? M.cfg.wwwroot + '/local/learningtwin/ajax.php' : '');
        var sesskey    = _config.sesskey    || (window.M && M.cfg ? M.cfg.sesskey : '');

        loadChart().then(function(Chart) {
            if (!Chart) { return; }
            initEngagementChart(Chart, engagement);
            initSkillRadar(Chart, skills);
            initGauge(Chart, gauge);
        });

        bindDismissButtons(ajaxurl, sesskey);
    }

    return { init: init };
});
