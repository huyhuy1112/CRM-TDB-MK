/**
 * Tag đã bị xoá — nguồn: DB (mk_tag_deleted_tags).
 * Popover "Sửa thẻ" ẩn chip của các tag đã bị xoá trong Quản lý rule.
 */
(function (root) {
  "use strict";

  var state = {
    loaded: false,
    loading: false,
    deleted: null,
  };

  function normalizeKey(key) {
    return String(key == null ? "" : key)
      .trim()
      .toLowerCase()
      .replace(/\s+/g, "_");
  }

  function buildMap(ids) {
    var map = {};
    (ids || []).forEach(function (id) {
      var k = normalizeKey(id);
      if (k) map[k] = true;
    });
    return map;
  }

  function deletedMap() {
    if (state.loaded || state.loading) {
      return state.deleted || {};
    }
    // Dữ liệu inject sẵn từ server (đồng bộ, không chờ AJAX).
    if (root.MK_DELETED_TAGS && root.MK_DELETED_TAGS.length) {
      state.deleted = buildMap(root.MK_DELETED_TAGS);
      state.loaded = true;
      return state.deleted;
    }
    state.loading = true;
    var params = { module: "Vtiger", action: "TagCatalog" };
    try {
      if (root.app && root.app.request && root.app.request.post) {
        root.app.request.post({ data: params }).then(function (err, res) {
          state.loading = false;
          state.loaded = true;
          if (err || !res) {
            state.deleted = {};
            return;
          }
          state.deleted = buildMap(res.deleted || []);
        });
        return {};
      }
    } catch (e) {
      /* ignore */
    }
    state.loading = false;
    state.loaded = true;
    state.deleted = {};
    return {};
  }

  function isDeleted(tagKey) {
    var map = deletedMap();
    var k = normalizeKey(tagKey);
    return !!k && Object.prototype.hasOwnProperty.call(map, k);
  }

  /**
   * Lọc catalog để loại chip tag đã bị xoá.
   * Nếu chưa có dữ liệu → giữ nguyên catalog (không mất chức năng).
   */
  function filterCatalog(catalog) {
    if (!Array.isArray(catalog)) {
      return [];
    }
    var map = deletedMap();
    if (!map || !Object.keys(map).length) {
      return catalog;
    }
    var out = [];
    catalog.forEach(function (group) {
      var tags = (group.tags || []).filter(function (t) {
        return !isDeleted(t.key || t.id || t.label);
      });
      if (!tags.length) {
        return;
      }
      var copy = {};
      Object.keys(group).forEach(function (k) {
        copy[k] = group[k];
      });
      copy.tags = tags;
      out.push(copy);
    });
    return out;
  }

  /**
   * Bỏ các tag đã bị xoá khỏi danh sách sẽ lưu (tránh ghi ngược tag đã xoá).
   */
  function filterTagsForSave(tags) {
    if (!Array.isArray(tags)) {
      return [];
    }
    var map = deletedMap();
    if (!map || !Object.keys(map).length) {
      return tags.slice();
    }
    return tags.filter(function (t) {
      return !isDeleted(t);
    });
  }

  root.MkTagCatalog = {
    normalizeKey: normalizeKey,
    filterCatalog: filterCatalog,
    filterTagsForSave: filterTagsForSave,
    isDeleted: isDeleted,
    isLoaded: function () {
      return state.loaded;
    },
    preload: deletedMap,
  };

  // Tải sẵn để popover mở ra đã ẩn chip tag đã xoá.
  try {
    deletedMap();
  } catch (e) {
    /* ignore */
  }
})(window);
