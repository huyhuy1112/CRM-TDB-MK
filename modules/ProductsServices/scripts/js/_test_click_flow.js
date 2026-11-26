/* Kiểm tra: click vào ô của dòng hàng hoá mở dropdown (không điều hướng),
   và click vào nút/checkbox không mở dropdown. */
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
global.window = window; global.document = window.document; global.navigator = window.navigator;
window.eval(jquerySrc);
const $ = window.jQuery; global.$ = global.jQuery = $;
window.app = { helper: { showErrorNotification: () => {}, showSuccessNotification: () => {}, showAlertNotification: () => {} }, request: { post: () => $.Deferred().resolve(null, {}).promise() } };
window.vtUtils = { applyFieldElementsView: () => {} };
window.__mkSalesPosInlineConfig = {
  module: 'ProductsServices', drawer: false,
  enabledSelector: '[data-mk-ps-list]',
  tableSelector: '#listViewContent #listview-table',
  rowSelector: 'tr.listViewEntries'
};
window.eval(jsCode);

const $table = $('#listViewContent #listview-table');
// AJAX giả lập
window.jQuery.ajax = function () { const d = window.jQuery.Deferred(); setTimeout(() => d.resolve(inlineHtml), 0); return d.promise(); };

// "Điều hướng" giả (giống handler List.js: click td → location.href)
let navigated = false;
$table.on('click', 'tbody tr.listViewEntries td:not(.listViewRecordActions):not(.mk-col-ps-star)', function (e) {
  if ($(e.target).closest('a,button,input,label,.mk-ps-check,.mk-ps-star').length) return;
  navigated = true;
});

// jQuery ready chạy async → đợi bind() của MkSalesPosInline
setTimeout(run, 120);

function run() {
const $row = $table.find('tbody tr.listViewEntries').first();
const $td = $row.find('td.listViewEntryValue').first();
check('Tìm thấy ô dữ liệu', $td.length === 1);

$td.get(0).dispatchEvent(new window.MouseEvent('click', { bubbles: true, cancelable: true, view: window }));
setTimeout(() => {
  check('Click ô → KHÔNG điều hướng (mở dropdown)', navigated === false, 'navigated=' + navigated);
  const opened = $table.find('tr.mk-so-inline-detail-row').length === 1;
  check('Click ô → mở dropdown inline', opened);

  // Đóng lại
  window.MkSalesPosInline.collapse($table);

  // Click vào checkbox cột thao tác → không mở dropdown
  const $chk = $row.find('td.listViewRecordActions input.listViewEntriesCheckBox').first();
  check('Tìm thấy checkbox', $chk.length === 1);
  $chk.trigger('click');
  setTimeout(() => {
    check('Click checkbox → không mở dropdown', $table.find('tr.mk-so-inline-detail-row').length === 0);

    // Click vào ô cột thao tác → không mở dropdown
    $row.find('td.listViewRecordActions').first().get(0).dispatchEvent(new window.MouseEvent('click', { bubbles: true, cancelable: true, view: window }));
    setTimeout(() => {
      check('Click ô thao tác → không mở dropdown', $table.find('tr.mk-so-inline-detail-row').length === 0);

      // Click vào ô dữ liệu lần 2 → mở dropdown
      $td.get(0).dispatchEvent(new window.MouseEvent('click', { bubbles: true, cancelable: true, view: window }));
      setTimeout(() => {
        check('Click ô lần 2 → mở dropdown', $table.find('tr.mk-so-inline-detail-row').length === 1);
        console.log('\n=== ' + (fail === 0 ? 'ALL PASS' : 'FAILED: ' + fail) + ' ===');
        process.exit(fail === 0 ? 0 : 1);
      }, 200);
    }, 100);
  }, 100);
}, 250);
}
