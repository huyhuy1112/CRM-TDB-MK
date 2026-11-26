(function ($) {
	'use strict';

	var TONES = ['blue', 'emerald', 'amber', 'cyan', 'violet', 'rose'];
	var PERIODS = [
		['this_month', 'Tháng này'],
		['prev_month', 'Tháng trước'],
		['this_quarter', 'Quý này'],
		['prev_quarter', 'Quý trước'],
		['this_year', 'Năm này'],
		['prev_year', 'Năm trước']
	];

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
		});
	}

	function cardHtml(card, index) {
		var missing = card.missing || card.value === 'Chưa đủ dữ liệu';
		var tone = card.tone || TONES[index % TONES.length];
		return '<div class="mk-admin-kpi-card mk-admin-kpi-card--static' + (missing ? ' is-missing' : '') + '" data-tone="' + esc(tone) + '" role="listitem">'
			+ '<span class="mk-admin-kpi-card-label">' + esc(card.label) + '</span>'
			+ (missing
				? '<span class="mk-admin-kpi-card-empty">Chưa đủ dữ liệu</span>'
				: '<span class="mk-admin-kpi-card-value">' + esc(card.value) + '</span>')
			+ (card.hint ? '<span class="mk-admin-kpi-card-label">' + esc(card.hint) + '</span>' : '')
			+ '</div>';
	}

	function paint(boards) {
		var box = document.getElementById('mkRoleReportsBody');
		if (!box) return;
		var keys = boards ? Object.keys(boards) : [];
		if (!keys.length) {
			box.innerHTML = '<div class="mk-admin-kpi-detail-loading">Chưa có báo cáo cho vai này.</div>';
			return;
		}
		box.__mkBoards = boards;
		var keep = box.__mkRole;
		box.__mkRole = (keep && boards[keep]) ? keep : (keys.indexOf('ceo') >= 0 ? 'ceo' : keys[0]);
		renderRole(box);
	}

	function renderRole(box) {
		var boards = box.__mkBoards || {};
		var keys = Object.keys(boards);
		var active = boards[box.__mkRole] ? box.__mkRole : keys[0];
		box.__mkRole = active;
		var board = boards[active] || {};
		var html = '';
		var period = box.__mkPeriod || 'this_month';
		html += '<div class="mk-role-switch mk-report-period" role="tablist">';
		PERIODS.forEach(function (item) {
			html += '<button type="button" data-mk-period="' + esc(item[0]) + '"'
				+ (item[0] === period ? ' class="is-on"' : '')
				+ '>' + esc(item[1]) + '</button>';
		});
		html += '</div>';
		if (keys.length > 1) {
			html += '<div class="mk-role-switch" role="tablist">';
			keys.forEach(function (key) {
				var title = (boards[key] && boards[key].title) || key;
				html += '<button type="button" role="tab" data-mk-role="' + esc(key) + '"'
					+ (key === active ? ' class="is-on" aria-selected="true"' : ' aria-selected="false"')
					+ '>' + esc(title) + '</button>';
			});
			html += '</div>';
		}
		box.__mkGoods = board.goods || null;
		box.__mkSheet = board.sheet || null;
		html += '<h3 class="mk-admin-kpi-subtitle">' + esc(board.title || active) + '</h3>';
		if ((board.cards || []).length) {
			html += '<div class="mk-admin-kpi-grid" role="list">';
			board.cards.forEach(function (card, index) {
				html += cardHtml(card, index);
			});
			html += '</div>';
		} else if (board.lazy && board.__mkCardState === 'error') {
			html += '<p class="mk-gd17-note">Chưa tải được bảng số của vai này.</p>';
		} else if (board.lazy) {
			html += '<p class="mk-gd17-note">Đang tải…</p>';
		}
		if (board.gd17) {
			html += gd17Html(board.gd17);
		} else if ((active === 'sale' || active === 'manager') && board.__mkClassState === 'error') {
			html += '<p class="mk-gd17-note">Chưa tải được báo cáo lớp và nhượng quyền.</p>';
		} else if (active === 'sale' || active === 'manager') {
			html += '<p class="mk-gd17-note">Đang tải báo cáo lớp và nhượng quyền…</p>';
		}
		(board.class_reports || []).forEach(function (report) {
			html += gd17Html(report);
		});
		if (board.goods) {
			html += goodsHtml(board.goods);
		}
		if (board.sheet) {
			html += sheetHtml(board.sheet, box.__mkMonth || '', box);
		} else if (active === 'marketing' && board.__mkSheetState === 'error') {
			html += '<p class="mk-gd17-note">Chưa tải được báo cáo Marketing.</p>';
		} else if (active === 'marketing') {
			html += '<p class="mk-gd17-note">Đang tải báo cáo Marketing…</p>';
		}
		box.innerHTML = html;
		bindRoleSwitch(box);
		bindPeriod(box);
		bindGoods(box);
		bindSheet(box);
		loadOneBoard(box);
		loadClassPack(box);
		loadMarketingSheet(box);
	}

	function loadOneBoard(box) {
		var role = box.__mkRole;
		var board = (box.__mkBoards || {})[role];
		if (!board || !board.lazy || board.__mkCardState) {
			return;
		}
		board.__mkCardState = 'loading';
		var period = box.__mkPeriod || 'this_month';
		$.ajax({
			url: 'index.php',
			type: 'GET',
			dataType: 'json',
			cache: false,
			data: {
				module: 'Home',
				action: 'AdminKpiApi',
				mode: 'role_boards',
				board: role,
				report_period: period
			}
		}).done(function (res) {
			if ((box.__mkPeriod || 'this_month') !== period || !box.__mkBoards || box.__mkBoards[role] !== board) {
				return;
			}
			res = unpackAjax(res);
			var incoming = res && res.boards ? res.boards[role] : null;
			if (!res || res.success === false || !incoming) {
				board.__mkCardState = 'error';
			} else {
				box.__mkBoards[role] = incoming;
			}
			if (box.__mkRole === role) {
				renderRole(box);
			}
		}).fail(function () {
			if ((box.__mkPeriod || 'this_month') !== period || !box.__mkBoards || box.__mkBoards[role] !== board) {
				return;
			}
			board.__mkCardState = 'error';
			if (box.__mkRole === role) {
				renderRole(box);
			}
		});
	}

	function unpackAjax(res) {
		if (res && res.result && typeof res.result === 'object') {
			return res.result;
		}
		return res;
	}

	function loadClassPack(box) {
		var role = box.__mkRole;
		var board = (box.__mkBoards || {})[role];
		if (!board || board.lazy || (role !== 'sale' && role !== 'manager') || board.gd17 || board.__mkClassState) {
			return;
		}
		board.__mkClassState = 'loading';
		var period = box.__mkPeriod || 'this_month';
		$.ajax({
			url: 'index.php',
			type: 'GET',
			dataType: 'json',
			cache: false,
			data: {
				module: 'Home',
				action: 'AdminKpiApi',
				mode: 'role_class_pack',
				board: role,
				report_period: period
			}
		}).done(function (res) {
			if ((box.__mkPeriod || 'this_month') !== period || !box.__mkBoards || box.__mkBoards[role] !== board) {
				return;
			}
			res = unpackAjax(res);
			if (!res || res.success === false || !res.pack) {
				board.__mkClassState = 'error';
			} else {
				board.gd17 = res.pack.gd17 || { error: 'Chưa tải được báo cáo nhượng quyền.' };
				board.class_reports = res.pack.class_reports || [];
				board.__mkClassState = 'ready';
			}
			if (box.__mkRole === role) {
				renderRole(box);
			}
		}).fail(function () {
			if ((box.__mkPeriod || 'this_month') !== period || !box.__mkBoards || box.__mkBoards[role] !== board) {
				return;
			}
			board.__mkClassState = 'error';
			if (box.__mkRole === role) {
				renderRole(box);
			}
		});
	}

	function loadMarketingSheet(box) {
		var board = (box.__mkBoards || {}).marketing;
		if (box.__mkRole !== 'marketing' || !board || board.sheet || board.__mkSheetState) {
			return;
		}
		board.__mkSheetState = 'loading';
		var period = box.__mkPeriod || 'this_month';
		$.ajax({
			url: 'index.php',
			type: 'GET',
			dataType: 'json',
			cache: false,
			data: {
				module: 'Home',
				action: 'AdminKpiApi',
				mode: 'role_marketing_sheet',
				report_period: period
			}
		}).done(function (res) {
			if ((box.__mkPeriod || 'this_month') !== period || !box.__mkBoards || box.__mkBoards.marketing !== board) {
				return;
			}
			res = unpackAjax(res);
			board.sheet = (res && res.sheet) ? res.sheet : { error: 'Chưa tải được báo cáo Marketing.', months: [] };
			board.__mkSheetState = res && res.success !== false ? 'ready' : 'error';
			if (box.__mkRole === 'marketing') {
				renderRole(box);
			}
		}).fail(function () {
			if ((box.__mkPeriod || 'this_month') !== period || !box.__mkBoards || box.__mkBoards.marketing !== board) {
				return;
			}
			board.__mkSheetState = 'error';
			if (box.__mkRole === 'marketing') {
				renderRole(box);
			}
		});
	}

	function bindPeriod(box) {
		var sw = box.querySelector('.mk-report-period');
		if (!sw || sw.getAttribute('data-bound')) return;
		sw.setAttribute('data-bound', '1');
		sw.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('[data-mk-period]') : null;
			if (!btn) return;
			var next = btn.getAttribute('data-mk-period');
			if (!next || next === box.__mkPeriod) return;
			box.__mkPeriod = next;
			load(next);
		});
	}

	function bindRoleSwitch(box) {
		var roleBtn = box.querySelector('[data-mk-role]');
		var sw = roleBtn ? roleBtn.parentNode : null;
		if (!sw) return;
		sw.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('[data-mk-role]') : null;
			if (!btn) return;
			var next = btn.getAttribute('data-mk-role');
			if (!next || next === box.__mkRole) return;
			box.__mkRole = next;
			renderRole(box);
		});
	}

	function fmtQty(n) {
		var v = Number(n) || 0;
		return v.toLocaleString('vi-VN', { maximumFractionDigits: v % 1 ? 1 : 0 });
	}

	function fmtMoney(n) {
		return Math.round(Number(n) || 0).toLocaleString('vi-VN');
	}

	function goodsTable(headers, rows, mapRow) {
		var html = '<table class="mk-goods-table"><thead><tr>';
		headers.forEach(function (h) {
			html += '<th' + (h.num ? ' class="is-num"' : '') + '>' + esc(h.label) + '</th>';
		});
		html += '</tr></thead><tbody>';
		if (!rows.length) {
			html += '<tr><td colspan="' + headers.length + '" class="mk-goods-empty">Chưa có số trong khoảng này.</td></tr>';
		} else {
			rows.forEach(function (row) {
				html += '<tr>' + mapRow(row) + '</tr>';
			});
		}
		html += '</tbody></table>';
		return html;
	}

	function parseRatio(value) {
		var match = String(value == null ? '' : value).match(/(\d+)\s*\/\s*(\d+)/);
		if (!match) return null;
		var num = parseInt(match[1], 10);
		var den = parseInt(match[2], 10);
		var pctMatch = String(value).match(/(\d+)\s*%/);
		var pct = pctMatch ? parseInt(pctMatch[1], 10) : (den > 0 ? Math.round(100 * num / den) : 0);
		if (pct < 0) pct = 0;
		if (pct > 100) pct = 100;
		return { num: num, den: den, pct: pct };
	}

	function parseCount(value) {
		var text = String(value == null ? '' : value).trim();
		if (!/^\d+$/.test(text)) return null;
		return parseInt(text, 10);
	}

	function isPendingValue(value) {
		return String(value == null ? '' : value).indexOf('Chưa') !== -1;
	}

	function fillStyle(pct) {
		return '--mk-fill:' + pct + '%';
	}

	function gd17Html(report) {
		if (!report) return '';
		if (report.error) {
			return '<section class="mk-gd17"><p class="mk-gd17-note">' + esc(report.error) + '</p></section>';
		}
		var html = '<section class="mk-gd17">';
		html += '<div class="mk-gd17-head"><h3>' + esc(report.title || 'Báo cáo nhượng quyền') + '</h3>';
		if (report.intro) {
			html += '<p>' + esc(report.intro) + '</p>';
		} else {
			html += '<p>Hồ sơ nhượng quyền tiếp nhận trong kỳ: <strong>' + esc(report.received || 0) + '</strong></p>';
		}
		html += '</div>';
		html += gd17Rates(report.rates);
		html += gd17Bars(report.counts, 'Số lượng');
		html += gd17Bars(report.dropoffs, 'Điểm rơi');
		if (report.contact_tags) {
			html += gd17Share(report.contact_title || 'Phân bố hồ sơ theo tag Liên hệ', report.contact_hint || 'Mỗi tag đang gắn chia cho hồ sơ tiếp nhận', report.contact_tags);
		}
		if (report.outcomes) {
			html += gd17Share('Phân bố 5 đầu ra', 'Mỗi đầu ra chia cho hồ sơ đã có đầu ra', report.outcomes);
		}
		if (report.stop_reasons) {
			html += gd17Share('Lý do Ngưng chăm sóc', 'Mỗi lý do chia cho hồ sơ ngưng', report.stop_reasons);
		}
		if (report.sources && report.sources.length) {
			html += gd17Table('Theo nguồn khách', ['Nguồn', 'Tiếp nhận', 'Đã xử lý', 'Chưa xử lý', 'Kết quả tốt', 'Liên hệ được', 'Tiềm năng', 'Tham khảo', 'Ký quỹ', 'Hợp đồng'], report.sources, function (row) {
				return [row.label, row.received, row.processed, row.open, row.good, row.contacted, row.potential, row.interest, row.deposit, row.contract];
			});
		}
		if (report.regions && report.regions.length) {
			html += gd17Table('Theo khu vực', ['Khu vực', 'Tiếp nhận', 'Liên hệ được', 'Tiềm năng', 'Ký quỹ', 'Hợp đồng', 'Chuyển miền'], report.regions, function (row) {
				return [row.label, row.received, row.contacted, row.potential, row.deposit, row.contract, row.transfer];
			});
		}
		if (report.referrals) {
			html += gd17Metrics(report.referrals, 'Giới thiệu');
		}
		if (report.months && report.months.length) {
			html += gd17Table('Theo tháng nhận hồ sơ', ['Tháng', 'Tiếp nhận', 'Đã xử lý', 'Kết quả tốt', 'Ký quỹ', 'Hợp đồng', 'Chi phí nhượng quyền'], report.months, function (row) {
				return [row.label, row.received, row.processed, row.good, row.deposit, row.contract, row.spend];
			});
		}
		if (report.costs) {
			html += gd17Metrics(report.costs, report.cost_title || 'Chi phí quảng cáo nhượng quyền');
		}
		(report.tables || []).forEach(function (table) {
			html += gd17Table(table.title, table.headers || [], table.rows || [], function (row) {
				return row;
			}, table.hint || '');
		});
		if (!report.skip_daily) {
			html += gd17Table('Theo ngày', ['Ngày', 'Lead mới', 'Đã xử lý', 'Chưa xử lý', 'Cần gọi lại'], report.daily || [], function (row) {
				return [row.date, row['new'], row.done, row.open, row.callback];
			});
		}
		html += '<ul class="mk-gd17-notes">';
		(report.notes || []).forEach(function (note) {
			html += '<li>' + esc(note) + '</li>';
		});
		html += '</ul></section>';
		return html;
	}

	function gd17Rates(rows) {
		rows = rows || [];
		if (!rows.length) return '';
		var html = '<div class="mk-gd17-block"><div class="mk-viz-rates">';
		rows.forEach(function (row) {
			var ratio = parseRatio(row.value);
			var pending = !ratio && isPendingValue(row.value);
			html += '<article class="mk-viz-rate' + (pending ? ' is-pending' : '') + '"'
				+ (ratio ? ' style="' + fillStyle(ratio.pct) + '"' : '') + '>';
			html += '<span>' + esc(row.label) + '</span>';
			html += '<strong>' + esc(row.value) + '</strong>';
			if (ratio) {
				html += '<i class="mk-viz-track" aria-hidden="true"><b></b></i>';
			}
			if (row.hint) html += '<em>' + esc(row.hint) + '</em>';
			html += '</article>';
		});
		html += '</div></div>';
		return html;
	}

	function gd17Bars(rows, title) {
		rows = rows || [];
		if (!rows.length) return '';
		var max = 0;
		rows.forEach(function (row) {
			var count = parseCount(row.value);
			if (count !== null && count > max) max = count;
		});
		var html = '<div class="mk-gd17-block">';
		if (title) html += '<h4>' + esc(title) + '</h4>';
		html += '<div class="mk-viz-bars">';
		rows.forEach(function (row) {
			var count = parseCount(row.value);
			var pending = count === null && isPendingValue(row.value);
			var pct = count === null || max <= 0 ? 0 : Math.round(100 * count / max);
			html += '<div class="mk-viz-row' + (pending ? ' is-pending' : '') + '">';
			html += '<span>' + esc(row.label) + '</span>';
			html += '<strong>' + esc(row.value) + '</strong>';
			html += '<i class="mk-viz-track" aria-hidden="true"><b style="' + fillStyle(pct) + '"></b></i>';
			if (row.hint) html += '<em>' + esc(row.hint) + '</em>';
			html += '</div>';
		});
		html += '</div></div>';
		return html;
	}

	function gd17Metrics(rows, title) {
		rows = rows || [];
		if (!rows.length) return '';
		var html = '<div class="mk-gd17-block">';
		if (title) html += '<h4>' + esc(title) + '</h4>';
		html += '<div class="mk-gd17-metrics">';
		rows.forEach(function (row) {
			var pending = isPendingValue(row.value);
			html += '<article class="' + (pending ? 'is-pending' : '') + '"><span>' + esc(row.label) + '</span><strong>' + esc(row.value) + '</strong>';
			if (row.hint) html += '<em>' + esc(row.hint) + '</em>';
			html += '</article>';
		});
		html += '</div></div>';
		return html;
	}

	function gd17Share(title, hint, rows) {
		rows = rows || [];
		var max = 0;
		rows.forEach(function (row) {
			var count = parseCount(row.count);
			if (count !== null && count > max) max = count;
		});
		var html = '<div class="mk-gd17-block"><h4>' + esc(title) + '</h4>';
		if (hint) html += '<p class="mk-gd17-note">' + esc(hint) + '</p>';
		if (!rows.length) {
			html += '<p class="mk-gd17-note">Chưa có hồ sơ trong kỳ.</p></div>';
			return html;
		}
		html += '<div class="mk-viz-bars">';
		rows.forEach(function (row) {
			var count = parseCount(row.count);
			var pct = 0;
			var shareMatch = String(row.share || '').match(/(\d+)\s*%/);
			if (shareMatch) pct = parseInt(shareMatch[1], 10);
			else if (count !== null && max > 0) pct = Math.round(100 * count / max);
			if (pct < 0) pct = 0;
			if (pct > 100) pct = 100;
			html += '<div class="mk-viz-row">';
			html += '<span>' + esc(row.label) + '</span>';
			html += '<strong>' + esc(row.count) + ' · ' + esc(row.share) + '</strong>';
			html += '<i class="mk-viz-track" aria-hidden="true"><b style="' + fillStyle(pct) + '"></b></i>';
			html += '</div>';
		});
		html += '</div></div>';
		return html;
	}

	function seriesChart(series) {
		var usable = series.filter(function (item) {
			return item.points.length >= 2;
		});
		if (!usable.length) return '';
		var max = 1;
		usable.forEach(function (item) {
			item.points.forEach(function (point) {
				if (point > max) max = point;
			});
		});
		var width = 640;
		var height = 96;
		var pad = 10;
		var html = '<svg class="mk-viz-line" viewBox="0 0 ' + width + ' ' + height + '" role="img" aria-hidden="true">';
		usable.forEach(function (item, index) {
			var step = item.points.length === 1 ? 0 : (width - pad * 2) / (item.points.length - 1);
			var line = '';
			item.points.forEach(function (point, pointIndex) {
				var x = pad + pointIndex * step;
				var y = height - pad - (point / max) * (height - pad * 2);
				line += (pointIndex ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1);
			});
			if (index === 0) {
				var lastX = pad + (item.points.length - 1) * step;
				html += '<path class="mk-viz-area" d="' + line + ' L' + lastX.toFixed(1) + ' ' + (height - pad) + ' L' + pad + ' ' + (height - pad) + ' Z"></path>';
			}
			html += '<path class="mk-viz-stroke mk-viz-stroke--' + (index + 1) + '" d="' + line + '"></path>';
		});
		html += '</svg>';
		if (usable.length > 1) {
			html += '<p class="mk-viz-legend">';
			usable.forEach(function (item, index) {
				html += '<span class="mk-viz-legend-' + (index + 1) + '">' + esc(item.name) + '</span>';
			});
			html += '</p>';
		}
		return html;
	}

	function chartFromRows(title, headers, mapped) {
		if (title !== 'Theo ngày' || !mapped || mapped.length < 2) return '';
		var series = [];
		var limit = Math.min(headers.length, 3);
		for (var col = 1; col < limit; col++) {
			var points = [];
			var ok = true;
			mapped.forEach(function (cells) {
				var count = parseCount(cells[col]);
				if (count === null) ok = false;
				else points.push(count);
			});
			if (ok) series.push({ name: headers[col] || '', points: points.slice() });
		}
		var first = String((mapped[0] && mapped[0][0]) || '');
		var last = String((mapped[mapped.length - 1] && mapped[mapped.length - 1][0]) || '');
		if (first > last) {
			series.forEach(function (item) { item.points.reverse(); });
		}
		return seriesChart(series);
	}

	function gd17Table(title, headers, rows, mapRow, hint) {
		var mapped = [];
		(rows || []).forEach(function (row) {
			mapped.push(mapRow(row) || []);
		});
		var barCol = -1;
		var barMax = 0;
		if (mapped.length) {
			var width = headers.length;
			for (var col = 1; col < width; col++) {
				var numeric = 0;
				var max = 0;
				mapped.forEach(function (cells) {
					var count = parseCount(cells[col]);
					if (count === null) return;
					numeric++;
					if (count > max) max = count;
				});
				if (numeric === mapped.length && max > 0) {
					barCol = col;
					barMax = max;
					break;
				}
			}
		}
		var html = '<div class="mk-gd17-block"><h4>' + esc(title) + '</h4>';
		if (hint) html += '<p class="mk-gd17-note">' + esc(hint) + '</p>';
		html += chartFromRows(title, headers, mapped);
		html += '<div class="mk-gd17-scroll"><table><thead><tr>';
		headers.forEach(function (header) {
			html += '<th>' + esc(header) + '</th>';
		});
		html += '</tr></thead><tbody>';
		if (!mapped.length) {
			html += '<tr><td colspan="' + headers.length + '">Chưa có hồ sơ trong kỳ.</td></tr>';
		} else {
			mapped.forEach(function (cells) {
				html += '<tr>';
				cells.forEach(function (cell, index) {
					var count = index === barCol ? parseCount(cell) : null;
					html += '<td>';
					if (count !== null) {
						var pct = Math.round(100 * count / barMax);
						html += '<span class="mk-viz-cell">' + esc(cell) + '<i class="mk-viz-track" aria-hidden="true"><b style="' + fillStyle(pct) + '"></b></i></span>';
					} else {
						html += esc(cell);
					}
					html += '</td>';
				});
				html += '</tr>';
			});
		}
		html += '</tbody></table></div></div>';
		return html;
	}

	function goodsHtml(goods) {
		var stock = goods.stock || {};
		var alerts = goods.alerts || {};
		var html = '<section class="mk-goods-report" data-mk-goods="1">';
		html += '<h3 class="mk-admin-kpi-subtitle">Báo cáo hàng hóa</h3>';
		html += '<div class="mk-goods-summary">';
		html += summaryCard('Số mặt hàng còn tồn', fmtQty(stock.sku_count), 'Hàng đang có số lượng lớn hơn 0');
		html += summaryCard('Tổng kho', fmtQty(stock.qty), 'Tổng số lượng đang lưu');
		html += summaryCard('Giá trị tồn kho', fmtMoney(stock.value), 'Số lượng nhân giá nhập hoặc giá bán');
		html += '</div>';
		html += '<div class="mk-goods-alerts">';
		html += alertCard('Hết hàng hôm nay', alerts.out_today, 'rose');
		html += alertCard('Hết trong 7 ngày', alerts.out_7, 'amber');
		html += alertCard('Hết trong 30 ngày', alerts.out_30, 'slate');
		html += alertCard('Không bán được', alerts.unsold, 'rose');
		html += alertCard('Tồn cao hơn mức bán', alerts.overstock, 'violet');
		html += '</div>';
		html += '<p class="mk-goods-note">Cảnh báo tồn kho lấy lượng bán 30 ngày gần nhất. Doanh thu, lượng bán, bán chạy và bán chậm theo kỳ đang chọn phía trên.</p>';

		html += '<div class="mk-goods-block">';
		html += '<div class="mk-goods-block__head"><h4>Doanh thu và lượng bán</h4>';
		html += '<div class="mk-goods-switch" data-mk-goods-switch="period">';
		html += '<button type="button" class="is-on" data-mk-goods-period="day">Ngày</button>';
		html += '<button type="button" data-mk-goods-period="week">Tuần</button>';
		html += '<button type="button" data-mk-goods-period="month">Tháng</button>';
		html += '</div></div>';
		html += '<div data-mk-goods-period-table="1"></div>';
		html += '</div>';

		html += '<div class="mk-goods-split">';
		html += '<div class="mk-goods-block"><h4>Nhóm hàng theo tồn</h4>';
		html += goodsTable(
			[{ label: 'Nhóm' }, { label: 'Tồn kho', num: true }, { label: 'Giá trị', num: true }],
			goods.groups || [],
			function (row) {
				return '<td>' + esc(row.name) + '</td><td class="is-num">' + fmtQty(row.qty) + '</td><td class="is-num">' + fmtMoney(row.value) + '</td>';
			}
		);
		html += '</div>';
		html += '<div class="mk-goods-block"><div class="mk-goods-block__head"><h4>Hàng theo tồn</h4>';
		html += '<div class="mk-goods-switch" data-mk-goods-switch="stock">';
		html += '<button type="button" class="is-on" data-mk-goods-stock="qty">Theo số lượng</button>';
		html += '<button type="button" data-mk-goods-stock="value">Theo giá trị</button>';
		html += '</div></div><div data-mk-goods-stock-table="1"></div></div>';
		html += '</div>';

		html += '<div class="mk-goods-block">';
		html += '<div class="mk-goods-block__head"><h4>Bán chạy và bán chậm · 30 ngày</h4>';
		html += '<div class="mk-goods-switch" data-mk-goods-switch="rank">';
		html += '<button type="button" class="is-on" data-mk-goods-rank="fast">Bán chạy</button>';
		html += '<button type="button" data-mk-goods-rank="slow">Bán chậm</button>';
		html += '</div></div>';
		html += '<div data-mk-goods-rank-table="1"></div>';
		if (!goods.has_returns) {
			html += '<p class="mk-goods-note">Chưa có phiếu trả hàng, nên báo cáo không có cột số lượng trả.</p>';
		}
		if (!goods.has_cost) {
			html += '<p class="mk-goods-note">Chưa có giá vốn trên hàng hóa, nên chưa tính lợi nhuận gộp.</p>';
		}
		html += '</div></section>';
		return html;
	}

	function summaryCard(label, value, hint) {
		return '<div class="mk-goods-summary__card"><span>' + esc(label) + '</span><strong>' + esc(value) + '</strong><em>' + esc(hint) + '</em></div>';
	}

	function alertCard(label, value, tone) {
		return '<div class="mk-goods-alert" data-tone="' + esc(tone) + '"><span>' + esc(label) + '</span><strong>' + fmtQty(value) + '</strong></div>';
	}

	function periodRows(goods, grain) {
		var rows = (goods.periods && goods.periods[grain]) || [];
		return goodsTable(
			[{ label: grain === 'day' ? 'Ngày' : (grain === 'week' ? 'Tuần' : 'Tháng') }, { label: 'Lượng bán', num: true }, { label: 'Doanh thu', num: true }],
			rows,
			function (row) {
				return '<td>' + esc(row.label) + '</td><td class="is-num">' + fmtQty(row.qty) + '</td><td class="is-num">' + fmtMoney(row.revenue) + '</td>';
			}
		);
	}

	function stockRows(goods, mode) {
		var rows = mode === 'value' ? (goods.stock_top_value || []) : (goods.stock_top_qty || []);
		return goodsTable(
			[{ label: 'Tên hàng' }, { label: 'Tồn kho', num: true }, { label: 'Giá trị', num: true }],
			rows,
			function (row) {
				var name = row.name + (row.sku ? ' · ' + row.sku : '');
				return '<td>' + esc(name) + '</td><td class="is-num">' + fmtQty(row.qty) + '</td><td class="is-num">' + fmtMoney(row.value) + '</td>';
			}
		);
	}

	function rankRows(goods, mode) {
		var rows = mode === 'slow' ? (goods.slow || []) : (goods.fast || []);
		var headers = [{ label: 'Tên hàng' }, { label: 'Số lượng bán', num: true }, { label: 'Doanh thu', num: true }];
		if (goods.has_cost) {
			headers.push({ label: 'Lợi nhuận gộp', num: true });
		}
		return goodsTable(headers, rows, function (row) {
			var name = row.name + (row.sku ? ' · ' + row.sku : '');
			var html = '<td>' + esc(name) + '</td><td class="is-num">' + fmtQty(row.qty) + '</td><td class="is-num">' + fmtMoney(row.revenue) + '</td>';
			if (goods.has_cost) {
				html += '<td class="is-num">' + fmtMoney(row.profit) + '</td>';
			}
			return html;
		});
	}

	function bindGoods(box) {
		var root = box.querySelector('[data-mk-goods="1"]');
		if (!root || !box.__mkGoods) return;
		var goods = box.__mkGoods;
		var period = 'day';
		var stockMode = 'qty';
		var rank = 'fast';
		var periodBox = root.querySelector('[data-mk-goods-period-table="1"]');
		var stockBox = root.querySelector('[data-mk-goods-stock-table="1"]');
		var rankBox = root.querySelector('[data-mk-goods-rank-table="1"]');
		function paintTables() {
			if (periodBox) periodBox.innerHTML = periodRows(goods, period);
			if (stockBox) stockBox.innerHTML = stockRows(goods, stockMode);
			if (rankBox) rankBox.innerHTML = rankRows(goods, rank);
		}
		paintTables();
		root.addEventListener('click', function (e) {
			var periodBtn = e.target.closest ? e.target.closest('[data-mk-goods-period]') : null;
			var stockBtn = e.target.closest ? e.target.closest('[data-mk-goods-stock]') : null;
			var rankBtn = e.target.closest ? e.target.closest('[data-mk-goods-rank]') : null;
			var btn = periodBtn || stockBtn || rankBtn;
			if (!btn) return;
			var group = btn.parentNode;
			if (group) {
				Array.prototype.forEach.call(group.querySelectorAll('button'), function (el) {
					el.classList.remove('is-on');
				});
			}
			btn.classList.add('is-on');
			if (periodBtn) period = periodBtn.getAttribute('data-mk-goods-period');
			if (stockBtn) stockMode = stockBtn.getAttribute('data-mk-goods-stock');
			if (rankBtn) rank = rankBtn.getAttribute('data-mk-goods-rank');
			paintTables();
		});
	}

	function fmtPct(n) {
		if (n === null || n === undefined || n === '') return '—';
		var v = Number(n);
		if (!isFinite(v)) return '—';
		return (v * 100).toLocaleString('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%';
	}

	function numCell(n) {
		var v = Number(n) || 0;
		return v ? fmtQty(v) : '0';
	}

	function moneyCell(n) {
		if (n === null || n === undefined || n === '') return '—';
		return fmtMoney(n) + ' đ';
	}

	function sheetTable(headers, body) {
		var html = '<div class="mk-sheet-scroll"><table class="mk-sheet-table"><thead><tr>';
		headers.forEach(function (h) {
			html += '<th>' + esc(h) + '</th>';
		});
		html += '</tr></thead><tbody>' + body + '</tbody></table></div>';
		return html;
	}

	function monthOf(sheet, key) {
		var months = (sheet && sheet.months) || [];
		var i;
		for (i = 0; i < months.length; i++) {
			if (months[i].key === key) return months[i];
		}
		return months.length ? months[months.length - 1] : null;
	}

	function heroHtml(lane, monthKey) {
		var month = monthOf(lane, monthKey);
		var days = (month && month.days) || [];
		var total = 0;
		var spend = 0;
		days.forEach(function (row) {
			total += Number(row.total) || 0;
			spend += Number(row.spend) || 0;
		});
		var qualified = lane.perf990 && lane.perf990.summary ? Number(lane.perf990.summary.qualified) || 0 : 0;
		var cards = [
			['Tổng data', String(Math.round(total))],
			['Tiền quảng cáo', moneyCell(spend)],
			['Chi phí / data', total > 0 ? moneyCell(spend / total) : '—'],
			['Lead chuẩn trong kỳ', String(Math.round(qualified))]
		];
		var html = '<div class="mk-mkt-hero">';
		cards.forEach(function (card) {
			html += '<article class="mk-mkt-stat"><span>' + esc(card[0]) + '</span><strong>' + esc(card[1]) + '</strong></article>';
		});
		html += '</div>';
		return html;
	}

	function laneReportHtml(sheet, monthKey, box) {
		var lanes = sheet.lanes || {};
		var group = (box && box.__mkMktGroup) || 'class';
		var laneKey = (box && box.__mkMktLane) || 'online';
		if (group === 'franchise') laneKey = 'franchise';
		if (!lanes[laneKey]) laneKey = group === 'franchise' ? 'franchise' : 'online';
		if (box) {
			box.__mkMktGroup = group;
			box.__mkMktLane = laneKey;
		}
		var lane = lanes[laneKey] || {};
		var tone = lane.tone || 'sky';
		var html = '<section class="mk-mkt mk-mkt--' + esc(tone) + '" data-mk-lane="' + esc(laneKey) + '">';
		html += '<div class="mk-mkt-switch" role="tablist">';
		html += '<button type="button" data-mk-mkt-group="class"' + (group === 'class' ? ' class="is-on"' : '') + '>Lớp học</button>';
		html += '<button type="button" data-mk-mkt-group="franchise"' + (group === 'franchise' ? ' class="is-on"' : '') + '>Nhượng quyền</button>';
		html += '</div>';
		if (group === 'class') {
			html += '<div class="mk-mkt-lanes" role="tablist">';
			['online', 'offline', 'k990', 'mqbb'].forEach(function (key) {
				var item = lanes[key] || {};
				html += '<button type="button" class="mk-mkt-lane' + (key === laneKey ? ' is-on' : '') + '" data-mk-mkt-lane="' + esc(key) + '" data-tone="' + esc(item.tone || '') + '">'
					+ esc(item.label || key) + '</button>';
			});
			html += '</div>';
		}
		html += '<header class="mk-mkt-head"><h3>' + esc(lane.label || '') + '</h3><p>' + esc(lane.note || '') + '</p></header>';
		html += heroHtml(lane, monthKey);
		html += '<div class="mk-sheet-months">';
		(lane.months || []).forEach(function (item) {
			var month = monthOf(lane, monthKey);
			html += '<button type="button" data-mk-sheet-month="' + esc(item.key) + '"'
				+ (month && item.key === month.key ? ' class="is-on"' : '')
				+ '>' + esc(item.label) + '</button>';
		});
		html += '</div>';
		html += dailyHtml(monthOf(lane, monthKey), laneKey);
		html += classHtml(lane.classes || []);
		if (laneKey === 'k990') html += perf990Html(lane.perf990 || {});
		html += statusHtml(lane.status || {});
		html += '</section>';
		return html;
	}

	function sheetHtml(sheet, monthKey, box) {
		if (sheet && sheet.lanes && sheet.lanes.online) {
			return laneReportHtml(sheet, monthKey, box);
		}
		if (sheet.error && !(sheet.months || []).length) {
			return '<p class="mk-sheet-note">' + esc(sheet.error) + '</p>';
		}
		var month = monthOf(sheet, monthKey);
		var html = '<section class="mk-sheet-report">';
		html += '<p class="mk-sheet-note">Số liệu đếm từ dữ liệu CRM. Ô tiền quảng cáo nhập tay mỗi ngày. Ngân sách tuần là tổng tiền từ thứ Hai đến Chủ nhật. Dòng tổng đã cộng VAT 10%.</p>';
		html += '<div class="mk-sheet-months">';
		(sheet.months || []).forEach(function (item) {
			html += '<button type="button" data-mk-sheet-month="' + esc(item.key) + '"'
				+ (month && item.key === month.key ? ' class="is-on"' : '')
				+ '>' + esc(item.label) + '</button>';
		});
		html += '</div>';
		html += dailyHtml(month);
		html += classHtml(sheet.classes || []);
		html += perf990Html(sheet.perf990 || {});
		html += perfFreeHtml(sheet.perfFree || {});
		html += statusHtml(sheet.status || {});
		html += '</section>';
		return html;
	}

	function dailyHtml(month, laneKey) {
		var days = (month && month.days) || [];
		var html = '<h3 class="mk-admin-kpi-subtitle">Theo dõi Data Marketing theo ngày'
			+ (month ? ' · ' + esc(month.label) : '') + '</h3>';
		var body = '';
		var sum = { total: 0, nkhoa: 0, tiktok: 0, kv1: 0, kv2: 0, kv3: 0, unknown: 0, consulting: 0, unreachable: 0, khong_hoc: 0, online: 0, spend: 0 };
		if (!days.length) {
			body = '<tr><td colspan="14" class="mk-sheet-empty">Chưa có ngày trong tháng này.</td></tr>';
		}
		days.forEach(function (row) {
			['total', 'nkhoa', 'tiktok', 'kv1', 'kv2', 'kv3', 'unknown', 'consulting', 'unreachable', 'khong_hoc', 'online', 'spend'].forEach(function (key) {
				sum[key] += Number(row[key]) || 0;
			});
			body += '<tr' + (Number(row.total) > 0 ? ' class="is-hot"' : '') + '>'
				+ '<td>' + esc(row.label) + '</td>'
				+ '<td class="is-num">' + numCell(row.total) + '</td>'
				+ '<td class="is-num">' + numCell(row.nkhoa) + '</td>'
				+ '<td class="is-num">' + numCell(row.tiktok) + '</td>'
				+ '<td class="is-num">' + numCell(row.kv1) + '</td>'
				+ '<td class="is-num">' + numCell(row.kv2) + '</td>'
				+ '<td class="is-num">' + numCell(row.kv3) + '</td>'
				+ '<td class="is-num">' + numCell(row.unknown) + '</td>'
				+ '<td class="is-num">' + numCell(row.consulting) + '</td>'
				+ '<td class="is-num">' + numCell(row.unreachable) + '</td>'
				+ '<td class="is-num">' + numCell(row.khong_hoc) + '</td>'
				+ '<td class="is-num">' + numCell(row.online) + '</td>'
				+ '<td class="is-num"><input class="mk-sheet-spend" type="text" inputmode="numeric" data-mk-spend-date="'
				+ esc(row.date) + '" data-mk-spend-lane="' + esc(laneKey || 'day') + '" value="' + esc(String(Math.round(Number(row.spend) || 0))) + '" /></td>'
				+ '<td class="is-num">' + moneyCell(row.cost_data) + '</td>'
				+ '</tr>';
		});
		if (days.length) {
			body += '<tr class="is-total"><td>Tổng</td>'
				+ '<td class="is-num">' + numCell(sum.total) + '</td>'
				+ '<td class="is-num">' + numCell(sum.nkhoa) + '</td>'
				+ '<td class="is-num">' + numCell(sum.tiktok) + '</td>'
				+ '<td class="is-num">' + numCell(sum.kv1) + '</td>'
				+ '<td class="is-num">' + numCell(sum.kv2) + '</td>'
				+ '<td class="is-num">' + numCell(sum.kv3) + '</td>'
				+ '<td class="is-num">' + numCell(sum.unknown) + '</td>'
				+ '<td class="is-num">' + numCell(sum.consulting) + '</td>'
				+ '<td class="is-num">' + numCell(sum.unreachable) + '</td>'
				+ '<td class="is-num">' + numCell(sum.khong_hoc) + '</td>'
				+ '<td class="is-num">' + numCell(sum.online) + '</td>'
				+ '<td class="is-num">' + moneyCell(sum.spend) + '</td>'
				+ '<td class="is-num">' + (sum.total > 0 ? moneyCell(sum.spend / sum.total) : '—') + '</td></tr>';
		}
		return html + sheetTable([
			'Ngày', 'Tổng data', 'N.Khoa', 'TikTok', 'KV1', 'KV2', 'KV3', 'Không rõ',
			'Đang tư vấn / hẹn / KNM', 'Liên hệ không được', 'Không học', 'Lớp online',
			'Tiền quảng cáo', 'Chi phí / data'
		], body);
	}

	function classHtml(rows) {
		var html = '<h3 class="mk-admin-kpi-subtitle">Funnel theo ngày học</h3>';
		var body = '';
		if (!rows.length) {
			body = '<tr><td colspan="22" class="mk-sheet-empty">Chưa có ngày học trong CRM.</td></tr>';
		}
		rows.forEach(function (row) {
			body += '<tr><td>' + esc(row.month) + '</td><td>' + esc(row.weekday) + '</td><td>' + esc(row.date) + '</td>'
				+ '<td class="is-num">' + numCell(row.total) + '</td>'
				+ '<td class="is-num">' + numCell(row.appointments) + '</td>'
				+ '<td class="is-num">' + numCell(row.reschedule) + '</td>'
				+ '<td class="is-num">' + numCell(row.khong_hoc) + '</td>'
				+ '<td class="is-num">' + numCell(row.confirmed) + '</td>'
				+ '<td class="is-num">' + numCell(row.show) + '</td>'
				+ '<td class="is-num">' + fmtPct(row.pct_potential) + '</td>'
				+ '<td class="is-num">' + fmtPct(row.pct_show) + '</td>'
				+ '<td class="is-num">' + fmtPct(row.pct_confirm) + '</td>'
				+ '<td class="is-num">' + fmtPct(row.pct_actual) + '</td>'
				+ '<td class="is-num">' + numCell(row.pcth) + '</td>'
				+ '<td class="is-num">' + numCell(row.pcth_mq) + '</td>'
				+ '<td class="is-num">' + numCell(row.mq) + '</td>'
				+ '<td class="is-num">' + fmtPct(row.pct_close) + '</td>'
				+ '<td class="is-num">' + numCell(row.knm) + '</td>'
				+ '<td class="is-num">' + numCell(row.potential) + '</td>'
				+ '<td class="is-num">' + numCell(row.unsure) + '</td>'
				+ '<td class="is-num">' + numCell(row.invite) + '</td>'
				+ '<td class="is-num">' + numCell(row.stop) + '</td>'
				+ '<td class="is-num">' + numCell(row.franchise) + '</td>'
				+ '<td class="is-num">' + numCell(row.material) + '</td></tr>';
		});
		return html + sheetTable([
			'Tháng', 'Thứ', 'Ngày học', 'Tổng data', 'Số hẹn', 'Dời lịch', 'Không học', 'Xác nhận', 'Thực tế',
			'% tiềm năng', '% tham gia/hẹn', '% xác nhận/hẹn', '% thực/xác nhận', 'PCTH', 'PCTH+MQ', 'MQ', 'Tỷ lệ chốt',
			'KNM', 'Tiềm năng', 'Phân vân', 'Mời lại', 'Ngừng', 'Nhượng quyền', 'Nguyên liệu'
		], body);
	}

	function perf990Html(block) {
		var weeks = block.weeks || [];
		var sum = block.summary || {};
		var html = '<h3 class="mk-admin-kpi-subtitle">Lớp học 990K</h3>';
		var body = '';
		weeks.forEach(function (row) {
			body += '<tr><td>' + esc(row.label) + '</td><td>' + esc(row.range) + '</td>'
				+ '<td class="is-num">' + moneyCell(row.budget) + '</td>'
				+ '<td class="is-num">' + numCell(row.data) + '</td>'
				+ '<td class="is-num">' + moneyCell(row.cost_data) + '</td>'
				+ '<td class="is-num">' + numCell(row.qualified) + '</td>'
				+ '<td class="is-num">' + moneyCell(row.cost_qualified) + '</td>'
				+ '<td class="is-num">' + numCell(row.paid) + '</td>'
				+ '<td class="is-num">' + fmtPct(row.paid_rate) + '</td>'
				+ '<td class="is-num">' + numCell(row.kv1) + '</td>'
				+ '<td class="is-num">' + numCell(row.kv2) + '</td>'
				+ '<td class="is-num">' + numCell(row.kv3) + '</td>'
				+ '<td class="is-num">' + numCell(row.unknown) + '</td></tr>';
		});
		body += '<tr class="is-total"><td>Tổng ngân sách QC (đã VAT)</td><td></td>'
			+ '<td class="is-num">' + moneyCell(sum.budget) + '</td>'
			+ '<td class="is-num">' + numCell(sum.data) + '</td>'
			+ '<td class="is-num">' + moneyCell(sum.cost_data) + '</td>'
			+ '<td class="is-num">' + numCell(sum.qualified) + '</td>'
			+ '<td class="is-num">' + moneyCell(sum.cost_qualified) + '</td>'
			+ '<td class="is-num">' + numCell(sum.paid) + '</td>'
			+ '<td class="is-num">' + fmtPct(sum.paid_rate) + '</td>'
			+ '<td colspan="4"></td></tr>';
		html += sheetTable([
			'Tuần', 'Khoảng ngày', 'Ngân sách', 'Tổng data', 'Chi phí / data', 'Lead chuẩn', 'Chi phí / lead chuẩn',
			'Đã CK', 'Tỷ lệ / lead chuẩn', 'KV1', 'KV2', 'KV3', 'Không rõ'
		], body);
		html += '<p class="mk-sheet-note">Mục tiêu chi phí mỗi lead chuẩn: dưới ' + moneyCell(sum.target_qualified)
			+ '. Thực tế: ' + moneyCell(sum.cost_qualified)
			+ '. Chi phí mỗi lead mua khóa: ' + moneyCell(sum.cost_per_paid)
			+ '. Doanh thu ước tính (đã CK × 990.000): ' + moneyCell(sum.revenue) + '.</p>';
		return html;
	}

	function perfFreeHtml(block) {
		var weeks = block.weeks || [];
		var sum = block.summary || {};
		var html = '<h3 class="mk-admin-kpi-subtitle">Lớp học miễn phí</h3>';
		var body = '';
		if (!weeks.length) {
			body = '<tr><td colspan="5" class="mk-sheet-empty">Chưa có tuần lớp miễn phí.</td></tr>';
		}
		weeks.forEach(function (row) {
			body += '<tr><td>' + esc(row.label) + '</td><td>' + esc(row.date) + '</td>'
				+ '<td class="is-num">' + numCell(row.appointments) + '</td>'
				+ '<td class="is-num">' + numCell(row.show) + '</td>'
				+ '<td class="is-num">' + numCell(row.close) + '</td></tr>';
		});
		html += sheetTable(['Tuần', 'Ngày học', 'Số hẹn', 'Tham gia thực tế', 'PCTH / MQ'], body);
		html += '<p class="mk-sheet-note">Ngân sách là cùng số tiền quảng cáo đã nhập theo ngày, đã cộng VAT: ' + moneyCell(sum.budget)
			+ '. Chi phí mỗi lead chuẩn: ' + moneyCell(sum.cost_qualified)
			+ ' (mục tiêu dưới ' + moneyCell(sum.target_qualified) + ').'
			+ ' Chi phí mỗi khách tới lớp: ' + moneyCell(sum.cost_show)
			+ '. Mục tiêu chi phí khách tới lớp: ' + moneyCell(sum.target_show) + '.</p>';
		return html;
	}

	function statusHtml(status) {
		var dates = status.dates || [];
		var rows = status.rows || [];
		if (!dates.length || !rows.length) return '';
		var html = '<h3 class="mk-admin-kpi-subtitle">Tình trạng theo ngày học</h3>';
		var headers = ['Tình trạng'].concat(dates);
		var body = '';
		rows.forEach(function (row) {
			body += '<tr><td>' + esc(row.label) + '</td>';
			(row.cells || []).forEach(function (cell) {
				body += '<td class="is-num">' + numCell(cell) + '</td>';
			});
			body += '</tr>';
		});
		return html + sheetTable(headers, body);
	}

	function csrfToken() {
		if (typeof csrfMagicToken !== 'undefined') return csrfMagicToken;
		var node = document.querySelector('input[name="__vtrftk"]');
		return node ? node.value : '';
	}

	function bindSheet(box) {
		var root = box.querySelector('.mk-mkt') || box.querySelector('.mk-sheet-report');
		if (!root || root.__mkBound) return;
		root.__mkBound = true;
		root.addEventListener('click', function (e) {
			var groupBtn = e.target.closest ? e.target.closest('[data-mk-mkt-group]') : null;
			if (groupBtn) {
				box.__mkMktGroup = groupBtn.getAttribute('data-mk-mkt-group') || 'class';
				if (box.__mkMktGroup === 'franchise') box.__mkMktLane = 'franchise';
				else if (!box.__mkMktLane || box.__mkMktLane === 'franchise') box.__mkMktLane = 'online';
				renderRole(box);
				return;
			}
			var laneBtn = e.target.closest ? e.target.closest('[data-mk-mkt-lane]') : null;
			if (laneBtn) {
				box.__mkMktGroup = 'class';
				box.__mkMktLane = laneBtn.getAttribute('data-mk-mkt-lane') || 'online';
				renderRole(box);
				return;
			}
			var btn = e.target.closest ? e.target.closest('[data-mk-sheet-month]') : null;
			if (!btn) return;
			box.__mkMonth = btn.getAttribute('data-mk-sheet-month');
			renderRole(box);
		});
		root.addEventListener('change', function (e) {
			var input = e.target.closest ? e.target.closest('.mk-sheet-spend') : null;
			if (!input) return;
			saveSpend(box, input);
		});
	}

	function saveSpend(box, input) {
		var date = input.getAttribute('data-mk-spend-date');
		if (!date) return;
		input.disabled = true;
		$.ajax({
			url: 'index.php',
			type: 'POST',
			dataType: 'json',
			data: {
				module: 'Home',
				action: 'AdminKpiApi',
				mode: 'save_ad_spend',
				spend_date: date,
				spend_lane: input.getAttribute('data-mk-spend-lane') || 'day',
				amount: input.value,
				report_period: box.__mkPeriod || 'this_month',
				__vtrftk: csrfToken()
			}
		}).done(function (res) {
			if (res && res.result && typeof res.result === 'object') res = res.result;
			if (!res || res.success === false || !res.sheet) {
				input.disabled = false;
				return;
			}
			if (box.__mkBoards && box.__mkBoards.marketing) {
				box.__mkBoards.marketing.sheet = res.sheet;
			}
			renderRole(box);
		}).fail(function () {
			input.disabled = false;
		});
	}

	function fail(message) {
		var box = document.getElementById('mkRoleReportsBody');
		if (!box) return;
		box.innerHTML = '<div class="mk-admin-kpi-detail-error">' + esc(message || 'Không tải được báo cáo theo vai.') + '</div>';
	}

	function load(period) {
		var box = document.getElementById('mkRoleReportsBody');
		if (!box) return;
		if (period) box.__mkPeriod = period;
		$.ajax({
			url: 'index.php',
			type: 'GET',
			dataType: 'json',
			cache: false,
			data: {
				module: 'Home',
				action: 'AdminKpiApi',
				mode: 'role_boards',
				board: box.__mkRole || '',
				report_period: box.__mkPeriod || 'this_month'
			}
		}).done(function (res) {
			if (res && res.result && typeof res.result === 'object') {
				res = res.result;
			}
			if (!res || res.success === false) {
				var message = 'Không tải được báo cáo theo vai.';
				if (res && res.error) {
					message = typeof res.error === 'string' ? res.error : (res.error.message || message);
				}
				fail(message);
				return;
			}
			paint(res.boards || {});
		}).fail(function () {
			fail('Không tải được báo cáo theo vai.');
		});
	}

	$(load);
})(jQuery);
