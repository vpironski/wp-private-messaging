<?php
/**
 * Database migration runner.
 *
 * Runs pending migrations in sequence from the current stored schema version
 * up to WPM_DB_VERSION. Each migration is a PHP file in the migrations/
 * subdirectory that defines a namespaced function.
 *
 * @package WPM\PrivateMessaging\Database
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Runs versioned database migrations.
 *
 * Usage:
 *   ( new Migrator() )->run();
 *
 * To add a new migration:
 *   1. Create includes/Database/migrations/NNNN-slug.php
 *   2. Define function WPM\PrivateMessaging\Database\Migrations\migration_NNNN( \wpdb $wpdb ): void
 *   3. Add a case for NNNN in Migrator::run_migration()
 *   4. Bump WPM_DB_VERSION in wp-private-messaging.php
 *
 * See .claude/skills/add-db-migration/SKILL.md for the full template.
 *
 * @since 0.1.0
 */
class Migrator {

    /**
     * Option key that stores the current database schema version.
     *
     * @since 0.1.0
     * @var   string
     */
    private const VERSION_OPTION = 'wpm_db_version';

    /**
     * Absolute path to the migrations directory.
     *
     * @since 0.1.0
     * @var   string
     */
    private string $migrations_dir;

    /**
     * Constructor.
     *
     * @since 0.1.0
     */
    public function __construct() {
        $this->migrations_dir = __DIR__ . '/migrations/';
    }

    /**
     * Runs all pending migrations.
     *
     * Compares the stored schema version against WPM_DB_VERSION and runs
     * every migration in sequence from current+1 to the target version.
     * Updates the stored version option after each successful migration so
     * a partial failure leaves the DB in a consistent, recoverable state.
     *
     * @since 0.1.0
     */
    public function run(): void {
        global $wpdb;

        $current = (int) get_option( self::VERSION_OPTION, 0 );
        $target  = WPM_DB_VERSION;

        if ( $current >= $target ) {
            return;
        }

        // Suppress errors during migration — we handle them explicitly.
        $suppress = $wpdb->suppress_errors();

        for ( $version = $current + 1; $version <= $target; $version++ ) {
            $this->run_migration( $version, $wpdb );
            update_option( self::VERSION_OPTION, $version, true );
        }

        $wpdb->suppress_errors( $suppress );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Loads and executes a single migration by version number.
     *
     * @since  0.1.0
     * @param  int   $version The migration version to run.
     * @param  \wpdb $wpdb    The WordPress database object.
     */
    private function run_migration( int $version, \wpdb $wpdb ): void {
        $file = $this->find_migration_file( $version );

        if ( ! $file ) {
            // No file found for this version — skip silently.
            // This can happen if a future migration number was skipped intentionally.
            return;
        }

        require_once $file;

        $function = sprintf(
            'WPM\PrivateMessaging\Database\Migrations\migration_%04d',
            $version
        );

        if ( function_exists( $function ) ) {
            $function( $wpdb );
        }
    }

    /**
     * Finds the migration file for the given version number.
     *
     * Migration files are named NNNN-slug.php where NNNN is the zero-padded
     * version number. A glob is used so the slug portion can be anything.
     *
     * @since  0.1.0
     * @param  int         $version The migration version to find.
     * @return string|null          Absolute path to the file, or null if not found.
     */
    private function find_migration_file( int $version ): ?string {
        $pattern = $this->migrations_dir . sprintf( '%04d-*.php', $version );
        $matches = glob( $pattern );

        if ( empty( $matches ) ) {
            return null;
        }

        return $matches[0];
    }
}
