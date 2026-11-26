/**
 * Quotes BA form behavior — company profile, defaults, VAT/words, customer sync.
 * Loaded with QuoteMkEdit.js; does not alter dashboard shell layout.
 */
(function ($, global) {
	'use strict';

	var baConfig = null;

	function cfg() {
		return baConfig || global.__MK_QUOTE_BA_CONFIG || {};
	}

	function parseMoney(val) {
		if (val === null || val === undefined || val === '') {
			return 0;
		}
		if (typeof val === 'number') {
			return val;
		}
		var s = String(val).replace(/[^\d.,-]/g, '');
		s = s.replace(/\./g, '').replace(',', '.');
		var n = parseFloat(s);
		return isNaN(n) ? 0 : n;
	}

	function formatMoney(n) {
		if (!isFinite(n)) {
			return '';
		}
		if (window.MkCurrency && typeof MkCurrency.format === 'function') {
			return MkCurrency.format(n, { decimals: 0 });
		}
		return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
	}

	function amountInWordsVi(amount) {
		amount = Math.round(parseMoney(amount));
		if (amount === 0) {
			return 'Không đồng';
		}
		if (amount < 0) {
			return 'Âm ' + amountInWordsVi(Math.abs(amount));
		}
		var units = ['', 'nghìn', 'triệu', 'tỷ'];
		var words = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];

		function readTriple(num) {
			var hundreds = Math.floor(num / 100);
			var tens = Math.floor((num % 100) / 10);
			var ones = num % 10;
			var parts = [];
			if (hundreds > 0) {
				parts.push(words[hundreds] + ' trăm');
			}
			if (tens > 1) {
				parts.push(words[tens] + ' mươi');
				if (ones === 1) {
					parts.push('mốt');
				} else if (ones === 5) {
					parts.push('lăm');
				} else if (ones > 0) {
					parts.push(words[ones]);
				}
			} else if (tens === 1) {
				parts.push('mười');
				if (ones === 5) {
					parts.push('lăm');
				} else if (ones > 0) {
					parts.push(words[ones]);
				}
			} else if (ones > 0) {
				if (hundreds > 0) {
					parts.push('lẻ');
				}
				parts.push(ones === 5 && hundreds > 0 ? 'lăm' : words[ones]);
			}
			return parts.join(' ').trim();
		}

		var chunks = [];
		var unitIndex = 0;
		while (amount > 0) {
			var chunk = amount % 1000;
			if (chunk > 0) {
				var text = readTriple(chunk);
				if (units[unitIndex]) {
					text += ' ' + units[unitIndex];
				}
				chunks.unshift(text.trim());
			}
			amount = Math.floor(amount / 1000);
			unitIndex++;
		}
		var out = chunks.join(' ').replace(/\s+/g, ' ').trim();
		return out.charAt(0).toUpperCase() + out.slice(1) + ' đồng';
	}

	function $field($form, name) {
		return $form.find('[name="' + name + '"]').first();
	}

	function setFieldVal($form, name, value) {
		var $f = $field($form, name);
		if ($f.length) {
			$f.val(decodeHtmlText(value)).trigger('change');
		}
	}

	function decodeHtmlText(value) {
		if (value === null || value === undefined) {
			return '';
		}
		var text = String(value);
		if (!text) {
			return '';
		}
		if (typeof app !== 'undefined' && app.htmlDecode) {
			return app.htmlDecode(text);
		}
		var ta = document.createElement('textarea');
		ta.innerHTML = text;
		return ta.value;
	}

	function readFieldVal($form, name) {
		var $f = $field($form, name);
		return $f.length ? $.trim($f.val()) : '';
	}

	function getQuoteRail() {
		return $('#mkQtQuoteRail, #mkSoOrderRail').first();
	}

	function ensureQuoteCustomerFields($form) {
		['mk_customer_phone', 'mk_customer_email'].forEach(function (name) {
			if ($field($form, name).length) {
				return;
			}
			$form.append($('<input type="hidden" />').attr('name', name).val(''));
		});
	}

	function customerBoot() {
		var boot = global.__MK_ORDER_CUSTOMER_BOOT || global.__MK_QUOTE_CUSTOMER_BOOT || {};
		return {
			name: $.trim(boot.name || ''),
			phone: $.trim(boot.phone || ''),
			email: $.trim(boot.email || ''),
			address: $.trim(boot.address || '')
		};
	}

	/** Seed phone/email/address from server boot before any GetData round-trip. */
	function applyCustomerBoot($form) {
		var boot = customerBoot();
		ensureQuoteCustomerFields($form);
		if (boot.phone && !readFieldVal($form, 'mk_customer_phone')) {
			setFieldVal($form, 'mk_customer_phone', boot.phone);
		}
		if (boot.email && !readFieldVal($form, 'mk_customer_email')) {
			setFieldVal($form, 'mk_customer_email', boot.email);
		}
		if (boot.address && !readFieldVal($form, 'bill_street')) {
			setFieldVal($form, 'bill_street', boot.address);
		}
		return boot;
	}

	function injectCompanyReadonly($form) {
		// BA: hide seller company info card on Quote/SO edit rail.
		var $rail = getQuoteRail();
		if (!$rail.length) {
			return;
		}
		$rail.find('.mk-qt-rail-card--company, .mk-qt-company-ro').remove();
	}

	function syncAddressRailFromForm($form) {
		var $rail = getQuoteRail();
		if (!$rail.length) {
			return;
		}
		var isSo = $rail.attr('id') === 'mkSoOrderRail';
		var prefix = isSo ? 'mkSo' : 'mkQt';
		var $bill = $form.find('[name="bill_street"]').first();
		var $ship = $form.find('[name="ship_street"]').first();
		var $billRail = $('#' + prefix + 'BillStreetRail');
		var $shipRail = $('#' + prefix + 'ShipStreetRail');
		var $phoneRail = $('#' + prefix + 'CustomerPhoneRail');
		var $emailRail = $('#' + prefix + 'CustomerEmailRail');
		var $nameRail = $('#' + prefix + 'CustomerNameRail');
		if ($billRail.length && $bill.length) {
			$billRail.val($bill.val() || '');
		}
		if ($shipRail.length && $ship.length) {
			$shipRail.val($ship.val() || '');
		}
		if ($phoneRail.length) {
			$phoneRail.val(readFieldVal($form, 'mk_customer_phone') || $phoneRail.val() || '');
		}
		if ($emailRail.length) {
			$emailRail.val(readFieldVal($form, 'mk_customer_email') || $emailRail.val() || '');
		}
		if ($nameRail.length && !$nameRail.val()) {
			var name =
				$.trim($form.find('[name="account_id_display"]').val() || '') ||
				$.trim($form.find('[name="contact_id_display"]').val() || '') ||
				$.trim($form.find('[name="subject"]').val() || '');
			if (name) {
				$nameRail.val(name);
			}
		}
	}

	function syncAddressRailToForm($form) {
		var $rail = getQuoteRail();
		if (!$rail.length) {
			return;
		}
		var isSo = $rail.attr('id') === 'mkSoOrderRail';
		var prefix = isSo ? 'mkSo' : 'mkQt';
		var $bill = $form.find('[name="bill_street"]').first();
		var $ship = $form.find('[name="ship_street"]').first();
		var $billRail = $('#' + prefix + 'BillStreetRail');
		var $shipRail = $('#' + prefix + 'ShipStreetRail');
		if ($billRail.length && $bill.length) {
			$bill.val($billRail.val() || '');
		}
		if ($shipRail.length && $ship.length) {
			$ship.val($shipRail.val() || '');
		}
	}

	function injectAddressEditorToRail($form) {
		var $rail = getQuoteRail();
		if (!$rail.length || $rail.find('.mk-qt-address-rail, .mk-qt-address-inline').length) {
			return;
		}
		var isSo = $rail.attr('id') === 'mkSoOrderRail';
		var prefix = isSo ? 'mkSo' : 'mkQt';
		var $bill = $form.find('[name="bill_street"]').first();
		var $ship = $form.find('[name="ship_street"]').first();
		if (!$bill.length || !$ship.length) {
			return;
		}

		var boot = applyCustomerBoot($form);
		var $phoneField = $field($form, 'mk_customer_phone');
		var $emailField = $field($form, 'mk_customer_email');
		var customerName =
			boot.name ||
			$.trim($form.find('[name="account_id_display"]').val() || '') ||
			$.trim($form.find('[name="contact_id_display"]').val() || '') ||
			$.trim($form.find('[name="subject"]').val() || '');
		var $contactBody = $(
			'<div class="mk-qt-addr-grid mk-qt-contact-grid">' +
				'<div class="mk-qt-addr-col mk-qt-addr-col--full"><label class="mk-qt-addr-label" for="' + prefix + 'CustomerNameRail">Tên khách hàng</label><input type="text" id="' + prefix + 'CustomerNameRail" class="mk-qt-addr-ta" name="mk_customer_name_display" placeholder="Tên khách hàng" autocomplete="off" readonly="readonly" /></div>' +
				'<div class="mk-qt-addr-col"><label class="mk-qt-addr-label" for="' + prefix + 'CustomerPhoneRail">SĐT</label><input type="text" id="' + prefix + 'CustomerPhoneRail" class="mk-qt-addr-ta mk-qt-phone-input" name="mk_customer_phone" placeholder="Số điện thoại khách" autocomplete="off" /></div>' +
				'<div class="mk-qt-addr-col"><label class="mk-qt-addr-label" for="' + prefix + 'CustomerEmailRail">Email</label><input type="text" id="' + prefix + 'CustomerEmailRail" class="mk-qt-addr-ta mk-qt-phone-input" name="mk_customer_email" placeholder="Email khách" autocomplete="off" /></div>' +
			'</div>'
		);
		var $addressBody = $(
			'<div class="mk-qt-addr-grid">' +
				'<div class="mk-qt-addr-col mk-qt-addr-col--full"><label class="mk-qt-addr-label" for="' + prefix + 'BillStreetRail">Địa chỉ</label><textarea id="' + prefix + 'BillStreetRail" class="mk-qt-addr-ta" rows="3" placeholder="Địa chỉ khách — tự điền khi chọn khách, hoặc nhập tay"></textarea></div>' +
			'</div>'
		);
		var $addressSection = $('<div class="mk-qt-address-inline"></div>');
		$addressSection.append('<div class="mk-qt-address-inline__head"><span class="mk-qt-address-inline__icon" aria-hidden="true"><i class="fa fa-map-marker"></i></span><h3 class="mk-qt-address-inline__title">Khách hàng</h3></div>');
		$addressSection.append($contactBody);
		$addressSection.append($addressBody);

		var $infoCard = $rail.find('.mk-qt-rail-quote-info, .mk-so-rail-info').first();
		if ($infoCard.length) {
			$infoCard.append($addressSection);
		} else {
			var $card = $('<div class="mk-qt-rail-card mk-qt-rail-card--address mk-qt-address-rail"></div>');
			$card.append($addressSection);
			$rail.append($card);
		}

		var $billRail = $('#' + prefix + 'BillStreetRail');
		var $shipRail = $('#' + prefix + 'ShipStreetRail');
		var $nameRail = $('#' + prefix + 'CustomerNameRail');
		var $phoneRail = $('#' + prefix + 'CustomerPhoneRail');
		var $emailRail = $('#' + prefix + 'CustomerEmailRail');

		$billRail.val($bill.val() || '');
		if ($shipRail.length) {
			$shipRail.val($ship.val() || '');
		}
		$nameRail.val(customerName || '');
		$phoneRail.val($phoneField.val() || boot.phone || '');
		$emailRail.val($emailField.val() || boot.email || '');
		if ($phoneRail.val()) {
			setFieldVal($form, 'mk_customer_phone', $phoneRail.val());
		}
		if ($emailRail.val()) {
			setFieldVal($form, 'mk_customer_email', $emailRail.val());
		}
		/* Import often embeds phone in the display name — peel into SĐT when empty. */
		if (!$phoneRail.val() && customerName) {
			var embedded = String(customerName).match(/(0\d{8,10}|\+?\d{9,12})/);
			if (embedded && embedded[1]) {
				var phoneFromName = embedded[1];
				if (window.MkPhoneFormat && typeof window.MkPhoneFormat.format === 'function') {
					phoneFromName = window.MkPhoneFormat.format(phoneFromName) || phoneFromName;
				}
				$phoneRail.val(phoneFromName);
				setFieldVal($form, 'mk_customer_phone', phoneFromName);
			}
		}
		$form.find('[name="mk_customer_phone"]').not($phoneRail).remove();
		$form.find('[name="mk_customer_email"]').not($emailRail).remove();

		$form
			.off('change.mkQtCustomerNameRail', '[name="account_id_display"], [name="contact_id_display"], [name="subject"]')
			.on('change.mkQtCustomerNameRail', '[name="account_id_display"], [name="contact_id_display"], [name="subject"]', function () {
				var next =
					$.trim($form.find('[name="account_id_display"]').val() || '') ||
					$.trim($form.find('[name="contact_id_display"]').val() || '') ||
					$.trim($form.find('[name="subject"]').val() || '');
				$nameRail.val(next || '');
				if (!$phoneRail.val() && next) {
					var m = String(next).match(/(0\d{8,10}|\+?\d{9,12})/);
					if (m && m[1]) {
						var p = m[1];
						if (window.MkPhoneFormat && typeof window.MkPhoneFormat.format === 'function') {
							p = window.MkPhoneFormat.format(p) || p;
						}
						$phoneRail.val(p);
						setFieldVal($form, 'mk_customer_phone', p);
					}
				}
			});

		$billRail.on('input', function () {
			$bill.val($(this).val()).trigger('change');
		});
		if ($shipRail.length) {
			$shipRail.on('input', function () {
				$ship.val($(this).val()).trigger('change');
			});
		}
		$form
			.off('change.mkQtContactRail input.mkQtContactRail', '[name="mk_customer_phone"], [name="mk_customer_email"]')
			.on('change.mkQtContactRail input.mkQtContactRail', '[name="mk_customer_phone"], [name="mk_customer_email"]', function () {
				if (this.name === 'mk_customer_phone' && this !== $phoneRail[0]) {
					$phoneRail.val($(this).val() || '');
				}
				if (this.name === 'mk_customer_email' && this !== $emailRail[0]) {
					$emailRail.val($(this).val() || '');
				}
			});

		// Keep rail in sync when Opp autofill writes hidden form fields.
		$form
			.off('change.mkQtAddrRail input.mkQtAddrRail', '[name="bill_street"], [name="ship_street"]')
			.on('change.mkQtAddrRail input.mkQtAddrRail', '[name="bill_street"], [name="ship_street"]', function () {
				syncAddressRailFromForm($form);
			});

		// Hide the original address block in main form (avoid duplicate)
		$form.find('.fieldBlockContainer[data-block="LBL_ADDRESS_INFORMATION"]').addClass('mk-qt-hide-legacy');
	}

	function initBaDefaults($form) {
		var c = cfg();
		var vat = readFieldVal($form, 'mk_vat_percent');
		if (!vat) {
			setFieldVal($form, 'mk_vat_percent', String(c.vat_percent_default || 8));
		}
	}

	function markReadonlyComputed($form) {
		$field($form, 'mk_vat_amount').prop('readonly', true);
		$field($form, 'mk_amount_in_words').prop('readonly', true);
		var $quoteNo = $field($form, 'quote_no');
		$quoteNo.prop('readonly', true);
		var recordId = $.trim($form.find('[name="record"], #recordId').first().val() || '');
		if ((!recordId || recordId === '0') && window.__MK_QUOTE_NEXT_NO) {
			// Preview only — clear on submit so CRM auto-assigns BG#####.
			$quoteNo.val(String(window.__MK_QUOTE_NEXT_NO));
			$quoteNo.attr('data-mk-preview-no', '1');
		}
	}

	function syncVatAndWords($form) {
		var subtotal = parseMoney($form.find('#netTotal').text() || $form.find('[name="hdnSubTotal"]').val());
		if (subtotal <= 0) {
			subtotal = parseMoney($form.find('#grandTotal').text() || $form.find('[name="hdnGrandTotal"]').val());
		}
		var vatPercent = parseMoney(readFieldVal($form, 'mk_vat_percent')) || parseMoney(cfg().vat_percent_default) || 8;
		var vatAmount = Math.round(subtotal * vatPercent / 100);
		var grand = subtotal + vatAmount;
		// Persist raw number — formatted "8.000" breaks inventory/tax save paths.
		setFieldVal($form, 'mk_vat_amount', String(vatAmount));
		setFieldVal($form, 'mk_amount_in_words', amountInWordsVi(grand));
		$form.find('.mk-inv-tax-select').each(function () {
			var $sel = $(this);
			if ($sel.data('mkUserChanged')) {
				return;
			}
			$sel.val(String(vatPercent));
			$sel.closest('tr.lineItemRow').data('mkTaxPct', vatPercent);
		});
		$form.find('.groupTaxPercentage').each(function (idx) {
			$(this).val(idx === 0 ? vatPercent : 0);
		});
		$form.find('.groupTaxTotal').each(function (idx) {
			$(this).val(idx === 0 ? vatAmount : 0);
		});
	}

	function fetchRecordDetails(module, recordId) {
		var d = $.Deferred();
		if (!recordId) {
			d.resolve({});
			return d.promise();
		}
		$.getJSON('index.php', {
			module: 'Vtiger',
			action: 'GetData',
			source_module: module,
			record: recordId
		})
			.done(function (res) {
				d.resolve((res && res.result && res.result.data) || {});
			})
			.fail(function () {
				d.resolve({});
			});
		return d.promise();
	}

	function syncCustomerFromReferences($form) {
		var accountId = readFieldVal($form, 'account_id');
		var contactId = readFieldVal($form, 'contact_id');
		if (!accountId && !contactId) {
			return;
		}
		$.when(fetchRecordDetails('Accounts', accountId), fetchRecordDetails('Contacts', contactId)).done(function (
			account,
			contact
		) {
			if (account.accountname && !readFieldVal($form, 'mk_client_company')) {
				setFieldVal($form, 'mk_client_company', account.accountname);
			}
			var phone = contact.mobile || contact.phone || account.phone || '';
			var email = contact.email || contact.email1 || account.email1 || account.email2 || account.email || '';
			var name =
				$.trim(contact.firstname || '') +
				(contact.lastname ? ' ' + $.trim(contact.lastname) : '');
			name = $.trim(name) || account.accountname || '';
			if (phone && !readFieldVal($form, 'mk_customer_phone')) {
				setFieldVal($form, 'mk_customer_phone', phone);
			}
			if (email && !readFieldVal($form, 'mk_customer_email')) {
				setFieldVal($form, 'mk_customer_email', email);
			}
			var isSo = getQuoteRail().attr('id') === 'mkSoOrderRail';
			var prefix = isSo ? 'mkSo' : 'mkQt';
			var $nameRail = $('#' + prefix + 'CustomerNameRail');
			var $phoneRail = $('#' + prefix + 'CustomerPhoneRail');
			var $emailRail = $('#' + prefix + 'CustomerEmailRail');
			if ($nameRail.length && name && !$nameRail.val()) {
				$nameRail.val(name);
			}
			if ($phoneRail.length && phone && !$phoneRail.val()) {
				$phoneRail.val(phone);
			}
			if ($emailRail.length && email && !$emailRail.val()) {
				$emailRail.val(email);
			}
			if (account.bill_street && !readFieldVal($form, 'bill_street')) {
				setFieldVal($form, 'bill_street', account.bill_street);
				syncAddressRailFromForm($form);
			}
		});
	}

	function observeTotals($form, callback) {
		var target = $form.find('#lineItemResult, #grandTotal, #netTotal').get(0);
		if (!target || typeof MutationObserver === 'undefined') {
			return;
		}
		var obs = new MutationObserver(function () {
			callback();
		});
		obs.observe(target, { childList: true, subtree: true, characterData: true });
	}

	function init($form) {
		if (!$form || !$form.length) {
			return;
		}
		if ($form.data('mkQtBaReady')) {
			syncVatAndWords($form);
			return;
		}
		$form.data('mkQtBaReady', true);

		var bootUi = function () {
			applyCustomerBoot($form);
			injectCompanyReadonly($form);
			injectAddressEditorToRail($form);
			// Remove leftover "same as billing" checkbox if an older build injected it.
			$form.find('#mkQtAddrSame, #mkSoAddrSame').closest('label.mk-qt-addr-copy').remove();
			$form.find('#mkInvShipSameAsBill').closest('label.mk-inv-ship-same').remove();
			initBaDefaults($form);
			markReadonlyComputed($form);
			syncVatAndWords($form);
			syncAddressRailFromForm($form);
			/* Fill gaps only — never blank fields already seeded from server boot. */
			syncCustomerFromReferences($form);
		};

		/* Render KH rail immediately; GetBaContext / GetData run in background. */
		baConfig = global.__MK_QUOTE_BA_CONFIG || {};
		bootUi();
		if (!global.__MK_QUOTE_BA_CONFIG) {
			$.getJSON('index.php', { module: 'Quotes', action: 'GetBaContext' }).done(function (res) {
				baConfig = res.result || res || {};
				syncVatAndWords($form);
			});
		}

		$form.on('change.mkQtBa', '[name="account_id"], [name="contact_id"]', function () {
			syncCustomerFromReferences($form);
		});
		$form.on('change.mkQtBa input.mkQtBa', '[name="mk_vat_percent"]', function () {
			syncVatAndWords($form);
		});

		observeTotals($form, function () {
			syncVatAndWords($form);
		});
	}

	global.MkQuoteBa = {
		init: init,
		syncVatAndWords: syncVatAndWords,
		syncAddressRailFromForm: syncAddressRailFromForm,
		syncAddressRailToForm: syncAddressRailToForm,
		amountInWordsVi: amountInWordsVi,
		cfg: cfg
	};
})(jQuery, window);
