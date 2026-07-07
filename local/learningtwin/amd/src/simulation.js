// jshint esversion:6
/**
 * local_learningtwin/simulation
 * What-If Simulation Tool AMD module.
 * All config passed via js_call_amd init argument.
 */
define([], function() {
    'use strict';

    var _config      = {};
    var _currentType = 'duration_change';
    var _modules     = [];

    var paramTemplates = {
        duration_change: function() {
            var div = document.createElement('div');
            div.innerHTML = [
                '<div class="lt-form-group">',
                '<label class="lt-label">Duration change (hours)</label>',
                '<input type="range" class="lt-range" id="lt-param-hours" min="-10" max="20" step="1" value="5">',
                '<div style="display:flex;justify-content:space-between;margin-top:4px">',
                '<span class="lt-text-sm lt-text-muted">-10h</span>',
                '<strong id="lt-param-hours-val" style="color:var(--lt-primary)">+5h</strong>',
                '<span class="lt-text-sm lt-text-muted">+20h</span>',
                '</div></div>'
            ].join('');

            setTimeout(function() {
                var range = document.getElementById('lt-param-hours');
                var val   = document.getElementById('lt-param-hours-val');
                if (range && val) {
                    range.addEventListener('input', function() {
                        val.textContent = (parseFloat(range.value) >= 0 ? '+' : '') + range.value + 'h';
                    });
                }
            }, 50);

            return div;
        },
        module_removal: function() {
            var div = document.createElement('div');
            div.innerHTML = [
                '<div class="lt-form-group">',
                '<label class="lt-label">Module to remove</label>',
                '<select class="lt-select" id="lt-param-cmid">',
                '<option value="">Loading modules...</option>',
                '</select></div>'
            ].join('');

            setTimeout(function() { populateModules(); }, 50);
            return div;
        },
        module_reorder: function() {
            var div = document.createElement('div');
            div.innerHTML = [
                '<div class="lt-form-group">',
                '<label class="lt-label">Reorder strategy</label>',
                '<select class="lt-select" id="lt-param-reorder">',
                '<option value="1">Easy content first (recommended)</option>',
                '<option value="0">Hard content first</option>',
                '</select></div>'
            ].join('');
            return div;
        },
        language_change: function() {
            var div = document.createElement('div');
            div.innerHTML = [
                '<div class="lt-form-group">',
                '<label class="lt-label">Target language</label>',
                '<select class="lt-select" id="lt-param-lang">',
                '<option value="fr">French</option>',
                '<option value="de">German</option>',
                '<option value="es">Spanish</option>',
                '<option value="ar">Arabic</option>',
                '<option value="zh">Chinese (Simplified)</option>',
                '<option value="ja">Japanese</option>',
                '<option value="hi">Hindi</option>',
                '</select></div>'
            ].join('');
            return div;
        }
    };

    // ── Scenario selection ────────────────────────────────────────────────────
    function selectScenario(type) {
        _currentType = type;

        document.querySelectorAll('.lt-sim-control').forEach(function(el) {
            if (el.getAttribute('data-type') === type) {
                el.classList.add('lt-sim-control--active');
            } else {
                el.classList.remove('lt-sim-control--active');
            }
        });

        var label = document.getElementById('lt-sim-scenario-label');
        if (label) {
            var titles = {
                duration_change: 'Duration change',
                module_removal:  'Remove a module',
                module_reorder:  'Reorder modules',
                language_change: 'Language change'
            };
            label.textContent = titles[type] || type;
        }

        var area = document.getElementById('lt-sim-params');
        if (area && paramTemplates[type]) {
            area.innerHTML = '';
            area.appendChild(paramTemplates[type]());
        }
    }

    // ── Load course ───────────────────────────────────────────────────────────
    function loadCourse() {
        var sel = document.getElementById('lt-sim-course');
        if (!sel || !sel.value) { return; }

        _config.courseid = parseInt(sel.value, 10);

        var panel = document.getElementById('lt-sim-panel');
        if (panel) { panel.style.display = 'grid'; }

        selectScenario(_currentType);
        fetchCourseModules(_config.courseid);
    }

    function fetchCourseModules(courseid) {
        var body = new URLSearchParams({
            action:   'get_course_modules',
            courseid: courseid,
            sesskey:  _config.sesskey || ''
        });

        fetch(_config.ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                _modules = data.data || [];
                if (_currentType === 'module_removal') { populateModules(); }
            }
        })
        .catch(function() {});
    }

    function populateModules() {
        var sel = document.getElementById('lt-param-cmid');
        if (!sel) { return; }

        sel.innerHTML = '';

        if (!_modules.length) {
            var opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'No modules found';
            sel.appendChild(opt);
            return;
        }

        _modules.forEach(function(m) {
            var opt = document.createElement('option');
            opt.value = m.id;
            opt.textContent = '[' + m.type + '] ' + m.name;
            sel.appendChild(opt);
        });
    }

    // ── Run simulation ────────────────────────────────────────────────────────
    function runSimulation() {
        if (!_config.courseid) {
            alert('Please select and load a course first.');
            return;
        }

        var params = buildParams();
        setRunning(true);

        var body = new URLSearchParams({
            action:   'simulate',
            userid:   _config.userid   || 0,
            courseid: _config.courseid || 0,
            type:     _currentType,
            params:   JSON.stringify(params),
            sesskey:  _config.sesskey  || ''
        });

        fetch(_config.ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
        .then(function(r) { return r.json(); })
        .then(function(json) {
            setRunning(false);
            if (json.success && json.data) {
                renderResult(json.data);
            } else {
                alert('Simulation error: ' + (json.error || 'Unknown error'));
            }
        })
        .catch(function(e) {
            setRunning(false);
            alert('Network error: ' + e.message);
        });
    }

    function buildParams() {
        switch (_currentType) {
            case 'duration_change':
                return { delta_hours: parseFloat(document.getElementById('lt-param-hours') ? document.getElementById('lt-param-hours').value : 0) };
            case 'module_removal':
                return { cmid: parseInt(document.getElementById('lt-param-cmid') ? document.getElementById('lt-param-cmid').value : 0, 10) };
            case 'module_reorder':
                return { easy_first: (document.getElementById('lt-param-reorder') ? document.getElementById('lt-param-reorder').value : '1') === '1' };
            case 'language_change':
                return { language: document.getElementById('lt-param-lang') ? document.getElementById('lt-param-lang').value : 'en' };
            default:
                return {};
        }
    }

    function renderResult(data) {
        var placeholder = document.getElementById('lt-sim-placeholder');
        var body        = document.getElementById('lt-sim-result-body');

        if (placeholder) { placeholder.style.display = 'none'; }
        if (!body)       { return; }

        body.classList.remove('lt-hidden');

        var ci  = data.completion_impact    || 0;
        var si  = data.score_impact         || 0;
        var ei  = data.engagement_impact    || 0;
        var bc  = data.baseline_completion  || 0;
        var pc  = data.projected_completion || 0;
        var bs  = data.baseline_score       || 0;

        function sign(v) { return v > 0 ? '+' : ''; }
        function impactColor(v) { return v > 0 ? 'var(--lt-success)' : (v < 0 ? 'var(--lt-danger)' : 'var(--lt-text-muted)'); }
        function progClass(v)   { return v > 0 ? 'lt-progress__bar--success' : (v < 0 ? 'lt-progress__bar--danger' : ''); }

        body.innerHTML = [
            '<div class="lt-kpi-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:16px">',
            kpiBox('Completion Impact', sign(ci) + ci.toFixed(1) + '%', bc + '% → ' + pc + '%', impactColor(ci)),
            kpiBox('Score Impact', sign(si) + si.toFixed(1) + '%', bs + '% → ' + Math.max(0, Math.min(100, bs + si)).toFixed(1) + '%', impactColor(si)),
            kpiBox('Engagement', sign(ei) + ei.toFixed(1) + '%', 'predicted change', impactColor(ei)),
            '</div>',
            '<div style="margin-bottom:14px">',
            '<div class="lt-text-sm lt-text-muted" style="margin-bottom:6px">Completion probability — before vs after</div>',
            '<div style="display:flex;gap:8px;align-items:center;margin-bottom:6px">',
            '<span class="lt-text-sm" style="min-width:40px">Before</span>',
            '<div class="lt-progress" style="flex:1"><div class="lt-progress__bar" style="width:' + bc + '%"></div></div>',
            '<span class="lt-text-sm" style="min-width:30px">' + bc + '%</span>',
            '</div>',
            '<div style="display:flex;gap:8px;align-items:center">',
            '<span class="lt-text-sm" style="min-width:40px">After</span>',
            '<div class="lt-progress" style="flex:1"><div class="lt-progress__bar ' + progClass(ci) + '" style="width:' + Math.max(0, Math.min(100, pc)) + ';width:' + pc + '%"></div></div>',
            '<span class="lt-text-sm" style="min-width:30px">' + pc + '%</span>',
            '</div></div>',
            '<div style="background:var(--lt-primary-pale,#e8f0f6);border-radius:var(--lt-radius-sm,8px);padding:14px">',
            '<div class="lt-text-sm lt-fw-600" style="margin-bottom:5px;color:var(--lt-primary)">Analysis</div>',
            '<div class="lt-text-sm">' + (data.summary || '') + '</div>',
            '</div>'
        ].join('');
    }

    function kpiBox(label, value, sub, color) {
        return [
            '<div class="lt-kpi">',
            '<div class="lt-kpi__label">' + label + '</div>',
            '<div class="lt-kpi__value" style="font-size:1.6rem;color:' + color + '">' + value + '</div>',
            '<div class="lt-kpi__sub">' + sub + '</div>',
            '</div>'
        ].join('');
    }

    function setRunning(running) {
        var btn = document.getElementById('lt-sim-run-btn');
        if (!btn) { return; }
        btn.disabled    = running;
        btn.textContent = running ? 'Running\u2026' : 'Run simulation';
    }

    // ── Init ──────────────────────────────────────────────────────────────────
    function init(config) {
        _config = config || {};

        // Bind scenario type clicks via event delegation.
        var typesContainer = document.getElementById('lt-scenario-types');
        if (typesContainer) {
            typesContainer.addEventListener('click', function(e) {
                var ctrl = e.target.closest('.lt-sim-control');
                if (ctrl) { selectScenario(ctrl.getAttribute('data-type')); }
            });
        }

        // Bind load button.
        var loadBtn = document.getElementById('lt-sim-load-btn');
        if (loadBtn) { loadBtn.addEventListener('click', loadCourse); }

        // Bind run button.
        var runBtn = document.getElementById('lt-sim-run-btn');
        if (runBtn) { runBtn.addEventListener('click', runSimulation); }

        // Initial param render.
        selectScenario('duration_change');

        // Auto-load if courseid pre-set.
        if (_config.courseid) {
            loadCourse();
        }
    }

    return { init: init };
});
