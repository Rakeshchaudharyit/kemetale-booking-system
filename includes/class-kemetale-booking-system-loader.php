<?php
/**
 * Registers plugin hooks.
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WPINC')) {
	exit;
}

/**
 * Central hook loader.
 */
class Kemetale_Booking_System_Loader {

	/**
	 * Registered actions.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected $actions;

	/**
	 * Registered filters.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected $filters;

	/**
	 * Sets up loader storage.
	 */
	public function __construct() {
		$this->actions = array();
		$this->filters = array();
	}

	/**
	 * Adds an action to the collection.
	 *
	 * @param string $hook Hook name.
	 * @param object $component Target object.
	 * @param string $callback Target method.
	 * @param int    $priority Hook priority.
	 * @param int    $accepted_args Accepted args count.
	 *
	 * @return void
	 */
	public function add_action($hook, $component, $callback, $priority = 10, $accepted_args = 1) {
		$this->actions = $this->add($this->actions, $hook, $component, $callback, $priority, $accepted_args);
	}

	/**
	 * Adds a filter to the collection.
	 *
	 * @param string $hook Hook name.
	 * @param object $component Target object.
	 * @param string $callback Target method.
	 * @param int    $priority Hook priority.
	 * @param int    $accepted_args Accepted args count.
	 *
	 * @return void
	 */
	public function add_filter($hook, $component, $callback, $priority = 10, $accepted_args = 1) {
		$this->filters = $this->add($this->filters, $hook, $component, $callback, $priority, $accepted_args);
	}

	/**
	 * Registers all stored hooks with WordPress.
	 *
	 * @return void
	 */
	public function run() {
		foreach ($this->filters as $hook) {
			add_filter($hook['hook'], array($hook['component'], $hook['callback']), $hook['priority'], $hook['accepted_args']);
		}

		foreach ($this->actions as $hook) {
			add_action($hook['hook'], array($hook['component'], $hook['callback']), $hook['priority'], $hook['accepted_args']);
		}
	}

	/**
	 * Appends hook data to a hook collection.
	 *
	 * @param array<int, array<string, mixed>> $hooks Existing hooks.
	 * @param string                           $hook Hook name.
	 * @param object                           $component Target object.
	 * @param string                           $callback Target method.
	 * @param int                              $priority Hook priority.
	 * @param int                              $accepted_args Accepted args count.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function add($hooks, $hook, $component, $callback, $priority, $accepted_args) {
		$hooks[] = array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);

		return $hooks;
	}
}
