/**
 * A/B Testing for Elementor — tracking: impression, conversion, session metrics (scroll, time).
 * Deferred load; sendBeacon on visibilitychange/pagehide.
 * On goal (thank-you) pages: script loads with goalConversions; records conversion once per session per experiment.
 */
(function () {
	'use strict';

	var config = window.abteTracking;
	if (!config || !config.restUrl) return;

	var restUrl = config.restUrl.replace(/\/$/, '');
	var postId = config.postId || 0;

	var impressionSent = false;
	var conversionSent = false;
	var metricsSent = false;
	var scrollMax = 0;
	var startTime = Date.now();

	function getSessionId() {
		try {
			var m = document.cookie.match(/PHPSESSID=([^;]+)/);
			if (m && m[1]) return m[1].substring(0, 32);
		} catch (e) {}
		var k = 'abte_sid';
		try {
			var s = sessionStorage.getItem(k);
			if (s) return s;
			s = 's_' + Math.random().toString(36).slice(2) + '_' + Date.now();
			sessionStorage.setItem(k, s);
			return s;
		} catch (e) {
			return 's_' + Date.now();
		}
	}

	function sendTracking(path, body) {
		var url = restUrl.replace(/\/$/, '') + '/' + (path || '').replace(/^\//, '');
		var payload = JSON.stringify(body);
		if (typeof fetch !== 'undefined') {
			fetch(url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: payload,
				keepalive: true
			}).catch(function () {});
			return;
		}
		var blob = new Blob([payload], { type: 'application/json' });
		if (navigator.sendBeacon && navigator.sendBeacon(url, blob)) return;
		var xhr = new XMLHttpRequest();
		xhr.open('POST', url, false);
		xhr.setRequestHeader('Content-Type', 'application/json');
		try { xhr.send(payload); } catch (e) {}
	}

	// Goal (thank-you) page only: record conversion once per session per experiment; no impression.
	if (config.isGoalPageOnly && config.goalConversions && config.goalConversions.length) {
		var sessionId = getSessionId();
		config.goalConversions.forEach(function (item) {
			var key = 'abte_conv_' + (item.experimentId || 0);
			try {
				if (sessionStorage.getItem(key)) return;
				sessionStorage.setItem(key, '1');
			} catch (e) { return; }
			sendTracking('record-conversion', {
				experiment_id: item.experimentId,
				variant: item.variant || 'control',
				session_id: sessionId,
				page_id: postId,
				goal_type: 'url'
			});
		});
		return;
	}

	if (!config.experimentId) return;

	var experimentId = config.experimentId;
	var variant = config.variant || 'control';
	var goal = config.goal || {};
	var sessionId = getSessionId();
	function recordImpression() {
		if (impressionSent) return;
		impressionSent = true;
		sendTracking('record-impression', {
			experiment_id: experimentId,
			variant: variant,
			session_id: sessionId,
			page_id: postId
		});
	}

	function recordConversion(goalType) {
		goalType = goalType || 'url';
		if (conversionSent) return;
		conversionSent = true;
		sendTracking('record-conversion', {
			experiment_id: experimentId,
			variant: variant,
			session_id: sessionId,
			page_id: postId,
			goal_type: goalType
		});
	}

	function getScrollDepthPct() {
		var h = document.documentElement.scrollHeight - document.documentElement.clientHeight;
		if (h <= 0) return 0;
		return (window.scrollY || document.documentElement.scrollTop) / h * 100;
	}

	function getTimeOnPageSec() {
		return Math.round((Date.now() - startTime) / 1000);
	}

	function sendSessionMetrics() {
		if (metricsSent) return;
		metricsSent = true;
		var scrollPct = Math.max(scrollMax, getScrollDepthPct());
		var timeSec = getTimeOnPageSec();
		sendTracking('record-session-metrics', {
			experiment_id: experimentId,
			variant: variant,
			session_id: sessionId,
			page_id: postId,
			scroll_depth_pct: scrollPct,
			time_on_page_sec: timeSec
		});
	}

	function onVisibilityChange() {
		if (document.visibilityState === 'hidden') {
			recordImpression();
			sendSessionMetrics();
		}
	}

	function onPageHide() {
		recordImpression();
		sendSessionMetrics();
	}

	// Track scroll max
	window.addEventListener('scroll', function () {
		var pct = getScrollDepthPct();
		if (pct > scrollMax) scrollMax = pct;
	}, { passive: true });

	setTimeout(recordImpression, 500);
	document.addEventListener('visibilitychange', onVisibilityChange);
	window.addEventListener('pagehide', onPageHide);

	// Engagement goal: use configured thresholds or defaults
	var goalType = goal.goal_type || 'url';
	var scrollThreshold = (goal.goal_scroll_pct !== undefined && goal.goal_scroll_pct !== '') ? parseInt(goal.goal_scroll_pct, 10) : 75;
	var timeThresholdSec = (goal.goal_time_sec !== undefined && goal.goal_time_sec !== '') ? parseInt(goal.goal_time_sec, 10) : 30;

	function checkEngagement() {
		if (scrollMax >= scrollThreshold || getTimeOnPageSec() >= timeThresholdSec) {
			recordConversion('engagement');
		}
	}

	window.addEventListener('scroll', checkEngagement, { passive: true });
	setTimeout(checkEngagement, timeThresholdSec * 1000);

	// URL goal: if current URL matches goal_url, record conversion (e.g. thank-you page)
	if (goalType === 'url' && goal.goal_url) {
		try {
			var goalPath = (goal.goal_url || '').replace(/^https?:\/\/[^/]+/, '') || '/';
			var currentPath = window.location.pathname + window.location.search;
			if (currentPath.indexOf(goalPath) !== -1 || goalPath === currentPath) {
				recordConversion('url');
			}
		} catch (e) {}
	}

	// Form goal: any form with class abte-cta (Elementor free: Advanced → Layout → CSS classes)
	if (goalType === 'form') {
		try {
			document.addEventListener('submit', function (e) {
				if (!e.target || !e.target.closest || !e.target.closest('form.abte-cta')) return;
				recordConversion('form');
			}, true);
		} catch (e) {}
	}

	// CTA goal: click on any element with class abte-cta (Elementor free: Advanced → Layout → CSS classes)
	if (goalType === 'cta') {
		try {
			document.addEventListener('click', function (e) {
				if (e.target && e.target.closest && e.target.closest('.abte-cta')) {
					recordConversion('cta');
				}
			}, true);
		} catch (err) {}
	}

	window.abteTracking = window.abteTracking || {};
	window.abteTracking.recordConversion = recordConversion;
})();
