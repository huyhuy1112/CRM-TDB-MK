/*+***********************************************************************************
 * Trung tâm Cảnh báo / Thông báo / Lịch hẹn / Việc cần xử lý — NoticeCenter JS
 *
 * Tương tác: 5 tab (4 nhóm cảnh báo + tab Đã xử lý) → 7 nhóm con → 26 loại
 *              · 3 mức độ · 5 trạng thái
 ************************************************************************************/

(function () {
	"use strict";

	if (window.MkNoticeCenter) {
		return;
	}

	var API = "index.php?module=Home&action=NoticeCenter";
	var TAB_ORDER = ["canh_bao", "thong_bao", "lich_hen", "cong_viec", "da_xu_ly"];
	/* Tab theo TRẠNG THÁI (Đã xử lý) — không lọc theo nhóm cảnh báo */
	var TAB_DONE = "da_xu_ly";
	/* Mode ghi dữ liệu — cần POST kèm token CSRF */
	var WRITE_MODES = ["transition", "refresh"];

	/* root lấy muộn trong init() — script nằm ở PreProcess (trước markup) */
	var root = null;
	var state = {
		tab: "canh_bao",
		sub: "",
		type: "",
		severity: "",
		status: "open_all",
		userStatus: "open_all",
		ownerid: 0,
		keyword: "",
		notices: [],
		selected: {},
		isAdmin: false,
		seeAll: false,
		total: 0,
		settingsCatalog: {},
		settingsValues: {},
		ownerNames: {},
		pendingDoneIds: null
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

	/**
	 * Gọi API.
	 * - Đọc (GET): không cần CSRF, tránh trang lỗi HTML của csrf-magic.
	 * - Ghi (POST): kèm token CSRF (__vtrftk).
	 */
	function api(mode, payload, cb, errCb) {
		var body = payload || {};
		body.mode = mode;
		var isWrite = WRITE_MODES.indexOf(mode) >= 0 || body.save !== undefined;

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
				if (typeof msg === 'object') {
					msg = msg.message || JSON.stringify(msg);
				}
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
					msg = "Phiên làm việc hết hạn hoặc thiếu token CSRF. Tải lại trang (Ctrl+F5) rồi thử lại.";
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
		var csrf = getCsrfToken();
		if (csrf) {
			fd.append("__vtrftk", csrf);
		}
		jQuery.ajax({
			url: API,
			type: "POST",
			data: fd,
			dataType: "json",
			contentType: false,
			processData: false,
			cache: false
		}).done(normalize).fail(fail);
	}

	/**
	 * Lấy token CSRF hiện có trong trang.
	 */
	function getCsrfToken() {
		if (typeof csrfMagicName !== "undefined" && typeof csrfMagicToken !== "undefined" && csrfMagicName && csrfMagicToken) {
			return csrfMagicToken;
		}
		var input = root.querySelector('input[name="__vtrftk"]');
		if (input && input.value) {
			return input.value;
		}
		return "";
	}

	function post(mode, payload, cb, errCb) {
		api(mode, payload, cb, errCb);
	}

	var toastTimer = null;
	function toast(msg, isError) {
		var el = $("#mk-nc-toast");
		if (!el) { return; }
		el.textContent = msg;
		el.style.background = isError ? "#b42318" : "#101828";
		el.hidden = false;
		if (toastTimer) { clearTimeout(toastTimer); }
		toastTimer = setTimeout(function () { el.hidden = true; }, 2600);
	}

	function severityLabel(v) {
		if (v === 3) { return "Khẩn cấp"; }
		if (v === 2) { return "Cảnh báo"; }
		return "Nhắc nhở";
	}

	function dueMeta(n) {
		if (n.days_left === null || typeof n.days_left === "undefined") {
			return { text: "", cls: "" };
		}
		if (n.is_overdue) {
			return { text: "Quá hạn " + Math.abs(n.days_left) + " ngày", cls: "is-overdue" };
		}
		if (n.days_left === 0) { return { text: "Hôm nay", cls: "is-soon" }; }
		if (n.days_left === 1) { return { text: "Ngày mai", cls: "is-soon" }; }
		return { text: "Còn " + n.days_left + " ngày", cls: "" };
	}

	/* ------------------------------------------------------------------ */
	/* Render                                                              */
	/* ------------------------------------------------------------------ */

	function renderNotices() {
		var list = $("#mk-nc-list");
		var empty = $("#mk-nc-empty");
		var countEl = $("#mk-nc-count");
		var rows = state.notices || [];

		var total = state.total || rows.length;
		if (countEl) {
			if (!rows.length) {
				countEl.textContent = "0 mục";
			} else if (total > rows.length) {
				countEl.textContent = "Hiển thị " + rows.length + " / " + total + " mục";
			} else {
				countEl.textContent = rows.length + " mục";
			}
		}
		if (!rows.length) {
			list.innerHTML = "";
			empty.hidden = false;
			var emptyText = empty.querySelector("p");
			if (emptyText) {
				emptyText.textContent = state.tab === TAB_DONE
					? "Chưa có mục nào đã xử lý."
					: "Không có mục nào khớp bộ lọc.";
			}
			updateBulkBar();
			return;
		}
		empty.hidden = true;

		var ownerNames = state.ownerNames || {};
		var isDoneTab = state.tab === TAB_DONE;
		var html = rows.map(function (n) {
			var dm = dueMeta(n);
			var titleHtml = n.url
				? '<a href="' + esc(n.url) + '" target="_blank" rel="noopener">' + esc(n.title) + "</a>"
				: esc(n.title);
			var ownerHtml = "";
			if (state.isAdmin && ownerNames[n.ownerid]) {
				ownerHtml = '<span class="mk-nc-item__owner">' + esc(ownerNames[n.ownerid]) + "</span>";
			}
			var bodyHtml = n.body ? '<p class="mk-nc-item__body">' + esc(n.body) + "</p>" : "";
			var dueHtml = n.due_display
				? '<span class="mk-nc-item__due ' + dm.cls + '">' + esc(dm.cls ? dm.text : n.due_display) + "</span>"
				: "";
			var punctHtml = "";
			if (n.status === "done" && n.punctuality_label) {
				punctHtml = '<span class="mk-nc-item__punct mk-nc-item__punct--' + esc(n.punctuality || "na") + '">'
					+ esc(n.punctuality_label) + "</span>";
			}
			var noteHtml = (n.status === "done" && n.done_note)
				? '<p class="mk-nc-item__note"><span class="fa fa-comment-o" aria-hidden="true"></span> ' + esc(n.done_note) + "</p>"
				: "";
			/* Tab Đã xử lý: hiện rõ nhóm nguồn + thời điểm xử lý + đúng giờ/trễ */
			var doneTabHtml = "";
			if (isDoneTab) {
				var groupLabel = n.group_label || "";
				var subLabel = n.sub_label || "";
				var originHtml = groupLabel
					? '<span class="mk-nc-item__origin">' + esc(groupLabel)
						+ (subLabel ? ' · ' + esc(subLabel) : "") + "</span>"
					: "";
				var doneAtHtml = n.done_display
					? '<span class="mk-nc-item__donetime"><span class="fa fa-check" aria-hidden="true"></span> '
						+ esc(n.done_display) + "</span>"
					: "";
				var punctDoneHtml = n.punctuality_label
					? '<span class="mk-nc-item__punct mk-nc-item__punct--' + esc(n.punctuality || "na") + '">'
						+ esc(n.punctuality_label) + "</span>"
					: "";
				doneTabHtml = '<div class="mk-nc-item__donebar">' + originHtml + doneAtHtml + punctDoneHtml + "</div>";
			}
			var checked = state.selected[n.id] ? " checked" : "";
			var doneCls = (n.status === "done" || n.status === "ignored") ? " is-done" : "";
			var isOpen = (n.status !== "done" && n.status !== "ignored");

			return '<div class="mk-nc-item' + doneCls + (isDoneTab ? " is-done-tab" : "") + '" data-id="' + n.id + '">'
				+ '<div class="mk-nc-item__check"><input type="checkbox" class="mk-nc-item__pick" value="' + n.id + '"' + checked + " /></div>"
				+ '<div class="mk-nc-item__main">'
				+ '<div class="mk-nc-item__top">'
				+ '<span class="mk-nc-item__sev mk-nc-item__sev--' + n.severity + '"><span class="fa ' + esc(n.icon) + '" aria-hidden="true"></span>' + esc(severityLabel(n.severity)) + "</span>"
				+ '<span class="mk-nc-item__type">' + esc(n.type_label) + "</span>"
				+ ownerHtml
				+ (isDoneTab ? "" : punctHtml)
				+ "</div>"
				+ '<h3 class="mk-nc-item__title">' + titleHtml + "</h3>"
				+ bodyHtml
				+ noteHtml
				+ doneTabHtml
				+ '<div class="mk-nc-item__meta">'
				+ dueHtml
				+ '<span>' + esc(n.status_label) + "</span>"
				+ (n.done_at && !isDoneTab ? '<span>Xử lý: ' + esc(n.done_at) + "</span>" : "")
				+ "</div>"
				+ "</div>"
				+ '<div class="mk-nc-item__actions">'
				+ (isOpen
					? '<button type="button" class="mk-nc-action mk-nc-action--primary" data-act="done">Đã xử lý</button>'
					: '<button type="button" class="mk-nc-action" data-act="open">Mở lại</button>')
				+ "</div>"
				+ "</div>";
		}).join("");

		list.innerHTML = html;
		updateBulkBar();
	}

	function updateBulkBar() {
		var bar = $("#mk-nc-bulk");
		if (!bar) { return; }
		var count = Object.keys(state.selected).filter(function (k) { return state.selected[k]; }).length;
		bar.hidden = count === 0;
		/* Tab Đã xử lý: mục đã xử lý rồi → không hiện nút "Đã xử lý" hàng loạt */
		var bulkDone = bar.querySelector('[data-bulk="done"]');
		if (bulkDone) { bulkDone.hidden = state.tab === TAB_DONE; }
	}

	function applyCounts(counts) {
		if (!counts) { return; }
		var tabs = counts.tabs || {};
		TAB_ORDER.forEach(function (t) {
			var badge = root.querySelector('[data-badge-for="' + t + '"]');
			if (!badge) { return; }
			badge.textContent = tabs[t] || 0;
		});
		var subs = counts.subs || {};
		Object.keys(subs).forEach(function (s) {
			var badge = root.querySelector('[data-sub-badge="' + s + '"]');
			if (badge) { badge.textContent = subs[s] || 0; }
		});
	}

	function renderOwnerTable(rows) {
		var table = $("#mk-nc-owner-table");
		if (!table) { return; }
		var tbody = table.querySelector("tbody");
		var colspan = TAB_ORDER.length + 3;
		if (!rows || !rows.length) {
			tbody.innerHTML = '<tr><td colspan="' + colspan + '" class="mk-nc-table__zero">Chưa có dữ liệu.</td></tr>';
			return;
		}
		tbody.innerHTML = rows.map(function (r) {
			var cells = TAB_ORDER.map(function (t) {
				var v = (r.tabs && r.tabs[t]) || 0;
				return '<td class="mk-nc-table__num' + (v ? "" : " mk-nc-table__zero") + '">' + v + "</td>";
			}).join("");
			return "<tr>"
				+ '<td><button type="button" class="mk-nc-action" data-owner="' + r.ownerid + '">' + esc(r.owner_name) + "</button></td>"
				+ cells
				+ '<td class="mk-nc-table__num"><strong>' + r.total + "</strong></td>"
				+ '<td class="mk-nc-table__num' + (r.critical ? " mk-nc-table__critical" : " mk-nc-table__zero") + '">' + r.critical + "</td>"
				+ "</tr>";
		}).join("");
	}

	function renderSettings(catalog, values) {
		var grid = $("#mk-nc-settings-grid");
		if (!grid) { return; }
		state.settingsCatalog = catalog || {};
		state.settingsValues = values || {};
		var keys = Object.keys(state.settingsCatalog);
		if (!keys.length) {
			grid.innerHTML = '<p class="mk-nc-panel__hint">Chưa có ngưỡng nào.</p>';
			return;
		}
		grid.innerHTML = keys.map(function (k) {
			var m = state.settingsCatalog[k];
			var v = state.settingsValues[k] !== undefined ? state.settingsValues[k] : m.def;
			return '<label class="mk-nc-setting">'
				+ '<span class="mk-nc-setting__label">' + esc(m.label) + "</span>"
				+ '<span class="mk-nc-setting__hint">' + esc(m.hint || "") + "</span>"
				+ '<input type="number" step="any" name="' + esc(k) + '" value="' + esc(v) + '" />'
				+ "</label>";
		}).join("");
	}

	/* ------------------------------------------------------------------ */
	/* Load                                                                */
	/* ------------------------------------------------------------------ */

	function loadList(cb) {
		post("list", {
			tab: state.tab,
			sub: state.sub,
			type: state.type,
			severity: state.severity,
			status: state.status,
			ownerid: state.ownerid,
			keyword: state.keyword,
			limit: 200
		}, function (resp) {
			state.notices = resp.notices || [];
			state.total = parseInt(resp.total, 10) || state.notices.length;
			state.selected = {};
			renderNotices();
			if (cb) { cb(resp); }
		});
	}

	function loadCounts(cb) {
		post("counts", { ownerid: state.ownerid, tab: state.tab }, function (resp) {
			applyCounts(resp);
			if (cb) { cb(resp); }
		});
	}

	function refreshAll() {
		loadList();
		loadCounts();
	}

	/* ------------------------------------------------------------------ */
	/* Events                                                              */
	/* ------------------------------------------------------------------ */

	function bindTabs() {
		var tabs = $("#mk-nc-tabs");
		if (!tabs) { return; }
		tabs.addEventListener("click", function (e) {
			var btn = e.target.closest(".mk-nc-tab");
			if (!btn) { return; }
			state.tab = btn.getAttribute("data-tab");
			state.sub = "";
			state.type = "";
			state.selected = {};
			$$(".mk-nc-tab", tabs).forEach(function (t) {
				var on = t === btn;
				t.classList.toggle("is-active", on);
				t.setAttribute("aria-selected", on ? "true" : "false");
			});
			var chip = root.querySelector('.mk-nc-chip[data-sub=""]');
			if (chip) { chip.classList.add("is-active"); }
			$$(".mk-nc-chip").forEach(function (c) {
				if (c !== chip) { c.classList.remove("is-active"); }
			});
			var typeSel = $("#mk-nc-type");
			if (typeSel) { typeSel.value = ""; }
			syncDoneTabUI();
			refreshAll();
		});
	}

	/**
	 * Đồng bộ UI khi đang ở tab "Đã xử lý":
	 *  - ép trạng thái = done (tab gom theo trạng thái)
	 *  - nhóm con / loại vẫn lọc được (tuỳ chọn), không bắt buộc
	 */
	function syncDoneTabUI() {
		var isDone = state.tab === TAB_DONE;
		var stSel = $("#mk-nc-status");
		if (stSel) {
			if (isDone) {
				stSel.value = "done";
				stSel.disabled = true;
				state.status = "done";
			} else {
				stSel.disabled = false;
				stSel.value = state.userStatus || "open_all";
				state.status = stSel.value;
			}
		}
		var subWrap = $("#mk-nc-subgroups");
		if (subWrap) {
			subWrap.classList.toggle("is-done-tab", isDone);
		}
	}

	function bindSubGroups() {
		var wrap = $("#mk-nc-subgroups");
		if (!wrap) { return; }
		wrap.addEventListener("click", function (e) {
			var chip = e.target.closest(".mk-nc-chip");
			if (!chip) { return; }
			state.sub = chip.getAttribute("data-sub");
			state.type = "";
			$$(".mk-nc-chip", wrap).forEach(function (c) { c.classList.remove("is-active"); });
			chip.classList.add("is-active");
			var typeSel = $("#mk-nc-type");
			if (typeSel) { typeSel.value = ""; }
			refreshAll();
		});
	}

	function bindControls() {
		var typeSel = $("#mk-nc-type");
		if (typeSel) {
			typeSel.addEventListener("change", function () {
				state.type = typeSel.value;
				// Đồng bộ nhóm con theo loại đã chọn
				var opt = typeSel.options[typeSel.selectedIndex];
				var sub = opt ? (opt.getAttribute("data-sub") || "") : "";
				if (sub && sub !== state.sub) {
					state.sub = sub;
					$$(".mk-nc-chip").forEach(function (c) {
						c.classList.toggle("is-active", c.getAttribute("data-sub") === sub);
					});
				}
				loadList();
			});
		}

		var sevSel = $("#mk-nc-severity");
		if (sevSel) {
			sevSel.addEventListener("change", function () {
				state.severity = sevSel.value;
				loadList();
			});
		}

		var stSel = $("#mk-nc-status");
		if (stSel) {
			stSel.addEventListener("change", function () {
				state.status = stSel.value;
				state.userStatus = stSel.value;
				loadList();
			});
		}

		var ownerSel = $("#mk-nc-owner");
		if (ownerSel) {
			ownerSel.addEventListener("change", function () {
				state.ownerid = parseInt(ownerSel.value || "0", 10) || 0;
				refreshAll();
			});
		}

		var kw = $("#mk-nc-keyword");
		if (kw) {
			var t = null;
			kw.addEventListener("input", function () {
				if (t) { clearTimeout(t); }
				t = setTimeout(function () {
					state.keyword = kw.value.trim();
					loadList();
				}, 320);
			});
		}
	}

	function openDoneModal(ids) {
		state.pendingDoneIds = (ids || []).map(function (x) { return parseInt(x, 10); }).filter(function (x) { return x > 0; });
		if (!state.pendingDoneIds.length) { return; }
		var modal = $("#mk-nc-done-modal");
		var note = $("#mk-nc-done-note");
		var err = $("#mk-nc-done-error");
		if (!modal) { return; }
		if (note) { note.value = ""; }
		if (err) { err.hidden = true; }
		modal.hidden = false;
		if (note) {
			setTimeout(function () { note.focus(); }, 30);
		}
	}

	function closeDoneModal() {
		var modal = $("#mk-nc-done-modal");
		if (modal) { modal.hidden = true; }
		state.pendingDoneIds = null;
		var err = $("#mk-nc-done-error");
		if (err) { err.hidden = true; }
	}

	function submitDoneModal() {
		var ids = state.pendingDoneIds || [];
		var noteEl = $("#mk-nc-done-note");
		var err = $("#mk-nc-done-error");
		var note = noteEl ? String(noteEl.value || "").trim() : "";
		if (!note) {
			if (err) { err.hidden = false; }
			if (noteEl) { noteEl.focus(); }
			return;
		}
		if (err) { err.hidden = true; }
		var submitBtn = $("#mk-nc-done-submit");
		if (submitBtn) { submitBtn.disabled = true; }
		var payload = { next: "done", note: note };
		if (ids.length === 1) {
			payload.id = ids[0];
		} else {
			payload.ids = ids;
		}
		post("transition", payload, function () {
			if (submitBtn) { submitBtn.disabled = false; }
			closeDoneModal();
			toast(ids.length > 1 ? ("Đã xử lý " + ids.length + " mục.") : "Đã xử lý.");
			state.selected = {};
			refreshAll();
		}, function (msg) {
			if (submitBtn) { submitBtn.disabled = false; }
			toast(msg, true);
		});
	}

	function bindDoneModal() {
		var modal = $("#mk-nc-done-modal");
		if (!modal) { return; }
		modal.addEventListener("click", function (e) {
			if (e.target.closest("[data-done-cancel]")) {
				closeDoneModal();
			}
		});
		var submitBtn = $("#mk-nc-done-submit");
		if (submitBtn) {
			submitBtn.addEventListener("click", function () {
				submitDoneModal();
			});
		}
		var note = $("#mk-nc-done-note");
		if (note) {
			note.addEventListener("keydown", function (e) {
				if (e.key === "Enter" && (e.metaKey || e.ctrlKey)) {
					e.preventDefault();
					submitDoneModal();
				}
			});
		}
		document.addEventListener("keydown", function (e) {
			if (e.key === "Escape" && modal && !modal.hidden) {
				closeDoneModal();
			}
		});
	}

	function bindList() {
		var list = $("#mk-nc-list");
		if (!list) { return; }

		list.addEventListener("change", function (e) {
			var pick = e.target.closest(".mk-nc-item__pick");
			if (!pick) { return; }
			state.selected[pick.value] = pick.checked;
			updateBulkBar();
		});

		list.addEventListener("click", function (e) {
			var btn = e.target.closest(".mk-nc-action");
			if (!btn) { return; }
			var item = btn.closest(".mk-nc-item");
			if (!item) { return; }
			var id = item.getAttribute("data-id");
			var act = btn.getAttribute("data-act");
			if (act === "done") {
				openDoneModal([id]);
				return;
			}
			if (act === "open") {
				btn.disabled = true;
				post("transition", { id: id, next: "open" }, function () {
					toast("Đã mở lại.");
					refreshAll();
				}, function (msg) {
					btn.disabled = false;
					toast(msg, true);
				});
			}
		});
	}

	function bindBulk() {
		var bar = $("#mk-nc-bulk");
		if (!bar) { return; }
		bar.addEventListener("click", function (e) {
			var btn = e.target.closest("[data-bulk]");
			if (!btn) { return; }
			var ids = Object.keys(state.selected).filter(function (k) { return state.selected[k]; });
			if (!ids.length) { return; }
			if (btn.getAttribute("data-bulk") === "done") {
				openDoneModal(ids);
			}
		});

		var checkAll = $("#mk-nc-check-all");
		if (checkAll) {
			checkAll.addEventListener("change", function () {
				$$(".mk-nc-item__pick").forEach(function (p) {
					p.checked = checkAll.checked;
					state.selected[p.value] = checkAll.checked;
				});
				updateBulkBar();
			});
		}
	}

	function bindPanels() {
		var ownerBtn = $("#mk-nc-owner-btn");
		if (ownerBtn) {
			ownerBtn.addEventListener("click", function () {
				var panel = $("#mk-nc-owner-panel");
				panel.hidden = false;
				post("owner_summary", {}, function (resp) {
					renderOwnerTable(resp.rows || []);
				}, function (msg) {
					toast(msg, true);
					panel.hidden = true;
				});
			});
		}

		var settingsBtn = $("#mk-nc-settings-btn");
		if (settingsBtn) {
			settingsBtn.addEventListener("click", function () {
				var panel = $("#mk-nc-settings-panel");
				panel.hidden = false;
				post("settings", {}, function (resp) {
					renderSettings(resp.catalog, resp.settings);
				});
			});
		}

		root.addEventListener("click", function (e) {
			var closer = e.target.closest("[data-close-panel]");
			if (closer) {
				var which = closer.getAttribute("data-close-panel");
				var panel = $("#mk-nc-" + which + "-panel");
				if (panel) { panel.hidden = true; }
				return;
			}
			var ownerBtn2 = e.target.closest("[data-owner]");
			if (ownerBtn2) {
				var oid = ownerBtn2.getAttribute("data-owner");
				state.ownerid = parseInt(oid, 10) || 0;
				var ownerSel = $("#mk-nc-owner");
				if (ownerSel) { ownerSel.value = state.ownerid; }
				var panel2 = $("#mk-nc-owner-panel");
				if (panel2) { panel2.hidden = true; }
				refreshAll();
			}
		});

		var form = $("#mk-nc-settings-form");
		if (form) {
			form.addEventListener("submit", function (e) {
				e.preventDefault();
				var payload = {};
				$$("input[name]", form).forEach(function (inp) {
					payload[inp.name] = inp.value;
				});
				var status = $("#mk-nc-settings-status");
				if (status) { status.textContent = "Đang lưu…"; }
				post("settings", { save: "1", payload: JSON.stringify(payload) }, function (resp) {
					renderSettings(resp.catalog, resp.settings);
					if (status) { status.textContent = "Đã lưu."; }
					toast("Đã lưu ngưỡng.");
					refreshAll();
				}, function (msg) {
					if (status) { status.textContent = msg; }
					toast(msg, true);
				});
			});
		}
	}

	function bindRefresh() {
		var btn = $("#mk-nc-refresh-btn");
		if (!btn) { return; }
		btn.addEventListener("click", function () {
			btn.disabled = true;
			btn.classList.add("is-loading");
			post("refresh", {}, function (resp) {
				btn.disabled = false;
				btn.classList.remove("is-loading");
				var n = 0;
				var stats = resp.stats || {};
				Object.keys(stats).forEach(function (k) { n += stats[k]; });
				toast("Đã quét: " + n + " mục cập nhật.");
				refreshAll();
			}, function (msg) {
				btn.disabled = false;
				btn.classList.remove("is-loading");
				toast(msg, true);
			});
		});
	}

	function bindTabsInit() {
		var tabs = $$(".mk-nc-tab");
		tabs.forEach(function (t) {
			var on = t.getAttribute("data-tab") === state.tab;
			t.classList.toggle("is-active", on);
			t.setAttribute("aria-selected", on ? "true" : "false");
			if (on && t.getAttribute("data-color")) {
				t.style.setProperty("--tab-color", t.getAttribute("data-color"));
			}
		});
	}

	function loadTaxonomy() {
		post("taxonomy", {}, function (resp) {
			state.ownerNames = {};
			(resp.users || []).forEach(function (u) {
				state.ownerNames[u.id] = u.name;
			});
		});
	}

	function init() {
		root = document.getElementById("mk-notice-center");
		if (!root) {
			return;
		}

		state.tab = root.getAttribute("data-current-tab") || "";
		state.ownerid = parseInt(root.getAttribute("data-current-owner") || "0", 10) || 0;
		state.isAdmin = root.getAttribute("data-is-admin") === "1";
		state.seeAll = root.getAttribute("data-see-all") === "1" || state.isAdmin;
		if (!state.tab || TAB_ORDER.indexOf(state.tab) < 0) {
			/* Chọn tab đầu tiên còn hiện trên UI (theo role) */
			var firstTab = root.querySelector(".mk-nc-tab[data-tab]");
			state.tab = firstTab ? firstTab.getAttribute("data-tab") : "canh_bao";
		}

		bindTabsInit();
		bindTabs();
		bindSubGroups();
		bindControls();
		bindList();
		bindBulk();
		bindDoneModal();
		bindPanels();
		bindRefresh();
		syncDoneTabUI();
		loadTaxonomy();
		refreshAll();
	}

	function boot() {
		if (document.getElementById("mk-notice-center")) {
			init();
			return;
		}
		/* Markup chưa có (script ở header) → đợi DOM sẵn sàng */
		if (document.readyState === "loading") {
			document.addEventListener("DOMContentLoaded", init);
		} else {
			/* DOM đã xong nhưng root chưa có (hiếm) → poll ngắn */
			var tries = 0;
			var timer = setInterval(function () {
				tries++;
				if (document.getElementById("mk-notice-center") || tries > 40) {
					clearInterval(timer);
					init();
				}
			}, 50);
		}
	}

	boot();

	window.MkNoticeCenter = {
		state: state,
		reload: function () {
			if (root) {
				refreshAll();
			}
		}
	};
})();
