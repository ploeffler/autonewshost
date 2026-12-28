<?php
/**
 * Text of "How does Autonewshost work?": sections with a short part and details.
 * Everything is translatable. Dynamic parts come from the real settings, but never contain keys, addresses or account data.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Help;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * The shipped text. It is not overwritten; the newsroom adds its own section before or after (see View).
 */
final class Content {

	/**
	 * Kind of the AI service that checks: local, cloud or none. Only the kind, never a name, address or key.
	 */
	public static function ai_kind(): string {
		$c = Registry::active_connection();
		if ( ! $c->enabled ) {
			return 'none';
		}
		$class = Repository::drivers()[ $c->driver ] ?? null;
		if ( ! $class ) {
			return 'none';
		}
		if ( 'ollama' === $c->driver || '1' === $c->get( 'free' ) ) {
			return 'local';
		}
		return 'cloud';
	}

	/**
	 * Sentence about the AI service in use.
	 *
	 * @param string $kind   local|cloud|none.
	 * @param bool   $backend Show the name of the provider type as well.
	 */
	public static function ai_now( string $kind, bool $backend ): string {
		if ( 'local' === $kind ) {
			$text = __( 'At the moment a model on our own server does this work, so the texts do not leave our infrastructure.', 'autonewshost' );
		} elseif ( 'cloud' === $kind ) {
			$text = __( 'At the moment a cloud service does this work, so the texts of the reports are sent to that provider (see the data protection section).', 'autonewshost' );
		} else {
			$text = __( 'At the moment no AI service is switched on; then only the fixed rules of the plugin work.', 'autonewshost' );
		}
		$class = Repository::drivers()[ Registry::active_connection()->driver ] ?? null;
		if ( $backend && 'none' !== $kind && $class ) {
			/* translators: %s: type of the active provider, e.g. Anthropic (Claude) */
			$text .= ' ' . sprintf( __( 'Active provider type: %s.', 'autonewshost' ), $class::label() );
		}
		return $text;
	}

	/**
	 * The sections.
	 *
	 * @return array<string,array{title:string,intro:string,details:string[]}>
	 */
	public static function sections(): array {
		return array(
			'about'   => array(
				'title'   => __( 'What this is about', 'autonewshost' ),
				'intro'   => __( 'Autonewshost compares what several news outlets report about the same event. It does not claim to know the truth: it shows what the sources say, where they agree and where they differ.', 'autonewshost' ),
				'details' => array(
					__( 'Every post shows which statements were found, how many independent outlets support them and how well each statement is backed by a quotation from the sources.', 'autonewshost' ),
					__( 'It is a help for readers and editors, not a replacement for journalistic work.', 'autonewshost' ),
				),
			),
			'steps'   => array(
				'title'   => __( 'From the report to the post in six steps', 'autonewshost' ),
				'intro'   => __( 'Collect sources, group reports into events, fetch the texts, check the statements, rate them and publish a post.', 'autonewshost' ),
				'details' => array(
					__( '1. Collect: feeds and web pages of the chosen outlets are read regularly.', 'autonewshost' ),
					__( '2. Group: reports about the same event are put together.', 'autonewshost' ),
					__( '3. Fetch the texts: the full text where it is available, otherwise only the teaser or the metadata. Rules of the sites (robots.txt) and paywalls are respected.', 'autonewshost' ),
					__( '4. Check: the statements of the reports are extracted and each one is compared with the other sources; every quotation is checked word for word against the stored text.', 'autonewshost' ),
					__( '5. Rate: from the result an overall rating is formed.', 'autonewshost' ),
					__( '6. Publish: a post with section, picture and, where it applies, a breaking-news mark is created.', 'autonewshost' ),
				),
			),
			'rating'  => array(
				'title'   => __( 'How ratings and evidence come about', 'autonewshost' ),
				'intro'   => __( 'A rating says how many independent outlets support a statement. Texts that are word for word the same count only once.', 'autonewshost' ),
				'details' => array(
					__( 'Ratings range from "single source" over "confirmed by several outlets" to "contradictory". A statement that only one outlet makes is marked as such.', 'autonewshost' ),
					__( 'Agency reports that many outlets copy are recognised by their similar wording and counted as one source, so copying does not look like confirmation.', 'autonewshost' ),
					__( 'If only the teaser of a report could be read, it weighs less than a full text, and the post says so.', 'autonewshost' ),
				),
			),
			'ai'      => array(
				'title'   => __( 'The role of artificial intelligence', 'autonewshost' ),
				'intro'   => __( 'The AI groups reports, extracts statements, suggests a section and a title and writes the summary. It does not decide alone.', 'autonewshost' ),
				'details' => array(
					__( 'Quotations are checked by the program against the stored text; a quotation that is not found is dropped. Rules and limits are part of the plugin, not of the AI.', 'autonewshost' ),
					__( 'Provider: the service that runs the AI, local or in the cloud. Connection: a configured access to a provider for a purpose. Limit: how many calls and how much money a connection may use per day; without a limit a paid service does not run. Fallback: if the AI cannot be reached, only the fixed rules work.', 'autonewshost' ),
					'@ai_now',
				),
			),
			'labels'  => array(
				'title'   => __( 'Labels you may see', 'autonewshost' ),
				'intro'   => __( 'Posts say when only a teaser was evaluated, when a picture was made by AI and when a headline is still provisional.', 'autonewshost' ),
				'details' => array(
					__( 'A picture made by AI carries a mark in its upper left corner.', 'autonewshost' ),
					__( 'A provisional headline is replaced when more outlets have reported.', 'autonewshost' ),
					__( 'Sources with word-for-word identical text are marked so that they are not mistaken for several independent reports.', 'autonewshost' ),
				),
			),
			'limits'  => array(
				'title'   => __( 'Limits', 'autonewshost' ),
				'intro'   => __( 'Mistakes are possible, and the choice of sources influences the result.', 'autonewshost' ),
				'details' => array(
					__( 'Paid content can only be read as a teaser. Language and translation are done by AI and may be inaccurate. The result is as current as the last run.', 'autonewshost' ),
				),
			),
			'privacy' => array(
				'title'   => __( 'Data protection and external services', 'autonewshost' ),
				'intro'   => __( 'Texts of the reports go to the chosen AI provider, pictures are made by a picture provider, if one is switched on.', 'autonewshost' ),
				'details' => array(
					__( 'Nothing is sent without a configured connection. Which service receives what is listed under "External services" in the readme of the plugin.', 'autonewshost' ),
				),
			),
			'contact' => array(
				'title'   => __( 'Contact and corrections', 'autonewshost' ),
				'intro'   => '@contact',
				'details' => array(),
			),
		);
	}
}
