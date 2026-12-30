<?php
/**
 * Section "Take over from a website" of the admin page.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Ai\NewsdeskAi;
use Autonewshost\Ai\Provider;
use Autonewshost\Newsdesk\Api\Ai;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Newsroom;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Style\Store;
use Autonewshost\Writing\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Three steps, each with its own button: read a website, ask the AI, take over what is ticked.
 * The target is a newsroom or the whole station; only the fields that apply to it are offered.
 * For administrators only. Until the last step nothing is changed.
 */
final class Page {

	public const READ       = 'anh_website_read';
	public const ASK        = 'anh_website_ask';
	public const APPLY      = 'anh_website_apply';
	public const DISCARD    = 'anh_website_discard';
	public const TARGET     = 'anh_website_target';
	public const CAPABILITY = 'manage_options';

	/**
	 * Reads the website that was entered.
	 */
	public static function handle_read(): void {
		self::guard( self::READ );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() checks the nonce.
		$url      = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? Site::address( sanitize_text_field( wp_unslash( $_POST['url'] ) ) ) : '';
		$newsroom = isset( $_POST['newsroom'] ) ? absint( wp_unslash( $_POST['newsroom'] ) ) : 0;
		// phpcs:enable
		$result = '' === $url ? NewsroomGuard::invalid( array( __( 'Enter the address of a website.', 'autonewshost' ) ) ) : ( new Site() )->read( $url, Newsrooms::find( $newsroom ) ? $newsroom : 0 );
		if ( is_wp_error( $result ) ) {
			self::done( array( $result->get_error_message() ), 'read', compact( 'url', 'newsroom' ) );
		}
		Proposal::put( $result );
		self::done( array(), 'read' );
	}

	/**
	 * Changes what the proposals are for, without reading the website again.
	 */
	public static function handle_target(): void {
		self::guard( self::TARGET );
		$proposal = self::proposal();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checks the nonce.
		$newsroom = isset( $_POST['newsroom'] ) ? absint( wp_unslash( $_POST['newsroom'] ) ) : 0;
		if ( $newsroom && ! Newsrooms::find( $newsroom ) ) {
			self::done( array( __( 'This newsroom does not exist or is deactivated.', 'autonewshost' ) ), 'target' );
		}
		if ( $newsroom !== $proposal['newsroom'] ) {
			// A new id: a form that is still open for the former target must not count for this one.
			$proposal['id']       = wp_generate_uuid4();
			$proposal['newsroom'] = $newsroom;
			Proposal::put( $proposal );
		}
		self::done( array(), 'target' );
	}

	/**
	 * Asks the AI about the website that was read.
	 */
	public static function handle_ask(): void {
		self::guard( self::ASK );
		$proposal = self::proposal();
		$newsroom = Newsrooms::find( $proposal['newsroom'] );
		$gateway  = Service::gateway( $proposal['newsroom'] );
		$result   = is_wp_error( $gateway ) ? $gateway : Analysis::run( $gateway, $proposal, self::language( $newsroom ) );
		if ( is_wp_error( $result ) ) {
			self::done( array( $result->get_error_message() ), 'ask' );
		}
		Proposal::put( $result );
		self::done( array(), 'ask' );
	}

	/**
	 * Takes over what is ticked.
	 */
	public static function handle_apply(): void {
		self::guard( self::APPLY );
		$proposal = self::proposal();
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() checks the nonce; the stores of style and newsroom clean every field.
		$input = array(
			'take'   => isset( $_POST['take'] ) && is_array( $_POST['take'] ) ? wp_unslash( $_POST['take'] ) : array(),
			'values' => isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array(),
			'rights' => ! empty( $_POST['rights'] ),
			'scheme' => ! empty( $_POST['scheme'] ),
		);
		// phpcs:enable
		$result = Takeover::run( Actor::real( get_current_user_id() ), $proposal, $input );
		if ( is_wp_error( $result ) ) {
			self::done( array( $result->get_error_message() ), 'apply', $input );
		}
		foreach ( $result as $field ) {
			if ( isset( $proposal['items'][ $field ], $input['values'][ $field ] ) && ! in_array( $field, Proposal::PICTURES, true ) ) {
				$proposal['items'][ $field ]['value'] = self::clean( $input['values'][ $field ] );
			}
		}
		$proposal['taken'] = array_values( array_unique( array_merge( $proposal['taken'], $result ) ) );
		Proposal::put( $proposal );
		self::done( array(), 'apply', array( 'taken' => $result ) );
	}

