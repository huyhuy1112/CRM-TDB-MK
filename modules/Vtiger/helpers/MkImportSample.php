<?php
/*+***********************************************************************************
 * Helper dùng chung cho các action "Tải file mẫu" (CSV) của module Nhập dữ liệu.
 *
 * Mục đích:
 *  - Xóa sạch output buffer (index.php + csrf-magic đang ob_start) để nội dung CSV
 *    không bị dính HTML/notice/warning phía trước.
 *  - Gửi đúng header: Content-Type text/csv + Content-Disposition attachment + Content-Length.
 *  - exit ngay sau khi ghi dữ liệu để framework không ghi thêm HTML phía sau file.
 *
 *************************************************************************************/

class Vtiger_MkImportSample_Helper {

	/**
	 * Stream CSV tải xuống cho người dùng rồi kết thúc request.
	 *
	 * @param string $fileName  Tên file (sẽ tự ép về ASCII-safe + BOM cho Excel)
	 * @param array  $headers   Dòng tiêu đề
	 * @param array  $rows      Các dòng dữ liệu
	 * @return void
	 */
	public static function streamCsv($fileName, array $headers, array $rows) {
		$csv = self::buildCsv($headers, $rows);
		$fileName = self::sanitizeFileName($fileName);

		// Dọn buffer trước khi set header để tránh "headers already sent".
		self::flushOutputBuffers();

		header('Content-Description: File Transfer');
		header('Content-Type: text/csv; charset=UTF-8');
		header('Content-Disposition: attachment; filename="' . $fileName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName));
		header('Content-Transfer-Encoding: binary');
		header('Content-Length: ' . strlen($csv));
		header('Cache-Control: private, max-age=0, must-revalidate');
		header('Pragma: public');

		echo $csv;
		exit;
	}

	/**
	 * Dựng nội dung CSV (UTF-8 BOM để Excel đọc đúng tiếng Việt).
	 *
	 * @param array $headers
	 * @param array $rows
	 * @return string
	 */
	protected static function buildCsv(array $headers, array $rows) {
		$handle = fopen('php://temp', 'r+');
		if ($handle === false) {
			return '';
		}
		fwrite($handle, "\xEF\xBB\xBF");
		if (count($headers) > 0) {
			fputcsv($handle, array_values($headers));
		}
		foreach ($rows as $row) {
			fputcsv($handle, array_values((array) $row));
		}
		rewind($handle);
		$csv = stream_get_contents($handle);
		fclose($handle);
		return $csv === false ? '' : $csv;
	}

	/**
	 * Bỏ toàn bộ output buffer đang mở (do index.php và csrf-magic ob_start).
	 *
	 * @return void
	 */
	protected static function flushOutputBuffers() {
		if (function_exists('ini_set')) {
			@ini_set('zlib.output_compression', 'Off');
		}
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
	}

	/**
	 * Làm sạch tên file để header Content-Disposition không bị hỏng.
	 *
	 * @param string $fileName
	 * @return string
	 */
	protected static function sanitizeFileName($fileName) {
		$fileName = (string) $fileName;
		$fileName = str_replace(array('"', "\r", "\n", '\\'), '', $fileName);
		$clean = preg_replace('/[^\x20-\x7E]/u', '_', $fileName);
		if ($clean === null || $clean === '') {
			$clean = preg_replace('/[^\x20-\x7E]/', '_', $fileName);
		}
		$clean = trim((string) $clean);
		return $clean !== '' ? $clean : 'Import_Sample.csv';
	}
}
