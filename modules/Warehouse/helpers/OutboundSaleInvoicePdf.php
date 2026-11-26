<?php
/*+***********************************************************************************
 * Xuất bán kho — form HÓA ĐƠN BÁN HÀNG (kiểu KiotViet).
 * Không dùng chung PHIẾU ĐẶT HÀNG của Sales / Invoice / Quotes.
 *************************************************************************************/

require_once 'modules/SalesOrder/helpers/SaleInvoicePdf.php';
require_once 'modules/Quotes/helpers/QuoteExcelExport.php';
require_once 'modules/Quotes/helpers/QuoteBaService.php';

class Warehouse_OutboundSaleInvoicePdf_Helper {

	const LOGO_REL = 'layouts/v7/modules/Warehouse/resources/images/tdb-print-logo.png';

	public static function outputHtml(CRMEntity $focus, $autoPrint = false, array $payload = array()) {
		self::flushOutputBuffers();
		self::disableCsrf();
		header('Content-Type: text/html; charset=UTF-8');
		header('Cache-Control: private, no-store');
		echo self::buildHtml(self::prepareSaleData($focus, $payload), $autoPrint);
		exit;
	}

	public static function output(CRMEntity $focus, $fileName, $dest = 'D', array $payload = array()) {
		self::flushOutputBuffers();
		self::disableCsrf();
		$pdf = self::buildPdf(self::prepareSaleData($focus, $payload));
		return $pdf->Output($fileName, $dest);
	}

	protected static function flushOutputBuffers() {
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
	}

	protected static function disableCsrf() {
		if (isset($GLOBALS['csrf']) && is_array($GLOBALS['csrf'])) {
			$GLOBALS['csrf']['rewrite'] = false;
			$GLOBALS['csrf']['frame-breaker'] = false;
		}
	}

	protected static function h($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}

	protected static function utf($value) {
		return decode_html((string) $value);
	}

	protected static function money($amount) {
		return Quotes_QuoteExcelExport_Helper::formatMoneyVnPublic($amount);
	}

	protected static function fmtQty($qty) {
		if ((float) $qty == (int) $qty) {
			return (string) (int) $qty;
		}
		return rtrim(rtrim(number_format((float) $qty, 3, ',', ''), '0'), ',');
	}

	protected static function absoluteSiteUrl($relPath) {
		global $site_URL;
		$base = rtrim((string) $site_URL, '/');
		if ($base === '') {
			$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
			$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'localhost';
			$base = ($https ? 'https' : 'http') . '://' . $host;
		}
		$rel = ltrim(str_replace('\\', '/', (string) $relPath), '/');
		if ($rel === '') {
			return $base;
		}
		return $base . '/' . $rel;
	}

	protected static function resolveLogoAbs() {
		global $root_directory;
		$rel = str_replace('/', DIRECTORY_SEPARATOR, self::LOGO_REL);
		$candidates = array();
		if (!empty($root_directory)) {
			$candidates[] = rtrim((string) $root_directory, "/\\") . DIRECTORY_SEPARATOR . $rel;
		}
		$candidates[] = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . $rel;
		$cwd = getcwd();
		if ($cwd) {
			$candidates[] = rtrim((string) $cwd, "/\\") . DIRECTORY_SEPARATOR . $rel;
		}
		foreach ($candidates as $path) {
			if (is_readable($path)) {
				return $path;
			}
		}
		return '';
	}

	protected static function formatAmountWords($amount, $existing = '') {
		$text = trim((string) $existing);
		$text = preg_replace('/\.\/\.?\s*$/u', '', $text);
		$text = trim($text);
		if ($text === '' && (float) $amount > 0) {
			$text = Quotes_QuoteBaService_Helper::amountInWordsVi($amount);
		}
		$text = trim((string) $text);
		if ($text === '') {
			return '';
		}
		if (!preg_match('/đồng/ui', $text)) {
			$text .= ' đồng';
		}
		if (!preg_match('/chẵn/ui', $text)) {
			$text .= ' chẵn';
		}
		if (strpos($text, '(') !== 0) {
			$text = '(' . $text . ')';
		}
		return $text;
	}

	/**
	 * Tên hàng trên phiếu xuất kho: KHÔNG ghi kèm đơn vị tính.
	 * Đơn vị tính đã bị bỏ khỏi phiếu theo yêu cầu (chỉ còn Tên hàng, Đơn giá, SL, Thành tiền, Ghi chú).
	 */
	protected static function lineDisplayName(array $line) {
		return trim(self::utf($line['name'] ?? ''));
	}

