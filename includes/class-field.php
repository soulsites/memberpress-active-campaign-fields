<?php
defined( 'ABSPATH' ) || exit;

class MP_AC_Due_Date_Field {

    const FIELD_KEY    = 'mp_due_date';
    const META_KEY     = '_mp_due_date';
    const NONCE_ACTION = 'mp_due_date_nonce';

    public function __construct() {
        /*
         * MemberPress passes the MeprProduct object as the first argument to
         * both hooks. Accepting it directly is more reliable than inferring
         * the membership ID from the global $post or $_POST.
         *
         * mepr_before_submit_button  → fires just before the checkout button
         * mepr_after_payment_fields  → fires after the payment block (fallback)
         *
         * We use priority 10 and deduplicate rendering via a flag so the field
         * never appears twice when both hooks fire on the same page.
         */
        add_action( 'mepr_before_submit_button', [ $this, 'render_field' ], 10, 1 );
        add_action( 'mepr_after_payment_fields',  [ $this, 'render_field' ], 10, 1 );

        // Save after signup
        add_action( 'mepr-process-signup', [ $this, 'save_field' ] );

        // Sync to AC after transaction is stored
        add_action( 'mepr-txn-store', [ $this, 'sync_to_ac' ] );

        // Validation (respects the "required" setting)
        add_filter( 'mepr-validate-signup', [ $this, 'validate_field' ] );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function get_configured_ids(): array {
        return MP_AC_Due_Date_Settings::get_membership_ids();
    }

    private function is_relevant_membership( int $id ): bool {
        $ids = $this->get_configured_ids();
        if ( empty( $ids ) ) {
            return false;
        }
        return in_array( $id, $ids, true );
    }

    /**
     * Resolve a membership ID from multiple sources, most reliable first.
     *
     * @param mixed $product_arg  Value passed by the hook (MeprProduct or null).
     */
    private function resolve_membership_id( $product_arg ): int {
        // 1. Hook argument (most reliable during render)
        if ( $product_arg instanceof MeprProduct && ! empty( $product_arg->ID ) ) {
            return (int) $product_arg->ID;
        }

        // 2. POST data (during form submission / AJAX)
        if ( ! empty( $_POST['mepr_product_id'] ) ) {
            return (int) $_POST['mepr_product_id'];
        }

        // 3. Query string (MemberPress appends ?membership_id= on some flows)
        if ( ! empty( $_GET['membership_id'] ) ) {
            return (int) $_GET['membership_id'];
        }

        // 4. Global $post (registration page with a single membership assigned)
        global $post;
        if ( $post && class_exists( 'MeprProduct' ) ) {
            $product = new MeprProduct( $post->ID );
            if ( $product instanceof MeprProduct && ! empty( $product->ID ) ) {
                return (int) $product->ID;
            }
        }

        return 0;
    }

    // -------------------------------------------------------------------------
    // Render
    // -------------------------------------------------------------------------

    /** Guard flag so the field is not printed twice when both hooks fire. */
    private bool $rendered = false;

    /**
     * @param MeprProduct|null $product  Passed by the hook.
     */
    public function render_field( $product = null ): void {
        if ( $this->rendered ) {
            return;
        }

        $membership_id = $this->resolve_membership_id( $product );

        if ( ! $this->is_relevant_membership( $membership_id ) ) {
            return;
        }

        $this->rendered = true;

        $value    = '';
        $required = MP_AC_Due_Date_Settings::is_required();
        $label    = MP_AC_Due_Date_Settings::get_field_label();

        if ( is_user_logged_in() ) {
            $value = esc_attr( (string) get_user_meta( get_current_user_id(), self::META_KEY, true ) );
        }

        wp_nonce_field( self::NONCE_ACTION, self::FIELD_KEY . '_nonce' );
        ?>
        <div class="mp-field-row mp-due-date-field" style="margin-bottom:1em;">
            <label for="<?php echo esc_attr( self::FIELD_KEY ); ?>">
                <?php echo esc_html( $label ); ?>
                <?php if ( $required ) : ?>
                    <span class="mepr-required" aria-hidden="true">*</span>
                <?php else : ?>
                    <span class="mp-field-optional">(<?php esc_html_e( 'optional', 'mp-ac-due-date' ); ?>)</span>
                <?php endif; ?>
            </label>
            <input
                type="date"
                id="<?php echo esc_attr( self::FIELD_KEY ); ?>"
                name="<?php echo esc_attr( self::FIELD_KEY ); ?>"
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

    public function validate_field( array $errors ): array {
        $value    = sanitize_text_field( $_POST[ self::FIELD_KEY ] ?? '' );
        $required = MP_AC_Due_Date_Settings::is_required();

        if ( $value === '' ) {
            if ( $required ) {
                $errors[] = __( 'Bitte gib den Geburtstermin ein.', 'mp-ac-due-date' );
            }
            return $errors;
        }

        $date = DateTime::createFromFormat( 'Y-m-d', $value );
        if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
            $errors[] = __( 'Bitte gib den Geburtstermin in einem gültigen Format ein (JJJJ-MM-TT).', 'mp-ac-due-date' );
        }

        return $errors;
    }

    // -------------------------------------------------------------------------
    // Save
    // -------------------------------------------------------------------------

    /**
     * @param MeprUser $user
     */
    public function save_field( MeprUser $user ): void {
        $nonce = $_POST[ self::FIELD_KEY . '_nonce' ] ?? '';
        if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
            return;
        }

        $value = sanitize_text_field( $_POST[ self::FIELD_KEY ] ?? '' );
        if ( $value === '' ) {
            return;
        }

        // Basic format check before persisting
        $date = DateTime::createFromFormat( 'Y-m-d', $value );
        if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
            return;
        }

        update_user_meta( $user->ID, self::META_KEY, $value );
    }

    // -------------------------------------------------------------------------
    // AC Sync
    // -------------------------------------------------------------------------

    /**
     * @param MeprTransaction $txn
     */
    public function sync_to_ac( MeprTransaction $txn ): void {
        if ( ! $this->is_relevant_membership( (int) $txn->product_id ) ) {
            return;
        }

        $value = get_user_meta( (int) $txn->user_id, self::META_KEY, true );
        if ( empty( $value ) ) {
            return;
        }

        $user = get_userdata( (int) $txn->user_id );
        if ( ! $user ) {
            return;
        }

        $this->push_to_ac( $user->user_email, (string) $value );
    }

    private function push_to_ac( string $email, string $due_date ): void {
        $options = get_option( 'mepr_activecampaign_options', [] );
        $api_url = trailingslashit( $options['api_url'] ?? '' );
        $api_key = $options['api_key'] ?? '';

        if ( empty( $api_url ) || empty( $api_key ) ) {
            error_log( 'MP AC Due Date: AC API credentials missing.' );
            return;
        }

        $contact_id = $this->get_ac_contact_id( $api_url, $api_key, $email );
        if ( ! $contact_id ) {
            error_log( "MP AC Due Date: Contact not found for {$email}." );
            return;
        }

        $tag      = MP_AC_Due_Date_Settings::get_ac_field_tag();
        $field_id = $this->get_ac_field_id( $api_url, $api_key, $tag );
        if ( ! $field_id ) {
            error_log( "MP AC Due Date: AC custom field \"{$tag}\" not found." );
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
                        'value'   => $due_date,
                    ],
                ] ),
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            error_log( 'MP AC Due Date: API error: ' . $response->get_error_message() );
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
        $cache_key = 'mp_ac_field_id_' . sanitize_key( $tag );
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
