<?php
/**
 * Pictures of a draft.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Library;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Core\Media;
use Autonewshost\Style\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Orders go through Fal\ImageMaker, which sends each one once and keeps the limits. The number
 * of an order is noted in the draft before anything is sent, so a draft that is opened again
 * finds its orders and pictures. Callers check the rights.
 */
final class Pictures {

	/**
	 * The one model that takes templates and tells its price before.
	 */
	public const MODEL = 'fal-ai/nano-banana';

	public const CUT    = 'cut';
	public const UPLOAD = 'upload';

	/**
	 * Seconds until an order that never reached ImageMaker is forgotten. Nothing was sent then.
	 */
	private const LOST = 120;

	/**
	 * Smallest share of an overview that can be cut out, and the smallest side in pixels.
	 */
	private const MIN_SHARE = 0.1;
	private const MIN_SIDE  = 64;

	/**
	 * Whether pictures can be ordered; the fal connection belongs to the newsdesk.
	 */
	public static function connected(): bool {
		return Newsdesk::running() && null !== Library::connection();
	}

	/**
	 * All pictures a draft may use, newest first.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array<int,string> Attachment => overview, portrait, outfit, lora, views, cut, upload or member.
	 */
	public static function all( array $draft ): array {
		$all = $draft['pictures'];
		foreach ( $draft['orders'] as $order ) {
			$all = array_fill_keys( self::made( $order ), $order['kind'] ) + $all;
		}
		foreach ( Repository::member( $draft['member_id'] )->images ?? array() as $image ) {
			$all += array( $image => 'member' );
		}
		// Outfits of the wardrobe are pictures of the person, so a show can wear one of them.
		$all += Wardrobe::pictures( (int) $draft['member_id'] );
		$all  = array_filter( $all, 'wp_attachment_is_image', ARRAY_FILTER_USE_KEY );
		krsort( $all );
		return $all;
	}

	/**
	 * Finished pictures of an order. Only one with a LoRA can have several.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return int[]
	 */
	private static function made( array $order ): array {
		return ( $order['images'] ?? array() ) ?: array_filter( array( $order['image'] ) );
	}

	/**
	 * Notes finished pictures and forgets orders that were never sent.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,mixed> Draft.
	 */
	public static function sync( array $draft ): array {
		$done = array();
		$lost = array();
		foreach ( $draft['orders'] as $id => $order ) {
			if ( $order['image'] ) {
				continue;
			}
			$job = ImageMaker::poll( $id );
			// While some of several are missing, the order is not finished.
			$images = $job ? array_column( ImageMaker::DONE === $job['state'] ? $job['images'] : array(), 'id' ) : ImageMaker::stored_all( $id );
			if ( $images ) {
				$done[ $id ] = $images;
			} elseif ( ! $job && $order['at'] < time() - self::LOST ) {
				$lost[ $id ] = true;
			}
		}
		if ( ! $done && ! $lost ) {
			return $draft;
		}
		$changed = Draft::change(
			$draft['id'],
			static function ( array $draft ) use ( $done, $lost ): array {
				$draft['orders'] = array_diff_key( $draft['orders'], $lost );
				foreach ( $done as $id => $images ) {
					if ( isset( $draft['orders'][ $id ] ) ) {
						$draft['orders'][ $id ]['image']  = $images[0];
						$draft['orders'][ $id ]['images'] = $images;
					}
				}
				return $draft;
			}
		);
		return $changed ?? $draft;
	}

	/**
	 * Orders of a draft for the workspace, newest first.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array<int,array<string,mixed>> id, kind, panels, grid, state, open, error, again, usd, image and images (attachments).
	 */
	public static function orders( array $draft ): array {
		$orders = array();
		foreach ( $draft['orders'] as $id => $order ) {
			$job      = $order['image'] ? null : ImageMaker::poll( $id );
			$orders[] = array(
				'id'     => $id,
				'kind'   => $order['kind'],
				'panels' => $order['panels'],
				'grid'   => Prompts::grid( $order['panels'] ),
				'at'     => $order['at'],
				'image'  => $order['image'],
				'images' => self::made( $order ),
				'state'  => $order['image'] ? ImageMaker::DONE : ( $job['state'] ?? ImageMaker::QUEUED ),
				'open'   => ! $order['image'] && ( ! $job || $job['open'] ),
				'error'  => $job['error'] ?? '',
				'again'  => $job['again'] ?? false,
				'usd'    => $order['usd'],
			);
		}
		return array_reverse( $orders ); // Noted in the order in which they were made.
	}

