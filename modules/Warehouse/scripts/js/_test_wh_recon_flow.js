/* Test tích hợp DOM (jsdom) cho màn Kho:
 *  - Bảng tồn kho có 4 cột đối soát (Tồn đầu / Nhập / Xuất / Tồn cuối)
 *  - Modal "Đối soát" hiện lịch sử file import + nút "Xem" đổi đợt
 *
 * Fixture: /tmp/mkjsdom/wh_page.html (render thật từ WhDetail.tpl)
 *         /tmp/mkjsdom/wh_recon.json, wh_recon_batches.json (payload API thật)
 *
 * Chạy: node /tmp/mkjsdom/test_wh_recon_flow.js
 */
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const ROOT = '/Users/dangquochuy/Backup';
const FIX = '/tmp/mkjsdom';

const pageHtml = fs.readFileSync(path.join(FIX, 'wh_page.html'), 'utf8');
const whState = JSON.parse(fs.readFileSync(path.join(FIX, 'wh_state.json'), 'utf8'));
const reconAll = JSON.parse(fs.readFileSync(path.join(FIX, 'wh_recon.json'), 'utf8'));
const reconByBatch = JSON.parse(fs.readFileSync(path.join(FIX, 'wh_recon_batches.json'), 'utf8'));
const localStoreJs = fs.readFileSync(path.join(ROOT, 'layouts/v7/modules/Warehouse/resources/WarehouseLocalStore.js'), 'utf8');
const protoJs = fs.readFileSync(path.join(ROOT, 'layouts/v7/modules/Warehouse/resources/WarehouseWhDetailPrototype.js'), 'utf8');
const jquerySrc = fs.readFileSync(require.resolve('jquery/dist/jquery.js'), 'utf8');

let fail = 0;
function check(label, cond, extra = '') {
  if (cond) { console.log('  [PASS] ' + label); }
  else { fail++; console.log('  [FAIL] ' + label + (extra ? ' -> ' + extra : '')); }
}

const dom = new JSDOM(pageHtml, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost:8080/index.php?module=Warehouse&view=WhDetail&app=INVENTORY'
});
const { window } = dom;
global.window = window;
global.document = window.document;
global.navigator = window.navigator;
window.eval(jquerySrc);
const $ = window.jQuery;
global.$ = global.jQuery = $;

// State DB (render từ server) — jsdom chạy outside-only nên script inline không chạy.
window.MK_WH_DB_STATE = whState;
window.MK_WH_PRODUCT_CATALOG = [];

// ---- Giả lập API server (mode=stock_reconcile) -------------------------
const apiCalls = [];
window.app = {
  helper: {
    showErrorNotification: () => {},
    showSuccessNotification: () => {},
    showAlertNotification: () => {}
  },
  request: {
    post: function (opts) {
      const data = (opts && opts.data) || {};
      apiCalls.push(data);
      const d = $.Deferred();
      setTimeout(() => {
        if (data.mode === 'stock_reconcile') {
          const bid = String(data.batchId || 0);
          const payload = (bid !== '0' && reconByBatch[bid]) ? reconByBatch[bid] : reconAll;
          d.resolve(null, { success: true, result: payload });
        } else {
          d.resolve(null, { success: true, result: { success: true } });
        }
      }, 0);
      return d.promise();
    }
  }
};

console.log('-- 1) Nạp script kho --');
try {
  window.eval(localStoreJs);
  check('WarehouseLocalStore.js nạp được', !!window.MkWarehouseStore);
} catch (e) {
  check('WarehouseLocalStore.js nạp được', false, e.message);
  process.exit(1);
}
check('Store dùng chế độ DB', (window.MkWarehouseStore.hydrate(), window.MkWarehouseStore.useDb() === true));

try {
  window.eval(protoJs);
  check('WarehouseWhDetailPrototype.js nạp được', true);
} catch (e) {
  check('WarehouseWhDetailPrototype.js nạp được', false, e.message);
  process.exit(1);
}

