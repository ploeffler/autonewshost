<?php
/**
 * The assistant "Create anchor".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Loras;
use Autonewshost\I18n\Language;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Module as AvatarModule;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Style\Styles;
use Autonewshost\Writing\Persons;
use Autonewshost\Writing\Sample;

defined( 'ABSPATH' ) || exit;

/**
 * Leads from a description to a person with picture, clothes per show, voice and test video.
 * Everything happens in a draft; only adopt() changes the person. Every method checks the
 * actor's right to manage the staff of the newsroom. Null means that there is no such draft.
 */
final class Wizard {

	/**
	 * Longest name, description of the looks and text of the test video.
	 */
	private const MAX_NAME       = 100;
	private const MAX_APPEARANCE = 1000;

	/**
	 * Seconds after which an adoption counts as interrupted.
	 */
	private const STALE = 120;

	/**
	 * Drafts of a newsroom.
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function drafts( Actor $actor, int $newsroom ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		return array_map(
			static function ( array $draft ): array {
				$image = $draft['picture'] ? $draft['picture'] : (int) array_key_first( Pictures::all( $draft ) );
				return array(
					'id'        => $draft['id'],
					'name'      => (string) ( $draft['fields']['name'] ?? '' ),
					'member_id' => $draft['member_id'],
					'changed'   => $draft['changed'],
					'url'       => $image ? (string) wp_get_attachment_image_url( $image, 'medium' ) : '',
				);
			},
			Draft::of( $newsroom )
		);
	}

	/**
	 * Starts a draft for a new person, or opens the one of an existing person.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input newsroom_id for a new person, member_id for an existing one.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start( Actor $actor, array $input ) {
		$id       = absint( NewsroomGuard::text( $input['member_id'] ?? 0 ) );
		$member   = $id ? Repository::member( $id ) : null;
		$newsroom = $member ? $member->newsroom_id : absint( NewsroomGuard::text( $input['newsroom_id'] ?? 0 ) );
		if ( $id && ( ! $member || Roles::PRESENTER !== $member->role ) ) {
			return NewsroomGuard::invalid( array( __( 'This presenter does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist or is deactivated.', 'autonewshost' ) ) );
		}
		$drafts = Draft::of( $newsroom );
		foreach ( $member ? $drafts : array() as $draft ) {
			if ( $draft['member_id'] === $member->id ) {
				return self::describe( $actor, $draft );
			}
		}
		if ( count( $drafts ) >= Draft::MAX ) {
			/* translators: %d: number of drafts. */
			return NewsroomGuard::invalid( array( sprintf( __( 'There are %d drafts already. Adopt or discard one first.', 'autonewshost' ), Draft::MAX ) ) );
		}
		$values = $member ? array(
			'motion'     => Repository::motion_prompt( $member->id ),
			'appearance' => Presenters::appearance( $member->id ),
			'shows'      => Outfits::of( $member->id ),
		) : array();
		return self::describe( $actor, Draft::create( $newsroom, $member, $actor->user_id, $values ) );
	}

	/**
	 * A draft the actor may work on.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $id    Draft id.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	private static function draft( Actor $actor, string $id ) {
		$draft = Draft::get( strtolower( $id ) );
		if ( ! $draft ) {
			return null;
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $draft['newsroom_id'] );
		return $denied ? $denied : Pictures::sync( $draft );
	}

	/**
	 * Calls something with a draft and describes the draft afterwards.
	 *
	 * @param Actor    $actor  Who acts.
	 * @param string   $id     Draft id.
	 * @param \Closure $action Gets the draft; an error or null is handed on.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	private static function with( Actor $actor, string $id, \Closure $action ) {
		$draft = self::draft( $actor, $id );
		if ( ! is_array( $draft ) ) {
			return $draft;
		}
		$result = $action( $draft );
		if ( is_wp_error( $result ) || null === $result ) {
			return $result;
		}
		$draft = Draft::get( $draft['id'] );
		return $draft ? self::describe( $actor, $draft ) : null;
	}

	/**
	 * A draft with everything its pages show.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $id    Draft id.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function show( Actor $actor, string $id ) {
		return self::with( $actor, $id, static fn( array $draft ): array => $draft );
	}

	/**
	 * Throws a draft away. The person stays as they are, and pictures stay in the media library.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $id    Draft id.
	 * @return array{deleted:bool}|\WP_Error|null
	 */
	public static function discard( Actor $actor, string $id ) {
		$draft = self::draft( $actor, $id );
		if ( ! is_array( $draft ) ) {
			return $draft;
		}
		Draft::delete( $draft['id'] );
		NewsroomGuard::log( $actor, 'newsroom', $draft['newsroom_id'], 'anchor_discarded' );
		return array( 'deleted' => true );
	}

	/**
	 * Stores what was typed or chosen. Everything that is left out stays.
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $id    Draft id.
	 * @param array<string,mixed> $input fields (name, age, looks, hair, clothing, expression, light, outfit,
	 *                                   format, panels), prompts (overview, portrait, outfit, lora; empty for the
	 *                                   built text), picture, shows (show => attachment), voice, service_voice,
	 *                                   motion_prompt, appearance, text (of the test video), style and
	 *                                   style_text (visual style of the person).
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function save( Actor $actor, string $id, array $input ) {
		return self::with(
			$actor,
			$id,
			static function ( array $draft ) use ( $actor, $input ) {
				$errors  = array();
				$changes = self::texts( $draft, $input, $errors ) + self::choices( $actor, $draft, $input, $errors ) + self::pictures( $draft, $input, $errors );
				if ( $errors ) {
					return NewsroomGuard::invalid( $errors );
				}
				$changed = Draft::change(
					$draft['id'],
					static function ( array $draft ) use ( $changes ): array {
						foreach ( $changes as $key => $value ) {
							$draft[ $key ] = is_array( $value ) && 'shows' !== $key ? array_merge( $draft[ $key ] ?? array(), $value ) : $value;
						}
						return $draft;
					}
				);
				return $changed ?? NewsroomGuard::invalid( array( __( 'The draft was changed at the same time. Try again.', 'autonewshost' ) ) );
			}
		);
	}

	/**
	 * Checked texts of save().
	 *
	 * @param array<string,mixed> $draft  Draft.
	 * @param array<string,mixed> $input  Input.
	 * @param string[]            $errors Messages; added to.
	 * @return array<string,mixed> Changes.
	 */
	private static function texts( array $draft, array $input, array &$errors ): array {
		$labels  = array(
			'name'       => __( 'Name', 'autonewshost' ),
			'age'        => __( 'Age', 'autonewshost' ),
			'looks'      => __( 'Person', 'autonewshost' ),
			'hair'       => __( 'Hair', 'autonewshost' ),
			'clothing'   => __( 'Clothes', 'autonewshost' ),
			'expression' => __( 'Expression', 'autonewshost' ),
			'light'      => __( 'Lighting', 'autonewshost' ),
			'outfit'     => __( 'New clothes', 'autonewshost' ),
		);
		$changes = array();
		$check   = static function ( string $label, string $text, string $stored, int $max ) use ( &$errors ): string {
			$text = trim( sanitize_textarea_field( $text ) );
			array_push( $errors, ...NewsroomActions::too_long( $label, $text, $max ), ...Persons::errors( $label, $text, $stored ) );
			return $text;
		};
		foreach ( array_intersect_key( is_array( $input['fields'] ?? null ) ? $input['fields'] : array(), $labels ) as $name => $text ) {
			$text = sanitize_text_field( NewsroomGuard::text( $text ) );
			// A name is no comparison with a person, so it is only measured.
			$changes['fields'][ $name ] = $check( $labels[ $name ], $text, 'name' === $name ? $text : (string) ( $draft['fields'][ $name ] ?? '' ), 'name' === $name ? self::MAX_NAME : Prompts::MAX_FIELD );
		}
		foreach ( array(
			'format' => array_keys( ImageMaker::FORMATS ),
			'panels' => array( '3', '4' ),
		) as $name => $allowed ) {
			if ( isset( $input['fields'][ $name ] ) ) {
				$value = NewsroomGuard::text( $input['fields'][ $name ] );
				if ( in_array( $value, $allowed, true ) ) {
					$changes['fields'][ $name ] = $value;
				} else {
					$errors[] = __( 'Choose a format and three or four proposals.', 'autonewshost' );
				}
			}
		}
		foreach ( array_intersect_key( is_array( $input['prompts'] ?? null ) ? $input['prompts'] : array(), array_flip( Prompts::KINDS ) ) as $kind => $text ) {
			$text = $check( __( 'Description for the picture', 'autonewshost' ), NewsroomGuard::text( $text ), (string) ( $draft['prompts'][ $kind ] ?? '' ), Prompts::MAX_PROMPT );
			// The built text itself is no text of one's own; it goes on following the fields.
			$changes['prompts'][ $kind ] = Prompts::built( $draft, $kind ) === $text ? '' : $text;
		}
		if ( isset( $input['motion_prompt'] ) ) {
			$changes['motion'] = $check( __( 'Expression and movement', 'autonewshost' ), sanitize_text_field( NewsroomGuard::text( $input['motion_prompt'] ) ), $draft['motion'], Repository::MAX_MOTION );
		}
		if ( isset( $input['appearance'] ) ) {
			$changes['appearance'] = $check( __( 'Description of the looks', 'autonewshost' ), NewsroomGuard::text( $input['appearance'] ), $draft['appearance'], self::MAX_APPEARANCE );
		}
		if ( isset( $input['text'] ) ) {
			$text   = trim( sanitize_text_field( NewsroomGuard::text( $input['text'] ) ) );
			$length = mb_strlen( $text );
			if ( $length && ( $length < TestVideo::MIN_TEXT || $length > TestVideo::MAX_TEXT ) ) {
				/* translators: 1: lowest, 2: highest number of characters. */
				$errors[] = sprintf( __( 'The text of the test video needs %1$d to %2$d characters, which take 5 to 10 seconds.', 'autonewshost' ), TestVideo::MIN_TEXT, TestVideo::MAX_TEXT );
			}
			$changes['text'] = $text;
		}
		$look = StaffActions::look( $input, Draft::look( $draft ), $errors );
		if ( null !== $look ) {
			$changes['look'] = $look;
		}
		return $changes;
	}

	/**
	 * Pictures of an import for save(): `pictures` with `id` of the attachment and `role` (front,
	 * side or full, empty for a further picture of the person).
	 *
	 * @param array<string,mixed> $draft  Draft.
	 * @param array<string,mixed> $input  Input.
	 * @param string[]            $errors Messages; added to.
	 * @return array<string,mixed> Changes.
	 */
	private static function pictures( array $draft, array $input, array &$errors ): array {
		$chosen = is_array( $input['pictures'] ?? null ) ? $input['pictures'] : array();
		$first  = 0;
		$change = array(
			'pictures' => array(),
			'figure'   => array(),
		);
		foreach ( $chosen as $picture ) {
			$image = absint( is_array( $picture ) ? ( $picture['id'] ?? 0 ) : 0 );
			if ( ! $image || ! wp_attachment_is_image( $image ) ) {
				$errors[] = __( 'One of the pictures does not exist any more. Upload it again.', 'autonewshost' );
				continue;
			}
			$role                         = NewsroomGuard::text( is_array( $picture ) ? ( $picture['role'] ?? '' ) : '' );
			$first                        = $first ? $first : $image;
			$change['pictures'][ $image ] = Pictures::UPLOAD;
			if ( in_array( $role, Figure::ROLES, true ) ) {
				$change['figure'][ $role ] = $image;
			}
		}
		if ( ! $draft['picture'] && $first ) {
			$change['picture'] = $first;
		}
		return $change;
	}

	/**
	 * Checked choices of save().
	 *
	 * @param Actor               $actor  Who acts.
	 * @param array<string,mixed> $draft  Draft.
	 * @param array<string,mixed> $input  Input.
	 * @param string[]            $errors Messages; added to.
	 * @return array<string,mixed> Changes.
	 */
	private static function choices( Actor $actor, array $draft, array $input, array &$errors ): array {
		$changes  = array();
		$pictures = Pictures::all( $draft );
		$unknown  = __( 'Choose a picture of this draft first.', 'autonewshost' );
		if ( isset( $input['picture'] ) ) {
			$changes['picture'] = absint( NewsroomGuard::text( $input['picture'] ) );
			// An overview shows several people.
			if ( $changes['picture'] && Prompts::is_sheet( $pictures[ $changes['picture'] ] ?? Prompts::OVERVIEW ) ) {
				$errors[] = $unknown;
			}
		}
		if ( is_array( $input['shows'] ?? null ) ) {
			$shows            = Repository::shows( $draft['newsroom_id'] );
			$changes['shows'] = array();
			foreach ( $input['shows'] as $show => $image ) {
				$image = absint( NewsroomGuard::text( $image ) );
				if ( ! in_array( (int) $show, $shows, true ) ) {
					$errors[] = __( 'Choose shows of the newsroom of this person.', 'autonewshost' );
				} elseif ( $image && ( $draft['shows'][ $show ] ?? 0 ) !== $image && Prompts::is_sheet( $pictures[ $image ] ?? Prompts::OVERVIEW ) ) {
					$errors[] = $unknown;
				} elseif ( $image ) {
					$changes['shows'][ (int) $show ] = $image;
				}
			}
		}
		if ( isset( $input['voice'] ) ) {
			$changes['voice'] = sanitize_text_field( NewsroomGuard::text( $input['voice'] ) );
		}
		if ( isset( $input['service_voice'] ) ) {
			$voice  = NewsroomGuard::text( $input['service_voice'] );
			$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
			if ( $denied || ( '' !== $voice && ! isset( self::service_voices()[ $voice ] ) ) ) {
				$errors[] = __( 'You cannot change the voice of the avatar service.', 'autonewshost' );
			}
			$changes['service'] = $voice;
		}
		return $changes;
	}

	/**
	 * Voices of the avatar service, id => name.
	 *
	 * @return array<string,string>
	 */
	private static function service_voices(): array {
		$driver = Config::driver();
		return $driver instanceof SoundDriver ? $driver->speech()['voices'] : array();
	}

	/**
	 * Price of the next paid step: a picture, or with the kind "video" the test video.
	 *
	 * @param Actor               $actor Who asks.
	 * @param string              $id    Draft id.
	 * @param array<string,mixed> $input kind, template or count.
	 * @return array{usd:float|null,refusal:string}|\WP_Error|null
	 */
	public static function price( Actor $actor, string $id, array $input ) {
		$draft = self::draft( $actor, $id );
		if ( ! is_array( $draft ) ) {
			return $draft;
		}
		return 'video' === NewsroomGuard::text( $input['kind'] ?? '' ) ? TestVideo::price( $draft ) : Pictures::price( $draft, $input );
	}

	/**
	 * Orders a picture, see Pictures::order().
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $id    Draft id.
	 * @param array<string,mixed> $input id, kind, template or count, usd.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function order( Actor $actor, string $id, array $input ) {
		return self::with( $actor, $id, static fn( array $draft ) => Pictures::order( $actor, $draft, $input ) );
	}

	/**
	 * Fetches the picture of a failed order again, free of charge.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $id    Draft id.
	 * @param string $order Order.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function fetch_picture( Actor $actor, string $id, string $order ) {
		return self::with( $actor, $id, static fn( array $draft ) => Pictures::again( $draft, $order ) );
	}

	/**
	 * Cuts a proposal out of an overview, see Pictures::cut().
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $id    Draft id.
	 * @param array<string,mixed> $input order, x, y, width, height.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function cut( Actor $actor, string $id, array $input ) {
		return self::with( $actor, $id, static fn( array $draft ) => Pictures::cut( $actor, $draft, $input ) );
	}

	/**
	 * Takes an own picture into the draft.
	 *
	 * @param Actor    $actor     Who acts.
	 * @param string   $id        Draft id.
	 * @param bool     $confirmed Whether the person confirmed the rights and that nobody real is shown.
	 * @param \Closure $file      Returns the checked entry of $_FILES or an error.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function upload( Actor $actor, string $id, bool $confirmed, \Closure $file ) {
		return self::with(
			$actor,
			$id,
			static function ( array $draft ) use ( $actor, $confirmed, $file ) {
				if ( ! $confirmed ) {
					return NewsroomGuard::invalid( array( __( 'Confirm that you have the rights to the picture and that it shows no real person without their consent.', 'autonewshost' ) ) );
				}
				$file = $file();
				return is_wp_error( $file ) ? $file : Pictures::upload( $actor, $draft, $file );
			}
		);
	}

	/**
	 * Imports the LoRA of a draft or changes its details, see Lora::save_member().
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $id    Draft id.
	 * @param array<string,mixed> $input As for Fal\Loras::import().
	 * @param mixed               $file  Entry of $_FILES.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function save_lora( Actor $actor, string $id, array $input, $file ) {
		return self::with(
			$actor,
			$id,
			static function ( array $draft ) use ( $actor, $input, $file ) {
				$member = $draft['member_id'] ? Repository::member( $draft['member_id'] ) : null;
				return $member ? Lora::save_member( $actor, $member, $input, $file ) : Lora::save_draft( $actor, $draft, $input, $file );
			}
		);
	}

	/**
	 * Removes the LoRA of a draft or of its person. Pictures made with it stay.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $id    Draft id.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function remove_lora( Actor $actor, string $id ) {
		return self::with(
			$actor,
			$id,
			static function ( array $draft ) use ( $actor ): array {
				$member = $draft['member_id'] ? Repository::member( $draft['member_id'] ) : null;
				if ( $member ) {
					Lora::remove_member( $actor, $member );
				} else {
					Lora::remove_draft( $actor, $draft );
				}
				return $draft;
			}
		);
	}

	/**
	 * The text of the test video in the voice of the draft, made on this server.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $id    Draft id.
	 * @return array{type:string,data:string}|\WP_Error|null
	 */
	public static function sample( Actor $actor, string $id ) {
		$draft = self::draft( $actor, $id );
		return is_array( $draft ) ? Sample::speak( TestVideo::text( $draft ), self::language( $draft ), $draft['voice'] ) : $draft;
	}

	/**
	 * Orders the test video, or fetches a paid one again.
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $id    Draft id.
	 * @param array<string,mixed> $input id and usd; again to fetch.
	 * @return array<string,mixed>|\WP_Error|null
	 */
	public static function film( Actor $actor, string $id, array $input ) {
		return self::with( $actor, $id, static fn( array $draft ) => empty( $input['again'] ) ? TestVideo::order( $actor, $draft, $input ) : TestVideo::again( $draft ) );
	}

	/**
	 * The finished test video.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $id    Draft id.
	 * @return array{type:string,data:string}|\WP_Error|null
	 */
	public static function video( Actor $actor, string $id ) {
		$draft = self::draft( $actor, $id );
		return is_array( $draft ) ? TestVideo::video( $draft['id'] ) : $draft;
	}

	/**
	 * Creates or changes the person from the draft and closes the draft.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $id    Draft id.
	 * @return array{member_id:int}|\WP_Error|null
	 */
	public static function adopt( Actor $actor, string $id ) {
		$draft = self::draft( $actor, $id );
		if ( ! is_array( $draft ) ) {
			return $draft;
		}
		$errors = array();
		if ( '' === trim( (string) ( $draft['fields']['name'] ?? '' ) ) ) {
			$errors[] = __( 'The staff member needs a name.', 'autonewshost' );
		}
		if ( ! $draft['picture'] && ! $draft['member_id'] ) {
			$errors[] = __( 'Choose a picture first.', 'autonewshost' );
		} elseif ( $draft['picture'] && '' === Looks::picture( $draft['picture'] ) ) {
			$errors[] = __( 'The chosen picture does not exist any more.', 'autonewshost' );
		}
		if ( TestVideo::running( $draft['id'] ) || array_filter( Pictures::orders( $draft ), static fn( array $order ): bool => $order['open'] ) ) {
			$errors[] = __( 'A picture or the test video is still being made. Wait until it is ready.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$draft = Draft::change(
			$draft['id'],
			static function ( array $draft ): ?array {
				if ( $draft['adopting'] > time() - self::STALE ) {
					return null; // Another click is doing it.
				}
				$draft['adopting'] = time();
				return $draft;
			}
		);
		if ( ! $draft ) {
			return NewsroomGuard::invalid( array( __( 'The draft is being adopted already.', 'autonewshost' ) ) );
		}
		$member = self::take_over( $actor, $draft );
		if ( is_wp_error( $member ) ) {
			Draft::change( $draft['id'], static fn( array $draft ): array => array( 'adopting' => 0 ) + $draft );
			return $member;
		}
		Draft::delete( $draft['id'] );
		NewsroomGuard::log( $actor, 'staff', $member, 'anchor_adopted' );
		return array( 'member_id' => $member );
	}

	/**
	 * Writes a draft into the person.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $draft Draft.
	 * @return int|\WP_Error Staff id.
	 */
	private static function take_over( Actor $actor, array $draft ) {
		$member = $draft['member_id'] ? Repository::member( $draft['member_id'] ) : null;
		$before = $member->images ?? array();
		$figure = isset( $draft['figure'] ) ? $draft['figure'] : array();
		$images = array_values( array_unique( array_filter( array( $draft['picture'], ...$before, ...array_values( $draft['shows'] ), ...array_values( $figure ) ) ) ) );
		$saved  = NewsroomActions::save_staff(
			$actor,
			array(
				'name'        => $draft['fields']['name'],
				'images'      => implode( ',', array_filter( $images, 'wp_attachment_is_image' ) ),
				'newsroom_id' => $draft['newsroom_id'],
			) + ( $member ? get_object_vars( $member ) : array( 'role' => Roles::PRESENTER ) ),
			$member ? $member->id : 0
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( ! $member ) {
			// If something fails from here on, the next attempt goes on with the same person.
			Lora::hand_over( $draft, $saved );
			Draft::change( $draft['id'], static fn( array $draft ): array => array( 'member_id' => $saved ) + $draft );
		}
		$result = StaffActions::save_presenter(
			$actor,
			$saved,
			array(
				'voice'         => $draft['voice'],
				'appearance'    => self::appearance( $draft ),
				'weekdays'      => Presenters::weekdays( $saved ),
				'motion_prompt' => $draft['motion'],
			) + ( isset( $draft['look'] ) ? Draft::look( $draft ) : array() )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$look = Looks::get( $saved );
		if ( $draft['picture'] && ( Looks::PICTURE !== $look['look'] || ( $before[0] ?? 0 ) !== $draft['picture'] ) ) {
			Looks::save( $saved, Looks::PICTURE );
		}
		Outfits::save( Repository::member( $saved ), $draft['shows'] );
		if ( $figure ) {
			Figure::save( $saved, $figure );
		}
		if ( '' !== $draft['service'] && ! NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null ) ) {
			$config = Config::all();
			Config::save_use( $config['enabled'], $config['driver'], $config['max_day_usd'], $config['usd_per_minute'], array( 'voices' => array( $saved => $draft['service'] ) + $config['voices'] ) );
			NewsroomGuard::log( $actor, 'avatar_service', 0, 'updated' );
		}
		return $saved;
	}

	/**
	 * Description of the looks: the written one, else from the fields.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function appearance( array $draft ): string {
		return '' === $draft['appearance'] ? Prompts::appearance( $draft ) : $draft['appearance'];
	}

	/**
	 * Language of the newsroom.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function language( array $draft ): string {
		return Language::of( (string) Repository::find( $draft['newsroom_id'] )?->language );
	}

	/**
	 * A draft for the workspace.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,mixed>
	 */
	private static function describe( Actor $actor, array $draft ): array {
		$member   = $draft['member_id'] ? Repository::member( $draft['member_id'] ) : null;
		$figure   = Draft::figure( $draft );
		$checks   = Checks::of( $draft );
		$pictures = array();
		foreach ( Pictures::all( $draft ) as $id => $kind ) {
			$role       = (string) array_search( $id, $figure, true );
			$pictures[] = array(
				'id'    => $id,
				'kind'  => $kind,
				'role'  => $role,
				'url'   => (string) wp_get_attachment_image_url( $id, 'large' ),
				'check' => $checks[ $id ] ?? null,
			);
		}
		$prompts = array();
		foreach ( Prompts::KINDS as $kind ) {
			$prompts[ $kind ] = array(
				'text' => Prompts::text( $draft, $kind ),
				'own'  => '' !== (string) ( $draft['prompts'][ $kind ] ?? '' ),
				// Everything that is sent, with the style of the station.
				'full' => Prompts::snapshot( $draft, $kind )['text'],
			);
		}
		$shows = array();
		foreach ( Repository::shows( $draft['newsroom_id'] ) as $show ) {
			$shows[] = array(
				'id'      => $show,
				'title'   => Template::get( $show )['title'],
				'picture' => $draft['shows'][ $show ] ?? 0,
			);
		}
		$look   = Draft::look( $draft );
		$change = ! NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
		$stored = (string) ( Config::all()['voices'][ $draft['member_id'] ] ?? '' );
		$voices = self::service_voices();
		$voice  = '' === $draft['service'] ? $stored : $draft['service'];
		return array(
			'id'              => $draft['id'],
			'newsroom_id'     => $draft['newsroom_id'],
			'member'          => $member ? array(
				'id'   => $member->id,
				'name' => $member->name,
			) : null,
			'fields'          => $draft['fields'],
			'prompts'         => $prompts,
			'orders'          => Pictures::orders( $draft ),
			'pictures'        => $pictures,
			'picture'         => $draft['picture'],
			'shows'           => $shows,
			'voice'           => $draft['voice'],
			'sample'          => Sample::available( self::language( $draft ), $draft['voice'] ),
			'service'         => $voices ? array(
				'voice'  => $voice,
				'name'   => $voices[ $voice ] ?? '',
				'voices' => $change ? $voices : null,
			) : null,
			'motion_prompt'   => $draft['motion'],
			'appearance'      => self::appearance( $draft ),
			'style'           => $look['style'],
			'style_text'      => $look['style_text'],
			'style_name'      => array_column( Styles::choices(), 'name', 'id' )[ $look['style'] ] ?? '',
			'text'            => TestVideo::text( $draft ),
			'video'           => TestVideo::describe( $draft ),
			'connected'       => Pictures::connected(),
			'lips_by_service' => AvatarModule::ready(),
			'figure'          => (object) Draft::figure( $draft ),
			'lora'            => Loras::describe( Lora::of_draft( $draft ) ),
			'lora_form'       => Loras::form(),
			'todo'            => array(
				'front' => Checks::todo( Figure::FRONT ),
				'side'  => Checks::todo( Figure::SIDE ),
				'full'  => Checks::todo( Figure::FULL ),
				''      => Checks::todo( '' ),
			),
			'missing'         => $draft['member_id'] ? Missing::of( (int) $draft['member_id'] ) : array(),
			'import_prompt'   => Prompts::import_text( $draft ),
			'studios'         => Probe::studios(),
			'limits'          => array(
				'field'  => Prompts::MAX_FIELD,
				'prompt' => Prompts::MAX_PROMPT,
				'motion' => Repository::MAX_MOTION,
				'text'   => array( TestVideo::MIN_TEXT, TestVideo::MAX_TEXT ),
			),
		);
	}
}
