<?php
/**
 * Which model a way uses for a newsroom, and for a show that deviates from it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Ai\Models as AiModels;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Sandbox\AnthropicConfig;
use Autonewshost\Render\Sandbox\OpenAiConfig;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Show first, then newsroom, then the website: without a choice of its own a newsroom uses the
 * model the page "Connections" sets, exactly as before. The choice of a newsroom counts only
 * while it has an active member "Producer", as its ways do (Ways).
 *
 * Two kinds of ways have a model: the avatar service makes the video itself, so its model and the
 * picture size change how the video looks and what it costs; the sandboxes only run the render
 * command, so their model changes nothing about the video. Only a model whose price the
 * administration confirmed can be chosen, also over the interface. A model that was chosen and is
 * gone is never replaced by another one of the same service: the way then fails with a reason, so
 * that the next chosen way takes over (issue #589).
 */
final class Models {

	/**
	 * Post meta of a newsroom: the model and the picture size of each way, by way id.
	 */
	public const NEWSROOM_META = 'anh_production_models';

	/**
	 * Post meta of a show: the same, for one show that deviates from its newsroom.
	 */
	public const SHOW_META = 'anh_show_models';

	/**
	 * A way whose model and picture size make the video.
	 */
	public const VIDEO = 'video';

	/**
	 * A way whose model only starts the render.
	 */
	public const AGENT = 'agent';

	/**
	 * Ways that have a model. A fixed list, so that a choice can be stored while a way is not
	 * available right now.
	 */
	private const WAYS = array( AvatarRenderer::ID, 'openhands', 'local', 'sandbox-anthropic', 'sandbox-openai' );

	/**
	 * Choices read so far, by "post id: meta key".
	 *
	 * @var array<string,array<string,array{model:string,size:string}>>
	 */
	private static array $stored = array();

	/**
	 * Forgets what was read so far; tests need it after changing a choice.
	 */
	public static function forget(): void {
		self::$stored = array();
	}

	/**
	 * Models a newsroom chose, empty when it has none.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<string,array{model:string,size:string}>
	 */
	public static function of_newsroom( int $newsroom ): array {
		return $newsroom > 0 ? self::read( $newsroom, self::NEWSROOM_META ) : array();
	}

	/**
	 * Models a show chose, empty when it has none.
	 *
	 * @param int $show Show id.
	 * @return array<string,array{model:string,size:string}>
	 */
	public static function of_show( int $show ): array {
		return $show > 0 ? self::read( $show, self::SHOW_META ) : array();
	}

	/**
	 * The models an episode's show uses; empty means the website's model counts.
	 *
	 * @param array<string,mixed> $show Show as Template::get() returns it.
	 * @return array<string,array{model:string,size:string}>
	 */
	public static function chosen( array $show ): array {
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$own      = self::of_show( (int) ( $show['id'] ?? 0 ) );
		$choice   = $own ? $own : self::of_newsroom( $newsroom );
		return $choice && Ways::counts( $newsroom ) ? $choice : array();
	}

	/**
	 * The models a newsroom uses for short videos and clips; empty means the website's count.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<string,array{model:string,size:string}>
	 */
	public static function chosen_for_newsroom( int $newsroom ): array {
		$choice = self::of_newsroom( $newsroom );
		return $choice && Ways::counts( $newsroom ) ? $choice : array();
	}

	/**
	 * Model and size of one way for a show, empty when the show has none of its own.
	 *
	 * @param array<string,mixed> $show Show as Template::get() returns it.
	 * @param string              $way  Way id.
	 * @return array{model:string,size:string}
	 */
	public static function for_show( array $show, string $way ): array {
		return self::chosen( $show )[ $way ] ?? self::none();
	}

	/**
	 * Model and size of one way for a newsroom, empty when it has none of its own.
	 *
	 * @param int    $newsroom Newsroom id.
	 * @param string $way      Way id.
	 * @return array{model:string,size:string}
	 */
	public static function for_newsroom( int $newsroom, string $way ): array {
		return self::chosen_for_newsroom( $newsroom )[ $way ] ?? self::none();
	}

