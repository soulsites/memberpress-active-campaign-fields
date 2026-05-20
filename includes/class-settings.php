<?php
defined( 'ABSPATH' ) || exit;

class MP_AC_Due_Date_Settings {

    const OPTION_KEY = 'mp_ac_due_date_options';

    public function __construct() {
        add_action( 'admin_menu',    [ $this, 'add_menu_page' ] );
        add_action( 'admin_init',    [ $this, 'register_settings' ] );
        add_action( 'admin_notices', [ $this, 'maybe_show_notice' ] );
    }

    // -------------------------------------------------------------------------
    // Menu
    // -------------------------------------------------------------------------

    public function add_menu_page(): void {
        add_submenu_page(
            'memberpress',
            __( 'Due Date Field', 'mp-ac-due-date' ),
            __( 'Due Date Field', 'mp-ac-due-date' ),
            'manage_options',
            'mp-ac-due-date',
            [ $this, 'render_page' ]
        );
    }

    // -------------------------------------------------------------------------
    // Settings API
    // -------------------------------------------------------------------------

    public function register_settings(): void {
        register_setting(
            'mp_ac_due_date_group',
            self::OPTION_KEY,
            [ $this, 'sanitize_options' ]
        );

        add_settings_section(
            'mp_ac_due_date_main',
            '',
            '__return_false',
            'mp-ac-due-date'
        );

        add_settings_field(
            'membership_ids',
            __( 'Membership IDs', 'mp-ac-due-date' ),
            [ $this, 'field_membership_ids' ],
            'mp-ac-due-date',
            'mp_ac_due_date_main'
        );

        add_settings_field(
            'ac_field_tag',
            __( 'AC Custom Field Merge Tag', 'mp-ac-due-date' ),
            [ $this, 'field_ac_field_tag' ],
            'mp-ac-due-date',
            'mp_ac_due_date_main'
        );

        add_settings_field(
            'field_label',
            __( 'Field Label', 'mp-ac-due-date' ),
            [ $this, 'field_label' ],
            'mp-ac-due-date',
            'mp_ac_due_date_main'
        );

        add_settings_field(
            'field_required',
            __( 'Required', 'mp-ac-due-date' ),
            [ $this, 'field_required' ],
            'mp-ac-due-date',
            'mp_ac_due_date_main'
        );
    }

    public function sanitize_options( array $input ): array {
        $out = [];

        // Membership IDs: strip everything except digits and commas
        $raw = preg_replace( '/[^\d,\s]/', '', $input['membership_ids'] ?? '' );
        $ids = array_filter( array_map( 'intval', explode( ',', $raw ) ) );
        $out['membership_ids'] = implode( ', ', array_unique( $ids ) );

        $out['ac_field_tag']  = strtoupper( sanitize_text_field( $input['ac_field_tag'] ?? '' ) );
        $out['field_label']   = sanitize_text_field( $input['field_label'] ?? __( 'Errechneter Geburtstermin', 'mp-ac-due-date' ) );
        $out['field_required'] = ! empty( $input['field_required'] ) ? '1' : '0';

        return $out;
    }

    // -------------------------------------------------------------------------
    // Field renderers
    // -------------------------------------------------------------------------

    private function get_option( string $key, string $default = '' ): string {
        $opts = get_option( self::OPTION_KEY, [] );
        return (string) ( $opts[ $key ] ?? $default );
    }

    public function field_membership_ids(): void {
        $value = $this->get_option( 'membership_ids' );
        echo '<input type="text" name="' . esc_attr( self::OPTION_KEY ) . '[membership_ids]"
              id="mp_ac_membership_ids" value="' . esc_attr( $value ) . '"
              class="regular-text" placeholder="39500, 39501" />';
        echo '<p class="description">' . esc_html__( 'Comma-separated list of Membership IDs where the field should appear.', 'mp-ac-due-date' ) . '</p>';
    }

    public function field_ac_field_tag(): void {
        $value = $this->get_option( 'ac_field_tag', 'GEBURTSTERMIN' );
        echo '<input type="text" name="' . esc_attr( self::OPTION_KEY ) . '[ac_field_tag]"
              id="mp_ac_field_tag" value="' . esc_attr( $value ) . '"
              class="regular-text" placeholder="GEBURTSTERMIN" />';
        echo '<p class="description">' . esc_html__( 'The merge tag from ActiveCampaign (without % signs). Example: GEBURTSTERMIN', 'mp-ac-due-date' ) . '</p>';
    }

    public function field_label(): void {
        $value = $this->get_option( 'field_label', __( 'Errechneter Geburtstermin', 'mp-ac-due-date' ) );
        echo '<input type="text" name="' . esc_attr( self::OPTION_KEY ) . '[field_label]"
              id="mp_ac_field_label" value="' . esc_attr( $value ) . '"
              class="regular-text" />';
        echo '<p class="description">' . esc_html__( 'Label shown next to the date field on the checkout form.', 'mp-ac-due-date' ) . '</p>';
    }

