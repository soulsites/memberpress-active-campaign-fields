<?php
defined( 'ABSPATH' ) || exit;

class MP_AC_Field {

    const NONCE_ACTION = 'mp_ac_checkout';

    /** Tracks which config indices have already been rendered this request. */
    private array $rendered = [];

    public function __construct() {
        /*
         * MemberPress fires 'mepr_before_submit_button' just before the submit
         * button with the MeprProduct as first argument. The MemberPress AC
         * extension uses the same hook — if the AC opt-in checkbox appears in
         * the form, this hook is confirmed working.
         *
         * 'mepr_after_payment_fields' fires after the payment block and also
         * passes the product; kept as a safety fallback.
         */
        add_action( 'mepr_before_submit_button', [ $this, 'render_fields' ], 5, 1 );
        add_action( 'mepr_after_payment_fields',  [ $this, 'render_fields' ], 5, 1 );

        add_action( 'mepr-process-signup', [ $this, 'save_fields' ] );
        add_action( 'mepr-txn-store',      [ $this, 'sync_to_ac' ] );
        add_filter( 'mepr-validate-signup', [ $this, 'validate_fields' ] );
    }

    // -------------------------------------------------------------------------
    // Membership ID resolution
    // -------------------------------------------------------------------------

    /**
     * Resolves the active membership ID from multiple sources, most reliable first.
     *
     * The hook argument is a MeprProduct on MemberPress registration pages.
     * As a fallback, get_queried_object() returns the memberpressproduct post
     * directly, since MemberPress membership registration URLs are the singular
     * permalinks for that post type.
     *
     * @param mixed $arg  Value passed by the action hook.
     */
    private function resolve_membership_id( $arg ): int {
        // 1. Hook argument: MeprProduct or any object with ID
        if ( is_object( $arg ) ) {
            $id = (int) ( $arg->ID ?? $arg->id ?? 0 );
            if ( $id > 0 ) {
                return $id;
            }
        }

        // 2. Numeric value passed directly (some versions pass int)
        if ( is_numeric( $arg ) && (int) $arg > 0 ) {
            return (int) $arg;
        }

        // 3. POST data (during form submission)
        if ( ! empty( $_POST['mepr_product_id'] ) ) {
            return (int) $_POST['mepr_product_id'];
        }

        // 4. GET parameter
        if ( ! empty( $_GET['membership_id'] ) ) {
            return (int) $_GET['membership_id'];
        }

        // 5. Queried object — on a MemberPress registration page the queried
        //    object IS the memberpressproduct post, so this is the most reliable
        //    fallback when the hook argument fails.
        $queried = get_queried_object();
        if ( $queried instanceof WP_Post && get_post_type( $queried->ID ) === 'memberpressproduct' ) {
            return (int) $queried->ID;
        }

        // 6. Global $post (last resort)
        global $post;
        if ( $post instanceof WP_Post && get_post_type( $post->ID ) === 'memberpressproduct' ) {
            return (int) $post->ID;
        }

        return 0;
    }

    private function membership_matches( array $config, int $membership_id ): bool {
        if ( $membership_id === 0 ) {
            return false;
        }
        $ids = array_map( 'intval', (array) ( $config['membership_ids'] ?? [] ) );
        return in_array( $membership_id, $ids, true );
    }

    // -------------------------------------------------------------------------
    // Field key helpers
    // -------------------------------------------------------------------------

    /**
     * Derives a stable form-field key and meta key from the AC merge tag.
     * Using the tag instead of a numeric index means deleting/reordering
     * configs doesn't orphan stored user meta.
     */
    private function field_key( array $config ): string {
        return 'mp_ac_' . strtolower( sanitize_key( $config['ac_field_tag'] ) );
    }

    private function meta_key( array $config ): string {
        return '_mp_ac_' . strtolower( sanitize_key( $config['ac_field_tag'] ) );
    }

    // -------------------------------------------------------------------------
    // Render
    // -------------------------------------------------------------------------

    /**
     * Called by both hooks; renders every matching config once.
     *
     * @param mixed $product  Passed by the MemberPress hook.
     */
    public function render_fields( $product = null ): void {
        $membership_id = $this->resolve_membership_id( $product );
        $configs       = MP_AC_Settings::get_configs();

        if ( empty( $configs ) ) {
            return;
        }

        $nonce_printed = false;

        foreach ( $configs as $i => $config ) {
            if ( isset( $this->rendered[ $i ] ) ) {
                continue; // already rendered by the other hook
            }
            if ( ! $this->membership_matches( $config, $membership_id ) ) {
                continue;
            }

            $this->rendered[ $i ] = true;

            // Single nonce covers all our fields on this form
            if ( ! $nonce_printed ) {
                wp_nonce_field( self::NONCE_ACTION, 'mp_ac_checkout_nonce' );
                $nonce_printed = true;
            }

            $this->render_single( $config );
        }
    }

    private function render_single( array $config ): void {
        $key      = $this->field_key( $config );
        $label    = $config['label'] ?: $config['ac_field_tag'];
        $required = ! empty( $config['required'] );
        $value    = '';

        if ( is_user_logged_in() ) {
            $value = esc_attr( (string) get_user_meta( get_current_user_id(), $this->meta_key( $config ), true ) );
        }
        ?>
        <div class="mp-form-row mp-ac-custom-field" style="margin-bottom:1em;">
            <label for="<?php echo esc_attr( $key ); ?>">
                <?php echo esc_html( $label ); ?>
                <?php if ( $required ) : ?>
                    <span class="mepr-required" aria-hidden="true">*</span>
                <?php else : ?>
                    <span style="font-weight:normal;opacity:.7;">(<?php esc_html_e( 'optional', 'mp-ac-fields' ); ?>)</span>
                <?php endif; ?>
            </label>
            <input
                type="date"
                id="<?php echo esc_attr( $key ); ?>"
                name="<?php echo esc_attr( $key ); ?>"
                value="<?php echo $value; ?>"
                class="mepr-form-input"
                autocomplete="off"
                <?php echo $required ? 'required' : ''; ?>
            />
        </div>
        <?php
    }

