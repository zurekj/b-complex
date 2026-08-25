/**
 * Palec.net B-Complex — lightweight image lightbox.
 */
(function () {
	'use strict';

	var SELECTOR = 'a[href$=".jpg"],a[href$=".jpeg"],a[href$=".png"],a[href$=".gif"],a[href$=".webp"],' +
		'a[href*=".jpg?"],a[href*=".jpeg?"],a[href*=".png?"],a[href*=".gif?"],a[href*=".webp?"]';

	var overlay = null;
	var img = null;

	function ensureOverlay() {
		if (overlay) {
			return;
		}

		overlay = document.createElement('div');
		overlay.className = 'palec-lightbox';
		overlay.setAttribute('role', 'dialog');
		overlay.setAttribute('aria-modal', 'true');
		overlay.innerHTML =
			'<button type="button" class="palec-lightbox__close" aria-label="Close">&times;</button>' +
			'<figure class="palec-lightbox__figure"><img class="palec-lightbox__img" alt="" /></figure>';

		document.body.appendChild(overlay);
		img = overlay.querySelector('.palec-lightbox__img');

		overlay.addEventListener('click', function (e) {
			if (e.target === overlay || e.target.classList.contains('palec-lightbox__close')) {
				close();
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && overlay.classList.contains('is-open')) {
				close();
			}
		});
	}

	function open(src, alt) {
		ensureOverlay();
		img.src = src;
		img.alt = alt || '';
		overlay.classList.add('is-open');
		document.body.classList.add('palec-lightbox-open');
	}

	function close() {
		if (!overlay) {
			return;
		}
		overlay.classList.remove('is-open');
		document.body.classList.remove('palec-lightbox-open');
		img.removeAttribute('src');
	}

	function onClick(e) {
		var link = e.target.closest(SELECTOR);
		if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
			return;
		}

		// Only intercept same-tab left clicks inside content-ish areas.
		if (link.target && link.target !== '_self') {
			return;
		}

		e.preventDefault();
		var thumb = link.querySelector('img');
		open(link.href, thumb ? thumb.getAttribute('alt') : '');
	}

	document.addEventListener('click', onClick);
})();
