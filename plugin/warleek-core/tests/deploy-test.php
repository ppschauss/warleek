<?php
// Standalone-Test ohne WordPress: php tests/deploy-test.php
define( 'ABSPATH', __DIR__ );
define( 'WARLEEK_CORE_VERSION', '9.9.9' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

/*
 * Der Reiz an diesem Modul ist nicht die Logik, sondern was passiert, wenn man
 * sie falsch aufruft: Ein Endpunkt, der fremden Code auf die Live-Seite holt,
 * darf bei einem falschen Schluessel nicht „fast" richtig antworten. Deshalb
 * pruefen die Faelle unten vor allem die Absagen.
 */
$GLOBALS['wl_opt'] = array();

function get_option( $k, $d = false ) { return $GLOBALS['wl_opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['wl_opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['wl_opt'][ $k ] ); return true; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
// Muss bei jedem Aufruf etwas anderes liefern. Ein Stub mit festem Rueckgabewert
// haette den Test „alter Schluessel gilt nicht mehr" gruen gemeldet, obwohl er
// in Wahrheit zweimal denselben Schluessel verglichen hat.
$GLOBALS['wl_pw'] = 0;
function wp_generate_password( $l = 12 ) {
	return substr( sha1( 'warleek' . ++$GLOBALS['wl_pw'] ) . sha1( 'salz' . $GLOBALS['wl_pw'] ), 0, $l );
}
function wp_hash_password( $p ) { return 'HASH:' . sha1( (string) $p ); }
function wp_check_password( $p, $h ) { return hash_equals( (string) $h, 'HASH:' . sha1( (string) $p ) ); }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $v ) { return $v; }
function current_user_can() { return false; }
function register_rest_route() {}
function rest_url( $p ) { return 'https://example.test/wp-json/' . $p; }

// Schrittliste des Installers, nur so weit, wie deploy.php sie braucht.
$GLOBALS['wl_gelaufen'] = array();
function warleek_install_steps() {
	$mach = function ( $name ) {
		return function ( $force = false ) use ( $name ) {
			$GLOBALS['wl_gelaufen'][] = array( $name, $force );
			return array( 'ok' => true, 'msg' => $name . ' erledigt' );
		};
	};
	$out = array();
	foreach ( array( 'plugins', 'media', 'pages', 'guides', 'retire', 'items', 'partners', 'autoren', 'nav', 'blog', 'patchnotes', 'translate' ) as $s ) {
		$out[ $s ] = array( 'label' => $s, 'callback' => $mach( $s ) );
	}
	return $out;
}

require __DIR__ . '/../inc/deploy.php';

$fehler = 0;
function pruefe( $bedingung, $was ) {
	global $fehler;
	if ( $bedingung ) { return; }
	echo "FEHLER: $was\n";
	$fehler++;
}

/* --- Schluessel ------------------------------------------------------------ */

pruefe( ! warleek_deploy_aktiv(), 'ohne Schluessel ist die Fernausloesung aus' );
pruefe( ! warleek_deploy_schluessel_passt( '' ), 'leerer Schluessel wird abgelehnt' );
pruefe( ! warleek_deploy_schluessel_passt( 'irgendwas' ), 'ohne hinterlegten Schluessel passt nichts' );

$klar = warleek_deploy_schluessel_neu();
pruefe( warleek_deploy_aktiv(), 'nach dem Erzeugen ist sie an' );
pruefe( warleek_deploy_schluessel_passt( $klar ), 'der erzeugte Schluessel passt' );
pruefe( ! warleek_deploy_schluessel_passt( $klar . 'x' ), 'ein angehaengtes Zeichen passt nicht' );
pruefe( ! warleek_deploy_schluessel_passt( substr( $klar, 0, -1 ) ), 'ein fehlendes Zeichen passt nicht' );
pruefe( ! warleek_deploy_schluessel_passt( strtoupper( $klar ) ), 'Grossschreibung passt nicht' );
pruefe( false === strpos( (string) get_option( WARLEEK_DEPLOY_OPTION ), $klar ),
	'der Klartext steht nicht in der Datenbank' );

$zweiter = warleek_deploy_schluessel_neu();
pruefe( ! warleek_deploy_schluessel_passt( $klar ), 'der alte Schluessel gilt nach dem Neuerzeugen nicht mehr' );
pruefe( warleek_deploy_schluessel_passt( $zweiter ), 'der neue gilt' );

/* --- Schritte -------------------------------------------------------------- */

pruefe( ! in_array( 'retire', WARLEEK_DEPLOY_SCHRITTE, true ),
	'„Alte Seiten zurueckziehen" steht nicht in der automatischen Liste' );

$res = warleek_deploy_schritt( 'retire' );
pruefe( $res['ok'] && empty( $GLOBALS['wl_gelaufen'] ),
	'selbst direkt aufgerufen laeuft retire nicht' );

$GLOBALS['wl_gelaufen'] = array();
$res = warleek_deploy_schritt( 'blog' );
pruefe( $res['ok'], 'ein bekannter Schritt laeuft' );
pruefe( array( 'blog', false ) === $GLOBALS['wl_gelaufen'][0],
	'Schritte laufen nie mit force' );

$res = warleek_deploy_schritt( 'gibtsnicht' );
pruefe( ! $res['ok'], 'ein unbekannter Schritt meldet einen Fehler statt zu laufen' );

/* --- Antwort --------------------------------------------------------------- */

$a = warleek_deploy_antwort( array( 'offen' => array() ), array( array( 'phase' => 'blog', 'ok' => true ) ), true, 'x' );
pruefe( $a['ok'] && $a['fertig'] && 'fertig' === $a['phase'], 'leere Restliste heisst fertig' );

$a = warleek_deploy_antwort( array( 'offen' => array( 'nav' ) ), array( array( 'phase' => 'blog', 'ok' => false ) ), true, 'x' );
pruefe( ! $a['ok'], 'ein fehlgeschlagener Schritt faerbt die Antwort rot' );
pruefe( ! $a['fertig'] && 'nav' === $a['phase'], 'die naechste Phase steht in der Antwort' );

echo $fehler ? "\n$fehler Fehler\n" : "OK\n";
exit( $fehler ? 1 : 0 );
