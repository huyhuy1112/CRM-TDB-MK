(function () {
  "use strict";

  var ModernNotifications = {
    previousIds: [],
    lastRenderedNotificationId: 0,
    intervalId: null,
    sound: null,
    initialized: false,
    isFirstLoad: true, // Track first load to prevent sound on page reload
    selectedIds: {},
    soundEnabled: true,
    soundVolume: 0.7,
    lastListSignature: "",
    forceNextRender: false,
    activeFilter: "all",
    lastCategoryCounts: null,

    /* 5 nhóm giống Trung tâm thông báo — lọc tại chỗ trên chuông */
    BELL_CATEGORIES: [
      { key: "canh_bao", label: "Cảnh báo", icon: "fa-exclamation-triangle", color: "#e5484d", tint: "#fef2f2" },
      { key: "thong_bao", label: "Thông báo", icon: "fa-bell", color: "#3b82f6", tint: "#eff6ff" },
      { key: "lich_hen", label: "Lịch hẹn", icon: "fa-calendar-check-o", color: "#10b981", tint: "#ecfdf5" },
      { key: "cong_viec", label: "Việc cần xử lý", icon: "fa-tasks", color: "#f59e0b", tint: "#fffbeb" },
      { key: "da_xu_ly", label: "Đã xử lý", icon: "fa-check-circle", color: "#22c55e", tint: "#f0fdf4" },
    ],

    /* Modules hỗ trợ ghi cuộc gọi Last Touch (ModernApi mode=last_touch_call_log) */
    CALL_LOG_MODULES: {
      Leads: 1,
      Accounts: 1,
      Contacts: 1,
      Potentials: 1,
      ServiceContracts: 1,
    },

    init: function () {
      if (this.initialized) {
        return;
      }

      // Initialize sound with proper path
      this.initSound();

      // Combined list: load both unread/read together
      this.loadAllNotifications();

      // Poll for new unread notifications every 3 seconds
      this.intervalId = setInterval(function () {
        // Skip if tab is hidden to save resources
        if (document.hidden) {
          return;
        }
        ModernNotifications.loadAllNotifications();
      }, 60000);

      // Pause polling when tab hidden, resume when visible
      jQuery(document).on("visibilitychange", function () {
        if (document.hidden) {
          if (ModernNotifications.intervalId) {
            clearInterval(ModernNotifications.intervalId);
            ModernNotifications.intervalId = null;
          }
        } else {
          if (!ModernNotifications.intervalId) {
            ModernNotifications.loadAllNotifications();
            ModernNotifications.intervalId = setInterval(function () {
              if (document.hidden) return;
              ModernNotifications.loadAllNotifications();
            }, 60000);
          }
        }
      });

      // Hide legacy tabs UI (single list only)
      jQuery("#modern-notifications-tab-unread, #modern-notifications-tab-read")
        .closest(".nav-tabs")
        .hide();

      this.ensureFilterBar();
      this.bindActionHandlers();

      jQuery(document).on(
        "click",
        "#modern-notifications-view-all",
        function (e) {
          e.stopPropagation();
        }
      );

      /* Keep non-interactive clicks inside the panel from closing the Bootstrap dropdown. */
      jQuery("#modern-notifications-list")
        .off("click.modernNotificationsPanel")
        .on("click.modernNotificationsPanel", function (e) {
          if (
            jQuery(e.target).closest(
              "button, a, input, label, .modern-notification-checkbox-wrap, .modern-notifications-sound-toggle, .modern-notifications-filter-btn, .mk-nc-bell-actions, .mk-nc-quick-actions, .mk-nc-calllog-host, [data-nc-bell-done]"
            ).length
          ) {
            return;
          }
          e.stopPropagation();
        });

      this.initialized = true;
    },

    ensureFilterBar: function () {
      var $bar = jQuery("#modern-notifications-filter-bar");
      if ($bar.length) {
        return;
      }
      var $host = jQuery("#modern-notifications-list .modern-notifications-panel-header");
      if (!$host.length) {
        return;
      }
      var html =
        '<div class="modern-notifications-filter-bar" id="modern-notifications-filter-bar" role="tablist" aria-label="Lọc theo nhóm">' +
        '<button type="button" class="modern-notifications-filter-btn modern-notifications-cat-btn is-active" data-filter="all" title="Tất cả" style="--cat-color:#64748b;--cat-tint:#f1f5f9">' +
        '<i class="fa fa-th-list modern-notifications-cat-icon" aria-hidden="true"></i>' +
        '<span class="modern-notifications-cat-label">Tất cả</span>' +
        '<span class="modern-notifications-cat-badge" data-cat-count="all">0</span>' +
        "</button>";
      for (var i = 0; i < this.BELL_CATEGORIES.length; i++) {
        var c = this.BELL_CATEGORIES[i];
        html +=
          '<button type="button" class="modern-notifications-filter-btn modern-notifications-cat-btn" data-filter="' +
          this.escapeHtml(c.key) +
          '" title="' +
          this.escapeHtml(c.label) +
          '" style="--cat-color:' +
          this.escapeHtml(c.color) +
          ';--cat-tint:' +
          this.escapeHtml(c.tint) +
          '">' +
          '<i class="fa ' +
          this.escapeHtml(c.icon) +
          ' modern-notifications-cat-icon" aria-hidden="true"></i>' +
          '<span class="modern-notifications-cat-label">' +
          this.escapeHtml(c.label) +
          "</span>" +
          '<span class="modern-notifications-cat-badge" data-cat-count="' +
          this.escapeHtml(c.key) +
          '">0</span>' +
          "</button>";
      }
      html += "</div>";
      $host.append(html);
      var self = this;
      jQuery("#modern-notifications-filter-bar")
        .off("click.nkNotifFilter")
        .on("click.nkNotifFilter", ".modern-notifications-cat-btn", function (e) {
          e.preventDefault();
          e.stopPropagation();
          var f = String(jQuery(this).data("filter") || "all");
          /* Bấm lại chip đang active → về Tất cả */
          if (f !== "all" && self.activeFilter === f) {
            f = "all";
          }
          self.activeFilter = f;
          self.syncCategoryActiveState();
          self.forceNextRender = true;
          self.loadAllNotifications();
        });
      self.syncCategoryActiveState();
      if (self.lastCategoryCounts) {
        self.updateCategoryCounts(self.lastCategoryCounts);
      }
    },

    syncCategoryActiveState: function () {
      var active = this.activeFilter || "all";
      jQuery("#modern-notifications-filter-bar .modern-notifications-cat-btn").each(function () {
        var f = String(jQuery(this).data("filter") || "all");
        jQuery(this).toggleClass("is-active", f === active);
        jQuery(this).attr("aria-selected", f === active ? "true" : "false");
      });
    },

    updateCategoryCounts: function (counts) {
      this.lastCategoryCounts = counts || {};
      var map = this.lastCategoryCounts;
      var total = 0;
      for (var ck in map) {
        if (Object.prototype.hasOwnProperty.call(map, ck)) {
          total += Number(map[ck]) || 0;
        }
      }
      jQuery("#modern-notifications-filter-bar [data-cat-count]").each(function () {
        var key = String(jQuery(this).attr("data-cat-count") || "");
        var n = key === "all" ? total : Number(map[key]) || 0;
        jQuery(this).text(n > 99 ? "99+" : String(n));
        jQuery(this).toggleClass("is-zero", n <= 0);
        jQuery(this).toggleClass("has-count", n > 0);
      });
      this.syncCategoryActiveState();
    },

    bindActionHandlers: function () {
      var self = this;
      var $actions = jQuery(
        "#modern-notifications-mark-all-read, #modern-notifications-delete-selected, #modern-notifications-delete-all, #modern-notifications-sound-toggle"
      );
      if (!$actions.length) {
        return;
      }

      $actions
        .off("click.modernNotificationsActions")
        .on("click.modernNotificationsActions", function (e) {
          e.preventDefault();
          e.stopPropagation();
          var id = this.id;
          if (id === "modern-notifications-mark-all-read") {
            self.markAllAsRead();
          } else if (id === "modern-notifications-delete-selected") {
            self.deleteSelectedNotifications();
          } else if (id === "modern-notifications-delete-all") {
            self.deleteAllNotifications();
          } else if (id === "modern-notifications-sound-toggle") {
            self.toggleSoundPref();
          }
        });
    },

    applySoundPrefUI: function () {
      var btn = document.getElementById("modern-notifications-sound-toggle");
      var bell = document.getElementById("modern-notifications-bell");
      var on = !!this.soundEnabled;

      if (btn) {
        btn.setAttribute("aria-pressed", on ? "true" : "false");
        btn.classList.toggle("is-muted", !on);
        btn.title = on ? "Tắt âm thanh thông báo" : "Bật âm thanh thông báo";
        var ic = btn.querySelector(".modern-notifications-sound-ic");
        if (ic) {
          ic.className =
            "fa modern-notifications-sound-ic " +
            (on ? "fa-volume-up" : "fa-volume-off");
        }
      }

      // Bell icon in navbar shows muted state too.
      if (bell) {
        bell.classList.toggle("is-sound-muted", !on);
        bell.setAttribute("data-sound", on ? "on" : "off");
        var baseTitle =
          bell.getAttribute("data-title-base") ||
          bell.getAttribute("title") ||
          "Thông báo";
        if (!bell.getAttribute("data-title-base")) {
          // Strip previous mute suffix if reloading
          baseTitle = String(baseTitle).replace(/\s*\(đã tắt âm\)\s*$/i, "");
          bell.setAttribute("data-title-base", baseTitle);
        }
        var base = bell.getAttribute("data-title-base") || "Thông báo";
        bell.setAttribute(
          "title",
          on ? base : base + " (đã tắt âm)"
        );
        if (bell.getAttribute("aria-label")) {
          bell.setAttribute(
            "aria-label",
            on ? base : base + " — đã tắt âm thanh"
          );
        }
      }

      if (this.sound) {
        try {
          this.sound.volume = Math.max(
            0,
            Math.min(1, Number(this.soundVolume) || 0.7)
          );
        } catch (e) {}
      }
    },

    toggleSoundPref: function () {
      var self = this;
      var next = !this.soundEnabled;
      jQuery.ajax({
        url: "index.php?module=Vtiger&action=Notifications&mode=setSoundPref",
        type: "POST",
        dataType: "json",
        cache: false,
        xhrFields: { withCredentials: true },
        data: {
          sound_enabled: next ? "1" : "0",
          volume: self.soundVolume,
        },
        success: function (response) {
          if (response && response.success) {
            self.soundEnabled = !!response.sound_enabled;
            if (typeof response.volume !== "undefined") {
              self.soundVolume = Number(response.volume) || 0.7;
            }
            self.applySoundPrefUI();
          }
        },
      });
    },

    checkUnreadCountOnly: function () {
      var self = this;
      var filter = self.activeFilter || "all";
      var url =
        "index.php?module=Vtiger&action=Notifications&type=all&filter=" +
        encodeURIComponent(filter);

      jQuery.ajax({
        url: url,
        type: "GET",
        dataType: "json",
        cache: false, // Prevent Chrome cache issues
        xhrFields: {
          withCredentials: true, // Ensure cookies are sent (required for Chrome)
        },
        success: function (response) {
          if (response && response.success) {
            self.updateNotificationBadge(response.unreadCount || 0);
            // Check for new notifications to play sound and shake bell
            // Only after first load to prevent sound on page reload
            if (!self.isFirstLoad && response.list && response.list.length > 0) {
              // Only consider unread notifications for "new" detection
              self.checkForNewNotifications(
                response.list.filter(function (n) {
                  return String(n.is_read) === "0";
                })
              );
            } else if (self.isFirstLoad && response.list && response.list.length > 0) {
              // On first load, initialize previousIds without playing sound
              for (var i = 0; i < response.list.length; i++) {
                if (self.previousIds.indexOf(response.list[i].id) === -1) {
                  self.previousIds.push(response.list[i].id);
                }
              }
              self.isFirstLoad = false;
              var unreadOnFirst = response.list.filter(function (n) {
                return String(n.is_read) === "0";
              });
              self.maybeShowPendingR1Popup(unreadOnFirst, { playSound: false });
            }
          }
        },
        error: function (xhr, status, error) {
          // Log error for debugging
          console.warn(
            "[ModernNotifications] Error loading unread count:",
            status,
            error
          );
        },
      });
    },

    verifyNotificationSound: function (soundPath) {
      var self = this;
      // Use relative path for fetch (works better with same-origin)
      // CRITICAL: Use _v2 to bust browser cache of old invalid file
      var relativePath = "layouts/v7/modules/Vtiger/resources/sounds/notification_v2.mp3";

      // Check if fetch API is available
      if (typeof fetch === "undefined") {
        console.warn(
          "[NotificationSound] ❌ Fetch API not available (old browser)"
        );
        return;
      }

      fetch(relativePath, { method: "HEAD" })
        .then(function (res) {
          // Log HTTP status for debugging
          console.log(
            "[NotificationSound] 📡 HTTP Status:",
            res.status,
            res.statusText
          );

          if (!res.ok) {
            console.warn(
              "[NotificationSound] ❌ File not found (HTTP " +
                res.status +
                "):",
              relativePath
            );
            console.warn(
              "[NotificationSound] 💡 Check: File exists at",
              soundPath
            );
            return;
          }

          // Log Content-Type header
          var contentType = res.headers.get("content-type") || "unknown";
          console.log(
            "[NotificationSound] 📄 Content-Type:",
            contentType
          );

          // Log Content-Length header
          var size = parseInt(res.headers.get("content-length") || "0", 10);
          console.log(
            "[NotificationSound] 📦 Content-Length:",
            size,
            "bytes"
          );

          if (size === 0) {
            console.warn(
              "[NotificationSound] ❌ Sound file is empty (0 bytes)"
            );
            console.warn(
              "[NotificationSound] 💡 This indicates a server configuration issue or invalid file"
            );
          } else if (size < 1024) {
            console.warn(
              "[NotificationSound] ⚠️ Sound file very small (likely invalid):",
              size,
              "bytes (expected > 1KB)"
            );
            console.warn(
              "[NotificationSound] 💡 File may be corrupted or placeholder. Valid MP3 should be > 1KB"
            );
          } else {
            console.log(
              "[NotificationSound] ✅ Sound file detected:",
              size,
              "bytes (" +
                (size / 1024).toFixed(2) +
                " KB)"
            );
            if (contentType.indexOf("audio") === -1 && contentType !== "unknown") {
              console.warn(
                "[NotificationSound] ⚠️ Content-Type is not audio/*:",
                contentType
              );
            }
          }
        })
        .catch(function (err) {
          console.warn(
            "[NotificationSound] ❌ Unable to access sound file:",
            err.message
          );
          console.warn(
            "[NotificationSound] 💡 Possible causes: CORS issue, path incorrect, or file missing"
          );
      });
    },

    initSound: function () {
      try {
        // Get base URL - try multiple methods
        var baseUrl = "";
        if (typeof _META !== "undefined" && _META.notifier) {
          // Try to extract base URL from Vtiger's _META
          var notifierUrl = _META.notifier;
          baseUrl = notifierUrl.substring(0, notifierUrl.lastIndexOf("/"));
        } else {
          // Fallback: construct from current location
          var pathParts = window.location.pathname.split("/");
          pathParts = pathParts.filter(function (part) {
            return part && part !== "index.php";
          });
          baseUrl = window.location.origin;
          if (pathParts.length > 0 && pathParts[0] !== "") {
            baseUrl += "/" + pathParts[0];
          }
        }

        // Remove trailing slash
        if (baseUrl.endsWith("/")) {
          baseUrl = baseUrl.slice(0, -1);
        }

        // CRITICAL: Use _v2 to bust browser cache of old invalid 169-byte file
        var soundPath =
          baseUrl +
          "/layouts/v7/modules/Vtiger/resources/sounds/notification_v2.mp3";

        console.log("[NotificationSound] 🔍 Initializing sound from:", soundPath);

        // Create Audio object
        this.sound = new Audio(soundPath);
        this.sound.volume = 0.7;
        this.sound.preload = "auto";

        var self = this;

        // Enhanced error handling for Audio object
        this.sound.onerror = function (e) {
          console.warn(
            "[NotificationSound] ❌ Audio failed to load or decode"
          );
          console.warn(
            "[NotificationSound] 💡 Check: File format (MP3), file corruption, or path issue"
          );
          if (self.sound.error) {
            var errorMsg = "";
            switch (self.sound.error.code) {
              case 1:
                errorMsg = "MEDIA_ERR_ABORTED";
                break;
              case 2:
                errorMsg = "MEDIA_ERR_NETWORK";
                break;
              case 3:
                errorMsg = "MEDIA_ERR_DECODE";
                break;
              case 4:
                errorMsg = "MEDIA_ERR_SRC_NOT_SUPPORTED";
                break;
              default:
                errorMsg = "Unknown error";
            }
            console.warn(
              "[NotificationSound] Error code:",
              self.sound.error.code,
              "(" + errorMsg + ")"
            );
          }
        };

        this.sound.oncanplaythrough = function () {
          console.log(
            "[NotificationSound] ✅ Audio loaded and ready to play"
          );
        };

        // Verify sound file exists and has valid size
        this.verifyNotificationSound(soundPath);

        // Preload sound on user interaction (required by browsers for autoplay)
        // CRITICAL: preloadSound() must NEVER throw - wrap all operations in try/catch
        var preloadSound = function () {
          try {
            if (!self.sound) {
              console.warn(
                "[NotificationSound] ⚠️ Cannot preload: Audio object not initialized"
              );
              return;
            }

            // CRITICAL: load() may not return a Promise in all browsers
            // Never call .then() directly - always check if Promise exists
            var loadResult = self.sound.load();
            if (loadResult && typeof loadResult.then === "function") {
              loadResult
                .then(function () {
                  console.log(
                    "[NotificationSound] ✅ Sound preloaded successfully"
                  );
                })
                .catch(function (e) {
                  console.warn(
                    "[NotificationSound] ❌ Sound preload failed:",
                    e.message
                  );
                });
            } else {
              // load() returned undefined or non-Promise - this is OK, just log
              console.log(
                "[NotificationSound] ℹ️ Sound load() called (non-Promise return)"
              );
            }
          } catch (e) {
            // CRITICAL: Never let preload crash the system
            console.warn(
              "[NotificationSound] ❌ Preload exception (non-fatal):",
              e.message
            );
          } finally {
            // Always clean up event listeners
          document.removeEventListener("click", preloadSound);
          document.removeEventListener("touchstart", preloadSound);
          document.removeEventListener("keydown", preloadSound);
            document.removeEventListener("mousedown", preloadSound);
          }
        };
        document.addEventListener("click", preloadSound, { once: true });
        document.addEventListener("touchstart", preloadSound, { once: true });
        document.addEventListener("keydown", preloadSound, { once: true });
        document.addEventListener("mousedown", preloadSound, { once: true });
      } catch (e) {
        console.warn(
          "[NotificationSound] ❌ Sound initialization failed:",
          e.message
        );
        console.warn("[NotificationSound] Stack:", e.stack);
      }
    },

    loadAllNotifications: function () {
      var self = this;
      self.ensureFilterBar();
      var filter = self.activeFilter || "all";
      var url =
        "index.php?module=Vtiger&action=Notifications&type=all&filter=" +
        encodeURIComponent(filter);
      jQuery.ajax({
        url: url,
        type: "GET",
        dataType: "json",
        cache: false, // Prevent Chrome cache issues
        xhrFields: {
          withCredentials: true, // Ensure cookies are sent (required for Chrome)
        },
        success: function (response) {
          if (response && response.success) {
            if (typeof response.sound_enabled !== "undefined") {
              self.soundEnabled = !!response.sound_enabled;
            }
            if (typeof response.volume !== "undefined") {
              self.soundVolume = Number(response.volume) || 0.7;
            }
            self.applySoundPrefUI();
            self.updateAllUI(response);
            var unreadList = (response.list || []).filter(function (n) {
              return String(n.is_read) === "0";
            });
              if (!self.isFirstLoad) {
              self.checkForNewNotifications(unreadList);
              } else {
              if (unreadList.length > 0) {
                for (var i = 0; i < unreadList.length; i++) {
                  self.previousIds.push(String(unreadList[i].id));
                  }
                }
                self.isFirstLoad = false;
              // Mọi trang: nếu còn R1 chưa đọc thì hiện popup ngay (sales không chỉ ở Leads).
              self.maybeShowPendingR1Popup(unreadList, { playSound: false });
            }
          }
        },
        error: function (xhr, status, error) {
          // Log error for debugging
          console.warn(
            "[ModernNotifications] Error loading unread notifications:",
            status,
            error,
            xhr.status
          );
        },
      });
    },

    updateNotificationBadge: function (count) {
      var badge = document.getElementById("modern-notifications-count");
      if (!badge) return;

      var markAllBtn = document.getElementById(
        "modern-notifications-mark-all-read"
      );
      var headerUnread = document.getElementById(
        "modern-notifications-header-badge"
      );
      var countNum = Number(count) || 0;

      if (countNum > 0) {
        badge.textContent = countNum;
        badge.style.display = "";
        if (markAllBtn) {
          markAllBtn.style.display = "";
        }
        if (headerUnread) {
          headerUnread.textContent = countNum + " NEW";
          headerUnread.style.display = "";
        }
      } else {
        badge.textContent = "";
        badge.style.display = "none";
        if (markAllBtn) {
          markAllBtn.style.display = "none";
        }
        if (headerUnread) {
          headerUnread.textContent = "";
          headerUnread.style.display = "none";
        }
      }
    },

    buildListSignature: function (list, unreadCount) {
      var parts = [String(unreadCount || 0)];
      for (var i = 0; i < (list || []).length; i++) {
        var n = list[i] || {};
        parts.push(
          String(n.id) +
            ":" +
            String(n.is_read) +
            ":" +
            String(n.notif_type || "") +
            ":" +
            String(n.message || "").slice(0, 80)
        );
      }
      return parts.join("|");
    },

    updateAllUI: function (response) {
      var list = response.list || [];
      var itemsContainer = jQuery("#modern-notifications-items");
      var emptyMsg = jQuery("#modern-notifications-empty-unread");
      var readEmpty = jQuery("#modern-notifications-empty-read");
      var actionsContainer = jQuery("#modern-notifications-actions");

      // single list: use unread empty as the only empty state
      readEmpty.hide();
      this.updateNotificationBadge(response.unreadCount || 0);
      this.ensureFilterBar();
      if (response.counts) {
        this.updateCategoryCounts(response.counts);
      }

      // Skip full re-paint when poll returns identical list — fixes flicker.
      var signature =
        this.buildListSignature(list, response.unreadCount) +
        "|f:" +
        String(this.activeFilter || "all") +
        "|c:" +
        JSON.stringify(response.counts || {});
      if (!this.forceNextRender && signature === this.lastListSignature) {
        return;
      }
      this.forceNextRender = false;
      this.lastListSignature = signature;

      itemsContainer.empty();
      if (list.length === 0) {
        emptyMsg.show();
        itemsContainer.hide();
        actionsContainer.hide();
        return;
      }
      emptyMsg.hide();
      itemsContainer.show();
      itemsContainer.css({ display: "flex", "flex-direction": "column" });
      actionsContainer.show();

      for (var i = 0; i < list.length; i++) {
        var isRead = String(list[i].is_read) === "1";
        this.renderNotificationItem(list[i], itemsContainer[0], isRead);
      }
      this.updateDeleteButtonState();
    },

    decodeHtmlEntities: function (text) {
      if (!text) return "";
      var textarea = document.createElement("textarea");
      textarea.innerHTML = text;
      return textarea.value;
    },

    /** First line vs remainder for two-line layout (no API change). */
    splitMessageForDisplay: function (message) {
      if (!message) {
        return { title: "", body: "" };
      }
      var parts = message.split(/\r?\n/);
      var title = (parts[0] || "").trim();
      var body = parts.slice(1).join("\n").trim();
      return { title: title, body: body };
    },

    highlightKeywords: function (text) {
      if (!text) return "";

      // Keywords to highlight with their colors
      // IMPORTANT: Longer patterns must come first to avoid partial matches
      // Each keyword has a UNIQUE color for easy identification
      var keywords = [
        { pattern: /Project Task:/gi, color: "#f39c12", fontWeight: "bold" }, // Vàng
        { pattern: /Organization:/gi, color: "#8e44ad", fontWeight: "bold" }, // Tím
        { pattern: /Ticket:/gi, color: "#e67e22", fontWeight: "bold" }, // Cam
        { pattern: /Contact:/gi, color: "#27ae60", fontWeight: "bold" }, // Xanh lá đậm
        { pattern: /Opportunity:/gi, color: "#1abc9c", fontWeight: "bold" }, // Xanh ngọc
        { pattern: /Task:/gi, color: "#3498db", fontWeight: "bold" }, // Xanh dương
        { pattern: /Event:/gi, color: "#e74c3c", fontWeight: "bold" }, // Đỏ
        { pattern: /Project:/gi, color: "#9b59b6", fontWeight: "bold" }, // Tím đậm
      ];

      var result = text;

      // Apply highlights in order (longer patterns first to avoid conflicts)
      keywords.forEach(function (keyword) {
        // Use a more robust replacement that preserves the matched text
        result = result.replace(keyword.pattern, function (match) {
          return (
            '<span class="notification-keyword" data-keyword="' +
            match.toLowerCase().replace(":", "") +
            '" style="color: ' +
            keyword.color +
            " !important; font-weight: " +
            keyword.fontWeight +
            ' !important; display: inline;">' +
            match +
            "</span>"
          );
        });
      });

      return result;
    },

    resolveNotifType: function (notif, message) {
      if (notif && notif.notif_type) {
        return String(notif.notif_type);
      }
      var m = message || "";
      if (/\[\[mk_r1:/i.test(m) || /^R1\s*·/i.test(m)) return "r1";
      if (String(notif && notif.id).indexOf("cskh:") === 0) return "cskh";
      if (/đã nhắc đến bạn/i.test(m)) return "mention";
      if (/được assign|được giao|assigned/i.test(m)) return "assign";
      // Chỉ CSKH thật — "sắp đến hạn" thuộc reminder (Báo giá/HĐ), không gắn CSKH
      if (/Cần CSKH|Cần chăm sóc|Không tương tác/i.test(m) || /\bR\d{1,2}\b/.test(m))
        return "cskh";
      if (/sắp đến hạn|sắp hết hạn|deadline/i.test(m)) return "reminder";
      return "other";
    },

    typeMeta: function (type) {
      var map = {
        cskh: { label: "CSKH", icon: "fa-heartbeat", cls: "type-cskh" },
        payment: { label: "Thu tiền", icon: "fa-money", cls: "type-payment" },
        mention: { label: "Mention", icon: "fa-at", cls: "type-mention" },
        assign: { label: "Assign", icon: "fa-user-plus", cls: "type-assign" },
        reminder: { label: "Nhắc", icon: "fa-clock-o", cls: "type-reminder" },
        r1: { label: "R1", icon: "fa-phone", cls: "type-r1" },
        other: { label: "TB", icon: "fa-bell-o", cls: "type-other" },
      };
      return map[type] || map.other;
    },

    parseR1Marker: function (message) {
      var m = String(message || "").match(/\[\[mk_r1:([^\]]+)\]\]/i);
      if (!m) return null;
      var out = {};
      String(m[1])
        .split(";")
        .forEach(function (pair) {
          var parts = pair.split("=");
          if (parts.length >= 2) {
            out[parts[0].trim()] = parts.slice(1).join("=").trim();
          }
        });
      if (!out.leadId) return null;
      return out;
    },

    stripR1Marker: function (message) {
      return String(message || "")
        .replace(/\s*\[\[mk_r1:[^\]]+\]\]\s*/gi, "\n")
        .replace(/\n{3,}/g, "\n\n")
        .trim();
    },

    submitR1Action: function (leadId, action, btn, moduleName, flowName, opts) {
      var self = this;
      var mod = moduleName || "Leads";
      var flow = flowName || "offline";
      opts = opts || {};
      if (action === "hen_goi_lai") {
        /* Hẹn gọi lại → mở modal chọn lịch trước khi ghi. */
        this.openScheduleCallbackModal(leadId, btn, mod, flow);
        return;
      }
      if (btn) {
        btn.disabled = true;
        btn.classList.add("is-loading");
      }
      jQuery.ajax({
        url: "index.php?module=Leads&action=ModernApi",
        type: "POST",
        dataType: "json",
        data: {
          mode: "r1_notif_action",
          id: leadId,
          record: leadId,
          payload: JSON.stringify({
            action: action,
            leadId: leadId,
            module: mod,
            flow: flow,
          }),
        },
        success: function (resp) {
          var ok = resp && (resp.success === true || (resp.result && resp.result.success));
          var result = resp && resp.result ? resp.result : resp;
          if (!ok) {
            var err =
              (result && result.error) ||
              (resp && resp.error && resp.error.message) ||
              "Không xử lý được";
            if (app.helper && app.helper.showErrorNotification) {
              app.helper.showErrorNotification({ message: err });
            } else {
              self.notifyError(err);
            }
            if (btn) {
              btn.disabled = false;
              btn.classList.remove("is-loading");
            }
            return;
          }
          self.dismissR1Popup();
          if (app.helper && app.helper.showSuccessNotification) {
            app.helper.showSuccessNotification({
              message: (result && result.message) || "Đã cập nhật R1",
            });
          }
          /* Đã xác nhận → mở List + sáng dòng khách hàng (mk_focus). */
          if (
            (action === "da_xac_nhan" || action === "confirmed") &&
            result &&
            (result.focus_url || result.detail_url)
          ) {
            window.location.href = result.focus_url || result.detail_url;
            return;
          }
          self.forceNextRender = true;
          self.loadAllNotifications();
        },
        error: function () {
          if (btn) {
            btn.disabled = false;
            btn.classList.remove("is-loading");
          }
          if (app.helper && app.helper.showErrorNotification) {
            app.helper.showErrorNotification({ message: "Lỗi mạng — thử lại" });
          }
        },
      });
    },

    /**
     * Modal chọn lịch hẹn gọi lại (chuông R1) — chọn ngày + giờ rồi lưu.
     */
    openScheduleCallbackModal: function (leadId, btn, moduleName, flowName) {
      var self = this;
      var mod = moduleName || "Leads";
      var flow = flowName || "offline";
      var defaultVal = this.defaultCallbackDateTimeValue();
      var html =
        '<div class="mk-nc-calllog__backdrop" data-nc-cl-action="close"></div>' +
        '<div class="mk-nc-calllog__dialog">' +
        '<div class="mk-nc-calllog__head">' +
        '<span class="mk-nc-calllog__icon" aria-hidden="true"><i class="fa fa-calendar-check-o"></i></span>' +
        "<div><h3>Hẹn gọi lại</h3><p>Chọn thời gian gọi lại khách. Hệ thống sẽ ghi vào lịch sử chăm sóc và nhắc chuông đúng giờ.</p></div>" +
        '<button type="button" class="mk-nc-calllog__x" data-nc-cl-action="close" aria-label="Đóng">&times;</button>' +
        "</div>" +
        '<div class="mk-nc-calllog__body">' +
        '<label class="mk-nc-calllog__label" for="mk-nc-cb-when">Thời gian gọi lại <span class="mk-nc-calllog__req">*</span></label>' +
        '<input id="mk-nc-cb-when" class="mk-nc-calllog__input" type="datetime-local" data-nc-cl-error-field value="' +
        this.escapeHtml(defaultVal) +
        '" />' +
        '<label class="mk-nc-calllog__label" for="mk-nc-cb-note">Ghi chú (tuỳ chọn)</label>' +
        '<textarea id="mk-nc-cb-note" class="mk-nc-calllog__note" rows="3" placeholder="Ví dụ: Khách bận buổi sáng, hẹn gọi lại sau 15h"></textarea>' +
        '<p class="mk-nc-calllog__hint">Lịch chăm sóc: <strong>Chăm sóc khách hàng → Hoạt động</strong> sẽ hiện dòng “Hẹn gọi lại”.</p>' +
        '<p class="mk-nc-calllog__error" data-nc-cl-error role="alert" hidden></p>' +
        "</div>" +
        '<div class="mk-nc-calllog__foot">' +
        '<button type="button" class="mk-nc-calllog__btn" data-nc-cl-action="close">Hủy</button>' +
        '<button type="button" class="mk-nc-calllog__btn mk-nc-calllog__btn--primary" data-nc-cl-action="save"><i class="fa fa-check" aria-hidden="true"></i> Lưu lịch hẹn</button>' +
        "</div></div>";

      var host = this.openBellDialog({
        mode: "schedule_callback",
        extraClass: "mk-nc-calllog--schedule",
        ariaLabel: "Hẹn gọi lại",
        html: html,
        module: mod,
        recordId: leadId,
        flow: flow,
        btn: btn,
        focusId: "mk-nc-cb-when",
      });
      return host;
    },

    /**
     * Giá trị mặc định cho input datetime-local: ngày mai 09:00 (nếu đã qua thì lấy mai).
     */
    defaultCallbackDateTimeValue: function () {
      try {
        var d = new Date();
        d.setDate(d.getDate() + 1);
        d.setHours(9, 0, 0, 0);
        var pad = function (n) {
          return String(n).length < 2 ? "0" + n : String(n);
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
      } catch (e) {
        return "";
      }
    },

    /**
     * Lưu lịch hẹn gọi lại đã chọn.
     */
    submitScheduleCallback: function (modal) {
      var self = this;
      if (!modal) return;
      var leadId = modal._mkRecordId;
      var mod = modal._mkModule || "Leads";
      var flow = modal._mkFlow || "offline";
      var btn = modal._mkBtn;
      if (!leadId) return;
      var whenEl = document.getElementById("mk-nc-cb-when");
      var noteEl = document.getElementById("mk-nc-cb-note");
      var raw = whenEl ? String(whenEl.value || "").trim() : "";
      var note = noteEl ? String(noteEl.value || "").trim() : "";
      if (!raw) {
        self.setBellDialogError(modal, "Vui lòng chọn thời gian gọi lại.");
        return;
      }
      var ts = Date.parse(raw);
      if (isNaN(ts)) {
        self.setBellDialogError(modal, "Thời gian không hợp lệ.");
        return;
      }
      if (ts <= Date.now()) {
        self.setBellDialogError(modal, "Thời gian gọi lại phải sau thời điểm hiện tại.");
        return;
      }
      self.setBellDialogError(modal, "");
      var saveBtn = modal.querySelector('[data-nc-cl-action="save"]');
      if (saveBtn) saveBtn.disabled = true;
      if (btn) {
        btn.disabled = true;
        btn.classList.add("is-loading");
      }
      /* Gửi Y-m-d H:i:s — backend normalizeCallbackDateTime xử lý. */
      var d = new Date(ts);
      var pad = function (n) {
        return String(n).length < 2 ? "0" + n : String(n);
      };
      var callbackAt =
        d.getFullYear() +
        "-" +
        pad(d.getMonth() + 1) +
        "-" +
        pad(d.getDate()) +
        " " +
        pad(d.getHours()) +
        ":" +
        pad(d.getMinutes()) +
        ":00";

      jQuery
        .ajax({
          url: "index.php?module=Leads&action=ModernApi",
          type: "POST",
          dataType: "json",
          cache: false,
          xhrFields: { withCredentials: true },
          data: {
            mode: "r1_notif_action",
            id: leadId,
            record: leadId,
            payload: JSON.stringify({
              action: "hen_goi_lai",
              leadId: leadId,
              module: mod,
              flow: flow,
              callback_at: callbackAt,
              note: note,
            }),
          },
        })
        .done(function (resp) {
          var ok = resp && (resp.success === true || (resp.result && resp.result.success));
          var result = resp && resp.result ? resp.result : resp;
          if (!ok) {
            var err =
              (result && result.error) ||
              (resp && resp.error && resp.error.message) ||
              "Không lưu được lịch hẹn.";
            self.setBellDialogError(modal, String(err));
            if (saveBtn) saveBtn.disabled = false;
            if (btn) {
              btn.disabled = false;
              btn.classList.remove("is-loading");
            }
            return;
          }
          self.closeCallLogModal();
          self.dismissR1Popup();
          var label = (result && result.callback_at_label) || "";
          if (app.helper && app.helper.showSuccessNotification) {
            app.helper.showSuccessNotification({
              message:
                "Đã hẹn gọi lại" +
                (label ? " · " + label : "") +
                ". Lịch sẽ hiện trong Chăm sóc khách hàng.",
            });
          }
          /* Mở List + sáng dòng khách hàng (mk_focus). */
          var url = (result && (result.focus_url || result.detail_url)) || "";
          if (url) {
            window.location.href = url;
            return;
          }
          self.forceNextRender = true;
          self.loadAllNotifications();
        })
        .fail(function () {
          if (saveBtn) saveBtn.disabled = false;
          if (btn) {
            btn.disabled = false;
            btn.classList.remove("is-loading");
          }
          self.setBellDialogError(modal, "Không kết nối được máy chủ.");
        });
    },

    /**
     * R1 trên chuông/popup: không còn khóa cứng Hẹn gọi lại / Đã xác nhận.
     * Chỉ 1 nút mở list khách + sáng dòng — sale thao tác trên form chăm sóc.
     */
    buildR1ActionsHtml: function (leadId, moduleName, flowName) {
      var url = this.listUrlForModule(moduleName || "Leads", leadId);
      return (
        '<div class="mk-r1-actions" data-r1-lead="' +
        leadId +
        '" data-r1-module="' +
        this.escapeHtml(moduleName || "Leads") +
        '" data-r1-flow="' +
        this.escapeHtml(flowName || "offline") +
        '">' +
        '<a class="mk-r1-btn mk-r1-btn--primary" href="' +
        this.escapeHtml(url) +
        '" data-r1-open-list="1">Mở khách hàng</a>' +
        "</div>"
      );
    },

    ensureR1PopupHost: function () {
      if (jQuery("#mk-r1-popup-host").length) return;
      jQuery("body").append(
        '<div id="mk-r1-popup-host" class="mk-r1-popup-host" aria-live="polite"></div>'
      );
      var self = this;
      jQuery(document)
        .off("click.mkR1Popup")
        .on("click.mkR1Popup", "#mk-r1-popup-host [data-r1-open-list]", function (e) {
          e.preventDefault();
          e.stopPropagation();
          var href = jQuery(this).attr("href");
          self.dismissR1Popup();
          if (href) {
            window.location.href = href;
          }
        })
        .on("click.mkR1Popup", "#mk-r1-popup-host [data-r1-dismiss]", function (e) {
          e.preventDefault();
          e.stopPropagation();
          self.dismissR1Popup();
        });
    },

    showR1Popup: function (notif) {
      this.ensureR1PopupHost();
      var message = this.decodeHtmlEntities(notif.message || "");
      var meta = this.parseR1Marker(message);
      if (!meta) return;
      var clean = this.stripR1Marker(message);
      var split = this.splitMessageForDisplay(clean);
      var mod = meta.module || "Leads";
      var flow = meta.flow || "offline";
      var flowBadge =
        flow === "gd14" ? "990k" : flow === "online" ? "Online" : "Offline";
      var $host = jQuery("#mk-r1-popup-host");
      /* Không khóa cứng Hẹn gọi lại / Đã xác nhận — chỉ mở list khách để sale chăm sóc linh hoạt. */
      $host.html(
        '<div class="mk-r1-popup is-enter" role="dialog" aria-label="Nhắc R1" aria-modal="true">' +
          '<button type="button" class="mk-r1-popup__x" data-r1-dismiss="1" aria-label="Đóng">×</button>' +
          '<div class="mk-r1-popup__badge"><i class="fa fa-phone"></i> R1 · ' +
          this.escapeHtml(flowBadge) +
          " · Chưa gọi</div>" +
          '<h3 class="mk-r1-popup__title">' +
          this.escapeHtml(split.title || "Nhắc gọi lại") +
          "</h3>" +
          (split.body
            ? '<p class="mk-r1-popup__body">' +
              this.escapeHtml(split.body).replace(/\n/g, "<br>") +
              "</p>"
            : "") +
          '<p class="mk-r1-popup__hint">Mở khách hàng → chăm sóc: Hẹn gọi lại hoặc Hoàn thành.</p>' +
          this.buildR1ActionsHtml(meta.leadId, mod, flow) +
          "</div>"
      );
      requestAnimationFrame(function () {
        $host.find(".mk-r1-popup").addClass("is-visible").removeClass("is-enter");
      });
    },

    dismissR1Popup: function () {
      var $card = jQuery("#mk-r1-popup-host .mk-r1-popup");
      if (!$card.length) return;
      $card.removeClass("is-visible").addClass("is-leave");
      setTimeout(function () {
        jQuery("#mk-r1-popup-host").empty();
      }, 280);
    },

    escapeHtml: function (text) {
      return String(text || "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    },

    withSalesApp: function (module, url) {
      var needs = {
        ServiceContracts: true,
        Contacts: true,
        Accounts: true,
        Quotes: true,
        SalesOrder: true,
        Invoice: true,
        Potentials: true,
      };
      if (!url || !needs[module] || /(?:^|[?&])app=/.test(url)) {
        return url;
      }
      return url + (url.indexOf("?") >= 0 ? "&" : "?") + "app=SALES";
    },

    /**
     * Link chuông → List + focus record (không vào Detail).
     */
    listUrlForModule: function (module, recordId) {
      module = String(module || "").replace(/[^A-Za-z0-9_]/g, "");
      recordId = String(recordId || "").trim();
      if (!module) {
        return "index.php?module=Home&view=NoticeCenter&app=MANAGEMENT";
      }
      var appMap = {
        Leads: "SALES",
        Contacts: "SALES",
        Accounts: "SALES",
        Quotes: "SALES",
        SalesOrder: "SALES",
        Invoice: "SALES",
        Potentials: "SALES",
        ServiceContracts: "SALES",
        Warehouse: "INVENTORY",
        HelpDesk: "SUPPORT",
        Calendar: "MANAGEMENT",
      };
      if (module === "Warehouse") {
        if (!recordId || recordId === "0" || /^\d+$/.test(recordId)) {
          var whList = "index.php?module=Warehouse&view=WhList&app=INVENTORY";
          if (recordId && /^\d+$/.test(recordId) && recordId !== "0") {
            whList += "&stockid=" + encodeURIComponent(recordId);
          }
          return whList;
        }
        return (
          "index.php?module=Warehouse&view=WhDetail&app=INVENTORY&whId=" +
          encodeURIComponent(recordId)
        );
      }
      var app = appMap[module] || "";
      var url = "index.php?module=" + module + "&view=List";
      if (app) {
        url += "&app=" + app;
      }
      if (!recordId || recordId === "0") {
        return url;
      }
      if (module === "Leads") {
        return url + "&mk_focus=" + encodeURIComponent(recordId);
      }
      /* Quotes: list hỗ trợ mk_focus (tô sáng dòng) — mk_open_record không có tác dụng. */
      if (module === "Quotes") {
        return url + "&mk_focus=" + encodeURIComponent(recordId);
      }
      return url + "&mk_open_record=" + encodeURIComponent(recordId);
    },

    /**
     * Nếu backend trả Detail cũ → đổi sang List focus.
     */
    toListFocusUrl: function (module, recordId, url, notifType) {
      url = String(url || "");
      notifType = String(notifType || "");
      // CSKH → luôn Lead list
      if (notifType === "cskh") {
        return this.listUrlForModule("Leads", recordId);
      }
      if (!url) {
        return this.listUrlForModule(module, recordId);
      }
      if (/module=Warehouse/i.test(url)) {
        return this.listUrlForModule("Warehouse", recordId);
      }
      if (/(?:^|[?&])view=List(?:&|$)/.test(url) || /view=WhList|view=WhDetail/i.test(url)) {
        return this.withSalesApp(module, url);
      }
      if (/(?:^|[?&])view=Detail(?:&|$)/.test(url) && recordId) {
        return this.listUrlForModule(module, recordId);
      }
      return this.withSalesApp(module, url);
    },

    /**
     * Thao tác nhanh trên thẻ chuông.
     * - Cảnh báo / Thông báo / Lịch hẹn: không nút Xem/Xóa (click thẻ → list + sáng dòng).
     * - Việc cần xử lý / Đã xử lý: chỉ còn nút Xóa.
     */
    buildQuickActionsHtml: function (notif, opts) {
      opts = opts || {};
      var notificationId = String(notif.id || "");
      var category = String(
        (notif && notif.category) || opts.category || ""
      ).toLowerCase();
      var allowDelete =
        category === "cong_viec" || category === "da_xu_ly";
      if (!allowDelete || !notificationId) {
        return '<div class="mk-nc-quick-actions mk-nc-quick-actions--empty"></div>';
      }
      return (
        '<div class="mk-nc-quick-actions">' +
        '<button type="button" class="mk-nc-qa mk-nc-qa--delete" data-nc-qa="delete" data-nc-qa-id="' +
        this.escapeHtml(notificationId) +
        '" title="Xóa thông báo"><i class="fa fa-trash" aria-hidden="true"></i><span>Xóa</span></button>' +
        "</div>"
      );
    },

    /**
     * Modal ghi cuộc gọi Last Touch (dùng chung cho mọi module hỗ trợ).
     */
    ensureCallLogModal: function () {
      var self = this;
      var $host = jQuery("#mk-nc-calllog-host");
      if ($host.length) {
        return $host;
      }
      $host = jQuery(
        '<div id="mk-nc-calllog-host" class="mk-nc-calllog-host" aria-live="polite"></div>'
      );
      jQuery("body").append($host);

      // Bind trực tiếp trên host + stopPropagation để Bootstrap không đóng dropdown chuông.
      $host
        .off("click.mkNcCallLog")
        .on("click.mkNcCallLog", "[data-nc-cl-action]", function (e) {
          e.preventDefault();
          e.stopPropagation();
          var action = jQuery(this).attr("data-nc-cl-action");
          var modal = document.getElementById("mk-nc-calllog-modal");
          if (!modal) return;
          if (action === "close") {
            self.closeCallLogModal();
            return;
          }
          if (action === "save") {
            self.submitBellDialog(modal);
          }
        });

      return $host;
    },

    /**
     * Mở modal dùng chung cho chuông (Bootstrap-style, KHÔNG dùng window.prompt).
     * mode: 'call' (ghi cuộc gọi) | 'resolve' (đánh dấu đã xử lý)
     */
    openBellDialog: function (opts) {
      var self = this;
      opts = opts || {};
      var $host = this.ensureCallLogModal();
      var id = "mk-nc-calllog-modal";
      var old = document.getElementById(id);
      if (old) old.parentNode.removeChild(old);

      var wrap = document.createElement("div");
      wrap.id = id;
      wrap.className = "mk-nc-calllog" + (opts.extraClass ? " " + opts.extraClass : "");
      wrap.setAttribute("role", "dialog");
      wrap.setAttribute("aria-modal", "true");
      wrap.setAttribute("aria-label", opts.ariaLabel || "Thông báo");
      wrap.innerHTML = opts.html || "";

      jQuery("#mk-nc-calllog-host").append(wrap);
      /* Bind trên wrap: stopPropagation giữ dropdown chuông, đồng thời xử lý action
         (không dựa jQuery delegate trên host — bị chặn bởi stopPropagation). */
      wrap.addEventListener("click", function (e) {
        e.stopPropagation();
        var t = e.target && e.target.closest ? e.target.closest("[data-nc-cl-action]") : null;
        if (!t) return;
        e.preventDefault();
        var action = t.getAttribute("data-nc-cl-action");
        if (action === "close") {
          self.closeCallLogModal();
          return;
        }
        if (action === "save") {
          self.submitBellDialog(wrap);
        }
      });
      /* Ctrl/Cmd + Enter để lưu nhanh khi đang gõ trong textarea */
      wrap.addEventListener("keydown", function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === "Enter") {
          e.preventDefault();
          self.submitBellDialog(wrap);
        }
      });

      wrap._mkMode = opts.mode || "call";
      wrap._mkModule = opts.module || "";
      wrap._mkRecordId = opts.recordId || "";
      wrap._mkNotificationId = opts.notificationId || "";
      wrap._mkFlow = opts.flow || "";
      wrap._mkBtn = opts.btn || null;
      wrap._mkLi = opts.li || null;

      if (opts.focusId) {
        var el = document.getElementById(opts.focusId);
        if (el && el.focus) {
          setTimeout(function () {
            el.focus();
          }, 40);
        }
      }
      return $host;
    },

    /** Báo lỗi kiểu CRM (toast). Không dùng window.alert (WinForms). */
    notifyError: function (message) {
      var msg = String(message || "");
      if (window.app && app.helper && app.helper.showErrorNotification) {
        app.helper.showErrorNotification({ message: msg });
        return;
      }
      /* Fallback: hiện toast nhẹ tự dựng, không dùng dialog WinForms */
      var $box = jQuery("#modern-notifications-toast");
      if (!$box.length) {
        $box = jQuery(
          '<div id="modern-notifications-toast" role="status" aria-live="polite"></div>'
        ).appendTo("body");
      }
      $box
        .stop(true, true)
        .text(msg)
        .addClass("is-visible")
        .fadeIn(120);
      clearTimeout(this._toastTimer);
      var self = this;
      this._toastTimer = setTimeout(function () {
        $box.removeClass("is-visible").fadeOut(220);
      }, 3200);
    },

    /** Báo thành công kiểu CRM (toast). */
    notifySuccess: function (message) {
      var msg = String(message || "");
      if (window.app && app.helper && app.helper.showSuccessNotification) {
        app.helper.showSuccessNotification({ message: msg });
        return;
      }
      var $box = jQuery("#modern-notifications-toast");
      if (!$box.length) {
        $box = jQuery(
          '<div id="modern-notifications-toast" role="status" aria-live="polite"></div>'
        ).appendTo("body");
      }
      $box
        .stop(true, true)
        .text(msg)
        .addClass("is-visible")
        .fadeIn(120);
      clearTimeout(this._toastTimer);
      this._toastTimer = setTimeout(function () {
        $box.removeClass("is-visible").fadeOut(220);
      }, 3200);
    },

    /** Điều phối lưu theo mode của modal. */
    submitBellDialog: function (modal) {
      if (!modal) return;
      var mode = modal._mkMode || "call";
      if (mode === "resolve") {
        this.submitResolveNote(modal);
        return;
      }
      if (mode === "schedule_callback") {
        this.submitScheduleCallback(modal);
        return;
      }
      this.submitCallLog(modal);
    },

    /** Hiện lỗi inline trong modal (thay cho window.alert). */
    setBellDialogError: function (modal, message) {
      if (!modal) return;
      var box = modal.querySelector("[data-nc-cl-error]");
      if (box) {
        box.textContent = message || "";
        box.hidden = !message;
      }
      var field = modal.querySelector("[data-nc-cl-error-field]");
      if (field) {
        field.classList.toggle("is-error", !!message);
        if (message && field.focus) {
          field.focus();
        }
      }
    },

    openCallLogModal: function (moduleName, recordId) {
      var self = this;
      var $host = this.ensureCallLogModal();
      var id = "mk-nc-calllog-modal";
      var old = document.getElementById(id);
      if (old) old.parentNode.removeChild(old);

      var wrap = document.createElement("div");
      wrap.id = id;
      wrap.className = "mk-nc-calllog";
      wrap.setAttribute("role", "dialog");
      wrap.setAttribute("aria-modal", "true");
      wrap.setAttribute("aria-label", "Ghi cuộc gọi");
      wrap.innerHTML =
        '<div class="mk-nc-calllog__backdrop" data-nc-cl-action="close"></div>' +
        '<div class="mk-nc-calllog__dialog">' +
        '<div class="mk-nc-calllog__head">' +
        '<span class="mk-nc-calllog__icon" aria-hidden="true"><i class="fa fa-phone"></i></span>' +
        "<div><h3>Ghi cuộc gọi</h3><p>Ghi nhật kết quả gọi với hồ sơ đang mở.</p></div>" +
        '<button type="button" class="mk-nc-calllog__x" data-nc-cl-action="close" aria-label="Đóng">&times;</button>' +
        "</div>" +
        '<div class="mk-nc-calllog__body">' +
        '<label class="mk-nc-calllog__label" for="mk-nc-cl-result">Kết quả cuộc gọi</label>' +
        '<select id="mk-nc-cl-result" class="mk-nc-calllog__select">' +
        '<option value="Không nghe máy">Không nghe máy</option>' +
        '<option value="Nghe máy">Nghe máy</option>' +
        "</select>" +
        '<label class="mk-nc-calllog__label" for="mk-nc-cl-note">Ghi chú</label>' +
        '<textarea id="mk-nc-cl-note" class="mk-nc-calllog__note" rows="4" placeholder="Ví dụ: Khách quan tâm lớp học / hẹn gọi lại"></textarea>' +
        '<p class="mk-nc-calllog__error" data-nc-cl-error role="alert" hidden></p>' +
        "</div>" +
        '<div class="mk-nc-calllog__foot">' +
        '<button type="button" class="mk-nc-calllog__btn" data-nc-cl-action="close">Hủy</button>' +
        '<button type="button" class="mk-nc-calllog__btn mk-nc-calllog__btn--primary" data-nc-cl-action="save"><i class="fa fa-check" aria-hidden="true"></i> Lưu cuộc gọi</button>' +
        "</div></div>";

      jQuery("#mk-nc-calllog-host").append(wrap);
      /* Bind trên wrap: stopPropagation giữ dropdown chuông, đồng thời xử lý action
         (không dựa jQuery delegate trên host — bị chặn bởi stopPropagation). */
      wrap.addEventListener("click", function (e) {
        e.stopPropagation();
        var t = e.target && e.target.closest ? e.target.closest("[data-nc-cl-action]") : null;
        if (!t) return;
        e.preventDefault();
        var action = t.getAttribute("data-nc-cl-action");
        if (action === "close") {
          self.closeCallLogModal();
          return;
        }
        if (action === "save") {
          self.submitBellDialog(wrap);
        }
      });
      wrap._mkMode = "call";
      wrap._mkModule = moduleName;
      wrap._mkRecordId = recordId;
      var note = document.getElementById("mk-nc-cl-note");
      if (note && note.focus) {
        setTimeout(function () {
          note.focus();
        }, 40);
      }
      return $host;
    },

    /**
     * Modal "Đánh dấu đã xử lý" — bắt buộc ghi chú (thay cho window.prompt).
     */
    openResolveModal: function (notificationId, btn, li) {
      var html =
        '<div class="mk-nc-calllog__backdrop" data-nc-cl-action="close"></div>' +
        '<div class="mk-nc-calllog__dialog">' +
        '<div class="mk-nc-calllog__head">' +
        '<span class="mk-nc-calllog__icon mk-nc-calllog__icon--ok" aria-hidden="true"><i class="fa fa-check-circle"></i></span>' +
        "<div><h3>Đánh dấu đã xử lý</h3><p>Ghi chú xử lý là bắt buộc. Hệ thống sẽ ghi giờ xử lý và so với hạn (Đúng giờ / Trễ).</p></div>" +
        '<button type="button" class="mk-nc-calllog__x" data-nc-cl-action="close" aria-label="Đóng">&times;</button>' +
        "</div>" +
        '<div class="mk-nc-calllog__body">' +
        '<label class="mk-nc-calllog__label" for="mk-nc-resolve-note">Ghi chú xử lý <span class="mk-nc-calllog__req">*</span></label>' +
        '<textarea id="mk-nc-resolve-note" class="mk-nc-calllog__note" data-nc-cl-error-field rows="5" placeholder="Ví dụ: Đã gọi khách, khách hẹn gọi lại 15h thứ 5"></textarea>' +
        '<p class="mk-nc-calllog__error" data-nc-cl-error role="alert" hidden></p>' +
        "</div>" +
        '<div class="mk-nc-calllog__foot">' +
        '<button type="button" class="mk-nc-calllog__btn" data-nc-cl-action="close">Hủy</button>' +
        '<button type="button" class="mk-nc-calllog__btn mk-nc-calllog__btn--primary" data-nc-cl-action="save"><i class="fa fa-check" aria-hidden="true"></i> Đánh dấu đã xử lý</button>' +
        "</div></div>";

      return this.openBellDialog({
        mode: "resolve",
        extraClass: "mk-nc-calllog--resolve",
        ariaLabel: "Đánh dấu đã xử lý",
        html: html,
        notificationId: notificationId,
        btn: btn,
        li: li,
        focusId: "mk-nc-resolve-note",
      });
    },

    closeCallLogModal: function () {
      var modal = document.getElementById("mk-nc-calllog-modal");
      if (!modal) return;
      modal.parentNode.removeChild(modal);
    },

    submitCallLog: function (modal) {
      var self = this;
      if (!modal) return;
      var moduleName = modal._mkModule;
      var recordId = modal._mkRecordId;
      if (!moduleName || !recordId) return;
      var resultEl = document.getElementById("mk-nc-cl-result");
      var noteEl = document.getElementById("mk-nc-cl-note");
      var result = resultEl ? String(resultEl.value || "").trim() : "";
      var note = noteEl ? String(noteEl.value || "").trim() : "";
      if (!result) {
        self.setBellDialogError(modal, "Vui lòng chọn kết quả cuộc gọi.");
        return;
      }
      var saveBtn = modal.querySelector('[data-nc-cl-action="save"]');
      if (saveBtn) saveBtn.disabled = true;

      var postData = {
        module: moduleName,
        action: "ModernApi",
        mode: "last_touch_call_log",
        id: recordId,
        record: recordId,
        call_result: result,
        note: note,
      };

      jQuery
        .ajax({
          url: "index.php?module=" +
            encodeURIComponent(moduleName) +
            "&action=ModernApi",
          type: "POST",
          dataType: "json",
          data: postData,
          cache: false,
          xhrFields: { withCredentials: true },
        })
        .done(function (res) {
          var result2 = res && res.result ? res.result : res;
          if (!res || res.success === false || !result2 || result2.success === false) {
            var msg =
              (res && res.error && res.error.message) ||
              (result2 && (result2.error || result2.message)) ||
              "Không ghi được cuộc gọi.";
            if (typeof msg === "object") msg = msg.message || JSON.stringify(msg);
            if (window.app && app.helper && app.helper.showErrorNotification) {
              app.helper.showErrorNotification({ message: String(msg) });
            } else {
              self.setBellDialogError(modal, String(msg));
            }
            if (saveBtn) saveBtn.disabled = false;
            return;
          }
          self.closeCallLogModal();
          if (window.app && app.helper && app.helper.showSuccessNotification) {
            app.helper.showSuccessNotification({
              message:
                (result2.logged && result2.logged.label) ||
                "Đã ghi cuộc gọi Last Touch.",
            });
          }
          self.forceNextRender = true;
          self.loadAllNotifications();
        })
        .fail(function () {
          if (saveBtn) saveBtn.disabled = false;
          if (window.app && app.helper && app.helper.showErrorNotification) {
            app.helper.showErrorNotification({
              message: "Không kết nối được máy chủ.",
            });
          }
        });
    },

    /**
     * Xóa 1 thông báo (1-click).
     */
    deleteOneNotification: function (notificationId, li) {
      var self = this;
      var id = String(notificationId || "");
      if (!id) return;
      jQuery.ajax({
        url: "index.php?module=Vtiger&action=DeleteNotification",
        type: "POST",
        dataType: "json",
        cache: false,
        xhrFields: { withCredentials: true },
        data: {
          mode: "deleteSelected",
          notification_ids: [id],
        },
        success: function (response) {
          if (response && response.success) {
            delete self.selectedIds[id];
            if (li && li.parentNode) {
              li.parentNode.removeChild(li);
            }
            self.updateNotificationBadge(response.unreadCount || 0);
            self.forceNextRender = true;
            self.lastListSignature = "";
            self.updateDeleteButtonState();
          }
        },
        error: function () {
          if (window.app && app.helper && app.helper.showErrorNotification) {
            app.helper.showErrorNotification({
              message: "Không xóa được thông báo.",
            });
          }
        },
      });
    },

    renderNotificationItem: function (notif, container, isRead) {
      var self = this;
      var module = notif.module || "Vtiger";
      var recordId = notif.recordid || "";
      var message = notif.message || "";
      var createdAt = notif.created_at || "";
      var notificationId = notif.id || "";
      var detailUrl = notif.detail_url || "";

      // Decode HTML entities in message and highlight keywords
      message = this.decodeHtmlEntities(message);
      var r1Meta = this.parseR1Marker(message);
      if (r1Meta) {
        message = this.stripR1Marker(message);
      }
      var notifType = this.resolveNotifType(notif, (notif.message || "") + " " + message);
      if (r1Meta) notifType = "r1";
      var typeMeta = this.typeMeta(notifType);
      var splitMsg = this.splitMessageForDisplay(message);
      var titleHtml = this.highlightKeywords(splitMsg.title);
      var bodyHtml = splitMsg.body
        ? this.highlightKeywords(splitMsg.body)
        : "";

      // resolve type trước khi build URL (CSKH phải ra Leads, không ra Quotes)
      detailUrl = this.toListFocusUrl(module, recordId, detailUrl, notifType);
      if (notifType === "cskh") {
        module = "Leads";
        if (notif.cskh_lead_id) {
          recordId = notif.cskh_lead_id;
        }
        detailUrl = this.listUrlForModule("Leads", recordId || notif.mk_focus || "");
      }

      var li = document.createElement("li");
      li.className =
        "modern-notification-item modern-notification-item--" + notifType;
      if (isRead) {
        li.classList.add("read-notification");
      }
      li.setAttribute("data-notification-id", notificationId);
      li.setAttribute("data-notif-type", notifType);

      if (
        message.indexOf("sắp đến hạn") !== -1 ||
        message.indexOf("sắp hết hạn") !== -1 ||
        notifType === "cskh"
      ) {
        li.classList.add("deadline-notification");
      }

      // Checkbox is ONLY for delete-selection (NOT read-state)
      var checkboxWrap = document.createElement("span");
      checkboxWrap.className = "modern-notification-checkbox-wrap";
      var checkbox = document.createElement("input");
      checkbox.type = "checkbox";
      checkbox.className = "modern-notification-checkbox";
      checkbox.value = notificationId;
      checkbox.checked = !!self.selectedIds[String(notificationId)];
      checkbox.addEventListener("click", function (e) {
        e.stopPropagation();
        if (checkbox.checked) {
          self.selectedIds[String(notificationId)] = true;
        } else {
          delete self.selectedIds[String(notificationId)];
        }
        self.updateDeleteButtonState();
      });
      checkboxWrap.appendChild(checkbox);
      li.appendChild(checkboxWrap);

      var typeBadge = document.createElement("span");
      typeBadge.className =
        "modern-notification-type " + typeMeta.cls;
      typeBadge.setAttribute("aria-label", typeMeta.label);
      typeBadge.innerHTML =
        '<span class="fa ' +
        typeMeta.icon +
        '" aria-hidden="true"></span>';
      li.appendChild(typeBadge);

      var contentWrapper = document.createElement("div");
      contentWrapper.className = "modern-notification-content";

      var inner = document.createElement("div");
      inner.className = "modern-notification-inner";

      var mainRow = document.createElement("div");
      mainRow.className = "modern-notification-main-row";

      var textBlock = document.createElement("div");
      textBlock.className = "modern-notification-text-block";

      var typeLabel = document.createElement("span");
      typeLabel.className = "modern-notification-type-label " + typeMeta.cls;
      typeLabel.textContent = typeMeta.label;

      var titleDiv = document.createElement("div");
      titleDiv.className = "modern-notification-title";
      titleDiv.innerHTML = titleHtml;

      var bodyDiv = null;
      if (bodyHtml) {
        bodyDiv = document.createElement("div");
        bodyDiv.className = "modern-notification-subtitle";
        bodyDiv.innerHTML = bodyHtml;
      }

      var dateDiv = null;
      if (createdAt) {
        dateDiv = document.createElement("div");
        dateDiv.className = "modern-notification-datetime";
        dateDiv.textContent = this.formatDate(createdAt);
      }

      if (detailUrl) {
        var link = document.createElement("a");
        link.href = detailUrl;
        link.className = "modern-notification-record-link";
        link.appendChild(typeLabel);
        link.appendChild(titleDiv);
        if (bodyDiv) {
          link.appendChild(bodyDiv);
        }
        if (dateDiv) {
          link.appendChild(dateDiv);
        }
        if (
          recordId &&
          (notifType === "cskh" ||
            /[?&]mk_focus=/.test(detailUrl) ||
            (notif.mk_focus != null && notif.mk_focus !== ""))
        ) {
          link.addEventListener("click", function (e) {
            var focusId = String(
              notif.mk_focus || notif.cskh_lead_id || recordId || ""
            ).trim();
            if (
              focusId &&
              typeof window.MkLeadsListFocus === "function" &&
              document.getElementById("mk-leads-tbody")
            ) {
              e.preventDefault();
              e.stopPropagation();
              window.MkLeadsListFocus(focusId, { clearUrl: true });
              if (!isRead) {
                self.markAsRead(notificationId, li, checkbox);
              }
            }
          });
        }
        textBlock.appendChild(link);
      } else {
        textBlock.appendChild(typeLabel);
        textBlock.appendChild(titleDiv);
        if (bodyDiv) {
          textBlock.appendChild(bodyDiv);
        }
        if (dateDiv) {
          textBlock.appendChild(dateDiv);
        }
      }

      mainRow.appendChild(textBlock);

      if (!isRead) {
        var unreadDot = document.createElement("span");
        unreadDot.className = "modern-notification-unread-dot";
        unreadDot.setAttribute("aria-hidden", "true");
        mainRow.appendChild(unreadDot);
      }

      inner.appendChild(mainRow);
      if (r1Meta && r1Meta.leadId) {
        var actionsWrap = document.createElement("div");
        actionsWrap.innerHTML = self.buildR1ActionsHtml(
          r1Meta.leadId,
          r1Meta.module || "Leads",
          r1Meta.flow || "offline"
        );
        var actionsEl = actionsWrap.firstChild;
        actionsEl.addEventListener("click", function (e) {
          var openBtn =
            e.target && e.target.closest
              ? e.target.closest("[data-r1-open-list]")
              : null;
          if (!openBtn) return;
          e.preventDefault();
          e.stopPropagation();
          var href = openBtn.getAttribute("href");
          if (href) {
            if (!isRead) {
              self.markAsRead(notificationId, li, checkbox);
            }
            window.location.href = href;
          }
        });
        inner.appendChild(actionsEl);
      }
      /* Không còn nút "Đã xử lý" trên chuông — đóng cảnh báo qua form chăm sóc / thu tiền / hẹn lại. */

      /* ===== Thao tác nhanh: Xóa chỉ ở Việc cần xử lý / Đã xử lý ===== */
      if (notificationId) {
        var qaWrap = document.createElement("div");
        qaWrap.innerHTML = self.buildQuickActionsHtml(notif, {
          detailUrl: detailUrl,
          module: module,
          recordId: recordId,
          isRead: isRead,
          category: notif.category || "",
        });
        var qaEl = qaWrap.firstChild;
        qaEl.addEventListener("click", function (e) {
          var target = e.target && e.target.closest ? e.target.closest("[data-nc-qa]") : null;
          if (!target) return;
          e.preventDefault();
          e.stopPropagation();
          var action = target.getAttribute("data-nc-qa");
          var qaId = target.getAttribute("data-nc-qa-id") || notificationId;
          if (action === "view") {
            if (!isRead) {
              self.markAsRead(qaId, li, checkbox);
            }
            window.location.href = target.getAttribute("href");
            return;
          }
          if (action === "read") {
            self.markAsRead(qaId, li, checkbox);
            target.classList.add("is-done");
            var lbl = target.querySelector("span");
            if (lbl) lbl.textContent = "Đã đọc";
            return;
          }
          if (action === "delete") {
            self.deleteOneNotification(qaId, li);
            return;
          }
          if (action === "call") {
            var mod = target.getAttribute("data-nc-qa-module");
            var rec = target.getAttribute("data-nc-qa-record");
            self.openCallLogModal(mod, rec);
          }
        });
        inner.appendChild(qaEl);
      }
      contentWrapper.appendChild(inner);

      li.addEventListener("click", function (e) {
        if (
          e.target &&
          (e.target.tagName === "INPUT" || e.target.closest("input"))
        ) {
          return;
        }
        if (!isRead) {
          self.markAsRead(notificationId, li, checkbox);
        }
      });

      li.appendChild(contentWrapper);
      container.appendChild(li);
    },

    /**
     * Đã xử lý từ chuông: mở modal bắt buộc ghi chú (không dùng window.prompt),
     * sau đó gọi NoticeCenter + đánh dấu đã đọc.
     */
    doneFromNoticeCenter: function (notificationId, btn, li) {
      this.openResolveModal(notificationId, btn, li);
    },

    /**
     * Lưu ghi chú xử lý từ modal "Đánh dấu đã xử lý".
     */
    submitResolveNote: function (modal) {
      var self = this;
      if (!modal) return;
      var notificationId = modal._mkNotificationId;
      var btn = modal._mkBtn;
      var li = modal._mkLi;
      if (!notificationId) return;

      var noteEl = document.getElementById("mk-nc-resolve-note");
      var note = noteEl ? String(noteEl.value || "").trim() : "";
      if (!note) {
        self.setBellDialogError(modal, "Vui lòng nhập ghi chú xử lý.");
        return;
      }
      self.setBellDialogError(modal, "");

      if (btn) {
        btn.disabled = true;
        btn.classList.add("is-loading");
      }
      var saveBtn = modal.querySelector('[data-nc-cl-action="save"]');
      if (saveBtn) saveBtn.disabled = true;

      var fd = new FormData();
      fd.append("mode", "transition");
      fd.append("next", "done");
      fd.append("bell_id", String(notificationId));
      fd.append("note", note);
      var csrf =
        typeof csrfMagicToken !== "undefined" && csrfMagicToken
          ? csrfMagicToken
          : "";
      if (!csrf) {
        var csrfInput = document.querySelector('input[name="__vtrftk"]');
        if (csrfInput) {
          csrf = csrfInput.value;
        }
      }
      if (csrf) {
        fd.append("__vtrftk", csrf);
      }
      jQuery
        .ajax({
          url: "index.php?module=Home&action=NoticeCenter",
          type: "POST",
          data: fd,
          dataType: "json",
          contentType: false,
          processData: false,
          cache: false,
        })
        .done(function (res) {
          if (res && res.result && typeof res.result === "object") {
            res = res.result;
          }
          if (!res || res.success === false) {
            var msg =
              (res && (res.error || res.message)) ||
              "Không đánh dấu đã xử lý được.";
            if (typeof msg === "object") {
              msg = msg.message || JSON.stringify(msg);
            }
            /* Đợt 2: cảnh báo có thể đã tự đóng do hành động tiếp theo → không báo lỗi. */
            if (/không tìm thấy cảnh báo đang mở/i.test(String(msg))) {
              self.closeCallLogModal();
              self.markAsRead(notificationId, li);
              if (btn && btn.parentNode) {
                btn.parentNode.removeChild(btn);
              }
              if (window.app && app.helper && app.helper.showSuccessNotification) {
                app.helper.showSuccessNotification({
                  message: "Cảnh báo đã được tự động đóng khi bạn ghi hành động.",
                });
              }
              self.forceNextRender = true;
              self.loadAllNotifications();
              return;
            }
            if (btn) {
              btn.disabled = false;
              btn.classList.remove("is-loading");
            }
            if (saveBtn) saveBtn.disabled = false;
            self.setBellDialogError(modal, String(msg));
            if (window.app && app.helper && app.helper.showErrorNotification) {
              app.helper.showErrorNotification({ message: String(msg) });
            }
            return;
          }
          self.closeCallLogModal();
          self.markAsRead(notificationId, li);
          if (btn && btn.parentNode) {
            btn.parentNode.removeChild(btn);
          }
          if (window.app && app.helper && app.helper.showSuccessNotification) {
            app.helper.showSuccessNotification({
              message: "Đã xử lý. Xem lại trong Trung tâm cảnh báo.",
            });
          }
          self.forceNextRender = true;
          self.loadAllNotifications();
        })
        .fail(function () {
          if (btn) {
            btn.disabled = false;
            btn.classList.remove("is-loading");
          }
          if (saveBtn) saveBtn.disabled = false;
          self.setBellDialogError(modal, "Không kết nối được máy chủ.");
          if (window.app && app.helper && app.helper.showErrorNotification) {
            app.helper.showErrorNotification({
              message: "Không kết nối được máy chủ.",
            });
          }
        });
    },

    markAsRead: function (notificationId, element, checkboxEl) {
      var self = this;
      var url = "index.php?module=Vtiger&action=MarkNotificationRead";

      if (element) {
        element.classList.add("read-notification");
      }

      jQuery.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        cache: false, // Prevent Chrome cache issues
        xhrFields: {
          withCredentials: true, // Ensure cookies are sent (required for Chrome)
        },
        data: {
          notification_id: notificationId,
        },
        success: function (response) {
          if (
            response &&
            response.success &&
            typeof response.unreadCount !== "undefined"
          ) {
            var unreadCount = Number(response.unreadCount) || 0;
            self.updateNotificationBadge(unreadCount);
            // CSKH virtual items disappear after dismiss
            self.forceNextRender = true;
            if (String(notificationId).indexOf("cskh:") === 0 && element) {
              jQuery(element).remove();
              self.loadAllNotifications();
            } else if (checkboxEl) {
              checkboxEl.checked = false;
            }

            var index = self.previousIds.indexOf(String(notificationId));
            if (index > -1) {
              self.previousIds.splice(index, 1);
            }
            if (element) {
              element.classList.add("read-notification");
            }
          } else {
            if (element) {
              element.classList.remove("read-notification");
            }
          }
        },
        error: function (xhr, status, error) {
          // Log error for debugging
          console.warn(
            "[ModernNotifications] Error marking notification as read:",
            status,
            error,
            xhr.status
          );
          if (element) {
            element.classList.remove("read-notification");
          }
        },
      });
    },

    markAllAsRead: function () {
      var self = this;
      var url =
        "index.php?module=Vtiger&action=MarkNotificationRead&mode=markAll";

      var itemsContainer = jQuery("#modern-notifications-items");
      itemsContainer.css("opacity", "0.5");

      jQuery.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        cache: false, // Prevent Chrome cache issues
        xhrFields: {
          withCredentials: true, // Ensure cookies are sent (required for Chrome)
        },
        data: {
          mark_all: "true",
        },
        success: function (response) {
          if (
            response &&
            response.success &&
            typeof response.unreadCount !== "undefined"
          ) {
            var unreadCount = Number(response.unreadCount) || 0;
            self.updateNotificationBadge(unreadCount);

            self.forceNextRender = true;
            // Reload combined list to reflect new read-state
            self.loadAllNotifications();

            self.previousIds = [];
            self.lastRenderedNotificationId = 0;
            self.lastListSignature = "";
          } else {
            itemsContainer.css("opacity", "1");
          }
        },
        error: function (xhr, status, error) {
          // Log error for debugging
          console.warn(
            "[ModernNotifications] Error marking all as read:",
            status,
            error,
            xhr.status
          );
          itemsContainer.css("opacity", "1");
        },
      });
    },

    checkForNewNotifications: function (newList) {
      if (!newList || newList.length === 0) {
        this.previousIds = [];
        return;
      }

      var newIds = [];
      for (var i = 0; i < newList.length; i++) {
        newIds.push(String(newList[i].id));
      }

      var hasNew = false;
      for (var j = 0; j < newIds.length; j++) {
        if (this.previousIds.indexOf(newIds[j]) === -1) {
          hasNew = true;
          break;
        }
      }

      if (hasNew) {
        this.playSound();
        this.shakeBell();
        for (var k = 0; k < newList.length; k++) {
          var item = newList[k];
          if (this.previousIds.indexOf(String(item.id)) !== -1) continue;
          var rawMsg = this.decodeHtmlEntities(item.message || "");
          if (this.parseR1Marker(rawMsg) || /^R1\s*·/i.test(rawMsg)) {
            this.maybeShowPendingR1Popup([item], { playSound: false });
            break;
          }
        }
      }

      this.previousIds = newIds;
    },

    /**
     * Hiện popup R1 (Hẹn gọi lại / Đã xác nhận) nếu còn thông báo R1 chưa đọc.
     * Gọi trên mọi trang CRM (Topbar global), kể cả lần load đầu.
     */
    maybeShowPendingR1Popup: function (unreadList, opts) {
      opts = opts || {};
      if (!unreadList || !unreadList.length) return;
      if (jQuery("#mk-r1-popup-host .mk-r1-popup").length) return;
      for (var i = 0; i < unreadList.length; i++) {
        var item = unreadList[i];
        if (String(item.is_read) === "1") continue;
        var rawMsg = this.decodeHtmlEntities(item.message || "");
        if (!this.parseR1Marker(rawMsg) && !/^R1\s*·/i.test(rawMsg)) continue;
        // Cần marker để gắn leadId + nút action.
        if (!this.parseR1Marker(rawMsg)) continue;
        if (opts.playSound) {
          this.playSound();
          this.shakeBell();
        }
        this.showR1Popup(item);
        break;
      }
    },

    shakeBell: function () {
      var bell = document.getElementById("modern-notifications-bell");
      if (!bell) return;

      // Remove existing shake class if any
      bell.classList.remove("bell-shake");

      // Force reflow
      void bell.offsetWidth;

      // Add shake animation
      bell.classList.add("bell-shake");

      // Remove after animation completes
      setTimeout(function () {
        bell.classList.remove("bell-shake");
      }, 1000);
    },

    playSound: function () {
      if (!this.soundEnabled) {
        return;
      }
      if (!this.sound) {
        console.warn(
          "[NotificationSound] ❌ Cannot play: Audio object not initialized"
        );
        return;
      }

      try {
        this.sound.volume = Math.max(
          0,
          Math.min(1, Number(this.soundVolume) || 0.7)
        );
        // Check if sound is ready
        if (this.sound.readyState < 2) {
          console.warn(
            "[NotificationSound] ⚠️ Sound not ready (readyState:",
            this.sound.readyState,
            "). Attempting to play anyway..."
          );
        }

        // Reset sound to beginning
        this.sound.currentTime = 0;

        // CRITICAL FIX: audio.play() does NOT always return a Promise
        // In many browsers it returns undefined → calling .then() crashes JS
        // Must safely check if Promise exists before calling .then()
        var playResult = this.sound.play();

        // Check if play() returned a Promise (modern browsers) or undefined (old browsers)
        if (playResult && typeof playResult.then === "function") {
          // Modern browser: play() returned a Promise
          playResult
            .then(function () {
              console.log("[NotificationSound] 🔊 Sound played successfully");
            })
            .catch(function (error) {
              // Autoplay was prevented or sound failed
              console.warn(
                "[NotificationSound] ❌ Sound play failed:",
                error.message
              );
              if (error.name === "NotAllowedError") {
                console.warn(
                  "[NotificationSound] 💡 Autoplay blocked by browser. User interaction required."
                );
              } else if (error.name === "NotSupportedError") {
                console.warn(
                  "[NotificationSound] 💡 Audio format not supported by browser."
                );
              } else {
                console.warn(
                  "[NotificationSound] 💡 Error type:",
                  error.name
                );
              }

              // Try to create a new Audio instance as fallback
              try {
                var baseUrl = "";
                if (typeof _META !== "undefined" && _META.notifier) {
                  var notifierUrl = _META.notifier;
                  baseUrl = notifierUrl.substring(
                    0,
                    notifierUrl.lastIndexOf("/")
                  );
                } else {
                  var pathParts = window.location.pathname.split("/");
                  pathParts = pathParts.filter(function (part) {
                    return part && part !== "index.php";
                  });
                  baseUrl = window.location.origin;
                  if (pathParts.length > 0 && pathParts[0] !== "") {
                    baseUrl += "/" + pathParts[0];
                  }
                }
                if (baseUrl.endsWith("/")) {
                  baseUrl = baseUrl.slice(0, -1);
                }
                // CRITICAL: Use _v2 for fallback too
                var soundPath =
                  baseUrl +
                  "/layouts/v7/modules/Vtiger/resources/sounds/notification_v2.mp3";
                console.log(
                  "[NotificationSound] 🔄 Attempting fallback Audio instance..."
                );
                var fallbackSound = new Audio(soundPath);
                fallbackSound.volume = 0.7;

                // CRITICAL: Fallback play() must also be Promise-safe
                var fallbackPlayResult = fallbackSound.play();
                if (
                  fallbackPlayResult &&
                  typeof fallbackPlayResult.then === "function"
                ) {
                  fallbackPlayResult
                    .then(function () {
                      console.log(
                        "[NotificationSound] ✅ Fallback sound played successfully"
                      );
                    })
                    .catch(function (e) {
                  console.warn(
                        "[NotificationSound] ❌ Fallback sound also failed:",
                        e.message
                  );
                });
                } else {
                  // Fallback play() returned undefined - assume it worked (old browser)
                  console.log(
                    "[NotificationSound] ℹ️ Fallback sound play() called (non-Promise return)"
                  );
                }
              } catch (e) {
                console.warn(
                  "[NotificationSound] ❌ Fallback sound creation failed:",
                  e.message
                );
              }
            });
        } else {
          // Old browser: play() returned undefined - assume it worked
          // This is the safe fallback for browsers that don't return Promises
          console.log(
            "[NotificationSound] ℹ️ Sound play() called (non-Promise return - old browser)"
          );
        }
      } catch (e) {
        console.warn(
          "[NotificationSound] ❌ Sound play error:",
          e.message
        );
        console.warn("[NotificationSound] Stack:", e.stack);
      }
    },

    formatDate: function (dateString) {
      if (!dateString) return "";
      try {
        var raw = String(dateString).trim();
        // DB thường lưu UTC (config default_timezone=UTC) dạng "YYYY-MM-DD HH:mm:ss"
        var iso = raw.indexOf("T") >= 0 ? raw : raw.replace(" ", "T");
        if (!/[zZ]|[+-]\d{2}:?\d{2}$/.test(iso)) {
          iso += "Z";
        }
        var date = new Date(iso);
        if (isNaN(date.getTime())) {
          date = new Date(raw);
        }
        if (isNaN(date.getTime())) {
          return raw;
        }
        var fmt = new Intl.DateTimeFormat("vi-VN", {
          timeZone: "Asia/Ho_Chi_Minh",
          hour: "2-digit",
          minute: "2-digit",
          day: "2-digit",
          month: "2-digit",
          hour12: false,
        });
        var parts = fmt.formatToParts(date);
        var get = function (type) {
          for (var i = 0; i < parts.length; i++) {
            if (parts[i].type === type) return parts[i].value;
          }
          return "";
        };
        var hh = get("hour");
        var mm = get("minute");
        var dd = get("day");
        var mo = get("month");
        var absolute = hh + ":" + mm + " · " + dd + "/" + mo;
        var now = new Date();
        var diff = Math.floor((now.getTime() - date.getTime()) / 1000);
        if (diff >= 0 && diff < 60) {
          return "Vừa xong · " + absolute;
        }
        if (diff >= 0 && diff < 3600) {
          return Math.floor(diff / 60) + " phút trước · " + absolute;
        }
        return absolute;
      } catch (e) {
        return dateString;
      }
    },

    updateDeleteButtonState: function () {
      var checkedBoxes = jQuery(
        "#modern-notifications-items .modern-notification-checkbox:checked"
      );
      var deleteSelectedBtn = jQuery("#modern-notifications-delete-selected");
      var n = checkedBoxes.length;
      if (n > 0) {
        deleteSelectedBtn.addClass("is-visible").removeAttr("style");
        var label = deleteSelectedBtn.find(
          ".modern-notifications-action-label"
        );
        if (label.length) {
          var base = label.attr("data-base-label") || "Xóa";
          label.text(base + " (" + n + ")");
        }
      } else {
        deleteSelectedBtn.removeClass("is-visible").removeAttr("style");
        var labelOff = deleteSelectedBtn.find(
          ".modern-notifications-action-label"
        );
        if (labelOff.length) {
          labelOff.text(labelOff.attr("data-base-label") || "Xóa");
        }
      }
    },

    deleteSelectedNotifications: function () {
      var self = this;
      var checkedBoxes = jQuery(
        "#modern-notifications-items .modern-notification-checkbox:checked"
      );
      if (checkedBoxes.length === 0) {
        return;
      }

      var notificationIds = [];
      checkedBoxes.each(function () {
        notificationIds.push(String(this.value));
      });

      var url = "index.php?module=Vtiger&action=DeleteNotification";
      jQuery.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        cache: false, // Prevent Chrome cache issues
        xhrFields: {
          withCredentials: true, // Ensure cookies are sent (required for Chrome)
        },
        data: {
          mode: "deleteSelected",
          notification_ids: notificationIds,
        },
        success: function (response) {
          if (response && response.success) {
            // Clear selected cache for deleted IDs
            for (var i = 0; i < notificationIds.length; i++) {
              delete self.selectedIds[String(notificationIds[i])];
            }
            self.forceNextRender = true;
            self.lastListSignature = "";
            // Reload combined list
            self.loadAllNotifications();
            self.updateDeleteButtonState();
          }
        },
        error: function (xhr, status, error) {
          // Log error for debugging
          console.warn(
            "[ModernNotifications] Error deleting selected notifications:",
            status,
            error,
            xhr.status
          );
        },
      });
    },

    deleteAllNotifications: function () {
      var self = this;
      if (!confirm("Bạn có chắc chắn muốn xóa tất cả thông báo?")) {
        return;
      }

      var url = "index.php?module=Vtiger&action=DeleteNotification";
      jQuery.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        cache: false, // Prevent Chrome cache issues
        xhrFields: {
          withCredentials: true, // Ensure cookies are sent (required for Chrome)
        },
        data: {
          mode: "deleteAll",
        },
        success: function (response) {
          if (response && response.success) {
            self.selectedIds = {};
            self.forceNextRender = true;
            self.lastListSignature = "";
            // Reload combined list
            self.loadAllNotifications();
            self.updateDeleteButtonState();
          }
        },
        error: function (xhr, status, error) {
          // Log error for debugging
          console.warn(
            "[ModernNotifications] Error deleting all notifications:",
            status,
            error,
            xhr.status
          );
        },
      });
    },

    destroy: function () {
      if (this.intervalId) {
        clearInterval(this.intervalId);
        this.intervalId = null;
      }
      jQuery("#modern-notifications-list").off("click.modernNotificationsPanel");
      jQuery(
        "#modern-notifications-mark-all-read, #modern-notifications-delete-selected, #modern-notifications-delete-all"
      ).off("click.modernNotificationsActions");
      this.initialized = false;
      this.lastRenderedNotificationId = 0;
      this.previousIds = [];
      this.selectedIds = {};
      this.isFirstLoad = true;
      this.lastListSignature = "";
      this.forceNextRender = false;
    },
  };

  jQuery(document).ready(function () {
    ModernNotifications.init();
  });

  window.ModernNotifications = ModernNotifications;

  // Global manual test function for console testing
  window.__testNotificationSound = function () {
    console.log("[NotificationSound] 🧪 Manual test initiated...");
    try {
      // Get base URL same way as initSound
      var baseUrl = "";
      if (typeof _META !== "undefined" && _META.notifier) {
        var notifierUrl = _META.notifier;
        baseUrl = notifierUrl.substring(0, notifierUrl.lastIndexOf("/"));
      } else {
        var pathParts = window.location.pathname.split("/");
        pathParts = pathParts.filter(function (part) {
          return part && part !== "index.php";
        });
        baseUrl = window.location.origin;
        if (pathParts.length > 0 && pathParts[0] !== "") {
          baseUrl += "/" + pathParts[0];
        }
      }
      if (baseUrl.endsWith("/")) {
        baseUrl = baseUrl.slice(0, -1);
      }
      // CRITICAL: Use _v2 to bust browser cache
      var soundPath =
        baseUrl +
        "/layouts/v7/modules/Vtiger/resources/sounds/notification_v2.mp3";

      console.log("[NotificationSound] 🧪 Using path:", soundPath);

      var a = new Audio(soundPath);
      a.volume = 1.0;

      // Add error handlers
      a.onerror = function () {
        console.warn(
          "[NotificationSound] ❌ Manual test: Audio failed to load"
        );
        if (a.error) {
          var errorMsg = "";
          switch (a.error.code) {
            case 1:
              errorMsg = "MEDIA_ERR_ABORTED";
              break;
            case 2:
              errorMsg = "MEDIA_ERR_NETWORK";
              break;
            case 3:
              errorMsg = "MEDIA_ERR_DECODE";
              break;
            case 4:
              errorMsg = "MEDIA_ERR_SRC_NOT_SUPPORTED";
              break;
            default:
              errorMsg = "Unknown error";
          }
          console.warn(
            "[NotificationSound] Error code:",
            a.error.code,
            "(" + errorMsg + ")"
          );
        }
      };

      a.oncanplaythrough = function () {
        console.log(
          "[NotificationSound] ✅ Manual test: Audio ready to play"
        );
      };

      // CRITICAL FIX: audio.play() does NOT always return a Promise
      // Must safely check if Promise exists before calling .then()
      var playResult = a.play();
      if (playResult && typeof playResult.then === "function") {
        // Modern browser: play() returned a Promise
        playResult
          .then(function () {
            console.log(
              "[NotificationSound] 🔊 Manual test: Sound played successfully"
            );
          })
          .catch(function (err) {
            console.warn(
              "[NotificationSound] ❌ Manual test failed:",
              err.message
            );
            if (err.name === "NotAllowedError") {
              console.warn(
                "[NotificationSound] 💡 Autoplay blocked. Try clicking on the page first."
              );
            }
          });
      } else {
        // Old browser: play() returned undefined - assume it worked
        console.log(
          "[NotificationSound] ℹ️ Manual test: play() called (non-Promise return)"
        );
      }
    } catch (e) {
      console.warn(
        "[NotificationSound] ❌ Manual test: Audio API exception:",
        e.message
      );
      console.warn("[NotificationSound] Stack:", e.stack);
    }
  };

  console.log(
    "[NotificationSound] 💡 Manual test available: Run __testNotificationSound() in console"
  );
})();