	/**
	 * Forgets the proposals.
	 */
	public static function handle_discard(): void {
		self::guard( self::DISCARD );
		Proposal::forget();
		self::done( array(), 'discard' );
	}

	/**
	 * Stops without nonce or right.
	 *
	 * @param string $action Action of the form.
	 */
	private static function guard( string $action ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * The proposal the form was made for; goes back if it is gone or another one.
	 *
	 * @return array<string,mixed>
	 */
	private static function proposal(): array {
		$proposal = Proposal::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller has called guard().
		$id = isset( $_POST['proposal'] ) && is_string( $_POST['proposal'] ) ? sanitize_text_field( wp_unslash( $_POST['proposal'] ) ) : '';
		if ( ! $proposal || $id !== $proposal['id'] ) {
			self::done( array( __( 'These proposals are no longer there. Read the website again.', 'autonewshost' ) ), 'gone' );
		}
		return $proposal;
	}

	/**
	 * Keeps the message and goes back to the section.
	 *
	 * @param string[]            $errors Messages; empty means success.
	 * @param string              $form   What was asked for.
	 * @param array<string,mixed> $input  Entered values, or what was taken over.
	 * @return never
	 */
	private static function done( array $errors, string $form, array $input = array() ): void {
		NewsroomNotice::keep( $errors, $form, $input );
		wp_safe_redirect( Backend::url( Backend::WEBSITE, Module::SECTION ) );
		exit;
	}

	/**
	 * Text or list of texts from a form.
	 *
	 * @param mixed $value Raw value.
	 * @return string|string[]
	 */
	private static function clean( mixed $value ) {
		return is_array( $value )
			? array_values( array_filter( array_map( static fn( $entry ): string => sanitize_text_field( NewsroomGuard::text( $entry ) ), $value ) ) )
			: sanitize_textarea_field( NewsroomGuard::text( $value ) );
	}

	/**
	 * Styles of the section.
	 */
	public static function assets(): void {
		wp_enqueue_style( 'anh-style', plugins_url( 'assets/style/admin.css', ANH_FILE ), array( 'anh-nd-admin' ), ANH_VERSION );
	}

	/**
	 * Prints the section.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$notice = NewsroomNotice::take();
		$input  = array();
		if ( $notice ) {
			foreach ( $notice['errors'] as $error ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $error ) . ' ' . esc_html__( 'Nothing was saved.', 'autonewshost' ) . '</p></div>';
			}
			if ( $notice['errors'] ) {
				$input = $notice['input'];
			} else {
				self::success( $notice['form'], (array) ( $notice['input']['taken'] ?? array() ) );
			}
		}
		$proposal = Proposal::get();
		echo '<p>' . esc_html__( 'Reads a website and proposes values for the station style and a newsroom. Nothing changes until you take something over.', 'autonewshost' ) . '</p>';
		$last = Module::last();
		if ( $last ) {
			/* translators: 1: date and time, 2: address. */
			echo '<p>' . esc_html( sprintf( __( 'Last taken over on %1$s from %2$s.', 'autonewshost' ), self::date( $last['time'] ), $last['url'] ) ) . '</p>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only preselects a newsroom.
		$asked  = isset( $_GET['newsroom'] ) ? absint( wp_unslash( $_GET['newsroom'] ) ) : null;
		$chosen = $input['newsroom'] ?? $asked ?? $proposal['newsroom'] ?? null;
		self::entry( (string) ( $input['url'] ?? $proposal['url'] ?? '' ), null === $chosen ? null : (int) $chosen );
		if ( $proposal ) {
			$newsroom = Newsrooms::find( $proposal['newsroom'] );
			self::summary( $proposal );
			self::ask( $proposal, $newsroom );
			self::proposals( $proposal, $newsroom, isset( $input['values'] ) ? $input : array() );
		}
	}

