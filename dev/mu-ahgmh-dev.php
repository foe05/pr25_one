<?php
/**
 * Plugin Name: AHGMH Dev (mu-plugin)
 * Description: Nur Dev-Instanz pr25-dev. Faengt wp_mail ab (es verlaesst keine Mail die Instanz) und schreibt jede
 *              Mail in wp-content/ahgmh-dev-mail.log.
 */
add_filter(
	'pre_wp_mail',
	static function ( $return, $atts ) {
		$to   = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		$line = gmdate( 'c' ) . ' to=' . $to . ' subject=' . str_replace( array( "\r", "\n" ), ' ', (string) $atts['subject'] ) . "\n";
		@file_put_contents( WP_CONTENT_DIR . '/ahgmh-dev-mail.log', $line, FILE_APPEND ); // phpcs:ignore
		return true;
	},
	10,
	2
);

/**
 * Nur fuer bin/http-check.sh: liefert fuer den eingeloggten Administrator einen Nonce zu einer Aktion
 * (die Oberflaeche rendert z. B. 'ahgmh_url_export' nirgends). GET /wp-admin/admin-ajax.php?action=ahgmh_dev_nonce&for=<aktion>
 */
add_action(
	'wp_ajax_ahgmh_dev_nonce',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || empty( $_GET['for'] ) ) { // phpcs:ignore
			wp_die( 'forbidden', '', array( 'response' => 403 ) );
		}
		echo wp_create_nonce( sanitize_key( wp_unslash( $_GET['for'] ) ) ); // phpcs:ignore
		wp_die();
	}
);
