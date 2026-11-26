/* ServiceContracts list — Lovable UI (Leads shell) + affiliate column */
(function () {
  "use strict";

  var ANY = "__any__";
  var PAGE_SIZE = (window.MkListPageSize && MkListPageSize.get("ServiceContracts")) || 20;
  var ref = window.ServiceContractsLovableRef;
  var store = window.ServiceContractsLocalStore;
  var icons = window.LeadsMkIcons;
  var COL_COUNT = 14;
  var FINANCE_FALLBACK = [
    "Dưới 470 triệu",
    "470 triệu - 520 triệu",
    "520 triệu đến 700 triệu",
    "Trên 700 triệu",
    "Trên 1 tỷ",
  ];

  function t(key, fallback) {
    if (typeof app !== "undefined" && app.vtranslate) {
      var translated = app.vtranslate(key);
      if (translated && translated !== key) return translated;
    }
    return fallback || key;
  }

  function pick(vi, en) {
    return ref && ref.pickLabel ? ref.pickLabel(vi, en) : vi;
  }

  var FRANCHISE_STATUS_OPTS = [
    "Quan Tâm/Tham Khảo",
    "Không đủ tài chính",
    "Đã Kí Quỹ",
    "Đang chăm sóc",
    "Chuyển sang TDB",
  ];
  var DATA_SOURCE_OPTS = ["Website", "Zalo", "Facebook", "TikTok", "Được giới thiệu"];
  var CONTACT_STATUS_OPTS = ["Chưa gọi", "Đã gọi/Đã tư vấn", "Đã gửi tư vấn", "Chưa liên hệ được", "Thuê bao/Sai số", "Thuê bao", "Gọi lại sau", "Ngưng chăm sóc", "Ko nghe Máy Lần 1"];

  function getPresetSegments() {
    return [
      {
        id: "caring",
        name: pick("Đang chăm sóc", "In care"),
        filters: { franchiseStatus: "Đang chăm sóc" },
      },
      {
        id: "interested",
        name: pick("Quan tâm / Tham khảo", "Interested"),
        filters: { franchiseStatus: "Quan Tâm/Tham Khảo" },
      },
      {
        id: "deposit",
        name: pick("Đã ký quỹ", "Deposited"),
        filters: { franchiseStatus: "Đã Kí Quỹ" },
      },
      {
        id: "care",
        name: pick("Chăm sóc", "Care"),
        filters: {},
      },
    ];
  }

  var CARE_FILTERS = [
    { key: "goi_lai", label: "Hẹn gọi lại" },
    { key: "khong_nghe", label: "Không nghe máy" },
    { key: "thue_bao", label: "Thuê bao/Sai số" },
    { key: "goi_lai_sau", label: "Gọi lại sau" },
    { key: "ngung", label: "Ngưng chăm sóc" },
  ];

  var EMPTY = {
    search: "",
    franchiseStatus: ANY,
    dataSource: ANY,
    contactStatus: ANY,
    referrer: ANY,
    owner: ANY,
    finance: ANY,
    area: ANY,
    tag: ANY,
    noTags: false,
    careStatus: ANY,
  };

  var state = {
    filters: Object.assign({}, EMPTY),
    sortKey: "createdtime",
    sortDir: "desc",
    page: 1,
    filtersOpen: false,
    activeSegment: null,
    selected: {},
  };

  function $(id) {
    return document.getElementById(id);
  }

  function ic(name) {
    return icons && icons.get ? icons.get(name) : "";
  }

  function tagMeta(tg) {
    return ref && ref.tagMeta ? ref.tagMeta(tg) : { label: tg, cls: "mk-tag" };
  }

  function categorize(tags) {
    return ref && ref.categorizeTags ? ref.categorizeTags(tags || []) : {};
  }

  function decodeHtml(s) {
    if (window.mkDecodeHtml) return window.mkDecodeHtml(s);
    var str = String(s == null ? "" : s);
    if (!str || str.indexOf("&") < 0) return str;
    var el = document.createElement("textarea");
    var i;
    for (i = 0; i < 5; i++) {
      el.innerHTML = str;
      var next = el.value;
      if (next === str) break;
      str = next;
    }
    return str;
  }

  function esc(s) {
    return decodeHtml(s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function getContracts() {
    return store ? store.getContracts() : [];
  }

  function detailUrl(id) {
    return (
      "index.php?module=ServiceContracts&view=Detail&record=" +
      encodeURIComponent(id) +
      "&app=SALES"
    );
  }

  function createQuoteUrl(c) {
    var id = c && (c.crmid || c.id);
    if (!id) {
      return "#";
    }
    return (
      "index.php?module=Quotes&view=Edit&app=SALES&servicecontract_id=" +
      encodeURIComponent(id)
    );
  }

  function verifyCellHtml(c) {
    var id = (c && (c.crmid || c.id)) || "";
    var verified = c && Number(c.nq_verified) === 1;
    var verifyText = verified ? "Đã xác minh" : "Xác minh";
    return (
      '<button type="button" class="mk-leads-verify-btn' +
      (verified ? " is-done" : "") +
      '" data-mk-sc-verify="' +
      esc(id) +
      '" title="Xác minh Tuibao 5 câu">' +
      '<svg class="mk-leads-verify-btn__ic" width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
      '<path d="M12 3 5 6v6c0 5 3.2 8.2 7 9.5 3.8-1.3 7-4.5 7-9.5V6l-7-3Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>' +
      '<path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' +
      "</svg><span>" +
      esc(verifyText) +
      "</span></button>"
    );
  }

  function careAttemptMeta(c) {
    var lt = (c && c.lastTouchCalls) || {};
    var r1 = lt.r1 || {};
    var n =
      (Number(lt.count) || 0) ||
      (Number(r1.miss) || 0) + (Number(r1.bad) || 0) + (Number(r1.callback) || 0);
    var active = n > 0 || !!r1.stopped || lt.can_add === false;
    return { count: n, active: active };
  }

  function careBtnMarkHtml(meta) {
    if (!meta) return "";
    if (meta.count > 0) {
      return (
        '<span class="mk-leads-care-btn__mark" title="' +
        esc(meta.count + " lần chăm sóc") +
        '">' +
        esc(String(meta.count > 9 ? "9+" : meta.count)) +
        "</span>"
      );
    }
    if (meta.active) {
      return '<span class="mk-leads-care-btn__mark is-bang" title="Đang chăm sóc">!</span>';
    }
    return "";
  }

  function careCellHtml(c) {
    var id = (c && (c.crmid || c.id)) || "";
    var lt = (c && c.lastTouchCalls) || {};
    var careLocked = lt.can_add === false;
    return (
      '<span class="mk-leads-care-btn-wrap">' +
      '<button type="button" class="mk-leads-screen-pill mk-leads-screen-pill--ok mk-leads-care-btn mk-sc-care-btn' +
      (careLocked ? " is-locked" : "") +
      '" data-mk-sc-care="' +
      esc(id) +
      '"' +
      (careLocked ? ' disabled aria-disabled="true"' : "") +
      ' title="' +
      esc(careLocked ? lt.hint || "Đã đủ điểm rơi R1" : "Chăm sóc — điểm rơi R1") +
      '">Chăm sóc</button>' +
      careBtnMarkHtml(careAttemptMeta(c)) +
      "</span>"
    );
  }

  function createAffiliateForRow(recordId, triggerEl) {
    var id = String(recordId || "").trim();
    if (!id) return;
    if (triggerEl) {
      triggerEl.classList.add("is-busy");
      triggerEl.setAttribute("aria-disabled", "true");
      triggerEl.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Đang tạo…';
    }
    var postData = {
      module: "ServiceContracts",
      action: "ModernApi",
      mode: "generate_affiliate",
      record: id,
      id: id,
    };
    function done(err, res) {
      if (triggerEl) {
        triggerEl.classList.remove("is-busy");
        triggerEl.removeAttribute("aria-disabled");
      }
      if (err || !res || res.success === false) {
        var msg =
          (err && err.message) ||
          (res && (res.error || res.message)) ||
          "Không tạo được mã AFF.";
        if (window.app && app.helper && app.helper.showErrorNotification) {
          app.helper.showErrorNotification({ message: String(msg) });
        } else {
          window.alert(String(msg));
        }
        renderTable();
        return;
      }
      var code =
        (res && res.affiliate_code) ||
        (res && res.contract && res.contract.affiliate_code) ||
        "";
      if (store && typeof store.patchContract === "function") {
        store.patchContract(String(id), {
          affiliate_code: code,
          affiliate_visible: res && res.affiliate_visible != null ? Number(res.affiliate_visible) : 1,
        });
      } else {
        getContracts().forEach(function (c) {
          if (String(c.id) === id || String(c.crmid) === id) {
            c.affiliate_code = code;
            c.affiliate_visible = res && res.affiliate_visible != null ? Number(res.affiliate_visible) : 1;
          }
        });
      }
      renderTable();
      if (window.app && app.helper && app.helper.showSuccessNotification) {
        app.helper.showSuccessNotification({
          message: res.already_existed
            ? "Khách đã có mã " + code
            : "Đã tạo mã " + code,
        });
      }
    }
    if (window.app && app.request && app.request.post) {
      app.request.post({ data: postData }).then(done);
    } else {
      fetch("index.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: Object.keys(postData)
          .map(function (k) {
            return encodeURIComponent(k) + "=" + encodeURIComponent(postData[k]);
          })
          .join("&"),
        credentials: "same-origin",
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (r) {
          done(null, r && r.result ? r.result : r);
        })
        .catch(function (e) {
          done(e || new Error("fail"), null);
        });
    }
  }

  function ownerInitials(name) {
    var parts = String(name || "")
      .trim()
      .split(/\s+/);
    if (!parts[0]) return "?";
    if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
    return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
  }

  function ownerColor(name) {
    var h = 0;
    var s = String(name || "");
    for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) % 360;
    return "hsl(" + h + ", 52%, 42%)";
  }

  function isStale(row) {
    var iso = row.last_touch || row.modifiedtime;
    if (!iso) return false;
    var tms = new Date(iso).getTime();
    if (isNaN(tms)) return false;
    return Math.floor((Date.now() - tms) / 86400000) >= 7;
  }

  function hasNormalizedTag(tags, key) {
    if (!tags || !tags.length || !key || !ref) return false;
    for (var i = 0; i < tags.length; i++) {
      if (ref.normalizeTag(tags[i]) === key) return true;
    }
    return false;
  }

  function ownerLabel(c) {
    return String((c && (c.sale_owner || c.owner)) || "").trim();
  }

  function filterRows(rows) {
    var f = state.filters;
    var q = (f.search || "").toLowerCase().trim();
    return rows.filter(function (c) {
      if (q) {
        var hay = [
          c.name,
          c.affiliate_code,
          c.contract_no,
          c.account,
          c.email,
          c.phone,
          ownerLabel(c),
          c.area,
          c.finance_band,
          c.address,
          c.district,
          c.business_note,
          c.franchise_status,
          c.data_source,
          c.referrer,
          c.contact_status,
          c.interaction_1,
          c.interaction_2,
          c.interaction_3,
          c.interaction_materials,
          c.notes,
          (c.tags || []).join(" "),
        ]
          .join(" ")
          .toLowerCase();
        if (hay.indexOf(q) < 0) {
          var qDigits = String(q).replace(/\D+/g, "");
          var phoneDigits = String(c.phone || "").replace(/\D+/g, "");
          if (!(qDigits.length >= 3 && phoneDigits.indexOf(qDigits) >= 0)) {
            return false;
          }
        }
      }
      if (f.noTags && (c.tags || []).length) return false;
      if (f.tag !== ANY) {
        var want = String(f.tag || "");
        var has = false;
        (c.tags || []).forEach(function (tg) {
          if (ref && ref.normalizeTag(tg) === want) has = true;
          else if (String(tg) === want) has = true;
        });
        if (!has) return false;
      }
      if (f.franchiseStatus !== ANY && String(c.franchise_status || "") !== f.franchiseStatus) return false;
      if (f.dataSource !== ANY && String(c.data_source || "") !== f.dataSource) return false;
      if (f.contactStatus !== ANY && String(c.contact_status || "") !== f.contactStatus) return false;
      if (f.careStatus !== ANY && !matchesCare(c, f.careStatus)) return false;
      if (f.referrer !== ANY && String(c.referrer || "") !== f.referrer) return false;
      if (f.owner !== ANY && ownerLabel(c) !== f.owner) return false;
      if (f.finance !== ANY && String(c.finance_band || "") !== f.finance) return false;
      if (f.area !== ANY && String(c.area || "") !== f.area) return false;
      return true;
    });
  }

  function sortRows(rows) {
    var key = state.sortKey;
    var dir = state.sortDir === "asc" ? 1 : -1;
    return rows.slice().sort(function (a, b) {
      var av = a[key];
      var bv = b[key];
      if (key === "last_touch" || key === "createdtime" || key === "received_date") {
        av = av ? new Date(av).getTime() : 0;
        bv = bv ? new Date(bv).getTime() : 0;
        if (isNaN(av)) av = 0;
        if (isNaN(bv)) bv = 0;
        if (av < bv) return -1 * dir;
        if (av > bv) return 1 * dir;
        // Tie-break: mới hơn (id lớn hơn) đứng trên khi sort desc.
        var aid = parseInt(a.crmid || a.id, 10) || 0;
        var bid = parseInt(b.crmid || b.id, 10) || 0;
        if (aid < bid) return -1 * dir;
        if (aid > bid) return 1 * dir;
        return 0;
      }
      av = String(av || "").toLowerCase();
      bv = String(bv || "").toLowerCase();
      if (av < bv) return -1 * dir;
      if (av > bv) return 1 * dir;
      var aid2 = parseInt(a.crmid || a.id, 10) || 0;
      var bid2 = parseInt(b.crmid || b.id, 10) || 0;
      if (aid2 < bid2) return -1 * dir;
      if (aid2 > bid2) return 1 * dir;
      return 0;
    });
  }

  function formatDateTimeLabel(raw) {
    if (!raw) return "";
    var s = String(raw).trim();
    // Already dd/mm/yyyy HH:mm
    if (/^\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}/.test(s)) {
      return s.slice(0, 16);
    }
    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?/);
    if (m) {
      var out = m[3] + "/" + m[2] + "/" + m[1];
      if (m[4] != null) {
        out += " " + m[4] + ":" + m[5];
      }
      return out;
    }
    var d = new Date(raw);
    if (isNaN(d.getTime())) return s;
    var dd = String(d.getDate());
    dd = dd.length < 2 ? "0" + dd : dd;
    var mm = String(d.getMonth() + 1);
    mm = mm.length < 2 ? "0" + mm : mm;
    var yyyy = d.getFullYear();
    var hh = String(d.getHours());
    hh = hh.length < 2 ? "0" + hh : hh;
    var mi = String(d.getMinutes());
    mi = mi.length < 2 ? "0" + mi : mi;
    return dd + "/" + mm + "/" + yyyy + " " + hh + ":" + mi;
  }

  function dateCell(raw) {
    var label = formatDateTimeLabel(raw);
    return label
      ? '<span class="mk-leads-date">' + esc(label) + "</span>"
      : '<span class="mk-leads-muted">—</span>';
  }

  function dateOnlyCell(raw) {
    var s = String(raw || "").trim();
    if (!s || s === "0000-00-00") {
      return '<span class="mk-leads-muted">—</span>';
    }
    // YYYY-MM-DD -> DD/MM/YYYY
    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) {
      return '<span class="mk-leads-date">' + esc(m[3] + "/" + m[2] + "/" + m[1]) + "</span>";
    }
    return dateCell(s);
  }

  function phoneCell(raw) {
    var phone = String(raw || "").trim();
    if (!phone) {
      return '<span class="mk-leads-muted">—</span>';
    }
    var display = phone;
    if (window.MkPhoneFormat && typeof window.MkPhoneFormat.format === "function") {
      display = window.MkPhoneFormat.format(phone) || phone;
    } else {
      // Local fallback: XX… → xxxx xxx xxx (VN-ish) when MkPhoneFormat not loaded yet
      var digits = phone.replace(/\D+/g, "");
      if (digits.length === 11 && digits.indexOf("84") === 0) {
        digits = "0" + digits.slice(2);
      }
      if (digits.length === 10) {
        display = digits.slice(0, 4) + " " + digits.slice(4, 7) + " " + digits.slice(7);
      } else if (digits.length > 10) {
        display =
          digits.slice(0, 4) +
          " " +
          digits.slice(4, 7) +
          " " +
          digits.slice(7, 10) +
          (digits.length > 10 ? " " + digits.slice(10) : "");
      } else if (digits.length === 9) {
        display = digits.slice(0, 3) + " " + digits.slice(3, 6) + " " + digits.slice(6);
      } else if (digits.length >= 4) {
        display = digits.slice(0, 4) + (digits.length > 4 ? " " + digits.slice(4) : "");
      } else if (digits) {
        display = digits;
      }
    }
    return '<span class="mk-leads-phone">' + esc(display || phone) + "</span>";
  }

  function textCell(raw) {
    var n = String(raw || "").trim();
    if (!n) {
      return '<span class="mk-leads-muted">—</span>';
    }
    return '<span class="mk-sc-cell-text">' + esc(n) + "</span>";
  }

  /** Leads-style click-to-edit cell (phone / business_note) — no need to open inline dropdown. */
  function editableCellHtml(field, value, recordId, placeholder) {
    var shown = value;
    if (field === "phone" && value && window.MkPhoneFormat && typeof window.MkPhoneFormat.format === "function") {
      shown = window.MkPhoneFormat.format(value) || value;
    }
    var display = shown
      ? esc(shown)
      : '<span class="mk-leads-muted">' + esc(placeholder || "—") + "</span>";
    return (
      '<button type="button" class="mk-leads-inline-edit mk-sc-inline-edit" data-field="' +
      esc(field) +
      '" data-sc-id="' +
      esc(recordId) +
      '" title="Nhấn để sửa">' +
      display +
      "</button>"
    );
  }

  /**
   * Ô "Người giới thiệu" — click để mở dropdown gợi ý (tên + mã AFF).
   *
   * Quy tắc khoá: sau khi gán mã giới thiệu, khách có 7 ngày để đổi.
   * Hết hạn → ô bị khoá (click không mở dropdown, hiện badge "Đã khóa").
   */
  function referrerCellHtml(contract, recordId) {
    var lock = (contract && contract.referral_lock) || {};
    var locked = !!lock.locked;
    var name = String((contract && contract.referrer) || "").trim();
    var code = String((contract && contract.referral_code) || "").trim();
    var daysLeft = typeof lock.days_left === "number" ? lock.days_left : null;

    var display = name
      ? esc(name)
      : '<span class="mk-leads-muted">Người giới thiệu</span>';
    if (!name && code) {
      display = esc(code);
    }

    var title = locked
      ? "Đã khóa: quá 7 ngày kể từ lúc gán người giới thiệu. Không thể thay đổi."
      : "Nhấn để chọn người giới thiệu (gợi ý tên + mã AFF)";

    var lockBadge = "";
    if (locked) {
      lockBadge =
        '<span class="mk-sc-referrer-cell__lock" title="' +
        esc(title) +
        '"><span class="fa fa-lock" aria-hidden="true"></span> Đã khóa</span>';
    } else if (lock.has_code && daysLeft !== null && daysLeft <= 3) {
      lockBadge =
        '<span class="mk-sc-referrer-cell__lock" title="Còn ' +
        esc(String(daysLeft)) +
        ' ngày để đổi người giới thiệu"><span class="fa fa-clock-o" aria-hidden="true"></span> Còn ' +
        esc(String(daysLeft)) +
        " ngày</span>";
    }

    var codeChip = code
      ? '<code class="mk-sc-aff-code">' + esc(code) + "</code>"
      : "";

    return (
      '<div class="mk-sc-referrer-cell">' +
      '<button type="button" class="mk-leads-inline-edit mk-sc-inline-edit' +
      (locked ? " is-locked" : "") +
      '" data-field="referrer" data-sc-id="' +
      esc(recordId) +
      '"' +
      (locked ? ' data-locked="1"' : "") +
      ' title="' +
      esc(title) +
      '">' +
      display +
      "</button>" +
      (codeChip ? "<div>" + codeChip + "</div>" : "") +
      lockBadge +
      "</div>"
    );
  }

  function catalogSelectHtml(field, catalogKey, value, recordId, title, fallback) {
    var current = String(value || "").trim();
    var optsHtml = "";
    try {
      if (window.MkSalesFieldCatalog && window.MkSalesFieldCatalog.optionsHtml) {
        optsHtml = window.MkSalesFieldCatalog.optionsHtml(catalogKey, current, fallback || []);
      }
    } catch (e) {
      optsHtml = "";
    }
    if (!optsHtml) {
      var labels = (fallback || []).slice();
      if (current && labels.indexOf(current) < 0) labels = labels.concat([current]);
      optsHtml =
        '<option value="">—</option>' +
        labels
          .map(function (label) {
            return (
              '<option value="' +
              esc(label) +
              '"' +
              (current === label ? " selected" : "") +
              ">" +
              esc(label) +
              "</option>"
            );
          })
          .join("") +
        '<option value="__add__">+ Them gia tri...</option><option value="__del__">- Xoa gia tri dang chon</option>';
    }
    return (
      '<select class="mk-leads-region-select mk-sc-catalog-select" data-field="' +
      esc(field) +
      '" data-catalog="' +
      esc(catalogKey) +
      '" data-sc-id="' +
      esc(recordId) +
      '" data-prev="' +
      esc(current) +
      '" title="' +
      esc(title || field) +
      '">' +
      optsHtml +
      "</select>"
    );
  }

  function commitCatalogChange(select) {
    if (!select || !store || typeof store.updateFields !== "function") return;
    var scId = select.getAttribute("data-sc-id");
    var field = select.getAttribute("data-field");
    var catalogKey = select.getAttribute("data-catalog");
    if (!scId || !field) return;
    var fieldLabel =
      field === "area"
        ? "khu vực"
        : field === "finance_band"
        ? "mức tài chính"
        : field === "franchise_status"
        ? "trạng thái"
        : field === "data_source"
        ? "nguồn data"
        : field;
    function saveVal(val) {
      // Option meta (thêm/xoá giá trị) không được lưu xuống DB.
      if (val === "__add__" || val === "__del__") {
        renderTable();
        return;
      }
      select.disabled = true;
      var patch = {};
      patch[field] = val || "";
      store
        .updateFields(scId, patch)
        .then(function () {
          renderTable();
        })
        .catch(function (err) {
          console.error(err);
          window.alert((err && err.message) || "Không lưu được " + fieldLabel + ".");
          renderTable();
        });
    }
    if (window.MkSalesFieldCatalog && catalogKey) {
      window.MkSalesFieldCatalog
        .handleMetaChange(select, catalogKey, {
          addTitle: "Thêm " + fieldLabel,
          addMessage: fieldLabel.charAt(0).toUpperCase() + fieldLabel.slice(1) + " mới",
          onAdded: function (name) {
            saveVal(name);
          },
          onDeleted: function () {
            renderTable();
          },
          confirmDelete: function () {
            return window.MkCrmDialog && MkCrmDialog.confirm
              ? MkCrmDialog.confirm("Xóa giá trị này khỏi danh sách dùng chung?")
              : Promise.resolve(window.confirm("Xóa giá trị này khỏi danh sách dùng chung?"));
          },
        })
        .then(function (handled) {
          if (!handled) saveVal(select.value || "");
        });
      return;
    }
    saveVal(select.value || "");
  }

  function beginInlineEdit(btn) {
    if (!btn || !btn.getAttribute) return;
    var field = btn.getAttribute("data-field");
    var scId = btn.getAttribute("data-sc-id");
    if (!field || !scId) return;
    // Ô đã khoá (quá 7 ngày gán người giới thiệu) → không cho mở editor.
    if (btn.getAttribute("data-locked") === "1") {
      window.alert(
        "Đã khóa người giới thiệu: quá 7 ngày kể từ lúc gán mã. Không thể thay đổi."
      );
      return;
    }
    var placeholder =
      field === "phone"
        ? "SĐT"
        : field === "business_note"
        ? "Địa chỉ / note"
        : field === "referrer"
        ? "Người giới thiệu"
        : "";
    var current = btn.textContent.trim();
    if (current === "—" || (placeholder && current === placeholder)) current = "";
    var input = document.createElement(field === "business_note" ? "textarea" : "input");
    if (field !== "business_note") {
      input.type = field === "phone" ? "tel" : "text";
    } else {
      input.rows = 2;
    }
    input.className = "mk-leads-inline-input mk-sc-inline-input";
    input.value = current;
    if (placeholder) input.setAttribute("placeholder", placeholder);
    input.setAttribute("data-field", field);
    input.setAttribute("data-sc-id", scId);
    if (field === "phone") {
      input.setAttribute("inputmode", "numeric");
      input.setAttribute("maxlength", "12");
      input.addEventListener("input", function () {
        var next =
          window.MkPhoneFormat && typeof window.MkPhoneFormat.formatInput === "function"
            ? window.MkPhoneFormat.formatInput(input.value)
            : String(input.value || "").replace(/\D+/g, "").slice(0, 10);
        if (next !== input.value) input.value = next;
      });
    }
    btn.replaceWith(input);
    input.focus();
    if (current && input.select) input.select();

    // Ô "Người giới thiệu": gắn dropdown gợi ý (tên + mã AFF).
    if (field === "referrer" && window.MkReferrerAutocomplete) {
      input.setAttribute("placeholder", "Nhập tên hoặc mã AFF…");
      window.MkReferrerAutocomplete.attach(input, {
        onPick: function (it) {
          // Lưu mã để gửi kèm khi commit (server tự resolve tên/hạng/nguồn data).
          input.setAttribute("data-ref-code", String(it.affiliate_code || ""));
          input.setAttribute("data-ref-name", String(it.full_name || ""));
          input.value = String(it.full_name || it.affiliate_code || "");
        },
      });
    }
  }

  function commitInlineEdit(input) {
    if (!input || !input.getAttribute) return;
    var field = input.getAttribute("data-field");
    var scId = input.getAttribute("data-sc-id");
    if (!field || !scId || !store || typeof store.updateFields !== "function") {
      renderTable();
      return;
    }
    var val = String(input.value || "").trim();
    if (field === "phone") {
      val =
        window.MkPhoneFormat && typeof window.MkPhoneFormat.digitsOnly === "function"
          ? window.MkPhoneFormat.digitsOnly(val)
          : val.replace(/\D+/g, "");
      val = val.slice(0, 10);
      if (val && val.length !== 10) {
        window.alert("Số điện thoại phải đủ 10 số.");
        renderTable();
        return;
      }
    }
    var patch = {};
    patch[field] = val;
    // Đã chọn người giới thiệu từ dropdown → gửi kèm mã để binding chặt chẽ.
    // Gõ tay (không chọn dropdown) → không gửi mã, giữ hành vi cũ (chỉ lưu tên).
    if (field === "referrer") {
      var pickedCode = String(input.getAttribute("data-ref-code") || "").trim().toUpperCase();
      if (pickedCode) {
        patch.referral_code = pickedCode;
      }
    }
    input.disabled = true;
    store
      .updateFields(scId, patch)
      .then(function () {
        renderTable();
      })
      .catch(function (err) {
        console.error("SC inline save failed", err);
        window.alert(
          (err && err.message) ||
            "Không lưu được " +
              (field === "phone" ? "SĐT" : field === "referrer" ? "người giới thiệu" : "ghi chú") +
              "."
        );
        renderTable();
      });
  }

  function pillClassFor(kind, value) {
    var v = String(value || "").toLowerCase();
    if (kind === "franchise_status") {
      if (v.indexOf("quan tâm") >= 0 || v.indexOf("tham khảo") >= 0) return "mk-sc-pill mk-sc-pill--pink";
      if (v.indexOf("tài chính") >= 0) return "mk-sc-pill mk-sc-pill--slate";
      if (v.indexOf("ký quỹ") >= 0 || v.indexOf("ki quỹ") >= 0) return "mk-sc-pill mk-sc-pill--red";
      if (v.indexOf("dừng") >= 0 || v.indexOf("ngưng") >= 0) return "mk-sc-pill mk-sc-pill--black";
      if (v.indexOf("chăm sóc") >= 0) return "mk-sc-pill mk-sc-pill--green";
      return "mk-sc-pill mk-sc-pill--slate";
    }
    if (kind === "data_source") {
      if (v.indexOf("giới thiệu") >= 0 || v.indexOf("gioi thieu") >= 0 || v.indexOf("affiliate") >= 0) {
        return "mk-sc-pill mk-sc-pill--green";
      }
      return "mk-sc-pill mk-sc-pill--slate";
    }
    if (kind === "contact_status") {
      if (v.indexOf("chưa") >= 0) return "mk-sc-pill mk-sc-pill--red";
      if (v.indexOf("đã") >= 0 || v.indexOf("tư vấn") >= 0) return "mk-sc-pill mk-sc-pill--green";
      return "mk-sc-pill mk-sc-pill--slate";
    }
    return "mk-sc-pill";
  }

  function pillCell(kind, raw) {
    var v = String(raw || "").trim();
    if (!v) {
      return '<span class="mk-leads-muted">—</span>';
    }
    return '<span class="' + pillClassFor(kind, v) + '">' + esc(v) + "</span>";
  }

  function interactionNoteCell(field, value, recordId) {
    var cur = String(value || "").trim();
    var isMaterials = field === "interaction_materials";
    var cls = "mk-sc-ix-note" + (isMaterials ? " mk-sc-ix-note--lg" : "");
    var rows = "2";
    return (
      '<textarea class="' +
      cls +
      '" data-field="' +
      esc(field) +
      '" data-id="' +
      esc(String(recordId || "")) +
      '" data-prev="' +
      esc(cur) +
      '" rows="' +
      rows +
      '" placeholder="Ghi chú…" title="' +
      esc(cur || "Nhập ghi chú") +
      '">' +
      esc(cur) +
      "</textarea>"
    );
  }

  function lastTouchCallCell(c) {
    var lt = (c && c.lastTouchCalls) || {};
    var calls = lt.calls || [];
    if (!calls.length) {
      return '<span class="mk-leads-muted">Chưa có lịch sử chăm sóc</span>';
    }
    return (
      '<div class="mk-leads-call-log mk-sc-call-log">' +
      calls
        .map(function (call) {
          var line =
            call.label ||
            (call.called_at_label || "") +
              " Call #" +
              (call.n || "") +
              " Kết quả: " +
              (call.result || "");
          if (call.note && String(line).indexOf("Ghi chú:") < 0) {
            line += " Ghi chú: " + call.note;
          }
          return (
            '<div class="mk-leads-call-log__item" title="' +
            esc(line) +
            '">' +
            esc(line) +
            "</div>"
          );
        })
        .join("") +
      "</div>"
    );
  }

  function lastTouchCallText(c) {
    var lt = (c && c.lastTouchCalls) || {};
    var calls = lt.calls || [];
    if (!calls.length) return "";
    return calls
      .map(function (call) {
        return (
          call.label ||
          (call.called_at_label || "") +
            " Call #" +
            (call.n || "") +
            " Kết quả: " +
            (call.result || "")
        );
      })
      .join(" | ");
  }

  function saveInteractionField(recordId, field, value) {
    var payload = {};
    payload[field] = value;
    var postData = {
      module: "ServiceContracts",
      action: "ModernApi",
      mode: "save_inline",
      record: recordId,
      payload: JSON.stringify(payload),
    };
    function done(err, res) {
      if (err || !res || res.success === false) {
        var msg =
          (err && err.message) ||
          (res && (res.error || res.message)) ||
          "Không lưu được tương tác.";
        if (window.app && app.helper && app.helper.showErrorNotification) {
          app.helper.showErrorNotification({ message: String(msg) });
        } else {
          window.alert(String(msg));
        }
        return;
      }
      var c = (res && res.contract) || {};
      if (store && typeof store.patchContract === "function") {
        var patch = {};
        patch[field] = c[field] != null ? c[field] : value;
        store.patchContract(String(recordId), patch);
      }
    }
    if (window.app && app.request && app.request.post) {
      app.request.post({ data: postData }).then(done);
    } else {
      fetch("index.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: Object.keys(postData)
          .map(function (k) {
            return encodeURIComponent(k) + "=" + encodeURIComponent(postData[k]);
          })
          .join("&"),
        credentials: "same-origin",
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (r) {
          done(null, r && r.result ? r.result : r);
        })
        .catch(function () {
          done({ message: "Không kết nối được máy chủ." }, null);
        });
    }
  }

  function nextActionCell(c) {
    var next = String(c.next_action || "").trim();
    var overdue = !!c.next_action_overdue;
    var days =
      overdue && c.next_action_days_overdue != null
        ? c.next_action_days_overdue
        : c.next_action_days_remaining != null
          ? c.next_action_days_remaining
          : null;
    var alertLabel = "";
    if (c.next_action_timeframe) {
      alertLabel = String(c.next_action_timeframe);
    } else {
      var hasWindow =
        (c.rule_alert_days != null && Number(c.rule_alert_days) > 0) ||
        (c.rule_alert_hours != null && Number(c.rule_alert_hours) > 0) ||
        !!c.rule_alert_at;
      if (hasWindow) {
        if (overdue) {
          alertLabel = pick("Quá hạn " + days + " ngày", "Overdue " + days + "d");
        } else if (days != null) {
          alertLabel = pick("Còn " + days + " ngày", days + "d left");
        } else if (c.rule_alert_at) {
          alertLabel = String(c.rule_alert_at);
        } else {
          var win = [];
          if (c.rule_alert_days != null && Number(c.rule_alert_days) > 0) {
            win.push(c.rule_alert_days + " ngày");
          }
          if (c.rule_alert_hours != null && Number(c.rule_alert_hours) > 0) {
            win.push(c.rule_alert_hours + " giờ");
          }
          alertLabel = pick("Nhắc sau " + win.join(" "), "Alert " + win.join(" "));
        }
      }
    }
    var chip =
      alertLabel !== ""
        ? '<span class="mk-leads-next-alert' +
          (overdue ? " is-overdue" : "") +
          '">' +
          esc(alertLabel) +
          "</span>"
        : "";
    return (
      '<div class="mk-leads-next-cell" data-sc-id="' +
      esc(c.id) +
      '">' +
      '<button type="button" class="mk-leads-next-edit" data-sc-next="' +
      esc(c.id) +
      '" title="' +
      esc(pick("Sửa hành động tiếp theo", "Edit next action")) +
      '">' +
      (next
        ? '<span class="mk-leads-next-text">' + esc(next) + "</span>"
        : '<span class="mk-leads-muted">' + esc(pick("Thêm…", "Add…")) + "</span>") +
      chip +
      "</button></div>"
    );
  }

  function stackedTags(tags) {
    if (!tags || !tags.length) {
      return '<span class="mk-leads-muted">' + esc(pick("Thêm thẻ", "Add tags")) + "</span>";
    }
    return tags
      .map(function (tg) {
        var meta = tagMeta(tg);
        return '<span class="mk-tag ' + esc(meta.cls || "mk-tag") + '">' + esc(meta.label) + "</span>";
      })
      .join(" ");
  }

  function tagCategoryCell(contract, catKey) {
    var cats = categorize(contract.tags || []);
    var raw = cats[catKey];
    if (!raw) return '<span class="mk-leads-muted">—</span>';
    var m = tagMeta(raw);
    return (
      '<span class="mk-tag ' +
      esc(m.cls || "mk-tag") +
      '">' +
      esc(m.label || raw) +
      "</span>"
    );
  }

  function computeKpis(rows) {
    var withPhone = rows.filter(function (c) {
      return !!c.phone;
    }).length;
    var withAff = rows.filter(function (c) {
      return !!c.affiliate_code && Number(c.affiliate_visible) !== 0;
    }).length;
    var caring = rows.filter(function (c) {
      return String(c.franchise_status || "") === "Đang chăm sóc";
    }).length;
    var interested = rows.filter(function (c) {
      return String(c.franchise_status || "") === "Quan Tâm/Tham Khảo";
    }).length;
    var deposited = rows.filter(function (c) {
      return String(c.franchise_status || "") === "Đã Kí Quỹ";
    }).length;
    var noCall = rows.filter(function (c) {
      return String(c.contact_status || "") === "Chưa gọi";
    }).length;
    return [
      {
        key: "total",
        label: t("JS_MK_KPI_TOTAL_SC", "Tổng khách CN"),
        value: rows.length,
        icon: "users",
        tone: "blue",
      },
      {
        key: "affiliate",
        label: t("JS_MK_KPI_AFFILIATE", "Có mã AFF"),
        value: withAff,
        icon: "check",
        tone: "emerald",
      },
      {
        key: "phone",
        label: t("JS_MK_KPI_PHONE", "Có SĐT"),
        value: withPhone,
        icon: "clock",
        tone: "cyan",
      },
      {
        key: "caring",
        label: t("JS_MK_KPI_CARING", "Đang chăm sóc"),
        value: caring,
        icon: "trend",
        tone: "indigo",
      },
      {
        key: "interested",
        label: t("JS_MK_KPI_INTERESTED", "Quan tâm"),
        value: interested,
        icon: "crown",
        tone: "violet",
      },
      {
        key: "deposit",
        label: t("JS_MK_KPI_DEPOSIT", "Đã ký quỹ"),
        value: deposited,
        icon: "check",
        tone: "rose",
      },
      {
        key: "no_call",
        label: t("JS_MK_KPI_NO_CALL", "Chưa gọi"),
        value: noCall,
        icon: "alert",
        tone: "amber",
      },
    ];
  }

  function renderKpi(rows) {
    var host = $("mk-sc-kpi");
    if (!host) return;
    host.innerHTML = computeKpis(rows)
      .map(function (k) {
        return (
          '<article class="mk-leads-kpi-card" data-kpi="' +
          esc(k.key) +
          '">' +
          '<div class="mk-leads-kpi-card__top">' +
          '<span class="mk-leads-kpi-card__label">' +
          '<span class="mk-leads-kpi-ic-wrap mk-leads-kpi-ic--' +
          esc(k.tone) +
          '">' +
          ic(k.icon) +
          "</span>" +
          esc(k.label) +
          "</span></div>" +
          '<div class="mk-leads-kpi-card__value">' +
          esc(String(k.value)) +
          "</div>" +
          "</article>"
        );
      })
      .join("");
  }

  function renderSegments() {
    var host = $("mk-sc-segments");
    if (!host) return;
    var allOn = !state.activeSegment ? " is-active" : "";
    var html =
      '<button type="button" class="mk-leads-segment-btn' +
      allOn +
      '" data-seg="__all__">' +
      esc(t("JS_MK_FILTER_ALL", "Tất cả")) +
      "</button>";
    html += getPresetSegments()
      .map(function (seg) {
        var active = state.activeSegment === seg.id ? " is-active" : "";
        return (
          '<button type="button" class="mk-leads-segment-btn' +
          active +
          '" data-seg="' +
          esc(seg.id) +
          '">' +
          esc(seg.name) +
          "</button>"
        );
      })
      .join("");
    // Chip lọc chăm sóc (R1) — luôn hiện dưới segments, kèm count.
    var care = state.filters.careStatus || ANY;
    var baseRows = getContracts();
    var allCareN = baseRows.length;
    html +=
      '<div class="mk-leads-child-slot"><div class="mk-leads-offline-filters" role="group" aria-label="Lọc chăm sóc">' +
      '<button type="button" class="mk-leads-offline-filter' +
      (care === ANY ? " is-active" : "") +
      '" data-care-status="' +
      ANY +
      '">Tất cả chăm sóc <span class="mk-leads-ptab__n">' +
      allCareN +
      "</span></button>";
    CARE_FILTERS.forEach(function (it) {
      var n = 0;
      for (var i = 0; i < baseRows.length; i++) {
        if (matchesCare(baseRows[i], it.key)) n++;
      }
      html +=
        '<button type="button" class="mk-leads-offline-filter' +
        (care === it.key ? " is-active" : "") +
        '" data-care-status="' +
        esc(it.key) +
        '">' +
        esc(it.label) +
        ' <span class="mk-leads-ptab__n">' +
        n +
        "</span></button>";
    });
    html += "</div></div>";
    host.innerHTML = html;
  }

  function matchesCare(c, key) {
    var st = String((c && c.contact_status) || "");
    if (key === "goi_lai" || key === "goi_lai_sau") return st === "Gọi lại sau";
    if (key === "khong_nghe") return st === "Chưa liên hệ được" || st.indexOf("Ko nghe") === 0;
    if (key === "thue_bao") return st === "Thuê bao/Sai số" || st === "Thuê bao";
    if (key === "ngung") return st === "Ngưng chăm sóc";
    return true;
  }

  function selectOptions(pairs) {
    return (
      '<option value="' +
      ANY +
      '">' +
      esc(t("JS_MK_FILTER_ALL", "Tất cả")) +
      "</option>" +
      pairs
        .map(function (p) {
          return '<option value="' + esc(p[0]) + '">' + esc(p[1]) + "</option>";
        })
        .join("")
    );
  }

  function fieldSelect(label, key, pairs) {
    return (
      '<label class="mk-leads-filter-field"><span class="mk-leads-filter-field__label">' +
      esc(label) +
      '</span><select class="mk-leads-filter-field__select" data-fkey="' +
      key +
      '">' +
      selectOptions(pairs) +
      "</select></label>"
    );
  }

  function uniqueSorted(values) {
    var out = [];
    (values || []).forEach(function (v) {
      var s = String(v || "").trim();
      if (s && out.indexOf(s) < 0) out.push(s);
    });
    out.sort(function (a, b) {
      return a.localeCompare(b, "vi");
    });
    return out;
  }

  function mergePickOptions(defaults, fromRows) {
    return uniqueSorted((defaults || []).concat(fromRows || []));
  }

  function renderFiltersPanel() {
    var host = $("mk-sc-filters-panel");
    if (!host) return;
    var rows = getContracts();
    var statusVals = [];
    var sourceVals = [];
    var referrers = [];
    var owners = [];
    var financeVals = [];
    var areaVals = [];
    var tagVals = [];
    rows.forEach(function (c) {
      if (c.franchise_status) statusVals.push(c.franchise_status);
      if (c.data_source) sourceVals.push(c.data_source);
      if (c.referrer) referrers.push(c.referrer);
      if (c.finance_band) financeVals.push(c.finance_band);
      if (c.area) areaVals.push(c.area);
      var o = ownerLabel(c);
      if (o) owners.push(o);
      (c.tags || []).forEach(function (tg) {
        if (tg) tagVals.push(tg);
      });
    });
    var tagOptions = uniqueSorted(tagVals).map(function (tg) {
      var key = ref && ref.normalizeTag ? ref.normalizeTag(tg) : String(tg);
      return [key, tagMeta(tg).label || tg];
    });
    // Giá trị trong catalog dùng chung (kể cả vừa thêm mới) cũng phải lọc được.
    var catalogLabels = function (key) {
      try {
        if (window.MkSalesFieldCatalog && window.MkSalesFieldCatalog.labels) {
          return window.MkSalesFieldCatalog.labels(key, []) || [];
        }
      } catch (e) {
        /* ignore */
      }
      return [];
    };
    statusVals = statusVals.concat(catalogLabels("franchise_status"));
    sourceVals = sourceVals.concat(catalogLabels("data_source"));
    host.innerHTML =
      '<div class="mk-leads-filters-grid">' +
      fieldSelect(
        t("LBL_MK_SC_FRANCHISE_STATUS", "Trạng thái"),
        "franchiseStatus",
        mergePickOptions(FRANCHISE_STATUS_OPTS, statusVals).map(function (v) {
          return [v, v];
        })
      ) +
      fieldSelect(
        t("LBL_MK_SC_DATA_SOURCE", "Nguồn data"),
        "dataSource",
        mergePickOptions(DATA_SOURCE_OPTS, sourceVals).map(function (v) {
          return [v, v];
        })
      ) +
      fieldSelect(
        t("LBL_MK_SC_REFERRER", "Người giới thiệu"),
        "referrer",
        uniqueSorted(referrers).map(function (v) {
          return [v, v];
        })
      ) +
      fieldSelect(
        t("LBL_MK_SC_SALE_OWNER", "Sale phụ trách"),
        "owner",
        uniqueSorted(owners).map(function (o) {
          return [o, o];
        })
      ) +
      fieldSelect(
        t("LBL_MK_SC_FINANCE", "Tài chính"),
        "finance",
        mergePickOptions(FINANCE_FALLBACK, financeVals).map(function (v) {
          return [v, v];
        })
      ) +
      fieldSelect(
        t("LBL_MK_SC_INTENDED_AREA", "Khu vực dự định mở"),
        "area",
        uniqueSorted(areaVals).map(function (v) {
          return [v, v];
        })
      ) +
      fieldSelect(t("LBL_MK_COL_TAGS", "Thẻ"), "tag", tagOptions) +
      toggleField(t("JS_MK_FILTER_NO_TAGS", "Chưa có thẻ"), "noTags", !!state.filters.noTags, false) +
      "</div>";
    host.hidden = !state.filtersOpen;
    syncFilterControls();
  }

  function toggleField(label, key, on, warn) {
    return (
      '<label class="mk-leads-toggle-field' +
      (warn ? " mk-leads-toggle-field--warn" : "") +
      '"><span class="mk-leads-toggle-field__label">' +
      esc(label) +
      '</span><input type="checkbox" class="mk-leads-toggle-field__input" data-fkey="' +
      key +
      '"' +
      (on ? " checked" : "") +
      " /></label>"
    );
  }

  function syncFilterControls() {
    var f = state.filters;
    document.querySelectorAll("#mk-sc-filters-panel [data-fkey]").forEach(function (el) {
      var key = el.getAttribute("data-fkey");
      if (key && f[key] != null) {
        if (el.type === "checkbox") el.checked = !!f[key];
        else el.value = f[key];
      }
    });
    var reset = $("mk-sc-reset");
    if (reset) {
      var dirty =
        f.search ||
        f.franchiseStatus !== ANY ||
        f.dataSource !== ANY ||
        f.contactStatus !== ANY ||
        f.referrer !== ANY ||
        f.owner !== ANY ||
        f.tag !== ANY ||
        f.noTags;
      reset.hidden = !dirty && !state.activeSegment;
    }
  }

  function closeTagPopover() {
    var pop = $("mk-sc-tag-popover");
    if (pop && pop.parentNode) pop.parentNode.removeChild(pop);
  }

  function openTagPopover(anchor, contract) {
    closeTagPopover();
    if (!ref || !ref.getCreateTagCatalog) return;
    var catalog = ref.getCreateTagCatalog();
    // Ẩn tag đã bị xoá trong Quản lý rule (nguồn: DB mk_tag_catalog).
    if (window.MkTagCatalog && window.MkTagCatalog.filterCatalog) {
      catalog = window.MkTagCatalog.filterCatalog(catalog);
    }
    var selected = {};
    (contract.tags || []).forEach(function (tg) {
      selected[ref.normalizeTag(tg)] = true;
    });
    var pop = document.createElement("div");
    pop.id = "mk-sc-tag-popover";
    pop.className = "mk-leads-tag-popover";
    var groupsHtml = catalog
      .map(function (g) {
        var chips = (g.tags || [])
          .map(function (item) {
            var on = !!selected[item.key];
            return (
              '<button type="button" class="mk-leads-tag-chip' +
              (on ? " is-on" : "") +
              '" data-tag="' +
              esc(item.key) +
              '" aria-pressed="' +
              (on ? "true" : "false") +
              '">' +
              esc(item.label) +
              "</button>"
            );
          })
          .join("");
        return (
          '<div class="mk-leads-tag-popover__group">' +
          '<div class="mk-leads-tag-popover__group-title">' +
          esc(g.label) +
          "</div>" +
          '<div class="mk-leads-tag-popover__chips">' +
          chips +
          "</div></div>"
        );
      })
      .join("");
    pop.innerHTML =
      '<div class="mk-leads-tag-popover__head"><strong>Sửa thẻ</strong>' +
      '<button type="button" class="mk-leads-tag-popover__close" aria-label="Đóng">&times;</button></div>' +
      '<div class="mk-leads-tag-popover__body">' +
      groupsHtml +
      "</div>" +
      '<div class="mk-leads-tag-popover__foot">' +
      '<button type="button" class="mk-leads-btn mk-leads-btn--outline" data-tag-cancel="1">Hủy</button>' +
      '<button type="button" class="mk-leads-btn" data-tag-save="1">Lưu thẻ</button>' +
      "</div>";
    document.body.appendChild(pop);
    var rect = anchor.getBoundingClientRect();
    pop.style.top = rect.bottom + window.scrollY + 6 + "px";
    pop.style.left =
      Math.max(8, Math.min(rect.left + window.scrollX, window.scrollX + window.innerWidth - 360)) + "px";
    pop.addEventListener("click", function (e) {
      e.stopPropagation();
      var chip = e.target.closest && e.target.closest(".mk-leads-tag-chip");
      if (chip) {
        chip.classList.toggle("is-on");
        chip.setAttribute("aria-pressed", chip.classList.contains("is-on") ? "true" : "false");
        return;
      }
      if (
        e.target.closest &&
        (e.target.closest("[data-tag-cancel]") || e.target.closest(".mk-leads-tag-popover__close"))
      ) {
        closeTagPopover();
        return;
      }
      if (e.target.closest && e.target.closest("[data-tag-save]")) {
        var nextTags = [];
        pop.querySelectorAll(".mk-leads-tag-chip.is-on").forEach(function (el) {
          nextTags.push(el.getAttribute("data-tag"));
        });
        var saveBtn = e.target.closest("[data-tag-save]");
        if (saveBtn) saveBtn.disabled = true;
        // Không gửi lại tag đã bị xoá trong Quản lý rule.
        if (window.MkTagCatalog && window.MkTagCatalog.filterTagsForSave) {
          nextTags = window.MkTagCatalog.filterTagsForSave(nextTags);
        }
        var saveFn = store.saveTags
          ? store.saveTags(contract.crmid || contract.id, nextTags)
          : Promise.reject(new Error("saveTags unavailable"));
        saveFn
          .then(function () {
            closeTagPopover();
            renderAll();
          })
          .catch(function () {
            window.alert("Không lưu được thẻ.");
            if (saveBtn) saveBtn.disabled = false;
          });
      }
    });
  }

  function promptNextAction(contract) {
    var current = String(contract.next_action || "");
    var saveNext = function (next) {
      if (next === null) return;
      if (!store || !store.saveNextAction) return;
      store
        .saveNextAction(contract.crmid || contract.id, next)
        .then(function () {
          renderAll();
        })
        .catch(function () {
          window.alert("Không lưu được hành động tiếp theo.");
        });
    };
    if (window.MkCrmDialog && MkCrmDialog.prompt) {
      MkCrmDialog.prompt(pick("Hành động tiếp theo", "Next action"), current).then(saveNext);
      return;
    }
    saveNext(window.prompt(pick("Hành động tiếp theo", "Next action"), current));
  }

  function renderTable() {
    var all = getContracts();
    var rows = sortRows(filterRows(all));
    var totalPages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    if (state.page > totalPages) state.page = 1;
    var start = (state.page - 1) * PAGE_SIZE;
    var pageRows = rows.slice(start, start + PAGE_SIZE);
    var tbody = $("mk-sc-tbody");
    if (!tbody) return;

    if (!pageRows.length) {
      tbody.innerHTML =
        '<tr><td colspan="' +
        COL_COUNT +
        '" class="mk-leads-empty"><div class="mk-leads-empty__inner">' +
        esc(t("JS_MK_NO_SC_DISPLAY", "Không có khách chuyển nhượng để hiển thị")) +
        "</div></td></tr>";
    } else {
      tbody.innerHTML = pageRows
        .map(function (c) {
          var crmId = c.crmid != null && c.crmid !== "" ? String(c.crmid) : String(c.id || "");
          var checked = state.selected[c.id] ? " checked" : "";
          var rowId = crmId || String(c.id || "");
          return (
            '<tr class="mk-leads-row mk-sc-row' +
            (state.selected[c.id] ? " mk-leads-row--selected" : "") +
            '" data-id="' +
            esc(c.id) +
            '"' +
            (crmId && /^\d+$/.test(crmId) ? ' data-crmid="' + esc(crmId) + '"' : "") +
            ">" +
            '<td class="mk-leads-td mk-leads-td--check"><label class="mk-leads-check">' +
            '<input type="checkbox" class="mk-leads-check__input mk-sc-row-check" data-id="' +
            esc(c.id) +
            '"' +
            checked +
            " />" +
            '<span class="mk-leads-check__ui" aria-hidden="true"></span></label></td>' +
            '<td class="mk-leads-td">' +
            dateOnlyCell(c.received_date || c.createdtime) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--lead"><span class="mk-leads-lead-cell mk-sc-name-cell">' +
            '<span class="mk-leads-lead-text"><a class="mk-leads-name" href="' +
            detailUrl(c.crmid || c.id) +
            '">' +
            esc(c.name) +
            "</a>" +
            (c.affiliate_code && Number(c.affiliate_visible) !== 0
              ? '<div class="mk-leads-sub"><code class="mk-sc-aff-code">' + esc(c.affiliate_code) + "</code></div>"
              : c.contract_no
                ? '<div class="mk-leads-sub">' + esc(c.contract_no) + "</div>"
                : "") +
            "</span></span></td>" +
            '<td class="mk-leads-td mk-leads-td--phone">' +
            editableCellHtml("phone", c.phone, rowId, "SĐT") +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--tags">' +
            '<button type="button" class="mk-leads-tags-edit" data-sc-id="' +
            esc(c.id) +
            '">' +
            stackedTags(c.tags) +
            "</button></td>" +
            '<td class="mk-leads-td">' +
            catalogSelectHtml("franchise_status", "franchise_status", c.franchise_status, rowId, "Trạng thái", FRANCHISE_STATUS_OPTS) +
            "</td>" +
            '<td class="mk-leads-td">' +
            catalogSelectHtml("data_source", "data_source", c.data_source, rowId, "Nguồn data", DATA_SOURCE_OPTS) +
            "</td>" +
            '<td class="mk-leads-td">' +
            referrerCellHtml(c, rowId) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--finance">' +
            catalogSelectHtml("finance_band", "franchise_finance", c.finance_band, rowId, "Tài chính", FINANCE_FALLBACK) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--area">' +
            catalogSelectHtml("area", "franchise_area", c.area, rowId, "Khu vực dự định mở", []) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--verify">' +
            verifyCellHtml(c) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--care-btn">' +
            careCellHtml(c) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--next" data-col="next_action">' +
            nextActionCell(c) +
            "</td>" +
            '<td class="mk-leads-td" data-col="notes">' +
            (window.MkNotesFollowUp
              ? window.MkNotesFollowUp.cellHtml(c, { notesField: "description" })
              : editableCellHtml("description", c.notes || c.description || "", rowId, "Ghi chú")) +
            "</td>" +
            "</tr>"
          );
        })
        .join("");
    }

    var summary = $("mk-sc-filter-summary");
    if (summary) {
      summary.textContent =
        rows.length + " / " + all.length + " " + t("JS_MK_SC_COUNT_LABEL", "khách chuyển nhượng");
    }
    renderPagination(rows.length, totalPages);

    var checkAll = $("mk-sc-check-all");
    if (checkAll) {
      var allOnPage =
        pageRows.length > 0 &&
        pageRows.every(function (c) {
          return !!state.selected[c.id];
        });
      checkAll.checked = allOnPage;
      checkAll.indeterminate =
        !allOnPage &&
        pageRows.some(function (c) {
          return !!state.selected[c.id];
        });
    }
    renderBulkBar();
    syncFilterControls();
  }

  function optionLabel(q, code) {
    var c = String(code || "").toLowerCase();
    if (!q || !c) return "";
    var opts = q.options || [];
    for (var i = 0; i < opts.length; i++) {
      if (String(opts[i].code || "").toLowerCase() === c) return opts[i].label || c;
    }
    return c;
  }

  function openTuibaoVerifyModal(recordId) {
    var lead = null;
    getContracts().some(function (c) {
      if (String(c.id) === String(recordId) || String(c.crmid) === String(recordId)) {
        lead = c;
        return true;
      }
      return false;
    });
    var old = document.getElementById("mk-sc-tuibao-modal");
    if (old) old.remove();
    var box = document.createElement("div");
    box.id = "mk-sc-tuibao-modal";
    box.className = "mk-care-modal";
    box.innerHTML =
      '<div class="mk-care-dialog" role="dialog" aria-modal="true">' +
      '<header class="mk-care-head"><div>' +
      '<p class="mk-care-kicker">Xác minh Tuibao · 5 câu</p>' +
      "<h3>Xác minh nhượng quyền</h3>" +
      '<p class="mk-care-who">' +
      esc((lead && lead.name) || "") +
      "</p></div>" +
      '<button type="button" class="mk-care-x" data-mk-sc-verify-close aria-label="Đóng">×</button>' +
      "</header>" +
      '<div class="mk-care-now" data-mk-sc-verify-body>Đang tải bộ câu hỏi…</div>' +
      '<p class="mk-care-msg" data-mk-sc-verify-msg></p>' +
      '<div class="mk-care-grid" style="margin-top:12px">' +
      '<button type="button" class="mk-care-act is-blue" data-mk-sc-verify-save>Lưu xác minh</button>' +
      "</div></div>";
    box._mkScId = recordId;
    box._mkContract = lead || { id: recordId };
    document.body.appendChild(box);
    if (typeof app === "undefined" || !app.request) {
      box.querySelector("[data-mk-sc-verify-body]").textContent = "API không sẵn sàng.";
      return;
    }
    app.request
      .post({
        data: {
          module: "ServiceContracts",
          action: "ModernApi",
          mode: "get_franchise",
          id: recordId,
          record: recordId,
        },
      })
      .then(function (err, res) {
        if (!document.body.contains(box)) return;
        var body = res && res.result && res.result.success !== undefined ? res.result : res;
        if (err || !body || !body.success) {
          box.querySelector("[data-mk-sc-verify-body]").textContent =
            (err && (err.message || err)) || (body && body.error) || "Không tải được hồ sơ.";
          return;
        }
        var contract = body.contract || lead || {};
        var bank = body.tuibao_questions || { questions: [] };
        box._mkContract = contract;
        box._mkBank = bank;
        paintTuibaoVerify(box, contract, bank);
      });
  }

  function paintTuibaoVerify(host, contract, bank) {
    var slot = host.querySelector("[data-mk-sc-verify-body]");
    if (!slot) return;
    var form = (contract && contract.nq_form_answers) || {};
    var formRaw = (contract && contract.nq_form_raw) || {};
    var verify = (contract && contract.nq_verify_answers) || {};
    var questions = (bank && bank.questions) || [];
    var html = "";
    if (contract.area) {
      html += '<p class="mk-care-r3">Khu vực sheet: <strong>' + esc(contract.area) + "</strong></p>";
    }
    if (contract.finance_band) {
      html +=
        '<p class="mk-care-r3">Tài chính (cột list / Sheet): <strong>' +
        esc(contract.finance_band) +
        "</strong></p>";
    }
    questions.forEach(function (q) {
      var qid = q.id;
      var formCode = form[qid] || "";
      var formText = formRaw[qid] || optionLabel(q, formCode) || "";
      var selected = verify[qid] || formCode || "";
      var opts = (q.options || [])
        .map(function (o) {
          return (
            '<option value="' +
            esc(o.code) +
            '"' +
            (String(o.code).toLowerCase() === String(selected).toLowerCase() ? " selected" : "") +
            ">" +
            esc(o.label) +
            "</option>"
          );
        })
        .join("");
      html +=
        '<label class="mk-care-note-label">' +
        esc(q.label || qid) +
        (formText
          ? ' <span class="mk-care-r3" style="display:inline;font-weight:500">· Form: ' +
            esc(formText) +
            "</span>"
          : "") +
        '</label><select class="mk-care-note" data-mk-sc-verify-q="' +
        esc(qid) +
        '"><option value="">— Chọn —</option>' +
        opts +
        "</select>";
    });
    slot.innerHTML = html || "<p>Chưa có bộ câu hỏi Tuibao.</p>";
  }

  function submitTuibaoVerify(btn) {
    var host = document.getElementById("mk-sc-tuibao-modal");
    var id = host && host._mkScId;
    var msg = host && host.querySelector("[data-mk-sc-verify-msg]");
    if (!id) return;
    var answers = {};
    host.querySelectorAll("[data-mk-sc-verify-q]").forEach(function (el) {
      var qid = el.getAttribute("data-mk-sc-verify-q");
      var val = String(el.value || "").trim();
      if (qid && val) answers[qid] = val;
    });
    if (!Object.keys(answers).length) {
      if (msg) {
        msg.className = "mk-care-msg is-err";
        msg.textContent = "Chọn ít nhất một đáp án.";
      }
      return;
    }
    if (btn) btn.disabled = true;
    if (msg) {
      msg.className = "mk-care-msg";
      msg.textContent = "Đang lưu…";
    }
    app.request
      .post({
        data: {
          module: "ServiceContracts",
          action: "ModernApi",
          mode: "tuibao_verify_save",
          id: id,
          record: id,
          payload: JSON.stringify({ answers: answers }),
        },
      })
      .then(function (err, res) {
        if (btn) btn.disabled = false;
        var body = res && res.result && res.result.success !== undefined ? res.result : res;
        if (err || !body || !body.success) {
          if (msg) {
            msg.className = "mk-care-msg is-err";
            msg.textContent =
              (err && (err.message || err)) ||
              (body && body.error) ||
              "Lưu xác minh thất bại.";
          }
          return;
        }
        if (store && typeof store.patchContract === "function" && body.contract) {
          store.patchContract(String(id), body.contract);
        }
        if (msg) {
          msg.className = "mk-care-msg is-ok";
          msg.textContent = body.message || "Đã lưu xác minh.";
        }
        renderTable();
      });
  }

  function selectedCount() {
    return Object.keys(state.selected).length;
  }

  function selectedRows() {
    return getContracts().filter(function (c) {
      return !!state.selected[c.id];
    });
  }

  function clearSelection() {
    state.selected = {};
    renderTable();
  }

  function renderBulkBar() {
    var bar = $("mk-sc-bulk");
    if (!bar) return;
    var n = selectedCount();
    if (!n) {
      bar.hidden = true;
      bar.innerHTML = "";
      return;
    }
    bar.hidden = false;
    bar.innerHTML =
      '<div class="mk-leads-bulk-bar__inner">' +
      '<div class="mk-leads-bulk-bar__left">' +
      '<span class="mk-leads-bulk-badge" aria-hidden="true">' +
      ic("bulkCheck") +
      "</span>" +
      '<span class="mk-leads-bulk-bar__count"><strong>' +
      n +
      "</strong> selected</span>" +
      "</div>" +
      '<div class="mk-leads-bulk-bar__actions">' +
      '<button type="button" class="mk-leads-bulk-btn" data-bulk="export">' +
      '<span class="mk-leads-bulk-btn__ic">' +
      ic("export") +
      "</span><span>Export</span></button>" +
      '<button type="button" class="mk-leads-bulk-btn mk-leads-bulk-btn--danger" data-bulk="delete">' +
      '<span class="mk-leads-bulk-btn__ic">' +
      ic("trash") +
      "</span><span>Xóa</span></button>" +
      "</div>" +
      '<button type="button" class="mk-leads-bulk-clear" data-bulk="clear">Clear</button>' +
      "</div>";
  }

  function exportCsv(rows) {
    var lines = [
      "NgayTiepNhan,HoTen,SDT,DiaChi,TrangThai,NguonData,NguoiGioiThieu,LienHe,LichSuChamSoc",
    ];
    rows.forEach(function (c) {
      var phone =
        window.MkPhoneFormat && typeof window.MkPhoneFormat.format === "function"
          ? window.MkPhoneFormat.format(c.phone || "")
          : c.phone || "";
      lines.push(
        [
          c.received_date || "",
          c.name || "",
          phone,
          c.business_note || c.address || "",
          c.franchise_status || "",
          c.data_source || "",
          c.referrer || "",
          c.contact_status || "",
          lastTouchCallText(c),
        ]
          .map(function (v) {
            return '"' + String(v).replace(/"/g, '""') + '"';
          })
          .join(",")
      );
    });
    var blob = new Blob([lines.join("\n")], { type: "text/csv;charset=utf-8;" });
    var url = URL.createObjectURL(blob);
    var a = document.createElement("a");
    a.href = url;
    a.download = "khach-chuyen-nhuong.csv";
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  }

  function renderPagination(total, totalPages) {
    var host = $("mk-sc-pagination");
    if (!host) return;
    var pages = Math.max(1, totalPages || 1);
    var pageSize = PAGE_SIZE;
    var start = total ? (state.page - 1) * pageSize : 0;
    var from = total ? start + 1 : 0;
    var to = Math.min(start + pageSize, total);
    // Mirror Leads: "Hiển thị 1–N / total" + Trước | page / pages | Sau
    host.innerHTML =
      '<span class="mk-leads-pagination__info">' +
      esc(t("JS_MK_SHOWING", "Hiển thị")) +
      " " +
      from +
      "\u2013" +
      to +
      " / " +
      total +
      "</span>" +
      '<div class="mk-leads-pagination__btns">' +
      (window.MkListPageSize && MkListPageSize.selectHtml
        ? MkListPageSize.selectHtml(pageSize)
        : "") +
      '<button type="button" class="mk-leads-page-btn" data-page="prev"' +
      (state.page <= 1 ? " disabled" : "") +
      ">" +
      esc(t("JS_MK_PREV", "Trước")) +
      "</button>" +
      '<span class="mk-leads-page-num">' +
      state.page +
      " / " +
      pages +
      "</span>" +
      '<button type="button" class="mk-leads-page-btn" data-page="next"' +
      (state.page >= pages ? " disabled" : "") +
      ">" +
      esc(t("JS_MK_NEXT", "Sau")) +
      "</button></div>";
  }

  function applySegment(segId) {
    if (segId === "__all__") {
      state.activeSegment = null;
      state.filters = Object.assign({}, EMPTY);
      state.page = 1;
      renderAll();
      return;
    }
    var seg = getPresetSegments().find(function (s) {
      return s.id === segId;
    });
    state.activeSegment = segId;
    state.filters = Object.assign({}, EMPTY);
    if (seg && seg.filters) {
      Object.keys(seg.filters).forEach(function (k) {
        state.filters[k] = seg.filters[k];
      });
    }
    state.page = 1;
    renderAll();
  }

  function renderAll() {
    var rows = getContracts();
    renderKpi(rows);
    renderSegments();
    renderFiltersPanel();
    renderTable();
    document.documentElement.classList.add("mk-sc-list-ready");
  }

  function scCareLogHtml(calls) {
    if (!calls || !calls.length) {
      return '<p class="mk-care-log-empty">Chưa có lần chăm sóc.</p>';
    }
    return (
      '<div class="mk-care-log" role="list">' +
      calls
        .slice()
        .reverse()
        .slice(0, 6)
        .map(function (it) {
          var label = String(it.result || it.label || "Chăm sóc").trim();
          var when = it.called_at_label || "";
          var note = it.note
            ? '<p class="mk-care-log__note">' + esc(it.note) + "</p>"
            : "";
          return (
            '<article class="mk-care-log__item is-default" role="listitem">' +
            '<header class="mk-care-log__head"><strong class="mk-care-log__label">' +
            esc(label) +
            '</strong><time class="mk-care-log__when">' +
            esc(when) +
            "</time></header>" +
            note +
            "</article>"
          );
        })
        .join("") +
      "</div>"
    );
  }

  function paintScCareModal(host, contract) {
    var body = host.querySelector("[data-care-body]");
    if (!body) return;
    var lt = (contract && contract.lastTouchCalls) || {};
    var r1 = lt.r1 || {};
    var miss = Number(r1.miss) || 0;
    var bad = Number(r1.bad) || 0;
    var callback = Number(r1.callback) || 0;
    var max = Number(r1.max) || 3;
    var locked = lt.can_add === false;
    var items = [
      { result: "Không nghe máy", label: "R1 · Không nghe máy", count: miss, tone: "is-slate" },
      { result: "Thuê bao/Sai số", label: "R1 · Thuê bao/Sai số", count: bad, tone: "is-rose" },
      { result: "Gọi lại sau", label: "R1 · Gọi lại sau", count: callback, tone: "is-amber" },
      { result: "Nghe máy", label: "Nghe máy · Đã gọi/Đã tư vấn", count: null, tone: "is-blue" },
    ];
    var buttons = items
      .map(function (it) {
        var n = it.count == null ? "" : " " + it.count + "/" + max;
        var disabled = locked || (it.count != null && it.count >= max);
        return (
          '<button type="button" class="mk-care-act ' +
          (it.tone || "") +
          (disabled ? " is-locked" : "") +
          '" data-mk-sc-care-result="' +
          esc(it.result) +
          '"' +
          (disabled ? " disabled" : "") +
          "><span>" +
          esc(it.label) +
          "</span>" +
          (n ? "<em>" + esc(n) + "</em>" : "") +
          "</button>"
        );
      })
      .join("");
    var statusLine = locked
      ? lt.hint || "Đã đủ điểm rơi R1"
      : miss + bad + callback > 0
        ? "Đang chăm · R1 miss " + miss + "/" + max + " · bad " + bad + "/" + max + " · callback " + callback + "/" + max
        : "Chưa gắn điểm rơi R1";
    body.innerHTML =
      '<div class="mk-care-now">' +
      esc(statusLine) +
      "</div>" +
      '<div class="mk-care-grid">' +
      buttons +
      "</div>" +
      '<label class="mk-care-note-label" for="mk-sc-care-callback">Giờ hẹn gọi lại (khi chọn R1 · Gọi lại sau)</label>' +
      '<input id="mk-sc-care-callback" class="mk-care-note" type="datetime-local" value="" />' +
      '<label class="mk-care-note-label" for="mk-sc-care-note">Ghi chú lần gọi (tuỳ chọn)</label>' +
      '<textarea id="mk-sc-care-note" class="mk-care-note" rows="2" placeholder="Ví dụ: Khách quan tâm mặt bằng / cần tư vấn thêm"></textarea>' +
      '<p class="mk-care-msg" data-care-msg></p>' +
      '<p class="mk-care-r3">Mỗi tag R1 tối đa ' +
      max +
      " lần. Không nghe máy nhắc theo khung Quản lý thông báo. Nghe máy → Đã gọi/Đã tư vấn.</p>" +
      '<div class="mk-care-log-wrap" data-care-log>' +
      scCareLogHtml(lt.calls || []) +
      "</div>";
  }

  function closeScLastTouchModal() {
    var modal = document.getElementById("mk-sc-care-modal");
    if (modal) modal.remove();
    var legacy = document.getElementById("mk-sc-lt-modal");
    if (legacy) legacy.remove();
  }

  function openScCareFromList(recordId) {
    var id = String(recordId || "").trim();
    if (!id) return;
    var contract = null;
    getContracts().forEach(function (c) {
      if (String(c.id) === id || String(c.crmid) === id) contract = c;
    });
    if (!contract) {
      window.alert("Không tìm thấy khách hàng nhượng quyền.");
      return;
    }
    var lt = contract.lastTouchCalls || {};
    if (lt.can_add === false) {
      window.alert(lt.hint || "Đã đủ điểm rơi R1 — không ghi thêm cuộc gọi.");
      return;
    }
    openScCareModal(contract);
  }

  function openScLastTouchModal(btn) {
    var panel = btn && btn.closest ? btn.closest(".mk-so-inline-detail") : null;
    var host = panel ? panel.querySelector('[data-role="last-touch"]') : null;
    var recordId = String(
      (btn && btn.getAttribute("data-record-id")) ||
        (btn && btn.getAttribute("data-mk-sc-care")) ||
        (host && host.getAttribute("data-record-id")) ||
        (panel && panel.getAttribute("data-record-id")) ||
        ""
    );
    if (!recordId) return;
    openScCareFromList(recordId);
  }

  function openScCareModal(contract) {
    closeScLastTouchModal();
    var box = document.createElement("div");
    box.id = "mk-sc-care-modal";
    box.className = "mk-care-modal";
    box._mkContract = contract;
    box.innerHTML =
      '<div class="mk-care-dialog" role="dialog" aria-modal="true" aria-labelledby="mk-sc-care-title">' +
      '<header class="mk-care-head"><div>' +
      '<p class="mk-care-kicker">Điểm rơi R1 · Nhượng quyền</p>' +
      '<h3 id="mk-sc-care-title">Chăm sóc khách hàng</h3>' +
      '<p class="mk-care-who">' +
      esc(contract.name || "") +
      "</p></div>" +
      '<button type="button" class="mk-care-x" data-mk-sc-care-close aria-label="Đóng">×</button>' +
      "</header>" +
      '<div data-care-body></div></div>';
    document.body.appendChild(box);
    paintScCareModal(box, contract);
    var note = document.getElementById("mk-sc-care-note");
    if (note) note.focus();
  }

  function applyScLastTouchToPanel(panel, lt) {
    if (!panel || !lt) return;
    var host = panel.querySelector('[data-role="last-touch"]');
    if (!host) return;
    var canAdd = lt.can_add !== false;
    var nextN = lt.next_n || 1;
    var count = typeof lt.count === "number" ? lt.count : (lt.calls || []).length;
    var max = lt.max_calls || 3;
    var hint = lt.hint || "R1 mỗi tag tối đa 3. Không nghe máy nhắc sau 3 giờ. Nghe máy → Đã gọi/Đã tư vấn.";
    host.setAttribute("data-lt-next", String(nextN));
    host.setAttribute("data-lt-hint", hint);
    host.setAttribute("data-lt-count", String(count));
    host.setAttribute("data-lt-max", String(max));
    if (lt.reminder_at_label) host.setAttribute("data-lt-reminder", lt.reminder_at_label);
    else host.removeAttribute("data-lt-reminder");
    if (canAdd) host.removeAttribute("data-lt-locked");
    else host.setAttribute("data-lt-locked", "1");
    var badge = host.querySelector('[data-role="lt-badge"]');
    if (badge) {
      badge.textContent = count + "/" + max;
      badge.className =
        "mk-so-inline-detail__last-touch-badge" + (canAdd ? " is-open" : " is-done");
    }
    var hintEl = host.querySelector('[data-role="lt-hint"]');
    if (hintEl) {
      hintEl.textContent = hint;
      hintEl.setAttribute("title", hint);
    }
    var list = host.querySelector('[data-role="lt-list"]');
    if (list) {
      var calls = lt.calls || [];
      if (!calls.length) {
        list.innerHTML =
          '<li class="mk-so-inline-detail__last-touch-empty">Chưa có Call #1 — bấm “Ghi cuộc gọi”.</li>';
      } else {
        list.innerHTML = calls
          .map(function (c) {
            var line =
              c.label ||
              (c.called_at_label || "") +
                " Call #" +
                (c.n || "") +
                " Kết quả: " +
                (c.result || "");
            return (
              '<li class="mk-so-inline-detail__last-touch-item">' +
              '<span class="mk-so-inline-detail__last-touch-n">Call #' +
              esc(String(c.n || "")) +
              "</span>" +
              '<span class="mk-so-inline-detail__last-touch-text">' +
              esc(line) +
              "</span></li>"
            );
          })
          .join("");
      }
    }
    var btn = host.querySelector(".mk-so-inline-detail__call-btn");
    if (btn) {
      btn.setAttribute("data-lt-next", String(nextN));
      btn.setAttribute("data-lt-hint", hint);
      var label = btn.querySelector("span");
      if (canAdd) {
        btn.classList.remove("is-locked");
        btn.disabled = false;
        btn.removeAttribute("aria-disabled");
        if (label) label.textContent = "Ghi cuộc gọi";
      } else {
        btn.classList.add("is-locked");
        btn.disabled = true;
        btn.setAttribute("aria-disabled", "true");
        if (label) label.textContent = "Đã đủ gọi";
      }
    }
  }

  function submitScCareResult(result, btn) {
    var host = document.getElementById("mk-sc-care-modal");
    var contract = host && host._mkContract;
    var recordId = contract && (contract.crmid || contract.id);
    var msg = host && host.querySelector("[data-care-msg]");
    var noteEl = host && host.querySelector("#mk-sc-care-note");
    var note = noteEl ? String(noteEl.value || "").trim() : "";
    var cbEl = host && host.querySelector("#mk-sc-care-callback");
    var callbackAt = cbEl ? String(cbEl.value || "").trim() : "";
    result = String(result || "").trim();
    if (!recordId || !result) {
      if (msg) {
        msg.className = "mk-care-msg is-err";
        msg.textContent = "Thiếu khách hàng / kết quả.";
      }
      return;
    }
    if (result === "Gọi lại sau" && !callbackAt) {
      if (msg) {
        msg.className = "mk-care-msg is-err";
        msg.textContent = "Chọn giờ hẹn gọi lại cụ thể.";
      }
      return;
    }
    if (btn) btn.disabled = true;
    if (msg) {
      msg.className = "mk-care-msg";
      msg.textContent = "Đang lưu…";
    }
    var postData = {
      module: "ServiceContracts",
      action: "ModernApi",
      mode: "last_touch_call_log",
      id: recordId,
      record: recordId,
      call_result: result,
      note: note,
      callback_at: result === "Gọi lại sau" ? callbackAt : "",
    };
    function done(err, res) {
      if (btn) btn.disabled = false;
      if (err || !res || res.success === false) {
        var errMsg =
          (err && err.message) ||
          (res && (res.error || res.message)) ||
          "Không ghi được cuộc gọi.";
        if (msg) {
          msg.className = "mk-care-msg is-err";
          msg.textContent = String(errMsg);
        }
        return;
      }
      var lt = res.lastTouchCalls || res;
      if (store && typeof store.patchContract === "function") {
        var patch = { lastTouchCalls: lt };
        if (res.contract) {
          patch.contact_status = res.contract.contact_status || "";
          patch.last_touch = res.contract.last_touch || "";
          patch.interaction_materials = res.contract.interaction_materials;
          if (Array.isArray(res.contract.tags)) patch.tags = res.contract.tags.slice();
        }
        if (Array.isArray(res.tags)) patch.tags = res.tags.slice();
        store.patchContract(String(recordId), patch);
      }
      contract.lastTouchCalls = lt;
      if (Array.isArray(res.tags)) {
        contract.tags = res.tags.slice();
      } else if (res.contract && Array.isArray(res.contract.tags)) {
        contract.tags = res.contract.tags.slice();
      }
      if (res.contract) {
        contract.contact_status = res.contract.contact_status || contract.contact_status;
      }
      host._mkContract = contract;
      var panel = document.querySelector(
        '.mk-so-inline-detail[data-record-id="' + recordId + '"]'
      );
      applyScLastTouchToPanel(panel, lt);
      paintScCareModal(host, contract);
      msg = host.querySelector("[data-care-msg]");
      if (msg) {
        msg.className = "mk-care-msg is-ok";
        msg.textContent =
          "Đã cập nhật: " + ((res.logged && res.logged.label) || result);
      }
      renderTable();
    }
    if (window.app && app.request && app.request.post) {
      app.request.post({ data: postData }).then(done);
    } else {
      fetch("index.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: Object.keys(postData)
          .map(function (k) {
            return encodeURIComponent(k) + "=" + encodeURIComponent(postData[k]);
          })
          .join("&"),
        credentials: "same-origin",
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (r) {
          done(null, r && r.result ? r.result : r);
        })
        .catch(function () {
          done({ message: "Không kết nối được máy chủ." }, null);
        });
    }
  }

  function bindNotesFollowUp() {
    if (!window.MkNotesFollowUp || typeof window.MkNotesFollowUp.bindDelegated !== "function") {
      return;
    }
    window.MkNotesFollowUp.bindDelegated(
      document,
      function (id) {
        var rows = getContracts();
        for (var i = 0; i < rows.length; i++) {
          if (String(rows[i].id) === String(id) || String(rows[i].crmid) === String(id)) {
            return rows[i];
          }
        }
        return null;
      },
      function (rec, patch, id, field) {
        if (!rec || !patch) return;
        field = field || "business_note";
        if (field === "business_note") {
          if (patch.business_note != null) rec.business_note = patch.business_note;
          else if (patch.notes != null) rec.business_note = patch.notes;
        } else if (patch.notes != null) {
          rec.notes = patch.notes;
        }
        if (patch.notes_follow_up_at != null) rec.notes_follow_up_at = patch.notes_follow_up_at;
        if (patch.notes_follow_up_label != null) rec.notes_follow_up_label = patch.notes_follow_up_label;
        rec.notes_follow_up_overdue = !!patch.notes_follow_up_overdue;
        rec.notes_follow_up_due_soon = !!patch.notes_follow_up_due_soon;
        if (store && store.patchContract) {
          store.patchContract(rec.id || rec.crmid, {
            business_note: rec.business_note,
            notes: rec.notes,
            notes_follow_up_at: rec.notes_follow_up_at,
            notes_follow_up_label: rec.notes_follow_up_label,
            notes_follow_up_overdue: rec.notes_follow_up_overdue,
            notes_follow_up_due_soon: rec.notes_follow_up_due_soon,
          });
        }
        renderTable();
      }
    );
  }

  function enrichNotesFollowUp() {
    if (!window.MkNotesFollowUp || typeof window.MkNotesFollowUp.enrich !== "function") return;
    window.MkNotesFollowUp.enrich("ServiceContracts", getContracts()).then(function () {
      renderTable();
    }, function () {});
  }

  function bindEvents() {
    bindNotesFollowUp();
    var search = $("mk-sc-search");
    if (search) {
      search.addEventListener("input", function () {
        state.filters.search = search.value;
        state.page = 1;
        renderTable();
        renderKpi(filterRows(getContracts()));
      });
    }

    var toggle = $("mk-sc-filters-toggle");
    if (toggle) {
      toggle.addEventListener("click", function () {
        state.filtersOpen = !state.filtersOpen;
        toggle.setAttribute("aria-expanded", state.filtersOpen ? "true" : "false");
        var panel = $("mk-sc-filters-panel");
        if (panel) panel.hidden = !state.filtersOpen;
      });
    }

    document.addEventListener("mk-sc-inline-saved", function (e) {
      var detail = (e && e.detail) || {};
      var c = detail.contract || {};
      var id = String(detail.id || c.id || "");
      if (!id || !store || typeof store.patchContract !== "function") return;
      var patch = {
        franchise_status: c.franchise_status || "",
        contact_status: c.contact_status || "",
        data_source: c.data_source || "",
        phone: c.phone || "",
        business_note: c.business_note || "",
        referrer: c.referrer || "",
        sale_owner: c.sale_owner || "",
        notes: c.notes || c.description || "",
        interaction_1: c.interaction_1 || "",
        interaction_2: c.interaction_2 || "",
        interaction_3: c.interaction_3 || "",
        interaction_materials: c.interaction_materials || "",
        lastTouchCalls: c.lastTouchCalls || detail.lastTouchCalls || undefined,
      };
      if (c.affiliate_code != null) {
        patch.affiliate_code = c.affiliate_code;
      }
      if (c.affiliate_visible != null && c.affiliate_visible !== "") {
        patch.affiliate_visible = Number(c.affiliate_visible);
      }
      store.patchContract(id, patch);
      renderTable();
    });

    document.addEventListener(
      "click",
      function (e) {
        var callBtn =
          e.target && e.target.closest && e.target.closest(".mk-so-inline-detail__call-btn");
        if (!callBtn) return;
        e.preventDefault();
        e.stopPropagation();
        openScLastTouchModal(callBtn);
      },
      true
    );

    document.addEventListener("change", function (e) {
      var el = e.target;
      if (!el) return;
      if (el.classList && el.classList.contains("mk-sc-catalog-select")) {
        e.stopPropagation();
        commitCatalogChange(el);
        return;
      }
      if (el.classList && el.classList.contains("mk-sc-ix-note")) {
        e.stopPropagation();
        var rid = el.getAttribute("data-id");
        var field = el.getAttribute("data-field");
        var next = String(el.value || "").trim();
        var prev = String(el.getAttribute("data-prev") || "").trim();
        if (rid && field && next !== prev) {
          el.setAttribute("data-prev", next);
          saveInteractionField(rid, field, next);
        }
        return;
      }
      if (el.classList && el.classList.contains("mk-sc-ix-select")) {
        e.stopPropagation();
        var ridSel = el.getAttribute("data-id");
        var fieldSel = el.getAttribute("data-field");
        if (ridSel && fieldSel) {
          saveInteractionField(ridSel, fieldSel, el.value || "");
        }
        return;
      }
      if (el.classList && el.classList.contains("mk-sc-row-check")) {
        var id = el.getAttribute("data-id");
        if (el.checked) state.selected[id] = true;
        else delete state.selected[id];
        renderTable();
        return;
      }
      if (el.id === "mk-sc-check-all") {
        var pageRows = sortRows(filterRows(getContracts())).slice(
          (state.page - 1) * PAGE_SIZE,
          state.page * PAGE_SIZE
        );
        pageRows.forEach(function (c) {
          if (el.checked) state.selected[c.id] = true;
          else delete state.selected[c.id];
        });
        renderTable();
        return;
      }
      if (!el.getAttribute || !el.closest("#mk-sc-filters-panel")) return;
      var key = el.getAttribute("data-fkey");
      if (!key) return;
      if (el.type === "checkbox") {
        state.filters[key] = !!el.checked;
      } else {
        state.filters[key] = el.value;
      }
      state.activeSegment = null;
      state.page = 1;
      renderAll();
    });

    document.addEventListener("click", function (e) {
      var careBtn = e.target.closest && e.target.closest("[data-mk-sc-care]");
      if (careBtn) {
        e.preventDefault();
        e.stopPropagation();
        openScCareFromList(careBtn.getAttribute("data-mk-sc-care"));
        return;
      }
      var careAct = e.target.closest && e.target.closest("[data-mk-sc-care-result]");
      if (careAct) {
        e.preventDefault();
        e.stopPropagation();
        submitScCareResult(careAct.getAttribute("data-mk-sc-care-result"), careAct);
        return;
      }
      if (e.target.closest && e.target.closest("[data-mk-sc-care-close]")) {
        e.preventDefault();
        e.stopPropagation();
        closeScLastTouchModal();
        return;
      }
      if (e.target && e.target.id === "mk-sc-care-modal") {
        e.target.remove();
        return;
      }
      var verifyBtn = e.target.closest && e.target.closest("[data-mk-sc-verify]");
      if (verifyBtn) {
        e.preventDefault();
        e.stopPropagation();
        openTuibaoVerifyModal(verifyBtn.getAttribute("data-mk-sc-verify"));
        return;
      }
      if (e.target.closest && e.target.closest("[data-mk-sc-verify-save]")) {
        e.preventDefault();
        e.stopPropagation();
        submitTuibaoVerify(e.target.closest("[data-mk-sc-verify-save]"));
        return;
      }
      if (e.target.closest && e.target.closest("[data-mk-sc-verify-close]")) {
        e.preventDefault();
        e.stopPropagation();
        var closeHost = document.getElementById("mk-sc-tuibao-modal");
        if (closeHost) closeHost.remove();
        return;
      }
      if (e.target && e.target.id === "mk-sc-tuibao-modal") {
        e.target.remove();
        return;
      }

      var sortTh = e.target.closest && e.target.closest("#mk-sc-table th[data-sort]");
      if (sortTh) {
        var sk = sortTh.getAttribute("data-sort");
        if (state.sortKey === sk) {
          state.sortDir = state.sortDir === "asc" ? "desc" : "asc";
        } else {
          state.sortKey = sk;
          state.sortDir = sk === "name" ? "asc" : "desc";
        }
        renderTable();
        return;
      }

      var tagsBtn = e.target.closest && e.target.closest(".mk-leads-tags-edit[data-sc-id]");
      if (tagsBtn) {
        e.preventDefault();
        e.stopPropagation();
        var cid = tagsBtn.getAttribute("data-sc-id");
        var contract = getContracts().find(function (c) {
          return String(c.id) === String(cid);
        });
        if (contract) openTagPopover(tagsBtn, contract);
        return;
      }

      var nextBtn = e.target.closest && e.target.closest("[data-sc-next]");
      if (nextBtn) {
        e.preventDefault();
        e.stopPropagation();
        var nid = nextBtn.getAttribute("data-sc-next");
        var row = getContracts().find(function (c) {
          return String(c.id) === String(nid);
        });
        if (row) promptNextAction(row);
        return;
      }

      var affBtn = e.target.closest && e.target.closest("[data-sc-create-aff]");
      if (affBtn) {
        e.preventDefault();
        e.stopPropagation();
        if (affBtn.getAttribute("aria-disabled") === "true") return;
        var affId = affBtn.getAttribute("data-sc-create-aff");
        createAffiliateForRow(affId, affBtn);
        return;
      }

      var editBtn = e.target.closest && e.target.closest(".mk-sc-inline-edit");
      if (editBtn) {
        e.preventDefault();
        e.stopPropagation();
        beginInlineEdit(editBtn);
        return;
      }

      if (!e.target.closest || !e.target.closest("#mk-sc-tag-popover")) {
        closeTagPopover();
      }

      var bulkBtn = e.target.closest && e.target.closest("#mk-sc-bulk [data-bulk]");
      if (!bulkBtn) return;
      e.preventDefault();
      e.stopPropagation();
      var action = bulkBtn.getAttribute("data-bulk");
      var rows = selectedRows();
      if (!rows.length && action !== "clear") return;
      if (action === "clear") {
        clearSelection();
        return;
      }
      if (action === "export") {
        exportCsv(rows);
        return;
      }
      if (action === "delete") {
        if (!store || !store.remove) return;
        var delSc = function () {
          Promise.all(
            rows.map(function (c) {
              return store.remove(c.id);
            })
          ).then(function () {
            clearSelection();
            renderAll();
          });
        };
        if (window.MkCrmDialog && MkCrmDialog.confirm) {
          MkCrmDialog.confirm("Xóa " + rows.length + " khách chuyển nhượng đã chọn?").then(function (ok) {
            if (ok) delSc();
          });
          return;
        }
        if (!window.confirm("Xóa " + rows.length + " khách chuyển nhượng đã chọn?")) return;
        delSc();
      }
    });

    var segHost = $("mk-sc-segments");
    if (segHost) {
      segHost.addEventListener("click", function (e) {
        var careBtn = e.target.closest("[data-care-status]");
        if (careBtn) {
          state.filters.careStatus = careBtn.getAttribute("data-care-status") || ANY;
          state.activeSegment = "care";
          state.page = 1;
          renderAll();
          return;
        }
        var btn = e.target.closest("[data-seg]");
        if (!btn) return;
        applySegment(btn.getAttribute("data-seg"));
      });
    }

    var pag = $("mk-sc-pagination");
    if (pag) {
      pag.addEventListener("click", function (e) {
        var btn = e.target.closest("[data-page]");
        if (!btn || btn.disabled) return;
        if (btn.getAttribute("data-page") === "prev") state.page--;
        else state.page++;
        renderTable();
      });
      pag.addEventListener("change", function (e) {
        if (!e.target || !e.target.classList || !e.target.classList.contains("mk-page-size__select")) {
          return;
        }
        PAGE_SIZE =
          window.MkListPageSize && MkListPageSize.set
            ? MkListPageSize.set("ServiceContracts", e.target.value)
            : parseInt(e.target.value, 10) || 20;
        state.page = 1;
        renderTable();
      });
    }

    document.addEventListener(
      "focusout",
      function (e) {
        if (
          e.target &&
          e.target.classList &&
          e.target.classList.contains("mk-sc-inline-input")
        ) {
          commitInlineEdit(e.target);
        }
      },
      true
    );

    document.addEventListener("keydown", function (e) {
      if (
        !e.target ||
        !e.target.classList ||
        !e.target.classList.contains("mk-sc-inline-input")
      ) {
        return;
      }
      if (e.key === "Enter" && e.target.tagName !== "TEXTAREA") {
        e.preventDefault();
        commitInlineEdit(e.target);
      }
      if (e.key === "Escape") {
        e.preventDefault();
        renderTable();
      }
    });

    var reset = $("mk-sc-reset");
    if (reset) {
      reset.addEventListener("click", function () {
        state.filters = Object.assign({}, EMPTY);
        state.activeSegment = null;
        state.page = 1;
        if (search) search.value = "";
        renderAll();
      });
    }

    if ($("mk-sc-create-ic")) $("mk-sc-create-ic").innerHTML = ic("plus");
    if ($("mk-sc-search-ic")) $("mk-sc-search-ic").innerHTML = ic("search");
    if ($("mk-sc-segments-icon")) $("mk-sc-segments-icon").innerHTML = ic("filter");
    if ($("mk-sc-filters-ic")) $("mk-sc-filters-ic").innerHTML = ic("filter");
  }

  function init() {
    if (!document.querySelector(".mk-sc-page--lovable")) return;
    bindEvents();
    var catP =
      window.MkSalesFieldCatalog && window.MkSalesFieldCatalog.ensureLoaded
        ? window.MkSalesFieldCatalog.ensureLoaded()
        : Promise.resolve();
    var boot = store && store.bootstrap ? store.bootstrap() : Promise.resolve([]);
    Promise.all([catP, boot])
      .then(function () {
        renderAll();
        enrichNotesFollowUp();
      })
      .catch(function () {
        renderAll();
        enrichNotesFollowUp();
      });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
