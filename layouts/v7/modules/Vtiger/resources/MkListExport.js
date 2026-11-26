/**
 * Shared list export helpers:
 * - Vtiger Export overlay (Selected / Current page / All) for standard ListView modules
 * - Lightweight choice dialog for custom lists (Contacts/Accounts/GI/GR)
 */
(function (global) {
	'use strict';

	function openVtigerExport(moduleName) {
		var mod = String(moduleName || '').trim();
		if (!mod) {
			return;
		}
		var url = 'index.php?module=' + encodeURIComponent(mod) + '&view=Export';
		if (typeof Vtiger_List_Js !== 'undefined' && typeof Vtiger_List_Js.triggerExportAction === 'function') {
			Vtiger_List_Js.triggerExportAction(url);
			return;
		}
		if (window.app && typeof window.app.controller === 'function') {
			var ctrl = window.app.controller();
			if (ctrl && typeof ctrl.performExportAction === 'function') {
				ctrl.performExportAction(url);
				return;
			}
		}
		window.location.href = url;
	}

	/**
	 * Ask: export selected rows or all rows.
	 * @param {{hasSelected:boolean,selectedLabel?:string,allLabel?:string}} opts
	 * @param {function(mode:'selected'|'all')} done
	 */
	function chooseExportMode(opts, done) {
		opts = opts || {};
		var hasSelected = !!opts.hasSelected;
		var selectedLabel = opts.selectedLabel || 'Xuất các dòng đang tick';
		var allLabel = opts.allLabel || 'Xuất tất cả';
		ensureChoiceStyles();
		var existing = document.getElementById('mk-list-export-choice');
		if (existing && existing.parentNode) {
			existing.parentNode.removeChild(existing);
		}
		var wrap = document.createElement('div');
		wrap.id = 'mk-list-export-choice';
		wrap.className = 'mk-list-export-choice';
		wrap.innerHTML =
			'<div class="mk-list-export-choice__panel" role="dialog" aria-modal="true" aria-labelledby="mk-list-export-choice-title">' +
			'<h3 id="mk-list-export-choice-title">Xuất file</h3>' +
			'<p>Chọn phạm vi xuất dữ liệu.</p>' +
			'<div class="mk-list-export-choice__actions">' +
			(hasSelected
				? '<button type="button" class="mk-list-export-choice__btn mk-list-export-choice__btn--primary" data-mode="selected">' +
				  selectedLabel +
				  '</button>'
				: '') +
			'<button type="button" class="mk-list-export-choice__btn" data-mode="all">' +
			allLabel +
			'</button>' +
			'<button type="button" class="mk-list-export-choice__btn mk-list-export-choice__btn--ghost" data-mode="cancel">Huỷ</button>' +
			'</div></div>';
		document.body.appendChild(wrap);
		function close() {
			if (wrap.parentNode) {
				wrap.parentNode.removeChild(wrap);
			}
		}
		wrap.addEventListener('click', function (e) {
			var btn = e.target && e.target.closest ? e.target.closest('[data-mode]') : null;
			if (!btn) {
				if (e.target === wrap) {
					close();
				}
				return;
			}
			var mode = btn.getAttribute('data-mode');
			close();
			if (mode === 'cancel') {
				return;
			}
			if (typeof done === 'function') {
				done(mode);
			}
		});
	}

	function csvEscape(value) {
		var s = value == null ? '' : String(value);
		if (/[",\n\r]/.test(s)) {
			return '"' + s.replace(/"/g, '""') + '"';
		}
		return s;
	}

	function downloadCsv(filename, headers, rows) {
		var lines = [];
		lines.push(headers.map(csvEscape).join(','));
		(rows || []).forEach(function (row) {
			lines.push(
				headers
					.map(function (h, i) {
						return csvEscape(Array.isArray(row) ? row[i] : row[h]);
					})
					.join(',')
			);
		});
		var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
		var url = URL.createObjectURL(blob);
		var a = document.createElement('a');
		a.href = url;
		a.download = filename || 'export.csv';
		document.body.appendChild(a);
		a.click();
		setTimeout(function () {
			URL.revokeObjectURL(url);
			if (a.parentNode) {
				a.parentNode.removeChild(a);
			}
		}, 0);
	}

	function ensureChoiceStyles() {
		if (document.getElementById('mk-list-export-choice-css')) {
			return;
		}
		var style = document.createElement('style');
		style.id = 'mk-list-export-choice-css';
		style.textContent =
			'.mk-list-export-choice{position:fixed;inset:0;z-index:10050;background:rgba(15,23,42,.45);display:flex;align-items:center;justify-content:center;padding:16px}' +
			'.mk-list-export-choice__panel{background:#fff;border-radius:14px;max-width:420px;width:100%;padding:20px 22px;box-shadow:0 20px 50px rgba(15,23,42,.25)}' +
			'.mk-list-export-choice__panel h3{margin:0 0 6px;font-size:18px;color:#0f172a}' +
			'.mk-list-export-choice__panel p{margin:0 0 16px;color:#64748b;font-size:13px}' +
			'.mk-list-export-choice__actions{display:flex;flex-direction:column;gap:8px}' +
			'.mk-list-export-choice__btn{appearance:none;border:1px solid #cbd5e1;background:#fff;border-radius:10px;padding:10px 14px;font-size:14px;font-weight:600;color:#0f172a;cursor:pointer}' +
			'.mk-list-export-choice__btn--primary{background:#0f766e;border-color:#0f766e;color:#fff}' +
			'.mk-list-export-choice__btn--ghost{border-color:transparent;color:#64748b}';
		document.head.appendChild(style);
	}

	/**
	 * Bind a mass-action "Xuất file" button that opens Vtiger Export overlay.
	 * Button should have class mk-list-export-btn and optional data-module.
	 */
	function bindVtigerExportButton(selector, moduleName) {
		var $ = global.jQuery;
		if (!$ || !selector) {
			return;
		}
		$(document)
			.off('click.mkListExport', selector)
			.on('click.mkListExport', selector, function (e) {
				e.preventDefault();
				e.stopPropagation();
				var mod = moduleName || $(this).attr('data-module') || '';
				openVtigerExport(mod);
			});
	}

	global.MkListExport = {
		openVtigerExport: openVtigerExport,
		chooseExportMode: chooseExportMode,
		downloadCsv: downloadCsv,
		bindVtigerExportButton: bindVtigerExportButton,
	};
})(window);
