<?php
/*+***********************************************************************************
 * TDB CRM — Bộ sinh dữ liệu demo (marketing).
 *
 * Sinh dữ liệu GIẢ LẬP phong phú cho bản demo / quay màn hình:
 *   Catalog (nguyên liệu, khóa học, gói nhượng quyền) · Contacts · Accounts
 *   Leads · Potentials · SalesOrders · Invoices · GoodsIssues · Activities
 *   Log tích hợp (MISA / Zalo OA / Google Sheet / Edubit)
 *
 * Toàn bộ dữ liệu NGẪU NHIÊN — không chứa dữ liệu khách hàng thật.
 *
 * Dùng:
 *   php scripts/demo/SeedDemoData.php --execute
 *   php scripts/demo/SeedDemoData.php --cleanup
 *************************************************************************************/

chdir(dirname(dirname(__DIR__)));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '1');

require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig, array('buffer' => false));
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
require_once 'include/database/PearDatabase.php';

$execute = in_array('--execute', $argv, true);
$cleanup = in_array('--cleanup', $argv, true);

define('DEMO_TAG', 'TDB-DEMO');
define('DEMO_OWNER', 1);

class DemoSeeder {

	/** @var PearDatabase */
	public static $db = null;

	/** @var array thống kê */
	public static $stats = array();

	public static function log($msg) {
		echo $msg . "\n";
	}

	public static function bump($key, $n = 1) {
		if (!isset(self::$stats[$key])) {
			self::$stats[$key] = 0;
		}
		self::$stats[$key] += $n;
	}

	public static function rnd($min, $max) {
		return rand($min, $max);
	}

	public static function pick(array $arr) {
		return $arr[array_rand($arr)];
	}

	public static function daysAgo($n) {
		return date('Y-m-d', strtotime('-' . intval($n) . ' days'));
	}

	public static function daysAhead($n) {
		return date('Y-m-d', strtotime('+' . intval($n) . ' days'));
	}

	public static function nextId($table) {
		return (int) self::$db->getUniqueID($table);
	}

	/** Tạo bản ghi trong vtiger_crmentity. */
	public static function crmentity($crmId, $setype, $label, $owner = DEMO_OWNER, $createdTime = null) {
		$now = $createdTime ? $createdTime : date('Y-m-d H:i:s');
		q(self::$db,
			'INSERT INTO vtiger_crmentity
			 (crmid, smcreatorid, smownerid, modifiedby, setype, description, createdtime, modifiedtime,
			  presence, deleted, smgroupid, source, label)
			 VALUES (?,?,?,?,?,?,?,?,1,0,0,?,?)',
			array($crmId, $owner, $owner, $owner, $setype, '', $now, $now, 'CRM', $label)
		);
	}

	public static function insert($sql, array $params) {
		q(self::$db, $sql, $params);
	}
}

/**
 * Bọc pquery để báo lỗi rõ ràng (PearDatabase mặc định nuốt lỗi SQL).
 *
 * @param PearDatabase $db
 * @param string        $sql
 * @param array         $params
 * @return mixed kết quả truy vấn (resource cho SELECT)
 * @throws Exception khi SQL thất bại
 */
function q($db, $sql, array $params = array()) {
	$result = $db->pquery($sql, $params);
	$errNo = 0;
	$errMsg = '';
	if (isset($db->database) && is_object($db->database)) {
		$errNo = (int) $db->database->ErrorNo();
		$errMsg = (string) $db->database->ErrorMsg();
	}
	if ($errNo !== 0) {
		throw new Exception("SQL lỗi [$errNo] $errMsg\n  " . preg_replace('/\s+/', ' ', $sql));
	}
	return $result;
}

// ==========================================================================
//  HÀM SINH DỮ LIỆU
// ==========================================================================

require_once __DIR__ . '/DemoCatalog.php';
require_once __DIR__ . '/DemoPeople.php';
require_once __DIR__ . '/DemoIntegrations.php';

/**
 * 1) Catalog — khóa học / nguyên liệu / nhượng quyền
 */
