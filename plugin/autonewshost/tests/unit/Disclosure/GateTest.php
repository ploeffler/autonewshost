<?php
/**
 * Tests for the publishing gate.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Disclosure;

use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GateTest extends TestCase {

	public function test_complete_payload_passes(): void {
		$label = Label::for( 'episode', array( 'auto_approved' => true ) );
		Gate::assert(
			array(
				'disclosure'    => $label,
				'auto_approved' => true,
				'text'          => "Neues\n" . $label['short'],
				'caption'       => $label['short'],
				'description'   => '<p>' . $label['description'] . '</p>',
				'subtitle'      => $label['subtitle'],
				'overlay'       => $label['overlay'],
				'spoken'        => $label['spoken'],
				'metadata'      => $label['metadata'] + array( 'title' => 'x' ),
			)
		);
		$this->addToAssertionCount( 1 );
	}

	public function test_label_survives_a_json_round_trip(): void {
		$label   = Label::for( 'post', array( 'language' => 'en' ) );
		$payload = array(
			'disclosure' => $label,
			'text'       => $label['short'],
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- no WordPress in unit tests.
		Gate::assert( json_decode( (string) json_encode( $payload ), true ) );
		$this->addToAssertionCount( 1 );
	}

	public static function bad_payloads(): array {
		$label = Label::for( 'episode' );
		$short = $label['short'];
		$ok    = array(
			'disclosure' => $label,
			'text'       => $short,
		);
		return array(
			'not an array'            => array( 'text' ),
			'no disclosure'           => array( array( 'text' => $short ) ),
			'emptied text in label'   => array( array_replace_recursive( $ok, array( 'disclosure' => array( 'short' => '' ) ) ) ),
			'altered overlay'         => array( array_replace_recursive( $ok, array( 'disclosure' => array( 'overlay' => ' ' ) ) ) ),
			'unknown kind'            => array( array_replace_recursive( $ok, array( 'disclosure' => array( 'kind' => 'x' ) ) ) ),
			'label but no output'     => array( array( 'disclosure' => $label ) ),
			'text without label'      => array( array( 'text' => 'Neues' ) + $ok ),
			'one output lacks it'     => array( $ok + array( 'description' => 'Neues' ) ),
			'output not a string'     => array( $ok + array( 'overlay' => null ) ),
			'hidden in comment'       => array( array( 'text' => "<!-- $short -->" ) + $ok ),
			'hidden in script'        => array( array( 'text' => "<script>$short</script>" ) + $ok ),
			'hidden in attribute'     => array( array( 'text' => "<img alt=\"$short\">" ) + $ok ),
			'metadata incomplete'     => array( $ok + array( 'metadata' => array( 'anh_ai_generated' => 'true' ) ) ),
			'auto approval concealed' => array( $ok + array( 'auto_approved' => true ) ),
		);
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider bad_payloads
	 */
	#[DataProvider( 'bad_payloads' )]
	public function test_incomplete_payload_is_refused( mixed $payload ): void {
		$this->expectException( MissingDisclosure::class );
		Gate::assert( $payload );
	}
}
