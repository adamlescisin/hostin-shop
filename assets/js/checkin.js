/*
 * Hostín – odbavení vstupenek.
 *
 * Online:  every scan is validated by the server (atomic, works with several devices at once).
 * Offline: the guest list is cached in localStorage; scans are validated locally and queued,
 *          the queue is synced automatically once the connection is back.
 */
(function () {
	'use strict';

	var CFG = window.HS_CHECKIN || {};
	if (!CFG.eventId) { return; }

	var KEY_DATA = 'hs_ci_data_' + CFG.eventId;
	var KEY_QUEUE = 'hs_ci_queue_' + CFG.eventId;
	var REFRESH_MS = 20000;
	var SAME_CODE_PAUSE_MS = 15000; // camera re-reads of the guest just processed are ignored
	var AUTO_CLOSE_OK_MS = 6000;

	var $ = function (id) { return document.getElementById(id); };
	var data = load(KEY_DATA, null);   // { tickets: [...], generated_at }
	var queue = load(KEY_QUEUE, []);   // [{ code, at, force }]
	var online = navigator.onLine;
	var current = null;                // last result shown { result, ticket, value }
	var lastValue = '';
	var lastValueAt = 0;
	var resultOpen = false;
	var autoCloseTimer = null;

	/* ------------------------------------------------------------ storage */

	function load(key, fallback) {
		try {
			var raw = localStorage.getItem(key);
			return raw ? JSON.parse(raw) : fallback;
		} catch (e) { return fallback; }
	}
	function save(key, value) {
		try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage full / private mode */ }
	}

	/* ------------------------------------------------------------ API */

	function api(method, path, body) {
		var url = CFG.restUrl + path;
		var opts = {
			method: method,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': CFG.nonce, 'Accept': 'application/json' }
		};
		if (body) {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(body);
		}
		return fetch(url, opts).then(function (res) {
			if (res.status === 401 || res.status === 403) {
				var err = new Error('auth');
				err.auth = true;
				throw err;
			}
			if (!res.ok) { throw new Error('HTTP ' + res.status); }
			return res.json();
		});
	}

	function setOnline(state) {
		online = state;
		var el = $('ci-net');
		el.classList.toggle('is-online', state);
		el.classList.toggle('is-offline', !state);
		$('ci-net-text').textContent = state ? 'online' : 'OFFLINE';
		renderFooter();
	}

	function refresh() {
		return syncQueue().then(function () {
			return api('GET', 'checkin/data?event_id=' + CFG.eventId);
		}).then(function (res) {
			data = { tickets: res.tickets, generated_at: res.generated_at };
			applyQueueToData();
			save(KEY_DATA, data);
			setOnline(true);
			renderAll();
		}).catch(function (err) {
			if (err && err.auth) { return authError(); }
			setOnline(false);
			renderAll();
		});
	}

	function syncQueue() {
		if (!queue.length) { return Promise.resolve(); }
		var batch = queue.slice();
		return api('POST', 'checkin/sync', { event_id: CFG.eventId, items: batch }).then(function () {
			// Remove the items we sent (new ones may have been added meanwhile).
			queue = queue.slice(batch.length);
			save(KEY_QUEUE, queue);
		});
	}

	function authError() {
		setOnline(false);
		$('ci-sync').textContent = 'Přihlášení vypršelo – obnovte stránku (data offline zůstávají uložena).';
	}

	/* ------------------------------------------------------------ local data helpers */

	function tickets() { return (data && data.tickets) || []; }

	function findByCode(code) {
		var list = tickets();
		for (var i = 0; i < list.length; i++) {
			if (list[i].code === code) { return list[i]; }
		}
		return null;
	}

	function updateLocal(ticket) {
		if (!ticket || !data) { return; }
		var list = tickets();
		for (var i = 0; i < list.length; i++) {
			if (list[i].id === ticket.id) { list[i] = ticket; save(KEY_DATA, data); return; }
		}
		list.push(ticket);
		save(KEY_DATA, data);
	}

	/** Re-apply queued offline check-ins on top of fresh server data. */
	function applyQueueToData() {
		queue.forEach(function (q) {
			var t = findByCode(q.code);
			if (t && !t.checked_in) { t.checked_in = timeLabel(q.at * 1000) + ' (offline)'; }
		});
	}

	/** Extract the ticket code from a QR payload "HSTK1:CODE:SIG" or typed text. */
	function codeFrom(value) {
		value = String(value || '').trim();
		if (value.indexOf('HSTK1:') === 0) {
			var parts = value.split(':');
			return parts.length === 3 ? parts[1] : null;
		}
		var c = value.toUpperCase().replace(/[\s-]/g, '');
		return /^[A-HJ-NP-Z2-9]{8}$/.test(c) ? c : null;
	}

	function orderProgress(orderId) {
		var total = 0, checked = 0;
		tickets().forEach(function (t) {
			if (t.order_id === orderId && !t.void) {
				total++;
				if (t.checked_in) { checked++; }
			}
		});
		return { checked: checked, total: total };
	}

	function timeLabel(ms) {
		var d = new Date(ms);
		return d.getHours() + ':' + ('0' + d.getMinutes()).slice(-2);
	}

	/* ------------------------------------------------------------ scanning */

	/**
	 * @param {string}  value  Scanned or typed value.
	 * @param {boolean} force  Admit even if unpaid.
	 * @param {boolean} manual Typed / picked from the list – never deduplicated.
	 */
	function handleValue(value, force, manual) {
		if (resultOpen) { return; }
		var now = Date.now();
		if (!force && !manual && value === lastValue && now - lastValueAt < SAME_CODE_PAUSE_MS) { return; }
		lastValue = value;
		lastValueAt = now;
		resultOpen = true; // block further scans until the result is closed

		if (online) {
			api('POST', 'checkin/scan', { event_id: CFG.eventId, value: value, force: !!force })
				.then(function (res) {
					if (res.ticket) { updateLocal(res.ticket); }
					showResult(res, value, false);
				})
				.catch(function (err) {
					if (err && err.auth) { authError(); }
					setOnline(false);
					showResult(offlineScan(value, force), value, true);
				});
		} else {
			showResult(offlineScan(value, force), value, true);
		}
	}

	function offlineScan(value, force) {
		var code = codeFrom(value);
		if (!code) { return { result: 'invalid', message: 'Neplatný QR kód.' }; }
		var t = findByCode(code);
		if (!t) {
			return { result: 'invalid', message: 'Vstupenka není v offline seznamu (může být zrušená nebo z jiné akce).' };
		}
		var res = { ticket: t };
		if (t.void) {
			res.result = 'void'; res.message = 'Vstupenka byla zrušena.';
		} else if (!t.paid && !force) {
			res.result = 'unpaid'; res.message = 'Objednávka není zaplacena.';
		} else if (t.checked_in) {
			res.result = 'already'; res.message = 'Vstupenka už byla odbavena v ' + t.checked_in + '.';
		} else {
			var at = Math.floor(Date.now() / 1000);
			t.checked_in = timeLabel(at * 1000) + ' (offline)';
			queue.push({ code: t.code, at: at, force: !!force });
			save(KEY_QUEUE, queue);
			save(KEY_DATA, data);
			res.result = 'ok'; res.message = 'Platná vstupenka (ověřeno offline)';
		}
		res.order_progress = orderProgress(t.order_id);
		return res;
	}

	/* ------------------------------------------------------------ result overlay */

	var LABELS = {
		ok: '✔ VSTUP POVOLEN',
		already: '⚠ JIŽ ODBAVENO',
		unpaid: '⚠ NEZAPLACENO',
		invalid: '✖ NEPLATNÁ',
		void: '✖ ZRUŠENÁ',
		wrong_event: '✖ JINÁ AKCE'
	};

	function showResult(res, value, offline) {
		current = { result: res.result, ticket: res.ticket || null, value: value };
		var box = $('ci-result');
		box.className = 'ci-result is-' + res.result;
		$('ci-r-status').textContent = LABELS[res.result] || res.result;
		$('ci-r-msg').textContent = res.message || '';

		var t = res.ticket;
		var tableWrap = $('ci-r-table-wrap');
		if (t && (res.result === 'ok' || res.result === 'already' || res.result === 'unpaid')) {
			tableWrap.hidden = false;
			tableWrap.classList.toggle('is-none', !t.table);
			$('ci-r-table').textContent = t.table || 'bez přiřazení';
		} else {
			tableWrap.hidden = true;
		}
		$('ci-r-name').textContent = t ? t.name : '';

		var meta = [];
		if (t) {
			meta.push('Vstupenka č. ' + t.number + ' · obj. ' + t.vs);
			var p = res.order_progress;
			if (p && p.total > 1) {
				meta.push('Skupina ' + t.buyer + ': odbaveno ' + p.checked + ' z ' + p.total);
			}
		}
		if (offline) { meta.push('Režim offline – synchronizuje se po obnovení spojení'); }
		$('ci-r-meta').innerHTML = meta.map(escapeHtml).join('<br>');

		$('ci-r-force').hidden = res.result !== 'unpaid';
		$('ci-r-undo').hidden = !(t && res.result === 'ok');

		box.hidden = false;
		feedback(res.result === 'ok');
		renderAll();

		clearTimeout(autoCloseTimer);
		if (res.result === 'ok') {
			autoCloseTimer = setTimeout(closeResult, AUTO_CLOSE_OK_MS);
		}
	}

	function closeResult() {
		clearTimeout(autoCloseTimer);
		$('ci-result').hidden = true;
		resultOpen = false;
		lastValueAt = Date.now(); // keep ignoring the same code for a moment
	}

	function undo() {
		if (!current || !current.ticket) { return; }
		var t = current.ticket;
		var queued = queue.findIndex(function (q) { return q.code === t.code; });
		if (queued > -1) {
			queue.splice(queued, 1);
			save(KEY_QUEUE, queue);
			var local = findByCode(t.code);
			if (local) { local.checked_in = null; save(KEY_DATA, data); }
			closeResult();
			renderAll();
			return;
		}
		api('POST', 'checkin/undo', { event_id: CFG.eventId, code: t.code })
			.then(function (res) { updateLocal(res.ticket); closeResult(); renderAll(); })
			.catch(function () { alert('Zrušení odbavení vyžaduje připojení k internetu.'); });
	}

	function feedback(ok) {
		try { if (navigator.vibrate) { navigator.vibrate(ok ? 120 : [200, 100, 200]); } } catch (e) { /* ignore */ }
		try {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if (!Ctx) { return; }
			feedback.ctx = feedback.ctx || new Ctx();
			var ctx = feedback.ctx;
			var osc = ctx.createOscillator();
			var gain = ctx.createGain();
			osc.frequency.value = ok ? 1046 : 220;
			gain.gain.value = 0.15;
			osc.connect(gain); gain.connect(ctx.destination);
			osc.start();
			osc.stop(ctx.currentTime + (ok ? 0.12 : 0.45));
		} catch (e) { /* ignore */ }
	}

	/* ------------------------------------------------------------ camera */

	var video = $('ci-video');
	var canvas = document.createElement('canvas');
	var ctx2d = canvas.getContext('2d', { willReadFrequently: true });
	var detector = null;
	var scanning = false;
	var lastFrame = 0;

	function startCamera() {
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			alert('Prohlížeč nepodporuje kameru (je stránka otevřená přes https?). Použijte ruční zadání kódu.');
			return;
		}
		navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
			.then(function (stream) {
				video.srcObject = stream;
				return video.play();
			})
			.then(prepareDecoder)
			.then(function () {
				$('ci-camera').classList.add('is-running');
				scanning = true;
				requestAnimationFrame(tick);
			})
			.catch(function (err) {
				alert('Kameru se nepodařilo spustit: ' + (err && err.message ? err.message : err));
			});
		// Unlock audio on iOS (needs a user gesture).
		feedback.ctx = feedback.ctx || (window.AudioContext ? new AudioContext() : null);
	}

	function prepareDecoder() {
		if ('BarcodeDetector' in window) {
			return window.BarcodeDetector.getSupportedFormats().then(function (formats) {
				if (formats.indexOf('qr_code') > -1) {
					detector = new window.BarcodeDetector({ formats: ['qr_code'] });
				} else {
					return loadJsQr();
				}
			}).catch(loadJsQr);
		}
		return loadJsQr();
	}

	function loadJsQr() {
		if (window.jsQR) { return Promise.resolve(); }
		return new Promise(function (resolve, reject) {
			var s = document.createElement('script');
			s.src = CFG.jsqrUrl;
			s.onload = resolve;
			s.onerror = function () { reject(new Error('Nepodařilo se načíst čtečku QR kódů.')); };
			document.head.appendChild(s);
		});
	}

	function tick(ts) {
		if (!scanning) { return; }
		requestAnimationFrame(tick);
		if (resultOpen || ts - lastFrame < 150 || video.readyState < 2) { return; }
		lastFrame = ts;

		if (detector) {
			detector.detect(video).then(function (codes) {
				if (codes.length) { handleValue(codes[0].rawValue); }
			}).catch(function () { /* ignore single frame errors */ });
			return;
		}
		if (!window.jsQR) { return; }
		var w = video.videoWidth, h = video.videoHeight;
		if (!w || !h) { return; }
		var scale = Math.min(1, 640 / Math.max(w, h));
		canvas.width = Math.round(w * scale);
		canvas.height = Math.round(h * scale);
		ctx2d.drawImage(video, 0, 0, canvas.width, canvas.height);
		var img = ctx2d.getImageData(0, 0, canvas.width, canvas.height);
		var code = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
		if (code && code.data) { handleValue(code.data); }
	}

	/* ------------------------------------------------------------ rendering */

	function renderAll() {
		renderCounter();
		renderList();
		renderFooter();
	}

	function renderCounter() {
		var paid = 0, checked = 0;
		tickets().forEach(function (t) {
			if (t.paid && !t.void) {
				paid++;
				if (t.checked_in) { checked++; }
			}
		});
		$('ci-counter').textContent = checked + ' / ' + paid;
	}

	function renderFooter() {
		var parts = [];
		if (data && data.generated_at) {
			parts.push('Seznam: ' + timeLabel(data.generated_at * 1000) + ' (' + tickets().length + ' vstupenek)');
		} else {
			parts.push('Seznam hostů zatím není stažen');
		}
		if (queue.length) { parts.push(queue.length + ' čeká na synchronizaci'); }
		$('ci-sync').textContent = parts.join(' · ');
	}

	function normalize(s) {
		return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	function renderList() {
		var q = normalize($('ci-search').value.trim());
		var list = $('ci-list');
		if (!q) {
			list.innerHTML = '<li class="ci-li__meta">Začněte psát jméno hosta, číslo vstupenky, číslo objednávky nebo stůl.</li>';
			return;
		}
		var qCode = q.toUpperCase().replace(/[\s-]/g, '');
		var matches = tickets().filter(function (t) {
			return normalize(t.name).indexOf(q) > -1 ||
				normalize(t.buyer).indexOf(q) > -1 ||
				String(t.number).indexOf(q) > -1 ||
				String(t.vs).indexOf(q) > -1 ||
				normalize(t.table).indexOf(q) > -1 ||
				(qCode.length >= 4 && t.code.indexOf(qCode) > -1);
		}).slice(0, 60);

		if (!matches.length) {
			list.innerHTML = '<li class="ci-li__meta">Nic nenalezeno.</li>';
			return;
		}
		list.innerHTML = matches.map(function (t) {
			var tags = '';
			if (t.void) { tags += '<span class="ci-tag ci-tag--warn">zrušeno</span>'; }
			else if (!t.paid) { tags += '<span class="ci-tag ci-tag--warn">nezaplaceno</span>'; }
			if (t.checked_in) { tags += '<span class="ci-tag ci-tag--ok">odbaveno ' + escapeHtml(t.checked_in) + '</span>'; }
			return '<li class="' + (t.checked_in ? 'is-checked' : '') + '">' +
				'<div class="ci-li__main"><div class="ci-li__name">' + escapeHtml(t.name) + tags + '</div>' +
				'<div class="ci-li__meta">č. ' + escapeHtml(t.number) + ' · obj. ' + escapeHtml(t.vs) + ' · ' + escapeHtml(t.buyer) + '</div></div>' +
				'<div class="ci-li__table">' + (t.table ? 'Stůl ' + escapeHtml(t.table) : '–') + '</div>' +
				'<button type="button" class="ci-li__btn" data-code="' + escapeHtml(t.code) + '">' + (t.checked_in ? 'Detail' : 'Odbavit') + '</button>' +
				'</li>';
		}).join('');
	}

	function escapeHtml(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/* ------------------------------------------------------------ events */

	document.querySelectorAll('.ci-tab').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var tab = btn.getAttribute('data-tab');
			document.querySelectorAll('.ci-tab').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
			document.querySelectorAll('.ci-panel').forEach(function (p) {
				p.classList.toggle('is-active', p.getAttribute('data-panel') === tab);
			});
			if (tab === 'search') { $('ci-search').focus(); }
		});
	});

	$('ci-start').addEventListener('click', startCamera);
	$('ci-manual').addEventListener('submit', function (e) {
		e.preventDefault();
		var v = $('ci-code').value.trim();
		if (v) { handleValue(v, false, true); $('ci-code').value = ''; }
	});
	$('ci-search').addEventListener('input', renderList);
	$('ci-list').addEventListener('click', function (e) {
		var btn = e.target.closest('[data-code]');
		if (btn) { handleValue(btn.getAttribute('data-code'), false, true); }
	});
	$('ci-r-close').addEventListener('click', closeResult);
	$('ci-r-force').addEventListener('click', function () {
		if (!current) { return; }
		var v = current.value;
		resultOpen = false;
		handleValue(v, true, true);
	});
	$('ci-r-undo').addEventListener('click', undo);
	$('ci-reload').addEventListener('click', refresh);

	window.addEventListener('online', refresh);
	window.addEventListener('offline', function () { setOnline(false); });
	window.addEventListener('beforeunload', function (e) {
		if (queue.length) { e.preventDefault(); e.returnValue = ''; }
	});

	/* ------------------------------------------------------------ start */

	setOnline(online);
	renderAll();
	refresh();
	setInterval(function () { if (!resultOpen) { refresh(); } }, REFRESH_MS);
})();
