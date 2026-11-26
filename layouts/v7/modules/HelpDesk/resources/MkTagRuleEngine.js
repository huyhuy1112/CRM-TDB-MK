/**
 * Tag Rule Engine — Quản lý (Rule / Tag / Kịch bản / Mã giới thiệu)
 * UI matches tdb-tst.lovable.app/manage — DB-backed via MkTagRuleEngineStore.
 */
(function ($, global) {
	'use strict';

	var store = global.MkTagRuleEngineStore;
	if (!store) return;

	var ICONS = {
		pencil: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>',
		trash: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>',
		copy: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>',
		plus: '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>',
		search: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
		chevron: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>',
		clock: '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>',
		note: '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><path d="M15.5 3H5a2 2 0 0 0-2 2v14c0 1.1.9 2 2 2h14a2 2 0 0 0 2-2V8.5L15.5 3Z"/><path d="M15 3v6h6"/><path d="M10 13h4"/><path d="M10 17h4"/></svg>',
	};

	function esc(s) {
		if (s == null) return '';
		return String(s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function tagChip(name, tone) {
		tone = tone || 'muted';
		return '<span class="mk-tre-chip mk-tre-chip--' + tone + '">' + esc(name) + '</span>';
	}

	function crmAlert(msg, options) {
		if (global.MkCrmDialog && typeof MkCrmDialog.alert === 'function') {
			return MkCrmDialog.alert(msg, options || {});
		}
		if (typeof app !== 'undefined' && app.helper && app.helper.showErrorNotification) {
			app.helper.showErrorNotification({ message: String(msg == null ? '' : msg) });
		}
		return Promise.resolve(true);
	}

	function crmConfirm(msg, options) {
		if (global.MkCrmDialog && typeof MkCrmDialog.confirm === 'function') {
			return MkCrmDialog.confirm(msg, options || {});
		}
		return Promise.resolve(!!window.confirm(String(msg == null ? '' : msg)));
	}

	function crmPrompt(msg, defaultValue, options) {
		if (global.MkCrmDialog && typeof MkCrmDialog.prompt === 'function') {
			return MkCrmDialog.prompt(msg, defaultValue, options || {});
		}
		return Promise.resolve(window.prompt(String(msg == null ? '' : msg), defaultValue == null ? '' : defaultValue));
	}

	function toast(msg) {
		if (typeof app !== 'undefined' && app.helper && app.helper.showSuccessNotification) {
			app.helper.showSuccessNotification({ message: msg });
		} else {
			crmAlert(msg);
		}
	}

	function formatMoneyVnd(n) {
		var num = Math.round(Number(n) || 0);
		return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' ₫';
	}

	function countActiveRules(rules) {
		var n = 0;
		for (var i = 0; i < rules.length; i++) {
			if (rules[i].is_active) n++;
		}
		return n;
	}

	function uniqSorted(list) {
		var set = {};
		(list || []).forEach(function (v) {
			v = String(v || '').trim();
			if (v) set[v] = true;
		});
		return Object.keys(set).sort(function (a, b) {
			return a.localeCompare(b, 'vi');
		});
	}

	var CORE_GROUP_IDS = {
		nguyen_lieu: true,
		nhuong_quyen_group: true,
		lop_hoc: true,
	};

	function getGroupChildren(groupId) {
		var group = store.getGroupById ? store.getGroupById(groupId) : null;
		var groupName = group ? String(group.name || '').trim().toLowerCase() : '';
		return store.getTags().filter(function (t) {
			if (t.group_id === groupId) return true;
			if (groupName && String(t.category || '').trim().toLowerCase() === groupName) {
				return !t.group_id;
			}
			return false;
		}).sort(function (a, b) {
			return String(a.name || '').localeCompare(String(b.name || ''), 'vi');
		});
	}

	function getGroupChildCount(groupId) {
		return getGroupChildren(groupId).length;
	}

	function getTagCategories() {
		// Dropdown “Tag cha”: chỉ 3 nhóm chính trên form tạo Lead (+ nhóm đang chọn nếu edit).
		var preferredIds = {
			nguyen_lieu: true,
			nhuong_quyen_group: true,
			lop_hoc: true,
			cham_soc: true,
		};
		var preferredOrder = ['Nguyên liệu', 'Nhượng quyền', 'Lớp học', 'Tag chăm sóc'];
		var byName = {};
		(store.getGroups ? store.getGroups() : []).forEach(function (g) {
			if (!g || !g.name) return;
			if (g.show_on_create || preferredIds[g.id]) {
				byName[g.name] = true;
			}
		});
		var list = preferredOrder.filter(function (n) { return byName[n]; });
		Object.keys(byName).forEach(function (n) {
			if (list.indexOf(n) < 0) list.push(n);
		});
		return list;
	}

	function getGroupOptions() {
		var preferredIds = {
			nguyen_lieu: true,
			nhuong_quyen_group: true,
			lop_hoc: true,
			cham_soc: true,
		};
		return (store.getGroups ? store.getGroups() : [])
			.filter(function (g) {
				return g.show_on_create || preferredIds[g.id];
			})
			.map(function (g) {
				return { id: g.id, name: g.name, show_on_create: g.show_on_create };
			});
	}

	function resolveGroupLabel(tag) {
		if (tag.group_id && store.getGroupById) {
			var g = store.getGroupById(tag.group_id);
			if (g) return g.name;
		}
		return tag.category || '—';
	}

	function scopeBadges(tag) {
		var parts = [];
		if (tag.scope_lead !== 0) parts.push('Lead');
		if (tag.scope_opp !== 0) parts.push('Opp');
		if (tag.scope_contact !== 0) parts.push('Contact');
		if (!parts.length) return '—';
		return parts.map(function (p) {
			return '<span class="mk-tre-scope-pill">' + esc(p) + '</span>';
		}).join('');
	}

	function getScenarioChannels() {
		var fromApi = store.getChannelOptions ? store.getChannelOptions() : [];
		if (fromApi && fromApi.length) {
			return uniqSorted(fromApi.concat(
				store.getScenarios().map(function (s) { return s.channel; })
			));
		}
		var fromTags = store.getTags().filter(function (t) {
			var cat = String(t.category || '').trim();
			var catLower = cat.toLowerCase();
			return cat === 'Nguồn' || cat === 'Kênh' || catLower === 'nguon' || catLower === 'kenh';
		}).map(function (t) { return t.name; });
		return uniqSorted(fromTags.concat(
			store.getScenarios().map(function (s) { return s.channel; })
		));
	}

	function getScenarioOwners() {
		var fromApi = store.getAssigneeOptions ? store.getAssigneeOptions() : [];
		if (fromApi && fromApi.length) {
			var labels = fromApi.map(function (o) { return o.value || o.label; });
			return uniqSorted(labels.concat(
				store.getScenarios().map(function (s) { return s.owner; })
			));
		}
		return uniqSorted(store.getScenarios().map(function (s) { return s.owner; }));
	}

	function buildPickOrNewSelect(baseName, options, current, placeholder) {
		var cur = String(current || '').trim();
		var inList = options.indexOf(cur) >= 0;
		var isNew = cur && !inList;
		var ph = placeholder || '— Chọn —';
		var triggerLabel = isNew ? '＋ Thêm mới…' : (cur || ph);

		var opts = '<option value="">' + esc(ph) + '</option>';
		options.forEach(function (v) {
			opts += '<option value="' + esc(v) + '"' + (v === cur && !isNew ? ' selected' : '') + '>' + esc(v) + '</option>';
		});
		opts += '<option value="__new__"' + (isNew ? ' selected' : '') + '>＋ Thêm mới…</option>';

		var listHtml = ''
			+ '<button type="button" class="mk-tre-pick-dd__option' + (!cur && !isNew ? ' is-selected' : '') + '" data-value="">' + esc(ph) + '</button>';
		options.forEach(function (v) {
			listHtml += '<button type="button" class="mk-tre-pick-dd__option' + (v === cur && !isNew ? ' is-selected' : '') + '" data-value="' + esc(v) + '">' + esc(v) + '</button>';
		});
		listHtml += '<button type="button" class="mk-tre-pick-dd__option mk-tre-pick-dd__option--new' + (isNew ? ' is-selected' : '') + '" data-value="__new__">＋ Thêm mới…</button>';

		return ''
			+ '<div class="mk-tre-pick-or-new mk-tre-pick-dd" data-field="' + esc(baseName) + '">'
			+ '  <select class="mk-tre-pick-dd__native js-tre-pick-select" name="' + esc(baseName) + '_select" hidden tabindex="-1" aria-hidden="true">' + opts + '</select>'
			+ '  <button type="button" class="mk-tre-input mk-tre-pick-dd__trigger js-tre-pick-trigger" aria-haspopup="listbox" aria-expanded="false">' + esc(triggerLabel) + '</button>'
			+ '  <div class="mk-tre-pick-dd__panel" hidden role="listbox">'
			+ '    <input type="search" class="mk-tre-pick-dd__search js-tre-pick-search" placeholder="Tìm kiếm…" autocomplete="off" />'
			+ '    <div class="mk-tre-pick-dd__list">' + listHtml + '</div>'
			+ '    <p class="mk-tre-pick-dd__empty" hidden>Không tìm thấy</p>'
			+ '  </div>'
			+ '  <label class="mk-tre-field mk-tre-pick-or-new__new js-tre-pick-new-wrap"' + (isNew ? '' : ' hidden') + '>'
			+ '    <span>Nhập mới</span>'
			+ '    <input class="mk-tre-input js-tre-pick-new" name="' + esc(baseName) + '_new" value="' + esc(isNew ? cur : '') + '" autocomplete="off" />'
			+ '  </label>'
			+ '</div>';
	}

	function closeAllPickDropdowns(exceptEl) {
		$('#mk-tre-modal .mk-tre-pick-dd.is-open').each(function () {
			if (exceptEl && this === exceptEl) return;
			var $w = $(this);
			$w.removeClass('is-open');
			$w.find('.mk-tre-pick-dd__panel').prop('hidden', true);
			$w.find('.js-tre-pick-trigger').attr('aria-expanded', 'false');
		});
	}

	function resolvePickOrNew(data, baseName) {
		var sel = data[baseName + '_select'];
		if (sel === '__new__') {
			return String(data[baseName + '_new'] || '').trim();
		}
		return String(sel || '').trim();
	}

	var FC_FIELDS = [
		['tag', 'Tag'],
		['business_model', 'Mô hình kinh doanh'],
		['eligibility', 'Đủ điều kiện'],
		['leadsource', 'Nguồn'],
		['idle_days', 'Số ngày chưa chăm'],
		['class_time', 'Giờ học'],
		['r1', 'R1 — liên hệ lỗi'],
		['r2', 'R2 — chưa chốt lịch'],
		['r3', 'R3 — không đến lớp'],
		['r4', 'R4 — không đủ điều kiện']
	];
	var FC_BUSINESS_MODELS = [
		'Thuê hoặc có sẵn mặt bằng',
		'Mở vỉa hè bán online',
		'TS Topping',
		'Xe đẩy',
		'Cà phê máy lạnh',
		'Cà phê sân vườn',
		'TS Pha máy',
		'Cà phê không gian mở',
		'Cửa hàng',
		'Online'
	];
	var FC_LEAD_SOURCES = [
		['Facebook', 'Facebook'],
		['Web Site', 'Web Site'],
		['Other', 'Khác']
	];

	function fcFieldLabel(field) {
		for (var i = 0; i < FC_FIELDS.length; i++) {
			if (FC_FIELDS[i][0] === field) return FC_FIELDS[i][1];
		}
		return field || '';
	}

	function fcOps(field) {
		if (field === 'idle_days' || field === 'r1' || field === 'r2' || field === 'r3' || field === 'r4') {
			return ['>=', '>', '=', '<=', '<'];
		}
		if (field === 'class_time') return ['not_empty', 'empty', 'eq'];
		if (field === 'tag') return ['has', 'not_has'];
		return ['eq', 'neq', 'contains'];
	}

	function fcOpLabel(op, field) {
		if (field === 'class_time' && op === 'eq') return 'Đúng giờ';
		if (field === 'class_time' && op === 'not_empty') return 'Đã có giờ';
		if (field === 'class_time' && op === 'empty') return 'Đang trống';
		var map = { has: 'có', not_has: 'không có', eq: 'bằng', neq: 'khác', contains: 'chứa', not_empty: 'đã có', empty: 'đang trống', '>=': '≥', '>': '>', '=': '=', '<=': '≤', '<': '<' };
		return map[op] || op;
	}

	function fcPadHour(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function fcClockChoices(current) {
		var times = [];
		var h;
		for (h = 6; h <= 21; h++) {
			times.push(fcPadHour(h) + ':00');
			if (h < 21) times.push(fcPadHour(h) + ':30');
		}
		current = String(current || '');
		if (current && times.indexOf(current) < 0) times.unshift(current);
		return times;
	}

	function fcWithCurrent(options, current) {
		current = String(current || '');
		if (!current) return options;
		for (var i = 0; i < options.length; i++) {
			if (String(options[i].value) === current) return options;
		}
		return [{ value: current, label: current }].concat(options);
	}

	function fcValueOptions(field, current) {
		var tags;
		var numbers;
		if (field === 'tag') {
			tags = store.getTags();
			return fcWithCurrent(tags.map(function (t) {
				return { value: t.id, label: t.name };
			}), current);
		}
		if (field === 'business_model') {
			return fcWithCurrent(FC_BUSINESS_MODELS.map(function (label) {
				return { value: label, label: label };
			}), current);
		}
		if (field === 'eligibility') {
			return fcWithCurrent([
				{ value: 'du_dk', label: 'Đủ điều kiện' },
				{ value: 'khong_du_dk', label: 'Không đủ điều kiện' }
			], current);
		}
		if (field === 'leadsource') {
			return fcWithCurrent(FC_LEAD_SOURCES.map(function (pair) {
				return { value: pair[0], label: pair[1] };
			}), current);
		}
		if (field === 'class_time') {
			return fcClockChoices(current).map(function (t) {
				return { value: t, label: t };
			});
		}
		numbers = field === 'idle_days' ? [1, 2, 3, 5, 7, 14, 21, 30] : [1, 2, 3];
		return fcWithCurrent(numbers.map(function (n) {
			return { value: String(n), label: String(n) };
		}), current);
	}

	function fcValueControl(field, op, value) {
		var options;
		var html;
		value = value == null ? '' : String(value);
		if (field === 'class_time' && op !== 'eq') {
			return '<span class="mk-tre-muted">Không cần chọn giờ</span>';
		}
		options = fcValueOptions(field, value);
		html = '<select class="mk-tre-input mk-tre-input--select" name="fc_value"><option value="">Chọn…</option>';
		options.forEach(function (opt) {
			html += '<option value="' + esc(opt.value) + '"' + (String(opt.value) === value ? ' selected' : '') + '>' + esc(opt.label) + '</option>';
		});
		return html + '</select>';
	}

	function fcRowHtml(row) {
		row = row || { field: 'business_model', op: 'eq', value: '' };
		var field = row.field || 'business_model';
		var ops = fcOps(field);
		var op = row.op || ops[0];
		var value = row.value == null ? '' : String(row.value);
		if (ops.indexOf(op) < 0) op = ops[0];
		var fieldOpts = FC_FIELDS.map(function (pair) {
			return '<option value="' + pair[0] + '"' + (field === pair[0] ? ' selected' : '') + '>' + pair[1] + '</option>';
		}).join('');
		var opOpts = ops.map(function (o) {
			return '<option value="' + o + '"' + (op === o ? ' selected' : '') + '>' + esc(fcOpLabel(o, field)) + '</option>';
		}).join('');
		return ''
			+ '<div class="mk-tre-form-row js-tre-fc-row" style="margin-top:8px;align-items:end" data-fc-field="' + esc(field) + '" data-fc-value="' + esc(value) + '">'
			+ '  <label class="mk-tre-field"><span>Trường</span><select class="mk-tre-input mk-tre-input--select" name="fc_field">' + fieldOpts + '</select></label>'
			+ '  <label class="mk-tre-field"><span>So sánh</span><select class="mk-tre-input mk-tre-input--select" name="fc_op">' + opOpts + '</select></label>'
			+ '  <label class="mk-tre-field"><span>Giá trị</span><span class="js-tre-fc-value">' + fcValueControl(field, op, value) + '</span></label>'
			+ '  <input type="checkbox" name="fc_important" hidden' + (row.important ? ' checked' : '') + ' />'
			+ '  <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-fc-del">Xoá</button>'
			+ '</div>';
	}

	function fcApplyRowValues($root) {
		$root.find('.js-tre-fc-row').each(function () {
			var $row = $(this);
			var field = String($row.attr('data-fc-field') || $row.find('[name="fc_field"]').val() || '');
			var value = $row.attr('data-fc-value');
			if (value == null) value = '';
			$row.find('[name="fc_field"]').val(field);
			var op = String($row.find('[name="fc_op"]').val() || '');
			$row.find('[name="fc_op"]').val(op);
			var $sel = $row.find('[name="fc_value"]');
			if ($sel.length && value !== '') $sel.val(value);
		});
	}

	var fcSyncing = false;

	function fcSyncRow($row, source) {
		if (fcSyncing) return;
		fcSyncing = true;
		try {
			var prevField = String($row.attr('data-fc-field') || '');
			var field = String($row.find('[name="fc_field"]').val() || 'business_model');
			var op = String($row.find('[name="fc_op"]').val() || '');
			var value = String($row.find('[name="fc_value"]').val() || $row.attr('data-fc-value') || '');
			var ops = fcOps(field);
			if (source === 'field' && prevField && prevField !== field) {
				value = '';
			}
			if (ops.indexOf(op) < 0) {
				op = ops[0];
				if (source === 'field') value = '';
			}
			if (field === 'class_time' && op !== 'eq') value = '';
			$row.attr('data-fc-field', field);
			$row.attr('data-fc-value', value);
			var $op = $row.find('[name="fc_op"]');
			$op.html(ops.map(function (o) {
				return '<option value="' + o + '">' + esc(fcOpLabel(o, field)) + '</option>';
			}).join(''));
			$op.val(op);
			var $slot = $row.find('.js-tre-fc-value');
			$slot.html(fcValueControl(field, op, value));
			var $sel = $slot.find('[name="fc_value"]');
			if ($sel.length && value !== '') $sel.val(value);
		} finally {
			fcSyncing = false;
		}
	}

	function fcRowIsShown(row) {
		if (!row || !row.field) return false;
		if (row.field === 'class_time') {
			if (row.op === 'eq') return !!String(row.value || '').trim();
			return row.op === 'empty' || row.op === 'not_empty';
		}
		return !!String(row.value || '').trim();
	}

	function fcConditionText(row, tagMap) {
		var field = row.field || '';
		var op = row.op || '';
		var value = row.value == null ? '' : String(row.value);
		var name;
		if (field === 'class_time') {
			if (op === 'empty') return 'Giờ học đang trống';
			if (op === 'eq') return 'Giờ học đúng ' + value;
			return 'Giờ học đã có giờ';
		}
		if (field === 'tag') {
			name = (tagMap && tagMap[value] && tagMap[value].name) ? tagMap[value].name : value;
			return (op === 'not_has' ? 'Không có tag ' : 'Có tag ') + name;
		}
		if (field === 'eligibility') {
			if (value === 'du_dk') value = 'Đủ điều kiện';
			else if (value === 'khong_du_dk') value = 'Không đủ điều kiện';
		}
		if (field === 'leadsource' && value === 'Other') value = 'Khác';
		return fcFieldLabel(field) + ' ' + fcOpLabel(op, field) + (value ? ' ' + value : '');
	}

	function ruleMatchesSearch(rule, q, tagMap) {
		if (!q) return true;
		var hay = [
			rule.status_label,
			rule.name,
			rule.next_action,
		].join(' ').toLowerCase();
		(rule.tag_ids || []).forEach(function (tid) {
			if (tagMap[tid]) hay += ' ' + String(tagMap[tid].name || '').toLowerCase();
		});
		if (rule.result_tag && tagMap[rule.result_tag]) {
			hay += ' ' + String(tagMap[rule.result_tag].name || '').toLowerCase();
		}
		(rule.field_conditions || []).forEach(function (row) {
			if (!fcRowIsShown(row)) return;
			hay += ' ' + fcConditionText(row, tagMap).toLowerCase();
		});
		hay += rule.condition_mode === 'OR' ? ' hoặc' : (rule.condition_mode === 'NONE' ? ' không ĐK' : ' và');
		if (rule.active_from) hay += ' ' + String(rule.active_from);
		if (rule.active_until) hay += ' ' + String(rule.active_until);
		return hay.indexOf(q) >= 0;
	}

	var TAB_IDS = { rules: true, tags: true, scenarios: true, affiliate: true, questions: true, lifecycle: true };
	var TAB_STORAGE_KEY = 'mk_tre_active_tab';

	function readPersistedTab() {
		var fromHash = '';
		try {
			var hash = String(window.location.hash || '').replace(/^#/, '');
			if (hash.indexOf('tab=') === 0) {
				fromHash = hash.slice(4);
			} else if (TAB_IDS[hash]) {
				fromHash = hash;
			}
		} catch (e0) { /* ignore */ }
		if (TAB_IDS[fromHash]) return fromHash;

		try {
			var params = new URLSearchParams(window.location.search || '');
			var fromQuery = params.get('tab') || '';
			if (TAB_IDS[fromQuery]) return fromQuery;
		} catch (e1) { /* ignore */ }

		try {
			var fromStore = window.sessionStorage ? sessionStorage.getItem(TAB_STORAGE_KEY) : '';
			if (TAB_IDS[fromStore]) return fromStore;
		} catch (e2) { /* ignore */ }

		return 'rules';
	}

	function persistTab(tab) {
		if (!TAB_IDS[tab]) tab = 'rules';
		try {
			if (window.sessionStorage) sessionStorage.setItem(TAB_STORAGE_KEY, tab);
		} catch (e0) { /* ignore */ }
		try {
			var nextHash = 'tab=' + tab;
			if (String(window.location.hash || '').replace(/^#/, '') !== nextHash) {
				if (window.history && history.replaceState) {
					var url = window.location.pathname + window.location.search + '#' + nextHash;
					history.replaceState(null, '', url);
				} else {
					window.location.hash = nextHash;
				}
			}
		} catch (e1) { /* ignore */ }
	}

	var TAGS_SUBTAB_KEY = 'mk_tre_tags_subtab';
	var TAGS_SUBTAB_IDS = { parent: 1, children: 1, care: 1 };

	function readPersistedTagsSubTab() {
		try {
			var stored = String(localStorage.getItem(TAGS_SUBTAB_KEY) || '').trim();
			if (TAGS_SUBTAB_IDS[stored]) return stored;
		} catch (e) { /* ignore */ }
		return 'parent';
	}

	function persistTagsSubTab(sub) {
		try {
			localStorage.setItem(TAGS_SUBTAB_KEY, sub);
		} catch (e) { /* ignore */ }
	}

	var MkTagRuleEngine = {
		$root: null,
		activeTab: 'rules',
		activeTagsSubTab: 'parent',
		expandedGroupIds: {},
		expandedFolderIds: {},
		expandedSubFolderIds: {},
		ruleSearch: '',
		tagSearch: '',
		affiliateSearch: '',

		init: function () {
			this.$root = $('#mk-tag-rule-engine');
			if (!this.$root.length) return;
			this.activeTab = readPersistedTab();
			this.activeTagsSubTab = readPersistedTagsSubTab();
			persistTab(this.activeTab);
			persistTagsSubTab(this.activeTagsSubTab);
			this.render();
			this.bindEvents();
		},

		setActiveTab: function (tab) {
			if (!TAB_IDS[tab]) tab = 'rules';
			this.activeTab = tab;
			persistTab(tab);
			if (this.$root && this.$root.length) {
				this.$root.find('.mk-tre-tabs > .mk-tre-tab').removeClass('is-active');
				this.$root.find('.mk-tre-tabs > .mk-tre-tab[data-tab="' + tab + '"]').addClass('is-active');
				this.renderStats();
				this.renderPanel();
			}
		},

		setActiveTagsSubTab: function (sub) {
			if (!TAGS_SUBTAB_IDS[sub]) sub = 'parent';
			this.activeTagsSubTab = sub;
			persistTagsSubTab(sub);
			if (this.activeTab !== 'tags') {
				this.setActiveTab('tags');
				return;
			}
			if (this.$root && this.$root.length) {
				this.$root.find('.mk-tre-subtab').removeClass('is-active');
				this.$root.find('.mk-tre-subtab[data-subtab="' + sub + '"]').addClass('is-active');
				this.renderPanel();
			}
		},

		render: function () {
			if (this.activeTab === 'scenarios') this.activeTab = 'rules';
			var html = ''
				+ '<div class="mk-tre-page" lang="vi">'
				+ '  <header class="mk-tre-hero">'
				+ '    <div class="mk-tre-hero__copy">'
				+ '      <p class="mk-tre-eyebrow">Tag Rule Engine · Hỗ trợ</p>'
				+ '      <h1 class="mk-tre-title">Quản lý</h1>'
				+ '    </div>'
				+ '  </header>'
				+ '  <div class="mk-tre-stats" id="mk-tre-stats"></div>'
				+ '  <div class="mk-tre-toolbar-bar">'
				+ '    <div class="mk-tre-tabs" role="tablist">'
				+ '      <button type="button" class="mk-tre-tab' + (this.activeTab === 'rules' ? ' is-active' : '') + '" data-tab="rules">Rule</button>'
				+ '      <button type="button" class="mk-tre-tab' + (this.activeTab === 'tags' ? ' is-active' : '') + '" data-tab="tags">Tag</button>'
				+ '      <button type="button" class="mk-tre-tab' + (this.activeTab === 'affiliate' ? ' is-active' : '') + '" data-tab="affiliate">Mã giới thiệu</button>'
				+ '      <button type="button" class="mk-tre-tab' + (this.activeTab === 'questions' ? ' is-active' : '') + '" data-tab="questions">Câu hỏi</button>'
				+ '      <button type="button" class="mk-tre-tab' + (this.activeTab === 'lifecycle' ? ' is-active' : '') + '" data-tab="lifecycle">Vòng đời khách</button>'
				+ '      <a class="mk-tre-tab" href="index.php?module=HelpDesk&view=MaterialAlerts&app=SUPPORT">Cảnh báo nguyên liệu</a>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-panel" id="mk-tre-panel"></div>'
				+ '</div>'
				+ '<div class="mk-tre-modal-backdrop" id="mk-tre-modal" hidden>'
				+ '  <div class="mk-tre-modal" role="dialog" aria-modal="true">'
				+ '    <div class="mk-tre-modal__head"><h2 id="mk-tre-modal-title"></h2><button type="button" class="mk-tre-modal__close" aria-label="Đóng">&times;</button></div>'
				+ '    <div class="mk-tre-modal__body" id="mk-tre-modal-body"></div>'
				+ '    <div class="mk-tre-modal__foot" id="mk-tre-modal-foot"></div>'
				+ '  </div>'
				+ '</div>';

			this.$root.html(html);
			this.$root.find('.mk-tre-page').addClass('mk-tre-page--init');
			this.renderStats();
			this.renderPanel();
			window.setTimeout(function () {
				$('#mk-tag-rule-engine .mk-tre-page').removeClass('mk-tre-page--init');
			}, 500);
		},

		renderStats: function () {
			if (this.activeTab === 'affiliate') {
				var tiers = store.getAffiliateTiers ? store.getAffiliateTiers() : [];
				var activeTiers = tiers.filter(function (t) {
					return t.is_active !== false && t.status !== 'inactive';
				}).length;
				var htmlAff = ''
					+ '<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Tổng mã</span><strong class="mk-tre-stat-card__value">' + tiers.length + '</strong><span class="mk-tre-stat-card__hint">Prefix cấu hình</span></article>'
					+ '<article class="mk-tre-stat-card mk-tre-stat-card--accent"><span class="mk-tre-stat-card__label">Đang Active</span><strong class="mk-tre-stat-card__value">' + activeTiers + '</strong><span class="mk-tre-stat-card__hint">Áp dụng khi nhập mã</span></article>'
					+ '<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Prefix</span><strong class="mk-tre-stat-card__value">A–Z</strong><span class="mk-tre-stat-card__hint">Ký tự đầu mã GT</span></article>'
					+ '<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Bảo lưu</span><strong class="mk-tre-stat-card__value">ngày</strong><span class="mk-tre-stat-card__hint">Theo từng hạng</span></article>';
				$('#mk-tre-stats').html(htmlAff);
				return;
			}
			if (this.activeTab === 'questions') {
				var bank = store.getScreeningBank ? store.getScreeningBank() : { questions: [], levels: [] };
				var qCount = (bank.questions || []).length;
				var lvCount = (bank.levels || []).length;
				$('#mk-tre-stats').html(
					'<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Câu hỏi</span><strong class="mk-tre-stat-card__value">' + qCount + '</strong><span class="mk-tre-stat-card__hint">3 câu gốc bắt buộc</span></article>'
					+ '<article class="mk-tre-stat-card mk-tre-stat-card--accent"><span class="mk-tre-stat-card__label">Mức xếp loại</span><strong class="mk-tre-stat-card__value">' + lvCount + '</strong><span class="mk-tre-stat-card__hint">Khớp đáp án, không cộng điểm</span></article>'
				);
				return;
			}
			var rules = store.getRules();
			var active = countActiveRules(rules);
			var tags = store.getTags().length;
			var scenarios = store.getScenarios().length;
			var html = ''
				+ '<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Tổng rule</span><strong class="mk-tre-stat-card__value">' + rules.length + '</strong><span class="mk-tre-stat-card__hint">Cấu hình trạng thái KH</span></article>'
				+ '<article class="mk-tre-stat-card mk-tre-stat-card--accent"><span class="mk-tre-stat-card__label">Đang bật</span><strong class="mk-tre-stat-card__value">' + active + '</strong><span class="mk-tre-stat-card__hint">Rule active</span></article>'
				+ '<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Tag</span><strong class="mk-tre-stat-card__value">' + tags + '</strong><span class="mk-tre-stat-card__hint">Nhãn phân loại</span></article>'
				+ '<article class="mk-tre-stat-card"><span class="mk-tre-stat-card__label">Kịch bản</span><strong class="mk-tre-stat-card__value">' + scenarios + '</strong><span class="mk-tre-stat-card__hint">Mẫu tin nhắn</span></article>';
			$('#mk-tre-stats').html(html);
		},

		renderSection: function (title, subtitle, actionHtml, bodyHtml) {
			return ''
				+ '<section class="mk-tre-section">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">' + title + '</h2>'
				+ (subtitle ? '<p class="mk-tre-section__sub">' + subtitle + '</p>' : '')
				+ '    </div>'
				+ (actionHtml ? '<div class="mk-tre-section__actions">' + actionHtml + '</div>' : '')
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">' + bodyHtml + '</div>'
				+ '</section>';
		},

		renderPanel: function () {
			var $panel = $('#mk-tre-panel');
			if (this.activeTab === 'rules') $panel.html(this.renderRulesTab());
			else if (this.activeTab === 'tags') $panel.html(this.renderTagsTab());
			else if (this.activeTab === 'affiliate') $panel.html(this.renderAffiliateTab());
			else if (this.activeTab === 'questions') $panel.html(this.renderQuestionsTab());
			else if (this.activeTab === 'lifecycle') $panel.html(this.renderLifecycleTab());
			else $panel.html(this.renderScenariosTab());
			if (this.activeTab === 'lifecycle') {
				this.mountLifecycleTab($panel[0]);
			}
		},

		/**
		 * Tab "Vòng đời khách" — khai báo mapping tag → giai đoạn.
		 * Dùng module dùng chung MkLifecycleStageMap.
		 */
		renderLifecycleTab: function () {
			return ''
				+ '<section class="mk-tre-section">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Vòng đời khách hàng</h2>'
				+ '      <p class="mk-tre-section__sub">Chọn giai đoạn cho từng tag — hệ thống sẽ xếp khách vào giai đoạn đó khi khách mang tag. Khách không có tag khớp sẽ được hệ thống tự tính từ lịch sử mua nguyên liệu.</p>'
				+ '    </div>'
				+ '    <div class="mk-tre-section__actions">'
				+ '      <a class="mk-tre-btn mk-tre-btn--ghost" href="index.php?module=Contacts&amp;view=Lifecycle&amp;app=SALES">Mở Quản lý vòng đời khách</a>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">'
				+ '    <div id="mk-tre-lifecycle-mount" class="mk-tre-lifecycle-mount"></div>'
				+ '  </div>'
				+ '</section>';
		},

		mountLifecycleTab: function (container) {
			if (!container) { return; }
			var mount = container.querySelector('#mk-tre-lifecycle-mount');
			if (!mount) { return; }
			if (!window.MkLifecycleStageMap || typeof window.MkLifecycleStageMap.render !== 'function') {
				mount.innerHTML = '<p class="mk-tre-muted">Không tải được bộ quản lý giai đoạn.</p>';
				return;
			}
			window.MkLifecycleStageMap.render(mount);
		},

		sheetScoreLabel: function (groupName, key, cfg) {
			cfg = cfg || (store.getSheetScoring ? store.getSheetScoring() : {});
			var labels = (cfg && cfg.labels && cfg.labels[groupName]) ? cfg.labels[groupName] : {};
			if (labels && labels[key]) return String(labels[key]);
			var fallback = {
				q1: { A: 'Chuẩn bị mở quán', B: 'Đã có quán', C: 'Gặp vấn đề / cải thiện', D: 'Gia đình / sở thích' },
				q2: { A: 'Xe đẩy', B: 'Topping', C: 'Pha máy', D: 'Máy lạnh', E: 'Sân vườn', F: 'Không gian mở', G: 'Gia đình / sở thích' },
				q3: { A: 'Dưới 50 triệu', B: '50–100 triệu', C: '100–300 triệu', D: '300–500 triệu', E: 'Từ 500 triệu' },
				region: { 'Khu vực 1': 'KV1', 'Khu vực 2': 'KV2', 'Khu vực 3': 'KV3' },
			};
			return (fallback[groupName] && fallback[groupName][key]) ? fallback[groupName][key] : '';
		},

		sheetScoreKeys: function (scoreMap) {
			return Object.keys(scoreMap || {}).sort(function (a, b) {
				if (/^[A-Z]$/.test(a) && /^[A-Z]$/.test(b)) return a.localeCompare(b);
				return String(a).localeCompare(String(b), 'vi');
			});
		},

		nextSheetLetter: function (existingKeys) {
			var used = {};
			(existingKeys || []).forEach(function (k) { used[String(k).toUpperCase()] = true; });
			var letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
			for (var i = 0; i < letters.length; i++) {
				if (!used[letters.charAt(i)]) return letters.charAt(i);
			}
			return '';
		},

		renderSheetScoringRow: function (groupName, key, score, label) {
			var isRegion = groupName === 'region';
			var keyCell = isRegion
				? '<input type="text" class="mk-tre-input mk-tre-input--score-key js-tre-score-key" data-group="region" value="' + esc(key) + '" />'
				: '<strong class="mk-tre-aff-prefix">' + esc(key) + '</strong>';
			return ''
				+ '<tr class="js-tre-score-row" data-group="' + esc(groupName) + '" data-key="' + esc(key) + '">'
				+ '  <td>' + keyCell + '</td>'
				+ '  <td><input type="number" class="mk-tre-input mk-tre-input--score js-tre-score-input" data-group="' + esc(groupName) + '" data-key="' + esc(key) + '" value="' + esc(score) + '" /></td>'
				+ '  <td><input type="text" class="mk-tre-input mk-tre-input--score-label js-tre-score-label" data-group="' + esc(groupName) + '" data-key="' + esc(key) + '" value="' + esc(label || '') + '" placeholder="Ghi chú đáp án" /></td>'
				+ '  <td class="mk-tre-actions"><button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-score-del" title="Xoá đáp án">' + ICONS.trash + '</button></td>'
				+ '</tr>';
		},

		renderSheetScoringRows: function (groupName, scoreMap, cfg) {
			var keys = this.sheetScoreKeys(scoreMap);
			if (!keys.length) {
				return '<tr class="js-tre-score-empty"><td colspan="4" class="mk-tre-empty">Chưa có đáp án — bấm Thêm đáp án</td></tr>';
			}
			var rows = '';
			for (var i = 0; i < keys.length; i++) {
				var key = keys[i];
				var score = (scoreMap && scoreMap[key] != null) ? scoreMap[key] : 0;
				rows += this.renderSheetScoringRow(groupName, key, score, this.sheetScoreLabel(groupName, key, cfg));
			}
			return rows;
		},

		renderSheetScoreCard: function (title, groupName, scoreMap, cfg, firstCol) {
			var addLabel = groupName === 'region' ? 'Thêm khu vực' : 'Thêm đáp án';
			return ''
				+ '<article class="mk-tre-score-card" data-score-group="' + esc(groupName) + '">'
				+ '  <div class="mk-tre-score-card__head">'
				+ '    <h3>' + esc(title) + '</h3>'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-score-add" data-group="' + esc(groupName) + '">' + ICONS.plus + ' ' + esc(addLabel) + '</button>'
				+ '  </div>'
				+ '  <div class="mk-tre-table-wrap"><table class="mk-tre-table mk-tre-table--score"><thead><tr>'
				+ '    <th>' + esc(firstCol) + '</th><th>Điểm</th><th>Ghi chú</th><th class="mk-tre-th-actions">Thao tác</th>'
				+ '  </tr></thead><tbody>'
				+ this.renderSheetScoringRows(groupName, scoreMap, cfg)
				+ '</tbody></table></div>'
				+ '</article>';
		},

		questionOptionRow: function (opt) {
			opt = opt || { code: '', label: '' };
			return ''
				+ '<div class="mk-q-opt js-tre-opt-row">'
				+ '  <input class="mk-q-opt__code js-tre-opt-code" value="' + esc(opt.code || '') + '" maxlength="3" placeholder="A" aria-label="Mã đáp án" />'
				+ '  <input class="mk-q-opt__label js-tre-opt-label" value="' + esc(opt.label || '') + '" placeholder="Nội dung đáp án" aria-label="Nội dung đáp án" />'
				+ '  <button type="button" class="mk-q-opt__del js-tre-opt-del" title="Xoá đáp án">×</button>'
				+ '</div>';
		},

		questionCardHtml: function (q, index) {
			q = q || { id: 'c' + (index || 4), label: '', required: false, core: false, options: [{ code: 'A', label: '' }] };
			var opts = (q.options && q.options.length) ? q.options : [{ code: 'A', label: '' }];
			var self = this;
			var badge = q.core || q.required
				? '<span class="mk-q-badge mk-q-badge--req">Bắt buộc</span>'
				: '<span class="mk-q-badge">Không bắt buộc</span>';
			return ''
				+ '<article class="mk-q-card js-tre-q-card">'
				+ '  <header class="mk-q-card__head">'
				+ '    <div class="mk-q-card__num">' + (index || '') + '</div>'
				+ '    <div class="mk-q-card__titles">'
				+ '      <input class="mk-q-card__title js-tre-q-label" value="' + esc(q.label || '') + '" placeholder="Nội dung câu hỏi" />'
				+ '      <div class="mk-q-card__meta">' + badge
				+ '        <span class="mk-q-code">Mã <input class="js-tre-q-id" value="' + esc(q.id || '') + '"' + (q.core ? ' readonly' : '') + ' /></span>'
				+ '      </div>'
				+ '    </div>'
				+ '    <label class="mk-q-switch"><input type="checkbox" class="js-tre-q-required"' + ((q.required || q.core) ? ' checked' : '') + (q.core ? ' disabled' : '') + ' /><span>Bắt buộc trả lời</span></label>'
				+ (q.core ? '' : '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-q-del">Xoá câu</button>')
				+ '  </header>'
				+ '  <div class="mk-q-opts">'
				+ '    <div class="mk-q-opts__label">Đáp án Sales chọn khi gọi</div>'
				+ '    <div class="js-tre-opt-list">' + opts.map(function (o) { return self.questionOptionRow(o); }).join('') + '</div>'
				+ '    <button type="button" class="mk-q-addopt js-tre-opt-add">+ Thêm đáp án</button>'
				+ '  </div>'
				+ '</article>';
		},

		levelTone: function (code) {
			if (code === 'khong_du_dk') return 'stop';
			if (code === 'sieu_tiem_nang') return 'hot';
			if (code === 'tiem_nang') return 'good';
			return 'mid';
		},

		levelPlain: function (lv) {
			var bits = (lv.when || []).map(function (c) {
				var q = String(c.q || '').replace(/^c/i, 'Câu ');
				if (c.op === 'in') return q + ' là ' + String(c.value || '').replace(/,/g, ' hoặc ');
				return q + ' là ' + c.value;
			});
			return bits.length ? bits.join(', và ') : 'Áp dụng khi chưa khớp mức nào phía trên';
		},

		renderQuestionsTab: function () {
			var self = this;
			var bank = store.getScreeningBank ? store.getScreeningBank() : { questions: [], levels: [] };
			var questions = bank.questions || [];
			var levels = bank.levels || [];
			var qRows = questions.map(function (q, idx) {
				return self.questionCardHtml(q, idx + 1);
			}).join('');
			var lvRows = levels.map(function (lv, idx) {
				var when = (lv.when || []).map(function (c) {
					return c.q + (c.op === 'in' ? ' in ' : '=') + c.value;
				}).join(' & ');
				var tone = self.levelTone(lv.code);
				return ''
					+ '<article class="mk-lv js-tre-lv-row mk-lv--' + tone + '">'
					+ '  <div class="mk-lv__order">' + (idx + 1) + '</div>'
					+ '  <div class="mk-lv__main">'
					+ '    <div class="mk-lv__name">' + esc(lv.label || lv.code) + '</div>'
					+ '    <div class="mk-lv__plain">' + esc(self.levelPlain(lv)) + '</div>'
					+ '    <div class="mk-lv__edit">'
					+ '      <label>Tên mức<input class="mk-tre-input js-tre-lv-label" value="' + esc(lv.label || '') + '" /></label>'
					+ '      <label>Mã<input class="mk-tre-input js-tre-lv-code" value="' + esc(lv.code || '') + '" /></label>'
					+ '      <label>Thứ tự xét<input class="mk-tre-input js-tre-lv-prio" type="number" value="' + esc(lv.priority) + '" /></label>'
					+ '      <label class="mk-lv__when">Khi khách trả lời<input class="mk-tre-input js-tre-lv-when" value="' + esc(when) + '" placeholder="c3=F hoặc c1 in A,B & c2=A" /></label>'
					+ '    </div>'
					+ '  </div>'
					+ '</article>';
			}).join('');
			var qsheet = (store.getQbankSheet && store.getQbankSheet()) || {};
			var qsheetUrl = esc(qsheet.spreadsheet_url || '');
			var autoOn = qsheet.auto_sync !== false && qsheet.auto_sync !== 0 && qsheet.auto_sync !== '0';
			var qsheetMeta = '';
			if (qsheet.last_sync_at) {
				qsheetMeta = 'Lần sync gần nhất: ' + esc(qsheet.last_sync_at)
					+ (qsheet.last_bank_type ? (' · ' + esc(qsheet.last_bank_type)) : '');
			}
			if (qsheet.last_error) {
				qsheetMeta += (qsheetMeta ? ' · ' : '') + 'Lỗi: ' + esc(qsheet.last_error);
			}
			return ''
				+ '<div class="mk-q-page">'
				+ '  <section class="mk-tre-section mk-tre-section--import mk-q-sheet-bar">'
				+ '    <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Google Sheet bộ tiêu chuẩn 990k</h2>'
				+ '      <p class="mk-tre-section__sub">Sheet live: trái = bộ 3 câu hỏi, phải = ma trận 80 tổ hợp. Share Viewer với Service Account. Bật tự cập nhật để CRM nạp lại khi Sheet đổi (mỗi ~5 phút).</p>'
				+ '    </div><div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-qbank-sheet-save">Lưu link</button>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-qbank-sheet-sync">Sync ngay</button>'
				+ '    </div></div>'
				+ '    <div class="mk-tre-section__body">'
				+ '      <label class="mk-tre-field">URL / ID Spreadsheet'
				+ '        <input type="text" class="mk-tre-input js-tre-qbank-sheet-url" placeholder="https://docs.google.com/spreadsheets/d/…" value="' + qsheetUrl + '" />'
				+ '      </label>'
				+ '      <label class="mk-q-autosync"><input type="checkbox" class="js-tre-qbank-auto-sync"' + (autoOn ? ' checked' : '') + ' /> Tự động cập nhật từ Sheet khi có thay đổi</label>'
				+ (qsheetMeta ? ('<p class="mk-tre-muted js-tre-qbank-sheet-meta">' + qsheetMeta + '</p>') : '<p class="mk-tre-muted js-tre-qbank-sheet-meta" hidden></p>')
				+ '      <p class="mk-tre-import-status js-tre-qbank-sheet-status" hidden></p>'
				+ '    </div>'
				+ '  </section>'
				+ self.renderGd14SheetMirror()
				+ '  <details class="mk-q-advanced">'
				+ '    <summary>Tuỳ chọn nâng cao (Import Excel · Sàng lọc · Tuibao · Bộ tuỳ chỉnh)</summary>'
				+ '    <div class="mk-q-advanced__body">'
				+ '  <section class="mk-tre-section mk-tre-section--import">'
				+ '    <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Import Excel bộ tiêu chuẩn</h2>'
				+ '      <p class="mk-tre-section__sub">Nạp file GD11 / GD14 / GD12 (.xlsx). GD11 → sàng lọc; GD14 → câu 990k; GD12 chỉ đọc đối chiếu.</p>'
				+ '    </div><div class="mk-tre-section__actions">'
				+ '      <label class="mk-tre-btn mk-tre-btn--ghost mk-tre-file">'
				+ '        <input type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="js-tre-qbank-file" hidden />'
				+ '        Chọn file .xlsx'
				+ '      </label>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-qbank-import">Import vào CRM</button>'
				+ '    </div></div>'
				+ '    <div class="mk-tre-section__body"><p class="mk-tre-import-status js-tre-qbank-status" hidden></p></div>'
				+ '  </section>'
				+ '  <section class="mk-tre-section">'
				+ '    <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Câu hỏi sàng lọc (GD11)</h2>'
				+ '      <p class="mk-tre-section__sub">Ba câu đầu luôn phải hỏi. Câu thêm thì hỏi khi cần. Sales chọn đáp án, hệ thống tự xếp vào một mức ở dưới.</p>'
				+ '    </div><div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-q-add">Thêm câu</button>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-q-save">Lưu</button>'
				+ '    </div></div>'
				+ '    <div class="mk-tre-section__body"><div class="mk-q-list js-tre-q-list">' + qRows + '</div></div>'
				+ '  </section>'
				+ '  <section class="mk-tre-section">'
				+ '    <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Trả lời xong thì thuộc nhóm nào</h2>'
				+ '      <p class="mk-tre-section__sub">Đọc từ trên xuống. Dòng nào đúng trước thì lấy dòng đó. Không cộng điểm.</p>'
				+ '    </div><div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-lv-add">Thêm mức</button>'
				+ '    </div></div>'
				+ '    <div class="mk-tre-section__body"><div class="mk-lv-list js-tre-lv-list">' + lvRows + '</div></div>'
				+ '  </section>'
				+ self.renderGd14QuestionsSection()
				+ self.renderTuibaoQuestionsSection()
				+ self.renderCustomQuestionBanksSection()
				+ '    </div>'
				+ '  </details>'
				+ '</div>';
		},

		/**
		 * Layout giống Sheet: trái Phần 1 bộ câu hỏi, phải Phần 2 ma trận.
		 */
		renderGd14SheetMirror: function () {
			var bank = store.getGd14Questions ? store.getGd14Questions() : { questions: [], matrix: { rows: [] } };
			var questions = bank.questions || [];
			var matrix = bank.matrix || { rows: [], header_keys: [], headers: [] };
			var left = this.renderGd14Part1(questions);
			var right = this.renderGd14Part2(matrix);
			var qCount = questions.length;
			var mCount = (matrix.rows || []).length;
			return ''
				+ '<section class="mk-tre-section mk-q-sheet-mirror">'
				+ '  <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '    <h2 class="mk-tre-section__title">Bộ tiêu chuẩn 990k (theo Sheet)</h2>'
				+ '    <p class="mk-tre-section__sub">' + qCount + ' câu hỏi · ' + mCount + ' tổ hợp ma trận. Sửa trên Google Sheet rồi bấm Sync (hoặc chờ tự cập nhật).</p>'
				+ '  </div></div>'
				+ '  <div class="mk-q-split">'
				+ '    <div class="mk-q-split__left">'
				+ '      <h3 class="mk-q-split__title">Phần 1 · Bộ câu hỏi</h3>'
				+ left
				+ '    </div>'
				+ '    <div class="mk-q-split__right">'
				+ '      <h3 class="mk-q-split__title">Phần 2 · Ma trận đáp án</h3>'
				+ right
				+ '    </div>'
				+ '  </div>'
				+ '</section>';
		},

		renderGd14Part1: function (questions) {
			if (!questions || !questions.length) {
				return '<p class="mk-tre-muted">Chưa có câu hỏi. Bấm «Sync ngay» để nạp từ Google Sheet.</p>';
			}
			return questions.map(function (q, idx) {
				var opts = (q.options || []).map(function (opt) {
					var meta = [];
					if (opt.group_label) meta.push(opt.group_label);
					if (opt.block) meta.push('Chặn: ' + opt.block);
					if (opt.variant) meta.push('Lời: ' + opt.variant);
					return ''
						+ '<li class="mk-q-part1__opt">'
						+ '  <span class="mk-q-part1__code">' + esc(String(opt.code || '').toUpperCase()) + '</span>'
						+ '  <span class="mk-q-part1__label">' + esc(opt.label || '') + '</span>'
						+ (meta.length ? ('<span class="mk-q-part1__meta">' + esc(meta.join(' · ')) + '</span>') : '')
						+ '</li>';
				}).join('');
				return ''
					+ '<article class="mk-q-part1__q">'
					+ '  <h4 class="mk-q-part1__q-title">Câu ' + (idx + 1) + ' — ' + esc(q.label || '') + '</h4>'
					+ '  <ul class="mk-q-part1__opts">' + opts + '</ul>'
					+ '</article>';
			}).join('');
		},

		renderGd14Part2: function (matrix) {
			var rows = (matrix && matrix.rows) || [];
			if (!rows.length) {
				return '<p class="mk-tre-muted">Chưa có ma trận. Sync Sheet để nạp 80 tổ hợp (Phần 2).</p>';
			}
			var keys = (matrix.header_keys && matrix.header_keys.length)
				? matrix.header_keys
				: ['stt', 'c1', 'c2', 'c3', 'group', 'model', 'invite', 'variant', 'conflict', 'key'];
			var labels = {
				stt: 'STT', c1: 'Câu 1', c2: 'Câu 2', c3: 'Câu 3',
				group: 'Nhóm KH', model: 'Mô hình',
				block1: 'Chặn C1', block2: 'Chặn C2', block3: 'Chặn C3',
				invite: 'Được mời Combo', variant: 'Biến thể lời', conflict: 'Cờ mâu thuẫn', key: 'Khoá'
			};
			var head = keys.map(function (k) {
				return '<th>' + esc(labels[k] || k) + '</th>';
			}).join('');
			var body = rows.map(function (row) {
				var invite = String(row.invite || '');
				var invited = /được mời|co$|^có$/i.test(invite) && !/^không/i.test(invite);
				var trClass = invited ? ' is-invite' : '';
				if (/^có$/i.test(String(row.conflict || ''))) {
					trClass += ' is-conflict';
				}
				var tds = keys.map(function (k) {
					return '<td>' + esc(row[k] != null ? String(row[k]) : '') + '</td>';
				}).join('');
				return '<tr class="' + trClass + '">' + tds + '</tr>';
			}).join('');
			return ''
				+ '<div class="mk-q-matrix-wrap">'
				+ '  <table class="mk-q-matrix">'
				+ '    <thead><tr>' + head + '</tr></thead>'
				+ '    <tbody>' + body + '</tbody>'
				+ '  </table>'
				+ '</div>';
		},

		renderCustomQuestionBanksSection: function () {
			var self = this;
			var banks = (store.getQuestionBanks ? store.getQuestionBanks() : []).filter(function (b) {
				return !b.builtin && Number(b.id) >= 4;
			});
			var blocks = banks.map(function (b) {
				return self.customBankSectionHtml(b);
			}).join('');
			return ''
				+ '<section class="mk-tre-section" style="margin-top:28px">'
				+ '  <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '    <h2 class="mk-tre-section__title">Bộ câu hỏi tuỳ chỉnh</h2>'
				+ '    <p class="mk-tre-section__sub">Thêm bộ mới khi khách có quy trình xác minh ngoài Offline / 990k / Tuibao. Bộ target Leads sẽ hiện ở Google Sheet → Giai đoạn khi vào Leads.</p>'
				+ '  </div><div class="mk-tre-section__actions">'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-bank-create">＋ Thêm bộ câu hỏi</button>'
				+ '  </div></div>'
				+ '  <div class="mk-tre-section__body">'
				+ (blocks || '<p class="mk-tre-muted">Chưa có bộ tuỳ chỉnh. Bấm «Thêm bộ câu hỏi» để tạo.</p>')
				+ '  </div>'
				+ '</section>';
		},

		customBankSectionHtml: function (bank) {
			var self = this;
			bank = bank || {};
			var id = bank.id;
			var questions = bank.questions || [];
			var cards = questions.map(function (q, idx) {
				var html = self.questionCardHtml(q, idx + 1);
				html = html.replace(/js-tre-q-card/g, 'js-tre-custom-q-card');
				html = html.replace(
					'<article class="mk-q-card js-tre-custom-q-card">',
					'<article class="mk-q-card js-tre-custom-q-card" data-bank-id="' + esc(String(id)) + '">'
				);
				return html;
			}).join('');
			if (!cards) {
				cards = '<p class="mk-tre-muted">Chưa có câu hỏi.</p>';
			}
			var targetLabel = bank.target === 'servicecontracts' ? 'Nhượng quyền (SC)' : 'Leads';
			return ''
				+ '<article class="mk-tre-section mk-tre-section--nested js-tre-custom-bank" data-bank-id="' + esc(String(id)) + '" style="margin-top:16px;border:1px solid #e2e8f0;border-radius:12px;padding:14px">'
				+ '  <div class="mk-tre-section__head" style="margin-bottom:10px"><div class="mk-tre-section__titles">'
				+ '    <h3 class="mk-tre-section__title" style="font-size:1rem">' + esc(bank.name || ('Bộ #' + id)) + '</h3>'
				+ '    <p class="mk-tre-section__sub">Mã <code>' + esc(bank.code || '') + '</code> · ' + esc(targetLabel) + '</p>'
				+ '  </div><div class="mk-tre-section__actions">'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-custom-q-add" data-bank-id="' + esc(String(id)) + '">Thêm câu</button>'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-custom-bank-save" data-bank-id="' + esc(String(id)) + '">Lưu bộ này</button>'
				+ '  </div></div>'
				+ '  <div class="mk-q-list js-tre-custom-q-list" data-bank-id="' + esc(String(id)) + '">' + cards + '</div>'
				+ '</article>';
		},

		collectCustomBankPayload: function (bankId) {
			var banks = store.getQuestionBanks ? store.getQuestionBanks() : [];
			var meta = { code: 'bank' + bankId, name: 'Bộ #' + bankId, target: 'leads' };
			banks.forEach(function (b) {
				if (Number(b.id) === Number(bankId)) {
					meta = { code: b.code, name: b.name, target: b.target || 'leads' };
				}
			});
			var questions = [];
			$('#mk-tre-panel .js-tre-custom-q-card[data-bank-id="' + bankId + '"]').each(function () {
				var $c = $(this);
				var id = String($c.find('.js-tre-q-id').val() || '').trim();
				var label = String($c.find('.js-tre-q-label').val() || '').trim();
				var options = [];
				$c.find('.js-tre-opt-row').each(function () {
					var code = String($(this).find('.js-tre-opt-code').val() || '').trim();
					var olabel = String($(this).find('.js-tre-opt-label').val() || '').trim();
					if (code && olabel) options.push({ code: code, label: olabel });
				});
				if (!id && !label) return;
				questions.push({
					id: id || ('q' + (questions.length + 1)),
					label: label || id,
					required: !!$c.find('.js-tre-q-required').prop('checked'),
					core: false,
					options: options,
				});
			});
			return { id: Number(bankId), meta: meta, questions: questions, levels: [] };
		},

		renderTuibaoQuestionsSection: function () {
			var self = this;
			var bank = store.getTuibaoQuestions ? store.getTuibaoQuestions() : { questions: [] };
			var questions = bank.questions || [];
			var cards = questions.map(function (q, idx) {
				return self.tuibaoCardHtml(q, idx + 1);
			}).join('');
			return ''
				+ '<section class="mk-tre-section" style="margin-top:28px">'
				+ '  <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '    <h2 class="mk-tre-section__title">Câu hỏi Tuibao (nhượng quyền)</h2>'
				+ '    <p class="mk-tre-section__sub">5 câu xác minh khách nhượng quyền. Tài chính từ Sheet vào cột list (không nằm trong bộ câu hỏi). Câu 1 = Mặt bằng (seed Sheet); câu 2–5 chỉnh sau.</p>'
				+ '  </div><div class="mk-tre-section__actions">'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-tuibao-save">Lưu câu Tuibao</button>'
				+ '  </div></div>'
				+ '  <div class="mk-tre-section__body"><div class="mk-q-list js-tre-tuibao-list">' + cards + '</div></div>'
				+ '</section>';
		},

		tuibaoCardHtml: function (q, index) {
			q = q || {};
			q.core = true;
			q.required = true;
			var html = this.questionCardHtml(q, index);
			return html.replace(/js-tre-q-card/g, 'js-tre-tuibao-card');
		},

		readTuibaoQuestionsForm: function () {
			var questions = [];
			$('#mk-tre-panel .js-tre-tuibao-card').each(function () {
				var $card = $(this);
				var options = [];
				$card.find('.js-tre-opt-row').each(function () {
					var code = String($(this).find('.js-tre-opt-code').val() || '').trim().toLowerCase();
					var label = String($(this).find('.js-tre-opt-label').val() || '').trim();
					if (!code || !label) return;
					options.push({ code: code, label: label });
				});
				var id = String($card.find('.js-tre-q-id').val() || '').trim().toLowerCase();
				var label = String($card.find('.js-tre-q-label').val() || '').trim();
				if (!id || !label || !options.length) return;
				questions.push({ id: id, label: label, options: options });
			});
			return { questions: questions };
		},

		renderGd14QuestionsSection: function () {
			var self = this;
			var bank = store.getGd14Questions ? store.getGd14Questions() : { questions: [] };
			var questions = bank.questions || [];
			var cards = questions.map(function (q, idx) {
				return self.gd14CardHtml(q, idx + 1);
			}).join('');
			return ''
				+ '<section class="mk-tre-section" style="margin-top:28px">'
				+ '  <div class="mk-tre-section__head"><div class="mk-tre-section__titles">'
				+ '    <h2 class="mk-tre-section__title">Câu hỏi 990k</h2>'
				+ '    <p class="mk-tre-section__sub">Dùng khi xác minh lead gắn tag 990k. Sửa chữ câu và đáp án tại đây. Không dùng để xếp tiềm năng.</p>'
				+ '  </div><div class="mk-tre-section__actions">'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-gd14-add">Thêm câu</button>'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-gd14-save">Lưu câu 990k</button>'
				+ '  </div></div>'
				+ '  <div class="mk-tre-section__body"><div class="mk-q-list js-tre-gd14-list">' + cards + '</div></div>'
				+ self.renderGd14ResultsSection(bank.results || [])
				+ '</section>';
		},

		gd14GroupLabel: function (group) {
			if (group === 'chan_moi') return 'Chặn mời khóa cao';
			if (group === 'loi_tu_van') return 'Lời tư vấn';
			if (group === 'mau_thuan') return 'Đáp án mâu thuẫn';
			return group;
		},

		renderGd14ResultsSection: function (results) {
			var self = this;
			var rows = (results || []).map(function (row) {
				var when = (row.when || []).map(function (c) {
					if (c.op === 'in') return c.q + ' in ' + c.value;
					if (c.op === 'neq') return c.q + '!=' + c.value;
					return c.q + '=' + c.value;
				}).join(' & ');
				return ''
					+ '<article class="mk-lv js-tre-gd14-result">'
					+ '  <div class="mk-lv__main"><div class="mk-lv__edit">'
					+ '    <label>Kết quả hiện cho Sales<input class="mk-tre-input js-tre-gd14-label" value="' + esc(row.label || '') + '" /></label>'
					+ '    <label>Nhóm<select class="mk-tre-input mk-tre-input--select js-tre-gd14-group">'
					+ '      <option value="chan_moi"' + (row.group === 'chan_moi' ? ' selected' : '') + '>Chặn mời Combo / Mở quán</option>'
					+ '      <option value="loi_tu_van"' + (row.group === 'loi_tu_van' ? ' selected' : '') + '>Lời tư vấn</option>'
					+ '      <option value="mau_thuan"' + (row.group === 'mau_thuan' ? ' selected' : '') + '>Hỏi lại vì mâu thuẫn</option>'
					+ '    </select></label>'
					+ '    <label>Thứ tự<input class="mk-tre-input js-tre-gd14-prio" type="number" value="' + esc(row.priority || 100) + '" /></label>'
					+ '    <label class="mk-lv__when">Khi khách trả lời<input class="mk-tre-input js-tre-gd14-when" value="' + esc(when) + '" placeholder="c2 in a,b hoặc c1=d" /></label>'
					+ '    <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-gd14-result-del">Xoá dòng</button>'
					+ '  </div></div>'
					+ '</article>';
			}).join('');
			return ''
				+ '<div class="mk-tre-section__head" style="margin-top:18px"><div class="mk-tre-section__titles">'
				+ '  <h2 class="mk-tre-section__title">Chọn đáp án thì ra kết quả nào</h2>'
				+ '  <p class="mk-tre-section__sub">Đây là ma trận 990k. Không xếp tiềm năng. Khớp một dòng “chặn mời” thì không mời Combo và Mở quán bài bản. Không khớp dòng lời tư vấn thì dùng lời Quán. Khớp dòng mâu thuẫn thì Sales hỏi lại.</p>'
				+ '</div><div class="mk-tre-section__actions">'
				+ '  <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-gd14-result-add">Thêm dòng kết quả</button>'
				+ '</div></div>'
				+ '<div class="mk-tre-section__body"><div class="mk-lv-list js-tre-gd14-results">' + rows + '</div></div>';
		},

		renderGd14ResultBlank: function () {
			return ''
				+ '<article class="mk-lv js-tre-gd14-result">'
				+ '  <div class="mk-lv__main"><div class="mk-lv__edit">'
				+ '    <label>Kết quả hiện cho Sales<input class="mk-tre-input js-tre-gd14-label" value="" /></label>'
				+ '    <label>Nhóm<select class="mk-tre-input mk-tre-input--select js-tre-gd14-group">'
				+ '      <option value="chan_moi">Chặn mời Combo / Mở quán</option>'
				+ '      <option value="loi_tu_van">Lời tư vấn</option>'
				+ '      <option value="mau_thuan">Hỏi lại vì mâu thuẫn</option>'
				+ '    </select></label>'
				+ '    <label>Thứ tự<input class="mk-tre-input js-tre-gd14-prio" type="number" value="50" /></label>'
				+ '    <label class="mk-lv__when">Khi khách trả lời<input class="mk-tre-input js-tre-gd14-when" placeholder="c2 in a,b hoặc c1=d" /></label>'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-gd14-result-del">Xoá dòng</button>'
				+ '  </div></div></article>';
		},

		gd14CardHtml: function (q, index) {
			var html = this.questionCardHtml({
				id: q.id,
				label: q.label,
				required: false,
				core: false,
				options: q.options
			}, index);
			return html.replace('js-tre-q-card', 'js-tre-gd14-card').replace('js-tre-q-del', 'js-tre-gd14-del');
		},

		readGd14QuestionsForm: function () {
			var questions = [];
			$('#mk-tre-panel .js-tre-gd14-card').each(function () {
				var $card = $(this);
				var options = [];
				$card.find('.js-tre-opt-row').each(function () {
					var code = String($(this).find('.js-tre-opt-code').val() || '').trim();
					var label = String($(this).find('.js-tre-opt-label').val() || '').trim();
					if (!code || !label) return;
					options.push({ code: code, label: label });
				});
				var id = String($card.find('.js-tre-q-id').val() || '').trim();
				var label = String($card.find('.js-tre-q-label').val() || '').trim();
				if (!id || !label || !options.length) return;
				questions.push({ id: id, label: label, options: options });
			});
			return { questions: questions, results: self.readGd14ResultsForm() };
		},

		readGd14ResultsForm: function () {
			var results = [];
			$('#mk-tre-panel .js-tre-gd14-result').each(function () {
				var $row = $(this);
				var when = [];
				String($row.find('.js-tre-gd14-when').val() || '').split('&').forEach(function (part) {
					part = part.trim();
					if (!part) return;
					var inMatch = part.match(/^([a-zA-Z0-9_]+)\s+in\s+(.+)$/i);
					if (inMatch) {
						when.push({ q: inMatch[1].toLowerCase(), op: 'in', value: inMatch[2].replace(/\s/g, '').toLowerCase() });
						return;
					}
					var neq = part.split('!=');
					if (neq.length === 2) {
						when.push({ q: neq[0].trim().toLowerCase(), op: 'neq', value: neq[1].trim().toLowerCase() });
						return;
					}
					var eq = part.split('=');
					if (eq.length >= 2) {
						when.push({ q: eq[0].trim().toLowerCase(), op: 'eq', value: eq.slice(1).join('=').trim().toLowerCase() });
					}
				});
				results.push({
					group: $row.find('.js-tre-gd14-group').val(),
					label: $row.find('.js-tre-gd14-label').val(),
					priority: parseInt($row.find('.js-tre-gd14-prio').val(), 10) || 100,
					when: when
				});
			});
			return results;
		},

		readQuestionsForm: function () {
			var questions = [];
			$('#mk-tre-panel .js-tre-q-card').each(function () {
				var $card = $(this);
				var options = [];
				$card.find('.js-tre-opt-row').each(function () {
					var code = String($(this).find('.js-tre-opt-code').val() || '').trim();
					var label = String($(this).find('.js-tre-opt-label').val() || '').trim();
					if (!code || !label) return;
					options.push({ code: code, label: label });
				});
				questions.push({
					id: $card.find('.js-tre-q-id').val(),
					label: $card.find('.js-tre-q-label').val(),
					required: $card.find('.js-tre-q-required').prop('checked') || $card.find('.js-tre-q-required').prop('disabled'),
					active: true,
					options: options
				});
			});
			var levels = [];
			$('#mk-tre-panel .js-tre-lv-row').each(function () {
				var $row = $(this);
				var when = [];
				String($row.find('.js-tre-lv-when').val() || '').split('&').forEach(function (part) {
					part = part.trim();
					if (!part) return;
					var inMatch = part.match(/^([a-zA-Z0-9_]+)\s+in\s+(.+)$/i);
					if (inMatch) {
						when.push({ q: inMatch[1].toLowerCase(), op: 'in', value: inMatch[2].replace(/\s/g, '') });
						return;
					}
					var eq = part.split('=');
					if (eq.length >= 2) {
						when.push({ q: eq[0].trim().toLowerCase(), op: 'eq', value: eq.slice(1).join('=').trim() });
					}
				});
				levels.push({
					code: $row.find('.js-tre-lv-code').val(),
					label: $row.find('.js-tre-lv-label').val(),
					priority: parseInt($row.find('.js-tre-lv-prio').val(), 10) || 100,
					when: when
				});
			});
			return { questions: questions, levels: levels };
		},

		renderSheetScoringTab: function () {
			var cfg = store.getSheetScoring ? store.getSheetScoring() : {};
			var q1 = cfg.q1 || {};
			var q2 = cfg.q2 || {};
			var q3 = cfg.q3 || {};
			var region = cfg.region || {};
			var threshold = cfg.threshold || {};
			return ''
				+ '<section class="mk-tre-section">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Điểm lọc Google Sheet (Bộ A)</h2>'
				+ '      <p class="mk-tre-section__sub">Thêm/sửa đáp án khi form đổi. Bấm Lưu điểm để áp dụng.</p>'
				+ '    </div>'
				+ '    <div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-score-reset">Khôi phục mặc định</button>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-score-save">Lưu điểm</button>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">'
				+ '    <div class="mk-tre-score-wrap">'
				+ this.renderSheetScoreCard('Q1 — Tình trạng', 'q1', q1, cfg, 'Đáp án')
				+ this.renderSheetScoreCard('Q2 — Mô hình', 'q2', q2, cfg, 'Đáp án')
				+ this.renderSheetScoreCard('Q3 — Ngân sách', 'q3', q3, cfg, 'Đáp án')
				+ this.renderSheetScoreCard('Region', 'region', region, cfg, 'Khu vực')
				+ '      <article class="mk-tre-score-card"><h3>Ngưỡng tổng điểm (tham chiếu)</h3>'
				+ '        <div class="mk-tre-form-row">'
				+ '          <label class="mk-tre-field"><span>Không đạt (tối đa)</span><input type="number" class="mk-tre-input js-tre-score-th" data-th="khong_dat_max" value="' + esc(threshold.khong_dat_max == null ? 0 : threshold.khong_dat_max) + '" /></label>'
				+ '          <label class="mk-tre-field"><span>Cần xác minh (tối đa)</span><input type="number" class="mk-tre-input js-tre-score-th" data-th="xac_minh_max" value="' + esc(threshold.xac_minh_max == null ? 0 : threshold.xac_minh_max) + '" /></label>'
				+ '        </div>'
				+ '        <div class="mk-tre-form-row">'
				+ '          <label class="mk-tre-field"><span>Đủ điều kiện (từ điểm)</span><input type="number" class="mk-tre-input js-tre-score-th" data-th="du_dk_min" value="' + esc(threshold.du_dk_min == null ? 0 : threshold.du_dk_min) + '" /></label>'
				+ '          <div class="mk-tre-field"><span>Ghi chú</span><p class="mk-tre-muted" style="margin:0">Ngưỡng này để BA theo dõi và thống nhất chấm điểm trong team.</p></div>'
				+ '        </div>'
				+ '      </article>'
				+ '    </div>'
				+ '  </div>'
				+ '</section>';
		},

		readSheetScoringForm: function () {
			var payload = { q1: {}, q2: {}, q3: {}, region: {}, labels: { q1: {}, q2: {}, q3: {}, region: {} }, threshold: {} };
			$('#mk-tre-panel .js-tre-score-row').each(function () {
				var $row = $(this);
				var group = String($row.attr('data-group') || '');
				if (!group || !payload[group]) return;
				var key = group === 'region'
					? String($row.find('.js-tre-score-key').val() || '').trim()
					: String($row.attr('data-key') || '').trim();
				if (!key) return;
				payload[group][key] = parseInt($row.find('.js-tre-score-input').val(), 10) || 0;
				payload.labels[group][key] = String($row.find('.js-tre-score-label').val() || '').trim();
			});
			$('#mk-tre-panel .js-tre-score-th').each(function () {
				var $el = $(this);
				var key = String($el.data('th') || '');
				if (!key) return;
				payload.threshold[key] = parseInt($el.val(), 10) || 0;
			});
			return payload;
		},

		refreshAfterDataChange: function () {
			this.renderStats();
			this.renderPanel();
		},

		getRuleFolderParents: function () {
			return (store.getRuleFolders ? store.getRuleFolders() : []).filter(function (f) {
				return !f.parent_id;
			});
		},

		getRuleFolderChildren: function (parentId) {
			return (store.getRuleFolders ? store.getRuleFolders() : []).filter(function (f) {
				return f.parent_id === parentId;
			});
		},

		getRulesInFolder: function (folderId, tagMap, q) {
			return store.getRules().filter(function (r) {
				if (String(r.folder_id || '') !== String(folderId || '')) return false;
				return ruleMatchesSearch(r, q, tagMap || {});
			});
		},

		countRulesInParentFolder: function (parentId, tagMap, q) {
			var self = this;
			var n = 0;
			this.getRuleFolderChildren(parentId).forEach(function (sub) {
				n += self.getRulesInFolder(sub.id, tagMap, q).length;
			});
			return n;
		},

		renderOneRuleRow: function (r, tagMap) {
			var tagsHtml = (r.tag_ids || []).map(function (tid) {
				return tagChip(tagMap[tid] ? tagMap[tid].name : '?');
			}).join('');
			var lines = [];
			(r.field_conditions || []).forEach(function (row) {
				if (!fcRowIsShown(row)) return;
				lines.push(fcConditionText(row, tagMap));
			});
			if (r.active_from) lines.push('Từ ' + r.active_from);
			if (r.active_until) lines.push('Đến ' + r.active_until);
			var ifHtml = '<span class="mk-tre-muted">Chưa chọn điều kiện</span>';
			if (tagsHtml || lines.length) {
				ifHtml = '<div class="mk-tre-if-line">'
					+ '<span class="mk-tre-if-mode">' + (r.condition_mode === 'OR' ? 'Hoặc' : (r.condition_mode === 'NONE' ? 'Không' : 'Và')) + '</span>'
					+ (tagsHtml ? '<span class="mk-tre-chips">' + tagsHtml + '</span>' : '')
					+ '</div>';
				if (lines.length) {
					ifHtml += '<ul class="mk-tre-if-conds">' + lines.map(function (text) {
						return '<li>' + esc(text) + '</li>';
					}).join('') + '</ul>';
				}
			}
			var resultName = '';
			if (r.result_tag) {
				resultName = tagMap[r.result_tag] ? tagMap[r.result_tag].name : r.result_tag;
			}
			var scenarios = store.getScenarios ? store.getScenarios() : [];
			var linked = null;
			for (var si = 0; si < scenarios.length; si++) {
				if (String(scenarios[si].id) === String(r.scenario_id || '')) {
					linked = scenarios[si];
					break;
				}
			}
			var thenMain = r.next_action || (linked && linked.title) || '—';
			var script = linked && linked.content ? String(linked.content) : '';

			return ''
				+ '<tr class="mk-tre-rule-row">'
				+ '  <td><div class="mk-tre-rule-name">' + esc(r.name || r.status_label || '') + '</div></td>'
				+ '  <td>' + ifHtml + '</td>'
				+ '  <td><div class="mk-tre-then__text">' + esc(thenMain)
				+ (linked && linked.title && linked.title !== thenMain ? '<div class="mk-tre-rule-sub">' + esc(linked.title) + '</div>' : '')
				+ (script ? '<div class="mk-tre-rule-sub">' + esc(script.length > 160 ? script.slice(0, 160) + '…' : script) + '</div>' : '')
				+ (resultName ? '<div class="mk-tre-rule-sub">Đổi sang tag ' + esc(resultName) + '</div>' : '')
				+ '</div></td>'
				+ '  <td><label class="mk-tre-switch"><input type="checkbox" class="js-tre-rule-toggle" data-id="' + esc(r.id) + '"' + (r.is_active ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></label></td>'
				+ '  <td class="mk-tre-actions">'
				+ '    <button type="button" class="mk-tre-icon-btn js-tre-rule-edit" data-id="' + esc(r.id) + '" title="Sửa">' + ICONS.pencil + '</button>'
				+ '    <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-rule-del" data-id="' + esc(r.id) + '" data-name="' + esc(r.name) + '" title="Xoá">' + ICONS.trash + '</button>'
				+ '  </td>'
				+ '</tr>';
		},

		renderSubFolderRulesDetail: function (subFolderId, tagMap, q) {
			var rules = this.getRulesInFolder(subFolderId, tagMap, q);
			if (!rules.length) {
				return '<div class="mk-tre-group-detail__empty">' + (q ? 'Không có rule khớp tìm kiếm' : 'Chưa có rule trong folder con này') + '</div>';
			}
			var rows = rules.map(function (r) {
				return this.renderOneRuleRow(r, tagMap);
			}, this).join('');
			return ''
				+ '<div class="mk-tre-group-detail mk-tre-rule-folder-detail">'
				+ '  <div class="mk-tre-group-detail__head">Rule trong folder (' + rules.length + ')</div>'
				+ '  <div class="mk-tre-table-wrap"><table class="mk-tre-table mk-tre-table--rules mk-tre-table--nested">'
				+ '    <thead><tr><th>Tên quy tắc</th><th>Nếu</th><th>Thì</th><th>Đang dùng</th><th class="mk-tre-th-actions">Thao tác</th></tr></thead>'
				+ '    <tbody>' + rows + '</tbody>'
				+ '  </table></div>'
				+ '</div>';
		},

		renderParentFolderChildrenDetail: function (parentId, tagMap, q) {
			var self = this;
			var children = this.getRuleFolderChildren(parentId);
			if (!children.length) {
				return '<div class="mk-tre-group-detail__empty">Chưa có folder con — bấm “Tạo folder con” để thêm.</div>';
			}
			var blocks = children.map(function (sub) {
				var rules = self.getRulesInFolder(sub.id, tagMap, q);
				var isOpen = !!self.expandedSubFolderIds[sub.id] || (!!q && rules.length > 0);
				if (q && !rules.length) return '';
				return ''
					+ '<div class="mk-tre-rule-subfolder' + (isOpen ? ' is-open' : '') + '" data-subfolder-id="' + esc(sub.id) + '">'
					+ '  <div class="mk-tre-rule-subfolder__head">'
					+ '    <button type="button" class="mk-tre-group-toggle js-tre-subfolder-expand" data-id="' + esc(sub.id) + '" aria-expanded="' + (isOpen ? 'true' : 'false') + '">'
					+ '      <span class="mk-tre-group-toggle__chevron" aria-hidden="true">' + ICONS.chevron + '</span>'
					+ '      <span class="mk-tre-group-toggle__name">' + esc(sub.name) + '</span>'
					+ '    </button>'
					+ '    <button type="button" class="mk-tre-group-count js-tre-subfolder-expand" data-id="' + esc(sub.id) + '"><strong>' + rules.length + '</strong> rule</button>'
					+ '    <div class="mk-tre-actions">'
					+ '      <button type="button" class="mk-tre-icon-btn js-tre-rule-folder-edit" data-id="' + esc(sub.id) + '" title="Sửa folder con">' + ICONS.pencil + '</button>'
					+ '      <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-rule-folder-del" data-id="' + esc(sub.id) + '" data-name="' + esc(sub.name) + '" data-rules="' + rules.length + '" title="Xoá folder con">' + ICONS.trash + '</button>'
					+ '    </div>'
					+ '  </div>'
					+ (isOpen ? '<div class="mk-tre-rule-subfolder__body">' + self.renderSubFolderRulesDetail(sub.id, tagMap, q) + '</div>' : '')
					+ '</div>';
			}).join('');
			if (!blocks) {
				return '<div class="mk-tre-group-detail__empty">Không có folder con / rule khớp tìm kiếm</div>';
			}
			return '<div class="mk-tre-group-detail"><div class="mk-tre-group-detail__head">Folder con</div>' + blocks + '</div>';
		},

		renderRulesFoldersBody: function () {
			var self = this;
			var tags = store.getTags();
			var tagMap = {};
			tags.forEach(function (t) { tagMap[t.id] = t; });
			var q = String(self.ruleSearch || '').trim().toLowerCase();
			var parents = this.getRuleFolderParents();
			if (!parents.length) {
				return '<tr><td colspan="3" class="mk-tre-empty">Chưa có folder. Bấm “Tạo folder cha” để bắt đầu.</td></tr>';
			}
			var html = parents.map(function (p) {
				var ruleCount = self.countRulesInParentFolder(p.id, tagMap, q);
				var childCount = self.getRuleFolderChildren(p.id).length;
				if (q && ruleCount === 0) return '';
				var isOpen = !!self.expandedFolderIds[p.id] || (!!q && ruleCount > 0);
				return ''
					+ '<tr class="mk-tre-group-row' + (isOpen ? ' is-open' : '') + '" data-folder-id="' + esc(p.id) + '">'
					+ '  <td class="mk-tre-strong">'
					+ '    <button type="button" class="mk-tre-group-toggle js-tre-folder-expand" data-id="' + esc(p.id) + '" aria-expanded="' + (isOpen ? 'true' : 'false') + '" title="' + (isOpen ? 'Thu gọn' : 'Xem folder con') + '">'
					+ '      <span class="mk-tre-group-toggle__chevron" aria-hidden="true">' + ICONS.chevron + '</span>'
					+ '      <span class="mk-tre-group-toggle__name">' + esc(p.name) + '</span>'
					+ '    </button>'
					+ '  </td>'
					+ '  <td>'
					+ '    <button type="button" class="mk-tre-group-count js-tre-folder-expand" data-id="' + esc(p.id) + '">'
					+ '      <strong>' + childCount + '</strong> folder con · <strong>' + ruleCount + '</strong> rule'
					+ '    </button>'
					+ '  </td>'
					+ '  <td class="mk-tre-actions">'
					+ '    <button type="button" class="mk-tre-icon-btn js-tre-rule-folder-edit" data-id="' + esc(p.id) + '" title="Sửa folder cha">' + ICONS.pencil + '</button>'
					+ '    <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-rule-folder-del" data-id="' + esc(p.id) + '" data-name="' + esc(p.name) + '" data-children="' + childCount + '" title="Xoá folder cha">' + ICONS.trash + '</button>'
					+ '  </td>'
					+ '</tr>'
					+ '<tr class="mk-tre-group-detail-row' + (isOpen ? ' is-open' : '') + '" data-folder-id="' + esc(p.id) + '"' + (isOpen ? '' : ' hidden') + '>'
					+ '  <td colspan="3">' + self.renderParentFolderChildrenDetail(p.id, tagMap, q) + '</td>'
					+ '</tr>';
			}).join('');
			if (!html) {
				return '<tr><td colspan="3" class="mk-tre-empty">' + (q ? 'Không tìm thấy rule phù hợp' : 'Chưa có folder') + '</td></tr>';
			}
			return html;
		},

		updateRulesTable: function () {
			$('#mk-tre-panel .js-tre-rules-folders-tbody').html(this.renderRulesFoldersBody());
		},

		renderRulesTab: function () {
			return ''
				+ '<section class="mk-tre-section">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Rule theo folder</h2>'
				+ '      <p class="mk-tre-section__sub">Mở folder cha → folder con mới thấy rule. Không trải hết danh sách.</p>'
				+ '    </div>'
				+ '    <div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-rule-folder-create" data-kind="parent">' + ICONS.plus + ' Folder cha</button>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-rule-folder-create" data-kind="child">' + ICONS.plus + ' Folder con</button>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-rule-create">' + ICONS.plus + ' Tạo rule</button>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__filterbar">'
				+ '    <label class="mk-tre-search-field mk-tre-search-field--bar">'
				+ '      <span class="mk-tre-search-field__icon" aria-hidden="true">' + ICONS.search + '</span>'
				+ '      <input type="search" class="mk-tre-input mk-tre-input--search js-tre-rule-search" placeholder="Tìm theo tên, tag, điều kiện, việc cần làm…" value="' + esc(this.ruleSearch) + '" autocomplete="off" />'
				+ '    </label>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">'
				+ '    <div class="mk-tre-table-wrap"><table class="mk-tre-table">'
				+ '<thead><tr><th>Folder cha</th><th>Nội dung</th><th class="mk-tre-th-actions">Thao tác</th></tr></thead>'
				+ '<tbody class="js-tre-rules-folders-tbody">' + this.renderRulesFoldersBody() + '</tbody>'
				+ '</table></div>'
				+ '  </div>'
				+ '</section>';
		},

		renderGroupChildrenDetail: function (groupId) {
			var children = getGroupChildren(groupId);
			if (!children.length) {
				return '<div class="mk-tre-group-detail__empty">Chưa có tag con trong nhóm này</div>';
			}
			var rows = children.map(function (t) {
				var used = store.getTagUsageCount(t.id);
				return ''
					+ '<div class="mk-tre-group-child">'
					+ '  <div class="mk-tre-group-child__main">'
					+ '    <span class="mk-tre-group-child__name">' + esc(t.name) + '</span>'
					+ '    <span class="mk-tre-scope">' + scopeBadges(t) + '</span>'
					+ '  </div>'
					+ '  <div class="mk-tre-group-child__meta">'
					+ '    <span class="mk-tre-muted">' + esc(t.description || 'Không có mô tả') + '</span>'
					+ '    <span class="mk-tre-group-child__used">Rule: <strong>' + used + '</strong></span>'
					+ '  </div>'
					+ '  <div class="mk-tre-group-child__actions">'
					+ '    <button type="button" class="mk-tre-icon-btn js-tre-tag-edit" data-id="' + esc(t.id) + '" title="Sửa tag con">' + ICONS.pencil + '</button>'
					+ '  </div>'
					+ '</div>';
			}).join('');
			return ''
				+ '<div class="mk-tre-group-detail">'
				+ '  <div class="mk-tre-group-detail__head">Danh sách tag con (' + children.length + ')</div>'
				+ '  <div class="mk-tre-group-detail__list">' + rows + '</div>'
				+ '</div>';
		},

		renderGroupsTableBody: function () {
			var self = this;
			var groups = store.getGroups ? store.getGroups() : [];
			if (!groups.length) {
				return '<tr><td colspan="4" class="mk-tre-empty">Chưa có tag cha</td></tr>';
			}
			return groups.map(function (g) {
				var children = getGroupChildren(g.id);
				var childCount = children.length;
				var isOpen = !!self.expandedGroupIds[g.id];
				var onLead = g.show_on_create
					? '<span class="mk-tre-chip mk-tre-chip--primary">Có</span>'
					: '<span class="mk-tre-muted">Không</span>';
				var delBtn = '    <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-group-del" data-id="' + esc(g.id) + '" data-name="' + esc(g.name) + '" data-children="' + childCount + '" title="Xoá tag cha">' + ICONS.trash + '</button>';
				return ''
					+ '<tr class="mk-tre-group-row' + (isOpen ? ' is-open' : '') + '" data-group-id="' + esc(g.id) + '">'
					+ '  <td class="mk-tre-strong">'
					+ '    <button type="button" class="mk-tre-group-toggle js-tre-group-expand" data-id="' + esc(g.id) + '" aria-expanded="' + (isOpen ? 'true' : 'false') + '" title="' + (isOpen ? 'Thu gọn' : 'Xem tag con') + '">'
					+ '      <span class="mk-tre-group-toggle__chevron" aria-hidden="true">' + ICONS.chevron + '</span>'
					+ '      <span class="mk-tre-group-toggle__name">' + esc(g.name) + '</span>'
					+ '    </button>'
					+ '  </td>'
					+ '  <td>' + onLead + '</td>'
					+ '  <td>'
					+ '    <button type="button" class="mk-tre-group-count js-tre-group-expand" data-id="' + esc(g.id) + '" aria-expanded="' + (isOpen ? 'true' : 'false') + '" title="' + (isOpen ? 'Thu gọn' : 'Xem danh sách tag con') + '">'
					+ '      <strong>' + childCount + '</strong>'
					+ '    </button>'
					+ '  </td>'
					+ '  <td class="mk-tre-actions">'
					+ '    <button type="button" class="mk-tre-icon-btn js-tre-group-edit" data-id="' + esc(g.id) + '" title="Sửa tag cha">' + ICONS.pencil + '</button>'
					+ delBtn
					+ '  </td>'
					+ '</tr>'
					+ '<tr class="mk-tre-group-detail-row' + (isOpen ? ' is-open' : '') + '" data-group-id="' + esc(g.id) + '"' + (isOpen ? '' : ' hidden') + '>'
					+ '  <td colspan="4">' + self.renderGroupChildrenDetail(g.id) + '</td>'
					+ '</tr>';
			}).join('');
		},

		renderGroupsSection: function () {
			return ''
				+ '<section class="mk-tre-section mk-tre-section--groups">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Tag cha (nhóm)</h2>'
				+ '      <p class="mk-tre-section__sub">Tag cha quyết định card trên form tạo Lead. Xoá tag con không tự xoá tag cha — dùng nút xoá ở đây để gỡ card khỏi Lead.</p>'
				+ '    </div>'
				+ '    <div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-group-create">' + ICONS.plus + ' Tạo tag cha</button>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">'
				+ '    <div class="mk-tre-table-wrap"><table class="mk-tre-table">'
				+ '<colgroup><col class="mk-tre-col-name" /><col class="mk-tre-col-lead" /><col class="mk-tre-col-used" /><col class="mk-tre-col-act" /></colgroup>'
				+ '<thead><tr><th>Tên tag cha</th><th>Form tạo Lead</th><th>Tag con</th><th class="mk-tre-th-actions">Thao tác</th></tr></thead>'
				+ '<tbody class="js-tre-groups-tbody">' + this.renderGroupsTableBody() + '</tbody>'
				+ '</table></div>'
				+ '  </div>'
				+ '</section>';
		},

		renderTagsTableBody: function () {
			var self = this;
			var q = String(self.tagSearch || '').toLowerCase();
			var tags = store.getTags().filter(function (t) {
				if (!q) return true;
				var hay = (t.name + ' ' + (t.category || '') + ' ' + resolveGroupLabel(t)).toLowerCase();
				return hay.indexOf(q) >= 0;
			});
			if (!tags.length) {
				return '<tr><td colspan="6" class="mk-tre-empty">Không có tag phù hợp</td></tr>';
			}
			return tags.map(function (t) {
				var used = store.getTagUsageCount(t.id);
				var color = t.color && /^#[0-9A-Fa-f]{3,8}$/.test(String(t.color)) ? String(t.color) : '';
				var swatch = color
					? '<span class="mk-tre-tag-color" style="background:' + esc(color) + '" title="' + esc(color) + '"></span>'
					: '<span class="mk-tre-tag-color mk-tre-tag-color--empty" title="Chưa chọn màu"></span>';
				return ''
					+ '<tr>'
					+ '  <td class="mk-tre-strong">' + swatch + ' ' + esc(t.name) + '</td>'
					+ '  <td class="mk-tre-muted">' + esc(resolveGroupLabel(t)) + '</td>'
					+ '  <td class="mk-tre-td-scope"><span class="mk-tre-scope">' + scopeBadges(t) + '</span></td>'
					+ '  <td class="mk-tre-muted">' + esc(t.description || '—') + '</td>'
					+ '  <td>' + used + '</td>'
					+ '  <td class="mk-tre-actions">'
					+ '    <button type="button" class="mk-tre-icon-btn js-tre-tag-edit" data-id="' + esc(t.id) + '" title="Sửa">' + ICONS.pencil + '</button>'
					+ '    <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-tag-del" data-id="' + esc(t.id) + '" data-name="' + esc(t.name) + '" data-used="' + used + '" title="Xoá">' + ICONS.trash + '</button>'
					+ '  </td>'
					+ '</tr>';
			}).join('');
		},

		updateTagsTable: function () {
			$('#mk-tre-panel .js-tre-tags-tbody').html(this.renderTagsTableBody());
		},

		updateGroupsTable: function () {
			$('#mk-tre-panel .js-tre-groups-tbody').html(this.renderGroupsTableBody());
		},

		renderChildrenSection: function () {
			return ''
				+ '<section class="mk-tre-section mk-tre-section--children">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Danh sách tag con</h2>'
				+ '      <p class="mk-tre-section__sub">Tag con thuộc tag cha (nhóm). Scope quyết định hiện trên Lead / Opp / Contact.</p>'
				+ '    </div>'
				+ '    <div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-tag-create">' + ICONS.plus + ' Tạo tag</button>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__filterbar">'
				+ '    <label class="mk-tre-search-field mk-tre-search-field--bar">'
				+ '      <span class="mk-tre-search-field__icon" aria-hidden="true">' + ICONS.search + '</span>'
				+ '      <input type="search" class="mk-tre-input mk-tre-input--search js-tre-tag-search" placeholder="Tìm tag theo tên hoặc nhóm..." value="' + esc(this.tagSearch) + '" autocomplete="off" />'
				+ '    </label>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">'
				+ '    <div class="mk-tre-table-wrap"><table class="mk-tre-table">'
				+ '<colgroup><col class="mk-tre-col-name" /><col class="mk-tre-col-group" /><col class="mk-tre-col-scope" /><col class="mk-tre-col-desc" /><col class="mk-tre-col-used" /><col class="mk-tre-col-act" /></colgroup>'
				+ '<thead><tr><th>Tên</th><th>Tag cha</th><th>Scope</th><th>Mô tả</th><th>Dùng ở rule</th><th class="mk-tre-th-actions">Thao tác</th></tr></thead>'
				+ '<tbody class="js-tre-tags-tbody">' + this.renderTagsTableBody() + '</tbody>'
				+ '</table></div>'
				+ '  </div>'
				+ '</section>';
		},

		renderTagsTab: function () {
			var sub = TAGS_SUBTAB_IDS[this.activeTagsSubTab] ? this.activeTagsSubTab : 'parent';
			this.activeTagsSubTab = sub;
			var body = sub === 'children'
				? this.renderChildrenSection()
				: (sub === 'care' ? this.renderCareTagMapSection() : this.renderGroupsSection());
			return ''
				+ '<div class="mk-tre-subtabs" role="tablist" aria-label="Loại tag">'
				+ '  <button type="button" class="mk-tre-subtab' + (sub === 'parent' ? ' is-active' : '') + '" data-subtab="parent" role="tab" aria-selected="' + (sub === 'parent' ? 'true' : 'false') + '">Tag cha</button>'
				+ '  <button type="button" class="mk-tre-subtab' + (sub === 'children' ? ' is-active' : '') + '" data-subtab="children" role="tab" aria-selected="' + (sub === 'children' ? 'true' : 'false') + '">Tag con</button>'
				+ '  <button type="button" class="mk-tre-subtab' + (sub === 'care' ? ' is-active' : '') + '" data-subtab="care" role="tab" aria-selected="' + (sub === 'care' ? 'true' : 'false') + '">Tag chăm sóc</button>'
				+ '</div>'
				+ '<div class="mk-tre-subpanel" data-active-subtab="' + esc(sub) + '">'
				+ body
				+ '</div>';
		},

		renderCareTagMapSection: function () {
			var cfg = store.getCareTagMap ? store.getCareTagMap() : { modules: [], tag_options: [] };
			var opts = cfg.tag_options || [];
			var modules = cfg.modules || [];
			function optionHtml(selected) {
				var html = '';
				var found = false;
				opts.forEach(function (o) {
					var id = String(o.id || '');
					var name = String(o.name || id);
					var sel = id === selected ? ' selected' : '';
					if (id === selected) found = true;
					html += '<option value="' + esc(id) + '"' + sel + '>'
						+ esc(name !== id ? (name + ' (' + id + ')') : id)
						+ '</option>';
				});
				if (selected && !found) {
					html += '<option value="' + esc(selected) + '" selected>' + esc(selected) + '</option>';
				}
				return html;
			}
			var blocks = modules.map(function (mod) {
				var rows = (mod.actions || []).map(function (act) {
					return ''
						+ '<label class="mk-tre-care-field">'
						+ '  <span>' + esc(act.label || act.key) + '</span>'
						+ '  <select data-care-module="' + esc(mod.module) + '" data-care-action="' + esc(act.key) + '">'
						+ optionHtml(String(act.tag_id || act.default_tag || ''))
						+ '  </select>'
						+ '</label>';
				}).join('');
				return ''
					+ '<div class="mk-tre-care-module" data-module="' + esc(mod.module) + '">'
					+ '  <h3 class="mk-tre-care-module__title">' + esc(mod.label || mod.module) + '</h3>'
					+ '  <div class="mk-tre-care-grid">' + rows + '</div>'
					+ '</div>';
			}).join('');
			return ''
				+ '<section class="mk-tre-section">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div>'
				+ '      <h2 class="mk-tre-section__title">Tag chăm sóc</h2>'
				+ '      <p class="mk-tre-section__sub">Map từng nút Chăm sóc (Leads / Contact / Opp / HĐ / Chủ quán) → tag hiện trên thẻ. Tạo/sửa tag con trong nhóm “Tag chăm sóc”, rồi chọn ở đây.</p>'
				+ '    </div>'
				+ '    <button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-care-map-save">Lưu map tag</button>'
				+ '  </div>'
				+ '  <form class="js-tre-care-map-form">' + (blocks || '<p class="mk-tre-empty">Chưa có cấu hình.</p>') + '</form>'
				+ '  <p class="mk-tre-hint js-tre-care-map-status" aria-live="polite"></p>'
				+ '</section>';
		},

		renderScenariosTab: function () {
			var scenarios = store.getScenarios();
			var cards = scenarios.map(function (s) {
				var badges = '';
				if (s.channel) badges += tagChip(s.channel, 'primary');
				if (s.owner) badges += tagChip(s.owner, 'muted');
				return ''
					+ '<div class="mk-tre-scenario-card">'
					+ '  <div class="mk-tre-scenario-head">'
					+ '    <div><div class="mk-tre-scenario-title">' + esc(s.title) + '</div><div class="mk-tre-chips">' + badges + '</div></div>'
					+ '    <div class="mk-tre-actions">'
					+ '      <button type="button" class="mk-tre-icon-btn js-tre-sc-copy" data-id="' + esc(s.id) + '" title="Copy">' + ICONS.copy + '</button>'
					+ '      <button type="button" class="mk-tre-icon-btn js-tre-sc-edit" data-id="' + esc(s.id) + '" title="Sửa">' + ICONS.pencil + '</button>'
					+ '      <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-sc-del" data-id="' + esc(s.id) + '" data-title="' + esc(s.title) + '" title="Xoá">' + ICONS.trash + '</button>'
					+ '    </div>'
					+ '  </div>'
					+ (s.description ? '<p class="mk-tre-scenario-desc">' + esc(s.description) + '</p>' : '')
					+ '  <div class="mk-tre-scenario-body" lang="vi">' + esc(s.content) + '</div>'
					+ '</div>';
			}).join('');

			if (!cards) {
				cards = '<div class="mk-tre-scenario-empty">Chưa có kịch bản nào</div>';
			}

			return this.renderSection(
				'Thư viện kịch bản',
				'Mẫu tin nhắn theo kênh và người phụ trách — copy nhanh khi chăm sóc khách.',
				'<button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-sc-create">' + ICONS.plus + ' Tạo kịch bản</button>',
				'<div class="mk-tre-scenario-grid">' + cards + '</div>'
			);
		},

		renderAffiliateTableBody: function () {
			var self = this;
			var tiers = store.getAffiliateTiers ? store.getAffiliateTiers() : [];
			var q = String(self.affiliateSearch || '').trim().toLowerCase();
			var filtered = tiers.filter(function (t) {
				if (!q) return true;
				var hay = [t.prefix, t.tier_name, String(t.reward_amount || ''), String(t.retention_days || '')]
					.join(' ')
					.toLowerCase();
				return hay.indexOf(q) >= 0;
			});
			if (!filtered.length) {
				return '<tr><td colspan="7" class="mk-tre-empty">' + (q ? 'Không tìm thấy mã phù hợp' : 'Chưa có mã giới thiệu nào') + '</td></tr>';
			}
			return filtered.map(function (t) {
				var active = t.is_active !== false && t.status !== 'inactive';
				return ''
					+ '<tr>'
					+ '  <td><strong class="mk-tre-aff-prefix">' + esc(t.prefix) + '</strong></td>'
					+ '  <td>' + esc(t.tier_name) + '</td>'
					+ '  <td>' + esc(formatMoneyVnd(t.reward_amount)) + '</td>'
					+ '  <td>' + esc(t.retention_days) + ' ngày</td>'
					+ '  <td>' + esc(t.effective_from || '—') + '</td>'
					+ '  <td><label class="mk-tre-switch mk-tre-switch--inline" title="Active">'
					+ '    <input type="checkbox" class="js-tre-aff-toggle" data-id="' + esc(t.id) + '"' + (active ? ' checked' : '') + ' />'
					+ '    <span class="mk-tre-switch__track"></span>'
					+ '  </label></td>'
					+ '  <td class="mk-tre-td-actions">'
					+ '    <button type="button" class="mk-tre-icon-btn js-tre-aff-edit" data-id="' + esc(t.id) + '" title="Sửa">' + ICONS.pencil + '</button>'
					+ '    <button type="button" class="mk-tre-icon-btn mk-tre-icon-btn--danger js-tre-aff-del" data-id="' + esc(t.id) + '" data-prefix="' + esc(t.prefix) + '" data-name="' + esc(t.tier_name) + '" title="Xoá">' + ICONS.trash + '</button>'
					+ '  </td>'
					+ '</tr>';
			}).join('');
		},

		updateAffiliateTable: function () {
			$('#mk-tre-panel .js-tre-aff-tbody').html(this.renderAffiliateTableBody());
		},

		renderAffiliateTab: function () {
			return ''
				+ '<section class="mk-tre-section">'
				+ '  <div class="mk-tre-section__head">'
				+ '    <div class="mk-tre-section__titles">'
				+ '      <h2 class="mk-tre-section__title">Chính sách mã giới thiệu</h2>'
				+ '      <p class="mk-tre-section__sub">Prefix (ký tự đầu) → hạng → tiền thưởng. Đổi số tiền hoặc thêm hạng mới chỉ sửa cấu hình.</p>'
				+ '    </div>'
				+ '    <div class="mk-tre-section__actions">'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-aff-create">' + ICONS.plus + ' Thêm mã</button>'
				+ '    </div>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__filterbar">'
				+ '    <label class="mk-tre-search-field mk-tre-search-field--bar">'
				+ '      <span class="mk-tre-search-field__icon" aria-hidden="true">' + ICONS.search + '</span>'
				+ '      <input type="search" class="mk-tre-input mk-tre-input--search js-tre-aff-search" placeholder="Tìm theo prefix, hạng, tiền thưởng…" value="' + esc(this.affiliateSearch) + '" autocomplete="off" />'
				+ '    </label>'
				+ '  </div>'
				+ '  <div class="mk-tre-section__body">'
				+ '    <div class="mk-tre-table-wrap"><table class="mk-tre-table">'
				+ '<thead><tr>'
				+ '<th>Prefix</th><th>Tên hạng</th><th>Tiền thưởng</th><th>Bảo lưu</th><th>Ngày áp dụng</th><th>Trạng thái</th><th class="mk-tre-th-actions">Thao tác</th>'
				+ '</tr></thead>'
				+ '<tbody class="js-tre-aff-tbody">' + this.renderAffiliateTableBody() + '</tbody>'
				+ '</table></div>'
				+ '  </div>'
				+ '</section>';
		},

		openAffiliateForm: function (tierId) {
			var isEdit = !!tierId;
			var tier = isEdit && store.getAffiliateTierById
				? store.getAffiliateTierById(tierId)
				: {
					prefix: '',
					tier_name: '',
					reward_amount: '',
					retention_days: 180,
					effective_from: '',
					is_active: true,
					status: 'active',
				};
			if (!tier) tier = { prefix: '', tier_name: '', reward_amount: '', retention_days: 180, effective_from: '', is_active: true };
			var active = tier.is_active !== false && tier.status !== 'inactive';
			var body = ''
				+ '<div class="mk-tre-form">'
				+ '  <div class="mk-tre-form-row">'
				+ '    <label class="mk-tre-field"><span>Prefix (1 chữ A–Z)</span>'
				+ '      <input class="mk-tre-input" name="prefix" maxlength="1" value="' + esc(tier.prefix || '') + '" placeholder="A" ' + (isEdit ? 'readonly' : '') + ' autocomplete="off" style="text-transform:uppercase" />'
				+ '    </label>'
				+ '    <label class="mk-tre-field"><span>Tên hạng</span>'
				+ '      <input class="mk-tre-input" name="tier_name" value="' + esc(tier.tier_name || '') + '" placeholder="Diamond" autocomplete="off" />'
				+ '    </label>'
				+ '  </div>'
				+ '  <div class="mk-tre-form-row">'
				+ '    <label class="mk-tre-field"><span>Tiền thưởng (VNĐ)</span>'
				+ '      <input class="mk-tre-input" type="number" name="reward_amount" min="0" step="1000" value="' + esc(tier.reward_amount == null ? '' : tier.reward_amount) + '" placeholder="30000000" />'
				+ '    </label>'
				+ '    <label class="mk-tre-field"><span>Bảo lưu (ngày)</span>'
				+ '      <input class="mk-tre-input" type="number" name="retention_days" min="1" value="' + esc(tier.retention_days || 180) + '" />'
				+ '    </label>'
				+ '  </div>'
				+ '  <label class="mk-tre-field"><span>Ngày áp dụng</span>'
				+ '    <input class="mk-tre-input" type="date" name="effective_from" value="' + esc(tier.effective_from || '') + '" />'
				+ '  </label>'
				+ '  <label class="mk-tre-opt">'
				+ '    <span class="mk-tre-opt__text"><strong>Active</strong><small>Dùng khi resolve mã giới thiệu</small></span>'
				+ '    <span class="mk-tre-switch"><input type="checkbox" name="is_active"' + (active ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></span>'
				+ '  </label>'
				+ '</div>';
			var foot = ''
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-modal-cancel">Huỷ</button>'
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-aff-save" data-id="' + esc(tierId || '') + '">'
				+ (isEdit ? 'Cập nhật' : 'Thêm mã')
				+ '</button>';
			this.openModal(isEdit ? 'Sửa mã giới thiệu' : 'Thêm mã giới thiệu', body, foot, { variant: 'form' });
		},

		openModal: function (title, bodyHtml, footHtml, opts) {
			var $modal = $('#mk-tre-modal');
			var $dialog = $modal.find('.mk-tre-modal');
			opts = opts || {};
			$dialog.removeClass('mk-tre-modal--rule mk-tre-modal--wide mk-tre-modal--form');
			if (opts.variant) {
				$dialog.addClass('mk-tre-modal--' + opts.variant);
			}
			$('#mk-tre-modal-title').text(title);
			$('#mk-tre-modal-body').html(bodyHtml);
			$('#mk-tre-modal-foot').html(footHtml || '');
			$modal.prop('hidden', false);
		},

		closeModal: function () {
			var $modal = $('#mk-tre-modal');
			$modal.prop('hidden', true);
			$modal.find('.mk-tre-modal').removeClass('mk-tre-modal--rule mk-tre-modal--wide mk-tre-modal--form');
		},

		buildRuleTagPickerHtml: function (tags, selected, opts) {
			opts = opts || {};
			selected = selected || [];
			var q = String(opts.query || '').trim().toLowerCase();
			var limit = opts.limit || 80;
			var suggestLimit = opts.suggestLimit || 60;
			var selectedSet = {};
			selected.forEach(function (id) {
				selectedSet[String(id)] = true;
			});
			var pool = [];
			var totalTags = (tags || []).length;
			var truncatedSuggest = false;
			if (!q) {
				/* Empty search: show already-selected + suggested pills so users need not know names. */
				var selectedList = [];
				var suggestList = [];
				(tags || []).forEach(function (t) {
					var id = String(t.id || '');
					if (selectedSet[id]) selectedList.push(t);
					else suggestList.push(t);
				});
				suggestList.sort(function (a, b) {
					return String(a.name || '').localeCompare(String(b.name || ''), 'vi', { sensitivity: 'base' });
				});
				if (suggestList.length > suggestLimit) {
					truncatedSuggest = true;
					suggestList = suggestList.slice(0, suggestLimit);
				}
				pool = selectedList.concat(suggestList);
			} else {
				(tags || []).forEach(function (t) {
					var id = String(t.id || '');
					var name = String(t.name || '');
					if (name.toLowerCase().indexOf(q) >= 0 || id.toLowerCase().indexOf(q) >= 0) {
						pool.push(t);
					}
				});
				if (pool.length > limit) {
					pool = pool.slice(0, limit);
				}
			}
			if (!pool.length) {
				if (!q) {
					return '<p class="mk-tre-muted js-tre-tag-hint">Chưa có tag trong CRM. Tạo tag ở tab Tag trước.</p>';
				}
				return '';
			}
			var groups = getGroupOptions();
			var byGroup = {};
			var groupOrder = [];
			groups.forEach(function (g) {
				byGroup[g.id] = [];
				groupOrder.push({ key: g.id, label: g.name });
			});
			var ungrouped = [];
			pool.forEach(function (t) {
				if (t.group_id && byGroup[t.group_id]) {
					byGroup[t.group_id].push(t);
				} else {
					var cat = (t.category && String(t.category).trim()) || 'Khác';
					var found = null;
					for (var i = 0; i < groupOrder.length; i++) {
						if (groupOrder[i].label === cat) { found = groupOrder[i].key; break; }
					}
					if (found && byGroup[found]) {
						byGroup[found].push(t);
					} else {
						ungrouped.push(t);
					}
				}
			});
			if (ungrouped.length) {
				byGroup.__other__ = ungrouped;
				groupOrder.push({ key: '__other__', label: 'Khác' });
			}
			var html = groupOrder.map(function (g) {
				var list = byGroup[g.key] || [];
				if (!list.length) return '';
				var pills = list.map(function (t) {
					var checked = selectedSet[String(t.id)] ? ' checked' : '';
					var colorStyle = (t.color && /^#[0-9A-Fa-f]{3,8}$/.test(String(t.color)))
						? ' style="border-color:' + esc(String(t.color)) + ';background:' + esc(String(t.color)) + '22"'
						: '';
					return ''
						+ '<label class="mk-tre-tag-pill" data-tag-name="' + esc((t.name || '').toLowerCase()) + '" data-tag-id="' + esc((t.id || '').toLowerCase()) + '">'
						+ '  <input type="checkbox" name="tag_ids" value="' + esc(t.id) + '"' + checked + ' />'
						+ '  <span class="mk-tre-tag-pill__face"' + colorStyle + '>' + esc(t.name) + '</span>'
						+ '</label>';
				}).join('');
				return ''
					+ '<div class="mk-tre-tag-group">'
					+ '  <div class="mk-tre-tag-group__label">' + esc(g.label) + '</div>'
					+ '  <div class="mk-tre-tag-group__pills">' + pills + '</div>'
					+ '</div>';
			}).join('');
			if (!q) {
				html = '<p class="mk-tre-muted js-tre-tag-hint" style="margin:0 0 8px">Chọn nhanh bên dưới'
					+ (totalTags ? ' · có <strong>' + totalTags + '</strong> tag trong CRM' : '')
					+ '. Gõ ô tìm để lọc.</p>' + html;
				if (truncatedSuggest) {
					html += '<p class="mk-tre-muted" style="margin:8px 0 0">Đang gợi ý '
						+ Math.min(suggestLimit, totalTags) + ' / ' + totalTags
						+ ' tag — gõ tên để tìm thêm.</p>';
				}
			} else if ((tags || []).length > pool.length) {
				html += '<p class="mk-tre-muted" style="margin:8px 0 0">Hiển thị ' + pool.length + ' kết quả — gõ cụ thể hơn nếu chưa thấy.</p>';
			}
			return html || '<span class="mk-tre-muted">Chưa có tag.</span>';
		},

		fillRuleResultTagSelect: function ($select, tags, current) {
			if (!$select || !$select.length) return;
			var cur = String(current || '');
			var html = '<option value="">Không đổi tag</option>';
			(tags || []).forEach(function (t) {
				var sel = cur && cur === String(t.id) ? ' selected' : '';
				html += '<option value="' + esc(t.id) + '"' + sel + '>' + esc(t.name) + '</option>';
			});
			$select.html(html);
		},

		buildRuleFolderOptionsHtml: function (selectedId) {
			var parents = this.getRuleFolderParents();
			var html = '<option value="">— Chọn folder con —</option>';
			parents.forEach(function (p) {
				var children = this.getRuleFolderChildren(p.id);
				if (!children.length) return;
				html += '<optgroup label="' + esc(p.name) + '">';
				children.forEach(function (c) {
					html += '<option value="' + esc(c.id) + '"'
						+ (String(selectedId || '') === String(c.id) ? ' selected' : '')
						+ '>' + esc(c.name) + '</option>';
				});
				html += '</optgroup>';
			}, this);
			return html;
		},

		openRuleFolderForm: function (folderId, kind) {
			var isEdit = !!folderId;
			var folder = isEdit && store.getRuleFolderById ? store.getRuleFolderById(folderId) : null;
			if (isEdit && !folder) return;
			var isChild = isEdit ? !!folder.parent_id : kind === 'child';
			var parents = this.getRuleFolderParents();
			var parentOptions = '<option value="">— Chọn folder cha —</option>'
				+ parents.map(function (p) {
					var sel = folder && folder.parent_id === p.id ? ' selected' : '';
					return '<option value="' + esc(p.id) + '"' + sel + '>' + esc(p.name) + '</option>';
				}).join('');
			var body = ''
				+ '<div class="mk-tre-form mk-tre-form--modal">'
				+ '  <label class="mk-tre-field"><span>Tên ' + (isChild ? 'folder con' : 'folder cha') + '</span>'
				+ '    <input class="mk-tre-input" name="name" value="' + esc(isEdit ? folder.name : '') + '" placeholder="' + (isChild ? 'VD: Data & liên hệ' : 'VD: Lead & chăm sóc') + '" autocomplete="off" /></label>'
				+ (isChild
					? '  <label class="mk-tre-field"><span>Thuộc folder cha</span><select class="mk-tre-input mk-tre-input--select" name="parent_id">' + parentOptions + '</select></label>'
					: '  <input type="hidden" name="parent_id" value="" />')
				+ '</div>';
			var foot = ''
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-modal-cancel">Huỷ</button>'
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-rule-folder-save" data-id="' + esc(folderId || '') + '" data-kind="' + (isChild ? 'child' : 'parent') + '">Lưu</button>';
			this.openModal(
				isEdit
					? (isChild ? 'Sửa folder con' : 'Sửa folder cha')
					: (isChild ? 'Tạo folder con' : 'Tạo folder cha'),
				body,
				foot,
				{ variant: 'form' }
			);
		},

		openRuleForm: function (ruleId) {
			var self = this;
			var isEdit = !!ruleId;
			var rule = isEdit ? store.getRuleById(ruleId) : {
				status_label: '', name: '', tag_ids: [], important_tags: [], priority: 50, is_active: true,
				alert_days: null, alert_hours: null, alert_at: '', next_action: '', require_note: false, scenario_id: '', result_tag: '',
				convert_target: '',
				condition_mode: 'AND', formula_metric: '', formula_op: '>=', formula_value: '', warning_value: '',
				action_code: '', folder_id: ''
			};
			var tags = store.getTags();
			var selected = (rule.tag_ids || []).slice();
			var selectedCount = selected.length;
			var fcSource = (rule.field_conditions && rule.field_conditions.length) ? rule.field_conditions : [{ field: 'business_model', op: 'eq', value: '', important: false }];
			var fcRowsHtml = fcSource.map(fcRowHtml).join('');
			var resultTagSeed = '<option value="">Không đổi tag</option>';
			if (rule.result_tag) {
				var rt = null;
				for (var ri = 0; ri < tags.length; ri++) {
					if (String(tags[ri].id) === String(rule.result_tag)) { rt = tags[ri]; break; }
				}
				resultTagSeed += '<option value="' + esc(rule.result_tag) + '" selected>'
					+ esc(rt ? rt.name : rule.result_tag) + '</option>';
			}
			var scenarioTitle = '';
			var scenarioContent = '';
			(function () {
				var list = store.getScenarios ? store.getScenarios() : [];
				for (var i = 0; i < list.length; i++) {
					if (String(list[i].id) === String(rule.scenario_id || '')) {
						scenarioTitle = list[i].title || '';
						scenarioContent = list[i].content || '';
						break;
					}
				}
			})();
			var initialPicker = this.buildRuleTagPickerHtml(tags, selected, { query: '', suggestLimit: 60 });
			var body = ''
				+ '<div class="mk-tre-form mk-tre-form--rule">'
				+ '<input type="hidden" name="status_label" value="' + esc(rule.status_label || rule.name || '') + '" />'
				+ '<input type="hidden" name="scenario_id" value="' + esc(rule.scenario_id || '') + '" />'
				+ '<input type="hidden" name="priority" value="' + esc(rule.priority) + '" />'
				+ '<input type="checkbox" name="require_note" hidden' + (rule.require_note ? ' checked' : '') + ' />'

				+ '  <section class="mk-tre-form-block mk-tre-form-block--tags">'
				+ '    <header class="mk-tre-form-block__head">'
				+ '      <span class="mk-tre-form-block__step">1</span>'
				+ '      <div><h3 class="mk-tre-form-block__title">Khi khách đang có tag nào</h3>'
				+ '      <p class="mk-tre-form-block__sub">Chọn tag gợi ý bên dưới, hoặc gõ để lọc. Để trống nếu không cần xét tag.</p></div>'
				+ '      <span class="mk-tre-tag-count js-tre-tag-count">' + selectedCount + ' đã chọn</span>'
				+ '    </header>'
				+ '    <div class="mk-tre-form-block__body">'
				+ '      <div class="mk-tre-tag-search">'
				+ '        <input type="search" class="mk-tre-input mk-tre-input--search-inline js-tre-tag-filter" placeholder="Lọc tag theo tên…" autocomplete="off" />'
				+ '      </div>'
				+ '      <div class="mk-tre-tag-picker js-tre-tag-picker">' + initialPicker + '</div>'
				+ '      <p class="mk-tre-tag-empty js-tre-tag-empty" hidden>Không tìm thấy tag.</p>'
				+ '      <div class="mk-tre-form-row" style="margin-top:12px;align-items:end">'
				+ '        <label class="mk-tre-field"><span>Ghép điều kiện</span>'
				+ '          <select class="mk-tre-input mk-tre-input--select" name="condition_mode">'
				+ '            <option value="AND"' + ((rule.condition_mode || 'AND') === 'AND' ? ' selected' : '') + '>Và — phải đủ mọi tag và điều kiện</option>'
				+ '            <option value="OR"' + (rule.condition_mode === 'OR' ? ' selected' : '') + '>Hoặc — khớp một tag hoặc một điều kiện</option>'
				+ '            <option value="NONE"' + (rule.condition_mode === 'NONE' ? ' selected' : '') + '>Không — chỉ cần tag, bỏ qua điều kiện thêm</option>'
				+ '          </select></label>'
				+ '      </div>'
				+ '      <p class="mk-tre-form-block__sub">Chọn <strong>Không</strong> nếu chỉ gắn tag là đủ để ra kịch bản (bỏ qua điều kiện thêm ở mục 2).</p>'
				+ '    </div>'
				+ '  </section>'

				+ '  <section class="mk-tre-form-block">'
				+ '    <header class="mk-tre-form-block__head">'
				+ '      <span class="mk-tre-form-block__step">2</span>'
				+ '      <div><h3 class="mk-tre-form-block__title">Và thêm điều kiện gì</h3>'
				+ '      <p class="mk-tre-form-block__sub">Không bắt buộc (bỏ qua nếu Ghép điều kiện = Không). Ví dụ: chưa chăm từ 3 ngày, hoặc mô hình là cà phê sân vườn.</p></div>'
				+ '    </header>'
				+ '    <div class="mk-tre-form-block__body">'
				+ '      <div class="js-tre-fc-list">' + fcRowsHtml + '</div>'
				+ '      <button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-fc-add" style="margin-top:8px">Thêm dòng</button>'
				+ '      <p class="mk-tre-form-block__sub" style="margin-top:10px">Có thể chọn <strong>R1–R4</strong> (liên hệ lỗi / chưa chốt lịch / không đến lớp / không đủ ĐK) hoặc “Số ngày chưa chăm”. Lịch nhắc R1–R4 (giờ làm việc, khoảng cách, số lần) chỉnh ở <strong>Cài đặt → Quản lý thông báo</strong>.</p>'
				+ '    </div>'
				+ '  </section>'

				+ '  <section class="mk-tre-form-block">'
				+ '    <header class="mk-tre-form-block__head">'
				+ '      <span class="mk-tre-form-block__step">3</span>'
				+ '      <div><h3 class="mk-tre-form-block__title">Thì ra kịch bản nào</h3>'
				+ '      <p class="mk-tre-form-block__sub">Tag và điều kiện ở trên sẽ ra kịch bản cho hành động tiếp theo.</p></div>'
				+ '    </header>'
				+ '    <div class="mk-tre-form-block__body">'
				+ '      <label class="mk-tre-field"><span>Folder con</span>'
				+ '        <select class="mk-tre-input mk-tre-input--select" name="folder_id">'
				+ this.buildRuleFolderOptionsHtml(rule.folder_id || '')
				+ '        </select></label>'
				+ '      <p class="mk-tre-form-block__sub">Rule nằm trong folder con đã chọn (mở folder cha → folder con mới thấy).</p>'
				+ '      <label class="mk-tre-field"><span>Tên quy tắc</span><input class="mk-tre-input" name="name" value="' + esc(rule.name) + '" placeholder="VD: Cá nhân + xe đẩy" autocomplete="off" /></label>'
				+ '      <label class="mk-tre-field"><span>Việc Sales cần làm</span><input class="mk-tre-input" name="next_action" value="' + esc(rule.next_action || '') + '" placeholder="VD: Nhắc khách mua xe đẩy" autocomplete="off" /></label>'
				+ '      <div class="mk-tre-form-row" style="align-items:end">'
				+ '        <label class="mk-tre-field"><span>Trong bao nhiêu ngày</span>'
				+ '          <input class="mk-tre-input" type="number" name="alert_days" min="0" step="1" value="'
				+ esc(rule.alert_days != null && rule.alert_days !== '' ? rule.alert_days : '')
				+ '" placeholder="VD: 4" /></label>'
				+ '        <label class="mk-tre-field"><span>Thêm mấy tiếng</span>'
				+ '          <input class="mk-tre-input" type="number" name="alert_hours" min="0" max="23" step="1" value="'
				+ esc(rule.alert_hours != null && rule.alert_hours !== '' ? rule.alert_hours : '')
				+ '" placeholder="VD: 8" /></label>'
				+ '      </div>'
				+ '      <p class="mk-tre-form-block__sub">Ví dụ 4 ngày + 8 tiếng: khi khớp rule, CRM tính mốc nhắc từ lần chăm gần nhất; đến đúng mốc thông báo Sales và bấm thông báo sẽ nhảy tới đúng khách trên list.</p>'
				+ '      <label class="mk-tre-field"><span>Tên kịch bản</span><input class="mk-tre-input" name="scenario_title" value="' + esc(scenarioTitle) + '" placeholder="VD: Nhắc mua xe đẩy" autocomplete="off" /></label>'
				+ '      <label class="mk-tre-field"><span>Nội dung kịch bản</span><textarea class="mk-tre-textarea" name="scenario_content" rows="5" placeholder="Lời Sales nói khi tag và điều kiện khớp">' + esc(scenarioContent) + '</textarea></label>'
				+ '      <label class="mk-tre-field"><span>Đổi sang tag</span><select class="mk-tre-input mk-tre-input--select js-tre-result-tag" name="result_tag" data-pending="1">'
				+ resultTagSeed
				+ '      </select></label>'
				+ '      <p class="mk-tre-form-block__sub">Chọn tag mới thì CRM gỡ các tag ở mục 1 và gắn tag này. Không đổi giờ học, không điểm danh.</p>'
				+ '      <label class="mk-tre-opt">'
				+ '        <span class="mk-tre-opt__text"><strong>Đang dùng</strong><small>Tắt thì quy tắc này không chạy</small></span>'
				+ '        <span class="mk-tre-switch"><input type="checkbox" name="is_active"' + (rule.is_active !== false ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></span>'
				+ '      </label>'
				+ '    </div>'
				+ '  </section>'

				+ '  <section class="mk-tre-form-block">'
				+ '    <header class="mk-tre-form-block__head">'
				+ '      <span class="mk-tre-form-block__step">4</span>'
				+ '      <div><h3 class="mk-tre-form-block__title">Tuỳ chọn</h3>'
				+ '      <p class="mk-tre-form-block__sub">Thời gian hiệu lực của rule và chuyển Lead sang module khác khi khớp. Để trống ngày thì rule chạy mọi lúc, chừng nào còn bật.</p></div>'
				+ '    </header>'
				+ '    <div class="mk-tre-form-block__body">'
				+ '      <div class="mk-tre-form-row" style="align-items:end">'
				+ '        <label class="mk-tre-field"><span>Bắt đầu chạy</span><input class="mk-tre-input" type="date" name="active_from" value="' + esc(rule.active_from || '') + '" /></label>'
				+ '        <label class="mk-tre-field"><span>Ngừng chạy</span><input class="mk-tre-input" type="date" name="active_until" value="' + esc(rule.active_until || '') + '" /></label>'
				+ '      </div>'
				+ '      <label class="mk-tre-field" style="margin-top:12px"><span>Chuyển sang module</span>'
				+ '        <select class="mk-tre-input mk-tre-input--select" name="convert_target">'
				+ '          <option value=""' + (!rule.convert_target ? ' selected' : '') + '>— Không chuyển tab —</option>'
				+ '          <option value="Potentials"' + (rule.convert_target === 'Potentials' ? ' selected' : '') + '>Cơ hội (Opportunities)</option>'
				+ '          <option value="Contacts"' + (rule.convert_target === 'Contacts' ? ' selected' : '') + '>Khách hàng (Contacts)</option>'
				+ '          <option value="Accounts"' + (rule.convert_target === 'Accounts' ? ' selected' : '') + '>Danh sách chủ quán (Accounts)</option>'
				+ '        </select></label>'
				+ '      <p class="mk-tre-form-block__sub">Ví dụ: tag + điều kiện khớp → tự chuyển Lead xuống Cơ hội, Khách hàng hoặc Danh sách chủ quán (không cần bấm Convert tay).</p>'
				+ '    </div>'
				+ '  </section>'
				+ '</div>';

			var foot = ''
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-modal-cancel">Huỷ</button>'
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--primary mk-tre-btn--lg js-tre-rule-save" data-id="' + esc(ruleId || '') + '">'
				+ (isEdit ? 'Cập nhật rule' : 'Tạo rule')
				+ '</button>';

			this.openModal(isEdit ? 'Sửa rule' : 'Tạo rule mới', body, foot, { variant: 'rule' });
			fcApplyRowValues($('#mk-tre-modal-body'));
			$('#mk-tre-modal').data('mkRuleTags', tags);
			$('#mk-tre-modal').data('mkRuleSelected', selected.slice());
			window.setTimeout(function () {
				self.fillRuleResultTagSelect(
					$('#mk-tre-modal .js-tre-result-tag'),
					tags,
					rule.result_tag || ''
				);
			}, 0);
		},

		resolveTagPaletteColor: function (tag) {
			var slug = String((tag && (tag.id || tag.name)) || '').trim().toLowerCase();
			if (!slug) return '';
			var probe = document.createElement('span');
			probe.className = 'mk-tag';
			probe.setAttribute('data-tag', slug);
			probe.style.cssText = 'position:absolute;left:-9999px;top:0;visibility:hidden;pointer-events:none;';
			document.body.appendChild(probe);
			var bg = '';
			try {
				bg = window.getComputedStyle(probe).backgroundColor || '';
			} catch (e) { bg = ''; }
			document.body.removeChild(probe);
			var m = String(bg).match(/^rgba?\((\d+),\s*(\d+),\s*(\d+)/i);
			if (!m) return '';
			function hex(n) {
				var h = Number(n).toString(16);
				return h.length < 2 ? '0' + h : h;
			}
			var out = '#' + hex(m[1]) + hex(m[2]) + hex(m[3]);
			// Ignore near-white defaults (no palette rule matched).
			if (out === '#ffffff' || out === '#fff' || out === '#000000') return '';
			var r = Number(m[1]), g = Number(m[2]), b = Number(m[3]);
			if (r > 245 && g > 245 && b > 245) return '';
			return out;
		},

		openTagForm: function (tagId) {
			var isEdit = !!tagId;
			var tag = isEdit ? store.getTagById(tagId) : {
				name: '', category: '', description: '', color: '',
				scope_lead: 1, scope_opp: 1, scope_contact: 1, group_id: ''
			};
			if (!tag) {
				tag = { name: '', category: '', description: '', color: '', scope_lead: 1, scope_opp: 1, scope_contact: 1 };
			}
			var groupLabel = resolveGroupLabel(tag);
			if (groupLabel === '—') groupLabel = tag.category || '';
			var catOptions = getTagCategories();
			if (groupLabel && catOptions.indexOf(groupLabel) < 0) {
				catOptions = catOptions.concat([groupLabel]);
			}
			var categoryField = buildPickOrNewSelect('category', catOptions, groupLabel, '— Chọn tag cha —');
			var dbColor = tag.color && /^#[0-9A-Fa-f]{3,8}$/.test(String(tag.color)) ? String(tag.color) : '';
			var paletteColor = !dbColor ? this.resolveTagPaletteColor(tag) : '';
			var colorVal = dbColor || paletteColor || '#94a3b8';
			var colorLocked = isEdit && !dbColor;
			var body = ''
				+ '<div class="mk-tre-form mk-tre-form--modal" data-color-locked="' + (colorLocked ? '1' : '0') + '" data-orig-color="' + esc(dbColor) + '">'
				+ '  <label class="mk-tre-field"><span>Tên tag</span><input class="mk-tre-input" name="name" value="' + esc(tag.name) + '" autocomplete="off" /></label>'
				+ '  <div class="mk-tre-field"><span>Tag cha (nhóm)</span>' + categoryField + '</div>'
				+ '  <label class="mk-tre-field"><span>Mô tả</span><input class="mk-tre-input" name="description" value="' + esc(tag.description || '') + '" autocomplete="off" /></label>'
				+ '  <label class="mk-tre-field mk-tre-field--color"><span>Màu tag</span>'
				+ '    <span class="mk-tre-color-row">'
				+ '      <input type="color" class="mk-tre-color-swatch" name="color" value="' + esc(colorVal) + '" title="Chọn màu" data-dirty="0" />'
				+ '      <input type="text" class="mk-tre-input mk-tre-color-hex" value="' + esc(colorVal) + '" maxlength="9" autocomplete="off" placeholder="#rrggbb" />'
				+ '    </span>'
				+ (colorLocked ? '    <small class="mk-tre-muted">Đang dùng màu palette hiện tại — chỉ lưu DB khi bạn đổi màu.</small>' : '')
				+ '  </label>'
				+ '  <div class="mk-tre-field"><span>Hiện trên module</span>'
				+ '    <div class="mk-tre-form-row" style="margin-top:6px">'
				+ '      <label class="mk-tre-opt" style="flex:1"><span class="mk-tre-opt__text"><strong>Lead</strong></span>'
				+ '        <span class="mk-tre-switch"><input type="checkbox" name="scope_lead"' + (tag.scope_lead !== 0 ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></span></label>'
				+ '      <label class="mk-tre-opt" style="flex:1"><span class="mk-tre-opt__text"><strong>Opp</strong></span>'
				+ '        <span class="mk-tre-switch"><input type="checkbox" name="scope_opp"' + (tag.scope_opp !== 0 ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></span></label>'
				+ '      <label class="mk-tre-opt" style="flex:1"><span class="mk-tre-opt__text"><strong>Contact</strong></span>'
				+ '        <span class="mk-tre-switch"><input type="checkbox" name="scope_contact"' + (tag.scope_contact !== 0 ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></span></label>'
				+ '    </div>'
				+ '  </div>'
				+ '  <label class="mk-tre-opt">'
				+ '    <span class="mk-tre-opt__text"><strong>Hiện trên form tạo Lead</strong><small>Khi tạo tag cha mới từ “＋ Thêm mới…”</small></span>'
				+ '    <span class="mk-tre-switch"><input type="checkbox" name="show_on_create" checked /><span class="mk-tre-switch__track"></span></span>'
				+ '  </label>'
				+ '</div>';
			var foot = ''
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-modal-cancel">Huỷ</button>'
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-tag-save" data-id="' + esc(tagId || '') + '">Lưu</button>';
			this.openModal(isEdit ? 'Sửa tag' : 'Tạo tag mới', body, foot, { variant: 'form' });
			var $modal = $('#mk-tre-modal-body');
			function markDirty() {
				$modal.find('.mk-tre-color-swatch').attr('data-dirty', '1');
				$modal.find('.mk-tre-form').attr('data-color-locked', '0');
			}
			$modal.off('input.mkTreColor change.mkTreColor').on('input.mkTreColor change.mkTreColor', '.mk-tre-color-swatch', function () {
				$modal.find('.mk-tre-color-hex').val($(this).val());
				markDirty();
			});
			$modal.on('input.mkTreColor change.mkTreColor', '.mk-tre-color-hex', function () {
				var v = String($(this).val() || '').trim();
				if (/^#[0-9A-Fa-f]{3,8}$/.test(v)) {
					$modal.find('.mk-tre-color-swatch').val(v.length === 4
						? '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3]
						: v);
					markDirty();
				}
			});
		},

		openGroupForm: function (groupId) {
			var isEdit = !!groupId;
			var g = isEdit && store.getGroupById ? store.getGroupById(groupId) : null;
			if (isEdit && !g) {
				return;
			}
			var body = ''
				+ '<div class="mk-tre-form mk-tre-form--modal">'
				+ '  <label class="mk-tre-field"><span>Tên tag cha</span><input class="mk-tre-input" name="name" value="' + esc(isEdit ? g.name : '') + '" placeholder="VD: Marketing" autocomplete="off" /></label>'
				+ '  <label class="mk-tre-opt">'
				+ '    <span class="mk-tre-opt__text"><strong>Hiện trên form tạo Lead</strong><small>Thêm card chọn tag con khi tạo Lead</small></span>'
				+ '    <span class="mk-tre-switch"><input type="checkbox" name="show_on_create"' + ((!isEdit || g.show_on_create) ? ' checked' : '') + ' /><span class="mk-tre-switch__track"></span></span>'
				+ '  </label>'
				+ '</div>';
			var foot = ''
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-modal-cancel">Huỷ</button>'
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-group-save" data-id="' + esc(groupId || '') + '">' + (isEdit ? 'Cập nhật tag cha' : 'Lưu tag cha') + '</button>';
			this.openModal(isEdit ? 'Sửa tag cha' : 'Tạo tag cha', body, foot, { variant: 'form' });
		},

		openScenarioForm: function (scId) {
			var isEdit = !!scId;
			var sc = isEdit ? store.getScenarios().filter(function (s) { return s.id === scId; })[0] : { title: '', description: '', channel: '', owner: '', content: '' };
			if (!sc) sc = { title: '', description: '', channel: '', owner: '', content: '' };
			var body = ''
				+ '<div class="mk-tre-form mk-tre-form--modal">'
				+ '  <label class="mk-tre-field"><span>Tiêu đề</span><input class="mk-tre-input" name="title" value="' + esc(sc.title) + '" autocomplete="off" /></label>'
				+ '  <label class="mk-tre-field"><span>Mô tả ngắn</span><input class="mk-tre-input" name="description" value="' + esc(sc.description || '') + '" autocomplete="off" /></label>'
				+ '  <div class="mk-tre-form-row">'
				+ '    <div class="mk-tre-field"><span>Kênh</span>' + buildPickOrNewSelect('channel', getScenarioChannels(), sc.channel || '', '— Chọn kênh —') + '</div>'
				+ '    <div class="mk-tre-field"><span>Người phụ trách</span>' + buildPickOrNewSelect('owner', getScenarioOwners(), sc.owner || '', '— Chọn người phụ trách —') + '</div>'
				+ '  </div>'
				+ '  <label class="mk-tre-field"><span>Nội dung / mẫu tin nhắn</span><textarea class="mk-tre-textarea" name="content" rows="10" lang="vi">' + esc(sc.content) + '</textarea></label>'
				+ '</div>';
			var foot = ''
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--ghost js-tre-modal-cancel">Huỷ</button>'
				+ '<button type="button" class="mk-tre-btn mk-tre-btn--primary js-tre-sc-save" data-id="' + esc(scId || '') + '">Lưu</button>';
			this.openModal(isEdit ? 'Sửa kịch bản' : 'Tạo kịch bản mới', body, foot, { variant: 'form' });
		},

		alertAtDatePart: function (raw) {
			var s = String(raw || '').trim().replace('T', ' ');
			if (!s) return '';
			var m = s.match(/^(\d{4}-\d{2}-\d{2})/);
			return m ? m[1] : '';
		},

		alertAtTimePart: function (raw) {
			var s = String(raw || '').trim().replace('T', ' ');
			if (!s) return '';
			var m = s.match(/\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/);
			return m ? m[1] : '';
		},

		readForm: function () {
			var data = {};
			$('#mk-tre-modal-body').find('input, textarea, select').each(function () {
				var $el = $(this);
				var name = $el.attr('name');
				if (!name) return;
				if ($el.attr('type') === 'checkbox' && name === 'tag_ids') {
					// Tag picker lazy: danh sách chọn đầy đủ nằm ở data mkRuleSelected.
					return;
				}
				if ($el.attr('name') && String($el.attr('name')).indexOf('fc_') === 0) {
					return;
				}
				if ($el.attr('type') === 'radio') {
					if (!$el.prop('checked')) return;
					data[name] = $el.val();
					return;
				}
				if ($el.attr('type') === 'checkbox') {
					data[name] = $el.prop('checked');
					return;
				}
				data[name] = $el.val();
			});
			var selectedTags = $('#mk-tre-modal').data('mkRuleSelected');
			data.tag_ids = Array.isArray(selectedTags) ? selectedTags.slice() : [];
			if (data.category_select !== undefined) {
				data.category = resolvePickOrNew(data, 'category');
				if (data.category_select === '__new__' && data.category) {
					data.create_group = 1;
					data.new_group = 1;
				}
				delete data.category_select;
				delete data.category_new;
			}
			['scope_lead', 'scope_opp', 'scope_contact', 'show_on_create'].forEach(function (k) {
				if (data[k] === undefined) data[k] = false;
			});
			if (data.channel_select !== undefined) {
				data.channel = resolvePickOrNew(data, 'channel');
				delete data.channel_select;
				delete data.channel_new;
			}
			if (data.owner_select !== undefined) {
				data.owner = resolvePickOrNew(data, 'owner');
				delete data.owner_select;
				delete data.owner_new;
			}
			/* Relative window: days + hours (not absolute calendar datetime). */
			delete data.alert_at_date;
			delete data.alert_at_time;
			data.alert_at = '';
			if (data.alert_days === '' || data.alert_days === undefined) {
				data.alert_days = null;
			} else {
				data.alert_days = Math.max(0, parseInt(data.alert_days, 10) || 0);
			}
			if (data.alert_hours === '' || data.alert_hours === undefined) {
				data.alert_hours = null;
			} else {
				data.alert_hours = Math.max(0, Math.min(23, parseInt(data.alert_hours, 10) || 0));
			}
			if (data.alert_days === 0 && data.alert_hours === 0) {
				data.alert_days = null;
				data.alert_hours = null;
			}
			data.field_conditions = [];
			$('#mk-tre-modal-body .js-tre-fc-row').each(function () {
				var $row = $(this);
				var value = String($row.find('[name="fc_value"]').val() || $row.attr('data-fc-value') || '').trim();
				var field = $row.find('[name="fc_field"]').val() || '';
				var op = $row.find('[name="fc_op"]').val() || '';
				if (!field) return;
				if (!value && !(field === 'class_time' && (op === 'empty' || op === 'not_empty'))) return;
				data.field_conditions.push({
					field: field,
					op: $row.find('[name="fc_op"]').val() || '',
					value: value,
					important: $row.find('[name="fc_important"]').prop('checked')
				});
			});
			return data;
		},

		bindEvents: function () {
			var self = this;

			this.$root.on('click', '.mk-tre-tabs > .mk-tre-tab', function (e) {
				if (this.tagName === 'A') {
					return;
				}
				e.preventDefault();
				self.setActiveTab($(this).data('tab'));
			});

			this.$root.on('click', '.mk-tre-subtab', function () {
				self.setActiveTagsSubTab($(this).data('subtab'));
			});

			this.$root.on('click', '.js-tre-care-map-save', function (e) {
				e.preventDefault();
				var $status = self.$root.find('.js-tre-care-map-status');
				var maps = [];
				self.$root.find('select[data-care-module][data-care-action]').each(function () {
					var $sel = $(this);
					maps.push({
						module: String($sel.data('care-module') || ''),
						action_key: String($sel.data('care-action') || ''),
						tag_id: String($sel.val() || ''),
					});
				});
				if (!maps.length) {
					$status.text('Không có map để lưu');
					return;
				}
				$status.text('Đang lưu…');
				var $btn = $(this);
				$btn.prop('disabled', true);
				store.saveCareTagMap(maps).done(function (body) {
					$btn.prop('disabled', false);
					$status.text((body && body.message) || 'Đã lưu map tag');
					self.renderPanel();
					if (window.app && app.helper && app.helper.showSuccessNotification) {
						app.helper.showSuccessNotification({
							message: (body && body.message) || 'Đã lưu map nút Chăm sóc → tag',
						});
					}
				}).fail(function (err) {
					$btn.prop('disabled', false);
					var msg = (err && err.message) || 'Không lưu được';
					$status.text(msg);
					if (window.app && app.helper && app.helper.showErrorNotification) {
						app.helper.showErrorNotification({ message: msg });
					}
				});
			});

			this.$root.on('click', '.js-tre-group-expand', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var id = String($(this).data('id') || '');
				if (!id) return;
				if (self.expandedGroupIds[id]) {
					delete self.expandedGroupIds[id];
				} else {
					self.expandedGroupIds[id] = true;
				}
				self.updateGroupsTable();
			});

			this.$root.on('click', '.js-tre-folder-expand', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var id = String($(this).data('id') || '');
				if (!id) return;
				if (self.expandedFolderIds[id]) {
					delete self.expandedFolderIds[id];
				} else {
					self.expandedFolderIds[id] = true;
				}
				self.updateRulesTable();
			});

			this.$root.on('click', '.js-tre-subfolder-expand', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var id = String($(this).data('id') || '');
				if (!id) return;
				if (self.expandedSubFolderIds[id]) {
					delete self.expandedSubFolderIds[id];
				} else {
					self.expandedSubFolderIds[id] = true;
				}
				self.updateRulesTable();
			});

			this.$root.on('click', '.js-tre-rule-folder-create', function () {
				var kind = $(this).data('kind') === 'child' ? 'child' : 'parent';
				if (kind === 'child' && !self.getRuleFolderParents().length) {
					crmAlert('Tạo folder cha trước.');
					return;
				}
				self.openRuleFolderForm(null, kind);
			});

			this.$root.on('click', '.js-tre-rule-folder-edit', function () {
				self.openRuleFolderForm($(this).data('id'));
			});

			this.$root.on('click', '.js-tre-rule-folder-del', function () {
				var id = $(this).data('id');
				var name = $(this).data('name');
				var children = parseInt($(this).data('children'), 10) || 0;
				var rules = parseInt($(this).data('rules'), 10) || 0;
				var msg = 'Xoá folder "' + name + '"?';
				if (children > 0) msg += '\n\nCòn ' + children + ' folder con — cần xoá/chuyển trước.';
				if (rules > 0) msg += '\n\nCòn ' + rules + ' rule — cần chuyển rule trước.';
				crmConfirm(msg, { title: 'Xoá folder', okLabel: 'Xoá' }).then(function (ok) {
					if (!ok) return;
					try {
						store.deleteRuleFolder(id);
						self.refreshAfterDataChange();
						toast('Đã xoá folder');
					} catch (err) {
						crmAlert(err.message || 'Không xoá được folder');
					}
				});
			});

			this.$root.on('input', '.js-tre-tag-search', function () {
				self.tagSearch = $(this).val();
				if (self.activeTab === 'tags' && self.activeTagsSubTab === 'children') {
					self.updateTagsTable();
				}
			});

			this.$root.on('input', '.js-tre-rule-search', function () {
				self.ruleSearch = $(this).val();
				if (self.activeTab === 'rules') {
					self.updateRulesTable();
				}
			});

			this.$root.on('input', '.js-tre-aff-search', function () {
				self.affiliateSearch = $(this).val();
				if (self.activeTab === 'affiliate') {
					self.updateAffiliateTable();
				}
			});

			this.$root.on('change', '.js-tre-rule-toggle', function () {
				try {
					store.setRuleActive($(this).data('id'), $(this).prop('checked'));
				} catch (e) {
					crmAlert(e.message || 'Không cập nhật được trạng thái rule');
					$(this).prop('checked', !$(this).prop('checked'));
				}
			});

			this.$root.on('click', '.js-tre-rule-create', function () { self.openRuleForm(null); });
			this.$root.on('click', '.js-tre-rule-edit', function () { self.openRuleForm($(this).data('id')); });
			this.$root.on('click', '.js-tre-rule-del', function () {
				var id = $(this).data('id');
				var name = $(this).data('name');
				crmConfirm('Xoá rule "' + name + '"?', { title: 'Xoá rule', okLabel: 'Xoá' }).then(function (ok) {
					if (!ok) return;
					try {
						store.deleteRule(id);
						self.refreshAfterDataChange();
						toast('Đã xoá rule');
					} catch (e) {
						crmAlert(e.message || 'Không xoá được rule');
					}
				});
			});

			this.$root.on('click', '.js-tre-tag-create', function () { self.openTagForm(null); });
			this.$root.on('click', '.js-tre-group-create', function () { self.openGroupForm(null); });
			this.$root.on('click', '.js-tre-group-edit', function () { self.openGroupForm($(this).data('id')); });
			this.$root.on('click', '.js-tre-group-del', function () {
				var $btn = $(this);
				var name = $btn.data('name');
				var children = parseInt($btn.data('children'), 10) || 0;
				var msg = 'Xoá tag cha "' + name + '"?';
				if (children > 0) {
					msg += '\n\nCòn ' + children + ' tag con — chúng sẽ bị gỡ khỏi nhóm này.';
				}
				msg += '\n\nCard tương ứng sẽ biến mất khỏi form tạo Lead.';
				crmConfirm(msg, { title: 'Xoá tag cha', okLabel: 'Xoá' }).then(function (ok) {
					if (!ok) return;
					try {
						if (!store.deleteGroup) throw new Error('Store chưa hỗ trợ xoá tag cha');
						store.deleteGroup($btn.data('id'));
						self.refreshAfterDataChange();
						toast('Đã xoá tag cha');
					} catch (e) {
						crmAlert(e.message || 'Không xoá được tag cha');
					}
				});
			});
			this.$root.on('click', '.js-tre-tag-edit', function () { self.openTagForm($(this).data('id')); });
			this.$root.on('click', '.js-tre-tag-del', function () {
				var used = parseInt($(this).data('used'), 10) || 0;
				var name = $(this).data('name');
				var id = $(this).data('id');
				var start = used > 0
					? crmConfirm('Tag đang dùng trong ' + used + ' rule. Vẫn xoá?', { title: 'Tag đang được dùng', okLabel: 'Tiếp tục' })
					: Promise.resolve(true);
				start.then(function (ok) {
					if (!ok) return;
					return crmConfirm('Xoá tag "' + name + '"?', { title: 'Xoá tag', okLabel: 'Xoá' });
				}).then(function (ok) {
					if (!ok) return;
					try {
						store.deleteTag(id);
						self.refreshAfterDataChange();
						toast('Đã xoá tag');
					} catch (e) {
						crmAlert(e.message || 'Không xoá được tag');
					}
				});
			});

			this.$root.on('click', '.js-tre-sc-create', function () { self.openScenarioForm(null); });
			this.$root.on('click', '.js-tre-q-add', function () {
				var n = $('#mk-tre-panel .js-tre-q-card').length + 1;
				$('#mk-tre-panel .js-tre-q-list').append(self.questionCardHtml({
					id: 'c' + n,
					label: '',
					required: false,
					core: false,
					options: [{ code: 'A', label: '' }, { code: 'B', label: '' }]
				}, n));
			});
			this.$root.on('click', '.js-tre-opt-add', function () {
				var $list = $(this).closest('.mk-q-opts').find('.js-tre-opt-list');
				var next = String.fromCharCode(65 + $list.find('.js-tre-opt-row').length);
				$list.append(self.questionOptionRow({ code: next, label: '' }));
			});
			this.$root.on('click', '.js-tre-opt-del', function () {
				var $list = $(this).closest('.js-tre-opt-list');
				if ($list.find('.js-tre-opt-row').length <= 1) return;
				$(this).closest('.js-tre-opt-row').remove();
			});
			this.$root.on('click', '.js-tre-q-del', function () {
				var $card = $(this).closest('.js-tre-q-card, .js-tre-custom-q-card, .js-tre-gd14-card, .js-tre-tuibao-card');
				$card.remove();
			});
			this.$root.on('click', '.js-tre-bank-create', function () {
				crmPrompt('Tên bộ câu hỏi mới (vd: Giai đoạn 1.5 — Online VIP):', '', { title: 'Tên bộ câu hỏi' }).then(function (name) {
					if (name === null) return;
					name = String(name || '').trim();
					if (!name) {
						crmAlert('Cần nhập tên bộ câu hỏi.');
						return;
					}
					return crmPrompt('Mã ngắn (chỉ chữ/số/_, vd: gd15). Dùng làm giai đoạn Sheet:', '', { title: 'Mã bộ' }).then(function (code) {
						if (code === null) return;
						code = String(code || '').trim();
						return crmPrompt('Đích: gõ "leads" hoặc "sc" (nhượng quyền). Mặc định leads:', 'leads', { title: 'Đích bộ câu hỏi' }).then(function (targetPick) {
							if (targetPick === null) return;
							var target = /^(sc|servicecontracts|tuibao|nq)$/i.test(String(targetPick || '').trim())
								? 'servicecontracts'
								: 'leads';
							try {
								if (!store.createQuestionBank) throw new Error('Store chưa hỗ trợ thêm bộ.');
								var created = store.createQuestionBank({ name: name, code: code, target: target });
								self.refreshAfterDataChange();
								toast(created && created.code
									? ('Đã tạo bộ «' + created.name + '» · mã ' + created.code)
									: 'Đã tạo bộ câu hỏi.');
							} catch (e) {
								crmAlert(e.message || 'Không tạo được bộ câu hỏi.');
							}
						});
					});
				});
			});
			this.$root.on('click', '.js-tre-custom-q-add', function () {
				var bankId = String($(this).data('bank-id') || '');
				var $list = $('#mk-tre-panel .js-tre-custom-q-list[data-bank-id="' + bankId + '"]');
				if (!$list.length) return;
				var n = $list.find('.js-tre-custom-q-card').length + 1;
				var html = self.questionCardHtml({
					id: 'q' + n,
					label: '',
					required: false,
					core: false,
					options: [{ code: 'a', label: '' }, { code: 'b', label: '' }]
				}, n);
				html = html.replace(/js-tre-q-card/g, 'js-tre-custom-q-card');
				html = html.replace(
					'<article class="mk-q-card js-tre-custom-q-card">',
					'<article class="mk-q-card js-tre-custom-q-card" data-bank-id="' + esc(bankId) + '">'
				);
				$list.find('> .mk-tre-muted').remove();
				$list.append(html);
			});
			this.$root.on('click', '.js-tre-custom-bank-save', function () {
				var bankId = String($(this).data('bank-id') || '');
				try {
					if (!store.saveCustomQuestionBank) throw new Error('Store chưa hỗ trợ lưu bộ.');
					var payload = self.collectCustomBankPayload(bankId);
					store.saveCustomQuestionBank(payload);
					self.refreshAfterDataChange();
					toast('Đã lưu bộ câu hỏi #' + bankId);
				} catch (e) {
					crmAlert(e.message || 'Không lưu được bộ câu hỏi.');
				}
			});
			this.$root.on('click', '.js-tre-lv-add', function () {
				$('#mk-tre-panel .js-tre-lv-list').append(
					'<article class="mk-lv js-tre-lv-row mk-lv--mid">'
					+ '<div class="mk-lv__order">+</div>'
					+ '<div class="mk-lv__main"><div class="mk-lv__name">Mức mới</div>'
					+ '<div class="mk-lv__edit">'
					+ '<label>Tên mức<input class="mk-tre-input js-tre-lv-label" value="" /></label>'
					+ '<label>Mã<input class="mk-tre-input js-tre-lv-code" value="" /></label>'
					+ '<label>Thứ tự xét<input class="mk-tre-input js-tre-lv-prio" type="number" value="50" /></label>'
					+ '<label class="mk-lv__when">Khi khách trả lời<input class="mk-tre-input js-tre-lv-when" placeholder="c4=A" /></label>'
					+ '</div></div></article>'
				);
			});
			this.$root.on('click', '.js-tre-gd14-add', function () {
				var n = $('#mk-tre-panel .js-tre-gd14-card').length + 1;
				$('#mk-tre-panel .js-tre-gd14-list').append(self.gd14CardHtml({
					id: 'c' + n,
					label: '',
					options: [{ code: 'a', label: '' }, { code: 'b', label: '' }]
				}, n));
			});
			this.$root.on('click', '.js-tre-gd14-result-add', function () {
				$('#mk-tre-panel .js-tre-gd14-results').append(self.renderGd14ResultBlank());
			});
			this.$root.on('click', '.js-tre-gd14-result-del', function () {
				$(this).closest('.js-tre-gd14-result').remove();
			});
			this.$root.on('click', '.js-tre-gd14-save', function () {
				try {
					var saved = store.saveGd14Questions(self.readGd14QuestionsForm());
					if (!saved || !saved.questions || !saved.questions.length) {
						crmAlert('Cần ít nhất một câu và mỗi câu có đáp án.');
						return;
					}
					self.renderPanel();
					toast('Đã lưu câu hỏi 990k');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được câu hỏi 990k');
				}
			});
			this.$root.on('click', '.js-tre-tuibao-save', function () {
				try {
					var saved = store.saveTuibaoQuestions(self.readTuibaoQuestionsForm());
					if (!saved || !saved.questions || !saved.questions.length) {
						crmAlert('Cần đủ 5 câu Tuibao, mỗi câu có đáp án.');
						return;
					}
					self.renderPanel();
					toast('Đã lưu câu hỏi Tuibao');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được câu hỏi Tuibao');
				}
			});
			this.$root.on('click', '.js-tre-q-save', function () {
				try {
					store.saveScreeningBank(self.readQuestionsForm());
					self.renderPanel();
					self.renderStats();
					toast('Đã lưu bộ câu hỏi');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được bộ câu hỏi');
				}
			});

			this.$root.on('change', '.js-tre-qbank-file', function () {
				var f = this.files && this.files[0];
				var $st = self.$root.find('.js-tre-qbank-status');
				if (!f) {
					$st.attr('hidden', true).text('');
					return;
				}
				$st.removeAttr('hidden').removeClass('is-error').text('Đã chọn: ' + f.name);
			});
			this.$root.on('click', '.js-tre-qbank-import', function () {
				var input = self.$root.find('.js-tre-qbank-file')[0];
				var file = input && input.files && input.files[0];
				var $st = self.$root.find('.js-tre-qbank-status');
				if (!file) {
					crmAlert('Chọn file .xlsx trước.');
					return;
				}
				if (!store.importQuestionBank) {
					crmAlert('API import chưa sẵn sàng.');
					return;
				}
				$st.removeAttr('hidden').removeClass('is-error').text('Đang import…');
				store.importQuestionBank(file, '').then(function (res) {
					var msg = (res && res.message) || 'Import xong.';
					$st.removeClass('is-error').text(msg);
					self.renderPanel();
					self.renderStats();
					toast(msg);
				}).fail(function (err) {
					var msg = (err && err.message) || 'Import thất bại';
					$st.addClass('is-error').text(msg);
					crmAlert(msg);
				});
			});
			this.$root.on('click', '.js-tre-qbank-sheet-save', function () {
				var url = $.trim(self.$root.find('.js-tre-qbank-sheet-url').val() || '');
				var autoSync = self.$root.find('.js-tre-qbank-auto-sync').is(':checked');
				var $st = self.$root.find('.js-tre-qbank-sheet-status');
				if (!url) {
					crmAlert('Nhập URL / ID Google Sheet.');
					return;
				}
				if (!store.saveQbankSheetLink) {
					crmAlert('API chưa sẵn sàng.');
					return;
				}
				$st.removeAttr('hidden').removeClass('is-error').text('Đang lưu link…');
				store.saveQbankSheetLink(url, autoSync).then(function (res) {
					var msg = (res && res.message) || 'Đã lưu link.';
					$st.removeClass('is-error').text(msg);
					self.renderPanel();
					toast(msg);
				}).fail(function (err) {
					var msg = (err && err.message) || 'Lưu link thất bại';
					$st.addClass('is-error').text(msg);
					crmAlert(msg);
				});
			});
			this.$root.on('change', '.js-tre-qbank-auto-sync', function () {
				var url = $.trim(self.$root.find('.js-tre-qbank-sheet-url').val() || '');
				var autoSync = self.$root.find('.js-tre-qbank-auto-sync').is(':checked');
				if (!url || !store.saveQbankSheetLink) {
					return;
				}
				store.saveQbankSheetLink(url, autoSync).then(function () {
					toast(autoSync ? 'Đã bật tự cập nhật từ Sheet.' : 'Đã tắt tự cập nhật.');
				});
			});
			this.$root.on('click', '.js-tre-qbank-sheet-sync', function () {
				var url = $.trim(self.$root.find('.js-tre-qbank-sheet-url').val() || '');
				var $st = self.$root.find('.js-tre-qbank-sheet-status');
				if (!store.syncQuestionBankSheet) {
					crmAlert('API sync Sheet chưa sẵn sàng.');
					return;
				}
				$st.removeAttr('hidden').removeClass('is-error').text('Đang sync từ Google Sheet…');
				store.syncQuestionBankSheet(url, 'gd14').then(function (res) {
					var msg = (res && res.message) || 'Sync xong.';
					$st.removeClass('is-error').text(msg);
					self.renderPanel();
					self.renderStats();
					toast(msg);
				}).fail(function (err) {
					var msg = (err && err.message) || 'Sync thất bại';
					$st.addClass('is-error').text(msg);
					crmAlert(msg);
				});
			});

			this.$root.on('click', '.js-tre-sc-edit', function () { self.openScenarioForm($(this).data('id')); });
			this.$root.on('click', '.js-tre-sc-del', function () {
				var id = $(this).data('id');
				var title = $(this).data('title');
				crmConfirm('Xoá "' + title + '"?', { title: 'Xoá kịch bản', okLabel: 'Xoá' }).then(function (ok) {
					if (!ok) return;
					try {
						store.deleteScenario(id);
						self.refreshAfterDataChange();
						toast('Đã xoá');
					} catch (e) {
						crmAlert(e.message || 'Không xoá được kịch bản');
					}
				});
			});
			this.$root.on('click', '.js-tre-sc-copy', function () {
				var id = $(this).data('id');
				var sc = store.getScenarios().filter(function (s) { return s.id === id; })[0];
				var text = sc ? sc.content : '';
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(function () { toast('Đã copy'); });
				} else {
					crmPrompt('Copy:', text, { title: 'Copy nội dung' });
				}
			});

			this.$root.on('click', '.js-tre-aff-create', function () { self.openAffiliateForm(null); });
			this.$root.on('click', '.js-tre-aff-edit', function () { self.openAffiliateForm($(this).data('id')); });
			this.$root.on('click', '.js-tre-aff-del', function () {
				var prefix = $(this).data('prefix');
				var name = $(this).data('name');
				var id = $(this).data('id');
				crmConfirm('Xoá mã "' + prefix + '" (' + name + ')?', { title: 'Xoá mã giới thiệu', okLabel: 'Xoá' }).then(function (ok) {
					if (!ok) return;
					try {
						store.deleteAffiliateTier(id);
						self.refreshAfterDataChange();
						toast('Đã xoá mã giới thiệu');
					} catch (e) {
						crmAlert(e.message || 'Không xoá được');
					}
				});
			});
			this.$root.on('change', '.js-tre-aff-toggle', function () {
				try {
					store.setAffiliateTierActive($(this).data('id'), $(this).prop('checked'));
					self.renderStats();
				} catch (e) {
					crmAlert(e.message || 'Không cập nhật được trạng thái');
					$(this).prop('checked', !$(this).prop('checked'));
				}
			});

			this.$root.on('click', '.js-tre-score-save', function () {
				try {
					var payload = self.readSheetScoringForm();
					if (!Object.keys(payload.q1).length || !Object.keys(payload.q2).length || !Object.keys(payload.q3).length) {
						crmAlert('Mỗi câu Q1/Q2/Q3 cần ít nhất một đáp án.');
						return;
					}
					store.saveSheetScoring(payload);
					self.refreshAfterDataChange();
					toast('Đã lưu cấu hình điểm lọc Sheet');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được cấu hình điểm.');
				}
			});

			this.$root.on('click', '.js-tre-score-reset', function () {
				crmConfirm('Khôi phục điểm mặc định cho Q1/Q2/Q3 và Region?', { title: 'Khôi phục mặc định', okLabel: 'Khôi phục' }).then(function (ok) {
					if (!ok) return;
					try {
						store.resetSheetScoring();
						self.refreshAfterDataChange();
						toast('Đã khôi phục mặc định');
					} catch (e) {
						crmAlert(e.message || 'Không khôi phục được cấu hình.');
					}
				});
			});

			this.$root.on('click', '.js-tre-score-add', function () {
				var group = String($(this).data('group') || '');
				var $card = $(this).closest('.mk-tre-score-card');
				var $tbody = $card.find('tbody');
				$tbody.find('.js-tre-score-empty').remove();
				var key = '';
				if (group === 'region') {
					var n = $tbody.find('.js-tre-score-row').length + 1;
					key = 'Khu vực ' + n;
					while ($tbody.find('.js-tre-score-row').filter(function () {
						return String($(this).find('.js-tre-score-key').val() || '').trim() === key;
					}).length) {
						n += 1;
						key = 'Khu vực ' + n;
					}
				} else {
					var existing = [];
					$tbody.find('.js-tre-score-row').each(function () {
						existing.push(String($(this).attr('data-key') || ''));
					});
					key = self.nextSheetLetter(existing);
					if (!key) {
						crmAlert('Đã hết chữ cái A–Z cho nhóm này.');
						return;
					}
				}
				$tbody.append(self.renderSheetScoringRow(group, key, 0, ''));
				var $new = $tbody.find('.js-tre-score-row').last();
				var $focus = group === 'region' ? $new.find('.js-tre-score-key') : $new.find('.js-tre-score-label');
				$focus.trigger('focus');
			});

			this.$root.on('click', '.js-tre-score-del', function () {
				var $row = $(this).closest('.js-tre-score-row');
				var $tbody = $row.closest('tbody');
				var group = String($row.attr('data-group') || '');
				var key = group === 'region'
					? String($row.find('.js-tre-score-key').val() || $row.attr('data-key') || '')
					: String($row.attr('data-key') || '');
				crmConfirm('Xoá đáp án "' + key + '"? Nhớ bấm Lưu điểm sau khi xoá.', { title: 'Xoá đáp án', okLabel: 'Xoá' }).then(function (ok) {
					if (!ok) return;
					$row.remove();
					if (!$tbody.find('.js-tre-score-row').length) {
						$tbody.append('<tr class="js-tre-score-empty"><td colspan="4" class="mk-tre-empty">Chưa có đáp án — bấm Thêm đáp án</td></tr>');
					}
				});
			});

			$(document).on('click.mkTagRuleEngine', '#mk-tre-modal .js-tre-modal-cancel, #mk-tre-modal .mk-tre-modal__close', function () {
				self.closeModal();
			});
			$(document).on('click.mkTagRuleEngine', '#mk-tre-modal', function (e) {
				if (e.target === this) self.closeModal();
			});

			var tagFilterTimer = null;
			function syncRuleSelectedFromDom() {
				var $modal = $('#mk-tre-modal');
				var selected = ($modal.data('mkRuleSelected') || []).slice();
				var seen = {};
				selected.forEach(function (id) { seen[String(id)] = true; });
				$modal.find('input[name="tag_ids"]').each(function () {
					var id = String(this.value);
					if (this.checked) {
						if (!seen[id]) {
							seen[id] = true;
							selected.push(id);
						}
					} else if (seen[id]) {
						selected = selected.filter(function (x) { return String(x) !== id; });
						seen[id] = false;
					}
				});
				$modal.data('mkRuleSelected', selected);
				return selected;
			}
			function refreshTagPickerUI(forceRebuild) {
				var $modal = $('#mk-tre-modal');
				var $body = $('#mk-tre-modal-body');
				if (!$body.find('.js-tre-tag-picker').length) return;
				var selected = syncRuleSelectedFromDom();
				$body.find('.js-tre-tag-count').text(selected.length + ' đã chọn');
				if (!forceRebuild) return;
				var tags = $modal.data('mkRuleTags') || store.getTags();
				var q = String($body.find('.js-tre-tag-filter').val() || '').trim();
				var html = self.buildRuleTagPickerHtml(tags, selected, { query: q, limit: 80, suggestLimit: 60 });
				$body.find('.js-tre-tag-picker').html(html);
				var visible = $body.find('.mk-tre-tag-pill').length;
				$body.find('.js-tre-tag-empty').prop('hidden', visible > 0 || !q);
			}

			$(document).on('input.mkTagRuleEngine', '#mk-tre-modal .js-tre-tag-filter', function () {
				if (tagFilterTimer) window.clearTimeout(tagFilterTimer);
				tagFilterTimer = window.setTimeout(function () {
					refreshTagPickerUI(true);
				}, 120);
			});
			$(document).on('change.mkTagRuleEngine', '#mk-tre-modal input[name="tag_ids"]', function () {
				refreshTagPickerUI(false);
			});

			$(document).on('click.mkTagRuleEngine', '#mk-tre-modal .js-tre-pick-trigger', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var $wrap = $(this).closest('.mk-tre-pick-dd');
				var open = !$wrap.hasClass('is-open');
				closeAllPickDropdowns(open ? $wrap[0] : null);
				$wrap.toggleClass('is-open', open);
				$wrap.find('.mk-tre-pick-dd__panel').prop('hidden', !open);
				$(this).attr('aria-expanded', open ? 'true' : 'false');
				if (open) {
					var $search = $wrap.find('.js-tre-pick-search');
					$search.val('');
					$search.trigger('input');
					window.setTimeout(function () { $search.focus(); }, 0);
				}
			});

			$(document).on('input.mkTagRuleEngine', '#mk-tre-modal .js-tre-pick-search', function () {
				var q = String($(this).val() || '').trim().toLowerCase();
				var $wrap = $(this).closest('.mk-tre-pick-dd');
				var visible = 0;
				$wrap.find('.mk-tre-pick-dd__option').each(function () {
					var text = String($(this).text() || '').toLowerCase();
					var show = !q || text.indexOf(q) >= 0;
					$(this).toggle(show);
					if (show) visible += 1;
				});
				$wrap.find('.mk-tre-pick-dd__empty').prop('hidden', visible > 0 || !q);
			});

			$(document).on('click.mkTagRuleEngine', '#mk-tre-modal .mk-tre-pick-dd__option', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var val = $(this).attr('data-value');
				if (val === undefined) val = '';
				var $wrap = $(this).closest('.mk-tre-pick-dd');
				var $sel = $wrap.find('.js-tre-pick-select');
				$sel.val(val);
				var label = val === '__new__' ? '＋ Thêm mới…' : (val ? val : $(this).text());
				$wrap.find('.js-tre-pick-trigger').text(label);
				$wrap.find('.mk-tre-pick-dd__option').removeClass('is-selected');
				$(this).addClass('is-selected');
				var isNew = val === '__new__';
				$wrap.find('.js-tre-pick-new-wrap').prop('hidden', !isNew);
				if (!isNew) {
					$wrap.find('.js-tre-pick-new').val('');
				}
				$wrap.removeClass('is-open');
				$wrap.find('.mk-tre-pick-dd__panel').prop('hidden', true);
				$wrap.find('.js-tre-pick-trigger').attr('aria-expanded', 'false');
			});

			$(document).on('click.mkTagRuleEngine', function (e) {
				if (!$(e.target).closest('#mk-tre-modal .mk-tre-pick-dd').length) {
					closeAllPickDropdowns(null);
				}
			});

			$(document).on('keydown.mkTagRuleEngine', '#mk-tre-modal .js-tre-pick-search', function (e) {
				if (e.key === 'Escape') {
					closeAllPickDropdowns(null);
				}
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-fc-add', function () {
				$('#mk-tre-modal-body .js-tre-fc-list').append(fcRowHtml({ field: 'business_model', op: 'eq', value: '' }));
			});
			$(document).on('change.mkTagRuleEngine', '#mk-tre-modal-body [name="fc_field"]', function () {
				fcSyncRow($(this).closest('.js-tre-fc-row'), 'field');
			});
			$(document).on('change.mkTagRuleEngine', '#mk-tre-modal-body [name="fc_op"]', function () {
				fcSyncRow($(this).closest('.js-tre-fc-row'), 'op');
			});
			$(document).on('change.mkTagRuleEngine', '#mk-tre-modal-body [name="fc_value"]', function () {
				$(this).closest('.js-tre-fc-row').attr('data-fc-value', $(this).val() || '');
			});
			$(document).on('click.mkTagRuleEngine', '.js-tre-fc-del', function () {
				var $list = $('#mk-tre-modal-body .js-tre-fc-list');
				if ($list.find('.js-tre-fc-row').length <= 1) return;
				$(this).closest('.js-tre-fc-row').remove();
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-rule-save', function () {
				var id = $(this).data('id');
				var data = self.readForm();
				if (!data.name) {
					crmAlert('Nhập tên quy tắc.');
					return;
				}
				if (!data.folder_id) {
					crmAlert('Chọn folder con cho rule.');
					return;
				}
				if (!data.status_label) data.status_label = data.name;
				var scenarioTitle = String(data.scenario_title || '').trim();
				var scenarioContent = String(data.scenario_content || '').trim();
				delete data.scenario_title;
				delete data.scenario_content;
				if (!scenarioTitle && scenarioContent) scenarioTitle = data.name;
				if (!data.next_action && (scenarioTitle || scenarioContent)) {
					data.next_action = scenarioTitle || scenarioContent;
				}
				try {
					if (scenarioTitle || data.scenario_id) {
						var scPayload = {
							title: scenarioTitle || data.name,
							description: data.next_action || '',
							content: scenarioContent,
						};
						var sc = data.scenario_id
							? store.updateScenario(data.scenario_id, scPayload)
							: store.createScenario(scPayload);
						if (sc && sc.id) data.scenario_id = sc.id;
					}
					if (id) store.updateRule(id, data);
					else store.createRule(data);
					self.closeModal();
					self.refreshAfterDataChange();
					toast('Đã lưu');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được rule');
				}
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-tag-save', function () {
				var id = $(this).data('id');
				var data = self.readForm();
				if (!data.name) {
					crmAlert('Vui lòng nhập tên tag.');
					return;
				}
				if (data.category) {
					var groups = getGroupOptions();
					for (var i = 0; i < groups.length; i++) {
						if (groups[i].name === data.category) {
							data.group_id = groups[i].id;
							break;
						}
					}
					if (!data.group_id) {
						data.create_group = 1;
						data.new_group = 1;
					}
				}
				var $form = $('#mk-tre-modal-body .mk-tre-form');
				var colorDirty = $('#mk-tre-modal-body .mk-tre-color-swatch').attr('data-dirty') === '1';
				var colorLocked = $form.attr('data-color-locked') === '1';
				var origColor = String($form.attr('data-orig-color') || '');
				// Giữ màu palette / null DB — không ghi đè #default khi user không đổi.
				if (id && colorLocked && !colorDirty) {
					delete data.color;
				} else if (!colorDirty && !origColor && id) {
					delete data.color;
				}
				try {
					if (id) store.updateTag(id, data);
					else store.createTag(data);
					self.closeModal();
					self.refreshAfterDataChange();
					toast('Đã lưu');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được tag');
				}
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-rule-folder-save', function () {
				var id = $(this).data('id');
				var kind = $(this).data('kind');
				var data = self.readForm();
				if (!data.name) {
					crmAlert('Nhập tên folder.');
					return;
				}
				var payload = { name: data.name };
				if (kind === 'child') {
					if (!data.parent_id) {
						crmAlert('Chọn folder cha.');
						return;
					}
					payload.parent_id = data.parent_id;
				} else {
					payload.parent_id = '';
				}
				try {
					if (id) store.updateRuleFolder(id, payload);
					else store.createRuleFolder(payload);
					self.closeModal();
					self.refreshAfterDataChange();
					toast('Đã lưu folder');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được folder');
				}
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-group-save', function () {
				var id = $(this).data('id');
				var data = self.readForm();
				if (!data.name) {
					crmAlert('Vui lòng nhập tên tag cha.');
					return;
				}
				try {
					if (id) {
						if (!store.updateGroup) throw new Error('Store chưa hỗ trợ sửa tag cha');
						var payload = {
							name: data.name,
							show_on_create: !!data.show_on_create,
						};
						store.updateGroup(id, payload);
						toast('Đã cập nhật tag cha');
					} else {
						if (!store.createGroup) throw new Error('Store chưa hỗ trợ tạo tag cha');
						store.createGroup({
							name: data.name,
							show_on_create: !!data.show_on_create,
							sort_order: 200,
						});
						toast('Đã tạo tag cha');
					}
					self.closeModal();
					self.refreshAfterDataChange();
				} catch (e) {
					crmAlert(e.message || 'Không lưu được tag cha');
				}
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-sc-save', function () {
				var id = $(this).data('id');
				var data = self.readForm();
				if (!data.title || !data.content) {
					crmAlert('Vui lòng nhập tiêu đề và nội dung.');
					return;
				}
				try {
					if (id) store.updateScenario(id, data);
					else store.createScenario(data);
					self.closeModal();
					self.refreshAfterDataChange();
					toast('Đã lưu');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được kịch bản');
				}
			});

			$(document).on('click.mkTagRuleEngine', '.js-tre-aff-save', function () {
				var id = $(this).data('id');
				var data = self.readForm();
				var prefix = String(data.prefix || '').trim().toUpperCase();
				if (!/^[A-Z]$/.test(prefix)) {
					crmAlert('Prefix phải là 1 chữ cái A–Z.');
					return;
				}
				if (!data.tier_name) {
					crmAlert('Vui lòng nhập tên hạng.');
					return;
				}
				var payload = {
					prefix: prefix,
					tier_name: data.tier_name,
					reward_amount: parseFloat(data.reward_amount) || 0,
					retention_days: parseInt(data.retention_days, 10) || 180,
					effective_from: data.effective_from || '',
					is_active: !!data.is_active,
				};
				try {
					if (id) store.updateAffiliateTier(id, payload);
					else store.createAffiliateTier(payload);
					self.closeModal();
					self.refreshAfterDataChange();
					toast('Đã lưu mã giới thiệu');
				} catch (e) {
					crmAlert(e.message || 'Không lưu được');
				}
			});
		},
	};

	global.MkTagRuleEngine = MkTagRuleEngine;
}(jQuery, window));
