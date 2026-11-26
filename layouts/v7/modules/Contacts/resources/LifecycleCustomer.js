/*+***********************************************************************************
 * Quản lý vòng đời khách hàng — JS
 *
 * Danh sách khách + giai đoạn vòng đời · bộ lọc · phân trang
 * Panel admin: bộ giai đoạn + mapping tag → giai đoạn + ngưỡng cảnh báo
 ************************************************************************************/

(function () {
	"use strict";

	if (window.MkLifecycleCustomer) {
		return;
	}

	var API = "index.php?module=Contacts&action=LifecycleApi";
	var WRITE_MODES = ["save_stage", "delete_stage", "save_map", "delete_map", "save_manual", "save_thresholds"];
	var PAGE_SIZE = 50;

	var root = null;
	var state = {
		stage: "",
		business_model: "",
		owner_id: 0,
		idle_days: 0,
		care_state: "",
		alert: "",
		keyword: "",
		offset: 0,
		total: 0,
		rows: [],
		seeAll: false,
		isAdmin: false,
		stages: [],
		tags: [],
		map: [],
		thresholds: {},
		thresholdCatalog: {},
		thresholdTab: "stage",
		thresholdDraft: {},
		ownerNames: {},
		tagSearch: "",
		editingStage: "",
	};

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	function $(sel, ctx) {
		return (ctx || root).querySelector(sel);
	}

	function $$(sel, ctx) {
		return Array.prototype.slice.call((ctx || root).querySelectorAll(sel));
	}

	function esc(str) {
		return String(str == null ? "" : str)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	}

	function money(v) {
		var n = Number(v || 0);
		if (!isFinite(n)) { n = 0; }
		return n.toLocaleString("vi-VN");
	}

	function num(v) {
		var n = parseInt(v, 10);
		return isNaN(n) ? 0 : n;
	}

	function fmtDate(value) {
		var s = String(value || "").trim();
		if (s === "") { return "—"; }
		var m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
		if (m) { return m[3] + "/" + m[2] + "/" + m[1]; }
		return s;
	}

	function fmtDateTime(value) {
		var s = String(value || "").trim();
		if (s === "") { return "—"; }
		var m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
		if (m) { return m[3] + "/" + m[2] + "/" + m[1] + " " + m[4] + ":" + m[5]; }
		return fmtDate(s);
	}

	function toast(msg, isError) {
		var el = $("#mk-lc-toast");
		if (!el) { return; }
		el.textContent = String(msg || "");
		el.className = "mk-lc-toast" + (isError ? " is-error" : "");
		el.hidden = false;
		clearTimeout(el.__timer);
		el.__timer = setTimeout(function () { el.hidden = true; }, 3200);
	}

	function api(mode, payload, cb, errCb) {
		var body = payload || {};
		body.mode = mode;
		var isWrite = WRITE_MODES.indexOf(mode) >= 0;

		function normalize(res) {
			if (res && res.result && typeof res.result === 'object') {
				res = res.result;
			}
			if (!res || typeof res !== 'object') {
				if (errCb) { errCb("Phản hồi không hợp lệ."); }
				return;
			}
			if (res.success === false) {
				var msg = res.error || res.message || "Không xử lý được.";
				if (typeof msg === 'object') { msg = msg.message || JSON.stringify(msg); }
				if (errCb) { errCb(String(msg)); } else { toast(String(msg), true); }
				return;
			}
			cb(res);
		}

		function fail(xhr) {
			var msg = "Không kết nối được máy chủ.";
			if (xhr && xhr.responseText) {
				var t = String(xhr.responseText).trim();
				if (t === "Invalid request") {
					msg = "Phiên làm việc hết hạn hoặc thiếu token CSRF. Tải lại trang rồi thử lại.";
				} else {
					try {
						var parsed = JSON.parse(t);
						msg = parsed.error || parsed.message || msg;
					} catch (e) { /* giữ msg mặc định */ }
				}
			}
			if (errCb) { errCb(String(msg)); } else { toast(String(msg), true); }
		}

		if (!isWrite) {
			jQuery.ajax({
				url: API,
				type: "GET",
				dataType: "json",
				cache: false,
				data: body
			}).done(normalize).fail(fail);
			return;
		}

		var fd = new FormData();
		Object.keys(body).forEach(function (k) {
			var v = body[k];
			if (v === undefined || v === null) { return; }
			if (Array.isArray(v)) {
				v.forEach(function (item) { fd.append(k + "[]", item); });
			} else {
				fd.append(k, v);
			}
		});
		jQuery.ajax({
			url: API,
			type: "POST",
			data: fd,
			processData: false,
			contentType: false,
			cache: false
		}).done(normalize).fail(fail);
	}

	/* ------------------------------------------------------------------ */
	/* Render bảng                                                         */
	/* ------------------------------------------------------------------ */

	function stageCell(row) {
		var src = row.stage_source || "auto";
		var title = "";
		if (src === "manual") { title = "Ghi đè tay — bấm để chọn giai đoạn"; }
		else if (src === "rule") { title = "Theo tag trong Quản lý rule — bấm để chọn giai đoạn"; }
		else { title = "Tự tính từ lịch sử mua nguyên liệu — bấm để chọn giai đoạn"; }
		var opts = '<option value="">— Tự tính —</option>';
		state.stages.forEach(function (s) {
			opts += '<option value="' + esc(s.code) + '"' + (s.code === row.stage ? ' selected' : '') + '>' + esc(s.label) + '</option>';
		});
		return '<select class="mk-lc-badge mk-lc-badge--' + esc(src) + '" title="' + esc(title) + '"'
			+ ' data-stage-select="' + num(row.contactid) + '">' + opts + '</select>';
	}

	function alertsCell(row) {
		if (!row.alerts || !row.alerts.length) {
			return '<span class="mk-lc-alert-none">—</span>';
		}
		return row.alerts.map(function (a) {
			return '<span class="mk-lc-alert mk-lc-alert--' + esc(a.level) + '">' + esc(a.label) + '</span>';
		}).join(" ");
	}

	function customerCell(row) {
		var meta = '<span class="mk-lc-meta">';
		if (row.business_model) {
			meta += '<span class="mk-lc-chip mk-lc-chip--model"><span class="fa fa-briefcase" aria-hidden="true"></span>'
				+ esc(row.business_model) + '</span>';
		}
		var owner = state.ownerNames[row.ownerid];
		if (owner) {
			meta += '<span class="mk-lc-chip mk-lc-chip--owner"><span class="fa fa-user" aria-hidden="true"></span>'
				+ esc(owner) + '</span>';
		}
		meta += '</span>';
		return '<td class="mk-lc-cell-customer">'
			+ '<a href="' + esc(contactListFocusUrl(row.contactid)) + '" class="mk-lc-name">' + esc(row.name) + '</a>'
			+ '<span class="mk-lc-code">' + esc(row.code) + '</span>'
			+ (row.phone ? '<span class="mk-lc-phone">' + esc(row.phone) + '</span>' : '')
			+ meta
			+ '</td>';
	}

	function purchaseCell(row) {
		var main = num(row.orders) + ' đơn';
		var sub = money(row.amount);
		return '<td><span class="mk-lc-pur">'
			+ '<span class="mk-lc-pur__main">' + main + '</span>'
			+ '<span class="mk-lc-pur__sub">' + sub + '</span>'
			+ '</span></td>';
	}

	function careCell(row) {
		var lastCare = row.last_care_at
			? fmtDateTime(row.last_care_at) + (row.days_since_care !== null && row.days_since_care !== undefined
				? ' <span class="mk-lc-dim">(' + num(row.days_since_care) + ' ngày)</span>' : '')
			: '<span class="mk-lc-dim">Chưa có</span>';
		var next = row.next_action
			? '<span class="mk-lc-care__next"><span class="fa fa-flag-checkered" aria-hidden="true"></span>'
				+ esc(row.next_action) + '</span>'
			: '<span class="mk-lc-care__next mk-lc-dim"><span class="fa fa-flag-checkered" aria-hidden="true"></span>'
				+ 'Chưa có việc cần làm</span>';
		return '<td><span class="mk-lc-care">'
			+ '<span class="mk-lc-care__row"><span class="mk-lc-care__date">' + lastCare + '</span></span>'
			+ next
			+ '</span></td>';
	}

	function renderRows(rows) {
		var tbody = $("#mk-lc-tbody");
		if (!tbody) { return; }
		if (!rows.length) {
			tbody.innerHTML = "";
			$("#mk-lc-empty").hidden = false;
			return;
		}
		$("#mk-lc-empty").hidden = true;
		tbody.innerHTML = rows.map(function (row) {
			var lastBuy = row.last_buy_day
				? fmtDate(row.last_buy_day) + (row.days_since_buy !== null && row.days_since_buy !== undefined
					? ' <span class="mk-lc-dim">(' + num(row.days_since_buy) + ' ngày)</span>' : '')
				: '<span class="mk-lc-dim">Chưa từng mua</span>'
					+ (row.idle_days ? ' <span class="mk-lc-dim">(' + num(row.idle_days) + ' ngày)</span>' : '');
			return '<tr data-contact-id="' + num(row.contactid) + '">'
				+ customerCell(row)
				+ '<td>' + stageCell(row) + '</td>'
				+ purchaseCell(row)
				+ '<td>' + lastBuy + '</td>'
				+ careCell(row)
				+ '<td class="mk-lc-cell-alerts">' + alertsCell(row) + '</td>'
				+ '</tr>';
		}).join("");
	}

	function renderPager() {
		var info = $("#mk-lc-pager-info");
		if (!info) { return; }
		var from = state.total === 0 ? 0 : state.offset + 1;
		var to = Math.min(state.offset + PAGE_SIZE, state.total);
		info.textContent = from + "–" + to + " / " + state.total;
		$("#mk-lc-prev").disabled = state.offset <= 0;
		$("#mk-lc-next").disabled = state.offset + PAGE_SIZE >= state.total;
	}

	function renderStageBadges(counts) {
		$$("[data-stage-badge]").forEach(function (el) {
			var key = el.getAttribute("data-stage-badge");
			el.textContent = num(counts && counts[key] ? counts[key] : 0);
		});
	}

	/* ------------------------------------------------------------------ */
	/* Thẻ số liệu tổng quan                                              */
	/* ------------------------------------------------------------------ */

	var STAT_LABELS = {
		"chua_mua_gi": "Chưa mua nguyên liệu",
		"lau_khong_mua": "Lâu không mua",
		"cham_soc_lau": "Chăm sóc lâu",
		"chua_co_viec": "Chưa có việc cần làm"
	};

	function renderStats(stats) {
		$$("[data-stat-value]").forEach(function (el) {
			var key = el.getAttribute("data-stat-value");
			el.textContent = num(stats && stats[key] !== undefined ? stats[key] : 0);
		});
		$$("[data-stat-alert]").forEach(function (btn) {
			var code = btn.getAttribute("data-stat-alert") || "";
			btn.classList.toggle("is-active", code !== "" && state.alert === code);
		});
	}

	function setAlertFilter(code) {
		state.alert = (code && state.alert === code) ? "" : (code || "");
		var field = $("#mk-lc-alert-field");
		var label = $("[data-alert-label]");
		if (field) {
			field.hidden = !state.alert;
			if (!state.alert) {
				field.setAttribute("hidden", "hidden");
			} else {
				field.removeAttribute("hidden");
			}
		}
		if (label) {
			label.textContent = state.alert ? (STAT_LABELS[state.alert] || state.alert) : "";
		}
		reload();
	}

	function contactListFocusUrl(contactId) {
		return "index.php?module=Contacts&view=List&app=SALES&mk_focus="
			+ encodeURIComponent(String(contactId || ""));
	}

	/* Ghi lại giá trị các ô ngưỡng đang hiển thị vào nháp */
	function collectThresholdDraft() {
		$$("[data-threshold]").forEach(function (inp) {
			state.thresholdDraft[inp.getAttribute("data-threshold")] = inp.value;
		});
	}

	/* ------------------------------------------------------------------ */
	/* Load danh sách                                                      */
	/* ------------------------------------------------------------------ */

	var loadToken = 0;

	function load() {
		var token = ++loadToken;
		var countEl = $("#mk-lc-count");
		if (countEl) { countEl.textContent = "Đang tải…"; }

		api("list", {
			stage: state.stage,
			business_model: state.business_model,
			owner_id: state.seeAll ? state.owner_id : 0,
			idle_days: state.idle_days,
			care_state: state.care_state,
			alert: state.alert,
			keyword: state.keyword,
			limit: PAGE_SIZE,
			offset: state.offset
		}, function (res) {
			if (token !== loadToken) { return; }
			state.rows = res.rows || [];
			state.total = num(res.total);
			state.seeAll = num(res.see_all) === 1;
			if (Array.isArray(res.stages) && res.stages.length) {
				state.stages = res.stages;
			}
			if (Array.isArray(res.models)) {
				state.ownerNames = {};
				res.models.forEach(function (u) { state.ownerNames[u.id] = u.name; });
			}
			renderRows(state.rows);
			renderStageBadges(res.stage_counts || {});
			renderStats(res.stats || {});
			renderPager();
			if (countEl) {
				countEl.textContent = state.total + " khách hàng";
			}
		}, function (msg) {
			if (token !== loadToken) { return; }
			if (countEl) { countEl.textContent = "Không tải được"; }
			toast(msg, true);
		});
	}

	function reload() {
		state.offset = 0;
		load();
	}

	/* ------------------------------------------------------------------ */
	/* Panel giai đoạn + mapping                                           */
	/* ------------------------------------------------------------------ */

	function renderStageList() {
		var box = $("#mk-lc-stage-list");
		if (!box) { return; }
		if (!state.stages.length) {
			box.innerHTML = '<p class="mk-lc-dim">Chưa có giai đoạn nào.</p>';
			return;
		}
		box.innerHTML = state.stages.map(function (s) {
			return '<div class="mk-lc-stage-item' + (s.is_active ? '' : ' is-off') + '" data-stage-code="' + esc(s.code) + '">'
				+ '<button type="button" class="mk-lc-stage-item__main" data-edit-stage="' + esc(s.code) + '">'
				+ '<span class="mk-lc-stage-item__label">' + esc(s.label) + '</span>'
				+ '<span class="mk-lc-stage-item__src">' + (s.source === 'rule' ? 'Theo tag' : 'Tự tính') + '</span>'
				+ '</button>'
				+ '<button type="button" class="mk-lc-stage-item__del" data-del-stage="' + esc(s.code) + '" title="Ẩn giai đoạn">&times;</button>'
				+ '</div>';
		}).join("");
	}

	function renderMap() {
		var box = $("#mk-lc-map-list");
		if (!box) { return; }
		var mapByTag = {};
		state.map.forEach(function (m) { mapByTag[m.tag_id] = m.stage_code; });

		var tags = state.tags.slice();
		if (state.tagSearch) {
			var q = state.tagSearch.toLowerCase();
			tags = tags.filter(function (t) {
				return String(t.name).toLowerCase().indexOf(q) >= 0
					|| String(t.id).toLowerCase().indexOf(q) >= 0
					|| String(t.category || '').toLowerCase().indexOf(q) >= 0;
			});
		}
		if (!tags.length) {
			box.innerHTML = '<p class="mk-lc-dim">Không có tag phù hợp.</p>';
			return;
		}
		var options = state.stages.map(function (s) {
			return '<option value="' + esc(s.code) + '">' + esc(s.label) + '</option>';
		}).join("");
		box.innerHTML = tags.map(function (t) {
			var cur = mapByTag[t.id] || "";
			return '<div class="mk-lc-map-row">'
				+ '<div class="mk-lc-map-row__info">'
				+ '<span class="mk-lc-map-row__name">' + esc(t.name) + '</span>'
				+ '<span class="mk-lc-map-row__cat">' + esc(t.category || '—') + '</span>'
				+ '</div>'
				+ '<select class="mk-lc-select mk-lc-map-row__select" data-map-tag="' + esc(t.id) + '">'
				+ '<option value="">— Không map —</option>'
				+ options
				+ '</select>'
				+ '</div>';
		}).join("");
		$$("[data-map-tag]").forEach(function (sel) {
			sel.value = mapByTag[sel.getAttribute("data-map-tag")] || "";
		});
	}

	function loadStages() {
		if (window.MkLifecycleStageMap && typeof window.MkLifecycleStageMap.render === "function") {
			window.MkLifecycleStageMap.render("#mk-lc-stage-map-mount", function (res) {
				state.stages = res.stages || [];
				state.map = res.map || [];
				state.thresholds = res.thresholds || {};
				state.thresholdCatalog = res.threshold_catalog || {};
				renderThresholds();
			});
			return;
		}
		api("stages", {}, function (res) {
			state.stages = res.stages || [];
			state.tags = res.tags || [];
			state.map = res.map || [];
			state.thresholds = res.thresholds || {};
			state.thresholdCatalog = res.threshold_catalog || {};
			renderStageList();
			renderMap();
			renderThresholds();
		}, function (msg) {
			toast(msg, true);
		});
	}

	function renderThresholds() {
		var grid = $("#mk-lc-threshold-grid");
		if (!grid) { return; }
		var catalog = state.thresholdCatalog || {};
		var tab = state.thresholdTab || "stage";
		var keys = Object.keys(catalog).filter(function (key) {
			var kind = catalog[key] && catalog[key].kind ? catalog[key].kind : "stage";
			return kind === tab;
		});
		if (!keys.length) {
			grid.innerHTML = '<p class="mk-lc-dim">Không có mục nào trong nhóm này.</p>';
			return;
		}
		grid.innerHTML = keys.map(function (key) {
			var meta = catalog[key] || {};
			var val = state.thresholds[key];
			if (val === undefined || val === null) { val = meta.def; }
			if (state.thresholdDraft[key] !== undefined && state.thresholdDraft[key] !== null) {
				val = state.thresholdDraft[key];
			}
			var isDefault = String(val) === String(meta.def);
			var badge = isDefault
				? '<span class="mk-lc-threshold-item__badge">Mặc định</span>'
				: '<span class="mk-lc-threshold-item__badge mk-lc-threshold-item__badge--custom">Tuỳ chỉnh</span>';
			return '<label class="mk-lc-threshold-item">'
				+ '<span class="mk-lc-threshold-item__head">'
				+ '<span class="mk-lc-threshold-item__label">' + esc(meta.label || key) + '</span>'
				+ badge
				+ '</span>'
				+ '<span class="mk-lc-threshold-item__input">'
				+ '<input type="number" min="0" step="1" class="mk-lc-input" data-threshold="' + esc(key) + '" value="' + esc(val) + '" />'
				+ '<span class="mk-lc-threshold-item__unit">ngày</span>'
				+ '</span>'
				+ '<span class="mk-lc-threshold-item__hint">' + esc(meta.hint || '') + '</span>'
				+ '</label>';
		}).join("");
	}

	/* ------------------------------------------------------------------ */
	/* Popup (modal) mở/đóng                                             */
	/* ------------------------------------------------------------------ */

	var openModalName = "";

	function openPanel(name) {
		var modal = $("#mk-lc-" + name + "-modal");
		var backdrop = $("#mk-lc-modal-backdrop");
		if (!modal || !backdrop) { return; }
		/* Chỉ mở 1 popup tại a time */
		$$("#mk-lc-modal-backdrop .mk-lc-modal").forEach(function (m) { m.hidden = true; });
		openModalName = name;
		backdrop.hidden = false;
		modal.hidden = false;
		document.body.classList.add("mk-lc-modal-open");

		if (name === "stage") {
			loadStages();
		} else if (name === "threshold") {
			state.thresholdDraft = {};
			api("thresholds", {}, function (res) {
				state.thresholds = res.thresholds || {};
				state.thresholdCatalog = res.threshold_catalog || {};
				renderThresholds();
			}, function (msg) { toast(msg, true); });
		}

		var focusTarget = modal.querySelector(".mk-lc-modal__close");
		if (focusTarget) {
			try { focusTarget.focus(); } catch (e) { /* ignore */ }
		}
	}

	function closePanel(name) {
		var modal = $("#mk-lc-" + name + "-modal");
		var backdrop = $("#mk-lc-modal-backdrop");
		if (modal) { modal.hidden = true; }
		if (backdrop) { backdrop.hidden = true; }
		if (!name || name === openModalName) {
			openModalName = "";
			document.body.classList.remove("mk-lc-modal-open");
		}
	}

	function closeAnyModal() {
		if (!openModalName) { return; }
		closePanel(openModalName);
	}

	/* ------------------------------------------------------------------ */
	/* Events                                                              */
	/* ------------------------------------------------------------------ */

	var keywordTimer = null;

	function bind() {
		$("#mk-lc-refresh-btn").addEventListener("click", function () { load(); });

		$$("[data-stage]").forEach(function (btn) {
			btn.addEventListener("click", function () {
				$$("[data-stage]").forEach(function (b) { b.classList.remove("is-active"); });
				btn.classList.add("is-active");
				state.stage = btn.getAttribute("data-stage") || "";
				reload();
			});
		});

		$("#mk-lc-model").addEventListener("change", function (e) {
			state.business_model = e.target.value || "";
			reload();
		});
		$("#mk-lc-owner").addEventListener("change", function (e) {
			state.owner_id = num(e.target.value);
			reload();
		});
		$("#mk-lc-idle").addEventListener("change", function (e) {
			state.idle_days = num(e.target.value);
			reload();
		});
		$("#mk-lc-care").addEventListener("change", function (e) {
			state.care_state = e.target.value || "";
			reload();
		});
		$("#mk-lc-keyword").addEventListener("input", function (e) {
			var v = e.target.value || "";
			clearTimeout(keywordTimer);
			keywordTimer = setTimeout(function () {
				state.keyword = v.trim();
				reload();
			}, 350);
		});

		$("#mk-lc-prev").addEventListener("click", function () {
			state.offset = Math.max(0, state.offset - PAGE_SIZE);
			load();
		});
		$("#mk-lc-next").addEventListener("click", function () {
			if (state.offset + PAGE_SIZE < state.total) {
				state.offset += PAGE_SIZE;
				load();
			}
		});

		/* Panel buttons */
		var stageBtn = $("#mk-lc-stage-btn");
		if (stageBtn) { stageBtn.addEventListener("click", function () { openPanel("stage"); }); }
		var thrBtn = $("#mk-lc-threshold-btn");
		if (thrBtn) { thrBtn.addEventListener("click", function () { openPanel("threshold"); }); }

		/* Thẻ số liệu — lọc theo loại cảnh báo */
		$$("[data-stat-alert]").forEach(function (btn) {
			btn.addEventListener("click", function () {
				setAlertFilter(btn.getAttribute("data-stat-alert") || "");
			});
		});
		var alertClear = $("#mk-lc-alert-clear");
		if (alertClear) {
			alertClear.addEventListener("click", function () { setAlertFilter(""); });
		}

		/* Tab nhóm ngưỡng */
		$$("[data-threshold-tab]").forEach(function (tab) {
			tab.addEventListener("click", function () {
				collectThresholdDraft();
				$$("[data-threshold-tab]").forEach(function (t) { t.classList.remove("is-active"); });
				tab.classList.add("is-active");
				state.thresholdTab = tab.getAttribute("data-threshold-tab") || "stage";
				renderThresholds();
			});
		});

		/* Ghi nháp giá trị ngưỡng đang sửa (để đổi tab không mất) */
		root.addEventListener("input", function (e) {
			var inp = e.target.closest ? e.target.closest("[data-threshold]") : null;
			if (!inp) { return; }
			state.thresholdDraft[inp.getAttribute("data-threshold")] = inp.value;
		});

		root.addEventListener("click", function (e) {
			var closer = e.target.closest ? e.target.closest("[data-close-panel]") : null;
			if (closer) {
				closePanel(closer.getAttribute("data-close-panel"));
			}
		});

		/* Click ra ngoài backdrop → đóng popup */
		var backdrop = $("#mk-lc-modal-backdrop");
		if (backdrop) {
			backdrop.addEventListener("click", function (e) {
				if (e.target === backdrop) {
					closeAnyModal();
				}
			});
		}

		/* ESC → đóng popup */
		document.addEventListener("keydown", function (e) {
			if (e.key === "Escape" || e.keyCode === 27) {
				closeAnyModal();
			}
		});

		/* Lưu ngưỡng — gửi toàn bộ nhóm đang chỉnh + các nhóm đã chỉnh trước đó */
		var thrForm = $("#mk-lc-threshold-form");
		if (thrForm) {
			thrForm.addEventListener("submit", function (e) {
				e.preventDefault();
				var payload = {};
				var catalog = state.thresholdCatalog || {};
				/* Nháp: các ô đã sửa ở nhóm khác (đổi tab) */
				Object.keys(state.thresholdDraft).forEach(function (k) {
					payload[k] = state.thresholdDraft[k];
				});
				/* Nhóm đang hiển thị */
				$$("[data-threshold]").forEach(function (inp) {
					payload[inp.getAttribute("data-threshold")] = inp.value;
				});
				/* Các nhóm khác chưa từng sửa → gửi luôn giá trị hiện tại để không mất */
				Object.keys(catalog).forEach(function (k) {
					if (payload[k] !== undefined) { return; }
					var v = state.thresholds[k];
					if (v === undefined || v === null) { v = catalog[k].def; }
					payload[k] = v;
				});
				var status = $("#mk-lc-threshold-status");
				api("save_thresholds", { thresholds_json: JSON.stringify(payload) }, function (res) {
					state.thresholds = res.thresholds || {};
					state.thresholdDraft = {};
					if (status) { status.textContent = "Đã lưu ngưỡng."; }
					toast("Đã lưu ngưỡng.");
					renderThresholds();
					load();
				}, function (msg) {
					if (status) { status.textContent = msg; }
					toast(msg, true);
				});
			});
		}

		/* Đổi giai đoạn tay khi chọn trong cột Vòng đời */
		root.addEventListener("change", function (e) {
			var sel = e.target.closest ? e.target.closest("[data-stage-select]") : null;
			if (!sel) { return; }
			var contactId = num(sel.getAttribute("data-stage-select"));
			if (!contactId) { return; }
			api("save_manual", { contact_id: contactId, stage_code: sel.value || "" }, function () {
				toast("Đã cập nhật giai đoạn.");
				load();
			}, function (msg) {
				toast(msg, true);
				load();
			});
		});
	}

	/* ------------------------------------------------------------------ */
	/* Init                                                                */
	/* ------------------------------------------------------------------ */

	function init() {
		root = document.getElementById("mk-lifecycle");
		if (!root) { return; }
		state.seeAll = root.getAttribute("data-see-all") === "1";
		state.isAdmin = root.getAttribute("data-is-admin") === "1";
		bind();
		load();
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}

	window.MkLifecycleCustomer = { init: init, reload: load };
})();
