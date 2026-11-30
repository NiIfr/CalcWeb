<?php
/**
 * Outbound HTTP.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Small wrapper around the WordPress HTTP API.
 */
final class Http {

	/**
	 * Send a request.
	 *
	 * @param array<string,string> $headers Headers.
	 * @param array<string,mixed>|string|null $body Body.
	 * @return array{ok:bool,code:int,json:array<string,mixed>|null,raw:string,error:string}
	 */
	public static function request( string $method, string $url, array $headers = array(), $body = null ): array {
		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => 25,
			'headers'     => $headers,
			'redirection' => 3,
		);

		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'json'  => null,
				'raw'   => '',
				'error' => $response->get_error_message(),
			);
		}

		$raw  = (string) wp_remote_retrieve_body( $response );
		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( $raw, true );

		return array(
			'ok'    => $code >= 200 && $code < 300,
			'code'  => $code,
			'json'  => is_array( $json ) ? $json : null,
			'raw'   => $raw,
			'error' => ( $code >= 200 && $code < 300 ) ? '' : self::short( $raw, $code ),
		);
	}

	/**
	 * JSON POST.
	 *
	 * @param array<string,mixed>  $payload Payload.
	 * @param array<string,string> $headers Extra headers.
	 * @return array{ok:bool,code:int,json:array<string,mixed>|null,raw:string,error:string}
	 */
	public static function json( string $method, string $url, array $payload, array $headers = array() ): array {
		$headers['Content-Type'] = 'application/json; charset=UTF-8';

		return self::request( $method, $url, $headers, wp_json_encode( $payload ) );
	}

	/**
	 * Keep gateway errors short enough for the form.
	 */
	private static function short( string $raw, int $code ): string {
		$json = json_decode( $raw, true );
		if ( is_array( $json ) ) {
			$message = $json['message'] ?? ( $json['errors']['message'] ?? '' );
			if ( is_string( $message ) && '' !== $message ) {
				return $message;
			}
		}

		$text = trim( wp_strip_all_tags( $raw ) );
		if ( function_exists( 'mb_substr' ) ) {
			$text = mb_substr( $text, 0, 240 );
		} else {
			$text = substr( $text, 0, 240 );
		}

		return '' !== $text ? $text : 'HTTP ' . $code;
	}
}
