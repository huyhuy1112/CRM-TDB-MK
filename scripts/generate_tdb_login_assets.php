<?php
/**
 * Generate TDB login page background/hero images.
 * Run: php scripts/generate_tdb_login_assets.php
 */
$root = dirname(__DIR__);
$fontBold = '/System/Library/Fonts/Supplemental/Arial Bold.ttf';
$fontReg  = '/System/Library/Fonts/Supplemental/Arial.ttf';

function drawTextCentered($im, $font, $size, $text, $y, $color) {
    $bbox = imagettfbbox($size, 0, $font, $text);
    $w = imagesx($im);
    $textW = $bbox[2] - $bbox[0];
    $textH = $bbox[1] - $bbox[7];
    imagettftext($im, $size, 0, (int) (($w - $textW) / 2), $y, $color, $font, $text);
    return $textH;
}

function gradientCanvas($w, $h, $c1, $c2) {
    $im = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; $y++) {
        $t = $h > 1 ? $y / ($h - 1) : 0;
        $r = (int) round($c1[0] + ($c2[0] - $c1[0]) * $t);
        $g = (int) round($c1[1] + ($c2[1] - $c1[1]) * $t);
        $b = (int) round($c1[2] + ($c2[2] - $c1[2]) * $t);
        $col = imagecolorallocate($im, $r, $g, $b);
        imageline($im, 0, $y, $w, $y, $col);
    }
    return $im;
}

function addBlob($im, $cx, $cy, $rx, $ry, $color, $alpha = 100) {
    $c = imagecolorallocatealpha($im, $color[0], $color[1], $color[2], $alpha);
    imagefilledellipse($im, $cx, $cy, $rx * 2, $ry * 2, $c);
}

$navy  = array(7, 26, 61);
$blue  = array(15, 98, 254);
$teal  = array(0, 194, 168);
$white = array(255, 255, 255);

// --- tdb-login-left.png (471x530) : hero card ---
$im = gradientCanvas(471, 530, $blue, $navy);
addBlob($im, 60, 90, 110, 110, $teal, 105);
addBlob($im, 410, 430, 140, 140, $teal, 112);
addBlob($im, 400, 80, 70, 70, $white, 120);
$wc = imagecolorallocate($im, 255, 255, 255);
$mark = 130;
$mb = imagettfbbox($mark, 0, $fontBold, 'TDB');
$mw = $mb[2] - $mb[0];
imagettftext($im, $mark, 0, (int) ((471 - $mw) / 2), 250, $wc, $fontBold, 'TDB');
drawTextCentered($im, $fontReg, 20, 'SOLUTION', 285, $wc);
drawTextCentered($im, $fontReg, 15, 'CRM · Sales · Warehouse · Support', 320, imagecolorallocatealpha($im, 255, 255, 255, 40));
drawTextCentered($im, $fontReg, 14, 'crm.tdbsolution.com', 470, imagecolorallocatealpha($im, 255, 255, 255, 55));
imagepng($im, $root . '/layouts/v7/resources/Images/tdb-login-left.png', 9);
echo "wrote tdb-login-left.png\n";

// --- tdb-login-bg.png (1024x438) : wide banner ---
$im = gradientCanvas(1024, 438, $navy, $blue);
addBlob($im, 160, 120, 170, 170, $teal, 108);
addBlob($im, 880, 340, 190, 190, $teal, 115);
$wc = imagecolorallocate($im, 255, 255, 255);
drawTextCentered($im, $fontBold, 64, 'TDB CRM', 200, $wc);
drawTextCentered($im, $fontReg, 24, 'Giải pháp quản trị khách hàng toàn diện', 250, imagecolorallocatealpha($im, 255, 255, 255, 30));
imagepng($im, $root . '/layouts/v7/resources/Images/tdb-login-bg.png', 9);
echo "wrote tdb-login-bg.png\n";

// --- slides ---
$slides = array(
    array('tdb-login-slide-1.png', 693, 559, 'Bán hàng', 'Quản lý cơ hội, báo giá, đơn hàng'),
    array('tdb-login-slide-2.png', 1024, 1024, 'Kho hàng', 'Xuất nhập, tồn kho, phiếu giao hàng'),
    array('tdb-login-slide-3.png', 576, 1024, 'Chăm sóc khách hàng', 'Zalo OA, phân ca, vòng đời khách hàng'),
);
foreach ($slides as $s) {
    list($file, $w, $h, $title, $desc) = $s;
    $im = gradientCanvas($w, $h, $blue, $navy);
    addBlob($im, (int) ($w * 0.2), (int) ($h * 0.25), (int) ($w * 0.3), (int) ($w * 0.3), $teal, 110);
    addBlob($im, (int) ($w * 0.8), (int) ($h * 0.75), (int) ($w * 0.35), (int) ($w * 0.35), $teal, 118);
    $wc = imagecolorallocate($im, 255, 255, 255);
    drawTextCentered($im, $fontBold, (int) ($w * 0.09), $title, (int) ($h * 0.5), $wc);
    drawTextCentered($im, $fontReg, (int) ($w * 0.035), $desc, (int) ($h * 0.58), imagecolorallocatealpha($im, 255, 255, 255, 35));
    imagepng($im, $root . '/layouts/v7/resources/Images/' . $file, 9);
    echo "wrote $file\n";
}
