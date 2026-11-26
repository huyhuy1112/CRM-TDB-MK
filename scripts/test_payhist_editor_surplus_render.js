/*+***********************************************************************************
 * Test render: cột "Người nhập" (chip avatar) + chip "Chuyển dư" (tiền khách dư)
 * cho Lịch sử chi trả ở Contacts + Accounts Detail.
 *
 *   node scripts/test_payhist_editor_surplus_render.js
 *
 * Không cần jsdom: dựng sandbox tối thiểu để eval các hàm thuần trong source.
 *************************************************************************************/
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.join(__dirname, '..');
let failures = 0;
let total = 0;
function check(cond, msg) {
	total++;
	console.log((cond ? 'OK   - ' : 'FAIL - ') + msg);
	if (!cond) failures++;
}

/* -------------------------------------------------------------------------
 * Sandbox tối thiểu: document.createElement dùng để escape HTML.
 * ---------------------------------------------------------------------- */
function makeSandbox() {
	const doc = {
		createElement: function () {
			return {
				_text: '',
				set textContent(v) { this._text = v == null ? '' : String(v); },
				get textContent() { return this._text; },
				get innerHTML() {
					return String(this._text)
						.replace(/&/g, '&amp;')
						.replace(/</g, '&lt;')
						.replace(/>/g, '&gt;');
				},
			};
		},
		getElementById: () => null,
		querySelector: () => null,
		addEventListener: () => {},
	};
	const sandbox = {
		document: doc,
		window: { setTimeout: () => {} },
		console,
		Intl,
	};
	sandbox.window.document = doc;
	return vm.createContext(sandbox);
}

/** Hàm esc() giống hệt bản trong source (escape HTML). */
function makeEsc(doc) {
	return function esc(s) {
		const d = doc.createElement('div');
		d.textContent = s == null ? '' : String(s);
		return d.innerHTML;
	};
}

/**
 * Trích 1 hàm (function name(...) { ... }) từ source và eval trong sandbox.
 */
function extractFunction(src, name, sandbox) {
	const start = src.indexOf('function ' + name + '(');
	if (start === -1) return null;
	let depth = 0;
	let i = src.indexOf('{', start);
	const bodyStart = i;
	for (; i < src.length; i++) {
		if (src[i] === '{') depth++;
		else if (src[i] === '}') {
			depth--;
			if (depth === 0) {
				const code = src.slice(start, i + 1);
				try {
					return vm.runInContext('(' + code + ')', sandbox);
				} catch (e) {
					console.log('  (khong eval duoc ' + name + ': ' + e.message + ')');
					return null;
				}
			}
		}
	}
	return null;
}

/* -------------------------------------------------------------------------
 * Test cho từng module (Contacts / Accounts)
 * ---------------------------------------------------------------------- */
const targets = [
	{
		name: 'Contacts',
		js: 'layouts/v7/modules/Contacts/resources/ContactDetailFinance.js',
		css: 'layouts/v7/modules/Contacts/resources/ContactsDetail.css',
		prefix: 'mk-contact',
		ns: 'MkContactFinance',
	},
	{
		name: 'Accounts',
		js: 'layouts/v7/modules/Accounts/resources/AccountDetailFinance.js',
		css: 'layouts/v7/modules/Accounts/resources/AccountsDetailLanes.css',
		prefix: 'mk-acc',
		ns: 'MkAccFinance',
	},
];

