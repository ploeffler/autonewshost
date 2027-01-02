<?php
/**
 * Every REST route: allowed, without the right, from another newsroom, not logged in.
 *
 * @package Autonewshost
 */

use Autonewshost\Anchor\TestVideo;
use Autonewshost\Anchor\Lora;
use Autonewshost\Anchor\OutfitAssistant;
use Autonewshost\Anchor\Wardrobe;
use Autonewshost\Anchor\Wizard;
use Autonewshost\Data\Jobs;
use Autonewshost\Einladung\Store;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsdesk\Focus\Proposals;
use Autonewshost\Newsdesk\Focus\Reassign;
use Autonewshost\Newsdesk\Focus\Suggest;
use Autonewshost\Newsdesk\Keywords\Tags;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Rest\Module;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Grants;
use Autonewshost\Show\Template;
use Autonewshost\Startbild\Production;
use Autonewshost\Startbild\Settings;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Video\Library;

require_once dirname( __DIR__ ) . '/Fal/RelayAnswers.php';
require_once __DIR__ . '/RestCase.php';
require_once __DIR__ . '/CheckAi.php';
require_once __DIR__ . '/ClipsState.php';
require_once dirname( __DIR__ ) . '/Clip/ClipSetup.php';
require_once dirname( __DIR__ ) . '/Anchor/AnchorAnswers.php';
require_once dirname( __DIR__ ) . '/Anchor/LoraFiles.php';
require_once dirname( __DIR__ ) . '/Fal/ShelfAnswers.php';
require_once dirname( __DIR__ ) . '/Video/VideoFiles.php';

/**
 * CASES has one entry for each route; a route without an entry fails.
 */
class RouteRightsTest extends RestCase {

	use CheckAi;
	use AnchorAnswers;
	use LoraFiles;
	use ClipsState;
	use RelayAnswers;
	use ShelfAnswers;
	use VideoFiles;
	use ClipSetup;

	/**
	 * Roles in the order in which one with the right is looked for.
	 */
	private const ROLES = array( 'editor_in_chief', 'producer', 'approver', 'editor', 'operator' );