	/**
	 * Message after a form without errors.
	 *
	 * @param string   $form  What was done.
	 * @param string[] $taken Fields taken over.
	 */
	private static function success( string $form, array $taken ): void {
		$texts = array(
			'read'    => __( 'The website was read. Check the proposals below.', 'autonewshost' ),
			'ask'     => __( 'The AI has answered. Check the proposals below.', 'autonewshost' ),
			'discard' => __( 'The proposals were removed.', 'autonewshost' ),
			/* translators: %s: list of fields. */
			'apply'   => sprintf( __( 'Taken over: %s.', 'autonewshost' ), implode( ', ', array_intersect_key( Takeover::labels(), array_flip( $taken ) ) ) ),
		);
		if ( ! isset( $texts[ $form ] ) ) {
			return;
		}
		echo '<div class="notice notice-success"><p>' . esc_html( $texts[ $form ] );
		if ( array_intersect( array( ...Proposal::STYLE, 'logo' ), $taken ) ) {
			printf( ' %1$s <a href="%2$s">%3$s</a>', esc_html__( 'The station style is a draft and has no effect until you apply it.', 'autonewshost' ), esc_url( Backend::url( Backend::WEBSITE, 'style' ) ), esc_html__( 'Open the draft', 'autonewshost' ) );
		}
		if ( in_array( 'preview', $taken, true ) ) {
			echo ' ' . esc_html__( 'The preview picture is in the media library now, for example as background of a studio.', 'autonewshost' );
		}
		echo '</p></div>';
	}

