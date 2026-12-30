<?php
/**
 * Cards of the AI providers and the guide to a key, for the step "AI connection" of the setup.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Ai\Providers;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\OpenHandsStart;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\AI\Verdict;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the facts of Ai\Providers into sentences. The key itself is only entered in wp-admin;
 * nothing here takes, shows or returns one.
 */
final class ProviderCards {

	/**
	 * Provider for a quick start; the others are meant for permanent use.
	 */
	private const QUICK = 'openhands';

	/**
	 * Everything the step shows.
	 *
	 * @param bool $manage Whether the user may open the connections.
	 * @return array{manage:bool,texts:array<string,string>,groups:array<int,array<string,mixed>>}
	 */
	public static function all( bool $manage ): array {
		$cards = array();
		foreach ( Providers::all() as $id => $provider ) {
			$cards[ self::QUICK === $id ? 'quick' : 'permanent' ][] = self::card( $provider );
		}
		return array(
			'manage' => $manage,
			'texts'  => self::texts(),
			'groups' => array(
				array(
					'title' => __( 'Quick start', 'autonewshost' ),
					'text'  => __( 'To try it out: one model is free of charge at the moment. The provider can change that at any time.', 'autonewshost' ),
					'cards' => $cards['quick'] ?? array(),
				),
				array(
					'title' => __( 'For permanent use', 'autonewshost' ),
					'text'  => __( 'With an API key of your own you pay the provider for what you use. One of them is enough.', 'autonewshost' ),
					'cards' => $cards['permanent'] ?? array(),
				),
			),
		);
	}

	/**
	 * Connection of a provider in wp-admin; created if there is none yet.
	 *
	 * @param string $id Provider.
	 * @return string Address of its card, empty for an unknown provider.
	 */
	public static function open( string $id ): string {
		if ( ! Providers::get( $id ) || ! isset( Verdict::PROVIDERS[ $id ] ) ) {
			return '';
		}
		$c = self::connection( $id );
		if ( ! $c ) {
			$c = Editor::create( $id );
			$c = $c ? Repository::save( $c ) : null;
		}
		return $c ? Setup::connection_url( $c->id ) : '';
	}

	/**
	 * Why a connection cannot be used yet, empty if it can.
	 *
	 * @param Connection $c Connection.
	 */
	public static function problem( Connection $c ): string {
		$code = Gate::check( $c );
		if ( null !== $code ) {
			return Gate::reason_text( $code, $c );
		}
		$problem = Verdict::problem( $c );
		$status  = StatusStore::get( $c->id );
		return '' === $problem && $status && Status::ERROR === $status->state ? (string) $status->error : $problem;
	}

	/**
	 * Words around the cards.
	 *
	 * @return array<string,string>
	 */
	private static function texts(): array {
		return array(
			'needs'       => __( 'You need:', 'autonewshost' ),
			'guide'       => __( 'Get a key', 'autonewshost' ),
			'open'        => __( 'Open the connection', 'autonewshost' ),
			'enter'       => __( 'Enter the key in the WordPress admin', 'autonewshost' ),
			'back'        => __( 'All providers', 'autonewshost' ),
			'unconfirmed' => __( 'not confirmed', 'autonewshost' ),
			'source'      => __( 'Source', 'autonewshost' ),
			'facts'       => __( 'What we know about it', 'autonewshost' ),
			'new_tab'     => __( '(new tab)', 'autonewshost' ),
			'managed'     => __( 'You may not change connections yourself. Ask an administrator of this website to connect one of these providers.', 'autonewshost' ),
		);
	}

	/**
	 * One card with its guide.
	 *
	 * @param array{id:string,name:string,facts:array<string,array<string,mixed>>} $provider Provider.
	 * @return array<string,mixed>
	 */
	private static function card( array $provider ): array {
		$facts = $provider['facts'];
		$name  = $provider['name'];
		$value = static fn( string $key ) => $facts[ $key ]['value'];
		$paid  = $value( 'model' )['input_usd'] + $value( 'model' )['output_usd'] > 0;
		$notes = array();
		if ( 'paid_only' === $value( 'eu' )['rule'] ) {
			$notes[] = __( 'For a website with visitors in the EU the paid tier is meant, not the free one.', 'autonewshost' );
		}
		if ( 'openrouter' === $provider['id'] ) {
			$notes[] = __( 'OpenRouter stands in between: it passes your reports on to the provider of the chosen model, so one more company receives them.', 'autonewshost' );
		}
		$sentences = array();
		foreach ( array( 'coverage', 'minimum', 'free', 'model', 'subscription', 'eu' ) as $key ) {
			$text = self::sentence( $key, $value( $key ) );
			if ( '' !== $text ) {
				$sentences[ $key ] = array(
					'text'      => $text,
					'confirmed' => Providers::CONFIRMED === $facts[ $key ]['status'],
					'source'    => $facts[ $key ]['source'],
					/* translators: %s: date */
					'checked'   => sprintf( __( 'as of %s', 'autonewshost' ), wp_date( (string) get_option( 'date_format' ), (int) strtotime( $facts[ $key ]['checked'] . ' 12:00 UTC' ) ) ),
				);
			}
		}
		return array(
			'id'    => $provider['id'],
			'name'  => $name,
			'needs' => $paid
				/* translators: %s: provider */
				? sprintf( __( 'An account at %s and a means of payment for the credit.', 'autonewshost' ), $name )
				/* translators: %s: provider */
				: sprintf( __( 'An account at %s.', 'autonewshost' ), $name ),
			'facts' => $sentences,
			'notes' => $notes,
			'steps' => self::steps( $provider['id'], $name, $value, $sentences ),
		) + self::state( $provider['id'] );
	}

