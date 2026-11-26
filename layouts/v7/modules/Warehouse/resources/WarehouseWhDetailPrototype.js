/**
 * WhDetail Prototype Controller — UI + logic giống Prototype kho,
 * nhưng state lấy từ MkWarehouseStore (localStorage) theo warehouse_id.
 */
(function () {
	'use strict';

	var S = window.MkWarehouseStore;
	if (!S) return;

	function qs(sel, ctx) {
		return (ctx || document).querySelector(sel);
	}

	function qsa(sel, ctx) {
		return Array.prototype.slice.call((ctx || document).querySelectorAll(sel));
	}

	function escapeHtml(s) {
		return String(s || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function escText(s) {
		return escapeHtml(decodeEntities(s));
	}

	function displayUnit(value) {
		var raw = decodeEntities(String(value || '')).trim();
		if (!raw || raw === '—' || raw === '-') {
			return '';
		}
		var fold = raw.toLowerCase()
			.replace(/[áàảãạăắằẳẵặâấầẩẫậ]/g, 'a')
			.replace(/[éèẻẽẹêếềểễệ]/g, 'e')
			.replace(/[íìỉĩị]/g, 'i')
			.replace(/[óòỏõọôốồổỗộơớờởỡợ]/g, 'o')
			.replace(/[úùủũụưứừửữự]/g, 'u')
			.replace(/[ýỳỷỹỵ]/g, 'y')
			.replace(/đ/g, 'd');
		var map = {
			pcs: 'Cái', piece: 'Cái', cai: 'Cái',
			box: 'Hộp', hop: 'Hộp',
			set: 'Bộ', bo: 'Bộ',
			kg: 'Kg',
			bich: 'Bịch', bao: 'Bao', lon: 'Lon', hu: 'Hũ', goi: 'Gói',
			can: 'Can', thung: 'Thùng', binh: 'Bình', chai: 'Chai',
			cuon: 'Cuộn', con: 'Con', lit: 'Lít', liter: 'Lít', litre: 'Lít'
		};
		if (map[fold]) {
			return map[fold];
		}
		var canonical = ['Cái', 'Bịch', 'Bao', 'Lon', 'Hộp', 'Hũ', 'Gói', 'Can', 'Thùng', 'Bình', 'Chai', 'Cuộn', 'Con', 'Kg', 'Bộ', 'Lít'];
		for (var i = 0; i < canonical.length; i++) {
			var label = canonical[i];
			var labelFold = label.toLowerCase()
				.replace(/[áàảãạăắằẳẵặâấầẩẫậ]/g, 'a')
				.replace(/[éèẻẽẹêếềểễệ]/g, 'e')
				.replace(/[íìỉĩị]/g, 'i')
				.replace(/[óòỏõọôốồổỗộơớờởỡợ]/g, 'o')
				.replace(/[úùủũụưứừửữự]/g, 'u')
				.replace(/[ýỳỷỹỵ]/g, 'y')
				.replace(/đ/g, 'd');
			if (labelFold === fold) {
				return label;
			}
		}
		return raw;
	}

	function formatSkuLabel(sku) {
		var s = decodeEntities(sku || '').trim();
		if (!s || /^PS-\d+$/i.test(s)) {
			return '—';
		}
		return s;
	}

	function whApiPost(data) {
		var def = $.Deferred();
		var reqData = Object.assign({ module: 'Warehouse', action: 'WhMgmtApi' }, data || {});
		function unwrap(res) {
			if (!res || typeof res !== 'object') return res || {};
			if (res.result && typeof res.result === 'object') {
				return Object.assign({ success: true }, res.result);
			}
			return res;
		}
		function onOk(res) {
			var body = unwrap(res);
			if (body && (body.success === false || body.error)) {
				var msg = body.error || body.message || 'Lỗi API';
				if (msg && typeof msg === 'object') msg = msg.message || JSON.stringify(msg);
				def.reject({ message: String(msg) });
				return;
			}
			def.resolve(body || {});
		}
		function onErr(err) {
			var msg = err;
			if (msg && typeof msg === 'object') {
				msg = msg.message || msg.statusText || msg.responseText;
			}
			def.reject({ message: String(msg || 'Không kết nối được máy chủ.') });
		}
		if (typeof window !== 'undefined' && window.app && app.request && app.request.post) {
			app.request.post({ data: reqData }).then(function (err, res) {
				if (err) onErr(err);
				else onOk(res);
			});
			return def.promise();
		}
		$.ajax({ url: 'index.php', method: 'POST', dataType: 'json', data: reqData })
			.done(onOk).fail(onErr);
		return def.promise();
	}

	function showModalAlert(msg, isError) {
		var form = qs('#mkWhProtoModalForm');
		var modal = qs('#mkWhProtoModal');
		if (!form || !modal || !modal.classList.contains('is-open')) return false;
		var box = qs('#mkWhModalAlert');
		if (!box) {
			box = document.createElement('div');
			box.id = 'mkWhModalAlert';
			box.className = 'mk-wh-modal-alert';
			box.setAttribute('role', 'alert');
			form.insertBefore(box, form.firstChild);
		}
		box.textContent = String(msg || '');
		box.classList.toggle('is-ok', !isError);
		box.classList.add('is-visible');
		try { box.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (eScroll) { /* ignore */ }
		clearTimeout(box._t);
		box._t = setTimeout(function () {
			box.classList.remove('is-visible');
		}, isError ? 8000 : 4000);
		return true;
	}

	function clearModalAlert() {
		var box = qs('#mkWhModalAlert');
		if (box) {
			box.classList.remove('is-visible');
			box.textContent = '';
		}
	}

	function showError(msg) {
		var text = msg || 'Đã xảy ra lỗi';
		if (showModalAlert(text, true)) return;
		crmNotify(text, true);
	}

	function confirmThen(message, fn) {
		if (typeof window.MkWhConfirm === 'function') {
			window.MkWhConfirm(message).then(function (ok) {
				if (ok) fn();
			});
			return;
		}
		if (window.MkCrmDialog && MkCrmDialog.confirm) {
			MkCrmDialog.confirm(message).then(function (ok) {
				if (ok) fn();
			});
			return;
		}
		if (window.confirm(message)) fn();
	}

	function crmNotify(msg, isError) {
		var safe = escapeHtml(msg).replace(/\\n/g, '\n').replace(/\n/g, '<br>');
		if (typeof window !== 'undefined' && window.app && app.helper) {
			if (isError && app.helper.showErrorNotification) {
				app.helper.showErrorNotification({ message: safe });
				return;
			}
			if (!isError && app.helper.showSuccessNotification) {
				app.helper.showSuccessNotification({ message: safe });
				return;
			}
		}
		window.alert(String(msg || ''));
	}

	function confirmCrm(title, lines) {
		return new Promise(function (resolve) {
			if (!document.getElementById('mkWhImportConfirmStyle')) {
				var style = document.createElement('style');
				style.id = 'mkWhImportConfirmStyle';
				style.textContent =
					'#mkWhImportConfirm{position:fixed;inset:0;z-index:10050;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.45);padding:24px;}' +
					'#mkWhImportConfirm .mk-qi-card{width:min(460px,100%);background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(15,23,42,.18);padding:22px 22px 18px;color:#111827;}' +
					'#mkWhImportConfirm h3{margin:0 0 8px;font-size:18px;font-weight:700;color:#14532d;}' +
					'#mkWhImportConfirm p{margin:0 0 8px;font-size:14px;line-height:1.45;color:#374151;}' +
					'#mkWhImportConfirm .mk-qi-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px;}' +
					'#mkWhImportConfirm button{border-radius:999px;padding:8px 16px;font-size:14px;font-weight:600;cursor:pointer;border:1px solid transparent;}' +
					'#mkWhImportConfirm .mk-qi-cancel{background:#fff;border-color:#d1d5db;color:#374151;}' +
					'#mkWhImportConfirm .mk-qi-ok{background:#15803d;color:#fff;}';
				document.head.appendChild(style);
			}
			var root = document.createElement('div');
			root.id = 'mkWhImportConfirm';
			var body = (lines || []).map(function (line) {
				return '<p>' + escapeHtml(line) + '</p>';
			}).join('');
			root.innerHTML =
				'<div class="mk-qi-card" role="dialog" aria-modal="true">' +
				'<h3>' + escapeHtml(title || 'Xác nhận') + '</h3>' +
				body +
				'<div class="mk-qi-actions">' +
				'<button type="button" class="mk-qi-cancel">Huỷ</button>' +
				'<button type="button" class="mk-qi-ok">Tiếp tục</button>' +
				'</div></div>';
			function close(ok) {
				if (root.parentNode) root.parentNode.removeChild(root);
				resolve(!!ok);
			}
			root.addEventListener('click', function (e) {
				if (e.target === root) close(false);
			});
			root.querySelector('.mk-qi-cancel').addEventListener('click', function () { close(false); });
			root.querySelector('.mk-qi-ok').addEventListener('click', function () { close(true); });
			document.body.appendChild(root);
			root.querySelector('.mk-qi-ok').focus();
		});
	}

	function decodeEntities(s) {
		var text = String(s || '');
		if (!text) {
			return '';
		}
		var el = document.createElement('textarea');
		var prev = null;
		var guard = 0;
		while (text !== prev && guard < 6) {
			prev = text;
			if (!/&(?:#x?[0-9a-f]+|[a-z]+);/i.test(text)) {
				break;
			}
			el.innerHTML = text;
			text = el.value;
			guard += 1;
		}
		return text;
	}

	function fmtDateTime(iso) {
		if (!iso) return '—';
		try {
			var d = new Date(iso);
			if (isNaN(d.getTime())) {
				d = new Date(String(iso).replace(' ', 'T'));
			}
			if (isNaN(d.getTime())) {
				return '—';
			}
			return d.toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' });
		} catch (e) {
			return '—';
		}
	}

	function readQcNoteFromDialog(actionEl) {
		var root = (actionEl && actionEl.closest && actionEl.closest('#mkWhProtoDialog')) || qs('#mkWhProtoDialog');
		if (!root) return '';
		var cached = root.getAttribute('data-mk-qc-note-cache');
		if (cached) return String(cached).trim();
		var noteEl = root.querySelector('[data-mk-qc-note="1"]');
		return noteEl ? String(noteEl.value || '').trim() : '';
	}

	function bindQcNoteInput(root) {
		if (!root) return;
		var noteEl = root.querySelector('[data-mk-qc-note="1"]');
		if (!noteEl || noteEl.getAttribute('data-mk-qc-bound') === '1') return;
		noteEl.setAttribute('data-mk-qc-bound', '1');
		var sync = function () {
			root.setAttribute('data-mk-qc-note-cache', String(noteEl.value || ''));
		};
		noteEl.addEventListener('input', sync);
		noteEl.addEventListener('change', sync);
	}

	var QC_MAX_IMAGES = 10;

	function getQcImages(r) {
		var qc = (r && r.qc) || {};
		if (Array.isArray(qc.images) && qc.images.length) {
			return qc.images.slice();
		}
		var fromTimeline = [];
		(r.timeline || []).forEach(function (ev) {
			if (ev && ev.role === 'qc' && Array.isArray(ev.images) && ev.images.length) {
				fromTimeline = ev.images.slice();
			}
		});
		return fromTimeline;
	}

	function renderQcImagePreviewBtn(img, extraClass) {
		var url = (img && img.url) || '';
		var name = (img && img.name) || 'Ảnh QC';
		return '<button type="button" class="mk-wh-qc-preview-trigger' + (extraClass ? ' ' + extraClass : '') + '" data-mk-action="qc-image-preview" data-url="' + escapeHtml(url) + '" data-name="' + escapeHtml(name) + '">' +
			'<img src="' + escapeHtml(url) + '" alt="' + escapeHtml(name) + '" loading="lazy" /></button>';
	}

	function renderQcImagesGallery(receiptId, images, editable) {
		images = images || [];
		var count = images.length;
		var canUpload = editable && S.useDb && S.useDb();
		var html = '<div class="mk-wh-qc-attach" data-mk-qc-receipt-id="' + escapeHtml(receiptId) + '">';
		html += '<div class="mk-wh-qc-attach__head"><span class="mk-wh-qc-attach__title">Hình ảnh đính kèm</span>';
		html += '<span class="mk-wh-proto-muted mk-wh-qc-attach__count">' + count + '/' + QC_MAX_IMAGES + '</span></div>';
		html += '<div class="mk-wh-qc-attach__grid" data-mk-qc-attach-grid="1" data-mk-qc-images="' + escapeHtml(serializeQcImagesAttr(images)) + '">';
		images.forEach(function (img) {
			var url = img.url || '';
			var name = img.name || 'Ảnh QC';
			html += '<figure class="mk-wh-qc-attach__item" data-mk-qc-image-id="' + escapeHtml(img.id || '') + '">';
			html += renderQcImagePreviewBtn(img, 'mk-wh-qc-attach__link');
			if (canUpload) {
				html += '<button type="button" class="mk-wh-qc-attach__remove" data-mk-action="qc-image-delete" data-id="' + escapeHtml(receiptId) + '" data-image-id="' + escapeHtml(img.id || '') + '" title="Xóa ảnh">&times;</button>';
			}
			html += '</figure>';
		});
		html += '</div>';
		if (canUpload && count < QC_MAX_IMAGES) {
			html += '<label class="mk-wh-qc-attach__add"><input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-mk-qc-file-input="1" hidden />';
			html += '<span>+ Thêm ảnh</span></label>';
		}
		if (editable && !(S.useDb && S.useDb())) {
			html += '<div class="mk-wh-proto-muted mk-wh-qc-attach__hint">Tải ảnh lên cần chế độ lưu database.</div>';
		}
		html += '</div>';
		return html;
	}

	function serializeQcImagesAttr(images) {
		try {
			return JSON.stringify((images || []).map(function (img) {
				return { url: (img && img.url) || '', name: (img && img.name) || 'Ảnh QC' };
			}));
		} catch (e) {
			return '[]';
		}
	}

	function parseQcImagesAttr(raw) {
		if (!raw) return [];
		try {
			var list = JSON.parse(raw);
			return Array.isArray(list) ? list : [];
		} catch (e) {
			return [];
		}
	}

	function renderTimelineImagesBlock(images) {
		if (!images || !images.length) return '';
		var attr = escapeHtml(serializeQcImagesAttr(images));
		var thumbs = images.slice(0, 4).map(function (img) {
			return renderQcImagePreviewBtn(img, 'mk-wh-qc-timeline-thumb');
		}).join('');
		var more = '';
		if (images.length > 4) {
			more = '<button type="button" class="mk-wh-qc-timeline-more-btn" data-mk-action="qc-image-preview" data-url="' + escapeHtml(images[4].url || '') + '" data-name="' + escapeHtml(images[4].name || 'Ảnh QC') + '">+' + (images.length - 4) + '</button>';
		}
		return '<div class="mk-wh-qc-timeline-images" data-mk-qc-images="' + attr + '" title="' + images.length + ' ảnh đính kèm">' + thumbs + more + '</div>';
	}

	var qcLightboxImages = [];
	var qcLightboxIndex = 0;
	var qcLightboxZoom = 1;
	var qcLightboxPan = { x: 0, y: 0 };
	var qcLightboxDrag = null;
	var qcLightboxLastPointer = null;

	function qcLightboxMarkup() {
		return '' +
			'<div class="mk-wh-qc-lightbox__backdrop" data-mk-action="qc-lightbox-close"></div>' +
			'<div class="mk-wh-qc-lightbox__panel" role="dialog" aria-modal="true" aria-label="Xem ảnh QC">' +
				'<div class="mk-wh-qc-lightbox__tools">' +
					'<div class="mk-wh-qc-lightbox__zoom-group" title="Kính lúp">' +
						'<button type="button" class="mk-wh-qc-lightbox__zoom-btn" data-mk-action="qc-lightbox-zoom-out" title="Thu nhỏ">−</button>' +
						'<span class="mk-wh-qc-lightbox__zoom-label" data-mk-action="qc-lightbox-zoom-reset" data-mk-qc-zoom-label="1" title="Về 100%">100%</span>' +
						'<button type="button" class="mk-wh-qc-lightbox__zoom-btn" data-mk-action="qc-lightbox-zoom-in" title="Phóng to">+</button>' +
					'</div>' +
					'<button type="button" class="mk-wh-qc-lightbox__close" data-mk-action="qc-lightbox-close" aria-label="Đóng">&times;</button>' +
				'</div>' +
				'<button type="button" class="mk-wh-qc-lightbox__nav mk-wh-qc-lightbox__nav--prev" data-mk-action="qc-lightbox-prev" aria-label="Ảnh trước">&#8249;</button>' +
				'<div class="mk-wh-qc-lightbox__stage" data-mk-qc-lightbox-stage="1">' +
					'<img class="mk-wh-qc-lightbox__img" alt="" />' +
				'</div>' +
				'<button type="button" class="mk-wh-qc-lightbox__nav mk-wh-qc-lightbox__nav--next" data-mk-action="qc-lightbox-next" aria-label="Ảnh sau">&#8250;</button>' +
				'<div class="mk-wh-qc-lightbox__caption"></div>' +
			'</div>';
	}

	function resetQcLightboxZoom() {
		qcLightboxZoom = 1;
		qcLightboxPan = { x: 0, y: 0 };
		qcLightboxDrag = null;
		applyQcLightboxTransform();
	}

	function applyQcLightboxTransform() {
		var lb = qs('#mkWhQcLightbox');
		if (!lb) return;
		var stage = lb.querySelector('[data-mk-qc-lightbox-stage="1"]');
		var imgEl = lb.querySelector('.mk-wh-qc-lightbox__img');
		var label = lb.querySelector('[data-mk-qc-zoom-label="1"]');
		if (label) label.textContent = Math.round(qcLightboxZoom * 100) + '%';
		if (stage) {
			stage.classList.toggle('is-zoomed', qcLightboxZoom > 1.01);
			stage.classList.toggle('is-dragging', !!(qcLightboxDrag && qcLightboxDrag.active));
		}
		if (imgEl) {
			imgEl.style.transform = 'translate(' + qcLightboxPan.x + 'px,' + qcLightboxPan.y + 'px) scale(' + qcLightboxZoom + ')';
		}
	}

	function setQcLightboxZoomAt(next, clientX, clientY) {
		var lb = qs('#mkWhQcLightbox');
		var stage = lb ? lb.querySelector('[data-mk-qc-lightbox-stage="1"]') : null;
		var oldZ = qcLightboxZoom || 1;
		var newZ = Math.max(1, Math.min(5, Number(next) || 1));
		newZ = Math.round(newZ * 100) / 100;
		if (Math.abs(newZ - oldZ) < 0.001) {
			applyQcLightboxTransform();
			return;
		}
		if (stage) {
			var rect = stage.getBoundingClientRect();
			var ax = (typeof clientX === 'number' && isFinite(clientX)) ? (clientX - rect.left) : (rect.width / 2);
			var ay = (typeof clientY === 'number' && isFinite(clientY)) ? (clientY - rect.top) : (rect.height / 2);
			var sx = ax - rect.width / 2;
			var sy = ay - rect.height / 2;
			qcLightboxPan = {
				x: sx - (sx - qcLightboxPan.x) * (newZ / oldZ),
				y: sy - (sy - qcLightboxPan.y) * (newZ / oldZ),
			};
		}
		qcLightboxZoom = newZ;
		if (qcLightboxZoom <= 1.01) {
			qcLightboxZoom = 1;
			qcLightboxPan = { x: 0, y: 0 };
		}
		applyQcLightboxTransform();
	}

	function setQcLightboxZoom(next) {
		var pt = qcLightboxLastPointer;
		if (pt) {
			setQcLightboxZoomAt(next, pt.x, pt.y);
		} else {
			setQcLightboxZoomAt(next);
		}
	}

	function updateQcLightboxView() {
		var lb = ensureQcLightboxEl();
		if (!lb) return;
		var imgEl = lb.querySelector('.mk-wh-qc-lightbox__img');
		var capEl = lb.querySelector('.mk-wh-qc-lightbox__caption');
		var prevBtn = lb.querySelector('[data-mk-action="qc-lightbox-prev"]');
		var nextBtn = lb.querySelector('[data-mk-action="qc-lightbox-next"]');
		var total = qcLightboxImages.length;
		if (!total || !imgEl) return;
		if (qcLightboxIndex < 0) qcLightboxIndex = 0;
		if (qcLightboxIndex >= total) qcLightboxIndex = total - 1;
		var cur = qcLightboxImages[qcLightboxIndex] || {};
		resetQcLightboxZoom();
		imgEl.src = cur.url || '';
		imgEl.alt = cur.name || 'Ảnh QC';
		if (capEl) {
			capEl.textContent = (cur.name || 'Ảnh QC') + (total > 1 ? ' (' + (qcLightboxIndex + 1) + '/' + total + ')' : '');
		}
		if (prevBtn) prevBtn.disabled = total <= 1;
		if (nextBtn) nextBtn.disabled = total <= 1;
	}

	function ensureQcLightboxEl() {
		var lb = qs('#mkWhQcLightbox');
		if (lb) {
			if (!lb.querySelector('.mk-wh-qc-lightbox__zoom-group')) {
				lb.innerHTML = qcLightboxMarkup();
				lb.removeAttribute('data-mk-qc-lb-bound');
				bindQcLightboxInteractions(lb);
			} else if (lb.getAttribute('data-mk-qc-lb-bound') !== '1') {
				bindQcLightboxInteractions(lb);
			}
			return lb;
		}
		lb = document.createElement('div');
		lb.id = 'mkWhQcLightbox';
		lb.className = 'mk-wh-qc-lightbox';
		lb.setAttribute('aria-hidden', 'true');
		lb.innerHTML = qcLightboxMarkup();
		document.body.appendChild(lb);
		bindQcLightboxInteractions(lb);
		return lb;
	}

	function bindQcLightboxInteractions(lb) {
		if (!lb || lb.getAttribute('data-mk-qc-lb-bound') === '1') return;
		lb.setAttribute('data-mk-qc-lb-bound', '1');
		var stage = lb.querySelector('[data-mk-qc-lightbox-stage="1"]');
		if (!stage) return;

		stage.addEventListener('pointermove', function (e) {
			qcLightboxLastPointer = { x: e.clientX, y: e.clientY };
			if (!qcLightboxDrag || !qcLightboxDrag.active) return;
			qcLightboxPan = {
				x: qcLightboxDrag.origX + (e.clientX - qcLightboxDrag.startX),
				y: qcLightboxDrag.origY + (e.clientY - qcLightboxDrag.startY),
			};
			applyQcLightboxTransform();
		});

		stage.addEventListener('wheel', function (e) {
			if (!lb.classList.contains('is-open')) return;
			e.preventDefault();
			qcLightboxLastPointer = { x: e.clientX, y: e.clientY };
			var delta = e.deltaY > 0 ? -0.2 : 0.2;
			setQcLightboxZoomAt(qcLightboxZoom + delta, e.clientX, e.clientY);
		}, { passive: false });

		stage.addEventListener('dblclick', function (e) {
			e.preventDefault();
			qcLightboxLastPointer = { x: e.clientX, y: e.clientY };
			if (qcLightboxZoom > 1.01) {
				setQcLightboxZoomAt(1, e.clientX, e.clientY);
			} else {
				setQcLightboxZoomAt(2, e.clientX, e.clientY);
			}
		});

		stage.addEventListener('click', function (e) {
			if (qcLightboxDrag && qcLightboxDrag.moved) return;
			if (qcLightboxZoom > 1.01) return;
			e.preventDefault();
			qcLightboxLastPointer = { x: e.clientX, y: e.clientY };
			setQcLightboxZoomAt(Math.min(qcLightboxZoom + 0.5, 3), e.clientX, e.clientY);
		});

		stage.addEventListener('pointerdown', function (e) {
			if (e.button !== 0) return;
			qcLightboxLastPointer = { x: e.clientX, y: e.clientY };
			if (qcLightboxZoom <= 1.01) return;
			qcLightboxDrag = {
				active: true,
				moved: false,
				startX: e.clientX,
				startY: e.clientY,
				origX: qcLightboxPan.x,
				origY: qcLightboxPan.y,
			};
			stage.classList.add('is-dragging');
			if (stage.setPointerCapture) {
				try { stage.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
			}
		});

		var endDrag = function (e) {
			if (!qcLightboxDrag) return;
			if (e && typeof e.clientX === 'number') {
				var dx = Math.abs(e.clientX - qcLightboxDrag.startX);
				var dy = Math.abs(e.clientY - qcLightboxDrag.startY);
				if (dx > 4 || dy > 4) qcLightboxDrag.moved = true;
			}
			qcLightboxDrag.active = false;
			var moved = qcLightboxDrag.moved;
			setTimeout(function () { qcLightboxDrag = moved ? { moved: true } : null; }, 0);
			stage.classList.remove('is-dragging');
		};
		stage.addEventListener('pointerup', endDrag);
		stage.addEventListener('pointercancel', endDrag);
	}

	function openQcLightbox(images, startIndex) {
		qcLightboxImages = (images || []).filter(function (img) { return img && img.url; });
		if (!qcLightboxImages.length) return;
		qcLightboxIndex = typeof startIndex === 'number' ? startIndex : 0;
		var lb = ensureQcLightboxEl();
		if (!lb) return;
		updateQcLightboxView();
		lb.classList.add('is-open');
		lb.setAttribute('aria-hidden', 'false');
	}

	function closeQcLightbox() {
		var lb = qs('#mkWhQcLightbox');
		if (!lb) return;
		lb.classList.remove('is-open');
		lb.setAttribute('aria-hidden', 'true');
		resetQcLightboxZoom();
		var imgEl = lb.querySelector('.mk-wh-qc-lightbox__img');
		if (imgEl) imgEl.removeAttribute('src');
	}

	function resolveQcPreviewUrl(el) {
		if (!el) return '';
		if (el.getAttribute) {
			var dataUrl = el.getAttribute('data-url') || '';
			if (dataUrl) return dataUrl;
		}
		if (el.tagName === 'IMG' && el.getAttribute) {
			return el.getAttribute('src') || '';
		}
		if (el.tagName === 'A' && el.getAttribute) {
			return el.getAttribute('href') || '';
		}
		var img = el.querySelector ? el.querySelector('img') : null;
		if (img && img.getAttribute) return img.getAttribute('src') || '';
		return '';
	}

	function collectQcPreviewImagesFromContainer(container, clickedEl) {
		if (!container) return { images: [], index: 0 };
		var clickedUrl = resolveQcPreviewUrl(clickedEl);
		var attrImages = parseQcImagesAttr(container.getAttribute('data-mk-qc-images'));
		if (attrImages.length) {
			var index = 0;
			if (clickedUrl) {
				for (var i = 0; i < attrImages.length; i++) {
					if (attrImages[i].url === clickedUrl) {
						index = i;
						break;
					}
				}
			}
			return { images: attrImages, index: index };
		}
		var images = [];
		var index = 0;
		var nodes = container.querySelectorAll('[data-mk-action="qc-image-preview"], a.mk-wh-qc-timeline-thumb, a.mk-wh-qc-attach__link, .mk-wh-qc-timeline-thumb img, .mk-wh-qc-attach__item img');
		var seen = {};
		Array.prototype.forEach.call(nodes, function (el) {
			var u = resolveQcPreviewUrl(el);
			if (!u || seen[u]) return;
			seen[u] = true;
			images.push({
				url: u,
				name: (el.getAttribute && el.getAttribute('data-name')) || (el.getAttribute && el.getAttribute('alt')) || 'Ảnh QC',
			});
			if (el === clickedEl || (clickedUrl && u === clickedUrl)) index = images.length - 1;
		});
		if (!images.length && clickedUrl) {
			images = [{ url: clickedUrl, name: 'Ảnh QC' }];
			index = 0;
		}
		return { images: images, index: index };
	}

	function tryOpenQcImageFromEvent(e) {
		var t = e.target;
		if (!t || !t.closest) return false;

		var lightboxActionEl = t.closest('[data-mk-action="qc-lightbox-close"], [data-mk-action="qc-lightbox-prev"], [data-mk-action="qc-lightbox-next"], [data-mk-action="qc-lightbox-zoom-in"], [data-mk-action="qc-lightbox-zoom-out"], [data-mk-action="qc-lightbox-zoom-reset"]');
		if (lightboxActionEl) {
			e.preventDefault();
			e.stopPropagation();
			var lbAction = lightboxActionEl.getAttribute('data-mk-action');
			if (lbAction === 'qc-lightbox-close') {
				closeQcLightbox();
			} else if (lbAction === 'qc-lightbox-prev') {
				qcLightboxIndex -= 1;
				if (qcLightboxIndex < 0) qcLightboxIndex = Math.max(qcLightboxImages.length - 1, 0);
				updateQcLightboxView();
			} else if (lbAction === 'qc-lightbox-next') {
				qcLightboxIndex += 1;
				if (qcLightboxIndex >= qcLightboxImages.length) qcLightboxIndex = 0;
				updateQcLightboxView();
			} else if (lbAction === 'qc-lightbox-zoom-in') {
				setQcLightboxZoom(qcLightboxZoom + 0.25);
			} else if (lbAction === 'qc-lightbox-zoom-out') {
				setQcLightboxZoom(qcLightboxZoom - 0.25);
			} else if (lbAction === 'qc-lightbox-zoom-reset') {
				setQcLightboxZoomAt(1);
			}
			return true;
		}

		// Don't treat lightbox image clicks as "open another preview".
		if (t.closest && t.closest('#mkWhQcLightbox')) {
			return false;
		}

		var previewEl = t.closest('[data-mk-action="qc-image-preview"], .mk-wh-qc-timeline-thumb, .mk-wh-qc-attach__link, .mk-wh-qc-timeline-images a, .mk-wh-qc-attach a, .mk-wh-qc-attach__item img, .mk-wh-qc-timeline-images img');
		if (!previewEl) return false;

		var previewRoot = previewEl.closest('[data-mk-qc-images], .mk-wh-qc-attach__grid, .mk-wh-qc-timeline-images, .mk-wh-qc-attach, .mk-wh-proto-qc-result') || previewEl.parentElement;
		var pack = collectQcPreviewImagesFromContainer(previewRoot, previewEl);
		if (!pack.images.length) {
			var fallbackUrl = resolveQcPreviewUrl(previewEl);
			if (!fallbackUrl) return false;
			pack = { images: [{ url: fallbackUrl, name: 'Ảnh QC' }], index: 0 };
		}
		e.preventDefault();
		e.stopPropagation();
		if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();
		openQcLightbox(pack.images, pack.index);
		return true;
	}

	function defaultDialogFootHtml() {
		return '<button type="button" class="mk-wh-proto-mini-btn" data-mk-dialog-close="1">Đóng</button>';
	}

	function bindQcAttachmentHandlers(root) {
		if (!root) return;
		var attachRoot = root.querySelector('[data-mk-qc-receipt-id]');
		var receiptId = attachRoot ? attachRoot.getAttribute('data-mk-qc-receipt-id') : '';
		var fileInput = root.querySelector('[data-mk-qc-file-input="1"]');
		if (!fileInput || fileInput.getAttribute('data-mk-qc-file-bound') === '1') return;
		fileInput.setAttribute('data-mk-qc-file-bound', '1');
		fileInput.addEventListener('change', function () {
			if (!(S.useDb && S.useDb()) || !S.warehouseDataActions || typeof S.warehouseDataActions.uploadQcImage !== 'function') {
				showError('Tải ảnh lên cần chế độ lưu database.');
				fileInput.value = '';
				return;
			}
			var files = fileInput.files;
			if (!files || !files.length || !receiptId) return;
			var whId = getWhId();
			var role = getRole();
			var currentCount = attachRoot ? attachRoot.querySelectorAll('.mk-wh-qc-attach__item').length : 0;
			var queue = Array.prototype.slice.call(files);
			if (currentCount + queue.length > QC_MAX_IMAGES) {
				showError('Tối đa ' + QC_MAX_IMAGES + ' ảnh đính kèm.');
				fileInput.value = '';
				return;
			}
			var uploadNext = function () {
				if (!queue.length) {
					fileInput.value = '';
					return;
				}
				var file = queue.shift();
				S.warehouseDataActions.uploadQcImage(whId, receiptId, file, role)
					.then(function (res) {
						reopenReceiptDialog(whId, receiptId, res);
						uploadNext();
					})
					.fail(function (err) {
						showError((err && err.message) || 'Không upload được ảnh.');
						fileInput.value = '';
					});
			};
			uploadNext();
		});
	}

	function daysUntil(exp) {
		if (!exp) return 999999;
		try {
			return Math.round((new Date(exp).getTime() - Date.now()) / 86400000);
		} catch (e) {
			return 999999;
		}
	}

	function fmtPrice(n) {
		var v = Number(n);
		if (!isFinite(v) || v <= 0) return '—';
		return v.toLocaleString('vi-VN') + ' ₫';
	}

	function getWhId() {
		var root = qs('#mkWhDetailRoot');
		return root ? (root.getAttribute('data-wh-id') || '') : '';
	}

	function getWarehouse() {
		var id = getWhId();
		return (S.getState().warehouses || []).find(function (w) { return w.id === id; });
	}

	function getDestinationWarehouseOptions() {
		var currentId = getWhId();
		var opts = [{ value: '', label: '— Chọn kho đích —' }];
		(S.getState().warehouses || []).forEach(function (w) {
			if (!w || !w.id || w.id === currentId) return;
			if (w.status && String(w.status).toLowerCase() !== 'active') return;
			var label = decodeEntities(w.name || w.id);
			if (w.address) label += ' — ' + decodeEntities(w.address);
			opts.push({ value: String(w.id), label: label });
		});
		return opts;
	}

	function resolveWarehouseLabel(whId) {
		var w = (S.getState().warehouses || []).find(function (x) { return x && String(x.id) === String(whId); });
		return w ? decodeEntities(w.name || w.id) : String(whId || '');
	}

	/** Normalize date strings for <input type="date"> (YYYY-MM-DD). */
	function toDateInputValue(v) {
		var s = String(v || '').trim();
		if (!s || s === '—' || s === '0000-00-00') return '';
		var iso = s.match(/^(\d{4}-\d{2}-\d{2})/);
		if (iso) return iso[1];
		var dmy = s.match(/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/);
		if (dmy) {
			var dd = ('0' + dmy[1]).slice(-2);
			var mm = ('0' + dmy[2]).slice(-2);
			return dmy[3] + '-' + mm + '-' + dd;
		}
		var t = Date.parse(s);
		if (!isNaN(t)) {
			var d = new Date(t);
			var y = d.getFullYear();
			var m = ('0' + (d.getMonth() + 1)).slice(-2);
			var day = ('0' + d.getDate()).slice(-2);
			return y + '-' + m + '-' + day;
		}
		return '';
	}

	// Real CRM permissions from #mkWhDetailRoot data-* (no prototype role picker).
	function getAccess() {
		var root = qs('#mkWhDetailRoot');
		var fromState = false;
		try {
			fromState = !!(S.getState && S.getState() && S.getState().canStockFillAdmin);
		} catch (eAcc) {
			fromState = false;
		}
		return {
			canWrite: !!(root && root.getAttribute('data-can-write') === '1'),
			canQc: !!(root && root.getAttribute('data-can-qc') === '1'),
			canPrint: !!(root && root.getAttribute('data-can-print') === '1'),
			canAdmin: !!(root && root.getAttribute('data-can-admin') === '1') || fromState,
			userName: root ? String(root.getAttribute('data-user-name') || '').trim() : '',
		};
	}

	function isStockFillOpen() {
		var d = S.ensureData(getWhId());
		return !!(d && (d.stockFillOpen === 1 || d.stockFillOpen === '1' || d.stockFillOpen === true));
	}

	function canEditStockFields() {
		var a = getAccess();
		if (a.canAdmin) return true;
		return !!(a.canWrite && isStockFillOpen());
	}

	/** API/timeline role key: manager (write/QC) | viewer */
	function getRole() {
		var a = getAccess();
		if (a.canWrite || a.canQc) return 'manager';
		return 'viewer';
	}

	function setRoleUI(roleKey) {
		/* Prototype role select removed — permissions come from CRM Profile. */
	}

	/** Ops formerly done by Thủ kho — now owned by warehouse write roles. */
	function isWarehouseOps(role) {
		if (getAccess().canWrite) return true;
		return role === 'manager' || role === 'keeper' || role === 'stock';
	}

	function canPrintWarehouseDocs() {
		return getAccess().canPrint || isWarehouseOps(getRole());
	}

	function canDoQc() {
		return getAccess().canQc || getAccess().canWrite;
	}

	function roleActorName(role) {
		var name = getAccess().userName;
		if (name) return name;
		if (role === 'qc') return 'QC';
		return 'Kho';
	}

	var RECEIPT_STATUS = {
		draft: { label: 'Nháp', cls: 'mk-wh-proto-pill mk-wh-proto-pill--draft' },
		pending_qc: { label: 'Chờ QC', cls: 'mk-wh-proto-pill mk-wh-proto-pill--warn' },
		qc_passed: { label: 'QC đạt', cls: 'mk-wh-proto-pill mk-wh-proto-pill--ok' },
		qc_failed: { label: 'QC không đạt', cls: 'mk-wh-proto-pill mk-wh-proto-pill--warn' },
		approved: { label: 'Đã duyệt', cls: 'mk-wh-proto-pill mk-wh-proto-pill--ok' },
		stored: { label: 'Đã nhập kho', cls: 'mk-wh-proto-pill mk-wh-proto-pill--ok' },
	};

	var ISSUE_STATUS = {
		draft: { label: 'Nháp', cls: 'mk-wh-proto-pill mk-wh-proto-pill--draft' },
		waiting_print: { label: 'Chờ soạn', cls: 'mk-wh-proto-pill mk-wh-proto-pill--issue-wait' },
		picking: { label: 'Đang soạn', cls: 'mk-wh-proto-pill mk-wh-proto-pill--issue-pick' },
		packed: { label: 'Đã soạn', cls: 'mk-wh-proto-pill mk-wh-proto-pill--issue-packed' },
		shipped: { label: 'Đã giao', cls: 'mk-wh-proto-pill mk-wh-proto-pill--ok' },
		transfer_done: { label: 'Chuyển kho thành công', cls: 'mk-wh-proto-pill mk-wh-proto-pill--ok' },
		rejected: { label: 'Từ chối', cls: 'mk-wh-proto-pill mk-wh-proto-pill--warn' },
		cancelled: { label: 'Đã huỷ', cls: 'mk-wh-proto-pill mk-wh-proto-pill--warn' },
		// legacy aliases
		pending_approval: { label: 'Chờ soạn', cls: 'mk-wh-proto-pill mk-wh-proto-pill--issue-wait' },
		approved: { label: 'Đã soạn', cls: 'mk-wh-proto-pill mk-wh-proto-pill--issue-packed' },
	};

	/** Happy-path steps shown on status chevron (xuất). */
	var ISSUE_PATH = [
		{ key: 'waiting_print', label: 'Chờ soạn' },
		{ key: 'picking', label: 'Đang soạn' },
		{ key: 'packed', label: 'Đã soạn' },
		{ key: 'shipped', label: 'Đã giao' },
	];

	/** Happy-path steps (nhập). */
	var RECEIPT_PATH = [
		{ key: 'draft', label: 'Nháp' },
		{ key: 'pending_qc', label: 'Chờ QC' },
		{ key: 'qc_passed', label: 'QC đạt' },
		{ key: 'approved', label: 'Đã duyệt' },
		{ key: 'stored', label: 'Đã nhập kho' },
	];

	function normalizeIssuePathStatus(status) {
		var s = String(status || '');
		if (s === 'pending_approval' || s === 'draft') return 'waiting_print';
		if (s === 'approved') return 'packed';
		if (s === 'transfer_done') return 'shipped';
		return s;
	}

	function normalizeReceiptPathStatus(status) {
		var s = String(status || '');
		if (s === 'qc_failed') return 'pending_qc';
		return s;
	}

	function pathIndex(path, key) {
		for (var i = 0; i < path.length; i++) {
			if (path[i].key === key) return i;
		}
		return -1;
	}

	/**
	 * Chevron status path — click previous steps to revert (ops only).
	 */
	function renderStatusPath(opts) {
		opts = opts || {};
		var path = opts.path || [];
		var current = opts.current || '';
		var docId = opts.docId || '';
		var actionKey = opts.actionKey || '';
		var canRevert = !!opts.canRevert;
		var branchNote = opts.branchNote || '';
		var curIdx = pathIndex(path, current);
		if (curIdx < 0 && path.length) {
			curIdx = 0;
		}
		var html = '<div class="mk-wh-status-path" role="list" aria-label="Quy trình trạng thái">';
		path.forEach(function (step, idx) {
			var state = 'todo';
			if (idx < curIdx) state = 'done';
			else if (idx === curIdx) state = 'current';
			var clickable = canRevert && state === 'done';
			var cls = 'mk-wh-status-path__step mk-wh-status-path__step--' + state;
			if (clickable) cls += ' is-clickable';
			var attrs = ' role="listitem" class="' + cls + '"';
			if (clickable) {
				attrs +=
					' data-mk-action="' +
					escapeHtml(actionKey) +
					'" data-id="' +
					escapeHtml(docId) +
					'" data-target="' +
					escapeHtml(step.key) +
					'" title="Quay lại bước: ' +
					escapeHtml(step.label) +
					'"';
			}
			html +=
				'<button type="button"' +
				attrs +
				(clickable ? '' : ' disabled tabindex="-1"') +
				'>' +
				'<span class="mk-wh-status-path__label">' +
				escText(step.label) +
				'</span>' +
				'</button>';
		});
		html += '</div>';
		if (branchNote) {
			html += '<div class="mk-wh-status-path__branch">' + escText(branchNote) + '</div>';
		}
		if (canRevert && curIdx > 0) {
			html +=
				'<div class="mk-wh-status-path__hint">Ấn bước trước để quay lại (ghi vào lịch sử).</div>';
		}
		return html;
	}

	/** In phiếu xuất: mọi trạng thái đều in được (kể cả Đã soạn / Đã giao / Đã huỷ). */
	function canPrintOutboundIssue(status) {
		return true;
	}

	/** Huỷ xuất: Chờ in / Đang soạn (bắt đầu soạn) / Đã soạn — chưa giao. */
	function canCancelOutboundIssue(status) {
		var s = String(status || '');
		return (
			s === 'waiting_print' ||
			s === 'pending_approval' ||
			s === 'picking' ||
			s === 'packed' ||
			s === 'approved'
		);
	}

	var OUTBOUND_TYPES = {
		internal: {
			label: 'Xuất nội bộ',
			short: 'Xuất nội bộ',
			pillCls: 'mk-wh-proto-pill--out-internal',
			customerLabel: 'Bộ phận / mục đích',
			soLabel: 'Mã tham chiếu',
			soPlaceholder: 'IT-...',
		},
		transfer: {
			label: 'Xuất chuyển kho',
			short: 'Chuyển kho',
			pillCls: 'mk-wh-proto-pill--out-transfer',
			customerLabel: 'Kho đích',
			soLabel: 'Mã chuyển kho',
			soPlaceholder: 'TRF-...',
		},
		scrap: {
			label: 'Xuất huỷ',
			short: 'Xuất huỷ',
			pillCls: 'mk-wh-proto-pill--out-scrap',
			customerLabel: 'Khách hàng / đơn vị',
			soLabel: 'Mã phiếu / tham chiếu',
			soPlaceholder: 'SCR-...',
		},
		sale: {
			label: 'Xuất bán (từ invoice)',
			short: 'Xuất bán',
			pillCls: 'mk-wh-proto-pill--out-sale',
			customerLabel: 'Khách hàng',
			soLabel: 'Mã invoice / SO',
			soPlaceholder: 'INV-2026-...',
		},
	};

	var OUTBOUND_TYPE_PICKER = ['internal', 'transfer', 'scrap'];

	/** Loại xuất chi tiết trên phiếu xuất nội bộ (in ra cột Loại xuất). */
	var INTERNAL_EXPORT_TYPE_OPTIONS = [
		{ value: 'Xuất dùng nội bộ', label: 'Xuất dùng nội bộ', selected: true },
		{ value: 'Xuất phục vụ sự kiện, hội nghị nội bộ', label: 'Xuất phục vụ sự kiện, hội nghị nội bộ' },
		{ value: 'Xuất cho sản xuất / pha chế', label: 'Xuất cho sản xuất / pha chế' },
		{ value: 'Xuất kiểm nghiệm / mẫu', label: 'Xuất kiểm nghiệm / mẫu' },
		{ value: 'Xuất hao hụt / điều chỉnh', label: 'Xuất hao hụt / điều chỉnh' },
		{ value: 'Khác', label: 'Khác' },
	];

	function getOutboundTypeMeta(type) {
		return OUTBOUND_TYPES[type] || OUTBOUND_TYPES.internal;
	}

	function outboundTypePill(type) {
		var meta = getOutboundTypeMeta(type);
		var cls = meta.pillCls || 'mk-wh-proto-pill--out-internal';
		return '<span class="mk-wh-proto-pill ' + escapeHtml(cls) + '">' + escapeHtml(meta.short) + '</span>';
	}

	function issueStatusPill(status) {
		var st = ISSUE_STATUS[status] || ISSUE_STATUS.draft;
		return '<span class="' + escapeHtml(st.cls) + '">' + escapeHtml(st.label) + '</span>';
	}

	function findStockLot(whId, sku, lot) {
		var d = S.ensureData(whId);
		var wantSku = decodeEntities(sku || '').trim();
		var wantLot = decodeEntities(lot || '').replace(/^\s*lô\s+/i, '').trim();
		return (d.stock || []).find(function (s) {
			var sSku = decodeEntities(s.sku || '').trim();
			var sLot = decodeEntities(s.lot || '').replace(/^\s*lô\s+/i, '').trim();
			if (wantLot && sLot !== wantLot) return false;
			if (wantSku && sSku && sSku !== wantSku) return false;
			return !!(wantLot || (wantSku && sSku === wantSku));
		});
	}

	function nextId(prefix, existing) {
		var max = 0;
		(existing || []).forEach(function (x) {
			var id = String(x && (x.id || x.code) ? (x.id || x.code) : '');
			var m = new RegExp('^' + prefix + '-(\\d+)$').exec(id);
			if (m && m[1]) {
				var n = parseInt(m[1], 10);
				if (!isNaN(n) && n > max) max = n;
			}
		});
		return prefix + '-' + String(max + 1).padStart(4, '0');
	}

	function renderHeader() {
		var w = getWarehouse();
		var title = qs('#mkWhDetailTitle');
		var desc = qs('#mkWhDetailDesc');
		if (!w) {
			if (title) title.textContent = 'Không tìm thấy kho';
			if (desc) desc.textContent = 'Kho không tồn tại hoặc đã bị xóa.';
			return false;
		}
		if (title) title.textContent = decodeEntities(w.name);
		if (desc) desc.textContent = decodeEntities(w.code) + ' · ' + decodeEntities(w.address || '—') + ' · QL: ' + decodeEntities(w.manager || '—');
		return true;
	}

	function updateRoleBanner() {
		var role = getRole();
		var active = qs('.mk-wh-proto-tab.is-active');
		var tabKey = active ? active.getAttribute('data-tab') : 'inbound';
		var btn = qs('#mkWhProtoCreateBtn');
		var importBtn = qs('#mkWhProtoImportStockBtn');
		var reconcileBtn = qs('#mkWhProtoReconcileBtn');
		var sampleBtn = qs('#mkWhProtoImportStockSampleBtn');   // THÊM
		var canCreate = isWarehouseOps(role) && (tabKey === 'inbound' || tabKey === 'outbound' || tabKey === 'returns');
		var canImport = isWarehouseOps(role) && tabKey === 'stock';
		if (btn) {
			btn.classList.toggle('hide', !canCreate);
			btn.disabled = !canCreate;
			btn.textContent = tabKey === 'outbound' ? 'Tạo phiếu xuất' : (tabKey === 'returns' ? 'Tạo phiếu thu hồi' : 'Tạo phiếu nhập');
		}
		if (importBtn) {
			importBtn.classList.toggle('hide', !canImport);
			importBtn.disabled = !canImport;
		}
		if (reconcileBtn) {
			reconcileBtn.classList.toggle('hide', !canImport);
			reconcileBtn.disabled = !canImport;
		}
		if (sampleBtn) {
	sampleBtn.classList.toggle('hide', !canImport);
}
console.log('banner', { tabKey: tabKey, role: role, canWrite: getAccess().canWrite, canImport: canImport });
	}

	function updateKpis() {
		var id = getWhId();
		if (!id) return;
		var d = S.ensureData(id);
		var pendingQc = (d.receipts || []).filter(function (r) { return r.status === 'pending_qc'; }).length;
		var pendingApprove = (d.issues || []).filter(function (i) {
			return i.status === 'waiting_print' || i.status === 'pending_approval' || i.status === 'picking' || i.status === 'packed' || i.status === 'approved';
		}).length;
		var skuSet = {};
		// Count SKUs still on the stock list (including negative oversell), exclude pure zero rows.
		(d.stock || []).forEach(function (s) {
			if ((Number(s.qty) || 0) !== 0) skuSet[s.sku] = true;
		});
		var expiring = (d.stock || []).filter(function (s) {
			return (Number(s.qty) || 0) !== 0 && daysUntil(s.expiry) < ((S.expiryWarnDaysFor && S.expiryWarnDaysFor(s)) || 90);
		}).length;
		var stockoutSoon = (d.stock || []).filter(function (s) {
			return S.isStockoutSoon ? S.isStockoutSoon(s) : false;
		}).length;
		var k1 = qs('#mkWhKpiPendingQc');
		var k2 = qs('#mkWhKpiPendingApprove');
		var k3 = qs('#mkWhKpiSku');
		var k4 = qs('#mkWhKpiExpiring');
		var k5 = qs('#mkWhKpiStockout');
		if (k1) k1.textContent = String(pendingQc);
		if (k2) k2.textContent = String(pendingApprove);
		if (k3) k3.textContent = String(Object.keys(skuSet).length);
		if (k4) k4.textContent = String(expiring);
		if (k5) k5.textContent = String(stockoutSoon);
	}

	function normalizeWhTabKey(raw) {
		var k = String(raw || '').toLowerCase().replace(/^#/, '');
		if (k === 'xuatkho' || k === 'outbound' || k === 'xuat') return 'outbound';
		if (k === 'nhapkho' || k === 'inbound' || k === 'nhap') return 'inbound';
		if (k === 'tonkho' || k === 'stock' || k === 'ton') return 'stock';
		if (k === 'qc') return 'qc';
		if (k === 'returns' || k === 'return' || k === 'thuhoi' || k === 'trahang') return 'returns';
		return '';
	}

	function persistWhTab(key) {
		var tab = normalizeWhTabKey(key) || 'inbound';
		try {
			var whId = getWhId() || '';
			if (whId && window.sessionStorage) {
				sessionStorage.setItem('mk_wh_detail_tab:' + whId, tab);
			}
		} catch (e1) { /* ignore */ }
		try {
			if (!window.history || !window.history.replaceState) return;
			var url = new URL(window.location.href);
			url.searchParams.set('tab', tab);
			// Bỏ hash cũ để tránh lệch với query
			url.hash = '';
			window.history.replaceState(null, '', url.pathname + url.search + (url.hash || ''));
		} catch (e2) {
			try {
				window.location.hash = tab;
			} catch (e3) { /* ignore */ }
		}
	}

	function readPersistedWhTab() {
		try {
			var params = new URLSearchParams(window.location.search || '');
			var fromQuery = normalizeWhTabKey(params.get('tab'));
			if (fromQuery) return fromQuery;
		} catch (e1) { /* ignore */ }
		try {
			var fromHash = normalizeWhTabKey(window.location.hash || '');
			if (fromHash) return fromHash;
		} catch (e2) { /* ignore */ }
		try {
			var whId = getWhId() || '';
			if (whId && window.sessionStorage) {
				var fromStore = normalizeWhTabKey(sessionStorage.getItem('mk_wh_detail_tab:' + whId));
				if (fromStore) return fromStore;
			}
		} catch (e3) { /* ignore */ }
		return 'inbound';
	}

	function setActiveTab(key) {
		var tab = normalizeWhTabKey(key) || 'inbound';
		qsa('.mk-wh-proto-tab').forEach(function (b) {
			b.classList.toggle('is-active', b.getAttribute('data-tab') === tab);
		});
		var title = qs('#mkWhProtoStageTitle');
		if (title) {
			title.textContent =
				tab === 'qc' ? 'Hàng đợi QC' :
				tab === 'stock' ? 'Tồn kho' :
				tab === 'outbound' ? 'Danh sách phiếu xuất' :
				tab === 'returns' ? 'Thu hồi / Trả hàng' :
				'Danh sách phiếu nhập';
		}
		['#mkWhProtoPaneInbound', '#mkWhProtoPaneQc', '#mkWhProtoPaneStock', '#mkWhProtoPaneOutbound', '#mkWhProtoPaneReturns'].forEach(function (sel) {
			var el = qs(sel);
			if (!el) return;
			var map = {
				'#mkWhProtoPaneQc': 'qc',
				'#mkWhProtoPaneStock': 'stock',
				'#mkWhProtoPaneOutbound': 'outbound',
				'#mkWhProtoPaneReturns': 'returns',
				'#mkWhProtoPaneInbound': 'inbound',
			};
			el.classList.toggle('hide', map[sel] !== tab);
		});
		persistWhTab(tab);
		updateRoleBanner();
		renderAll();
	}

	function crmAppUrl(query) {
		var q = String(query || '').replace(/^\?/, '').replace(/^\/?index\.php\?/, '');
		return '/index.php?' + q;
	}

	function inboundPrintPreviewUrl(receiptId) {
		var whId = getWhId();
		return crmAppUrl(
			'module=Warehouse&action=ExportInboundPDF&warehouse=' +
			encodeURIComponent(whId || '') +
			'&record=' + encodeURIComponent(receiptId || '') +
			'&preview=1&format=html&app=INVENTORY'
		);
	}

	function inboundPrintDownloadUrl(receiptId) {
		var whId = getWhId();
		return crmAppUrl(
			'module=Warehouse&action=ExportInboundPDF&warehouse=' +
			encodeURIComponent(whId || '') +
			'&record=' + encodeURIComponent(receiptId || '') +
			'&download=1&format=pdf&app=INVENTORY'
		);
	}

	function closeInboundPrintPreview() {
		var modal = qs('#mkWhInboundPrintPreview');
		if (!modal) return;
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
		var frame = modal.querySelector('iframe');
		if (frame) frame.src = 'about:blank';
		modal.removeAttribute('data-receipt-id');
		modal.removeAttribute('data-previewed');
		document.body.classList.remove('mk-wh-inbound-print-open');
		var dl = modal.querySelector('[data-mk-print-download="1"]');
		if (dl) {
			dl.disabled = true;
			dl.setAttribute('aria-disabled', 'true');
			dl.title = 'Xem trước xong mới tải được PDF';
		}
	}

	function ensureInboundPrintPreviewModal() {
		var modal = qs('#mkWhInboundPrintPreview');
		if (modal) return modal;
		modal = document.createElement('div');
		modal.id = 'mkWhInboundPrintPreview';
		modal.className = 'mk-wh-inbound-print-preview';
		modal.setAttribute('aria-hidden', 'true');
		modal.innerHTML =
			'<div class="mk-wh-inbound-print-preview__dialog" role="dialog" aria-labelledby="mkWhInboundPrintTitle">' +
				'<div class="mk-wh-inbound-print-preview__head">' +
					'<h3 id="mkWhInboundPrintTitle">Xem trước phiếu nhập kho</h3>' +
					'<button type="button" class="mk-wh-inbound-print-preview__close" data-mk-print-close="1" aria-label="Đóng">&times;</button>' +
				'</div>' +
				'<div class="mk-wh-inbound-print-preview__body">' +
					'<div class="mk-wh-inbound-print-preview__hint">Xem trước mẫu PHIẾU NHẬP KHO (01 - VT). Tải PDF chỉ bật sau khi bản xem trước đã tải xong.</div>' +
					'<iframe class="mk-wh-inbound-print-preview__frame" title="Xem trước phiếu nhập kho" src="about:blank"></iframe>' +
				'</div>' +
				'<div class="mk-wh-inbound-print-preview__foot">' +
					'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--ghost" data-mk-print-close="1">Đóng</button>' +
					'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--primary" data-mk-print-download="1" disabled aria-disabled="true" title="Xem trước xong mới tải được PDF">' +
						'<i class="fa fa-download" aria-hidden="true"></i> Tải PDF' +
					'</button>' +
				'</div>' +
			'</div>';
		document.body.appendChild(modal);

		modal.addEventListener('click', function (e) {
			if (e.target === modal || (e.target && e.target.getAttribute && e.target.getAttribute('data-mk-print-close') === '1')) {
				e.preventDefault();
				closeInboundPrintPreview();
			}
		});
		var dlBtn = modal.querySelector('[data-mk-print-download="1"]');
		if (dlBtn) {
			dlBtn.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				if (modal.getAttribute('data-previewed') !== '1') {
					showError('Hãy xem trước phiếu trước khi tải PDF.');
					return;
				}
				var rid = modal.getAttribute('data-receipt-id') || '';
				if (!rid) return;
				var url = inboundPrintDownloadUrl(rid);
				// New tab is more reliable than hidden iframe (CSRF/frame-breaker).
				var opened = window.open(url, '_blank');
				if (!opened) {
					var a = document.createElement('a');
					a.href = url;
					a.target = '_blank';
					a.rel = 'noopener';
					document.body.appendChild(a);
					a.click();
					setTimeout(function () { a.remove(); }, 0);
				}
			});
		}
		return modal;
	}

	function openInboundPrintPreview(receiptId) {
		if (!canPrintWarehouseDocs()) {
			showError('Bạn không có quyền in phiếu nhập.');
			return;
		}
		if (!receiptId) return;
		var modal = ensureInboundPrintPreviewModal();
		var frame = modal.querySelector('iframe');
		var dl = modal.querySelector('[data-mk-print-download="1"]');
		modal.setAttribute('data-receipt-id', receiptId);
		modal.setAttribute('data-previewed', '0');
		if (dl) {
			dl.disabled = true;
			dl.setAttribute('aria-disabled', 'true');
			dl.title = 'Xem trước xong mới tải được PDF';
		}
		if (frame) {
			var markPreviewReady = function () {
				modal.setAttribute('data-previewed', '1');
				if (dl) {
					dl.disabled = false;
					dl.removeAttribute('aria-disabled');
					dl.title = 'Tải bản PDF phiếu nhập kho';
				}
			};
			frame.onload = markPreviewReady;
			// Preview only — never trigger download on open
			frame.src = inboundPrintPreviewUrl(receiptId);
			// Fallback if onload is swallowed by some browsers
			setTimeout(function () {
				if (modal.getAttribute('data-previewed') !== '1') {
					markPreviewReady();
				}
			}, 1800);
		}
		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		document.body.classList.add('mk-wh-inbound-print-open');
	}

		function outboundPrintVariantQuery(variant) {
		var v = String(variant || '').toLowerCase();
		if (v === 'noprice' || v === 'no_price' || v === 'issue') {
			return '&variant=noprice';
		}
		return '';
	}

	function outboundPrintPreviewUrl(issueId, variant) {
		var whId = getWhId();
		return crmAppUrl(
			'module=Warehouse&action=ExportOutboundPDF&warehouse=' +
			encodeURIComponent(whId || '') +
			'&record=' + encodeURIComponent(issueId || '') +
			'&preview=1&format=html&app=INVENTORY' +
			outboundPrintVariantQuery(variant)
		);
	}

	function outboundPrintDownloadUrl(issueId, variant) {
		var whId = getWhId();
		return crmAppUrl(
			'module=Warehouse&action=ExportOutboundPDF&warehouse=' +
			encodeURIComponent(whId || '') +
			'&record=' + encodeURIComponent(issueId || '') +
			'&download=1&format=pdf&app=INVENTORY' +
			outboundPrintVariantQuery(variant)
		);
	}

	function closeOutboundPrintPreview() {
		var modal = qs('#mkWhOutboundPrintPreview');
		if (!modal) return;
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
		var frame = modal.querySelector('iframe');
		if (frame) frame.src = 'about:blank';
		modal.removeAttribute('data-issue-id');
		modal.removeAttribute('data-print-variant');
		modal.removeAttribute('data-previewed');
		document.body.classList.remove('mk-wh-inbound-print-open');
		var dl = modal.querySelector('[data-mk-print-download="1"]');
		if (dl) {
			dl.disabled = true;
			dl.setAttribute('aria-disabled', 'true');
			dl.title = 'Xem trước xong mới tải được PDF';
		}
	}

	function ensureOutboundPrintPreviewModal() {
		var modal = qs('#mkWhOutboundPrintPreview');
		if (modal) return modal;
		modal = document.createElement('div');
		modal.id = 'mkWhOutboundPrintPreview';
		modal.className = 'mk-wh-inbound-print-preview';
		modal.setAttribute('aria-hidden', 'true');
		modal.innerHTML =
			'<div class="mk-wh-inbound-print-preview__dialog" role="dialog" aria-labelledby="mkWhOutboundPrintTitle">' +
				'<div class="mk-wh-inbound-print-preview__head">' +
					'<h3 id="mkWhOutboundPrintTitle">Xem trước bản in</h3>' +
					'<button type="button" class="mk-wh-inbound-print-preview__close" data-mk-print-close="1" aria-label="Đóng">&times;</button>' +
				'</div>' +
				'<div class="mk-wh-inbound-print-preview__body">' +
					'<div class="mk-wh-inbound-print-preview__hint" data-mk-print-hint="1">Xem trước bản in phiếu xuất. Có thể in trực tiếp hoặc tải PDF sau khi bản xem trước tải xong.</div>' +
					'<iframe class="mk-wh-inbound-print-preview__frame" title="Xem trước phiếu xuất" src="about:blank"></iframe>' +
				'</div>' +
				'<div class="mk-wh-inbound-print-preview__foot">' +
					'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--ghost" data-mk-print-close="1">Đóng</button>' +
					'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--outline" data-mk-print-direct="1">' +
						'<i class="fa fa-print" aria-hidden="true"></i> In ngay' +
					'</button>' +
					'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--primary" data-mk-print-download="1" disabled aria-disabled="true" title="Xem trước xong mới tải được PDF">' +
						'<i class="fa fa-download" aria-hidden="true"></i> Tải PDF' +
					'</button>' +
				'</div>' +
			'</div>';
		document.body.appendChild(modal);

		modal.addEventListener('click', function (e) {
			if (e.target === modal || (e.target && e.target.getAttribute && e.target.getAttribute('data-mk-print-close') === '1')) {
				e.preventDefault();
				closeOutboundPrintPreview();
			}
		});
		var dlBtn = modal.querySelector('[data-mk-print-download="1"]');
		if (dlBtn) {
			dlBtn.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				if (modal.getAttribute('data-previewed') !== '1') {
					showError('Hãy xem trước phiếu trước khi tải PDF.');
					return;
				}
				var iid = modal.getAttribute('data-issue-id') || '';
				if (!iid) return;
				var variant = modal.getAttribute('data-print-variant') || '';
				var url = outboundPrintDownloadUrl(iid, variant);
				var opened = window.open(url, '_blank');
				if (!opened) {
					var a = document.createElement('a');
					a.href = url;
					a.target = '_blank';
					a.rel = 'noopener';
					document.body.appendChild(a);
					a.click();
					setTimeout(function () { a.remove(); }, 0);
				}
			});
		}
		var printBtn = modal.querySelector('[data-mk-print-direct="1"]');
		if (printBtn) {
			printBtn.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var frame = modal.querySelector('iframe');
				try {
					if (frame && frame.contentWindow) {
						frame.contentWindow.focus();
						frame.contentWindow.print();
					}
				} catch (err) {
					/* ignore */
				}
			});
		}
		return modal;
	}

	function outboundPrintLabels(outboundType, variant) {
		var t = String(outboundType || 'internal');
		var v = String(variant || '').toLowerCase();
		var noPrice = (v === 'noprice' || v === 'no_price' || v === 'issue');
		if (t === 'transfer') {
			return {
				title: 'Xem trước bản in phiếu chuyển hàng',
				hint: 'Mẫu PHIẾU CHUYỂN HÀNG (xuất chuyển kho). Có thể in trực tiếp hoặc tải PDF sau khi xem trước xong.',
				readyTitle: 'Tải bản PDF phiếu chuyển hàng',
			};
		}
		if (t === 'sale') {
			if (noPrice) {
				return {
					title: 'Xem trước phiếu hóa đơn (không giá)',
					hint: 'Cùng mẫu HÓA ĐƠN BÁN HÀNG — đơn giá, thành tiền, tổng tiền hàng, chiết khấu đều = 0.',
					readyTitle: 'Tải PDF phiếu hóa đơn (không giá)',
				};
			}
			return {
				title: 'Xem trước hóa đơn bán hàng (có giá)',
				hint: 'Mẫu HÓA ĐƠN BÁN HÀNG (có đơn giá / thành tiền). Có thể in trực tiếp hoặc tải PDF sau khi xem trước xong.',
				readyTitle: 'Tải PDF hóa đơn bán hàng',
			};
		}
		if (t === 'scrap') {
			return {
				title: 'Xem trước bản in phiếu xuất kho',
				hint: 'Mẫu PHIẾU XUẤT KHO (02 - VT) dùng cho xuất huỷ. Có thể in trực tiếp hoặc tải PDF sau khi xem trước xong.',
				readyTitle: 'Tải bản PDF phiếu xuất kho',
			};
		}
		return {
			title: 'Xem trước bản in phiếu xuất nội bộ',
			hint: 'Mẫu Xuất dùng nội bộ. Có thể in trực tiếp hoặc tải PDF sau khi xem trước xong.',
			readyTitle: 'Tải bản PDF xuất dùng nội bộ',
		};
	}

	function closeOutboundPrintChooser() {
		var modal = qs('#mkWhOutboundPrintChooser');
		if (!modal) return;
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
		document.body.classList.remove('mk-wh-inbound-print-open');
	}

	function ensureOutboundPrintChooser() {
		var modal = qs('#mkWhOutboundPrintChooser');
		if (modal) return modal;
		modal = document.createElement('div');
		modal.id = 'mkWhOutboundPrintChooser';
		modal.className = 'mk-wh-outbound-print-chooser';
		modal.setAttribute('aria-hidden', 'true');
		modal.innerHTML =
			'<div class="mk-wh-outbound-print-chooser__dialog" role="dialog" aria-labelledby="mkWhOutboundPrintChooserTitle">' +
				'<div class="mk-wh-outbound-print-chooser__head">' +
					'<h3 id="mkWhOutboundPrintChooserTitle">Chọn mẫu in xuất bán</h3>' +
					'<button type="button" class="mk-wh-outbound-print-chooser__close" data-mk-print-chooser-close="1" aria-label="Đóng">&times;</button>' +
				'</div>' +
				'<div class="mk-wh-outbound-print-chooser__body">' +
					'<p class="mk-wh-outbound-print-chooser__hint">Xuất bán có 2 mẫu in. Chọn mẫu phù hợp:</p>' +
					'<button type="button" class="mk-wh-outbound-print-chooser__opt" data-mk-print-variant="price">' +
						'<strong>In hóa đơn (có giá)</strong>' +
						'<span>Hóa đơn bán hàng — hiện đơn giá và thành tiền</span>' +
					'</button>' +
					'<button type="button" class="mk-wh-outbound-print-chooser__opt" data-mk-print-variant="noprice">' +
						'<strong>In phiếu hóa đơn (không giá)</strong>' +
						'<span>Cùng mẫu hóa đơn — đơn giá / thành tiền / tổng / chiết khấu = 0</span>' +
					'</button>' +
				'</div>' +
				'<div class="mk-wh-outbound-print-chooser__foot">' +
					'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--ghost" data-mk-print-chooser-close="1">Hủy</button>' +
				'</div>' +
			'</div>';
		document.body.appendChild(modal);
		modal.addEventListener('click', function (e) {
			if (e.target === modal || (e.target && e.target.getAttribute && e.target.getAttribute('data-mk-print-chooser-close') === '1')) {
				e.preventDefault();
				closeOutboundPrintChooser();
				return;
			}
			var btn = e.target && e.target.closest ? e.target.closest('[data-mk-print-variant]') : null;
			if (!btn) return;
			e.preventDefault();
			var variant = btn.getAttribute('data-mk-print-variant') || 'price';
			var issueId = modal.getAttribute('data-issue-id') || '';
			closeOutboundPrintChooser();
			if (issueId) {
				openOutboundPrintPreview(issueId, variant === 'noprice' ? 'noprice' : 'price');
			}
		});
		return modal;
	}

	function openOutboundPrintChooser(issueId) {
		var modal = ensureOutboundPrintChooser();
		modal.setAttribute('data-issue-id', issueId || '');
		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		document.body.classList.add('mk-wh-inbound-print-open');
	}

	function openOutboundPrintPreview(issueId, printVariant) {
		if (!canPrintWarehouseDocs()) {
			showError('Bạn không có quyền in phiếu xuất.');
			return;
		}
		if (!issueId) return;
		var whId = getWhId();
		var d = whId ? S.ensureData(whId) : null;
		var issue = d && (d.issues || []).find(function (x) { return x.id === issueId; });
		if (!issue) {
			showError('Không tìm thấy phiếu xuất.');
			return;
		}
		var ot = String(issue.outboundType || 'internal');
		// Xuất bán: hỏi chọn có giá / không giá nếu chưa chọn.
		if (ot === 'sale' && (printVariant == null || printVariant === '')) {
			openOutboundPrintChooser(issueId);
			return;
		}
		var variant = String(printVariant || '');
		if (variant === 'price') variant = '';
		var labels = outboundPrintLabels(ot, variant);

		function showPreviewModal(finalIssueId) {
			var modal = ensureOutboundPrintPreviewModal();
			var frame = modal.querySelector('iframe');
			var dl = modal.querySelector('[data-mk-print-download="1"]');
			var titleEl = modal.querySelector('#mkWhOutboundPrintTitle');
			var hintEl = modal.querySelector('[data-mk-print-hint="1"]');
			if (titleEl) titleEl.textContent = labels.title;
			if (hintEl) hintEl.textContent = labels.hint;
			modal.setAttribute('data-issue-id', finalIssueId);
			modal.setAttribute('data-print-variant', variant || '');
			modal.setAttribute('data-previewed', '0');
			if (dl) {
				dl.disabled = true;
				dl.setAttribute('aria-disabled', 'true');
				dl.title = 'Xem trước xong mới tải được PDF';
			}
			if (frame) {
				var markPreviewReady = function () {
					modal.setAttribute('data-previewed', '1');
					if (dl) {
						dl.disabled = false;
						dl.removeAttribute('aria-disabled');
						dl.title = labels.readyTitle;
					}
				};
				frame.onload = markPreviewReady;
				frame.src = outboundPrintPreviewUrl(finalIssueId, variant);
				setTimeout(function () {
					if (modal.getAttribute('data-previewed') !== '1') {
						markPreviewReady();
					}
				}, 1800);
			}
			modal.classList.add('is-open');
			modal.setAttribute('aria-hidden', 'false');
			document.body.classList.add('mk-wh-inbound-print-open');
		}

		// Đồng bộ phiếu local (nội bộ/chuyển kho/huỷ) lên DB trước khi in — không đụng xuất bán.
		if (
			ot !== 'sale' &&
			S.useDb && S.useDb() &&
			S.warehouseDataActions &&
			typeof S.warehouseDataActions.saveIssue === 'function'
		) {
			S.warehouseDataActions.saveIssue(whId, issue).then(function (res) {
				var code = (res && res.code) ? res.code : issueId;
				if (code && code !== issueId && issue) {
					issue.id = code;
				}
				showPreviewModal(code || issueId);
			}).fail(function (err) {
				showError((err && err.message) || 'Không đồng bộ được phiếu xuất để in.');
			});
			return;
		}

		showPreviewModal(issueId);
	}
    function listFilterNorm(s) {
		return decodeEntities(String(s == null ? '' : s)).toLocaleLowerCase('vi');
	}
 
	function listFilterDate(iso) {
		if (!iso) return null;
		var d = new Date(iso);
		if (isNaN(d.getTime())) {
			d = new Date(String(iso).replace(' ', 'T'));
		}
		return isNaN(d.getTime()) ? null : d;
	}
 
	/** Đọc giá trị bộ lọc của một tab. prefix: 'In' hoặc 'Out'. */
	function readListFilters(prefix) {
		var val = function (suffix) {
			var el = qs('#mkWh' + prefix + suffix);
			return el ? String(el.value || '').trim() : '';
		};
		var from = val('From');
		var to = val('To');
		return {
			search: listFilterNorm(val('Search')),
			status: val('Status') || 'all',
			type: val('Type') || 'all',
			from: from ? new Date(from + 'T00:00:00') : null,
			to: to ? new Date(to + 'T23:59:59.999') : null,
		};
	}
 
	function listFilterActive(f) {
		return !!(f.search || f.status !== 'all' || f.type !== 'all' || f.from || f.to);
	}
 
	function listFilterDateOk(f, iso) {
		if (!f.from && !f.to) return true;
		var d = listFilterDate(iso);
		if (!d) return false;
		if (f.from && d < f.from) return false;
		if (f.to && d > f.to) return false;
		return true;
	}
 
	function listFilterSummary(prefix, shown, total, f) {
		var el = qs('#mkWh' + prefix + 'Summary');
		if (!el) return;
		el.textContent = listFilterActive(f)
			? ('Hiển thị ' + shown + ' / ' + total + ' phiếu')
			: '';
	}
 
	function syncListSearchClear(prefix) {
		var input = qs('#mkWh' + prefix + 'Search');
		var clear = qs('#mkWh' + prefix + 'SearchClear');
		if (!clear) return;
		if (input && String(input.value || '').trim()) {
			clear.removeAttribute('hidden');
		} else {
			clear.setAttribute('hidden', 'hidden');
		}
	}
 
	/** Điền danh sách trạng thái / loại xuất vào ô chọn (giữ lựa chọn hiện tại). */
	function fillFilterSelect(selId, options) {
		var el = qs(selId);
		if (!el) return;
		var current = el.value || 'all';
		var html = '<option value="all">Tất cả</option>' + options.map(function (o) {
			return '<option value="' + escapeHtml(o.value) + '">' + escapeHtml(o.label) + '</option>';
		}).join('');
		if (el.getAttribute('data-mk-filled') === html.length + ':' + options.length) return;
		el.innerHTML = html;
		el.setAttribute('data-mk-filled', html.length + ':' + options.length);
		el.value = options.some(function (o) { return o.value === current; }) ? current : 'all';
	}
 
	function uniqueStatusOptions(map, keys) {
		var seen = {};
		var out = [];
		keys.forEach(function (k) {
			var label = (map[k] && map[k].label) || k;
			if (seen[label]) return;
			seen[label] = true;
			out.push({ value: label, label: label });
		});
		return out;
	}
 
	function receiptStatusLabel(status) {
		return (RECEIPT_STATUS[status] && RECEIPT_STATUS[status].label) || status || '';
	}
 
	function issueStatusLabel(status) {
		var st = ISSUE_STATUS[status] || ISSUE_STATUS.draft;
		return st.label;
	}
 
	function syncListFilterOptions() {
		fillFilterSelect('#mkWhInStatus', uniqueStatusOptions(RECEIPT_STATUS, Object.keys(RECEIPT_STATUS)));
		fillFilterSelect('#mkWhOutStatus', uniqueStatusOptions(ISSUE_STATUS, Object.keys(ISSUE_STATUS)));
		fillFilterSelect('#mkWhOutType', Object.keys(OUTBOUND_TYPES).map(function (k) {
			return { value: k, label: OUTBOUND_TYPES[k].short || k };
		}));
	}
 
	function filterReceipts(rows, f) {
		return (rows || []).filter(function (r) {
			if (f.status !== 'all' && receiptStatusLabel(r.status) !== f.status) return false;
			if (!listFilterDateOk(f, r.createdAt)) return false;
			if (f.search) {
				var hay = listFilterNorm([r.id, r.supplier, r.mhCode, r.poRef].join(' '));
				if (hay.indexOf(f.search) < 0) return false;
			}
			return true;
		});
	}
 
	function filterIssues(rows, f) {
		return (rows || []).filter(function (i) {
			if (f.type !== 'all' && String(i.outboundType || 'internal') !== f.type) return false;
			if (f.status !== 'all' && issueStatusLabel(i.status) !== f.status) return false;
			if (!listFilterDateOk(f, i.createdAt)) return false;
			if (f.search) {
				var hay = listFilterNorm([i.id, i.customer, i.soRef].join(' '));
				if (hay.indexOf(f.search) < 0) return false;
			}
			return true;
		});
	}
 
	function emptyRow(cols, msg) {
		return '<tr><td colspan="' + cols + '" class="mk-wh-mgmt-empty">' + msg + '</td></tr>';
	}
 
	function renderInbounds() {
		var id = getWhId();
		var tbody = qs('#mkWhProtoInboundTbody');
		if (!id || !tbody) return;
		var d = S.ensureData(id);
		syncListFilterOptions();
		var inFilters = readListFilters('In');
		var inAll = d.receipts || [];
		var inRows = filterReceipts(inAll, inFilters);
		listFilterSummary('In', inRows.length, inAll.length, inFilters);
		tbody.innerHTML = inRows.map(function (r) {
			var st = RECEIPT_STATUS[r.status] || { label: r.status, cls: 'mk-wh-proto-pill' };
			return '<tr>' +
				'<td><strong>' + escapeHtml(r.id) + '</strong></td>' +
				'<td>' + escapeHtml(decodeEntities(r.supplier)) + '</td>' +
				'<td>' + escapeHtml(decodeEntities(r.mhCode || r.poRef || '—')) + '</td>' +
				'<td>' + escapeHtml(fmtDateTime(r.createdAt)) + '</td>' +
				'<td><span class="' + escapeHtml(st.cls) + '">' + escapeHtml(st.label) + '</span></td>' +
				'<td class="mk-wh-proto-td-right mk-wh-proto-actions">' +
					'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="inbound-detail" data-id="' + escapeHtml(r.id) + '">Mở</button>' +
					(canPrintWarehouseDocs()
						? ' <button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--print" type="button" data-mk-action="inbound-print" data-id="' + escapeHtml(r.id) + '">In</button>'
						: '') +
				'</td>' +
			'</tr>';
		}).join('') || (inAll.length && listFilterActive(inFilters)
			? emptyRow(6, 'Không có phiếu nhập nào khớp bộ lọc.')
			: '');
	}
	
	function renderQcQueue() {
		var id = getWhId();
		var tbody = qs('#mkWhProtoQcTbody');
		if (!id || !tbody) return;
		var d = S.ensureData(id);
		var rows = [];
		(d.receipts || []).filter(function (r) { return r.status === 'pending_qc'; }).forEach(function (r) {
			var it = (r.lines && r.lines[0]) || {};
			rows.push('<tr>' +
				'<td><strong>' + escapeHtml(r.id) + '</strong></td>' +
				'<td>' + escText(r.supplier) + '</td>' +
				'<td>' + escText(it.name || '—') + (formatSkuLabel(it.sku) !== '—' ? ' <span class="mk-wh-proto-muted">(' + escText(formatSkuLabel(it.sku)) + ')</span>' : '') + '</td>' +
				'<td>' + escText(it.lot || '—') + '</td>' +
				'<td>' +
					(it.mfg ? '<span class="mk-wh-proto-muted">NSX: ' + escText(it.mfg) + '</span><br/>' : '') +
					'HSD: ' + escText(it.expiry || '—') +
				'</td>' +
				'<td>' + escText(it.qty || '—') + '</td>' +
				'<td class="mk-wh-proto-td-right"><button class="mk-wh-proto-mini-btn" type="button" data-mk-action="qc-record" data-id="' + escapeHtml(r.id) + '"' +
					(!canDoQc() ? ' disabled' : '') +
				'>Ghi nhận QC</button></td>' +
			'</tr>');
		});
		tbody.innerHTML = rows.join('');
	}

	function syncStockSearchClear() {
		var searchEl = qs('#mkWhProtoStockSearch');
		var clearEl = qs('#mkWhProtoStockSearchClear');
		if (!clearEl) return;
		var q = searchEl ? String(searchEl.value || '').trim() : '';
		if (q) {
			clearEl.removeAttribute('hidden');
		} else {
			clearEl.setAttribute('hidden', 'hidden');
		}
	}

	function applyStockFilters(rows) {
		var hsdEl = qs('#mkWhProtoFilterHsd');
		var searchEl = qs('#mkWhProtoStockSearch');
		var priceEl = qs('#mkWhProtoFilterPrice');
		var dateFromEl = qs('#mkWhProtoFilterDateFrom');
		var dateToEl = qs('#mkWhProtoFilterDateTo');
		var filters = {
			hsd: hsdEl ? hsdEl.value : 'all',
			search: searchEl ? String(searchEl.value || '').trim().toLowerCase() : '',
			price: priceEl ? priceEl.value : 'all',
			dateFrom: dateFromEl ? String(dateFromEl.value || '').trim() : '',
			dateTo: dateToEl ? String(dateToEl.value || '').trim() : '',
		};
		// Keep zero and negative stock lines visible (oversell → tồn âm).
		var list = (rows || []).filter(function (s) {
			var days = daysUntil(s.expiry);
			var warnDays = (S.expiryWarnDaysFor && S.expiryWarnDaysFor(s)) || 90;
			if (filters.hsd === 'soon' && !(days >= 0 && days < warnDays)) return false;
			if (filters.hsd === 'valid' && !(days >= 0)) return false;
			if (filters.hsd === 'expired' && !(days < 0)) return false;
			if (filters.dateFrom || filters.dateTo) {
				var exp = toDateInputValue(s.expiry || '');
				if (!exp) return false;
				if (filters.dateFrom && exp < filters.dateFrom) return false;
				if (filters.dateTo && exp > filters.dateTo) return false;
			}
			if (filters.search) {
				var hay = [s.name, s.sku, s.lot, s.location].join(' ').toLowerCase();
				if (hay.indexOf(filters.search) < 0) return false;
			}
			return true;
		});
		list.sort(function (a, b) {
			if (filters.price === 'asc' || filters.price === 'desc') {
				var pa = Number(a.price) || 0;
				var pb = Number(b.price) || 0;
				if (pa !== pb) return filters.price === 'asc' ? pa - pb : pb - pa;
			}
			var an = String(a.name || '').toLocaleLowerCase('vi');
			var bn = String(b.name || '').toLocaleLowerCase('vi');
			return an.localeCompare(bn, 'vi');
		});
		return { rows: list, filters: filters };
	}

	function stockQtyClass(qty) {
		var n = Number(qty);
		if (!isFinite(n)) {
			n = 0;
		}
		if (n < 0) {
			return ' mk-wh-proto-qty--neg';
		}
		if (n > 0 && n < 50) {
			return ' mk-wh-proto-qty--low';
		}
		return '';
	}

	function formatStockQty(qty) {
		var n = Number(qty);
		if (!isFinite(n)) {
			return '0';
		}
		// Show integers without decimals; keep fraction if present.
		if (Math.abs(n - Math.round(n)) < 0.0000001) {
			return String(Math.round(n));
		}
		return String(n);
	}

	/**
	 * Ô số đối soát (Tồn đầu / Nhập / Xuất).
	 * Tồn cuối = cột tồn thực tế (qty) — không tách cột recon-after.
	 * kind: 'before' | 'in' | 'out'
	 * value = null → chưa có dữ liệu đối soát → hiện "—".
	 * Nhập/Xuất > 0: bấm để xem chi tiết phiếu (giống thẻ kho, giới hạn 10 dòng).
	 */
	function reconCell(kind, value, stockRow) {
		var col = 'mk-wh-stock-col-recon-' + kind;
		if (value === null || value === undefined || value === '') {
			return '<td class="' + col + ' mk-wh-stock-recon--none">—</td>';
		}
		var n = Number(value);
		if (!isFinite(n)) {
			return '<td class="' + col + ' mk-wh-stock-recon--none">—</td>';
		}
		var cls = col;
		if (kind === 'in') {
			cls += ' mk-wh-stock-recon--in';
		} else if (kind === 'out') {
			cls += ' mk-wh-stock-recon--out';
		}
		var txt = formatStockQty(n);
		if (kind === 'in' && n > 0) {
			txt = '+' + txt;
		}
		var clickable = (kind === 'in' || kind === 'out') && n !== 0 && stockRow;
		if (clickable) {
			cls += ' mk-wh-stock-recon--click';
			var attrs =
				' data-mk-stock-move="1"' +
				' data-mk-move-dir="' + escText(kind) + '"' +
				' data-mk-move-sku="' + escText(stockRow.sku || '') + '"' +
				' data-mk-move-name="' + escText(stockRow.name || '') + '"' +
				' data-mk-move-pid="' + escText(String(stockRow.productId || 0)) + '"' +
				' title="Xem chi tiết ' + (kind === 'in' ? 'nhập' : 'xuất') + '"';
			return '<td class="' + cls + '"' + attrs + '><button type="button" class="mk-wh-stock-recon-btn">' + escText(txt) + '</button></td>';
		}
		return '<td class="' + cls + '">' + escText(txt) + '</td>';
	}

	function renderStock() {
		var id = getWhId();
		var tbody = qs('#mkWhProtoStockTbody');
		if (!id || !tbody) return;
		var d = S.ensureData(id);
		var inStock = (d.stock || []).slice();
		var result = applyStockFilters(inStock);
		var rows = result.rows;
		var summary = qs('#mkWhProtoFilterSummary');
		if (summary) {
			if (!rows.length && inStock.length) {
				summary.textContent = 'Không có mặt hàng phù hợp bộ lọc (đang có ' + inStock.length + ' dòng tồn).';
			} else if (!inStock.length) {
				summary.textContent = 'Chưa có tồn kho.';
			} else {
				summary.textContent = 'Hiển thị ' + rows.length + ' / ' + inStock.length + ' mặt hàng';
			}
		}
		var editable = canEditStockFields();
		tbody.innerHTML = rows.map(function (s) {
			var hasExpiry = !!s.expiry;
			var days = hasExpiry ? daysUntil(s.expiry) : null;
			var warnDays = (S.expiryWarnDaysFor && S.expiryWarnDaysFor(s)) || 90;
			var expLabel = !hasExpiry ? '' : (days < 0 ? 'Quá hạn' : ('Còn ' + days + ' ngày'));
			var hsdCls = 'mk-wh-stock-col-hsd';
			if (hasExpiry) {
				hsdCls += ' mk-wh-proto-hsd' + (days < 0 ? ' mk-wh-proto-hsd--expired' : (days < warnDays ? ' mk-wh-proto-hsd--soon' : ''));
			}
			var daysNote = expLabel
				? '<span class="mk-wh-stock-days">' + escText(expLabel) + '</span>'
				: (editable && s.stockKey ? '<span class="mk-wh-stock-days">Chưa có HSD</span>' : '');
			var qtyCls = stockQtyClass(s.qty);
			var qtyTitle = (Number(s.qty) || 0) < 0
				? 'Tồn kho âm (đã xuất vượt tồn)'
				: 'Tồn cuối — tồn thực tế trên kho';
			var soLabel = S.stockoutLabel ? S.stockoutLabel(s) : 'Không đủ dữ liệu';
			var soSoon = S.isStockoutSoon ? S.isStockoutSoon(s) : false;
			var lotCell = escText(s.lot || '—');
			var expCell = '<span class="mk-wh-stock-date">' + escText(s.expiry || '—') + '</span>' + daysNote;
			var locCell = escText(s.location || '—');
			if (editable && s.stockKey) {
				var keyAttr = encodeURIComponent(s.stockKey);
				lotCell = '<input class="mk-wh-stock-fill" data-stock-fill="lot" data-stock-key="' + escText(keyAttr) + '" value="' + escText(s.lot && s.lot !== '—' ? s.lot : '') + '" placeholder="Lô" />';
				expCell = '<input class="mk-wh-stock-fill" type="date" data-stock-fill="expiry" data-stock-key="' + escText(keyAttr) + '" value="' + escText(s.expiry || '') + '" />' + daysNote;
				locCell = '<input class="mk-wh-stock-fill" data-stock-fill="location" data-stock-key="' + escText(keyAttr) + '" value="' + escText(s.location && s.location !== '—' ? s.location : '') + '" placeholder="Vị trí" />';
			}
			var nameText = escText(s.name || '');
			return '<tr' + ((Number(s.qty) || 0) < 0 ? ' class="mk-wh-proto-stock-row--neg"' : '') + '>' +
				'<td class="mk-wh-stock-col-sku"><strong>' + escText(formatSkuLabel(s.sku)) + '</strong></td>' +
				'<td class="mk-wh-stock-col-name" title="' + nameText + '">' + nameText + '</td>' +
				'<td class="mk-wh-stock-col-lot">' + lotCell + '</td>' +
				'<td class="' + hsdCls + '">' + expCell + '</td>' +
				'<td class="mk-wh-stock-col-forecast ' + (soSoon ? 'mk-wh-proto-hsd mk-wh-proto-hsd--soon' : 'mk-wh-proto-muted') + '">' + escText(soLabel) + '</td>' +
				'<td class="mk-wh-stock-col-price">' + escText(fmtPrice(s.price)) + '</td>' +
				'<td class="mk-wh-stock-col-loc">' + locCell + '</td>' +
				'<td class="mk-wh-stock-col-unit">' + escText(s.unit || '—') + '</td>' +
				reconCell('before', s.reconBefore, s) +
				reconCell('in', s.reconIn, s) +
				reconCell('out', s.reconOut, s) +
				'<td class="mk-wh-stock-col-qty' + qtyCls + '" title="' + escText(qtyTitle) + '"><strong>' + escText(formatStockQty(s.qty)) + '</strong></td>' +
			'</tr>';
		}).join('');
		if (summary && editable) {
			var hint = isStockFillOpen()
				? ' Đang mở quyền bổ sung HSD, vị trí, lô.'
				: ' CEO/Admin có thể sửa HSD, vị trí, lô.';
			summary.textContent = (summary.textContent || '') + hint;
		}
		bindStockFillInputs();
		bindStockMoveClicks();
	}
    /**
 * Đẩy bảng tồn kho đang lọc lên Google Sheet (upsert phía server theo SKU|LÔ|HSD).
 */
function pushStockToSheet() {
	var id = getWhId();
	if (!id) return;
	var d = S.ensureData(id);
	var result = applyStockFilters((d.stock || []).slice());
	var rows = result.rows || [];
	if (!rows.length) {
		showError('Không có dòng tồn nào để đẩy lên Google Sheet.');
		return;
	}
	var payload = rows.map(function (s) {
		return {
			sku: String(s.sku || ''),
			name: String(s.name || ''),
			lot: String(s.lot || ''),
			expiry: String(s.expiry || ''),
			price: Number(s.price) || 0,
			location: String(s.location || ''),
			unit: String(s.unit || ''),
			reconBefore: Number(s.reconBefore) || 0,
			reconIn: Number(s.reconIn) || 0,
			reconOut: Number(s.reconOut) || 0,
			qty: Number(s.qty) || 0,
			stockoutLabel: (S.stockoutLabel ? String(S.stockoutLabel(s) || '') : '')
		};
	});
	var btn = qs('#mkWhProtoPushSheet');
	if (btn) {
		btn.disabled = true;
		btn.classList.add('is-loading');
	}
	crmNotify('Đang đẩy ' + payload.length + ' dòng lên Google Sheet...', false);
	whApiPost({ mode: 'push_stock_sheet', whId: id, payload: JSON.stringify({ rows: payload }) })
		.then(function (r) {
			crmNotify((r && r.message) ? r.message : 'Đã đẩy lên Google Sheet.', false);
		})
		.fail(function (e) {
			showError((e && e.message) ? e.message : 'Đẩy lên Google Sheet thất bại.');
		})
		.always(function () {
			if (btn) {
				btn.disabled = false;
				btn.classList.remove('is-loading');
			}
		});
}
	function bindStockFillInputs() {
		var tbody = qs('#mkWhProtoStockTbody');
		if (!tbody || tbody.getAttribute('data-fill-bound') === '1') return;
		tbody.setAttribute('data-fill-bound', '1');
		tbody.addEventListener('change', function (e) {
			var el = e.target;
			if (!el || !el.getAttribute || !el.getAttribute('data-stock-fill')) return;
			saveStockFillFromInput(el);
		});
	}

	function bindStockMoveClicks() {
		var tbody = qs('#mkWhProtoStockTbody');
		if (!tbody || tbody.getAttribute('data-move-bound') === '1') return;
		tbody.setAttribute('data-move-bound', '1');
		tbody.addEventListener('click', function (e) {
			var t = e.target;
			if (!t) return;
			var cell = t.closest ? t.closest('[data-mk-stock-move="1"]') : null;
			if (!cell) return;
			e.preventDefault();
			openStockMoveDialog({
				direction: cell.getAttribute('data-mk-move-dir') || 'in',
				sku: cell.getAttribute('data-mk-move-sku') || '',
				name: cell.getAttribute('data-mk-move-name') || '',
				productId: parseInt(cell.getAttribute('data-mk-move-pid') || '0', 10) || 0,
			});
		});
	}

	function stockMoveDateFilters() {
		var df = qs('#mkWhProtoFilterDateFrom');
		var dt = qs('#mkWhProtoFilterDateTo');
		return {
			dateFrom: df ? String(df.value || '').trim() : '',
			dateTo: dt ? String(dt.value || '').trim() : '',
		};
	}

	function formatMoveDocDate(raw) {
		var s = String(raw || '').trim();
		if (!s) return '—';
		var m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
		if (m) return m[3] + '/' + m[2] + '/' + m[1];
		return s;
	}

	function stockMoveTypeTone(typeKey, direction) {
		var t = String(typeKey || '').toLowerCase();
		if (direction === 'in') return 'in';
		if (t === 'sale') return 'sale';
		if (t === 'transfer') return 'transfer';
		if (t === 'scrap') return 'scrap';
		if (t === 'internal') return 'internal';
		return 'out';
	}

	function renderStockMoveRows(rows, direction) {
		return (rows || []).map(function (r) {
			var qtyTxt = formatStockQty(r.qty);
			if (direction === 'in') qtyTxt = '+' + qtyTxt;
			else qtyTxt = '−' + qtyTxt;
			var codeHtml = r.url
				? ('<a class="mk-wh-stock-move__code" href="' + escText(r.url) + '" target="_blank" rel="noopener">' + escText(r.doc_code || '—') + '</a>')
				: ('<span class="mk-wh-stock-move__code">' + escText(r.doc_code || '—') + '</span>');
			var soHtml = '<span class="mk-wh-stock-move__empty">—</span>';
			if (r.so_ref) {
				soHtml = '<span class="mk-wh-stock-move__so">' + escText(r.so_ref) + '</span>';
				if (r.so_status) {
					soHtml += '<span class="mk-wh-stock-move__so-st">' + escText(r.so_status) + '</span>';
				}
			}
			var typeLabel = r.outbound_label || (direction === 'in' ? 'Nhập kho' : 'Xuất kho');
			var tone = stockMoveTypeTone(r.outbound_type, direction);
			var partner = (r.partner || '').trim();
			var partnerHtml = partner
				? ('<span class="mk-wh-stock-move__partner" title="' + escText(partner) + '">' + escText(partner) + '</span>')
				: '<span class="mk-wh-stock-move__empty">—</span>';
			return '<tr class="mk-wh-stock-move__row">' +
				'<td class="mk-wh-stock-move__td-code">' + codeHtml + '</td>' +
				'<td class="mk-wh-stock-move__td-date">' + escText(formatMoveDocDate(r.doc_date)) + '</td>' +
				'<td class="mk-wh-stock-move__td-type"><span class="mk-wh-stock-move__type mk-wh-stock-move__type--' + escText(tone) + '">' + escText(typeLabel) + '</span></td>' +
				'<td class="mk-wh-stock-move__td-qty"><span class="mk-wh-stock-move__qty mk-wh-stock-move__qty--' + (direction === 'in' ? 'in' : 'out') + '">' + escText(qtyTxt) + '</span></td>' +
				'<td class="mk-wh-stock-move__td-so">' + soHtml + '</td>' +
				'<td class="mk-wh-stock-move__td-partner">' + partnerHtml + '</td>' +
			'</tr>';
		}).join('');
	}

	var stockMoveState = null;

	function stockMoveBodyHtml(extraMsg) {
		var state = stockMoveState;
		if (!state) return '';
		var direction = state.direction;
		var dirCls = direction === 'in' ? 'is-in' : 'is-out';
		var rowsHtml = renderStockMoveRows(state.rows, direction);
		var emptyHtml = '';
		if (!rowsHtml && !state.loading) {
			emptyHtml =
				'<div class="mk-wh-stock-move__empty-state">' +
					'<div class="mk-wh-stock-move__empty-title">Không có phiếu ' + (direction === 'in' ? 'nhập' : 'xuất') + '</div>' +
					'<div class="mk-wh-stock-move__empty-hint">Chưa có chứng từ làm thay đổi tồn cho mặt hàng này.</div>' +
				'</div>';
		}
		var moreBtn = '';
		if (state.rows.length < state.total) {
			moreBtn = '<div class="mk-wh-stock-move__more">' +
				'<button type="button" class="mk-wh-proto-mini-btn mk-wh-stock-move__more-btn" data-mk-move-more="1"' +
				(state.loading ? ' disabled' : '') + '>Xem thêm · ' +
				escText(String(state.rows.length)) + '/' + escText(String(state.total)) + '</button></div>';
		}
		var summaryHtml = '';
		if (!state.loading && state.total > 0 && typeof state.sumQty === 'number') {
			summaryHtml =
				'<div class="mk-wh-stock-move__summary">' +
					'<div class="mk-wh-stock-move__stat mk-wh-stock-move__stat--qty">' +
						'<span class="mk-wh-stock-move__stat-label">Tổng SL ' + (direction === 'in' ? 'nhập' : 'xuất') + '</span>' +
						'<strong class="mk-wh-stock-move__stat-value">' + escText(formatStockQty(state.sumQty)) + '</strong>' +
					'</div>' +
					'<div class="mk-wh-stock-move__stat">' +
						'<span class="mk-wh-stock-move__stat-label">Số phiếu</span>' +
						'<strong class="mk-wh-stock-move__stat-value">' + escText(String(state.total)) + '</strong>' +
					'</div>' +
				'</div>';
		}
		var headNote = extraMsg
			? ('<div class="mk-wh-stock-move__status' + (state.loading ? ' is-loading' : '') + '">' + escText(extraMsg) + '</div>')
			: '';
		var tableHtml = rowsHtml
			? ('<div class="mk-wh-stock-move__table-wrap">' +
				'<table class="mk-wh-stock-move__table"><thead><tr>' +
				'<th>Mã phiếu</th><th>Ngày</th><th>Loại / Đi đâu</th><th class="mk-wh-stock-move__th-qty">SL</th><th>Đơn hàng (DH)</th><th>Đối tác / KH</th>' +
				'</tr></thead><tbody data-mk-move-tbody="1">' + rowsHtml + '</tbody></table></div>')
			: emptyHtml;
		return '<div class="mk-wh-stock-move ' + dirCls + '" data-mk-stock-move-ui="1">' +
			headNote + summaryHtml + tableHtml + moreBtn +
		'</div>';
	}

	function refreshStockMoveDialog(msg) {
		var state = stockMoveState;
		if (!state) return;
		var title = state.direction === 'in' ? 'Chi tiết nhập kho' : 'Chi tiết xuất kho';
		var skuLabel = formatSkuLabel(state.sku);
		var meta =
			'<div class="mk-wh-stock-move__meta">' +
				'<span class="mk-wh-stock-move__chip"><em>SKU</em> ' + escText(skuLabel) + '</span>' +
				(state.name ? ('<span class="mk-wh-stock-move__chip mk-wh-stock-move__chip--name">' + escText(state.name) + '</span>') : '') +
				'<span class="mk-wh-stock-move__chip"><em>Kho</em> ' + escText(getWhId() || '—') + '</span>' +
			'</div>';
		openDialog(title, meta, stockMoveBodyHtml(msg || (state.loading ? 'Đang tải…' : '')), defaultDialogFootHtml());
		var dialog = qs('#mkWhProtoDialog');
		if (dialog) {
			dialog.classList.add('is-stock-move');
			dialog.classList.toggle('is-stock-move-in', state.direction === 'in');
			dialog.classList.toggle('is-stock-move-out', state.direction === 'out');
		}
	}

	function loadStockMovePage(reset) {
		var state = stockMoveState;
		if (!state || state.loading) return;
		if (reset) {
			state.offset = 0;
			state.rows = [];
			state.total = 0;
		}
		state.loading = true;
		refreshStockMoveDialog('Đang tải…');
		whApiPost({
			mode: 'stock_movements',
			whId: getWhId() || '',
			sku: state.sku,
			name: state.name,
			productId: state.productId,
			direction: state.direction,
			offset: state.offset,
			limit: state.limit,
			dateFrom: state.dateFrom,
			dateTo: state.dateTo,
		}).then(function (res) {
			if (stockMoveState !== state) return;
			state.loading = false;
			var batch = (res && res.rows) ? res.rows : [];
			state.total = (res && typeof res.total === 'number') ? res.total : batch.length;
			if (res && typeof res.sum_qty === 'number') {
				state.sumQty = Number(res.sum_qty) || 0;
			}
			if (reset) state.rows = batch.slice();
			else state.rows = state.rows.concat(batch);
			state.offset = state.rows.length;
			refreshStockMoveDialog('');
		}).fail(function (err) {
			if (stockMoveState !== state) return;
			state.loading = false;
			refreshStockMoveDialog((err && err.message) ? err.message : 'Không tải được chi tiết.');
		});
	}

	function openStockMoveDialog(opts) {
		opts = opts || {};
		var dates = stockMoveDateFilters();
		stockMoveState = {
			direction: opts.direction === 'out' ? 'out' : 'in',
			sku: opts.sku || '',
			name: opts.name || '',
			productId: opts.productId || 0,
			offset: 0,
			limit: 10,
			total: 0,
			sumQty: 0,
			rows: [],
			loading: false,
			// Cột Nhập/Xuất realtime là tổng cả kỳ — popup không lọc theo HSD của tab tồn.
			dateFrom: '',
			dateTo: '',
		};
		loadStockMovePage(true);
	}

	function ensureStockMoveMoreBound() {
		var dlg = qs('#mkWhProtoDialog');
		if (!dlg || dlg.getAttribute('data-move-more-bound') === '1') return;
		dlg.setAttribute('data-move-more-bound', '1');
		dlg.addEventListener('click', function (e) {
			var btn = e.target && e.target.closest ? e.target.closest('[data-mk-move-more="1"]') : null;
			if (!btn) return;
			e.preventDefault();
			loadStockMovePage(false);
		});
	}

	function saveStockFillFromInput(el) {
		var tr = el.closest ? el.closest('tr') : null;
		if (!tr || tr.getAttribute('data-saving') === '1') return;
		var keyEl = tr.querySelector('[data-stock-key]');
		if (!keyEl) return;
		var stockKey = '';
		try {
			stockKey = decodeURIComponent(keyEl.getAttribute('data-stock-key') || '');
		} catch (eKey) {
			stockKey = keyEl.getAttribute('data-stock-key') || '';
		}
		if (!stockKey) return;
		var lotEl = tr.querySelector('[data-stock-fill="lot"]');
		var expEl = tr.querySelector('[data-stock-fill="expiry"]');
		var locEl = tr.querySelector('[data-stock-fill="location"]');
		var fields = {
			lot: lotEl ? String(lotEl.value || '').trim() : '',
			expiry: expEl ? String(expEl.value || '').trim() : '',
			location: locEl ? String(locEl.value || '').trim() : '',
		};
		tr.setAttribute('data-saving', '1');
		S.warehouseDataActions.saveStockFill(getWhId(), stockKey, fields).then(function () {
			tr.removeAttribute('data-saving');
		}).fail(function (err) {
			tr.removeAttribute('data-saving');
			showError((err && err.message) ? err.message : 'Không lưu được tồn kho');
			if (S.warehouseDataActions.refresh) {
				S.warehouseDataActions.refresh(getWhId());
			}
		});
	}

	function renderOutbound() {
		var id = getWhId();
		var tbody = qs('#mkWhProtoOutboundTbody');
		if (!id || !tbody) return;
		var d = S.ensureData(id);
		syncListFilterOptions();
		var outFilters = readListFilters('Out');
		var outAll = d.issues || [];
		var outRows = filterIssues(outAll, outFilters);
		listFilterSummary('Out', outRows.length, outAll.length, outFilters);
		tbody.innerHTML = outRows.map(function (i) {
			var st = ISSUE_STATUS[i.status] || { label: i.status, cls: 'mk-wh-proto-pill' };
			var ot = String(i.outboundType || 'internal');
			var isTransfer = ot === 'transfer';
			var isOutwardMisa = ot === 'internal' || ot === 'scrap';
			var canPushMisa = isTransfer || isOutwardMisa;
			var misaAction = isTransfer ? 'transfer-issue-misa' : 'outward-issue-misa';
			var misa = i.misa || {};
			var misaLabel = misa.label
				? ('MISA: ' + misa.label + (misa.refno ? ' · ' + misa.refno : ''))
				: 'Chưa chuyển MISA';
			var misaCls = 'mk-wh-grn-misa__chip' + (misa.state ? (' is-' + misa.state) : '');
			return '<tr>' +
				'<td><strong>' + escText(i.id) + '</strong></td>' +
				'<td>' + outboundTypePill(i.outboundType || 'internal') + '</td>' +
				'<td>' + escText(i.customer) + '</td>' +
				'<td>' + escText(i.soRef || '—') + '</td>' +
				'<td>' + escapeHtml(fmtDateTime(i.createdAt)) + '</td>' +
				'<td>' + issueStatusPill(i.status) +
					(canPushMisa
						? '<div class="' + escapeHtml(misaCls) + '" data-mk-misa-chip="' + escapeHtml(i.id) + '">' + escText(misaLabel) + '</div>'
						: '') +
				'</td>' +
				'<td class="mk-wh-proto-td-right mk-wh-proto-actions">' +
(canPushMisa
	? '<button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--misa" type="button" data-mk-action="' + misaAction + '" data-id="' + escText(i.id) + '">Gửi MISA</button> '
	: '') +
(isWarehouseOps(getRole()) && canCancelOutboundIssue(i.status)
	? '<button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--cancel" type="button" data-mk-action="outbound-cancel" data-id="' + escText(i.id) + '">Huỷ</button> '
	: '') +
'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="outbound-detail" data-id="' + escText(i.id) + '">Chi tiết</button>' +
					(canPrintWarehouseDocs() && canPrintOutboundIssue(i.status)
						? ' <button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--print" type="button" data-mk-action="outbound-print" data-id="' + escText(i.id) + '">In</button>'
						: '') +
				'</td>' +
			'</tr>';
		}).join('') || (outAll.length && listFilterActive(outFilters)
			? emptyRow(7, 'Không có phiếu xuất nào khớp bộ lọc.')
			: '');
	}
    	var RETURN_STATUS = {
		draft: { label: 'Nháp', cls: 'mk-wh-proto-pill' },
		confirmed: { label: 'Đã nhập kho', cls: 'mk-wh-proto-pill mk-wh-proto-pill--ok' },
		cancelled: { label: 'Đã hủy', cls: 'mk-wh-proto-pill mk-wh-proto-pill--danger' },
	};

	function renderReturns() {
		var id = getWhId();
		var tbody = qs('#mkWhProtoReturnsTbody');
		if (!id || !tbody) return;
		var d = S.ensureData(id);
		var rows = d.returns || [];
		tbody.innerHTML = rows.map(function (r) {
			var st = RETURN_STATUS[r.status] || { label: r.status, cls: 'mk-wh-proto-pill' };
			var kind = r.docType === 'recall' ? 'Thu hồi' : 'Trả hàng';
			var src = r.sourceType === 'franchise' ? 'NQ' : 'Khách lẻ';
			return '<tr>' +
				'<td><strong>' + escText(r.code || r.id) + '</strong></td>' +
				'<td>' + escText(kind) + '</td>' +
				'<td>' + escText(src + ' · ' + (r.sourceLabel || '—')) + '</td>' +
				'<td>' + (r.refund ? ('Có · ' + escText(fmtPrice(r.refundAmount))) : 'Không') + '</td>' +
				'<td>' + escapeHtml(fmtDateTime(r.createdAt)) + '</td>' +
				'<td><span class="' + st.cls + '">' + escText(st.label) + '</span></td>' +
				'<td class="mk-wh-proto-td-right mk-wh-proto-actions">' +
					'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="return-detail" data-id="' + escText(r.code || r.id) + '">Chi tiết</button>' +
					(isWarehouseOps(getRole()) && r.status === 'draft'
						? ' <button class="mk-wh-proto-mini-btn" type="button" data-mk-action="return-confirm" data-id="' + escText(r.code || r.id) + '">Xác nhận nhập</button>' +
						  ' <button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--cancel" type="button" data-mk-action="return-cancel" data-id="' + escText(r.code || r.id) + '">Hủy</button>'
						: '') +
					' <button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--print" type="button" data-mk-action="return-print" data-id="' + escText(r.code || r.id) + '">In</button>' +
				'</td></tr>';
		}).join('') || '<tr><td colspan="7" class="mk-wh-mgmt-empty">Chưa có phiếu thu hồi / trả hàng.</td></tr>';
	}

	function returnPrintUrl(code, preview) {
		var whId = getWhId();
		return crmAppUrl(
			'module=Warehouse&action=ExportReturnPDF&warehouse=' +
			encodeURIComponent(whId || '') +
			'&record=' + encodeURIComponent(code || '') +
			(preview ? '&preview=1&format=html' : '&download=1&format=pdf') +
			'&app=INVENTORY'
		);
	}

	function openReturnDialog(slip) {
		if (!slip) return;
		var st = RETURN_STATUS[slip.status] || { label: slip.status, cls: 'mk-wh-proto-pill' };
		var kind = slip.docType === 'recall' ? 'Thu hồi' : 'Trả hàng';
		var lines = (slip.lines || []).map(function (l, i) {
			return '<tr><td>' + (i + 1) + '</td><td>' + escText(l.name) + '</td><td>' + escText(l.sku) +
				'</td><td>' + escText(l.lot) + '</td><td>' + escText(l.expiry || '—') +
				'</td><td class="mk-wh-proto-td-right">' + escText(l.qty) + '</td></tr>';
		}).join('');
		var body = '<p><strong>' + escText(kind) + '</strong> · ' + escText(slip.sourceLabel || '') + '</p>' +
			'<p>Hoàn tiền: ' + (slip.refund ? ('Có · ' + escText(fmtPrice(slip.refundAmount))) : 'Không') + '</p>' +
			(slip.note ? '<p>Ghi chú: ' + escText(slip.note) + '</p>' : '') +
			'<table class="mk-wh-proto-table"><thead><tr><th>STT</th><th>Hàng</th><th>SKU</th><th>Lô</th><th>HSD</th><th>SL</th></tr></thead><tbody>' +
			lines + '</tbody></table>';
		var foot = '<button type="button" class="mk-wh-proto-mini-btn" data-mk-dialog-close="1">Đóng</button>' +
			(isWarehouseOps(getRole()) && slip.status === 'draft'
				? ' <button type="button" class="mk-wh-proto-mini-btn" data-mk-action="return-confirm" data-id="' + escText(slip.code || slip.id) + '">Xác nhận nhập kho</button>'
				: '') +
			' <button type="button" class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--print" data-mk-action="return-print" data-id="' + escText(slip.code || slip.id) + '">In phiếu</button>';
		openDialog(slip.code || slip.id, '<span class="' + st.cls + '">' + escText(st.label) + '</span>', body, foot);
	}

	function getReturnModalState(modal) {
		if (!modal._mkReturn) {
			modal._mkReturn = { selected: [], catalog: [] };
		}
		return modal._mkReturn;
	}

	function returnLineKey(line) {
		return [
			line.issue_code || '',
			line.product_id || 0,
			line.sku || '',
			line.lot || '',
			line.name || '',
		].join('|');
	}

	function returnLineRowHtml(line) {
		line = line || {};
		var maxQty = parseFloat(line.max_qty != null ? line.max_qty : line.qty) || 0;
		var qty = line.return_qty != null ? parseFloat(line.return_qty) : 0;
		if (isNaN(qty) || qty < 0) qty = 0;
		return '<tr data-mk-return-line="1" data-line-key="' + escText(returnLineKey(line)) + '"' +
			' data-product-id="' + escText(line.product_id || '') + '"' +
			' data-issue-code="' + escText(line.issue_code || '') + '"' +
			' data-max-qty="' + escText(maxQty) + '"' +
			' data-price="' + escText(line.price || 0) + '">' +
			'<td class="mk-wh-return-col-name"><span class="mk-wh-return-name">' + escapeHtml(line.name || '') + '</span></td>' +
			'<td class="mk-wh-return-col-sku">' + escapeHtml(line.sku || '—') + '</td>' +
			'<td class="mk-wh-return-col-lot">' + escapeHtml(line.lot || '—') + '</td>' +
			'<td class="mk-wh-return-col-issue"><code>' + escapeHtml(line.issue_code || '') + '</code></td>' +
			'<td class="mk-wh-return-col-max mk-wh-proto-td-right">' + escapeHtml(maxQty) + '</td>' +
			'<td class="mk-wh-return-col-qty mk-wh-proto-td-right"><input type="number" min="0" max="' + escText(maxQty) + '" step="0.01" data-f="qty" value="' + escText(qty) + '" /></td>' +
			'<td class="mk-wh-return-col-act">' +
				'<button type="button" class="mk-wh-proto-mini-btn" data-mk-return-take-line="1">Lấy hết</button>' +
				'<button type="button" class="mk-wh-return-remove" data-mk-return-remove-line="1" title="Không thu hồi dòng này" aria-label="Bỏ dòng">' +
					'<span aria-hidden="true">&times;</span>' +
				'</button>' +
			'</td>' +
			'</tr>';
	}

	function collectReturnQtyMap() {
		var map = {};
		qsa('#mkWhReturnLinesBody [data-mk-return-line="1"]').forEach(function (row) {
			var key = row.getAttribute('data-line-key') || '';
			var el = row.querySelector('[data-f="qty"]');
			map[key] = el ? parseFloat(el.value) || 0 : 0;
		});
		return map;
	}

	function collectReturnLines() {
		var out = [];
		qsa('#mkWhReturnLinesBody [data-mk-return-line="1"]').forEach(function (row) {
			var qtyEl = row.querySelector('[data-f="qty"]');
			var qty = qtyEl ? parseFloat(qtyEl.value) || 0 : 0;
			var maxQty = parseFloat(row.getAttribute('data-max-qty') || '0') || 0;
			if (qty > maxQty) qty = maxQty;
			var nameEl = row.querySelector('.mk-wh-return-name');
			var name = nameEl ? String(nameEl.textContent || '').trim() : '';
			if (!name || qty <= 0) return;
			out.push({
				product_id: parseInt(row.getAttribute('data-product-id') || '0', 10) || 0,
				name: name,
				sku: String(row.children[1] ? row.children[1].textContent : '').replace('—', '').trim(),
				lot: String(row.children[2] ? row.children[2].textContent : '').replace('—', '').trim(),
				expiry: '',
				qty: qty,
				price: parseFloat(row.getAttribute('data-price') || '0') || 0,
				issue_code: row.getAttribute('data-issue-code') || '',
			});
		});
		return out;
	}

	function selectedReturnIssues(modal) {
		return getReturnModalState(modal).selected.slice();
	}

	function syncReturnPartyFromSelected(selected) {
		var partyEl = qs('#mkWhReturnParty');
		if (!partyEl) return;
		var names = [];
		var seen = {};
		(selected || []).forEach(function (s) {
			var name = String((s && s.customer) || '').trim();
			if (!name) return;
			var key = name.toLowerCase();
			if (seen[key]) return;
			seen[key] = true;
			names.push(name);
		});
		partyEl.value = names.join(', ');
	}

	/** After removing product rows: drop phiếu xuất that no longer have lines; refresh names. */
	function pruneReturnSelectionByRemainingLines(modal) {
		if (!modal) return;
		var remaining = {};
		qsa('#mkWhReturnLinesBody [data-mk-return-line="1"]').forEach(function (row) {
			var code = row.getAttribute('data-issue-code') || '';
			if (code) remaining[code] = true;
		});
		var state = getReturnModalState(modal);
		state.selected = (state.selected || []).filter(function (s) {
			return !!(s && s.issueCode && remaining[s.issueCode]);
		});
		syncReturnPickedUi(modal);
	}

	function syncReturnPickedUi(modal) {
		var selected = selectedReturnIssues(modal);
		var countEl = qs('#mkWhReturnPickedCount');
		var list = qs('#mkWhReturnPickedList');
		var hid = qs('#mkWhReturnSourceLabel');
		var takeAll = qs('#mkWhReturnTakeAll');
		var hint = qs('#mkWhReturnLinesHint');
		if (countEl) countEl.textContent = String(selected.length);
		if (list) {
			list.innerHTML = selected.length
				? selected.map(function (s) {
					return '<button type="button" class="mk-wh-return-chip" data-mk-return-unpick="' + escText(s.issueCode) + '">' +
						escText(s.issueCode) + ' <span aria-hidden="true">×</span></button>';
				}).join('')
				: '<span class="mk-wh-proto-muted">Chưa chọn phiếu xuất</span>';
		}
		var labels = selected.map(function (s) { return s.issueCode; });
		if (hid) hid.value = labels.join(', ');
		var soId = 0;
		selected.forEach(function (s) {
			if (!soId && s.salesorderId) soId = s.salesorderId;
		});
		if (qs('#mkWhReturnSoId')) qs('#mkWhReturnSoId').value = soId || '';
		syncReturnPartyFromSelected(selected);
		if (takeAll) takeAll.hidden = !selected.length;
		if (hint) {
			hint.textContent = selected.length
				? 'Nhập số lượng từng dòng. Bấm × nếu không thu hồi sản phẩm đó.'
				: 'Chọn phiếu xuất bên trái, rồi nhập số lượng từng dòng. Bấm × nếu không thu hồi sản phẩm đó.';
		}
		qsa('#mkWhReturnSourceResults .mk-wh-return-source').forEach(function (btn) {
			var code = btn.getAttribute('data-issue-code') || '';
			btn.classList.toggle('is-active', selected.some(function (s) { return s.issueCode === code; }));
		});
	}

	function rebuildReturnLines(modal) {
		var selected = selectedReturnIssues(modal);
		var qtyMap = collectReturnQtyMap();
		var lines = [];
		selected.forEach(function (issue) {
			(issue.lines || []).forEach(function (line) {
				var row = {
					product_id: line.product_id,
					name: line.name,
					sku: line.sku,
					lot: line.lot,
					max_qty: line.max_qty != null ? line.max_qty : line.qty,
					price: line.price || 0,
					issue_code: line.issue_code || issue.issueCode,
					issue_id: line.issue_id || issue.issueId,
				};
				var key = returnLineKey(row);
				row.return_qty = qtyMap.hasOwnProperty(key) ? qtyMap[key] : 0;
				lines.push(row);
			});
		});
		var body = qs('#mkWhReturnLinesBody');
		if (!body) return;
		body.innerHTML = lines.length
			? lines.map(returnLineRowHtml).join('')
			: '<tr><td colspan="7" class="mk-wh-mgmt-empty">Chưa có sản phẩm — hãy chọn phiếu xuất.</td></tr>';
	}

	function toggleReturnIssue(modal, issue) {
		if (!issue || !issue.issueCode) return;
		var state = getReturnModalState(modal);
		var idx = -1;
		state.selected.forEach(function (s, i) {
			if (s.issueCode === issue.issueCode) idx = i;
		});
		if (idx >= 0) {
			state.selected.splice(idx, 1);
		} else {
			state.selected.push(issue);
		}
		syncReturnPickedUi(modal);
		rebuildReturnLines(modal);
	}

	function unpickReturnIssue(modal, code) {
		var state = getReturnModalState(modal);
		state.selected = state.selected.filter(function (s) { return s.issueCode !== code; });
		syncReturnPickedUi(modal);
		rebuildReturnLines(modal);
	}

	function closeReturnModal() {
		var modal = qs('#mkWhReturnModal');
		if (!modal) return;
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
	}

	function openReturnModal() {
		var modal = qs('#mkWhReturnModal');
		if (!modal) return;
		modal._mkReturn = { selected: [], catalog: [] };
		if (qs('#mkWhReturnSoId')) qs('#mkWhReturnSoId').value = '';
		if (qs('#mkWhReturnScId')) qs('#mkWhReturnScId').value = '';
		if (qs('#mkWhReturnSourceLabel')) qs('#mkWhReturnSourceLabel').value = '';
		if (qs('#mkWhReturnSourceQ')) qs('#mkWhReturnSourceQ').value = '';
		if (qs('#mkWhReturnNote')) qs('#mkWhReturnNote').value = '';
		if (qs('#mkWhReturnParty')) qs('#mkWhReturnParty').value = '';
		var refund = qs('#mkWhReturnRefund');
		if (refund) refund.checked = false;
		var results = qs('#mkWhReturnSourceResults');
		if (results) {
			results.innerHTML = '';
			results._sources = [];
		}
		syncReturnPickedUi(modal);
		rebuildReturnLines(modal);
		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		searchReturnIssues();
	}

	function renderReturnSources(issues) {
		var box = qs('#mkWhReturnSourceResults');
		var modal = qs('#mkWhReturnModal');
		if (!box) return;
		issues = issues || [];
		if (modal) getReturnModalState(modal).catalog = issues;
		if (!issues.length) {
			box.innerHTML = '<p class="mk-wh-mgmt-empty">Không tìm thấy phiếu xuất của kho này.</p>';
			box._sources = [];
			return;
		}
		box.innerHTML = issues.map(function (s, idx) {
			var n = (s.lines || []).length;
			return '<button type="button" class="mk-wh-return-source" data-mk-return-source="' + idx + '" data-issue-code="' + escText(s.issueCode || '') + '">' +
				'<strong>' + escText(s.issueCode || s.label) + '</strong>' +
				(s.customer ? '<span class="mk-wh-return-source__sub">' + escText(s.customer) + '</span>' : '') +
				'<span class="mk-wh-proto-muted">' + n + ' dòng</span></button>';
		}).join('');
		box._sources = issues;
		if (modal) syncReturnPickedUi(modal);
	}

	function searchReturnIssues() {
		if (!S.returnActions) return;
		var searchInput = qs('#mkWhReturnSourceQ');
		S.returnActions.searchSources(searchInput ? searchInput.value : '', getWhId()).then(function (res) {
			renderReturnSources((res && (res.issues || res.sources)) || []);
		}).fail(function (err) {
			showError((err && err.message) || 'Không tìm được phiếu xuất.');
		});
	}

	function bindReturnModal() {
		var modal = qs('#mkWhReturnModal');
		if (!modal || modal.getAttribute('data-bound') === '1') return;
		modal.setAttribute('data-bound', '1');
		modal.addEventListener('click', function (e) {
			var t = e.target;
			if (t.closest && t.closest('[data-mk-return-close="1"]')) {
				closeReturnModal();
				return;
			}
			var srcBtn = t.closest && t.closest('[data-mk-return-source]');
			if (srcBtn) {
				var idx = parseInt(srcBtn.getAttribute('data-mk-return-source'), 10);
				var sources = (qs('#mkWhReturnSourceResults') && qs('#mkWhReturnSourceResults')._sources) || [];
				toggleReturnIssue(modal, sources[idx]);
				return;
			}
			var unpick = t.closest && t.closest('[data-mk-return-unpick]');
			if (unpick) {
				unpickReturnIssue(modal, unpick.getAttribute('data-mk-return-unpick') || '');
				return;
			}
			var takeLine = t.closest && t.closest('[data-mk-return-take-line="1"]');
			if (takeLine) {
				var row = takeLine.closest('[data-mk-return-line="1"]');
				if (!row) return;
				var qtyEl = row.querySelector('[data-f="qty"]');
				if (qtyEl) qtyEl.value = row.getAttribute('data-max-qty') || '0';
				return;
			}
			var removeLine = t.closest && t.closest('[data-mk-return-remove-line="1"]');
			if (removeLine) {
				var remRow = removeLine.closest('[data-mk-return-line="1"]');
				if (remRow && remRow.parentNode) {
					remRow.parentNode.removeChild(remRow);
					pruneReturnSelectionByRemainingLines(modal);
				}
			}
		});
		var searchBtn = qs('#mkWhReturnSourceSearchBtn');
		var searchInput = qs('#mkWhReturnSourceQ');
		if (searchBtn) searchBtn.addEventListener('click', searchReturnIssues);
		if (searchInput) {
			searchInput.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					searchReturnIssues();
				}
			});
		}
		var takeAll = qs('#mkWhReturnTakeAll');
		if (takeAll) {
			takeAll.addEventListener('click', function () {
				qsa('#mkWhReturnLinesBody [data-mk-return-line="1"]').forEach(function (row) {
					var qtyEl = row.querySelector('[data-f="qty"]');
					if (qtyEl) qtyEl.value = row.getAttribute('data-max-qty') || '0';
				});
			});
		}
		var form = qs('#mkWhReturnForm');
		function submitReturnForm(e) {
			if (e) e.preventDefault();
			var whId = getWhId();
			var selected = selectedReturnIssues(modal);
			if (!selected.length) {
				showError('Chọn ít nhất một phiếu xuất.');
				return;
			}
			var lines = collectReturnLines();
			if (!lines.length) {
				showError('Chọn sản phẩm và số lượng cần trả (nhiều dòng có thể để 0).');
				return;
			}
			if (!S.returnActions) {
				showError('Chế độ lưu database chưa sẵn sàng.');
				return;
			}
			var party = qs('#mkWhReturnParty') ? String(qs('#mkWhReturnParty').value || '').trim() : '';
			var noteRaw = qs('#mkWhReturnNote') ? String(qs('#mkWhReturnNote').value || '').trim() : '';
			var noteParts = [];
			if (party) noteParts.push('Người/chỗ thu hồi: ' + party);
			if (noteRaw) noteParts.push(noteRaw);
			S.returnActions.save(whId, {
				docType: qs('#mkWhReturnDocType') ? qs('#mkWhReturnDocType').value : 'return',
				sourceType: qs('#mkWhReturnSourceType') ? qs('#mkWhReturnSourceType').value : 'retail',
				sourceLabel: qs('#mkWhReturnSourceLabel') ? qs('#mkWhReturnSourceLabel').value : '',
				salesorderId: parseInt(qs('#mkWhReturnSoId') ? qs('#mkWhReturnSoId').value : '0', 10) || 0,
				servicecontractId: parseInt(qs('#mkWhReturnScId') ? qs('#mkWhReturnScId').value : '0', 10) || 0,
				issueCodes: selected.map(function (s) { return s.issueCode; }),
				refund: !!(qs('#mkWhReturnRefund') && qs('#mkWhReturnRefund').checked),
				note: noteParts.join('\n'),
				lines: lines,
			}).then(function () {
				closeReturnModal();
				refreshWarehouseUi();
			}).fail(function (err) {
				showError((err && err.message) || 'Không lưu được phiếu.');
			});
		}
		if (form) {
			form.addEventListener('submit', submitReturnForm);
		}
		var saveBtn = qs('#mkWhReturnSave');
		if (saveBtn) {
			saveBtn.addEventListener('click', function (e) {
				e.preventDefault();
				submitReturnForm(e);
			});
		}
	}

	function syncStockFillButton() {
		var actions = qs('.mk-wh-proto-actions');
		if (!actions) return;
		var btn = qs('#mkWhStockFillBtn');
		if (!getAccess().canAdmin) {
			if (btn) btn.style.display = 'none';
			return;
		}
		if (!btn) {
			btn = document.createElement('button');
			btn.type = 'button';
			btn.id = 'mkWhStockFillBtn';
			btn.className = 'mk-wh-proto-btn mk-wh-proto-btn--history mk-wh-proto-btn--fill';
			var historyBtn = qs('#mkWhAuditHistoryBtn');
			if (historyBtn && historyBtn.parentNode === actions) {
				actions.insertBefore(btn, historyBtn);
			} else {
				actions.appendChild(btn);
			}
			btn.addEventListener('click', function () {
				var open = isStockFillOpen();
				btn.disabled = true;
				S.warehouseDataActions.setStockFill(getWhId(), !open).then(function () {
					btn.disabled = false;
					crmNotify(open ? 'Đã tắt quyền bổ sung tồn.' : 'Đã cấp quyền bổ sung HSD, vị trí và lô.', false);
				}).fail(function (err) {
					btn.disabled = false;
					showError((err && err.message) ? err.message : 'Không đổi được quyền');
				});
			});
		}
		btn.style.display = '';
		btn.textContent = isStockFillOpen() ? 'Tắt quyền bổ sung tồn' : 'Cấp quyền bổ sung tồn';
	}

	function renderAll() {
		syncStockFillButton();
		renderInbounds();
		renderQcQueue();
		renderStock();
		renderOutbound();
		renderReturns();
		updateKpis();
	}

	function refreshWarehouseUi() {
		renderAll();
		if (typeof window.requestAnimationFrame === 'function') {
			window.requestAnimationFrame(renderAll);
		} else {
			setTimeout(renderAll, 0);
		}
	}

	function reopenIssueDialog(whId, issueId, res) {
		var d = (res && res.data) ? res.data : S.ensureData(whId);
		var issue = (d.issues || []).find(function (x) { return x.id === issueId; });
		if (!issue) return;
		var dlg = issueDialog(issue);
		openDialog(dlg.title, dlg.meta, dlg.body, dlg.foot);
	}

	function reopenReceiptDialog(whId, receiptId, res) {
		var d = (res && res.data) ? res.data : S.ensureData(whId);
		var receipt = (d.receipts || []).find(function (x) { return x.id === receiptId; });
		if (!receipt) return;
		var dlg = receiptDialog(receipt);
		openDialog(dlg.title, dlg.meta, dlg.body, dlg.foot);
	}

	/* ===== Dialog (timeline) ===== */
	function openDialog(titleText, metaHtml, bodyHtml, footHtml) {
		var dialog = qs('#mkWhProtoDialog');
		var title = qs('#mkWhProtoDialogTitle');
		var meta = qs('#mkWhProtoDialogMeta');
		var body = qs('#mkWhProtoDialogBody');
		var foot = qs('#mkWhProtoDialogFoot');
		if (!dialog || !title || !meta || !body) return;
		// Chỉ popup Nhập/Xuất gắn modifier; các dialog khác reset về mặc định.
		if (!(bodyHtml && String(bodyHtml).indexOf('data-mk-stock-move-ui="1"') !== -1)) {
			dialog.classList.remove('is-stock-move', 'is-stock-move-in', 'is-stock-move-out');
		}
		title.textContent = titleText || 'Phiếu';
		meta.innerHTML = metaHtml || '';
		body.innerHTML = bodyHtml || '';
		if (foot) {
			foot.innerHTML = footHtml || defaultDialogFootHtml();
		}
		dialog.removeAttribute('data-mk-qc-note-cache');
		bindQcNoteInput(dialog);
		bindQcAttachmentHandlers(dialog);
		dialog.classList.add('is-open');
		dialog.setAttribute('aria-hidden', 'false');
		document.body.classList.add('mk-wh-dialog-open');
	}

	function closeDialog() {
		var dialog = qs('#mkWhProtoDialog');
		if (!dialog) return;
		dialog.classList.remove('is-open', 'is-stock-move', 'is-stock-move-in', 'is-stock-move-out');
		dialog.setAttribute('aria-hidden', 'true');
		document.body.classList.remove('mk-wh-dialog-open');
		closeQcLightbox();
	}

	function roleBadge(roleKey) {
		if (roleKey === 'qc') return '<span class="mk-wh-proto-tag mk-wh-proto-tag--qc">QC</span>';
		return '<span class="mk-wh-proto-tag mk-wh-proto-tag--green">Quản lý kho</span>';
	}

	function getReceiptQcInfo(r) {
		var qc = r.qc || {};
		var result = String(qc.result || '');
		var note = String(qc.note || '').trim();
		var by = String(qc.by || '').trim();
		var at = String(qc.at || '').trim();
		(r.timeline || []).forEach(function (ev) {
			if (!ev || ev.role !== 'qc') {
				return;
			}
			if (!note && ev.note) {
				note = String(ev.note || '').trim();
			}
			if (!by && ev.by) {
				by = String(ev.by || '').trim();
			}
			if (!at && ev.at) {
				at = String(ev.at || '').trim();
			}
			if (!result) {
				var action = String(ev.action || '').toLowerCase();
				if (action.indexOf('không đạt') >= 0 || action.indexOf('khong dat') >= 0) {
					result = 'fail';
				} else if (action.indexOf('đạt') >= 0 || action.indexOf('dat') >= 0) {
					result = 'pass';
				}
			}
		});
		if (!result) {
			if (r.status === 'qc_passed') result = 'pass';
			if (r.status === 'qc_failed') result = 'fail';
		}
		return { result: result, note: note, by: by, at: at, images: getQcImages(r) };
	}

	function renderQcResultPanel(qcInfo, receiptId, opts) {
		opts = opts || {};
		if (opts.hidePanel || !qcInfo || !qcInfo.result) {
			return '';
		}
		var label = qcInfo.result === 'pass' ? 'Đạt' : 'Không đạt';
		var cls = qcInfo.result === 'pass' ? 'mk-wh-proto-pill--ok' : 'mk-wh-proto-pill--warn';
		var images = qcInfo.images || [];
		var galleryHtml = (!opts.hideGallery && images.length) ? renderQcImagesGallery(receiptId || '', images, false) : '';
		return '<div class="mk-wh-proto-qc-result" style="margin-bottom:14px;padding:12px 14px;border:1px solid rgba(15,23,42,0.08);border-radius:12px;background:#f8fafc;">' +
			'<div class="mk-wh-proto-dialog-section-title" style="margin-bottom:8px;">Kết quả QC</div>' +
			'<div style="margin-bottom:8px;"><span class="mk-wh-proto-pill ' + escapeHtml(cls) + '">' + escapeHtml(label) + '</span>' +
			(images.length ? ' <span class="mk-wh-proto-muted">📷 ' + images.length + ' ảnh</span>' : '') +
			'</div>' +
			(qcInfo.note
				? ('<div class="mk-wh-proto-muted" style="margin-bottom:4px;">Ghi nhận của QC:</div>' +
					'<div class="mk-wh-proto-quote">"' + escText(qcInfo.note) + '"</div>')
				: '<div class="mk-wh-proto-muted">QC chưa ghi nhận chi tiết.</div>') +
			(galleryHtml ? '<div style="margin-top:10px;">' + galleryHtml + '</div>' : '') +
			((qcInfo.by || qcInfo.at)
				? ('<div class="mk-wh-proto-muted" style="margin-top:8px;">' +
					escText(qcInfo.by || 'QC') +
					(qcInfo.at && fmtDateTime(qcInfo.at) !== '—' ? ' · ' + escText(fmtDateTime(qcInfo.at)) : '') +
					'</div>')
				: '') +
			'</div>';
	}

	function receiptDialog(r) {
		var st = RECEIPT_STATUS[r.status] || { label: r.status, cls: 'mk-wh-proto-pill' };
		var qcInfo = getReceiptQcInfo(r);

		var timelineHtml =
			'<div class="mk-wh-proto-timeline">' +
			((r.timeline || []).map(function (ev) {
				var evImages = (ev && ev.role === 'qc' && Array.isArray(ev.images)) ? ev.images : [];
				return '<div class="mk-wh-proto-timeline-item">' +
					'<div class="mk-wh-proto-timeline-item__head">' +
						'<strong class="mk-wh-proto-timeline-item__action">' + escText(ev.action || '—') + '</strong>' +
						roleBadge(ev.role) +
						(evImages.length ? '<span class="mk-wh-proto-muted mk-wh-proto-timeline-item__photos">📷 ' + evImages.length + ' ảnh</span>' : '') +
					'</div>' +
					'<div class="mk-wh-proto-muted">' + escText((ev.by || '—') + ' · ' + fmtDateTime(ev.at)) + '</div>' +
					(ev.note ? '<div class="mk-wh-proto-quote">"' + escText(ev.note) + '"</div>' : '') +
					renderTimelineImagesBlock(evImages) +
				'</div>';
			}).join('')) +
			'</div>';

		var role = getRole();
		var qcEditable = (r.status === 'qc_passed' || r.status === 'qc_failed') && canDoQc();
		var onPath =
			r.status !== 'cancelled' &&
			(RECEIPT_PATH.some(function (s) {
				return s.key === r.status;
			}) ||
				r.status === 'qc_failed');
		var pathHtml = onPath
			? renderStatusPath({
					path: RECEIPT_PATH,
					current: normalizeReceiptPathStatus(r.status),
					docId: r.id,
					actionKey: 'receipt-revert',
					canRevert: isWarehouseOps(role) || canDoQc(),
					branchNote: r.status === 'qc_failed' ? 'Nhánh hiện tại: QC không đạt — có thể quay về Chờ QC.' : '',
				})
			: '';

		var actions = '';
		if (r.status === 'draft' && isWarehouseOps(role)) {
			actions = '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="send-qc" data-id="' + escapeHtml(r.id) + '">Gửi QC</button>' +
				'</div>';
		}
		if (r.status === 'pending_qc' && canDoQc()) {
			actions = '<div class="mk-wh-proto-dialog-section-title" style="margin-top:12px;">Ghi nhận kết quả QC</div>' +
				'<textarea class="mk-wh-proto-textarea" data-mk-qc-note="1" placeholder="Ghi chú kiểm tra (cảm quan, chứng từ, bao bì...)"></textarea>' +
				renderQcImagesGallery(r.id, getQcImages(r), true) +
				'<div class="mk-wh-proto-cta-row">' +
				'<button class="mk-wh-proto-cta mk-wh-proto-cta--pass" type="button" data-mk-action="qc-pass" data-id="' + escapeHtml(r.id) + '"><span>✔</span> Đạt</button>' +
				'<button class="mk-wh-proto-cta mk-wh-proto-cta--fail" type="button" data-mk-action="qc-fail" data-id="' + escapeHtml(r.id) + '"><span>✕</span> Không đạt</button>' +
				'</div>';
		}
		if ((r.status === 'qc_passed' || r.status === 'qc_failed') && canDoQc()) {
			actions += '<div class="mk-wh-proto-dialog-section-title" style="margin-top:12px;">Cập nhật ghi nhận QC</div>' +
				'<textarea class="mk-wh-proto-textarea" data-mk-qc-note="1" placeholder="Ghi chú kiểm tra (cảm quan, chứng từ, bao bì...)">' + escText(qcInfo.note || '') + '</textarea>' +
				renderQcImagesGallery(r.id, getQcImages(r), true);
		}
		if (r.status === 'qc_passed' && isWarehouseOps(role)) {
			actions += '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="mgr-approve" data-id="' + escapeHtml(r.id) + '">Duyệt phiếu</button>' +
				'</div>';
		}
		if (r.status === 'approved' && isWarehouseOps(role)) {
			actions += '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="store" data-id="' + escapeHtml(r.id) + '">Nhập kho</button>' +
				'</div>';
		}

		var mhRef = decodeEntities(r.mhCode || r.poRef || '');
		var misa = r.misa || {};
		var misaLabel = misa.label
			? ('MISA: ' + misa.label + (misa.refno ? ' · ' + misa.refno : ''))
			: 'Chưa chuyển MISA';
		var misaCls = 'mk-wh-grn-misa__chip' + (misa.state ? (' is-' + misa.state) : '');
		actions += '<div class="mk-wh-grn-misa" data-mk-grn-misa="1">' +
			'<div class="' + escapeHtml(misaCls) + '" data-mk-misa-chip="1">' + escText(misaLabel) + '</div>' +
			'<p class="mk-wh-grn-misa__hint">Gửi Đơn mua hàng sang MISA kèm dữ liệu phiếu MH' +
			(mhRef ? (' (' + escText(mhRef) + ')') : '') + '.</p>' +
			'<button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--misa" type="button" data-mk-action="transfer-misa" data-id="' +
			escapeHtml(r.id) + '">Chuyển qua MISA</button>' +
			'</div>';

		var footHtml = defaultDialogFootHtml();
		if (qcEditable) {
			footHtml = '<button type="button" class="mk-wh-proto-mini-btn" data-mk-dialog-close="1">Đóng</button>' +
				'<button type="button" class="mk-wh-proto-mini-btn mk-wh-qc-save-btn" data-mk-action="qc-update" data-id="' + escapeHtml(r.id) + '">Lưu ghi nhận</button>';
		}

		var linesHead = '<th>SKU</th><th class="mk-wh-col-nowr">Lô / HSD</th><th class="mk-wh-col-qty">SL giao</th><th class="mk-wh-col-qty">SL thực tế</th><th class="mk-wh-col-nowr">Vị trí</th><th class="mk-wh-col-nowr">QC</th>';
		var linesHtml2 = (r.lines || []).map(function (l) {
			var qcPill = l.qcResult === 'pass'
				? '<span class="mk-wh-proto-pill mk-wh-proto-pill--ok">Đạt</span>'
				: l.qcResult === 'fail'
					? '<span class="mk-wh-proto-pill mk-wh-proto-pill--warn">Không đạt</span>'
					: (r.status === 'pending_qc'
						? '<span class="mk-wh-proto-pill mk-wh-proto-pill--warn">Chờ QC</span>'
						: (r.status === 'qc_passed'
							? '<span class="mk-wh-proto-pill mk-wh-proto-pill--ok">Đạt</span>'
							: (r.status === 'qc_failed'
								? '<span class="mk-wh-proto-pill mk-wh-proto-pill--warn">Không đạt</span>'
								: '—')));
			var qtyOrd = l.qtyOrdered != null ? l.qtyOrdered : l.qty;
			return '<tr><td><strong>' + escText(l.name || '') + '</strong>' + (formatSkuLabel(l.sku) !== '—' ? '<div class="mk-wh-proto-muted">' + escText(formatSkuLabel(l.sku)) + '</div>' : '') + '</td>' +
				'<td class="mk-wh-col-nowr">' + escText(l.lot || '') + '<br/><span class="mk-wh-proto-muted">HSD: ' + escText(l.expiry || '—') + '</span></td>' +
				'<td class="mk-wh-col-qty">' + escText(qtyOrd) + '</td><td class="mk-wh-col-qty">' + escText(l.qty) + '</td><td class="mk-wh-col-nowr">' + escText(l.location || '—') + '</td><td class="mk-wh-col-nowr">' + qcPill + '</td></tr>';
		}).join('');

		return {
			title: 'Phiếu nhập ' + r.id,
			meta: 'NCC: ' + escText(r.supplier) + ' · MH: ' + escText(mhRef || '—'),
			foot: footHtml,
			body:
				'<div style="margin-bottom:10px;"><span class="' + escapeHtml(st.cls || 'mk-wh-proto-pill') + '">' + escapeHtml(st.label) + '</span></div>' +
				pathHtml +
				renderQcResultPanel(qcInfo, r.id, { hidePanel: qcEditable }) +
				'<div class="mk-wh-proto-dialog-grid">' +
					'<div class="mk-wh-proto-dialog-main-col">' +
						'<div class="mk-wh-proto-dialog-section-title">Chi tiết hàng hóa</div>' +
						'<div class="mk-wh-proto-dialog-table-wrap">' +
						'<table class="mk-wh-proto-dialog-table"><thead><tr>' + linesHead + '</tr></thead><tbody>' +
						linesHtml2 +
						'</tbody></table>' +
						'</div>' +
						actions +
					'</div>' +
					'<div class="mk-wh-proto-dialog-timeline-col">' +
						'<div class="mk-wh-proto-dialog-section-title">Timeline trạng thái</div>' +
						timelineHtml +
					'</div>' +
				'</div>',
		};
	}

	function issueDialog(issue) {
		var st = ISSUE_STATUS[issue.status] || { label: issue.status, cls: 'mk-wh-proto-pill' };
		var linesHtml = (issue.lines || []).map(function (l) {
			var skuTxt = formatSkuLabel(l.sku);
			return '<tr>' +
				'<td style="text-align:left;"><strong>' + escText(skuTxt) + '</strong></td>' +
				'<td><strong>' + escText(l.name) + '</strong></td>' +
				'<td class="mk-wh-col-nowr">' + escText(l.lot) + '</td>' +
				'<td class="mk-wh-col-qty">' + escText(l.qty) + '</td></tr>';
		}).join('');
		var timelineHtml =
			'<div class="mk-wh-proto-timeline">' +
			((issue.timeline || []).map(function (ev) {
				return '<div class="mk-wh-proto-timeline-item">' +
					'<div class="mk-wh-proto-timeline-item__head">' +
						'<strong class="mk-wh-proto-timeline-item__action">' + escText(ev.action || '—') + '</strong>' +
						roleBadge(ev.role) +
					'</div>' +
					'<div class="mk-wh-proto-muted">' + escText((ev.by || '—') + ' · ' + fmtDateTime(ev.at)) + '</div>' +
					(ev.note ? '<div class="mk-wh-proto-quote">"' + escText(ev.note) + '"</div>' : '') +
				'</div>';
			}).join('')) +
			'</div>';

		var role = getRole();
		var pathStatus = normalizeIssuePathStatus(issue.status);
		var onPath =
			issue.status !== 'cancelled' &&
			issue.status !== 'rejected' &&
			pathIndex(ISSUE_PATH, pathStatus) >= 0;
		var pathHtml = onPath
			? renderStatusPath({
					path: ISSUE_PATH,
					current: pathStatus,
					docId: issue.id,
					actionKey: 'issue-revert',
					canRevert: isWarehouseOps(role),
				})
			: '';

		var actions = '';
		if (issue.status === 'draft' && isWarehouseOps(role)) {
			actions = '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="issue-submit" data-id="' + escapeHtml(issue.id) + '">Chờ soạn</button>' +
				'</div>';
		}
		if ((issue.status === 'waiting_print' || issue.status === 'pending_approval') && isWarehouseOps(role)) {
			actions = '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="issue-start-pick" data-id="' + escapeHtml(issue.id) + '">Bắt đầu soạn</button>' +
				'</div>';
		}
		if (issue.status === 'picking' && isWarehouseOps(role)) {
			actions = '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="issue-finish-pick" data-id="' + escapeHtml(issue.id) + '">Hoàn tất soạn hàng</button>' +
				'</div>';
		}
		if ((issue.status === 'packed' || issue.status === 'approved') && isWarehouseOps(role)) {
			actions = '<div style="margin-top:12px;display:flex;justify-content:flex-end;gap:10px;">' +
				'<button class="mk-wh-proto-mini-btn" type="button" data-mk-action="issue-ship" data-id="' + escapeHtml(issue.id) + '">Xác nhận đã giao</button>' +
				'</div>';
		}
		// Nút gửi MISA: chuyển kho → Chứng từ chuyển kho; nội bộ/huỷ → Xuất kho.
		var issueOt = String(issue.outboundType || 'internal');
		if (issueOt === 'transfer' || issueOt === 'internal' || issueOt === 'scrap') {
			var issueMisa = issue.misa || {};
			var issueMisaLabel = issueMisa.label
				? ('MISA: ' + issueMisa.label + (issueMisa.refno ? ' · ' + issueMisa.refno : ''))
				: 'Chưa chuyển MISA';
			var issueMisaCls = 'mk-wh-grn-misa__chip' + (issueMisa.state ? (' is-' + issueMisa.state) : '');
			var issueMisaAction = issueOt === 'transfer' ? 'transfer-issue-misa' : 'outward-issue-misa';
			var issueMisaHint = issueOt === 'transfer'
				? 'Gửi phiếu chuyển kho này sang MISA (Chứng từ chuyển kho).'
				: (issueOt === 'scrap'
					? 'Gửi phiếu xuất huỷ này sang MISA thành Xuất kho (đúng kho xuất).'
					: 'Gửi phiếu xuất nội bộ này sang MISA thành Xuất kho (đúng kho xuất).');
			actions += '<div class="mk-wh-grn-misa" data-mk-grn-misa="1">' +
				'<div class="' + escapeHtml(issueMisaCls) + '" data-mk-misa-chip="' + escapeHtml(issue.id) + '">' + escText(issueMisaLabel) + '</div>' +
				'<p class="mk-wh-grn-misa__hint">' + escapeHtml(issueMisaHint) + '</p>' +
				'<button class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--misa" type="button" data-mk-action="' + issueMisaAction + '" data-id="' +
				escapeHtml(issue.id) + '">Gửi MISA</button>' +
				'</div>';
		}

		var soMeta = escText(getOutboundTypeMeta(issue.outboundType).soLabel) + ': ' + escText(issue.soRef || '—');
		if (issue.soStatus) {
			soMeta += ' · TT ĐH: ' + escText(issue.soStatus);
		}

		return {
			title: 'Phiếu xuất ' + issue.id,
			meta: outboundTypePill(issue.outboundType || 'internal') + ' · ' +
				escText(getOutboundTypeMeta(issue.outboundType).customerLabel) + ': ' + escText(issue.customer) +
				' · ' + soMeta,
			body:
				'<div style="margin-bottom:10px;"><span class="' + escapeHtml(st.cls || 'mk-wh-proto-pill') + '">' + escapeHtml(st.label) + '</span></div>' +
				pathHtml +
				(issue.salesWhNote
					? ('<div class="mk-wh-proto-sales-note" style="margin:0 0 12px;padding:10px 12px;border:1px solid #fde68a;border-radius:10px;background:#fffbeb;">' +
						'<div class="mk-wh-proto-dialog-section-title" style="margin-bottom:6px;">Lưu ý từ Sales</div>' +
						'<div style="white-space:pre-wrap;word-break:break-word;">' + escText(issue.salesWhNote) + '</div>' +
						'<div class="mk-wh-proto-muted" style="margin-top:6px;">Chỉ nội bộ Sales → kho, không in trên phiếu.</div>' +
					'</div>')
					: '') +
				(issue.printNote
					? ('<div style="margin:0 0 12px;padding:10px 12px;border:1px solid #bfdbfe;border-radius:10px;background:#eff6ff;">' +
						'<div class="mk-wh-proto-dialog-section-title" style="margin-bottom:6px;">Ghi chú đơn hàng</div>' +
						'<div style="white-space:pre-wrap;word-break:break-word;">' + escText(issue.printNote) + '</div>' +
						'<div class="mk-wh-proto-muted" style="margin-top:6px;">Ghi chú từ Báo giá / Đơn hàng — được in trên phiếu.</div>' +
					'</div>')
					: '') +
				'<div class="mk-wh-proto-dialog-grid">' +
					'<div>' +
						'<div class="mk-wh-proto-dialog-section-title">Chi tiết xuất hàng</div>' +
						'<div class="mk-wh-proto-dialog-table-wrap">' +
						'<table class="mk-wh-proto-dialog-table"><thead><tr><th style="text-align:left;">SKU</th><th>Tên hàng</th><th class="mk-wh-col-nowr">Lô</th><th class="mk-wh-col-qty">SL xuất</th></tr></thead><tbody>' +
						linesHtml +
						'</tbody></table>' +
						'</div>' +
						actions +
					'</div>' +
					'<div>' +
						'<div class="mk-wh-proto-dialog-section-title">Timeline trạng thái</div>' +
						timelineHtml +
					'</div>' +
				'</div>',
			foot: defaultDialogFootHtml() +
				(canPrintWarehouseDocs() && canPrintOutboundIssue(issue.status)
					? '<button type="button" class="mk-wh-proto-mini-btn mk-wh-proto-mini-btn--print" data-mk-action="outbound-print" data-id="' + escapeHtml(issue.id) + '">In</button>'
					: ''),
		};
	}

	function patchReceipt(id, fn) {
		var whId = getWhId();
		if (!whId) return;
		var d = S.ensureData(whId);
		var next = (d.receipts || []).map(function (r) {
			return r.id === id ? fn(Object.assign({}, r, { lines: (r.lines || []).slice(), timeline: (r.timeline || []).slice() })) : r;
		});
		S.warehouseDataActions.setReceipts(whId, next);
	}

	function patchIssue(id, fn) {
		var whId = getWhId();
		if (!whId) return;
		var d = S.ensureData(whId);
		var next = (d.issues || []).map(function (i) {
			return i.id === id ? fn(Object.assign({}, i, { lines: (i.lines || []).slice(), timeline: (i.timeline || []).slice() })) : i;
		});
		S.warehouseDataActions.setIssues(whId, next);
	}

	function addTimeline(list, action, role, note) {
		list.push({ at: S.nowISO(), by: roleActorName(role), role: role === 'qc' ? 'qc' : 'manager', action: action, note: note || undefined });
	}

	function summarizeLines(lines) {
		var rows = lines || [];
		var totalQty = 0;
		var parts = [];
		rows.forEach(function (l) {
			var qty = Number(l.passedQty != null ? l.passedQty : l.qty) || 0;
			totalQty += qty;
			var name = decodeEntities(l.name || l.sku || 'Hàng hoá');
			var lot = decodeEntities(l.lot || '');
			parts.push({
				label: name + (lot ? ' · Lô ' + lot : ''),
				qty: qty,
				sku: formatSkuLabel(l.sku),
				location: decodeEntities(l.location || ''),
			});
		});
		return {
			count: rows.length,
			totalQty: totalQty,
			parts: parts,
			text: rows.length
				? rows.length + ' dòng · SL ' + totalQty
				: 'Không có dòng hàng',
		};
	}

	function classifyAuditAction(action) {
		var a = String(action || '').toLowerCase();
		if (/huỷ|huy|cancel|từ chối|tu choi|reject/.test(a)) return 'cancel';
		if (/quay lại|revert|rollback/.test(a)) return 'update';
		if (/tạo|tao|create/.test(a)) return 'create';
		return 'update';
	}

	function collectStockFillEvents() {
		var d = S.ensureData(getWhId());
		var rows = (d && d.stockAudits) ? d.stockAudits : [];
		var labels = { expiry: 'HSD', location: 'Vị trí', lot: 'Lô', mfg: 'NSX' };
		return rows.map(function (r) {
			var field = labels[r.field] || r.field || 'Tồn';
			var oldV = r.oldValue ? r.oldValue : '—';
			var newV = r.newValue ? r.newValue : '—';
			return {
				kind: 'stock',
				docId: r.sku || '—',
				docStatus: r.name || 'Sửa tồn',
				partner: '',
				ref: '',
				at: r.at || '',
				by: r.by || '—',
				role: 'fill',
				action: 'Sửa ' + field,
				note: oldV + ' → ' + newV,
				lineSummary: (r.name || '') + ' ' + (r.sku || ''),
				lines: [],
				className: 'update',
			};
		});
	}

	function collectAuditEvents(kind) {
		if (kind === 'stock') {
			return collectStockFillEvents();
		}
		var whId = getWhId();
		if (!whId) return [];
		var d = S.ensureData(whId);
		var events = [];
		var docs = kind === 'outbound' ? d.issues || [] : d.receipts || [];
		docs.forEach(function (doc) {
			var statusMap = kind === 'outbound' ? ISSUE_STATUS : RECEIPT_STATUS;
			var st = statusMap[doc.status] || { label: doc.status || '—' };
			var lineSum = summarizeLines(doc.lines || []);
			var timeline = (doc.timeline && doc.timeline.length)
				? doc.timeline
				: [{
					at: doc.createdAt || '',
					by: doc.createdBy || '—',
					role: 'manager',
					action: kind === 'outbound' ? 'Tạo phiếu xuất' : 'Tạo phiếu nhập',
				}];
			timeline.forEach(function (ev, idx) {
				events.push({
					kind: kind,
					docId: doc.id || doc.code || '—',
					docStatus: st.label || doc.status || '—',
					partner: decodeEntities(doc.supplier || doc.customer || doc.vendor || '—'),
					ref: decodeEntities(doc.poRef || doc.soRef || doc.po || '—'),
					at: ev.at || doc.createdAt || '',
					by: ev.by || doc.createdBy || '—',
					role: ev.role || 'manager',
					action: ev.action || 'Cập nhật',
					note: ev.note || '',
					lineSummary: lineSum.text,
					lines: idx === 0 || /tạo|tao|create|soạn|soan|nhập|nhap|giao/i.test(String(ev.action || ''))
						? lineSum.parts
						: [],
					className: classifyAuditAction(ev.action),
				});
			});
		});
		events.sort(function (a, b) {
			return String(b.at || '').localeCompare(String(a.at || ''));
		});
		return events;
	}

	function ensureAuditHistoryModal() {
		var modal = qs('#mkWhAuditHistoryModal');
		if (modal) return modal;
		modal = document.createElement('div');
		modal.id = 'mkWhAuditHistoryModal';
		modal.className = 'mk-wh-audit-modal';
		modal.setAttribute('aria-hidden', 'true');
		modal.innerHTML =
			'<div class="mk-wh-audit-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mkWhAuditHistoryTitle">' +
				'<div class="mk-wh-audit-modal__head">' +
					'<div>' +
						'<h3 id="mkWhAuditHistoryTitle">Lịch sử chỉnh sửa</h3>' +
						'<p class="mk-wh-audit-modal__sub">Ai nhập, ai duyệt, ai xuất và ai sửa HSD / vị trí / lô</p>' +
					'</div>' +
					'<button type="button" class="mk-wh-audit-modal__close" data-mk-audit-close="1" aria-label="Đóng">&times;</button>' +
				'</div>' +
				'<div class="mk-wh-audit-modal__tabs" role="tablist">' +
					'<button type="button" class="mk-wh-audit-tab is-active" data-mk-audit-tab="inbound" role="tab" aria-selected="true">Nhập kho</button>' +
					'<button type="button" class="mk-wh-audit-tab" data-mk-audit-tab="outbound" role="tab" aria-selected="false">Xuất kho</button>' +
					'<button type="button" class="mk-wh-audit-tab" data-mk-audit-tab="stock" role="tab" aria-selected="false">Sửa tồn</button>' +
				'</div>' +
				'<div class="mk-wh-audit-modal__toolbar">' +
					'<input type="search" class="mk-wh-audit-modal__search" id="mkWhAuditSearch" placeholder="Tìm mã phiếu, hành động, người thao tác, hàng hoá..." />' +
					'<div class="mk-wh-audit-modal__meta" id="mkWhAuditCount">0 sự kiện</div>' +
				'</div>' +
				'<div class="mk-wh-audit-modal__body" id="mkWhAuditBody"></div>' +
			'</div>';
		document.body.appendChild(modal);
		modal.addEventListener('click', function (e) {
			var t = e.target;
			if (t === modal || (t && t.getAttribute && t.getAttribute('data-mk-audit-close') === '1')) {
				closeAuditHistoryModal();
			}
		});
		modal.querySelectorAll('[data-mk-audit-tab]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				modal.querySelectorAll('[data-mk-audit-tab]').forEach(function (b) {
					var on = b === btn;
					b.classList.toggle('is-active', on);
					b.setAttribute('aria-selected', on ? 'true' : 'false');
				});
				renderAuditHistoryList();
			});
		});
		var search = modal.querySelector('#mkWhAuditSearch');
		if (search) {
			search.addEventListener('input', function () {
				renderAuditHistoryList();
			});
		}
		return modal;
	}

	function closeAuditHistoryModal() {
		var modal = qs('#mkWhAuditHistoryModal');
		if (!modal) return;
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
		document.body.classList.remove('mk-wh-audit-open');
	}

	function renderAuditHistoryList() {
		var modal = ensureAuditHistoryModal();
		var active = modal.querySelector('.mk-wh-audit-tab.is-active');
		var kind = active ? active.getAttribute('data-mk-audit-tab') : 'inbound';
		var q = String((qs('#mkWhAuditSearch', modal) || {}).value || '').trim().toLowerCase();
		var events = collectAuditEvents(kind).filter(function (ev) {
			if (!q) return true;
			var hay = [
				ev.docId, ev.action, ev.by, ev.note, ev.partner, ev.ref, ev.docStatus, ev.lineSummary,
			].concat((ev.lines || []).map(function (l) { return l.label + ' ' + l.sku; })).join(' ').toLowerCase();
			return hay.indexOf(q) >= 0;
		});
		var countEl = qs('#mkWhAuditCount', modal);
		if (countEl) {
			var kindLabel = kind === 'outbound' ? 'Xuất kho' : (kind === 'stock' ? 'Sửa tồn' : 'Nhập kho');
			countEl.textContent = events.length + ' sự kiện · ' + kindLabel;
		}
		var body = qs('#mkWhAuditBody', modal);
		if (!body) return;
		if (!events.length) {
			body.innerHTML = '<div class="mk-wh-audit-empty">Chưa có lịch sử cho tab này' + (q ? ' (theo bộ lọc hiện tại)' : '') + '.</div>';
			return;
		}
		body.innerHTML =
			'<ul class="mk-wh-audit-list">' +
			events.map(function (ev) {
				var linesHtml = '';
				if (ev.lines && ev.lines.length) {
					linesHtml =
						'<ul class="mk-wh-audit-lines">' +
						ev.lines.map(function (l) {
							return (
								'<li><span><strong>' +
								escText(l.label) +
								'</strong>' +
								(l.sku && l.sku !== '—' ? ' <span class="mk-wh-proto-muted">(' + escText(l.sku) + ')</span>' : '') +
								(l.location ? ' · ' + escText(l.location) : '') +
								'</span><span class="mk-wh-audit-lines__qty">SL ' +
								escText(String(l.qty)) +
								'</span></li>'
							);
						}).join('') +
						'</ul>';
				}
				return (
					'<li class="mk-wh-audit-item mk-wh-audit-item--' +
					escText(ev.className) +
					'">' +
					'<span class="mk-wh-audit-item__dot" aria-hidden="true"></span>' +
					'<article class="mk-wh-audit-card">' +
					'<div class="mk-wh-audit-card__top">' +
					'<div class="mk-wh-audit-card__action">' +
					escText(ev.action) +
					'</div>' +
					'<div class="mk-wh-audit-card__time">' +
					escText(fmtDateTime(ev.at)) +
					'</div>' +
					'</div>' +
					'<div class="mk-wh-audit-card__meta">' +
					'<span class="mk-wh-audit-pill mk-wh-audit-pill--doc">' +
					escText(ev.docId) +
					'</span>' +
					'<span class="mk-wh-audit-pill">' +
					escText(ev.docStatus) +
					'</span>' +
					'<span>' +
					escText(ev.by) +
					' · ' +
					escText(roleBadgeLabel(ev.role)) +
					'</span>' +
					(ev.partner && ev.partner !== '—' ? '<span>' + escText(ev.partner) + '</span>' : '') +
					(ev.ref && ev.ref !== '—' ? '<span>Ref: ' + escText(ev.ref) + '</span>' : '') +
					'<span>' +
					escText(ev.lineSummary) +
					'</span>' +
					'</div>' +
					(ev.note
						? '<div class="mk-wh-audit-card__note">' + escText(ev.note) + '</div>'
						: '') +
					linesHtml +
					'</article></li>'
				);
			}).join('') +
			'</ul>';
	}

	function roleBadgeLabel(role) {
		if (role === 'qc') return 'QC';
		if (role === 'fill') return 'Bổ sung tồn';
		if (role === 'keeper' || role === 'stock') return 'Thủ kho';
		return 'Quản lý kho';
	}

	function openAuditHistoryModal(preferredTab) {
		var modal = ensureAuditHistoryModal();
		var tab = preferredTab === 'outbound' ? 'outbound' : (preferredTab === 'stock' ? 'stock' : 'inbound');
		modal.querySelectorAll('[data-mk-audit-tab]').forEach(function (b) {
			var on = b.getAttribute('data-mk-audit-tab') === tab;
			b.classList.toggle('is-active', on);
			b.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		var search = qs('#mkWhAuditSearch', modal);
		if (search) search.value = '';
		renderAuditHistoryList();
		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		document.body.classList.add('mk-wh-audit-open');
	}

	function formatLocationNote(lines) {
		var locations = [];
		(lines || []).forEach(function (l) {
			var loc = (l.location || '').trim();
			if (loc && locations.indexOf(loc) < 0) {
				locations.push(loc);
			}
		});
		if (!locations.length) {
			return undefined;
		}
		return 'Vị trí: ' + locations.join(', ');
	}

	function addStockFromReceiptLines(whId, lines) {
		var d = S.ensureData(whId);
		var stock = (d.stock || []).slice();
		(lines || []).forEach(function (l) {
			var passed = l.passedQty != null ? l.passedQty : l.qty;
			if (!passed || passed <= 0) return;
			var skuU = String(l.sku || '').toUpperCase();
				var isCcdc = skuU.indexOf('CCDC_') === 0;
				var isHh = skuU.indexOf('HH_') === 0;
				var normExp = function (v) { v = String(v == null ? '' : v).trim(); return (v === '—' || v === '-') ? '' : v; };
				// CCDC_: gộp theo SKU; HH_: gộp theo SKU + HSD; khác: SKU + lô như cũ.
				var idx = stock.findIndex(function (s) {
					if (s.sku !== l.sku) return false;
					if (isCcdc) return true;
					if (isHh) return normExp(s.expiry) === normExp(l.expiry);
					return s.lot === l.lot;
				});
			if (idx >= 0) {
				var patch = {
					qty: (Number(stock[idx].qty) || 0) + passed,
					expiry: stock[idx].expiry || l.expiry,
					mfg: stock[idx].mfg || l.mfg || '',
					name: stock[idx].name || l.name,
				};
				if ((l.location || '').trim()) {
					patch.location = l.location.trim();
				}
				stock[idx] = Object.assign({}, stock[idx], patch);
			} else {
				stock.push({
					sku: l.sku,
					name: l.name,
					lot: l.lot,
					mfg: l.mfg || '',
					expiry: l.expiry || '—',
					qty: passed,
					location: (l.location || '').trim() || '—',
					price: l.price || 0,
				});
			}
		});
		S.warehouseDataActions.setStock(whId, stock);
	}

	function deductStockFromIssueLines(whId, lines) {
		var d = S.ensureData(whId);
		var stock = (d.stock || []).slice();
		(lines || []).forEach(function (l) {
			var qtyLeft = Number(l.qty) || 0;
			if (qtyLeft <= 0) return;
			var lot = String(l.lot || '');
			var sku = String(l.sku || '');
			var name = String(l.name || '');
			var candidates = stock.map(function (s, idx) { return { s: s, idx: idx }; }).filter(function (row) {
				if (sku && lot) return row.s.sku === sku && row.s.lot === lot;
				if (sku) return row.s.sku === sku;
				if (name) return String(row.s.name || '') === name;
				return false;
			});
			if (!candidates.length) {
				// Oversell with no existing row: create negative stock line (keep product visible).
				stock.push({
					sku: sku || 'UNK',
					name: name || sku || '—',
					lot: lot || '—',
					qty: -qtyLeft,
					expiry: l.expiry || '—',
					mfg: l.mfg || '',
					price: l.price || 0,
					location: l.location || '',
				});
				return;
			}
			// Deduct across lots; allow last lot to go negative so product stays listed.
			candidates.forEach(function (row, i) {
				if (qtyLeft <= 0) return;
				var avail = Number(row.s.qty) || 0;
				var isLast = i === candidates.length - 1;
				var deduct = isLast ? qtyLeft : Math.min(Math.max(avail, 0), qtyLeft);
				if (!isLast && deduct <= 0) return;
				stock[row.idx] = Object.assign({}, stock[row.idx], { qty: avail - deduct });
				qtyLeft -= deduct;
			});
		});
		S.warehouseDataActions.setStock(whId, stock);
	}

	/* ===== Create receipt/issue modal (Prototype UI) ===== */
	function closeModal() {
		var modal = qs('#mkWhProtoModal');
		if (!modal) return;
		qsa('[data-mk-line-product="1"], [name="lotKey"]', modal).forEach(destroyProductSelect2);
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
	}

	function creditStockToWarehouse(whId, lines) {
		if (!whId) return;
		var d = S.ensureData(whId);
		var stock = (d.stock || []).slice();
		(lines || []).forEach(function (l) {
			var qtyAdd = Number(l.qty) || 0;
			if (qtyAdd <= 0) return;
			var idx = stock.findIndex(function (s) {
				return String(s.sku || '') === String(l.sku || '') && String(s.lot || '') === String(l.lot || '');
			});
			if (idx >= 0) {
				stock[idx] = Object.assign({}, stock[idx], {
					qty: (Number(stock[idx].qty) || 0) + qtyAdd,
					name: stock[idx].name || l.name,
					expiry: stock[idx].expiry || l.expiry || '—',
					mfg: stock[idx].mfg || l.mfg || '',
					price: stock[idx].price || l.price || 0,
				});
			} else {
				stock.push({
					sku: l.sku,
					name: l.name,
					lot: l.lot,
					mfg: l.mfg || '',
					expiry: l.expiry || '—',
					qty: qtyAdd,
					location: 'NEW',
					price: Number(l.price) || 0,
				});
			}
		});
		S.warehouseDataActions.setStock(whId, stock);
	}

	function modalSchema(tabKey, outboundType) {
		if (tabKey === 'outbound-type') {
			return {
				tabKey: 'outbound-type',
				title: 'Tạo phiếu xuất kho',
				submitLabel: 'Tiếp theo',
				fields: [
					{ type: 'hint', full: true, text: 'Chọn loại xuất kho. Bước tiếp theo bạn điền chi tiết phiếu xuất.' },
					{
						name: 'outboundType',
						label: 'Xuất kho loại nào?',
						type: 'select',
						required: true,
						full: true,
						options: OUTBOUND_TYPE_PICKER.map(function (key, idx) {
							return { value: key, label: OUTBOUND_TYPES[key].label, selected: idx === 0 };
						}),
					},
				],
			};
		}
		if (tabKey === 'inbound') {
			return {
				tabKey: 'inbound',
				title: 'Tạo phiếu nhập kho',
				submitLabel: 'Tạo phiếu',
				subtitle: 'Chọn NCC → gợi ý mã MH đang thực hiện — SL giao từ đơn mua, SL thực tế khi nhận.',
				fields: [
					{ name: 'supplier', label: 'Nhà cung cấp', required: true, placeholder: 'Gõ tên NCC để gợi ý…', hint: 'Chọn NCC trước — rồi chọn mã MH bên cạnh', suggest: 'vendor' },
					{ name: 'mh', label: 'Mã MH', required: true, placeholder: 'Chọn / gõ mã MH…', hint: 'Chỉ hiện MH đang thực hiện của NCC (ẩn đã hoàn thành)', suggest: 'mh' },
					{ type: 'lines', label: 'Danh sách hàng nhập', full: true },
				],
			};
		}
		var outMeta = getOutboundTypeMeta(outboundType || 'internal');
		var customerField = (outboundType === 'transfer')
			? {
				name: 'customer',
				label: outMeta.customerLabel,
				required: true,
				type: 'select',
				options: getDestinationWarehouseOptions(),
			}
			: { name: 'customer', label: outMeta.customerLabel, required: true, placeholder: '' };
		var fields = [
			customerField,
			{ name: 'so', label: outMeta.soLabel, required: false, placeholder: outMeta.soPlaceholder },
		];
		if (outboundType === 'internal') {
			fields.push({
				name: 'exportTypeLabel',
				label: 'Loại xuất',
				type: 'select',
				required: true,
				full: true,
				options: INTERNAL_EXPORT_TYPE_OPTIONS,
			});
			fields.push({
				name: 'notes',
				label: 'Ghi chú',
				type: 'textarea',
				required: false,
				full: true,
				placeholder: 'Ghi chú in trên phiếu (lô hàng, lý do chi tiết…)',
			});
		}
		fields.unshift({
			name: 'outboundType',
			type: 'hidden',
			value: outboundType || 'internal',
		});
		fields.push({ type: 'lines', mode: 'outbound', label: 'Danh sách hàng xuất', full: true });
		return {
			tabKey: 'outbound',
			outboundType: outboundType || 'internal',
			title: 'Tạo phiếu xuất — ' + outMeta.short,
			submitLabel: 'Tạo phiếu',
			fields: fields,
		};
	}

	function renderModalFields(fields) {
		return (fields || []).map(function (f) {
			var full = f.full ? ' mk-wh-proto-field--full' : '';
			var req = f.required ? ' *' : '';
			if (f.type === 'hint') {
				return '<p class="mk-wh-proto-form-hint' + full + '">' + escapeHtml(f.text || '') + '</p>';
			}
			if (f.type === 'lines') {
				var isOutboundLines = f.mode === 'outbound';
				var linesCls = 'mk-wh-proto-lines mk-wh-proto-lines--catalog' + (isOutboundLines ? ' mk-wh-proto-lines--outbound' : ' mk-wh-proto-lines--inbound');
				var locTh = isOutboundLines ? '' : '<th class="mk-wh-proto-col-loc">Vị trí</th>';
				var qtyTh = isOutboundLines
					? '<th class="mk-wh-proto-col-qty">SL *</th>'
					: '<th class="mk-wh-proto-col-qty mk-wh-proto-col-qty--ordered">SL giao</th><th class="mk-wh-proto-col-qty mk-wh-proto-col-qty--actual">SL thực tế *</th>';
				var linesTitle = f.label || 'Danh sách hàng';
				var linesHint = isOutboundLines
					? 'Chọn hàng từ tồn kho — kiểm tra lô / số lượng khả dụng'
					: 'Tải từ mã MH hoặc tìm thêm hàng — SL giao (đơn) / SL thực tế (nhận)';
				return '<div class="mk-wh-proto-field mk-wh-proto-field--full mk-wh-proto-field--lines">' +
					'<div class="mk-wh-proto-lines-section">' +
					'<div class="mk-wh-proto-lines-section__head">' +
					'<div class="mk-wh-proto-lines-section__titles">' +
					'<span class="mk-wh-proto-lines-section__label">' + escapeHtml(linesTitle) + '</span>' +
					'<span class="mk-wh-proto-lines-section__hint">' + escapeHtml(linesHint) + '</span>' +
					'</div>' +
					'</div>' +
					'<div class="' + linesCls + '" data-mk-lines="1" data-mk-lines-mode="' + (isOutboundLines ? 'outbound' : 'inbound') + '">' +
					'<div class="mk-wh-proto-lines__quick" role="search">' +
					'<label class="mk-wh-proto-lines__quick-label" for="mkWhLinesQuickSearch">Tìm hàng hoá / SKU</label>' +
					'<select id="mkWhLinesQuickSearch" class="mk-wh-proto-lines-quick-select" data-mk-lines-quick="1" title="Tìm và thêm hàng hoá"></select>' +
					'</div>' +
					'<details class="mk-wh-proto-bulk">' +
'<summary>Dán nhiều SKU từ Excel</summary>' +
'<textarea data-mk-bulk-text="1" rows="3" placeholder="Mỗi SKU một dòng. Có thể kèm số lượng: SKU [Tab] SL"></textarea>' +
'<button type="button" class="mk-wh-proto-mini-btn" data-mk-bulk-apply="1">Thêm vào danh sách</button>' +
'</details>' +
					'<div class="mk-wh-proto-lines__tableWrap"><table class="mk-wh-proto-lines__table" role="table"><thead><tr>' +
					'<th class="mk-wh-proto-col-name">Tên hàng *</th><th class="mk-wh-proto-col-sku">SKU</th>' +
					'<th class="mk-wh-proto-col-unit">Đơn vị</th>' +
					'<th class="mk-wh-proto-col-lot">Lô *</th>' + qtyTh +
					'<th class="mk-wh-proto-col-date">NSX</th><th class="mk-wh-proto-col-date">HSD *</th>' +
					locTh + '<th class="mk-wh-proto-col-act"></th>' +
					'</tr></thead><tbody data-mk-lines-body="1"></tbody></table></div></div></div></div>';
			}
			if (f.type === 'checkbox') {
				return '<div class="mk-wh-proto-field mk-wh-proto-field--check' + full + '"><label class="mk-wh-proto-check">' +
					'<span class="mk-wh-proto-check__box"><input class="mk-wh-proto-check__input" type="checkbox" name="' + escapeHtml(f.name) + '" value="1"' +
					(f.checked ? ' checked="checked"' : '') + ' />' +
					'<span class="mk-wh-proto-check__visual" aria-hidden="true"><svg class="mk-wh-proto-check__icon" width="12" height="12" viewBox="0 0 12 12" fill="none">' +
					'<path d="M2.2 6.1 4.8 8.7 9.8 3.3" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span></span>' +
					'<span class="mk-wh-proto-check__text"><span class="mk-wh-proto-check__label">' + escapeHtml(f.label || '') + '</span>' +
					(f.hint ? '<span class="mk-wh-proto-check__hint">' + escapeHtml(f.hint) + '</span>' : '') +
					'</span></label></div>';
			}
			if (f.type === 'hidden') {
				return '<input type="hidden" name="' + escapeHtml(f.name || '') + '" value="' + escapeHtml(f.value || '') + '" />';
			}
			var input;
			if (f.type === 'select') {
				input = '<select name="' + escapeHtml(f.name) + '"' + (f.required ? ' required' : '') + '>' +
					(f.options || []).map(function (o) {
						return '<option value="' + escapeHtml(o.value) + '"' + (o.selected ? ' selected="selected"' : '') + '>' + escapeHtml(o.label) + '</option>';
					}).join('') + '</select>';
			} else if (f.type === 'textarea') {
				input = '<textarea name="' + escapeHtml(f.name) + '" rows="3"' +
					(f.required ? ' required' : '') +
					' placeholder="' + escapeHtml(f.placeholder || '') + '"></textarea>';
			} else {
				input = '<input type="' + escapeHtml(f.type || 'text') + '" name="' + escapeHtml(f.name) + '"' +
					(f.required ? ' required' : '') +
					(f.suggest ? ' autocomplete="off" data-mk-suggest="' + escapeHtml(f.suggest) + '"' : '') +
					' placeholder="' + escapeHtml(f.placeholder || '') + '" />';
			}
			var hintHtml = f.hint
				? '<span class="mk-wh-proto-field-hint">' + escapeHtml(f.hint) + '</span>'
				: '';
			var suggestHtml = f.suggest
				? '<div class="mk-wh-proto-suggest" data-mk-suggest-box="' + escapeHtml(f.suggest) + '" hidden></div>'
				: '';
			return '<div class="mk-wh-proto-field' + full + (f.suggest ? ' mk-wh-proto-field--suggest' : '') + '"><label>' +
				escapeHtml(f.label) + req + '</label>' + input + suggestHtml + hintHtml + '</div>';
		}).join('');
	}

	function guessSkuFromName(name, idx) {
		var clean = String(name || '').trim();
		if (!clean) return 'SKU-' + String(idx).padStart(2, '0');
		var words = clean.split(/\s+/).filter(Boolean);
		var initials = words.slice(0, 2).map(function (w) { return (w[0] || '').toUpperCase(); }).join('');
		var digits = (clean.match(/\d+/) || [])[0] || '';
		return (initials || 'SP') + (digits ? '-' + digits : '') + '-' + String(idx).padStart(2, '0');
	}

	function getStockProductCatalog(whId) {
		if (typeof window !== 'undefined' && window.MK_WH_PRODUCT_CATALOG && window.MK_WH_PRODUCT_CATALOG.length) {
			return window.MK_WH_PRODUCT_CATALOG.slice();
		}
		var d = S.ensureData(whId);
		var seen = {};
		var list = [];
		(d.stock || []).forEach(function (s) {
			if (!s.sku || seen[s.sku]) return;
			seen[s.sku] = true;
			list.push({ id: 0, sku: s.sku, name: s.name || s.sku, price: s.price || 0 });
		});
		list.sort(function (a, b) {
			return String(a.name).localeCompare(String(b.name), 'vi');
		});
		return list;
	}

	function productSelectHtml(catalog, selectedId) {
		var opts = '<option value="">— Tìm / chọn sản phẩm —</option>' +
			catalog.map(function (p) {
				var id = String(p.id || '');
				var name = decodeEntities(p.name || '');
				var sku = decodeEntities(p.sku || '');
				var unit = decodeEntities(p.unit || '');
				var sel = id && id === String(selectedId) ? ' selected="selected"' : '';
				var label = name + (sku ? ' · ' + sku : ' (chưa có SKU)');
				return '<option value="' + escapeHtml(id) + '" data-sku="' + escapeHtml(sku) +
					'" data-name="' + escapeHtml(name) + '" data-price="' + escapeHtml(String(p.price || 0)) +
					'" data-unit="' + escapeHtml(unit) + '"' + sel + '>' +
					escapeHtml(label) + '</option>';
			}).join('');
		return '<select class="mk-wh-proto-product-select" data-mk-line-product="1">' + opts + '</select>';
	}

	function getJq() {
		return typeof window !== 'undefined' && window.jQuery ? window.jQuery : null;
	}

	function destroyProductSelect2(el) {
		var $ = getJq();
		if (!$ || !el) return;
		var $el = $(el);
		if (!$el.data('mkSelect2Applied')) return;
		try {
			$el.off('.mkWhProduct');
			if ($.fn.select2) $el.select2('destroy');
		} catch (e) { /* ignore */ }
		$el.removeData('mkSelect2Applied');
	}
    /* ===== Tìm theo SKU + dán nhiều SKU ===== */
function normSearch(v) {
	return String(v == null ? '' : v)
		.toLowerCase()
		.replace(/đ/g, 'd')
		.normalize('NFD')
		.replace(/[\u0300-\u036f]/g, '')
		.replace(/\s+/g, ' ')
		.trim();
}

function skuKey(v) {
	return decodeEntities(String(v == null ? '' : v)).trim().toUpperCase();
}

/** Select2 matcher: khớp theo tên, SKU, lô; không phân biệt dấu; nhiều từ thì phải khớp đủ. */
function quickSearchMatcher(term, text, option) {
	var q = normSearch(term);
	if (!q) return true;
	var hay = normSearch(text);
	var $ = getJq();
	if ($ && option) {
		var $o = $(option);
		hay += ' ' + normSearch($o.attr('data-sku')) + ' ' + normSearch($o.attr('data-name'));
	}
	return q.split(' ').every(function (t) { return hay.indexOf(t) >= 0; });
}

/**
 * Đọc nội dung dán. Mỗi dòng: SKU [tab/;/,/space] [số lượng].
 * Chỉ nhận token trùng SKU có thật; số đứng ngay sau SKU được hiểu là số lượng.
 */
function parseSkuPaste(raw, isKnown) {
	var entries = [];
	var unknown = [];
	String(raw || '').split(/\r?\n/).forEach(function (line) {
		line = line.trim();
		if (!line) return;
		var cells = line.split(/[\t;,]+/).map(function (c) { return c.trim(); }).filter(Boolean);
		if (cells.length === 1) cells = line.split(/\s+/);
		var last = null;
		cells.forEach(function (cell, idx) {
			var k = skuKey(cell);
			if (isKnown(k)) {
				last = { key: k, qty: 0 };
				entries.push(last);
			} else if (last && last.qty === 0 && /^\d+([.,]\d+)?$/.test(cell)) {
				last.qty = parseFloat(cell.replace(',', '.')) || 0;
			} else if (idx === 0 && unknown.indexOf(cell) < 0) {
				unknown.push(cell);
			}
		});
	});
	return { entries: entries, unknown: unknown };
}

/** Gộp SKU trùng; không có SL thì mặc định 1. */
function mergeSkuEntries(entries) {
	var map = {};
	var order = [];
	entries.forEach(function (e) {
		if (!map[e.key]) {
			map[e.key] = { key: e.key, qty: 0 };
			order.push(e.key);
		}
		map[e.key].qty += e.qty > 0 ? e.qty : 1;
	});
	return order.map(function (k) { return map[k]; });
}

/** Xuất kho: theo SKU, lấy lô HSD gần nhất trước (FEFO), tràn sang lô sau nếu SL lớn hơn tồn lô đó. */
function bulkAddOutbound(form, text, lots, addRow) {
	var bySku = {};
	(lots || []).forEach(function (s) {
		var k = skuKey(s.sku);
		if (!k) return;
		(bySku[k] = bySku[k] || []).push(s);
	});
	Object.keys(bySku).forEach(function (k) {
		bySku[k].sort(function (a, b) {
			var ea = toDateInputValue(decodeEntities(a.expiry || a.exp || ''));
			var eb = toDateInputValue(decodeEntities(b.expiry || b.exp || ''));
			if (ea === eb) return 0;
			if (!ea) return 1;
			if (!eb) return -1;
			return ea < eb ? -1 : 1;
		});
	});
	var parsed = parseSkuPaste(text, function (k) { return !!bySku[k]; });
	var existing = {};
	qsa('[data-mk-line-lotkey="1"]', form).forEach(function (el) { existing[el.value] = true; });
	var res = { added: 0, skipped: 0, unknown: parsed.unknown, short: [] };

	mergeSkuEntries(parsed.entries).forEach(function (en) {
		var need = en.qty;
		bySku[en.key].forEach(function (s) {
			if (need <= 0) return;
			var avail = Number(s.qty) || 0;
			if (avail <= 0) return;
			var take = Math.min(need, avail);
			need -= take;
			var sku = decodeEntities(s.sku || '');
			var lot = decodeEntities(s.lot || '').replace(/^\s*lô\s+/i, '').trim();
			var key = sku + '|' + lot;
			if (existing[key]) { res.skipped++; return; }
			existing[key] = true;
			addRow({
				lotKey: key,
				sku: sku,
				lot: lot,
				name: decodeEntities(s.name || sku),
				unit: lookupUnitFromCatalog(sku, s.name),
				mfg: toDateInputValue(decodeEntities(s.mfg || '')),
				expiry: toDateInputValue(decodeEntities(s.expiry || s.exp || '')),
				qty: take
			});
			res.added++;
		});
		if (need > 0) res.short.push(en.key + ' (thiếu ' + need + ')');
	});
	return res;
}

/** Nhập kho: theo SKU trong danh mục sản phẩm. */
function bulkAddInbound(form, text, catalog, addRow) {
	var bySku = {};
	(catalog || []).forEach(function (p) {
		var k = skuKey(p.sku);
		var id = String(p.id || '');
		if (k && id && id !== '0') bySku[k] = p;
	});
	var parsed = parseSkuPaste(text, function (k) { return !!bySku[k]; });
	var existing = {};
	qsa('[data-mk-line-product-id="1"]', form).forEach(function (el) { existing[el.value] = true; });
	var res = { added: 0, skipped: 0, unknown: parsed.unknown, short: [] };
	mergeSkuEntries(parsed.entries).forEach(function (en) {
		var p = bySku[en.key];
		var id = String(p.id);
		if (existing[id]) { res.skipped++; return; }
		existing[id] = true;
		addRow({
			productId: id,
			sku: decodeEntities(p.sku || ''),
			name: decodeEntities(p.name || ''),
			unit: decodeEntities(p.unit || ''),
			price: parseFloat(p.price || 0) || 0,
			needsQc: !!(p.needsQc || p.needs_qc),
			qty: en.qty
		});
		res.added++;
	});
	return res;
}

function reportBulkResult(res) {
	var parts = [];
	if (res.added) parts.push('Đã thêm ' + res.added + ' dòng');
	if (res.skipped) parts.push(res.skipped + ' dòng đã có sẵn nên bỏ qua');
	if (res.short && res.short.length) parts.push('Không đủ tồn: ' + res.short.join(', '));
	if (res.unknown && res.unknown.length) {
		parts.push('Không tìm thấy SKU: ' + res.unknown.slice(0, 10).join(', ') + (res.unknown.length > 10 ? '…' : ''));
	}
	if (!parts.length) parts.push('Không đọc được SKU nào từ nội dung đã dán.');
	var bad = !res.added || (res.unknown && res.unknown.length) || (res.short && res.short.length);
	var msg = parts.join(' · ');
	if (!showModalAlert(msg, !!bad)) crmNotify(msg, !!bad);
}

/** Dán (Ctrl+V) danh sách nhiều SKU vào ô tìm hoặc vùng trống của modal thì tự thêm dòng. */
function bindBulkPasteOnce() {
	if (window.__mkWhBulkPasteBound) return;
	window.__mkWhBulkPasteBound = true;
	document.addEventListener('paste', function (e) {
		var modal = qs('#mkWhProtoModal');
		if (!modal || !modal.classList.contains('is-open')) return;
		var t = e.target;
		if (!t || !t.closest) return;
		var form = qs('#mkWhProtoModalForm');
		if (!form || typeof form._mkBulkAddSkus !== 'function' || !form.querySelector('[data-mk-lines="1"]')) return;

		var inSelect2 = !!t.closest('.select2-drop.mk-wh-proto-s2-quick');
		var isField = /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName);
		var inModal = modal.contains(t);
		if (!inSelect2 && !(inModal && !isField)) return;

		var cd = e.clipboardData || window.clipboardData;
		var text = cd ? String(cd.getData('text') || '') : '';
		if (!text.trim()) return;
		// Dán 1 SKU đơn lẻ vào ô tìm thì để tìm bình thường.
		if (inSelect2 && !/\s|[;,]/.test(text.trim())) return;

		e.preventDefault();
		form._mkBulkAddSkus(text);
		var $ = getJq();
		var quickSel = form.querySelector('[data-mk-lines-quick="1"]');
		if ($ && quickSel) { try { $(quickSel).select2('close'); } catch (ignore) { /* ignore */ } }
	}, true);
}

	function applyProductSelect2(el) {
		applySearchableSelect2(el, '— Tìm / chọn sản phẩm —', 'mk-wh-proto-product-select-s2');
	}

	function applySearchableSelect2(el, placeholder, containerClass) {
		var $ = getJq();
		if (!$ || !el || !$.fn.select2) return;
		var $el = $(el);
		if ($el.data('mkSelect2Applied')) return;
		$el.data('mkSelect2Applied', true);
		try {
			$el.select2({
				placeholder: placeholder || '— Chọn —',
				allowClear: true,
				width: '100%',
				minimumResultsForSearch: 0,
				minimumInputLength: 0,
				matcher: quickSearchMatcher,
				formatNoMatches: function () { return 'Không tìm thấy sản phẩm'; },
				formatSearching: function () { return 'Đang tìm...'; },
				dropdownCssClass: 'mk-wh-proto-s2-drop mk-wh-proto-s2-quick'
			});
			var inst = $el.data('select2');
			if (inst && inst.container && containerClass) {
				inst.container.addClass(containerClass);
			}
			$el.on('open.mkWhProduct select2-open.mkWhProduct', function () {
				var instance = $el.data('select2');
				if (instance && instance.dropdown) {
					instance.dropdown.css('z-index', 1000002);
				}
			});
		} catch (e) { /* plain select fallback */ }
	}

	function loadWhProductCatalogAsync() {
		var $ = getJq();
		if (typeof window !== 'undefined' && window.MK_WH_PRODUCT_CATALOG && window.MK_WH_PRODUCT_CATALOG.length) {
			if ($ && $.Deferred) {
				return $.Deferred().resolve(window.MK_WH_PRODUCT_CATALOG.slice()).promise();
			}
			return Promise.resolve(window.MK_WH_PRODUCT_CATALOG.slice());
		}
		var catalog = getStockProductCatalog(getWhId());
		if (catalog.length) {
			if ($ && $.Deferred) {
				return $.Deferred().resolve(catalog).promise();
			}
			return Promise.resolve(catalog);
		}
		if (typeof app !== 'undefined' && app.request && $ && $.Deferred) {
			var d = $.Deferred();
			app.request.post({ data: { module: 'Inventory', action: 'ProductCatalog' } }).then(function (err, res) {
				var list = !err && res && res.products ? res.products : [];
				if (list.length && typeof window !== 'undefined') {
					window.MK_WH_PRODUCT_CATALOG = list;
				}
				d.resolve(list);
			});
			return d.promise();
		}
		if ($ && $.Deferred) {
			return $.Deferred().resolve([]).promise();
		}
		return Promise.resolve([]);
	}

	function fillInboundQuickSearchOptions(selectEl, catalog) {
		if (!selectEl) return;
		var html = '<option value=""></option>';
		(catalog || []).forEach(function (p) {
			var id = String(p.id || '');
			if (!id || id === '0') return;
			var name = decodeEntities(p.name || '');
			var sku = decodeEntities(p.sku || '');
			var unit = decodeEntities(p.unit || '');
			var needsQc = !!(p.needsQc || p.needs_qc);
			var label = name + (sku ? ' · ' + sku : ' (chưa có mã hàng)') + (needsQc ? ' · QC' : '');
			html += '<option value="' + escapeHtml(id) + '" data-sku="' + escapeHtml(sku) +
				'" data-name="' + escapeHtml(name) + '" data-price="' + escapeHtml(String(p.price || 0)) +
				'" data-unit="' + escapeHtml(unit) + '" data-needs-qc="' + (needsQc ? '1' : '0') + '">' +
				escapeHtml(label) + '</option>';
		});
		selectEl.innerHTML = html;
	}

	function fillOutboundQuickSearchOptions(selectEl, lots) {
		if (!selectEl) return;
		var html = '<option value=""></option>';
		(lots || []).forEach(function (s) {
			var name = decodeEntities(s.name || s.sku || '');
			var sku = decodeEntities(s.sku || '');
			var lot = decodeEntities(s.lot || '').replace(/^\s*lô\s+/i, '').trim();
			var key = String(sku || '') + '|' + String(lot || '');
			var qty = Number(s.qty) || 0;
			var mfg = toDateInputValue(decodeEntities(s.mfg || ''));
			var expiry = toDateInputValue(decodeEntities(s.expiry || s.exp || ''));
			var label = name + (sku ? ' · ' + sku : '') + (lot ? ' · Lô ' + lot : '') + ' · còn ' + qty;
			html += '<option value="' + escapeHtml(key) + '" data-sku="' + escapeHtml(sku) +
				'" data-name="' + escapeHtml(name) + '" data-lot="' + escapeHtml(lot) +
				'" data-qty="' + escapeHtml(String(qty)) +
				'" data-unit="' + escapeHtml(lookupUnitFromCatalog(sku, name)) +
				'" data-mfg="' + escapeHtml(mfg) + '" data-expiry="' + escapeHtml(expiry) + '">' +
				escapeHtml(label) + '</option>';
		});
		selectEl.innerHTML = html;
	}

	function mountLinesQuickSearch(form, mode, options, addRowFn) {
		var quickSel = form.querySelector('[data-mk-lines-quick="1"]');
		if (!quickSel) return;
		var $ = getJq();
		var linesWrap = form.querySelector('[data-mk-lines="1"]');

		if (mode === 'outbound') {
			fillOutboundQuickSearchOptions(quickSel, options);
		} else {
			fillInboundQuickSearchOptions(quickSel, options);
		}

		if (!options || !options.length) {
			if (linesWrap) {
				var warn = document.createElement('p');
				warn.className = 'mk-wh-proto-lines__warn';
				warn.textContent = mode === 'outbound'
					? 'Chưa có tồn kho — hãy nhập kho trước để xuất.'
					: 'Chưa có sản phẩm trong Products & Services — hãy tạo sản phẩm trước.';
				quickSel.parentNode.insertBefore(warn, quickSel);
			}
			quickSel.disabled = true;
			return;
		}

		destroyProductSelect2(quickSel);
		quickSel.removeAttribute('disabled');
		applySearchableSelect2(
			quickSel,
			mode === 'outbound' ? 'Tìm lô hàng trong kho…' : 'Tìm hàng hoá / mã SKU…',
			'mk-wh-proto-lines-quick-s2'
		);
        form._mkBulkAddSkus = function (text) {
	var res = (mode === 'outbound')
		? bulkAddOutbound(form, text, options, addRowFn)
		: bulkAddInbound(form, text, options, addRowFn);
	reportBulkResult(res);
	return res;
};
var bulkBtn = form.querySelector('[data-mk-bulk-apply="1"]');
var bulkTxt = form.querySelector('[data-mk-bulk-text="1"]');
if (bulkBtn && bulkTxt) {
	bulkBtn.addEventListener('click', function () {
		var v = String(bulkTxt.value || '');
		if (!v.trim()) return;
		form._mkBulkAddSkus(v);
		bulkTxt.value = '';
	});
}
		if (!$) return;
		$(quickSel).off('change.mkWhLinesQuick').on('change.mkWhLinesQuick', function () {
			var val = String($(this).val() || '').trim();
			if (!val) return;
			var $opt = $(this).find('option:selected').first();
			if (mode === 'outbound') {
				addRowFn({
					lotKey: val,
					sku: decodeEntities($opt.attr('data-sku') || ''),
					lot: decodeEntities($opt.attr('data-lot') || ''),
					name: decodeEntities($opt.attr('data-name') || ''),
					unit: decodeEntities($opt.attr('data-unit') || ''),
					mfg: decodeEntities($opt.attr('data-mfg') || ''),
					expiry: decodeEntities($opt.attr('data-expiry') || ''),
					qty: 1
				});
			} else {
				addRowFn({
					productId: val,
					sku: decodeEntities($opt.attr('data-sku') || ''),
					name: decodeEntities($opt.attr('data-name') || ''),
					unit: decodeEntities($opt.attr('data-unit') || ''),
					price: parseFloat($opt.attr('data-price') || '0') || 0,
					needsQc: $opt.attr('data-needs-qc') === '1',
					qty: 1
				});
			}
			var self = this;
			setTimeout(function () {
				try { $(self).select2('val', ''); } catch (ignore) { self.value = ''; }
			}, 60);
			var bodyEl = form.querySelector('[data-mk-lines-body="1"]');
			if (bodyEl && bodyEl.lastElementChild) {
				var qtyInput = bodyEl.lastElementChild.querySelector('[data-mk-line-qty="1"]');
				if (qtyInput) {
					try { qtyInput.focus(); qtyInput.select(); } catch (ignoreFocus) { /* ignore */ }
				}
			}
		});
	}

	function lookupUnitFromCatalog(sku, name) {
		var cat = getStockProductCatalog(getWhId()) || [];
		var skuKey = String(sku || '').trim();
		var nameKey = String(name || '').trim();
		var i;
		for (i = 0; i < cat.length; i++) {
			if (skuKey && String(cat[i].sku || '').trim() === skuKey) {
				return displayUnit(decodeEntities(cat[i].unit || ''));
			}
		}
		for (i = 0; i < cat.length; i++) {
			if (nameKey && String(cat[i].name || '').trim() === nameKey) {
				return displayUnit(decodeEntities(cat[i].unit || ''));
			}
		}
		return '';
	}

	function syncLineSkuFromSelect(selectEl) {
		if (!selectEl) return;
		var row = selectEl.closest('[data-mk-line="1"]');
		if (!row) return;
		var skuEl = row.querySelector('[data-mk-line-sku="1"]');
		var unitEl = row.querySelector('[data-mk-line-unit="1"]');
		var opt = selectEl.options[selectEl.selectedIndex];
		var sku = (opt && opt.getAttribute('data-sku')) || '';
		var unit = displayUnit((opt && opt.getAttribute('data-unit')) || '');
		if (skuEl) {
			skuEl.value = sku;
			skuEl.placeholder = sku ? 'SKU' : 'Chưa có SKU';
		}
		if (unitEl) {
			unitEl.value = unit;
			unitEl.placeholder = unit ? 'Đơn vị' : '—';
		}
	}

	function bindInboundLineRows(form) {
		var bodyEl = form.querySelector('[data-mk-lines-body="1"]');
		if (!bodyEl) return;

		function addRow(preset) {
			var p = preset || {};
			var productId = p.productId || p.product_id || '';
			var skuVal = p.sku || '';
			var unitVal = displayUnit(p.unit || '');
			var nameVal = p.name || '';
			var priceVal = p.price != null ? p.price : (p.unit_price != null ? p.unit_price : '');
			var needsQc = !!(p.needsQc || p.needs_qc);
			var qtyOrdered = p.qtyOrdered != null ? p.qtyOrdered : (p.qty_ordered != null ? p.qty_ordered : (p.qty != null ? p.qty : ''));
			var qtyActual = p.qtyActual != null ? p.qtyActual : (p.qty != null ? p.qty : (qtyOrdered !== '' ? qtyOrdered : '1'));
			bodyEl.insertAdjacentHTML('beforeend',
				'<tr class="mk-wh-proto-lines__row" data-mk-line="1"' + (needsQc ? ' data-needs-qc="1"' : '') + '>' +
				'<td>' +
				'<input type="hidden" data-mk-line-product-id="1" value="' + escapeHtml(productId) + '" />' +
				'<input type="hidden" data-mk-line-price="1" value="' + escapeHtml(String(priceVal)) + '" />' +
				'<input type="hidden" data-mk-line-needs-qc="1" value="' + (needsQc ? '1' : '0') + '" />' +
				'<div class="mk-wh-proto-line-name">' +
				'<input type="text" data-mk-line-name="1" value="' + escapeHtml(nameVal) + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" />' +
				(needsQc ? '<span class="mk-wh-proto-qc-badge" title="Cần QC — qua QC trước khi vào tồn">QC</span>' : '') +
				'</div>' +
				'</td>' +
				'<td class="mk-wh-proto-col-sku"><input type="text" data-mk-line-sku="1" value="' + escapeHtml(skuVal) + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" placeholder="SKU" /></td>' +
				'<td class="mk-wh-proto-col-unit"><input type="text" data-mk-line-unit="1" value="' + escapeHtml(unitVal) + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" placeholder="—" /></td>' +
				'<td class="mk-wh-proto-col-lot"><input type="text" data-mk-line-lot="1" value="' + escapeHtml(p.lot || '') + '" placeholder="LOT-2605A" /></td>' +
				'<td class="mk-wh-proto-col-qty mk-wh-proto-col-qty--ordered"><input type="number" min="0" step="1" data-mk-line-qty-ordered="1" value="' +
				escapeHtml(qtyOrdered !== '' ? qtyOrdered : '') + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" placeholder="—" title="SL giao theo phiếu MH" /></td>' +
				'<td class="mk-wh-proto-col-qty mk-wh-proto-col-qty--actual"><input type="number" min="1" step="1" data-mk-line-qty="1" value="' +
				escapeHtml(qtyActual) + '" placeholder="100" title="SL thực tế nhận" /></td>' +
				'<td class="mk-wh-proto-col-date"><input type="date" data-mk-line-mfg="1" value="' + escapeHtml(p.mfg || '') + '" /></td>' +
				'<td class="mk-wh-proto-col-date"><input type="date" data-mk-line-exp="1" value="' + escapeHtml(p.expiry || '') + '" /></td>' +
				'<td class="mk-wh-proto-col-loc"><input type="text" data-mk-line-location="1" value="' + escapeHtml(p.location || '') + '" placeholder="Kệ 420" /></td>' +
				'<td><button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--ghost mk-wh-proto-lines__del" data-mk-lines-del="1" title="Xóa dòng">×</button></td>' +
				'</tr>');
		}

		form._mkInboundAddRow = addRow;
		loadWhProductCatalogAsync().then(function (catalog) {
			mountLinesQuickSearch(form, 'inbound', catalog || [], addRow);
		});
		bindMhAutofill(form, addRow);
	}

	function bindMhAutofill(form, addRow) {
		var mhInput = form.querySelector('input[name="mh"]') || form.querySelector('input[name="po"]');
		var supplierInput = form.querySelector('input[name="supplier"]');
		if (!mhInput) return;
		var vendorSuggest = form.querySelector('[data-mk-suggest-box="vendor"]');
		var mhSuggest = form.querySelector('[data-mk-suggest-box="mh"]');
		var statusEl = document.createElement('div');
		statusEl.className = 'mk-wh-mh-autofill-status';
		statusEl.hidden = true;
		mhInput.parentNode.appendChild(statusEl);
		var vendorTimer = null;
		var mhTimer = null;
		var lastCode = '';
		var selectedVendorId = 0;
		var selectedVendorName = '';

		var vendorIdEl = form.querySelector('[name="vendorId"]');
		if (!vendorIdEl) {
			vendorIdEl = document.createElement('input');
			vendorIdEl.type = 'hidden';
			vendorIdEl.name = 'vendorId';
			form.appendChild(vendorIdEl);
		}

		function setStatus(text, isErr) {
			statusEl.hidden = !text;
			statusEl.textContent = text || '';
			statusEl.classList.toggle('is-error', !!isErr);
		}

		function hideSuggest(box) {
			if (box) {
				box.hidden = true;
				box.innerHTML = '';
			}
		}

		function purchaseStatusLabel(st) {
			var map = {
				chua_thuc_hien: 'Chưa thực hiện',
				dang_thuc_hien: 'Đang thực hiện',
				hoan_thanh: 'Hoàn thành',
				huy_bo: 'Hủy bỏ',
			};
			return map[st] || st || '';
		}

		function applyVendor(v) {
			selectedVendorId = Number((v && v.id) || 0) || 0;
			selectedVendorName = decodeEntities((v && (v.name || v.supplier)) || '');
			if (supplierInput) supplierInput.value = selectedVendorName;
			vendorIdEl.value = selectedVendorId || '';
			hideSuggest(vendorSuggest);
			if (mhInput) {
				mhInput.value = '';
				lastCode = '';
			}
			var bodyEl = form.querySelector('[data-mk-lines-body="1"]');
			if (bodyEl) bodyEl.innerHTML = '';
			setStatus(selectedVendorName ? ('Đã chọn NCC · chọn mã MH đang thực hiện') : '');
			refreshMhSuggest('');
		}

		function applyReceipt(r) {
			if (!r || !r.code) {
				setStatus('Không tìm thấy phiếu mua hàng.', true);
				return;
			}
			var ps = String(r.purchaseStatus || '').toLowerCase();
			if (ps === 'hoan_thanh' || ps === 'huy_bo') {
				setStatus('Phiếu ' + r.code + ' đã ' + purchaseStatusLabel(ps) + ' — không nhập kho lại.', true);
				return;
			}
			lastCode = r.code;
			mhInput.value = r.code;
			hideSuggest(mhSuggest);
			if (supplierInput && r.supplier) {
				supplierInput.value = decodeEntities(r.supplier);
				selectedVendorName = decodeEntities(r.supplier);
			}
			selectedVendorId = Number(r.vendorId || 0) || selectedVendorId;
			vendorIdEl.value = selectedVendorId || '';
			var bodyEl = form.querySelector('[data-mk-lines-body="1"]');
			if (bodyEl) bodyEl.innerHTML = '';
			(r.lines || []).forEach(function (ln) {
				var qo = ln.qtyOrdered != null ? ln.qtyOrdered : ln.qty;
				addRow({
					productId: ln.productId || ln.product_id || 0,
					sku: ln.sku || '',
					name: ln.name || '',
					unit: ln.unit || '',
					price: ln.unit_price != null ? ln.unit_price : (ln.price || 0),
					qtyOrdered: qo,
					qty: qo,
					qtyActual: qo,
					lot: ln.lot || '',
					mfg: ln.mfg || '',
					expiry: ln.expiry || '',
					needsQc: ln.needsQc,
				});
			});
			setStatus(
				'Đã tải ' + (r.lines || []).length + ' dòng từ ' + r.code +
				(r.supplier ? (' · ' + decodeEntities(r.supplier)) : '') +
				(ps ? (' · ' + purchaseStatusLabel(ps)) : ''),
				false
			);
		}

		function loadMh(code) {
			code = String(code || '').trim();
			if (!code) {
				setStatus('');
				return;
			}
			if (code === lastCode && form.querySelector('[data-mk-line="1"]')) return;
			setStatus('Đang tải phiếu ' + code + '…');
			whApiPost({ mode: 'get_purchase', code: code, whId: '' }).then(function (res) {
				var r = (res && res.receipt) || {};
				if (r.docKind && r.docKind !== 'purchase' && String(r.code || '').indexOf('MH-') !== 0) {
					setStatus('Mã này không phải phiếu mua hàng (MH).', true);
					return;
				}
				applyReceipt(r);
			}).fail(function (err) {
				setStatus((err && err.message) || 'Không tải được phiếu MH.', true);
			});
		}

		function renderVendorSuggest(vendors) {
			if (!vendorSuggest) return;
			if (!vendors.length) {
				vendorSuggest.innerHTML = '<div class="mk-wh-proto-suggest__empty">Không tìm thấy NCC</div>';
				vendorSuggest.hidden = false;
				return;
			}
			vendorSuggest.innerHTML = vendors.map(function (v) {
				return '<button type="button" class="mk-wh-proto-suggest__item" data-mk-pick-vendor="1"' +
					' data-id="' + escapeHtml(v.id || '') + '"' +
					' data-name="' + escapeHtml(v.name || '') + '"' +
					' data-code="' + escapeHtml(v.code || '') + '">' +
					'<strong>' + escapeHtml(v.name || '') + '</strong>' +
					'<span>' + escapeHtml(v.code || '') + (v.tax ? ' · MST ' + escapeHtml(v.tax) : '') + '</span></button>';
			}).join('');
			vendorSuggest.hidden = false;
		}

		function renderMhSuggest(rows) {
			if (!mhSuggest) return;
			if (!rows.length) {
				mhSuggest.innerHTML = '<div class="mk-wh-proto-suggest__empty">' +
					(selectedVendorName || selectedVendorId
						? 'NCC này không còn MH đang thực hiện'
						: 'Chọn NCC trước hoặc gõ mã MH') +
					'</div>';
				mhSuggest.hidden = false;
				return;
			}
			mhSuggest.innerHTML = rows.map(function (r) {
				var st = String(r.purchaseStatus || '');
				return '<button type="button" class="mk-wh-proto-suggest__item" data-mk-pick-mh="1"' +
					' data-code="' + escapeHtml(r.code || '') + '">' +
					'<strong>' + escapeHtml(r.code || '') + '</strong>' +
					'<span>' + escapeHtml(purchaseStatusLabel(st)) +
					(r.supplier ? ' · ' + escapeHtml(decodeEntities(r.supplier)) : '') +
					(r.lineCount ? ' · ' + r.lineCount + ' dòng' : '') +
					'</span></button>';
			}).join('');
			mhSuggest.hidden = false;
		}

		function searchVendors(q) {
			whApiPost({ mode: 'search_vendors', q: q }).then(function (res) {
				renderVendorSuggest((res && res.vendors) || []);
			}).fail(function () {
				hideSuggest(vendorSuggest);
			});
		}

		function refreshMhSuggest(q) {
			var payload = {
				mode: 'list_purchases',
				q: String(q || '').trim(),
				status: 'open',
				vendorId: selectedVendorId || 0,
				vendorName: selectedVendorName || '',
			};
			if (!payload.vendorId && !payload.vendorName && payload.q.length < 2) {
				hideSuggest(mhSuggest);
				return;
			}
			whApiPost(payload).then(function (res) {
				var rows = ((res && res.receipts) || []).filter(function (r) {
					var st = String(r.purchaseStatus || '').toLowerCase();
					return st !== 'hoan_thanh' && st !== 'huy_bo';
				});
				renderMhSuggest(rows);
			}).fail(function () {
				hideSuggest(mhSuggest);
			});
		}

		if (supplierInput) {
			supplierInput.addEventListener('input', function () {
				selectedVendorId = 0;
				vendorIdEl.value = '';
				selectedVendorName = String(supplierInput.value || '').trim();
				clearTimeout(vendorTimer);
				var q = selectedVendorName;
				if (q.length < 1) {
					hideSuggest(vendorSuggest);
					return;
				}
				vendorTimer = setTimeout(function () { searchVendors(q); }, 220);
			});
			supplierInput.addEventListener('focus', function () {
				var q = String(supplierInput.value || '').trim();
				if (q.length >= 1) searchVendors(q);
			});
		}

		if (vendorSuggest) {
			vendorSuggest.addEventListener('mousedown', function (e) {
				e.preventDefault();
			});
			vendorSuggest.addEventListener('click', function (e) {
				var btn = e.target && e.target.closest ? e.target.closest('[data-mk-pick-vendor]') : null;
				if (!btn) return;
				applyVendor({
					id: btn.getAttribute('data-id'),
					name: btn.getAttribute('data-name'),
					code: btn.getAttribute('data-code'),
				});
			});
		}

		mhInput.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				hideSuggest(mhSuggest);
				loadMh(mhInput.value);
			}
		});
		mhInput.addEventListener('focus', function () {
			refreshMhSuggest(mhInput.value);
		});
		mhInput.addEventListener('blur', function () {
			setTimeout(function () {
				hideSuggest(mhSuggest);
				if (String(mhInput.value || '').trim()) loadMh(mhInput.value);
			}, 160);
		});
		mhInput.addEventListener('input', function () {
			clearTimeout(mhTimer);
			var v = String(mhInput.value || '').trim();
			mhTimer = setTimeout(function () {
				refreshMhSuggest(v);
				if (v.length >= 4) {
					whApiPost({
						mode: 'list_purchases',
						q: v,
						status: 'open',
						vendorId: selectedVendorId || 0,
						vendorName: selectedVendorName || '',
					}).then(function (res) {
						var rows = (res && res.receipts) || [];
						var exact = rows.find(function (x) {
							return String(x.code || '').toLowerCase() === v.toLowerCase();
						});
						if (exact) loadMh(exact.code);
					});
				}
			}, 280);
		});

		if (mhSuggest) {
			mhSuggest.addEventListener('mousedown', function (e) {
				e.preventDefault();
			});
			mhSuggest.addEventListener('click', function (e) {
				var btn = e.target && e.target.closest ? e.target.closest('[data-mk-pick-mh]') : null;
				if (!btn) return;
				loadMh(btn.getAttribute('data-code'));
			});
		}

		document.addEventListener('click', function (e) {
			if (!form.contains(e.target)) return;
			if (vendorSuggest && supplierInput && !vendorSuggest.contains(e.target) && e.target !== supplierInput) {
				hideSuggest(vendorSuggest);
			}
			if (mhSuggest && !mhSuggest.contains(e.target) && e.target !== mhInput) {
				hideSuggest(mhSuggest);
			}
		});
	}

	function getOutboundStockLots(whId) {
		var d = whId ? S.ensureData(whId) : { stock: [] };
		return (d.stock || [])
			.filter(function (s) { return (Number(s.qty) || 0) > 0; })
			.slice()
			.sort(function (a, b) {
				var an = String(a.name || '');
				var bn = String(b.name || '');
				if (an !== bn) return an.localeCompare(bn, 'vi');
				return String(a.lot || '').localeCompare(String(b.lot || ''), 'vi');
			});
	}

	function outboundLotSelectHtml(lots, selectedKey) {
		var opts = '<option value="">— Tìm / chọn sản phẩm —</option>' +
			lots.map(function (s) {
				var name = decodeEntities(s.name || s.sku || '');
				var sku = decodeEntities(s.sku || '');
				var lot = decodeEntities(s.lot || '').replace(/^\s*lô\s+/i, '').trim();
				var key = String(sku || '') + '|' + String(lot || '');
				var qty = Number(s.qty) || 0;
				var mfg = toDateInputValue(decodeEntities(s.mfg || ''));
				var expiry = toDateInputValue(decodeEntities(s.expiry || s.exp || ''));
				var sel = key && key === String(selectedKey || '') ? ' selected="selected"' : '';
				var label = name + (lot ? ' · Lô ' + lot : '') + ' · còn ' + qty;
				return '<option value="' + escapeHtml(key) + '" data-sku="' + escapeHtml(sku) +
					'" data-name="' + escapeHtml(name) + '" data-lot="' + escapeHtml(lot) +
					'" data-qty="' + escapeHtml(String(qty)) +
					'" data-unit="' + escapeHtml(lookupUnitFromCatalog(sku, name)) +
					'" data-mfg="' + escapeHtml(mfg) + '" data-expiry="' + escapeHtml(expiry) + '"' + sel + '>' +
					escapeHtml(label) + '</option>';
			}).join('');
		return '<select class="mk-wh-proto-product-select" data-mk-line-lotkey="1">' + opts + '</select>';
	}

	function syncOutboundLineFromLot(selectEl) {
		if (!selectEl) return;
		var row = selectEl.closest('[data-mk-line="1"]');
		if (!row) return;
		var opt = selectEl.options[selectEl.selectedIndex];
		var skuEl = row.querySelector('[data-mk-line-sku="1"]');
		var unitEl = row.querySelector('[data-mk-line-unit="1"]');
		var lotEl = row.querySelector('[data-mk-line-lot="1"]');
		var qtyEl = row.querySelector('[data-mk-line-qty="1"]');
		var mfgEl = row.querySelector('[data-mk-line-mfg="1"]');
		var expEl = row.querySelector('[data-mk-line-exp="1"]');
		if (!opt || !selectEl.value) {
			if (skuEl) { skuEl.value = ''; skuEl.placeholder = 'SKU'; }
			if (unitEl) { unitEl.value = ''; unitEl.placeholder = '—'; }
			if (lotEl) lotEl.value = '';
			if (mfgEl) { mfgEl.value = ''; mfgEl.readOnly = true; }
			if (expEl) { expEl.value = ''; expEl.readOnly = true; }
			if (qtyEl) qtyEl.removeAttribute('max');
			return;
		}
		var lotKey = String(selectEl.value || '');
		var parts = lotKey.split('|');
		var skuKey = parts[0] || '';
		var lotKeyPart = parts.slice(1).join('|');
		var stockLot = findStockLot(getWhId(), skuKey, lotKeyPart);
		if (!stockLot && lotKeyPart) {
			// Match when sku in option key is empty/auto but stock row has resolved sku.
			stockLot = (getOutboundStockLots(getWhId()) || []).find(function (s) {
				return String(s.lot || '') === lotKeyPart || decodeEntities(s.lot || '') === decodeEntities(lotKeyPart);
			});
		}
		var sku = decodeEntities((stockLot && stockLot.sku) || opt.getAttribute('data-sku') || '');
		var lot = decodeEntities((stockLot && stockLot.lot) || opt.getAttribute('data-lot') || lotKeyPart || '');
		lot = lot.replace(/^\s*lô\s+/i, '').trim();
		var name = decodeEntities((stockLot && stockLot.name) || opt.getAttribute('data-name') || '');
		var unit = displayUnit(decodeEntities(opt.getAttribute('data-unit') || '') || lookupUnitFromCatalog(sku, name));
		var avail = stockLot ? (Number(stockLot.qty) || 0) : (parseInt(opt.getAttribute('data-qty') || '0', 10) || 0);
		var mfg = toDateInputValue(decodeEntities((stockLot && stockLot.mfg) || opt.getAttribute('data-mfg') || ''));
		var expiry = toDateInputValue(decodeEntities((stockLot && (stockLot.expiry || stockLot.exp)) || opt.getAttribute('data-expiry') || ''));
		if (skuEl) {
			skuEl.value = sku;
			skuEl.placeholder = sku ? 'SKU' : 'Chưa có SKU';
		}
		if (unitEl) {
			unitEl.value = unit;
			unitEl.placeholder = unit ? 'Đơn vị' : '—';
		}
		if (lotEl) lotEl.value = lot;
		if (mfgEl) {
			mfgEl.value = mfg;
			mfgEl.readOnly = !!mfg;
			mfgEl.classList.toggle('mk-wh-proto-sku-readonly', !!mfg);
			mfgEl.tabIndex = mfg ? -1 : 0;
		}
		if (expEl) {
			expEl.value = expiry;
			expEl.readOnly = !!expiry;
			expEl.classList.toggle('mk-wh-proto-sku-readonly', !!expiry);
			expEl.tabIndex = expiry ? -1 : 0;
		}
		if (qtyEl) {
			if (avail > 0) {
				qtyEl.setAttribute('max', String(avail));
				qtyEl.placeholder = String(Math.min(100, avail));
			} else {
				qtyEl.removeAttribute('max');
			}
		}
	}

	function bindOutboundLineRows(form) {
		var bodyEl = form.querySelector('[data-mk-lines-body="1"]');
		if (!bodyEl) return;
		var whId = getWhId();
		var lots = getOutboundStockLots(whId);

		function addRow(preset) {
			var p = preset || {};
			var lotKey = p.lotKey || ((p.sku && p.lot) ? (p.sku + '|' + p.lot) : '');
			var nameVal = p.name || '';
			if (nameVal && p.lot) {
				nameVal = nameVal + ' · Lô ' + p.lot;
			}
			bodyEl.insertAdjacentHTML('beforeend',
				'<tr class="mk-wh-proto-lines__row" data-mk-line="1">' +
				'<td>' +
				'<input type="hidden" data-mk-line-lotkey="1" value="' + escapeHtml(lotKey) + '" />' +
				'<input type="text" data-mk-line-name="1" value="' + escapeHtml(nameVal) + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" />' +
				'</td>' +
				'<td class="mk-wh-proto-col-sku"><input type="text" data-mk-line-sku="1" value="' + escapeHtml(p.sku || '') + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" placeholder="SKU" /></td>' +
				'<td class="mk-wh-proto-col-unit"><input type="text" data-mk-line-unit="1" value="' + escapeHtml(displayUnit(p.unit || '')) + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" placeholder="—" /></td>' +
				'<td class="mk-wh-proto-col-lot"><input type="text" data-mk-line-lot="1" value="' + escapeHtml(p.lot || '') + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" placeholder="LOT-2605A" /></td>' +
				'<td class="mk-wh-proto-col-qty"><input type="number" min="1" step="1" data-mk-line-qty="1" value="' + escapeHtml(p.qty != null ? p.qty : '1') + '" placeholder="100" /></td>' +
				'<td class="mk-wh-proto-col-date"><input type="date" data-mk-line-mfg="1" value="' + escapeHtml(p.mfg || '') + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" /></td>' +
				'<td class="mk-wh-proto-col-date"><input type="date" data-mk-line-exp="1" value="' + escapeHtml(p.expiry || '') + '" readonly tabindex="-1" class="mk-wh-proto-sku-readonly" /></td>' +
				'<td><button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--ghost mk-wh-proto-lines__del" data-mk-lines-del="1" title="Xóa dòng">×</button></td>' +
				'</tr>');
			var rows = bodyEl.querySelectorAll('[data-mk-line="1"]');
			var newRow = rows[rows.length - 1];
			if (newRow && lotKey) {
				var qtyEl = newRow.querySelector('[data-mk-line-qty="1"]');
				var stockLot = findStockLot(whId, p.sku || '', p.lot || '');
				var avail = stockLot ? (Number(stockLot.qty) || 0) : (parseInt(p.qty, 10) || 0);
				if (qtyEl && avail > 0) {
					qtyEl.setAttribute('max', String(avail));
				}
			}
		}

		mountLinesQuickSearch(form, 'outbound', lots, addRow);
	}

	function openModal(opts) {
		var modal = qs('#mkWhProtoModal');
		var title = qs('#mkWhProtoModalTitle');
		var fields = qs('#mkWhProtoFormFields');
		var submit = qs('#mkWhProtoSubmitBtn');
		var form = qs('#mkWhProtoModalForm');
		if (!modal || !title || !fields || !form) return;

		var isDocModal = opts.tabKey === 'inbound' || opts.tabKey === 'outbound-type' || opts.tabKey === 'outbound';
		var isWideDoc = opts.tabKey === 'inbound' || opts.tabKey === 'outbound';
		var dialog = modal.querySelector('.mk-wh-proto-modal__dialog');
		if (dialog) {
			dialog.classList.toggle('mk-wh-proto-modal__dialog--compact', isDocModal);
			dialog.classList.toggle('mk-wh-proto-modal__dialog--lux', isDocModal);
			dialog.classList.toggle('mk-wh-proto-modal__dialog--workspace', isWideDoc);
			dialog.classList.toggle('mk-wh-proto-modal__dialog--inbound', opts.tabKey === 'inbound');
			dialog.classList.toggle('mk-wh-proto-modal__dialog--outbound', opts.tabKey === 'outbound' || opts.tabKey === 'outbound-type');
		}

		title.textContent = opts.title || 'Tạo phiếu';
		clearModalAlert();
		var eyebrow = qs('#mkWhProtoModalEyebrow');
		var sub = qs('#mkWhProtoModalSub');
		if (eyebrow) {
			if (opts.tabKey === 'inbound') {
				eyebrow.textContent = 'Nhập kho';
			} else if (opts.tabKey === 'outbound' || opts.tabKey === 'outbound-type') {
				eyebrow.textContent = 'Xuất kho';
			} else {
				eyebrow.textContent = 'Kho';
			}
		}
		if (sub) {
			var subText = opts.subtitle || '';
			if (!subText && opts.tabKey === 'inbound') {
				subText = 'Tạo phiếu nhập từ nhà cung cấp — thêm nhiều dòng hàng, lô và hạn dùng trong một lần.';
			} else if (!subText && opts.tabKey === 'outbound') {
				subText = 'Chọn hàng từ tồn kho, kiểm tra lô / số lượng khả dụng trước khi tạo phiếu xuất.';
			} else if (!subText && opts.tabKey === 'outbound-type') {
				subText = 'Chọn loại xuất kho để mở form chi tiết phù hợp.';
			}
			if (subText) {
				sub.textContent = subText;
				sub.hidden = false;
			} else {
				sub.textContent = '';
				sub.hidden = true;
			}
		}
		if (submit) submit.textContent = opts.submitLabel || 'Tạo phiếu';
		fields.innerHTML = renderModalFields(opts.fields || []);

		if (opts.tabKey === 'inbound') {
			bindInboundLineRows(form);
			if (dialog) dialog.classList.add('mk-wh-proto-modal__dialog--inbound-wide');
		} else if (opts.tabKey === 'outbound') {
			bindOutboundLineRows(form);
		}

		form.onsubmit = function (e) {
			e.preventDefault();
			var whId = getWhId();
			if (!whId) return;
			var fd = new FormData(form);
			var tabKey = opts.tabKey || 'inbound';
			var d = S.ensureData(whId);

			if (tabKey === 'outbound-type') {
				var pickedType = String(fd.get('outboundType') || '');
				if (!pickedType || OUTBOUND_TYPE_PICKER.indexOf(pickedType) < 0) return;
				openModal(modalSchema('outbound', pickedType));
				return;
			}

			if (tabKey === 'outbound') {
				var customerRaw = String(fd.get('customer') || '').trim();
				var soRef = String(fd.get('so') || '').trim() || '—';
				var outboundType = String(fd.get('outboundType') || opts.outboundType || 'internal').trim();
				if (OUTBOUND_TYPE_PICKER.indexOf(outboundType) < 0 && outboundType !== 'sale') {
					outboundType = 'internal';
				}
				var customer = customerRaw;
				var toWarehouseId = '';
				if (outboundType === 'transfer') {
					toWarehouseId = customerRaw;
					customer = resolveWarehouseLabel(customerRaw);
					if (!toWarehouseId || !customer) {
						showError('Vui lòng chọn kho đích.');
						return;
					}
				} else if (!customer) {
					showError('Vui lòng nhập ' + (getOutboundTypeMeta(outboundType).customerLabel || 'thông tin bắt buộc') + '.');
					return;
				}
				var outRows = Array.prototype.slice.call(form.querySelectorAll('[data-mk-line="1"]'));
				var outLines = [];
				var outError = '';
				outRows.forEach(function (row) {
					var lotKeyEl = row.querySelector('[data-mk-line-lotkey="1"]');
					var lotKey = lotKeyEl ? String(lotKeyEl.value || '') : '';
					var qtyOut = row.querySelector('[data-mk-line-qty="1"]')
						? (parseInt(row.querySelector('[data-mk-line-qty="1"]').value, 10) || 0)
						: 0;
					if (!lotKey && !qtyOut) return;
					if (!lotKey || qtyOut <= 0) {
						outError = 'Mỗi dòng xuất cần chọn lô hàng và số lượng hợp lệ.';
						return;
					}
					var parts = lotKey.split('|');
					var sku = parts[0];
					var lot = parts.slice(1).join('|');
					var stockLot = findStockLot(whId, sku, lot);
					if (!stockLot) {
						outError = 'Lô hàng không còn trong tồn kho.';
						return;
					}
					var avail = Number(stockLot.qty) || 0;
					if (qtyOut > avail) {
						outError = 'Số lượng xuất vượt tồn (còn ' + avail + ') cho ' + (stockLot.name || sku) + ' · ' + lot + '.';
						return;
					}
					var mfgVal = row.querySelector('[data-mk-line-mfg="1"]')
						? row.querySelector('[data-mk-line-mfg="1"]').value
						: '';
					var expVal = row.querySelector('[data-mk-line-exp="1"]')
						? row.querySelector('[data-mk-line-exp="1"]').value
						: '';
					outLines.push({
						sku: stockLot.sku,
						name: stockLot.name,
						lot: stockLot.lot,
						qty: qtyOut,
						price: Number(stockLot.price) || 0,
						unit_price: Number(stockLot.price) || 0,
						unit: displayUnit((row.querySelector('[data-mk-line-unit="1"]')
							? row.querySelector('[data-mk-line-unit="1"]').value
							: '') || lookupUnitFromCatalog(stockLot.sku, stockLot.name)),
						mfg: toDateInputValue(mfgVal || stockLot.mfg || ''),
						expiry: toDateInputValue(expVal || stockLot.expiry || stockLot.exp || '') || '—',
					});
				});
				if (outError) {
					showError(outError);
					return;
				}
				if (!outLines.length) {
					showError('Vui lòng thêm ít nhất một dòng hàng xuất.');
					return;
				}
				var typeMeta = getOutboundTypeMeta(outboundType);
				var exportTypeLabel = String(fd.get('exportTypeLabel') || '').trim();
				var notes = String(fd.get('notes') || '').trim();
				if (outboundType === 'internal' && !exportTypeLabel) {
					exportTypeLabel = 'Xuất dùng nội bộ';
				}
				var id = nextId('GIN', d.issues || []);
				var now = S.nowISO();
				var issue = {
					id: id,
					outboundType: outboundType,
					customer: customer,
					toWarehouseId: toWarehouseId || undefined,
					soRef: soRef,
					exportTypeLabel: exportTypeLabel || undefined,
					notes: notes || undefined,
					status: 'waiting_print',
					createdAt: now,
					createdBy: (getAccess().userName || 'User'),
					lines: outLines,
					timeline: [],
					stockDeducted: false,
				};
				addTimeline(issue.timeline, 'Tạo phiếu xuất — ' + typeMeta.short, 'manager');

				function finishCreateIssue(savedIssue) {
					closeModal();
					var dlg = issueDialog(savedIssue || issue);
					openDialog(dlg.title, dlg.meta, dlg.body, dlg.foot);
					renderAll();
				}

				if (S.useDb && S.useDb() && S.warehouseDataActions && typeof S.warehouseDataActions.saveIssue === 'function') {
					S.warehouseDataActions.saveIssue(whId, issue).then(function (res) {
						var saved = (res && res.issue) ? res.issue : issue;
						if (res && res.code) {
							saved.id = res.code;
						}
						finishCreateIssue(saved);
					}).fail(function (err) {
						showError((err && err.message) || 'Không lưu được phiếu xuất.');
					});
					return;
				}

				var issues = (d.issues || []).slice();
				issues.unshift(issue);
				S.warehouseDataActions.setIssues(whId, issues);
				deductStockFromIssueLines(whId, outLines);
				if (outboundType === 'transfer' && toWarehouseId) {
					creditStockToWarehouse(toWarehouseId, outLines);
				}
				issue.stockDeducted = true;
				if (outboundType === 'transfer' && toWarehouseId) {
					issue.stockCreditedTo = toWarehouseId;
				}
				S.warehouseDataActions.setIssues(whId, issues);
				finishCreateIssue(issue);
				return;
			}

			var supplier = String(fd.get('supplier') || '').trim();
			var mhCode = String(fd.get('mh') || fd.get('po') || '').trim();
			var poRef = mhCode;
			var vendorId = parseInt(String(fd.get('vendorId') || '0'), 10) || 0;
			if (!supplier || !mhCode) {
				showError('Vui lòng nhập đầy đủ Nhà cung cấp và Mã MH.');
				return;
			}

			var rows = Array.prototype.slice.call(form.querySelectorAll('[data-mk-line="1"]'));
			var lines = [];
			var missingSku = false;
			var missingLotDate = false;
			rows.forEach(function (row) {
				var productIdEl = row.querySelector('[data-mk-line-product-id="1"]');
				var productId = productIdEl ? (parseInt(productIdEl.value, 10) || 0) : 0;
				var nameEl = row.querySelector('[data-mk-line-name="1"]');
				var name = nameEl ? decodeEntities(nameEl.value.trim()) : '';
				var skuEl = row.querySelector('[data-mk-line-sku="1"]');
				var sku = skuEl ? decodeEntities(skuEl.value.trim()) : '';
				var priceEl = row.querySelector('[data-mk-line-price="1"]');
				var price = priceEl ? (parseFloat(priceEl.value) || 0) : 0;
				var unit = '';
				var lot = row.querySelector('[data-mk-line-lot="1"]') ? row.querySelector('[data-mk-line-lot="1"]').value.trim() : '';
				var qtyOrderedEl = row.querySelector('[data-mk-line-qty-ordered="1"]');
				var qtyOrdered = qtyOrderedEl ? (parseFloat(qtyOrderedEl.value) || 0) : 0;
				var qty = row.querySelector('[data-mk-line-qty="1"]') ? (parseInt(row.querySelector('[data-mk-line-qty="1"]').value, 10) || 0) : 0;
				var mfg = row.querySelector('[data-mk-line-mfg="1"]') ? row.querySelector('[data-mk-line-mfg="1"]').value : '';
				var expiry = row.querySelector('[data-mk-line-exp="1"]') ? row.querySelector('[data-mk-line-exp="1"]').value : '';
				var location = row.querySelector('[data-mk-line-location="1"]') ? row.querySelector('[data-mk-line-location="1"]').value.trim() : '';
				var needsQcEl = row.querySelector('[data-mk-line-needs-qc="1"]');
				var needsQc = needsQcEl ? needsQcEl.value === '1' : false;
				if (!unit && row.querySelector('[data-mk-line-unit="1"]')) {
					unit = row.querySelector('[data-mk-line-unit="1"]').value.trim();
				}
				if (!productId && !lot && !qty && !expiry) return;
				if (!productId || !name || !lot || qty <= 0 || !expiry) {
					missingLotDate = true;
					return;
				}
				if (productId && !sku) {
					missingSku = true;
					return;
				}
				if (!qtyOrdered) qtyOrdered = qty;
				lines.push({
					product_id: productId,
					sku: sku,
					name: name,
					lot: lot,
					mfg: mfg || '',
					expiry: expiry,
					qty: qty,
					qtyOrdered: qtyOrdered,
					price: price,
					unit: unit,
					location: location,
					needsQc: needsQc,
				});
			});
			if (missingSku) {
				showError('Một hoặc nhiều sản phẩm chưa có SKU. Hãy cập nhật SKU trong Products & Services trước khi nhập kho.');
				return;
			}
			if (missingLotDate) {
				showError('Mỗi dòng hàng phải nhập lô, hạn sử dụng và SL thực tế.');
				return;
			}
			if (!lines.length) {
				showError('Vui lòng chọn sản phẩm và nhập Lô + SL thực tế cho ít nhất một dòng.');
				return;
			}

			var receiptPayload = {
				supplier: supplier,
				poRef: poRef,
				mhCode: mhCode,
				vendorId: vendorId,
				lines: lines,
			};

			if (S.useDb && S.useDb()) {
				if (submit) submit.disabled = true;
				S.warehouseDataActions.saveReceipt(whId, receiptPayload).then(function (res) {
					closeModal();
					refreshWarehouseUi();
					var saved = res && res.data && res.data.receipts && res.data.receipts[0];
					if (saved) {
						var rDlg = receiptDialog(saved);
						openDialog(rDlg.title, rDlg.meta, rDlg.body, rDlg.foot);
					}
				}).fail(function (err) {
					var msg = typeof err === 'string' ? err : (err && err.message) || (err && err.error && err.error.message) || (err && err.error) || 'Không lưu được phiếu nhập. Vui lòng thử lại.';
					showError(msg);
				}).always(function () {
					if (submit) submit.disabled = false;
				});
				return;
			}

			var anyQc = lines.some(function (l) { return !!l.needsQc; });
			var directLines = lines.filter(function (l) { return !l.needsQc; });
			var nowIn = S.nowISO();
			var rid = nextId('GRN', d.receipts || []);
			var linesTagged = lines.map(function (l) {
				return Object.assign({}, l, { stocked: !l.needsQc });
			});
			var receipt = {
				id: rid,
				supplier: supplier,
				poRef: poRef,
				mhCode: mhCode,
				createdAt: nowIn,
				createdBy: (getAccess().userName || 'User'),
				status: anyQc ? 'pending_qc' : 'stored',
				lines: linesTagged,
				timeline: [],
				stockStored: !anyQc,
			};
			addTimeline(receipt.timeline, 'Tạo phiếu nhập', 'manager');
			if (anyQc) {
				addTimeline(receipt.timeline, 'Gửi QC (theo hàng hoá)', 'manager');
				if (directLines.length) {
					addTimeline(receipt.timeline, 'Nhập thẳng tồn kho (dòng không QC)', 'manager', directLines.length + ' dòng');
				}
			} else {
				addTimeline(receipt.timeline, 'Nhập thẳng tồn kho', 'manager');
			}

			var receipts = (d.receipts || []).slice();
			receipts.unshift(receipt);
			S.warehouseDataActions.setReceipts(whId, receipts);
			if (directLines.length) addStockFromReceiptLines(whId, directLines);

			closeModal();
			var rDlg = receiptDialog(receipt);
			openDialog(rDlg.title, rDlg.meta, rDlg.body, rDlg.foot);
		};

		form.onclick = function (e) {
			var t = e.target;
			if (t && t.getAttribute && t.getAttribute('data-mk-lines-del') === '1') {
				e.preventDefault();
				var row = t.closest('[data-mk-line="1"]');
				var bodyEl = form.querySelector('[data-mk-lines-body="1"]');
				if (row && bodyEl && bodyEl.children.length > 1) {
					var productSel = row.querySelector('[data-mk-line-product="1"]');
					var lotKeySel = row.querySelector('[data-mk-line-lotkey="1"]');
					destroyProductSelect2(productSel || lotKeySel);
					row.remove();
				}
			}
		};

		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
	}

	function openCreateInbound() {
		openModal(modalSchema('inbound'));
	}

	function openOutboundTypePicker() {
		openModal(modalSchema('outbound-type'));
	}

	function boot() {
		if (!qs('#mkWhPrototypeRoot')) return;
		S.hydrate();
		if (!renderHeader()) return;

		// Role select uses Prototype keys: qc / stock / manager
		bindReturnModal();
		ensureStockMoveMoreBound();
        bindBulkPasteOnce();

		qsa('.mk-wh-proto-tab').forEach(function (b) {
			b.addEventListener('click', function () {
				setActiveTab(b.getAttribute('data-tab'));
			});
		});

		// Role select removed — permissions from data-can-write / data-can-qc

		var auditBtn = qs('#mkWhAuditHistoryBtn');
		if (auditBtn) {
			auditBtn.addEventListener('click', function () {
				var active = qs('.mk-wh-proto-tab.is-active');
				var tabKey = active ? active.getAttribute('data-tab') : 'inbound';
				var auditTab = tabKey === 'outbound' ? 'outbound' : (tabKey === 'stock' ? 'stock' : 'inbound');
				openAuditHistoryModal(auditTab);
			});
		}

		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') return;
			if (document.body.classList.contains('mk-wh-audit-open')) {
				closeAuditHistoryModal();
				return;
			}
			var retModal = qs('#mkWhReturnModal');
			if (retModal && retModal.classList.contains('is-open')) {
				closeReturnModal();
				return;
			}
			var lb = qs('#mkWhQcLightbox');
			if (lb && lb.classList.contains('is-open')) {
				closeQcLightbox();
				return;
			}
			var dlg = qs('#mkWhProtoDialog');
			if (dlg && dlg.classList.contains('is-open')) {
				closeDialog();
			}
		});

		var resetBtn = qs('#mkWhProtoFilterReset');
		if (resetBtn) resetBtn.addEventListener('click', function () {
			var h = qs('#mkWhProtoFilterHsd');
			var s = qs('#mkWhProtoStockSearch');
			var p = qs('#mkWhProtoFilterPrice');
			var df = qs('#mkWhProtoFilterDateFrom');
			var dt = qs('#mkWhProtoFilterDateTo');
			if (h) h.value = 'all';
			if (s) s.value = '';
			if (p) p.value = 'all';
			if (df) df.value = '';
			if (dt) dt.value = '';
			syncStockSearchClear();
			renderStock();
		});
		['#mkWhProtoFilterHsd', '#mkWhProtoFilterPrice', '#mkWhProtoFilterDateFrom', '#mkWhProtoFilterDateTo'].forEach(function (sel) {
			var el = qs(sel);
			if (!el) return;
			el.addEventListener('change', renderStock);
		});
		var pushSheetBtn = qs('#mkWhProtoPushSheet');