function seedCatalog($db) {
	$rows = array();
	foreach (DemoCatalog::courses() as $c) {
		$rows[] = array($c[0], $c[1], 'Service', 'Khóa học', $c[3]);
	}
	foreach (DemoCatalog::ingredients() as $c) {
		$rows[] = array($c[0], $c[1], 'Inventory', 'Nguyên liệu', $c[3]);
	}
	foreach (DemoCatalog::franchises() as $c) {
		$rows[] = array($c[0], $c[1], 'Inventory', 'Nhượng quyền', $c[3]);
	}

	$ids = array();
	foreach ($rows as $r) {
		$existing = q($db, 'SELECT productsservicesid FROM vtiger_productsservices WHERE sku = ? LIMIT 1', array($r[0]));
		if ($existing && $db->num_rows($existing) > 0) {
			$ids[$r[0]] = (int) $db->query_result($existing, 0, 'productsservicesid');
			continue;
		}
		$pid = (int) $db->getUniqueID('vtiger_crmentity');
		DemoSeeder::crmentity($pid, 'ProductsServices', $r[1]);
		q($db, 
			'INSERT INTO vtiger_productsservices
			 (productsservicesid, productsservicesname, item_type, product_group, price, wholesale_price,
			  retail_price, bulk_price, sku, unit, stock, service_duration, service_category, description)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
			array(
				$pid, $r[1], $r[2], $r[3], $r[4], $r[4], $r[4], $r[4], $r[0],
				$r[2] === 'Service' ? 'Khóa học' : 'Hộp',
				$r[2] === 'Service' ? 0 : DemoSeeder::rnd(200, 3000),
				$r[2] === 'Service' ? '12 tháng' : null,
				$r[2] === 'Service' ? 'Khóa học' : null,
				'Sản phẩm mẫu ' . DEMO_TAG . ' — ' . $r[1],
			)
		);
		try {
			q($db, 'INSERT INTO vtiger_productsservicescf (productsservicesid) VALUES (?)', array($pid));
		} catch (Exception $e) {
			// bỏ qua
		}
		$ids[$r[0]] = $pid;
		DemoSeeder::bump('catalog');
	}
	return $ids;
}

/**
 * 2) Công ty (Accounts) + Khách hàng (Contacts)
 */
function seedContacts($db, $count = 60) {
	$accountIds = array();
	$contactIds = array();

	// --- Accounts ---
	$accountCount = max(10, (int) round($count / 3));
	for ($i = 1; $i <= $accountCount; $i++) {
		$accountNo = 'TDB-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT);
		// Khoá chính = account_no (cố định) để seed idempotent.
		$existing = q($db, 'SELECT accountid FROM vtiger_account WHERE account_no = ? LIMIT 1', array($accountNo));
		if ($existing && $db->num_rows($existing) > 0) {
			$accountIds[] = (int) $db->query_result($existing, 0, 'accountid');
			continue;
		}
		$name = DemoSeeder::pick(DemoPeople::companyPrefix()) . ' '
			. DemoSeeder::pick(DemoPeople::companyName()) . ' '
			. DemoSeeder::pick(DemoPeople::companySuffix());
		$aid = (int) $db->getUniqueID('vtiger_crmentity');
		$created = DemoSeeder::daysAgo(DemoSeeder::rnd(5, 300)) . ' 09:00:00';
		DemoSeeder::crmentity($aid, 'Accounts', $name, DEMO_OWNER, $created);
		$city = DemoSeeder::pick(DemoPeople::cities());
		$street = DemoSeeder::rnd(1, 250) . ' ' . DemoSeeder::pick(DemoPeople::streets());
		q($db,
			'INSERT INTO vtiger_account
			 (accountid, accountname, account_no, account_type, industry, phone, email1, website,
			  annualrevenue, employees, rating, ownership, tickersymbol)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
			array(
				$aid, $name, $accountNo,
				'Công ty', DemoSeeder::pick(DemoPeople::industries()),
				'0' . DemoSeeder::rnd(20, 99) . DemoSeeder::rnd(1000000, 9999999),
				'contact' . $i . '@demo.tdbsolution.com',
				'https://demo' . $i . '.tdbsolution.com',
				DemoSeeder::rnd(500, 90000) * 1000000,
				DemoSeeder::rnd(5, 350),
				'Hot', DemoSeeder::pick(array('Công ty', 'Tư nhân', 'Nhà nước')),
				'DEMO',
			)
		);
		q($db, 
			'INSERT INTO vtiger_accountbillads
			 (accountaddressid, bill_city, bill_country, bill_state, bill_street, bill_code)
			 VALUES (?,?,?,?,?,?)',
			array($aid, $city, 'Việt Nam', 'Việt Nam', $street, DemoSeeder::rnd(100000, 999999))
		);
		q($db, 
			'INSERT INTO vtiger_accountshipads
			 (accountaddressid, ship_city, ship_country, ship_state, ship_street, ship_code)
			 VALUES (?,?,?,?,?,?)',
			array($aid, $city, 'Việt Nam', 'Việt Nam', $street, DemoSeeder::rnd(100000, 999999))
		);
		try {
			q($db, 'INSERT INTO vtiger_accountscf (accountid) VALUES (?)', array($aid));
		} catch (Exception $e) {
		}
		$accountIds[] = $aid;
		DemoSeeder::bump('accounts');
	}

	// --- Contacts ---
	for ($i = 1; $i <= $count; $i++) {
		$first = DemoSeeder::pick(DemoPeople::firstNames());
		$last = DemoSeeder::pick(DemoPeople::lastNames());
		$full = $last . ' ' . $first;
		$email = 'demo' . $i . '@tdbsolution.com';
		$existing = q($db, 'SELECT contactid FROM vtiger_contactdetails WHERE email = ? LIMIT 1', array($email));
		if ($existing && $db->num_rows($existing) > 0) {
			$contactIds[] = (int) $db->query_result($existing, 0, 'contactid');
			continue;
		}
		$cid = (int) $db->getUniqueID('vtiger_crmentity');
		$created = DemoSeeder::daysAgo(DemoSeeder::rnd(1, 240)) . ' 10:30:00';
		DemoSeeder::crmentity($cid, 'Contacts', $full, DEMO_OWNER, $created);
		$accountId = $accountIds ? DemoSeeder::pick($accountIds) : 0;
		$phone = '0' . DemoSeeder::rnd(30, 99) . DemoSeeder::rnd(1000000, 9999999);
		q($db, 
			'INSERT INTO vtiger_contactdetails
			 (contactid, firstname, lastname, contact_no, accountid, email, phone, mobile, title,
			  contacttype, department, salutation, support_level, usertype)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
			array(
				$cid, $first, $last, 'TDB-C' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
				$accountId, $email, $phone, $phone,
				DemoSeeder::pick(DemoPeople::jobTitles()),
				'Khách hàng', 'Kinh doanh', 'Anh/Chị', 'Medium',
				'DEMO',
			)
		);
		q($db, 
			'INSERT INTO vtiger_contactsubdetails
			 (contactsubscriptionid, leadsource, homephone, laststayintouchsavedate, laststayintouchrequest)
			 VALUES (?,?,?,?,?)',
			array($cid, DemoSeeder::pick(DemoPeople::leadSources()), $phone, time(), 1)
		);
		$city = DemoSeeder::pick(DemoPeople::cities());
		q($db, 
			'INSERT INTO vtiger_contactaddress
			 (contactaddressid, mailingcity, mailingcountry, mailingstate, mailingstreet, mailingzip,
			  othercity, othercountry, otherstate, otherstreet, otherzip)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
			array(
				$cid, $city, 'Việt Nam', 'Việt Nam',
				DemoSeeder::rnd(1, 250) . ' ' . DemoSeeder::pick(DemoPeople::streets()),
				DemoSeeder::rnd(100000, 999999),
				$city, 'Việt Nam', 'Việt Nam',
				DemoSeeder::rnd(1, 250) . ' ' . DemoSeeder::pick(DemoPeople::streets()),
				DemoSeeder::rnd(100000, 999999),
			)
		);
		try {
			q($db, 'INSERT INTO vtiger_contactscf (contactid) VALUES (?)', array($cid));
		} catch (Exception $e) {
		}
		$contactIds[] = $cid;
		DemoSeeder::bump('contacts');
	}
	return array('accounts' => $accountIds, 'contacts' => $contactIds);
}

