/**
 * Hover Image Swap - frontend helper.
 * Finds each .wcps-hs-stage, tags its card, tracks hover-image load state,
 * preloads on first intent and supports touch toggling. No dependencies.
 */
(function () {
	'use strict';

	var doc = document;
	var root = doc.documentElement;
	var scheduled = false;

	root.classList.add('wcps-hs-js');

	function markLoaded(stage) {
		stage.classList.add('wcps-hs-loaded');
	}

	function watchImage(stage) {
		var img = stage.querySelector('.wcps-hs-img');
		if (!img) {
			return;
		}
		// Demo / non-image placeholders are always ready.
		if (img.tagName !== 'IMG') {
			markLoaded(stage);
			return;
		}
		if (img.complete && img.naturalWidth > 0) {
			markLoaded(stage);
			return;
		}
		img.addEventListener('load', function onLoad() {
			img.removeEventListener('load', onLoad);
			markLoaded(stage);
		});
	}

	function findCard(stage, container) {
		var card = stage;
		var parent = stage.parentElement;
		while (parent && parent !== container && parent.querySelectorAll('.wcps-hs-stage').length === 1) {
			card = parent;
			parent = parent.parentElement;
		}
		return card;
	}

	function scan() {
		scheduled = false;
		var stages = doc.querySelectorAll('.wcps-hs .wcps-hs-stage:not([data-hs-ready])');
		for (var i = 0; i < stages.length; i++) {
			var stage = stages[i];
			var container = stage.closest('.wcps-hs');
			stage.setAttribute('data-hs-ready', '1');
			findCard(stage, container).classList.add('wcps-hs-card');
			watchImage(stage);
		}
	}

	function schedule() {
		if (scheduled) {
			return;
		}
		scheduled = true;
		if (window.requestAnimationFrame) {
			window.requestAnimationFrame(scan);
		} else {
			setTimeout(scan, 16);
		}
	}

	function closestCard(target) {
		return target && target.closest ? target.closest('.wcps-hs-card') : null;
	}

	function preload(card) {
		if (!card || card.getAttribute('data-hs-pre')) {
			return;
		}
		card.setAttribute('data-hs-pre', '1');
		var imgs = card.querySelectorAll('img.wcps-hs-img');
		for (var i = 0; i < imgs.length; i++) {
			if (imgs[i].getAttribute('loading') === 'lazy' && !imgs[i].complete) {
				imgs[i].setAttribute('loading', 'eager');
			}
		}
	}

	doc.addEventListener('mouseover', function (e) {
		preload(closestCard(e.target));
	});
	doc.addEventListener('focusin', function (e) {
		preload(closestCard(e.target));
	});

	doc.addEventListener('touchstart', function (e) {
		var card = closestCard(e.target);
		var active = doc.querySelectorAll('.wcps-hs-card.wcps-hs-touch');
		for (var i = 0; i < active.length; i++) {
			if (active[i] !== card) {
				active[i].classList.remove('wcps-hs-touch');
			}
		}
		if (card) {
			preload(card);
			card.classList.toggle('wcps-hs-touch');
		}
	}, { passive: true });

	function init() {
		scan();
		if (window.MutationObserver && doc.body) {
			new MutationObserver(schedule).observe(doc.body, { childList: true, subtree: true });
		}
	}

	window.wcpsHoverSwapInit = scan;

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
