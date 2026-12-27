<?php
/**
 * Default voice per language.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Piper voices whose model card names a free licence and no research-only base model
 * (docs/lizenzen.md). The same list as in worker/anh_render/job.py.
 */
final class Voices {

	public const DEFAULTS = array(
		'de' => 'de_DE-thorsten-medium',
		'en' => 'en_US-joe-medium',
		'es' => 'es_ES-davefx-medium',
		'fr' => 'fr_FR-siwis-medium',
		'it' => 'it_IT-paola-medium',
		'nl' => 'nl_BE-rdh-medium',
		'pl' => 'pl_PL-darkman-medium',
		'pt' => 'pt_BR-faber-medium',
		'sv' => 'sv_SE-nst-medium',
	);
}
