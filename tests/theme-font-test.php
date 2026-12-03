<?php
/**
 * The PDF picks the theme's regular and bold files and ignores the rest.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/ThemeFont.php';

use UltraFact\ThemeFont;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

$dir = sys_get_temp_dir() . '/ultrafact-font-' . getmypid();
mkdir( $dir );
$regular = $dir . '/regular.ttf';
$bold    = $dir . '/bold.otf';
$web     = $dir . '/web.woff2';
file_put_contents( $regular, 'r' );
file_put_contents( $bold, 'b' );
file_put_contents( $web, 'w' );

$picked = ThemeFont::pick(
	array(
		array( 'weight' => '400', 'file' => $regular ),
		array( 'weight' => '700', 'file' => $bold ),
		array( 'weight' => '400', 'file' => $web ),
	)
);
check( $regular === $picked['regular'] && $bold === $picked['bold'], 'regular and bold theme files are kept' );

$only = ThemeFont::pick( array( array( 'weight' => '400', 'file' => $regular ) ) );
check( $regular === $only['regular'] && $regular === $only['bold'], 'one file covers both weights' );

$none = ThemeFont::pick( array( array( 'weight' => '400', 'file' => $web ) ) );
check( array() === $none, 'a web font is not embedded in the PDF' );

if ( $failed > 0 ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "theme font ok\n";
