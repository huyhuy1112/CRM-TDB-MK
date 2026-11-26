/* CRM Reports — BC1–BC4 · UI ổn định + đổi kỳ mượt */
(function ($) {
	'use strict';

	var REPORTS = [
		{ id: 'bc1', code: 'BC1', label: 'AOV / sale', title: 'BC1 · Giá trị đơn TB mỗi sale' },
		{ id: 'bc2', code: 'BC2', label: 'Tái mua', title: 'BC2 · Tỷ lệ tái mua hàng' },
		{ id: 'bc3', code: 'BC3', label: 'Cảnh báo', title: 'BC3 · Cảnh báo chưa xử lý' },
		{ id: 'bc4', code: 'BC4', label: 'Phản hồi', title: 'BC4 · Thời gian phản hồi' }
	];

	var PERIODS = [
		['this_month', 'Tháng này'],
		['prev_month', 'Tháng trước'],
		['this_quarter', 'Quý này'],
		['prev_quarter', 'Quý trước'],
		['this_year', 'Năm này'],
		['prev_year', 'Năm trước']
	];

	var PERIOD_LABEL = {
		this_month: 'Tháng này',
		prev_month: 'Tháng trước',
		this_quarter: 'Quý này',
		prev_quarter: 'Quý trước',
		this_year: 'Năm này',
		prev_year: 'Năm trước'
	};

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
		});
	}

	function money(n) {
		return Math.round(Number(n) || 0).toLocaleString('vi-VN') + ' đ';
	}

	function num(n) {
		return (Number(n) || 0).toLocaleString('vi-VN');
	}

	function pct(n) {
		return (Number(n) || 0).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) + '%';
	}

	function pad2(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function ymd(d) {
		return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
	}

	function lastDayOfMonth(y, m0) {
		return new Date(y, m0 + 1, 0);
	}

	function periodBounds(key) {
		var now = new Date();
		var y = now.getFullYear();
		var m = now.getMonth();
		var q = Math.floor(m / 3);
		if (key === 'this_month' || key === 'prev_month') {
			var shift = key === 'prev_month' ? 1 : 0;
			var d = new Date(y, m - shift, 1);
			return { from: ymd(d), to: ymd(lastDayOfMonth(d.getFullYear(), d.getMonth())) };
		}
		if (key === 'this_quarter' || key === 'prev_quarter') {
			var idx = y * 4 + q - (key === 'prev_quarter' ? 1 : 0);
			var yy = Math.floor(idx / 4);
			var qq = idx % 4;
			var startM = qq * 3;
			return {
				from: ymd(new Date(yy, startM, 1)),
				to: ymd(lastDayOfMonth(yy, startM + 2))
			};
		}
		var yy2 = y - (key === 'prev_year' ? 1 : 0);
		return { from: yy2 + '-01-01', to: yy2 + '-12-31' };
	}

	var TABLE_PREVIEW = 10;

	function table(headers, rows, mapRow, emptyText, opts) {
		opts = opts || {};
		var preview = opts.preview == null ? TABLE_PREVIEW : Number(opts.preview);
		if (preview < 0) preview = 0;
		var html = '<div class="mk-crm-table-wrap">';
		html += '<div class="mk-crm-scroll"><table class="mk-crm-table"><thead><tr>';
		headers.forEach(function (h) {
			html += '<th' + (h.num ? ' class="is-num"' : '') + '>' + esc(h.label) + '</th>';
		});
		html += '</tr></thead><tbody>';
		if (!rows.length) {
			html += '<tr><td colspan="' + headers.length + '" class="mk-crm-empty">' + esc(emptyText || 'Chưa có dữ liệu.') + '</td></tr>';
		} else {
			rows.forEach(function (row, index) {
				var extra = (preview > 0 && index >= preview) ? ' class="mk-crm-row-extra"' : '';
				html += '<tr' + extra + '>' + mapRow(row) + '</tr>';
			});
		}
		html += '</tbody></table></div>';
		if (preview > 0 && rows.length > preview) {
			html += '<div class="mk-crm-table-more">'
				+ '<button type="button" class="mk-crm-btn mk-crm-btn--ghost" data-mk-crm-expand="1"'
				+ ' data-mk-crm-expand-label="Xem full (' + rows.length + ')"'
				+ ' data-mk-crm-collapse-label="Thu gọn">'
				+ 'Xem full (' + rows.length + ')</button>'
				+ '<span class="mk-crm-table-more__hint">Đang hiện ' + preview + '/' + rows.length + '</span>'
				+ '</div>';
		}
		html += '</div>';
		return html;
	}

	function cards(list) {
		var html = '<div class="mk-crm-kpi-grid" role="list">';
		list.forEach(function (card) {
			html += '<div class="mk-crm-kpi" data-tone="' + esc(card.tone || 'blue') + '" role="listitem">'
				+ '<span class="mk-crm-kpi__label">' + esc(card.label) + '</span>'
				+ '<span class="mk-crm-kpi__value">' + esc(card.value) + '</span>'
				+ (card.hint ? '<span class="mk-crm-kpi__hint">' + esc(card.hint) + '</span>' : '')
				+ '</div>';
		});
		html += '</div>';
		return html;
	}

	function section(title, hint, body) {
		return '<section class="mk-crm-block">'
			+ '<div class="mk-crm-block__head"><h4>' + esc(title) + '</h4></div>'
			+ (hint ? '<p class="mk-crm-block__hint">' + esc(hint) + '</p>' : '')
			+ body + '</section>';
	}

	function fmtMinutes(min) {
		var m = Math.round(Number(min) || 0);
		if (m < 60) return m + ' phút';
		var h = Math.floor(m / 60);
		if (h < 24) return h + ' giờ ' + (m % 60) + ' phút';
		return Math.floor(h / 24) + ' ngày ' + (h % 24) + ' giờ';
	}

	function noticeLink(row) {
		var code = esc(row.code || ('NTC-' + row.id));
		var url = row.url ? String(row.url) : '';
		if (url) return '<a href="' + esc(url) + '">' + code + '</a>';
		return '<a href="index.php?module=Home&view=NoticeCenter">' + code + '</a>';
	}

	function periodNote(payload) {
		if (!payload) return '';
		if (payload.period_label) {
			return '<p class="mk-crm-note">Kỳ: <strong>' + esc(payload.period_label) + '</strong>'
				+ ' · ' + esc(payload.date_from || '—') + ' → ' + esc(payload.date_to || '—') + '</p>';
		}
		if (payload.date_from || payload.date_to) {
			return '<p class="mk-crm-note">Khoảng: '
				+ esc(payload.date_from || '—') + ' → ' + esc(payload.date_to || '—') + '</p>';
		}
		return '';
	}

	/* ---------------------------------------------------------------- BC1 */
	function renderBc1(payload) {
		var html = periodNote(payload);
		var groups = payload.groups || {};
		['course', 'ingredient', 'franchise'].forEach(function (key) {
			var g = groups[key] || {};
			var labels = { course: 'Khóa học', ingredient: 'Nguyên liệu', franchise: 'Nhượng quyền' };
			html += '<h3 class="mk-crm-section-title">' + esc(labels[key]) + '</h3>';
			html += cards([
				{ label: 'Tổng giá trị', value: money(g.total_amount), tone: 'blue' },
				{ label: 'Số đơn hoàn tất', value: num(g.total_orders), tone: 'cyan' },
				{ label: 'Giá trị đơn TB', value: money(g.aov), tone: 'emerald' }
			]);
			html += section('Giá trị đơn TB theo sale', 'Xếp theo giá trị đơn trung bình giảm dần. Hiện 10 dòng đầu.', table(
				[{ label: 'Nhân viên' }, { label: 'Giá trị đơn TB', num: true }, { label: 'Số đơn', num: true },
					{ label: 'Số khách', num: true }, { label: 'Tổng giá trị', num: true }],
				g.sales || [],
				function (row) {
					return '<td>' + esc(row.name) + '</td>'
						+ '<td class="is-num">' + esc(money(row.aov)) + '</td>'
						+ '<td class="is-num">' + esc(num(row.orders)) + '</td>'
						+ '<td class="is-num">' + esc(num(row.customers)) + '</td>'
						+ '<td class="is-num">' + esc(money(row.amount)) + '</td>';
				}
			));
			html += section('Top khách hàng theo giá trị đơn', 'Top 100 · hiện 10 dòng đầu. Khách mã TUIBAO thuộc Nhượng quyền.', table(
				[{ label: 'Mã KH' }, { label: 'Khách hàng' }, { label: 'Tổng giá trị', num: true },
					{ label: 'Số đơn', num: true }, { label: 'Giá trị đơn TB', num: true }],
				g.customers || [],
				function (row) {
					return '<td>' + esc(row.code) + '</td>'
						+ '<td>' + esc(row.name) + '</td>'
						+ '<td class="is-num">' + esc(money(row.amount)) + '</td>'
						+ '<td class="is-num">' + esc(num(row.orders)) + '</td>'
						+ '<td class="is-num">' + esc(money(row.aov)) + '</td>';
				}
			));
		});
		return html;
	}

	/* ---------------------------------------------------------------- BC2 */
	function renderBc2(payload) {
		var html = periodNote(payload);
		var s = payload.summary || {};
		var r = payload.ranged_summary || {};
		html += '<h3 class="mk-crm-section-title">Tỷ lệ tái mua hàng (Nguyên liệu)</h3>';
		html += cards([
			{ label: 'Khách đã từng mua', value: num(s.customers), hint: 'Trọn đời', tone: 'blue' },
			{ label: 'Khách mua lại', value: num(s.repurchased), hint: '≥ 2 đơn nguyên liệu', tone: 'emerald' },
			{ label: 'Tỷ lệ tái mua', value: pct(s.rate), tone: 'violet' }
		]);
		if (payload.date_from || payload.date_to) {
			html += '<p class="mk-crm-note">Trong khoảng '
				+ esc(payload.date_from || '—') + ' → ' + esc(payload.date_to || '—')
				+ ': ' + esc(num(r.customers)) + ' khách, ' + esc(num(r.repurchased))
				+ ' mua lại (' + esc(pct(r.rate)) + ').</p>';
		}
		html += '<p class="mk-crm-note">Mẫu số = khách từng có ≥ 1 đơn nguyên liệu đã xuất kho (trọn đời). '
			+ 'Khóa học không tính vào đơn nguyên liệu.</p>';

		var stm = payload.study_to_material || {};
		html += '<h3 class="mk-crm-section-title">Học viên học xong → mua nguyên liệu</h3>';
		html += cards([
			{ label: 'Học viên hoàn thành', value: num(stm.students), tone: 'cyan' },
			{ label: 'Đã mua nguyên liệu', value: num(stm.converted), tone: 'emerald' },
			{ label: 'Tỷ lệ chuyển đổi', value: pct(stm.rate), tone: 'violet' },
			{ label: 'Giá trị đơn TB nhóm học viên', value: money(stm.aov), tone: 'blue' }
		]);

		var stale = payload.stale || {};
		[30, 45, 60].forEach(function (days) {
			html += section('Khách chưa mua ≥ ' + days + ' ngày',
				'Mốc tính từ thời điểm đơn nguyên liệu chuyển xuống kho.',
				table(
					[{ label: 'Mã KH' }, { label: 'Khách hàng' }, { label: 'Ngày mua gần nhất' },
						{ label: 'Số ngày', num: true }, { label: 'Số đơn', num: true }],
					stale[days] || [],
					function (row) {
						return '<td>' + esc(row.code) + '</td>'
							+ '<td>' + esc(row.name) + '</td>'
							+ '<td>' + esc(row.last_order_date) + '</td>'
							+ '<td class="is-num">' + esc(num(row.days_since)) + '</td>'
							+ '<td class="is-num">' + esc(num(row.orders)) + '</td>';
					}
				));
		});
		return html;
	}

	/* ---------------------------------------------------------------- BC3 */
	function renderBc3(payload) {
		var html = periodNote(payload);
		html += '<p class="mk-crm-note">Nguồn: Trung tâm Cảnh báo. Case ticket (HelpDesk / TCK) đã được ẩn.</p>';
		var boards = payload.boards || {};
		var keys = Object.keys(boards);
		if (!keys.length) return html + '<div class="mk-crm-content is-empty">Chưa có dữ liệu cảnh báo.</div>';

		var active = state.board && boards[state.board] ? state.board : keys[0];
		state.board = active;

		html += '<div class="mk-crm-seg mk-crm-board-switch" role="tablist" data-mk-bc3-switch="1">';
		keys.forEach(function (key) {
			html += '<button type="button" role="tab" data-mk-bc3-board="' + esc(key) + '"'
				+ (key === active ? ' class="is-on" aria-selected="true"' : ' aria-selected="false"')
				+ '>' + esc(boards[key].title) + '</button>';
		});
		html += '</div>';
		html += '<div data-mk-bc3-panel="1">' + renderBc3Board(payload, active) + '</div>';
		return html;
	}

	function renderBc3Board(payload, key) {
		var board = (payload.boards || {})[key];
		if (!board) return '';
		var html = '<h3 class="mk-crm-section-title">' + esc(board.title) + '</h3>';
		html += cards(board.cards || []);
		html += section('Danh sách cảnh báo / việc chưa xử lý', 'Click mã để mở bản ghi nguồn.', table(
			[{ label: 'Mã' }, { label: 'Tiêu đề' }, { label: 'Trạng thái' }, { label: 'Mức độ' },
				{ label: 'Người phụ trách' }, { label: 'Ngày tạo' }, { label: 'Quá hạn (phút)', num: true }],
			board.rows || [],
			function (row) {
				return '<td>' + noticeLink(row) + '</td>'
					+ '<td>' + esc(row.subject) + '</td>'
					+ '<td>' + esc(row.status) + '</td>'
					+ '<td>' + esc(row.priority) + '</td>'
					+ '<td>' + esc(row.owner_name || (row.assignees || []).join(', ') || '—') + '</td>'
					+ '<td>' + esc(row.created_at) + '</td>'
					+ '<td class="is-num">' + esc(num(row.overdue_minutes)) + '</td>';
			}
		));
		return html;
	}

	/* ---------------------------------------------------------------- BC4 */
	function renderBc4(payload) {
		var html = periodNote(payload);
		var s = payload.summary || {};
		html += '<h3 class="mk-crm-section-title">Thời gian phản hồi cảnh báo</h3>';
		html += '<p class="mk-crm-note">Đo từ lúc tạo thông báo đến lần tiếp nhận / xử lý đầu tiên. Thông báo chưa phản hồi đã ẩn.</p>';
		html += cards([
			{ label: 'Đã phản hồi', value: num(s.responded), tone: 'blue' },
			{ label: 'TG phản hồi TB', value: fmtMinutes(s.avg_minutes), hint: num(s.avg_hours) + ' giờ', tone: 'emerald' },
			{ label: 'Đúng hạn', value: num(s.on_time), tone: 'cyan' },
			{ label: 'Quá hạn', value: num(s.late), tone: 'rose' },
			{ label: 'Tỷ lệ đúng hạn', value: pct(s.on_time_rate), tone: 'violet' }
		]);
		html += section('Phân bố thời gian phản hồi', null, table(
			[{ label: 'Khoảng thời gian' }, { label: 'Số thông báo', num: true }, { label: 'Tỷ lệ', num: true }],
			payload.buckets || [],
			function (row) {
				return '<td>' + esc(row.label) + '</td>'
					+ '<td class="is-num">' + esc(num(row.count)) + '</td>'
					+ '<td class="is-num">' + esc(pct(row.percent)) + '</td>';
			}
		));
		html += section('Xếp hạng nhân viên phản hồi nhanh nhất', null, table(
			[{ label: 'Nhân viên' }, { label: 'Số thông báo', num: true }, { label: 'TG phản hồi TB', num: true },
				{ label: 'Quá hạn', num: true }],
			payload.staff || [],
			function (row) {
				return '<td>' + esc(row.name || ('#' + row.id)) + '</td>'
					+ '<td class="is-num">' + esc(num(row.count)) + '</td>'
					+ '<td class="is-num">' + esc(fmtMinutes(row.avg_minutes)) + '</td>'
					+ '<td class="is-num">' + esc(num(row.late)) + '</td>';
			}
		));
		html += section('Chi tiết từng thông báo', null, table(
			[{ label: 'Mã' }, { label: 'Tiêu đề' }, { label: 'Ngày tạo' }, { label: 'Phản hồi lúc' },
				{ label: 'TG phản hồi', num: true }, { label: 'Trạng thái' }],
			payload.rows || [],
			function (row) {
				return '<td>' + noticeLink(row) + '</td>'
					+ '<td>' + esc(row.subject) + '</td>'
					+ '<td>' + esc(row.created_at) + '</td>'
					+ '<td>' + esc(row.first_response_at) + '</td>'
					+ '<td class="is-num">' + esc(fmtMinutes(row.minutes))
					+ (row.is_late ? ' <span class="mk-crm-late">⚠</span>' : '') + '</td>'
					+ '<td>' + esc(row.status) + '</td>';
			}
		));
		return html;
	}

	/* ------------------------------------------------------------ CONTROLLER */
	var state = {
		report: 'bc1',
		period: 'this_month',
		dateFrom: '',
		dateTo: '',
		board: '',
		payload: null,
		loading: false
	};
	var requestSeq = 0;
	var loadTimer = null;
	var activeXhr = null;
	var shellReady = false;

	(function initPeriod() {
		var b = periodBounds(state.period);
		state.dateFrom = b.from;
		state.dateTo = b.to;
	})();

	function ensureShell() {
		var box = document.getElementById('mkCrmReportsBody');
		if (!box) return null;
		if (shellReady && box.querySelector('.mk-crm-shell')) {
			return box.querySelector('.mk-crm-shell');
		}

		var reportBtns = REPORTS.map(function (item) {
			return '<button type="button" data-mk-report="' + esc(item.id) + '"'
				+ ' title="' + esc(item.title || (item.code + ' · ' + item.label)) + '">'
				+ '<span class="mk-crm-seg__code">' + esc(item.code) + '</span>'
				+ '<span class="mk-crm-seg__label">' + esc(item.label) + '</span>'
				+ '</button>';
		}).join('');

		var periodBtns = PERIODS.map(function (item) {
			return '<button type="button" data-mk-period="' + esc(item[0]) + '">' + esc(item[1]) + '</button>';
		}).join('');

		box.innerHTML =
			'<div class="mk-crm-shell">'
			+ '<div class="mk-crm-toolbar">'
			+ '<div class="mk-crm-toolbar__row">'
			+ '<div class="mk-crm-seg mk-crm-seg--report" role="tablist">' + reportBtns + '</div>'
			+ '</div>'
			+ '<div class="mk-crm-toolbar__row">'
			+ '<div class="mk-crm-period-scroll"><div class="mk-crm-seg mk-crm-seg--period" role="tablist">' + periodBtns + '</div></div>'
			+ '<div class="mk-crm-dates">'
			+ '<label>Từ <input type="date" data-mk-filter="date_from" /></label>'
			+ '<label>Đến <input type="date" data-mk-filter="date_to" /></label>'
			+ '<button type="button" class="mk-crm-btn" data-mk-crm-reload="1">Áp dụng</button>'
			+ '<button type="button" class="mk-crm-btn mk-crm-btn--ghost" data-mk-crm-export="1">Xuất Excel</button>'
			+ '</div>'
			+ '</div>'
			+ '<div class="mk-crm-toolbar__meta">'
			+ '<span class="mk-crm-chip" data-mk-chip="period"></span>'
			+ '<span class="mk-crm-status" data-mk-status="1">Đang tải…</span>'
			+ '</div>'
			+ '</div>'
			+ '<div class="mk-crm-content" data-mk-crm-content="1"></div>'
			+ '</div>';

		shellReady = true;
		bindShell(box.querySelector('.mk-crm-shell'));
		syncToolbar();
		return box.querySelector('.mk-crm-shell');
	}

	function syncToolbar() {
		var shell = ensureShell();
		if (!shell) return;

		Array.prototype.forEach.call(shell.querySelectorAll('[data-mk-report]'), function (btn) {
			btn.classList.toggle('is-on', btn.getAttribute('data-mk-report') === state.report);
		});
		Array.prototype.forEach.call(shell.querySelectorAll('[data-mk-period]'), function (btn) {
			btn.classList.toggle('is-on', !!state.period && btn.getAttribute('data-mk-period') === state.period);
		});

		var from = shell.querySelector('[data-mk-filter="date_from"]');
		var to = shell.querySelector('[data-mk-filter="date_to"]');
		if (from && from.value !== state.dateFrom) from.value = state.dateFrom || '';
		if (to && to.value !== state.dateTo) to.value = state.dateTo || '';

		var chip = shell.querySelector('[data-mk-chip="period"]');
		if (chip) {
			if (state.period && PERIOD_LABEL[state.period]) {
				chip.className = 'mk-crm-chip';
				chip.textContent = PERIOD_LABEL[state.period] + ' · ' + (state.dateFrom || '—') + ' → ' + (state.dateTo || '—');
			} else {
				chip.className = 'mk-crm-chip mk-crm-chip--muted';
				chip.textContent = 'Tuỳ chỉnh · ' + (state.dateFrom || '—') + ' → ' + (state.dateTo || '—');
			}
		}

		shell.classList.toggle('is-loading', !!state.loading);
	}

	function paintContent() {
		var shell = ensureShell();
		if (!shell) return;
		syncToolbar();

		var content = shell.querySelector('[data-mk-crm-content="1"]');
		if (!content) return;

		var payload = state.payload;
		if (!payload) {
			if (!state.loading) {
				content.innerHTML = '<div class="mk-crm-content is-empty">Chưa có dữ liệu.</div>';
			} else if (!content.innerHTML.trim()) {
				content.innerHTML = '<div class="mk-crm-content is-empty">Đang tải báo cáo…</div>';
			}
			return;
		}

		var html = '';
		if (state.report === 'bc1') html = renderBc1(payload);
		else if (state.report === 'bc2') html = renderBc2(payload);
		else if (state.report === 'bc3') html = renderBc3(payload);
		else if (state.report === 'bc4') html = renderBc4(payload);

		content.innerHTML = html;
		bindContent(content);
	}

	function bindShell(shell) {
		if (!shell || shell.__mkBound) return;
		shell.__mkBound = true;

		shell.addEventListener('click', function (e) {
			var reportBtn = e.target.closest ? e.target.closest('[data-mk-report]') : null;
			if (reportBtn && shell.contains(reportBtn)) {
				var nextReport = reportBtn.getAttribute('data-mk-report');
				if (!nextReport || nextReport === state.report) return;
				state.report = nextReport;
				state.board = '';
				state.payload = null;
				syncToolbar();
				paintContent();
				queueLoad(0);
				return;
			}

			var periodBtn = e.target.closest ? e.target.closest('[data-mk-period]') : null;
			if (periodBtn && shell.contains(periodBtn)) {
				var nextPeriod = periodBtn.getAttribute('data-mk-period');
				if (!nextPeriod || nextPeriod === state.period) return;
				state.period = nextPeriod;
				var b = periodBounds(nextPeriod);
				state.dateFrom = b.from;
				state.dateTo = b.to;
				syncToolbar();
				setLoading(true);
				queueLoad(140);
				return;
			}

			if (e.target.closest && e.target.closest('[data-mk-crm-reload]')) {
				var from = shell.querySelector('[data-mk-filter="date_from"]');
				var to = shell.querySelector('[data-mk-filter="date_to"]');
				state.dateFrom = from ? from.value : '';
				state.dateTo = to ? to.value : '';
				state.period = '';
				syncToolbar();
				queueLoad(0);
				return;
			}

			if (e.target.closest && e.target.closest('[data-mk-crm-export]')) {
				exportReport();
			}
		});
	}

	function bindContent(content) {
		if (!content || content.__mkCrmBound) return;
		content.__mkCrmBound = true;

		content.addEventListener('click', function (e) {
			var expandBtn = e.target.closest ? e.target.closest('[data-mk-crm-expand]') : null;
			if (expandBtn && content.contains(expandBtn)) {
				var wrap = expandBtn.closest('.mk-crm-table-wrap');
				if (!wrap) return;
				var open = wrap.classList.toggle('is-expanded');
				expandBtn.textContent = open
					? (expandBtn.getAttribute('data-mk-crm-collapse-label') || 'Thu gọn')
					: (expandBtn.getAttribute('data-mk-crm-expand-label') || 'Xem full');
				var hint = wrap.querySelector('.mk-crm-table-more__hint');
				if (hint) {
					hint.style.display = open ? 'none' : '';
				}
				return;
			}

			var btn = e.target.closest ? e.target.closest('[data-mk-bc3-board]') : null;
			if (!btn || !content.contains(btn)) return;
			var bc3sw = btn.closest('[data-mk-bc3-switch="1"]');
			if (!bc3sw) return;
			var next = btn.getAttribute('data-mk-bc3-board');
			if (!next || next === state.board) return;
			state.board = next;
			Array.prototype.forEach.call(bc3sw.querySelectorAll('button'), function (el) {
				el.classList.remove('is-on');
				el.setAttribute('aria-selected', 'false');
			});
			btn.classList.add('is-on');
			btn.setAttribute('aria-selected', 'true');
			var panel = content.querySelector('[data-mk-bc3-panel="1"]');
			if (panel && state.payload) {
				panel.innerHTML = renderBc3Board(state.payload, state.board);
			}
		});
	}

	function setLoading(on) {
		state.loading = !!on;
		var shell = document.querySelector('#mkCrmReportsBody .mk-crm-shell');
		if (shell) shell.classList.toggle('is-loading', state.loading);
	}

	function queueLoad(delay) {
		if (loadTimer) clearTimeout(loadTimer);
		loadTimer = setTimeout(function () {
			loadTimer = null;
			load();
		}, delay || 0);
	}

	function filterParams() {
		var params = {
			module: 'Reports',
			report: state.report,
			date_from: state.dateFrom,
			date_to: state.dateTo
		};
		if (state.period) params.report_period = state.period;
		return params;
	}

	function exportReport() {
		var params = filterParams();
		params.action = 'CrmReportExport';
		window.location.href = 'index.php?' + $.param(params);
	}

	function load() {
		ensureShell();
		syncToolbar();

		if (activeXhr && activeXhr.abort) {
			try { activeXhr.abort(); } catch (e) { /* ignore */ }
		}

		var seq = ++requestSeq;
		var wantedReport = state.report;
		var wantedPeriod = state.period;
		var wantedFrom = state.dateFrom;
		var wantedTo = state.dateTo;

		setLoading(true);
		if (!state.payload) paintContent();

		var data = filterParams();
		data.action = 'CrmReportApi';

		activeXhr = $.ajax({
			url: 'index.php',
			type: 'GET',
			dataType: 'json',
			cache: false,
			data: data
		}).done(function (res) {
			if (seq !== requestSeq) return;
			if (wantedReport !== state.report || wantedPeriod !== state.period
				|| wantedFrom !== state.dateFrom || wantedTo !== state.dateTo) {
				return;
			}
			if (res && res.result && typeof res.result === 'object') res = res.result;
			if (!res || res.success === false) {
				setLoading(false);
				var content = document.querySelector('#mkCrmReportsBody [data-mk-crm-content="1"]');
				if (content) content.innerHTML = '<div class="mk-crm-error">Không tải được báo cáo.</div>';
				return;
			}
			state.payload = res.payload;
			setLoading(false);
			paintContent();
		}).fail(function (_xhr, status) {
			if (seq !== requestSeq || status === 'abort') return;
			setLoading(false);
			var content = document.querySelector('#mkCrmReportsBody [data-mk-crm-content="1"]');
			if (content) content.innerHTML = '<div class="mk-crm-error">Không tải được báo cáo.</div>';
		}).always(function () {
			if (seq === requestSeq) activeXhr = null;
		});
	}

	$(function () {
		if (!document.getElementById('mkCrmReportsBody')) return;
		ensureShell();
		paintContent();
		load();
	});
})(jQuery);
