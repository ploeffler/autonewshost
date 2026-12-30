<?php
/**
 * An episode with clips for tests of the REST routes.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Jobs;
use Autonewshost\Render\Avatar\Clip;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;

/**
 * Three clips: finished, failed, not yet ordered. Nothing is ordered here.
 */
trait ClipsState {

	/** @return int Job. */
	private function clips( int $episode_id, float $limit = 5.0 ): int {
		Config::save(
			true,
			'fal',
			'clips-secret-key',
			$limit,
			0.0,
			false,
			array(
				'model'        => FalDriver::HEYGEN,
				'prices'       => array( FalDriver::HEYGEN => 3.0 ),
				'usd_per_1000' => 0.1,
				'voices'       => array( 71 => 'Calm_Woman' ),
			)
		);
		$job = Jobs::enqueue(
			Queue::JOB,
			array( 'episode_id' => $episode_id ),
			array(
				'episode_id'   => $episode_id,
				'available_at' => time() + 900,
			)
		);
		State::reset(
			$episode_id,
			array(
				'key'    => 'x',
				'status' => State::RUNNING,
				'job_id' => $job,
			)
		);
		$pieces = array();
		foreach ( array( Pieces::DONE, Pieces::FAILED, Pieces::OPEN ) as $i => $state ) {
			$pieces[] = array(
				'state'     => $state,
				'length'    => 6.4,
				'paid'      => Pieces::OPEN === $state ? 0 : 350000,
				'error'     => Pieces::FAILED === $state ? 'fal.ai: out of memory' : '',
				'failed_at' => Pieces::FAILED === $state ? time() : 0,
			) + Pieces::piece(
				array(
					'block'    => $i,
					'type'     => array( 'intro', 'story', 'outro' )[ $i ],
					'event_id' => 1 === $i ? 1 : 0,
					'person'   => 71,
					'name'     => 'Ada',
					'pictures' => array(),
				),
				array(
					'step'    => array( Clip::FILMING, Clip::FILMING, Clip::SPOKEN )[ $i ],
					'seconds' => 6.4,
				) + Clip::create(
					array(
						'sentences'  => array( 'Satz Nummer ' . $i . '.' ),
						'language'   => 'de',
						'model'      => FalDriver::HEYGEN,
						'picture'    => '',
						'presenter'  => 'Ada',
						'voice'      => '',
						'paid_voice' => 'Calm_Woman',
						'title'      => 'Kurz',
						'overlay'    => 'KI',
						'local'      => false,
					)
				)
			);
		}
		Production::store(
			array(
				'once'       => 'x',
				'remote'     => $episode_id . ':abc',
				'driver'     => 'fal',
				'show_id'    => 0,
				'job_id'     => $job,
				'refused'    => '',
				'disclosure' => array(),
				'title'      => 'Kurz',
				'several'    => false,
				'folder'     => Folder::name(),
				'estimated'  => true,
				'checked'    => true,
				'pieces'     => $pieces,
			)
		);
		return $job;
	}
}
