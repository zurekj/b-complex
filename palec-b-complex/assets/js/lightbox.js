/**
 * Palec.net B-Complex — lightweight image lightbox with browsing through all linked images of the page.
 */
(function () {
	'use strict';

	var IMAGE = /\.(jpe?g|png|gif|webp|avif)$/i;
	var overlay, img, caption, counter, opener;
	var items = [];
	var index = 0;
	var touchX = 0;

	function isImageLink(link) {
		return IMAGE.test(link.pathname || '') && (!link.target || link.target === '_self');
	}

	// Elementor has its own lightbox; two of them must not open at once.
	function belongsToElementor(link) {
		var front = window.elementorFrontend;
		if (!front) {
			return false;
		}
		var own = link.getAttribute('data-elementor-open-lightbox');
		return own === 'yes' || own === 'no' || !!(front.getKitSettings && front.getKitSettings('global_image_lightbox'));
	}

	function describe(link) {
		var figure = link.closest('figure, .gallery-item, .wp-caption');
		var text = figure && figure.querySelector('figcaption, .gallery-caption, .wp-caption-text');
		var thumb = link.querySelector('img');
		return {
			caption: text ? text.textContent.trim() : '',
			alt: thumb ? thumb.alt : ''
		};
	}

	function collect() {
		var seen = {};
		return Array.prototype.filter.call(document.querySelectorAll('a[href]'), function (link) {
			// Sliders clone their slides; every image counts once.
			if (!isImageLink(link) || belongsToElementor(link) || seen[link.href]) {
				return false;
			}
			seen[link.href] = true;
			return true;
		});
	}

	function build() {
		if (overlay) {
			return;
		}
		overlay = document.createElement('div');
		overlay.className = 'palec-lightbox';
		overlay.setAttribute('role', 'dialog');
		overlay.setAttribute('aria-modal', 'true');
		overlay.setAttribute('aria-label', 'Prohlížeč obrázků');
		overlay.innerHTML =
			'<figure class="palec-lightbox__figure"><img class="palec-lightbox__img" alt="" />' +
			'<figcaption class="palec-lightbox__caption"><span></span> <small aria-live="polite"></small></figcaption></figure>' +
			'<button type="button" class="palec-lightbox__prev" aria-label="Předchozí obrázek">&#8249;</button>' +
			'<button type="button" class="palec-lightbox__next" aria-label="Další obrázek">&#8250;</button>' +
			'<button type="button" class="palec-lightbox__close" aria-label="Zavřít">&times;</button>';
		document.body.appendChild(overlay);
		img = overlay.querySelector('img');
		caption = overlay.querySelector('span');
		counter = overlay.querySelector('small');

		overlay.addEventListener('click', function (e) {
			var name = e.target.className;
			if (name === 'palec-lightbox__prev') {
				show(index - 1);
			} else if (name === 'palec-lightbox__next' || (e.target === img && items.length > 1)) {
				show(index + 1);
			} else if (e.target !== img && !e.target.closest('figcaption')) {
				close();
			}
		});
		overlay.addEventListener('touchstart', function (e) {
			touchX = e.changedTouches[0].clientX;
		}, { passive: true });
		overlay.addEventListener('touchend', function (e) {
			var moved = e.changedTouches[0].clientX - touchX;
			if (Math.abs(moved) > 50) {
				show(index + (moved < 0 ? 1 : -1));
			}
		});
		document.addEventListener('keydown', onKey);
	}

	function onKey(e) {
		if (!overlay.classList.contains('is-open')) {
			return;
		}
		if (e.key === 'Escape') {
			close();
		} else if (e.key === 'ArrowLeft') {
			show(index - 1);
		} else if (e.key === 'ArrowRight') {
			show(index + 1);
		} else if (e.key === 'Tab') {
			// Keep the focus inside.
			var buttons = Array.prototype.filter.call(overlay.querySelectorAll('button'), function (b) {
				return !b.hidden;
			});
			var next = buttons.indexOf(document.activeElement) + (e.shiftKey ? -1 : 1);
			e.preventDefault();
			buttons[(next + buttons.length) % buttons.length].focus();
		}
	}

	function show(to) {
		index = (to + items.length) % items.length;
		var info = describe(items[index]);
		img.src = items[index].href;
		img.alt = info.alt;
		caption.textContent = info.caption;
		counter.textContent = items.length > 1 ? (index + 1) + ' / ' + items.length : '';
		if (items.length > 1) {
			[index + 1, index - 1].forEach(function (i) {
				new Image().src = items[(i + items.length) % items.length].href;
			});
		}
	}

	function close() {
		overlay.classList.remove('is-open');
		document.body.classList.remove('palec-lightbox-open');
		img.removeAttribute('src');
		if (opener) {
			opener.focus();
		}
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('a[href]') : null;
		if (!link || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
			return;
		}
		if (!isImageLink(link) || belongsToElementor(link)) {
			return;
		}

		e.preventDefault();
		build();
		opener = link;
		items = collect();
		var start = items.map(function (item) {
			return item.href;
		}).indexOf(link.href);
		overlay.querySelector('.palec-lightbox__prev').hidden = items.length < 2;
		overlay.querySelector('.palec-lightbox__next').hidden = items.length < 2;
		show(start);
		overlay.classList.add('is-open');
		document.body.classList.add('palec-lightbox-open');
		overlay.querySelector('.palec-lightbox__close').focus();
	});
})();