	/**
	 * Giữ cả dòng productid = 0 (SKU import chưa có trong catalog).
	 *
	 * @param CRMEntity $focus
	 * @param array $fallback
	 * @return array
	 */
	protected static function rebuildLines(CRMEntity $focus, array $fallback) {
		$associated = array();
		try {
			$associated = getAssociatedProducts('SalesOrder', $focus);
		} catch (Exception $e) {
			$associated = array();
		}
		$lines = array();
		$index = 0;
		foreach ($associated as $item) {
			++$index;
			$name = decode_html((string) ($item['productName' . $index] ?? ''));
			$qty = (float) ($item['qty' . $index] ?? 0);
			$price = (float) ($item['listPrice' . $index] ?? 0);
			$discount = (float) ($item['discountTotal' . $index] ?? 0);
			$productTotal = (float) ($item['productTotal' . $index] ?? 0);
			$totalAfterDiscount = (float) ($item['totalAfterDiscount' . $index] ?? 0);
			$comment = decode_html((string) ($item['comment' . $index] ?? ''));
			$unit = trim(decode_html((string) ($item['usageunit' . $index] ?? '')));
			if ($qty <= 0) {
				$qty = 1.0;
			}
			if ($price <= 0 && $productTotal > 0) {
				$price = $productTotal / $qty;
			}
			if ($price <= 0 && $totalAfterDiscount > 0) {
				$price = ($totalAfterDiscount + $discount) / $qty;
			}
			$total = $qty * $price;
			if ($total <= 0 && $productTotal > 0) {
				$total = $productTotal;
			}
			if ($total <= 0 && $totalAfterDiscount > 0) {
				$total = $totalAfterDiscount + $discount;
			}
			if ($name === '' && $comment !== '') {
				$name = $comment;
			}
			if ($name === '' && $total <= 0) {
				continue;
			}
			$lines[] = array(
				'name' => $name,
				'unit' => $unit,
				'qty' => $qty,
				'price' => $price,
				'total' => $total,
				'discount' => $discount,
				'note' => $comment,
			);
		}
		if (!empty($lines)) {
			return $lines;
		}
		return $fallback;
	}

	/**
	 * Ghi chú dòng: bỏ token SKU dạng [XXX] đầu chuỗi (import dùng để đánh dấu SKU chưa có trong catalog).
	 */
	protected static function lineNote(array $line) {
		$note = trim(self::utf($line['note'] ?? ''));
		if ($note === '') {
			return '';
		}
		$note = preg_replace('/^\[[^\]]*\]\s*/u', '', $note);
		return trim((string) $note);
	}

	protected static function isBlankPrintValue($value) {
		$v = trim((string) $value);
		return $v === '' || $v === '—' || $v === '-' || $v === '--';
	}

	protected static function firstFilled(array $candidates) {
		foreach ($candidates as $value) {
			$v = trim(decode_html((string) $value));
			if ($v !== '' && $v !== '—' && $v !== '-' && $v !== '--') {
				return $v;
			}
		}
		return '';
	}

	/**
	 * Ghép số nhà + phường/xã thành 1 địa chỉ, tránh lặp lại phần đã có trong street.
	 */
	protected static function joinAddress($street, $city) {
		$street = trim((string) $street);
		$city = trim((string) $city);
		if ($street === '') {
			return $city;
		}
		if ($city === '') {
			return $street;
		}
		if (stripos($street, $city) !== false) {
			return $street;
		}
		return $street . ', ' . $city;
	}

