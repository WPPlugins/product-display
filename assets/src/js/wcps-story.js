/**
 * Product Display — Scroll Story engine (scroll-story, -2, -3).
 *
 * Each product is a chapter. An IntersectionObserver with a thin band around the
 * viewport centre picks the active chapter; the sticky visual, the chapter cards
 * and the progress rail follow it. Plain document scrolling only: there is no
 * scroll-jacking, no wheel / touch interception.
 *
 * Roots are found by [data-wcps-story] and initialised on DOM ready and whenever
 * such markup is added later (admin live preview, Elementor, AJAX), so no inline
 * script is needed.
 *
 * @package Product_Display
 */
(function () {
	'use strict';

	var REDUCED_QUERY = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

	function reduced() {
		return !!(REDUCED_QUERY && REDUCED_QUERY.matches);
	}

	function list(root, sel) {
		return Array.prototype.slice.call(root.querySelectorAll(sel));
	}

	function pad(num) {
		return num < 10 ? '0' + num : String(num);
	}

	function clamp(v, min, max) {
		return Math.min(max, Math.max(min, v));
	}

	/** Nearest ancestor that really scrolls (admin preview), or null for the page. */
	function scrollParent(node) {
		var p = node.parentElement;
		while (p && p !== document.body && p !== document.documentElement) {
			var oy = window.getComputedStyle(p).overflowY;
			if ((oy === 'auto' || oy === 'scroll' || oy === 'overlay') && p.scrollHeight > p.clientHeight + 1) {
				return p;
			}
			p = p.parentElement;
		}
		return null;
	}

	/* ------------------------------------------------------------------ *
	 * Story
	 * ------------------------------------------------------------------ */

	function Story(root) {
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-wcps-story') || '{}');
		} catch (e) {
			cfg = {};
		}

		this.root = root;
		this.cfg = cfg;
		this.mode = cfg.mode || 'scroll-story';
		this.chapters = list(root, '.wcps-story-chapter');
		this.images = list(root, '.wcps-story-img');
		this.dots = list(root, '.wcps-story-dot');
		this.curEl = root.querySelector('.wcps-story-count-cur');
		this.chaptersWrap = root.querySelector('.wcps-story-chapters');
		this.active = -1;
		this.raf = 0;
		this.io = null;
		this.vio = null;
		this.visible = true;
		this.scroller = null;
		this.ro = null;
		this.destroyed = false;

		if (!this.chapters.length) {
			root.classList.add('is-ready');
			return;
		}

		root.setAttribute('data-mode', this.mode);

		// Admin style picker: static compact overview, no scroll / sticky logic.
		if (root.closest && root.closest('.proddisp-style-preview')) {
			root.classList.add('is-compact');
			this.setActive(0, true);
			root.style.setProperty('--story-progress', this.chapters.length > 1 ? '0.34' : '1');
			root.classList.add('is-ready');
			return;
		}

		this.bind();
		this.setActive(0, true);
		this.update();
		root.classList.add('is-ready');
	}

	Story.prototype.bind = function () {
		var self = this;
		var root = this.root;

		this.scroller = scrollParent(root);

		// Inside a scrolling pane (admin live preview) viewport units would measure the browser
		// window, not the pane: hand the CSS the pane's height so sticky stages fit it.
		if (this.scroller) {
			this.measure();
			if ('ResizeObserver' in window) {
				this.ro = new ResizeObserver(function () { self.measure(); });
				this.ro.observe(this.scroller);
			}
		}

		// Active chapter: a thin band around the centre of the scrolling viewport.
		if ('IntersectionObserver' in window) {
			this.io = new IntersectionObserver(function (entries) {
				entries.forEach(function (entry) {
					if (entry.isIntersecting) {
						self.setActive(self.chapters.indexOf(entry.target));
					}
				});
			}, { root: this.scroller, rootMargin: '-45% 0px -45% 0px', threshold: 0 });
			this.chapters.forEach(function (c) { self.io.observe(c); });

			// Skip progress work while the story is off-screen.
			this.vio = new IntersectionObserver(function (entries) {
				self.visible = entries[0].isIntersecting;
				if (self.visible) {
					self.queue();
				}
			}, { root: this.scroller, threshold: 0 });
			this.vio.observe(root);
		}

		// Keyboard focus inside a chapter makes it the active one.
		this.chapters.forEach(function (c, i) {
			c.addEventListener('focusin', function () { self.setActive(i); });
		});

		// Rail: click / Enter / Space scrolls to the chapter.
		this.dots.forEach(function (d, i) {
			d.addEventListener('click', function () {
				self.chapters[i].scrollIntoView({ behavior: reduced() ? 'auto' : 'smooth', block: 'center' });
				self.setActive(i);
			});
		});

		this.onScroll = function () { self.queue(); };
		(this.scroller || window).addEventListener('scroll', this.onScroll, { passive: true });
		window.addEventListener('resize', this.onScroll, { passive: true });
	};

	/** 1% of the scroll pane's visible height (sticky elements stop at its padding edge). */
	Story.prototype.measure = function () {
		var s = this.scroller;
		if (!s || this.destroyed) {
			return;
		}
		var cs = window.getComputedStyle(s);
		var h = s.clientHeight - (parseFloat(cs.paddingTop) || 0) - (parseFloat(cs.paddingBottom) || 0);
		if (h > 0) {
			this.root.style.setProperty('--st-vh', (h / 100).toFixed(3) + 'px');
		}
	};

	Story.prototype.queue = function () {
		var self = this;
		if (this.raf || this.destroyed) {
			return;
		}
		this.raf = window.requestAnimationFrame(function () {
			self.raf = 0;
			self.update();
		});
	};

	/** Fractional position (0..n-1) of the viewport centre between chapter centres. */
	Story.prototype.update = function () {
		if (!this.visible || this.destroyed || !this.chapters.length) {
			return;
		}
		var n = this.chapters.length;
		var view = this.scroller ? this.scroller.getBoundingClientRect() : { top: 0, height: window.innerHeight };
		var mid = view.top + view.height / 2;
		var centers = this.chapters.map(function (c) {
			var r = c.getBoundingClientRect();
			return r.top + r.height / 2;
		});

		var f = 0;
		if (n > 1) {
			if (mid <= centers[0]) {
				f = 0;
			} else if (mid >= centers[n - 1]) {
				f = n - 1;
			} else {
				for (var i = 0; i < n - 1; i++) {
					if (mid >= centers[i] && mid < centers[i + 1]) {
						f = i + (mid - centers[i]) / (centers[i + 1] - centers[i]);
						break;
					}
				}
			}
		}

		var p = n > 1 ? clamp(f / (n - 1), 0, 1) : 1;
		this.root.style.setProperty('--story-progress', p.toFixed(4));

		// Scrolled to the very end: the last chapter is the active one.
		if (n > 1 && f >= n - 1.001) {
			this.setActive(n - 1);
		}
	};

	Story.prototype.setActive = function (index, force) {
		if (index < 0 || index >= this.chapters.length || (index === this.active && !force)) {
			return;
		}
		this.active = index;

		this.chapters.forEach(function (c, i) {
			c.classList.toggle('is-active', i === index);
			c.classList.toggle('is-past', i < index);
		});
		this.images.forEach(function (img, i) {
			img.classList.toggle('is-active', i === index);
			img.classList.toggle('is-past', i < index);
		});
		this.dots.forEach(function (d, i) {
			d.classList.toggle('is-active', i === index);
			d.classList.toggle('is-past', i < index);
			if (i === index) {
				d.setAttribute('aria-current', 'step');
			} else {
				d.removeAttribute('aria-current');
			}
		});

		if (this.curEl) {
			this.curEl.textContent = pad(index + 1);
		}
		this.root.setAttribute('data-active', String(index));
		this.root.style.setProperty('--story-index', String(index));
	};

	Story.prototype.destroy = function () {
		this.destroyed = true;
		if (this.io) { this.io.disconnect(); }
		if (this.vio) { this.vio.disconnect(); }
		if (this.ro) { this.ro.disconnect(); }
		if (this.raf) { window.cancelAnimationFrame(this.raf); }
		(this.scroller || window).removeEventListener('scroll', this.onScroll);
		window.removeEventListener('resize', this.onScroll);
	};

	/* ------------------------------------------------------------------ *
	 * Boot: DOM ready + markup added later (admin preview, AJAX, builders)
	 * ------------------------------------------------------------------ */

	var instances = [];

	function scan() {
		// Forget stories removed from the DOM (admin preview re-renders).
		instances = instances.filter(function (s) {
			if (!document.documentElement.contains(s.root)) {
				s.destroy();
				return false;
			}
			return true;
		});

		list(document, '[data-wcps-story]').forEach(function (root) {
			if (root.getAttribute('data-wcps-story-ready')) {
				return;
			}
			root.setAttribute('data-wcps-story-ready', '1');
			instances.push(new Story(root));
		});
	}

	var scheduled = 0;
	function schedule() {
		if (scheduled) {
			return;
		}
		scheduled = window.requestAnimationFrame(function () {
			scheduled = 0;
			scan();
		});
	}

	function boot() {
		scan();
		if ('MutationObserver' in window) {
			new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
