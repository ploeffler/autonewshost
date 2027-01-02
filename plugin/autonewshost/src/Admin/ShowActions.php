<?php
/**
 * Changes to show templates.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Focus;
use Autonewshost\Show\Template;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks the actor's rights and the input. The nonce is checked
 * by the caller that takes the HTTP request. Input is unslashed.
 *
 * A deactivated show has the post status `draft`.
 */
final class ShowActions {

	/**
	 * Settings that decide what may go on air without a human. Changing them
	 * needs the right to approve episodes, not only to manage shows.
	 */
	public const RELEASE_FIELDS = array( 'approval', 'min_rating', 'include_contradictory', 'include_unverifiable' );

	/**
	 * Creates a show ($id 0) or changes it. Studio and schedule stay as stored.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input Form fields; lists as text with one entry per line.
	 * @param int                 $id    Show id, 0 for a new one.
	 * @return int|\WP_Error Show id.
	 */
	public static function save( Actor $actor, array $input, int $id = 0 ) {
		$old = $id ? Template::get( $id ) : array();
		if ( $id && ! $old ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$newsroom = (int) NewsroomGuard::text( $input['newsroom_id'] ?? 0 );
		// A move needs the right in both newsrooms.
		foreach ( array_unique( array_filter( array( $newsroom, (int) ( $old['newsroom_id'] ?? 0 ) ) ) ) as $concerned ) {
			$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SHOWS, $concerned );
			if ( $denied ) {
				return $denied;
			}
		}
		$errors = array();
		if ( ! $newsroom || ( (int) ( $old['newsroom_id'] ?? 0 ) !== $newsroom && ! Repository::find( $newsroom ) ) ) {
			$errors[] = __( 'Choose an active newsroom.', 'autonewshost' );
		}

		$before = $old ? $old : Template::defaults_for( sanitize_key( NewsroomGuard::text( $input['format'] ?? '' ) ) );
		$data   = array_merge( $before, array_intersect_key( $input, Template::defaults() ) );
		// Not part of this form.
		$data['studio_id']   = $before['studio_id'];
		$data['schedule_id'] = $before['schedule_id'];
		foreach ( array( 'include_contradictory', 'include_unverifiable' ) as $flag ) {
			$data[ $flag ] = ! empty( $input[ $flag ] );
		}
		$data['channels']        = (array) ( $input['channels'] ?? array() );
		$data['sections']        = self::sections( $input['sections'] ?? '', $errors );
		$data['blocked_terms']   = NewsroomGuard::lines( $input['blocked_terms'] ?? '' );
		$data['blocked_sources'] = NewsroomGuard::lines( $input['blocked_sources'] ?? '' );
		foreach ( $data['blocked_sources'] as $source ) {
			if ( ! Template::sanitize( array( 'blocked_sources' => array( $source ) ) )['blocked_sources'] ) {
				/* translators: %s: entered value. */
				$errors[] = sprintf( __( '"%s" is not a domain.', 'autonewshost' ), sanitize_text_field( $source ) );
			}
		}
		$look = NewsroomGuard::text( $data['style'] );
		$data = Template::sanitize( $data );
		if ( $look !== $data['style'] ) {
			$errors[] = Styles::OWN === $look ? __( 'Describe your own visual style, or choose another one.', 'autonewshost' ) : __( 'This visual style does not exist.', 'autonewshost' );
		}
		if ( '' !== $data['focus'] && $data['focus'] !== $before['focus'] && '' === Focus::name( $data['focus'] ) ) {
			$errors[] = __( 'This focus topic does not exist.', 'autonewshost' );
		}

		if ( ! Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $newsroom ) ) {
			foreach ( self::RELEASE_FIELDS as $field ) {
				if ( $data[ $field ] !== $before[ $field ] ) {
					return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only people who may approve episodes can change the release rules of a show.', 'autonewshost' ) );
				}
			}
		}

		// A change of the show type or the newsroom leaves the editor behind; a newly chosen one
		// stays and is checked below.
		$carried = (int) ( $old[ Template::FIELD_EDITOR ] ?? 0 );
		$chosen  = (int) $data[ Template::FIELD_EDITOR ];
		$moved   = $old && ( $data['format'] !== $old['format'] || (int) $data['newsroom_id'] !== (int) $old['newsroom_id'] );
		if ( $moved && $chosen === $carried ) {
			$data[ Template::FIELD_EDITOR ] = 0;
		}

		$errors = array_merge( $errors, Template::validate( $data ) );
		if ( $errors ) {
			return NewsroomGuard::invalid( array_values( array_unique( $errors ) ) );
		}
		$inactive = $id && 'draft' === get_post_status( $id );
		$saved    = Template::save( $data, $id );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( $inactive ) {
			// Template::save() publishes.
			self::set_status( (int) $saved, false );
		}
		NewsroomGuard::log( $actor, 'show', (int) $saved, $id ? 'updated' : 'created' );
		return (int) $saved;
	}

	/**
	 * Activates or deactivates a show. Nothing is deleted.
	 *
	 * @param Actor $actor  Who acts.
	 * @param int   $id     Show id.
	 * @param bool  $active New state.
	 * @return int|\WP_Error Show id.
	 */
	public static function set_active( Actor $actor, int $id, bool $active ) {
		$show = Template::get( $id );
		if ( ! $show ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SHOWS, (int) $show['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		self::set_status( $id, $active );
		NewsroomGuard::log( $actor, 'show', $id, $active ? 'activated' : 'deactivated' );
		return $id;
	}

	/**
	 * Sets the post status that stands for the state.
	 *
	 * @param int  $id     Show id.
	 * @param bool $active New state.
	 */
	private static function set_status( int $id, bool $active ): void {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $active ? 'publish' : 'draft',
			)
		);
	}

	/**
	 * Lines "section" or "section:weight".
	 *
	 * @param mixed    $input  Text of the field.
	 * @param string[] $errors Collects problems.
	 * @return array<int,array{section:string,weight:int}>
	 */
	private static function sections( mixed $input, array &$errors ): array {
		$sections = array();
		foreach ( NewsroomGuard::lines( $input ) as $line ) {
			$parts  = array_map( 'trim', explode( ':', $line, 2 ) );
			$weight = $parts[1] ?? '1';
			if ( '' === sanitize_title( $parts[0] ) || ! ctype_digit( $weight ) || (int) $weight < 1 || (int) $weight > 100 ) {
				/* translators: %s: entered line. */
				$errors[] = sprintf( __( 'Invalid section "%s": use "name" or "name:weight" with a weight from 1 to 100.', 'autonewshost' ), sanitize_text_field( $line ) );
				continue;
			}
			$sections[] = array(
				'section' => $parts[0],
				'weight'  => (int) $weight,
			);
		}
		return $sections;
	}
}
