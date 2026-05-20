<?php
defined( 'ABSPATH' ) || exit;

class MP_AC_Settings {

    const OPTION_KEY = 'mp_ac_field_configs';

    public function __construct() {
        add_action( 'admin_menu',             [ $this, 'add_menu' ] );
        add_action( 'admin_init',             [ $this, 'handle_save' ] );
        add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue_assets' ] );
    }

    // -------------------------------------------------------------------------
    // Menu
    // -------------------------------------------------------------------------

    public function add_menu(): void {
        add_submenu_page(
            'memberpress',
            __( 'AC Custom Fields', 'mp-ac-fields' ),
            __( 'AC Custom Fields', 'mp-ac-fields' ),
            'manage_options',
            'mp-ac-fields',
            [ $this, 'render_page' ]
        );
    }

    // -------------------------------------------------------------------------
    // Save
    // -------------------------------------------------------------------------

    public function handle_save(): void {
        if ( empty( $_POST['mp_ac_save'] ) ) {
            return;
        }
        if ( ! check_admin_referer( 'mp_ac_save_configs', '_mp_ac_nonce' ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Save manually entered AC credentials (optional override)
        $creds = [
            'api_url' => esc_url_raw( trim( $_POST['mp_ac_api_url'] ?? '' ) ),
            'api_key' => sanitize_text_field( trim( $_POST['mp_ac_api_key'] ?? '' ) ),
        ];
        update_option( 'mp_ac_credentials', $creds );

        // Save field configs
        $configs = [];
        foreach ( (array) ( $_POST['mp_ac'] ?? [] ) as $item ) {
            $ids = array_values( array_filter( array_map( 'intval', (array) ( $item['membership_ids'] ?? [] ) ) ) );
            $tag = strtoupper( sanitize_text_field( $item['ac_field_tag'] ?? '' ) );
            if ( empty( $ids ) || empty( $tag ) ) {
                continue;
            }
            $configs[] = [
                'label'          => sanitize_text_field( $item['label'] ?? '' ),
                'ac_field_tag'   => $tag,
                'membership_ids' => $ids,
                'required'       => ! empty( $item['required'] ),
            ];
        }

        update_option( self::OPTION_KEY, $configs );
        wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=mp-ac-fields' ) ) );
        exit;
    }

    // -------------------------------------------------------------------------
    // Assets
    // -------------------------------------------------------------------------

    public function enqueue_assets( string $hook ): void {
        if ( strpos( $hook, 'mp-ac-fields' ) === false ) {
            return;
        }

        wp_enqueue_style(
            'mp-ac-admin',
            MP_AC_URL . 'assets/admin.css',
            [],
            MP_AC_VERSION
        );

        wp_enqueue_script(
            'mp-ac-admin',
            MP_AC_URL . 'assets/admin.js',
            [ 'jquery' ],
            MP_AC_VERSION,
            true
        );

        wp_localize_script( 'mp-ac-admin', 'mpAcAdmin', [
            'memberships' => self::get_memberships(),
            'configs'     => self::get_configs(),
            'i18n'        => [
                'addField'     => __( 'Feld anlegen', 'mp-ac-fields' ),
                'remove'       => __( 'Entfernen', 'mp-ac-fields' ),
                'label'        => __( 'Bezeichnung (Label)', 'mp-ac-fields' ),
                'acTag'        => __( 'AC Merge Tag', 'mp-ac-fields' ),
                'memberships'  => __( 'Mitgliedschaften', 'mp-ac-fields' ),
                'required'     => __( 'Pflichtfeld', 'mp-ac-fields' ),
                'noFields'     => __( 'Noch keine Felder konfiguriert.', 'mp-ac-fields' ),
                'fieldN'       => __( 'Feld', 'mp-ac-fields' ),
                'acTagHelp'    => __( 'Merge Tag aus ActiveCampaign ohne %-Zeichen, z.B. GEBURTSTERMIN', 'mp-ac-fields' ),
                'membHelp'     => __( 'Bei welchen Mitgliedschaften soll dieses Feld erscheinen?', 'mp-ac-fields' ),
            ],
        ] );
    }

    // -------------------------------------------------------------------------
    // Page render
    // -------------------------------------------------------------------------

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap" id="mp-ac-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'MP AC Custom Fields', 'mp-ac-fields' ); ?></h1>
            <hr class="wp-header-end">

            <?php if ( ! empty( $_GET['saved'] ) ) : ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e( 'Einstellungen gespeichert.', 'mp-ac-fields' ); ?></p>
            </div>
            <?php endif; ?>

            <?php $this->render_ac_status(); ?>

            <form method="post" id="mp-ac-form" action="<?php echo esc_url( admin_url( 'admin.php?page=mp-ac-fields' ) ); ?>">
                <?php wp_nonce_field( 'mp_ac_save_configs', '_mp_ac_nonce' ); ?>
                <input type="hidden" name="mp_ac_save" value="1">

                <?php $this->render_credential_fields(); ?>

                <h2 style="font-size:14px;margin-bottom:12px;"><?php esc_html_e( 'Checkout-Felder', 'mp-ac-fields' ); ?></h2>

                <div id="mp-ac-fields-list">
                    <!-- rendered by admin.js -->
                </div>

                <div id="mp-ac-empty-state">
                    <p class="mp-ac-empty-msg"><?php esc_html_e( 'Noch keine Felder konfiguriert.', 'mp-ac-fields' ); ?></p>
                </div>

                <p>
                    <button type="button" id="mp-ac-add-btn" class="button button-secondary">
                        <span class="dashicons dashicons-plus-alt2" style="vertical-align:middle;margin-right:4px;margin-top:3px;"></span>
                        <?php esc_html_e( 'Feld anlegen', 'mp-ac-fields' ); ?>
                    </button>
                </p>

                <p class="submit" id="mp-ac-submit-row" style="display:none;">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Speichern', 'mp-ac-fields' ); ?></button>
                </p>
            </form>
        </div>
        <?php
    }

