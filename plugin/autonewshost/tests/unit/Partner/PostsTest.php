<?php
/**
 * What a decision about a text of a partner leaves behind, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Partner\Partner;
use Autonewshost\Partner\Posts;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * The origin of a text and the credit of a picture: a partner is always named, a picture only with
 * the text for the credit, the author and the licence, and foreign text never reaches a post as it
 * came.
 */
final class PostsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'esc_html__' )->returnArg( 1 );
		Functions\when( 'sanitize_text_field' )->alias( static fn( $value ): string => trim( strip_tags( (string) $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the stand-in for sanitize_text_field.
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( $value ): string => trim( strip_tags( (string) $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the stand-in for wp_strip_all_tags.
		Functions\when( 'esc_html' )->alias( static fn( $value ): string => htmlspecialchars( (string) $value, ENT_QUOTES ) );
		Functions\when( 'esc_url' )->alias( static fn( $value ): string => preg_match( '#^https?://#i', (string) $value ) ? (string) $value : '' );
		Functions\when( 'wp_kses_post' )->alias( static fn( $value ): string => (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $value ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A partner that allows pictures.
	 *
	 * @param array<string,mixed> $change Fields that differ.
	 * @return array<string,mixed>
	 */
	private function partner( array $change = array() ): array {
		return array_merge(
			array(
				'id'           => 7,
				'name'         => 'Verein Recherche',
				'site'         => 'https://partner.example.org/',
				'use'          => Partner::USE_ACCEPT,
				'active'       => true,
				'confirms'     => false,
				'images'       => true,
				'image_credit' => 'Bild: %author% (%license%), %partner%',
			),
			$change
		);
	}

	/**
	 * A text of a partner.
	 *
	 * @param array<string,mixed> $change Fields that differ.
	 * @return array<string,mixed>
	 */
	private function item( array $change = array() ): array {
		return array_merge(
			array(
				'id'    => 12,
				'title' => 'Brücke gesperrt',
				'text'  => '<p>Die Brücke ist seit Montag gesperrt.</p>',
				'url'   => 'https://partner.example.org/bruecke',
			),
			$change
		);
	}

	public function test_a_picture_needs_the_permission_the_text_for_the_credit_the_author_and_the_licence(): void {
		$this->assertSame(
			'Bild: Anna Muster (CC BY 4.0), Verein Recherche',
			Posts::credit(
				$this->partner(),
				array(
					'author'  => 'Anna Muster',
					'license' => 'CC BY 4.0',
				)
			)
		);
		$this->assertSame(
			'',
			Posts::credit(
				$this->partner( array( 'images' => false ) ),
				array(
					'author'  => 'Anna Muster',
					'license' => 'CC BY 4.0',
				)
			)
		);
		$this->assertSame(
			'',
			Posts::credit(
				$this->partner(),
				array(
					'author'  => '',
					'license' => 'CC BY 4.0',
				)
			)
		);
		$this->assertSame(
			'',
			Posts::credit(
				$this->partner(),
				array(
					'author'  => 'Anna Muster',
					'license' => '',
				)
			)
		);
		$this->assertSame(
			'',
			Posts::credit(
				$this->partner( array( 'image_credit' => '' ) ),
				array(
					'author'  => 'Anna Muster',
					'license' => 'CC BY 4.0',
				)
			)
		);
	}

	public function test_the_origin_names_the_partner_the_original_and_the_credit(): void {
		$line = Posts::origin_line( $this->partner(), $this->item(), 'Bild: Anna Muster (CC BY 4.0)' );
		$this->assertStringContainsString( 'anh-partner-origin', $line );
		$this->assertStringContainsString( 'https://partner.example.org/', $line );
		$this->assertStringContainsString( 'Verein Recherche', $line );
		$this->assertStringContainsString( 'https://partner.example.org/bruecke', $line );
		$this->assertStringContainsString( 'Bild: Anna Muster (CC BY 4.0)', $line );
	}

	public function test_a_name_from_outside_is_escaped_at_the_origin(): void {
		$line = Posts::origin_line(
			$this->partner(
				array(
					'name' => 'Verein "mit" <script>alert(1)</script>',
					'site' => 'javascript:alert(1)',
				)
			),
			$this->item()
		);
		$this->assertStringNotContainsString( '<script>', $line );
		$this->assertStringContainsString( '&quot;mit&quot;', $line );
		$this->assertStringNotContainsString( 'javascript:', $line );
	}

	public function test_the_text_of_a_partner_is_cleaned_and_stands_as_it_is(): void {
		$content = Posts::content( $this->partner(), $this->item( array( 'text' => '<script>alert(1)</script><p>Die Brücke ist gesperrt.</p>' ) ), Partner::USE_ACCEPT );
		$this->assertStringNotContainsString( '<script>', $content );
		$this->assertStringContainsString( '<p>Die Brücke ist gesperrt.</p>', $content );
		$this->assertStringContainsString( 'anh-partner-origin', $content );
	}

	public function test_material_is_marked_as_not_checked(): void {
		$content = Posts::content( $this->partner(), $this->item(), Partner::USE_MATERIAL );
		$this->assertStringContainsString( 'anh-partner-material', $content );
		$this->assertStringContainsString( 'Material of Verein Recherche', $content );
	}

	public function test_a_link_names_the_text_and_the_partner(): void {
		$content = Posts::content( $this->partner(), $this->item( array( 'title' => 'Brücke "Nord"' ) ), Partner::USE_LINK );
		$this->assertStringContainsString( 'A text of Verein Recherche', $content );
		$this->assertStringContainsString( 'Brücke &quot;Nord&quot;', $content );
		$this->assertStringContainsString( 'https://partner.example.org/bruecke', $content );
	}
}
