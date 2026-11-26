/**
 * SALES Quotes / SalesOrder — checkbox column picker (max 10).
 * Saves via CustomView SaveAjax updateColumns (same as stock ListColumnsEdit).
 */
(function (global, $) {
  "use strict";

  var MAX_DEFAULT = 10;
  var $openPanel = null;
  var openAnchor = null;

  function notify(type, message) {
    if (global.app && app.helper) {
      if (type === "error" && app.helper.showErrorNotification) {
        app.helper.showErrorNotification({ message: message });
        return;
      }
      if (app.helper.showSuccessNotification) {
        app.helper.showSuccessNotification({ message: message });
      }
    } else if (type === "error") {
      window.alert(message);
    }
  }

  function resolveCvId(explicit) {
    if (explicit) {
      return String(explicit);
    }
    try {
      var list = global.Vtiger_List_Js
        ? Vtiger_List_Js.getInstance()
        : null;
      if (list && typeof list.getCurrentCvId === "function") {
        var id = list.getCurrentCvId();
        if (id) {
          return String(id);
        }
      }
    } catch (e) {
      /* ignore */
    }
    return (
      $("#listViewContent [name='cvid']").val() ||
      $("#listViewContent [name='viewname']").val() ||
      $("#viewname").val() ||
      ""
    );
  }

  function closePicker() {
    if ($openPanel && $openPanel.length) {
      $openPanel.remove();
    }
    $openPanel = null;
    openAnchor = null;
    $(document).off("mousedown.mkColPickerEsc keydown.mkColPickerEsc");
  }

  function selectedCount($panel) {
    return $panel.find('.mk-col-picker__item input[type="checkbox"]:checked')
      .length;
  }

  function syncCount($panel, max) {
    var n = selectedCount($panel);
    var $count = $panel.find(".mk-col-picker__count");
    $count.text(n + " / " + max);
    $count.toggleClass("is-max", n >= max);
    $panel.find(".mk-col-picker__btn--primary").prop("disabled", n < 1 || n > max);
  }

  function positionPanel($panel, $anchor) {
    var rect = $anchor[0].getBoundingClientRect();
    var top = rect.bottom + window.scrollY + 6;
    var left = rect.right + window.scrollX - $panel.outerWidth();
    if (left < 8) {
      left = 8;
    }
    var maxLeft = window.scrollX + window.innerWidth - $panel.outerWidth() - 8;
    if (left > maxLeft) {
      left = Math.max(8, maxLeft);
    }
    $panel.css({ top: top + "px", left: left + "px" });
  }

  function buildPanel(meta, $anchor) {
    closePicker();
    var max = parseInt(meta.max, 10) || MAX_DEFAULT;
    var fields = meta.fields || [];
    var html =
      '<div class="mk-col-picker" role="dialog" aria-label="Cột hiển thị">' +
      '<div class="mk-col-picker__head">' +
      '<h3 class="mk-col-picker__title">Cột hiển thị</h3>' +
      '<span class="mk-col-picker__count"></span>' +
      "</div>" +
      '<p class="mk-col-picker__hint">Chọn tối đa ' +
      max +
      " cột. Có thể bỏ tick tất cả cột — không cột nào bị khóa.</p>" +
      '<div class="mk-col-picker__body">';

    if (!fields.length) {
      html += '<div class="mk-col-picker__empty">Không có trường để chọn.</div>';
    } else {
      html += '<ul class="mk-col-picker__grid">';
      fields.forEach(function (f, idx) {
        var id = "mk-col-pick-" + idx;
        var checked = !!f.selected;
        html +=
          '<li class="mk-col-picker__item">' +
          '<input type="checkbox" id="' +
          id +
          '" data-cv="' +
          String(f.cv_columnname || "").replace(/"/g, "&quot;") +
          '"' +
          (checked ? " checked" : "") +
          " />" +
          '<label class="mk-col-picker__item-label" for="' +
          id +
          '">' +
          $("<div/>").text(f.label || f.fieldname || "").html() +
          "</label>" +
          "</li>";
      });
      html += "</ul>";
    }

    html +=
      "</div>" +
      '<div class="mk-col-picker__foot">' +
      '<button type="button" class="mk-col-picker__btn mk-col-picker__btn--cancel">Hủy</button>' +
      '<button type="button" class="mk-col-picker__btn mk-col-picker__btn--primary">Áp dụng</button>' +
      "</div></div>";

    var $panel = $(html);
    $("body").append($panel);
    $openPanel = $panel;
    openAnchor = $anchor[0];
    positionPanel($panel, $anchor);
    syncCount($panel, max);

    $panel.on("change", 'input[type="checkbox"]', function () {
      var $cb = $(this);
      if ($cb.prop("checked") && selectedCount($panel) > max) {
        $cb.prop("checked", false);
        notify("error", "Chỉ được chọn tối đa " + max + " cột.");
      }
      syncCount($panel, max);
    });

    $panel.on("click", ".mk-col-picker__btn--cancel", function (e) {
      e.preventDefault();
      closePicker();
    });

    $panel.on("click", ".mk-col-picker__btn--primary", function (e) {
      e.preventDefault();
      applySelection($panel, meta);
    });

    setTimeout(function () {
      $(document)
        .off("mousedown.mkColPickerEsc")
        .on("mousedown.mkColPickerEsc", function (e) {
          if (!$openPanel) {
            return;
          }
          var t = e.target;
          if ($openPanel[0].contains(t)) {
            return;
          }
          if (openAnchor && (openAnchor === t || $.contains(openAnchor, t))) {
            return;
          }
          closePicker();
        });
      $(document)
        .off("keydown.mkColPickerEsc")
        .on("keydown.mkColPickerEsc", function (e) {
          if (e.key === "Escape") {
            closePicker();
          }
        });
    }, 0);

    return $panel;
  }

  function applySelection($panel, meta) {
    if (!meta.editable) {
      notify("error", "Bạn không có quyền sửa cột của bộ lọc này.");
      return;
    }
    var max = parseInt(meta.max, 10) || MAX_DEFAULT;
    var columns = [];
    $panel.find('.mk-col-picker__item input[type="checkbox"]').each(function () {
      var $cb = $(this);
      if ($cb.prop("checked")) {
        var cv = $cb.attr("data-cv");
        if (cv) {
          columns.push(cv);
        }
      }
    });
    // Dedupe keep order
    var seen = {};
    columns = columns.filter(function (c) {
      if (seen[c]) {
        return false;
      }
      seen[c] = true;
      return true;
    });
    if (columns.length < 1) {
      notify("error", "Chọn ít nhất 1 cột.");
      return;
    }
    if (columns.length > max) {
      notify("error", "Chỉ được chọn tối đa " + max + " cột.");
      return;
    }

    var postData = {
      module: "CustomView",
      action: "SaveAjax",
      mode: "updateColumns",
      record: meta.cvid,
      source_module: meta.module,
      columnslist: JSON.stringify(columns),
    };
    if (typeof csrfMagicName !== "undefined" && typeof csrfMagicToken !== "undefined") {
      postData[csrfMagicName] = csrfMagicToken;
    }

    if (app.helper && app.helper.showProgress) {
      app.helper.showProgress();
    }
    app.request.post({ data: postData }).then(function (err, res) {
      if (app.helper && app.helper.hideProgress) {
        app.helper.hideProgress();
      }
      if (err) {
        notify(
          "error",
          (err && (err.message || err.error)) || "Không lưu được cột.",
        );
        return;
      }
      var result = (res && res.result) || res || {};
      notify("ok", result.message || "Đã lưu cột hiển thị.");
      closePicker();
      var appName =
        (global.app && typeof app.getAppName === "function" && app.getAppName()) ||
        "SALES";
      var url =
        result.listviewurl ||
        "index.php?module=" +
          encodeURIComponent(meta.module) +
          "&view=List&viewname=" +
          encodeURIComponent(meta.cvid);
      if (url.indexOf("app=") < 0) {
        url += (url.indexOf("?") >= 0 ? "&" : "?") + "app=" + encodeURIComponent(appName);
      }
      url += (url.indexOf("?") >= 0 ? "&" : "?") + "nolistcache=1";
      window.location.href = url;
    });
  }

  function open(opts) {
    opts = opts || {};
    var moduleName =
      opts.module ||
      (global.app && typeof app.getModuleName === "function"
        ? app.getModuleName()
        : "") ||
      "";
    var $anchor = opts.$anchor && opts.$anchor.length ? opts.$anchor : null;
    if (!$anchor) {
      notify("error", "Không tìm thấy nút cột.");
      return;
    }
    if ($openPanel && openAnchor === $anchor[0]) {
      closePicker();
      return;
    }
    var cvid = resolveCvId(opts.cvid);
    if (!cvid) {
      notify("error", "Không xác định được bộ lọc (view) hiện tại.");
      return;
    }

    if (app.helper && app.helper.showProgress) {
      app.helper.showProgress();
    }
    $.getJSON("index.php", {
      module: "Vtiger",
      action: "MkListColumnsMeta",
      source_module: moduleName,
      cvid: cvid,
    })
      .done(function (res) {
        if (app.helper && app.helper.hideProgress) {
          app.helper.hideProgress();
        }
        var meta = (res && res.result) || res || {};
        if (!meta || meta.success === false) {
          notify("error", (meta && meta.message) || "Không tải được danh sách cột.");
          return;
        }
        if (!meta.module) {
          meta.module = moduleName;
        }
        if (!meta.cvid) {
          meta.cvid = cvid;
        }
        var selected = (meta.fields || []).filter(function (f) {
          return f.selected;
        }).length;
        var max = parseInt(meta.max, 10) || MAX_DEFAULT;
        if (selected > max) {
          notify(
            "error",
            "Bộ lọc đang có " +
              selected +
              " cột (> " +
              max +
              "). Bỏ bớt rồi bấm Áp dụng để list gọn hơn.",
          );
        }
        buildPanel(meta, $anchor);
      })
      .fail(function () {
        if (app.helper && app.helper.hideProgress) {
          app.helper.hideProgress();
        }
        notify("error", "Không tải được danh sách cột.");
      });
  }

  global.MkSalesColumnPicker = {
    open: open,
    close: closePicker,
    MAX: MAX_DEFAULT,
  };
})(window, jQuery);