	/**
	 * "METHOD path" as in Module::routes() => address, body, and what people of another newsroom get:
	 * 403, or 200 where the answer is limited to what they may see. `role` overrides the role of
	 * the allowed person.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function cases(): array {
		$id         = '(?P<id>\d+)';
		$source     = array(
			'newsroom_id' => '{home}',
			'title'       => 'New source',
			'feed_url'    => 'https://new.example.org/feed',
		);
		$hash       = array( 'hash' => '{hash}' );
		$room_only  = array( 'newsroom' => '{home}' );
		$list       = static fn( string $url ): array => array(
			'url'     => $url,
			'foreign' => 200,
		);
		$story      = "/meldungen/$id";
		$story_clip = '/redaktion/(?P<newsroom>\d+)/meldungen/(?P<id>\d+)/clip';
		$topic      = '/meldungen/schwerpunkte';
		$show       = "/sendungen/$id";
		$folge      = "/sendungen/folgen/$id";
		$room       = "/redaktion/$id";
		$quelle     = '/redaktion/quellen';
		$staff      = '/redaktion/mitarbeiter';
		return array(
			'GET /heute'                                 => $list( '/heute' ),

			"GET $room/newsletter"                       => array( 'url' => '/redaktion/{home}/newsletter' ),
			"POST $room/newsletter"                      => array( 'url' => '/redaktion/{home}/newsletter' ),
			"POST $room/newsletter/(?P<edition>\d+)/freigeben" => array(
				'url'        => '/redaktion/{home}/newsletter/{edition}/freigeben',
				'body'       => array( 'version' => '{version}' ),
				'newsletter' => true,
			),
			"POST $room/newsletter/(?P<edition>\d+)/verwerfen" => array(
				'url'        => '/redaktion/{home}/newsletter/{edition}/verwerfen',
				'newsletter' => true,
			),
			"GET $room/gegenrecherche"                   => array( 'url' => '/redaktion/{home}/gegenrecherche' ),
			"POST $room/gegenrecherche"                  => array(
				'url'  => '/redaktion/{home}/gegenrecherche',
				'body' => array( 'block' => array( 'bad.example' ) ),
			),

			'GET /redaktion/(?P<newsroom>\d+)/clip'      => array( 'url' => '/redaktion/{home}/clip' ),
			'POST /redaktion/(?P<newsroom>\d+)/clip'     => array(
				'url'  => '/redaktion/{home}/clip',
				'body' => array( 'seconds' => 12 ),
			),
			"GET $story_clip"                            => array( 'url' => '/redaktion/{home}/meldungen/1/clip' ),
			"POST $story_clip/text"                      => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/text',
				'clip' => 'written',
			),
			"POST $story_clip/sprechtext"                => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/sprechtext',
				'clip' => 'written',
			),
			"POST $story_clip/bestellen"                 => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/bestellen',
				'body' => array( 'quote' => '{quote}' ),
				'clip' => 'written',
			),
			"GET $story_clip/datei"                      => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/datei',
				'clip' => 'file',
			),
			"GET $story_clip/untertitel"                 => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/untertitel',
				'clip' => 'file',
			),
			"POST $story_clip/freigeben"                 => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/freigeben',
				'body' => array( 'video' => '{video}' ),
				'clip' => 'releasable',
			),
			"POST $story_clip/zuruecknehmen"             => array(
				'url'  => '/redaktion/{home}/meldungen/1/clip/zuruecknehmen',
				'body' => array(),
				'clip' => 'released',
			),
			'GET /meldungen'                             => $list( '/meldungen' ),
			"GET $story"                                 => array( 'url' => '/meldungen/{story}' ),
			"POST $story/aussagen/(?P<key>[0-9a-f]{64})" => array(
				'url'  => '/meldungen/{story}/aussagen/{key}',
				'body' => array( 'action' => 'richtig' ),
			),
			"GET $story/pruefung"                        => array( 'url' => '/meldungen/{story}/pruefung' ),
			"POST $story/pruefung"                       => array(
				'url' => '/meldungen/{story}/pruefung',
				'ai'  => true,
			),
			"POST $story/gegenrecherche"                 => array( 'url' => '/meldungen/{story}/gegenrecherche' ),
			"GET $story/bild"                            => array( 'url' => '/meldungen/{story}/bild' ),
			"POST $story/bild"                           => array( 'url' => '/meldungen/{story}/bild' ),
			"POST $story/freigabe"                       => array( 'url' => '/meldungen/{story}/freigabe' ),
			"POST $story/eilmeldung"                     => array( 'url' => '/meldungen/{story}/eilmeldung' ),
			"GET /meldungen/folgen/$id"                  => array( 'url' => '/meldungen/folgen/{episode}' ),
			"GET /meldungen/folgen/$id/meldungen"        => array( 'url' => '/meldungen/folgen/{episode}/meldungen' ),
			// Focus topics belong to the whole site.
			"GET $topic"                                 => $list( $topic ),
			"GET $topic/$id"                             => $list( "$topic/{topic}" ),
			"POST $topic"                                => $list( $topic ) + array( 'body' => array( 'name' => 'Floods' ) ),
			"POST $topic/$id"                            => $list( "$topic/{topic}" ) + array( 'body' => array( 'status' => 'closed' ) ),
			"DELETE $topic/$id"                          => $list( "$topic/{topic}" ),
			"GET $topic/ki"                              => array( 'url' => "$topic/ki?newsroom={home}" ),
			"POST $topic/vorschlaege"                    => array(
				'url'  => "$topic/vorschlaege",
				'body' => $room_only,
				'ai'   => true,
			),
			"POST $topic/vorschlaege/(?P<key>[0-9a-f]{32})" => array(
				'url'  => "$topic/vorschlaege/{proposal}",
				'body' => $room_only + array( 'action' => 'reject' ),
			),
			"GET $topic/beitraege"                       => array( 'url' => "$topic/beitraege?newsroom={home}" ),
			"POST $topic/beitraege/$id"                  => array(
				'url'  => "$topic/beitraege/{post}",
				'body' => $room_only + array(
					'topic'  => '{topic}',
					'action' => 'confirm',
				),
			),
			"GET $topic/$id/zuordnung"                   => array( 'url' => "$topic/{topic}/zuordnung?newsroom={home}" ),
			"POST $topic/$id/zuordnung"                  => array(
				'url'  => "$topic/{topic}/zuordnung",
				'body' => $room_only,
				'ai'   => true,
			),
			"POST $topic/zuordnung"                      => array(
				'url'  => "$topic/zuordnung",
				'body' => $room_only + array( 'action' => 'cancel' ),
				'run'  => true,
			),
			"POST $topic/beschreibungen"                 => array(
				'url'  => "$topic/beschreibungen",
				'body' => $room_only,
				'ai'   => true,
			),
			"POST $topic/schalter"                       => array(
				'url'  => "$topic/schalter",
				'body' => $room_only + array( 'proposals' => true ),
			),

			"GET /kanaele/$id"                           => array( 'url' => '/kanaele/{home}' ),
			"POST /kanaele/$id/(?P<channel>[a-z0-9]{1,20})" => array(
				'url'  => '/kanaele/{home}/mastodon',
				'body' => array( 'enabled' => true ),
			),

			"GET /clips/$id"                             => array( 'url' => '/clips/{episode}' ),
			"GET /clips/$id/(?P<clip>\d+)/frames"        => array( 'url' => '/clips/{episode}/2/frames' ),
			"POST /clips/$id/(?P<clip>\d+)"              => array(
				'url'   => '/clips/{episode}/2',
				'body'  => array(
					'round' => 0,
					'price' => 0.3514,
				),
				'clips' => true,
			),

			'GET /sendungen'                             => $list( '/sendungen' ),
			'GET /sendungen/formate'                     => $list( '/sendungen/formate' ),
			'GET /sendungen/schwerpunkte'                => $list( '/sendungen/schwerpunkte' ),
			'GET /sendungen/stile'                       => $list( '/sendungen/stile' ),
			"GET $show"                                  => array( 'url' => '/sendungen/{show}' ),
			'POST /sendungen'                            => array(
				'url'  => '/sendungen',
				'body' => array(
					'title'       => 'New show',
					'newsroom_id' => '{home}',
					'format'      => 'short',
				),
			),
			"POST $show"                                 => array(
				'url'  => '/sendungen/{show}',
				'body' => array( 'title' => 'Geheim Show 2' ),
			),
			"POST $show/status"                          => array(
				'url'  => '/sendungen/{show}/status',
				'body' => array( 'active' => false ),
			),
			"POST $show/moderation"                      => array(
				'url'  => '/sendungen/{show}/moderation',
				'body' => array( 'presenters' => array( '{member}' ) ),
			),
			"POST $show/moderation-im-bild"              => array(
				'url'  => '/sendungen/{show}/moderation-im-bild',
				'body' => array( 'picture' => 'embedded' ),
			),
			"POST $show/eilmeldung"                      => array(
				'url'      => '/sendungen/{show}/eilmeldung',
				'body'     => array(
					'on'     => true,
					'person' => '{member}',
				),
				'breaking' => true,
			),
			"POST $show/videos"                          => array(
				'url'  => '/sendungen/{show}/videos',
				'body' => array( 'videos' => array() ),
			),
			"POST $show/freigaberegeln"                  => array(
				'url'  => '/sendungen/{show}/freigaberegeln',
				'body' => array( 'max_per_day' => 4 ),
			),
			"POST $show/grenzen"                         => array(
				'url'  => '/sendungen/{show}/grenzen',
				'body' => array( 'max_cost_usd' => 2.5 ),
			),
			"POST $show/zeitplan"                        => array(
				'url'  => '/sendungen/{show}/zeitplan',
				'body' => array( 'schedule_id' => 0 ),
			),
			"POST $show/studio"                          => array(
				'url'  => '/sendungen/{show}/studio',
				'body' => array( 'studio_id' => 0 ),
			),
			"POST $show/telegram"                        => array(
				'url'  => '/sendungen/{show}/telegram',
				'body' => array( 'chat' => '@newsroom' ),
			),
			"POST $show/telegram/test"                   => array(
				'url'  => '/sendungen/{show}/telegram/test',
				'body' => array( 'chat' => '@newsroom' ),
			),
			"DELETE $show/telegram/test"                 => array(
				'url'  => '/sendungen/{show}/telegram/test',
				'body' => array( 'key' => 'unknown' ),
			),
			"POST $show/telegram/chats"                  => array( 'url' => '/sendungen/{show}/telegram/chats' ),
			"POST $show/folge"                           => array( 'url' => '/sendungen/{show}/folge' ),

			"GET $show/schreiben"                        => array( 'url' => '/sendungen/{show}/schreiben' ),
			"POST $show/schreiben"                       => array(
				'url'  => '/sendungen/{show}/schreiben',
				'body' => array(
					'connection' => '',
					'model'      => '',
				),
			),
			"GET $show/wege"                             => array( 'url' => '/sendungen/{show}/wege' ),
			"POST $show/wege"                            => array(
				'url'  => '/sendungen/{show}/wege',
				'body' => array( 'ways' => array() ),
			),
			"POST $show/modelle"                         => array(
				'url'  => '/sendungen/{show}/modelle',
				'body' => array( 'models' => array() ),
			),
			"GET $show/medien"                           => array( 'url' => '/sendungen/{show}/medien' ),
			"POST $show/medien"                          => array(
				'url'  => '/sendungen/{show}/medien',
				'body' => array(
					'sound'   => '',
					'picture' => '',
				),
			),

			// Schedules and studios belong to no newsroom; the shows that use them do.
			'GET /sendungen/zeitplaene'                  => $list( '/sendungen/zeitplaene' ),
			"GET /sendungen/zeitplaene/$id"              => $list( '/sendungen/zeitplaene/{schedule}' ),
			'POST /sendungen/zeitplaene'                 => array(
				'url'  => '/sendungen/zeitplaene',
				'body' => array(
					'title' => 'Morning',
					'times' => array( '06:00' ),
					'shows' => array( '{show}' ),
				),
			),
			"POST /sendungen/zeitplaene/$id"             => array(
				'url'  => '/sendungen/zeitplaene/{schedule}',
				'body' => array( 'title' => 'Hourly' ),
			),
			'GET /sendungen/studios'                     => $list( '/sendungen/studios' ),
			'GET /sendungen/studios/flaechen'            => array( 'url' => '/sendungen/studios/flaechen?studio={studio}' ),
			"GET /sendungen/studios/$id"                 => $list( '/sendungen/studios/{studio}' ),
			'POST /sendungen/studios'                    => $list( '/sendungen/studios' ) + array( 'body' => array( 'title' => 'Red studio' ) ),
			'POST /sendungen/studios/dateien'            => $list( '/sendungen/studios/dateien' ) + array(
				'body'  => array( 'slot' => 'logo' ),
				'files' => true,
			),
			"POST /sendungen/studios/$id"                => array(
				'url'  => '/sendungen/studios/{studio}',
				'body' => array( 'accent_color' => '#ff0000' ),
			),
			"DELETE /sendungen/studios/$id"              => array( 'url' => '/sendungen/studios/{studio}' ),
			"GET /sendungen/studios/$id/szenen"          => $list( '/sendungen/studios/{studio}/szenen' ),

			'GET /sendungen/folgen'                      => $list( '/sendungen/folgen' ),
			"GET $folge"                                 => array( 'url' => '/sendungen/folgen/{episode}' ),
			"POST $folge/freigeben"                      => array(
				'url'  => '/sendungen/folgen/{episode}/freigeben',
				'body' => $hash,
			),
			"POST $folge/ablehnen"                       => array(
				'url'  => '/sendungen/folgen/{episode}/ablehnen',
				'body' => $hash,
			),
			"POST $folge/zuruecknehmen"                  => array(
				'url'      => '/sendungen/folgen/{episode}/zuruecknehmen',
				'body'     => $hash,
				'approved' => true,
			),
			"POST $folge/video-neu"                      => array(
				'url'      => '/sendungen/folgen/{episode}/video-neu',
				'body'     => $hash,
				'approved' => true,
				'video'    => 'failed',
			),
			"DELETE $folge"                              => array(
				'url' => '/sendungen/folgen/{episode}?hash={hash}',
			),
			"POST $folge/sprechtext"                     => array(
				'url'  => '/sendungen/folgen/{episode}/sprechtext',
				'body' => $hash + array(
					'segment' => 0,
					'text'    => 'Guten Abend. Automatisch erstellt mit KI-Unterstützung.',
				),
			),
			"POST $folge/videos"                         => array(
				'url'  => '/sendungen/folgen/{episode}/videos',
				'body' => $hash + array( 'order' => array( 0, 1, 2 ) ),
			),
			"POST $folge/gegenpositionen"                => array(
				'url'  => '/sendungen/folgen/{episode}/gegenpositionen',
				'body' => $hash + array( 'event_id' => 1 ),
			),
			"POST $folge/schnitt"                        => array(
				'url'  => '/sendungen/folgen/{episode}/schnitt',
				'body' => $hash,
			),
			"GET $folge/versand"                         => array( 'url' => '/sendungen/folgen/{episode}/versand' ),
			"POST $folge/versand"                        => array(
				'url'      => '/sendungen/folgen/{episode}/versand',
				'body'     => array(
					'id'     => 'telegram',
					'action' => 'retry',
				),
				'approved' => true,
				'failed'   => true,
			),
			"GET $folge/reels"                           => array( 'url' => '/sendungen/folgen/{episode}/reels' ),
			"POST $folge/reels"                          => array(
				'url'      => '/sendungen/folgen/{episode}/reels',
				'body'     => array( 'event_id' => 1 ),
				'approved' => true,
			),

			// The default chat belongs to the whole site.
			'POST /telegram/test'                        => $list( '/telegram/test' ) + array( 'body' => array( 'chat' => '@newsroom' ) ),
			'DELETE /telegram/test'                      => $list( '/telegram/test' ) + array( 'body' => array( 'key' => 'unknown' ) ),
			'POST /telegram/chats'                       => $list( '/telegram/chats' ),

			'GET /redaktion'                             => $list( '/redaktion' ),
			"GET $room"                                  => array( 'url' => '/redaktion/{home}' ),
			// Everybody who manages a newsroom may open another one.
			'POST /redaktion'                            => $list( '/redaktion' ) + array( 'body' => array( 'name' => 'New newsroom' ) ),
			"POST $room"                                 => array(
				'url'  => '/redaktion/{home}',
				'body' => array( 'description' => 'Changed' ),
			),
			"DELETE $room"                               => array(
				'url'  => '/redaktion/{empty}',
				'body' => array( 'confirmed' => true ),
			),
			"POST $room/status"                          => array(
				'url'  => '/redaktion/{home}/status',
				'body' => array( 'active' => false ),
			),
			"POST $room/freigaberegeln"                  => array(
				'url'  => '/redaktion/{home}/freigaberegeln',
				'body' => array( 'level' => 'human_required' ),
			),
			"POST $room/telegram"                        => array(
				'url'  => '/redaktion/{home}/telegram',
				'body' => array( 'chat' => '@newsroom' ),
			),
			"POST $room/telegram/test"                   => array(
				'url'  => '/redaktion/{home}/telegram/test',
				'body' => array( 'chat' => '@newsroom' ),
			),
			"DELETE $room/telegram/test"                 => array(
				'url'  => '/redaktion/{home}/telegram/test',
				'body' => array( 'key' => 'unknown' ),
			),
			"POST $room/telegram/chats"                  => array( 'url' => '/redaktion/{home}/telegram/chats' ),
			// The collections of the fal account are for administrators only.
			"GET $room/ablage"                           => array(
				'url'  => '/redaktion/{home}/ablage',
				'role' => 'administrator',
			),
			"POST $room/ablage"                          => array(
				'url'  => '/redaktion/{home}/ablage',
				'body' => array( 'collection' => '' ),
				'role' => 'administrator',
			),
			"GET $room/personen"                         => array( 'url' => '/redaktion/{home}/personen' ),
			"POST $room/personen"                        => array(
				'url'  => '/redaktion/{home}/personen',
				'body' => array(
					'login' => '{stranger_login}',
					'roles' => array( 'observer' ),
				),
				'role' => 'administrator',
			),
			"DELETE $room/personen/(?P<user>\d+)"        => array(
				'url'  => '/redaktion/{home}/personen/{colleague}',
				'role' => 'administrator',
			),
			"POST $room/rollenvergabe"                   => array(
				'url'  => '/redaktion/{home}/rollenvergabe',
				'body' => array( 'active' => true ),
				'role' => 'administrator',
			),
			'GET /redaktion/auswahl'                     => $list( '/redaktion/auswahl' ),
			"GET $staff"                                 => $list( $staff ),
			"POST $staff"                                => array(
				'url'  => $staff,
				'body' => array(
					'newsroom_id' => '{home}',
					'name'        => 'Ada',
					'role'        => 'editor',
				),
			),
			"GET $staff/$id"                             => array( 'url' => "$staff/{member}" ),
			"POST $staff/$id"                            => array(
				'url'  => "$staff/{member}",
				'body' => array( 'voice' => 'berta' ),
			),
			"POST $staff/$id/status"                     => array(
				'url'  => "$staff/{member}/status",
				'body' => array( 'active' => false ),
			),
			"POST $staff/$id/aussehen"                   => array(
				'url'  => "$staff/{member}/aussehen",
				'body' => array( 'look' => 'kim' ),
			),
			"POST $staff/$id/figur"                      => array(
				'url'  => "$staff/{member}/figur",
				'body' => array( 'front' => 0 ),
			),
			"POST $staff/$id/ablage"                     => array(
				'url'  => "$staff/{member}/ablage",
				'body' => array( 'action' => 'check' ),
			),
			"POST $staff/$id/herkunft"                   => array(
				'url'  => "$staff/{member}/herkunft",
				'body' => array( 'kind' => 'invented' ),
			),
			"GET $staff/$id/schreiben"                   => array( 'url' => "$staff/{member}/schreiben" ),
			"POST $staff/$id/schreiben"                  => array(
				'url'  => "$staff/{member}/schreiben",
				'body' => array(
					'connection' => '',
					'model'      => '',
				),
			),
			"GET $staff/$id/wege"                        => array( 'url' => "$staff/{member}/wege" ),
			"POST $staff/$id/wege"                       => array(
				'url'  => "$staff/{member}/wege",
				'body' => array( 'ways' => array( 'local' ) ),
			),
			"POST $staff/$id/wege/modelle"               => array(
				'url'  => "$staff/{member}/wege/modelle",
				'body' => array( 'models' => array() ),
			),
			"GET $staff/$id/medien"                      => array( 'url' => "$staff/{member}/medien" ),
			"POST $staff/$id/medien"                     => array(
				'url'  => "$staff/{member}/medien",
				'body' => array(
					'sound'   => '',
					'picture' => '',
				),
			),
			"GET $staff/$id/stimme"                      => array( 'url' => "$staff/{member}/stimme" ),
			"POST $staff/$id/stimme"                     => array(
				'url'  => "$staff/{member}/stimme",
				'body' => array( 'voice' => 'Calm_Woman' ),
			),
			"POST $staff/$id/stimme/ablage"              => array(
				'url'  => "$staff/{member}/stimme/ablage",
				'body' => array( 'action' => 'check' ),
			),
			"POST $staff/$id/stimme/einwilligung"        => array(
				'url'  => "$staff/{member}/stimme/einwilligung",
				'body' => array( 'consent' => true ),
			),
			"GET $staff/$id/stimme/auftraege"            => array(
				'url'  => "$staff/{member}/stimme/auftraege",
				'role' => 'administrator',
			),
			"POST $staff/$id/bild"                       => array(
				'url'   => "$staff/{member}/bild",
				'files' => true,
			),

			"GET $quelle"                                => $list( $quelle ),
			"GET $quelle/auswahl"                        => $list( "$quelle/auswahl" ),
			"GET $quelle/export"                         => array( 'url' => "$quelle/export?newsroom={home}&format=json" ),
			"GET $quelle/$id"                            => array( 'url' => "$quelle/{source}" ),
			"POST $quelle"                               => array(
				'url'  => $quelle,
				'body' => $source,
			),
			"POST $quelle/$id"                           => array(
				'url'  => "$quelle/{source}",
				'body' => array( 'country' => 'at' ),
			),
			"DELETE $quelle/$id"                         => array( 'url' => "$quelle/{source}" ),
			"POST $quelle/$id/abrufen"                   => array( 'url' => "$quelle/{source}/abrufen" ),
			"POST $quelle/vorschau"                      => $list( "$quelle/vorschau" ) + array(
				'body' => array(
					'type'    => 'page',
					'address' => 'https://new.example.org/',
				),
			),
			"POST $quelle/import"                        => array(
				'url'  => "$quelle/import",
				'body' => array(
					'newsroom_id' => '{home}',
					'urls'        => 'https://new.example.org/feed',
				),
			),
			"GET $quelle/pakete"                         => $list( "$quelle/pakete" ),
			"POST $quelle/pakete"                        => array(
				'url'  => "$quelle/pakete",
				'body' => array(
					'newsroom_id' => '{home}',
					'lists'       => array( 'agencies' ),
				),
			),
			"POST $quelle/verschieben"                   => array(
				'url'  => "$quelle/verschieben",
				'body' => array(
					'newsroom_id' => '{home}',
					'ids'         => array( '{source}' ),
				),
			),

			'GET /auswertung/kosten'                     => $list( '/auswertung/kosten' ),
			'GET /auswertung/folgen'                     => $list( '/auswertung/folgen' ),
			'GET /auswertung/betrieb'                    => $list( '/auswertung/betrieb' ),
			'GET /auswertung/folgen/csv'                 => $list( '/auswertung/folgen/csv' ),
			'GET /auswertung/quellen'                    => $list( '/auswertung/quellen' ),
			'GET /auswertung/quellen/csv'                => $list( '/auswertung/quellen/csv' ),
			"GET /auswertung/quellen/$id"                => array( 'url' => '/auswertung/quellen/{source}' ),
			'GET /auswertung/eilmeldungen'               => $list( '/auswertung/eilmeldungen' ),
			'GET /auswertung/bestaetigung'               => $list( '/auswertung/bestaetigung' ),
			'GET /auswertung/abdeckung'                  => $list( '/auswertung/abdeckung' ),
			'GET /auswertung/verteilung'                 => $list( '/auswertung/verteilung' ),
			'GET /auswertung/bewertungen'                => $list( '/auswertung/bewertungen' ),
			'GET /auswertung/bilder'                     => $list( '/auswertung/bilder' ),
			'GET /auswertung/zuverlaessigkeit'           => $list( '/auswertung/zuverlaessigkeit' ),
			// Counts for the whole site, for administrators.
			'POST /auswertung/berechnen'                 => array(
				'url'  => '/auswertung/berechnen',
				'role' => 'administrator',
			),
		) + self::invitations() + self::fal_cases() + self::writing_cases() + self::anchor_cases() + self::own_videos() + self::wardrobe_cases() + self::special_cases() + self::partner_cases();
	}

	/**
	 * The partner newsroom; prepare() creates a partner with a source and one of its texts.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function partner_cases(): array {
		$all   = '/partner';
		$id    = '/(?P<id>\d+)';
		$one   = $all . $id;
		$inbox = $all . '/eingang' . $id;
		return array(
			"GET $all"          => array( 'url' => $all . '?newsroom={home}' ),
			"GET $all/eingang"  => array( 'url' => $all . '/eingang?newsroom={home}' ),
			"POST $inbox"       => array(
				'url'     => $all . '/eingang/{article}?newsroom={home}',
				'body'    => array( 'action' => 'reject' ),
				'partner' => true,
			),
			"GET $all/quellen"  => array( 'url' => $all . '/quellen?newsroom={home}' ),
			"POST $all"         => array(
				'url'  => $all,
				'body' => array(
					'newsroom_id' => '{home}',
					'name'        => 'Geheim Partner neu',
				),
			),
			"GET $one"          => array(
				'url'     => $all . '/{partner}',
				'partner' => true,
			),
			"POST $one"         => array(
				'url'     => $all . '/{partner}',
				'body'    => array( 'note' => 'Geheim Notiz' ),
				'partner' => true,
			),
			"POST $one/quellen" => array(
				'url'     => $all . '/{partner}/quellen',
				'body'    => array( 'sources' => array( '{source}' ) ),
				'partner' => true,
			),
		);
	}

	/**
	 * The specialist editors of a newsroom; prepare() creates one.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function special_cases(): array {
		$all = '/spezialredakteure';
		$one = $all . '/(?P<id>\d+)';
		return array(
			"GET $all"         => array(
				'url'     => $all,
				'foreign' => 200,
			),
			"GET $all/logiken" => array(
				'url'     => $all . '/logiken',
				'foreign' => 200,
			),
			"POST $all"        => array(
				'url'  => $all,
				'body' => array(
					'newsroom_id' => '{home}',
					'name'        => 'Geheim Wetterredakteur',
					'logic'       => 'weather',
				),
			),
			"GET $one"         => array(
				'url'    => $all . '/{editor}',
				'editor' => true,
			),
			"POST $one"        => array(
				'url'    => $all . '/{editor}',
				'editor' => true,
				'body'   => array( 'name' => 'Geheim Spezialredakteur neu' ),
			),
		);
	}

	/**
	 * Invitations to the newsroom; prepare() creates one.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function invitations(): array {
		$all = '/redaktion/(?P<id>\d+)/einladungen';
		$one = $all . '/(?P<invitation>\d+)';
		$url = '/redaktion/{home}/einladungen';
		return array(
			"GET $all"         => array( 'url' => $url ),
			"POST $all"        => array(
				'url'  => $url,
				'body' => array(
					'email' => 'new@example.org',
					'role'  => 'observer',
				),
			),
			"POST $one/senden" => array( 'url' => "$url/{invitation}/senden" ),
			"DELETE $one"      => array( 'url' => "$url/{invitation}" ),
		);
	}

	/**
	 * Routes of the writing help, for a newsroom and for a presenter.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function writing_cases(): array {
		$cases = array();
		foreach ( array(
			'/redaktion'             => array( '{home}', 'tone' ),
			'/redaktion/mitarbeiter' => array( '{member}', 'speaking' ),
		) as $base => list( $id, $area ) ) {
			$path  = "$base/(?P<id>\d+)/schreibhilfe";
			$url   = "$base/$id/schreibhilfe";
			$cases = $cases + array(
				"GET $path"            => array( 'url' => $url ),
				"POST $path/entwurf"   => array(
					'url'     => "$url/entwurf",
					'body'    => array(
						'area'    => $area,
						'answers' => array(
							'sentences' => 'short',
							'habit'     => 'pauses',
						),
					),
					'writing' => true,
				),
				"POST $path/vorschau"  => array(
					'url'     => "$url/vorschau",
					'body'    => array(),
					'writing' => true,
				),
				"POST $path/hoerprobe" => array(
					'url'     => "$url/hoerprobe",
					'body'    => array( 'text' => 'Die Brücke ist offen.' ),
					'writing' => true,
				),
			);
		}
		return $cases;
	}

	/**
	 * Routes of the assistant for presenters, with a draft that has an overview, a picture and
	 * a finished test video.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function anchor_cases(): array {
		$base   = '/redaktion/anchor';
		$one    = "$base/(?P<draft>[0-9a-f-]{36})";
		$url    = "$base/{draft}";
		$member = '/redaktion/mitarbeiter/(?P<id>\d+)/lora';
		$order  = array(
			'id'       => '99999999-2222-4333-8444-555555555555',
			'kind'     => 'portrait',
			'template' => '{cut}',
			'usd'      => 0.04,
		);
		$cases  = array(
			"GET $base"                               => array( 'url' => "$base?newsroom={home}" ),
			"POST $base"                              => array(
				'url'  => $base,
				'body' => array( 'member_id' => '{member}' ),
			),
			"GET $one"                                => array( 'url' => $url ),
			"POST $one"                               => array(
				'url'  => $url,
				'body' => array( 'fields' => array( 'hair' => 'short dark hair' ) ),
			),
			"DELETE $one"                             => array( 'url' => $url ),
			"POST $one/preis"                         => array(
				'url'  => "$url/preis",
				'body' => $order,
			),
			"POST $one/bilder"                        => array(
				'url'  => "$url/bilder",
				'body' => $order,
			),
			"POST $one/bilder/(?P<job>[0-9a-f-]{36})" => array( 'url' => "$url/bilder/{failed}" ),
			"POST $one/ausschnitt"                    => array(
				'url'  => "$url/ausschnitt",
				'body' => array(
					'order'  => '{overview}',
					'x'      => 0,
					'y'      => 0,
					'width'  => 0.5,
					'height' => 0.5,
				),
			),
			"POST $one/hochladen"                     => array(
				'url'   => "$url/hochladen",
				'body'  => array( 'confirmed' => true ),
				'files' => true,
			),
			"POST $one/lora"                          => array(
				'url'  => "$url/lora",
				'body' => array( 'scale' => 2 ),
				'lora' => true,
			),
			"DELETE $one/lora"                        => array(
				'url'  => "$url/lora",
				'lora' => true,
			),
			"POST $member"                            => array(
				'url'  => '/redaktion/mitarbeiter/{member}/lora',
				'body' => array( 'scale' => 2 ),
				'lora' => true,
			),
			"DELETE $member"                          => array(
				'url'  => '/redaktion/mitarbeiter/{member}/lora',
				'lora' => true,
			),
			"POST $one/hoerprobe"                     => array( 'url' => "$url/hoerprobe" ),
			"POST $one/video"                         => array(
				'url'  => "$url/video",
				'body' => array(
					'id'  => '99999999-2222-4333-8444-555555555555',
					'usd' => 0.5,
				),
			),
			"GET $one/video"                          => array( 'url' => "$url/video" ),
			"POST $one/uebernehmen"                   => array( 'url' => "$url/uebernehmen" ),
		);
		return array_map( static fn( array $spec ): array => $spec + array( 'anchor' => true ), $cases );
	}

	/**
	 * Routes of the wardrobe and of the outfit assistant, with a person that has a picture, a
	 * picture of clothes, an outfit and a failed order.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function wardrobe_cases(): array {
		$base  = '/redaktion/anchor/garderobe/(?P<member>\d+)';
		$url   = '/redaktion/anchor/garderobe/{member}';
		$cases = array(
			"GET $base"                              => array( 'url' => $url ),
			"POST $base/hochladen"                   => array(
				'url'   => "$url/hochladen",
				'body'  => array( 'confirmed' => true ),
				'files' => true,
			),
			"DELETE $base/vorlage/(?P<file>\d+)"     => array( 'url' => "$url/vorlage/{template}" ),
			"POST $base/beschreiben"                 => array(
				'url'  => "$url/beschreiben",
				'body' => array( 'template' => '{template}' ),
			),
			"POST $base/preis"                       => array(
				'url'  => "$url/preis",
				'body' => array(
					'template'    => '{template}',
					'description' => 'a grey suit',
				),
			),
			"POST $base/bild"                        => array(
				'url'  => "$url/bild",
				'body' => array(
					'id'          => '88888888-2222-4333-8444-555555555555',
					'template'    => '{template}',
					'description' => 'a grey suit',
					'usd'         => '{usd}',
				),
			),
			"POST $base/bild/(?P<job>[0-9a-f-]{36})" => array( 'url' => "$url/bild/{job}" ),
			"POST $base/speichern"                   => array(
				'url'  => "$url/speichern",
				'body' => array(
					'name'        => 'Geheim Anzug',
					'description' => 'a grey suit',
					'occasion'    => 'alltag',
				),
			),
			"POST $base/regeln"                      => array(
				'url'  => "$url/regeln",
				'body' => array( 'rules' => 'Geheim rules' ),
			),
			"DELETE $base/eintrag/(?P<entry>[0-9a-f-]{36})" => array( 'url' => "$url/eintrag/{outfit}" ),
		);
		return array_map( static fn( array $spec ): array => $spec + array( 'wardrobe' => true ), $cases );
	}

	/**
	 * A draft in the newsroom "home" with everything the routes need.
	 */
	private function anchor(): void {
		Repository::save_staff(
			array(
				'id'    => $this->ids['member'],
				'voice' => '',
			)
		);
		$this->connect_services();
		$actor              = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id                 = Wizard::start( $actor, array( 'newsroom_id' => $this->ids['home'] ) )['id'];
		$this->ids['draft'] = $id;
		Wizard::save( $actor, $id, array( 'fields' => array( 'name' => 'Geheim Anchor' ) ) );
		foreach ( array( 'overview', 'failed' ) as $name ) {
			$this->ids[ $name ] = wp_generate_uuid4();
			if ( 'failed' === $name ) {
				$this->answers['files/new.png'] = array( 500, '' );
			}
			$this->assertIsArray(
				Wizard::order(
					$actor,
					$id,
					array(
						'id'   => $this->ids[ $name ],
						'kind' => 'overview',
						'usd'  => 0.04,
					)
				)
			);
			for ( $i = 0; $i < 4; $i++ ) {
				ImageMaker::run( $this->ids[ $name ] );
			}
		}
		$this->ids['cut'] = Wizard::cut(
			$actor,
			$id,
			array(
				'order'  => $this->ids['overview'],
				'x'      => 0,
				'y'      => 0,
				'width'  => 0.5,
				'height' => 0.5,
			)
		)['picture'];
		$this->assertIsArray(
			Wizard::film(
				$actor,
				$id,
				array(
					'id'  => wp_generate_uuid4(),
					'usd' => 0.5,
				)
			)
		);
		TestVideo::run( $id );
	}

