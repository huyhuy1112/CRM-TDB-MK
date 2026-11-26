/* Khách hàng — Check-in SĐT (điểm danh lớp offline)
 *
 * Cùng bộ lớp học với Cơ hội (Potentials):
 *  - Hiển thị TẤT CẢ SĐT đã điểm danh, kể cả dòng chưa khớp hồ sơ Offline.
 *  - Dòng chưa khớp → badge "Chưa khớp hồ sơ" + nút "Tìm trong Khách hàng"
 *    để sales tra hồ sơ rồi tự điền lớp ở cột "Lớp Offline".
 *  - Không tự tạo lead Online GD 1.2.
 */
(function () {
  var store = null;
  var classState = {
    slots: [],
    activeKey: "",
    pendingDeactivate: 0,
    historyOpen: false,
  };
  var pollTimer = null;

  function esc(v) {
    return String(v == null ? "" : v).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  function notify(msg, isErr) {
    var text = String(msg == null ? "" : msg);
    if (!text) return;
    // Ưu tiên toast chuẩn của CRM (do ContactsMkList expose).
    try {
      if (typeof window.MkContactsNotify === "function") {
        window.MkContactsNotify(isErr ? "error" : "success", text);
        return;
      }
      if (typeof window.mkNotify === "function") {
        window.mkNotify(text, isErr);
        return;
      }
    } catch (e) {}
    // Fallback: dùng helper của Vtiger nếu có.
    try {
      var helper =
        (window.app && window.app.helper) ||
        (typeof app !== "undefined" && app.helper) ||
        null;
      if (helper) {
        if (isErr && typeof helper.showErrorNotification === "function") {
          helper.showErrorNotification({ message: text });
          return;
        }
        if (!isErr && typeof helper.showSuccessNotification === "function") {
          helper.showSuccessNotification({ message: text });
          return;
        }
      }
    } catch (e2) {}
    if (isErr) console.error("[Check-in lớp] " + text);
    else console.log("[Check-in lớp] " + text);
  }

  function formatTime(raw) {
    if (!raw) return "";
    var s = String(raw).replace("T", " ");
    return s.length >= 16 ? s.slice(0, 16) : s;
  }

  function slotByKey(key) {
    for (var i = 0; i < classState.slots.length; i++) {
      if (classState.slots[i].key === key) return classState.slots[i];
    }
    return null;
  }

  /* ————————————————————————————————————
   * Render
   * ———————————————————————————————————— */

  function renderTabs(host) {
    var wrap = host.querySelector("[data-class-tabs]");
    if (!wrap) return;
    var named = classState.slots.filter(function (s) {
      return s.name && s.url;
    });
    if (!named.length) {
      wrap.innerHTML =
        '<div class="mk-opps-desk__empty"><strong>Chưa có lớp nào</strong>' +
        "<span>Thiết lập link QR điểm danh tại Cài đặt → Tích hợp hệ thống → Zalo OA.</span></div>";
      return;
    }
    wrap.innerHTML =
      '<div class="mk-opps-desk__classstrip" role="tablist">' +
      named
        .map(function (s) {
          var isActive = s.key === classState.activeKey;
          var dot = s.is_active === 1 ? '<span class="mk-opps-desk__cdot is-on"></span>' : '<span class="mk-opps-desk__cdot"></span>';
          var warn = s.need_deactivate === 1 ? '<span class="mk-opps-desk__cwarn" title="Quá 3 giờ — nên huỷ kích hoạt">!</span>' : "";
          return (
            '<button type="button" role="tab" class="mk-opps-desk__ctab' +
            (isActive ? " is-active" : "") +
            '" data-class-tab="' +
            esc(s.key) +
            '">' +
            dot +
            '<span class="mk-opps-desk__ctab-name">' +
            esc(s.name) +
            "</span>" +
            warn +
            "</button>"
          );
        })
        .join("") +
      "</div>";
  }

  function renderHead(host) {
    var wrap = host.querySelector("[data-class-head]");
    if (!wrap) return;
    var slot = slotByKey(classState.activeKey);
    if (!slot) {
      wrap.innerHTML = "";
      return;
    }
    var isOn = slot.is_active === 1;
    var statusHtml = isOn
      ? '<span class="mk-opps-desk__pill mk-opps-desk__pill--on">● Đang hoạt động</span>' +
        '<span class="mk-opps-desk__meta">Kích hoạt ' +
        esc(formatTime(slot.activated_at)) +
        " · đã " +
        esc(String(slot.elapsed_hours || 0)) +
        " giờ</span>"
      : '<span class="mk-opps-desk__pill mk-opps-desk__pill--off">○ Chưa kích hoạt</span>' +
        '<span class="mk-opps-desk__meta">Lớp này hiện không mở — bấm "Kích hoạt lớp" để mở lại</span>';

    var action = isOn
      ? '<button type="button" class="mk-opps-desk__btn mk-opps-desk__btn--danger" data-class-deactivate="' +
        esc(slot.key) +
        '">Huỷ kích hoạt</button>'
      : '<button type="button" class="mk-opps-desk__btn mk-opps-desk__btn--primary" data-class-activate="' +
        esc(slot.key) +
        '">Kích hoạt lớp</button>';

    var link = slot.url
      ? '<a class="mk-opps-desk__link" href="' +
        esc(slot.url) +
        '" target="_blank" rel="noopener">Mở link QR</a>'
      : "";
    var ref = slot.ref_code ? '<span class="mk-opps-desk__ref">ref: ' + esc(slot.ref_code) + "</span>" : "";

    wrap.innerHTML =
      '<div class="mk-opps-desk__chead"><div>' +
      '<h4 class="mk-opps-desk__ctitle">' +
      esc(slot.name) +
      "</h4>" +
      '<div class="mk-opps-desk__cmeta">' +
      statusHtml +
      ref +
      "</div></div>" +
      '<div class="mk-opps-desk__cactions">' +
      link +
      action +
      "</div></div>";
  }

  function paintRows(rows) {
    if (!rows || !rows.length) {
      return '<p class="mk-opps-desk-empty">Chưa có SĐT nào điểm danh lớp này.</p>';
    }
    return (
      '<ul class="mk-opps-desk-feed">' +
      rows
        .map(function (r) {
          var phone = r.phone ? String(r.phone) : "—";
          var name = r.name || r.opp_name || "";
          var clsTag = r.class_name
            ? '<span class="mk-opps-desk-feed__cls">Offline_' + esc(r.class_name) + "</span>"
            : "";
          // Badge phân biệt theo kết quả đối chiếu hồ sơ:
          // matched = đã điểm danh, unmatched = chưa có hồ sơ Offline, ambiguous = trùng hồ sơ.
          var result = r.result || "";
          var badge = "";
          var itemCls = "mk-opps-desk-feed__item";
          if (result === "matched") {
            badge = '<span class="mk-opps-desk-feed__badge is-ok">Đã tham gia</span>';
            itemCls += " mk-opps-desk-feed__item--matched";
          } else if (result === "ambiguous") {
            badge = '<span class="mk-opps-desk-feed__badge is-warn">Trùng nhiều hồ sơ</span>';
            itemCls += " mk-opps-desk-feed__item--pending";
          } else if (result === "no_active_class") {
            badge = '<span class="mk-opps-desk-feed__badge is-muted">Chưa mở lớp</span>';
            itemCls += " mk-opps-desk-feed__item--pending";
          } else {
            badge = '<span class="mk-opps-desk-feed__badge is-warn">Chưa khớp hồ sơ</span>';
            itemCls += " mk-opps-desk-feed__item--pending";
          }
          // Nút hành động: mở hồ sơ Khách hàng nếu đã có; nếu chưa có thì
          // đưa SĐT vào ô tìm kiếm của danh sách Khách hàng để sales tra + điền lớp.
          var link = "";
          if (r.contact_id > 0) {
            link =
              '<a class="mk-opps-desk-feed__link" href="index.php?module=Contacts&view=Detail&record=' +
              esc(String(r.contact_id)) +
              '&app=SALES" target="_blank" rel="noopener">Mở Khách hàng</a>';
          } else {
            link =
              '<a class="mk-opps-desk-feed__link" href="#" data-mk-class-find="' +
              esc(phone) +
              '">Tìm trong Khách hàng</a>';
          }
          var msg = r.message ? String(r.message) : "";
          return (
            '<li class="' + itemCls + '">' +
            '<div class="mk-opps-desk-feed__top">' +
            '<strong class="mk-opps-desk-feed__phone">' +
            esc(phone) +
            "</strong>" +
            badge +
            '<span class="mk-opps-desk-feed__time">' +
            esc(formatTime(r.created_at)) +
            "</span></div>" +
            '<div class="mk-opps-desk-feed__msg">' +
            esc(name || "—") +
            clsTag +
            (msg ? ' · <span class="mk-opps-desk-feed__note">' + esc(msg) + "</span>" : "") +
            (link ? " · " + link : "") +
            "</div></li>"
          );
        })
        .join("") +
      "</ul>"
    );
  }

  function paintShell(host) {
    host.innerHTML =
      '<div class="mk-opps-desk mk-opps-desk--classes" role="dialog" aria-modal="true" aria-label="Điểm danh lớp">' +
      '<header class="mk-opps-desk__head">' +
      '<div class="mk-opps-desk__brand">' +
      '<span class="mk-opps-desk__pulse" aria-hidden="true"></span>' +
      "<div><p class=\"mk-opps-desk__eyebrow\">Offline · Điểm danh lớp</p><h3>Điểm danh lớp học</h3></div>" +
      "</div>" +
      '<div class="mk-opps-desk__head-actions">' +
      '<button type="button" class="mk-opps-desk__ghost-btn" data-mk-class-history="1">Lịch sử</button>' +
      '<button type="button" class="mk-opps-desk__close" data-mk-class-close aria-label="Đóng">×</button>' +
      "</div></header>" +
      '<div class="mk-opps-desk__classbar" data-class-tabs></div>' +
      '<div class="mk-opps-desk__classhead" data-class-head></div>' +
      '<div class="mk-opps-desk__grid">' +
      '<section class="mk-opps-desk__main">' +
      '<p class="mk-opps-desk__label">Số điện thoại đã tham gia lớp hôm nay</p>' +
      '<div class="mk-opps-desk__summary" data-class-summary></div>' +
      "</section>" +
      '<aside class="mk-opps-desk__side">' +
      '<div class="mk-opps-desk__side-head"><h4>Danh sách SĐT đã tham gia</h4>' +
      '<button type="button" class="mk-opps-desk__refresh" data-mk-class-refresh title="Làm mới">↻</button></div>' +
      '<div class="mk-opps-desk-feed-wrap" data-class-feed></div>' +
      "</aside></div>" +
      '<div class="mk-opps-desk__history" data-class-history hidden></div>' +
      "</div>";
  }

  /* ————————————————————————————————————
   * Data
   * ———————————————————————————————————— */

  function loadFeed() {
    var slot = slotByKey(classState.activeKey);
    var host = document.getElementById("mk-contacts-class-modal");
    if (!slot || !host || !store || !store.classSessionFeed) return Promise.resolve();
    return store
      .classSessionFeed(slot.key, "")
      .then(function (res) {
        var rows = (res && res.rows) || [];
        var feed = host.querySelector("[data-class-feed]");
        if (feed) feed.innerHTML = paintRows(rows);
        var sum = host.querySelector("[data-class-summary]");
        if (sum) {
          var matched = 0;
          var pending = 0;
          rows.forEach(function (r) {
            if (r && r.result === "matched") {
              matched++;
            } else {
              pending++;
            }
          });
          var stats =
            '<div class="mk-opps-desk__stat"><strong>' +
            esc(String(matched)) +
            "</strong><span>SĐT đã tham gia</span></div>";
          if (pending > 0) {
            stats +=
              '<div class="mk-opps-desk__stat mk-opps-desk__stat--warn"><strong>' +
              esc(String(pending)) +
              "</strong><span>Chưa khớp hồ sơ</span></div>";
          }
          sum.innerHTML = stats;
        }
      })
      .catch(function (err) {
        notify((err && err.message) || "Không tải được danh sách SĐT.", true);
      });
  }

  function refreshSlots(quiet) {
    var host = document.getElementById("mk-contacts-class-modal");
    if (!host || !store || !store.classSlots) return Promise.resolve();
    return store
      .classSlots()
      .then(function (res) {
        classState.slots = (res && res.slots) || [];
        classState.pendingDeactivate = Number(res && res.pending_deactivate) || 0;
        if (!slotByKey(classState.activeKey)) {
          var running = classState.slots.filter(function (s) {
            return s.is_active === 1;
          })[0];
          var named = classState.slots.filter(function (s) {
            return s.name && s.url;
          })[0];
          classState.activeKey = running ? running.key : named ? named.key : "";
        }
        renderTabs(host);
        renderHead(host);
        updateBadge();
        return loadFeed();
      })
      .catch(function (err) {
        if (quiet) return;
        notify((err && err.message) || "Không tải được danh sách lớp.", true);
      });
  }

  function updateBadge() {
    var badge = document.getElementById("mk-contacts-class-pending-badge");
    if (!badge) return;
    var n = Number(classState.pendingDeactivate) || 0;
    badge.textContent = n > 0 ? String(n) : "";
    badge.style.display = n > 0 ? "inline-flex" : "none";
  }

  function activateClass(key) {
    if (!store || !store.classSessionActivate) return;
    store
      .classSessionActivate(key)
      .then(function (res) {
        notify((res && res.message) || "Đã kích hoạt lớp.");
        classState.activeKey = key;
        refreshSlots(true);
      })
      .catch(function (err) {
        notify((err && err.message) || "Không kích hoạt được lớp.", true);
      });
  }

  function deactivateClass(key) {
    if (!store || !store.classSessionDeactivate) return;
    store
      .classSessionDeactivate(key)
      .then(function (res) {
        if (res && res.success === false) {
          notify(res.error || "Không huỷ được lớp.", true);
          refreshSlots(true);
          return;
        }
        notify((res && res.message) || "Đã huỷ kích hoạt lớp.");
        refreshSlots(true);
      })
      .catch(function (err) {
        notify((err && err.message) || "Không huỷ được lớp.", true);
        refreshSlots(true);
      });
  }

  /* ————————————————————————————————————
   * Lịch sử
   * ———————————————————————————————————— */

  function openHistory() {
    var host = document.getElementById("mk-contacts-class-modal");
    if (!host) return;
    var wrap = host.querySelector("[data-class-history]");
    if (!wrap) return;
    wrap.hidden = false;
    classState.historyOpen = true;
    wrap.innerHTML =
      '<div class="mk-opps-desk__history-inner">' +
      '<div class="mk-opps-desk__history-head"><h4>Lịch sử điểm danh các lớp</h4>' +
      '<button type="button" class="mk-opps-desk__close sm" data-class-history-close="1">×</button></div>' +
      '<div class="mk-opps-desk__history-body" data-class-history-body><p class="mk-opps-desk-empty">Đang tải…</p></div>' +
      "</div>";
    loadHistory();
  }

  function loadHistory() {
    var host = document.getElementById("mk-contacts-class-modal");
    var body = host ? host.querySelector("[data-class-history-body]") : null;
    if (!body || !store || !store.classSessionHistory) return;
    store
      .classSessionHistory("")
      .then(function (res) {
        var sessions = (res && res.sessions) || [];
        if (!sessions.length) {
          body.innerHTML = '<p class="mk-opps-desk-empty">Chưa có lịch sử điểm danh.</p>';
          return;
        }
        var slotNames = {};
        classState.slots.forEach(function (s) {
          slotNames[s.key] = s.name;
        });
        var html = "";
        sessions.forEach(function (s) {
          html +=
            '<div class="mk-opps-desk__hitem" data-class-hist="' +
            esc(s.slot_key) +
            "|" +
            esc(s.session_date) +
            '">' +
            '<span class="mk-opps-desk__hdate">' +
            esc(slotNames[s.slot_key] || s.class_name || s.slot_key) +
            "</span>" +
            '<span class="mk-opps-desk__hmeta">' +
            esc(s.session_date) +
            " · " +
            esc(formatTime(s.activated_at)) +
            "</span>" +
            '<span class="mk-opps-desk__hcount">' +
            esc(String(s.checkin_count)) +
            " SĐT</span>" +
            '<button type="button" class="mk-opps-desk__hopen" data-class-hist-open="1">Xem</button>' +
            "</div>";
        });
        body.innerHTML = html;
      })
      .catch(function () {
        body.innerHTML = '<p class="mk-opps-desk-empty">Không tải được lịch sử.</p>';
      });
  }

  function openHistorySession(slotKey, sessionDate) {
    var host = document.getElementById("mk-contacts-class-modal");
    var body = host ? host.querySelector("[data-class-history-body]") : null;
    if (!body || !store || !store.classSessionFeed) return;
    body.innerHTML = '<p class="mk-opps-desk-empty">Đang tải…</p>';
    store
      .classSessionFeed(slotKey, sessionDate)
      .then(function (res) {
        var rows = (res && res.rows) || [];
        body.innerHTML =
          '<button type="button" class="mk-opps-desk__back" data-class-hist-back="1">← Quay lại</button>' +
          paintRows(rows);
      })
      .catch(function () {
        body.innerHTML = '<p class="mk-opps-desk-empty">Không tải được danh sách.</p>';
      });
  }

  /* ————————————————————————————————————
   * Mở / đóng
   * ———————————————————————————————————— */

  function open() {
    var host = document.getElementById("mk-contacts-class-modal");
    if (!host) {
      host = document.createElement("div");
      host.id = "mk-contacts-class-modal";
      host.className = "mk-opps-oa-qr mk-opps-oa-qr--desk";
      document.body.appendChild(host);
      bindEvents(host);
    }
    classState.activeKey = "";
    paintShell(host);
    refreshSlots(true);
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(function () {
      refreshSlots(true);
    }, 20000);
  }

  function close() {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
    var host = document.getElementById("mk-contacts-class-modal");
    if (host) host.remove();
  }

  function bindEvents(host) {
    host.addEventListener("click", function (e) {
      var t = e.target;
      if (!t.closest) return;
      if (t.closest("[data-mk-class-close]")) {
        e.preventDefault();
        close();
        return;
      }
      var tab = t.closest("[data-class-tab]");
      if (tab) {
        e.preventDefault();
        classState.activeKey = tab.getAttribute("data-class-tab") || "";
        renderTabs(host);
        renderHead(host);
        loadFeed();
        return;
      }
      var act = t.closest("[data-class-activate]");
      if (act) {
        e.preventDefault();
        activateClass(act.getAttribute("data-class-activate"));
        return;
      }
      var deact = t.closest("[data-class-deactivate]");
      if (deact) {
        e.preventDefault();
        deactivateClass(deact.getAttribute("data-class-deactivate"));
        return;
      }
      if (t.closest("[data-mk-class-history]")) {
        e.preventDefault();
        openHistory();
        return;
      }
      if (t.closest("[data-class-history-close]")) {
        e.preventDefault();
        var wrap = host.querySelector("[data-class-history]");
        if (wrap) wrap.hidden = true;
        classState.historyOpen = false;
        return;
      }
      var histOpen = t.closest("[data-class-hist-open]");
      if (histOpen) {
        e.preventDefault();
        var row = histOpen.closest("[data-class-hist]");
        if (row) {
          var parts = String(row.getAttribute("data-class-hist") || "").split("|");
          openHistorySession(parts[0] || "", parts[1] || "");
        }
        return;
      }
      if (t.closest("[data-class-hist-back]")) {
        e.preventDefault();
        loadHistory();
        return;
      }
      if (t.closest("[data-mk-class-refresh]")) {
        e.preventDefault();
        refreshSlots(false);
        return;
      }
      var findBtn = t.closest("[data-mk-class-find]");
      if (findBtn) {
        e.preventDefault();
        findInContacts(findBtn.getAttribute("data-mk-class-find") || "");
        return;
      }
    });
  }

  /**
   * Đưa SĐT vào ô tìm kiếm của danh sách Khách hàng để sales tra hồ sơ
   * rồi tự điền lớp ở cột "Lớp Offline".
   */
  function findInContacts(phone) {
    var digits = String(phone || "").replace(/\D+/g, "");
    if (!digits) return;
    close();
    var input = document.getElementById("mk-contacts-search");
    if (!input) {
      notify("Không tìm thấy ô tìm kiếm Khách hàng.", true);
      return;
    }
    input.value = digits;
    try {
      input.dispatchEvent(new Event("input", { bubbles: true }));
    } catch (e) {
      // Trình duyệt cũ — kích hoạt sự kiện theo cách khác.
      if (typeof input.dispatchEvent === "function") {
        var evt = document.createEvent("HTMLEvents");
        evt.initEvent("input", true, true);
        input.dispatchEvent(evt);
      }
    }
    if (typeof input.focus === "function") {
      input.focus();
    }
  }

  window.MkContactsClassCheckin = {
    open: open,
    close: close,
    refresh: function () {
      refreshSlots(false);
    },
    setStore: function (s) {
      store = s;
    },
  };
})();
