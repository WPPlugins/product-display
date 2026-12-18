/**
 * Product Display — Hover Reveal engine (reveal_list: reveal-list, -2, -3).
 *
 * Roots are found by [data-wcps-reveal] and initialised on DOM ready and
 * whenever such markup is added later (admin live preview, Elementor, AJAX),
 * so no inline script is needed.
 *
 * Float variant (Styles 1 and 2): the card follows the mouse (rAF lerp, slight
 * velocity rotation) but is clamped inside the list and never passes 24px
 * before the price / actions column. Reduced motion and keyboard focus snap it
 * next to the active row (clamped). Images crossfade.
 *
 * Split variant (Style 3): a fixed side panel; the JS only switches the active
 * row and image, CSS does the wipe and the accordion.
 *
 * @package Product_Display
 */
(function () {
	'use strict';

	var mqReduced = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

	function reduced() {
		return !!(mqReduced && mqReduced.matches);
	}

	function list(root, sel) {
		return Array.prototype.slice.call(root.querySelectorAll(sel));
	}

	function clamp(v, min, max) {
		return Math.max(min, Math.min(max, v));
	}

	function Reveal(root) {
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-wcps-reveal') || '{}');
		} catch (e) {
			cfg = {};
		}

		this.root = root;
		this.cfg = cfg;
		this.split = cfg.variant === 'split';
		this.rows = list(root, '.wcps-reveal-row');
		this.items = list(root, '.wcps-reveal-float-item');
		this.float = root.querySelector('.wcps-reveal-float');
		this.stage = root.querySelector('.wcps-reveal-stage') || root;
		this.active = -1;
		this.raf = 0;
		this.pointer = false;
		this.mx = null;
		this.my = null;
		this.cx = 0;
		this.cy = 0;
		this.rot = 0;

		if (!this.rows.length) {
			root.classList.add('is-ready');
			return;
		}

		this.bind();
		if (this.split) {
			this.activate(0);
		}
		root.classList.add('is-ready');
	}

	Reveal.prototype.indexOfRow = function (node) {
		var row = node && node.closest ? node.closest('.wcps-reveal-row') : null;
		return row ? this.rows.indexOf(row) : -1;
	};

	Reveal.prototype.bind = function () {
		var self = this;
		var stage = this.stage;

		var warmed = false;
		function warm() {
			if (warmed) {
				return;
			}
			warmed = true;
			list(self.root, '.wcps-reveal-float-image').forEach(function (img) {
				img.loading = 'eager';
			});
		}

		stage.addEventListener('pointerover', function (e) {
			if (e.pointerType === 'touch') {
				return;
			}
			warm();
			self.pointer = true;
			self.mx = e.clientX;
			self.my = e.clientY;
			var i = self.indexOfRow(e.target);
			if (i > -1) {
				self.activate(i);
			}
		});

		stage.addEventListener('pointermove', function (e) {
			if (e.pointerType === 'touch' || self.split) {
				return;
			}
			self.pointer = true;
			self.mx = e.clientX;
			self.my = e.clientY;
			if (self.active > -1 && self.float) {
				self.startLoop();
			}
		});

		stage.addEventListener('pointerleave', function (e) {
			if (e.pointerType === 'touch' || self.split) {
				return;
			}
			if (!stage.contains(document.activeElement)) {
				self.activate(-1);
			}
		});

		stage.addEventListener('focusin', function (e) {
			warm();
			var kb = true;
			try {
				kb = e.target.matches(':focus-visible');
			} catch (err) {
				kb = true;
			}
			if (kb) {
				self.pointer = false;
			}
			var i = self.indexOfRow(e.target);
			if (i > -1) {
				if (i === self.active && kb) {
					self.place(true);
				}
				self.activate(i);
			}
		});

		stage.addEventListener('focusout', function (e) {
			if (self.split) {
				return;
			}
			var next = e.relatedTarget;
			if (!next || !stage.contains(next)) {
				self.activate(-1);
			}
		});

		if (!this.split) {
			window.addEventListener('resize', function () {
				if (self.active > -1) {
					self.place(true);
				}
			});
		}
	};

	Reveal.prototype.activate = function (index) {
		if (index === this.active) {
			return;
		}
		var wasOff = this.active === -1;
		this.active = index;

		this.rows.forEach(function (row, i) {
			row.classList.toggle('is-active', i === index);
		});
		this.items.forEach(function (item, i) {
			item.classList.toggle('is-active', i === index);
		});
		this.root.classList.toggle('has-active', index > -1);

		if (this.split || !this.float) {
			return;
		}

		if (index === -1) {
			this.mx = null;
			this.float.classList.remove('is-on');
			return;
		}

		if (wasOff || !this.pointer || reduced()) {
			this.place(true);
		} else {
			this.startLoop();
		}
		this.float.classList.add('is-on');
	};

	/**
	 * Clamp box for the card (stage coordinates): right edge stays 24px before
	 * the leftmost price / actions edge, left edge >= list left, fully inside the
	 * list vertically. Returns null when there is not enough room.
	 */
	Reveal.prototype.bounds = function () {
		var float = this.float;
		var stageRect = this.stage.getBoundingClientRect();
		var listEl = this.root.querySelector('.wcps-reveal-list') || this.stage;
		var listRect = listEl.getBoundingClientRect();
		var w = float.offsetWidth || 260;
		var h = float.offsetHeight || 340;

		var edge = Infinity;
		this.rows.forEach(function (r) {
			var n = r.querySelector('.wcps-reveal-price, .wcps-reveal-extra');
			if (n) {
				edge = Math.min(edge, n.getBoundingClientRect().left);
			}
		});
		if (!isFinite(edge)) {
			edge = stageRect.right;
		}

		var minX = Math.max(0, listRect.left - stageRect.left);
		var maxX = edge - 24 - w - stageRect.left;
		var minY = Math.max(0, listRect.top - stageRect.top);
		var maxY = listRect.bottom - stageRect.top - h;
		if (maxY < minY) {
			maxY = minY;
		}
		this.b = { minX: minX, maxX: maxX, minY: minY, maxY: maxY, w: w, h: h, sl: stageRect.left, st: stageRect.top, sw: stageRect.width };
		if (maxX < stageRect.width * 0.25 || maxX < minX) {
			return null;
		}
		return this.b;
	};

	/** Row-anchored target: next to the row, vertically centred on it. */
	Reveal.prototype.rowTarget = function (b) {
		var row = this.rows[this.active];
		var rr = row.getBoundingClientRect();
		return {
			x: b.maxX,
			y: clamp(rr.top - b.st + rr.height / 2 - b.h / 2, b.minY, b.maxY)
		};
	};

	Reveal.prototype.apply = function (x, y, rot) {
		this.float.style.transform = 'translate3d(' + x.toFixed(1) + 'px,' + y.toFixed(1) + 'px,0) rotate(' + (rot || 0).toFixed(2) + 'deg)';
	};

	/** Place the card: snap next to the row (keyboard, reduced motion, resize, first show). */
	Reveal.prototype.place = function (snap) {
		var float = this.float;
		if (!float || !this.rows[this.active] || !float.offsetWidth) {
			return;
		}
		var b = this.bounds();
		if (!b) {
			float.classList.add('is-hidden');
			return;
		}
		float.classList.remove('is-hidden');

		var follow = !reduced() && this.pointer && this.mx !== null;
		var t = follow ? this.followTarget(b) : this.rowTarget(b);
		this.cx = t.x;
		this.cy = t.y;
		this.tx = t.x;
		this.ty = t.y;
		this.rot = 0;

		float.style.transition = 'none';
		this.apply(t.x, t.y, 0);
		void float.offsetWidth;
		this.startLoop();
	};

	Reveal.prototype.followTarget = function (b) {
		return {
			x: clamp(this.mx - b.sl - b.w / 2 + 40, b.minX, b.maxX),
			y: clamp(this.my - b.st - b.h / 2, b.minY, b.maxY)
		};
	};

	Reveal.prototype.startLoop = function () {
		var self = this;
		if (this.raf || reduced() || !this.pointer) {
			return;
		}
		var loop = function () {
			self.raf = 0;
			if (self.active < 0 || !self.pointer) {
				return;
			}
			var b = self.bounds();
			if (!b) {
				self.float.classList.add('is-hidden');
				return;
			}
			self.float.classList.remove('is-hidden');
			var t = self.mx === null ? self.rowTarget(b) : self.followTarget(b);
			var dx = t.x - self.cx;
			var dy = t.y - self.cy;
			self.cx += dx * 0.14;
			self.cy += dy * 0.14;
			self.rot += (clamp(dx * 0.05, -8, 8) - self.rot) * 0.15;
			self.apply(self.cx, self.cy, self.rot);
			if (Math.abs(dx) > 0.1 || Math.abs(dy) > 0.1 || Math.abs(self.rot) > 0.05) {
				self.raf = window.requestAnimationFrame(loop);
			}
		};
		this.raf = window.requestAnimationFrame(loop);
	};

	/* ------------------------------------------------------------------ *
	 * Boot
	 * ------------------------------------------------------------------ */

	function boot(scope) {
		var nodes = [];
		if (scope.nodeType === 1 && scope.matches && scope.matches('[data-wcps-reveal]')) {
			nodes.push(scope);
		}
		if (scope.querySelectorAll) {
			nodes = nodes.concat(list(scope, '[data-wcps-reveal]'));
		}
		nodes.forEach(function (node) {
			if (!node.__wcpsReveal) {
				node.__wcpsReveal = new Reveal(node);
			}
		});
	}

	function start() {
		boot(document);

		if (typeof MutationObserver === 'undefined') {
			return;
		}
		new MutationObserver(function (mutations) {
			mutations.forEach(function (m) {
				Array.prototype.forEach.call(m.addedNodes, function (n) {
					if (n.nodeType === 1) {
						boot(n);
					}
				});
			});
		}).observe(document.body, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
