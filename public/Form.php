<?php
/**
 * Public form markup.
 *
 * @package UltraFact
 */

namespace UltraFact\Frontend;

use UltraFact\Conditions;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the fields an administrator built.
 */
final class Form {

	/**
	 * Full form HTML.
	 *
	 * @param array<string,mixed> $form Form.
	 */
	public static function html( array $form ): string {
		ob_start();
		?>
		<div class="uf" data-form="<?php echo esc_attr( (string) $form['id'] ); ?>">
			<div class="uf-layout">
				<div class="uf-fields">
					<p class="uf-kicker">وبلبز</p>
					<h2 class="uf-title"><?php echo esc_html( (string) $form['title'] ); ?></h2>
					<?php foreach ( $form['schema']['sections'] ?? array() as $section ) : ?>
						<?php if ( ! is_array( $section ) ) { continue; } ?>
						<section class="uf-section">
							<h3><?php echo esc_html( (string) ( $section['title'] ?? '' ) ); ?></h3>
							<?php foreach ( $section['fields'] ?? array() as $field ) : ?>
								<?php
								if ( ! is_array( $field ) ) {
									continue;
								}
								$visible = Conditions::isVisible( $field, array() );
								echo self::field( $field, $visible ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field() escapes.
								?>
							<?php endforeach; ?>
						</section>
					<?php endforeach; ?>
				</div>
				<aside class="uf-summary">
					<p class="uf-kicker">جمع سفارش</p>
					<ul class="uf-lines" id="uf-lines"></ul>
					<p class="uf-total" id="uf-total"></p>
					<p class="uf-deposit" id="uf-deposit"></p>
					<div class="uf-modes" id="uf-modes">
						<label data-mode="full"><input type="radio" name="uf_mode" value="full" checked> پرداخت یکجا با زرین‌پال</label>
						<label data-mode="deposit"><input type="radio" name="uf_mode" value="deposit"> رزرو و بیعانه با زرین‌پال</label>
						<label data-mode="snapp" hidden><input type="radio" name="uf_mode" value="snapp"> اقساط اسنپ‌پی</label>
						<label data-mode="digipay"><input type="radio" name="uf_mode" value="digipay"> اقساط دیجی‌پی</label>
					</div>
					<p class="uf-snapp" id="uf-snapp"></p>
					<label class="uf-accept"><input type="checkbox" id="uf-accept"> خلاصه قرارداد را خواندم و می‌پذیرم.</label>
					<div class="uf-actions">
						<button type="button" class="uf-button uf-button-ghost" data-action="preview"><?php echo self::icon( 'doc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>متن قرارداد</span></button>
						<button type="button" class="uf-button uf-button-ghost" data-action="quote"><?php echo self::icon( 'print' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>چاپ پیش‌فاکتور</span></button>
						<button type="button" class="uf-button" data-action="pay"><span>ثبت سفارش و پرداخت</span></button>
						<button type="button" class="uf-button uf-button-line" data-action="consult"><?php echo self::icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>درخواست مشاوره</span></button>
					</div>
					<p class="uf-message" id="uf-message" role="status"></p>
				</aside>
			</div>
			<div class="uf-modal" id="uf-modal" hidden>
				<div class="uf-modal-card" role="dialog" aria-modal="true" aria-labelledby="uf-modal-title">
					<button type="button" class="uf-modal-close" data-action="close-modal">بستن</button>
					<div class="uf-modal-body" id="uf-modal-body"></div>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Small line icon for an action button.
	 */
	private static function icon( string $name ): string {
		$paths = array(
			'doc'   => '<path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v5h5M8 13h8M8 17h6"/>',
			'print' => '<path d="M7 8V4h10v4"/><path d="M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="7" y="14" width="10" height="6" rx="1"/>',
			'phone' => '<path d="M8 3h3l1 4-2 1a12 12 0 0 0 6 6l1-2 4 1v3a2 2 0 0 1-2 2A16 16 0 0 1 4 7a2 2 0 0 1 2-2z"/>',
		);

		$path = $paths[ $name ] ?? '';

		return '<svg class="uf-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">' . $path . '</svg>';
	}

	/**
	 * One field.
	 *
	 * @param array<string,mixed> $field Field.
	 */
	private static function field( array $field, bool $visible ): string {
		$id    = (string) $field['id'];
		$type  = (string) ( $field['type'] ?? 'text' );
		$label = (string) ( $field['label'] ?? '' );
		$help  = (string) ( $field['help'] ?? '' );
		$star  = ! empty( $field['required'] ) ? ' <span class="uf-star">*</span>' : '';
		$hidden = $visible ? '' : ' hidden';

		if ( 'note' === $type ) {
			return '<div class="uf-note uf-field" data-id="' . esc_attr( $id ) . '" data-type="note"' . $hidden . '>' . esc_html( $label ) . '</div>';
		}

		$body = '<label class="uf-label" for="uf-' . esc_attr( $id ) . '">' . esc_html( $label ) . $star . '</label>';
		$body .= self::control( $field );
		if ( '' !== $help ) {
			$body .= '<p class="uf-help">' . esc_html( $help ) . '</p>';
		}

		return '<div class="uf-field" data-id="' . esc_attr( $id ) . '" data-type="' . esc_attr( $type ) . '"' . $hidden . '>' . $body . '</div>';
	}

	/**
	 * The input for a field type.
	 *
	 * @param array<string,mixed> $field Field.
	 */
	private static function control( array $field ): string {
		$id          = (string) $field['id'];
		$type        = (string) ( $field['type'] ?? 'text' );
		$placeholder = (string) ( $field['placeholder'] ?? '' );
		$name        = 'uf_' . $id;

		if ( 'textarea' === $type ) {
			return '<textarea id="uf-' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $placeholder ) . '"></textarea>';
		}

		if ( 'select' === $type ) {
			$html = '<select id="uf-' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"><option value="">انتخاب کن</option>';
			foreach ( $field['options'] ?? array() as $option ) {
				if ( ! is_array( $option ) ) {
					continue;
				}
				$html .= '<option value="' . esc_attr( (string) $option['id'] ) . '">' . esc_html( (string) $option['label'] ) . '</option>';
			}
			return $html . '</select>';
		}

		if ( 'radio' === $type || 'checkbox' === $type ) {
			$html  = '<div class="uf-choices">';
			$input = 'checkbox' === $type ? 'checkbox' : 'radio';
			foreach ( $field['options'] ?? array() as $option ) {
				if ( ! is_array( $option ) ) {
					continue;
				}
				$html .= '<label><input type="' . esc_attr( $input ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $option['id'] ) . '"> '
					. esc_html( (string) $option['label'] ) . '</label>';
			}
			return $html . '</div>';
		}

		if ( 'file' === $type ) {
			return '<input type="file" id="uf-' . esc_attr( $id ) . '" accept="image/*">'
				. '<input type="hidden" data-file="' . esc_attr( $id ) . '" value="">';
		}

		$html_type = 'color' === $type ? 'color' : ( 'tel' === $type ? 'tel' : ( 'url' === $type ? 'url' : 'text' ) );
		return '<input type="' . esc_attr( $html_type ) . '" id="uf-' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
	}
}