	/**
	 * The model that counts for one way of a show, also when the website's one counts.
	 *
	 * @param array<string,mixed> $show Show as Template::get() returns it.
	 * @param string              $way  Way id.
	 */
	public static function effective( array $show, string $way ): string {
		$chosen = self::for_show( $show, $way )['model'];
		if ( '' !== $chosen ) {
			return $chosen;
		}
		if ( self::VIDEO === self::kind( $way ) ) {
			return (string) Config::model();
		}
		return self::AGENT === self::kind( $way ) ? self::site_agent( $way ) : '';
	}

	/**
	 * What kind of model a way has: VIDEO, AGENT or nothing for a way without one.
	 *
	 * @param string $way Way id.
	 */
	public static function kind( string $way ): string {
		if ( AvatarRenderer::ID === $way ) {
			return self::VIDEO;
		}
		return in_array( $way, array( 'openhands', 'sandbox-anthropic', 'sandbox-openai' ), true ) ? self::AGENT : '';
	}

	/**
	 * The models of the OpenHands connection, as the page "Skriptredaktion" reads them (#590), and
	 * whether that connection has a limit for calls. A server that does not name its models leaves the
	 * typed name usable, as under "Connections".
	 *
	 * @param int $newsroom Newsroom whose own connection may count, 0 for none.
	 * @return array{models:array<string,array<string,mixed>>,error:string,has_limit:bool}
	 */
	public static function openhands( int $newsroom = 0 ): array {
		$models = array();
		$error  = '';
		$limit  = false;
		foreach ( AiModels::all( false, $newsroom ) as $group ) {
			if ( 'openhands' !== (string) ( $group['driver'] ?? '' ) ) {
				continue;
			}
			$limit = $limit || ! empty( $group['has_limit'] );
			$error = '' !== $error ? $error : (string) ( $group['error'] ?? '' );
			foreach ( (array) ( $group['models'] ?? array() ) as $entry ) {
				$id = self::model_id( $entry['id'] ?? '' );
				if ( '' !== $id && ! isset( $models[ $id ] ) ) {
					$models[ $id ] = $entry;
				}
			}
		}
		return array(
			'models'    => $models,
			'error'     => $models ? '' : $error,
			'has_limit' => $limit,
		);
	}

	/**
	 * Why a model of the OpenHands connection cannot be chosen here, empty when it can. OpenHands names
	 * no price: a free model costs nothing, and any other one needs a limit for calls (#590).
	 *
	 * @param string $model    Model id.
	 * @param int    $newsroom Newsroom whose own connection may count, 0 for none.
	 */
	private static function openhands_refusal( string $model, int $newsroom ): string {
		$list = self::openhands( $newsroom );
		if ( ! $list['models'] ) {
			return '';
		}
		if ( ! isset( $list['models'][ $model ] ) ) {
			return __( 'The OpenHands connection does not name this model.', 'autonewshost' );
		}
		if ( null === ( $list['models'][ $model ]['price'] ?? null ) && ! $list['has_limit'] ) {
			return __( 'The price of this model is unknown, and the connection has no limit for calls.', 'autonewshost' );
		}
		return '';
	}

	/**
	 * Stores the models of a newsroom. An empty list removes them, so that the website counts.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $models   Way id => model and size as sent.
	 * @return array<string,array{model:string,size:string}>|\WP_Error The stored choice.
	 */
	public static function save_newsroom( int $newsroom, array $models ) {
		if ( ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $models, $newsroom );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		self::store( $newsroom, self::NEWSROOM_META, $checked );
		return $checked;
	}

	/**
	 * Stores the models of one show. An empty list removes them.
	 *
	 * @param int                 $show   Show id.
	 * @param array<string,mixed> $models Way id => model and size as sent.
	 * @return array<string,array{model:string,size:string}>|\WP_Error The stored choice.
	 */
	public static function save_show( int $show, array $models ) {
		$template = Template::get( $show );
		if ( ! $template ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $models, (int) ( $template['newsroom_id'] ?? 0 ) );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		self::store( $show, self::SHOW_META, $checked );
		return $checked;
	}

