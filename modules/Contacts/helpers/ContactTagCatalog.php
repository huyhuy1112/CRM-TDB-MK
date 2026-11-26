<?php
/*+***********************************************************************************
 * Contact tag whitelist — BA Excel (Lead convert → Contact).
 * Cột: Hạng KH, Tag lớp học, Tag NL, Tag NQ, Hạng thành viên.
 *************************************************************************************/

class Contacts_ContactTagCatalog {

	/** Canonical keys allowed on Contact (from BA Excel). */
	protected static $allowedKeys = array(
		// Loại khách — công ty | cá nhân
		'ca_nhan', 'cong_ty', 'individual', 'company',
		// Nhóm NVL / kênh import
		'miutea', 'khach_le',
		// Tình trạng khách (Đã/Chưa có quán… — không còn gọi là loại khách)
		'co_quan', 'chuan_bi_mo', 'gia_dinh', 'moi_quen', 'da_co_quan_he',
		// Tag lớp học / chương trình / sản phẩm (Lead → Contact)
		'chua_mqbh', 'da_tg_free', 'da_tg_fb1', 'thu_3',
		'pcth', 'van_hanh', 'mkt', 'lop_khac',
		'mien_phi_online', 'mien_phi_offline',
		'da_mqbb', 'da_990k', 'da_pcth', 'da_pcthcb', 'combo_mo_quan',
		'gd14_moi_dang_ky', 'gd14_chua_xep_buoi', 'gd14_da_xac_nhan_lich', 'gd14_khong_tham_gia', 'gd14_da_tham_gia',
		// Offline status / điểm rơi chăm sóc (CareTagMap)
		'offline_hen_goi_lai', 'offline_khong_nghe_may', 'offline_sai_thong_tin',
		'offline_chua_xac_nhan_lich', 'offline_da_xac_nhan_lich',
		'offline_hen_lich_lai', 'offline_khong_tham_gia', 'offline_da_tham_gia',
		'offline_chuyen_chuong_trinh', 'offline_ngung_cskh', 'offline_ngung_cskh_tam',
		// Tag nguyên liệu / chăm sóc
		'tiem_nang', 'mua_lan_dau', 'mua_lai', 'mua_on_dinh', 'dang_cham_soc',
		'dang_tu_van', 'kh_can_nhac', 'khong_mua', 'ngung_mua',
		// Tag nhượng quyền
		'nhuong_quyen', 'da_ky_quy',
		// Hạng khách hàng (tier Vàng/Bạc/Đồng)
		'vang', 'bac', 'dong',
	);

