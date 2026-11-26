/**
 * MkReferrerAutocomplete — dropdown gợi ý "Người giới thiệu" cho khách hàng tiềm năng.
 *
 * Gõ tên / mã AFF / SĐT → hiện danh sách gợi ý:
 *   [Tên]  [MÃ AFF]  [SĐT · Hạng · Hoa hồng]
 * Chọn 1 item → gọi onPick(item) để binding mã + tên.
 *
 * API: index.php?module=ServiceContracts&action=ModernApi&mode=search_referrer&q=...
 * Item: { affiliate_code, full_name, phone, tier_name, reward_amount, retention_days, origin, label }
 *
 * Viết bằng vanilla DOM (không phụ thuộc jQuery) để nhúng được ở mọi trang.
 */
(function (root) {
  "use strict";

  var CACHE = {};
  var OPEN = null;
  var DEBOUNCE_MS = 250;
  var MAX_ITEMS = 20;

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function formatMoney(v) {
    var n = Number(v);
    if (!isFinite(n) || n === 0) return "";
    try {
      return n.toLocaleString("vi-VN") + "đ";
    } catch (e) {
      return String(n) + "đ";
    }
  }

  /** Gọi API (bọc Promise cho app.request.post trả về callback-style) + cache theo từ khoá. */
  function apiSearch(q) {
    var key = String(q == null ? "" : q).trim().toLowerCase();
    if (Object.prototype.hasOwnProperty.call(CACHE, key)) {
      return Promise.resolve(CACHE[key]);
    }
    return new Promise(function (resolve, reject) {
      if (!root.app || !root.app.request || !root.app.request.post) {
        reject(new Error("app.request unavailable"));
        return;
      }
      root.app.request
        .post({
          data: {
            module: "ServiceContracts",
            action: "ModernApi",
            mode: "search_referrer",
            q: String(q == null ? "" : q).trim(),
            limit: MAX_ITEMS,
          },
        })
        .then(function (err, res) {
          if (err) {
            reject(err);
            return;
          }
          if (!res || res.success === false) {
            reject((res && res.error) || new Error("API failed"));
            return;
          }
          var items = Array.isArray(res.items) ? res.items : [];
          CACHE[key] = items;
          resolve(items);
        });
    });
  }

  function itemMeta(it) {
    var parts = [];
    if (it.phone) parts.push(String(it.phone));
    if (it.tier_name) parts.push(String(it.tier_name));
    var money = formatMoney(it.reward_amount);
    if (money) parts.push(money);
    return parts.join(" · ");
  }

  /** Highlight đoạn khớp từ khoá trong tên (case-insensitive, an toàn XSS). */
  function highlightName(name, q) {
    var safe = esc(name);
    var needle = String(q || "").trim();
    if (!needle || !name) return safe;
    var lowerName = name.toLowerCase();
    var lowerQ = needle.toLowerCase();
    var idx = lowerName.indexOf(lowerQ);
    if (idx < 0) return safe;
    var before = esc(name.slice(0, idx));
    var match = esc(name.slice(idx, idx + needle.length));
    var after = esc(name.slice(idx + needle.length));
    return before + '<mark class="mk-ref-ac__hl">' + match + "</mark>" + after;
  }

  /**
   * Layout 2 dòng:
   *   [Tên đậm]
   *   [MÃ AFF]  SĐT · Hạng · Hoa hồng
   * → tên không bị flex-shrink nuốt khi ô list hẹp.
   */
  function renderItem(it, q) {
    var code = String(it.affiliate_code || "");
    var name = String(it.full_name || "").trim();
    var displayName = name || code || "—";
    var meta = itemMeta(it);
    return (
      '<div class="mk-ref-ac__item" role="option">' +
      '<div class="mk-ref-ac__row mk-ref-ac__row--name">' +
      '<span class="mk-ref-ac__name">' +
      highlightName(displayName, q) +
      "</span>" +
      "</div>" +
      '<div class="mk-ref-ac__row mk-ref-ac__row--meta">' +
      (code ? '<code class="mk-ref-ac__code">' + esc(code) + "</code>" : "") +
      (meta ? '<span class="mk-ref-ac__meta">' + esc(meta) + "</span>" : "") +
      "</div>" +
      "</div>"
    );
  }

  function closeActive() {
    if (OPEN && typeof OPEN.close === "function") {
      OPEN.close();
    }
    OPEN = null;
  }

  /**
   * Gắn autocomplete vào 1 input.
   * @param HTMLInputElement input
   * @param {{onPick:function, onClear:function}} opts
   */
  function attach(input, opts) {
    opts = opts || {};
    if (!input || !input.setAttribute) {
      return null;
    }
    input.setAttribute("autocomplete", "off");
    input.setAttribute("spellcheck", "false");

    var box = null;
    var items = [];
    var active = -1;
    var timer = null;
    var lastQ = null;

    function close() {
      if (box) {
        if (box.parentNode) box.parentNode.removeChild(box);
        box = null;
      }
      active = -1;
      items = [];
      if (OPEN && OPEN.input === input) {
        OPEN = null;
      }
    }

    function paint() {
      if (!box) return;
      var nodes = box.querySelectorAll(".mk-ref-ac__item");
      for (var i = 0; i < nodes.length; i++) {
        nodes[i].classList.toggle("is-active", i === active);
      }
      var act = nodes[active];
      if (act && box.scrollHeight > box.clientHeight) {
        if (act.offsetTop < box.scrollTop) {
          box.scrollTop = act.offsetTop;
        } else if (act.offsetTop + act.offsetHeight > box.scrollTop + box.clientHeight) {
          box.scrollTop = act.offsetTop + act.offsetHeight - box.clientHeight;
        }
      }
    }

    function open(list) {
      close();
      items = list || [];
      if (!items.length) {
        return;
      }
      box = document.createElement("div");
      box.className = "mk-ref-ac";
      box.setAttribute("role", "listbox");
      var qNow = String(input.value || "").trim();
      box.innerHTML = items
        .map(function (it) {
          return renderItem(it, qNow);
        })
        .join("");

      var rect = input.getBoundingClientRect();
      var scrollTop = root.pageYOffset || document.documentElement.scrollTop || 0;
      var scrollLeft = root.pageXOffset || document.documentElement.scrollLeft || 0;
      var width = Math.max(rect.width || 0, 360);
      box.style.position = "absolute";
      box.style.top = rect.bottom + scrollTop + 4 + "px";
      box.style.left = rect.left + scrollLeft + "px";
      box.style.width = width + "px";
      box.style.zIndex = "1200";

      document.body.appendChild(box);
      OPEN = { input: input, close: close };

      box.addEventListener("mousedown", function (e) {
        var target = e.target;
        while (target && target !== box && !target.classList.contains("mk-ref-ac__item")) {
          target = target.parentNode;
        }
        if (!target || target === box) return;
        e.preventDefault();
        e.stopPropagation();
        var idx = Array.prototype.indexOf.call(box.querySelectorAll(".mk-ref-ac__item"), target);
        if (idx >= 0) pick(idx);
      });
    }

    function pick(idx) {
      var it = items[idx];
      if (!it) return;
      close();
      input.value = String(it.full_name || it.affiliate_code || "");
      if (typeof opts.onPick === "function") {
        opts.onPick(it);
      }
    }

    input.addEventListener("input", function () {
      if (timer) clearTimeout(timer);
      var q = input.value;
      lastQ = q;
      timer = setTimeout(function () {
        apiSearch(q).then(
          function (list) {
            // Bỏ qua kết quả cũ nếu user đã gõ tiếp.
            if (String(input.value) !== String(lastQ)) return;
            open(list);
          },
          function () {
            /* im lặng khi lỗi mạng */
          }
        );
      }, DEBOUNCE_MS);
    });

    input.addEventListener("keydown", function (e) {
      if (!box || !items.length) {
        if (e.key === "Escape") {
          close();
        }
        return;
      }
      var n = items.length;
      if (e.key === "ArrowDown") {
        e.preventDefault();
        active = (active + 1) % n;
        paint();
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        active = (active - 1 + n) % n;
        paint();
      } else if (e.key === "Enter") {
        if (active >= 0) {
          e.preventDefault();
          pick(active);
        }
      } else if (e.key === "Escape") {
        e.preventDefault();
        close();
      }
    });

    input.addEventListener("blur", function () {
      setTimeout(close, 150);
    });

    return { close: close };
  }

  root.MkReferrerAutocomplete = {
    attach: attach,
    close: closeActive,
    clearCache: function () {
      CACHE = {};
    },
    formatMoney: formatMoney,
  };
})(window);