	/**
	 * Step 1: address and newsroom.
	 *
	 * @param string   $url    Address so far.
	 * @param int|null $chosen Target so far, null if none was chosen.
	 */
	private static function entry( string $url, ?int $chosen ): void {
		self::open( self::READ, 'anh-web-entry' );
		printf(
			'<p><label for="anh-web-url">%1$s</label><input type="text" inputmode="url" id="anh-web-url" name="url" class="regular-text" value="%2$s" placeholder="https://example.org" maxlength="500" required></p>',
			esc_html__( 'Address of the website', 'autonewshost' ),
			esc_attr( $url )
		);
		self::targets( 'anh-web-newsroom', $chosen );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Read the website', 'autonewshost' ) . '</button></p>';
		echo '</form><p class="description">' . esc_html__( 'The start page, up to three pages about the owner, three stylesheets, the logo and the preview picture are loaded, without signing in and without running scripts. This can take a minute. The colours, typefaces and pictures of other people are protected: use only your own website, or take others as a suggestion only.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Choice of the target: a newsroom or the whole station. The first newsroom is preselected.
	 *
	 * @param string   $id     Id of the select.
	 * @param int|null $chosen Target so far, null if none was chosen.
	 */
	private static function targets( string $id, ?int $chosen ): void {
		$newsrooms = Newsrooms::all();
		if ( ! $newsrooms ) {
			echo '<input type="hidden" name="newsroom" value="0">';
			return;
		}
		$chosen ??= $newsrooms[0]->id;
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Take over for', 'autonewshost' ) . '</label><select id="' . esc_attr( $id ) . '" name="newsroom">';
		foreach ( $newsrooms as $newsroom ) {
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $newsroom->id, selected( $newsroom->id, $chosen, false ), esc_html( $newsroom->name ) );
		}
		printf( '<option value="0"%1$s>%2$s</option>', selected( 0, $chosen, false ), esc_html__( 'Whole station (station style)', 'autonewshost' ) );
		echo '</select></p>';
	}

	/**
	 * What was read, and what was not.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 */
	private static function summary( array $proposal ): void {
		echo '<h3>' . esc_html__( 'Proposals', 'autonewshost' ) . '</h3><p>';
		/* translators: 1: address, 2: date and time. */
		echo esc_html( sprintf( __( 'From %1$s, read on %2$s.', 'autonewshost' ), $proposal['url'], self::date( $proposal['time'] ) ) ) . ' ';
		echo esc_html__( 'The proposals are kept for one day.', 'autonewshost' ) . '</p>';
		if ( Newsrooms::all() ) {
			self::open( self::TARGET, 'anh-web-entry' );
			self::id( $proposal );
			self::targets( 'anh-web-target', $proposal['newsroom'] );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Show these fields', 'autonewshost' ) . '</button></p></form>';
		}
		$notes = array_merge( $proposal['notes'], $proposal['newsroom'] ? array() : ( $proposal['ai_notes'] ?? array() ) );
		if ( $notes ) {
			echo '<div class="notice notice-warning inline"><ul class="anh-web-notes">';
			foreach ( $notes as $note ) {
				echo '<li>' . esc_html( $note ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	/**
	 * Step 2: ask the AI. Says before who gets what, and what it costs.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 * @param Newsroom|null       $newsroom Its newsroom.
	 */
	private static function ask( array $proposal, ?Newsroom $newsroom ): void {
		$station = ! $proposal['newsroom'];
		echo '<div class="anh-web-ai"><h4>' . ( $station ? esc_html__( 'Visual language', 'autonewshost' ) : esc_html__( 'Tone and orientation', 'autonewshost' ) ) . '</h4>';
		$state = Service::state( $proposal['newsroom'] );
		if ( ! $state['ready'] ) {
			printf(
				'<p>%1$s %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Only an AI can propose these.', 'autonewshost' ),
				esc_html( '' !== $state['problem'] ? $state['problem'] : __( 'No AI connection is set up.', 'autonewshost' ) ),
				esc_url( Backend::url( Backend::CONNECTIONS, 'ai' ) ),
				esc_html__( 'Connections', 'autonewshost' )
			);
			return;
		}
		$count = count( $station ? $proposal['pictures'] : $proposal['texts'] );
		if ( ! $count ) {
			echo '<p>' . esc_html( Analysis::nothing( $station ) ) . '</p></div>';
			return;
		}
		$quote = Provider::get() instanceof NewsdeskAi ? Ai::quote( $proposal['newsroom'], Analysis::length( $proposal, self::language( $newsroom ) ), $station ? $count : 0 ) : null;
		if ( $station && $quote && ! $quote['images'] ) {
			echo '<p>' . esc_html__( 'This connection cannot look at pictures. The visual language stays unknown.', 'autonewshost' ) . '</p></div>';
			return;
		}
		echo '<ul class="anh-web-notes"><li>';
		/* translators: %s: names of AI services. */
		echo esc_html( sprintf( __( 'Service: %s', 'autonewshost' ), $state['services'] ? implode( ', ', $state['services'] ) : __( 'unknown', 'autonewshost' ) ) ) . '</li><li>';
		if ( $quote && $quote['free'] ) {
			esc_html_e( 'Costs: none', 'autonewshost' );
		} elseif ( $quote && null !== $quote['usd'] ) {
			/* translators: %s: amount of money. */
			echo esc_html( sprintf( __( 'Costs: about %s, estimated', 'autonewshost' ), ltrim( Currency::format_usd( $quote['usd'] ), '≈ ' ) ) );
		} else {
			esc_html_e( 'Costs: unknown. The limit of the connection applies.', 'autonewshost' );
		}
		echo '</li><li>';
		echo esc_html(
			$station
				/* translators: %d: number of pictures. */
				? sprintf( __( 'Sent are: pictures of the start page, made smaller (%d). They may show or name people.', 'autonewshost' ), $count )
				/* translators: %d: number of pages. */
				: sprintf( __( 'Sent are: titles and texts of the pages read (%d). They may name people.', 'autonewshost' ), $count )
		);
		echo '</li></ul>';
		self::open( self::ASK );
		self::id( $proposal );
		echo '<button type="submit" class="button">' . ( Proposal::asked( $proposal ) ? esc_html__( 'Ask the AI again', 'autonewshost' ) : esc_html__( 'Ask the AI', 'autonewshost' ) ) . '</button></form></div>';
	}

	/**
	 * Language the AI answers in: of the newsroom, for the station of the website.
	 *
	 * @param Newsroom|null $newsroom Newsroom.
	 */
	private static function language( ?Newsroom $newsroom ): string {
		return $newsroom ? $newsroom->language : (string) get_bloginfo( 'language' );
	}

	/**
	 * Step 3: the list with a tick for each proposal.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 * @param Newsroom|null       $newsroom Its newsroom.
	 * @param array<string,mixed> $input    Entered values after an error.
	 */
	private static function proposals( array $proposal, ?Newsroom $newsroom, array $input ): void {
		$current = self::current( $newsroom );
		$labels  = Takeover::labels();
		$ticked  = array_filter( (array) ( $input['take'] ?? array() ), 'is_string' );
		self::open( self::APPLY );
		self::id( $proposal );
		echo '<table class="widefat striped anh-web-list"><thead><tr><td class="check-column"><input type="checkbox" id="anh-web-all"><label for="anh-web-all">' . esc_html__( 'Select all', 'autonewshost' ) . '</label></td>';
		foreach ( array( __( 'Field', 'autonewshost' ), __( 'So far', 'autonewshost' ), __( 'Proposal', 'autonewshost' ), __( 'Found', 'autonewshost' ) ) as $title ) {
			echo '<th scope="col">' . esc_html( $title ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( Proposal::fields( $proposal['newsroom'] ) as $field ) {
			$item = $proposal['items'][ $field ] ?? null;
			$id   = 'anh-web-' . $field;
			echo '<tr><td class="check-column">';
			if ( $item ) {
				printf( '<input type="checkbox" name="take[]" value="%1$s" id="%2$s-take"%3$s>', esc_attr( $field ), esc_attr( $id ), checked( in_array( $field, $ticked, true ), true, false ) );
			}
			echo '</td><th scope="row">' . ( $item ? '<label for="' . esc_attr( $id ) . '-take">' . esc_html( $labels[ $field ] ) . '</label>' : esc_html( $labels[ $field ] ) );
			if ( in_array( $field, $proposal['taken'], true ) ) {
				echo '<span class="description">' . esc_html__( 'taken over', 'autonewshost' ) . '</span>';
			}
			echo '</th><td data-label="' . esc_attr__( 'So far', 'autonewshost' ) . '">';
			self::so_far( $field, $current[ $field ] ?? '' );
			echo '</td><td data-label="' . esc_attr__( 'Proposal', 'autonewshost' ) . '">';
			if ( $item ) {
				self::field( $field, $labels[ $field ], $input['values'][ $field ] ?? $item['value'], (string) ( $proposal['thumbs'][ $field ] ?? '' ) );
			} else {
				echo '<em>' . esc_html__( 'unknown', 'autonewshost' ) . '</em>';
				if ( ! Proposal::asked( $proposal ) && in_array( $field, Proposal::BY_AI, true ) ) {
					echo ' <span class="description">' . esc_html__( 'Only an AI can propose this.', 'autonewshost' ) . '</span>';
				}
			}
			echo '</td><td data-label="' . esc_attr__( 'Found', 'autonewshost' ) . '">';
			if ( $item ) {
				$time = 'AI' === $item['place'] ? Proposal::asked( $proposal ) : $proposal['time'];
				printf(
					'<code>%1$s</code><br><a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a><br>%4$s',
					esc_html( 'AI' === $item['place'] ? __( 'Proposal of the AI', 'autonewshost' ) : $item['place'] ),
					esc_url( $item['url'] ),
					esc_html( mb_strimwidth( (string) preg_replace( '#^https?://#', '', $item['url'] ), 0, 60, '…' ) ),
					esc_html( self::date( $time ) )
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( ! $proposal['newsroom'] && isset( $proposal['items']['colors'] ) ) {
			echo '<p><label><input type="checkbox" name="scheme" value="1"' . checked( ! empty( $input['scheme'] ), true, false ) . '> ' . esc_html__( 'Also use the two main colours as colour scheme of this website. This takes effect at once and can be changed in the Customizer.', 'autonewshost' ) . '</label></p>';
		}
		if ( ! $proposal['newsroom'] && array_intersect( Proposal::PICTURES, array_keys( $proposal['items'] ) ) ) {
			echo '<p><label><input type="checkbox" name="rights" value="1"> ' . esc_html__( 'I may use the ticked logo and picture here. They are copied to the media library with their source.', 'autonewshost' ) . '</label></p>';
		}
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Take over what is ticked', 'autonewshost' ) . '</button></p></form>';
		self::open( self::DISCARD );
		echo '<button type="submit" class="button-link">' . esc_html__( 'Remove the proposals', 'autonewshost' ) . '</button></form>';
	}

	/**
	 * Values so far: of the newsroom, and of the draft of the style or else the active style.
	 *
	 * @param Newsroom|null $newsroom Newsroom.
	 * @return array<string,mixed>
	 */
	private static function current( ?Newsroom $newsroom ): array {
		$values = array_intersect_key( Store::draft() ?? Store::active(), array_flip( array( ...Proposal::STYLE, 'logo' ) ) );
		return $newsroom ? $values + array(
			'name'        => $newsroom->name,
			'description' => $newsroom->description,
			'language'    => $newsroom->language,
		) + $newsroom->style : $values;
	}

	/**
	 * A value so far.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 */
	private static function so_far( string $field, mixed $value ): void {
		if ( 'colors' === $field ) {
			self::swatches( (array) $value );
		} elseif ( 'logo' === $field && $value ) {
			echo wp_get_attachment_image(
				(int) $value,
				'medium',
				false,
				array(
					'class'   => 'anh-web-picture',
					'loading' => 'eager',
				)
			);
		} elseif ( $value ) {
			echo nl2br( esc_html( (string) $value ) );
		}
		if ( ! $value && 'preview' !== $field ) {
			echo '<span class="description">' . esc_html__( 'empty', 'autonewshost' ) . '</span>';
		}
	}

	/**
	 * Input for a proposal.
	 *
	 * @param string $field Field.
	 * @param string $label Label.
	 * @param mixed  $value Value.
	 * @param string $thumb Small copy of a picture as data URI.
	 */
	private static function field( string $field, string $label, mixed $value, string $thumb ): void {
		if ( in_array( $field, Proposal::PICTURES, true ) ) {
			// The copy was made by Picture::scaled(); esc_url() would drop a data URI.
			echo '' === $thumb ? '<span class="description">' . esc_html__( 'No preview.', 'autonewshost' ) . '</span>' : '<img class="anh-web-picture" src="' . esc_attr( $thumb ) . '" alt="' . esc_attr( $label ) . '">';
			return;
		}
		if ( 'colors' === $field ) {
			$colors = array_values( (array) self::clean( (array) $value ) );
			self::swatches( $colors );
			echo '<div class="anh-web-colors">';
			for ( $i = 0; $i < Store::MAX_COLORS; $i++ ) {
				/* translators: %d: number of the colour. */
				printf( '<input type="text" name="values[colors][]" value="%1$s" maxlength="7" size="8" placeholder="#13243a" aria-label="%2$s">', esc_attr( $colors[ $i ] ?? '' ), esc_attr( sprintf( __( 'Colour %d', 'autonewshost' ), $i + 1 ) ) );
			}
			echo '</div>';
			return;
		}
		$text = NewsroomGuard::text( $value );
		if ( in_array( $field, array( 'name', 'language', 'region', 'fonts' ), true ) ) {
			printf( '<input type="text" name="values[%1$s]" value="%2$s" aria-label="%3$s"%4$s>', esc_attr( $field ), esc_attr( $text ), esc_attr( $label ), 'language' === $field ? ' size="4" maxlength="3"' : ' class="widefat"' );
			return;
		}
		printf( '<textarea name="values[%1$s]" class="widefat" rows="4" aria-label="%2$s">%3$s</textarea>', esc_attr( $field ), esc_attr( $label ), esc_textarea( $text ) );
		if ( 'topics_first' === $field ) {
			echo '<span class="description">' . esc_html__( 'One per line. Stories with these words come first.', 'autonewshost' ) . '</span>';
		}
	}

	/**
	 * Fields in the colours of a list.
	 *
	 * @param mixed[] $colors Colours.
	 */
	private static function swatches( array $colors ): void {
		$colors = preg_grep( '/^#[0-9a-f]{6}$/iD', array_map( array( NewsroomGuard::class, 'text' ), $colors ) );
		if ( ! $colors ) {
			return;
		}
		echo '<div class="anh-web-swatches">';
		foreach ( $colors as $color ) {
			printf( '<span class="anh-style-swatch"><span style="background-color:%1$s" title="%1$s"></span></span>', esc_attr( $color ) );
		}
		echo '</div>';
	}

	/**
	 * Date and time as set in WordPress.
	 *
	 * @param int $time Time.
	 */
	private static function date( int $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Names the proposal a form belongs to.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 */
	private static function id( array $proposal ): void {
		echo '<input type="hidden" name="proposal" value="' . esc_attr( $proposal['id'] ) . '">';
	}

	/**
	 * Opens a form for admin-post.php with its nonce.
	 *
	 * @param string $action Action.
	 * @param string $css    Class.
	 */
	private static function open( string $action, string $css = '' ): void {
		printf( '<form method="post" action="%1$s" class="%2$s"><input type="hidden" name="action" value="%3$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $css ), esc_attr( $action ) );
		// Without an id: there are several forms on the page.
		echo str_replace( ' id="_wpnonce"', '', wp_nonce_field( $action, '_wpnonce', true, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- made by WordPress.
	}
}
