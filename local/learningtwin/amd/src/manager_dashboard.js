// jshint esversion:6
/**
 * local_learningtwin/manager_dashboard
 * Manager dashboard AMD module.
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

    // ── Risk donut ────────────────────────────────────────────────────────────
    function initRiskDonut(Chart, risk) {
        var canvas = document.getElementById('lt-risk-donut');
        if (!canvas || !Chart || !risk) { return; }

        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: ['High Risk', 'Medium Risk', 'Low Risk'],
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

    // ── Course effectiveness bar chart ────────────────────────────────────────
    function initEffectivenessChart(Chart, courses) {
        var canvas = document.getElementById('lt-effectiveness-chart');
        if (!canvas || !Chart || !courses || !courses.length) { return; }

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: courses.map(function(c) { return truncate(c.coursename, 22); }),
                datasets: [
                    {
                        label: 'Avg Completion %',
                        data: courses.map(function(c) { return c.avg_completion; }),
                        backgroundColor: PRIMARY,
                        borderRadius: 4,
                        barPercentage: 0.55
                    },
                    {
                        label: 'Avg Score %',
                        data: courses.map(function(c) { return c.avg_score; }),
                        backgroundColor: SECONDARY,
                        borderRadius: 4,
                        barPercentage: 0.55
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        labels: { font: { size: 11 }, padding: 10 }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 }, maxRotation: 30 }
                    },
                    y: {
                        beginAtZero: true,
                        max: 100,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: {
                            font: { size: 11 },
                            callback: function(v) { return v + '%'; }
                        }
                    }
                }
            }
        });
    }

    // ── Heatmap builder ───────────────────────────────────────────────────────
    function buildHeatmap(heatmapData, members) {
        var container = document.getElementById('lt-heatmap-container');
        if (!container) { return; }

        if (!heatmapData || !heatmapData.length) {
            container.innerHTML = '<div class="lt-empty" style="padding:24px"><div class="lt-empty__title">No topic data available</div></div>';
            return;
        }

        // Build topic and user index.
        var topicSet = {};
        var userSet  = {};
        heatmapData.forEach(function(r) {
            topicSet[r.topic] = true;
            userSet[r.userid] = true;
        });

        var topics  = Object.keys(topicSet).slice(0, 10);
        var userids = Object.keys(userSet).map(Number);

        // Name map.
        var nameMap = {};
        if (members) {
            members.forEach(function(m) { nameMap[m.userid] = m.fullname; });
        }

        // Lookup: userid:topic => mastery.
        var lookup = {};
        heatmapData.forEach(function(r) {
            lookup[r.userid + ':' + r.topic] = r.mastery;
        });

        var html = '<div style="overflow-x:auto"><table style="border-collapse:collapse;font-size:11px;min-width:100%">';
        html += '<thead><tr><th style="padding:8px 10px;text-align:left;font-weight:600;color:var(--lt-text-muted);border-bottom:2px solid var(--lt-border)">Learner</th>';
        topics.forEach(function(t) {
            html += '<th style="padding:6px 5px;font-weight:600;color:var(--lt-text-muted);border-bottom:2px solid var(--lt-border);max-width:70px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' + esc(t) + '">' + esc(truncate(t, 9)) + '</th>';
        });
        html += '</tr></thead><tbody>';

        userids.forEach(function(uid) {
            var name = nameMap[uid] || ('User ' + uid);
            html += '<tr><td style="padding:5px 10px;font-weight:500;border-bottom:1px solid var(--lt-border);white-space:nowrap">' + esc(truncate(name, 16)) + '</td>';
            topics.forEach(function(t) {
                var val = lookup[uid + ':' + t];
                var bg  = val == null ? '#f0f0f0' : heatColor(val);
                var col = val == null ? '#999' : (val > 50 ? '#fff' : '#333');
                var lbl = val == null ? '&mdash;' : Math.round(val) + '%';
                html += '<td style="padding:3px 5px;border-bottom:1px solid var(--lt-border)">';
                html += '<div style="width:36px;height:22px;border-radius:4px;background:' + bg + ';color:' + col + ';font-size:10px;font-weight:600;display:flex;align-items:center;justify-content:center" title="' + esc(t) + ': ' + (val == null ? 'No data' : Math.round(val) + '%') + '">' + lbl + '</div>';
                html += '</td>';
            });
            html += '</tr>';
        });

        html += '</tbody></table></div>';
        container.innerHTML = html;
    }

    function heatColor(pct) {
        if (pct >= 80) { return '#27ae60'; }
        if (pct >= 60) { return '#2ecc71'; }
        if (pct >= 40) { return '#f39c12'; }
        if (pct >= 20) { return '#e67e22'; }
        return '#e74c3c';
    }

    // ── Table filter ──────────────────────────────────────────────────────────
    function bindTableFilter() {
        var input = document.getElementById('lt-member-search');
        if (!input) { return; }

        input.addEventListener('input', function() {
            var q = input.value.toLowerCase().trim();
            var rows = document.querySelectorAll('#lt-team-table tbody tr[data-name]');
            rows.forEach(function(row) {
                var name = (row.getAttribute('data-name') || '').toLowerCase();
                row.style.display = (!q || name.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────
    function truncate(str, n) {
        return str && str.length > n ? str.slice(0, n) + '\u2026' : (str || '');
    }

    function esc(s) {
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // ── Init ──────────────────────────────────────────────────────────────────
    function init(config) {
        config = config || {};

        var risk          = config.risk          || {};
        var effectiveness = config.effectiveness || [];
        var heatmap       = config.heatmap       || [];
        var members       = config.members       || [];

        loadChart().then(function(Chart) {
            if (!Chart) { return; }
            initRiskDonut(Chart, risk);
            initEffectivenessChart(Chart, effectiveness);
        });

        buildHeatmap(heatmap, members);
        bindTableFilter();
    }

    return { init: init };
});
