/**
 * Accounts (Danh sách chủ quán) list store — CRM ModernApi.
 */
(function (root) {
  "use strict";

  var _accounts = [];
  var _readyPromise = null;
  var _lastError = null;
  var _meta = null;

  function useApi() {
    return !!root.MK_ACC_API_READY;
  }

  function unwrapPayload(res) {
    if (Array.isArray(res)) {
      return { accounts: res };
    }
    if (!res || typeof res !== "object") {
      return {};
    }
    if (Array.isArray(res.accounts)) {
      return res;
    }
    if (res.result && typeof res.result === "object") {
      if (Array.isArray(res.result.accounts)) {
        return res.result;
      }
      if (res.result.result && Array.isArray(res.result.result.accounts)) {
        return res.result.result;
      }
      return res.result;
    }
    return res;
  }

  function apiRequest(mode, extra) {
    var params = Object.assign(
      { module: "Accounts", action: "ModernApi", mode: mode },
      extra || {}
    );
    return new Promise(function (resolve, reject) {
      var finishOk = function (res) {
        resolve(unwrapPayload(res));
      };
      var finishErr = function (err) {
        reject(err || new Error("API failed"));
      };

      if (root.app && root.app.request && root.app.request.post) {
        root.app.request.post({ data: params }).then(function (err, res) {
          if (err) {
            finishErr(err);
            return;
          }
          if (!res || res.success === false) {
            finishErr((res && res.error) || new Error("API failed"));
            return;
          }
          finishOk(res);
        });
        return;
      }

      var body = Object.keys(params)
        .map(function (k) {
          return encodeURIComponent(k) + "=" + encodeURIComponent(params[k]);
        })
        .join("&");
      fetch("index.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: body,
        credentials: "same-origin",
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (r) {
          if (!r || r.success === false) {
            finishErr((r && r.error) || new Error("API failed"));
            return;
          }
          finishOk(r && r.result ? r.result : r);
        })
        .catch(finishErr);
    });
  }

  function bootstrap() {
    if (!useApi()) {
      _accounts = [];
      _lastError = "MK_ACC_API_READY missing";
      return Promise.resolve(_accounts);
    }
    if (_readyPromise) {
      return _readyPromise;
    }
    _readyPromise = apiRequest("list")
      .then(function (res) {
        _lastError = null;
        _meta = res.meta && typeof res.meta === "object" ? res.meta : null;
        var list = Array.isArray(res.accounts)
          ? res.accounts
          : Array.isArray(res.result && res.result.accounts)
            ? res.result.accounts
            : [];
        _accounts = list;
        if (Array.isArray(res.assignable_users)) {
          root.MK_ACC_ASSIGNABLE_USERS = res.assignable_users;
        }
        return _accounts;
      })
      .catch(function (err) {
        _lastError =
          (err && (err.message || err.msg || String(err))) || "list failed";
        if (typeof console !== "undefined" && console.warn) {
          console.warn("[AccountsLocalStore] list failed:", _lastError, err);
        }
        _accounts = [];
        _meta = null;
        return _accounts;
      });
    return _readyPromise;
  }

  root.AccountsLocalStore = {
    bootstrap: bootstrap,
    getAccounts: function () {
      return _accounts.slice();
    },
    getLastError: function () {
      return _lastError;
    },
    getMeta: function () {
      return _meta;
    },
    refresh: function () {
      _readyPromise = null;
      return bootstrap();
    },
    patchAccount: function (id, patch) {
      var oid = String(id || "");
      if (!patch) return null;
      for (var i = 0; i < _accounts.length; i++) {
        var a = _accounts[i];
        if (String(a.id) !== oid && String(a.crmid || "") !== oid) continue;
        Object.keys(patch).forEach(function (k) {
          a[k] = patch[k];
        });
        return a;
      }
      return null;
    },
    updateFields: function (id, fields) {
      var oid = String(id || "");
      return apiRequest("save_inline", {
        id: oid,
        record: oid,
        payload: JSON.stringify(fields || {}),
      }).then(function (res) {
        var a = (res && res.account) || {};
        var patch = Object.assign({}, fields || {}, {
          phone: a.phone != null ? a.phone : fields.phone,
          business_note:
            a.business_note != null ? a.business_note : fields.business_note,
          data_source: a.data_source,
          referrer: a.referrer,
          franchise_status: a.franchise_status,
          customer_type: a.customer_type,
          contact_status: a.contact_status,
          interaction_materials: a.interaction_materials,
          next_action: a.next_action,
          next_action_overdue: a.next_action_overdue,
          next_action_days_remaining: a.next_action_days_remaining,
          next_action_days_overdue: a.next_action_days_overdue,
          rule_alert_days: a.rule_alert_days,
        });
        root.AccountsLocalStore.patchAccount(oid, patch);
        return a;
      });
    },
    saveNextAction: function (id, nextAction) {
      var oid = String(id || "");
      return apiRequest("save_next_action", {
        record: oid,
        next_action: nextAction || "",
      }).then(function (res) {
        var next =
          res && res.next_action != null ? res.next_action : nextAction || "";
        root.AccountsLocalStore.patchAccount(oid, { next_action: next });
        return next;
      });
    },
    saveTags: function (id, tags) {
      var oid = String(id || "");
      return apiRequest("save_tags", {
        id: oid,
        payload: JSON.stringify({ tags: tags || [] }),
      }).then(function (res) {
        if (res && res.account) {
          var idx = -1;
          for (var i = 0; i < _accounts.length; i++) {
            if (
              String(_accounts[i].id) === oid ||
              String(_accounts[i].crmid || "") === oid
            ) {
              idx = i;
              break;
            }
          }
          if (idx >= 0) _accounts[idx] = res.account;
          else _accounts.unshift(res.account);
          return res;
        }
        if (res && res.tags) {
          root.AccountsLocalStore.patchAccount(oid, { tags: res.tags });
        }
        return res;
      });
    },
  };
})(window);
