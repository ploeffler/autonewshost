<?php
/**
 * Fixed spoken phrases of topic shows, press reviews and talks.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

defined( 'ABSPATH' ) || exit;

/**
 * Unlike I18n\Profile there is no neutral version: these shows have to say what is disputed
 * and that both people of a talk are virtual, so they need a language with phrases.
 */
final class Phrases {

	private const TEXTS = array(
		'de' => array(
			'focus'         => 'Unser Schwerpunkt: %s.',
			'known'         => 'Was belegt ist.',
			'open'          => 'Was offen ist.',
			'outlook'       => 'Der Ausblick.',
			'about'         => 'Zu dieser Meldung: %s',
			'disputed'      => 'Umstritten ist diese Aussage: %s',
			'single'        => 'Bisher nur aus einer Quelle stammt diese Aussage: %s',
			'unverifiable'  => 'Nicht überprüfen ließ sich diese Aussage: %s',
			'agreement'     => 'Darin stimmen die Quellen überein.',
			'no_agreement'  => 'Eine Aussage, die mehrere Quellen gemeinsam bestätigen, haben wir hier nicht gefunden.',
			'difference'    => 'Darin unterscheiden sich die Quellen.',
			'no_difference' => 'Einen Unterschied zwischen den Quellen haben wir hier nicht gefunden.',
			'partly'        => 'Nur zum Teil gemeinsam berichtet wird diese Aussage: %s',
			'confirmed_by'  => 'Bestätigt wird sie von %s.',
			'partly_by'     => 'Nur teilweise bestätigt wird sie von %s.',
			'denied_by'     => 'Widersprochen wird ihr von %s.',
			'question'      => 'Es geht um diese Meldung: %s Was ist dazu bekannt?',
			'virtual'       => 'Die beiden Personen in diesem Gespräch sind virtuell.',
			'closing'       => 'Das war unser Gespräch.',
			// No phrase but words that open a question; Guard takes capitalized words for names.
			'asking'        => 'Wann Warum Weshalb Wieso Wozu Wofür Wogegen Wodurch Womit Woran Worauf Woraus Worin Worüber Worum Wovon Wohin Woher Wem Wen Wessen Welches Wieviel Wieviele Hat Haben Hatte Gibt Gab Kann Können Konnte Muss Müssen Soll Sollen Darf Dürfen Will Wollen',
		),
		'en' => array(
			'focus'         => 'Our topic: %s.',
			'known'         => 'What is established.',
			'open'          => 'What is still open.',
			'outlook'       => 'Looking ahead.',
			'about'         => 'On this story: %s',
			'disputed'      => 'This statement is disputed: %s',
			'single'        => 'So far this statement comes from a single source only: %s',
			'unverifiable'  => 'This statement could not be verified: %s',
			'agreement'     => 'This is where the sources agree.',
			'no_agreement'  => 'We found no statement here that several sources confirm together.',
			'difference'    => 'This is where the sources differ.',
			'no_difference' => 'We found no difference between the sources here.',
			'partly'        => 'The sources share this statement only in part: %s',
			'confirmed_by'  => 'It is confirmed by %s.',
			'partly_by'     => 'It is confirmed only in part by %s.',
			'denied_by'     => 'It is contradicted by %s.',
			'question'      => 'This is about the following story: %s What is known about it?',
			'virtual'       => 'Both people in this conversation are virtual.',
			'closing'       => 'That was our conversation.',
			'asking'        => 'Whose Whom Am Must',
		),
		'fr' => array(
			'focus'         => 'Notre dossier : %s.',
			'known'         => 'Ce qui est établi.',
			'open'          => 'Ce qui reste ouvert.',
			'outlook'       => 'Les prochaines échéances.',
			'about'         => 'À propos de cette information : %s',
			'disputed'      => 'Cette affirmation est contestée : %s',
			'single'        => 'Pour l’instant, cette affirmation provient d’une seule source : %s',
			'unverifiable'  => 'Cette affirmation n’a pas pu être vérifiée : %s',
			'agreement'     => 'Voici les points sur lesquels les sources concordent.',
			'no_agreement'  => 'Nous n’avons trouvé ici aucune affirmation confirmée par plusieurs sources.',
			'difference'    => 'Voici les points sur lesquels les sources divergent.',
			'no_difference' => 'Nous n’avons trouvé ici aucune différence entre les sources.',
			'partly'        => 'Les sources ne partagent cette affirmation qu’en partie : %s',
			'confirmed_by'  => 'Elle est confirmée par %s.',
			'partly_by'     => 'Elle n’est confirmée qu’en partie par %s.',
			'denied_by'     => 'Elle est contredite par %s.',
			'question'      => 'Il s’agit de l’information suivante : %s Que sait-on à ce sujet ?',
			'virtual'       => 'Les deux personnes de cet entretien sont virtuelles.',
			'closing'       => 'C’était notre entretien.',
		),
		'es' => array(
			'focus'         => 'Nuestro tema: %s.',
			'known'         => 'Lo que está confirmado.',
			'open'          => 'Lo que sigue abierto.',
			'outlook'       => 'Las próximas fechas.',
			'about'         => 'Sobre esta noticia: %s',
			'disputed'      => 'Esta afirmación es objeto de controversia: %s',
			'single'        => 'Por ahora esta afirmación procede de una sola fuente: %s',
			'unverifiable'  => 'Esta afirmación no se ha podido verificar: %s',
			'agreement'     => 'En esto coinciden las fuentes.',
			'no_agreement'  => 'Aquí no hemos encontrado ninguna afirmación que confirmen varias fuentes.',
			'difference'    => 'En esto difieren las fuentes.',
			'no_difference' => 'Aquí no hemos encontrado ninguna diferencia entre las fuentes.',
			'partly'        => 'Las fuentes comparten esta afirmación solo en parte: %s',
			'confirmed_by'  => 'La confirma: %s.',
			'partly_by'     => 'La confirma solo en parte: %s.',
			'denied_by'     => 'La contradice: %s.',
			'question'      => 'Se trata de esta noticia: %s ¿Qué se sabe al respecto?',
			'virtual'       => 'Las dos personas de esta conversación son virtuales.',
			'closing'       => 'Esta fue nuestra conversación.',
		),
		'it' => array(
			'focus'         => 'Il nostro tema: %s.',
			'known'         => 'Che cosa è accertato.',
			'open'          => 'Che cosa resta aperto.',
			'outlook'       => 'I prossimi appuntamenti.',
			'about'         => 'Su questa notizia: %s',
			'disputed'      => 'Questa affermazione è controversa: %s',
			'single'        => 'Per ora questa affermazione proviene da una sola fonte: %s',
			'unverifiable'  => 'Non è stato possibile verificare questa affermazione: %s',
			'agreement'     => 'Su questo le fonti concordano.',
			'no_agreement'  => 'Qui non abbiamo trovato alcuna affermazione confermata da più fonti.',
			'difference'    => 'Su questo le fonti differiscono.',
			'no_difference' => 'Qui non abbiamo trovato alcuna differenza tra le fonti.',
			'partly'        => 'Le fonti condividono questa affermazione solo in parte: %s',
			'confirmed_by'  => 'La conferma: %s.',
			'partly_by'     => 'La conferma solo in parte: %s.',
			'denied_by'     => 'La contraddice: %s.',
			'question'      => 'Si tratta di questa notizia: %s Che cosa si sa?',
			'virtual'       => 'Le due persone di questa conversazione sono virtuali.',
			'closing'       => 'Questa era la nostra conversazione.',
		),
	);

	/**
	 * The phrases of a language.
	 *
	 * @param string $language Result of Language::of().
	 * @return array<string,string> Empty if there are none.
	 */
	public static function texts( string $language ): array {
		return self::TEXTS[ $language ] ?? array();
	}
}
