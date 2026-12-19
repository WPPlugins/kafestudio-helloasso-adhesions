/**
 * Administration : boutons « Copier », confirmations, règles de validité, générateur de code court.
 */
(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-ksha-copy]');
		if (!btn) {
			return;
		}
		var field = document.getElementById(btn.getAttribute('data-ksha-copy'));
		if (!field) {
			return;
		}
		field.select();
		var done = function () {
			var note = btn.parentNode.querySelector('.ksha-copied');
			if (note) {
				note.hidden = false;
				setTimeout(function () { note.hidden = true; }, 2000);
			}
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(field.value).then(done);
		} else {
			document.execCommand('copy');
			done();
		}
	});

	document.addEventListener('submit', function (e) {
		var msg = e.target.getAttribute('data-ksha-confirm');
		if (msg && !window.confirm(msg)) {
			e.preventDefault();
		}
	});

	// Règle de validité : n'affiche que le champ utile (date ou fin de saison).
	function syncRule(select) {
		var cell = select.closest('td');
		cell.querySelectorAll('[data-ksha-show]').forEach(function (el) {
			el.hidden = el.getAttribute('data-ksha-show') !== select.value;
		});
	}
	document.querySelectorAll('[data-ksha-mode]').forEach(function (select) {
		syncRule(select);
		select.addEventListener('change', function () { syncRule(select); });
	});

	// Générateur de code court (page « Afficher un formulaire »).
	var out = document.querySelector('[data-ksha-generator]');
	if (out) {
		var url = document.getElementById('ksha-gen-url');
		var mode = document.getElementById('ksha-gen-mode');
		var tip = document.getElementById('ksha-gen-tip');
		var error = document.getElementById('ksha-gen-error');
		var update = function () {
			var value = url.value.trim().replace(/[?#].*$/, '').replace(/\/widget(-[a-z-]+)?\/?$/, '').replace(/\/$/, '');
			var ok = /^https:\/\/(www\.)?helloasso(-sandbox)?\.com\/associations\/[a-z0-9-]+\/[a-z0-9-]+\/[a-z0-9-]+$/i.test(value);
			error.hidden = ok || value === '';
			if (!ok) {
				out.value = '';
				return;
			}
			var code = '[' + out.getAttribute('data-ksha-generator') + ' url="' + value + '"';
			if (mode.value !== 'formulaire') {
				code += ' affichage="' + mode.value + '"';
			}
			if (tip.checked) {
				code += ' conseil="oui"';
			}
			out.value = code + ']';
		};
		[url, mode, tip].forEach(function (el) {
			el.addEventListener('input', update);
			el.addEventListener('change', update);
		});
	}
})();