	/**
	 * State of the connection of a provider.
	 *
	 * @param string $id Provider.
	 * @return array{state:string,state_label:string,problem:string}
	 */
	private static function state( string $id ): array {
		$c       = self::connection( $id );
		$problem = $c ? self::problem( $c ) : '';
		if ( ! $c ) {
			$state = array( 'none', __( 'Not set up', 'autonewshost' ) );
		} elseif ( '' === $c->get( 'api_key' ) ) {
			$state   = array( 'key', __( 'Key missing', 'autonewshost' ) );
			$problem = '';
		} elseif ( OpenHands::id() === $id && OpenHandsStart::view()['running'] ) {
			$state = array( 'wait', __( 'Being prepared', 'autonewshost' ) );
		} elseif ( '' !== $problem ) {
			$state = array( 'open', __( 'Not ready', 'autonewshost' ) );
		} else {
			$state = array( 'done', Registry::active_connection_id() === $c->id ? __( 'Connected and in use', 'autonewshost' ) : __( 'Connected', 'autonewshost' ) );
		}
		return array(
			'state'       => $state[0],
			'state_label' => $state[1],
			'problem'     => $problem,
		);
	}

	/**
	 * Connection of a provider: the one in use, else one with a key, else the first.
	 *
	 * @param string $id Provider.
	 */
	private static function connection( string $id ): ?Connection {
		$same = array_values( array_filter( Registry::connections(), static fn( Connection $c ): bool => $c->driver === $id ) );
		foreach ( $same as $c ) {
			if ( Registry::active_connection_id() === $c->id ) {
				return $c;
			}
		}
		foreach ( $same as $c ) {
			if ( '' !== $c->get( 'api_key' ) ) {
				return $c;
			}
		}
		return $same[0] ?? null;
	}

	/**
	 * Sentence for the value of a fact, empty if there is nothing to say.
	 *
	 * @param string              $key   Fact.
	 * @param array<string,mixed> $value Its value.
	 */
	private static function sentence( string $key, array $value ): string {
		switch ( $key ) {
			case 'coverage':
				return in_array( 'videos', $value, true )
					? __( 'Checks the reports, writes the texts and makes sound and videos.', 'autonewshost' )
					: __( 'Checks the reports and writes the texts. Sound and videos need a service of their own.', 'autonewshost' );
			case 'minimum':
				return null === $value['usd']
					? __( 'The provider names no smallest top-up. Whether a new account works without credit is not certain.', 'autonewshost' )
					/* translators: %s: amount in US dollars */
					: sprintf( __( 'Credit is bought in advance, at least %s USD.', 'autonewshost' ), self::number( $value['usd'] ) );
			case 'free':
				$models = implode( ', ', $value['models'] );
				if ( 'models' === $value['kind'] ) {
					/* translators: %s: models */
					return sprintf( __( 'Free of charge at the moment: %s. The provider can change that at any time.', 'autonewshost' ), $models );
				}
				if ( 'tier' === $value['kind'] ) {
					/* translators: %s: models */
					return $models ? sprintf( __( 'There is a free tier with lower limits, for example for %s.', 'autonewshost' ), $models ) : __( 'There is a free tier with lower limits.', 'autonewshost' );
				}
				return 'none' === $value['kind'] ? __( 'There is no free tier.', 'autonewshost' ) : __( 'Whether the free tier is enough is not known.', 'autonewshost' );
			case 'model':
				return $value['input_usd'] + $value['output_usd'] > 0
					/* translators: 1: model, 2: price in US dollars, 3: price in US dollars */
					? sprintf( __( 'Preselected model: %1$s. A million tokens cost %2$s USD when read and %3$s USD when written.', 'autonewshost' ), $value['id'], self::number( $value['input_usd'] ), self::number( $value['output_usd'] ) )
					/* translators: %s: model */
					: sprintf( __( 'Preselected model: %s.', 'autonewshost' ), $value['id'] );
			case 'subscription':
				if ( ! $value['included'] ) {
					return __( 'You need no subscription.', 'autonewshost' );
				}
				$seats = array( // The file names the seats in German.
					'Standard-Platz' => __( 'standard seat', 'autonewshost' ),
					'Premium-Platz'  => __( 'premium seat', 'autonewshost' ),
				);
				/* translators: 1: subscription, 2: amount in US dollars */
				$plans = array_map( static fn( array $plan ): string => sprintf( __( '%1$s: %2$s USD', 'autonewshost' ), strtr( $plan['name'], $seats ), self::number( $plan['usd'] ) ), $value['plans'] );
				/* translators: %s: subscriptions with amounts */
				return sprintf( __( 'You need no subscription, and most do not replace the credit. These include some for the API every month, which has to be linked at the provider first (%s).', 'autonewshost' ), implode( '; ', $plans ) );
			case 'eu':
				$texts = array(
					'none'             => __( 'The provider allows the use in all EU countries.', 'autonewshost' ),
					'paid_only'        => __( 'For a website with visitors in the EU, the EEA, Switzerland or the United Kingdom only the paid tier is allowed.', 'autonewshost' ),
					'eu_routing_extra' => __( 'Processing only in Europe costs extra.', 'autonewshost' ),
				);
				return $texts[ $value['rule'] ] ?? __( 'We found nothing about rules for the EU.', 'autonewshost' );
		}
		return '';
	}

