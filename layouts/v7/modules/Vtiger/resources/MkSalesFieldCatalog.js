/**
 * Shared Sales field catalog (add/delete picklist values).
 * Defensive: no Object.assign / native Promise required for list paint.
 * window.MkSalesFieldCatalog
 */
(function (global) {
  "use strict";

  var cache = global.MK_SALES_FIELD_CATALOGS || {};

  function extend(base, extra) {
    var out = {};
    var k;
    for (k in base) {
      if (Object.prototype.hasOwnProperty.call(base, k)) out[k] = base[k];
    }
    if (extra) {
      for (k in extra) {
        if (Object.prototype.hasOwnProperty.call(extra, k)) out[k] = extra[k];
      }
    }
    return out;
  }

  /**
   * jQuery 1.x Deferred.promise() has .then/.fail/.always but no .catch.
   * Call sites using native-style .catch() crash — wrap so both styles work.
   */
  function ensureCatch(p) {
    if (!p || typeof p.then !== "function") {
      return p;
    }
    if (typeof p.catch === "function") {
      return p;
    }
    return {
      then: function (ok, fail) {
        return ensureCatch(p.then(ok, fail));
      },
      catch: function (fail) {
        return ensureCatch(p.then(null, fail));
      },
      always: function (fn) {
        if (typeof p.always === "function") {
          return ensureCatch(p.always(fn));
        }
        return ensureCatch(p.then(fn, fn));
      },
      fail: function (fn) {
        if (typeof p.fail === "function") {
          return ensureCatch(p.fail(fn));
        }
        return ensureCatch(p.then(null, fn));
      },
      done: function (fn) {
        if (typeof p.done === "function") {
          return ensureCatch(p.done(fn));
        }
        return ensureCatch(p.then(fn));
      },
    };
  }

  function asPromise(work) {
    if (global.jQuery && jQuery.Deferred) {
      var d = jQuery.Deferred();
      try {
        work(
          function (v) {
            d.resolve(v);
          },
          function (e) {
            d.reject(e);
          }
        );
      } catch (e) {
        d.reject(e);
      }
      return ensureCatch(d.promise());
    }
    if (typeof Promise !== "undefined") {
      return new Promise(function (resolve, reject) {
        try {
          work(resolve, reject);
        } catch (e) {
          reject(e);
        }
      });
    }
    // Last resort sync shim
    var doneVal;
    var errVal;
    try {
      work(
        function (v) {
          doneVal = v;
        },
        function (e) {
          errVal = e;
        }
      );
    } catch (e) {
      errVal = e;
    }
    return {
      then: function (ok, fail) {
        if (errVal) {
          if (fail) fail(errVal);
        } else if (ok) {
          ok(doneVal);
        }
        return this;
      },
      catch: function (fail) {
        if (errVal && fail) fail(errVal);
        return this;
      },
      always: function (fn) {
        if (fn) fn(errVal || doneVal);
        return this;
      },
    };
  }

  function request(mode, data) {
    var payload = extend(
      { module: "Vtiger", action: "SalesFieldCatalog", mode: mode },
      data || {}
    );
    return asPromise(function (resolve, reject) {
      if (global.app && app.request && app.request.post) {
        app.request.post({ data: payload }).then(function (err, res) {
          // Vtiger dual-arg then: (error, result)
          if (err && res === undefined && err.success !== undefined) {
            // Some builds resolve single object as first arg
            res = err;
            err = null;
          }
          if (err) {
            reject(err);
            return;
          }
          resolve(res || {});
        });
        return;
      }
      var xhr = new XMLHttpRequest();
      xhr.open("POST", "index.php", true);
      xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded; charset=UTF-8");
      xhr.onload = function () {
        try {
          var json = JSON.parse(xhr.responseText || "{}");
          if (json.success === false) reject(json.error || json);
          else resolve(json.result || json);
        } catch (e) {
          reject(e);
        }
      };
      xhr.onerror = function () {
        reject(new Error("network"));
      };
      var body = [];
      for (var k in payload) {
        if (!Object.prototype.hasOwnProperty.call(payload, k)) continue;
        body.push(
          encodeURIComponent(k) +
            "=" +
            encodeURIComponent(payload[k] == null ? "" : payload[k])
        );
      }
      xhr.send(body.join("&"));
    });
  }

  function setCache(field, values) {
    cache[field] = Array.isArray(values) ? values.slice() : [];
    global.MK_SALES_FIELD_CATALOGS = cache;
    if (field === "business_model") {
      global.MK_BUSINESS_MODELS = cache[field].slice();
    }
  }

  function labels(field, fallback) {
    try {
      if (cache[field] && cache[field].length) return cache[field].slice();
      if (
        field === "business_model" &&
        global.MK_BUSINESS_MODELS &&
        global.MK_BUSINESS_MODELS.length
      ) {
        return global.MK_BUSINESS_MODELS.slice();
      }
      return Array.isArray(fallback) ? fallback.slice() : [];
    } catch (e) {
      return Array.isArray(fallback) ? fallback.slice() : [];
    }
  }

  function ensureLoaded() {
    if (cache._loaded) {
      return asPromise(function (resolve) {
        resolve(cache);
      });
    }
    // ensureCatch: request().then() may return bare jQuery 1.x promise (no .catch).
    return ensureCatch(
      request("dump", {}).then(
        function (res) {
          var catalogs = (res && res.catalogs) || {};
          Object.keys(catalogs).forEach(function (k) {
            setCache(k, catalogs[k]);
          });
          cache._loaded = true;
          return cache;
        },
        function () {
          cache._loaded = true;
          return cache;
        }
      )
    );
  }

  function add(field, label) {
    return request("add", { field: field, label: label }).then(function (res) {
      setCache(field, res && res.values);
      return labels(field);
    });
  }

  function remove(field, code) {
    return request("delete", { field: field, code: code }).then(function (res) {
      setCache(field, res && res.values);
      return labels(field);
    });
  }

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function optionsHtml(field, current, fallback) {
    try {
      var list = labels(field, fallback);
      current = String(current || "").trim();
      if (current && list.indexOf(current) < 0) list = list.concat([current]);
      var html = '<option value="">—</option>';
      var i;
      for (i = 0; i < list.length; i++) {
        html +=
          '<option value="' +
          esc(list[i]) +
          '"' +
          (current === list[i] ? " selected" : "") +
          ">" +
          esc(list[i]) +
          "</option>";
      }
      html += '<option value="__add__">+ Them gia tri...</option>';
      html += '<option value="__del__">- Xoa gia tri dang chon</option>';
      // Keep ASCII labels to avoid rare charset/parse issues on some hosts.
      return html;
    } catch (e) {
      return '<option value="">—</option>';
    }
  }

  function handleMetaChange(select, field, opts) {
    opts = opts || {};
    var val = select.value || "";
    var prev = select.getAttribute("data-prev") || "";
    if (val !== "__add__" && val !== "__del__") {
      select.setAttribute("data-prev", val);
      return asPromise(function (resolve) {
        resolve(false);
      });
    }
    select.value = prev;
    var helper = global.app && app.helper ? app.helper : null;
    if (val === "__add__") {
      if (!(helper && helper.showPromptBox)) {
        var addName = function (name) {
          if (!name) {
            return asPromise(function (resolve) {
              resolve(true);
            });
          }
          name = String(name).trim();
          if (!name) {
            return asPromise(function (resolve) {
              resolve(true);
            });
          }
          return add(field, name).then(function () {
            if (typeof opts.onAdded === "function") opts.onAdded(name);
            else {
              select.innerHTML = optionsHtml(field, name, []);
              select.value = name;
              select.setAttribute("data-prev", name);
            }
            return true;
          });
        };
        if (global.MkCrmDialog && MkCrmDialog.prompt) {
          return MkCrmDialog.prompt(opts.addMessage || "Nhap gia tri moi", "").then(addName);
        }
        return addName(window.prompt(opts.addMessage || "Nhap gia tri moi", ""));
      }
      return helper
        .showPromptBox({
          title: opts.addTitle || "Them gia tri",
          message: opts.addMessage || "Nhap gia tri moi",
          placeholder: opts.placeholder || "",
          confirmLabel: "Them",
        })
        .then(function (name) {
          name = String(name || "").trim();
          if (!name) return true;
          return add(field, name).then(function () {
            if (typeof opts.onAdded === "function") opts.onAdded(name);
            else {
              select.innerHTML = optionsHtml(field, name, []);
              select.value = name;
              select.setAttribute("data-prev", name);
            }
            return true;
          });
        }, function () {
          return true;
        });
    }
    var confirmP =
      typeof opts.confirmDelete === "function"
        ? opts.confirmDelete(prev)
        : global.MkCrmDialog && MkCrmDialog.confirm
          ? MkCrmDialog.confirm("Xoa gia tri nay khoi danh sach dung chung?")
          : asPromise(function (resolve) {
              resolve(!!window.confirm("Xoa gia tri nay khoi danh sach dung chung?"));
            });
    return confirmP.then(function (confirmed) {
      if (!confirmed || !prev) return true;
      return remove(field, prev).then(function () {
        select.innerHTML = optionsHtml(field, "", []);
        select.setAttribute("data-prev", "");
        if (typeof opts.onDeleted === "function") opts.onDeleted(prev);
        return true;
      });
    });
  }

  global.MkSalesFieldCatalog = {
    ensureLoaded: ensureLoaded,
    labels: labels,
    add: add,
    remove: remove,
    optionsHtml: optionsHtml,
    handleMetaChange: handleMetaChange,
    setCache: setCache,
  };
})(typeof window !== "undefined" ? window : this);
