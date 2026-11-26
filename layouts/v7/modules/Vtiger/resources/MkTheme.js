/**
 * B-ACE CRM theme manager — light only while dark mode is under development.
 * Toggle shows a “moon defeated by sun” notice; never applies data-theme=dark.
 */
(function (window, document) {
	'use strict';

	var STORAGE_KEY = 'mk-crm-theme';
	var THEME_DARK = 'dark';
	var THEME_LIGHT = 'light';
	var DARK_COMING_SOON = true;
	var comingSoonTimer = null;

	function getStoredTheme() {
		try {
			var t = localStorage.getItem(STORAGE_KEY);
			if (t === THEME_DARK) {
				try {
					localStorage.setItem(STORAGE_KEY, THEME_LIGHT);
				} catch (e2) { /* ignore */ }
			}
		} catch (e) { /* ignore */ }
		return THEME_LIGHT;
	}

	function setStoredTheme(theme) {
		try {
			localStorage.setItem(STORAGE_KEY, theme === THEME_DARK ? THEME_LIGHT : THEME_LIGHT);
		} catch (e) { /* ignore */ }
	}

	function applyTheme(theme, options) {
		options = options || {};
		var root = document.documentElement;
		/* Never apply dark while stub is active. */
		root.removeAttribute('data-theme');
		root.classList.remove('dark-mode');
		if (document.body) {
			document.body.classList.remove('dark-mode');
		}
		setStoredTheme(THEME_LIGHT);
		syncToggleUi(false);

		if (!options.silent) {
			try {
				window.dispatchEvent(
					new CustomEvent('mk:theme-change', { detail: { theme: THEME_LIGHT } })
				);
			} catch (e) { /* ignore */ }
			if (window.jQuery) {
				window.jQuery(document).trigger('mk:theme-change', [THEME_LIGHT]);
			}
		}
	}

	function syncToggleUi(isDark) {
		var btn = document.getElementById('modern-profile-dark-toggle');
		if (!btn) return;
		btn.classList.toggle('modern-profile-dark-toggle--on', !!isDark);
		btn.setAttribute('aria-checked', isDark ? 'true' : 'false');
		btn.setAttribute('aria-label', 'Dark mode đang phát triển');
	}

	function withTransition(fn) {
		var root = document.documentElement;
		root.classList.add('mk-theme-transition');
		fn();
		window.setTimeout(function () {
			root.classList.remove('mk-theme-transition');
		}, 280);
	}

	function getTheme() {
		return THEME_LIGHT;
	}

	function setTheme() {
		withTransition(function () {
			applyTheme(THEME_LIGHT);
		});
	}

	function toggleTheme() {
		setTheme(THEME_LIGHT);
	}

	function ensureComingSoonStyles() {
		if (document.getElementById('mk-dark-soon-style')) return;
		var css = document.createElement('style');
		css.id = 'mk-dark-soon-style';
		css.textContent =
			'#mk-dark-soon-modal{position:fixed;inset:0;z-index:120000;display:flex;align-items:center;justify-content:center;' +
			'padding:24px;background:rgba(15,23,42,.45);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);}' +
			'#mk-dark-soon-modal[hidden]{display:none!important;}' +
			'.mk-dark-soon{width:min(380px,100%);border-radius:20px;background:linear-gradient(165deg,#fff7ed 0%,#fff 42%,#e0f2fe 100%);' +
			'box-shadow:0 24px 64px rgba(15,23,42,.28);padding:28px 24px 22px;text-align:center;font-family:Inter,system-ui,sans-serif;}' +
			'.mk-dark-soon__art{position:relative;height:112px;margin:0 auto 14px;}' +
			'.mk-dark-soon__sun{position:absolute;left:50%;top:8px;width:72px;height:72px;margin-left:-18px;' +
			'border-radius:50%;background:radial-gradient(circle at 35% 35%,#fde68a,#f59e0b 55%,#ea580c);' +
			'box-shadow:0 0 0 10px rgba(251,191,36,.25),0 0 40px rgba(245,158,11,.55);animation:mkDarkSunPulse 2.4s ease-in-out infinite;}' +
			'.mk-dark-soon__moon{position:absolute;left:50%;top:28px;width:58px;height:58px;margin-left:-52px;' +
			'border-radius:50%;background:radial-gradient(circle at 30% 30%,#f8fafc,#94a3b8 70%,#64748b);' +
			'box-shadow:inset -8px -6px 0 rgba(15,23,42,.12);transform:rotate(-12deg);animation:mkDarkMoonSad 2.8s ease-in-out infinite;}' +
			'.mk-dark-soon__moon:before,.mk-dark-soon__moon:after{content:\"\";position:absolute;background:#0f172a;border-radius:50%;}' +
			'.mk-dark-soon__moon:before{width:6px;height:6px;left:16px;top:22px;box-shadow:18px 0 0 #0f172a;}' +
			'.mk-dark-soon__moon:after{width:16px;height:8px;left:18px;top:36px;border-radius:0 0 16px 16px;background:transparent;' +
			'border:2.5px solid #0f172a;border-top:none;transform:scaleY(-1);}' +
			'.mk-dark-soon__rays{position:absolute;left:50%;top:0;width:100px;height:100px;margin-left:-8px;pointer-events:none;}' +
			'.mk-dark-soon__kicker{margin:0;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#b45309;}' +
			'.mk-dark-soon__title{margin:6px 0 8px;font-size:20px;font-weight:700;color:#0f172a;line-height:1.25;}' +
			'.mk-dark-soon__msg{margin:0 0 18px;font-size:14px;line-height:1.5;color:#475569;}' +
			'.mk-dark-soon__btn{appearance:none;border:0;border-radius:999px;padding:10px 22px;font-size:14px;font-weight:600;' +
			'color:#fff;background:#0f172a;cursor:pointer;box-shadow:0 8px 20px rgba(15,23,42,.18);}' +
			'.mk-dark-soon__btn:hover{background:#1e293b;}' +
			'.mk-dark-soon__hint{margin:12px 0 0;font-size:12px;color:#94a3b8;}' +
			'@keyframes mkDarkSunPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.06)}}' +
			'@keyframes mkDarkMoonSad{0%,100%{transform:rotate(-12deg) translateY(0)}50%{transform:rotate(-18deg) translateY(3px)}}';
		document.head.appendChild(css);
	}

	function closeDarkComingSoon() {
		if (comingSoonTimer) {
			window.clearTimeout(comingSoonTimer);
			comingSoonTimer = null;
		}
		var modal = document.getElementById('mk-dark-soon-modal');
		if (modal) {
			modal.hidden = true;
			modal.setAttribute('aria-hidden', 'true');
		}
		syncToggleUi(false);
		applyTheme(THEME_LIGHT, { silent: true });
	}

	function showDarkComingSoon() {
		ensureComingSoonStyles();
		var modal = document.getElementById('mk-dark-soon-modal');
		if (!modal) {
			modal = document.createElement('div');
			modal.id = 'mk-dark-soon-modal';
			modal.setAttribute('role', 'dialog');
			modal.setAttribute('aria-modal', 'true');
			modal.setAttribute('aria-labelledby', 'mk-dark-soon-title');
			modal.innerHTML =
				'<div class="mk-dark-soon" role="document">' +
				'<div class="mk-dark-soon__art" aria-hidden="true">' +
				'<div class="mk-dark-soon__rays"></div>' +
				'<div class="mk-dark-soon__sun"></div>' +
				'<div class="mk-dark-soon__moon"></div>' +
				'</div>' +
				'<p class="mk-dark-soon__kicker">Chế độ tối</p>' +
				'<h2 class="mk-dark-soon__title" id="mk-dark-soon-title">Xin lỗi vì sự bất tiện này</h2>' +
				'<p class="mk-dark-soon__msg">Dark mode còn đang phát triển — mặt trăng chưa thắng được mặt trời lần này. ' +
				'Giao diện vẫn giữ sáng để bạn làm việc ổn định.</p>' +
				'<button type="button" class="mk-dark-soon__btn" data-mk-dark-soon-ok>Đã hiểu</button>' +
				'<p class="mk-dark-soon__hint">Tự đóng sau 5 giây</p>' +
				'</div>';
			document.body.appendChild(modal);
			modal.addEventListener('click', function (ev) {
				var t = ev.target;
				if (t === modal || (t && t.getAttribute && t.getAttribute('data-mk-dark-soon-ok') !== null)) {
					closeDarkComingSoon();
				}
			});
		}
		modal.hidden = false;
		modal.setAttribute('aria-hidden', 'false');
		/* Flash toggle on then force off — user sees they pressed it. */
		syncToggleUi(true);
		window.setTimeout(function () {
			syncToggleUi(false);
		}, 180);
		applyTheme(THEME_LIGHT, { silent: true });
		if (comingSoonTimer) {
			window.clearTimeout(comingSoonTimer);
		}
		comingSoonTimer = window.setTimeout(closeDarkComingSoon, 5000);
	}

	function initFromStorage() {
		applyTheme(THEME_LIGHT, { silent: true });
	}

	var toggleBound = false;

	function bindToggle() {
		if (toggleBound) return;
		toggleBound = true;
		document.addEventListener('click', function (ev) {
			var target = ev.target;
			if (!target || !target.closest) return;
			var btn = target.closest('#modern-profile-dark-toggle');
			if (!btn) return;
			ev.preventDefault();
			ev.stopPropagation();
			if (DARK_COMING_SOON) {
				showDarkComingSoon();
				return;
			}
			toggleTheme();
		}, true);
	}

	window.MkTheme = {
		STORAGE_KEY: STORAGE_KEY,
		THEME_DARK: THEME_DARK,
		THEME_LIGHT: THEME_LIGHT,
		getTheme: getTheme,
		setTheme: setTheme,
		toggleTheme: function () {
			if (DARK_COMING_SOON) {
				showDarkComingSoon();
				return;
			}
			toggleTheme();
		},
		applyTheme: applyTheme,
		init: function () {
			initFromStorage();
			bindToggle();
		},
		isDark: function () {
			return false;
		},
		showDarkComingSoon: showDarkComingSoon,
	};

	initFromStorage();

	var THEME_CSS_PARTS = [
		'MkThemeTokens.css',
		'MkThemeDark.css',
		'MkThemeDarkModules.css',
		'MkThemeDarkGlobal.css',
		'MkThemeDarkMarketing.css',
		'MkThemeDarkSales.css',
		'MkThemeDarkInventory.css',
		'MkThemeDarkSupport.css',
		'MkThemeDarkManagement.css',
		'MkThemeDarkEdit.css'
	];
	var THEME_CACHE_VER = 'dark_global_v34';

	function removeInjectedDarkStyles() {
		document.querySelectorAll('link[data-mk-theme-injected="1"]').forEach(function (el) {
			if (el.parentNode) {
				el.parentNode.removeChild(el);
			}
		});
	}

	function collectThemeStyleLinks() {
		var links = [];
		THEME_CSS_PARTS.forEach(function (part) {
			document.querySelectorAll('link[rel="stylesheet"][href*="' + part + '"]').forEach(function (link) {
				if (links.indexOf(link) === -1) {
					links.push(link);
				}
			});
		});
		document.querySelectorAll('link[data-mk-theme-injected="1"]').forEach(function (link) {
			if (links.indexOf(link) === -1) {
				links.push(link);
			}
		});
		return links;
	}

	function injectThemeStyleLinks() {
		var ref = document.querySelector('link[href*="layouts/v7/"]');
		if (!ref || !ref.href) {
			return [];
		}
		var root = ref.href.replace(/layouts\/v7\/.*$/, '');
		var paths = [
			'layouts/v7/modules/Vtiger/resources/MkThemeTokens.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDark.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkModules.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkGlobal.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkMarketing.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkSales.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkInventory.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkSupport.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkManagement.css',
			'layouts/v7/modules/Vtiger/resources/MkThemeDarkEdit.css'
		];
		var created = [];
		paths.forEach(function (path, idx) {
			var link = document.createElement('link');
			link.rel = 'stylesheet';
			link.type = 'text/css';
			link.media = 'screen';
			link.href = root + path + '?mk_v=' + THEME_CACHE_VER;
			link.setAttribute('data-mk-theme-injected', '1');
			if (idx === paths.length - 1) {
				link.id = 'mk-theme-styles-last';
			}
			created.push(link);
		});
		var anchor = null;
		document.querySelectorAll('link[rel="stylesheet"]').forEach(function (s) {
			if (created.indexOf(s) === -1) {
				anchor = s;
			}
		});
		created.forEach(function (link) {
			anchor = insertThemeLinkAfter(anchor, link);
		});
		return created;
	}

	function insertThemeLinkAfter(anchor, link) {
		if (anchor && anchor.parentNode) {
			anchor.parentNode.insertBefore(link, anchor.nextSibling);
			return link;
		}
		document.body.appendChild(link);
		return link;
	}

	function ensureDarkStylesLast() {
		/* Stub: never inject/activate dark styles. */
		removeInjectedDarkStyles();
	}

	function initThemeUi() {
		applyTheme(THEME_LIGHT, { silent: true });
		bindToggle();
		ensureDarkStylesLast();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initThemeUi);
	} else {
		initThemeUi();
	}

	window.addEventListener('mk:theme-change', function () {
		window.setTimeout(ensureDarkStylesLast, 0);
	});

	window.addEventListener('load', function () {
		window.setTimeout(ensureDarkStylesLast, 0);
		window.setTimeout(ensureDarkStylesLast, 150);
	});
})(window, document);