    public function field_required(): void {
        $checked = checked( '1', $this->get_option( 'field_required', '0' ), false );
        echo '<label><input type="checkbox" name="' . esc_attr( self::OPTION_KEY ) . '[field_required]"
              id="mp_ac_field_required" value="1" ' . $checked . ' /> ';
        echo esc_html__( 'Make this field mandatory', 'mp-ac-due-date' ) . '</label>';
    }

    // -------------------------------------------------------------------------
    // Page render
    // -------------------------------------------------------------------------

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'MP AC Due Date Field', 'mp-ac-due-date' ); ?></h1>

            <?php $this->render_ac_status(); ?>

            <form method="post" action="options.php">
                <?php
                settings_fields( 'mp_ac_due_date_group' );
                do_settings_sections( 'mp-ac-due-date' );
                ?>

                <table class="form-table" role="presentation">
                    <?php do_settings_fields( 'mp-ac-due-date', 'mp_ac_due_date_main' ); ?>
                </table>

                <?php submit_button(); ?>
            </form>

            <?php $this->render_debug_section(); ?>
        </div>
        <?php
    }

    private function render_ac_status(): void {
        $options = get_option( 'mepr_activecampaign_options', [] );
        $api_url = trim( $options['api_url'] ?? '' );
        $api_key = trim( $options['api_key'] ?? '' );

        if ( empty( $api_url ) || empty( $api_key ) ) {
            echo '<div class="notice notice-warning"><p>';
            echo '<strong>' . esc_html__( 'ActiveCampaign credentials not found.', 'mp-ac-due-date' ) . '</strong> ';
            echo esc_html__( 'Make sure the MemberPress ActiveCampaign extension is installed and configured.', 'mp-ac-due-date' );
            echo '</p></div>';
        } else {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo esc_html__( 'ActiveCampaign credentials found.', 'mp-ac-due-date' ) . ' API URL: <code>' . esc_html( $api_url ) . '</code>';
            echo '</p></div>';
        }
    }

    private function render_debug_section(): void {
        $opts = get_option( self::OPTION_KEY, [] );
        ?>
        <hr />
        <h2><?php esc_html_e( 'Current Configuration', 'mp-ac-due-date' ); ?></h2>
        <table class="widefat striped" style="max-width:600px">
            <tbody>
                <tr>
                    <th><?php esc_html_e( 'Membership IDs', 'mp-ac-due-date' ); ?></th>
                    <td><code><?php echo esc_html( $opts['membership_ids'] ?? '—' ); ?></code></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'AC Merge Tag', 'mp-ac-due-date' ); ?></th>
                    <td><code><?php echo esc_html( $opts['ac_field_tag'] ?? '—' ); ?></code></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Field Label', 'mp-ac-due-date' ); ?></th>
                    <td><?php echo esc_html( $opts['field_label'] ?? '—' ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Required', 'mp-ac-due-date' ); ?></th>
                    <td><?php echo ( ( $opts['field_required'] ?? '0' ) === '1' ) ? esc_html__( 'Yes', 'mp-ac-due-date' ) : esc_html__( 'No', 'mp-ac-due-date' ); ?></td>
                </tr>
            </tbody>
        </table>
        <?php
    }

    public function maybe_show_notice(): void {
        $opts = get_option( self::OPTION_KEY, [] );
        if ( empty( $opts['membership_ids'] ) || empty( $opts['ac_field_tag'] ) ) {
            $screen = get_current_screen();
            // Only show on MemberPress pages
            if ( $screen && strpos( $screen->id, 'memberpress' ) !== false ) {
                echo '<div class="notice notice-info"><p>';
                printf(
                    /* translators: %s = link to settings page */
                    wp_kses( __( 'MP AC Due Date Field is active but not fully configured. <a href="%s">Open settings</a>.', 'mp-ac-due-date' ), [ 'a' => [ 'href' => [] ] ] ),
                    esc_url( admin_url( 'admin.php?page=mp-ac-due-date' ) )
                );
                echo '</p></div>';
            }
        }
    }

    // -------------------------------------------------------------------------
    // Static helpers used by the field class
    // -------------------------------------------------------------------------

    public static function get_membership_ids(): array {
        $opts = get_option( self::OPTION_KEY, [] );
        $raw  = $opts['membership_ids'] ?? '';
        if ( $raw === '' ) {
            return [];
        }
        return array_filter( array_map( 'intval', explode( ',', $raw ) ) );
    }

    public static function get_ac_field_tag(): string {
        $opts = get_option( self::OPTION_KEY, [] );
        return (string) ( $opts['ac_field_tag'] ?? '' );
    }

    public static function get_field_label(): string {
        $opts = get_option( self::OPTION_KEY, [] );
        return (string) ( $opts['field_label'] ?? __( 'Errechneter Geburtstermin', 'mp-ac-due-date' ) );
    }

    public static function is_required(): bool {
        $opts = get_option( self::OPTION_KEY, [] );
        return ( $opts['field_required'] ?? '0' ) === '1';
    }
}