/**
 * 3) Lead + Cơ hội (Potentials)
 */
function seedLeads($db, $count = 40) {
	$ids = array();
	$statuses = array('Attempted to Contact','Cold','Contact in Future','Contacted','Hot Lead','Junk Lead','Not Contacted','Pre Qualified','Warm Lead');
	for ($i = 1; $i <= $count; $i++) {
		$first = DemoSeeder::pick(DemoPeople::firstNames());
		$last = DemoSeeder::pick(DemoPeople::lastNames());
		$email = 'lead' . $i . '@tdbsolution.com';
		$existing = q($db, 'SELECT leadid FROM vtiger_leaddetails WHERE email = ? LIMIT 1', array($email));
		if ($existing && $db->num_rows($existing) > 0) {
			$ids[] = (int) $db->query_result($existing, 0, 'leadid');
			continue;
		}
		$lid = (int) $db->getUniqueID('vtiger_crmentity');
		$created = DemoSeeder::daysAgo(DemoSeeder::rnd(1, 90)) . ' 08:15:00';
		DemoSeeder::crmentity($lid, 'Leads', $last . ' ' . $first, DEMO_OWNER, $created);
		q($db,
			'INSERT INTO vtiger_leaddetails
			 (leadid, firstname, lastname, lead_no, company, email, secondaryemail,
			  leadsource, leadstatus, rating, industry, noofemployees, annualrevenue, designation,
			  converted, assignleadchk)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0)',
			array(
				$lid, $first, $last, 'TDB-L' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
				DemoSeeder::pick(DemoPeople::companyPrefix()) . ' ' . DemoSeeder::pick(DemoPeople::companyName()),
				$email,
				'lead' . $i . '.secondary@tdbsolution.com',
				DemoSeeder::pick(DemoPeople::leadSources()),
				DemoSeeder::pick($statuses),
				DemoSeeder::pick(array('Hot', 'Cold', 'Warm')),
				DemoSeeder::pick(DemoPeople::industries()),
				DemoSeeder::rnd(3, 200),
				DemoSeeder::rnd(200, 50000) * 1000000,
				DemoSeeder::pick(DemoPeople::jobTitles()),
			)
		);
		q($db, 
			'INSERT INTO vtiger_leadsubdetails (leadsubscriptionid, website, callornot, readornot, empct)
			 VALUES (?,?,?,?,?)',
			array($lid, 'https://demo' . $i . '.tdbsolution.com', 0, 0, 100)
		);
		q($db, 
			'INSERT INTO vtiger_leadaddress
			 (leadaddressid, leadaddresstype, city, state, country, code, lane, pobox, phone, fax, mobile)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
			array(
				$lid, 'Billing', DemoSeeder::pick(DemoPeople::cities()), 'Việt Nam', 'Việt Nam',
				DemoSeeder::rnd(100000, 999999),
				'', '', '0' . DemoSeeder::rnd(20, 99) . DemoSeeder::rnd(1000000, 9999999), '', '',
			)
		);
		try {
			q($db, 'INSERT INTO vtiger_leadscf (leadid) VALUES (?)', array($lid));
		} catch (Exception $e) {
		}
		$ids[] = $lid;
		DemoSeeder::bump('leads');
	}
	return $ids;
}

