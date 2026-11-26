/* global jQuery, MkListExport */
(function ($) {
	'use strict';

	function syncGiBulk() {
		var n = $('#mkGiOutboundTable .mk-gi-row-check:checked').length;
		var $bar = $('#mkGiBulkBar');
		var $count = $('#mkGiBulkCount');
		if (!$bar.length) {
			return;
		}
		if (n > 0) {
			$bar.removeAttr('hidden');
			$count.text(n + ' đã chọn');
		} else {
			$bar.attr('hidden', 'hidden');
		}
		var total = $('#mkGiOutboundTable .mk-gi-row-check').length;
		var $all = $('#mkGiCheckAll');
		if ($all.length) {
			$all.prop('checked', total > 0 && n === total);
			$all.prop('indeterminate', n > 0 && n < total);
		}
	}

	function exportGiRows(mode) {
		var $rows =
			mode === 'all'
				? $('#mkGiOutboundTable tbody tr[data-issueid]')
				: $('#mkGiOutboundTable .mk-gi-row-check:checked').closest('tr');
		var data = [];
		$rows.each(function () {
			var $tr = $(this);
			data.push([
				$tr.attr('data-code') || '',
				$tr.attr('data-subject') || '',
				$tr.attr('data-destination') || '',
				$tr.attr('data-issued') || '',
				$tr.attr('data-warehouse') || '',
				$tr.attr('data-status') || '',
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
				'GoodsIssue_export.csv',
				['Mã', 'Tiêu đề', 'Nơi nhận', 'Ngày xuất', 'Kho', 'Trạng thái', 'SL', 'Giá trị'],
				data
			);
		}
	}

	function initGiExport() {
		$(document)
			.off('change.mkGiExport', '#mkGiCheckAll')
			.on('change.mkGiExport', '#mkGiCheckAll', function () {
				$('#mkGiOutboundTable .mk-gi-row-check').prop('checked', this.checked);
				syncGiBulk();
			});
		$(document)
			.off('change.mkGiExport', '#mkGiOutboundTable .mk-gi-row-check')
			.on('change.mkGiExport', '#mkGiOutboundTable .mk-gi-row-check', syncGiBulk);
		$(document)
			.off('click.mkGiExport', '#mkGiExportBtn')
			.on('click.mkGiExport', '#mkGiExportBtn', function (e) {
				e.preventDefault();
				var selected = $('#mkGiOutboundTable .mk-gi-row-check:checked').length;
				if (window.MkListExport && typeof window.MkListExport.chooseExportMode === 'function') {
					window.MkListExport.chooseExportMode(
						{
							hasSelected: selected > 0,
							selectedLabel: 'Xuất ' + selected + ' dòng đang tick',
							allLabel: 'Xuất tất cả đang lọc',
						},
						exportGiRows
					);
					return;
				}
				exportGiRows(selected > 0 ? 'selected' : 'all');
			});
		syncGiBulk();
	}

	function initGoodsIssueList() {
		var $body = $(document.body);
		if ($body.attr('data-module') !== 'GoodsIssue' || $body.attr('data-view') !== 'List') {
			return;
		}
		if ($body.attr('data-app') !== 'INVENTORY') {
			return;
		}
		$body.addClass('mk-gi-list-ready');

		var $qcLink = $('[data-mk-gi-tab="qc"]').first();
		var $waitingLink = $('[data-mk-gi-tab="waiting_print"]').first();
		var $outboundLink = $('[data-mk-gi-tab="outbound"]').first();
		var $outboundPane = $('#mkGiOutboundPane');
		var $qcPane = $('#mkGiQcPane');
		if ($outboundPane.length && $qcPane.length) {
			var activeTab = 'outbound';
			if (window.location.search.indexOf('tab=waiting_print') >= 0) {
				activeTab = 'waiting_print';
			}

			function setTab(tab) {
				var $links = $qcLink.closest('.mk-gi-topnav').find('a[data-mk-gi-tab]');
				$links.removeClass('is-active').removeAttr('aria-current');
				if (tab === 'qc') {
					$qcLink.addClass('is-active').attr('aria-current', 'page');
					$outboundPane.addClass('hide');
					$qcPane.removeClass('hide');
				} else {
					if (tab === 'waiting_print' && $waitingLink.length) {
						$waitingLink.addClass('is-active').attr('aria-current', 'page');
					} else if ($outboundLink.length) {
						$outboundLink.addClass('is-active').attr('aria-current', 'page');
					}
					$qcPane.addClass('hide');
					$outboundPane.removeClass('hide');
				}
			}

			setTab(activeTab);
			$qcLink.on('click', function (e) {
				e.preventDefault();
				setTab('qc');
			});
		}

		initGiExport();
	}

	$(function () {
		initGoodsIssueList();
	});
})(jQuery);