targets.forEach(function (t) {
	console.log('\n=== ' + t.name + ' ===');
	const src = fs.readFileSync(path.join(root, t.js), 'utf8');
	const css = fs.readFileSync(path.join(root, t.css), 'utf8');
	const P = t.prefix;
	const sandbox = makeSandbox();
	sandbox.esc = makeEsc(sandbox.document);

	/* ---- editorHtml ---- */
	const editorHtml = extractFunction(src, 'editorHtml', sandbox);
	check(!!editorHtml, 'Tìm thấy hàm editorHtml');
	if (editorHtml) {
		const html = editorHtml({
			editor: 'Nguyễn Văn A',
			editor_initial: 'N',
			editor_title: 'Người nhập: Nguyễn Văn A',
		});
		check(html.indexOf(P + '-payhist-editor') !== -1, 'editorHtml sinh wrapper chip');
		check(html.indexOf(P + '-payhist-editor__avatar') !== -1, 'editorHtml có avatar tròn');
		check(html.indexOf('>N<') !== -1, 'editorHtml hiện chữ cái đầu trong avatar');
		check(html.indexOf('Nguyễn Văn A') !== -1, 'editorHtml hiện tên đầy đủ');
		check(html.indexOf('title="Người nhập: Nguyễn Văn A"') !== -1, 'editorHtml có tooltip');
		check(html.indexOf('is-unknown') === -1, 'editorHtml (có tên) không dùng class is-unknown');

		/* Dữ liệu cũ: không rõ người nhập */
		const htmlUnknown = editorHtml({ editor: '—', editor_initial: '?', editor_title: 'Không rõ người nhập' });
		check(htmlUnknown.indexOf('is-unknown') !== -1, 'editorHtml (không rõ) dùng class is-unknown');
		check(htmlUnknown.indexOf('is-empty') !== -1, 'editorHtml (không rõ) avatar xám is-empty');
		check(htmlUnknown.indexOf('—') !== -1, 'editorHtml (không rõ) hiện "—"');

		/* Rỗng/null → không vỡ */
		const htmlEmpty = editorHtml(null);
		check(typeof htmlEmpty === 'string' && htmlEmpty.length > 0, 'editorHtml(null) trả về chuỗi hợp lệ');
		const htmlNoInitial = editorHtml({ editor: 'Trần B', editor_initial: '' });
		check(htmlNoInitial.indexOf('>T<') !== -1, 'editorHtml tự lấy chữ cái đầu khi thiếu initial');

		/* Escape HTML — chống XSS */
		const htmlXss = editorHtml({ editor: '<img src=x onerror=alert(1)>', editor_initial: '<', editor_title: '"x"' });
		check(htmlXss.indexOf('<img') === -1, 'editorHtml escape tên chứa HTML');
		check(htmlXss.indexOf('&lt;img') !== -1, 'editorHtml mã hoá < thành &lt;');
	}

	/* ---- surplusChipHtml ---- */
	const surplusChipHtml = extractFunction(src, 'surplusChipHtml', sandbox);
	check(!!surplusChipHtml, 'Tìm thấy hàm surplusChipHtml');
	if (surplusChipHtml) {
		const chip = surplusChipHtml({ is_surplus: 1 });
		check(chip.indexOf(P + '-payhist-table__surplus') !== -1, 'surplusChipHtml sinh chip Chuyển dư');
		check(chip.indexOf('Chuyển dư') !== -1, 'surplusChipHtml có nhãn "Chuyển dư"');
		check(surplusChipHtml({ is_surplus: 0 }) === '', 'surplusChipHtml rỗng với dòng thường');
		check(surplusChipHtml(null) === '', 'surplusChipHtml rỗng với null');
	}

	/* ---- surplusMetaHtml ---- */
	const surplusMetaHtml = extractFunction(src, 'surplusMetaHtml', sandbox);
	check(!!surplusMetaHtml, 'Tìm thấy hàm surplusMetaHtml');
	if (surplusMetaHtml) {
		const meta = surplusMetaHtml('300.000 ₫');
		check(meta.indexOf('Tiền khách chuyển dư') !== -1, 'surplusMetaHtml có nhãn "Tiền khách chuyển dư"');
		check(meta.indexOf('300.000 ₫') !== -1, 'surplusMetaHtml hiện số tiền dư');
		check(meta.indexOf('is-surplus') !== -1, 'surplusMetaHtml gắn class is-surplus');
		check(surplusMetaHtml('0') === '', 'surplusMetaHtml rỗng khi dư = 0');
		check(surplusMetaHtml('') === '', 'surplusMetaHtml rỗng khi không có giá trị');
		check(surplusMetaHtml(null) === '', 'surplusMetaHtml rỗng khi null');
	}

	/* ---- Bảng lịch sử: 6 cột ---- */
	check(src.indexOf(P + '-payhist-table__col-editor') !== -1, 'Có colgroup cột Người nhập');
	check(src.indexOf(P + '-payhist-table__editor">Người nhập<') !== -1, 'Header cột "Người nhập"');
	check(src.indexOf(P + '-payhist-table__editor">') !== -1, 'Ô dữ liệu cột Người nhập');
	check(src.indexOf('editorHtml(p)') !== -1, 'Modal render editorHtml(p) cho từng dòng');
	check(src.indexOf('surplusChipHtml(p)') !== -1, 'Modal render chip Chuyển dư cho từng dòng');
	check(src.indexOf('surplusMetaHtml(order.surplus_display)') !== -1, 'Modal meta hiện tiền khách chuyển dư');
	check(src.indexOf('is-surplus') !== -1, 'Dòng chuyển dư có class is-surplus');

	/* Expose helper cho test */
	check(src.indexOf('.' + t.ns + '.editorHtml = editorHtml') !== -1, 'Expose editorHtml ra window');
	check(src.indexOf('.' + t.ns + '.surplusChipHtml = surplusChipHtml') !== -1, 'Expose surplusChipHtml ra window');
	check(src.indexOf('.' + t.ns + '.surplusMetaHtml = surplusMetaHtml') !== -1, 'Expose surplusMetaHtml ra window');

	/* ---- CSS ---- */
	check(css.indexOf('.' + P + '-payhist-editor__avatar') !== -1, 'CSS có style avatar chip người nhập');
	check(css.indexOf('border-radius: 50%') !== -1, 'Avatar bo tròn');
	check(css.indexOf('.' + P + '-payhist-table__surplus') !== -1, 'CSS có style chip Chuyển dư');
	check(css.indexOf('.' + P + '-payhist-editor__name') !== -1, 'CSS có style tên người nhập');
	check(css.indexOf(P + '-payhist-table__col-editor') !== -1, 'CSS có định nghĩa cột Người nhập');
	check(css.indexOf('tr.is-surplus td') !== -1, 'CSS tô nền dòng chuyển dư');
	check(css.indexOf('summary__tile.is-surplus') !== -1, 'CSS có tile "Tiền khách chuyển dư" trong summary');
});

/* -------------------------------------------------------------------------
 * Tổng 6 cột trong bảng lịch sử (đọc thẳng source)
 * ---------------------------------------------------------------------- */
console.log('\n=== Tổng số cột bảng lịch sử chi trả ===');
[
	['Contacts', 'layouts/v7/modules/Contacts/resources/ContactDetailFinance.js', 'mk-contact'],
	['Accounts', 'layouts/v7/modules/Accounts/resources/AccountDetailFinance.js', 'mk-acc'],
].forEach(function (row) {
	const src = fs.readFileSync(path.join(root, row[1]), 'utf8');
	const P = row[2];
	['seq', 'when', 'editor', 'method', 'amount', 'remaining'].forEach(function (c) {
		check(src.indexOf(P + '-payhist-table__col-' + c) !== -1, row[0] + ': có cột ' + c);
	});
	check(src.indexOf('Tiền khách chuyển dư') !== -1, row[0] + ': có nhãn "Tiền khách chuyển dư"');
});

console.log('');
if (failures > 0) {
	console.error('CÓ ' + failures + '/' + total + ' LỖI');
	process.exit(1);
}
console.log('Tất cả ' + total + ' test render (Người nhập + Chuyển dư) đã pass.');
