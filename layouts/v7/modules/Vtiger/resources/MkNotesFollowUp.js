/**
 * Popup ghi chú list + lịch liên hệ/CS tiếp theo + badge cảnh báo (kiểu R1).
 * window.MkNotesFollowUp
 */
(function (global) {
  "use strict";

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function toInputValue(raw) {
    var s = String(raw || "").trim();
    if (!s) return "";
    s = s.replace(" ", "T");
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(s)) {
      return s.slice(0, 16);
    }
    var d = new Date(s);
    if (isNaN(d.getTime())) return "";
    var pad = function (n) {
      return n < 10 ? "0" + n : String(n);
    };
    return (
      d.getFullYear() +
      "-" +
      pad(d.getMonth() + 1) +
      "-" +
      pad(d.getDate()) +
      "T" +
      pad(d.getHours()) +
      ":" +
      pad(d.getMinutes())
    );
  }

  function metaFromAt(raw) {
    var at = String(raw || "").trim();
    if (!at) {
      return {
        notes_follow_up_at: "",
        notes_follow_up_label: "",
        notes_follow_up_overdue: false,
        notes_follow_up_due_soon: false,
      };
    }
    var d = new Date(at.replace(" ", "T"));
    if (isNaN(d.getTime())) {
      return {
        notes_follow_up_at: at,
        notes_follow_up_label: at,
        notes_follow_up_overdue: false,
        notes_follow_up_due_soon: false,
      };
    }
    var pad = function (n) {
      return n < 10 ? "0" + n : String(n);
    };
    var label =
      pad(d.getDate()) +
      "/" +
      pad(d.getMonth() + 1) +
      "/" +
      d.getFullYear() +
      " " +
      pad(d.getHours()) +
      ":" +
      pad(d.getMinutes());
    var now = Date.now();
    var ts = d.getTime();
    return {
      notes_follow_up_at: at,
      notes_follow_up_label: label,
      notes_follow_up_overdue: ts <= now,
      notes_follow_up_due_soon: ts > now && ts <= now + 86400000,
    };
  }

  function applyMeta(rec, meta) {
    if (!rec || !meta) return;
    rec.notes_follow_up_at = meta.notes_follow_up_at || meta.follow_up_at || "";
    rec.notes_follow_up_label = meta.notes_follow_up_label || meta.follow_up_label || "";
    rec.notes_follow_up_overdue = !!(meta.notes_follow_up_overdue || meta.follow_up_overdue);
    rec.notes_follow_up_due_soon = !!(meta.notes_follow_up_due_soon || meta.follow_up_due_soon);
  }

  function rejected(msg) {
    var err = msg instanceof Error ? msg : new Error(String(msg || "Request failed"));
    if (global.jQuery && jQuery.Deferred) {
      return jQuery.Deferred().reject(err).promise();
    }
    if (typeof Promise !== "undefined") {
      return Promise.reject(err);
    }
    return {
      then: function (ok, fail) {
        if (fail) fail(err);
        return this;
      },
    };
  }

  function resolved(val) {
    if (global.jQuery && jQuery.Deferred) {
      return jQuery.Deferred().resolve(val).promise();
    }
    if (typeof Promise !== "undefined") {
      return Promise.resolve(val);
    }
    return {
      then: function (ok) {
        if (ok) ok(val);
        return this;
      },
    };
  }

  function request(mode, data) {
    data = data || {};
    data.module = "Vtiger";
    data.action = "NotesFollowUp";
    data.mode = mode;
    if (typeof app === "undefined" || !app.request || typeof app.request.post !== "function") {
      return rejected("app.request unavailable");
    }
    return app.request.post({ data: data }).then(function (err, res) {
      if (err) {
        var msg =
          (typeof err === "string" && err) ||
          (err && err.message) ||
          (res && res.error && res.error.message) ||
          "Request failed";
        return rejected(msg);
      }
      var body = res && res.result != null ? res.result : res;
      if (body && body.success === false) {
        return rejected(body.message || "Failed");
      }
      return body;
    });
  }

  function recordIdOf(rec) {
    if (!rec) return "";
    if (rec.crmid != null && String(rec.crmid) !== "") return String(rec.crmid);
    if (rec.id != null && String(rec.id) !== "") return String(rec.id);
    return "";
  }

  function notesValueOf(rec, notesField) {
    if (!rec) return "";
    if (notesField === "business_note") {
      return String(rec.business_note || rec.address || rec.notes || "").trim();
    }
    return String(rec.notes || rec.description || "").trim();
  }

  function cellHtml(rec, opts) {
    opts = opts || {};
    var notesField = opts.notesField || "description";
    var id = recordIdOf(rec);
    var notes = notesValueOf(rec, notesField);
    var label = String(rec.notes_follow_up_label || "").trim();
    var overdue = !!rec.notes_follow_up_overdue;
    var soon = !!rec.notes_follow_up_due_soon;
    var short = notes.length > 80 ? notes.slice(0, 80) + "…" : notes;
    var badge = "";
    if (label) {
      var tone = overdue ? " is-overdue" : soon ? " is-soon" : "";
      badge =
        '<span class="mk-notes-fu__badge' +
        tone +
        '" title="Lịch liên hệ/CS tiếp theo">' +
        (overdue ? "⚠ " : soon ? "⏰ " : "📅 ") +
        esc(label) +
        "</span>";
    }
    var body = notes
      ? '<span class="mk-notes-fu__text" title="' + esc(notes) + '">' + esc(short) + "</span>"
      : '<span class="mk-notes-fu__text mk-notes-fu__text--empty">Nhập ghi chú…</span>';
    return (
      '<button type="button" class="mk-notes-fu-cell" data-mk-notes-fu="1" data-mk-notes-id="' +
      esc(id) +
      '" data-mk-notes-field="' +
      esc(notesField) +
      '" title="Sửa ghi chú + lịch CS tiếp theo">' +
      body +
      badge +
      "</button>"
    );
  }

  function closeModal() {
    var old = document.getElementById("mk-notes-fu-modal");
    if (old) old.remove();
  }

  function open(opts) {
    opts = opts || {};
    var moduleName = opts.module || "";
    var recordId = String(opts.recordId || "");
    var name = opts.name || "";
    var notesField = opts.notesField || "description";
    var notes = opts.notes != null ? String(opts.notes) : "";
    var followUpAt = opts.followUpAt || "";
    var onSaved = typeof opts.onSaved === "function" ? opts.onSaved : null;

    closeModal();
    var box = document.createElement("div");
    box.id = "mk-notes-fu-modal";
    box.className = "mk-care-modal mk-notes-fu-modal";
    box.innerHTML =
      '<div class="mk-care-dialog mk-notes-fu-dialog" role="dialog" aria-modal="true" aria-labelledby="mk-notes-fu-title">' +
      '<header class="mk-care-head">' +
      "<div>" +
      '<p class="mk-care-kicker">Ghi chú · lịch CS</p>' +
      '<h3 id="mk-notes-fu-title">Ghi chú &amp; lần liên hệ tiếp theo</h3>' +
      (name ? '<p class="mk-care-who">' + esc(name) + "</p>" : "") +
      "</div>" +
      '<button type="button" class="mk-care-x" data-mk-notes-fu-close aria-label="Đóng">×</button>' +
      "</header>" +
      '<label class="mk-care-note-label" for="mk-notes-fu-text">Ghi chú</label>' +
      '<textarea id="mk-notes-fu-text" class="mk-care-note" rows="4" placeholder="Ghi chú nội bộ / nội dung lần liên hệ…">' +
      esc(notes) +
      "</textarea>" +
      '<label class="mk-care-note-label" for="mk-notes-fu-when">Lịch liên hệ / chăm sóc tiếp theo</label>' +
      '<input id="mk-notes-fu-when" class="mk-care-note" type="datetime-local" value="' +
      esc(toInputValue(followUpAt)) +
      '" />' +
      '<p class="mk-care-r3">Đến giờ hệ thống gửi cảnh báo chuông (giống R1). Để trống = bỏ lịch nhắc.</p>' +
      '<p class="mk-care-msg" data-mk-notes-fu-msg></p>' +
      '<div class="mk-notes-fu-actions">' +
      '<button type="button" class="mk-care-act is-slate" data-mk-notes-fu-close>Hủy</button>' +
      '<button type="button" class="mk-care-act is-blue" data-mk-notes-fu-save>Lưu</button>' +
      "</div></div>";

    document.body.appendChild(box);

    function setMsg(text, ok) {
      var el = box.querySelector("[data-mk-notes-fu-msg]");
      if (!el) return;
      el.textContent = text || "";
      el.className = "mk-care-msg" + (text ? (ok ? " is-ok" : " is-err") : "");
    }

    box.addEventListener("click", function (e) {
      var t = e.target;
      if (t && t.getAttribute && t.getAttribute("data-mk-notes-fu-close") != null) {
        e.preventDefault();
        closeModal();
        return;
      }
      if (t === box) {
        closeModal();
      }
    });

    var saveBtn = box.querySelector("[data-mk-notes-fu-save]");
    if (saveBtn) {
      saveBtn.addEventListener("click", function (e) {
        e.preventDefault();
        if (!moduleName || !recordId) {
          setMsg("Thiếu record.", false);
          return;
        }
        var textEl = document.getElementById("mk-notes-fu-text");
        var whenEl = document.getElementById("mk-notes-fu-when");
        var nextNotes = textEl ? String(textEl.value || "") : "";
        var nextWhen = whenEl ? String(whenEl.value || "").trim() : "";
        saveBtn.disabled = true;
        setMsg("Đang lưu…", true);
        request("save", {
          src_module: moduleName,
          record: recordId,
          notes: nextNotes,
          follow_up_at: nextWhen,
          notes_field: notesField,
          name: name,
        }).then(
          function (res) {
            var patch = {
              notes: res && res.notes != null ? res.notes : nextNotes,
              notes_follow_up_at: (res && res.notes_follow_up_at) || "",
              notes_follow_up_label: (res && res.notes_follow_up_label) || "",
              notes_follow_up_overdue: !!(res && res.notes_follow_up_overdue),
              notes_follow_up_due_soon: !!(res && res.notes_follow_up_due_soon),
            };
            if (notesField === "business_note") {
              patch.business_note = patch.notes;
            }
            if (!patch.notes_follow_up_label && patch.notes_follow_up_at) {
              applyMeta(patch, metaFromAt(patch.notes_follow_up_at));
            }
            if (onSaved) onSaved(patch, res);
            closeModal();
          },
          function (err) {
            saveBtn.disabled = false;
            setMsg((err && err.message) || "Không lưu được.", false);
          }
        );
      });
    }

    var ta = document.getElementById("mk-notes-fu-text");
    if (ta) {
      setTimeout(function () {
        ta.focus();
      }, 30);
    }
  }

  function enrich(moduleName, records) {
    if (!moduleName || !records || !records.length) {
      return resolved(records || []);
    }
    var ids = [];
    var i;
    for (i = 0; i < records.length; i++) {
      var id = recordIdOf(records[i]);
      if (id) ids.push(id);
    }
    if (!ids.length) return resolved(records);
    return request("batch", {
      src_module: moduleName,
      ids: ids.join(","),
    }).then(
      function (res) {
        var items = (res && res.items) || {};
        for (i = 0; i < records.length; i++) {
          var rid = recordIdOf(records[i]);
          var meta = items[rid] || items[String(rid)] || items[Number(rid)];
          if (meta) {
            applyMeta(records[i], {
              notes_follow_up_at: meta.follow_up_at,
              notes_follow_up_label: meta.follow_up_label,
              notes_follow_up_overdue: meta.follow_up_overdue,
              notes_follow_up_due_soon: meta.follow_up_due_soon,
            });
          }
        }
        return records;
      },
      function () {
        return records;
      }
    );
  }

  function bindDelegated(root, findRecord, onAfterSave) {
    var el = root || document;
    if (el.__mkNotesFuBound) return;
    el.__mkNotesFuBound = true;
    el.addEventListener("click", function (e) {
      var btn = e.target && e.target.closest && e.target.closest("[data-mk-notes-fu]");
      if (!btn) return;
      e.preventDefault();
      e.stopPropagation();
      var id = btn.getAttribute("data-mk-notes-id") || "";
      var field = btn.getAttribute("data-mk-notes-field") || "description";
      var rec = typeof findRecord === "function" ? findRecord(id, btn) : null;
      if (!rec) return;
      var moduleName =
        (rec && rec.__mk_module) ||
        (btn.getAttribute("data-mk-notes-module") || "") ||
        (document.body && document.body.getAttribute("data-module")) ||
        "";
      open({
        module: moduleName,
        recordId: id || recordIdOf(rec),
        name: rec.name || rec.accountname || rec.subject || "",
        notes: notesValueOf(rec, field),
        notesField: field,
        followUpAt: rec.notes_follow_up_at || "",
        onSaved: function (patch) {
          if (onAfterSave) onAfterSave(rec, patch, id, field);
        },
      });
    });
  }

  global.MkNotesFollowUp = {
    cellHtml: cellHtml,
    open: open,
    close: closeModal,
    enrich: enrich,
    bindDelegated: bindDelegated,
    metaFromAt: metaFromAt,
    recordIdOf: recordIdOf,
  };
})(typeof window !== "undefined" ? window : this);
