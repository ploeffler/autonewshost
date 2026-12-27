<?php
/**
 * Fixed spoken phrases of a language.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Phrases the script writer puts around the stories. German and English also spell numbers
 * and abbreviations (Script\Normalizer); French, Spanish and Italian have phrases only, the
 * speech engine reads their figures. Every other language uses the neutral profile: the
 * stories and their sources, without greeting, transitions or spoken ratings.
 *
 * The AI disclosure is not part of a profile: Disclosure\Label builds it.
 */
final class Profile {

	/**
	 * Ratings a listener has to be warned about. Without a phrase for it, a story with such
	 * a rating is left out.
	 */
	private const WARNINGS = array( 'single', 'contradictory', 'unverifiable' );

	private const NEUTRAL = array(
		'greeting'    => '',
		'station'     => '%s.',
		'sign_off'    => '',
		'closing'     => '',
		'alert'       => '',
		'update'      => '',
		'headlines'   => '',
		'recap'       => '',
		'attribution' => 'Source: %s.',
		'and'         => ', ',
		'transitions' => array( '' ),
		'ratings'     => array(),
	);

	private const TEXTS = array(
		'de' => array(
			'greeting'    => 'Guten Tag.',
			'station'     => 'Hier ist %s.',
			'sign_off'    => 'Auf Wiederhören.',
			'closing'     => 'Das waren die Meldungen.',
			'alert'       => 'Eilmeldung.',
			'update'      => 'Neues zu einer früheren Meldung.',
			'headlines'   => 'Die Themen.',
			'recap'       => 'Die Themen noch einmal.',
			'attribution' => 'Berichtet wird das laut %s.',
			'and'         => ' und ',
			'transitions' => array( 'Zur nächsten Meldung.', 'Außerdem.', 'Weiter im Überblick.' ),
			'ratings'     => array(
				'official'      => 'Die Angaben sind amtlich bestätigt.',
				'multiple'      => 'Mehrere voneinander unabhängige Quellen berichten das.',
				'single'        => 'Diese Angaben stammen bisher nur aus einer Quelle.',
				'contradictory' => 'Die Quellen widersprechen einander.',
				'unverifiable'  => 'Diese Angaben ließen sich nicht überprüfen.',
			),
		),
		'en' => array(
			'greeting'    => 'Hello.',
			'station'     => 'This is %s.',
			'sign_off'    => 'Goodbye.',
			'closing'     => 'That was the news.',
			'alert'       => 'Breaking news.',
			'update'      => 'An update on an earlier story.',
			'headlines'   => 'The headlines.',
			'recap'       => 'The headlines once more.',
			'attribution' => 'That is according to %s.',
			'and'         => ' and ',
			'transitions' => array( 'In other news.', 'Also.', 'Next.' ),
			'ratings'     => array(
				'official'      => 'This has been officially confirmed.',
				'multiple'      => 'Several independent sources report this.',
				'single'        => 'So far this comes from a single source only.',
				'contradictory' => 'The sources contradict each other.',
				'unverifiable'  => 'This could not be verified.',
			),
		),
		'fr' => array(
			'greeting'    => 'Bonjour.',
			'station'     => 'Ici %s.',
			'sign_off'    => 'Au revoir.',
			'closing'     => 'C’était l’actualité.',
			'alert'       => 'Dernière minute.',
			'update'      => 'Du nouveau sur une information précédente.',
			'headlines'   => 'Les titres.',
			'recap'       => 'Le rappel des titres.',
			'attribution' => 'C’est ce qu’indiquent les sources suivantes : %s.',
			'and'         => ' et ',
			'transitions' => array( 'Autre information.', 'Par ailleurs.', 'Ensuite.' ),
			'ratings'     => array(
				'official'      => 'Cette information est confirmée officiellement.',
				'multiple'      => 'Plusieurs sources indépendantes le rapportent.',
				'single'        => 'Pour l’instant, une seule source le rapporte.',
				'contradictory' => 'Les sources se contredisent.',
				'unverifiable'  => 'Cette information n’a pas pu être vérifiée.',
			),
		),
		'es' => array(
			'greeting'    => 'Hola.',
			'station'     => 'Esto es %s.',
			'sign_off'    => 'Hasta pronto.',
			'closing'     => 'Estas fueron las noticias.',
			'alert'       => 'Última hora.',
			'update'      => 'Novedades sobre una noticia anterior.',
			'headlines'   => 'Los titulares.',
			'recap'       => 'Repasamos los titulares.',
			'attribution' => 'Así lo informan estas fuentes: %s.',
			'and'         => ' y ',
			'transitions' => array( 'En otro orden de cosas.', 'Además.', 'Seguimos.' ),
			'ratings'     => array(
				'official'      => 'Esta información está confirmada oficialmente.',
				'multiple'      => 'Varias fuentes independientes lo informan.',
				'single'        => 'Por ahora procede de una sola fuente.',
				'contradictory' => 'Las fuentes se contradicen.',
				'unverifiable'  => 'Esta información no se ha podido verificar.',
			),
		),
		'it' => array(
			'greeting'    => 'Buongiorno.',
			'station'     => 'Questa è %s.',
			'sign_off'    => 'Arrivederci.',
			'closing'     => 'Queste erano le notizie.',
			'alert'       => 'Ultim’ora.',
			'update'      => 'Aggiornamento su una notizia precedente.',
			'headlines'   => 'I titoli.',
			'recap'       => 'Di nuovo i titoli.',
			'attribution' => 'Lo riferiscono queste fonti: %s.',
			'and'         => ' e ',
			'transitions' => array( 'Passiamo ad altro.', 'Inoltre.', 'Proseguiamo.' ),
			'ratings'     => array(
				'official'      => 'L’informazione è confermata ufficialmente.',
				'multiple'      => 'Lo riportano diverse fonti indipendenti.',
				'single'        => 'Per ora la notizia proviene da una sola fonte.',
				'contradictory' => 'Le fonti si contraddicono.',
				'unverifiable'  => 'Non è stato possibile verificare questa informazione.',
			),
		),
	);

	/**
	 * The phrases of a language.
	 *
	 * @param string $language Result of Language::of().
	 * @return array{greeting:string,station:string,sign_off:string,closing:string,alert:string,update:string,headlines:string,recap:string,attribution:string,and:string,transitions:string[],ratings:array<string,string>}
	 */
	public static function texts( string $language ): array {
		return self::TEXTS[ $language ] ?? self::NEUTRAL;
	}

	/**
	 * Whether Script\Normalizer knows how numbers and abbreviations are said.
	 *
	 * @param string $language Result of Language::of().
	 */
	public static function spells_numbers( string $language ): bool {
		return 'de' === $language || 'en' === $language;
	}

	/**
	 * Whether a story with this rating can be told: its warning, if it needs one, exists.
	 *
	 * @param string $language Result of Language::of().
	 * @param string $rating   Rating of the event.
	 */
	public static function can_say( string $language, string $rating ): bool {
		return ! in_array( $rating, self::WARNINGS, true ) || isset( self::texts( $language )['ratings'][ $rating ] );
	}
}
