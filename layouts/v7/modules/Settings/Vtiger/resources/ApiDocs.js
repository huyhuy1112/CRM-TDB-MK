/**
 * Settings → Tài liệu API (filter theo loại endpoint, tìm kiếm, sao chép URL)
 */
(function ($) {
	'use strict';

	function copyToClipboard(text, done) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, function () {
				legacyCopy(text, done);
			});
			return;
		}
		legacyCopy(text, done);
	}

	function legacyCopy(text, done) {
		try {
			var ta = document.createElement('textarea');
			ta.value = text;
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild(ta);
			ta.focus();
			ta.select();
			document.execCommand('copy');
			document.body.removeChild(ta);
			if (done) {
				done();
			}
		} catch (e) {
			// bỏ qua — người dùng tự copy
		}
	}

	$(function () {
		var $root = $('#NkApiDocs');
		if (!$root.length) {
			return;
		}

		var filter = 'all';
		var keyword = '';

		function applyFilter() {
			var kw = keyword.trim().toLowerCase();
			var visibleApis = 0;

			$root.find('.nk-apidocs__api').each(function () {
				var $api = $(this);
				var auth = $api.attr('data-auth');

				var okApi = true;
				if (filter === 'public') {
					okApi = (auth === 'public');
				}

				var anyModeVisible = false;
				$api.find('.nk-apidocs__mode').each(function () {
					var $mode = $(this);
					var isWrite = $mode.attr('data-write') === '1';

					var okType = true;
					if (filter === 'write') {
						okType = isWrite;
					} else if (filter === 'read') {
						okType = !isWrite;
					}

					var okKeyword = !kw || $mode.text().toLowerCase().indexOf(kw) !== -1;
					var visible = okType && okKeyword;

					$mode.toggleClass('is-hidden', !visible);
					if (visible) {
						anyModeVisible = true;
					}
				});

				var show = okApi && anyModeVisible;
				$api.toggleClass('is-hidden', !show);
				if (show) {
					visibleApis++;
				}
			});

			// Sidebar: ẩn các mục không còn kết quả
			$root.find('.nk-apidocs__side-item').each(function () {
				var $item = $(this);
				var code = $item.attr('data-api');
				var $api = $root.find('.nk-apidocs__api[data-api="' + code + '"]');
				$item.toggleClass('is-hidden', $api.hasClass('is-hidden'));
			});

			// Thông báo rỗng
			var $empty = $root.find('.nk-apidocs__empty');
			if (visibleApis === 0) {
				if (!$empty.length) {
					$empty = $('<div class="nk-apidocs__empty">Không tìm thấy endpoint phù hợp. Thử từ khoá khác hoặc đổi bộ lọc.</div>');
					$root.find('.nk-apidocs__content').append($empty);
				}
				$empty.show();
			} else if ($empty.length) {
				$empty.hide();
			}
		}

		// Bộ lọc
		$root.find('[data-filter]').on('click', function () {
			$root.find('[data-filter]').removeClass('is-active');
			$(this).addClass('is-active');
			filter = $(this).attr('data-filter');
			applyFilter();
		});

		// Tìm kiếm
		$root.on('input', '#nk-apidocs-search', function () {
			keyword = $(this).val() || '';
			applyFilter();
		});

		// Sao chép
		$root.on('click', '.nk-apidocs__copy', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var sel = $btn.attr('data-copy-target');
			var $target = sel ? $root.find(sel).first() : $();
			if (!$target.length) {
				$target = $btn.prevAll('code').first();
			}
			var text = ($target.text() || '').trim();
			if (!text) {
				return;
			}
			copyToClipboard(text, function () {
				var old = $btn.text();
				$btn.text('Đã sao chép');
				window.setTimeout(function () {
					$btn.text(old);
				}, 1500);
			});
		});

		applyFilter();
	});
})(jQuery);
