/**
 * Tải file mẫu (CSV) cho các module có nút "Nhập dữ liệu".
 *
 * Vì sao không dùng thẻ <a download> thuần:
 *   - Khi server trả về HTML (session hết hạn, sai quyền, lỗi) thì trình duyệt
 *     vẫn tải file đó xuống và đặt tên là *.html ⇒ người dùng thấy file rác.
 *   - Cách này tải bằng fetch, kiểm tra Content-Type trước khi lưu, và báo lỗi
 *     rõ ràng bằng notification nếu server không trả về CSV.
 */
(function (global) {
  'use strict';

  function escapeHtml(s) {
    return String(s || '')
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");
  }

  function notify(msg, isError) {
    var safe = escapeHtml(msg).replace(/\\n/g, "\n").replace(/\n/g, "<br>");
    try {
      if (global.app && global.app.helper) {
        if (isError && global.app.helper.showErrorNotification) {
          global.app.helper.showErrorNotification({ message: safe });
          return;
        }
        if (!isError && global.app.helper.showSuccessNotification) {
          global.app.helper.showSuccessNotification({ message: safe });
          return;
        }
      }
    } catch (e) {}
    if (isError) {
      window.alert(msg);
    }
  }

  function parseFileName(disposition, fallback) {
    if (!disposition) {
      return fallback;
    }
    var utf8 = /filename\*\s*=\s*UTF-8''([^;]+)/i.exec(disposition);
    if (utf8 && utf8[1]) {
      try {
        return decodeURIComponent(utf8[1].trim().replace(/^["']|["']$/g, ''));
      } catch (e) {}
    }
    var plain = /filename\s*=\s*("([^"]*)"|([^;]+))/i.exec(disposition);
    if (plain) {
      var name = (plain[2] !== undefined ? plain[2] : plain[3] || '').trim();
      if (name) {
        return name.replace(/^["']|["']$/g, '');
      }
    }
    return fallback;
  }

  function saveBlob(blob, fileName) {
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = fileName;
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () {
      document.body.removeChild(a);
      URL.revokeObjectURL(url);
    }, 1500);
  }

  function downloadSample(url, fallbackName, btn) {
    var prevLabel = null;
    var labelEl = btn ? (btn.querySelector('.mk-leads-btn__txt') || btn.querySelector('.mk-ps-btn__txt')) : null;
    if (labelEl) {
      prevLabel = labelEl.textContent;
    }

    fetch(url, { method: 'GET', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (res) {
        var ctype = (res.headers.get('Content-Type') || '').toLowerCase();
        var disposition = res.headers.get('Content-Disposition') || '';
        var isCsv = ctype.indexOf('csv') !== -1 || ctype.indexOf('excel') !== -1 || ctype.indexOf('spreadsheet') !== -1;
        if (!res.ok || !isCsv) {
          // Server trả về JSON/HTML (sai quyền, hết session, lỗi) → đọc message để báo lỗi rõ ràng.
          return res.text().then(function (text) {
            var msg = '';
            try {
              var data = JSON.parse(text);
              msg = (data && (data.error || data.message)) || '';
              if (msg && typeof msg === 'object') {
                msg = msg.message || '';
              }
            } catch (e) {
              msg = '';
            }
            if (!msg) {
              msg = res.ok
                ? 'Server không trả về file mẫu. Phiên đăng nhập có thể đã hết hạn — vui lòng đăng nhập lại.'
                : 'Tải file mẫu thất bại (HTTP ' + res.status + ').';
            }
            throw new Error(msg);
          });
        }
        return res.blob().then(function (blob) {
          return { blob: blob, disposition: disposition };
        });
      })
      .then(function (data) {
        var fileName = parseFileName(data.disposition, fallbackName);
        if (!/\.(csv|xlsx|xls)$/i.test(fileName)) {
          fileName = fallbackName;
        }
        saveBlob(data.blob, fileName);
      })
      .catch(function (err) {
        notify((err && err.message) || 'Tải file mẫu thất bại.', true);
      })
      .then(function () {
        if (labelEl && prevLabel !== null) {
          labelEl.textContent = prevLabel;
        }
      });
  }

  function bind(anchor) {
    if (!anchor || anchor.getAttribute('data-mk-sample-bound') === '1') {
      return;
    }
    anchor.setAttribute('data-mk-sample-bound', '1');
    anchor.addEventListener('click', function (e) {
      e.preventDefault();
      var url = anchor.getAttribute('data-mk-sample-url') || anchor.getAttribute('href');
      if (!url) {
        return;
      }
      var fallback = anchor.getAttribute('data-mk-sample-name') || 'Import_Sample.csv';
      downloadSample(url, fallback, anchor);
    });
  }

  function init() {
    var anchors = document.querySelectorAll('a[data-mk-sample-url]');
    for (var i = 0; i < anchors.length; i++) {
      bind(anchors[i]);
    }
  }

  global.MkImportSample = { init: init, bind: bind, downloadSample: downloadSample };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})(window);
