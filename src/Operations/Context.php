<?php
/**
 * What an operation knows about who asked for it.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Connection;

/**
 * Also collects what the operation leaves behind: warnings and the way back.
 */
final class Context {

	/**
	 * Warnings with a stable code.
	 *
	 * @var array[]
	 */
	public array $issues = array();

	/** How to undo the change. Empty if there is no way back. */
	public array $undo = array();

	/**
	 * Creates the context.
	 *
	 * @param Connection|null $connection Connection of the AI, or null for a person.
	 * @param bool            $dry_run    Whether nothing must be saved.
	 */
	public function __construct(
		public readonly ?Connection $connection = null,
		public readonly bool $dry_run = false,
	) {}

	/**
	 * Whether the content comes from an AI and has to be filtered even if the user could write anything.
	 */
	public function strict(): bool {
		return null !== $this->connection;
	}
}
