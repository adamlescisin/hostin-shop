/* Hostín – prodej vstupenek: order form (guest name fields + live total). */
(function () {
	'use strict';
	var form = document.querySelector('.hs-form');
	if (!form) { return; }

	var qty = form.querySelector('[data-hs-qty]');
	var total = form.querySelector('[data-hs-total]');
	var guests = form.querySelectorAll('[data-hs-guest]');
	var nameInput = form.querySelector('[name="buyer_name"]');
	var price = parseInt(form.getAttribute('data-price'), 10) || 0;
	var fmt = new Intl.NumberFormat('cs-CZ');

	function update() {
		var n = parseInt(qty.value, 10) || 1;
		guests.forEach(function (li, i) {
			var show = i < n;
			li.hidden = !show;
			li.querySelector('input').disabled = !show;
		});
		total.textContent = fmt.format(n * price) + ' Kč';
	}

	// Prefill the first guest with the buyer's name until the user edits it.
	var first = guests.length ? guests[0].querySelector('input') : null;
	var firstTouched = first && first.value !== '';
	if (first) {
		first.addEventListener('input', function () { firstTouched = true; });
		nameInput.addEventListener('input', function () {
			if (!firstTouched) { first.value = nameInput.value; }
		});
	}

	qty.addEventListener('change', update);
	form.addEventListener('submit', function () {
		var btn = form.querySelector('button[type="submit"]');
		if (btn) { btn.disabled = true; btn.textContent = 'Odesílám…'; }
	});
	update();
})();
