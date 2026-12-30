<?php
/**
 * Takes over what somebody has confirmed.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Design\Schemes;
use Autonewshost\Design\Settings as Design;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Studio\Files;
use Autonewshost\Style\Store;
use Autonewshost\Writing\Persons;

defined( 'ABSPATH' ) || exit;

/**
 * All or nothing: everything is checked before the first change. Only ticked fields count, and
 * pictures come from the address in the proposal, never from the form.
 */
final class Takeover {

	/**
	 * Origin of a picture in the media library: url, page, at, user and rights.
	 */
	public const META = '_anh_webauftritt';

	/**
	 * Slot of Studio\Files whose rules a picture has to meet.
	 */
	private const SLOTS = array(
		'logo'    => 'logo',
		'preview' => 'background',
	);

	/**
	 * Labels of the fields.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			'name'         => __( 'Name of the newsroom', 'autonewshost' ),
			'description'  => __( 'Description', 'autonewshost' ),
			'language'     => __( 'Language', 'autonewshost' ),
			'tone'         => __( 'Tone', 'autonewshost' ),
			'audience'     => __( 'Audience', 'autonewshost' ),
			'region'       => __( 'Region', 'autonewshost' ),
			'topics_first' => __( 'Topics first', 'autonewshost' ),
			'colors'       => __( 'Colours', 'autonewshost' ),
			'fonts'        => __( 'Typefaces', 'autonewshost' ),
			'imagery'      => __( 'Visual language', 'autonewshost' ),
			'logo'         => __( 'Logo', 'autonewshost' ),
			'preview'      => __( 'Preview picture', 'autonewshost' ),
			'scheme'       => __( 'Colour scheme of the website', 'autonewshost' ),
		);
	}

	/**
	 * Takes the ticked fields over. Only fields of the target of the proposal count.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param array<string,mixed> $proposal Proposal.
	 * @param array<string,mixed> $input    take (fields), values (by field), rights, scheme.
	 * @return string[]|\WP_Error Fields taken over.
	 */
	public static function run( Actor $actor, array $proposal, array $input ) {
		$take   = array_values( array_intersect( Proposal::fields( $proposal['newsroom'] ), array_filter( (array) ( $input['take'] ?? array() ), 'is_string' ), array_keys( $proposal['items'] ) ) );
		$values = is_array( $input['values'] ?? null ) ? $input['values'] : array();
		$scheme = ! $proposal['newsroom'] && ! empty( $input['scheme'] ) && isset( $proposal['items']['colors'] );
		if ( ! $take && ! $scheme ) {
			return NewsroomGuard::invalid( array( __( 'Tick at least one proposal.', 'autonewshost' ) ) );
		}
		$pictures = array_values( array_intersect( Proposal::PICTURES, $take ) );
		if ( $pictures && empty( $input['rights'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Confirm that you may use the logo and the pictures, or take them off the list.', 'autonewshost' ) ) );
		}

		$changes = array_intersect_key( $values, array_flip( array_intersect( Proposal::STYLE, $take ) ) );
		$style   = Store::sanitize( $changes + ( Store::draft() ?? Store::active() ) );
		$pair    = $scheme ? Schemes::pair( Store::sanitize( array( 'colors' => $values['colors'] ?? array() ) )['colors'] ) : array();
		$errors  = self::text_errors( $take, $values, $proposal['newsroom'] );
		if ( array_intersect( Proposal::STYLE, $take ) ) {
			$wrong  = Store::check( $style );
			$errors = array_merge( $errors, $wrong ? array( $wrong->get_error_message() ) : array() );
		}
		if ( $scheme && ! $pair ) {
			$errors[] = __( 'The colour scheme needs at least two colours such as #13243a.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}

		$stored = self::store_pictures( $actor, $proposal, $pictures );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$saved = self::save_newsroom( $actor, $proposal['newsroom'], array_intersect_key( $values, array_flip( array_intersect( Proposal::NEWSROOM, $take ) ) ) );
		if ( ! is_wp_error( $saved ) && ( $changes || isset( $stored['logo'] ) ) ) {
			$style['logo'] = $stored['logo'] ?? $style['logo'];
			$saved         = Store::save_draft( $style );
		}
		if ( is_wp_error( $saved ) ) {
			self::remove( $stored );
			return $saved;
		}
		if ( $pair ) {
			// Own colours instead of the scheme "station": that one follows the active style, not the draft.
			Design::apply(
				array(
					'scheme' => Schemes::CUSTOM,
					'base'   => $pair[0],
					'accent' => $pair[1],
				)
			);
			$take[] = 'scheme';
		}
		update_option(
			Module::OPTION,
			array(
				'time'     => time(),
				'url'      => $proposal['url'],
				'newsroom' => $proposal['newsroom'],
				'fields'   => $take,
			),
			false
		);
		NewsroomGuard::log(
			$actor,
			'website',
			0,
			'taken_over',
			array(
				'url'    => $proposal['url'],
				'fields' => $take,
			)
		);
		return $take;
	}

	/**
	 * What is wrong with the texts. The newsroom checks the rest itself.
	 *
	 * @param string[]            $take     Ticked fields.
	 * @param array<string,mixed> $values   Values.
	 * @param int                 $newsroom Newsroom.
	 * @return string[]
	 */
	private static function text_errors( array $take, array $values, int $newsroom ): array {
		$errors = array();
		$labels = self::labels();
		if ( array_intersect( Proposal::NEWSROOM, $take ) && ! Newsrooms::find( $newsroom ) ) {
			$errors[] = __( 'This newsroom does not exist or is deactivated.', 'autonewshost' );
		}
		// Topics such as "terms like …" compare nobody.
		foreach ( array_intersect( array( 'description', 'tone', 'audience', 'region', 'imagery' ), $take ) as $field ) {
			array_push( $errors, ...Persons::errors( $labels[ $field ], NewsroomGuard::text( $values[ $field ] ?? '' ) ) );
		}
		return $errors;
	}

	/**
	 * Saves the ticked fields of the newsroom; all others are sent as they are stored.
	 *
	 * @param Actor               $actor  Who acts.
	 * @param int                 $id     Newsroom.
	 * @param array<string,mixed> $values Ticked values.
	 * @return int|\WP_Error
	 */
	private static function save_newsroom( Actor $actor, int $id, array $values ) {
		if ( ! $values ) {
			return $id;
		}
		$newsroom = Newsrooms::find( $id );
		return NewsroomActions::save_newsroom(
			$actor,
			array_intersect_key( $values, array_flip( array( 'name', 'description', 'language' ) ) ) + array(
				'name'        => $newsroom->name,
				'description' => $newsroom->description,
				'language'    => $newsroom->language,
				'ressorts'    => $newsroom->ressorts,
				'style'       => array_intersect_key( $values, Newsrooms::STYLE_FIELDS ),
			),
			$id
		);
	}

	/**
	 * Loads the confirmed pictures into the media library, with their origin.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param array<string,mixed> $proposal Proposal.
	 * @param string[]            $fields   logo, preview.
	 * @return array<string,int>|\WP_Error Attachments by field.
	 */
	private static function store_pictures( Actor $actor, array $proposal, array $fields ) {
		$site   = new Site();
		$stored = array();
		foreach ( $fields as $field ) {
			$url    = (string) $proposal['items'][ $field ]['value'];
			$result = $site->picture( $url );
			if ( ! is_wp_error( $result ) ) {
				$path   = Picture::file( $result );
				$name   = sanitize_title( (string) wp_parse_url( $proposal['url'], PHP_URL_HOST ) ) . '-' . $field . '.' . Picture::TYPES[ Picture::type( $result ) ];
				$result = Files::add(
					$actor,
					self::SLOTS[ $field ],
					array(
						'name'     => $name,
						'tmp_name' => $path,
						'error'    => UPLOAD_ERR_OK,
					)
				);
				if ( '' !== $path && is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
			if ( is_wp_error( $result ) ) {
				self::remove( $stored );
				return NewsroomGuard::invalid( array( self::labels()[ $field ] . ': ' . $result->get_error_message() ) );
			}
			$stored[ $field ] = $result['id'];
			$rights           = __( 'Right of use confirmed when it was taken over', 'autonewshost' );
			update_post_meta(
				$result['id'],
				self::META,
				wp_slash(
					array(
						'url'    => $url,
						'page'   => $proposal['url'],
						'at'     => time(),
						'user'   => $actor->user_id,
						'rights' => $rights,
					)
				)
			);
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $result['id'],
						/* translators: 1: address, 2: date, 3: note on the rights. */
						'post_content' => sprintf( __( 'Source: %1$s, loaded on %2$s. %3$s.', 'autonewshost' ), $url, wp_date( (string) get_option( 'date_format' ) ), $rights ),
					)
				)
			);
		}
		return $stored;
	}

	/**
	 * Takes pictures back that were stored for a takeover that failed.
	 *
	 * @param array<string,int> $stored Attachments.
	 */
	private static function remove( array $stored ): void {
		foreach ( $stored as $id ) {
			wp_delete_attachment( $id, true );
		}
	}
}