    // -------------------------------------------------------------------------
    // Validate
    // -------------------------------------------------------------------------

    public function validate_fields( array $errors ): array {
        $configs = MP_AC_Settings::get_configs();

        foreach ( $configs as $config ) {
            $key   = $this->field_key( $config );
            $value = sanitize_text_field( $_POST[ $key ] ?? '' );

            if ( $value === '' ) {
                if ( ! empty( $config['required'] ) ) {
                    /* translators: %s = field label */
                    $errors[] = sprintf( __( 'Bitte fülle das Feld "%s" aus.', 'mp-ac-fields' ), $config['label'] ?: $config['ac_field_tag'] );
                }
                continue;
            }

            $date = DateTime::createFromFormat( 'Y-m-d', $value );
            if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
                $errors[] = sprintf(
                    /* translators: %s = field label */
                    __( 'Das Feld "%s" enthält kein gültiges Datum (Format: JJJJ-MM-TT).', 'mp-ac-fields' ),
                    $config['label'] ?: $config['ac_field_tag']
                );
            }
        }

        return $errors;
    }

    // -------------------------------------------------------------------------
    // Save
    // -------------------------------------------------------------------------

    /** @param MeprUser $user */
    public function save_fields( MeprUser $user ): void {
        $nonce = $_POST['mp_ac_checkout_nonce'] ?? '';
        if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
            return;
        }

        $configs = MP_AC_Settings::get_configs();

        foreach ( $configs as $config ) {
            $key   = $this->field_key( $config );
            $value = sanitize_text_field( $_POST[ $key ] ?? '' );

            if ( $value === '' ) {
                continue;
            }

            $date = DateTime::createFromFormat( 'Y-m-d', $value );
            if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
                continue;
            }

            update_user_meta( $user->ID, $this->meta_key( $config ), $value );
        }
    }

    // -------------------------------------------------------------------------
    // AC Sync
    // -------------------------------------------------------------------------

    /** @param MeprTransaction $txn */
    public function sync_to_ac( MeprTransaction $txn ): void {
        $membership_id = (int) $txn->product_id;
        $configs       = MP_AC_Settings::get_configs();
        $user          = get_userdata( (int) $txn->user_id );

        if ( ! $user ) {
            return;
        }

        $options = get_option( 'mepr_activecampaign_options', [] );
        $api_url = trailingslashit( $options['api_url'] ?? '' );
        $api_key = $options['api_key'] ?? '';

        if ( empty( $api_url ) || empty( $api_key ) ) {
            error_log( 'MP AC Fields: AC credentials missing.' );
            return;
        }

        foreach ( $configs as $config ) {
            if ( ! $this->membership_matches( $config, $membership_id ) ) {
                continue;
            }

            $value = (string) get_user_meta( (int) $txn->user_id, $this->meta_key( $config ), true );
            if ( $value === '' ) {
                continue;
            }

            $this->push_field_to_ac( $api_url, $api_key, $user->user_email, $config['ac_field_tag'], $value );
        }
    }

    private function push_field_to_ac( string $api_url, string $api_key, string $email, string $tag, string $value ): void {
        $contact_id = $this->get_ac_contact_id( $api_url, $api_key, $email );
        if ( ! $contact_id ) {
            error_log( "MP AC Fields: Contact not found for {$email}." );
            return;
        }

        $field_id = $this->get_ac_field_id( $api_url, $api_key, $tag );
        if ( ! $field_id ) {
            error_log( "MP AC Fields: Field \"{$tag}\" not found in AC." );
            return;
        }

        $response = wp_remote_post(
            $api_url . 'api/3/fieldValues',
            [
                'headers' => [
                    'Api-Token'    => $api_key,
                    'Content-Type' => 'application/json',
                ],
                'body'    => wp_json_encode( [
                    'fieldValue' => [
                        'contact' => $contact_id,
                        'field'   => $field_id,
                        'value'   => $value,
                    ],
                ] ),
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            error_log( 'MP AC Fields: API error: ' . $response->get_error_message() );
        }
    }

    private function get_ac_contact_id( string $api_url, string $api_key, string $email ): ?int {
        $response = wp_remote_get(
            $api_url . 'api/3/contacts?' . http_build_query( [ 'email' => $email ] ),
            [
                'headers' => [ 'Api-Token' => $api_key ],
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return isset( $data['contacts'][0]['id'] ) ? (int) $data['contacts'][0]['id'] : null;
    }

    private function get_ac_field_id( string $api_url, string $api_key, string $tag ): ?int {
        $cache_key = 'mp_ac_fid_' . sanitize_key( strtolower( $tag ) );
        $cached    = get_transient( $cache_key );

        if ( $cached !== false ) {
            return (int) $cached;
        }

        $response = wp_remote_get(
            $api_url . 'api/3/fields',
            [
                'headers' => [ 'Api-Token' => $api_key ],
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        foreach ( $data['fields'] ?? [] as $field ) {
            if ( strtoupper( $field['perstag'] ?? '' ) === strtoupper( $tag ) ) {
                set_transient( $cache_key, $field['id'], DAY_IN_SECONDS );
                return (int) $field['id'];
            }
        }

        return null;
    }
}
