<?php
/*+***********************************************************************************
 * Phân loại dòng hàng vào 3 khối: Khóa học / Nguyên liệu / Nhượng quyền.
 *
 * Ưu tiên metadata catalog (vtiger_productsservices.product_group,
 * service_category) — nhóm được khai báo tường minh sẽ thắng regex tên.
 * Fallback về regex tên sản phẩm cho dữ liệu cũ chưa gán nhóm.
 *
 * @date 2026-11-23
 *************************************************************************************/

class Reports_ProductBucket_Helper {

	/** Khóa học (dịch vụ đào tạo). */
	const COURSE = 'course';
	/** Nguyên liệu (hàng bán). */
	const INGREDIENT = 'ingredient';
	/** Nhượng quyền. */
	const FRANCHISE = 'franchise';

	/** Tên nhóm catalog được hiểu là khóa học. */
	public static function courseGroups() {
		return array('khóa học', 'khoa hoc', 'khóa học offline', 'khóa học online', 'course', 'training', 'đào tạo', 'dao tao');
	}

	/** Tên nhóm catalog được hiểu là nhượng quyền. */
	public static function franchiseGroups() {
		return array('nhượng quyền', 'nhuong quyen', 'franchise', 'đại lý', 'dai ly');
	}

	/** Mã nhóm catalog được hiểu là nguyên liệu (fallback cho product_group rỗng). */
	public static function ingredientGroups() {
		return array('nguyên liệu', 'nguyen lieu', 'nl');
	}

	/**
	 * Chuẩn hoá chuỗi để so khớp không phân biệt hoa/thường và dấu cách.
	 */
	public static function normalize($value) {
		$value = strtolower(trim((string)$value));
		$value = preg_replace('/\s+/u', ' ', $value);
		return (string)$value;
	}

	/**
	 * Phân loại theo metadata catalog.
	 *
	 * @param string $productGroup product_group trong catalog
	 * @param string $serviceCategory service_category trong catalog
	 * @param string $itemType 'Service' / 'Product'
	 * @return string '' nếu không xác định được
	 */
	public static function bucketFromCatalog($productGroup, $serviceCategory = '', $itemType = '') {
		$group = self::normalize($productGroup);
		$service = self::normalize($serviceCategory);
		$type = self::normalize($itemType);

		foreach (self::franchiseGroups() as $needle) {
			if ($group !== '' && strpos($group, $needle) !== false) {
				return self::FRANCHISE;
			}
		}
		foreach (self::courseGroups() as $needle) {
			if ($group !== '' && strpos($group, $needle) !== false) {
				return self::COURSE;
			}
			if ($service !== '' && strpos($service, $needle) !== false) {
				return self::COURSE;
			}
		}
		if ($service !== '' && (strpos($service, 'training') !== false || strpos($service, 'đào tạo') !== false)) {
			return self::COURSE;
		}
		if ($group !== '') {
			foreach (self::ingredientGroups() as $needle) {
				if (strpos($group, $needle) !== false) {
					return self::INGREDIENT;
				}
			}
		}
		if ($type === 'service' && $service !== '' && $service !== 'maintenance' && $service !== 'installation') {
			return self::COURSE;
		}
		return '';
	}

	/**
	 * Phân loại đầy đủ: catalog trước, fallback regex tên.
	 *
	 * @param string $name tên sản phẩm
	 * @param string $productCat nhóm cũ (productcategory)
	 * @param string $serviceCat nhóm dịch vụ cũ (servicecategory)
	 * @param string $productGroup product_group catalog
	 * @param string $serviceCategory service_category catalog
	 * @param string $itemType item_type catalog
	 * @return string
	 */
	public static function classify($name, $productCat = '', $serviceCat = '', $productGroup = '', $serviceCategory = '', $itemType = '') {
		$fromCatalog = self::bucketFromCatalog($productGroup, $serviceCategory, $itemType);
		if ($fromCatalog !== '') {
			return $fromCatalog;
		}
		$blob = self::normalize($name . ' ' . $productCat . ' ' . $serviceCat);
		if (preg_match('/nhượng|nhuong|franchise|quyền|quyen|đại lý|dai ly|aff/', $blob)) {
			return self::FRANCHISE;
		}
		if (preg_match('/khóa|khoa hoc|học|hoc |training|course|lớp|lop |pcth|mqbb|đào tạo|dao tao/', $blob)) {
			return self::COURSE;
		}
		return self::INGREDIENT;
	}

	/**
	 * Nhãn hiển thị.
	 */
	public static function label($bucket) {
		$map = array(
			self::COURSE => 'Khóa học',
			self::INGREDIENT => 'Nguyên liệu',
			self::FRANCHISE => 'Nhượng quyền',
		);
		return isset($map[$bucket]) ? $map[$bucket] : $bucket;
	}

	/**
	 * Danh sách bucket theo thứ tự hiển thị.
	 */
	public static function buckets() {
		return array(self::COURSE, self::INGREDIENT, self::FRANCHISE);
	}
}
