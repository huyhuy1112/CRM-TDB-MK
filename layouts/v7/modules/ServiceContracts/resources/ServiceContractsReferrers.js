/**
 * ServiceContracts — "Người giới thiệu" list/CRUD (Tuibao, SALES app).
 * API: index.php?module=ServiceContracts&action=ModernApi&mode=...
 */
(function ($) {
	"use strict";

	var BUILD = "20261109_ref1";
	var API_URL = "index.php";

	var state = {
		referrers: [],
		sources: [],
		tiers: [],
		search: "",
		onlyActive: false,
	};

	/* ------------------------------------------------------------- helpers */

	function esc(value) {
		return String(value == null ? "" : value)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	}

	function formatMoneyVnd(n) {
		if (n === null || n === undefined || n === "") return "";
		var num = Math.round(Number(n) || 0);
		return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".") + " ₫";
	}

	function todayYmd() {
		var d = new Date();
		var m = d.getMonth() + 1;
		var day = d.getDate();
		return (
			d.getFullYear() +
			"-" +
			(m < 10 ? "0" : "") +
			m +
			"-" +
			(day < 10 ? "0" : "") +
			day
		);
	}

	function extractError(res) {
		var msg = (res && (res.error || res.message)) || "Yêu cầu thất bại";
		if (msg && typeof msg === "object") {
			msg = msg.message || msg.title || "Yêu cầu thất bại";
		}
		return String(msg);
	}

	function apiRequest(mode, extra) {
		var params = $.extend(
			{ module: "ServiceContracts", action: "ModernApi", mode: mode },
			extra || {}
		);
		return new Promise(function (resolve, reject) {
			if (window.app && app.request && app.request.post) {
				app.request.post({ data: params }).then(function (err, res) {
					if (err) {
						reject(
							typeof err === "string"
								? new Error(err)
								: new Error((err && err.message) || "Yêu cầu thất bại")
						);
						return;
					}
					if (res && res.success === false) {
						reject(new Error(extractError(res)));
						return;
					}
					var body = res && res.result ? res.result : res;
					if (!body || body.success === false) {
						reject(new Error(extractError(body)));
						return;
					}
					resolve(body);
				});
				return;
			}
			reject(new Error("app.request unavailable"));
		});
	}

	function showAlert(message, isError) {
		var $box = $("#mkRefAlert");
		if (!message) {
			$box.attr("hidden", true).text("");
			return;
		}
		$box.removeAttr("hidden")
			.text(message)
			.toggleClass("mk-ref__alert--error", !!isError);
	}

	function showFormError(message) {
		var $box = $("#mkRefFormError");
		if (!message) {
			$box.attr("hidden", true).text("");
			return;
		}
		$box.removeAttr("hidden").text(message);
	}

	function showCodeError(message) {
		var $box = $("#mkRefCodeError");
		if (!message) {
			$box.attr("hidden", true).text("");
			return;
		}
		$box.removeAttr("hidden").text(message);
	}

	/* ------------------------------------------------------------- rendering */

	function tierLabel(prefix) {
		var p = String(prefix || "D").toUpperCase();
		var found = null;
		state.tiers.forEach(function (t) {
			if (String(t.prefix || "").toUpperCase() === p) found = t;
		});
		if (!found) return p;
		return p + " — " + found.tier_name;
	}

	function tierReward(prefix) {
		var p = String(prefix || "D").toUpperCase();
		var found = null;
		state.tiers.forEach(function (t) {
			if (String(t.prefix || "").toUpperCase() === p) found = t;
		});
		return found ? found.reward_amount : null;
	}

	function validLabel(row) {
		var from = String(row.valid_from || "");
		var to = String(row.valid_to || "");
		if (!from && !to) return "Không giới hạn";
		if (from && to) return from + " → " + to;
		if (from) return "Từ " + from;
		return "Đến " + to;
	}

	function filtered() {
		var q = String(state.search || "").trim().toLowerCase();
		return state.referrers.filter(function (r) {
			if (state.onlyActive && !r.is_active) return false;
			if (!q) return true;
			var hay = [r.full_name, r.referral_code, r.phone, r.source, r.tier_name]
				.join(" ")
				.toLowerCase();
			return hay.indexOf(q) >= 0;
		});
	}

	function renderRows() {
		var rows = filtered();
		var $tbody = $("#mkRefTbody");
		var $empty = $("#mkRefEmpty");
		var $wrap = $(".mk-ref__table-wrap");

		$("#mkRefCount").text(rows.length + " / " + state.referrers.length + " người giới thiệu");

		if (!rows.length) {
			$tbody.html("");
			$empty.removeAttr("hidden");
			$wrap.hide();
			return;
		}
		$empty.attr("hidden", true);
		$wrap.show();

		$tbody.html(
			rows
				.map(function (r) {
					var active = !!r.is_active;
					var reward = tierReward(r.tier_prefix);
					return (
						'<tr class="mk-ref-row' +
						(active ? "" : " mk-ref-row--off") +
						'" data-id="' +
						esc(r.id) +
						'">'
						+ '<td class="mk-ref-td-date">' + esc(r.created_date) + "</td>"
						+ '<td class="mk-ref-td-name"><strong>' + esc(r.full_name) + "</strong></td>"
						+ '<td class="mk-ref-td-source">' + esc(r.source || "—") + "</td>"
						+ '<td class="mk-ref-td-phone">' + esc(r.phone || "—") + "</td>"
						+ '<td class="mk-ref-td-code"><code class="mk-ref-code">' + esc(r.referral_code) + "</code></td>"
						+ '<td class="mk-ref-td-tier">' + esc(tierLabel(r.tier_prefix)) + "</td>"
						+ '<td class="mk-ref-td-reward">' + esc(formatMoneyVnd(reward)) + "</td>"
						+ '<td class="mk-ref-td-valid">' + esc(validLabel(r)) + "</td>"
						+ '<td class="mk-ref-td-active">'
						+ '<label class="mk-ref-switch mk-ref-switch--inline" title="Bật/tắt mã">'
						+ '<input type="checkbox" class="js-mk-ref-toggle" data-id="' + esc(r.id) + '"' + (active ? " checked" : "") + " />"
						+ '<span class="mk-ref-switch__track"></span>'
						+ "</label>"
						+ '<span class="mk-ref-badge ' + (active ? "mk-ref-badge--on" : "mk-ref-badge--off") + '">'
						+ (active ? "Đang bật" : "Đã tắt")
						+ "</span>"
						+ "</td>"
						+ '<td class="mk-ref-td-actions">'
						+ '<button type="button" class="mk-ref-icon-btn js-mk-ref-edit" data-id="' + esc(r.id) + '" title="Sửa"><span class="fa fa-pencil" aria-hidden="true"></span></button>'
						+ '<button type="button" class="mk-ref-icon-btn js-mk-ref-code" data-id="' + esc(r.id) + '" title="Đổi mã"><span class="fa fa-exchange" aria-hidden="true"></span></button>'
						+ "</td>"
						+ "</tr>"
					);
				})
				.join("")
		);
	}

	/* ------------------------------------------------------------- modals */

	function fillSourceSelect(selected) {
		var html = '<option value="">—</option>';
		state.sources.forEach(function (s) {
			html +=
				'<option value="' +
				esc(s) +
				'"' +
				(String(s) === String(selected) ? " selected" : "") +
				">" +
				esc(s) +
				"</option>";
		});
		$("#mkRefSource").html(html);
	}

	function fillTierSelect(selected) {
		var html = "";
		var list = state.tiers.length
			? state.tiers
			: [{ prefix: "D", tier_name: "Standard", reward_amount: 0 }];
		list.forEach(function (t) {
			html +=
				'<option value="' +
				esc(t.prefix) +
				'"' +
				(String(t.prefix || "").toUpperCase() === String(selected || "D").toUpperCase() ? " selected" : "") +
				">" +
				esc(String(t.prefix) + " — " + (t.tier_name || "")) +
				"</option>";
		});
		$("#mkRefTier").html(html);
		updateTierHint();
	}

	function updateTierHint() {
		var prefix = $("#mkRefTier").val();
		var reward = tierReward(prefix);
		$("#mkRefTierHint").text(
			reward !== null && reward !== undefined
				? "Hoa hồng: " + formatMoneyVnd(reward)
				: ""
		);
	}

	function openForm(row) {
		showFormError("");
		if (row) {
			$("#mkRefModalTitle").text("Sửa người giới thiệu");
			$("#mkRefId").val(row.id);
			$("#mkRefCreatedDate").val(row.created_date || todayYmd());
			$("#mkRefName").val(row.full_name || "");
			fillSourceSelect(row.source || "");
			$("#mkRefPhone").val(row.phone || "");
			$("#mkRefCode").val(row.referral_code || "");
			fillTierSelect(row.tier_prefix || "D");
			$("#mkRefValidFrom").val(row.valid_from || "");
			$("#mkRefValidTo").val(row.valid_to || "");
			$("#mkRefNote").val(row.note || "");
			$("#mkRefActive").prop("checked", !!row.is_active);
		} else {
			$("#mkRefModalTitle").text("Thêm người giới thiệu");
			$("#mkRefId").val("");
			$("#mkRefCreatedDate").val(todayYmd());
			$("#mkRefName").val("");
			fillSourceSelect("");
			$("#mkRefPhone").val("");
			$("#mkRefCode").val("");
			fillTierSelect("D");
			$("#mkRefValidFrom").val("");
			$("#mkRefValidTo").val("");
			$("#mkRefNote").val("");
			$("#mkRefActive").prop("checked", true);
		}
		$("#mkRefModal").removeAttr("hidden");
		setTimeout(function () {
			$("#mkRefName").trigger("focus");
		}, 30);
	}

	function closeModals() {
		$("#mkRefModal").attr("hidden", true);
		$("#mkRefCodeModal").attr("hidden", true);
	}

	function openCodeForm(row) {
		showCodeError("");
		$("#mkRefCodeId").val(row.id);
		$("#mkRefNewCode").val(row.referral_code || "");
		$("#mkRefCodeModal").removeAttr("hidden");
		setTimeout(function () {
			$("#mkRefNewCode").trigger("focus");
		}, 30);
	}

	function findRow(id) {
		var found = null;
		state.referrers.forEach(function (r) {
			if (String(r.id) === String(id)) found = r;
		});
		return found;
	}

	function upsertLocal(row) {
		if (!row) return;
		var replaced = false;
		state.referrers = state.referrers.map(function (r) {
			if (String(r.id) === String(row.id)) {
				replaced = true;
				return row;
			}
			return r;
		});
		if (!replaced) state.referrers.unshift(row);
	}

	/* ------------------------------------------------------------- actions */

	function collectForm() {
		return {
			id: $("#mkRefId").val() || 0,
			created_date: $("#mkRefCreatedDate").val() || "",
			full_name: $("#mkRefName").val() || "",
			source: $("#mkRefSource").val() || "",
			phone: $("#mkRefPhone").val() || "",
			referral_code: $("#mkRefCode").val() || "",
			tier_prefix: $("#mkRefTier").val() || "D",
			valid_from: $("#mkRefValidFrom").val() || "",
			valid_to: $("#mkRefValidTo").val() || "",
			note: $("#mkRefNote").val() || "",
			is_active: $("#mkRefActive").prop("checked") ? 1 : 0,
		};
	}

	function saveForm() {
		showFormError("");
		var payload = collectForm();
		if (!String(payload.full_name).trim()) {
			showFormError("Tên người giới thiệu là bắt buộc.");
			return;
		}
		$("#mkRefSave").prop("disabled", true);
		apiRequest("save_referrer", { payload: JSON.stringify(payload) })
			.then(function (res) {
				if (res && res.referrer) upsertLocal(res.referrer);
				renderRows();
				closeModals();
				showAlert("Đã lưu người giới thiệu.", false);
			})
			.catch(function (err) {
				showFormError((err && err.message) || "Không lưu được.");
			})
			.then(function () {
				$("#mkRefSave").prop("disabled", false);
			});
	}

	function toggleActive(id, active) {
		var row = findRow(id);
		apiRequest("toggle_referrer", { id: id, is_active: active ? 1 : 0 })
			.then(function (res) {
				if (res && res.referrer) upsertLocal(res.referrer);
				renderRows();
				showAlert(
					"Mã " + (row ? row.referral_code : "") + (active ? " đã được bật." : " đã được tắt."),
					false
				);
			})
			.catch(function (err) {
				showAlert((err && err.message) || "Không cập nhật được trạng thái.", true);
				renderRows();
			});
	}

	function changeCode() {
		showCodeError("");
		var id = $("#mkRefCodeId").val();
		var code = $("#mkRefNewCode").val() || "";
		if (!String(code).trim()) {
			showCodeError("Mã mới không được để trống.");
			return;
		}
		apiRequest("change_referrer_code", { id: id, code: code })
			.then(function (res) {
				if (res && res.referrer) upsertLocal(res.referrer);
				renderRows();
				closeModals();
				var n = res && res.referrer ? res.referrer.backfilled_count : 0;
				showAlert(
					"Đã đổi mã" + (n ? " và cập nhật " + n + " hợp đồng." : "."),
					false
				);
			})
			.catch(function (err) {
				showCodeError((err && err.message) || "Không đổi được mã.");
			});
	}

	function reload() {
		return apiRequest("referrer_list", {})
			.then(function (res) {
				if (res && Array.isArray(res.items)) {
					state.referrers = res.items;
				}
				if (res && Array.isArray(res.sources)) {
					state.sources = res.sources;
				}
				if (res && Array.isArray(res.affiliate_tiers)) {
					state.tiers = res.affiliate_tiers;
				}
				renderRows();
			})
			.catch(function (err) {
				showAlert((err && err.message) || "Không tải được danh sách.", true);
			});
	}

	/* ------------------------------------------------------------- init */

	function isScoped() {
		return (
			$("body").data("module") === "ServiceContracts" &&
			$("body").data("view") === "Referrers" &&
			$("#mk-ref-app").length > 0
		);
	}

	function bind() {
		$("#mkRefCreate").off("click.mkRef").on("click.mkRef", function () {
			openForm(null);
		});

		$("#mkRefSearch").off("input.mkRef").on("input.mkRef", function () {
			state.search = $(this).val();
			renderRows();
		});

		$("#mkRefOnlyActive").off("change.mkRef").on("change.mkRef", function () {
			state.onlyActive = $(this).prop("checked");
			renderRows();
		});

		$("#mkRefTier").off("change.mkRef").on("change.mkRef", updateTierHint);

		$("#mkRefForm").off("submit.mkRef").on("submit.mkRef", function (e) {
			e.preventDefault();
			saveForm();
		});

		$("#mkRefCodeForm").off("submit.mkRef").on("submit.mkRef", function (e) {
			e.preventDefault();
			changeCode();
		});

		$(document).off("click.mkRef").on("click.mkRef", "[data-mk-ref-close]", function () {
			closeModals();
		});

		$("#mkRefTbody")
			.off("click.mkRef", ".js-mk-ref-edit")
			.on("click.mkRef", ".js-mk-ref-edit", function () {
				var row = findRow($(this).data("id"));
				if (row) openForm(row);
			});

		$("#mkRefTbody")
			.off("click.mkRef", ".js-mk-ref-code")
			.on("click.mkRef", ".js-mk-ref-code", function () {
				var row = findRow($(this).data("id"));
				if (row) openCodeForm(row);
			});

		$("#mkRefTbody")
			.off("change.mkRef", ".js-mk-ref-toggle")
			.on("change.mkRef", ".js-mk-ref-toggle", function () {
				toggleActive($(this).data("id"), $(this).prop("checked"));
			});

		$(document)
			.off("keydown.mkRef")
			.on("keydown.mkRef", function (e) {
				if (e.key === "Escape") closeModals();
			});
	}

	function boot() {
		if (!isScoped()) return;
		state.referrers = Array.isArray(window.MK_REFERRERS_DATA) ? window.MK_REFERRERS_DATA : [];
		state.sources = Array.isArray(window.MK_REFERRER_SOURCES) ? window.MK_REFERRER_SOURCES : [];
		state.tiers = Array.isArray(window.MK_REFERRER_TIERS) ? window.MK_REFERRER_TIERS : [];
		bind();
		renderRows();
		reload();
	}

	$(function () {
		boot();
	});

	window.MkServiceContractsReferrers = {
		build: BUILD,
		reload: reload,
	};
})(jQuery);