/**
 * 4) Cơ hội (Potentials)
 */
function seedPotentials($db, $contactIds, $count = 45) {
	$ids = array();
	$stages = array('Prospecting','Qualification','Needs Analysis','Proposal/Price Quote','Negotiation/Review','Closed Won','Closed Lost','Value Proposition');
	for ($i = 1; $i <= $count; $i++) {
		$name = 'Cơ hội DEMO ' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
		$existing = q($db, 'SELECT potentialid FROM vtiger_potential WHERE potentialname = ? LIMIT 1', array($name));
		if ($existing && $db->num_rows($existing) > 0) {
			$ids[] = (int) $db->query_result($existing, 0, 'potentialid');
			continue;
		}
		$pid = (int) $db->getUniqueID('vtiger_crmentity');
		$created = DemoSeeder::daysAgo(DemoSeeder::rnd(1, 120)) . ' 11:00:00';
		DemoSeeder::crmentity($pid, 'Potentials', $name, DEMO_OWNER, $created);
		$amount = DemoSeeder::rnd(3, 400) * 1000000;
		q($db, 
			'INSERT INTO vtiger_potential
			 (potentialid, potentialname, potential_no, amount, currency, closingdate, sales_stage,
			  probability, leadsource, description, potentialtype, nextstep, followupdate, forecastcategory, private, converted)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0)',
			array(
				$pid, $name, 'TDB-P' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
				$amount, 'VND', DemoSeeder::daysAhead(DemoSeeder::rnd(-30, 60)),
				DemoSeeder::pick($stages),
				DemoSeeder::rnd(5, 95),
				DemoSeeder::pick(DemoPeople::leadSources()),
				'Cơ hội mẫu ' . DEMO_TAG,
				'Bán hàng', DemoSeeder::pick(array('Gọi điện', 'Họp trực tuyến', 'Gửi báo giá', 'Thăm cửa hàng')),
				DemoSeeder::daysAhead(DemoSeeder::rnd(1, 20)),
				0,
			)
		);
		if ($contactIds) {
			$cid = DemoSeeder::pick($contactIds);
			q($db, 'UPDATE vtiger_potential SET contact_id = ?, related_to = ? WHERE potentialid = ?', array($cid, $cid, $pid));
		}
		try {
			q($db, 'INSERT INTO vtiger_potentialscf (potentialid) VALUES (?)', array($pid));
		} catch (Exception $e) {
		}
		$ids[] = $pid;
		DemoSeeder::bump('potentials');
	}
	return $ids;
}

/**
 * 5) Đơn hàng + Hoá đơn + Phiếu xuất kho
 *
 * - Dòng 'Khóa học'    → Invoice đã thanh toán (Hoàn thành)   ⇒ BC1 bucket course
 * - Dòng 'Nguyên liệu' → GoodsIssue đã xuất kho (shipped)      ⇒ BC1 bucket ingredient
 * - Dòng 'Nhượng quyền'→ Invoice hoặc GoodsIssue              ⇒ BC1 bucket franchise
 */