	protected static function tableHasColumn($db, $table, $column) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (isset($cache[$key])) {
			return $cache[$key];
		}
		$has = false;
		try {
			$rs = $db->pquery('SHOW COLUMNS FROM ' . $table . ' LIKE ?', array($column));
			$has = ($rs && $db->num_rows($rs) > 0);
		} catch (Exception $e) {
			$has = false;
		}
		$cache[$key] = $has;
		return $has;
	}

	/**
	 * SĐT / địa chỉ lấy từ cơ hội (Potentials) và lead gốc.
	 * Bảng bace_potential_profile / bace_lead_profile có thể không tồn tại → bọc try/catch.
	 */
	protected static function lookupPotentialContact($db, $potentialId) {
		$out = array('phone' => '', 'address' => '');
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return $out;
		}
		try {
			$rs = $db->pquery(
				'SELECT pp.phone AS pot_phone, pp.address_line AS pot_address, pp.district AS pot_district,
				        la.phone AS lead_phone, la.mobile AS lead_mobile, la.lane AS lead_lane
				 FROM vtiger_potential p
				 LEFT JOIN bace_potential_profile pp ON pp.potentialid = p.potentialid
				 LEFT JOIN bace_lead_profile lp ON lp.potential_id = p.potentialid
				 LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = lp.leadid
				 WHERE p.potentialid = ?',
				array($potentialId)
			);
			if (!$rs || $db->num_rows($rs) < 1) {
				return $out;
			}
			$out['phone'] = self::firstFilled(array(
				$db->query_result($rs, 0, 'pot_phone'),
				$db->query_result($rs, 0, 'lead_mobile'),
				$db->query_result($rs, 0, 'lead_phone'),
			));
			$street = self::firstFilled(array(
				$db->query_result($rs, 0, 'pot_address'),
				$db->query_result($rs, 0, 'lead_lane'),
			));
			$district = self::firstFilled(array(
				$db->query_result($rs, 0, 'pot_district'),
			));
			$out['address'] = self::joinAddress($street, $district);
		} catch (Exception $e) {
			return $out;
		}
		return $out;
	}

	protected static function lookupCustomerFromOrder(CRMEntity $focus, array $payload) {
		$out = array('name' => '', 'phone' => '', 'address' => '');
		$soId = (int) $focus->id;
		$cf = isset($focus->column_fields) && is_array($focus->column_fields) ? $focus->column_fields : array();
		$issue = (isset($payload['issue']) && is_array($payload['issue'])) ? $payload['issue'] : array();

		$out['name'] = '';
		$out['address'] = self::joinAddress(
			self::firstFilled(array(
				$cf['bill_street'] ?? '',
				$cf['ship_street'] ?? '',
				$cf['mk_customer_address'] ?? '',
			)),
			self::firstFilled(array(
				$cf['bill_city'] ?? '',
				$cf['ship_city'] ?? '',
			))
		);
		$out['phone'] = self::firstFilled(array(
			$cf['mk_customer_phone'] ?? '',
			$cf['phone'] ?? '',
			$cf['mobile'] ?? '',
		));

		if ($soId <= 0) {
			return $out;
		}
		try {
			$db = PearDatabase::getInstance();

			// SĐT lưu riêng trên đơn (mk_customer_phone) — cột có thể chưa tồn tại ở bản cài cũ.
			if (self::tableHasColumn($db, 'vtiger_salesorder', 'mk_customer_phone')) {
				$rsPhone = $db->pquery(
					'SELECT mk_customer_phone FROM vtiger_salesorder WHERE salesorderid = ? LIMIT 1',
					array($soId)
				);
				if ($rsPhone && $db->num_rows($rsPhone) > 0) {
					$out['phone'] = self::firstFilled(array(
						$out['phone'],
						$db->query_result($rsPhone, 0, 'mk_customer_phone'),
					));
				}
			}

			// Địa chỉ liên hệ nằm ở vtiger_contactaddress, KHÔNG nằm ở vtiger_contactdetails.
			$rs = $db->pquery(
				'SELECT so.subject, so.accountid, so.contactid, so.potentialid,
				        COALESCE(acc.accountname, \'\') AS account_name,
				        COALESCE(acc.phone, \'\') AS account_phone,
				        COALESCE(acc.otherphone, \'\') AS account_otherphone,
				        TRIM(CONCAT(IFNULL(cd.firstname, \'\'), \' \', IFNULL(cd.lastname, \'\'))) AS contact_name,
				        COALESCE(NULLIF(cd.mobile, \'\'), cd.phone, \'\') AS contact_phone,
				        COALESCE(NULLIF(ca.mailingstreet, \'\'), \'\') AS contact_street,
				        COALESCE(NULLIF(ca.mailingcity, \'\'), \'\') AS contact_city,
				        COALESCE(NULLIF(bill.bill_street, \'\'), \'\') AS so_bill,
				        COALESCE(NULLIF(bill.bill_city, \'\'), \'\') AS so_bill_city,
				        COALESCE(NULLIF(ship.ship_street, \'\'), \'\') AS so_ship,
				        COALESCE(NULLIF(ship.ship_city, \'\'), \'\') AS so_ship_city,
				        COALESCE(NULLIF(accbill.bill_street, \'\'), \'\') AS acc_bill,
				        COALESCE(NULLIF(accbill.bill_city, \'\'), \'\') AS acc_bill_city
				 FROM vtiger_salesorder so
				 LEFT JOIN vtiger_account acc ON acc.accountid = so.accountid
				 LEFT JOIN vtiger_contactdetails cd ON cd.contactid = so.contactid
				 LEFT JOIN vtiger_contactaddress ca ON ca.contactaddressid = cd.contactid
				 LEFT JOIN vtiger_sobillads bill ON bill.sobilladdressid = so.salesorderid
				 LEFT JOIN vtiger_soshipads ship ON ship.soshipaddressid = so.salesorderid
				 LEFT JOIN vtiger_accountbillads accbill ON accbill.accountaddressid = so.accountid
				 WHERE so.salesorderid = ? LIMIT 1',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$out['name'] = self::firstFilled(array(
					$db->query_result($rs, 0, 'contact_name'),
					$db->query_result($rs, 0, 'account_name'),
					$out['name'],
					$db->query_result($rs, 0, 'subject'),
				));
				$out['phone'] = self::firstFilled(array(
					$out['phone'],
					$db->query_result($rs, 0, 'contact_phone'),
					$db->query_result($rs, 0, 'account_phone'),
					$db->query_result($rs, 0, 'account_otherphone'),
				));
				$out['address'] = self::firstFilled(array(
					$out['address'],
					self::joinAddress($db->query_result($rs, 0, 'so_bill'), $db->query_result($rs, 0, 'so_bill_city')),
					self::joinAddress($db->query_result($rs, 0, 'so_ship'), $db->query_result($rs, 0, 'so_ship_city')),
					self::joinAddress($db->query_result($rs, 0, 'contact_street'), $db->query_result($rs, 0, 'contact_city')),
					self::joinAddress($db->query_result($rs, 0, 'acc_bill'), $db->query_result($rs, 0, 'acc_bill_city')),
				));

				// SĐT/địa chỉ lấy từ cơ hội (Opp) khi đơn chưa có.
				$potentialId = (int) $db->query_result($rs, 0, 'potentialid');
				if ($potentialId > 0 && ($out['phone'] === '' || $out['address'] === '')) {
					$fromOpp = self::lookupPotentialContact($db, $potentialId);
					$out['phone'] = self::firstFilled(array($out['phone'], $fromOpp['phone']));
					$out['address'] = self::firstFilled(array($out['address'], $fromOpp['address']));
				}
			}
			$inv = $db->pquery(
				'SELECT inv.accountid, inv.contactid,
				        COALESCE(acc.accountname, \'\') AS account_name,
				        COALESCE(acc.phone, \'\') AS account_phone,
				        TRIM(CONCAT(IFNULL(cd.firstname, \'\'), \' \', IFNULL(cd.lastname, \'\'))) AS contact_name,
				        COALESCE(NULLIF(cd.mobile, \'\'), cd.phone, \'\') AS contact_phone,
				        COALESCE(NULLIF(ibill.bill_street, \'\'), \'\') AS inv_bill,
				        COALESCE(NULLIF(ibill.bill_city, \'\'), \'\') AS inv_bill_city,
				        COALESCE(NULLIF(ca.mailingstreet, \'\'), \'\') AS contact_street,
				        COALESCE(NULLIF(ca.mailingcity, \'\'), \'\') AS contact_city
				 FROM vtiger_invoice inv
				 LEFT JOIN vtiger_account acc ON acc.accountid = inv.accountid
				 LEFT JOIN vtiger_contactdetails cd ON cd.contactid = inv.contactid
				 LEFT JOIN vtiger_contactaddress ca ON ca.contactaddressid = cd.contactid
				 LEFT JOIN vtiger_invoicebillads ibill ON ibill.invoicebilladdressid = inv.invoiceid
				 WHERE inv.salesorderid = ?
				 ORDER BY inv.invoiceid DESC LIMIT 1',
				array($soId)
			);
			if ($inv && $db->num_rows($inv) > 0) {
				$out['name'] = self::firstFilled(array(
					$out['name'],
					$db->query_result($inv, 0, 'contact_name'),
					$db->query_result($inv, 0, 'account_name'),
				));
				$out['phone'] = self::firstFilled(array(
					$out['phone'],
					$db->query_result($inv, 0, 'contact_phone'),
					$db->query_result($inv, 0, 'account_phone'),
				));
				$out['address'] = self::firstFilled(array(
					$out['address'],
					self::joinAddress($db->query_result($inv, 0, 'inv_bill'), $db->query_result($inv, 0, 'inv_bill_city')),
					self::joinAddress($db->query_result($inv, 0, 'contact_street'), $db->query_result($inv, 0, 'contact_city')),
				));
			}
		} catch (Exception $e) {
			// keep whatever we already filled
		}
		$out['name'] = self::firstFilled(array(
			$out['name'],
			isset($issue['receiver']) ? $issue['receiver'] : '',
			isset($issue['receiverPerson']) ? $issue['receiverPerson'] : '',
			$cf['subject'] ?? '',
		));
		$out['address'] = self::firstFilled(array(
			$out['address'],
			isset($issue['receiverAddress']) ? $issue['receiverAddress'] : '',
		));
		return $out;
	}

	public static function prepareSaleData(CRMEntity $focus, array $payload = array()) {
		$data = SalesOrder_SaleInvoicePdf_Helper::prepareDocumentData($focus, 'SalesOrder');
		$data['doc_title'] = 'HÓA ĐƠN BÁN HÀNG';
		$data['doc_no_label'] = 'Số HĐ: ';
		$extra = self::lookupCustomerFromOrder($focus, $payload);
		$subject = trim(decode_html((string) ($focus->column_fields['subject'] ?? '')));
		if ($extra['name'] !== '' && (
			self::isBlankPrintValue($data['customer'])
			|| ($subject !== '' && strcasecmp(trim((string) $data['customer']), $subject) === 0)
		)) {
			$data['customer'] = $extra['name'];
		}
		if (self::isBlankPrintValue($data['customer_phone']) && $extra['phone'] !== '') {
			$data['customer_phone'] = $extra['phone'];
		}
		if (self::isBlankPrintValue($data['customer_address']) && $extra['address'] !== '') {
			$data['customer_address'] = $extra['address'];
		}
		$logoAbs = self::resolveLogoAbs();
		if ($logoAbs !== '') {
			$data['logo_path'] = $logoAbs;
			$data['logo_url'] = self::absoluteSiteUrl(self::LOGO_REL);
		}
		$lines = self::rebuildLines($focus, isset($data['lines']) && is_array($data['lines']) ? $data['lines'] : array());
		if (!empty($lines)) {
			$data['lines'] = $lines;
			$lineSum = 0.0;
			$lineDiscount = 0.0;
			foreach ($lines as $line) {
				$lineSum += (float) $line['total'];
				$lineDiscount += (float) ($line['discount'] ?? 0);
			}
			if ($lineSum > 0) {
				$data['sub_total'] = $lineSum;
			}
			if ((float) $data['discount'] <= 0 && $lineDiscount > 0) {
				$data['discount'] = $lineDiscount;
			}
			$payable = (float) $data['sub_total'] - (float) $data['discount'];
			if ($payable < 0) {
				$payable = 0.0;
			}
			$data['payable'] = $payable;
		}
		$data['amount_words'] = self::formatAmountWords($data['payable'], $data['amount_words'] ?? '');
		// Ghi chú của đơn hàng (mk_list_note là nguồn mới nhất) → ưu tiên cho phiếu xuất kho.
		$soId = (int) ($focus->id ?? 0);
		if ($soId > 0) {
			try {
				require_once 'modules/Invoice/helpers/OrderNotes.php';
				$note = Invoice_OrderNotes_Helper::loadSalesOrderNote($soId);
				if ($note === '') {
					$note = Invoice_OrderNotes_Helper::loadPrintNote(0, $soId);
				}
				if ($note === '') {
					// Ghi chú của báo giá gốc (terms_conditions) khi đơn hàng chưa được đồng bộ.
					$note = Invoice_OrderNotes_Helper::loadQuoteNoteFromSalesOrder($soId);
				}
				if ($note !== '') {
					$data['notes'] = $note;
				}
			} catch (Exception $e) {
				// giữ ghi chú mặc định
			}
		}

		// Phiếu hóa đơn (không giá): cùng layout, mọi số tiền = 0.
		if (!empty($payload['zeroPrices']) || !empty($payload['hidePrices'])) {
			$data = self::zeroSaleMoney($data);
		}
		return $data;
	}

	/**
	 * Đặt đơn giá / thành tiền / tổng / chiết khấu / thanh toán = 0 (giữ layout).
	 *
	 * @param array $data
	 * @return array
	 */
	protected static function zeroSaleMoney(array $data) {
		if (!empty($data['lines']) && is_array($data['lines'])) {
			foreach ($data['lines'] as $i => $line) {
				if (!is_array($line)) {
					continue;
				}
				$line['price'] = 0;
				$line['total'] = 0;
				$line['discount'] = 0;
				$data['lines'][$i] = $line;
			}
		}
		$data['sub_total'] = 0;
		$data['discount'] = 0;
		$data['payable'] = 0;
		$data['amount_words'] = self::formatAmountWords(0, '');
		if ($data['amount_words'] === '') {
			$data['amount_words'] = '(Không đồng chẵn)';
		}
		return $data;
	}

	protected static function ensureTcpdf() {
		if (class_exists('TCPDF')) {
			return;
		}
		$root = dirname(__DIR__, 3);
		foreach (array(
			$root . '/vendor/tecnickcom/tcpdf/tcpdf.php',
			$root . '/vendor/autoload.php',
			$root . '/vtiger-prod/tecnickcom/tcpdf/tcpdf.php',
			$root . '/libraries/tcpdf/tcpdf.php',
			'vendor/tecnickcom/tcpdf/tcpdf.php',
			'vendor/autoload.php',
			'vtlib/Vtiger/PDF/PDFGenerator.php',
		) as $path) {
			if (!is_readable($path)) {
				continue;
			}
			require_once $path;
			if (class_exists('TCPDF')) {
				return;
			}
		}
		throw new Exception('TCPDF không khả dụng — không tạo được PDF.');
	}

	protected static function buildHtml(array $data, $autoPrint = false) {
		$rows = '';
		if (empty($data['lines'])) {
			$rows = '<tr><td colspan="4" class="empty">Chưa có hàng hóa trong đơn hàng.</td></tr>';
		} else {
			foreach ($data['lines'] as $line) {
				$rows .= '<tr class="item">'
					. '<td class="name">' . self::h(self::lineDisplayName($line))
						. '<span class="price">' . self::h(self::money($line['price'])) . '</span></td>'
					. '<td class="c">' . self::h(self::fmtQty($line['qty'])) . '</td>'
					. '<td class="r">' . self::h(self::money($line['total'])) . '</td>'
					. '<td class="note">' . self::h(self::lineNote($line)) . '</td>'
					. '</tr>';
			}
		}

		$logo = '';
		if (!empty($data['logo_url'])) {
			$logo = '<img class="logo" src="' . self::h($data['logo_url']) . '" alt="TDB" />';
		}

		$autoScript = '';
		if ($autoPrint) {
			$autoScript = '<script>window.addEventListener("load",function(){setTimeout(function(){try{document.title=" ";window.focus();window.print();}catch(e){}},180);});</script>';
		}

		$baseHref = self::absoluteSiteUrl('');
		return '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"/>'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"/>'
			. '<base href="' . self::h(rtrim($baseHref, '/') . '/') . '"/>'
			. '<title>HÓA ĐƠN BÁN HÀNG</title>'
			. '<style>
@page{size:A4;margin:12mm}
*{box-sizing:border-box}
html,body{margin:0;padding:0;background:#fff;color:#111}
body{font:13px/1.45 Arial,Helvetica,sans-serif;padding:8mm}
.sheet{max-width:720px;margin:0 auto}
.head{text-align:center;margin-bottom:8px}
.logo{width:148px;height:auto;object-fit:contain;display:block;margin:0 auto 6px}
.company{font-size:16px;font-weight:700;margin:0 0 4px}
.meta{margin:0;font-size:12.5px}
.title{text-align:center;font-size:20px;font-weight:800;letter-spacing:.03em;margin:14px 0 6px}
.docno,.date{text-align:center;margin:0 0 3px;font-size:13.5px}
.info{margin:12px 0 10px}
.info p{margin:0 0 3px}
table{width:100%;border-collapse:collapse;margin-top:4px}
th,td{padding:6px 4px;vertical-align:top}
thead th{border-top:1px solid #222;border-bottom:1px solid #222;font-weight:700;font-size:13px}
td.name{width:52%}
td.name .price{display:block;margin-top:2px;text-align:left;color:#222;font-size:12.5px;font-weight:700}
td.note{width:18%;font-size:12px;color:#333}
td.c,th.c{text-align:center}
td.r,th.r{text-align:right}
tr.item td{border-bottom:1px dashed #999}
td.empty{text-align:center;padding:14px;border-bottom:1px solid #222}
.totals{width:100%;margin-top:10px}
.totals-row{display:flex;justify-content:flex-end;gap:18px;margin:3px 0;font-size:13.5px}
.totals-row .lab{min-width:150px;text-align:right;font-weight:700}
.totals-row .val{min-width:110px;text-align:right}
.totals-row.is-pay .val{font-weight:700}
.words{margin:10px 0 0;font-style:italic}
.docnote{margin:10px 0 0;font-size:13px;white-space:pre-wrap}
.thanks{text-align:center;margin:22px 0 0;font-style:italic;font-size:14px}
@media print{
body{padding:0}
.sheet{max-width:none}
}
</style></head><body><div class="sheet">'
			. '<div class="head">' . $logo
			. '<p class="company">' . self::h($data['company_name']) . '</p>'
			. '<p class="meta">Địa chỉ: ' . self::h($data['company_address']) . '</p>'
			. '<p class="meta">Điện thoại: ' . self::h($data['company_phone']) . '</p>'
			. '</div>'
			. '<h1 class="title">' . self::h($data['doc_title']) . '</h1>'
			. '<p class="docno">' . self::h($data['doc_no_label'] . $data['doc_no']) . '</p>'
			. '<p class="date">' . self::h($data['date_label']) . '</p>'
			. '<div class="info">'
			. '<p>Khách hàng: ' . self::h($data['customer']) . '</p>'
			. '<p>SĐT: ' . self::h($data['customer_phone']) . '</p>'
			. '<p>Địa chỉ: ' . self::h($data['customer_address']) . '</p>'
			. (!empty($data['notes']) ? '<p>Ghi chú: ' . nl2br(self::h($data['notes']), false) . '</p>' : '')
			. '</div>'
			. '<table><thead><tr>'
			. '<th>Tên hàng<br/>Đơn giá</th><th class="c">SL</th><th class="r">Thành tiền</th><th>Ghi chú</th>'
			. '</tr></thead><tbody>' . $rows . '</tbody></table>'
			. '<div class="totals">'
			. '<div class="totals-row"><span class="lab">Tổng tiền hàng:</span><span class="val">' . self::h(self::money($data['sub_total'])) . '</span></div>'
			. '<div class="totals-row"><span class="lab">Chiết khấu:</span><span class="val">' . self::h(self::money($data['discount'])) . '</span></div>'
			. '<div class="totals-row is-pay"><span class="lab">Tổng thanh toán:</span><span class="val">' . self::h(self::money($data['payable'])) . '</span></div>'
			. '</div>'
			. (!empty($data['amount_words']) ? '<p class="words">' . self::h($data['amount_words']) . '</p>' : '')
			. '<p class="thanks">Cảm ơn và hẹn gặp lại!</p>'
			. '</div>' . $autoScript . '</body></html>';
	}

	protected static function buildPdf(array $data) {
		self::ensureTcpdf();
		$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetCreator('TDB');
		$pdf->SetAuthor((string) $data['company_name']);
		$pdf->SetTitle('HÓA ĐƠN BÁN HÀNG ' . (string) $data['doc_no']);
		$pdf->SetMargins(16, 12, 16);
		$pdf->SetAutoPageBreak(true, 14);
		$pdf->AddPage();

		$font = 'dejavusans';
		try {
			$pdf->SetFont($font, '', 10);
		} catch (Exception $e) {
			$font = 'helvetica';
			$pdf->SetFont($font, '', 10);
		}

		$margins = $pdf->getMargins();
		$pageW = $pdf->getPageWidth() - $margins['left'] - $margins['right'];
		$x = $margins['left'];
		$y = $pdf->GetY();

		$logoPath = (string) ($data['logo_path'] ?? '');
		if ($logoPath !== '' && is_readable($logoPath)) {
			$logoW = 42;
			$pdf->Image($logoPath, ($pdf->getPageWidth() - $logoW) / 2, $y, $logoW, 0, 'PNG', '', '', false, 300);
			$pdf->SetY($y + 32);
		}

		$pdf->SetFont($font, 'B', 12);
		$pdf->Cell($pageW, 6, self::utf($data['company_name']), 0, 1, 'C');
		$pdf->SetFont($font, '', 9);
		$pdf->MultiCell($pageW, 5, self::utf('Địa chỉ: ' . $data['company_address']), 0, 'C', false, 1);
		$pdf->Cell($pageW, 5, self::utf('Điện thoại: ' . $data['company_phone']), 0, 1, 'C');
		$pdf->Ln(3);

		$pdf->SetFont($font, 'B', 14);
		$pdf->Cell($pageW, 8, self::utf($data['doc_title']), 0, 1, 'C');
		$pdf->SetFont($font, '', 11);
		$pdf->Cell($pageW, 6, self::utf($data['doc_no_label'] . $data['doc_no']), 0, 1, 'C');
		$pdf->Cell($pageW, 6, self::utf($data['date_label']), 0, 1, 'C');
		$pdf->Ln(3);

		$pdf->SetFont($font, '', 10);
		$pdf->MultiCell($pageW, 5.5, self::utf('Khách hàng: ' . $data['customer']), 0, 'L', false, 1);
		$pdf->MultiCell($pageW, 5.5, self::utf('SĐT: ' . $data['customer_phone']), 0, 'L', false, 1);
		$pdf->MultiCell($pageW, 5.5, self::utf('Địa chỉ: ' . $data['customer_address']), 0, 'L', false, 1);
		// Ghi chú (Báo giá → Đơn hàng → Trạng thái đơn hàng → Xuất kho) nằm ngay dưới địa chỉ.
		$docNote = trim((string) (isset($data['notes']) ? $data['notes'] : ''));
		if ($docNote !== '') {
			$pdf->SetFont($font, 'B', 10);
			$pdf->Cell($pageW, 5.5, self::utf('Ghi chú:'), 0, 1, 'L');
			$pdf->SetFont($font, '', 10);
			$pdf->MultiCell($pageW, 5, self::utf($docNote), 0, 'L', false, 1);
		}
		$pdf->Ln(2);

		$colName = $pageW * 0.46;
		$colQty = $pageW * 0.10;
		$colTotal = $pageW * 0.20;
		$colNote = $pageW * 0.24;
		$lineY = $pdf->GetY();
		$pdf->SetDrawColor(34, 34, 34);
		$pdf->Line($x, $lineY, $x + $pageW, $lineY);
		$pdf->SetFont($font, 'B', 10);
		// Cột ngoài cùng bên trái: Tên hàng ở trên, Đơn giá ở dưới.
		$pdf->MultiCell($colName, 7, self::utf("Tên hàng\nĐơn giá"), 0, 'L', false, 1, $x, $lineY, true, 0, false, true, 0, 'T', false);
		$pdf->Cell($colQty, 7, self::utf('SL'), 0, 0, 'C');
		$pdf->Cell($colTotal, 7, self::utf('Thành tiền'), 0, 0, 'R');
		$pdf->Cell($colNote, 7, self::utf('Ghi chú'), 0, 1, 'L');
		$lineY = $pdf->GetY();
		$pdf->Line($x, $lineY, $x + $pageW, $lineY);

		$pdf->SetFont($font, '', 10);
		if (empty($data['lines'])) {
			$pdf->Cell($pageW, 10, self::utf('Chưa có hàng hóa trong đơn hàng.'), 0, 1, 'C');
		} else {
			foreach ($data['lines'] as $line) {
				if ($pdf->GetY() > 265) {
					$pdf->AddPage();
				}
				$name = self::lineDisplayName($line);
				$note = self::lineNote($line);
				$startY = $pdf->GetY();

				// Tên hàng nằm trên, đơn giá nằm ngay dưới — cùng cột ngoài cùng bên trái.
				$nameH = $pdf->getStringHeight($colName, self::utf($name));
				$priceH = 5;
				$rowH = max(6, $nameH + $priceH);

				$pdf->SetXY($x, $startY);
				$pdf->MultiCell($colName, $nameH, self::utf($name), 0, 'L', false, 1, $x, $startY, true, 0, false, true, 0, 'T', false);
				// Đơn giá căn trái → nằm sát mép trái ngoài cùng.
				$pdf->SetXY($x, $startY + $nameH);
				$pdf->Cell($colName, $priceH, self::utf(self::money($line['price'])), 0, 0, 'L');

				// SL / Thành tiền nằm cùng hàng với đơn giá.
				$bottomY = $startY + $rowH - $priceH;
				$pdf->SetXY($x + $colName, $bottomY);
				$pdf->Cell($colQty, $priceH, self::utf(self::fmtQty($line['qty'])), 0, 0, 'C');
				$pdf->Cell($colTotal, $priceH, self::utf(self::money($line['total'])), 0, 0, 'R');

				// Ghi chú.
				$noteX = $x + $colName + $colQty + $colTotal;
				$pdf->SetXY($noteX, $startY);
				if ($note !== '') {
					$pdf->MultiCell($colNote, $rowH, self::utf($note), 0, 'L', false, 1, $noteX, $startY, true, 0, false, true, 0, 'T', false);
				}

				$pdf->SetY($startY + $rowH);
				$dashY = $pdf->GetY();
				$pdf->SetDrawColor(160, 160, 160);
				$pdf->SetLineStyle(array('width' => 0.2, 'dash' => '1,1'));
				$pdf->Line($x, $dashY, $x + $pageW, $dashY);
				$pdf->SetLineStyle(array('width' => 0.2, 'dash' => 0));
				$pdf->SetDrawColor(34, 34, 34);
			}
		}

		$pdf->Ln(4);
		$pdf->SetFont($font, 'B', 10);
		$labelW = $pageW * 0.62;
		$valueW = $pageW * 0.38;
		foreach (array(
			array('Tổng tiền hàng:', $data['sub_total'], false),
			array('Chiết khấu:', $data['discount'], false),
			array('Tổng thanh toán:', $data['payable'], true),
		) as $row) {
			$pdf->SetFont($font, 'B', $row[2] ? 11 : 10);
			$pdf->Cell($labelW, 6, self::utf($row[0]), 0, 0, 'R');
			$pdf->Cell($valueW, 6, self::utf(self::money($row[1])), 0, 1, 'R');
		}

		if (!empty($data['amount_words'])) {
			$pdf->Ln(2);
			$pdf->SetFont($font, 'I', 10);
			$pdf->MultiCell($pageW, 5, self::utf($data['amount_words']), 0, 'L', false, 1);
		}

		$pdf->Ln(8);
		$pdf->SetFont($font, 'I', 11);
		$pdf->Cell($pageW, 6, self::utf('Cảm ơn và hẹn gặp lại!'), 0, 1, 'C');
		return $pdf;
	}
}
