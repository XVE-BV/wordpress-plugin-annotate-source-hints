<?php
/**
 * Path tests: which project root the plugin finds, and the paths it reports,
 * for each WordPress layout. Every case runs in its own PHP process, because
 * ABSPATH and ANNOTATE_SOURCE_HINTS_ROOT are constants.
 *
 * Run: php tests/paths-test.php
 */

// Child: one layout. Minimal stand-ins for the WordPress functions involved.
if ( isset( $argv[1] ) && 'case' === $argv[1] ) {
	define( 'ABSPATH', getenv( 'T_ABSPATH' ) );
	if ( getenv( 'T_ROOT' ) ) {
		define( 'ANNOTATE_SOURCE_HINTS_ROOT', getenv( 'T_ROOT' ) );
	}
	function wp_normalize_path( $path ) {
		$path = preg_replace( '|(?<=.)/+|', '/', str_replace( '\\', '/', $path ) );
		return ':' === substr( $path, 1, 1 ) ? ucfirst( $path ) : $path;
	}
	function trailingslashit( $value ) {
		return rtrim( $value, '/\\' ) . '/';
	}
	function apply_filters( $hook, $value ) {
		return $value;
	}
	function add_filter() {}
	function add_action() {}
	require dirname( __DIR__ ) . '/annotate-source-hints.php';
	echo annotate_source_hints_relative( getenv( 'T_FILE' ) );
	exit;
}

$base = sys_get_temp_dir() . '/ash-paths-' . getmypid();
$make = function ( $dirs ) use ( $base ) {
	foreach ( $dirs as $dir ) {
		@mkdir( "$base/$dir", 0777, true );
	}
};
$make( array( 'root/.git', 'root/wp-content/themes/t', 'public/.git', 'public/public/wp-content/themes/t', 'bedrock/.git', 'bedrock/web/wp', 'bedrock/web/app/themes/t', 'nogit/public/wp-content/themes/t' ) );

$cases = array(
	'WordPress at the repository root'  => array( "$base/root/", "$base/root/wp-content/themes/t/parts/header.html", '', 'wp-content/themes/t/parts/header.html' ),
	'WordPress in public/'              => array( "$base/public/public/", "$base/public/public/wp-content/themes/t/parts/header.html", '', 'public/wp-content/themes/t/parts/header.html' ),
	'Bedrock: web/wp, themes in web/app' => array( "$base/bedrock/web/wp/", "$base/bedrock/web/app/themes/t/parts/header.html", '', 'web/app/themes/t/parts/header.html' ),
	'no .git: relative to WordPress'    => array( "$base/nogit/public/", "$base/nogit/public/wp-content/themes/t/parts/header.html", '', 'wp-content/themes/t/parts/header.html' ),
	'ANNOTATE_SOURCE_HINTS_ROOT wins'   => array( "$base/nogit/public/", "$base/nogit/public/wp-content/themes/t/parts/header.html", "$base/nogit", 'public/wp-content/themes/t/parts/header.html' ),
	'a file outside the root stays absolute' => array( "$base/root/", "$base/elsewhere/x.php", '', str_replace( '\\', '/', "$base/elsewhere/x.php" ) ),
);

$failed = 0;
foreach ( $cases as $name => list( $abspath, $file, $root, $expected ) ) {
	$env = array( 'T_ABSPATH' => $abspath, 'T_FILE' => $file, 'T_ROOT' => $root );
	$process = proc_open( array( PHP_BINARY, __FILE__, 'case' ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, null, $env + getenv() );
	$got = stream_get_contents( $pipes[1] );
	$err = stream_get_contents( $pipes[2] );
	proc_close( $process );
	$ok = $got === $expected || ( ':' === substr( $expected, 1, 1 ) && 0 === strcasecmp( $got, $expected ) );
	printf( "%s %s%s\n", $ok ? 'PASS' : 'FAIL', $name, $ok ? '' : " :: got '$got', expected '$expected' $err" );
	$failed += $ok ? 0 : 1;
}

// Clean up the temporary layouts.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
foreach ( $it as $entry ) {
	$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
}
rmdir( $base );

echo $failed ? "$failed FAILED\n" : "ALL PASSED\n";
exit( $failed ? 1 : 0 );
