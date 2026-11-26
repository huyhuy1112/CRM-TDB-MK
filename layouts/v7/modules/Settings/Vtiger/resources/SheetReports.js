/* Settings → Cài đặt khác → Báo cáo Google Sheet */
Vtiger.Class("Settings_Vtiger_SheetReports_Js", {}, {
	init: function () {
		this.addComponents();
		this.registerEvents();
	},

	addComponents: function () {
		this.addModuleSpecificComponent("Index", app.module(), app.getParentModuleName());
	},

	registerEvents: function () {
		var root = jQuery("#NkSheetReports");
		if (!root.length) {
			return;
		}
		var self = this;

		root.on("submit", ".nk-sheetrep__form", function (e) {
			e.preventDefault();
			self.save(jQuery(this));
		});

		root.on("click", ".nk-sheetrep__btn[data-act='test']", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			var form = btn.closest(".nk-sheetrep__form");
			// PHẢI gửi payload đầy đủ (có `code`) — nếu không server sẽ báo
			// "Không tìm thấy báo cáo \"\"".
			self.post("test", form, btn, self.collectPayload(form));
		});

		root.on("click", ".nk-sheetrep__btn[data-act='push']", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			var form = btn.closest(".nk-sheetrep__form");
			self.post("pushNow", form, btn, self.collectPayload(form));
		});
	},

	collectPayload: function (form) {
		return {
			code: form.attr("data-code") || "",
			spreadsheet_id: form.find("input[name=spreadsheet_id]").val() || "",
			tab_pattern: form.find("input[name=tab_pattern]").val() || "",
			date_from: form.find("input[name=date_from]").val() || "",
			date_to: form.find("input[name=date_to]").val() || "",
			enabled: form.find("input[name=enabled]").is(":checked") ? 1 : 0,
			whId: form.find("select[name=whId]").val() || ""
		};
	},

	save: function (form) {
		var self = this;
		var btn = form.find("button[type=submit]");
		var payload = this.collectPayload(form);
		this.setBusy(btn, true);
		this.post("save", form, btn, payload, function (res) {
			var msg = (res && res.message) || "Đã lưu.";
			self.showMessage(form, msg, false);
		});
	},

	post: function (mode, form, btn, payload, onOk) {
		var self = this;
		var data = {
			module: app.getModuleName(),
			parent: app.getParentModuleName(),
			action: "SheetReportsAjax",
			mode: mode
		};
		// Luôn gửi `code` (từ hidden input của form) — server cần nó để tra
		// registry, nếu thiếu sẽ báo "Không tìm thấy báo cáo \"\"".
		var codeFromForm = form && form.length ? (form.find("input[name=code]").val() || form.attr("data-code") || "") : "";
		if (codeFromForm) {
			data.code = codeFromForm;
		}
		if (payload && Object.keys(payload).length) {
			data.payload = JSON.stringify(payload);
		}
		this.setBusy(btn, true);
		app.request.post({ data: data }).then(function (err, res) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Không thực hiện được.";
				self.showMessage(form, msg, true);
				return;
			}
			var body = (res && res.result) ? res.result : (res || {});
			if (body && body.success === false) {
				self.showMessage(form, body.error || body.message || "Lỗi.", true);
				return;
			}
			if (typeof onOk === "function") {
				onOk(body);
			} else {
				self.showMessage(form, (body && body.message) || "Đã xử lý.", false);
			}
		});
	},

	showMessage: function (form, msg, isError) {
		var box = form.find("[data-role=msg]");
		if (!box.length) {
			return;
		}
		box.text(String(msg || "")).toggleClass("is-err", !!isError).prop("hidden", false);
	},

	setBusy: function (btn, busy) {
		if (!btn || !btn.length) {
			return;
		}
		btn.toggleClass("is-busy", !!busy).prop("disabled", !!busy);
	}
});