function seedSalesOrders($db, $contactIds, $accountIds, $catalogIds, $count = 45) {
	$courseIds = array();
	$ingIds = array();
	$frIds = array();
	foreach ($catalogIds as $sku => $pid) {
		if (strpos($sku, 'KH_') === 0) {
			$courseIds[] = $pid;
		} elseif (strpos($sku, 'NL_') === 0) {
			$ingIds[] = $pid;
		} elseif (strpos($sku, 'NQ_') === 0) {
			$frIds[] = $pid;
		}
	}

	// Lấy giá từ catalog
	$priceOf = array();
	foreach ($catalogIds as $sku => $pid) {
		$rs = q($db, 'SELECT price FROM vtiger_productsservices WHERE productsservicesid = ?', array($pid));
		if ($rs && $db->num_rows($rs) > 0) {
			$priceOf[$pid] = (float) $db->query_result($rs, 0, 'price');
		}
	}

	$soIds = array();
	for ($i = 1; $i <= $count; $i++) {
		$soNo = 'TDB-DEMO-SO-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT);
		$existing = q($db, 'SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no = ? LIMIT 1', array($soNo));
		if ($existing && $db->num_rows($existing) > 0) {
			$soIds[] = (int) $db->query_result($existing, 0, 'salesorderid');
			continue;
		}

		$contactId = $contactIds ? DemoSeeder::pick($contactIds) : 0;
		$accountId = $accountIds ? DemoSeeder::pick($accountIds) : 0;
		$daysAgo = DemoSeeder::rnd(3, 180);
		$orderDate = DemoSeeder::daysAgo($daysAgo);
		$created = $orderDate . ' 14:00:00';

		// --- Chọn dòng hàng theo "kịch bản" ---
		$scenario = $i % 4;
		$lines = array();
		if ($scenario === 0 && $courseIds) {
			// 1 khóa học + 1 nguyên liệu
			$lines[] = array(DemoSeeder::pick($courseIds), 1, 'course');
			if ($ingIds) {
				$lines[] = array(DemoSeeder::pick($ingIds), DemoSeeder::rnd(1, 5), 'ingredient');
			}
		} elseif ($scenario === 1 && $courseIds) {
			// chỉ khóa học
			$lines[] = array(DemoSeeder::pick($courseIds), 1, 'course');
		} elseif ($scenario === 2 && $ingIds) {
			// chỉ nguyên liệu
			$lines[] = array(DemoSeeder::pick($ingIds), DemoSeeder::rnd(2, 20), 'ingredient');
		} else {
			// nhượng quyền + khóa học
			if ($frIds) {
				$lines[] = array(DemoSeeder::pick($frIds), 1, 'franchise');
			}
			if ($courseIds) {
				$lines[] = array(DemoSeeder::pick($courseIds), 1, 'course');
			}
		}
		if (!$lines) {
			continue;
		}

		$subtotal = 0;
		$seq = 0;
		$lineRows = array();
		foreach ($lines as $l) {
			$qty = (float) $l[1];
			$price = isset($priceOf[$l[0]]) ? $priceOf[$l[0]] : 1000000;
			$lineTotal = $price * $qty;
			$subtotal += $lineTotal;
			$lineRows[] = array('productid' => $l[0], 'quantity' => $qty, 'listprice' => $price, 'total' => $lineTotal, 'bucket' => $l[2]);
			$seq++;
		}

		$soId = (int) $db->getUniqueID('vtiger_crmentity');
		DemoSeeder::crmentity($soId, 'SalesOrder', $soNo, DEMO_OWNER, $created);
		q($db, 
			'INSERT INTO vtiger_salesorder
			 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
			  received, discount_amount, discount_percent, s_h_amount, adjustment, taxtype, sostatus,
			  contactid, accountid, duedate, ordered_by, internal_order_status)
			 VALUES (?,?,?,1,1,?,?,0,0,0,0,0,?,?,?,?,?,?,?)',
			array(
				$soId, 'Đơn hàng demo ' . $soNo, $soNo, $subtotal, $subtotal,
				'group', 'Approved', $contactId, $accountId,
				DemoSeeder::daysAgo($daysAgo - 15), DEMO_OWNER, 'Approved',
			)
		);
		try {
			q($db, 'INSERT INTO vtiger_salesordercf (salesorderid) VALUES (?)', array($soId));
		} catch (Exception $e) {
		}

		foreach ($lineRows as $lr) {
			q($db, 
				'INSERT INTO vtiger_inventoryproductrel
				 (id, productid, sequence_no, quantity, listprice, discount_percent, discount_amount, comment)
				 VALUES (?,?,?,?,?,0,0,?)',
				array($soId, $lr['productid'], $seq, $lr['quantity'], $lr['listprice'], 'demo ' . $lr['bucket'])
			);
			$seq++;
		}

		// --- Hoá đơn (đã thanh toán) nếu đơn có khóa học ---
		$hasCourse = false;
		$hasShipped = false;
		foreach ($lineRows as $lr) {
			if ($lr['bucket'] === 'course') {
				$hasCourse = true;
			}
			if ($lr['bucket'] === 'ingredient') {
				$hasShipped = true;
			}
		}

		if ($hasCourse) {
			$invId = (int) $db->getUniqueID('vtiger_crmentity');
			$invNo = 'TDB-DEMO-INV-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT);
			DemoSeeder::crmentity($invId, 'Invoice', $invNo, DEMO_OWNER, $created);
			q($db, 
				'INSERT INTO vtiger_invoice
				 (invoiceid, salesorderid, subject, invoice_no, currency_id, conversion_rate, total, subtotal,
				  received, balance, discount_amount, discount_percent, s_h_amount, adjustment, taxtype,
				  invoicestatus, invoicedate, duedate, contactid, accountid)
				 VALUES (?,?,?,?,1,1,?,?,?,?,0,0,0,0,?,?,?,?,?,?)',
				array(
					$invId, $soId, 'Hoá đơn demo ' . $soNo, $invNo, $subtotal, $subtotal,
					$subtotal, 0, 'group', 'Hoàn thành', $orderDate,
					DemoSeeder::daysAgo($daysAgo - 10), $contactId, $accountId,
				)
			);
			try {
				q($db, 'INSERT INTO vtiger_invoicecf (invoiceid) VALUES (?)', array($invId));
			} catch (Exception $e) {
			}
			DemoSeeder::bump('invoices');
		}

		// --- Phiếu xuất kho (đã giao) nếu đơn có nguyên liệu ---
		if ($hasShipped) {
			$issueId = (int) $db->getUniqueID('vtiger_crmentity');
			$code = 'PHX-DEMO-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT);
			DemoSeeder::crmentity($issueId, 'GoodsIssue', $code, DEMO_OWNER, $created);
			q($db, 
				'INSERT INTO vtiger_goodsissue
				 (issueid, code, subject, destination, issued_date, status, warehouse_id, salesorder_id,
				  createdby, updatedby, createdtime, updatedtime, deleted, note, issued_by)
				 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0,?,?)',
				array(
					$issueId, $code, 'Xuất kho demo ' . $soNo,
					'Kho trung tâm TDB', $orderDate, 'shipped', 'KHO-A-01', $soId,
					DEMO_OWNER, DEMO_OWNER, $created, $created, 'Phiếu xuất kho mẫu', DEMO_OWNER,
				)
			);
			DemoSeeder::bump('goodsissues');
		}

		$soIds[] = $soId;
		DemoSeeder::bump('salesorders');
	}
	return $soIds;
}

