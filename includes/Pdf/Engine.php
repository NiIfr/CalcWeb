<?php
/**
 * mPDF setup.
 *
 * @package UltraFact
 */

namespace UltraFact\Pdf;

use UltraFact\ThemeFont;

defined( 'ABSPATH' ) || exit;

/**
 * Renders RTL HTML to PDF bytes with the Vazirmatn font.
 */
final class Engine {

	/**
	 * Render a PDF.
	 */
	public static function binary( string $html, string $watermark, string $temp_dir ): string {
		if ( ! class_exists( \Mpdf\Mpdf::class ) ) {
			throw new \RuntimeException( 'کتابخانه PDF در پلاگین پیدا نشد.' );
		}

		if ( ! is_dir( $temp_dir ) ) {
			mkdir( $temp_dir, 0755, true );
		}

		$default_config = ( new \Mpdf\Config\ConfigVariables() )->getDefaults();
		$font_dirs      = $default_config['fontDir'];
		$font_dirs[]    = ULTRAFACT_PATH . 'assets/fonts';

		$default_font = ( new \Mpdf\Config\FontVariables() )->getDefaults();
		$font_data    = $default_font['fontdata'];
		$font_data['vazirmatn'] = array(
			'R'          => 'Vazirmatn-Regular.ttf',
			'B'          => 'Vazirmatn-Bold.ttf',
			'useOTL'     => 0xFF,
			'useKashida' => 75,
		);
		$theme_font = ThemeFont::installed();
		if ( is_array( $theme_font ) ) {
			foreach ( $theme_font['dirs'] as $dir ) {
				$font_dirs[] = $dir;
			}
			$font_data['theme'] = $theme_font['data'];
		}
		$family = ThemeFont::cssName();

		$mpdf = new \Mpdf\Mpdf(
			array(
				'mode'          => 'utf-8',
				'format'        => 'A4',
				'tempDir'       => $temp_dir,
				'fontDir'       => $font_dirs,
				'fontdata'      => $font_data,
				'default_font'  => $family,
				'directionality'=> 'rtl',
				'margin_top'    => 16,
				'margin_bottom' => 16,
				'margin_right'  => 12,
				'margin_left'   => 12,
			)
		);

		$mpdf->SetDirectionality( 'rtl' );
		$mpdf->SetWatermarkText( $watermark, 0.08 );
		$mpdf->showWatermarkText = true;
		$mpdf->watermark_font    = $family;
		$mpdf->WriteHTML( $html );

		return (string) $mpdf->Output( '', \Mpdf\Output\Destination::STRING_RETURN );
	}
}