    private function render_ac_status(): void {
        [ $api_url, $api_key, $source ] = self::get_ac_credentials();

        if ( $api_url && $api_key ) {
            echo '<div class="notice notice-success inline is-dismissible" style="margin-bottom:16px;"><p>';
            echo '<strong>' . esc_html__( 'ActiveCampaign verbunden', 'mp-ac-fields' ) . '</strong> ';
            echo '&mdash; <code>' . esc_html( $api_url ) . '</code> ';
            echo '<span style="color:#666;font-size:12px;">(' . esc_html( $source ) . ')</span>';
            echo '</p></div>';
        } else {
            echo '<div class="notice notice-warning inline" style="margin-bottom:16px;"><p>';
            echo '<strong>' . esc_html__( 'Keine ActiveCampaign-Zugangsdaten gefunden.', 'mp-ac-fields' ) . '</strong> ';
            echo esc_html__( 'Trage API-URL und API-Key unten manuell ein.', 'mp-ac-fields' );
            echo '</p></div>';
        }
    }

    /**
     * Renders the AC credential fields section in the settings form.
     */
    private function render_credential_fields(): void {
        [ $api_url, $api_key, $source ] = self::get_ac_credentials();
        $manual = get_option( 'mp_ac_credentials', [] );
        ?>
        <div class="mp-ac-section" style="margin-bottom:24px;">
            <h2 style="font-size:14px;margin-bottom:2px;"><?php esc_html_e( 'ActiveCampaign API-Zugangsdaten', 'mp-ac-fields' ); ?></h2>
            <p class="description" style="margin-bottom:12px;">
                <?php esc_html_e( 'Werden automatisch aus der installierten MemberPress AC Extension gelesen. Nur ausfüllen, wenn die automatische Erkennung fehlschlägt.', 'mp-ac-fields' ); ?>
            </p>

            <table class="form-table" style="margin-top:0;">
                <tr>
                    <th scope="row"><label for="mp_ac_api_url"><?php esc_html_e( 'API URL', 'mp-ac-fields' ); ?></label></th>
                    <td>
                        <input type="url" id="mp_ac_api_url" name="mp_ac_api_url"
                            value="<?php echo esc_attr( $manual['api_url'] ?? '' ); ?>"
                            placeholder="<?php echo esc_attr( $api_url ?: 'https://youraccountname.api-us1.com' ); ?>"
                            class="regular-text">
                        <?php if ( $api_url && empty( $manual['api_url'] ) ) : ?>
                            <p class="description">
                                <?php printf(
                                    /* translators: %s = source plugin name */
                                    esc_html__( 'Automatisch erkannt: %s', 'mp-ac-fields' ),
                                    '<code>' . esc_html( $api_url ) . '</code> (' . esc_html( $source ) . ')'
                                ); ?>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mp_ac_api_key"><?php esc_html_e( 'API Key', 'mp-ac-fields' ); ?></label></th>
                    <td>
                        <input type="password" id="mp_ac_api_key" name="mp_ac_api_key"
                            value="<?php echo esc_attr( $manual['api_key'] ?? '' ); ?>"
                            placeholder="<?php echo ( $api_key && empty( $manual['api_key'] ) ) ? esc_attr__( '(automatisch erkannt – leer lassen)', 'mp-ac-fields' ) : ''; ?>"
                            class="regular-text" autocomplete="off">
                        <?php if ( $api_key && empty( $manual['api_key'] ) ) : ?>
                            <p class="description"><?php esc_html_e( 'Automatisch erkannt – leer lassen um den erkannten Key zu verwenden.', 'mp-ac-fields' ); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>
        <hr style="margin-bottom:24px;">
        <?php
    }

