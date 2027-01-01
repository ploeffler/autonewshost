<?php
/**
 * The saying a show tells.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Unavailable;
use Autonewshost\Script\Segment;
use Autonewshost\Writing\Service;

defined( 'ABSPATH' ) || exit;

/**
 * The source of a show type without news: it picks the saying of this episode from the sources the
 * show has set, in their order. A source that does not answer or has nothing free is followed by the
 * next; if none has a saying, the episode says why it is left out. Only German is offered for now,
 * because the public sources are German.
 */
final class Material {

	/**
	 * How the sayings of one public source are read (tests replace it).
	 *
	 * @var callable
	 */
	private $endpoints;

	/**
	 * Replaces the written saying of the model (tests).
	 *
	 * @var callable
	 */
	private $ai;

	/**
	 * The time of the broadcast (tests).
	 *
	 * @var callable
	 */
	private $now;

	/**
	 * Constructor.
	 *
	 * @param callable|null $endpoints Replaces Endpoints::fetch() (tests).
	 * @param callable|null $ai        Replaces Model::write() (tests).
	 * @param callable|null $now       Replaces the current time (tests).
	 */
	public function __construct( ?callable $endpoints = null, ?callable $ai = null, ?callable $now = null ) {
		$reader          = new Endpoints();
		$this->endpoints = $endpoints ?? static fn( string $source, array $settings, \DateTimeImmutable $now ): array => $reader->fetch( $source, $settings, $now );
		$this->ai        = $ai ?? array( self::class, 'write' );
		$this->now       = $now ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * The block of this episode.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param array<string,mixed> $format Format.
	 * @return Segment[]|\WP_Error
	 */
	public function __invoke( array $show, array $format ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- signature of the material callable.
		$show_id  = (int) ( $show['id'] ?? 0 );
		$settings = Settings::get( $show_id );
		$language = (string) ( $show['language'] ?? '' ) ?: 'de';
		$now      = ( $this->now )();
		if ( 'de' !== $language ) {
			return new \WP_Error( 'anh_saying_language', __( 'Sayings are offered in German; this show speaks another language.', 'autonewshost' ) );
		}
		$tried = array();
		foreach ( $settings['sources'] as $source ) {
			$offered = $this->offer( $source, $settings, $show, $language, $now );
			if ( is_wp_error( $offered ) ) {
				$tried[] = $source . ': ' . $offered->get_error_message();
				continue;
			}
			$pick = Pick::choose( $offered, (string) $settings['selection'], (int) $settings['repeat_days'], $now, $language, (string) $show_id );
			if ( ! $pick ) {
				$tried[] = $source . ': ' . __( 'nothing free to use', 'autonewshost' );
				continue;
			}
			$text = Speech::block( $pick, (bool) $settings['explanation'] );
			Store::mark_used( (int) $pick->id, $now->getTimestamp() );
			Used::remember( $show_id, $pick, $text, $now->getTimestamp() );
			$origin = Saying::KIND_AI === $pick->kind ? Segment::ORIGIN_AI : Segment::ORIGIN_SOURCE;
			return array( new Segment( 'saying', $text, 0, $origin ) );
		}
		return new \WP_Error(
			'anh_saying_none',
			sprintf(
				/* translators: %s: what each source said. */
				__( 'No saying for this episode: %s', 'autonewshost' ),
				implode( '; ', $tried )
			)
		);
	}

	/**
	 * What one source offers, already in the collection.
	 *
	 * @param string              $source   Id of the source.
	 * @param array<string,mixed> $settings Settings of the show.
	 * @param array<string,mixed> $show     Show.
	 * @param string              $language Language of the episode.
	 * @param \DateTimeImmutable  $now      Time of the broadcast.
	 * @return Saying[]|\WP_Error
	 */
	private function offer( string $source, array $settings, array $show, string $language, \DateTimeImmutable $now ) {
		if ( Endpoints::BAUERNREGELN === $source || Endpoints::INSULT === $source ) {
			$fetched = ( $this->endpoints )( $source, $settings, $now );
			if ( is_wp_error( $fetched ) ) {
				return $fetched;
			}
			foreach ( $fetched as $saying ) {
				// A farm rule of a checked service may run; a dialect saying waits for a person.
				Store::add( $saying, Endpoints::BAUERNREGELN === $source );
			}
			return Store::sayings(
				array(
					'source'   => $source,
					'language' => $language,
				)
			);
		}
		if ( 'list' === $source ) {
			return Store::sayings(
				array(
					'kind'     => Saying::KIND_PROVERB,
					'language' => $language,
				)
			);
		}
		if ( 'fortune' === $source ) {
			return Store::sayings(
				array(
					'kind'     => Saying::KIND_FORTUNE,
					'language' => $language,
				)
			);
		}
		if ( 'ai' === $source ) {
			if ( empty( $settings['ai'] ) ) {
				return new \WP_Error( 'anh_saying_ai_off', __( 'sayings of a model are switched off', 'autonewshost' ) );
			}
			$released = Store::sayings(
				array(
					'kind'     => Saying::KIND_AI,
					'approved' => true,
					'language' => $language,
				)
			);
			if ( $released ) {
				return $released;
			}
			$written = ( $this->ai )( (int) ( $show['newsroom_id'] ?? 0 ), $language );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
			// A written saying waits for a person, so it is kept before the episode says so.
			Store::add( $written, false );
			return new \WP_Error( 'anh_saying_ai_waiting', __( 'a written saying waits for a person to release it', 'autonewshost' ) );
		}
		return new \WP_Error( 'anh_saying_source', __( 'Unknown source of sayings.', 'autonewshost' ) );
	}

	/**
	 * Writes one saying with the model of the newsroom.
	 *
	 * @param int    $newsroom_id Newsroom.
	 * @param string $language    Language.
	 * @return Saying|\WP_Error
	 */
	public static function write( int $newsroom_id, string $language ) {
		$gateway = Service::gateway( $newsroom_id );
		if ( is_wp_error( $gateway ) ) {
			return $gateway;
		}
		try {
			return ( new Model( $gateway ) )->write( $newsroom_id, $language );
		} catch ( LimitReached | Unavailable $error ) {
			throw $error;
		} catch ( GatewayException $error ) {
			return new \WP_Error( 'anh_saying_ai', __( 'The model did not answer.', 'autonewshost' ) );
		}
	}
}