	/**
	 * Why a model cannot be chosen here, empty when it can. Only a model whose price the
	 * administration confirmed may be chosen, so that no episode costs more than it says.
	 *
	 * @param string $way      Way id.
	 * @param string $model    Model id.
	 * @param string $size     Picture size, empty for the usual one.
	 * @param int    $newsroom Newsroom whose own connection may count, 0 for none.
	 */
	public static function refusal( string $way, string $model, string $size, int $newsroom = 0 ): string {
		$kind = self::kind( $way );
		if ( self::VIDEO === $kind ) {
			$driver = Config::driver();
			$models = $driver instanceof SoundDriver ? $driver->models() : array();
			if ( ! $models ) {
				return __( 'The avatar service is not set up under "Connections".', 'autonewshost' );
			}
			if ( ! isset( $models[ $model ] ) ) {
				return __( 'The avatar service does not offer this model any more.', 'autonewshost' );
			}
			$sizes = (array) ( $models[ $model ]['sizes'] ?? array() );
			if ( '' !== $size && ! isset( $sizes[ $size ] ) ) {
				return __( 'This picture size does not exist for this model.', 'autonewshost' );
			}
			if ( Config::price( $model, $size ) <= 0 ) {
				return __( 'The price of this model is not confirmed. Only an administrator may confirm it under "Connections".', 'autonewshost' );
			}
			return '';
		}
		if ( self::AGENT === $kind ) {
			if ( 'openhands' === $way ) {
				return self::openhands_refusal( $model, $newsroom );
			}
			$pattern = 'sandbox-anthropic' === $way ? '/^claude-[a-z0-9.-]+$/D' : '/^gpt-[a-z0-9.-]+$/D';
			return preg_match( $pattern, $model ) ? '' : __( 'This is not the name of a model of this sandbox.', 'autonewshost' );
		}
		return __( 'This way has no model of its own.', 'autonewshost' );
	}

