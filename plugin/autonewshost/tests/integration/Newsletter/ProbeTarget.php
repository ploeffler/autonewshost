<?php
/**
 * A newsletter plugin for the tests.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsletter\Handover\Outcome;
use Autonewshost\Newsletter\Handover\Target;

/**
 * Newsletter plugin that only records what it was given.
 */
final class ProbeTarget implements Target {

	/**
	 * How often hand() was called.
	 */
	public int $calls = 0;

	/**
	 * The list the edition went to.
	 */
	public string $list = '';

	/**
	 * Whether the edition should be sent.
	 */
	public bool $send = false;

	/**
	 * The finished edition.
	 */
	public string $html = '';

	/**
	 * Constructor.
	 *
	 * @param bool   $ok        Whether it takes the edition.
	 * @param bool   $installed Whether its plugin is active.
	 * @param string $id        Key of the target.
	 */
	public function __construct( private bool $ok, private bool $installed, private string $id ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Newsletter of the probe';
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed(): bool {
		return $this->installed;
	}

	/**
	 * {@inheritDoc}
	 */
	public function lists(): array {
		return $this->installed ? array(
			array(
				'id'   => '7',
				'name' => 'List 7',
			),
		) : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function hand( array $edition, string $list_id, bool $send ): Outcome {
		++$this->calls;
		$this->list = $list_id;
		$this->send = $send;
		$this->html = $edition['html'];
		return $this->ok ? Outcome::ok( 'remote-' . $this->calls ) : Outcome::failed( 'Das Plugin ist nicht aktiv.' );
	}
}
