/* MP AC Custom Fields – admin repeater */
jQuery( function ( $ ) {
    var data         = window.mpAcAdmin || {};
    var memberships  = data.memberships  || [];
    var i18n         = data.i18n         || {};
    var configs      = data.configs      || [];
    var counter      = configs.length;   // next index

    var $list        = $( '#mp-ac-fields-list' );
    var $empty       = $( '#mp-ac-empty-state' );
    var $submitRow   = $( '#mp-ac-submit-row' );
    var $addBtn      = $( '#mp-ac-add-btn' );

    // -------------------------------------------------------------------------
    // Build membership checkboxes HTML
    // -------------------------------------------------------------------------
    function membershipCheckboxes( idx, selectedIds ) {
        if ( ! memberships.length ) {
            return '<p class="mp-ac-hint">' +
                '<em>Keine MemberPress-Mitgliedschaften gefunden. Stelle sicher, dass MemberPress aktiv ist.</em>' +
                '</p>';
        }
        var html = '<div class="mp-ac-checkbox-grid">';
        memberships.forEach( function ( m ) {
            var checked = ( selectedIds || [] ).indexOf( m.id ) !== -1 ? ' checked' : '';
            html +=
                '<label class="mp-ac-cb-label">' +
                '<input type="checkbox" name="mp_ac[' + idx + '][membership_ids][]" value="' + m.id + '"' + checked + '> ' +
                escHtml( m.name ) + ' <span class="mp-ac-id">#' + m.id + '</span>' +
                '</label>';
        } );
        html += '</div>';
        return html;
    }

    // -------------------------------------------------------------------------
    // Build one field card HTML
    // -------------------------------------------------------------------------
    function buildCard( idx, cfg ) {
        cfg = cfg || {};
        var label    = cfg.label        || '';
        var tag      = cfg.ac_field_tag || '';
        var required = cfg.required     ? ' checked' : '';
        var ids      = cfg.membership_ids || [];

        return (
            '<div class="mp-ac-card" data-idx="' + idx + '">' +

                '<div class="mp-ac-card-header">' +
                    '<span class="mp-ac-card-title">' +
                        ( label ? escHtml( label ) : i18n.fieldN + ' ' + ( idx + 1 ) ) +
                    '</span>' +
                    '<div class="mp-ac-card-actions">' +
                        '<button type="button" class="mp-ac-toggle button-link" aria-expanded="true">' +
                            '<span class="dashicons dashicons-arrow-up-alt2"></span>' +
                        '</button>' +
                        '<button type="button" class="mp-ac-remove button-link mp-ac-remove-btn" title="' + i18n.remove + '">' +
                            '<span class="dashicons dashicons-trash"></span>' +
                        '</button>' +
                    '</div>' +
                '</div>' +

                '<div class="mp-ac-card-body">' +

                    '<div class="mp-ac-row">' +
                        '<label>' + escHtml( i18n.label ) + '</label>' +
                        '<input type="text" name="mp_ac[' + idx + '][label]" value="' + escAttr( label ) + '" ' +
                            'class="regular-text mp-ac-label-input" placeholder="z.B. Errechneter Geburtstermin">' +
                    '</div>' +

                    '<div class="mp-ac-row">' +
                        '<label>' + escHtml( i18n.acTag ) +
                            ' <span class="mp-ac-hint">' + escHtml( i18n.acTagHelp ) + '</span>' +
                        '</label>' +
                        '<input type="text" name="mp_ac[' + idx + '][ac_field_tag]" value="' + escAttr( tag ) + '" ' +
                            'class="regular-text" placeholder="GEBURTSTERMIN" style="text-transform:uppercase">' +
                    '</div>' +

                    '<div class="mp-ac-row">' +
                        '<label>' + escHtml( i18n.memberships ) +
                            ' <span class="mp-ac-hint">' + escHtml( i18n.membHelp ) + '</span>' +
                        '</label>' +
                        membershipCheckboxes( idx, ids ) +
                    '</div>' +

                    '<div class="mp-ac-row mp-ac-row-inline">' +
                        '<label>' +
                            '<input type="checkbox" name="mp_ac[' + idx + '][required]" value="1"' + required + '> ' +
                            escHtml( i18n.required ) +
                        '</label>' +
                    '</div>' +

                '</div>' + // .mp-ac-card-body
            '</div>'     // .mp-ac-card
        );
    }

    // -------------------------------------------------------------------------
    // Render all existing configs on load
    // -------------------------------------------------------------------------
    function init() {
        if ( configs.length ) {
            configs.forEach( function ( cfg, idx ) {
                $list.append( buildCard( idx, cfg ) );
            } );
            $empty.hide();
            $submitRow.show();
        } else {
            $empty.show();
        }
    }

    // -------------------------------------------------------------------------
    // Add new field
    // -------------------------------------------------------------------------
    $addBtn.on( 'click', function () {
        $list.append( buildCard( counter, {} ) );
        counter++;
        $empty.hide();
        $submitRow.show();
        // Scroll to new card
        $list.find( '.mp-ac-card' ).last().get(0).scrollIntoView( { behavior: 'smooth', block: 'start' } );
    } );

    // -------------------------------------------------------------------------
    // Remove a field card
    // -------------------------------------------------------------------------
    $list.on( 'click', '.mp-ac-remove-btn', function () {
        $( this ).closest( '.mp-ac-card' ).remove();
        if ( ! $list.find( '.mp-ac-card' ).length ) {
            $empty.show();
            $submitRow.hide();
        }
        reindex();
    } );

    // -------------------------------------------------------------------------
    // Toggle collapse / expand
    // -------------------------------------------------------------------------
    $list.on( 'click', '.mp-ac-toggle', function () {
        var $btn  = $( this );
        var $card = $btn.closest( '.mp-ac-card' );
        var $body = $card.find( '.mp-ac-card-body' );
        var open  = $btn.attr( 'aria-expanded' ) === 'true';

        $body.slideToggle( 180 );
        $btn.attr( 'aria-expanded', open ? 'false' : 'true' );
        $btn.find( '.dashicons' )
            .toggleClass( 'dashicons-arrow-up-alt2', ! open )
            .toggleClass( 'dashicons-arrow-down-alt2', open );
    } );

    // Update card title live as label is typed
    $list.on( 'input', '.mp-ac-label-input', function () {
        var $card = $( this ).closest( '.mp-ac-card' );
        var idx   = $card.data( 'idx' );
        var val   = $( this ).val().trim();
        $card.find( '.mp-ac-card-title' ).text( val || ( i18n.fieldN + ' ' + ( parseInt( idx ) + 1 ) ) );
    } );

    // -------------------------------------------------------------------------
    // Reindex after removal so form array indices stay sequential
    // -------------------------------------------------------------------------
    function reindex() {
        $list.find( '.mp-ac-card' ).each( function ( newIdx ) {
            var $card = $( this );
            $card.attr( 'data-idx', newIdx );
            $card.find( '[name]' ).each( function () {
                var name = $( this ).attr( 'name' );
                $( this ).attr( 'name', name.replace( /mp_ac\[\d+\]/, 'mp_ac[' + newIdx + ']' ) );
            } );
        } );
        counter = $list.find( '.mp-ac-card' ).length;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------
    function escHtml( str ) {
        return String( str )
            .replace( /&/g, '&amp;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' )
            .replace( /"/g, '&quot;' );
    }
    function escAttr( str ) { return escHtml( str ); }

    init();
} );
