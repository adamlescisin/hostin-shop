/* Hostín – zasedací pořádek: drag & drop + click-to-select, saved immediately via REST. */
(function () {
	'use strict';

	var root = document.getElementById('hs-seating');
	if (!root || !window.HS_SEATING) { return; }

	var eventId = parseInt(root.getAttribute('data-event'), 10);
	var status = document.getElementById('hs-save-status');
	var dragging = null; // array of chip elements being dragged

	/* ------------------------------------------------------------ helpers */

	function chipsOf(el) { return Array.prototype.slice.call(el.querySelectorAll('.hs-chip')); }
	function selected() { return chipsOf(root).filter(function (c) { return c.classList.contains('is-selected'); }); }
	function clearSelection() { selected().forEach(function (c) { c.classList.remove('is-selected'); }); }

	function orderCard(orderId) { return root.querySelector('[data-order-card="' + orderId + '"]'); }

	function updateCounts() {
		root.querySelectorAll('.hs-table-card').forEach(function (card) {
			var n = card.querySelectorAll('.hs-chip').length;
			var seats = parseInt(card.getAttribute('data-seats'), 10) || 0;
			card.querySelector('[data-count]').textContent = n + ' / ' + seats;
			card.classList.toggle('is-full', n === seats && seats > 0);
			card.classList.toggle('is-over', n > seats);
		});
		root.querySelectorAll('[data-order-card]').forEach(function (card) {
			card.hidden = !card.querySelector('.hs-chip');
		});
		var free = root.querySelectorAll('.hs-unassigned .hs-chip').length;
		root.querySelector('[data-count-unassigned]').textContent = '(' + free + ')';
	}

	function setStatus(text, cls) {
		status.textContent = text;
		status.className = 'hs-save-status ' + (cls || '');
		if (cls === 'is-ok') {
			setTimeout(function () { if (status.textContent === text) { status.textContent = ''; } }, 2000);
		}
	}

	/* ------------------------------------------------------------ move + save */

	function move(chips, tableId) {
		if (!chips.length) { return; }
		var previous = chips.map(function (c) { return { chip: c, parent: c.parentNode }; });

		chips.forEach(function (chip) {
			var target;
			if (tableId === 0) {
				target = orderCard(chip.getAttribute('data-order')).querySelector('.hs-chips');
			} else {
				target = root.querySelector('.hs-table-card[data-table="' + tableId + '"] .hs-chips');
			}
			target.appendChild(chip);
			chip.classList.remove('is-selected');
		});
		updateCounts();
		setStatus('Ukládám…');

		fetch(window.HS_SEATING.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.HS_SEATING.nonce },
			body: JSON.stringify({
				event_id: eventId,
				table_id: tableId || null,
				ticket_ids: chips.map(function (c) { return parseInt(c.getAttribute('data-ticket'), 10); })
			})
		}).then(function (res) {
			if (!res.ok) { throw new Error('HTTP ' + res.status); }
			setStatus('Uloženo ✔', 'is-ok');
		}).catch(function () {
			// Roll back the UI so it reflects what is stored.
			previous.forEach(function (p) { p.parent.appendChild(p.chip); });
			updateCounts();
			setStatus('Změnu se nepodařilo uložit – obnovte stránku a zkuste to znovu.', 'is-error');
		});
	}

	/* ------------------------------------------------------------ drag & drop */

	root.addEventListener('dragstart', function (e) {
		var chip = e.target.closest('.hs-chip');
		var card = e.target.closest('[data-order-card]');
		if (chip) {
			// Dragging a selected chip moves the whole selection.
			dragging = chip.classList.contains('is-selected') ? selected() : [chip];
		} else if (card) {
			dragging = chipsOf(card); // whole order (its unassigned guests)
		} else {
			return;
		}
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData('text/plain', 'hs');
		e.stopPropagation();
	});

	root.addEventListener('dragend', function () {
		dragging = null;
		root.querySelectorAll('.is-over-drop').forEach(function (el) { el.classList.remove('is-over-drop'); });
	});

	root.addEventListener('dragover', function (e) {
		var drop = e.target.closest('.hs-drop');
		if (!drop || !dragging) { return; }
		e.preventDefault();
		e.dataTransfer.dropEffect = 'move';
		root.querySelectorAll('.is-over-drop').forEach(function (el) { if (el !== drop) { el.classList.remove('is-over-drop'); } });
		drop.classList.add('is-over-drop');
	});

	root.addEventListener('drop', function (e) {
		var drop = e.target.closest('.hs-drop');
		if (!drop || !dragging) { return; }
		e.preventDefault();
		drop.classList.remove('is-over-drop');
		move(dragging, parseInt(drop.getAttribute('data-table'), 10) || 0);
		dragging = null;
	});

	/* ------------------------------------------------------------ click selection (touch friendly) */

	root.addEventListener('click', function (e) {
		var moveBtn = e.target.closest('[data-move-here]');
		if (moveBtn) {
			var sel = selected();
			if (!sel.length) { setStatus('Nejdříve vyberte hosty kliknutím.', 'is-error'); return; }
			move(sel, parseInt(moveBtn.closest('.hs-table-card').getAttribute('data-table'), 10));
			return;
		}
		var chip = e.target.closest('.hs-chip');
		if (chip) {
			chip.classList.toggle('is-selected');
			return;
		}
		var head = e.target.closest('.hs-order-card__head');
		if (head) {
			var chips = chipsOf(head.parentNode);
			var all = chips.every(function (c) { return c.classList.contains('is-selected'); });
			chips.forEach(function (c) { c.classList.toggle('is-selected', !all); });
			return;
		}
		if (e.target.closest('.hs-unassigned h2') && selected().length) {
			move(selected(), 0);
		}
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') { clearSelection(); }
	});

	updateCounts();
})();
