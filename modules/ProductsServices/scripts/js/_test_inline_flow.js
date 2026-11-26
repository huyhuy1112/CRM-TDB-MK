/* Test tích hợp: trang list hàng hoá thật (từ HTTP) + MkSalesPosInline.js
   - Kiểm tra drawer:false → dropdown nội tuyến dưới dòng
   - Kiểm tra tab switch trên panel render từ HTTP thật
*/
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const ROOT = '/Users/dangquochuy/Backup';
const listHtml = fs.readFileSync('/tmp/mkjsdom/ps_list.html', 'utf8');
const inlineHtml = fs.readFileSync('/tmp/mkjsdom/ps_inline.html', 'utf8');
const jsCode = fs.readFileSync(path.join(ROOT, 'layouts/v7/modules/Vtiger/resources/MkSalesPosInline.js'), 'utf8');
const jquerySrc = fs.readFileSync(require.resolve('jquery/dist/jquery.js'), 'utf8');

let fail = 0;
function check(label, cond, extra = '') {
  if (cond) { console.log('  [PASS] ' + label); }
  else { fail++; console.log('  [FAIL] ' + label + (extra ? ' -> ' + extra : '')); }
}

const dom = new JSDOM(listHtml, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost:8080/index.php?module=ProductsServices&view=List&app=INVENTORY' });
const { window } = dom;
global.window = window;
global.document = window.document;
global.navigator = window.navigator;
window.eval(jquerySrc);
const $ = window.jQuery;
global.$ = global.jQuery = $;

window.app = { helper: { showErrorNotification: () => {}, showSuccessNotification: () => {}, showAlertNotification: () => {} }, request: { post: () => $.Deferred().resolve(null, {}).promise() } };
window.vtUtils = { applyFieldElementsView: () => {} };
window.__mkSalesPosInlineConfig = {
  module: 'ProductsServices',
  drawer: false,
  enabledSelector: '[data-mk-ps-list]',
  tableSelector: '#listViewContent #listview-table',
  rowSelector: 'tr.listViewEntries'
};

console.log('-- 1) Cấu trúc trang list --');
const $table = $('#listViewContent #listview-table');
check('Có bảng list', $table.length === 1);
const $rows = $table.find('tbody tr.listViewEntries');
check('Có dòng hàng hoá', $rows.length > 0, 'rows=' + $rows.length);
const colCount = $table.find('thead tr:first th').length;
check('Có header cột', colCount > 0, 'th=' + colCount);
console.log('    (số cột = ' + colCount + ')');

console.log('\n-- 2) Nạp MkSalesPosInline.js --');
try {
  window.eval(jsCode);
  check('Script nạp được', true);
} catch (e) {
  check('Script nạp được', false, e.message);
  process.exit(1);
}
check('usesDrawer() === false', window.MkSalesPosInline.usesDrawer() === false);

console.log('\n-- 3) Mở dropdown inline (dưới dòng) --');
const origAjax = window.jQuery.ajax;
window.jQuery.ajax = function (opts) {
  const d = window.jQuery.Deferred();
  setTimeout(() => d.resolve(inlineHtml), 0);
  return d.promise();
};

const $firstRow = $rows.first();
const recId = String($firstRow.attr('data-id') || $firstRow.data('id') || '');
check('Dòng đầu có record id', /^\d+$/.test(recId), 'id=' + recId);

window.MkSalesPosInline.toggle(recId, $firstRow);
setTimeout(() => {
  const $detailRows = $table.find('tr.mk-so-inline-detail-row');
  check('Sinh detail row dưới dòng', $detailRows.length === 1, 'n=' + $detailRows.length);
  if (!$detailRows.length) { finish(); return; }
  check('Detail row nằm ngay sau dòng đã bấm', $detailRows.prev()[0] === $firstRow[0]);
  const $td = $detailRows.find('td');
  check('colspan = số cột của bảng', String($td.attr('colspan')) === String(colCount), 'colspan=' + $td.attr('colspan') + ' cols=' + colCount);
  check('Dòng được đánh dấu expanded', $firstRow.hasClass('mk-so-row-expanded'));

  const $panel = $detailRows.find('.mk-so-inline-detail');
  check('Có panel chi tiết', $panel.length === 1);
  const $tabs = $panel.find('[data-mk-tab]');
  const $panels = $panel.find('[data-mk-panel]');
  check('Có 3 tab', $tabs.length === 3, 'n=' + $tabs.length);
  check('Có 3 panel', $panels.length === 3, 'n=' + $panels.length);

  function vis(key) {
    const el = $panel.find('[data-mk-panel="' + key + '"]')[0];
    return !!el && el.style.display !== 'none';
  }
  function active() { return $panel.find('[data-mk-tab].is-active').attr('data-mk-tab'); }

  check('Mặc định: tab general', active() === 'general', 'got=' + active());
  check('Mặc định: general hiện', vis('general'));
  check('Mặc định: stockcard ẩn', !vis('stockcard'));
  check('Mặc định: stockbywh ẩn', !vis('stockbywh'));

  $tabs.filter('[data-mk-tab="stockcard"]').trigger('click');
  check('Bấm "Thẻ kho" → active', active() === 'stockcard', 'got=' + active());
  check('  stockcard hiện', vis('stockcard'));
  check('  general ẩn', !vis('general'));
  check('  stockbywh ẩn', !vis('stockbywh'));

  $tabs.filter('[data-mk-tab="stockbywh"]').trigger('click');
  check('Bấm "Tồn kho" → active', active() === 'stockbywh', 'got=' + active());
  check('  stockbywh hiện', vis('stockbywh'));
  check('  stockcard ẩn', !vis('stockcard'));

  const $sc = $panel.find('[data-mk-panel="stockcard"]');
  check('Bảng thẻ kho có 6 cột tiêu đề', $sc.find('thead th').length === 6, 'th=' + $sc.find('thead th').length);
  check('Bảng thẻ kho có dòng dữ liệu', $sc.find('tbody tr').length > 0, 'rows=' + $sc.find('tbody tr').length);
  const $sw = $panel.find('[data-mk-panel="stockbywh"]');
  check('Bảng tồn kho có 4 cột tiêu đề', $sw.find('thead th').length === 4, 'th=' + $sw.find('thead th').length);
  check('Bảng tồn kho có dòng dữ liệu', $sw.find('tbody tr').length > 0);

  const $actions = $panel.find('.mk-so-inline-detail__actions');
  check('Action bar tồn tại', $actions.length === 1);
  check('Action bar nằm ngoài panel', $actions.closest('[data-mk-panel]').length === 0);

  console.log('\n-- 4) Đóng dropdown --');
  window.MkSalesPosInline.collapse($table);
  check('Đóng xong: không còn detail row', $table.find('tr.mk-so-inline-detail-row').length === 0);
  check('Bỏ class expanded', !$firstRow.hasClass('mk-so-row-expanded'));

  window.jQuery.ajax = origAjax;
  finish();
}, 300);

function finish() {
  console.log('\n=== ' + (fail === 0 ? 'ALL PASS' : 'FAILED: ' + fail) + ' ===');
  process.exit(fail === 0 ? 0 : 1);
}
