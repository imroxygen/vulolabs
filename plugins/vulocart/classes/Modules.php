<?php
/**
 * Modules class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Module loader: finds, activates and boots the plugin's modules.
 *
 * A module is a folder under `modules/` that contains a `Module.php`. vulocart-pro and third-party plugins add their
 * own `modules/` folder through the `vulocart_module_sources` filter. Modules are never instantiated directly; this
 * class creates the active ones.
 *
 * A module is a whole package (`Module.php` plus `Rest.php`, `Install.php`, `src/` and so on), which is why modules
 * use folder scanning rather than a plain class-name filter like the smaller extension points.
 *
 * @class       Modules class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Modules {

    /**
     * Every discovered module, keyed by its kebab-case id (or
     * `{namespace}_{id}` if two sources both register the same id).
     *
     * @var array
     */
    private $modules = array();

    /**
     * Currently active module ids, once loaded.
     *
     * @var array
     */
    private $active_modules = array();

    /**
     * Whether load_active_modules() has already run this request.
     *
     * @var bool
     */
    private static $module_activated = false;

    /**
     * Instantiated active module objects, keyed the same as $modules.
     *
     * @var array
     */
    private $container = array();

    /**
     * Parts of the store that used to be modules and now live in `classes/` (VuloCart::init_classes() boots them).
     * They are always on, so is_active() answers true for them; code that still asks keeps working.
     */
    const CORE_MODULE_IDS = array( 'cart', 'order', 'customer', 'address', 'payment', 'confirmation', 'review', 'downloads' );

    /**
     * Old module id => new one, after a folder was renamed. load_active_modules() rewrites the stored list once; other
     * plugins add their own through `vulocart_renamed_module_ids`.
     */
    const RENAMED_MODULE_IDS = array( 'coupons' => 'marketing' );

    /**
     * Modules constructor.
     */
    public function __construct() {}

    /**
     * Converts a PascalCase folder name into a kebab-case module id.
     *
     * @param string $string_param e.g. 'ComplianceReports'.
     * @return string e.g. 'compliance-reports'.
     */
    private function camel_to_kebab( string $string_param ): string {
        return strtolower(
            preg_replace(
                '/(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/',
                '-',
                $string_param
            )
        );
    }

    /**
     * Scans every registered module source directory for a `{Folder}/Module.php`
     * and indexes what it finds - this never instantiates anything, see
     * load_active_modules() for that.
     *
     * @return array
     */
    public function get_all_modules(): array {
        if ( ! empty( $this->modules ) ) {
            return $this->modules;
        }

        $sources = apply_filters(
            'vulocart_module_sources',
            array(
                array(
                    'path'      => trailingslashit( VuloCart()->plugin_path . 'modules' ),
                    'namespace' => 'VuloCart',
                ),
            )
        );

        foreach ( $sources as $source ) {
            $base_path = $source['path'];
            $namespace = $source['namespace'];

            if ( ! is_dir( $base_path ) ) {
                continue;
            }

            $folders = scandir( $base_path );

            foreach ( $folders as $folder ) {
                if ( in_array( $folder, array( '.', '..' ), true ) ) {
                    continue;
                }

                $module_file = $base_path . $folder . '/Module.php';

                if ( ! is_dir( $base_path . $folder ) || ! file_exists( $module_file ) ) {
                    continue;
                }

                $module_id = $this->camel_to_kebab( $folder );

                $key = array_key_exists( $module_id, $this->modules )
                    ? $namespace . '_' . $module_id
                    : $module_id;

                $this->modules[ $key ] = array(
                    'id'           => $module_id,
                    'module_file'  => $module_file,
                    'module_class' => "{$namespace}\\{$folder}\\Module",
                );
            }
        }

        return $this->modules;
    }

    /**
     * Returns currently active module ids.
     *
     * @return array Active module ids - from the in-request cache once
     *               load_active_modules() has run, otherwise straight from
     *               the stored option.
     */
    public function get_active_modules() {
        if ( $this->active_modules ) {
            return $this->active_modules;
        }

        return get_option( Utill::ACTIVE_MODULES_DB_KEY, array() );
    }

    /**
     * Instantiates every active, available module: the boot step. Active module ids that no longer resolve to a real,
     * available module (a renamed folder, a deactivated Pro plugin) are dropped from the stored list.
     *
     * @return void
     */
    public function load_active_modules() {
        if ( self::$module_activated ) {
            return;
        }

        $active_modules = $this->get_active_modules();

        // A card stands for its module plus any companions another plugin adds (`vulocart_module_companions`): keep
        // them on together, so a store that switched the card on before the companion existed gets the whole feature.
        $with_companions = array();

        $companion_map = $this->get_companion_map();
        $renamed       = (array) apply_filters( 'vulocart_renamed_module_ids', self::RENAMED_MODULE_IDS );

        foreach ( $active_modules as $module_id ) {
            $module_id       = $renamed[ $module_id ] ?? $module_id;
            $with_companions = array_merge( $with_companions, array( $module_id ), (array) ( $companion_map[ $module_id ] ?? array() ) );
        }

        $with_companions = array_values( array_unique( $with_companions ) );

        if ( $with_companions !== $active_modules ) {
            $active_modules       = $with_companions;
            $this->active_modules = $with_companions;
            update_option( Utill::ACTIVE_MODULES_DB_KEY, $with_companions );
        }

        $all_modules    = $this->get_all_modules();

        $validated_active = array();

        foreach ( $active_modules as $module_id ) {
            $resolved = false;

            foreach ( $all_modules as $key => $module ) {
                if ( empty( $module['id'] ) || $module['id'] !== $module_id ) {
                    continue;
                }

                if ( ! $this->is_module_available( $module ) ) {
                    continue;
                }

                // Already running this request (activate_modules() loads again): a second instance would hook in twice.
                if ( isset( $this->container[ $key ] ) ) {
                    $resolved = true;
                    continue;
                }

                require_once $module['module_file'];

                try {
                    $class                   = $module['module_class'];
                    $this->container[ $key ] = new $class();
                } catch ( \Throwable $e ) {
                    VuloCart()->logger->log_advanced( $e );

                    continue;
                }

                do_action( "vulocart_activated_module_{$module_id}", $this->container[ $key ] );

                $resolved = true;
            }

            if ( $resolved ) {
                $validated_active[] = $module_id;
            }
        }

        if ( $validated_active !== $active_modules ) {
            update_option( Utill::ACTIVE_MODULES_DB_KEY, $validated_active );
            $this->active_modules = $validated_active;
        }

        self::$module_activated = true;
    }

    /**
     * Checks whether a discovered module is still usable.
     *
     * A module can define a static `is_compatible()` method; when it returns false the module is not available (for
     * example a module that needs another one).
     *
     * @param array $module One get_all_modules() entry.
     * @return bool False if the module's file vanished, or its own static
     */
    private function is_module_available( $module ) {
        if ( ! file_exists( $module['module_file'] ) ) {
            return false;
        }

        require_once $module['module_file'];

        $class = $module['module_class'];

        if ( class_exists( $class ) && method_exists( $class, 'is_compatible' ) ) {
            if ( ! $class::is_compatible() ) {
                return false;
            }
        }

        return true;
    }

    /**
     * The companions map: card module => the modules that switch on and off with it. A single Modules-screen card
     * stands for the whole group (a module plus the modules another plugin adds to extend it), so toggling the card
     * toggles all of them. An id that is not available is simply dropped by the loader.
     *
     * Free modules have no companions of their own; a plugin adds its own through `vulocart_module_companions`.
     *
     * @return array<string, string[]>
     */
    public function get_companion_map(): array {
        return (array) apply_filters( 'vulocart_module_companions', array() );
    }

    /**
     * Modules that switch on and off together with another one, as a whole group.
     *
     * Asking for a companion returns the whole group, so activating it turns on the
     * card that owns it rather than one module of the group.
     *
     * @param string $module_id The module the merchant toggled.
     * @return string[] That module plus its companions (or its card and all of that card's companions).
     */
    public function with_companions( string $module_id ): array {
        $map = $this->get_companion_map();

        foreach ( $map as $card => $companions ) {
            if ( in_array( $module_id, (array) $companions, true ) ) {
                $module_id = $card;
                break;
            }
        }

        return array_values( array_unique( array_merge( array( $module_id ), (array) ( $map[ $module_id ] ?? array() ) ) ) );
    }

    /**
     * Adds module ids to the active list and loads them immediately.
     *
     * @param array $modules Module ids to add to the active list.
     * @return array The full, updated active-module id list.
     */
    public function activate_modules( $modules ) {
        $active_modules       = $this->get_active_modules();
        $this->active_modules = array_unique( array_merge( $active_modules, $modules ) );

        update_option( Utill::ACTIVE_MODULES_DB_KEY, $this->active_modules );

        self::$module_activated = false;

        $this->load_active_modules();

        return $this->active_modules;
    }

    /**
     * Removes module ids from the active list.
     *
     * @param array $modules Module ids to remove from the active list.
     * @return array The full, updated active-module id list.
     */
    public function deactivate_modules( array $modules ): array {
        $this->active_modules = array_values(
            array_diff( $this->get_active_modules(), $modules )
        );

        update_option( Utill::ACTIVE_MODULES_DB_KEY, $this->active_modules );

        add_action(
            'shutdown',
            function () use ( $modules ) {
                foreach ( $modules as $module_id ) {
                    if ( isset( $this->container[ $module_id ] ) ) {
                        do_action( "vulocart_deactivated_module_{$module_id}", $this->container[ $module_id ] );
                    }
                }
            }
        );

        return $this->active_modules;
    }

    /**
     * Checks whether a module id is currently active.
     *
     * @param string $module_id A module's id.
     * @return bool
     */
    public function is_active( $module_id ) {
        return in_array( $module_id, self::CORE_MODULE_IDS, true ) || in_array( $module_id, $this->get_active_modules(), true );
    }
}