    // -------------------------------------------------------------------------
    // Static helpers (used by MP_AC_Field)
    // -------------------------------------------------------------------------

    public static function get_configs(): array {
        return (array) get_option( self::OPTION_KEY, [] );
    }

    /**
     * Returns [api_url, api_key, source_label] from the best available source.
     *
     * Priority:
     *  1. Manually entered credentials in our own settings
     *  2. Standard MemberPress ActiveCampaign Extension (mepr_activecampaign_options)
     *  3. MemberPress ActiveCampaign Tag Extension – tries several known option keys
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function get_ac_credentials(): array {
        // 1. Manual override stored in our own settings
        $manual = get_option( 'mp_ac_credentials', [] );
        if ( ! empty( $manual['api_url'] ) && ! empty( $manual['api_key'] ) ) {
            return [
                trailingslashit( $manual['api_url'] ),
                $manual['api_key'],
                __( 'Manuell eingetragen', 'mp-ac-fields' ),
            ];
        }

        // 2. Known option keys from MemberPress AC extensions (standard + tag variants)
        $candidates = [
            'mepr_activecampaign_options'      => 'MemberPress AC Extension',
            'mepr_activecampaign_tag_options'  => 'MemberPress AC Tag Extension',
            'mepr_ac_tag_options'              => 'MemberPress AC Tag Extension',
            'mepr_activecampaign_tags_options' => 'MemberPress AC Tag Extension',
        ];

        foreach ( $candidates as $option_key => $label ) {
            $opts    = get_option( $option_key, [] );
            $api_url = trim( $opts['api_url'] ?? '' );
            $api_key = trim( $opts['api_key'] ?? '' );
            if ( $api_url && $api_key ) {
                return [ trailingslashit( $api_url ), $api_key, $label ];
            }
        }

        // 3. Scan all options whose key contains 'activecampaign' for api_url + api_key
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options}
             WHERE option_name LIKE '%activecampaign%'
             LIMIT 20"
        );
        foreach ( $rows as $row ) {
            $val = maybe_unserialize( $row->option_value );
            if ( ! is_array( $val ) ) {
                continue;
            }
            $api_url = trim( $val['api_url'] ?? '' );
            $api_key = trim( $val['api_key'] ?? '' );
            if ( $api_url && $api_key ) {
                return [ trailingslashit( $api_url ), $api_key, $row->option_name ];
            }
        }

        return [ '', '', '' ];
    }

    public static function get_memberships(): array {
        $query = new WP_Query( [
            'post_type'      => 'memberpressproduct',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ] );

        $list = [];
        foreach ( $query->posts as $post ) {
            $list[] = [
                'id'   => (int) $post->ID,
                'name' => $post->post_title,
            ];
        }
        return $list;
    }
}