	/**
	 * A person with a picture and a picture of clothes, an outfit in the wardrobe and an order whose
	 * picture could not be stored; the price of an outfit is noted for the body of a case.
	 */
	private function wardrobe(): void {
		$this->connect_fal();
		ImageMaker::save_limits( '1', '2' );
		$actor = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Repository::save_staff(
			array(
				'id'     => $this->ids['member'],
				'images' => array( (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' ) ),
			)
		);
		$member                = Repository::member( $this->ids['member'] );
		$this->ids['template'] = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $this->ids['template'], OutfitAssistant::TEMPLATE, $this->ids['member'] );
		$outfit = Wardrobe::add(
			$member,
			array(
				'name'        => 'Geheim Anzug',
				'description' => 'a grey suit',
				'occasion'    => 'alltag',
				'shows'       => array(),
				'image'       => 0,
				'source'      => 0,
			)
		);
		$this->assertIsArray( $outfit );
		$this->ids['outfit'] = $outfit['id'];
		$price               = OutfitAssistant::price(
			$member,
			array(
				'template'    => $this->ids['template'],
				'description' => 'a grey suit',
			)
		);
		$this->assertIsArray( $price );
		$this->assertIsFloat( $price['usd'] );
		$this->ids['usd']               = $price['usd'];
		$this->ids['job']               = wp_generate_uuid4();
		$this->answers['files/new.png'] = array( 500, '' );
		$this->assertIsArray(
			OutfitAssistant::order(
				$actor,
				$member,
				array(
					'id'          => $this->ids['job'],
					'template'    => $this->ids['template'],
					'description' => 'a grey suit',
					'usd'         => $price['usd'],
				)
			)
		);
		for ( $i = 0; $i < 4; $i++ ) {
			ImageMaker::run( $this->ids['job'] );
		}
	}

	/**
	 * Routes of the area "fal": for administrators only, whatever the newsroom role.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function fal_cases(): array {
		$id    = '(?P<id>[A-Za-z0-9_-]{1,80})';
		$job   = '/fal/bilder/(?P<job>[0-9a-f-]{36})';
		$order = array(
			'id'     => '99999999-2222-4333-8444-555555555555',
			'prompt' => 'Ein Studio',
			'model'  => 'fal-ai/nano-banana',
			'format' => 'square',
			'usd'    => 0.04,
		);
		$scene = '/sendungen/studios/(?P<id>\d+)/szenen';
		$one   = '/sendungen/studios/{studio}/szenen';
		$view  = array(
			'id'     => '99999999-2222-4333-8444-555555555555',
			'scene'  => 'desk',
			'prompt' => 'Desk',
			'model'  => 'fal-ai/nano-banana',
			'usd'    => 0.04,
		);
		$cases = array(
			'GET /fal'                          => array( '/fal' ),
			'GET /fal/figuren'                  => array( '/fal/figuren' ),
			"GET /fal/figuren/$id"              => array( '/fal/figuren/char-1' ),
			"POST /fal/figuren/$id"             => array(
				'/fal/figuren/char-1',
				array(
					'newsroom_id' => '{home}',
					'name'        => 'Mira',
					'confirmed'   => true,
				),
			),
			'GET /fal/sammlungen'               => array( '/fal/sammlungen' ),
			"GET /fal/sammlungen/$id"           => array( '/fal/sammlungen/col-1' ),
			"POST /fal/sammlungen/$id"          => array(
				'/fal/sammlungen/col-1',
				array(
					'member'    => '{member}',
					'pictures'  => array( array( 'id' => 'as-1' ) ),
					'confirmed' => true,
				),
			),
			'GET /fal/redaktionen/(?P<newsroom>\d+)/figuren' => array( '/fal/redaktionen/{home}/figuren' ),
			'GET /fal/redaktionen/(?P<newsroom>\d+)/sammlung' => array( '/fal/redaktionen/{home}/sammlung' ),
			'POST /fal/studios/(?P<studio>\d+)' => array(
				'/fal/studios/{studio}',
				array(
					'slot'       => 'background',
					'source'     => 'fal.ai',
					'rights'     => 'Eigenes Konto',
					'collection' => 'col-1',
					'picture'    => 'as-1',
					'confirmed'  => true,
				),
			),
			'POST /fal/grenzen'                 => array(
				'/fal/grenzen',
				array(
					'day'   => 1,
					'month' => 2,
				),
			),
			'POST /fal/preis'                   => array( '/fal/preis', $order ),
			'POST /fal/bilder'                  => array( '/fal/bilder', $order ),
			"GET $job"                          => array( '/fal/bilder/11111111-2222-4333-8444-555555555555' ),
			"POST $job"                         => array( '/fal/bilder/11111111-2222-4333-8444-555555555555' ),
		);
		return array_map(
			static fn( array $spec ): array => array(
				'url'  => $spec[0],
				'role' => 'administrator',
			) + ( isset( $spec[1] ) ? array( 'body' => $spec[1] ) : array() ),
			$cases
		) + array(
			// Scenes: for those who manage the studio, without the fal library.
			"POST $scene/preis"                          => array(
				'url'  => "$one/preis",
				'body' => $view,
			),
			"POST $scene/bilder"                         => array(
				'url'  => "$one/bilder",
				'body' => $view,
			),
			"GET $scene/vorhanden"                       => array(
				'url' => "$one/vorhanden?picker=studio",
			),
			"POST $scene/wahl"                           => array(
				'url'  => "$one/wahl",
				'body' => array(
					'scene'  => 'desk',
					'picker' => 'studio',
					'id'     => '{picture}',
					'source' => 'own',
					'rights' => 'own',
				),
			),
			// Entries in the fal library: the same people, the same studio.
			'POST /fal/bibliothek/(?P<studio>\d+)'       => array( 'url' => '/fal/bibliothek/{studio}' ),
			'POST /fal/bibliothek/(?P<studio>\d+)/(?P<entry>[a-z]{1,20})' => array(
				'url'  => '/fal/bibliothek/{studio}/desk',
				'body' => array( 'action' => 'create' ),
			),
			// The same entries, kept by themselves.
			'GET /sendungen/studios/(?P<id>\d+)/ablage'  => array( 'url' => '/sendungen/studios/{studio}/ablage' ),
			'POST /sendungen/studios/(?P<id>\d+)/ablage' => array( 'url' => '/sendungen/studios/{studio}/ablage' ),
			'POST /sendungen/studios/(?P<id>\d+)/ablage/(?P<entry>[a-z]{1,20})' => array(
				'url'  => '/sendungen/studios/{studio}/ablage/desk',
				'body' => array( 'action' => 'new' ),
			),
			"GET $scene/bilder/(?P<job>[0-9a-f-]{36})"   => array( 'url' => "$one/bilder/22222222-2222-4333-8444-555555555555" ),
			"POST $scene/bilder/(?P<job>[0-9a-f-]{36})"  => array( 'url' => "$one/bilder/22222222-2222-4333-8444-555555555555" ),
		) + self::start_pictures();
	}

	/**
	 * Start pictures of the show; prepare() adds the order, whose keys are names of pictures.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function start_pictures(): array {
		$show    = '/startbilder/(?P<id>\d+)';
		$cell    = $show . '/bilder/(?P<cell>\d+(?:\+\d+)*-[a-z]+-(?:landscape|portrait))';
		$episode = '/startbilder/folgen/(?P<id>\d+)';
		$one     = '/startbilder/{show}/bilder/{member}-desk-landscape';
		return array(
			'GET /startbilder'                     => array(
				'url'     => '/startbilder',
				'foreign' => 200, // Says nothing about a newsroom.
			),
			"GET $show"                            => array( 'url' => '/startbilder/{show}' ),
			"POST $show"                           => array(
				'url'  => '/startbilder/{show}',
				'body' => array( 'on' => true ),
			),
			"POST $show/preis"                     => array(
				'url'  => '/startbilder/{show}/preis',
				'body' => array(),
			),
			"POST $show/bilder"                    => array(
				'url'  => '/startbilder/{show}/bilder',
				'body' => array( 'usd' => 0.04 ),
			),
			"POST $cell"                           => array(
				'url'  => $one,
				'body' => array( 'text' => '@person' ),
			),
			"POST $cell/vorschau"                  => array(
				'url'  => "$one/vorschau",
				'body' => array( 'text' => '@person' ),
			),
			"POST $cell/datei"                     => array(
				'url'   => "$one/datei",
				'body'  => array( 'confirmed' => true ),
				'files' => true,
			),
			"POST $cell/wahl"                      => array(
				'url'  => "$one/wahl",
				'body' => array(
					'source'    => 'startbilder',
					'id'        => '{picture}',
					'confirmed' => true,
				),
			),
			"GET $show/vorhanden"                  => array(
				'url' => '/startbilder/{show}/vorhanden?cell={member}-desk-landscape&source=startbilder',
			),
			"GET $show/schaetzung"                 => array(
				'url' => '/startbilder/{show}/schaetzung',
			),
			'POST /startbilder/folgen/(?P<id>\d+)' => array(
				'url'      => '/startbilder/folgen/{episode}',
				'approved' => true,
			),
			"GET $episode"                         => array( 'url' => '/startbilder/folgen/{episode}' ),
			"POST $episode/bilder/(?P<cell>\d+(?:\+\d+)*-[a-z]+-(?:landscape|portrait))" => array(
				'url'  => '/startbilder/folgen/{episode}/bilder/{member}-desk-landscape',
				'body' => array(
					'action' => 'take',
					'image'  => '{picture}',
				),
			),
			"POST $episode/nochmal"                => array( 'url' => '/startbilder/folgen/{episode}/nochmal' ),
		);
	}

	/**
	 * Own videos of the newsroom; prepare() stores one with subtitles.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function own_videos(): array {
		$one     = '/videos/(?P<id>\d+)';
		$version = $one . '/fassungen/(?P<version>\d+)';
		return array(
			'GET /videos'             => array( 'url' => '/videos?newsroom={home}' ),
			'POST /videos'            => array(
				'url'   => '/videos',
				'body'  => array(
					'newsroom' => '{home}',
					'title'    => 'Test',
					'source'   => 'Own',
					'rights'   => 'Own',
				),
				'video' => true,
			),
			"GET $one"                => array( 'url' => '/videos/{video}' ),
			"POST $one"               => array(
				'url'  => '/videos/{video}',
				'body' => array( 'title' => 'New' ),
			),
			"DELETE $one"             => array( 'url' => '/videos/{video}' ),
			"POST $one/fassungen"     => array(
				'url'   => '/videos/{video}/fassungen',
				'video' => true,
			),
			"POST $one/freigabe"      => array(
				'url'  => '/videos/{video}/freigabe',
				'body' => array(
					'decision' => 'approved',
					'seal'     => '{seal}',
				),
			),
			"GET $version/datei"      => array( 'url' => '/videos/{video}/fassungen/1/datei' ),
			"GET $version/untertitel" => array( 'url' => '/videos/{video}/fassungen/1/untertitel' ),
		);
	}

	/**
	 * Pictures of presenter and studio, and an episode that waits for a start picture.
	 *
	 * @param array<string,mixed> $spec Entry of cases().
	 * @return array<string,mixed> The case with what is ordered.
	 */
	private function start( array $spec ): array {
		$this->fal();
		$file = get_temp_dir() . 'anh-start.png';
		imagepng( imagecreatetruecolor( 40, 30 ), $file );
		$image                = (int) self::factory()->attachment->create_upload_object( $file );
		$this->ids['picture'] = $image;
		wp_delete_file( $file );
		$key = $this->ids['member'] . '-desk-landscape';
		if ( isset( $spec['body'] ) ) {
			$spec['body'] += array(
				'cells'  => array( $key ),
				'orders' => array( $key => '33333333-2222-4333-8444-555555555555' ),
			);
		}
		Repository::save_staff(
			array(
				'id'     => $this->ids['member'],
				'images' => array( $image ),
			)
		);
		$scene = array(
			'id'     => $image,
			'source' => 'own',
			'rights' => 'own',
		);
		Studios::save( array( 'scenes' => array( 'desk' => $scene ) ) + Studios::get( $this->ids['studio'] ), $this->ids['studio'] );
		$job = Jobs::enqueue( Queue::JOB, array(), array( 'episode_id' => $this->ids['episode'] ) );
		$GLOBALS['wpdb']->update( Autonewshost\Data\Schema::table( 'jobs' ), array( 'error' => Production::WAITS . ': x' ), array( 'id' => $job ) );
		update_option( 'anh_ep_startbild_' . $this->ids['episode'], array( 'missing' => array( $key ) ) );
		return $spec;
	}

	/**
	 * Own pictures of an episode: switched on, with one picture that waits for a person.
	 *
	 * @param array<string,mixed> $spec Case.
	 * @return array<string,mixed>
	 */
	private function own_pictures( array $spec ): array {
		$key = $this->ids['member'] . '-desk-landscape';
		Settings::save(
			$this->ids['show'],
			array(
				'on'          => true,
				'landscape'   => true,
				'mode'        => Settings::EPISODE,
				'per_episode' => 1.0,
			)
		);
		Wardrobe::add(
			Repository::member( $this->ids['member'] ),
			array(
				'name'   => 'Blaue Jacke',
				'image'  => $this->ids['picture'],
				'source' => 'own photo',
			)
		);
		update_option(
			'anh_ep_startbild_batch_' . $this->ids['episode'],
			array(
				'outfit'   => array(
					'id'    => 'outfit-1',
					'name'  => 'Blaue Jacke',
					'image' => $this->ids['picture'],
					'usd'   => 0.0,
				),
				'keys'     => array(
					$key => array(
						'id'    => '44444444-2222-4333-8444-555555555555',
						'usd'   => 0.04,
						'image' => $this->ids['picture'],
						'state' => 'review',
					),
				),
				'taken'    => array(),
				'usd'      => 0.04,
				'fallback' => '',
				'at'       => time(),
			)
		);
		return $spec;
	}

	/**
	 * A fal account and an order whose picture could not be stored.
	 */
	private function fal(): void {
		$this->connect_fal();
		ImageMaker::save_limits( '1', '2' );
		$this->answers = array( 'new.png' => array( 500, '' ) );
		foreach ( array(
			'11111111-2222-4333-8444-555555555555' => array(),
			'22222222-2222-4333-8444-555555555555' => array( 'studio' => $this->ids['studio'] ),
		) as $id => $context ) {
			$this->assertIsArray(
				ImageMaker::submit(
					$id,
					array(
						'prompt' => 'Ein Studio',
						'model'  => 'fal-ai/nano-banana',
						'format' => 'square',
					),
					1.0,
					0,
					$context
				)
			);
			for ( $i = 0; $i < 4; $i++ ) {
				ImageMaker::run( $id );
			}
		}
	}

	/**
	 * Routes by name.
	 *
	 * @return array<string,array{0:string,1:string,2:string}> Method, path, capability.
	 */
	public static function routes(): array {
		$routes = array();
		foreach ( Module::routes() as $route ) {
			$routes[ $route[0] . ' ' . $route[1] ] = array( $route[0], $route[1], $route[2] );
		}
		return $routes;
	}

	/**
	 * WordPress role with a right.
	 */
	private static function role_with( string $cap ): string {
		foreach ( self::ROLES as $role ) {
			if ( in_array( $cap, Definitions::capabilities( $role ), true ) ) {
				return 'anh_' . $role;
			}
		}
		return 'administrator';
	}

	/**
	 * Sends the request of a case.
	 *
	 * @param array<string,mixed> $spec Entry of cases().
	 */
	private function send( string $method, array $spec ): WP_REST_Response {
		return $this->call( $method, $spec['url'], $spec['body'] ?? ( 'POST' === $method ? array() : null ), ! empty( $spec['video'] ) ? array( 'file' => self::upload() ) : ( empty( $spec['files'] ) ? array() : self::picture() ) );
	}

	/**
	 * A published post of the story in a focus topic, one that waits for a second topic, and a
	 * proposal; on request a check that runs.
	 */
	private function focus( bool $run ): void {
		update_option( Proposals::OPTION, true );
		$post = $this->ids['post'];
		update_post_meta( $post, '_anh_nd_event_id', $this->ids['story'] );
		update_post_meta( $post, Suggest::META, array( get_term( $this->ids['topic'] )->slug ) );
		wp_publish_post( $post );
		$older = self::factory()->post->create();
		update_post_meta( $older, '_anh_nd_event_id', $this->ids['story'] );
		$other = self::factory()->term->create( array( 'taxonomy' => Focus::TAXONOMY ) );
		wp_set_object_terms( $older, array( $other ), Focus::TAXONOMY );
		update_post_meta(
			$this->ids['home'],
			'_anh_focus_proposals',
			array(
				'at'        => time(),
				'proposals' => array(
					array(
						'name'     => 'Geheim Topic',
						'country'  => 'Austria',
						'reason'   => 'Geheim',
						'rules'    => array(),
						'examples' => array(),
					),
				),
			)
		);
		$this->ids['proposal'] = md5( Tags::key( 'Geheim Topic' ) );
		if ( $run ) {
			Reassign::start( get_term( $this->ids['topic'] ), 0, 0, 10, $this->ids['home'] );
		}
	}

	/**
	 * The case of a route, with an approved episode where it needs one.
	 *
	 * @return array<string,mixed>
	 */
	private function prepare( string $method, string $path ): array {
		$case = self::cases()[ "$method $path" ] ?? null;
		$this->assertNotNull( $case, "No case for $method $path." );
		if ( str_starts_with( $path, '/meldungen/schwerpunkte/' ) ) {
			$this->focus( ! empty( $case['run'] ) );
		}
		if ( str_starts_with( $path, '/meldungen/' ) && str_ends_with( $path, '/gegenrecherche' ) ) {
			// Without a connection for the search it only notes that it waits.
			update_post_meta( $this->ids['home'], Autonewshost\Newsdesk\Check\ResearchSettings::META, array( 'enabled' => true ) );
		}
		if ( str_ends_with( $path, '/gegenpositionen' ) ) {
			$case = $this->counter_block( $case );
		}
		if ( str_starts_with( $path, '/fal' ) || str_contains( $path, '/szenen/' ) ) {
			$this->fal();
		}
		if ( str_ends_with( $path, '/ablage' ) ) {
			$this->connect_shelf();
		}
		if ( str_contains( $path, '/stimme' ) ) {
			$this->connect_shelf();
			update_option( Autonewshost\Render\Avatar\Config::OPTION, array( 'driver' => 'fal' ) );
			update_post_meta( $this->ids['member'], '_anh_person_statement', array( 'kind' => 'real' ) );
		}
		if ( str_contains( $path, '/ablage/' ) ) {
			$this->fal();
			$this->studio_library( $this->ids['studio'] );
			$this->connect_shelf();
			update_post_meta( $this->ids['studio'], '_anh_studio_fal_desk', array( 'fal-7' => array( 'state' => 'gone' ) ) );
		}
		if ( str_starts_with( $path, '/fal/bibliothek' ) ) {
			$this->studio_library( $this->ids['studio'] );
		}
		if ( str_contains( $path, '/szenen/vorhanden' ) || str_contains( $path, '/szenen/wahl' ) ) {
			// A picture of the studio to choose from.
			$this->start( array() );
		}
		if ( str_starts_with( $path, '/startbilder/' ) ) {
			$case = $this->start( $case );
		}
		if ( str_starts_with( $path, '/startbilder/folgen/' ) ) {
			$case = $this->own_pictures( $case );
		}
		if ( str_starts_with( $path, '/videos' ) ) {
			$this->ids['video'] = $this->own_video( $this->ids['home'], array( 'subtitles' => self::upload_text( "1\n00:00:00,000 --> 00:00:01,000\nGeheim\n", 'a.srt' ) ) );
			$this->ids['seal']  = Library::seal( Library::get( $this->ids['video'] )['versions'][1] );
		}
		if ( str_contains( $path, '/einladungen' ) ) {
			Grants::delegate( $this->ids['home'], true ); // Without it only administrators invite, see InvitationsTest.
			$this->ids['invitation'] = Store::create( $this->ids['home'], self::factory()->user->create( array( 'role' => 'administrator' ) ), 'geheim@example.org', 'observer', 'Geheim', 'de' );
			Store::renew( $this->ids['invitation'], (int) get_post_field( 'post_author', $this->ids['invitation'] ) );
		}
		if ( ! empty( $case['editor'] ) ) {
			$this->ids['editor'] = $this->special_editor();
		}
		if ( ! empty( $case['partner'] ) ) {
			$this->partner();
		}
		if ( ! empty( $case['anchor'] ) ) {
			$this->anchor();
		}
		if ( ! empty( $case['wardrobe'] ) ) {
			$this->wardrobe();
		}
		if ( ! empty( $case['lora'] ) ) {
			$this->connect_sources();
			$actor = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$this->assertIsArray( Wizard::save_lora( $actor, $this->ids['draft'], self::fields(), null ) );
			$this->assertIsArray( Lora::save_member( $actor, Repository::member( $this->ids['member'] ), self::fields(), null ) );
		}
		if ( ! empty( $case['ai'] ) ) {
			$this->connect_ai();
		}
		if ( ! empty( $case['breaking'] ) ) {
			Template::save( array( 'format' => 'breaking' ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		}
		if ( ! empty( $case['writing'] ) ) {
			Repository::save_staff(
				array(
					'id'    => $this->ids['member'],
					'voice' => '',
				)
			);
			$this->writing_ai();
			$this->install_piper( 'de_DE-thorsten-medium' );
		}
		if ( ! empty( $case['clips'] ) ) {
			$this->clips( $this->ids['episode'] );
		}
		if ( ! empty( $case['approved'] ) ) {
			$GLOBALS['wpdb']->update(
				Autonewshost\Data\Schema::table( 'episodes' ),
				array(
					'status'      => 'approved',
					'approved_at' => time(),
				),
				array( 'id' => $this->ids['episode'] )
			);
		}
		if ( 'failed' === ( $case['video'] ?? '' ) ) {
			$row = Autonewshost\Data\Episodes::get( $this->ids['episode'] );
			Autonewshost\Render\Core\State::reset(
				$this->ids['episode'],
				array(
					'key'    => Autonewshost\Render\Core\State::key( $row['script_hash'], $row['approved_at'] ),
					'status' => Autonewshost\Render\Core\State::FAILED,
				)
			);
		}
		if ( ! empty( $case['clip'] ) ) {
			$this->clip_newsroom();
			if ( 'file' === $case['clip'] ) {
				$this->clip_finished();
			} elseif ( 'releasable' === $case['clip'] ) {
				$this->clip_releasable();
			} elseif ( 'released' === $case['clip'] ) {
				$this->clip_releasable();
				$admin = Autonewshost\Newsroom\Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
				$this->assertTrue( Autonewshost\Clip\Release::release( $admin, $this->ids['home'], 1, $this->ids['video'], array() ) );
			} else {
				$this->clip_written();
			}
		}
		if ( ! empty( $case['newsletter'] ) ) {
			$this->waiting_edition();
		}
		if ( ! empty( $case['failed'] ) ) {
			$this->failed_message();
		}
		return $case;
	}

	/**
	 * A partner of the home newsroom with the source of the fixtures and one of its texts, created once
	 * per test.
	 */
	private function partner(): int {
		if ( empty( $this->ids['partner'] ) ) {
			$this->ids['partner'] = (int) Autonewshost\Partner\Repository::save(
				array(
					'newsroom_id' => $this->ids['home'],
					'name'        => 'Geheim Partner',
					'site'        => 'https://geheim.example.org/',
					'use'         => Autonewshost\Partner\Partner::USE_ACCEPT,
				)
			);
			Autonewshost\Partner\Repository::assign_sources( $this->ids['partner'], array( $this->ids['source'] ) );
			$then                 = time() - HOUR_IN_SECONDS;
			$this->ids['article'] = Autonewshost\Newsdesk\Data\Store::insert_article(
				array(
					'uid'           => 'geheim-partner',
					'source_id'     => $this->ids['source'],
					'publisher'     => 'Geheim Paper',
					'url'           => 'https://geheim.example.org/partner',
					'title'         => self::STATEMENT,
					'rss_text'      => '',
					'text'          => self::STATEMENT . '.',
					'text_origin'   => 'linked_article',
					'image_url'     => '',
					'categories'    => '[]',
					'published_at'  => $then,
					'first_seen_at' => $then,
					'updated_at'    => $then,
					'event_id'      => 0,
				)
			);
		}
		return (int) $this->ids['partner'];
	}

	/**
	 * A specialist editor of the home newsroom, created once per test.
	 */
	private function special_editor(): int {
		if ( empty( $this->ids['editor'] ) ) {
			$this->ids['editor'] = (int) Autonewshost\Special\Repository::create(
				array(
					'newsroom_id' => $this->ids['home'],
					'name'        => 'Geheim Spezialredakteur',
					'logic'       => 'saying',
				)
			);
		}
		return (int) $this->ids['editor'];
	}

	/**
	 * Gives the episode a block with counter positions and switches the search on. Without a
	 * connection for it, the search only notes that it waits.
	 *
	 * @param array<string,mixed> $spec Case.
	 * @return array<string,mixed>
	 */
	private function counter_block( array $spec ): array {
		update_post_meta( $this->ids['home'], Autonewshost\Newsdesk\Check\ResearchSettings::META, array( 'enabled' => true ) );
		$id     = $this->ids['episode'];
		$stored = Autonewshost\Approval\Store::read( $id );
		$script = Autonewshost\Script\Script::from_array( $stored['script'] );
		$event  = $this->ids['story'];
		// The story of the newsdesk as the source of stories knows it.
		add_filter(
			'anh_event_source',
			static fn(): Autonewshost\Source\ArrayEventSource => new Autonewshost\Source\ArrayEventSource( array( new Autonewshost\Source\Event( $event, title: 'Geheim', language: 'de' ) ) ),
			20
		);
		$script = $script->with_segments( array_merge( $script->segments, array( new Autonewshost\Script\Segment( 'story', 'Geheim.', $event, role: 'counter' ) ) ) );
		Autonewshost\Approval\Store::write( $id, array( 'script' => $script->to_array() ) + $stored );
		Autonewshost\Data\Episodes::set_script( $id, $script->hash() );
		$this->ids['hash']        = $script->hash();
		$spec['body']['event_id'] = $event;
		return $spec;
	}

	/**
	 * A newsletter edition of "home" that waits for its release.
	 */
	private function waiting_edition(): void {
		$edition = self::factory()->post->create(
			array(
				'post_type'    => Autonewshost\Newsletter\Editions::POST_TYPE,
				'post_status'  => 'draft',
				'post_parent'  => $this->ids['home'],
				'post_title'   => 'Geheim Edition',
				'post_content' => '<p>Geheim</p>',
			)
		);
		update_post_meta( $edition, Autonewshost\Newsletter\Editions::META_STATE, Autonewshost\Newsletter\Editions::WAITING );
		update_post_meta(
			$edition,
			Autonewshost\Newsletter\Editions::META_DATA,
			array(
				'language' => 'de',
				'events'   => array(),
				'episodes' => array(),
				'slot'     => time(),
			)
		);
		$this->ids['edition'] = $edition;
		$this->ids['version'] = Autonewshost\Newsletter\Editions::data( get_post( $edition ) )['version'];
	}

	public function test_all_routes_are_registered_and_no_case_is_left_over(): void {
		$this->assertSame( array(), array_diff( array_keys( self::cases() ), array_keys( self::routes() ) ) );
		$registered = rest_get_server()->get_routes( 'autonewshost/v1' );
		foreach ( self::routes() as list( $method, $path ) ) {
			$this->assertArrayHasKey( '/autonewshost/v1' . $path, $registered );
			$methods = array_merge( ...array_column( $registered[ '/autonewshost/v1' . $path ], 'methods' ) );
			$this->assertArrayHasKey( $method, $methods );
		}
	}

	/**
	 * The invited person has no account yet; the secret of the link is the proof.
	 */
	public function test_only_these_routes_work_without_a_login(): void {
		$open = array( '/einladung/ansehen', '/einladung/code', '/einladung/annehmen' );
		$this->assertSame( $open, array_keys( Autonewshost\Rest\Einladungen::OPEN ) );
		$this->assertSame( array(), array_filter( self::routes(), static fn( array $route ): bool => ! in_array( $route[2], Autonewshost\Roles\Capabilities::all(), true ) ) );
		wp_set_current_user( 0 );
		foreach ( $open as $url ) {
			$response = $this->call( 'POST', $url, array( 'secret' => '1-' . str_repeat( 'a', 64 ) ) );
			$this->assertSame( 404, $response->get_status(), $url );
			$this->assertSame( 'anh_invitation_unknown', $response->get_data()['code'], $url );
			$this->assertSame( 404, $this->call( 'GET', $url )->get_status(), $url );
		}
	}

	public function tear_down(): void {
		$this->remove_clip_files();
		parent::tear_down();
	}

	/**
	 * @dataProvider routes
	 */
	public function test_allowed( string $method, string $path, string $cap ): void {
		$case = $this->prepare( $method, $path );
		self::login( $case['role'] ?? self::role_with( $cap ), $this->ids['home'], $this->ids['empty'] );
		$response = $this->send( $method, $case );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Jede Route weist ab: ohne das Recht, mit einer Rolle, die nur anderswo gilt, und ohne
	 * Anmeldung. Ein Durchgang je Route statt drei.
	 *
	 * @dataProvider routes
	 */
	public function test_refusals( string $method, string $path, string $cap ): void {
		$case = $this->prepare( $method, $path );

		// Ohne das Recht.
		$low = in_array( $cap, Definitions::capabilities( 'observer' ), true );
		self::login( $low ? 'subscriber' : 'anh_observer', $this->ids['home'], $this->ids['empty'] );
		$response = $this->send( $method, $case );
		$this->assertSame( 403, $response->get_status(), 'Ohne das Recht: ' . $path );
		$this->assertSame( 'anh_forbidden', $response->get_data()['code'], 'Ohne das Recht: ' . $path );

		// Die Rolle zählt nur in dem Newsroom, für den sie gilt.
		$user = self::login( 'subscriber' );
		Assignments::set( $user, $this->ids['general'], array( substr( self::role_with( $cap ), 4 ) ) );
		Assignments::set( $user, $this->ids['home'], $low ? array() : array( 'observer' ) );
		Assignments::set( $user, $this->ids['empty'], $low ? array() : array( 'observer' ) );
		$this->assertTrue( current_user_can( $cap ) || str_starts_with( $path, '/fal' ), 'The right itself exists.' );
		$response = $this->send( $method, $case );
		$this->assertSame( $case['foreign'] ?? 403, $response->get_status(), 'Nur anderswo: ' . $path );

		// Ohne Anmeldung.
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->send( $method, $case )->get_status(), 'Ohne Anmeldung: ' . $path );
	}

	/**
	 * Die Antwort aus einem anderen Newsroom darf nichts aus dem anderen zeigen. Eigener Durchgang,
	 * weil diese Anfrage erlaubt sein kann und dann etwas anlegt.
	 *
	 * @dataProvider routes
	 */
	public function test_from_another_newsroom( string $method, string $path, string $cap ): void {
		$case = $this->prepare( $method, $path );
		self::login( self::role_with( $cap ), $this->ids['general'] );
		$response = $this->send( $method, $case );
		$this->assertSame( $case['foreign'] ?? 403, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertStringNotContainsString( 'Geheim', (string) wp_json_encode( $response->get_data() ) );
	}

	public function test_lists_refuse_the_filter_for_another_newsroom(): void {
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		foreach ( array( '/heute', '/meldungen', '/sendungen', '/sendungen/folgen', '/spezialredakteure', '/redaktion/mitarbeiter', '/redaktion/quellen', '/auswertung/kosten', '/auswertung/folgen', '/auswertung/betrieb', '/auswertung/folgen/csv', '/auswertung/quellen', '/auswertung/quellen/csv', '/auswertung/eilmeldungen', '/auswertung/bestaetigung', '/auswertung/abdeckung', '/auswertung/verteilung', '/auswertung/bewertungen', '/auswertung/bilder', '/auswertung/zuverlaessigkeit', '/partner', '/partner/eingang', '/partner/quellen' ) as $url ) {
			$this->assertSame( 403, $this->call( 'GET', $url . '?newsroom={home}' )->get_status(), $url );
			$this->assertSame( 200, $this->call( 'GET', $url . '?newsroom={general}' )->get_status(), $url );
		}
	}

	public function test_a_person_without_a_newsroom_gets_nothing(): void {
		$user = self::login( 'anh_editor_in_chief' );
		$this->assertSame( array(), Membership::get( $user ) );
		$this->assertSame( 403, $this->call( 'GET', '/sendungen' )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', '/redaktion', array( 'name' => 'Mine' ) )->get_status() );
	}

	public function test_unknown_objects_are_not_found(): void {
		self::login( 'administrator' );
		foreach ( array( '/meldungen/999999', '/meldungen/folgen/999999', '/meldungen/folgen/999999/meldungen', '/meldungen/schwerpunkte/999999', '/sendungen/999999', '/sendungen/zeitplaene/999999', '/sendungen/studios/999999', '/sendungen/studios/999999/szenen', '/sendungen/folgen/999999', '/startbilder/999999', '/redaktion/999999', '/redaktion/mitarbeiter/999999', '/spezialredakteure/999999', '/redaktion/quellen/999999', '/redaktion/quellen/{show}', '/auswertung/quellen/999999' ) as $url ) {
			$this->assertSame( 404, $this->call( 'GET', $url )->get_status(), $url );
		}
	}
}
