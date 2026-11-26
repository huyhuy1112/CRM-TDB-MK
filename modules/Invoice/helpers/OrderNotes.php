<?php
/*+***********************************************************************************
 * Invoice notes: Ghi chú (print) vs Lưu ý (Sales → warehouse, not printed).
 *************************************************************************************/

class Invoice_OrderNotes_Helper {

	const WH_NOTE_FIELD = 'mk_wh_note';

	public static function ensureColumns() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		try {
			$db = PearDatabase::getInstance();
			self::ensureTextColumn($db, 'vtiger_invoice', self::WH_NOTE_FIELD);
			self::ensureTextColumn($db, 'vtiger_salesorder', self::WH_NOTE_FIELD);
			self::ensureTextColumn($db, 'vtiger_salesorder', 'mk_list_note');
		} catch (Exception $e) {
			$done = false;
		}
	}

	protected static function tableHasColumn(PearDatabase $db, $table, $column, $refresh = false) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (!$refresh && array_key_exists($key, $cache)) {
			return $cache[$key];
		}
		$cols = $db->pquery('SHOW COLUMNS FROM ' . $table . ' LIKE ?', array($column));
		$cache[$key] = ($cols && $db->num_rows($cols) > 0);
		return $cache[$key];
	}

	protected static function ensureTextColumn(PearDatabase $db, $table, $column) {
		if (self::tableHasColumn($db, $table, $column)) {
			return;
		}
		try {
			$db->pquery('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' TEXT NULL', array());
		} catch (Exception $e) {
			return;
		}
		self::tableHasColumn($db, $table, $column, true);
	}

	public static function cleanPlainText($value) {
		$value = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
		$value = str_replace(array("\r\n", "\r"), "\n", $value);
		return trim($value);
	}

	/**
	 * Chuyển HTML (rich-text của CKEditor) về text thuần cho header "Ghi chú".
	 * Bỏ chữ ký mặc định + các tiêu đề mẫu (1. Thông tin sản phẩm / 2. Điều khoản…)
	 * để chỉ giữ lại phần ghi chú người dùng tự nhập.
	 */
	public static function htmlToNoteText($html) {
		$html = (string) $html;
		if (trim($html) === '') {
			return '';
		}
		if (class_exists('Quotes_QuoteBaService_Helper')) {
			$html = Quotes_QuoteBaService_Helper::stripSignatureFromTermsHtml($html);
		} elseif (file_exists('modules/Quotes/helpers/QuoteBaService.php')) {
			require_once 'modules/Quotes/helpers/QuoteBaService.php';
			$html = Quotes_QuoteBaService_Helper::stripSignatureFromTermsHtml($html);
		}
		if (function_exists('decode_html')) {
			$html = decode_html($html);
		}
		$html = preg_replace('/<li[^>]*>/i', "\n- ", $html);
		$html = preg_replace('/<\/li>/i', "\n", $html);
		$html = preg_replace('/<\/(p|div|h[1-6]|td|th|tr|table)>/i', "\n", $html);
		$html = preg_replace('/<br\s*\/?>/i', "\n", $html);
		$html = strip_tags($html);
		$html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$html = preg_replace("/\r\n|\r/", "\n", $html);
		$html = preg_replace("/[ \t]+/", ' ', $html);
		$html = preg_replace("/\n{3,}/", "\n\n", $html);
		$html = trim($html);

		// Bỏ tiêu đề mẫu của báo giá (nếu user vẫn dùng template cũ).
		$html = preg_replace('/^\s*1\.\s*Thông tin sản phẩm:.*$/ium', '', $html);
		$html = preg_replace('/^\s*2\.\s*Điều khoản.*$/ium', '', $html);
		$html = preg_replace('/^\s*3\.\s*Thời gian thực hiện.*$/ium', '', $html);
		$html = preg_replace('/^\s*4\.\s*Chú ý:.*$/ium', '', $html);
		return trim($html);
	}

	/**
	 * Trích "Ghi chú" của báo giá từ 2 nguồn:
	 * - terms_conditions: ô "Ghi chú" trong form Sửa báo giá (CKEditor).
	 * - description: ô "Ghi chú" trong dropdown list báo giá.
	 */
	public static function extractQuoteNote($termsHtml, $description = '') {
		$candidates = array();
		if ($termsHtml !== null && $termsHtml !== '') {
			$candidates[] = self::htmlToNoteText($termsHtml);
		}
		if ($description !== null && $description !== '') {
			$candidates[] = self::htmlToNoteText($description);
		}
		foreach ($candidates as $candidate) {
			$candidate = trim((string) $candidate);
			if ($candidate !== '') {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Đọc ghi chú của 1 báo giá (terms_conditions trước, description sau).
	 */
	public static function loadQuoteNote($quoteId) {
		$quoteId = (int) $quoteId;
		if ($quoteId <= 0) {
			return '';
		}
		try {
			$db = PearDatabase::getInstance();
			$rs = $db->pquery(
				'SELECT terms_conditions FROM vtiger_quotes WHERE quoteid = ?',
				array($quoteId)
			);
			$terms = '';
			if ($rs && $db->num_rows($rs) > 0) {
				$terms = (string) $db->query_result($rs, 0, 'terms_conditions');
			}
			$desc = '';
			$rs = $db->pquery(
				'SELECT description FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
				array($quoteId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$desc = (string) $db->query_result($rs, 0, 'description');
			}
			return self::extractQuoteNote($terms, $desc);
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
	}

	/**
	 * Đọc ghi chú người tự nhập trên phiếu xuất kho (vtiger_goodsissue.note).
	 * Đây là ghi chú riêng của kho, KHÔNG phải ghi chú đơn hàng.
	 */
	public static function loadGoodsIssueNote($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		try {
			$db = PearDatabase::getInstance();
			if (!self::tableHasColumn($db, 'vtiger_goodsissue', 'note')) {
				return '';
			}
			$rs = $db->pquery(
				'SELECT note FROM vtiger_goodsissue WHERE salesorder_id = ? AND deleted = 0 ORDER BY issueid DESC LIMIT 1',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$note = self::cleanPlainText($db->query_result($rs, 0, 'note'));
				if ($note !== '' && !self::looksLikeLegalFooter($note)) {
					return $note;
				}
			}
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
		return '';
	}

	/**
	 * Header Ghi chú must not reuse the printed legal footer.
	 */
	public static function sanitizePrintHeaderNotes($notes) {
		$notes = self::cleanPlainText($notes);
		if ($notes === '') {
			return '';
		}
		$notes = preg_replace('/^\s*Lưu ý\s*:\s*/iu', '', $notes);
		if (preg_match('/Khi nhận hàng/u', $notes) || preg_match('/Về đơn hàng/u', $notes)) {
			$notes = preg_replace('/Khi nhận hàng\s*:[^\n]*/u', '', $notes);
			$notes = preg_replace('/Về đơn hàng\s*:[^\n]*/u', '', $notes);
		}
		$notes = trim(preg_replace("/\n{3,}/", "\n\n", $notes));
		return $notes;
	}

	protected static function looksLikeLegalFooter($notes) {
		return (bool) (preg_match('/Khi nhận hàng/u', (string) $notes) || preg_match('/Về đơn hàng/u', (string) $notes));
	}

	public static function resolveSalesOrderId($invoiceId, $hint = 0) {
		$soId = (int) $hint;
		if ($soId > 0) {
			return $soId;
		}
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return 0;
		}
		$db = PearDatabase::getInstance();
		$rs = $db->pquery('SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
		if ($rs && $db->num_rows($rs) > 0) {
			return (int) $db->query_result($rs, 0, 'salesorderid');
		}
		return 0;
	}

	/**
	 * Tìm invoice đã tạo từ 1 đơn hàng (ngược chiều resolveSalesOrderId).
	 */
	public static function resolveInvoiceIdFromSalesOrder($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return 0;
		}
		try {
			$db = PearDatabase::getInstance();
			$rs = $db->pquery(
				'SELECT invoiceid FROM vtiger_invoice WHERE salesorderid = ? ORDER BY invoiceid DESC LIMIT 1',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				return (int) $db->query_result($rs, 0, 'invoiceid');
			}
		} catch (Exception $e) {
			return 0;
		}
		return 0;
	}

	/**
	 * Lấy "Lưu ý" mới nhất — ưu tiên mk_wh_note (invoice → salesorder),
	 * sau đó mới tới goodsissue.note (ghi lúc tạo phiếu xuất kho).
	 */
	public static function loadWhNote($invoiceId, $soId = 0) {
		self::ensureColumns();
		$db = PearDatabase::getInstance();
		$invoiceId = (int) $invoiceId;
		$soId = self::resolveSalesOrderId($invoiceId, $soId);

		// Nếu chỉ có đơn hàng → tra invoice tương ứng để đọc mk_wh_note mới nhất.
		if ($invoiceId <= 0 && $soId > 0) {
			$invoiceId = self::resolveInvoiceIdFromSalesOrder($soId);
		}

		if ($invoiceId > 0 && self::tableHasColumn($db, 'vtiger_invoice', self::WH_NOTE_FIELD)) {
			$rs = $db->pquery(
				'SELECT ' . self::WH_NOTE_FIELD . ' FROM vtiger_invoice WHERE invoiceid = ?',
				array($invoiceId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$note = self::cleanPlainText($db->query_result($rs, 0, self::WH_NOTE_FIELD));
				if ($note !== '') {
					return $note;
				}
			}
		}

		if ($soId > 0) {
			if (self::tableHasColumn($db, 'vtiger_salesorder', self::WH_NOTE_FIELD)) {
				$rs = $db->pquery(
					'SELECT ' . self::WH_NOTE_FIELD . ' FROM vtiger_salesorder WHERE salesorderid = ?',
					array($soId)
				);
				if ($rs && $db->num_rows($rs) > 0) {
					$note = self::cleanPlainText($db->query_result($rs, 0, self::WH_NOTE_FIELD));
					if ($note !== '') {
						return $note;
					}
				}
			}

			if (self::tableHasColumn($db, 'vtiger_goodsissue', 'note')) {
				$rs = $db->pquery(
					'SELECT note FROM vtiger_goodsissue WHERE salesorder_id = ? AND deleted = 0 ORDER BY issueid DESC LIMIT 1',
					array($soId)
				);
				if ($rs && $db->num_rows($rs) > 0) {
					$note = self::cleanPlainText($db->query_result($rs, 0, 'note'));
					if ($note !== '' && !preg_match('/^Tự động tạo từ Đơn hàng/u', $note) && !self::looksLikeLegalFooter($note)) {
						return $note;
					}
				}
			}

			if (self::tableHasColumn($db, 'vtiger_salesorder', 'mk_list_note')) {
				$rs = $db->pquery(
					'SELECT mk_list_note FROM vtiger_salesorder WHERE salesorderid = ?',
					array($soId)
				);
				if ($rs && $db->num_rows($rs) > 0) {
					$note = self::cleanPlainText($db->query_result($rs, 0, 'mk_list_note'));
					if ($note !== '' && !self::looksLikeLegalFooter($note)) {
						return $note;
					}
				}
			}
		}

		return '';
	}

	/**
	 * Ghi chú chuẩn của đơn hàng: ưu tiên mk_list_note (ô "Ghi chú" ở list Đơn hàng),
	 * sau đó mới tới description (ô "Ghi chú" dùng để in phiếu).
	 */
	public static function loadSalesOrderNote($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		self::ensureColumns();
		$db = PearDatabase::getInstance();
		if (self::tableHasColumn($db, 'vtiger_salesorder', 'mk_list_note')) {
			$rs = $db->pquery(
				'SELECT mk_list_note FROM vtiger_salesorder WHERE salesorderid = ?',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$note = self::cleanPlainText($db->query_result($rs, 0, 'mk_list_note'));
				if ($note !== '') {
					return $note;
				}
			}
		}
		$note = self::loadPrintNote(0, $soId);
		if ($note !== '') {
			return $note;
		}
		// Fallback: ghi chú của báo giá gốc (terms_conditions) — trường hợp đơn hàng
		// được tạo từ báo giá mà ghi chú chưa kịp đồng bộ sang description/mk_list_note.
		return self::loadQuoteNoteFromSalesOrder($soId);
	}

	/**
	 * Đọc ghi chú của báo giá gốc (terms_conditions) qua quan hệ quoteid của đơn hàng.
	 */
	public static function loadQuoteNoteFromSalesOrder($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		try {
			$db = PearDatabase::getInstance();
			$rs = $db->pquery(
				'SELECT quoteid FROM vtiger_salesorder WHERE salesorderid = ?',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$quoteId = (int) $db->query_result($rs, 0, 'quoteid');
				if ($quoteId > 0) {
					return self::loadQuoteNote($quoteId);
				}
			}
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
		return '';
	}

	/**
	 * Lưu ghi chú của đơn hàng (1 nguồn duy nhất: mk_list_note + description)
	 * rồi đẩy tiếp xuống Trạng thái đơn hàng và phiếu xuất kho.
	 */
	public static function saveSalesOrderNote($soId, $note) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		self::ensureColumns();
		$note = self::sanitizePrintHeaderNotes(self::cleanPlainText($note));
		$db = PearDatabase::getInstance();
		$db->pquery(
			'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
			array($note, date('Y-m-d H:i:s'), $soId)
		);
		if (self::tableHasColumn($db, 'vtiger_salesorder', 'mk_list_note')) {
			$db->pquery(
				'UPDATE vtiger_salesorder SET mk_list_note = ? WHERE salesorderid = ?',
				array($note, $soId)
			);
		}
		self::pushNoteDownstream($soId, $note);
		return $note;
	}

	/**
	 * Đẩy ghi chú của đơn hàng xuống Trạng thái đơn hàng (Invoice) và phiếu xuất kho.
	 * Không đụng tới "Lưu ý" (mk_wh_note) — đó là ô nhắn riêng cho kho.
	 */
	public static function pushNoteDownstream($soId, $note = null) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return;
		}
		self::ensureColumns();
		$db = PearDatabase::getInstance();
		if ($note === null) {
			$note = self::loadSalesOrderNote($soId);
		}
		$note = self::sanitizePrintHeaderNotes(self::cleanPlainText($note));

		// 1) Trạng thái đơn hàng (Invoice).
		$invoiceId = self::resolveInvoiceIdFromSalesOrder($soId);
		if ($invoiceId > 0) {
			$db->pquery(
				'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
				array($note, date('Y-m-d H:i:s'), $invoiceId)
			);
		}

		// 2) Phiếu xuất kho (goodsissue) — lưu bản in trong mk_meta_json.
		self::pushPrintNoteToGoodsIssues($soId, $note);
	}

	/**
	 * Ghi bản in của ghi chú vào mk_meta_json.printNote của phiếu xuất kho.
	 */
	public static function pushPrintNoteToGoodsIssues($soId, $note) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return;
		}
		$db = PearDatabase::getInstance();
		if (!self::tableHasColumn($db, 'vtiger_goodsissue', 'mk_meta_json')) {
			return;
		}
		$note = self::sanitizePrintHeaderNotes(self::cleanPlainText($note));
		$rs = $db->pquery(
			'SELECT issueid, mk_meta_json FROM vtiger_goodsissue WHERE salesorder_id = ? AND deleted = 0 ORDER BY issueid DESC',
			array($soId)
		);
		if (!$rs || $db->num_rows($rs) < 1) {
			return;
		}
		for ($i = 0; $i < $db->num_rows($rs); $i++) {
			$issueId = (int) $db->query_result($rs, $i, 'issueid');
			$meta = json_decode((string) $db->query_result($rs, $i, 'mk_meta_json'), true);
			if (!is_array($meta)) {
				$meta = array();
			}
			$meta['printNote'] = $note;
			$db->pquery(
				'UPDATE vtiger_goodsissue SET mk_meta_json = ? WHERE issueid = ?',
				array(json_encode($meta, JSON_UNESCAPED_UNICODE), $issueId)
			);
		}
	}

	public static function loadPrintNote($invoiceId, $soId = 0) {
		$db = PearDatabase::getInstance();
		$invoiceId = (int) $invoiceId;
		$soId = self::resolveSalesOrderId($invoiceId, $soId);
		if ($invoiceId > 0) {
			$rs = $db->pquery(
				'SELECT description FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
				array($invoiceId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$note = self::sanitizePrintHeaderNotes($db->query_result($rs, 0, 'description'));
				if ($note !== '') {
					return $note;
				}
			}
		}
		if ($soId > 0) {
			$rs = $db->pquery(
				'SELECT description FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$note = self::sanitizePrintHeaderNotes($db->query_result($rs, 0, 'description'));
				if ($note !== '') {
					return $note;
				}
			}
			// Fallback: terms_conditions của đơn hàng (copy từ báo giá khi xác nhận).
			$note = self::loadSalesOrderTermsNote($soId);
			if ($note !== '') {
				return $note;
			}
		}
		return '';
	}

	/**
	 * Đọc terms_conditions của đơn hàng và quy về text thuần (bỏ mẫu/HTML).
	 */
	public static function loadSalesOrderTermsNote($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		try {
			$db = PearDatabase::getInstance();
			$rs = $db->pquery(
				'SELECT terms_conditions FROM vtiger_salesorder WHERE salesorderid = ?',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				return self::htmlToNoteText((string) $db->query_result($rs, 0, 'terms_conditions'));
			}
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
		return '';
	}

	public static function saveNotes($invoiceId, $printNote, $whNote, $soId = 0) {
		self::ensureColumns();
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			throw new Exception('Thiếu hóa đơn.');
		}
		$printNote = self::sanitizePrintHeaderNotes($printNote);
		$whNote = self::cleanPlainText($whNote);
		$soId = self::resolveSalesOrderId($invoiceId, $soId);
		$db = PearDatabase::getInstance();

		$db->pquery(
			'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
			array($printNote, date('Y-m-d H:i:s'), $invoiceId)
		);
		if (self::tableHasColumn($db, 'vtiger_invoice', self::WH_NOTE_FIELD)) {
			$db->pquery(
				'UPDATE vtiger_invoice SET ' . self::WH_NOTE_FIELD . ' = ? WHERE invoiceid = ?',
				array($whNote, $invoiceId)
			);
		}

		if ($soId > 0) {
			$db->pquery(
				'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
				array($printNote, date('Y-m-d H:i:s'), $soId)
			);
			// Ô "Ghi chú" ở Đơn hàng dùng mk_list_note — giữ 1 nguồn để list & phiếu khớp nhau.
			if (self::tableHasColumn($db, 'vtiger_salesorder', 'mk_list_note')) {
				$db->pquery(
					'UPDATE vtiger_salesorder SET mk_list_note = ? WHERE salesorderid = ?',
					array($printNote, $soId)
				);
			}
			if (self::tableHasColumn($db, 'vtiger_salesorder', self::WH_NOTE_FIELD)) {
				$db->pquery(
					'UPDATE vtiger_salesorder SET ' . self::WH_NOTE_FIELD . ' = ? WHERE salesorderid = ?',
					array($whNote, $soId)
				);
			}
		}

		// Đồng bộ bản in của ghi chú xuống phiếu xuất kho (mk_meta_json.printNote).
		self::pushPrintNoteToGoodsIssues($soId, $printNote);

		// Đồng bộ phiếu xuất kho (goodsissue) — ghi kể cả khi lưu ý rỗng để xoá note cũ.
		$updatedIssues = 0;
		if (self::tableHasColumn($db, 'vtiger_goodsissue', 'note')) {
			if ($soId > 0) {
				$db->pquery(
					'UPDATE vtiger_goodsissue SET note = ? WHERE salesorder_id = ? AND deleted = 0',
					array($whNote, $soId)
				);
				$updatedIssues = 1;
			} else {
				// Không có đơn hàng → thử tìm qua invoice.
				$rs = $db->pquery(
					'SELECT issueid FROM vtiger_goodsissue WHERE deleted = 0 AND (issueid = ? OR salesorder_id IN (SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?)) LIMIT 1',
					array($invoiceId, $invoiceId)
				);
				if ($rs && $db->num_rows($rs) > 0) {
					$db->pquery(
						'UPDATE vtiger_goodsissue SET note = ? WHERE deleted = 0 AND (issueid = ? OR salesorder_id IN (SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?))',
						array($whNote, $invoiceId, $invoiceId)
					);
					$updatedIssues = 1;
				}
			}
		}

		return array(
			'description' => $printNote,
			'mk_wh_note' => $whNote,
			'salesorder_id' => $soId,
			'goodsissue_updated' => $updatedIssues,
		);
	}
}
