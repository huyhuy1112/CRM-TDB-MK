/*+***********************************************************************************
 * Quản lý vòng đời khách — Bộ giai đoạn & mapping tag → giai đoạn (dùng chung).
 *
 * Dùng ở:
 *   - Quản Lý rule (tab "Vòng đời khách")
 *   - Màn "Quản lý vòng đời khách" (panel "Giai đoạn")
 *
 * API: index.php?module=Contacts&action=LifecycleApi
 ************************************************************************************/

(function () {
	"use strict";

	if (window.MkLifecycleStageMap) {
		return;
	}

	var API = "index.php?module=Contacts&action=LifecycleApi";
	var WRITE_MODES = ["save_stage", "delete_stage", "save_map"];

	var state = {
		stages: [],
		tags: [],
		map: {},
		tagSearch: "",
	};

	/* ------------------------------------------------------------------ */

	function esc(str) {
		return String(str == null ? "" : str)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	}

	function toast(msg, isError) {
		if (typeof window.MkLifecycleToast === "function") {
			window.MkLifecycleToast(msg, isError);
			return;
		}
		/* Toast tự tạo (dùng khi nhúng trong Quản lý rule) */
		var host = document.getElementById("mk-tre-lifecycle-mount") || document.body;
		var el = host.querySelector(".mk-lc-toast");
		if (!el) {
			el = document.createElement("div");
			el.className = "mk-lc-toast";
			el.setAttribute("aria-live", "polite");
			host.appendChild(el);
		}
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
			if (res && res.result && typeof res.result === "object") {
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
			fd.append(k, v);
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

	function renderStageList(container) {
		var box = container.querySelector(".mk-lc-stage-list");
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

	function renderMap(container) {
		var box = container.querySelector(".mk-lc-map-list");
		if (!box) { return; }
		var tags = state.tags.slice();
		if (state.tagSearch) {
			var q = state.tagSearch.toLowerCase();
			tags = tags.filter(function (t) {
				return String(t.name).toLowerCase().indexOf(q) >= 0
					|| String(t.id).toLowerCase().indexOf(q) >= 0
					|| String(t.category || "").toLowerCase().indexOf(q) >= 0;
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
			var cur = state.map[t.id] || "";
			return '<div class="mk-lc-map-row">'
				+ '<div class="mk-lc-map-row__info">'
				+ '<span class="mk-lc-map-row__name">' + esc(t.name) + '</span>'
				+ '<span class="mk-lc-map-row__cat">' + esc(t.category || "—") + '</span>'
				+ '</div>'
				+ '<select class="mk-lc-select mk-lc-map-row__select" data-map-tag="' + esc(t.id) + '">'
				+ '<option value="">— Không map —</option>'
				+ options
				+ '</select>'
				+ '</div>';
		}).join("");
		box.querySelectorAll("[data-map-tag]").forEach(function (sel) {
			sel.value = state.map[sel.getAttribute("data-map-tag")] || "";
		});
	}

	function renderAll(container) {
		renderStageList(container);
		renderMap(container);
	}

	function load(container, cb) {
		api("stages", {}, function (res) {
			state.stages = res.stages || [];
			state.tags = res.tags || [];
			state.map = {};
			(res.map || []).forEach(function (m) { state.map[m.tag_id] = m.stage_code; });
			renderAll(container);
			if (cb) { cb(res); }
		}, function (msg) {
			toast(msg, true);
		});
	}

	/* ------------------------------------------------------------------ */

	function bind(container) {
		container.addEventListener("click", function (e) {
			var editBtn = e.target.closest ? e.target.closest("[data-edit-stage]") : null;
			if (editBtn) {
				var code = editBtn.getAttribute("data-edit-stage");
				var found = null;
				state.stages.forEach(function (s) { if (s.code === code) { found = s; } });
				var codeInput = container.querySelector(".mk-lc-stage-code");
				var labelInput = container.querySelector(".mk-lc-stage-label");
				var sourceInput = container.querySelector(".mk-lc-stage-source");
				if (found && codeInput && labelInput) {
					codeInput.value = found.code;
					labelInput.value = found.label;
					if (sourceInput) { sourceInput.value = found.source || "auto"; }
				}
				return;
			}
			var delBtn = e.target.closest ? e.target.closest("[data-del-stage]") : null;
			if (delBtn) {
				var delCode = delBtn.getAttribute("data-del-stage");
				api("delete_stage", { code: delCode }, function () {
					toast("Đã ẩn giai đoạn.");
					load(container);
				}, function (msg) { toast(msg, true); });
				return;
			}
			var newBtn = e.target.closest ? e.target.closest("[data-lc-stage-new]") : null;
			if (newBtn) {
				var ci = container.querySelector(".mk-lc-stage-code");
				var li = container.querySelector(".mk-lc-stage-label");
				if (ci) { ci.value = ""; }
				if (li) { li.value = ""; li.focus(); }
			}
		});

		container.addEventListener("change", function (e) {
			var sel = e.target.closest ? e.target.closest("[data-map-tag]") : null;
			if (!sel) { return; }
			var tagId = sel.getAttribute("data-map-tag");
			api("save_map", { tag_id: tagId, stage_code: sel.value || "" }, function () {
				toast("Đã cập nhật mapping.");
			}, function (msg) { toast(msg, true); });
		});

		container.addEventListener("input", function (e) {
			var inp = e.target.closest ? e.target.closest("[data-lc-tag-search]") : null;
			if (!inp) { return; }
			state.tagSearch = (inp.value || "").trim();
			renderMap(container);
		});

		var form = container.querySelector(".mk-lc-stage-form");
		if (form) {
			form.addEventListener("submit", function (e) {
				e.preventDefault();
				var codeInput = container.querySelector(".mk-lc-stage-code");
				var labelInput = container.querySelector(".mk-lc-stage-label");
				var sourceInput = container.querySelector(".mk-lc-stage-source");
				var label = labelInput ? (labelInput.value || "").trim() : "";
				if (label === "") {
					toast("Thiếu tên giai đoạn.", true);
					return;
				}
				api("save_stage", {
					code: codeInput ? codeInput.value : "",
					label: label,
					source: sourceInput ? sourceInput.value : "auto",
					is_active: 1
				}, function () {
					toast("Đã lưu giai đoạn.");
					if (codeInput) { codeInput.value = ""; }
					if (labelInput) { labelInput.value = ""; }
					load(container);
				}, function (msg) { toast(msg, true); });
			});
		}
	}

	/**
	 * Mount bộ giai đoạn + mapping vào container.
	 *
	 * @param Element|string container
	 * @param function cb (res) callback sau khi nạp
	 */
	function render(container, cb) {
		var el = (typeof container === "string") ? document.querySelector(container) : container;
		if (!el) { return; }
		el.innerHTML = ''
			+ '<div class="mk-lc-map-layout">'
			+ '  <div class="mk-lc-map-layout__col">'
			+ '    <h3 class="mk-lc-map-layout__title">Danh sách giai đoạn</h3>'
			+ '    <div class="mk-lc-stage-list"></div>'
			+ '    <form class="mk-lc-stage-form mk-lc-form" autocomplete="off">'
			+ '      <input type="hidden" class="mk-lc-stage-code" value="" />'
			+ '      <div class="mk-lc-form__row">'
			+ '        <input type="text" class="mk-lc-input mk-lc-stage-label" placeholder="Tên giai đoạn" maxlength="191" />'
			+ '        <select class="mk-lc-select mk-lc-stage-source">'
			+ '          <option value="auto">Tự tính (lịch sử mua)</option>'
			+ '          <option value="rule">Theo tag (rule)</option>'
			+ '        </select>'
			+ '      </div>'
			+ '      <div class="mk-lc-form__actions">'
			+ '        <button type="submit" class="mk-lc-btn mk-lc-btn--primary">Lưu giai đoạn</button>'
			+ '        <button type="button" class="mk-lc-btn mk-lc-btn--ghost" data-lc-stage-new">Giai đoạn mới</button>'
			+ '      </div>'
			+ '    </form>'
			+ '  </div>'
			+ '  <div class="mk-lc-map-layout__col">'
			+ '    <h3 class="mk-lc-map-layout__title">Mapping tag → giai đoạn</h3>'
			+ '    <div class="mk-lc-map-filter">'
			+ '      <input type="search" class="mk-lc-input" data-lc-tag-search placeholder="Tìm tag…" autocomplete="off" />'
			+ '    </div>'
			+ '    <div class="mk-lc-map-list"></div>'
			+ '  </div>'
			+ '</div>';
		bind(el);
		load(el, cb);
	}

	window.MkLifecycleStageMap = {
		render: render,
		load: load,
		state: state,
	};
})();
