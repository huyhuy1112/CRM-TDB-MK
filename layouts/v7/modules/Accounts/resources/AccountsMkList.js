/* Accounts list — Lovable UI (Leads shell) + affiliate column */
(function () {
  "use strict";

  var ANY = "__any__";
  var PAGE_SIZE = (window.MkListPageSize && MkListPageSize.get("Accounts")) || 20;
  var ref = window.AccountsLovableRef;
  var store = window.AccountsLocalStore;
  var icons = window.LeadsMkIcons;
  var COL_COUNT = 13;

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
  var CUSTOMER_TYPE_OPTS = ["Cá nhân", "Công ty"];
  var DATA_SOURCE_OPTS = ["Website", "Zalo", "Facebook", "TikTok", "Được giới thiệu", "KiotViet Túi Bao"];
  var CONTACT_STATUS_OPTS = ["Chưa gọi", "Đã gửi tư vấn", "Thuê bao", "Ko nghe Máy Lần 1"];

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
        id: "zalo",
        name: "Zalo",
        filters: { dataSource: "Zalo" },
      },
      {
        id: "facebook",
        name: "Facebook",
        filters: { dataSource: "Facebook" },
      },
      {
        id: "tiktok",
        name: "TikTok",
        filters: { dataSource: "TikTok" },
      },
      {
        id: "no_call",
        name: pick("Chưa gọi", "Not called"),
        filters: { contactStatus: "Chưa gọi" },
      },
      {
        id: "no_tags",
        name: pick("Chưa có thẻ", "No tags"),
        filters: { noTags: true },
      },
    ];
  }

  var EMPTY = {
    search: "",
    franchiseStatus: ANY,
    customerType: ANY,
    dataSource: ANY,
    contactStatus: ANY,
    referrer: ANY,
    owner: ANY,
    tag: ANY,
    noTags: false,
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

  var FALLBACK_ICONS = {
    import:
      '<svg class="mk-leads-ic" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    plus:
      '<svg class="mk-leads-ic" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    search:
      '<svg class="mk-leads-ic" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.75"/><path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>',
    filter:
      '<svg class="mk-leads-ic" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/></svg>',
    export:
      '<svg class="mk-leads-ic" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    trash:
      '<svg class="mk-leads-ic" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    bulkCheck:
      '<svg class="mk-leads-ic mk-leads-ic--bulk-check" width="12" height="12" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
  };

  function ic(name) {
    if (icons && icons.get) {
      var svg = icons.get(name);
      if (svg) return svg;
    }
    return FALLBACK_ICONS[name] || "";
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

  function getAccounts() {
    return store ? store.getAccounts() : [];
  }

  function detailUrl(id) {
    return (
      "index.php?module=Accounts&view=Detail&record=" +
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

  function rowActionsHtml() {
    return '<td class="mk-leads-td mk-acc-td--actions" aria-hidden="true"></td>';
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
      module: "Accounts",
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
      if (store && typeof store.patchAccount === "function") {
        store.patchAccount(String(id), {
          affiliate_code: code,
          affiliate_visible: res && res.affiliate_visible != null ? Number(res.affiliate_visible) : 1,
        });
      } else {
        getAccounts().forEach(function (c) {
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
          c.account_no,
          c.account,
          c.email,
          c.phone,
          ownerLabel(c),
          c.area,
          c.address,
          c.district,
          c.business_note,
          c.franchise_status,
          c.customer_type,
          c.data_source,
          c.referrer,
          c.contact_status,
          c.interaction_1,
          c.interaction_2,
          c.interaction_3,
          c.interaction_materials,
          c.next_action,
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
      if (f.customerType !== ANY && String(c.customer_type || "") !== f.customerType) return false;
      if (f.dataSource !== ANY && String(c.data_source || "") !== f.dataSource) return false;
      if (f.contactStatus !== ANY && String(c.contact_status || "") !== f.contactStatus) return false;
      if (f.referrer !== ANY && String(c.referrer || "") !== f.referrer) return false;
      if (f.owner !== ANY && ownerLabel(c) !== f.owner) return false;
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
    return '<span class="mk-acc-cell-text">' + esc(n) + "</span>";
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
      '<button type="button" class="mk-leads-inline-edit mk-acc-inline-edit" data-field="' +
      esc(field) +
      '" data-acc-id="' +
      esc(recordId) +
      '" title="Nhấn để sửa">' +
      display +
      "</button>"
    );
  }

  function beginInlineEdit(btn) {
    if (!btn || !btn.getAttribute) return;
    var field = btn.getAttribute("data-field");
    var scId = btn.getAttribute("data-acc-id");
    if (!field || !scId) return;
    var placeholder =
      field === "phone" ? "SĐT" : field === "business_note" ? "Địa chỉ / note" : "";
    var current = btn.textContent.trim();
    if (current === "—" || (placeholder && current === placeholder)) current = "";
    var input = document.createElement(field === "business_note" ? "textarea" : "input");
    if (field !== "business_note") {
      input.type = field === "phone" ? "tel" : "text";
    } else {
      input.rows = 2;
    }
    input.className = "mk-leads-inline-input mk-acc-inline-input";
    input.value = current;
    if (placeholder) input.setAttribute("placeholder", placeholder);
    input.setAttribute("data-field", field);
    input.setAttribute("data-acc-id", scId);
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
  }

  function commitInlineEdit(input) {
    if (!input || !input.getAttribute) return;
    var field = input.getAttribute("data-field");
    var scId = input.getAttribute("data-acc-id");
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
    input.disabled = true;
    store
      .updateFields(scId, patch)
      .then(function () {
        renderTable();
      })
      .catch(function (err) {
        console.error("SC inline save failed", err);
        window.alert(
          (err && err.message) || "Không lưu được " + (field === "phone" ? "SĐT" : "ghi chú") + "."
        );
        renderTable();
      });
  }

  function pillClassFor(kind, value) {
    var v = String(value || "").toLowerCase();
    if (kind === "franchise_status") {
      if (v.indexOf("quan tâm") >= 0 || v.indexOf("tham khảo") >= 0) return "mk-acc-pill mk-acc-pill--pink";
      if (v.indexOf("tài chính") >= 0) return "mk-acc-pill mk-acc-pill--slate";
      if (v.indexOf("ký quỹ") >= 0 || v.indexOf("ki quỹ") >= 0) return "mk-acc-pill mk-acc-pill--red";
      if (v.indexOf("dừng") >= 0 || v.indexOf("ngưng") >= 0) return "mk-acc-pill mk-acc-pill--black";
      if (v.indexOf("chăm sóc") >= 0) return "mk-acc-pill mk-acc-pill--green";
      return "mk-acc-pill mk-acc-pill--slate";
    }
    if (kind === "customer_type") {
      if (v.indexOf("công ty") >= 0 || v.indexOf("cong ty") >= 0) return "mk-acc-pill mk-acc-pill--green";
      if (v.indexOf("cá nhân") >= 0 || v.indexOf("ca nhan") >= 0) return "mk-acc-pill mk-acc-pill--pink";
      return "mk-acc-pill mk-acc-pill--slate";
    }
    if (kind === "data_source") {
      if (v.indexOf("giới thiệu") >= 0 || v.indexOf("gioi thieu") >= 0 || v.indexOf("affiliate") >= 0) {
        return "mk-acc-pill mk-acc-pill--green";
      }
      return "mk-acc-pill mk-acc-pill--slate";
    }
    if (kind === "contact_status") {
      if (v.indexOf("chưa") >= 0) return "mk-acc-pill mk-acc-pill--red";
      if (v.indexOf("đã") >= 0 || v.indexOf("tư vấn") >= 0) return "mk-acc-pill mk-acc-pill--green";
      return "mk-acc-pill mk-acc-pill--slate";
    }
    return "mk-acc-pill";
  }

  function pillCell(kind, raw) {
    var v = String(raw || "").trim();
    if (!v) {
      return '<span class="mk-leads-muted">—</span>';
    }
    return '<span class="' + pillClassFor(kind, v) + '">' + esc(v) + "</span>";
  }

  function catalogSelectCell(field, raw, recordId) {
    var current = String(raw || "").trim();
    var optsHtml = window.MkSalesFieldCatalog
      ? window.MkSalesFieldCatalog.optionsHtml(field, current, [])
      : '<option value="">—</option>' +
        (current
          ? '<option value="' + esc(current) + '" selected>' + esc(current) + "</option>"
          : "");
    return (
      '<select class="mk-leads-region-select mk-acc-catalog-select" data-field="' +
      esc(field) +
      '" data-id="' +
      esc(String(recordId || "")) +
      '" data-prev="' +
      esc(current) +
      '" title="' +
      esc(field) +
      '">' +
      optsHtml +
      "</select>"
    );
  }

  function commitCatalogFieldChange(select) {
    if (!select || !store) return;
    var field = select.getAttribute("data-field");
    var recordId = select.getAttribute("data-id");
    if (!field || !recordId) return;
    function saveVal(val) {
      select.disabled = true;
      var patch = {};
      patch[field] = val || "";
      var p =
        store.updateFields
          ? store.updateFields(recordId, patch)
          : Promise.reject(new Error("no updateFields"));
      p.then(function () {
        renderTable();
      }).catch(function () {
        window.alert("Không lưu được " + field + ".");
        renderTable();
      });
    }
    if (window.MkSalesFieldCatalog) {
      window.MkSalesFieldCatalog
        .handleMetaChange(select, field, {
          addTitle: "Thêm giá trị",
          addMessage: "Nhập giá trị mới cho trường",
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

  function interactionNoteCell(field, value, recordId) {
    var cur = String(value || "").trim();
    var isMaterials = field === "interaction_materials";
    var cls = "mk-acc-ix-note" + (isMaterials ? " mk-acc-ix-note--lg" : "");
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
      if (c && c.last_touch) {
        return dateCell(c.last_touch);
      }
      return '<span class="mk-leads-muted">Chưa có cuộc gọi</span>';
    }
    return (
      '<div class="mk-leads-call-log mk-acc-call-log">' +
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
      module: "Accounts",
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
      var c = (res && res.account) || {};
      if (store && typeof store.patchAccount === "function") {
        var patch = {};
        patch[field] = c[field] != null ? c[field] : value;
        store.patchAccount(String(recordId), patch);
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
    if (c.rule_alert_days != null && Number(c.rule_alert_days) > 0) {
      if (overdue) {
        alertLabel = pick("Quá hạn " + days + " ngày", "Overdue " + days + "d");
      } else if (days != null) {
        alertLabel = pick("Còn " + days + " ngày", days + "d left");
      } else {
        alertLabel = pick("Cảnh báo " + c.rule_alert_days + " ngày", "Alert " + c.rule_alert_days + "d");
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
      '<div class="mk-leads-next-cell" data-acc-id="' +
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
    var withCode = rows.filter(function (c) {
      return !!c.account_no;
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
        label: pick("Tổng chủ quán", "Total store owners"),
        value: rows.length,
        icon: "users",
        tone: "blue",
      },
      {
        key: "code",
        label: pick("Có mã Tuibao", "Has Tuibao code"),
        value: withCode,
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
    var host = $("mk-acc-kpi");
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
    var host = $("mk-acc-segments");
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
    host.innerHTML = html;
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
    var host = $("mk-acc-filters-panel");
    if (!host) return;
    var rows = getAccounts();
    var statusVals = [];
    var customerTypeVals = [];
    var sourceVals = [];
    var contactVals = [];
    var referrers = [];
    var owners = [];
    var tagVals = [];
    rows.forEach(function (c) {
      if (c.franchise_status) statusVals.push(c.franchise_status);
      if (c.customer_type) customerTypeVals.push(c.customer_type);
      if (c.data_source) sourceVals.push(c.data_source);
      if (c.contact_status) contactVals.push(c.contact_status);
      if (c.referrer) referrers.push(c.referrer);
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
    host.innerHTML =
      '<div class="mk-leads-filters-grid">' +
      fieldSelect(
        pick("Loại khách", "Customer type"),
        "customerType",
        mergePickOptions(CUSTOMER_TYPE_OPTS, customerTypeVals).map(function (v) {
          return [v, v];
        })
      ) +
      fieldSelect(
        t("LBL_MK_SC_FRANCHISE_STATUS", "Trạng thái NQ"),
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
        t("LBL_MK_SC_CONTACT_STATUS", "Liên hệ"),
        "contactStatus",
        mergePickOptions(CONTACT_STATUS_OPTS, contactVals).map(function (v) {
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
    document.querySelectorAll("#mk-acc-filters-panel [data-fkey]").forEach(function (el) {
      var key = el.getAttribute("data-fkey");
      if (key && f[key] != null) {
        if (el.type === "checkbox") el.checked = !!f[key];
        else el.value = f[key];
      }
    });
    var reset = $("mk-acc-reset");
    if (reset) {
      var dirty =
        f.search ||
        f.franchiseStatus !== ANY ||
        f.customerType !== ANY ||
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
    var pop = $("mk-acc-tag-popover");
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
    pop.id = "mk-acc-tag-popover";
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
    var all = getAccounts();
    var rows = sortRows(filterRows(all));
    var totalPages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    if (state.page > totalPages) state.page = 1;
    var start = (state.page - 1) * PAGE_SIZE;
    var pageRows = rows.slice(start, start + PAGE_SIZE);
    var tbody = $("mk-acc-tbody");
    if (!tbody) return;

    if (!pageRows.length) {
      var emptyMsg = pick("Không có chủ quán để hiển thị", "No store owners to display");
      var apiErr =
        store && typeof store.getLastError === "function" ? store.getLastError() : null;
      var meta = store && typeof store.getMeta === "function" ? store.getMeta() : null;
      if (!all.length && apiErr) {
        emptyMsg += " (API: " + apiErr + ")";
      } else if (!all.length && meta && meta.note) {
        emptyMsg += " — " + meta.note;
      } else if (!all.length && meta && meta.query_errors && meta.query_errors.length) {
        var qe = meta.query_errors[0] || {};
        var qeText = String(qe.error || qe.message || "").trim();
        emptyMsg +=
          " (" +
          (qeText && qeText !== "query_failed"
            ? qeText
            : pick("Không đọc được danh sách chủ quán.", "Could not read store-owner list.")) +
          ")";
      }
      tbody.innerHTML =
        '<tr><td colspan="' +
        COL_COUNT +
        '" class="mk-leads-empty"><div class="mk-leads-empty__inner">' +
        esc(emptyMsg) +
        "</div></td></tr>";
    } else {
      tbody.innerHTML = pageRows
        .map(function (c) {
          var crmId = c.crmid != null && c.crmid !== "" ? String(c.crmid) : String(c.id || "");
          var checked = state.selected[c.id] ? " checked" : "";
          var rowId = crmId || String(c.id || "");
          return (
            '<tr class="mk-leads-row mk-acc-row' +
            (state.selected[c.id] ? " mk-leads-row--selected" : "") +
            '" data-id="' +
            esc(c.id) +
            '"' +
            (crmId && /^\d+$/.test(crmId) ? ' data-crmid="' + esc(crmId) + '"' : "") +
            ">" +
            '<td class="mk-leads-td mk-leads-td--check"><label class="mk-leads-check">' +
            '<input type="checkbox" class="mk-leads-check__input mk-acc-row-check" data-id="' +
            esc(c.id) +
            '"' +
            checked +
            " />" +
            '<span class="mk-leads-check__ui" aria-hidden="true"></span></label></td>' +
            '<td class="mk-leads-td">' +
            dateOnlyCell(c.received_date || c.createdtime) +
            "</td>" +
            '<td class="mk-leads-td mk-leads-td--lead"><span class="mk-leads-lead-cell mk-acc-name-cell">' +
            '<span class="mk-leads-lead-text"><a class="mk-leads-name" href="' +
            detailUrl(c.crmid || c.id) +
            '">' +
            esc(c.name) +
            "</a>" +
            (c.account_no
              ? '<div class="mk-leads-sub"><code class="mk-acc-aff-code">' + esc(c.account_no) + "</code></div>"
              : "") +
            "</span></span></td>" +
            '<td class="mk-leads-td mk-leads-td--phone">' +
            editableCellHtml("phone", c.phone, rowId, "SĐT") +
            "</td>" +
            '<td class="mk-leads-td" data-col="notes">' +
            (window.MkNotesFollowUp
              ? window.MkNotesFollowUp.cellHtml(c, { notesField: "business_note" })
              : editableCellHtml("business_note", c.business_note || c.address || "", rowId, "Địa chỉ / note")) +
            "</td>" +
            '<td class="mk-leads-td">' +
            catalogSelectCell("customer_type", c.customer_type, rowId) +
            "</td>" +
            '<td class="mk-leads-td">' +
            catalogSelectCell("data_source", c.data_source, rowId) +
            "</td>" +
            '<td class="mk-leads-td">' +
            textCell(c.referrer) +
            "</td>" +
            '<td class="mk-leads-td">' +
            catalogSelectCell("contact_status", c.contact_status, rowId) +
            "</td>" +
            '<td class="mk-leads-td">' +
            '<button type="button" class="mk-leads-tags-edit" data-acc-id="' +
            esc(c.id) +
            '">' +
            stackedTags(c.tags) +
            "</button></td>" +
            '<td class="mk-leads-td mk-acc-td--recent-touch" data-col="recent_touch">' +
            lastTouchCallCell(c) +
            "</td>" +
            '<td class="mk-leads-td mk-acc-td--next">' +
            nextActionCell(c) +
            "</td>" +
            rowActionsHtml(c) +
            "</tr>"
          );
        })
        .join("");
    }

    var summary = $("mk-acc-filter-summary");
    if (summary) {
      summary.textContent =
        rows.length + " / " + all.length + " " + pick("chủ quán", "store owners");
    }
    renderPagination(rows.length, totalPages);

    var checkAll = $("mk-acc-check-all");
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

  function selectedCount() {
    return Object.keys(state.selected).length;
  }

  function selectedRows() {
    return getAccounts().filter(function (c) {
      return !!state.selected[c.id];
    });
  }

  function clearSelection() {
    state.selected = {};
    renderTable();
  }

  function renderBulkBar() {
    var bar = $("mk-acc-bulk");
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
      "NgayTiepNhan,HoTen,SDT,DiaChiKinhDoanh,LoaiKhach,NguonData,NguoiGioiThieu,LienHe,TuongTacGanDay,HanhDongTiepTheo",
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
          c.customer_type || "",
          c.data_source || "",
          c.referrer || "",
          c.contact_status || "",
          lastTouchCallText(c),
          c.next_action || "",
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
    var host = $("mk-acc-pagination");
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
    var rows = getAccounts();
    renderKpi(rows);
    renderSegments();
    renderFiltersPanel();
    renderTable();
    document.documentElement.classList.add("mk-acc-list-ready");
  }

  function ensureScLastTouchModal() {
    var existing = document.getElementById("mk-acc-lt-modal");
    if (existing) return existing;
    var wrap = document.createElement("div");
    wrap.id = "mk-acc-lt-modal";
    wrap.className = "mk-lead-lt-modal mk-leads-lt-modal mk-acc-lt-modal";
    wrap.hidden = true;
    wrap.setAttribute("aria-hidden", "true");
    wrap.innerHTML =
      '<div class="mk-lead-lt-modal__backdrop" data-mk-acc-lt-close="1"></div>' +
      '<div class="mk-lead-lt-modal__dialog mk-acc-lt-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mk-acc-lt-title">' +
      '<div class="mk-lead-lt-modal__head">' +
      '<h3 id="mk-acc-lt-title">Ghi Last Touch — Call</h3>' +
      '<button type="button" class="mk-lead-lt-modal__x" data-mk-acc-lt-close="1" aria-label="Đóng">&times;</button>' +
      "</div>" +
      '<div class="mk-lead-lt-modal__body">' +
      '<p class="mk-lead-lt-modal__meta" id="mk-acc-lt-meta"></p>' +
      '<label class="mk-lead-lt-modal__label" for="mk-acc-lt-result">Kết quả cuộc gọi</label>' +
      '<select id="mk-acc-lt-result" class="mk-lead-lt-modal__select" autocomplete="off">' +
      '<option value="Không nghe máy">Không nghe máy</option>' +
      '<option value="Nghe máy">Nghe máy</option>' +
      "</select>" +
      '<label class="mk-lead-lt-modal__label" for="mk-acc-lt-note">Ghi chú</label>' +
      '<textarea id="mk-acc-lt-note" class="mk-lead-lt-modal__note inputElement" rows="6" placeholder="Ví dụ: Khách quan tâm mặt bằng / cần tư vấn thêm"></textarea>' +
      '<p class="mk-lead-lt-modal__tip">Chọn <strong>Nghe máy</strong> → Liên hệ = Đã gửi tư vấn (không sang Opp). Ghi chú hiện ở <strong>Tương tác gần đây</strong> (Last Touch Call). <strong>Không nghe máy</strong> → nhắc sau khoảng 5 giờ.</p>' +
      "</div>" +
      '<div class="mk-lead-lt-modal__foot">' +
      '<button type="button" class="btn btn-default" data-mk-acc-lt-close="1">Hủy</button>' +
      '<button type="button" class="btn btn-success" id="mk-acc-lt-save">Lưu cuộc gọi</button>' +
      "</div></div>";
    document.body.appendChild(wrap);
    wrap.addEventListener("click", function (e) {
      var t = e.target;
      if (t && t.getAttribute && t.getAttribute("data-mk-acc-lt-close") === "1") {
        e.preventDefault();
        closeScLastTouchModal();
      }
    });
    var saveBtn = document.getElementById("mk-acc-lt-save");
    if (saveBtn) {
      saveBtn.addEventListener("click", function (e) {
        e.preventDefault();
        submitScLastTouchCall();
      });
    }
    return wrap;
  }

  function closeScLastTouchModal() {
    var modal = document.getElementById("mk-acc-lt-modal");
    if (!modal) return;
    modal.hidden = true;
    modal.setAttribute("aria-hidden", "true");
    modal._mkScId = "";
    modal._mkCallBtn = null;
  }

  function openScLastTouchModal(btn) {
    var panel = btn && btn.closest ? btn.closest(".mk-so-inline-detail") : null;
    var host = panel ? panel.querySelector('[data-role="last-touch"]') : null;
    var recordId = String(
      (btn && btn.getAttribute("data-record-id")) ||
        (host && host.getAttribute("data-record-id")) ||
        (panel && panel.getAttribute("data-record-id")) ||
        ""
    );
    if (!recordId) return;
    if (
      (btn && (btn.disabled || btn.classList.contains("is-locked"))) ||
      (host && host.getAttribute("data-lt-locked") === "1")
    ) {
      window.alert(
        (btn && btn.getAttribute("data-lt-hint")) ||
          (host && host.getAttribute("data-lt-hint")) ||
          "Không thể ghi thêm cuộc gọi Last Touch."
      );
      return;
    }
    var modal = ensureScLastTouchModal();
    var nextN =
      parseInt(
        (btn && btn.getAttribute("data-lt-next")) ||
          (host && host.getAttribute("data-lt-next")) ||
          "1",
        10
      ) || 1;
    var reminder = String(
      (btn && btn.getAttribute("data-lt-reminder")) ||
        (host && host.getAttribute("data-lt-reminder")) ||
        ""
    ).trim();
    var meta = document.getElementById("mk-acc-lt-meta");
    if (meta) {
      meta.textContent =
        "Ghi nhận Call #" +
        nextN +
        (reminder ? " · Nhắc lần trước: " + reminder : "") +
        ". Khoảng 5 giờ giữa các lần gọi (chuông Thông báo).";
    }
    var resultEl = document.getElementById("mk-acc-lt-result");
    var noteEl = document.getElementById("mk-acc-lt-note");
    if (resultEl) resultEl.value = "Không nghe máy";
    if (noteEl) noteEl.value = "";
    modal._mkScId = recordId;
    modal._mkCallBtn = btn;
    modal.hidden = false;
    modal.setAttribute("aria-hidden", "false");
  }

  function applyScLastTouchToPanel(panel, lt) {
    if (!panel || !lt) return;
    var host = panel.querySelector('[data-role="last-touch"]');
    if (!host) return;
    var canAdd = lt.can_add !== false;
    var nextN = lt.next_n || 1;
    var count = typeof lt.count === "number" ? lt.count : (lt.calls || []).length;
    var max = lt.max_calls || 3;
    var hint = lt.hint || "Call #1 → 5 giờ → #2 → #3. Không nghe máy: nhắc sau 5 giờ. Nghe máy → dừng chuỗi gọi.";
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

  function submitScLastTouchCall() {
    var modal = document.getElementById("mk-acc-lt-modal");
    var recordId = modal && modal._mkScId;
    if (!recordId) return;
    var resultEl = document.getElementById("mk-acc-lt-result");
    var noteEl = document.getElementById("mk-acc-lt-note");
    var saveBtn = document.getElementById("mk-acc-lt-save");
    var result = resultEl ? String(resultEl.value || "").trim() : "";
    var note = noteEl ? String(noteEl.value || "").trim() : "";
    if (!result) {
      window.alert("Vui lòng chọn kết quả cuộc gọi.");
      return;
    }
    if (saveBtn) saveBtn.disabled = true;
    if (window.app && app.helper && app.helper.showProgress) {
      app.helper.showProgress();
    }
    var postData = {
      module: "Accounts",
      action: "ModernApi",
      mode: "last_touch_call_log",
      id: recordId,
      record: recordId,
      call_result: result,
      note: note,
    };
    function done(err, res) {
      if (saveBtn) saveBtn.disabled = false;
      if (window.app && app.helper && app.helper.hideProgress) {
        app.helper.hideProgress();
      }
      if (err || !res || res.success === false) {
        var msg =
          (err && err.message) ||
          (res && (res.error || res.message)) ||
          "Không ghi được cuộc gọi Last Touch.";
        if (window.app && app.helper && app.helper.showErrorNotification) {
          app.helper.showErrorNotification({ message: String(msg) });
        } else {
          window.alert(String(msg));
        }
        return;
      }
      var lt = res.lastTouchCalls || res;
      if (store && typeof store.patchAccount === "function") {
        var patch = { lastTouchCalls: lt };
        if (res.account) {
          patch.contact_status = res.account.contact_status || "";
          patch.last_touch = res.account.last_touch || "";
          patch.interaction_materials = res.account.interaction_materials;
          if (Array.isArray(res.account.tags)) patch.tags = res.account.tags.slice();
        }
        if (Array.isArray(res.tags)) patch.tags = res.tags.slice();
        store.patchAccount(String(recordId), patch);
      }
      var panel = document.querySelector(
        '.mk-so-inline-detail[data-record-id="' + recordId + '"]'
      );
      applyScLastTouchToPanel(panel, lt);
      if (panel && res.account) {
        var c = res.account;
        function patchField(name, val) {
          var field = panel.querySelector(
            '.mk-so-inline-detail__field[data-field-name="' + name + '"]'
          );
          if (!field) return;
          var view = field.querySelector(".mk-so-inline-detail__field-view");
          if (view) view.textContent = val || "—";
          var input = field.querySelector('[name="' + name + '"]');
          if (input) input.value = val || "";
        }
        patchField("contact_status", c.contact_status);
      }
      closeScLastTouchModal();
      renderTable();
      if (window.app && app.helper && app.helper.showSuccessNotification) {
        app.helper.showSuccessNotification({
          message: (res.logged && res.logged.label) || "Đã ghi Last Touch Call.",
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
        var rows = getAccounts();
        for (var i = 0; i < rows.length; i++) {
          if (String(rows[i].id) === String(id) || String(rows[i].crmid) === String(id)) {
            return rows[i];
          }
        }
        return null;
      },
      function (rec, patch) {
        if (!rec || !patch) return;
        if (patch.business_note != null) rec.business_note = patch.business_note;
        if (patch.notes != null && patch.business_note == null) rec.business_note = patch.notes;
        if (patch.notes != null) rec.notes = patch.notes;
        if (patch.notes_follow_up_at != null) rec.notes_follow_up_at = patch.notes_follow_up_at;
        if (patch.notes_follow_up_label != null) rec.notes_follow_up_label = patch.notes_follow_up_label;
        rec.notes_follow_up_overdue = !!patch.notes_follow_up_overdue;
        rec.notes_follow_up_due_soon = !!patch.notes_follow_up_due_soon;
        if (store && store.patchAccount) {
          store.patchAccount(rec.id || rec.crmid, {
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
    window.MkNotesFollowUp.enrich("Accounts", getAccounts()).then(function () {
      renderTable();
    }, function () {});
  }

  function bindEvents() {
    bindNotesFollowUp();
    var search = $("mk-acc-search");
    if (search) {
      search.addEventListener("input", function () {
        state.filters.search = search.value;
        state.page = 1;
        renderTable();
        renderKpi(filterRows(getAccounts()));
      });
    }

    var toggle = $("mk-acc-filters-toggle");
    if (toggle) {
      toggle.addEventListener("click", function () {
        state.filtersOpen = !state.filtersOpen;
        toggle.setAttribute("aria-expanded", state.filtersOpen ? "true" : "false");
        var panel = $("mk-acc-filters-panel");
        if (panel) panel.hidden = !state.filtersOpen;
      });
    }

    document.addEventListener("mk-acc-inline-saved", function (e) {
      var detail = (e && e.detail) || {};
      var c = detail.contract || {};
      var id = String(detail.id || c.id || "");
      if (!id || !store || typeof store.patchAccount !== "function") return;
      var patch = {
        franchise_status: c.franchise_status || "",
        customer_type: c.customer_type || "",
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
        next_action: c.next_action || "",
        lastTouchCalls: c.lastTouchCalls || detail.lastTouchCalls || undefined,
      };
      if (c.affiliate_code != null) {
        patch.affiliate_code = c.affiliate_code;
      }
      if (c.affiliate_visible != null && c.affiliate_visible !== "") {
        patch.affiliate_visible = Number(c.affiliate_visible);
      }
      store.patchAccount(id, patch);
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
      if (el.classList && el.classList.contains("mk-acc-ix-note")) {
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
      if (el.classList && el.classList.contains("mk-acc-ix-select")) {
        e.stopPropagation();
        var ridSel = el.getAttribute("data-id");
        var fieldSel = el.getAttribute("data-field");
        if (ridSel && fieldSel) {
          saveInteractionField(ridSel, fieldSel, el.value || "");
        }
        return;
      }
      if (el.classList && el.classList.contains("mk-acc-catalog-select")) {
        e.stopPropagation();
        commitCatalogFieldChange(el);
        return;
      }
      if (el.classList && el.classList.contains("mk-acc-row-check")) {
        var id = el.getAttribute("data-id");
        if (el.checked) state.selected[id] = true;
        else delete state.selected[id];
        renderTable();
        return;
      }
      if (el.id === "mk-acc-check-all") {
        var pageRows = sortRows(filterRows(getAccounts())).slice(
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
      if (!el.getAttribute || !el.closest("#mk-acc-filters-panel")) return;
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
      var sortTh = e.target.closest && e.target.closest("#mk-acc-table th[data-sort]");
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

      var tagsBtn = e.target.closest && e.target.closest(".mk-leads-tags-edit[data-acc-id]");
      if (tagsBtn) {
        e.preventDefault();
        e.stopPropagation();
        var cid = tagsBtn.getAttribute("data-acc-id");
        var contract = getAccounts().find(function (c) {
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
        var row = getAccounts().find(function (c) {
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

      var editBtn = e.target.closest && e.target.closest(".mk-acc-inline-edit");
      if (editBtn) {
        e.preventDefault();
        e.stopPropagation();
        beginInlineEdit(editBtn);
        return;
      }

      if (!e.target.closest || !e.target.closest("#mk-acc-tag-popover")) {
        closeTagPopover();
      }

      var bulkBtn = e.target.closest && e.target.closest("#mk-acc-bulk [data-bulk]");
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
        if (window.MkListExport && typeof window.MkListExport.chooseExportMode === "function") {
          window.MkListExport.chooseExportMode(
            {
              hasSelected: rows.length > 0,
              selectedLabel: "Xuất " + rows.length + " dòng đang tick",
              allLabel: "Xuất tất cả danh sách đang lọc",
            },
            function (mode) {
              if (mode === "all") {
                exportCsv(getAccounts());
              } else {
                exportCsv(rows);
              }
            }
          );
          return;
        }
        exportCsv(rows);
        return;
      }
      if (action === "delete") {
        if (!store || !store.remove) return;
        var delAcc = function () {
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
            if (ok) delAcc();
          });
          return;
        }
        if (!window.confirm("Xóa " + rows.length + " khách chuyển nhượng đã chọn?")) return;
        delAcc();
      }
    });

    var segHost = $("mk-acc-segments");
    if (segHost) {
      segHost.addEventListener("click", function (e) {
        var btn = e.target.closest("[data-seg]");
        if (!btn) return;
        applySegment(btn.getAttribute("data-seg"));
      });
    }

    var pag = $("mk-acc-pagination");
    if (pag) {
      pag.addEventListener("click", function (e) {
        var btn = e.target.closest("[data-page]");
        if (!btn || btn.disabled) return;
        if (btn.getAttribute("data-page") === "prev") state.page--;
        else state.page++;
        renderTable();
      });
      pag.addEventListener("change", function (e) {
        var sel = e.target && e.target.classList && e.target.classList.contains("mk-page-size__select")
          ? e.target
          : null;
        if (!sel) return;
        PAGE_SIZE =
          window.MkListPageSize && MkListPageSize.set
            ? MkListPageSize.set("Accounts", sel.value)
            : parseInt(sel.value, 10) || 20;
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
          e.target.classList.contains("mk-acc-inline-input")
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
        !e.target.classList.contains("mk-acc-inline-input")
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

    var reset = $("mk-acc-reset");
    if (reset) {
      reset.addEventListener("click", function () {
        state.filters = Object.assign({}, EMPTY);
        state.activeSegment = null;
        state.page = 1;
        if (search) search.value = "";
        renderAll();
      });
    }

    if ($("mk-acc-import-ic")) $("mk-acc-import-ic").innerHTML = ic("import");
    var importBtn = $("mk-acc-import-btn");
    var importFile = $("mk-acc-import-file");
    var onImportDone = function () {
      /* Clear segment/filters so imported rows are visible immediately. */
      state.filters = Object.assign({}, EMPTY);
      state.activeSegment = null;
      state.page = 1;
      state.selected = {};
      var searchEl = $("mk-acc-search");
      if (searchEl) searchEl.value = "";
      var reload = store && (store.refresh || store.bootstrap);
      if (reload) {
        Promise.resolve(reload.call(store))
          .then(function () {
            renderAll();
          })
          .catch(function () {
            window.location.reload();
          });
      } else {
        window.location.reload();
      }
    };
    if (window.MkQuickImport && typeof window.MkQuickImport.bind === "function") {
      window.MkQuickImport.bind({
        buttonId: "mk-acc-import-btn",
        fileInputId: "mk-acc-import-file",
        module: "Accounts",
        confirmMessage:
          "Import danh sách chủ quán từ Excel:\n" +
          "File Túi Bao (.xlsx) sẽ tạo chủ quán và giữ mã TUIBAO_.\n\nTiếp tục?",
        onDone: onImportDone,
      });
    } else if (importBtn && importFile && importBtn.getAttribute("data-mk-quick-bound") !== "1") {
      /* Fallback if MkQuickImport failed to load — still open native file picker. */
      importBtn.setAttribute("data-mk-quick-bound", "1");
      importBtn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        importFile.value = "";
        importFile.click();
      });
      importFile.addEventListener("change", function () {
        if (!(importFile.files && importFile.files[0])) return;
        window.alert(
          "Thiếu MkQuickImport — hãy hard-refresh trang (Ctrl/Cmd+Shift+R) rồi thử Import lại."
        );
        importFile.value = "";
      });
    }
    if ($("mk-acc-create-ic")) $("mk-acc-create-ic").innerHTML = ic("plus");
    if ($("mk-acc-search-ic")) $("mk-acc-search-ic").innerHTML = ic("search");
    if ($("mk-acc-segments-icon")) $("mk-acc-segments-icon").innerHTML = ic("filter");
    if ($("mk-acc-filters-ic")) $("mk-acc-filters-ic").innerHTML = ic("filter");
  }

  function setListReady() {
    document.documentElement.classList.add("mk-sales-list-ready", "mk-acc-ui-ready");
    if (window.MkSalesListShared && typeof window.MkSalesListShared.revealSalesListUi === "function") {
      window.MkSalesListShared.revealSalesListUi();
    }
  }

  function init() {
    // Bind Import / icons first — catalog load must never block list interactivity.
    if (!document.querySelector(".mk-acc-page--lovable")) return;
    bindEvents();

    if (window.MkSalesFieldCatalog && window.MkSalesFieldCatalog.ensureLoaded) {
      try {
        var catP = window.MkSalesFieldCatalog.ensureLoaded();
        // Prefer two-arg then (jQuery 1.x safe); .catch may be missing without polyfill.
        if (catP && typeof catP.then === "function") {
          catP.then(
            function () {
              renderTable();
            },
            function () {
              /* keep static picklists */
            }
          );
        }
      } catch (eCat) {
        /* ignore catalog errors */
      }
    }

    var boot = store && store.bootstrap ? store.bootstrap() : Promise.resolve([]);
    boot
      .then(
        function () {
          renderAll();
          enrichNotesFollowUp();
        },
        function () {
          renderAll();
        }
      )
      .then(function () {
        setListReady();
      });
    // Reveal shell even if bootstrap hangs (anti-FOUC otherwise stays blank).
    setTimeout(setListReady, 800);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
