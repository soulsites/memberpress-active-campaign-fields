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
        $opts    = get_option( 'mepr_activecampaign_options', [] );
        $api_url = trim( $opts['api_url'] ?? '' );
        $api_key = trim( $opts['api_key'] ?? '' );

        if ( empty( $api_url ) || empty( $api_key ) ) {
            echo '<div class="notice notice-warning inline" style="margin-bottom:16px;"><p>';
            echo '<strong>' . esc_html__( 'ActiveCampaign-Zugangsdaten nicht gefunden.', 'mp-ac-fields' ) . '</strong> ';
            echo esc_html__( 'Stelle sicher, dass die MemberPress ActiveCampaign Extension installiert und konfiguriert ist.', 'mp-ac-fields' );
            echo '</p></div>';
        } else {
            echo '<div class="notice notice-success inline is-dismissible" style="margin-bottom:16px;"><p>';
            echo esc_html__( 'ActiveCampaign verbunden:', 'mp-ac-fields' ) . ' <code>' . esc_html( $api_url ) . '</code>';
            echo '</p></div>';
        }
    }

    // -------------------------------------------------------------------------
    // Static helpers (used by MP_AC_Field)
    // -------------------------------------------------------------------------

    public static function get_configs(): array {
        return (array) get_option( self::OPTION_KEY, [] );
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
