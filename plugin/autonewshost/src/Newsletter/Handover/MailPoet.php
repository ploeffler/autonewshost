<?php
/**
 * Hand-over to MailPoet.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter\Handover;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the edition as a MailPoet draft for one list. MailPoet's own API for newsletters is a
 * paid feature, so the services its editor uses are called; the body is one text block with
 * the finished HTML and a footer with MailPoet's own unsubscribe link. Sending needs a sending
 * method set up in MailPoet, otherwise MailPoet refuses and says why.
 */
final class MailPoet implements Target {

	public const ID = 'mailpoet';

	/**
	 * The newsletter type MailPoet's editor creates.
	 */
	private const TYPE = 'standard';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'MailPoet';
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed(): bool {
		return class_exists( '\MailPoet\DI\ContainerWrapper' ) && class_exists( '\MailPoet\Newsletter\NewsletterSaveController' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function lists(): array {
		if ( ! $this->installed() ) {
			return array();
		}
		$lists = array();
		foreach ( (array) \MailPoet\API\API::MP( 'v1' )->getLists() as $list ) {
			$list = (array) $list;
			$id   = (string) ( $list['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$lists[] = array(
				'id'   => $id,
				'name' => (string) ( $list['name'] ?? $id ),
			);
		}
		return $lists;
	}

	/**
	 * {@inheritDoc}
	 */
	public function hand( array $edition, string $list_id, bool $send ): Outcome {
		if ( ! $this->installed() ) {
			return Outcome::failed( __( 'MailPoet is not active.', 'autonewshost' ) );
		}
		$segment = (int) $list_id;
		if ( $segment < 1 ) {
			return Outcome::failed( __( 'Choose a list first.', 'autonewshost' ) );
		}
		$container  = \MailPoet\DI\ContainerWrapper::getInstance();
		$newsletter = $container->get( \MailPoet\Newsletter\NewsletterSaveController::class )->save(
			array(
				'subject'  => (string) $edition['subject'],
				'type'     => self::TYPE,
				'segments' => array( $segment ),
				'body'     => (string) wp_json_encode( $this->body( (string) $edition['html'] ) ),
			)
		);
		$remote     = (string) $newsletter->getId();
		if ( '' === $remote ) {
			return Outcome::failed( __( 'MailPoet did not take the edition.', 'autonewshost' ) );
		}
		if ( ! $send ) {
			return Outcome::ok( $remote );
		}
		$refused = self::refused(
			$container->get( \MailPoet\API\JSON\v1\SendingQueue::class )->add( array( 'newsletter_id' => (int) $remote ) )
		);
		return '' === $refused ? Outcome::ok( $remote ) : Outcome::failed( $refused );
	}

	/**
	 * Why MailPoet did not start the sending, empty when it did.
	 *
	 * @param mixed $answer Answer of MailPoet's sending queue.
	 */
	private static function refused( $answer ): string {
		if ( is_object( $answer ) && isset( $answer->status ) && 200 === (int) $answer->status ) {
			return '';
		}
		$errors   = is_object( $answer ) && isset( $answer->errors ) && is_array( $answer->errors ) ? $answer->errors : array();
		$messages = array();
		foreach ( $errors as $error ) {
			$error = (array) $error;
			if ( isset( $error['message'] ) && is_scalar( $error['message'] ) ) {
				$messages[] = (string) $error['message'];
			}
		}
		return $messages ? implode( ' ', $messages ) : __( 'MailPoet did not start the sending.', 'autonewshost' );
	}

	/**
	 * The body of a MailPoet newsletter: the edition in one text block, then the footer with
	 * MailPoet's unsubscribe link.
	 *
	 * @param string $html Finished edition.
	 * @return array<string,mixed>
	 */
	private function body( string $html ): array {
		return array(
			'content'      => array(
				'type'        => 'container',
				'orientation' => 'vertical',
				'blocks'      => array(
					self::row(
						array(
							array(
								'type' => 'text',
								'text' => $html,
							),
						)
					),
					self::row(
						array(
							array(
								'type'   => 'footer',
								'text'   => '<p><a href="[link:unsubscribe]">' . esc_html__( 'Unsubscribe from this newsletter', 'autonewshost' ) . '</a></p>',
								'styles' => array( 'text' => array( 'fontSize' => '12px' ) ),
							),
						)
					),
				),
			),
			'globalStyles' => array(
				'text' => array(
					'fontFamily' => 'Arial',
					'fontSize'   => '16px',
					'color'      => '#000000',
				),
			),
		);
	}

	/**
	 * One row of a MailPoet body with one column that holds the blocks.
	 *
	 * @param array<int,array<string,mixed>> $blocks Blocks of the column.
	 * @return array<string,mixed>
	 */
	private static function row( array $blocks ): array {
		return array(
			'type'        => 'container',
			'orientation' => 'horizontal',
			'styles'      => array(),
			'blocks'      => array(
				array(
					'type'        => 'container',
					'orientation' => 'vertical',
					'styles'      => array( 'block' => array( 'backgroundColor' => 'transparent' ) ),
					'blocks'      => $blocks,
				),
			),
		);
	}
}