	/**
	 * One way as the page "Production" shows it: the choice, what counts right now and, for the
	 * avatar service, every model with its price and whether it can be chosen.
	 *
	 * @param string                          $way      Way id.
	 * @param array{model:string,size:string} $chosen   Model and size chosen here, empty for none.
	 * @param array{model:string,size:string} $applies  Model and size that count here, empty for the website's.
	 * @param string                          $from     Where the model that counts comes from: own, newsroom or website.
	 * @param bool                            $may_edit Whether the actor may change this choice.
	 * @param int                             $newsroom Newsroom whose own connection may count, 0 for none.
	 * @return array<string,mixed>
	 */
	public static function card( string $way, array $chosen, array $applies, string $from, bool $may_edit, int $newsroom = 0 ): array {
		$kind = self::kind( $way );
		if ( '' === $kind ) {
			return array( 'kind' => '' );
		}
		$model  = (string) ( $applies['model'] ?? '' );
		$size   = (string) ( $applies['size'] ?? '' );
		$driver = Config::driver();
		$models = $driver instanceof SoundDriver ? $driver->models() : array();
		if ( self::AGENT === $kind ) {
			$current = self::site_agent( $way );
			$options = 'openhands' === $way ? self::openhands_options( $newsroom ) : array();
			return array(
				'kind'     => $kind,
				'chosen'   => array(
					'model' => (string) ( $chosen['model'] ?? '' ),
					'size'  => '',
				),
				'applies'  => array(
					'model' => '' !== $model ? $model : $current,
					'size'  => '',
					'label' => '' !== $model ? $model : $current,
					'from'  => $from,
				),
				'options'  => $options,
				'may_edit' => $may_edit,
			);
		}
		$options = array();
		foreach ( $models as $id => $entry ) {
			$sizes   = array();
			$refusal = self::refusal( $way, $id, '' );
			$usual   = (string) array_key_first( (array) ( $entry['sizes'] ?? array() ) );
			foreach ( array_keys( (array) ( $entry['sizes'] ?? array() ) ) as $one ) {
				$price   = Config::price( $id, (string) $one === $usual ? '' : (string) $one );
				$sizes[] = array(
					'id'    => (string) $one,
					'label' => (string) ( $entry['sizes'][ $one ]['label'] ?? $one ),
					'price' => $price,
					'ok'    => $price > 0,
				);
			}
			$options[] = array(
				'id'          => $id,
				'label'       => empty( $entry['untested'] )
					? (string) $entry['label']
					/* translators: %s: name of a model. */
					: sprintf( __( '%s (untested)', 'autonewshost' ), (string) $entry['label'] ),
				'price'       => Config::price( $id ),
				'max_seconds' => (int) ( $entry['max_seconds'] ?? 0 ),
				'max_known'   => (bool) ( $entry['max_known'] ?? false ),
				'untested'    => ! empty( $entry['untested'] ),
				'sizes'       => $sizes,
				'ok'          => '' === $refusal,
				'reason'      => $refusal,
			);
		}
		$effective      = '' !== $model ? $model : (string) Config::model();
		$effective_size = '' !== $model ? $size : (string) Config::size( (string) Config::model() );
		return array(
			'kind'     => $kind,
			'chosen'   => array(
				'model' => (string) ( $chosen['model'] ?? '' ),
				'size'  => (string) ( $chosen['size'] ?? '' ),
			),
			'applies'  => array(
				'model' => $effective,
				'size'  => $effective_size,
				'label' => self::label( $effective, $effective_size, $models ),
				'from'  => $from,
			),
			'options'  => $options,
			// How long one section of the video may be with the model that counts (issue #589, point 2).
			'limit'    => array(
				'seconds' => (int) ( $models[ $effective ]['max_seconds'] ?? 0 ),
				'known'   => (bool) ( $models[ $effective ]['max_known'] ?? false ),
			),
			'may_edit' => $may_edit,
		);
	}

	/**
	 * The models of the OpenHands connection as the page offers them: free ones and those with a known
	 * price are open, the others name why not (#589, point 5).
	 *
	 * @param int $newsroom Newsroom whose own connection may count, 0 for none.
	 * @return array<int,array<string,mixed>>
	 */
	private static function openhands_options( int $newsroom ): array {
		$options = array();
		foreach ( self::openhands( $newsroom )['models'] as $id => $entry ) {
			$refusal   = self::openhands_refusal( (string) $id, $newsroom );
			$free      = null !== ( $entry['price'] ?? null );
			$options[] = array(
				'id'     => (string) $id,
				'label'  => (string) ( $entry['name'] ?? $id ) . ' · ' . ( $free ? __( 'free at the moment', 'autonewshost' ) : __( 'price unknown', 'autonewshost' ) ),
				'price'  => $free ? 0 : null,
				'ok'     => '' === $refusal,
				'reason' => $refusal,
			);
		}
		return $options;
	}

	/**
	 * Name of a model with its picture size, as the page writes it.
	 *
	 * @param string                            $model  Model id.
	 * @param string                            $size   Picture size, empty for the usual one.
	 * @param array<string,array<string,mixed>> $models Models of the driver.
	 */
	private static function label( string $model, string $size, array $models ): string {
		$entry = (string) ( $models[ $model ]['label'] ?? $model );
		$name  = (string) ( $models[ $model ]['sizes'][ $size ]['label'] ?? $size );
		return '' === $size || ! isset( $models[ $model ]['sizes'][ $size ] ) ? $entry : $entry . ' · ' . $name;
	}

	/**
	 * The model of a sandbox that the page "Connections" sets, empty for another way.
	 *
	 * @param string $way Way id.
	 */
	private static function site_agent( string $way ): string {
		if ( 'openhands' === $way ) {
			return (string) get_option( \Autonewshost\Newsdesk\AI\OpenHands::OPT_MODEL, '' );
		}
		if ( 'sandbox-anthropic' === $way ) {
			return (string) AnthropicConfig::all()['model'];
		}
		return 'sandbox-openai' === $way ? (string) OpenAiConfig::all()['model'] : '';
	}

