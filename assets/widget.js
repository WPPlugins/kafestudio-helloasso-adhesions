/**
 * Widgets HelloAsso : hauteur ajustée au contenu et retour en haut du formulaire à
 * chaque étape (messages postMessage { height } et { scrollToTop } envoyés par HelloAsso).
 * Une seule écoute pour toute la page ; l'iframe est retrouvée par e.source.
 */
(function () {
	'use strict';
	var ORIGIN = /^https:\/\/www\.helloasso(-sandbox)?\.com$/;

	window.addEventListener('message', function (e) {
		if (!ORIGIN.test(e.origin) || !e.data || typeof e.data !== 'object') {
			return;
		}
		var frames = document.querySelectorAll('iframe[data-ksha-widget]');
		for (var i = 0; i < frames.length; i++) {
			var frame = frames[i];
			if (frame.contentWindow !== e.source) {
				continue;
			}
			var height = parseFloat(e.data.height);
			if (height > 40 && height < 20000) {
				frame.style.height = Math.ceil(height) + 'px';
			}
			if (e.data.scrollToTop && frame.getBoundingClientRect().top < 0) {
				frame.scrollIntoView({ behavior: 'smooth', block: 'start' });
			}
			return;
		}
	});
})();
