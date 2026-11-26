/* global jQuery, MkListExport */
(function ($) {
	'use strict';

	function syncGrBulk() {
		var n = $('#mkGrInboundTable .mk-gr-row-check:checked').length;
		var $bar = $('#mkGrBulkBar');
		var $count = $('#mkGrBulkCount');
		if (!$bar.length) {
			return;
		}
		if (n > 0) {
			$bar.removeAttr('hidden');
			$count.text(n + ' đã chọn');
		} else {
			$bar.attr('hidden', 'hidden');
		}
		var total = $('#mkGrInboundTable .mk-gr-row-check').length;
		var $all = $('#mkGrCheckAll');
		if ($all.length) {
			$all.prop('checked', total > 0 && n === total);
			$all.prop('indeterminate', n > 0 && n < total);
		}
	}

	function exportGrRows(mode) {
		var $rows =
			mode === 'all'
				? $('#mkGrInboundTable tbody tr[data-receiptid]')
				: $('#mkGrInboundTable .mk-gr-row-check:checked').closest('tr');
		var data = [];
		$rows.each(function () {
			var $tr = $(this);
			data.push([
				$tr.attr('data-code') || '',
				$tr.attr('data-subject') || '',
				$tr.attr('data-source') || '',
				$tr.attr('data-received') || '',
				$tr.attr('data-warehouse') || '',
				$tr.attr('data-qty') || '',
				$tr.attr('data-value') || '',
			]);
		});
		if (!data.length) {
			alert('Không có dòng để xuất.');
			return;
		}
		if (window.MkListExport && typeof window.MkListExport.downloadCsv === 'function') {
			window.MkListExport.downloadCsv(
				'GoodsReceipt_export.csv',
				['Mã', 'Tiêu đề', 'Nguồn', 'Ngày nhập', 'Kho', 'SL', 'Giá trị'],
				data
			);
		}
	}

	function initGrExport() {
		$(document)
			.off('change.mkGrExport', '#mkGrCheckAll')
			.on('change.mkGrExport', '#mkGrCheckAll', function () {
				$('#mkGrInboundTable .mk-gr-row-check').prop('checked', this.checked);
				syncGrBulk();
			});
		$(document)
			.off('change.mkGrExport', '#mkGrInboundTable .mk-gr-row-check')
			.on('change.mkGrExport', '#mkGrInboundTable .mk-gr-row-check', syncGrBulk);
		$(document)
			.off('click.mkGrExport', '#mkGrExportBtn')
			.on('click.mkGrExport', '#mkGrExportBtn', function (e) {
				e.preventDefault();
				var selected = $('#mkGrInboundTable .mk-gr-row-check:checked').length;
				if (window.MkListExport && typeof window.MkListExport.chooseExportMode === 'function') {
					window.MkListExport.chooseExportMode(
						{
							hasSelected: selected > 0,
							selectedLabel: 'Xuất ' + selected + ' dòng đang tick',
							allLabel: 'Xuất tất cả đang lọc',
						},
						exportGrRows
					);
					return;
				}
				exportGrRows(selected > 0 ? 'selected' : 'all');
			});
		syncGrBulk();
	}

	function initGoodsReceiptList() {
		var $body = $(document.body);
		if ($body.attr('data-module') !== 'GoodsReceipt' || $body.attr('data-view') !== 'List') {
			return;
		}
		if ($body.attr('data-app') !== 'INVENTORY') {
			return;
		}
		$body.addClass('mk-gr-list-ready');

		var $qcLink = $('[data-mk-gr-tab="qc"]').first();
		var $inboundPane = $('#mkGrInboundPane');
		var $qcPane = $('#mkGrQcPane');
		if ($qcLink.length && $inboundPane.length && $qcPane.length) {
			function setTab(tab) {
				var $links = $qcLink.closest('.mk-gi-topnav').find('a');
				$links.removeClass('is-active').removeAttr('aria-current');
				if (tab === 'qc') {
					$qcLink.addClass('is-active').attr('aria-current', 'page');
					$inboundPane.addClass('hide');
					$qcPane.removeClass('hide');
				} else {
					var $inboundLink = $links.first();
					if ($inboundLink.length) {
						$inboundLink.addClass('is-active').attr('aria-current', 'page');
					}
					$qcPane.addClass('hide');
					$inboundPane.removeClass('hide');
				}
			}

			$qcLink.on('click', function (e) {
				e.preventDefault();
				setTab('qc');
			});
		}

		initGrExport();
	}

	$(function () {
		initGoodsReceiptList();
	});
})(jQuery);