setTimeout(() => {
  const $root = window.document.querySelector('#mkWhPrototypeRoot');
  check('Có #mkWhPrototypeRoot', !!$root);
  const whId = window.document.querySelector('#mkWhDetailRoot').getAttribute('data-wh-id');
  console.log('    (warehouse = ' + whId + ')');

  console.log('\n-- 2) Bảng tồn kho: Tồn đầu / Nhập / Xuất / Tồn cuối --');
  const $table = $('#mkWhProtoStockTbody').closest('table.mk-wh-stock-table');
  check('Có bảng tồn', $table.length === 1);
  const ths = $table.find('thead th');
  check('Bảng tồn có 12 cột', ths.length === 12, 'th=' + ths.length);
  const labels = ths.map((i, el) => el.textContent.trim()).get();
  console.log('    (' + labels.join(' | ') + ')');
  const need = ['Tồn đầu', 'Nhập', 'Xuất', 'Tồn cuối'];
  need.forEach((t) => {
    const idx = labels.indexOf(t);
    check('Có cột "' + t + '"', idx >= 0, 'labels=' + labels.join(','));
  });
  check('Không còn cột "Tồn" tách riêng', labels.indexOf('Tồn') < 0, labels.join(','));
  const idxBefore = labels.indexOf('Tồn đầu');
  const idxQty = labels.indexOf('Tồn cuối');
  check('Cột Tồn đầu nằm trước Tồn cuối', idxBefore >= 0 && idxBefore < idxQty, idxBefore + '/' + idxQty);
  check('Tồn cuối là cột cuối', idxQty === labels.length - 1, 'idx=' + idxQty);

  // Lọc ngày / khoảng thời gian
  check('Có ô lọc Từ ngày', !!window.document.querySelector('#mkWhProtoFilterDateFrom'));
  check('Có ô lọc Đến ngày', !!window.document.querySelector('#mkWhProtoFilterDateTo'));

  const rows = $('#mkWhProtoStockTbody tr');
  check('Bảng tồn có dòng dữ liệu', rows.length > 0, 'rows=' + rows.length);
  const firstRow = rows.first();
  const cellCount = firstRow.find('td').length;
  check('Dòng tồn có 12 ô', cellCount === 12, 'td=' + cellCount);
  check('Có ô .mk-wh-stock-col-recon-before', firstRow.find('.mk-wh-stock-col-recon-before').length === 1);
  check('Có ô .mk-wh-stock-col-recon-in', firstRow.find('.mk-wh-stock-col-recon-in').length === 1);
  check('Có ô .mk-wh-stock-col-recon-out', firstRow.find('.mk-wh-stock-col-recon-out').length === 1);
  check('Không còn ô .mk-wh-stock-col-recon-after', firstRow.find('.mk-wh-stock-col-recon-after').length === 0);
  check('Có ô .mk-wh-stock-col-qty (Tồn cuối)', firstRow.find('.mk-wh-stock-col-qty').length === 1);
  const beforeTxt = firstRow.find('.mk-wh-stock-col-recon-before').text().trim();
  const afterTxt = firstRow.find('.mk-wh-stock-col-qty').text().trim();
  console.log('    (dòng 1: tồn đầu=' + beforeTxt + ', tồn cuối=' + afterTxt + ')');
  check('Tồn đầu có số', beforeTxt !== '' && beforeTxt !== '—', beforeTxt);
  check('Tồn cuối có số', afterTxt !== '' && afterTxt !== '—', afterTxt);

  console.log('\n-- 3) Mở modal đối soát --');
  // Tab tồn kho phải active để nút Đối soát hiện.
  $('.mk-wh-proto-tab[data-tab="stock"]').trigger('click');
  const reconBtn = window.document.querySelector('#mkWhProtoReconcileBtn');
  check('Nút Đối soát tồn tại', !!reconBtn);
  check('Nút Đối soát không bị ẩn', !reconBtn.classList.contains('hide'));
  reconBtn.click();

  setTimeout(() => {
    const modal = window.document.querySelector('#mkWhReconModal');
    check('Modal mở', modal && modal.getAttribute('aria-hidden') === 'false', modal ? modal.getAttribute('aria-hidden') : 'null');

    const $hist = $('#mkWhReconHistory');
    check('Khối lịch sử có nội dung', $hist.html().trim().length > 0);
    const $hTable = $hist.find('table.mk-wh-recon__history-table');
    check('Có bảng lịch sử', $hTable.length === 1);
    const hThs = $hTable.find('thead th');
    check('Bảng lịch sử có 7 cột', hThs.length === 7, 'th=' + hThs.length);
    const hLabels = hThs.map((i, el) => el.textContent.trim()).get();
    console.log('    (' + hLabels.join(' | ') + ')');
    ['Tên file', 'Thời gian', 'Người import', 'Số mã', 'Tồn đầu', 'Tồn cuối'].forEach((t) => {
      check('Lịch sử có cột "' + t + '"', hLabels.indexOf(t) >= 0, hLabels.join(','));
    });
    const hRows = $hTable.find('tbody tr');
    check('Lịch sử có 2 đợt import', hRows.length === 2, 'rows=' + hRows.length);
    const firstFile = hRows.first().find('.mk-wh-recon__history-file').text().trim();
    console.log('    (đợt mới nhất: ' + firstFile + ')');
    check('Tên file hiển thị', firstFile.length > 0 && firstFile !== '(không rõ tên file)', firstFile);
    const userCell = hRows.first().find('.mk-wh-recon__history-user').text().trim();
    check('Có người import', userCell.length > 0 && userCell !== '—', userCell);
    const btn = hRows.first().find('[data-mk-recon-batch]');
    check('Có nút thao tác (data-mk-recon-batch)', btn.length === 1);
    // Đợt mới nhất là đợt đang xem → nút ghi "Đang xem" & bị disable.
    check('Đợt đang xem ghi "Đang xem"', btn.text().trim() === 'Đang xem', btn.text().trim());
    const otherBtn = hRows.eq(1).find('[data-mk-recon-batch]');
    check('Đợt khác ghi "Xem"', otherBtn.text().trim() === 'Xem', otherBtn.text().trim());

    console.log('\n-- 4) Bảng đối soát (nội dung modal) --');
    const $body = $('#mkWhReconBody');
    check('Có bảng đối soát', $body.find('table.mk-wh-recon__table').length === 1);
    const rThs = $body.find('table.mk-wh-recon__table thead th');
    check('Bảng đối soát có 6 cột', rThs.length === 6, 'th=' + rThs.length);
    const rRows = $body.find('table.mk-wh-recon__table tbody tr');
    check('Bảng đối soát có 2 dòng SKU', rRows.length === 2, 'rows=' + rRows.length);
    const $kpis = $('#mkWhReconKpis .mk-wh-recon__kpi');
    check('Có 4 thẻ KPI', $kpis.length === 4, 'n=' + $kpis.length);
    const kpiLabels = $kpis.map((i, el) => el.querySelector('.mk-wh-recon__kpi__label').textContent.trim()).get();
    console.log('    (KPI: ' + kpiLabels.join(' | ') + ')');
    check('KPI đủ 4 mục', kpiLabels.join('|') === 'Tồn đầu|Số lượng nhập|Số lượng xuất|Tồn cuối', kpiLabels.join('|'));
    const metaTxt = $('#mkWhReconMeta').text().trim();
    check('Meta hiện đợt import', metaTxt.indexOf('Đợt import') === 0, metaTxt);

    console.log('\n-- 5) Bấm "Xem" ở đợt cũ → đổi đợt đối soát --');
    const beforeCalls = apiCalls.length;
    const secondBtn = hRows.eq(1).find('[data-mk-recon-batch]');
    check('Đợt cũ có nút Xem', secondBtn.length === 1);
    const oldBatchId = secondBtn.attr('data-mk-recon-batch');
    secondBtn.trigger('click');

    setTimeout(() => {
      const reconcileCalls = apiCalls.filter((c) => c.mode === 'stock_reconcile');
      check('Có gọi API stock_reconcile', reconcileCalls.length >= 2, 'calls=' + reconcileCalls.length);
      const lastCall = reconcileCalls[reconcileCalls.length - 1];
      check('API nhận đúng batchId của đợt cũ', String(lastCall.batchId) === String(oldBatchId),
        'batchId=' + lastCall.batchId + ' expected=' + oldBatchId);
      check('Select đợt import đã đổi theo', $('#mkWhReconBatch').val() === String(oldBatchId),
        'select=' + $('#mkWhReconBatch').val());

      const $hRows2 = $('#mkWhReconHistory table.mk-wh-recon__history-table tbody tr');
      check('Lịch sử vẫn có 2 dòng', $hRows2.length === 2, 'rows=' + $hRows2.length);
      const activeRow = $hRows2.filter('.is-active');
      check('Có đúng 1 dòng đang xem', activeRow.length === 1, 'n=' + activeRow.length);
      check('Dòng đang xem là đợt vừa bấm', activeRow.find('[data-mk-recon-batch]').attr('data-mk-recon-batch') === String(oldBatchId));
      const activeBtnTxt = activeRow.find('[data-mk-recon-batch]').text().trim();
      check('Nút của đợt đang xem ghi "Đang xem"', activeBtnTxt === 'Đang xem', activeBtnTxt);
      check('Nút đang xem bị disable', activeRow.find('[data-mk-recon-batch]').attr('disabled') !== undefined);

      const meta2 = $('#mkWhReconMeta').text().trim();
      console.log('    (meta sau khi đổi đợt: ' + meta2 + ')');
      check('Meta đổi theo đợt', meta2 !== metaTxt);

      console.log('\n-- 6) Đóng modal --');
      window.document.querySelector('[data-mk-recon-close="1"]').click();
      check('Modal đóng', modal.getAttribute('aria-hidden') === 'true', modal.getAttribute('aria-hidden'));

      finish();
    }, 200);
  }, 300);
}, 300);

function finish() {
  console.log('\n=== ' + (fail === 0 ? 'ALL PASS' : 'FAILED: ' + fail) + ' ===');
  process.exit(fail === 0 ? 0 : 1);
}
