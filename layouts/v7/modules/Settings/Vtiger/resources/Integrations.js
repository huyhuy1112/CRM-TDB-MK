/* Settings → Tích hợp hệ thống */
Vtiger.Class("Settings_Vtiger_Integrations_Js", {}, {
	init: function () {
		this.addComponents();
	},

	addComponents: function () {
		this.addModuleSpecificComponent("Index", app.module(), app.getParentModuleName());
	},

	registerEvents: function () {
		var root = jQuery("#NkSystemIntegrations");
		if (!root.length) {
			return;
		}
		var self = this;
		root.on("submit", ".nk-integ-form", function (e) {
			e.preventDefault();
			self.saveForm(jQuery(this));
		});
		root.on("click", ".nk-integ-test", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var code = btn.data("code");
			var form = root.find('.nk-integ-form[data-code="' + code + '"]');
			self.testConnection(form, btn, {});
		});
		root.on("click", ".nk-integ-misa-sync", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var code = btn.data("code");
			var form = root.find('.nk-integ-form[data-code="' + code + '"]');
			self.syncMisaCatalog(form, btn);
		});
		root.on("click", ".nk-integ-misa-whmap-load", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="misa"]');
			self.loadMisaWarehouseMap(form, btn);
		});
		root.on("click", ".nk-integ-misa-stock-sync", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="misa"]');
			self.syncMisaStockCatalog(form, btn);
		});
		root.on("click", ".nk-integ-misa-whmap-auto", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="misa"]');
			self.autoMapMisaWarehouses(form, btn);
		});
		root.on("click", ".nk-integ-whmap-save", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="misa"]');
			self.saveMisaWarehouseMap(form, btn, btn.attr("data-wh-code"));
		});
		root.on("click", ".nk-integ-whmap-delete", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="misa"]');
			self.deleteMisaWarehouseMap(form, btn, btn.attr("data-wh-code"));
		});
		// Tự tải bảng ánh xạ kho khi mở trang Tích hợp (card MISA).
		var misaForm = root.find('.nk-integ-form[data-code="misa"]');
		if (misaForm.length) {
			window.setTimeout(function () {
				self.loadMisaWarehouseMap(misaForm, misaForm.find(".nk-integ-misa-whmap-load"));
			}, 200);
		}
		root.on("click", ".nk-integ-gs-test", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="google_sheet"]');
			var sourceId = parseInt(btn.attr("data-source-id") || btn.data("sourceId") || "0", 10) || 0;
			self.testConnection(form, btn, { source_id: sourceId });
		});
		root.on("click", ".nk-integ-gs-test-all", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="google_sheet"]');
			self.testConnection(form, btn, { test_all: 1 });
		});
		root.on("click", ".nk-integ-zalo-oauth", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="zalo_oa"]');
			self.startZaloOAuth(form, btn);
		});
		root.on("click", ".nk-integ-zalo-taglist", function (e) {
			e.preventDefault();
			var btn = jQuery(this);
			if (btn.hasClass("is-busy")) {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="zalo_oa"]');
			self.loadZaloTagList(form, btn);
		});
		root.on("click", ".nk-integ-copy-callback", function (e) {
			e.preventDefault();			var targetId = jQuery(this).attr("data-copy-target");
			var input = targetId ? document.getElementById(targetId) : null;
			if (!input) {
				return;
			}
			var val = String(input.value || "").trim();
			if (!val) {
				return;
			}
			var done = function () {
				self.notify("Đã sao chép Callback URL. Dán vào Zalo Developers rồi bấm Kết nối Zalo OA.", false);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(val).then(done).catch(function () {
					input.select();
					try {
						document.execCommand("copy");
						done();
					} catch (err) {
						input.select();
					}
				});
				return;
			}
			input.select();
			try {
				document.execCommand("copy");
				done();
			} catch (err2) {
				input.select();
			}
		});
		// Tự điền mã ref khi dán link QR — giúp admin đối chiếu đúng lớp.
		root.on("input change", '[data-slot-field="url"]', function () {
			var urlInput = jQuery(this);
			var row = urlInput.closest("[data-slot-key]");
			var refInput = row.find('[data-slot-field="ref_code"]');
			if (!refInput.length) {
				return;
			}
			var current = String(refInput.val() || "").trim();
			if (current !== "" && current !== self.lastParsedRef(urlInput.val())) {
				return;
			}
			refInput.val(self.parseRefFromUrl(urlInput.val()));
		});
		self.bindQrTagPicker(root);
		self.bindSlotTagPicker(root);
		self.scrollToHashTarget(root);
		self.showZaloOAuthFlash(root);
	},

	/**
	 * Bộ chọn tag quét mã Zalo OA — pill kéo-thả thay cho <select multiple>
	 * (native multi-select không nhận drag & drop, rất khó chọn nhiều trên laptop).
	 */
	bindQrTagPicker: function (root) {
		if (!root || root._mkQrTagBound) {
			return;
		}
		root._mkQrTagBound = true;
		var self = this;

		// Vẽ trạng thái ban đầu cho mọi form có chip picker.
		root.find(".nk-integ-form").each(function () {
			self.paintQrTagPicker(jQuery(this));
		});

		var getForm = function (el) {
			return jQuery(el).closest(".nk-integ-form");
		};

		var selectedOf = function (form) {
			var input = form.find('[data-role="qr-scan-tags-input"]');
			var raw = String((input && input.val()) || "").trim();
			if (!raw) {
				return [];
			}
			return raw
				.split(/[,;]/)
				.map(function (t) {
					return t.trim();
				})
				.filter(Boolean);
		};

		var writeSelected = function (form, list) {
			var seen = {};
			var clean = [];
			(list || []).forEach(function (t) {
				var key = String(t || "").trim();
				if (!key || seen[key]) {
					return;
				}
				seen[key] = true;
				clean.push(key);
			});
			var input = form.find('[data-role="qr-scan-tags-input"]');
			if (input.length) {
				input.val(clean.join(","));
			}
			self.paintQrTagPicker(form);
		};

		// Click pill = bật/tắt.
		root.on("click", "[data-qr-tag-pill]", function (e) {
			e.preventDefault();
			var pill = jQuery(this);
			var form = getForm(pill);
			var tag = String(pill.attr("data-qr-tag-pill") || "").trim();
			if (!tag) {
				return;
			}
			var cur = selectedOf(form);
			var idx = cur.indexOf(tag);
			if (idx >= 0) {
				cur.splice(idx, 1);
			} else {
				cur.push(tag);
			}
			writeSelected(form, cur);
		});

		// Bỏ 1 chip đã chọn.
		root.on("click", "[data-qr-tag-chip]", function (e) {
			e.preventDefault();
			e.stopPropagation();
			var chip = jQuery(this);
			var form = getForm(chip);
			var tag = String(chip.attr("data-qr-tag-chip") || "").trim();
			var cur = selectedOf(form).filter(function (t) {
				return t !== tag;
			});
			writeSelected(form, cur);
		});

		// Lọc theo tên tag.
		root.on("input", "[data-role=qr-scan-tags-search]", function () {
			var form = getForm(jQuery(this));
			self.paintQrTagPicker(form);
		});

		// Chọn tất cả (theo kết quả lọc hiện tại).
		root.on("click", "[data-role=qr-scan-tags-select-all]", function (e) {
			e.preventDefault();
			var form = getForm(jQuery(this));
			var visible = form
				.find('[data-role="qr-scan-tags-list"] [data-qr-tag-pill]')
				.filter(function () {
					return !jQuery(this).hasClass("is-hidden");
				})
				.map(function () {
					return String(jQuery(this).attr("data-qr-tag-pill") || "").trim();
				})
				.get();
			var cur = selectedOf(form);
			visible.forEach(function (t) {
				if (t && cur.indexOf(t) < 0) {
					cur.push(t);
				}
			});
			writeSelected(form, cur);
		});

		// Bỏ chọn tất cả.
		root.on("click", "[data-role=qr-scan-tags-clear]", function (e) {
			e.preventDefault();
			var form = getForm(jQuery(this));
			writeSelected(form, []);
		});

		// Kéo pill vào ô "Đã chọn" để thêm nhanh.
		root.on("dragstart", "[data-qr-tag-pill]", function (e) {
			var tag = String(jQuery(this).attr("data-qr-tag-pill") || "").trim();
			var dt = e.originalEvent && e.originalEvent.dataTransfer;
			if (!dt || !tag) {
				return;
			}
			try {
				dt.setData("text/plain", tag);
				dt.effectAllowed = "copy";
			} catch (err) {
				/* ignore */
			}
			jQuery(this).addClass("is-dragging");
		});
		root.on("dragend", "[data-qr-tag-pill]", function () {
			jQuery(this).removeClass("is-dragging");
		});
		root.on("dragover", "[data-role=qr-scan-tags-selected]", function (e) {
			e.preventDefault();
			if (e.originalEvent && e.originalEvent.dataTransfer) {
				e.originalEvent.dataTransfer.dropEffect = "copy";
			}
			jQuery(this).addClass("is-drop");
		});
		root.on("dragleave", "[data-role=qr-scan-tags-selected]", function () {
			jQuery(this).removeClass("is-drop");
		});
		root.on("drop", "[data-role=qr-scan-tags-selected]", function (e) {
			e.preventDefault();
			jQuery(this).removeClass("is-drop");
			var tag = "";
			var dt = e.originalEvent && e.originalEvent.dataTransfer;
			if (dt) {
				tag = String(dt.getData("text/plain") || "").trim();
			}
			if (!tag) {
				return;
			}
			var form = getForm(jQuery(this));
			var cur = selectedOf(form);
			if (cur.indexOf(tag) < 0) {
				cur.push(tag);
			}
			writeSelected(form, cur);
		});
	},

	/* ------------------------------------------------------------------ *
	 * Bộ chọn tag cho từng slot QR lớp (dùng chung 1 panel cho cả 5 slot)
	 * ------------------------------------------------------------------ */
	bindSlotTagPicker: function (root) {
		if (!root || root._mkSlotTagBound) {
			return;
		}
		root._mkSlotTagBound = true;
		var self = this;
		var panel = root.find('[data-role="slot-tag-panel"]');
		if (!panel.length) {
			return;
		}
		// Lưu panel để các hàm paint dùng đúng instance (tránh trùng nếu có nhiều form).
		this._slotTagPanel = panel;

		var slotInput = function (row) {
			return row.find('[data-slot-field="tags"]');
		};
		var listOf = function (row) {
			var raw = String((slotInput(row).val() || "") || "");
			var out = [];
			raw.split(/[,;]/).forEach(function (t) {
				var key = String(t || "").trim();
				if (key && out.indexOf(key) < 0) {
					out.push(key);
				}
			});
			return out;
		};
		var writeList = function (row, list) {
			var seen = {};
			var clean = [];
			(list || []).forEach(function (t) {
				var key = String(t || "").trim();
				if (!key || seen[key]) {
					return;
				}
				seen[key] = true;
				clean.push(key);
			});
			slotInput(row).val(clean.join(","));
			self.paintSlotTagChips(row);
			self.paintSlotTagPanel(row);
		};
		// Slot đang mở panel (dùng data-active-slot để các hàm paint đọc được).
		var activeRow = function () {
			var key = String(panel.attr("data-active-slot") || "");
			if (!key) {
				return jQuery();
			}
			return root.find('[data-slot-key="' + key + '"]');
		};

		// Mở panel cho slot.
		root.on("click", "[data-role=slot-tag-open]", function (e) {
			e.preventDefault();
			var row = jQuery(this).closest("[data-slot-key]");
			if (!row.length) {
				return;
			}
			panel.attr("data-active-slot", String(row.attr("data-slot-key") || ""));
			var nameEl = row.find('[data-slot-field="name"]');
			var label = String((nameEl.val() || "") || "").trim();
			panel.find('[data-role="slot-tag-panel-name"]').text(label || "—");
			panel.find('[data-role="slot-tag-search"]').val("");
			panel.removeAttr("hidden");
			self.paintSlotTagPanel(row);
		});

		// Toggle 1 tag trong slot đang mở.
		root.on("click", "[data-slot-tag-pill]", function (e) {
			e.preventDefault();
			var row = activeRow();
			if (!row.length) {
				return;
			}
			var tag = String(jQuery(this).attr("data-slot-tag-pill") || "").trim();
			if (!tag) {
				return;
			}
			var cur = listOf(row);
			var idx = cur.indexOf(tag);
			if (idx >= 0) {
				cur.splice(idx, 1);
			} else {
				cur.push(tag);
			}
			writeList(row, cur);
		});

		// Bỏ 1 chip của slot.
		root.on("click", "[data-slot-tag-chip]", function (e) {
			e.preventDefault();
			e.stopPropagation();
			var row = jQuery(this).closest("[data-slot-key]");
			if (!row.length) {
				return;
			}
			var tag = String(jQuery(this).attr("data-slot-tag-chip") || "").trim();
			writeList(
				row,
				listOf(row).filter(function (t) {
					return t !== tag;
				})
			);
		});

		// Lọc theo tên tag.
		root.on("input", "[data-role=slot-tag-search]", function () {
			self.paintSlotTagPanel(activeRow());
		});

		// Đóng panel.
		root.on("click", "[data-role=slot-tag-done]", function (e) {
			e.preventDefault();
			panel.attr("hidden", "hidden");
			panel.removeAttr("data-active-slot");
		});

		// Vẽ chips ban đầu cho mọi slot.
		root.find("[data-slot-key]").each(function () {
			self.paintSlotTagChips(jQuery(this));
		});
	},

	/**
	 * Vẽ chips đã chọn của 1 slot QR.
	 */
	paintSlotTagChips: function (row) {
		if (!row || !row.length) {
			return;
		}
		var box = row.find('[data-role="slot-tag-chips"]');
		if (!box.length) {
			return;
		}
		var input = row.find('[data-slot-field="tags"]');
		var raw = String((input.val() || "") || "");
		var list = [];
		raw.split(/[,;]/).forEach(function (t) {
			var key = String(t || "").trim();
			if (key && list.indexOf(key) < 0) {
				list.push(key);
			}
		});
		if (!list.length) {
			var hint = String(box.attr("data-empty-hint") || "Chưa chọn tag nào");
			box.html('<small class="nk-integ-field__hint">' + this.escapeHtml(hint) + "</small>");
			return;
		}
		var self = this;
		box.html(
			list
				.map(function (tag) {
					return (
						'<button type="button" class="nk-integ-tagpicker__chip is-on" data-slot-tag-chip="' +
						self.escapeHtml(tag) +
						'"><span>' +
						self.escapeHtml(tag) +
						'</span><em aria-hidden="true">×</em></button>'
					);
				})
				.join("")
		);
	},

	/**
	 * Vẽ lại panel pill (lọc theo tìm kiếm + đánh dấu tag của slot đang mở).
	 * @param {jQuery} row slot đang mở panel (có thể rỗng)
	 */
	paintSlotTagPanel: function (row) {
		var panel = this._slotTagPanel && this._slotTagPanel.length
			? this._slotTagPanel
			: jQuery('[data-role="slot-tag-panel"]');
		if (!panel.length) {
			return;
		}
		var searchEl = panel.find("[data-role=slot-tag-search]");
		var q = String((searchEl.val() || "") || "")
			.trim()
			.toLowerCase();
		// Tag đang chọn của slot hiện tại.
		var current = [];
		if (row && row.length) {
			String((row.find('[data-slot-field="tags"]').val() || "") || "")
				.split(/[,;]/)
				.forEach(function (t) {
					var key = String(t || "").trim();
					if (key && current.indexOf(key) < 0) {
						current.push(key);
					}
				});
		}
		panel.find("[data-slot-tag-pill]").each(function () {
			var pill = jQuery(this);
			var name = String(pill.attr("data-slot-tag-pill") || "").toLowerCase();
			var cat = String(pill.attr("data-slot-tag-cat") || "").toLowerCase();
			var hit = !q || name.indexOf(q) >= 0 || cat.indexOf(q) >= 0;
			var on = current.indexOf(String(pill.attr("data-slot-tag-pill"))) >= 0;
			pill.toggleClass("is-hidden", !hit);
			pill.toggleClass("is-on", on);
			pill.attr("aria-selected", on ? "true" : "false");
		});
		var visible = panel.find("[data-slot-tag-pill]:not(.is-hidden)").length;
		var empty = panel.find("[data-role=slot-tag-empty]");
		if (empty.length) {
			empty.prop("hidden", visible > 0 || !q);
		}
	},

	/**
	 * Vẽ lại pill + chip đã chọn (theo tìm kiếm hiện tại).
	 */
	paintQrTagPicker: function (form) {
		if (!form || !form.length) {
			return;
		}
		var searchEl = form.find("[data-role=qr-scan-tags-search]");
		var q = String((searchEl && searchEl.val()) || "")
			.trim()
			.toLowerCase();
		var input = form.find('[data-role="qr-scan-tags-input"]');
		var selected = [];
		((input && input.val()) || "")
			.split(/[,;]/)
			.forEach(function (t) {
				var key = String(t || "").trim();
				if (key && selected.indexOf(key) < 0) {
					selected.push(key);
				}
			});

		// Pill: ẩn/hiện theo tìm kiếm + đánh dấu đã chọn.
		form.find("[data-qr-tag-pill]").each(function () {
			var pill = jQuery(this);
			var name = String(pill.attr("data-qr-tag-pill") || "").toLowerCase();
			var cat = String(pill.attr("data-qr-tag-cat") || "").toLowerCase();
			var hit = !q || name.indexOf(q) >= 0 || cat.indexOf(q) >= 0;
			pill.toggleClass("is-hidden", !hit);
			pill.toggleClass("is-on", selected.indexOf(String(pill.attr("data-qr-tag-pill"))) >= 0);
			pill.attr("aria-selected", selected.indexOf(String(pill.attr("data-qr-tag-pill"))) >= 0 ? "true" : "false");
		});
		var visible = form.find("[data-qr-tag-pill]:not(.is-hidden)").length;
		var empty = form.find("[data-role=qr-scan-tags-empty]");
		if (empty.length) {
			empty.prop("hidden", visible > 0 || !q);
		}

		// Chip đã chọn.
		var box = form.find("[data-role=qr-scan-tags-selected]");
		if (!box.length) {
			return;
		}
		if (!selected.length) {
			var hint = String(box.attr("data-empty-hint") || "Chưa chọn tag nào");
			box.html(
				'<span class="nk-integ-tagpicker__ph">' +
				this.escapeHtml(hint) +
				"</span>"
			);
			return;
		}
		var self = this;
		box.html(
			selected
				.map(function (tag) {
					return (
						'<button type="button" class="nk-integ-tagpicker__chip is-on" data-qr-tag-chip="' +
						self.escapeHtml(tag) +
						'"><span>' +
						self.escapeHtml(tag) +
						'</span><em aria-hidden="true">×</em></button>'
					);
				})
				.join("")
		);
	},

	escapeHtml: function (s) {
		return String(s == null ? "" : s)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	},

	/**
	 * Nhớ ref đã parse gần nhất để không ghi đè ref do admin nhập tay.
	 */
	lastParsedRef: function (url) {
		return this.parseRefFromUrl(url);
	},

	showZaloOAuthFlash: function (root) {
		try {
			var params = new URLSearchParams(window.location.search || "");
			var ok = params.get("zalo_oauth");
			if (ok === null || ok === "") {
				return;
			}
			var form = root.find('.nk-integ-form[data-code="zalo_oa"]');
			if (!form.length) {
				return;
			}
			if (ok === "1") {
				var msgOk = "Đã kết nối Zalo OA — token đã lưu. Bấm Test để xác nhận.";
				this.showMessage(form, msgOk, false);
				this.notify(msgOk, false);
			} else {
				var err = params.get("zalo_err") || "Kết nối Zalo OA thất bại.";
				try {
					err = decodeURIComponent(err);
				} catch (e0) {
					/* ignore */
				}
				this.showMessage(form, err, true);
				this.notify(err, true);
			}
			if (window.history && window.history.replaceState) {
				window.history.replaceState({}, document.title, window.location.pathname + window.location.search.replace(/([?&])zalo_oauth=[^&]*/g, "").replace(/[?&]zalo_err=[^&]*/g, "").replace(/[?&]$/, "") + (window.location.hash || "#code=zalo_oa"));
			}
		} catch (e) {
			/* ignore */
		}
	},

	startZaloOAuth: function (form, btn) {
		var self = this;
		var payload;
		try {
			payload = this.collectPayload(form);
		} catch (err) {
			this.showMessage(form, err.message, true);
			this.notify(err.message, true);
			return;
		}
		if (!String(payload.app_id || "").trim()) {
			var m1 = "Nhập App ID trước khi kết nối Zalo OA.";
			this.showMessage(form, m1, true);
			this.notify(m1, true);
			return;
		}
		if (!String(payload.secret_key || "").trim() && !form.find("[data-role=zalo-secret-chip]").length) {
			var m2 = "Nhập Secret Key (lần đầu) trước khi kết nối OAuth.";
			this.showMessage(form, m2, true);
			this.notify(m2, true);
			return;
		}
		this.setBusy(btn, true);
		this.post("zaloOAuthStart", "zalo_oa", payload).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Không mở được OAuth Zalo.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			self.applyConnection(form, data && data.connection);
			var url = data && data.authorize_url;
			if (!url) {
				self.showMessage(form, "Thiếu authorize_url từ server.", true);
				return;
			}
			window.location.href = url;
		});
	},

	scrollToHashTarget: function (root) {
		var hash = String(window.location.hash || "").replace(/^#/, "");
		if (!hash || hash.indexOf("code=") !== 0) {
			return;
		}
		var code = decodeURIComponent(hash.slice(5));
		var card = root.find('.nk-integ-card[data-code="' + code + '"]');
		if (!card.length) {
			return;
		}
		window.setTimeout(function () {
			card[0].scrollIntoView({ behavior: "smooth", block: "start" });
			card.addClass("is-target");
			window.setTimeout(function () {
				card.removeClass("is-target");
			}, 2200);
		}, 120);
	},

	collectPayload: function (form) {
		var payload = {
			enabled: form.find('input[name="enabled"]').is(":checked") ? 1 : 0
		};
		this.collectClassSlots(form, payload);
		// Cờ bật/tắt đồng bộ nhãn CRM → Zalo OA (checkbox riêng).
		var tagSyncToggle = form.find('input[name="tag_sync_enabled"]');
		if (tagSyncToggle.length) {
			payload.tag_sync_enabled = tagSyncToggle.is(":checked") ? "1" : "0";
		}
		// Cờ bật/tắt gắn tag CRM khi quét mã Zalo OA.
		var qrScanToggle = form.find('input[name="qr_scan_enabled"]');
		if (qrScanToggle.length) {
			payload.qr_scan_enabled = qrScanToggle.is(":checked") ? "1" : "0";
		}
		// Tag quét mã — đọc từ chip picker (fallback select cũ để không vỡ).
		var qrScanTags = form.find('select[name="qr_scan_tags"]');
		var qrTagInput = form.find('[data-role="qr-scan-tags-input"]');
		var picked = [];
		if (qrTagInput.length) {
			String(qrTagInput.val() || "")
				.split(/[,;]/)
				.forEach(function (v) {
					var key = String(v || "").trim();
					if (key) {
						picked.push(key);
					}
				});
		} else if (qrScanTags.length) {
			qrScanTags.find("option:selected").each(function () {
				var v = String(jQuery(this).val() || "").trim();
				if (v !== "") {
					picked.push(v);
				}
			});
		}
		payload.qr_scan_tags = picked.join(",");
		form.find("input[type=text], input[type=password], textarea").each(function () {
			var el = jQuery(this);
			var name = el.attr("name");
			if (!name) {
				return;
			}
			if (jQuery(el).closest("[data-slot-key]").length) {
				return;
			}
			var val = el.val();
			if (name === "column_map") {
				var raw = String(val || "").trim();
				if (!raw) {
					return;
				}
				try {
					payload.column_map = JSON.parse(raw);
				} catch (err) {
					throw new Error("column_map không phải JSON hợp lệ.");
				}
				return;
			}
			if (name === "sources_json") {
				var rawSrc = String(val || "").trim();
				if (!rawSrc) {
					return;
				}
				try {
					payload.sources = JSON.parse(rawSrc);
				} catch (err2) {
					throw new Error("Danh sách nguồn (sources_json) không phải JSON hợp lệ.");
				}
				return;
			}
			if (el.attr("type") === "password" || name === "service_account_json") {
				if (String(val || "").trim() === "") {
					return;
				}
			}
			payload[name] = val;
		});
		return payload;
	},

	/**
	 * Gom 5 slot link QR điểm danh lớp (Tên lớp + Link + mã ref + tag).
	 */
	collectClassSlots: function (form, payload) {
		var list = form.find("[data-role=zalo-class-slots]");
		if (!list.length) {
			return;
		}
		var slots = [];
		list.find("[data-slot-key]").each(function () {
			var row = jQuery(this);
			var key = row.attr("data-slot-key") || "";
			var name = String(row.find('[data-slot-field="name"]').val() || "").trim();
			var url = String(row.find('[data-slot-field="url"]').val() || "").trim();
			var ref = String(row.find('[data-slot-field="ref_code"]').val() || "").trim();
			var slotTags = String(row.find('[data-slot-field="tags"]').val() || "").trim();
			if (ref === "" && url !== "") {
				ref = this.parseRefFromUrl(url);
			}
			slots.push({ key: key, name: name, url: url, ref_code: ref, tags: slotTags });
		});
		payload.class_qr_links = slots;
	},

	/**
	 * Lấy mã ref từ link chatbot (?id=xxx) — trùng logic PHP.
	 */
	parseRefFromUrl: function (url) {
		var raw = String(url || "").trim();
		if (!raw) {
			return "";
		}
		var qIdx = raw.indexOf("?");
		if (qIdx < 0) {
			return "";
		}
		var query = raw.substring(qIdx + 1).split("#")[0];
		var parts = query.split("&");
		var keys = ["id", "ref", "ref_code", "code"];
		for (var i = 0; i < parts.length; i++) {
			var kv = parts[i].split("=");
			if (kv.length < 2) {
				continue;
			}
			var k = decodeURIComponent(kv[0] || "").toLowerCase();
			if (keys.indexOf(k) >= 0) {
				var v = decodeURIComponent(kv.slice(1).join("=") || "").trim();
				if (v) {
					return v;
				}
			}
		}
		return "";
	},

	post: function (mode, code, payload, extra) {
		var data = {
			module: app.getModuleName(),
			parent: app.getParentModuleName(),
			action: "IntegrationsAjax",
			mode: mode,
			code: code
		};
		if (payload) {
			data.payload = JSON.stringify(payload);
		}
		if (extra && typeof extra === "object") {
			jQuery.each(extra, function (k, v) {
				data[k] = v;
			});
		}
		return app.request.post({ data: data });
	},

	setBusy: function (btn, busy) {
		if (!btn || !btn.length) {
			return;
		}
		btn.toggleClass("is-busy", !!busy);
		btn.prop("disabled", !!busy);
	},

	notify: function (message, isError) {
		if (!message) {
			return;
		}
		if (app.helper) {
			if (isError && app.helper.showErrorNotification) {
				app.helper.showErrorNotification({ message: message });
				return;
			}
			if (!isError && app.helper.showSuccessNotification) {
				app.helper.showSuccessNotification({ message: message });
				return;
			}
		}
	},

	saveForm: function (form) {
		var self = this;
		var code = form.data("code");
		var saveBtn = form.find(".nk-integ-save");
		var payload;
		try {
			payload = this.collectPayload(form);
		} catch (err) {
			this.showMessage(form, err.message, true);
			this.notify(err.message, true);
			return;
		}
		this.setBusy(saveBtn, true);
		this.post("save", code, payload).then(function (err, data) {
			self.setBusy(saveBtn, false);
			if (err) {
				var msg = (err && err.message) || "Không lưu được.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			self.applyConnection(form, data && data.connection);
			var okMsg = (data && data.message) || "Đã lưu.";
			self.showMessage(form, okMsg, false);
			self.notify(okMsg, false);
			form.find('input[type=password], textarea[name="service_account_json"]').val("");
		});
	},

	testConnection: function (form, testBtn, opts) {
		var self = this;
		var code = form.data("code");
		opts = opts || {};
		var extra = {};
		var payload = null;
		if (opts.source_id) {
			extra.source_id = opts.source_id;
			payload = { source_id: opts.source_id };
		}
		if (opts.test_all) {
			extra.test_all = 1;
			payload = { test_all: 1 };
		}
		this.setBusy(testBtn, true);
		this.post("test", code, payload, extra).then(function (err, data) {
			self.setBusy(testBtn, false);
			if (err) {
				var msg = (err && err.message) || "Test thất bại.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				if (opts.source_id) {
					self.patchSourceRow(form, opts.source_id, { success: false, message: msg, error: msg });
				}
				return;
			}
			self.applyConnection(form, data && data.connection);
			var ok = !!(data && data.success);
			var msg2 = (data && data.message) || (ok ? "Kết nối thành công." : "Chưa kết nối được.");
			self.showMessage(form, msg2, !ok);
			self.notify(msg2, !ok);
			if (opts.source_id) {
				self.patchSourceRow(form, opts.source_id, data || {});
			}
			if (data && data.results && data.results.length) {
				data.results.forEach(function (r) {
					if (r && r.source_id) {
						self.patchSourceRow(form, r.source_id, r);
					}
				});
			}
		});
	},

	/**
	 * Tải danh sách nhãn follower hiện có trên Zalo OA (để admin đối chiếu
	 * tên nhãn CRM muốn đồng bộ với tên nhãn khách đã tạo sẵn).
	 */
	loadZaloTagList: function (form, btn) {
		var self = this;
		this.setBusy(btn, true);
		this.post("zaloOaTags", "zalo_oa", null, {}).then(function (err, data) {
			self.setBusy(btn, false);
			var list = form.find("[data-role=zalo-taglist]");
			if (err) {
				var msg = (err && err.message) || "Không tải được danh sách nhãn OA.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				list.empty().append(
					jQuery("<li>").addClass("nk-integ-taglist__empty").text(msg)
				);
				return;
			}
			var tags = (data && data.tags) || [];
			list.empty();
			if (!tags.length) {
				list.append(jQuery("<li>").addClass("nk-integ-taglist__empty").text("OA chưa có nhãn nào."));
			} else {
				tags.forEach(function (t) {
					list.append(jQuery("<li>").text(t));
				});
			}
			var okMsg = (data && data.message) || ("Đã tải " + tags.length + " nhãn.");
			self.showMessage(form, okMsg, false);
			self.notify(okMsg, false);
		});
	},

	syncMisaCatalog: function (form, btn) {
		var self = this;
		this.setBusy(btn, true);
		this.post("syncMisaCatalog", "misa", null, {}).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Đồng bộ danh mục MISA thất bại.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			var msg2 = (data && data.message) || "Đã đồng bộ danh mục MISA.";
			self.showMessage(form, msg2, false);
			self.notify(msg2, false);
		});
	},

	/**
	 * Màn hình ánh xạ kho CRM → kho MISA.
	 */
	loadMisaWarehouseMap: function (form, btn) {
		var self = this;
		this.setBusy(btn, true);
		this.post("misaWarehouseMap", "misa", null, {}).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Không tải được danh sách kho.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			self.renderMisaWarehouseMap(form, data);
		});
	},

	syncMisaStockCatalog: function (form, btn) {
		var self = this;
		this.setBusy(btn, true);
		this.post("misaStockCatalog", "misa", null, {}).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Đồng bộ kho MISA thất bại.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			var msg2 = (data && data.message) || "Đã đồng bộ kho từ MISA.";
			self.showMessage(form, msg2, false);
			self.notify(msg2, false);
			if (data && data.warehouses) {
				self.renderMisaWarehouseMap(form, data);
			} else {
				self.loadMisaWarehouseMap(form, btn);
			}
		});
	},

	autoMapMisaWarehouses: function (form, btn) {
		var self = this;
		this.setBusy(btn, true);
		this.post("misaWarehouseMapAuto", "misa", null, {}).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Tự ánh xạ kho thất bại.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			self.renderMisaWarehouseMap(form, data);
			self.notify((data && data.message) || "Đã chạy tự ánh xạ theo tên.", false);
		});
	},

	saveMisaWarehouseMap: function (form, btn, whCode) {
		var self = this;
		var row = btn.closest("tr");
		var codeInput = row.find('[data-role="whmap-code"]');
		var nameInput = row.find('[data-role="whmap-name"]');
		var stockCode = String(codeInput.val() || "").trim();
		if (!stockCode) {
			var m1 = "Nhập mã kho MISA trước khi lưu.";
			this.showMessage(form, m1, true);
			this.notify(m1, true);
			return;
		}
		this.setBusy(btn, true);
		this.post("misaWarehouseMapSave", "misa", {
			wh_code: whCode,
			misa_stock_code: stockCode,
			stock_name: String(nameInput.val() || "").trim()
		}, {}).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Không lưu được map kho.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			self.renderMisaWarehouseMap(form, data);
			self.notify((data && data.message) || "Đã lưu map kho.", false);
		});
	},

	deleteMisaWarehouseMap: function (form, btn, whCode) {
		var self = this;
		if (!window.confirm("Xoá ánh xạ kho " + whCode + " sang MISA?")) {
			return;
		}
		this.setBusy(btn, true);
		this.post("misaWarehouseMapDelete", "misa", { wh_code: whCode }, {}).then(function (err, data) {
			self.setBusy(btn, false);
			if (err) {
				var msg = (err && err.message) || "Không xoá được map kho.";
				self.showMessage(form, msg, true);
				self.notify(msg, true);
				return;
			}
			self.renderMisaWarehouseMap(form, data);
			self.notify((data && data.message) || "Đã xoá map kho.", false);
		});
	},

	renderMisaWarehouseMap: function (form, data) {
		var wrap = form.find('[data-role="misa-whmap"]');
		if (!wrap.length) {
			return;
		}
		var body = wrap.find('[data-role="misa-whmap-body"]');
		var table = wrap.find('[data-role="misa-whmap-table"]');
		var empty = wrap.find('[data-role="misa-whmap-empty"]');
		var hint = wrap.find('[data-role="misa-whmap-hint"]');
		var warehouses = (data && data.warehouses) || [];
		var stocks = (data && data.misa_stocks) || [];

		body.empty();
		if (!warehouses.length) {
			table.attr("hidden", "hidden");
			empty.removeAttr("hidden").text("Chưa có kho nào trong CRM.");
			hint.attr("hidden", "hidden");
			return;
		}
		empty.attr("hidden", "hidden");
		table.removeAttr("hidden");

		var stockOptions = ['<option value="">— Chọn mã kho MISA —</option>'];
		jQuery.each(stocks, function (i, s) {
			stockOptions.push('<option value="' + selfEscape(s.code) + '">' + selfEscape(s.code) + " — " + selfEscape(s.name) + "</option>");
		});

		jQuery.each(warehouses, function (i, w) {
			var code = String(w.misa_stock_code || "");
			var name = String(w.stock_name || "");
			var statusHtml;
			var statusClass;
			if (w.on_misa) {
				statusHtml = "Đã có trên MISA";
				statusClass = "is-ok";
			} else if (w.mapped) {
				statusHtml = "Chưa có trên MISA";
				statusClass = "is-warn";
			} else {
				statusHtml = "Chưa ánh xạ";
				statusClass = "is-error";
			}
			var warn = w.warning ? '<p class="nk-integ-whmap__row-warn">' + selfEscape(w.warning) + "</p>" : "";
			var row = $("<tr>")
				.addClass("nk-integ-whmap__row")
				.attr("data-wh-code", selfEscape(w.wh_code));
			row.append($("<td>").addClass("nk-integ-whmap__code").text(w.wh_code));
			row.append($("<td>").text(w.wh_name || "—"));
			var tdCode = $("<td>").addClass("nk-integ-whmap__cell-code");
			tdCode.append(
				$("<input>")
					.attr("type", "text")
					.attr("data-role", "whmap-code")
					.addClass("nk-integ-whmap__input")
					.attr("value", code)
					.attr("placeholder", "VD: KHODAOTAO")
					.attr("list", "misaStockList-" + w.wh_code)
			);
			tdCode.append(
				$("<datalist>").attr("id", "misaStockList-" + w.wh_code).html(stockOptions.join(""))
			);
			row.append(tdCode);
			var tdName = $("<td>");
			tdName.append(
				$("<input>")
					.attr("type", "text")
					.attr("data-role", "whmap-name")
					.addClass("nk-integ-whmap__input")
					.attr("value", name)
					.attr("placeholder", "Tên kho trên MISA")
			);
			row.append(tdName);
			var tdStatus = $("<td>").addClass("nk-integ-whmap__status").addClass(statusClass);
			tdStatus.append($("<span>").text(statusHtml));
			tdStatus.append(warn);
			row.append(tdStatus);
			var tdActions = $("<td>").addClass("nk-integ-whmap__actions");
			tdActions.append(
				$("<button>")
					.attr("type", "button")
					.addClass("mk-settings-btn mk-settings-btn--outline nk-integ-whmap-save")
					.attr("data-wh-code", selfEscape(w.wh_code))
					.html('<span class="nk-integ-btn__label">Lưu</span>')
			);
			if (w.mapped) {
				tdActions.append(
					$("<button>")
						.attr("type", "button")
						.addClass("mk-settings-btn mk-settings-btn--outline nk-integ-whmap-delete")
						.attr("data-wh-code", selfEscape(w.wh_code))
						.html('<span class="nk-integ-btn__label">Xoá</span>')
				);
			}
			row.append(tdActions);
			body.append(row);
		});

		if (!stocks.length) {
			hint.removeAttr("hidden").text(
				"Chưa có danh mục kho nào trong cache MISA. Bấm \"Đồng bộ kho từ MISA\" để tải mã kho thật."
			);
		} else {
			hint.attr("hidden", "hidden");
		}
	},

	patchSourceRow: function (form, sourceId, result) {
		var row = form.find('.nk-integ-gs-item[data-source-id="' + sourceId + '"]');
		if (!row.length) {
			return;
		}
		var ok = !!(result && result.success);
		row.removeClass("nk-integ-gs-item--ok nk-integ-gs-item--error nk-integ-gs-item--idle");
		row.addClass(ok ? "nk-integ-gs-item--ok" : "nk-integ-gs-item--error");
		var errEl = row.find("[data-role=gs-source-error]");
		var text = ok
			? (result.message || "OK")
			: (result.error || result.message || "Lỗi không xác định");
		errEl.text(text);
		errEl.toggleClass("is-empty", false);
		errEl.toggleClass("is-ok", ok);
	},

	renderSourcesList: function (form, sourcesUi) {
		var wrap = form.find("[data-role=gs-sources]");
		if (!wrap.length) {
			return;
		}
		var list = wrap.find("[data-role=gs-list]");
		var empty = wrap.find("[data-role=gs-empty]");
		if (!sourcesUi || !sourcesUi.length) {
			if (list.length) {
				list.remove();
			}
			if (!empty.length) {
				wrap.append('<p class="nk-integ-gs-empty" data-role="gs-empty">Chưa có nguồn trong danh sách.</p>');
			}
			return;
		}
		if (empty.length) {
			empty.remove();
		}
		if (!list.length) {
			list = jQuery('<ul class="nk-integ-gs-list" data-role="gs-list"></ul>');
			wrap.append(list);
		}
		var html = "";
		sourcesUi.forEach(function (src) {
			var status = src.status || "idle";
			var en = src.enabled
				? '<span class="nk-integ-gs-pill nk-integ-gs-pill--on">Bật</span>'
				: '<span class="nk-integ-gs-pill nk-integ-gs-pill--off">Tắt</span>';
			var err = src.last_error || "—";
			var errClass = src.last_error ? "" : " is-empty";
			html +=
				'<li class="nk-integ-gs-item nk-integ-gs-item--' +
				status +
				'" data-source-id="' +
				src.id +
				'">' +
				'<div class="nk-integ-gs-item__main">' +
				'<div class="nk-integ-gs-item__title">' +
				'<span class="nk-integ-gs-item__name">' +
				jQuery("<div>").text(src.name || "#" + src.id).html() +
				"</span>" +
				en +
				'<span class="nk-integ-gs-pill">' +
				jQuery("<div>").text(src.target_label || "Leads").html() +
				"</span></div>" +
				'<div class="nk-integ-gs-item__meta"><code>' +
				jQuery("<div>").text(src.spreadsheet_short || "—").html() +
				"</code><span>· tab " +
				jQuery("<div>").text(src.sheet_range || "Sheet1").html() +
				"</span></div>" +
				'<p class="nk-integ-gs-item__err' +
				errClass +
				'" data-role="gs-source-error">' +
				jQuery("<div>").text(err).html() +
				"</p></div>" +
				'<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-gs-test" data-code="google_sheet" data-source-id="' +
				src.id +
				'"><span class="nk-integ-btn__label">Test</span></button></li>';
		});
		list.html(html);
	},

	applyConnection: function (form, conn) {
		if (!conn) {
			return;
		}
		var card = form.closest(".nk-integ-card");
		var status = conn.status || "not_configured";
		card.attr("data-status", status);

		var badge = card.find("[data-role=status]");
		badge.attr("class", "nk-integ-badge nk-integ-badge--" + status);
		badge.find(".nk-integ-badge__text").text(conn.status_label || status);

		var lastSync = conn.last_sync || "—";
		var lastError = conn.last_error || "—";
		card.find("[data-role=last-sync]").text(lastSync);
		card.find("[data-role=last-error]").text(lastError);

		var errStat = card.find(".nk-integ-stat--error");
		if (conn.last_error) {
			errStat.addClass("is-active");
		} else {
			errStat.removeClass("is-active");
		}

		form.find('input[name="enabled"]').prop("checked", !!conn.enabled);

		if (conn.code === "google_sheet" && conn.extra) {
			var gs = conn.extra;
			if (gs.spreadsheet_id != null) {
				form.find('input[name="spreadsheet_id"]').val(gs.spreadsheet_id);
			}
			if (gs.sheet_range != null) {
				form.find('input[name="sheet_range"]').val(gs.sheet_range);
			}
			if (gs.column_map_json != null) {
				form.find('textarea[name="column_map"]').val(gs.column_map_json);
			}
			if (gs.sources_json != null) {
				form.find('textarea[name="sources_json"]').val(gs.sources_json);
			}
			if (gs.sources_summary) {
				form.find("[data-role=gs-summary]").val(gs.sources_summary);
			}
			if (gs.sources_ui) {
				this.renderSourcesList(form, gs.sources_ui);
			}
			if (gs.service_account_email) {
				var chip = form.find("[data-role=sa-chip] span").last();
				if (chip.length) {
					chip.text("Đã cấu hình: " + gs.service_account_email);
				}
			}
		}

		if (conn.code === "zalo_oa" && conn.extra) {
			var ex = conn.extra;
			if (ex.app_id != null) {
				form.find('input[name="app_id"]').val(ex.app_id);
			}
			if (ex.oa_id != null) {
				form.find('input[name="oa_id"]').val(ex.oa_id);
			}
			var $oaChip = card.find("[data-role=zalo-oa-chip]");
			var $oaName = card.find("[data-role=zalo-oa-name]");
			if (ex.oa_name) {
				$oaName.text(ex.oa_name);
				$oaChip.removeAttr("hidden").removeClass("nk-integ-chip--muted");
			}
			var $exp = card.find("[data-role=zalo-expiry]");
			if (ex.expires_at) {
				$exp.text("Hết hạn access token: " + ex.expires_at).removeAttr("hidden");
			}
			if (ex.secret_configured && !form.find("[data-role=zalo-secret-chip]").length) {
				form.find('input[name="secret_key"]').after(
					'<em class="nk-integ-field__hint" data-role="zalo-secret-chip">đã cấu hình</em>'
				);
			}
			if (ex.refresh_token_configured && !form.find("[data-role=zalo-refresh-chip]").length) {
				form.find('input[name="refresh_token"]').after(
					'<em class="nk-integ-field__hint" data-role="zalo-refresh-chip">đã cấu hình</em>'
				);
			}
			if (ex.tag_sync) {
				var ts = ex.tag_sync;
				form.find('input[name="tag_sync_enabled"]').prop("checked", ts.enabled !== "0");
				if (ts.modules != null) {
					form.find('input[name="tag_sync_modules"]').val(ts.modules);
				}
				if (ts.whitelist != null) {
					form.find('textarea[name="tag_sync_whitelist"]').val(ts.whitelist);
				}
				if (ts.exclusive_groups != null) {
					form.find('textarea[name="tag_sync_exclusive_groups"]').val(ts.exclusive_groups);
				}
				if (ts.alias != null) {
					form.find('textarea[name="tag_sync_alias"]').val(ts.alias);
				}
				if (ts.cache_ttl != null) {
					form.find('input[name="tag_sync_cache_ttl"]').val(ts.cache_ttl);
				}
			}
			if (ex.qr_scan) {
				var qs = ex.qr_scan;
				form.find('input[name="qr_scan_enabled"]').prop("checked", qs.enabled !== "0");
				if (qs.targets != null) {
					form.find('input[name="qr_scan_targets"]').val(qs.targets);
				}
				var picked = (qs.tag_list && qs.tag_list.length) ? qs.tag_list : [];
				var $sel = form.find('select[name="qr_scan_tags"]');
				if ($sel.length) {
					$sel.find("option").each(function () {
						var opt = jQuery(this);
						opt.prop("selected", picked.indexOf(opt.val()) >= 0);
					});
				}
				var $qrInput = form.find('[data-role="qr-scan-tags-input"]');
				if ($qrInput.length) {
					var seen = {};
					var clean = [];
					picked.forEach(function (t) {
						var key = String(t || "").trim();
						if (key && !seen[key]) {
							seen[key] = true;
							clean.push(key);
						}
					});
					$qrInput.val(clean.join(","));
				}
				this.paintQrTagPicker(form);
			}
		}
	},

	showMessage: function (form, message, isError) {
		var box = form.find("[data-role=message]");
		if (!message) {
			box.attr("hidden", "hidden").text("").removeClass("is-error");
			return;
		}
		box.removeAttr("hidden").toggleClass("is-error", !!isError).text(message);
	}
});

/**
 * Escape chuỗi khi chèn vào HTML (dùng cho option/datalist).
 */
function selfEscape(value) {
	if (value === null || value === undefined) {
		return "";
	}
	return String(value)
		.replace(/&/g, "&amp;")
		.replace(/</g, "&lt;")
		.replace(/>/g, "&gt;")
		.replace(/"/g, "&quot;")
		.replace(/'/g, "&#39;");
}
