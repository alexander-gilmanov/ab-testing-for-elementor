/**
 * A/B Testing for Elementor — editor integration (full-page tests only).
 * - Floating button: "A/B Test this page" when no experiment, "See A/B test results" when experiment active.
 * - Config modal (name, goal, traffic) before creating; then open variant in Elementor.
 * - Results popup: version message, stats, end experiment / define winner, open initial/alternative in editor.
 */
(function () {
    'use strict';

    var config = window.abteEditor;
    if (!config || !config.restUrl) return;

    var restUrl = config.restUrl.replace(/\/$/, '');
    var nonce = config.nonce || '';
    var i18n = config.i18n || {};
    var experimentStatus = config.status || 'draft';
    var pagePublished = (config.postStatus || '') === 'publish';

    function request(method, path, body) {
        var url = restUrl + path;
        return fetch(url, {
            method: method,
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) { return r.json(); });
    }

    function getDocumentId() {
        if (window.elementor && elementor.config && elementor.config.document && elementor.config.document.id) {
            return parseInt(elementor.config.document.id, 10);
        }
        var m = (window.location.search || '').match(/post=(\d+)/);
        return m ? parseInt(m[1], 10) : 0;
    }

    function getDocumentStatus() {
        try {
            if (window.elementor && elementor.documents && elementor.documents.currentDocument) {
                var doc = elementor.documents.currentDocument;
                if (doc && doc.config && doc.config.status) {
                    var s = doc.config.status;
                    if (typeof s === 'object' && s.value) return String(s.value);
                    if (typeof s === 'string') return s;
                }
            }
            if (window.elementor && elementor.documents && elementor.documents.documents) {
                var docs = elementor.documents.documents;
                for (var id in docs) {
                    if (docs.hasOwnProperty(id) && docs[id].config && docs[id].config.status) {
                        var st = docs[id].config.status;
                        if (typeof st === 'object' && st.value) return String(st.value);
                        if (typeof st === 'string') return st;
                    }
                }
            }
        } catch (e) {}
        return '';
    }

    function isOnVariantPage() {
        var docId = getDocumentId();
        return !!config.variantPageId && docId && parseInt(config.variantPageId, 10) === docId;
    }

    function openOverlay(experimentId) {
        if (!experimentId) {
            if (config.adminUrl) window.open(config.adminUrl, '_blank');
            return;
        }
        var overlay = document.getElementById('abte-stats-overlay');
        if (overlay) {
            overlay.style.display = 'flex';
            loadStats(experimentId, overlay);
            return;
        }
        overlay = document.createElement('div');
        overlay.id = 'abte-stats-overlay';
        overlay.className = 'abte-overlay';
        overlay.innerHTML =
            '<div class="abte-overlay-backdrop"></div>' +
            '<div class="abte-overlay-box">' +
            '<button type="button" class="abte-overlay-close-x" aria-label="' + (i18n.close || 'Close') + '">&times;</button>' +
            '<div class="abte-overlay-content"><p>' + (i18n.loading || 'Loading…') + '</p></div>' +
            '<div class="abte-overlay-actions"></div>' +
            '</div>';
        overlay.querySelector('.abte-overlay-backdrop').addEventListener('click', function () { overlay.style.display = 'none'; });
        overlay.querySelector('.abte-overlay-close-x').addEventListener('click', function () { overlay.style.display = 'none'; });
        document.body.appendChild(overlay);
        overlay.style.display = 'flex';
        loadStats(experimentId, overlay);
    }

    function loadStats(experimentId, overlay) {
        var content = overlay.querySelector('.abte-overlay-content');
        var actions = overlay.querySelector('.abte-overlay-actions');
        content.innerHTML = '<p>' + (i18n.loading || 'Loading…') + '</p>';
        actions.innerHTML = '';
        var isControl = !!config.isControl;
        var controlEditUrl = config.controlEditUrl || '';
        var variantEditUrl = config.variantEditUrl || '';
        request('GET', '/experiments/' + experimentId + '/stats')
            .then(function (data) {
                if (data.error) {
                    content.innerHTML = '<p>Experiment not found.</p>';
                    return;
                }
                var versionLine = isControl ? (i18n.thisIsControlVersion || 'This is the Control (A) version') : (i18n.thisIsVariantVersion || 'This is the Variant (B) version');
                var c = data.control || {};
                var v = data.variant || {};
                var avgScroll = (i18n.avgScrollDepth || 'Avg. scroll');
                var avgTime = (i18n.avgTimeOnPage || 'Avg. time');
                var goToControl = (i18n.goToControlVersion || 'Go to Control (A) version');
                var goToVariant = (i18n.goToVariantVersion || 'Go to Variant (B) version');
                content.innerHTML =
                    '<p class="abte-version-message"><strong>' + versionLine + '</strong></p>' +
                    '<table class="abte-stats-table"><thead><tr><th></th><th>' + (i18n.impressions || 'Impressions') + '</th><th>' + (i18n.conversions || 'Conversions') + '</th><th>' + (i18n.rate || 'Rate') + '</th><th>' + avgScroll + '</th><th>' + avgTime + '</th></tr></thead><tbody>' +
                    '<tr><td><strong>' + (i18n.control || 'Control (A)') + '</strong></td><td>' + (c.impressions || 0) + '</td><td>' + (c.conversions || 0) + '</td><td>' + (c.rate || 0) + '%</td><td>' + (c.avg_scroll_depth != null ? c.avg_scroll_depth + '%' : '—') + '</td><td>' + (c.avg_time_on_page != null ? c.avg_time_on_page + 's' : '—') + '</td></tr>' +
                    '<tr><td><strong>' + (i18n.variant || 'Variant (B)') + '</strong></td><td>' + (v.impressions || 0) + '</td><td>' + (v.conversions || 0) + '</td><td>' + (v.rate || 0) + '%</td><td>' + (v.avg_scroll_depth != null ? v.avg_scroll_depth + '%' : '—') + '</td><td>' + (v.avg_time_on_page != null ? v.avg_time_on_page + 's' : '—') + '</td></tr>' +
                    '</tbody></table>' +
                    (data.status === 'running' ? '<div class="abte-winner-actions">' +
                    '<span class="abte-actions-label">' + (i18n.endExperimentDefineWinner || 'End experiment and define winner') + ':</span> ' +
                    '<button type="button" class="elementor-button elementor-button-default abte-apply-winner" data-winner="control">' + (i18n.applyWinnerA || 'Apply winner (A)') + '</button> ' +
                    '<button type="button" class="elementor-button elementor-button-default abte-apply-winner" data-winner="variant">' + (i18n.applyWinnerB || 'Apply winner (B)') + '</button>' +
                    '</div>' : '') +
                    '<p class="abte-significance">' + (function () {
                        var running = data.status === 'running';
                        if (running) return data.significant ? '<span style="color:green">Enough data for significance.</span>' : '<span style="color:#666">Still collecting data.</span>';
                        return '<span style="color:#666">Experiment ended.</span> ' + (data.significant ? '<span style="color:green">Enough data for significance.</span>' : '<span style="color:#666">Not enough data for significance.</span>');
                    })() + '</p>';
                var adminResults = (config.adminUrl || '') + (config.adminUrl.indexOf('?') >= 0 ? '&' : '?') + 'action=results&id=' + experimentId;
                actions.innerHTML =
                    (!isControl && controlEditUrl ? '<a href="' + controlEditUrl + '" class="elementor-button elementor-button-default">' + goToControl + '</a> ' : '') +
                    (isControl && variantEditUrl ? '<a href="' + variantEditUrl + '" class="elementor-button elementor-button-default">' + goToVariant + '</a> ' : '') +
                    '<a href="' + adminResults + '" target="_blank" class="elementor-button elementor-button-default">' + (i18n.goToExperimentSettings || 'Go to experiment settings') + '</a> ' +
                    '<button type="button" class="elementor-button elementor-button-default abte-close-overlay">' + (i18n.close || 'Close') + '</button>';
                content.querySelectorAll('.abte-apply-winner').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var winner = btn.getAttribute('data-winner') || 'control';
                        var msg = winner === 'variant' ? (i18n.applyWinnerB || 'Apply winner (B)') : (i18n.applyWinnerA || 'Apply winner (A)');
                        if (!confirm(msg + '? The other version will be moved to trash.')) return;
                        request('POST', '/experiments/' + experimentId + '/apply-winner', { winner: winner })
                            .then(function (r) {
                                if (r.ok) { overlay.style.display = 'none'; if (config.adminUrl) window.location.href = config.adminUrl; }
                            });
                    });
                });
                actions.querySelector('.abte-close-overlay').addEventListener('click', function () { overlay.style.display = 'none'; });
            })
            .catch(function () { content.innerHTML = '<p>Failed to load stats.</p>'; });
    }

    function showConfigModal(callback) {
        var postId = getDocumentId();
        if (!postId) {
            alert('Could not get page ID.');
            return;
        }
        var pageTitle = '';
        try {
            if (window.elementor && elementor.config && elementor.config.document && elementor.config.document.post_title) {
                pageTitle = elementor.config.document.post_title;
            }
        } catch (e) {}
        var defaultName = (pageTitle ? 'A/B Test: ' + pageTitle : '');

        var overlay = document.getElementById('abte-config-overlay');
        if (overlay) {
            overlay.style.display = 'flex';
            return;
        }
        overlay = document.createElement('div');
        overlay.id = 'abte-config-overlay';
        overlay.className = 'abte-overlay abte-config-overlay';
        overlay.innerHTML =
            '<div class="abte-overlay-backdrop"></div>' +
            '<div class="abte-overlay-box abte-config-box">' +
            '<div class="abte-overlay-content">' +
            '<h3 class="abte-modal-title">' + (i18n.startPageTest || 'A/B Test this page') + '</h3>' +
            '<p class="abte-config-row"><label>' + (i18n.experimentName || 'Experiment name') + '</label><input type="text" id="abte-config-name" class="abte-input" placeholder="' + (defaultName || '') + '" /></p>' +
            '<p class="abte-config-row"><label>' + (i18n.goalType || 'Goal type') + '</label></p>' +
            '<p class="abte-config-row abte-goal-radios">' +
            '<label><input type="radio" name="abte_goal_type" value="url" checked /> ' + (i18n.goalTypeUrl || 'URL') + '</label> ' +
            '<label><input type="radio" name="abte_goal_type" value="form" /> ' + (i18n.goalTypeForm || 'Form') + '</label> ' +
            '<label><input type="radio" name="abte_goal_type" value="engagement" /> ' + (i18n.goalTypeEngagement || 'Engagement') + '</label> ' +
            '<label><input type="radio" name="abte_goal_type" value="cta" /> ' + (i18n.goalTypeCta || 'CTA click') + '</label>' +
            '</p>' +
            (function () {
                var goalPages = config.goalPages || [];
                var goalOptions = '<option value="">' + (i18n.selectGoalPage || '— Select a page —') + '</option>' +
                    goalPages.map(function (p) { return '<option value="' + (p.id || '') + '">' + (p.title || ('ID: ' + p.id)) + '</option>'; }).join('');
                return '<p class="abte-config-row abte-goal-url"><label>' + (i18n.goalPage || 'Goal page') + '</label><select id="abte-config-goal-page-id" class="abte-input large-text">' + goalOptions + '</select></p>';
            })() +
            '<div class="abte-config-row abte-goal-form" style="display:none"><div class="abte-info-box"><span class="abte-info-icon" aria-hidden="true">i</span><span class="abte-info-text">' + (i18n.goalFormSelector || 'Add the CSS class abte-cta to your form in Elementor: Advanced → Layout → CSS classes. When the form is submitted (even via AJAX), a conversion is recorded (once per session).') + '</span></div></div>' +
            '<p class="abte-config-row abte-goal-engagement" style="display:none">' +
            '<label>' + (i18n.goalScrollPct || 'Scroll %') + ' <input type="number" id="abte-config-scroll" value="75" min="1" max="100" class="abte-input small" /></label> ' +
            '<label>' + (i18n.goalTimeSec || 'Time (s)') + ' <input type="number" id="abte-config-time" value="30" min="1" max="3600" class="abte-input small" /></label>' +
            '</p>' +
            '<div class="abte-config-row abte-goal-cta" style="display:none"><div class="abte-info-box"><span class="abte-info-icon" aria-hidden="true">i</span><span class="abte-info-text">' + (i18n.goalCtaInstructions || 'Add the CSS class abte-cta in Elementor: Advanced → Layout → CSS classes.') + '</span></div></div>' +
            '<p class="abte-config-row"><label>' + (i18n.trafficSplit || 'Traffic to variant (%)') + '</label><input type="number" id="abte-config-traffic" value="50" min="1" max="99" class="abte-input small" /></p>' +
            '</div>' +
            '<p class="abte-config-error" style="display:none;"></p>' +
            '<div class="abte-overlay-actions">' +
            '<button type="button" class="elementor-button elementor-button-default abte-btn-cancel">' + (i18n.cancel || 'Cancel') + '</button> ' +
            '<button type="button" class="elementor-button elementor-button-success abte-btn-create">' + (i18n.createExperiment || 'Create A/B test') + '</button>' +
            '</div>' +
            '</div>';
        document.body.appendChild(overlay);

        var nameInput = overlay.querySelector('#abte-config-name');
        var goalTypeInputs = overlay.querySelectorAll('input[name="abte_goal_type"]');
        var goalPageSelect = overlay.querySelector('#abte-config-goal-page-id');
        var scrollInput = overlay.querySelector('#abte-config-scroll');
        var timeInput = overlay.querySelector('#abte-config-time');
        var createBtn = overlay.querySelector('.abte-btn-create');

        function showGoalRows(v) {
            overlay.querySelectorAll('.abte-goal-url').forEach(function (el) { el.style.display = (v === 'url' ? '' : 'none'); });
            overlay.querySelectorAll('.abte-goal-form').forEach(function (el) { el.style.display = (v === 'form' ? '' : 'none'); });
            overlay.querySelectorAll('.abte-goal-engagement').forEach(function (el) { el.style.display = (v === 'engagement' ? '' : 'none'); });
            overlay.querySelectorAll('.abte-goal-cta').forEach(function (el) { el.style.display = (v === 'cta' ? '' : 'none'); });
        }

        function getSelectedGoalType() {
            var el = overlay.querySelector('input[name="abte_goal_type"]:checked');
            return (el && el.value) || 'url';
        }

        function isConfigValid() {
            if (nameInput && !nameInput.value.trim()) {
                return false;
            }
            var goalType = getSelectedGoalType();
            if (goalType === 'url') {
                if (!goalPageSelect || !parseInt(goalPageSelect.value, 10)) {
                    return false;
                }
            }
            if (goalType === 'engagement') {
                var scrollVal = parseInt(scrollInput && scrollInput.value, 10) || 0;
                var timeVal = parseInt(timeInput && timeInput.value, 10) || 0;
                if (scrollVal <= 0 && timeVal <= 0) {
                    return false;
                }
            }
            return true;
        }

        var configErrorEl = overlay.querySelector('.abte-config-error');
        var configAttempted = false;

        function getValidationMessage() {
            if (nameInput && !nameInput.value.trim()) {
                return i18n.validationName || 'Please enter an experiment name.';
            }
            var goalType = getSelectedGoalType();
            if (goalType === 'url' && (!goalPageSelect || !parseInt(goalPageSelect.value, 10))) {
                return i18n.validationGoalPage || 'Please select a goal page.';
            }
            if (goalType === 'engagement') {
                var scrollVal = parseInt(scrollInput && scrollInput.value, 10) || 0;
                var timeVal = parseInt(timeInput && timeInput.value, 10) || 0;
                if (scrollVal <= 0 && timeVal <= 0) {
                    return i18n.validationEngagement || 'Enter at least one engagement threshold.';
                }
            }
            return '';
        }

        function updateCreateState() {
            if (!createBtn) return;
            var valid = isConfigValid();
            createBtn.disabled = !valid;
            if (configErrorEl && configAttempted) {
                var msg = getValidationMessage();
                configErrorEl.textContent = msg;
                configErrorEl.style.display = msg ? '' : 'none';
            }
        }

        overlay.querySelectorAll('input[name="abte_goal_type"]').forEach(function (r) {
            r.addEventListener('change', function () {
                showGoalRows(this.value);
                updateCreateState();
            });
        });

        if (goalPageSelect) {
            goalPageSelect.addEventListener('change', updateCreateState);
        }
        if (scrollInput) {
            scrollInput.addEventListener('input', updateCreateState);
        }
        if (timeInput) {
            timeInput.addEventListener('input', updateCreateState);
        }
        if (nameInput) {
            nameInput.addEventListener('input', updateCreateState);
        }

        overlay.querySelector('.abte-overlay-backdrop').addEventListener('click', function () { overlay.style.display = 'none'; });
        overlay.querySelector('.abte-btn-cancel').addEventListener('click', function () { overlay.style.display = 'none'; });
        overlay.querySelector('.abte-btn-create').addEventListener('click', function () {
            configAttempted = true;
            if (!isConfigValid()) {
                updateCreateState();
                return;
            }
            var name = (overlay.querySelector('#abte-config-name').value || '').trim() || defaultName;
            var goalType = (overlay.querySelector('input[name="abte_goal_type"]:checked') || {}).value || 'url';
            var goalPageIdEl = overlay.querySelector('#abte-config-goal-page-id');
            var goalPageId = goalPageIdEl ? (parseInt(goalPageIdEl.value, 10) || 0) : 0;
            var scrollPct = parseInt(overlay.querySelector('#abte-config-scroll').value, 10) || 75;
            var timeSec = parseInt(overlay.querySelector('#abte-config-time').value, 10) || 30;
            var traffic = parseInt(overlay.querySelector('#abte-config-traffic').value, 10) || 50;
            overlay.style.display = 'none';
            var payload = {
                page_id: postId,
                name: name,
                goal_type: goalType,
                goal_form_selector: '',
                goal_scroll_pct: scrollPct,
                goal_time_sec: timeSec,
                traffic_split: traffic
            };
            if (goalType === 'url' && goalPageId) {
                payload.goal_page_id = goalPageId;
            }
            callback(payload);
        });
        updateCreateState();
        overlay.style.display = 'flex';
    }

    function createExperimentAndOpenVariant(payload) {
        request('POST', '/experiments/create-full-page', payload)
            .then(function (data) {
                if (data.error) {
                    alert('Failed to create experiment.');
                    return;
                }
                if (data.edit_variant_url) {
                    window.open(data.edit_variant_url, '_blank');
                }

                // Prevent duplicate experiment creation flow in the original tab:
                //  - Hide the floating button so the user cannot re-trigger "A/B Test this page"
                //    while the variant editor is open in a new tab.
                //  - Do not open the stats/results overlay here; the main focus is now the
                //    newly opened variant tab.
                var btn = document.getElementById('abte-editor-btn');
                if (btn) {
                    btn.style.display = 'none';
                }

                // Update local config so that if the editor is reloaded later in this tab,
                // it knows an experiment exists for this page.
                config.hasExperiment = true;
                config.experimentId = data.experiment_id;
            })
            .catch(function () { alert('Request failed.'); });
    }

    function onAbTestPageClick() {
        showConfigModal(function (payload) {
            createExperimentAndOpenVariant(payload);
        });
    }

    function onFabClick() {
        if (!config.hasExperiment || !config.experimentId) {
            onAbTestPageClick();
            return;
        }

        var status = experimentStatus || 'draft';
        var isVariant = isOnVariantPage();

        // Running experiment: open stats/results overlay.
        if (status === 'running') {
            openOverlay(config.experimentId);
            return;
        }

        // Draft/paused: on variant page, offer to start experiment after publish.
        if (isVariant) {
            var docStatus = getDocumentStatus();
            var s = (docStatus || '').toLowerCase();
            // Block only when clearly not published (common statuses: draft, auto-draft, pending).
            if (s === 'draft' || s === 'auto-draft' || s === 'pending') {
                alert(i18n.publishVariantFirst || 'Please publish the variant page before starting the experiment.');
                return;
            }
            if (!confirm(i18n.startExperiment || 'Start experiment')) {
                return;
            }
            request('POST', '/experiments/' + config.experimentId + '/start', {})
                .then(function (resp) {
                    if (resp && resp.ok) {
                        experimentStatus = 'running';
                        // Update button label and open results.
                        updateFabLabel();
                        openOverlay(config.experimentId);
                    } else if (resp && resp.error) {
                        alert(resp.error);
                    } else {
                        alert('Failed to start experiment.');
                    }
                })
                .catch(function () { alert('Failed to start experiment.'); });
            return;
        }

        // Non-variant page with a draft/paused experiment: just open results/settings.
        openOverlay(config.experimentId);
    }

    function getFabLabel() {
        if (!config.hasExperiment || !config.experimentId) {
            return (i18n.startPageTest || 'A/B Test this page');
        }
        var status = experimentStatus || 'draft';
        var isVariant = isOnVariantPage();
        if (status === 'running') {
            return (i18n.seeAbTestResults || 'See A/B test results');
        }
        if (isVariant) {
            return (i18n.startExperiment || 'Start experiment');
        }
        return (i18n.seeAbTestResults || 'See A/B test results');
    }

    function updateFabLabel() {
        var btn = document.getElementById('abte-editor-btn');
        if (!btn) return;
        var label = getFabLabel();
        btn.setAttribute('aria-label', label);
        btn.setAttribute('title', label);
        var labelSpan = btn.querySelector('.abte-editor-fab-label');
        if (labelSpan) {
            labelSpan.textContent = label;
        }
    }

    function addAbTestButton() {
        if (document.getElementById('abte-editor-btn')) return;

        var label = getFabLabel();

        var btn = document.createElement('button');
        btn.id = 'abte-editor-btn';
        btn.type = 'button';
        btn.className = 'abte-editor-fab';
        btn.setAttribute('aria-label', label);
        btn.setAttribute('title', label);
        btn.innerHTML = '<span class="abte-editor-fab-icon">AB</span><span class="abte-editor-fab-label">' + label + '</span>';
        if (!pagePublished) {
            btn.style.display = 'none';
        }
        document.body.appendChild(btn);
        btn.addEventListener('click', onFabClick);
    }

    function onAfterSave() {
        if (pagePublished) return;
        var status = getDocumentStatus().toLowerCase();
        if (status === 'publish') {
            pagePublished = true;
            var btn = window.document.getElementById('abte-editor-btn');
            if (btn) {
                btn.style.display = '';
                updateFabLabel();
            }
        }
    }

    function init() {
        addAbTestButton();
        if (!pagePublished) {
            function checkAfterSave() {
                if (pagePublished) return;
                setTimeout(onAfterSave, 500);
            }
            try { elementor.channels.editor.on('saved', checkAfterSave); } catch (e) {}
            try { elementor.saver.on('after:save', checkAfterSave); } catch (e) {}
        }
    }

    if (window.elementor) {
        init();
    } else {
        window.addEventListener('elementor/init', init);
    }

    window.abteOpenResults = openOverlay;
})();
