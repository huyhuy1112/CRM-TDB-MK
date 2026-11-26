<?php
/**
 * One-off rebranding script: replace client brand tokens with TDB tokens.
 * Usage: php scripts/_rebrand_replace.php
 */
$root = dirname(__DIR__);
chdir($root);

$exts = array('php', 'tpl', 'js', 'css', 'yml', 'md', 'sql', 'sh', 'txt');
$skipDirs = array('./vendor', './libraries', './.git', './node_modules');

$rules = array(
	// asset filenames
	'tdb-brand.css'      => 'tdb-brand.css',
	'tdb-excel-logo.png'  => 'tdb-excel-logo.png',
	'tdb-print-logo.png'  => 'tdb-print-logo.png',
	'tdb-login-bg.png'    => 'tdb-login-bg.png',
	'tdb-login-bg.png' => 'tdb-login-bg.png',
	'tdb-login-logo.png'  => 'tdb-login-logo.png',
	'tdb-login-left.png'  => 'tdb-login-left.png',
	'tdb-login-left.png' => 'tdb-login-left.png',
	'tdb-login-slide-1.png' => 'tdb-login-slide-1.png',
	'tdb-login-slide-2.png' => 'tdb-login-slide-2.png',
	'tdb-login-slide-3.png' => 'tdb-login-slide-3.png',
	'tdb-logo.png'        => 'tdb-logo.png',
	// CSS class names
	'tdb-logo'            => 'tdb-logo',
	'tdb-brand'           => 'tdb-brand',
	// visible text
	'TDB'                => 'TDB',
	'TDB'                => 'TDB',
	'TDB'                => 'TDB',
	'TDB'                => 'TDB',
	'TDBCRM'              => 'TDBCRM',
	'TDB'                 => 'TDB',
);

$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS));
$changed = 0;
foreach ($rii as $file) {
	$path = $file->getPathname();
	$ext = strtolower($file->getExtension());
	if (!in_array($ext, $exts, true)) {
		continue;
	}
	$rel = './' . ltrim(substr($path, 2), './');
	$skip = false;
	foreach ($skipDirs as $sd) {
		if (strpos($rel, $sd . '/') === 0) {
			$skip = true;
			break;
		}
	}
	if ($skip) {
		continue;
	}
	$content = file_get_contents($path);
	$orig = $content;
	foreach ($rules as $from => $to) {
		$content = str_replace($from, $to, $content);
	}
	if ($content !== $orig) {
		file_put_contents($path, $content);
		echo "updated: $rel\n";
		$changed++;
	}
}
echo "--- $changed file(s) updated\n";
