<?php
/**
 * Generate TDB brand logo assets (PNG) for the marketing CRM.
 * Run: php scripts/generate_tdb_brand_assets.php
 */
$root = dirname(__DIR__);
$out = array(
    $root . '/layouts/v7/resources/Images/tdb-logo.png',
    $root . '/layouts/v7/skins/images/tdb-logo.png',
    $root . '/layouts/v7/modules/Quotes/resources/images/tdb-excel-logo.png',
    $root . '/layouts/v7/modules/Warehouse/resources/images/tdb-print-logo.png',
    $root . '/layouts/v7/resources/Images/tdb-login-logo.png',
);

$fontBold = '/System/Library/Fonts/Supplemental/Arial Bold.ttf';
$fontReg  = '/System/Library/Fonts/Supplemental/Arial.ttf';

function tdbGradientLogo($w, $h, $fontBold, $fontReg, $small = false) {
    $im = imagecreatetruecolor($w, $h);
    imagesavealpha($im, true);
    imagealphablending($im, true);
    $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
    imagefill($im, 0, 0, $transparent);

    // Mark: rounded square with gradient
    $markSize = (int) ($h * 0.86);
    $mx = 0;
    $my = (int) (($h - $markSize) / 2);
    $radius = (int) ($markSize * 0.24);

    // Draw gradient manually (horizontal)
    $c1 = array(15, 98, 254);   // #0F62FE
    $c2 = array(0, 194, 168);   // #00C2A8
    for ($x = 0; $x < $markSize; $x++) {
        $t = $markSize > 1 ? $x / ($markSize - 1) : 0;
        $r = (int) round($c1[0] + ($c2[0] - $c1[0]) * $t);
        $g = (int) round($c1[1] + ($c2[1] - $c1[1]) * $t);
        $b = (int) round($c1[2] + ($c2[2] - $c1[2]) * $t);
        $col = imagecolorallocate($im, $r, $g, $b);
        // vertical span of the rounded rect for this column
        for ($y = $my; $y < $my + $markSize; $y++) {
            $inCorner = false;
            if ($y < $my + $radius && $x < $radius) {
                $dx = $radius - $x; $dy = $radius - ($y - $my);
                $inCorner = ($dx * $dx + $dy * $dy) > $radius * $radius;
            } elseif ($y < $my + $radius && $x > $markSize - $radius) {
                $dx = $x - ($markSize - $radius); $dy = $radius - ($y - $my);
                $inCorner = ($dx * $dx + $dy * $dy) > $radius * $radius;
            } elseif ($y > $my + $markSize - $radius && $x < $radius) {
                $dx = $radius - $x; $dy = ($y - ($my + $markSize - $radius));
                $inCorner = ($dx * $dx + $dy * $dy) > $radius * $radius;
            } elseif ($y > $my + $markSize - $radius && $x > $markSize - $radius) {
                $dx = $x - ($markSize - $radius); $dy = ($y - ($my + $markSize - $radius));
                $inCorner = ($dx * $dx + $dy * $dy) > $radius * $radius;
            }
            if (!$inCorner) {
                imagesetpixel($im, $mx + $x, $y, $col);
            }
        }
    }

    // White "T" glyph inside the mark
    $white = imagecolorallocate($im, 255, 255, 255);
    $barW = (int) ($markSize * 0.56);
    $barH = (int) ($markSize * 0.13);
    $stemW = (int) ($markSize * 0.13);
    $stemH = (int) ($markSize * 0.46);
    $barX = $mx + (int) (($markSize - $barW) / 2);
    $barY = $my + (int) ($markSize * 0.24);
    imagefilledrectangle($im, $barX, $barY, $barX + $barW, $barY + $barH, $white);
    $stemX = $mx + (int) (($markSize - $stemW) / 2);
    imagefilledrectangle($im, $stemX, $barY + $barH, $stemX + $stemW, $barY + $barH + $stemH, $white);

    // Wordmark "TDB"
    $textX = $markSize + (int) ($h * 0.10);
    $label = 'TDB';
    $size = (int) ($h * 0.50);
    $bbox = imagettfbbox($size, 0, $fontBold, $label);
    $textW = $bbox[2] - $bbox[0];
    $textH = $bbox[1] - $bbox[7];
    $textY = (int) (($h - $textH) / 2) - $bbox[7];

    $navy = imagecolorallocate($im, 7, 26, 61);
    imagettftext($im, $size, 0, $textX, $textY, $navy, $fontBold, $label);

    if (!$small) {
        // sub-label "SOLUTION"
        $sub = 'SOLUTION';
        $subSize = (int) ($h * 0.145);
        $sb = imagettfbbox($subSize, 0, $fontReg, $sub);
        $subW = $sb[2] - $sb[0];
        $gray = imagecolorallocate($im, 110, 122, 140);
        imagettftext($im, $subSize, 0, $textX + 2, $textY + (int) ($h * 0.235), $gray, $fontReg, $sub);
    }

    $totalW = $textX + $textW + (int) ($h * 0.08);
    return array($im, $totalW);
}

function savePng($im, $w, $path) {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $canvas = imagecreatetruecolor($w, imagesy($im));
    imagesavealpha($canvas, true);
    imagealphablending($canvas, false);
    $t = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
    imagefilledrectangle($canvas, 0, 0, $w, imagesy($im), $t);
    imagealphablending($canvas, true);
    imagecopy($canvas, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
    imagepng($canvas, $path, 9);
    imagedestroy($canvas);
    imagedestroy($im);
    echo "wrote $path (" . imagesx($canvas) . "x" . imagesy($canvas) . ")\n";
}

// main logo 866x490 style -> wide
list($im, $w) = tdbGradientLogo(866, 300, $fontBold, $fontReg, false);
savePng($im, $w, $out[0]);
savePng($im, $w, $out[1]);
savePng($im, $w, $out[2]);
savePng($im, $w, $out[3]);

// login logo (square-ish)
list($im2, $w2) = tdbGradientLogo(500, 260, $fontBold, $fontReg, false);
savePng($im2, $w2, $out[4]);