/**
 * 6) Hoạt động / Lịch (Activities) cho pipeline & chăm sóc khách hàng
 */
function seedActivities($db, $contactIds, $count = 60) {
	$types = array('Meeting','Call','Task','Demo','Email');
	for ($i = 1; $i <= $count; $i++) {
		$subject = 'Hoạt động demo ' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
		$existing = q($db, 'SELECT activityid FROM vtiger_activity WHERE subject = ? LIMIT 1', array($subject));
		if ($existing && $db->num_rows($existing) > 0) {
			continue;
		}
		$aid = (int) $db->getUniqueID('vtiger_crmentity');
		$type = DemoSeeder::pick($types);
		$start = DemoSeeder::daysAgo(DemoSeeder::rnd(0, 60));
		DemoSeeder::crmentity($aid, 'Activities', $subject, DEMO_OWNER, $start . ' 09:00:00');
		q($db, 
			'INSERT INTO vtiger_activity
			 (activityid, activitytype, subject, date_start, due_date, time_start, time_end, duration_hours,
			  duration_minutes, status, eventstatus, location, visibility, priority, sendnotification, notime, recurringtype, semodule)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0,?,?)',
			array(
				$aid, $type, $subject, $start, DemoSeeder::daysAhead(DemoSeeder::rnd(-10, 20)),
				'09:00', '10:30', '1', '30',
				DemoSeeder::pick(array('Planned', 'In Progress', 'Completed', 'Not Started')),
				'', DemoSeeder::pick(DemoPeople::cities()), 'all', 'Medium', '', 'Contacts',
			)
		);
		if ($contactIds) {
			$cid = (int) DemoSeeder::pick($contactIds);
			// Chỉ liên kết khi contact thực sự tồn tại (FK → vtiger_contactdetails).
			$check = q($db, 'SELECT contactid FROM vtiger_contactdetails WHERE contactid = ? LIMIT 1', array($cid));
			if ($check && $db->num_rows($check) > 0) {
				q($db, 'INSERT INTO vtiger_cntactivityrel (activityid, contactid) VALUES (?,?)', array($aid, $cid));
				DemoSeeder::bump('activity_contacts');
			}
			q($db, 'INSERT INTO vtiger_activity_assigned_users (activity_assigned_users, activity_assigned_usersid) VALUES (?,?)',
				array(DEMO_OWNER, $aid));
		}
		try {
			q($db, 'INSERT INTO vtiger_activitycf (activityid) VALUES (?)', array($aid));
		} catch (Exception $e) {
		}
		DemoSeeder::bump('activities');
	}
}

/**
 * 7) Tích hợp giả lập — trạng thái "Đã kết nối" + log đồng bộ mô phỏng
 */
function seedIntegrations($db) {
	require_once 'modules/Vtiger/helpers/NkApiConnection.php';
	NkApiConnection::ensureInstalled();

	foreach (DemoIntegrations::connections() as $code => $cfg) {
		NkApiConnection::saveRow($code, array(
			'enabled' => 1,
			'base_url' => $cfg['base_url'],
			'credentials' => $cfg['creds'],
			'extra' => $cfg['extra'],
			'status' => 'ok',
			'last_sync' => date('Y-m-d H:i:s', time() - DemoSeeder::rnd(60, 5400)),
			'last_error' => '',
		), DEMO_OWNER);
		DemoSeeder::bump('connections');
	}

	// Log đồng bộ mô phỏng trong 30 ngày gần nhất.
	// Idempotent: xoá log cũ của các mã tích hợp demo trước khi ghi lại.
	$templates = DemoIntegrations::logTemplates();
	$codes = array();
	foreach ($templates as $t) {
		$codes[$t[0]] = true;
	}
	foreach (array_keys($codes) as $code) {
		q($db, 'DELETE FROM nk_api_sync_log WHERE code = ?', array($code));
	}
	$now = time();
	foreach ($templates as $t) {
		list($code, $eventType, $title, $records) = $t;
		$count = DemoSeeder::rnd(2, 6);
		for ($k = 0; $k < $count; $k++) {
			$ts = $now - DemoSeeder::rnd(600, 30 * 86400);
			$status = ($eventType === 'sync' && DemoSeeder::rnd(1, 10) === 1) ? 'warning' : 'success';
			$adb = $db;
			q($adb, 
				'INSERT INTO nk_api_sync_log
				 (code, event_type, status, title, detail, records_count, error_message, duration_ms, created_at, created_by)
				 VALUES (?,?,?,?,?,?,?,?,?,?)',
				array(
					$code, $eventType, $status, $title,
					$status === 'warning'
						? 'Một số bản ghi bị bỏ qua do thiếu trường bắt buộc.'
						: 'Đồng bộ thành công (dữ liệu mô phỏng).',
					$records,
					$status === 'warning' ? 'Thiếu trường bắt buộc' : '',
					DemoSeeder::rnd(120, 4200),
					date('Y-m-d H:i:s', $ts),
					DEMO_OWNER,
				)
			);
			DemoSeeder::bump('sync_logs');
		}
	}
}