	/**
	 * The five steps from the account to the limit.
	 *
	 * @param string                            $id    Provider.
	 * @param string                            $name  Its name.
	 * @param callable                          $value fn( string $fact ): mixed.
	 * @param array<string,array<string,mixed>> $facts Sentences by fact.
	 * @return array<int,array{title:string,texts:string[],link:string,link_label:string,image:string}>
	 */
	private static function steps( string $id, string $name, callable $value, array $facts ): array {
		$quick  = self::QUICK === $id;
		$router = 'openrouter' === $id;
		$credit = array( $facts['minimum'], $facts['free'], $facts['subscription'] );
		$credit = array_map( static fn( array $fact ): string => $fact['text'] . ( $fact['confirmed'] ? '' : ' (' . __( 'not confirmed', 'autonewshost' ) . ')' ), $credit );
		$key    = array(
			$quick ? __( 'Create an API key there. Do not take the “LLM key” on the same page.', 'autonewshost' ) : __( 'Create an API key there.', 'autonewshost' ),
			__( 'Call it “AutoNewsHost”, so that you recognise it later. Copy it right away: many providers show it in full only once.', 'autonewshost' ),
		);
		$paste  = array( __( 'The button opens this provider in the WordPress admin. Paste the key there and save. AutoNewsHost checks it at once and says in one sentence whether it works.', 'autonewshost' ) );
		if ( $router ) {
			array_unshift( $key, __( 'You can skip this step: with “Sign in at OpenRouter” in the WordPress admin the key is created by itself.', 'autonewshost' ) );
			$paste = array( __( 'The button opens OpenRouter in the WordPress admin. Press “Sign in at OpenRouter” there, or paste your key and save. AutoNewsHost checks it at once and says in one sentence whether it works.', 'autonewshost' ) );
		}
		if ( $quick ) {
			$paste[] = __( 'Then AutoNewsHost prepares OpenHands by itself. That takes a few minutes, and the page shows how far it is.', 'autonewshost' );
		}
		$paste[] = __( 'Enter the key only there, never in a chat or an e-mail.', 'autonewshost' );
		$class   = Verdict::PROVIDERS[ $id ];
		$steps   = array(
			array(
				__( 'Create an account', 'autonewshost' ),
				/* translators: %s: provider */
				array( sprintf( __( 'Open the page of %s and create an account, or sign in if you have one.', 'autonewshost' ), $name ) ),
				$value( 'key_url' ),
				/* translators: %s: provider */
				sprintf( __( 'Open %s', 'autonewshost' ), $name ),
			),
			array( __( 'Top up credit', 'autonewshost' ), $credit, $value( 'credit_url' ), __( 'Open the page for the credit', 'autonewshost' ) ),
			array( __( 'Create a key', 'autonewshost' ), $key, $value( 'key_url' ), __( 'Open the page for the keys', 'autonewshost' ) ),
			array( __( 'Paste the key', 'autonewshost' ), $paste, '', '' ),
			array(
				__( 'Check the daily limit', 'autonewshost' ),
				array(
					/* translators: %d: number of calls */
					sprintf( __( 'A new connection makes at most %d calls a day. You can change that on the same page.', 'autonewshost' ), $class::default_limit_calls() ),
					__( 'A link at the top of the page brings you back here.', 'autonewshost' ),
				),
				'',
				'',
			),
		);
		return array_map(
			static fn( int $index, array $step ): array => array(
				'title'      => $step[0],
				'texts'      => $step[1],
				'link'       => $step[2],
				'link_label' => $step[3],
				'image'      => add_query_arg( 'ver', ANH_VERSION, plugins_url( 'assets/redaktion/ki-schritt-' . ( $index + 1 ) . '.svg', ANH_FILE ) ),
			),
			array_keys( $steps ),
			$steps
		);
	}

	/**
	 * Amount in the language of the user.
	 *
	 * @param int|float $amount Amount.
	 */
	private static function number( $amount ): string {
		return number_format_i18n( $amount, floor( $amount ) === (float) $amount ? 0 : 2 );
	}
}
