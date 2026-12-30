<?php
/**
 * MigratorInterface class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for a single "import forms from another plugin" migrator, registered in
 * `MigrationManager::MIGRATOR_CLASSES`.
 */
interface MigratorInterface {

	/**
	 * Stable id, e.g. 'wpforms'.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable source plugin name, e.g. 'WPForms'.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Every form this migrator can read from the source plugin right now, without writing
	 * anything - the "12 forms found" list the migration screen shows before Migrate is clicked.
	 *
	 * @return array<int, array{source_id: int|string, title: string, status: string, field_count: int, already_migrated: bool}>
	 */
	public function list_available(): array;

	/**
	 * Imports the given source forms into VuloForm's own form table.
	 *
	 * @param array<int, int|string> $source_ids Which source forms to migrate; empty migrates every form `list_available()` returns.
	 * @param bool                   $overwrite  When false (default), a source form already migrated before (per the stored mapping) is left alone rather than re-imported.
	 * @return array{migrated: int, skipped: int, errors: string[], posts_updated?: int, references_updated?: int} The last two, when present, count website content updated by the shortcode rewrite pass.
	 */
	public function migrate( array $source_ids = array(), bool $overwrite = false ): array;

	/**
	 * Points the site's embeds of every form migrated from this source (shortcodes, blocks, widgets,
	 * Elementor) at the VuloForm forms. `migrate()` already does this; it is run again before the
	 * source plugin is deactivated, to catch embeds added since.
	 *
	 * @return array{posts_updated: int, references_updated: int}
	 */
	public function update_embeds(): array;

	/**
	 * Candidate plugin basenames (`folder/file.php`, as `get_plugins()` keys them) for the source
	 * plugin, so the migration screen can offer to deactivate it once nothing is left to migrate.
	 * More than one when the plugin ships under different folder names (e.g. a lite vs. paid build).
	 *
	 * @return string[]
	 */
	public function plugin_files(): array;
}