/**
 * 8) Xoá toàn bộ dữ liệu demo đã seed
 */
function cleanupDemo($db) {
	$tables = array(
		'vtiger_nk_api_sync_log_dummy',
	);
	$removed = 0;

	// crmentity theo label / sku DEMO
	$rs = q($db, "SELECT crmid, setype FROM vtiger_crmentity WHERE label LIKE 'TDB-DEMO%' OR label LIKE 'Cơ hội DEMO%' OR label LIKE 'Hoạt động demo%' OR label LIKE 'Xuất kho demo%' OR label LIKE 'Đơn hàng demo%' OR label LIKE 'Hoá đơn demo%' OR description LIKE '%TDB-DEMO%'");
	$ids = array();
	while ($rs && $row = $db->fetchByAssoc($rs, -1, false)) {
		$ids[] = (int) $row['crmid'];
	}
	foreach ($ids as $id) {
		foreach (array('vtiger_inventoryproductrel', 'vtiger_salesorder', 'vtiger_salesordercf', 'vtiger_invoice', 'vtiger_invoicecf', 'vtiger_goodsissue') as $t) {
			try {
				q($db, 'DELETE FROM ' . $t . ' WHERE ' . selfKey($t) . ' = ?', array($id));
			} catch (Exception $e) {
			}
		}
	}
	// xoá theo mã đơn
	$rs = q($db, "SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no LIKE 'TDB-DEMO-%'");
	while ($rs && $row = $db->fetchByAssoc($rs, -1, false)) {
		$soId = (int) $row['salesorderid'];
		q($db, 'DELETE FROM vtiger_inventoryproductrel WHERE id = ?', array($soId));
		q($db, 'DELETE FROM vtiger_salesordercf WHERE salesorderid = ?', array($soId));
		$rs2 = q($db, 'SELECT invoiceid FROM vtiger_invoice WHERE salesorderid = ?', array($soId));
		while ($rs2 && $r2 = $db->fetchByAssoc($rs2, -1, false)) {
			$invId = (int) $r2['invoiceid'];
			try {
				q($db, 'DELETE FROM vtiger_invoicecf WHERE invoiceid = ?', array($invId));
			} catch (Exception $e) {
			}
			q($db, 'DELETE FROM vtiger_invoice WHERE invoiceid = ?', array($invId));
			q($db, 'DELETE FROM vtiger_crmentity WHERE crmid = ?', array($invId));
		}
		q($db, 'DELETE FROM vtiger_goodsissue WHERE salesorder_id = ?', array($soId));
		q($db, 'DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
		q($db, 'DELETE FROM vtiger_crmentity WHERE crmid = ?', array($soId));
		$removed++;
	}

	// Lead / Contact / Account demo
	foreach (array(
		array('vtiger_leaddetails', 'leadid', "email LIKE 'lead%@tdbsolution.com'"),
		array('vtiger_contactdetails', 'contactid', "email LIKE 'demo%@tdbsolution.com'"),
		array('vtiger_account', 'accountid', "account_no LIKE 'TDB-%'"),
	) as $spec) {
		list($table, $key, $where) = $spec;
		$rs = q($db, 'SELECT ' . $key . ' FROM ' . $table . ' WHERE ' . $where);
		while ($rs && $row = $db->fetchByAssoc($rs, -1, false)) {
			$id = (int) $row[$key];
			foreach (array('vtiger_leadsubdetails', 'vtiger_leadaddress', 'vtiger_leadscf', 'vtiger_contactsubdetails', 'vtiger_contactaddress', 'vtiger_contactscf', 'vtiger_accountbillads', 'vtiger_accountshipads', 'vtiger_accountscf') as $t2) {
				try {
					q($db, 'DELETE FROM ' . $t2 . ' WHERE ' . selfKey($t2) . ' = ?', array($id));
				} catch (Exception $e) {
				}
			}
			q($db, 'DELETE FROM ' . $table . ' WHERE ' . $key . ' = ?', array($id));
			q($db, 'DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
			$removed++;
		}
	}

	// Catalog demo
	$rs = q($db, "SELECT productsservicesid FROM vtiger_productsservices WHERE sku LIKE 'KH_DEMO%' OR sku LIKE 'NL_DEMO%' OR sku LIKE 'NQ_DEMO%'");
	while ($rs && $row = $db->fetchByAssoc($rs, -1, false)) {
		$id = (int) $row['productsservicesid'];
		try {
			q($db, 'DELETE FROM vtiger_productsservicescf WHERE productsservicesid = ?', array($id));
		} catch (Exception $e) {
		}
		q($db, 'DELETE FROM vtiger_productsservices WHERE productsservicesid = ?', array($id));
		q($db, 'DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
		$removed++;
	}

	// Potentials / Activities demo
	foreach (array(
		array('vtiger_potential', 'potentialid', "potential_no LIKE 'TDB-P%'"),
		array('vtiger_activity', 'activityid', "subject LIKE 'Hoạt động demo%'"),
	) as $spec) {
		list($table, $key, $where) = $spec;
		$rs = q($db, 'SELECT ' . $key . ' FROM ' . $table . ' WHERE ' . $where);
		while ($rs && $row = $db->fetchByAssoc($rs, -1, false)) {
			$id = (int) $row[$key];
			try {
				q($db, 'DELETE FROM vtiger_potentialscf WHERE potentialid = ?', array($id));
			} catch (Exception $e) {
			}
			try {
				q($db, 'DELETE FROM vtiger_cntactivityrel WHERE activityid = ?', array($id));
			} catch (Exception $e) {
			}
			q($db, 'DELETE FROM ' . $table . ' WHERE ' . $key . ' = ?', array($id));
			q($db, 'DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
			$removed++;
		}
	}

	return $removed;
}

function selfKey($table) {
	$map = array(
		'vtiger_inventoryproductrel' => 'id',
		'vtiger_salesorder' => 'salesorderid',
		'vtiger_salesordercf' => 'salesorderid',
		'vtiger_invoice' => 'invoiceid',
		'vtiger_invoicecf' => 'invoiceid',
		'vtiger_goodsissue' => 'issueid',
		'vtiger_leadsubdetails' => 'leadsubscriptionid',
		'vtiger_leadaddress' => 'leadaddressid',
		'vtiger_leadscf' => 'leadid',
		'vtiger_contactsubdetails' => 'contactsubscriptionid',
		'vtiger_contactaddress' => 'contactaddressid',
		'vtiger_contactscf' => 'contactid',
		'vtiger_accountbillads' => 'accountaddressid',
		'vtiger_accountshipads' => 'accountaddressid',
		'vtiger_accountscf' => 'accountid',
	);
	return isset($map[$table]) ? $map[$table] : 'crmid';
}

// ==========================================================================
//  MAIN
// ==========================================================================

DemoSeeder::$db = PearDatabase::getInstance();
$db = DemoSeeder::$db;

echo "=== TDB CRM — Seed dữ liệu demo (marketing) ===\n";
echo "DB: " . (isset($dbconfig['db_name']) ? $dbconfig['db_name'] : '?') . "\n\n";

if ($cleanup) {
	$n = cleanupDemo($db);
	echo "Đã xoá $n record demo.\n";
	exit(0);
}

echo "Kế hoạch:\n";
echo "  Catalog   : 8 khóa học + 12 nguyên liệu + 4 gói nhượng quyền\n";
echo "  Accounts  : 20 công ty\n";
echo "  Contacts  : 60 khách hàng\n";
echo "  Leads     : 40 lead\n";
echo "  Potentials: 45 cơ hội\n";
echo "  Orders    : 45 đơn (kèm hoá đơn + phiếu xuất kho)\n";
echo "  Activities: 60 hoạt động\n";
echo "  Integrations: 8 kết nối + log đồng bộ mô phỏng\n";
echo "\nMode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n\n";

if (!$execute) {
	echo "Chạy với --execute để ghi vào DB.\n";
	exit(0);
}

$catalogIds = seedCatalog($db);
echo "✔ Catalog: " . count($catalogIds) . " mục\n";

$people = seedContacts($db, 60);
echo "✔ Accounts: " . count($people['accounts']) . " · Contacts: " . count($people['contacts']) . "\n";

$leadIds = seedLeads($db, 40);
echo "✔ Leads: " . count($leadIds) . "\n";

$potIds = seedPotentials($db, $people['contacts'], 45);
echo "✔ Potentials: " . count($potIds) . "\n";

$soIds = seedSalesOrders($db, $people['contacts'], $people['accounts'], $catalogIds, 45);
echo "✔ SalesOrders: " . count($soIds) . "\n";

seedActivities($db, $people['contacts'], 60);
echo "✔ Activities: " . DemoSeeder::$stats['activities'] . "\n";

seedIntegrations($db);
echo "✔ Integrations: " . DemoSeeder::$stats['connections'] . " kết nối · "
	. DemoSeeder::$stats['sync_logs'] . " log\n";

echo "\n=== Tổng kết ===\n";
foreach (DemoSeeder::$stats as $k => $v) {
	echo sprintf("  %-14s %d\n", $k, $v);
}
echo "\nDONE\n";
