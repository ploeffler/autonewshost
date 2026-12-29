<?php
/**
 * A test AI and a stand-in for Piper for the writing help.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;

/**
 * No request leaves the test.
 */
trait WritingHelp {

	/**
	 * Puts a test AI in place of the connections.
	 *
	 * @param mixed ...$answers See FakeAi; by default a fitting draft or the material as it is.
	 */
	protected function writing_ai( mixed ...$answers ): FakeAi {
		$ai = new FakeAi(
			...$answers ? $answers : array(
				static fn( Request $request ): array => 'writing_help' === $request->purpose
					? array_map(
						static fn( array $field ): mixed => match ( $field['type'] ) {
						'array'   => array(),
						'boolean' => false,
						default   => isset( $field['enum'] ) ? '' : 'calm, short sentences',
						},
						$request->schema['properties']
					)
					: array( 'text' => 'Die neue Radbrücke in Musterstadt ist offen.' ),
			)
		);
		add_filter( 'anh_ai_gateway', static fn(): FakeAi => $ai );
		return $ai;
	}

	/**
	 * Installs fake-piper.php with some voices.
	 *
	 * @param string ...$voices Names.
	 * @return string Folder.
	 */
	protected function install_piper( string ...$voices ): string {
		$dir = get_temp_dir() . 'anh-piper-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		foreach ( $voices as $voice ) {
			touch( "$dir/$voice.onnx" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			touch( "$dir/$voice.onnx.json" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		copy( dirname( __DIR__ ) . '/Render/fake-piper.php', "$dir/piper" );
		chmod( "$dir/piper", 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		add_filter( 'anh_piper_path', static fn(): string => "$dir/piper" );
		add_filter( 'anh_piper_voices_dir', static fn(): string => $dir );
		return $dir;
	}
}