if (pushSheetBtn) pushSheetBtn.addEventListener('click', pushStockToSheet);
		var stockSearch = qs('#mkWhProtoStockSearch');
		var stockSearchTimer = null;
		if (stockSearch) {
			stockSearch.addEventListener('input', function () {
				syncStockSearchClear();
				if (stockSearchTimer) clearTimeout(stockSearchTimer);
				stockSearchTimer = setTimeout(renderStock, 120);
			});
			stockSearch.addEventListener('keydown', function (e) {
				if (e.key === 'Escape') {
					stockSearch.value = '';
					syncStockSearchClear();
					if (stockSearchTimer) clearTimeout(stockSearchTimer);
					renderStock();
				}
			});
		}
		var stockSearchClear = qs('#mkWhProtoStockSearchClear');
		if (stockSearchClear) {
			stockSearchClear.addEventListener('click', function () {
				if (stockSearch) stockSearch.value = '';
				syncStockSearchClear();
				if (stockSearch) stockSearch.focus();
				renderStock();
			});
		}
		syncStockSearchClear();
        [
			{ p: 'In', render: renderInbounds },
			{ p: 'Out', render: renderOutbound },
		].forEach(function (cfg) {
			var p = cfg.p;
			var rerender = cfg.render;
			['Status', 'Type', 'From', 'To'].forEach(function (suffix) {
				var el = qs('#mkWh' + p + suffix);
				if (el) el.addEventListener('change', rerender);
			});
			var search = qs('#mkWh' + p + 'Search');
			var timer = null;
			if (search) {
				search.addEventListener('input', function () {
					syncListSearchClear(p);
					if (timer) clearTimeout(timer);
					timer = setTimeout(rerender, 120);
				});
				search.addEventListener('keydown', function (e) {
					if (e.key === 'Escape') {
						search.value = '';
						syncListSearchClear(p);
						if (timer) clearTimeout(timer);
						rerender();
					}
				});
			}
			var clear = qs('#mkWh' + p + 'SearchClear');
			if (clear) {
				clear.addEventListener('click', function () {
					if (search) { search.value = ''; search.focus(); }
					syncListSearchClear(p);
					rerender();
				});
			}
			var reset = qs('#mkWh' + p + 'Reset');
			if (reset) {
				reset.addEventListener('click', function () {
					['Status', 'Type'].forEach(function (suffix) {
						var el = qs('#mkWh' + p + suffix);
						if (el) el.value = 'all';
					});
					['Search', 'From', 'To'].forEach(function (suffix) {
						var el = qs('#mkWh' + p + suffix);
						if (el) el.value = '';
					});
					syncListSearchClear(p);
					rerender();
				});
			}
			syncListSearchClear(p);
		});
		var createBtn = qs('#mkWhProtoCreateBtn');
		if (createBtn) createBtn.addEventListener('click', function () {
			if (createBtn.disabled || createBtn.classList.contains('hide')) return;
			var active = qs('.mk-wh-proto-tab.is-active');
			var tabKey = active ? active.getAttribute('data-tab') : 'inbound';
			if (tabKey === 'inbound') {
				openCreateInbound();
			} else if (tabKey === 'outbound') {
				openOutboundTypePicker();
			} else if (tabKey === 'returns') {
				openReturnModal();
			}
		});

		/* ---------- Cảnh báo mã hàng lạ sau khi import ---------- */
		function showUnknownSkuWarning(unknown, skipped) {
			var list = unknown || [];
			if (!list.length) return;
			var max = 60;
			var shown = list.slice(0, max);
			var items = shown.map(function (u) {
				return '<li>' +
					'<b>' + escapeHtml(u.sku || '') + '</b>' +
					'<span>' + escapeHtml(u.name || '—') + '</span>' +
					(u.rows ? '<em>' + u.rows + ' dòng</em>' : '') +
				'</li>';
			}).join('');
			var more = list.length > max
				? '<li style="font-weight:700">… và ' + (list.length - max) + ' mã khác</li>'
				: '';
			var html = '<div class="mk-wh-import-warn">' +
				'<div>Các mã chưa có trong Hàng hoá đã được BỎ QUA (không tạo hàng hoá, không nhập tồn):</div>' +
				'<ul>' + items + more + '</ul>' +
				'</div>';
			// Overlay nhẹ, không dùng modal phiếu (form có field bắt buộc).
			var old = qs('#mkWhImportWarn');
			if (old) old.parentNode.removeChild(old);
			var box = document.createElement('div');
			box.id = 'mkWhImportWarn';
			box.className = 'mk-wh-import-warn-box';
			box.innerHTML =
				'<div class="mk-wh-import-warn-box__backdrop" data-mk-warn-close="1"></div>' +
				'<div class="mk-wh-import-warn-box__panel" role="dialog" aria-modal="true">' +
					'<header class="mk-wh-import-warn-box__head">' +
						'<h3>' +
							'<span class="mk-wh-import-warn-box__ic" aria-hidden="true">' +
								'<svg width="16" height="16" viewBox="0 0 24 24" fill="none">' +
									'<path d="M12 9v4" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>' +
									'<path d="M12 16.6h.01" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/>' +
									'<path d="M10.3 4.2 2.7 18a2 2 0 0 0 1.8 3h15a2 2 0 0 0 1.8-3L13.7 4.2a2 2 0 0 0-3.4 0Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>' +
								'</svg>' +
							'</span>' +
							'Cảnh báo: ' + (skipped || list.length) + ' mã hàng lạ' +
						'</h3>' +
						'<button type="button" class="mk-wh-import-warn-box__close" data-mk-warn-close="1" aria-label="Đóng">&times;</button>' +
					'</header>' +
					'<div class="mk-wh-import-warn-box__body">' + html +
						'<p class="mk-wh-import-warn__hint">Vui lòng tạo hàng hoá cho các mã trên rồi import lại file.</p>' +
					'</div>' +
					'<footer class="mk-wh-import-warn-box__foot">' +
						'<button type="button" class="mk-wh-proto-btn mk-wh-proto-btn--ghost" data-mk-warn-close="1">Đóng</button>' +
					'</footer>' +
				'</div>';
			document.body.appendChild(box);
			box.addEventListener('click', function (e) {
				var t = e.target;
				if (t && t.getAttribute && t.getAttribute('data-mk-warn-close') === '1') {
					if (box.parentNode) box.parentNode.removeChild(box);
				}
			});
		}

		/* ---------- Modal đối soát tồn kho ---------- */
		var reconModal = qs('#mkWhReconModal');
		var reconBody = qs('#mkWhReconBody');
		var reconKpis = qs('#mkWhReconKpis');
		var reconMeta = qs('#mkWhReconMeta');
		var reconBatchSel = qs('#mkWhReconBatch');
		var reconReload = qs('#mkWhReconReload');
		var reconHistory = qs('#mkWhReconHistory');
		var reconBtn = qs('#mkWhProtoReconcileBtn');

		function closeRecon() {
			if (!reconModal) return;
			reconModal.setAttribute('aria-hidden', 'true');
		}

		function reconFmtQty(v) {
			var n = Number(v) || 0;
			return n.toLocaleString('vi-VN');
		}

		/**
		 * Số liệu dạng pill bo tròn (0 → xám, âm → đỏ, dương → màu theo cột).
		 */
		function reconPill(val, kind) {
			var n = Number(val) || 0;
			var cls = 'mk-wh-recon__pill';
			if (n < 0) {
				cls += ' mk-wh-recon__pill--neg';
			} else if (n === 0 && kind !== 'end') {
				cls += ' mk-wh-recon__pill--zero';
			} else {
				cls += ' mk-wh-recon__pill--' + kind;
			}
			return '<span class="' + cls + '">' + reconFmtQty(n) + '</span>';
		}

		/**
		 * 4 thẻ KPI: Tồn đầu / Nhập / Xuất / Tồn cuối.
		 */
		function reconRenderKpis(summary) {
			if (!reconKpis) return;
			var sum = summary || {};
			var kpis = [
				['before', 'Tồn đầu', sum.qty_before],
				['in', 'Số lượng nhập', sum.qty_in],
				['out', 'Số lượng xuất', sum.qty_out],
				['after', 'Tồn cuối', sum.qty_after]
			];
			reconKpis.innerHTML = kpis.map(function (k) {
				return '<div class="mk-wh-recon__kpi mk-wh-recon__kpi--' + k[0] + '">' +
					'<div class="mk-wh-recon__kpi__label">' + k[1] + '</div>' +
					'<div class="mk-wh-recon__kpi__value">' + reconFmtQty(k[2]) + '</div>' +
					'</div>';
			}).join('');
		}

		function reconRender(res) {
			if (!reconBody) return;
			if (!res || res.success === false) {
				reconBody.innerHTML = '<p class="mk-wh-recon__empty">' +
					escapeHtml((res && res.message) || 'Chưa có dữ liệu để đối soát.') + '</p>';
				if (reconKpis) reconKpis.innerHTML = '';
				return;
			}
			var rows = res.rows || [];
			var sum = res.summary || {};
			var meta = 'Đợt import: ' + (res.batch_at || '—') +
				(res.batch_file ? ' · ' + res.batch_file : '') +
				' · Kỳ xuất: ' + (res.period_from || '—') + ' → ' + (res.period_to || '—');
			if (reconMeta) reconMeta.textContent = meta;

			if (!rows.length) {
				if (reconKpis) reconKpis.innerHTML = '';
				reconBody.innerHTML = '<p class="mk-wh-recon__empty">' +
					escapeHtml(res.message || 'Đợt import này không có mã hàng nào khớp với Hàng hoá.') + '</p>';
				return;
			}

			reconRenderKpis(sum);

			var html = '<table class="mk-wh-recon__table"><thead><tr>' +
				'<th>SKU</th><th>Tên hàng</th>' +
				'<th class="mk-wh-recon__num">Tồn đầu</th>' +
				'<th class="mk-wh-recon__num">Nhập</th>' +
				'<th class="mk-wh-recon__num">Xuất</th>' +
				'<th class="mk-wh-recon__num">Tồn cuối</th>' +
				'</tr></thead><tbody>';
			rows.forEach(function (r) {
				html += '<tr>' +
					'<td class="mk-wh-recon__sku">' + escapeHtml(r.sku || '') + '</td>' +
					'<td class="mk-wh-recon__name" title="' + escapeHtml(r.name || '') + '">' + escapeHtml(r.name || '—') + '</td>' +
					'<td class="mk-wh-recon__num">' + reconFmtQty(r.qty_before) + '</td>' +
					'<td class="mk-wh-recon__num">' + reconPill(r.qty_in, 'in') + '</td>' +
					'<td class="mk-wh-recon__num">' + reconPill(r.qty_out, 'out') + '</td>' +
					'<td class="mk-wh-recon__num">' + reconPill(r.qty_after, 'end') + '</td>' +
				'</tr>';
			});
			html += '</tbody></table>';
			if (res.hidden_count > 0) {
				html += '<p class="mk-wh-recon__note">Đã ẩn ' + res.hidden_count +
					' mã không có trong Hàng hoá (theo yêu cầu chỉ hiển thị mã đã tồn tại).</p>';
			}
			reconBody.innerHTML = html;
		}

		function reconFillBatches(batches, keepBatchId) {
			if (!reconBatchSel) return;
			var list = batches || [];
			if (!list.length) {
				reconBatchSel.innerHTML = '<option value="0">Chưa có đợt import</option>';
				return;
			}
			var selected = Number(keepBatchId) || 0;
			reconBatchSel.innerHTML = list.map(function (b) {
				var label = (b.created_at || '') + (b.file_name ? ' · ' + b.file_name : '');
				return '<option value="' + (b.batchid || 0) + '">' + escapeHtml(label) + '</option>';
			}).join('');
			if (selected) {
				reconBatchSel.value = String(selected);
			}
		}

		/**
		 * Lịch sử các file import tồn kho (mỗi đợt import = 1 batch).
		 * Bấm "Xem" → đổi đợt đối soát đang xem.
		 */
		function reconRenderHistory(batches, activeBatchId) {
			if (!reconHistory) return;
			var list = batches || [];
			if (!list.length) {
				reconHistory.innerHTML = '<p class="mk-wh-recon__empty">' +
					escapeHtml('Kho này chưa có lịch sử import file nào.') + '</p>';
				return;
			}
			var active = Number(activeBatchId) || 0;
			var html = '<div class="mk-wh-recon__history-head">' +
				'<span class="mk-wh-recon__history-title">Lịch sử file import</span>' +
				'<span class="mk-wh-recon__history-count">' + list.length + ' đợt</span>' +
				'</div>';
			html += '<div class="mk-wh-recon__history-wrap"><table class="mk-wh-recon__history-table"><thead><tr>' +
				'<th>Tên file</th>' +
				'<th>Thời gian</th>' +
				'<th>Người import</th>' +
				'<th class="mk-wh-recon__num">Số mã</th>' +
				'<th class="mk-wh-recon__num">Tồn đầu</th>' +
				'<th class="mk-wh-recon__num">Tồn cuối</th>' +
				'<th></th>' +
				'</tr></thead><tbody>';
			list.forEach(function (b) {
				var bid = Number(b.batchid) || 0;
				var isActive = active && bid === active;
				var fileName = b.file_name || '(không rõ tên file)';
				var user = b.created_by_name || '—';
				html += '<tr' + (isActive ? ' class="is-active"' : '') + '>' +
					'<td class="mk-wh-recon__history-file" title="' + escapeHtml(fileName) + '">' + escapeHtml(fileName) + '</td>' +
					'<td class="mk-wh-recon__history-time">' + escapeHtml(b.created_at || '—') + '</td>' +
					'<td class="mk-wh-recon__history-user">' + escapeHtml(user) + '</td>' +
					'<td class="mk-wh-recon__num">' + escText(formatStockQty(b.rows_count || 0)) + '</td>' +
					'<td class="mk-wh-recon__num">' + escText(formatStockQty(b.qty_before_total || 0)) + '</td>' +
					'<td class="mk-wh-recon__num">' + escText(formatStockQty(b.qty_after_total || 0)) + '</td>' +
					'<td class="mk-wh-recon__history-act">' +
						'<button type="button" class="mk-wh-recon__history-btn" data-mk-recon-batch="' + bid + '"' +
						(isActive ? ' disabled="disabled"' : '') + '>' + (isActive ? 'Đang xem' : 'Xem') + '</button>' +
					'</td>' +
				'</tr>';
			});
			html += '</tbody></table></div>';
			reconHistory.innerHTML = html;
		}

		function reconLoad(batchId) {
			var whId = getWhId();
			if (!whId || !S.warehouseDataActions || typeof S.warehouseDataActions.stockReconcile !== 'function') {
				showError('Chức năng đối soát chưa sẵn sàng (cần chế độ DB).');
				return;
			}
			if (reconBody) reconBody.innerHTML = '<p class="mk-wh-recon__empty">Đang tải…</p>';
			S.warehouseDataActions.stockReconcile(whId, batchId || 0).then(function (res) {
				reconRender(res);
				if (res && res.batches) {
				reconFillBatches(res.batches, (res && res.batchid) || batchId || 0);
			}
			reconRenderHistory(res && res.batches, (res && res.batchid) || batchId || 0);
		}).fail(function (err) {
			showError((err && err.message) ? err.message : 'Không tải được bảng đối soát.');
		});
	}

		function openRecon() {
			if (!reconModal) return;
			reconModal.setAttribute('aria-hidden', 'false');
			reconLoad(0);
		}

		if (reconBtn) {
			reconBtn.addEventListener('click', function () {
				if (reconBtn.disabled || reconBtn.classList.contains('hide')) return;
				openRecon();
			});
		}
		if (reconReload) {
			reconReload.addEventListener('click', function () {
				var bid = reconBatchSel ? Number(reconBatchSel.value) || 0 : 0;
				reconLoad(bid);
			});
		}
		if (reconBatchSel) {
			reconBatchSel.addEventListener('change', function () {
				reconLoad(Number(reconBatchSel.value) || 0);
			});
		}
		if (reconHistory) {
			reconHistory.addEventListener('click', function (e) {
				var t = e.target;
				if (!t || !t.getAttribute) return;
				var raw = t.getAttribute('data-mk-recon-batch');
				if (raw === null || raw === undefined || raw === '') return;
				var bid = Number(raw) || 0;
				if (!bid) return;
				if (reconBatchSel) {
					reconBatchSel.value = String(bid);
				}
				reconLoad(bid);
			});
		}
		if (reconModal) {
			reconModal.addEventListener('click', function (e) {
				var t = e.target;
				if (t && t.getAttribute && t.getAttribute('data-mk-recon-close') === '1') {
					closeRecon();
				}
			});
		}

		var importBtn = qs('#mkWhProtoImportStockBtn');
		var importFile = qs('#mkWhProtoImportStockFile');
		if (importBtn && importFile) {
			importBtn.addEventListener('click', function () {
				if (importBtn.disabled || importBtn.classList.contains('hide')) return;
				importFile.value = '';
				importFile.click();
			});
			importFile.addEventListener('change', function () {
				var file = importFile.files && importFile.files[0] ? importFile.files[0] : null;
				if (!file) return;
				var whId = getWhId();
				if (!whId) return;
				var name = String(file.name || '').toLowerCase();
				if (!/\.xlsx$/i.test(name)) {
					showError('Chỉ hỗ trợ file .xlsx (báo cáo Xuất–Nhập–Tồn).');
					importFile.value = '';
					return;
				}
				confirmCrm('Import tồn kho', [
					file.name,
					'Sẽ xóa tồn hiện tại của kho này rồi ghi lại theo Excel.',
					'Mã chưa có trong Hàng hoá sẽ KHÔNG được nhập tồn (không tạo hàng hoá mới) và sẽ được cảnh báo sau khi import.'
				]).then(function (ok) {
				if (!ok) {
					importFile.value = '';
					return;
				}
				importBtn.disabled = true;
				importBtn.textContent = 'Đang import…';
				var done = function () {
					importBtn.disabled = false;
					importBtn.textContent = 'Import Excel';
					importFile.value = '';
				};
				if (!(S.warehouseDataActions && typeof S.warehouseDataActions.importStockExcel === 'function')) {
					showError('Chức năng import chưa sẵn sàng (cần chế độ DB).');
					done();
					return;
				}
				S.warehouseDataActions.importStockExcel(whId, file, true).then(function (res) {
					var st = (res && res.stats) ? res.stats : {};
					var miss = (res && res.missing) ? res.missing : [];
					var unknown = (res && res.unknown_sku) ? res.unknown_sku : [];
					var skipped = st.skipped_unknown_sku || 0;
					var msg =
						'Import xong.\n' +
						'- Excel: ' + (st.excel || 0) + '\n' +
						'- Khớp hàng hoá: ' + (st.matched || 0) + '\n' +
						'- Thêm tồn: ' + (st.inserted || 0) + '\n' +
						'- Cập nhật tồn: ' + (st.updated || 0) + '\n' +
						'- Mã lạ (không có trong Hàng hoá, đã bỏ qua): ' + skipped;
					if (miss && miss.length) {
						msg += '\n\nKhông nhập được:\n- ' + miss.slice(0, 12).join('\n- ');
					}
					if (unknown && unknown.length) {
						msg += '\n\n⚠ Cảnh báo: ' + skipped + ' mã chưa có trong Hàng hoá đã được BỎ QUA (không tạo hàng hoá, không nhập tồn).\n' +
							'Hãy tạo hàng hoá cho các mã này rồi import lại.\n' +
							unknown.slice(0, 15).map(function (u) {
								return '- ' + (u.sku || '') + (u.name ? ' (' + u.name + ')' : '');
							}).join('\n');
					}
					var onlyErrors = (st.missing_sku || 0) > 0 && !(st.inserted || st.updated);
					crmNotify(msg, onlyErrors);
					if (unknown && unknown.length) {
						showUnknownSkuWarning(unknown, skipped);
					}
					renderAll();
					done();
				}).fail(function (err) {
					showError((err && err.message) ? err.message : 'Import thất bại.');
					done();
				});
				});
			});
		}

		var modal = qs('#mkWhProtoModal');
		if (modal) {
			modal.addEventListener('click', function (e) {
				var target = e.target;
				if (target && target.getAttribute && target.getAttribute('data-mk-close') === '1') {
					closeModal();
				}
			});
		}

		// Capture phase: block <a href="WhQcImage..."> navigation before default kicks in.
		document.addEventListener('click', function (e) {
			if (tryOpenQcImageFromEvent(e)) return;
		}, true);

		document.addEventListener('click', function (e) {
			var t = e.target;
			if (!t) return;

			// Support clicks on inner <span>/<svg> inside buttons.
			var actionEl = (t.closest && t.closest('[data-mk-action]')) || null;
			var closeEl = (t.closest && t.closest('[data-mk-dialog-close="1"]')) || null;
			if (closeEl) {
				closeDialog();
				return;
			}
			if (!actionEl || !actionEl.getAttribute) return;
			var action = actionEl.getAttribute('data-mk-action');
			var id = actionEl.getAttribute('data-id');
			if (!action) return;
			// Already handled in capture listener.
			if (
				action === 'qc-image-preview' ||
				action === 'qc-lightbox-close' ||
				action === 'qc-lightbox-prev' ||
				action === 'qc-lightbox-next' ||
				action === 'qc-lightbox-zoom-in' ||
				action === 'qc-lightbox-zoom-out' ||
				action === 'qc-lightbox-zoom-reset'
			) {
				return;
			}

			var whId = getWhId();
			if (!whId) return;
			var d = S.ensureData(whId);

			if (action === 'inbound-detail' && id) {
				if (S.useDb && S.useDb() && S.warehouseDataActions && typeof S.warehouseDataActions.refresh === 'function') {
					S.warehouseDataActions.refresh(whId).always(function () {
						var d0 = S.ensureData(whId);
						var r0 = (d0.receipts || []).find(function (x) { return x.id === id; });
						if (!r0) return;
						var dialog0 = receiptDialog(r0);
						openDialog(dialog0.title, dialog0.meta, dialog0.body, dialog0.foot);
					});
					return;
				}
				var r = (d.receipts || []).find(function (x) { return x.id === id; });
				if (!r) return;
				var dialog = receiptDialog(r);
				openDialog(dialog.title, dialog.meta, dialog.body, dialog.foot);
				return;
			}
			if (action === 'transfer-misa' && id) {
				var btn = actionEl;
				confirmThen('Gửi phiếu nhập ' + id + ' sang MISA thành Đơn mua hàng?\nHệ thống sẽ kèm dữ liệu phiếu MH nếu đã gắn mã.', function () {
					if (btn) btn.disabled = true;
					whApiPost({ mode: 'transfer_purchase_misa', code: id, whId: whId }).then(function (res) {
						if (btn) btn.disabled = false;
						var message = (res && res.message) || 'Đã gửi phiếu sang MISA thành Đơn mua hàng.';
						var chip = document.querySelector('[data-mk-misa-chip="1"]');
						if (chip) {
							var label = (res && res.misa_status) || 'Chờ kế toán';
							var refno = (res && res.misa_refno) || '';
							chip.textContent = 'MISA: ' + label + (refno ? ' · ' + refno : '');
							chip.className = 'mk-wh-grn-misa__chip is-' + ((res && res.misa_state) || 'pending');
						}
						if (S.warehouseDataActions && typeof S.warehouseDataActions.refresh === 'function') {
							S.warehouseDataActions.refresh(whId);
						}
						crmNotify(message, false);
					}).fail(function (err) {
						if (btn) btn.disabled = false;
						showError((err && err.message) || 'Không gửi được phiếu sang MISA.');
					});
				});
				return;
			}
			if (action === 'transfer-issue-misa' && id) {
				var issueBtn = actionEl;
				confirmThen('Gửi phiếu chuyển kho ' + id + ' sang MISA thành Chứng từ chuyển kho?', function () {
					if (issueBtn) issueBtn.disabled = true;
					whApiPost({ mode: 'transfer_issue_misa', code: id, whId: whId }).then(function (res) {
						if (issueBtn) issueBtn.disabled = false;
						var message = (res && res.message) || 'Đã gửi phiếu chuyển kho sang MISA.';
						var label = (res && res.misa_status) || 'Chờ kế toán';
						var refno = (res && res.misa_refno) || '';
						var chipCls = 'mk-wh-grn-misa__chip is-' + ((res && res.misa_state) || 'pending');
						document.querySelectorAll('[data-mk-misa-chip="' + id + '"]').forEach(function (el) {
							el.textContent = 'MISA: ' + label + (refno ? ' · ' + refno : '');
							el.className = chipCls;
						});
						if (S.warehouseDataActions && typeof S.warehouseDataActions.refresh === 'function') {
							S.warehouseDataActions.refresh(whId);
						}
						crmNotify(message, false);
					}).fail(function (err) {
						if (issueBtn) issueBtn.disabled = false;
						showError((err && err.message) || 'Không gửi được phiếu chuyển kho sang MISA.');
					});
				});
				return;
			}
			if (action === 'outward-issue-misa' && id) {
				var outwardBtn = actionEl;
				var outwardIssue = null;
				try {
					var outwardData = S.ensureData(whId);
					(outwardData.issues || []).some(function (row) {
						if (String(row.id) === String(id)) {
							outwardIssue = row;
							return true;
						}
						return false;
					});
				} catch (ignoreOutward) {
					outwardIssue = null;
				}
				var outwardType = outwardIssue ? String(outwardIssue.outboundType || 'internal') : 'internal';
				var outwardTypeLabel = outwardType === 'scrap' ? 'xuất huỷ' : 'xuất nội bộ';
				confirmThen('Gửi phiếu ' + outwardTypeLabel + ' ' + id + ' sang MISA thành Xuất kho?\nKho trên MISA sẽ theo đúng kho xuất của phiếu.', function () {
					if (outwardBtn) outwardBtn.disabled = true;
					whApiPost({ mode: 'outward_issue_misa', code: id, whId: whId }).then(function (res) {
						if (outwardBtn) outwardBtn.disabled = false;
						var message = (res && res.message) || ('Đã gửi phiếu ' + outwardTypeLabel + ' sang MISA.');
						var label = (res && res.misa_status) || 'Chờ kế toán';
						var refno = (res && res.misa_refno) || '';
						var chipCls = 'mk-wh-grn-misa__chip is-' + ((res && res.misa_state) || 'pending');
						document.querySelectorAll('[data-mk-misa-chip="' + id + '"]').forEach(function (el) {
							el.textContent = 'MISA: ' + label + (refno ? ' · ' + refno : '');
							el.className = chipCls;
						});
						if (S.warehouseDataActions && typeof S.warehouseDataActions.refresh === 'function') {
							S.warehouseDataActions.refresh(whId);
						}
						crmNotify(message, false);
					}).fail(function (err) {
						if (outwardBtn) outwardBtn.disabled = false;
						showError((err && err.message) || ('Không gửi được phiếu ' + outwardTypeLabel + ' sang MISA.'));
					});
				});
				return;
			}
			if (action === 'inbound-print' && id) {
				openInboundPrintPreview(id);
				return;
			}
			if (action === 'outbound-print' && id) {
				openOutboundPrintPreview(id);
				return;
			}
			if (action === 'return-detail' && id) {
				var slip = (d.returns || []).find(function (x) { return x.id === id || x.code === id; });
				openReturnDialog(slip);
				return;
			}
			if (action === 'return-confirm' && id) {
				var refundNote = (d.returns || []).some(function (x) { return (x.id === id || x.code === id) && x.refund; })
					? '\nPhiếu có hoàn tiền: số đã thu trên đơn sẽ giảm.'
					: '';
				confirmThen('Xác nhận nhập kho phiếu ' + id + '?\nHàng sẽ cộng vào tồn kho.' + refundNote, function () {
					if (!S.returnActions) return;
					S.returnActions.confirm(whId, id).then(function () {
						closeDialog();
						refreshWarehouseUi();
					}).fail(function (err) {
						showError((err && err.message) || 'Không xác nhận được phiếu.');
					});
				});
				return;
			}
			if (action === 'return-cancel' && id) {
				confirmThen('Hủy phiếu ' + id + '?', function () {
					if (!S.returnActions) return;
					S.returnActions.cancel(whId, id).then(function () {
						closeDialog();
						refreshWarehouseUi();
					}).fail(function (err) {
						showError((err && err.message) || 'Không hủy được phiếu.');
					});
				});
				return;
			}
			if (action === 'return-print' && id) {
				window.open(returnPrintUrl(id, true), '_blank');
				return;
			}
			if (action === 'outbound-cancel' && id) {
				if (!isWarehouseOps(getRole())) {
					showError('Bạn không có quyền huỷ phiếu xuất.');
					return;
				}
				var cancelIssue = (d.issues || []).find(function (x) { return x.id === id; });
				if (!cancelIssue || !canCancelOutboundIssue(cancelIssue.status)) {
					showError('Chỉ huỷ được phiếu ở trạng thái Chờ soạn, Đang soạn hoặc Đã soạn.');
					return;
				}
				confirmThen('Huỷ phiếu xuất ' + id + '?\nTồn kho đã trừ (nếu có) sẽ được hoàn lại.', function () {
				if (S.useDb && S.useDb() && S.warehouseDataActions && typeof S.warehouseDataActions.issueAction === 'function') {
					S.warehouseDataActions
						.issueAction(whId, id, 'issue-cancel', getRole(), 'Huỷ xuất kho')
						.then(function () {
							closeDialog();
							refreshWarehouseUi();
						})
						.fail(function (err) {
							showError((err && err.message) || 'Không huỷ được phiếu xuất.');
						});
					return;
				}
				patchIssue(id, function (i) {
					if (i.stockDeducted) {
						creditStockToWarehouse(whId, i.lines || []);
						i.stockDeducted = false;
					}
					if ((i.outboundType || '') === 'transfer' && i.stockCreditedTo) {
						deductStockFromIssueLines(i.stockCreditedTo, i.lines || []);
						i.stockCreditedTo = '';
					}
					i.status = 'cancelled';
					addTimeline(i.timeline, 'Huỷ phiếu xuất', getRole(), 'Huỷ xuất kho');
					return i;
				});
				refreshWarehouseUi();
				});
				return;
			}
			if (action === 'qc-record' && id) {
				if (S.useDb && S.useDb() && S.warehouseDataActions && typeof S.warehouseDataActions.refresh === 'function') {
					S.warehouseDataActions.refresh(whId).always(function () {
						var d1 = S.ensureData(whId);
						var r1 = (d1.receipts || []).find(function (x) { return x.id === id; });
						if (!r1) return;
						var dialog1 = receiptDialog(r1);
						openDialog(dialog1.title, dialog1.meta, dialog1.body, dialog1.foot);
					});
					return;
				}
				var r2 = (d.receipts || []).find(function (x) { return x.id === id; });
				if (!r2) return;
				var dialog2 = receiptDialog(r2);
				openDialog(dialog2.title, dialog2.meta, dialog2.body, dialog2.foot);
				return;
			}
			if (action === 'outbound-detail' && id) {
				if (S.useDb && S.useDb() && S.warehouseDataActions && typeof S.warehouseDataActions.refresh === 'function') {
					S.warehouseDataActions.refresh(whId).always(function () {
						var d2 = S.ensureData(whId);
						var issue2 = (d2.issues || []).find(function (x) { return x.id === id; });
						if (!issue2) return;
						var dlg2 = issueDialog(issue2);
						openDialog(dlg2.title, dlg2.meta, dlg2.body, dlg2.foot);
					});
					return;
				}
				var issue = (d.issues || []).find(function (x) { return x.id === id; });
				if (!issue) return;
				var dlg = issueDialog(issue);
				openDialog(dlg.title, dlg.meta, dlg.body, dlg.foot);
				return;
			}

			if (id && action === 'qc-image-delete') {
				if (!(S.useDb && S.useDb())) {
					showError('Xóa ảnh cần chế độ lưu database.');
					return;
				}
				var imageId = actionEl.getAttribute('data-image-id') || '';
				if (!imageId) return;
				confirmThen('Xóa ảnh này?', function () {
					S.warehouseDataActions
						.deleteQcImage(whId, id, imageId)
						.then(function (res) {
							reopenReceiptDialog(whId, id, res);
						})
						.fail(function (err) {
							showError((err && err.message) || 'Không xóa được ảnh.');
						});
				});
				return;
			}
			if (id && action === 'qc-update') {
				if (!canDoQc()) {
					showError('Bạn không có quyền cập nhật ghi nhận QC.');
					return;
				}
				if (!(S.useDb && S.useDb())) {
					showError('Cập nhật ghi nhận cần chế độ lưu database.');
					return;
				}
				var qcNote = readQcNoteFromDialog(actionEl);
				S.warehouseDataActions
					.updateQcRecord(whId, id, getRole(), qcNote)
					.then(function (res) {
						reopenReceiptDialog(whId, id, res);
					})
					.fail(function (err) {
						showError((err && err.message) || 'Không cập nhật được ghi nhận QC.');
					});
				return;
			}

			// Receipt actions
			if (id && (action === 'send-qc' || action === 'qc-pass' || action === 'qc-fail' || action === 'mgr-approve' || action === 'store' || action === 'receipt-revert')) {
				var role = getRole();
				var receiptTarget = actionEl.getAttribute('data-target') || '';
				if (action === 'receipt-revert') {
					if (!receiptTarget) return;
					var receiptStepLabel = '';
					RECEIPT_PATH.forEach(function (s) {
						if (s.key === receiptTarget) receiptStepLabel = s.label;
					});
					confirmThen('Quay lại bước "' + (receiptStepLabel || receiptTarget) + '"?\nThao tác sẽ được ghi vào lịch sử.', runReceiptAction);
					return;
				}
				runReceiptAction();
				return;
				function runReceiptAction() {
				if (S.useDb && S.useDb()) {
					var note = '';
					if (action === 'qc-pass' || action === 'qc-fail') {
						note = readQcNoteFromDialog(actionEl);
					}
					S.warehouseDataActions
						.receiptAction(whId, id, action, role, note, receiptTarget)
						.then(function (res) {
							closeDialog();
							refreshWarehouseUi();
							reopenReceiptDialog(whId, id, res);
						})
						.fail(function (err) {
							showError((err && err.message) || 'Không cập nhật được phiếu nhập.');
						});
					return;
				}
				patchReceipt(id, function (r) {
					if (action === 'send-qc') {
						r.status = 'pending_qc';
						addTimeline(r.timeline, 'Gửi QC kiểm tra', role);
					} else if (action === 'qc-pass') {
						var note = readQcNoteFromDialog(actionEl);
						r.status = 'qc_passed';
						r.qc = { result: 'pass', note: note, at: S.nowISO(), by: 'QC Minh' };
						r.lines = (r.lines || []).map(function (l) { return Object.assign({}, l, { qcResult: 'pass', passedQty: l.qty }); });
						addTimeline(r.timeline, 'QC đạt', role, note || undefined);
					} else if (action === 'qc-fail') {
						var note2 = readQcNoteFromDialog(actionEl);
						r.status = 'qc_failed';
						r.qc = { result: 'fail', note: note2, at: S.nowISO(), by: 'QC Minh' };
						r.lines = (r.lines || []).map(function (l) { return Object.assign({}, l, { qcResult: 'fail', passedQty: 0 }); });
						addTimeline(r.timeline, 'QC không đạt', role, note2 || undefined);
					} else if (action === 'mgr-approve') {
						r.status = 'approved';
						addTimeline(r.timeline, 'Duyệt phiếu', role);
					} else if (action === 'store') {
						var storeLines = (r.lines || []).filter(function (l) {
							return !l.stocked && (l.needsQc || l.qc !== 'skip');
						});
						// Fallback legacy: if no stocked flags, store all once.
						if (!storeLines.length && !(r.lines || []).some(function (l) { return l.stocked; }) && !r.stockStored) {
							storeLines = r.lines || [];
						}
						addStockFromReceiptLines(whId, storeLines);
						r.lines = (r.lines || []).map(function (l) {
							return Object.assign({}, l, { stocked: true });
						});
						r.stockStored = true;
						r.status = 'stored';
						addTimeline(r.timeline, 'Đã nhập kho', role, formatLocationNote(r.lines));
					} else if (action === 'receipt-revert' && receiptTarget) {
						var fromRaw = String(r.status || '');
						var toRaw = String(receiptTarget || '');
						if (fromRaw === 'qc_failed') {
							if (toRaw !== 'pending_qc' && toRaw !== 'draft') {
								return r;
							}
							if (toRaw === 'pending_qc') {
								delete r.qc;
							}
							r.status = toRaw;
							addTimeline(r.timeline, 'Quay lại: ' + (receiptStepLabel || toRaw), role, 'Từ QC không đạt');
							return r;
						}
						var fromN = normalizeReceiptPathStatus(fromRaw);
						var toN = normalizeReceiptPathStatus(toRaw);
						var fromI = pathIndex(RECEIPT_PATH, fromN);
						var toI = pathIndex(RECEIPT_PATH, toN);
						var storedI = pathIndex(RECEIPT_PATH, 'stored');
						var pendingQcI = pathIndex(RECEIPT_PATH, 'pending_qc');
						if (fromI >= 0 && toI >= 0 && toI < fromI) {
							if (fromI >= storedI && toI < storedI && (r.stockStored || fromN === 'stored')) {
								deductStockFromIssueLines(whId, r.lines || []);
								r.stockStored = false;
							}
							if (toI <= pendingQcI) {
								delete r.qc;
							}
							var toLabel = RECEIPT_PATH[toI] ? RECEIPT_PATH[toI].label : toN;
							var fromLabel = RECEIPT_PATH[fromI] ? RECEIPT_PATH[fromI].label : fromN;
							r.status = toN;
							addTimeline(r.timeline, 'Quay lại: ' + toLabel, role, 'Từ ' + fromLabel);
						}
					}
					return r;
				});
				refreshWarehouseUi();
				reopenReceiptDialog(whId, id);
				}
			}

			// Issue actions
			if (id && (action === 'issue-submit' || action === 'issue-start-pick' || action === 'issue-finish-pick' || action === 'issue-ship' || action === 'issue-approve' || action === 'issue-reject' || action === 'issue-cancel' || action === 'issue-revert')) {
				var role2 = getRole();
				var targetStatus = actionEl.getAttribute('data-target') || '';
				if (action === 'issue-revert') {
					if (!targetStatus) return;
					var stepLabel = '';
					ISSUE_PATH.forEach(function (s) {
						if (s.key === targetStatus) stepLabel = s.label;
					});
					confirmThen('Quay lại bước "' + (stepLabel || targetStatus) + '"?\nThao tác sẽ được ghi vào lịch sử.', runIssueAction);
					return;
				}
				runIssueAction();
				return;
				function runIssueAction() {
				if (S.useDb && S.useDb()) {
					var reasonDb = '';
					if (action === 'issue-reject') {
						var rsDb = qs('[data-mk-reject-reason="1"]');
						reasonDb = rsDb ? String(rsDb.value || '').trim() : '';
					}
					S.warehouseDataActions
						.issueAction(whId, id, action, role2, reasonDb, targetStatus)
						.then(function (res) {
							closeDialog();
							refreshWarehouseUi();
							reopenIssueDialog(whId, id, res);
						})
						.fail(function (err) {
							showError((err && err.message) || 'Không cập nhật được phiếu xuất.');
						});
					return;
				}
				patchIssue(id, function (i) {
					if (action === 'issue-submit') {
						i.status = 'waiting_print';
						addTimeline(i.timeline, 'Chờ soạn', role2);
					} else if (action === 'issue-start-pick' || action === 'issue-approve') {
						i.status = 'picking';
						addTimeline(i.timeline, 'Bắt đầu soạn hàng', role2);
					} else if (action === 'issue-finish-pick') {
						if (!i.stockDeducted) {
							deductStockFromIssueLines(whId, i.lines || []);
							i.stockDeducted = true;
							if ((i.outboundType || '') === 'transfer' && i.toWarehouseId && !i.stockCreditedTo) {
								creditStockToWarehouse(i.toWarehouseId, i.lines || []);
								i.stockCreditedTo = i.toWarehouseId;
							}
						}
						i.status = 'packed';
						addTimeline(i.timeline, 'Đã soạn hàng', role2);
					} else if (action === 'issue-reject') {
						var rs = qs('[data-mk-reject-reason="1"]');
						var reason = rs ? String(rs.value || '').trim() : '';
						i.status = 'rejected';
						addTimeline(i.timeline, 'Từ chối phiếu', role2, reason || 'Không nêu lý do');
					} else if (action === 'issue-cancel') {
						if (i.stockDeducted) {
							creditStockToWarehouse(whId, i.lines || []);
							i.stockDeducted = false;
						}
						if ((i.outboundType || '') === 'transfer' && i.stockCreditedTo) {
							deductStockFromIssueLines(i.stockCreditedTo, i.lines || []);
							i.stockCreditedTo = '';
						}
						i.status = 'cancelled';
						addTimeline(i.timeline, 'Huỷ phiếu xuất', role2, 'Huỷ xuất kho');
					} else if (action === 'issue-ship') {
						i.status = 'shipped';
						addTimeline(i.timeline, 'Đã giao hàng', role2);
					} else if (action === 'issue-revert' && targetStatus) {
						var fromN = normalizeIssuePathStatus(i.status);
						var toN = normalizeIssuePathStatus(targetStatus);
						var fromI = pathIndex(ISSUE_PATH, fromN);
						var toI = pathIndex(ISSUE_PATH, toN);
						var packedI = pathIndex(ISSUE_PATH, 'packed');
						if (fromI >= 0 && toI >= 0 && toI < fromI) {
							if (fromI >= packedI && toI < packedI) {
								if (i.stockDeducted) {
									creditStockToWarehouse(whId, i.lines || []);
									i.stockDeducted = false;
								}
								if ((i.outboundType || '') === 'transfer' && i.stockCreditedTo) {
									deductStockFromIssueLines(i.stockCreditedTo, i.lines || []);
									i.stockCreditedTo = '';
								}
							}
							var toLabel = ISSUE_PATH[toI] ? ISSUE_PATH[toI].label : toN;
							var fromLabel = ISSUE_PATH[fromI] ? ISSUE_PATH[fromI].label : fromN;
							i.status = toN;
							addTimeline(i.timeline, 'Quay lại: ' + toLabel, role2, 'Từ ' + fromLabel);
						}
					}
					return i;
				});
				refreshWarehouseUi();
				reopenIssueDialog(whId, id);
				}
			}
		});

		S.subscribe(function () {
			renderHeader();
			updateRoleBanner();
			renderAll();
		});

		var initialTab = readPersistedWhTab();
		setActiveTab(initialTab);
		renderAll();
		ensureQcLightboxEl();
		if (S.useDb && S.useDb() && S.warehouseDataActions && S.warehouseDataActions.refresh && getWhId()) {
			S.warehouseDataActions.refresh(getWhId());
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();