	/**
	 * The choice, checked and cleaned. A way without a model is left out.
	 *
	 * @param array<string,mixed> $models   Way id => model and size as sent.
	 * @param int                 $newsroom Newsroom whose own connection may count, 0 for none.
	 * @return array<string,array{model:string,size:string}>|\WP_Error
	 */
	private static function check( array $models, int $newsroom = 0 ) {
		$ways  = self::WAYS;
		$clean = array();
		foreach ( $models as $way => $entry ) {
			$id = sanitize_key( (string) $way );
			if ( ! in_array( $id, $ways, true ) ) {
				return NewsroomGuard::invalid( array( __( 'One of the ways to a video does not exist.', 'autonewshost' ) ) );
			}
			$entry = is_array( $entry ) ? $entry : array();
			$sent  = $entry['model'] ?? '';
			if ( '' === $sent || null === $sent ) {
				continue;
			}
			$model = self::model_id( $sent );
			if ( '' === $model ) {
				return NewsroomGuard::invalid( array( __( 'This is not the name of a model.', 'autonewshost' ) ) );
			}
			$size    = self::size_id( $entry['size'] ?? '' );
			$refusal = self::refusal( $id, $model, $size, $newsroom );
			if ( '' !== $refusal ) {
				return NewsroomGuard::invalid( array( $refusal ) );
			}
			$clean[ $id ] = array(
				'model' => $model,
				'size'  => $size,
			);
		}
		return $clean;
	}

	/**
	 * Model id as providers write it: letters, digits, ".", "_", "-", ":", "/".
	 *
	 * @param mixed $model Model as sent or stored.
	 */
	public static function model_id( $model ): string {
		return is_string( $model ) && preg_match( '#\A[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}\z#', $model ) ? $model : '';
	}

	/**
	 * Picture size as the service writes it: letters and digits, at most 16.
	 *
	 * @param mixed $size Size as sent or stored.
	 */
	public static function size_id( $size ): string {
		return is_string( $size ) && preg_match( '/\A[A-Za-z0-9]{1,16}\z/D', $size ) ? $size : '';
	}

	/**
	 * Writes or removes a choice.
	 *
	 * @param int                                           $post   Post id.
	 * @param string                                        $key    Meta key.
	 * @param array<string,array{model:string,size:string}> $choice Choice.
	 */
	private static function store( int $post, string $key, array $choice ): void {
		if ( $choice ) {
			update_post_meta( $post, $key, $choice );
		} else {
			delete_post_meta( $post, $key );
		}
		self::$stored[ $post . ':' . $key ] = $choice;
	}

	/**
	 * A stored choice.
	 *
	 * @param int    $post Post id.
	 * @param string $key  Meta key.
	 * @return array<string,array{model:string,size:string}>
	 */
	private static function read( int $post, string $key ): array {
		$index = $post . ':' . $key;
		if ( ! array_key_exists( $index, self::$stored ) ) {
			$meta  = get_post_meta( $post, $key, true );
			$clean = array();
			foreach ( is_array( $meta ) ? $meta : array() as $way => $entry ) {
				$model = self::model_id( is_array( $entry ) ? ( $entry['model'] ?? '' ) : '' );
				if ( '' !== $model ) {
					$clean[ sanitize_key( (string) $way ) ] = array(
						'model' => $model,
						'size'  => self::size_id( is_array( $entry ) ? ( $entry['size'] ?? '' ) : '' ),
					);
				}
			}
			self::$stored[ $index ] = $clean;
		}
		return self::$stored[ $index ];
	}

	/**
	 * A choice nobody made.
	 *
	 * @return array{model:string,size:string}
	 */
	private static function none(): array {
		return array(
			'model' => '',
			'size'  => '',
		);
	}
}
