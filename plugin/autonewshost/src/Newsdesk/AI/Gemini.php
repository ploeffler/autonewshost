<?php
/**
 * Google Gemini through its OpenAI-compatible interface (beta).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Gemini provider: the compatible client with Google's fixed address.
 */
final class Gemini extends HostedCompatible {

	public const BASE          = 'https://generativelanguage.googleapis.com/v1beta/openai';
	public const MODEL         = 'gemini-helium';
	public const MODEL_ROUTINE = 'gemini-3.5-flash-lite';
	public const MODEL_HARD    = 'gemini-4-neon';

	/** {@inheritDoc} */
	public static function id(): string {
		return 'gemini';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return 'Google Gemini';
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return self::hosted_fields( self::MODEL, self::MODEL_ROUTINE, self::MODEL_HARD );
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'Google Gemini API (https://generativelanguage.googleapis.com)',
			'purpose'     => __( 'Checks and grouping decisions by the Gemini models.', 'autonewshost' ),
			'data'        => __( 'Titles and texts of the reports of an event and the check instructions.', 'autonewshost' ),
			'terms_url'   => 'https://ai.google.dev/gemini-api/terms',
			'privacy_url' => 'https://policies.google.com/privacy',
		);
	}

	/** {@inheritDoc} */
	protected function base(): string {
		return self::BASE;
	}

	/** {@inheritDoc} */
	protected function check_account( string $key ): ?array {
		return str_starts_with( $key, 'sk-' ) ? KeyCheck::result( KeyCheck::WRONG_KIND, self::label() ) : null;
	}

	/** {@inheritDoc} */
	protected function check_models( callable $ask ): array {
		return KeyCheck::models_without_credit( self::label(), $this->models_in_use(), $ask );
	}

	/** {@inheritDoc} */
	protected function ask_model( string $model ): array {
		return Http::request( 'GET', $this->base() . '/models/' . rawurlencode( $model ), $this->headers(), null, 8 );
	}
}