	/**
	 * Price of a picture. Free, and nothing is ordered.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $input kind, template (attachment), with a LoRA count instead of template.
	 * @return array{usd:float|null,refusal:string}|\WP_Error
	 */
	public static function price( array $draft, array $input ) {
		$request = self::request( $draft, $input );
		return is_wp_error( $request ) ? $request : ImageMaker::estimate( $request['request'] );
	}

	/**
	 * Orders one picture from the texts of the draft.
	 *
	 * @param Actor               $actor Who orders.
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $input As for price(), and id (UUID) and usd (the price that was shown).
	 * @return array<string,mixed>|\WP_Error Draft.
	 */
	public static function order( Actor $actor, array $draft, array $input ) {
		$id = strtolower( NewsroomGuard::text( $input['id'] ?? '' ) );
		if ( ! wp_is_uuid( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This order has no valid number.', 'autonewshost' ) ) );
		}
		if ( isset( $draft['orders'][ $id ] ) && ( $draft['orders'][ $id ]['image'] || ImageMaker::poll( $id ) ) ) {
			return $draft; // The same click once more.
		}
		$request = self::request( $draft, $input );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$usd   = (float) NewsroomGuard::text( $input['usd'] ?? 0 );
		$entry = array(
			'kind'     => $request['kind'],
			'panels'   => $request['panels'],
			'template' => $request['request']['templates'][0] ?? 0,
			'image'    => 0,
			'usd'      => $usd,
			'at'       => time(),
		);
		$noted = Draft::change(
			$draft['id'],
			static function ( array $draft ) use ( $id, $entry ): ?array {
				foreach ( self::orders( $draft ) as $order ) {
					if ( $order['open'] && $order['id'] !== $id ) {
						return null;
					}
				}
				$draft['orders'][ $id ] = $entry;
				return $draft;
			}
		);
		if ( ! $noted ) {
			return NewsroomGuard::invalid( array( __( 'Another picture of this draft is still being made. Wait until it is ready.', 'autonewshost' ) ) );
		}
		$name = trim( (string) ( $draft['fields']['name'] ?? '' ) );
		$job  = ImageMaker::submit(
			$id,
			$request['request'],
			$usd,
			$actor->user_id,
			array(
				'anchor' => $draft['id'],
				'kind'   => $request['kind'],
				'title'  => '' === $name ? 'Anchor' : $name,
			),
			$request['style']
		);
		if ( is_wp_error( $job ) ) {
			Draft::change(
				$draft['id'],
				static function ( array $draft ) use ( $id ): array {
					unset( $draft['orders'][ $id ] );
					return $draft;
				}
			);
			return $job;
		}
		NewsroomGuard::log( $actor, 'newsroom', $draft['newsroom_id'], 'anchor_picture_ordered', array( 'job' => $id ) );
		// The same click sent twice at once may have failed the second time and taken the note back.
		$kept = Draft::change(
			$draft['id'],
			static function ( array $draft ) use ( $id, $entry ): ?array {
				if ( isset( $draft['orders'][ $id ] ) ) {
					return null;
				}
				$draft['orders'][ $id ] = $entry;
				return $draft;
			}
		);
		return $kept ?? $noted;
	}

	/**
	 * Fetches the picture of a failed order again, free of charge.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param string              $id    Order.
	 * @return array<string,mixed>|\WP_Error|null Job, null if the draft has no such order.
	 */
	public static function again( array $draft, string $id ) {
		return isset( $draft['orders'][ $id ] ) ? ImageMaker::store( $id ) : null;
	}

	/**
	 * Cuts one proposal out of an overview, free of charge. Edges beyond the picture are moved
	 * back into it.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $input order; x, y, width and height as shares of the picture.
	 * @return array<string,mixed>|\WP_Error Draft; the new picture is the chosen one.
	 */
	public static function cut( Actor $actor, array $draft, array $input ) {
		$order = $draft['orders'][ NewsroomGuard::text( $input['order'] ?? '' ) ] ?? null;
		$file  = $order && $order['image'] ? (string) get_attached_file( $order['image'] ) : '';
		if ( ! $order || ! Prompts::is_sheet( $order['kind'] ) || ! is_file( $file ) ) {
			return NewsroomGuard::invalid( array( __( 'This overview does not exist any more.', 'autonewshost' ) ) );
		}
		$share = array();
		foreach ( array( 'x', 'y', 'width', 'height' ) as $name ) {
			$value = NewsroomGuard::text( $input[ $name ] ?? '' );
			if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
				return NewsroomGuard::invalid( array( __( 'Choose a proposal first.', 'autonewshost' ) ) );
			}
			$share[ $name ] = (float) $value;
		}
		$width  = min( 1.0, max( self::MIN_SHARE, $share['width'] ) );
		$height = min( 1.0, max( self::MIN_SHARE, $share['height'] ) );
		$x      = min( 1.0 - $width, max( 0.0, $share['x'] ) );
		$y      = min( 1.0 - $height, max( 0.0, $share['y'] ) );

		Media::load_admin();
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return NewsroomGuard::invalid( array( __( 'The proposal could not be cut out.', 'autonewshost' ) ) );
		}
		$size = $editor->get_size();
		$w    = (int) floor( $width * $size['width'] );
		$h    = (int) floor( $height * $size['height'] );
		if ( min( $w, $h ) < self::MIN_SIDE ) {
			return NewsroomGuard::invalid( array( __( 'This part is too small.', 'autonewshost' ) ) );
		}
		$cut  = $editor->crop( (int) floor( $x * $size['width'] ), (int) floor( $y * $size['height'] ), $w, $h );
		$temp = is_wp_error( $cut ) ? $cut : $editor->save( get_temp_dir() . 'anh-anchor-' . wp_generate_password( 12, false ) . '.png', 'image/png' );
		if ( is_wp_error( $temp ) ) {
			return NewsroomGuard::invalid( array( __( 'The proposal could not be cut out.', 'autonewshost' ) ) );
		}
		$image = self::store( $temp['path'], 'anchor.png', (string) get_post_field( 'post_title', $order['image'], 'raw' ), $actor );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		// A part of a generated picture is a generated picture.
		foreach ( array( Importer::META, ImageMaker::STYLE ) as $key ) {
			$meta = get_post_meta( $order['image'], $key, true );
			if ( is_array( $meta ) ) {
				update_post_meta( $image, $key, wp_slash( $meta ) );
				Store::keep( $image, (int) ( $meta['style_version'] ?? 0 ) );
			}
		}
		if ( Prompts::VIEWS !== $order['kind'] ) {
			return self::added( $draft, $image, self::CUT );
		}
		$role = NewsroomGuard::text( $input['role'] ?? '' );
		return self::added( $draft, $image, self::CUT, in_array( $role, Figure::ROLES, true ) ? $role : Figure::FRONT );
	}

	/**
	 * Takes an uploaded picture into the draft.
	 *
	 * @param Actor               $actor Who uploads.
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $file  Checked entry of $_FILES: name, tmp_name.
	 * @return array<string,mixed>|\WP_Error Draft; the new picture is the chosen one.
	 */
	public static function upload( Actor $actor, array $draft, array $file ) {
		$name  = trim( (string) ( $draft['fields']['name'] ?? '' ) );
		$image = self::store( $file['tmp_name'], $file['name'], '' === $name ? 'Anchor' : $name, $actor );
		return is_wp_error( $image ) ? $image : self::added( $draft, $image, self::UPLOAD );
	}

	/**
	 * Puts a local file into the media library.
	 *
	 * @param string $path  File; it is moved.
	 * @param string $name  File name.
	 * @param string $title Title.
	 * @param Actor  $actor Author.
	 * @return int|\WP_Error Attachment.
	 */
	public static function store( string $path, string $name, string $title, Actor $actor ) {
		Media::load_admin();
		$image = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $path,
				'size'     => (int) filesize( $path ),
				'error'    => UPLOAD_ERR_OK,
			),
			0,
			null,
			array(
				'post_title'  => sanitize_text_field( $title ),
				'post_author' => $actor->user_id,
			)
		);
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
		return is_wp_error( $image ) ? NewsroomGuard::invalid( array( $image->get_error_message() ) ) : $image;
	}

	/**
	 * Notes a new picture and chooses it.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param int                 $image Attachment.
	 * @param string              $kind  CUT or UPLOAD.
	 * @param string              $role  Role in the digital figure; then the picture of the person stays.
	 * @return array<string,mixed>|\WP_Error Draft.
	 */
	private static function added( array $draft, int $image, string $kind, string $role = '' ) {
		$changed = Draft::change(
			$draft['id'],
			static function ( array $draft ) use ( $image, $kind, $role ): array {
				$draft['pictures'][ $image ] = $kind;
				if ( '' === $role ) {
					$draft['picture'] = $image;
				} else {
					$draft['figure']          = Draft::figure( $draft );
					$draft['figure'][ $role ] = $image;
				}
				return $draft;
			}
		);
		if ( ! $changed ) {
			// Stored a moment ago in this request, nothing uses it yet.
			wp_delete_attachment( $image, true );
			return NewsroomGuard::invalid( array( __( 'The draft was changed at the same time. Try again.', 'autonewshost' ) ) );
		}
		return $changed;
	}

	/**
	 * Checks an order and builds its request.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $input kind, template or count.
	 * @return array{kind:string,panels:int,request:array<string,mixed>,style:array<string,mixed>}|\WP_Error
	 */
	private static function request( array $draft, array $input ) {
		$kind = NewsroomGuard::text( $input['kind'] ?? '' );
		if ( Probe::KIND === $kind ) {
			return Probe::request( $draft, $input ); // The trial in a studio, see Probe.
		}
		if ( ! in_array( $kind, Prompts::KINDS, true ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no such picture.', 'autonewshost' ) ) );
		}
		if ( ! self::connected() ) {
			return NewsroomGuard::invalid( array( __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) ) );
		}
		$template = 0;
		$lora     = Prompts::LORA === $kind ? Lora::of_draft( $draft ) : '';
		if ( Prompts::LORA === $kind ) {
			if ( '' === $lora ) {
				return NewsroomGuard::invalid( array( __( 'Import a LoRA for this person first.', 'autonewshost' ) ) );
			}
		} elseif ( Prompts::OVERVIEW !== $kind ) {
			$template = absint( NewsroomGuard::text( $input['template'] ?? 0 ) );
			if ( ! isset( self::all( $draft )[ $template ] ) ) {
				return NewsroomGuard::invalid( array( __( 'Choose a picture of this draft first.', 'autonewshost' ) ) );
			}
		}
		$style = Prompts::snapshot( $draft, $kind );
		if ( mb_strlen( $style['text'] ) > ImageMaker::MAX_PROMPT ) {
			/* translators: 1: number of characters, 2: highest number of characters. */
			return NewsroomGuard::invalid( array( sprintf( __( 'Station style and description are too long together: %1$d of at most %2$d characters. Shorten one of them.', 'autonewshost' ), mb_strlen( $style['text'] ), ImageMaker::MAX_PROMPT ) ) );
		}
		$panels = 3 === (int) ( $draft['fields']['panels'] ?? 4 ) ? 3 : 4;
		$format = (string) ( $draft['fields']['format'] ?? '' );
		$format = isset( ImageMaker::FORMATS[ $format ] ) ? $format : 'landscape';
		if ( Prompts::OVERVIEW === $kind && 3 === $panels ) {
			$format = 'landscape'; // Three side by side; four in a square grid have the format of the whole.
		}
		if ( Prompts::OUTFIT === $kind ) {
			$format = self::format_of( $template );
		}
		if ( Prompts::VIEWS === $kind ) {
			$format = 'landscape';
		}
		return array(
			'kind'    => $kind,
			'panels'  => Prompts::OVERVIEW === $kind ? $panels : ( Prompts::VIEWS === $kind ? 3 : 0 ),
			'request' => array(
				'prompt'    => $style['text'],
				'model'     => self::MODEL,
				'format'    => $format,
				'templates' => $template ? array( $template ) : array(),
			) + ( '' === $lora ? array() : array(
				'lora'  => $lora,
				'count' => absint( NewsroomGuard::text( $input['count'] ?? 0 ) ),
			) ),
			'style'   => $style,
		);
	}

	/**
	 * The format closest to that of a picture.
	 *
	 * @param int $image Attachment.
	 */
	public static function format_of( int $image ): string {
		$meta  = wp_get_attachment_metadata( $image );
		$share = empty( $meta['width'] ) || empty( $meta['height'] ) ? 16 / 9 : $meta['width'] / $meta['height'];
		$best  = 'landscape';
		$off   = INF;
		foreach ( ImageMaker::FORMATS as $format => $names ) {
			list( $width, $height ) = array_map( 'intval', explode( ':', $names['aspect_ratio'] ) );
			$distance               = abs( log( $share * $height / $width ) );
			if ( $distance < $off ) {
				$best = $format;
				$off  = $distance;
			}
		}
		return $best;
	}
}