	protected static $aliases = array(
		'gold' => 'vang',
		'silver' => 'bac',
		'bronze' => 'dong',
		'vàng' => 'vang',
		'bạc' => 'bac',
		'đồng' => 'dong',
		'ch_moi_quen' => 'moi_quen',
		'ch - moi quen' => 'moi_quen',
		'chi_moi_quen' => 'moi_quen',
		'chi moi quen' => 'moi_quen',
		'chỉ mới quen' => 'moi_quen',
		'co_quan_he' => 'da_co_quan_he',
		'đã có quan hệ' => 'da_co_quan_he',
		'da_co_quan' => 'co_quan',
		'đã có quán' => 'co_quan',
		'co quan' => 'co_quan',
		'chi_moi_quan' => 'chuan_bi_mo',
		'ch_mo_quan' => 'chuan_bi_mo',
		'chua_co_quan' => 'chuan_bi_mo',
		'chưa có quán' => 'chuan_bi_mo',
		'gia_dinh' => 'gia_dinh',
		'gia dinh' => 'gia_dinh',
		'chua mqbh' => 'chua_mqbh',
		'chua_mqhh' => 'chua_mqbh',
		'chua mqhh' => 'chua_mqbh',
		'đã tg free' => 'da_tg_free',
		'đã từng free' => 'da_tg_free',
		'da_tung_free' => 'da_tg_free',
		'da_tg_free' => 'da_tg_free',
		'da_tg_fb1' => 'da_tg_fb1',
		'da_tg_f_b1' => 'da_tg_fb1',
		'thu_3' => 'thu_3',
		'mua_on_dinh' => 'mua_on_dinh',
		'tiem_nang' => 'tiem_nang',
		'nhuong_quyen' => 'nhuong_quyen',
		'nhượng_quyền' => 'nhuong_quyen',
		'da_ky_quy' => 'da_ky_quy',
		'đã ký quỹ' => 'da_ky_quy',
		'dang_tu_van' => 'dang_tu_van',
		'đang tư vấn' => 'dang_tu_van',
		'mua_lan_dau' => 'mua_lan_dau',
		'mua_lại' => 'mua_lai',
		'pcth' => 'pcth',
		'chuong_trinh_pcth' => 'pcth',
		'van_hanh' => 'van_hanh',
		'mkt' => 'mkt',
		'lop_khac' => 'lop_khac',
		'mien_phi_online' => 'mien_phi_online',
		'mien phi online' => 'mien_phi_online',
		'mien_phi_offline' => 'mien_phi_offline',
		'mien phi offline' => 'mien_phi_offline',
		'da_mqbb' => 'da_mqbb',
		'da mqbb' => 'da_mqbb',
		'đã mqbb' => 'da_mqbb',
		'da_990k' => 'da_990k',
		'da 990k' => 'da_990k',
		'đã 990k' => 'da_990k',
		'da_pcth' => 'da_pcth',
		'da pcth' => 'da_pcth',
		'đã pcth' => 'da_pcth',
		'da_pcthcb' => 'da_pcthcb',
		'da pcthcb' => 'da_pcthcb',
		'đã pcthcb' => 'da_pcthcb',
		'da_pcth_cb' => 'da_pcthcb',
		'individual' => 'ca_nhan',
		'ca_nhan' => 'ca_nhan',
		'cá nhân' => 'ca_nhan',
		'company' => 'cong_ty',
		'cong_ty' => 'cong_ty',
		'công ty' => 'cong_ty',
		'doanh_nghiep' => 'cong_ty',
		'miutea' => 'miutea',
		'khach_le' => 'khach_le',
		'khachle' => 'khach_le',
		'khách lẻ' => 'khach_le',
	);

	public static function normalizeKey($tagName) {
		$s = trim(decode_html((string)$tagName));
		if ($s === '') {
			return '';
		}
		if ($s[0] === '#') {
			$s = substr($s, 1);
		}
		$s = mb_strtolower($s, 'UTF-8');
		$s = str_replace(array('đ', 'Đ'), array('d', 'd'), $s);
		if (function_exists('transliterator_transliterate')) {
			$s = transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
		}
		$s = preg_replace('/[^a-z0-9]+/', '_', $s);
		$s = trim($s, '_');
		if ($s === '') {
			return '';
		}
		if (isset(self::$aliases[$s])) {
			return self::$aliases[$s];
		}
		return $s;
	}

	public static function isAllowed($tagName) {
		$key = self::normalizeKey($tagName);
		if ($key === '') {
			return false;
		}
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			if (in_array($key, Vtiger_CareTagMap::managedTags('Contacts'), true)) {
				return true;
			}
		} catch (Exception $e) {
			// ignore
		}
		if (preg_match('/^goi_lan_\d+$/', $key)) {
			return false;
		}
		$catalogTag = self::resolveCatalogTag($tagName);
		if ($catalogTag !== null) {
			return !empty($catalogTag['scope_contact']);
		}
		return in_array($key, self::$allowedKeys, true);
	}

	protected static function resolveCatalogTag($tagName) {
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			return HelpDesk_TagRuleEngineService::getInstance()->resolveTagInCatalog($tagName);
		} catch (Exception $e) {
			return null;
		}
	}

	/**
	 * @param array $tagModels id => Vtiger_Tag_Model
	 * @return array tag ids allowed for Contact
	 */
	public static function filterTagModelIds(array $tagModels) {
		$ids = array();
		foreach ($tagModels as $tagId => $tagModel) {
			$name = is_object($tagModel) && method_exists($tagModel, 'getName')
				? $tagModel->getName()
				: (string)$tagModel;
			if (self::isAllowed($name)) {
				$ids[] = (int)$tagId;
			}
		}
		return array_values(array_unique(array_filter($ids)));
	}

	public static function filterTagNames(array $tagNames) {
		$out = array();
		foreach ($tagNames as $name) {
			if (self::isAllowed($name)) {
				$out[] = (string)$name;
			}
		}
		return array_values(array_unique($out));
	}

	public static function getAllowedKeys() {
		return self::$allowedKeys;
	}
}
