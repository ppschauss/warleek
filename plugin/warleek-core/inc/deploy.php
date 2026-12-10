<?php
/**
 * Warleek — Fernauslösung: Update einspielen und Inhalte nachziehen, ohne Klicks.
 *
 * Hintergrund: Eine neue Veröffentlichung meldet sich über `inc/updater.php` von
 * selbst, aber jemand muss im Backend auf „Aktualisieren" klicken und danach die
 * Installationsschritte anstoßen. Bei Nachrichten zählt jede Minute – ein
 * Vier-Stunden-Takt ist keine Lösung. Deshalb hier der umgekehrte Weg: Wer
 * veröffentlicht, ruft die Seite an, und die Seite holt sich den Rest.
 *
 * Endpunkt:  POST /wp-json/warleek/v1/deploy
 * Ausweis:   Kopfzeile `X-Warleek-Key` (oder `Authorization: Bearer …`)
 *
 * Der Schlüssel steht entweder als Konstante in der wp-config.php …
 *
 *     define( 'WARLEEK_DEPLOY_KEY', '…' );
 *
 * … oder, wenn die fehlt, als Hash in der Datenbank (Option `warleek_deploy_key`).
 * Die Konstante ist besser: Sie steht außerhalb der Datenbank und überlebt jeden
 * Import eines Datenbank-Abzugs.
 *
 * **Ein Aufruf erledigt nicht alles.** Die Antwort enthält `fertig`. Solange die
 * false ist, ruft man erneut auf. Zwei Gründe:
 *
 * 1. Das Plugin aktualisiert sich selbst. Nach dem Einspielen liegen neue Dateien
 *    auf der Platte, im Speicher läuft aber noch der alte Code – weiterzuarbeiten
 *    wäre genau die Art Fehler, die man hinterher stundenlang sucht. Der Lauf
 *    endet deshalb sofort nach dem Update; den Rest macht der nächste Aufruf mit
 *    dem neuen Code.
 * 2. Shared Hosting bricht lange Anfragen ab. Jeder Aufruf arbeitet nur so lange,
 *    wie das Zeitbudget erlaubt, und merkt sich, wo er stehen geblieben ist.
 *
 * Was **nicht** automatisch läuft: der Schritt „Alte Seiten zurückziehen". Der
 * löscht und leitet um, und das gehört unter vier Augen. Ebenso wenig läuft
 * irgendetwas mit `force` – Änderungen aus dem Backend bleiben unangetastet.
 *
 * @package warleek-core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Schritte, die nach einem Update automatisch nachgezogen werden – in dieser Reihenfolge. */
const WARLEEK_DEPLOY_SCHRITTE = array( 'media', 'pages', 'guides', 'items', 'partners', 'autoren', 'nav', 'blog' );

/** Sekunden, die ein einzelner Aufruf arbeiten darf, bevor er vertagt. */
const WARLEEK_DEPLOY_BUDGET = 20;

/** Wie lange ein Lauf als laufend gilt, falls ein Aufruf hart abbricht. */
const WARLEEK_DEPLOY_SPERRE = 300;

const WARLEEK_DEPLOY_STAND  = 'warleek_deploy_stand';
const WARLEEK_DEPLOY_LOG    = 'warleek_deploy_log';
const WARLEEK_DEPLOY_OPTION = 'warleek_deploy_key';

/* ===================================================================== Schlüssel */

/**
 * Ist die Fernauslösung eingerichtet?
 *
 * @return bool
 */
function warleek_deploy_aktiv() {
	return ( defined( 'WARLEEK_DEPLOY_KEY' ) && '' !== (string) WARLEEK_DEPLOY_KEY )
		|| '' !== (string) get_option( WARLEEK_DEPLOY_OPTION, '' );
}

/**
 * Einen neuen Schlüssel erzeugen und seinen Hash ablegen.
 *
 * Der Klartext wird nirgends gespeichert – er wird einmal angezeigt und ist danach
 * weg. Wer ihn verliert, erzeugt einen neuen; das ist billiger als ein Schlüssel,
 * der im Klartext in der Datenbank liegt.
 *
 * @return string Klartext, einmalig.
 */
function warleek_deploy_schluessel_neu() {
	$klar = wp_generate_password( 48, false, false );
	update_option( WARLEEK_DEPLOY_OPTION, wp_hash_password( $klar ), false );
	return $klar;
}

/**
 * Vorgelegten Schlüssel prüfen.
 *
 * @param string $vorgelegt Schlüssel aus der Anfrage.
 * @return bool
 */
function warleek_deploy_schluessel_passt( $vorgelegt ) {
	$vorgelegt = trim( (string) $vorgelegt );
	if ( '' === $vorgelegt ) { return false; }

	if ( defined( 'WARLEEK_DEPLOY_KEY' ) && '' !== (string) WARLEEK_DEPLOY_KEY ) {
		return hash_equals( (string) WARLEEK_DEPLOY_KEY, $vorgelegt );
	}
	$hash = (string) get_option( WARLEEK_DEPLOY_OPTION, '' );
	return '' !== $hash && wp_check_password( $vorgelegt, $hash );
}

/**
 * Schlüssel aus der Anfrage lesen.
 *
 * @param WP_REST_Request $req Anfrage.
 * @return string
 */
function warleek_deploy_schluessel_aus_anfrage( $req ) {
	$key = (string) $req->get_header( 'x_warleek_key' );
	if ( '' !== $key ) { return $key; }
	$auth = (string) $req->get_header( 'authorization' );
	if ( preg_match( '/^Bearer\s+(.+)$/i', trim( $auth ), $m ) ) { return $m[1]; }
	return '';
}

/* ===================================================================== Endpunkt */

add_action( 'rest_api_init', function () {
	register_rest_route( 'warleek/v1', '/deploy', array(
		'methods'             => 'POST',
		'callback'            => 'warleek_deploy_rest',
		'permission_callback' => function ( $req ) {
			if ( ! warleek_deploy_aktiv() ) {
				return new WP_Error( 'warleek_deploy_aus', 'Fernauslösung ist nicht eingerichtet.', array( 'status' => 503 ) );
			}
			if ( ! warleek_deploy_schluessel_passt( warleek_deploy_schluessel_aus_anfrage( $req ) ) ) {
				// Bremse gegen Durchprobieren: Ein falscher Schlüssel kostet eine Sekunde.
				sleep( 1 );
				return new WP_Error( 'warleek_deploy_schluessel', 'Schlüssel stimmt nicht.', array( 'status' => 403 ) );
			}
			return true;
		},
		'args'                => array(
			'version' => array( 'type' => 'string', 'required' => false ),
			'neu'     => array( 'type' => 'boolean', 'required' => false ),
		),
	) );
} );

/**
 * Ein Arbeitspaket abarbeiten.
 *
 * @param WP_REST_Request $req Anfrage.
 * @return WP_REST_Response
 */
function warleek_deploy_rest( $req ) {
	$erwartet = trim( (string) $req->get_param( 'version' ) );
	$neu      = (bool) $req->get_param( 'neu' );
	$ergebnis = warleek_deploy_lauf( $erwartet, $neu );
	return new WP_REST_Response( $ergebnis, $ergebnis['ok'] ? 200 : 500 );
}

/* ===================================================================== Ablauf */

/**
 * Den Lauf um ein Arbeitspaket weiterbringen.
 *
 * @param string $erwartet Version, die hinterher stehen soll (optional).
 * @param bool   $neu      Einen laufenden Stand verwerfen und von vorn beginnen.
 * @return array{ok:bool,fertig:bool,phase:string,getan:array,version:string,meldung:string}
 */
function warleek_deploy_lauf( $erwartet = '', $neu = false ) {
	@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- im abgesicherten Modus nicht vorhanden
	ignore_user_abort( true );

	$stand = get_option( WARLEEK_DEPLOY_STAND, array() );
	if ( ! is_array( $stand ) ) { $stand = array(); }

	// Ein Lauf, der vor weniger als fünf Minuten etwas getan hat, läuft noch –
	// dann arbeitet gerade ein anderer Aufruf, und zwei gleichzeitig wären eine
	// sehr unterhaltsame Art, sich die Mediathek zu zerlegen.
	$frisch = ! empty( $stand['beruehrt'] ) && ( time() - (int) $stand['beruehrt'] ) < WARLEEK_DEPLOY_SPERRE;
	if ( $neu || empty( $stand ) || empty( $stand['offen'] ) ) {
		if ( $frisch && ! $neu && ! empty( $stand['offen'] ) ) {
			return array(
				'ok' => true, 'fertig' => false, 'phase' => 'wartet', 'getan' => array(),
				'version' => WARLEEK_CORE_VERSION, 'meldung' => 'Ein Lauf ist bereits unterwegs.',
			);
		}
		$stand = array(
			'begonnen' => time(),
			'erwartet' => $erwartet,
			'offen'    => array_merge( array( 'update' ), WARLEEK_DEPLOY_SCHRITTE ),
			'getan'    => array(),
		);
	}

	$start = microtime( true );
	$getan = array();

	while ( ! empty( $stand['offen'] ) ) {
		$phase = array_shift( $stand['offen'] );

		if ( 'update' === $phase ) {
			$res = warleek_deploy_update( (string) ( $stand['erwartet'] ?? '' ) );
			$getan[] = array( 'phase' => 'update' ) + $res;
			$stand['getan'][] = array( 'phase' => 'update' ) + $res;
			$stand['beruehrt'] = time();
			update_option( WARLEEK_DEPLOY_STAND, $stand, false );

			// Nach einem eingespielten Update bricht der Lauf ab: Im Speicher liegt
			// noch der alte Code. Der nächste Aufruf macht mit dem neuen weiter.
			if ( ! empty( $res['eingespielt'] ) ) {
				return warleek_deploy_antwort( $stand, $getan, true, 'Update eingespielt – bitte erneut aufrufen.' );
			}
			continue;
		}

		$res = warleek_deploy_schritt( $phase );
		$getan[] = array( 'phase' => $phase ) + $res;
		$stand['getan'][] = array( 'phase' => $phase ) + $res;
		$stand['beruehrt'] = time();
		update_option( WARLEEK_DEPLOY_STAND, $stand, false );

		if ( ( microtime( true ) - $start ) > WARLEEK_DEPLOY_BUDGET && ! empty( $stand['offen'] ) ) {
			return warleek_deploy_antwort( $stand, $getan, true, 'Zeitbudget erreicht – bitte erneut aufrufen.' );
		}
	}

	$antwort = warleek_deploy_antwort( $stand, $getan, true, 'Fertig.' );
	warleek_deploy_protokollieren( $stand );
	delete_option( WARLEEK_DEPLOY_STAND );
	return $antwort;
}

/**
 * Antwort zusammensetzen.
 *
 * @param array  $stand   Laufstand.
 * @param array  $getan   Was dieser Aufruf getan hat.
 * @param bool   $ok      Erfolgreich.
 * @param string $meldung Kurztext.
 * @return array
 */
function warleek_deploy_antwort( $stand, $getan, $ok, $meldung ) {
	$fehler = array_filter( $getan, function ( $z ) { return empty( $z['ok'] ); } );
	return array(
		'ok'      => $ok && ! $fehler,
		'fertig'  => empty( $stand['offen'] ),
		'phase'   => empty( $stand['offen'] ) ? 'fertig' : (string) $stand['offen'][0],
		'offen'   => array_values( (array) ( $stand['offen'] ?? array() ) ),
		'getan'   => $getan,
		'version' => WARLEEK_CORE_VERSION,
		'meldung' => $meldung,
	);
}

/**
 * Plugin und Theme auf den Stand der neuesten Veröffentlichung bringen.
 *
 * @param string $erwartet Version, die hinterher stehen soll (optional).
 * @return array{ok:bool,msg:string,eingespielt:bool}
 */
function warleek_deploy_update( $erwartet = '' ) {
	if ( '' !== $erwartet && version_compare( WARLEEK_CORE_VERSION, $erwartet, '>=' ) ) {
		return array( 'ok' => true, 'msg' => 'Version ' . WARLEEK_CORE_VERSION . ' steht bereits.', 'eingespielt' => false );
	}

	// Unseren Zwischenspeicher und den von WordPress leeren, sonst prüft WordPress
	// gegen eine bis zu sechs Stunden alte Auskunft.
	delete_site_transient( WARLEEK_UPDATE_CACHE );
	delete_site_transient( 'update_plugins' );
	delete_site_transient( 'update_themes' );
	wp_clean_plugins_cache( true );
	wp_clean_themes_cache( true );

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	if ( ! class_exists( 'WP_Ajax_Upgrader_Skin' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
	}

	wp_update_plugins();
	wp_update_themes();

	$meldungen   = array();
	$eingespielt = false;

	$plugin_datei = plugin_basename( WARLEEK_CORE_FILE );
	$plugins      = get_site_transient( 'update_plugins' );
	if ( $plugins && ! empty( $plugins->response[ $plugin_datei ] ) ) {
		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$erfolg   = $upgrader->upgrade( $plugin_datei );
		if ( is_wp_error( $erfolg ) || false === $erfolg ) {
			$fehler = is_wp_error( $erfolg ) ? $erfolg->get_error_message() : 'unbekannter Fehler';
			return array( 'ok' => false, 'msg' => 'Plugin-Update fehlgeschlagen: ' . $fehler, 'eingespielt' => false );
		}
		// Ein Update deaktiviert das Plugin nicht, aber nach einem Wechsel des
		// Ordnernamens wäre es aus – also sicherheitshalber nachsehen.
		if ( ! is_plugin_active( $plugin_datei ) ) { activate_plugin( $plugin_datei ); }
		$meldungen[]  = 'Plugin aktualisiert.';
		$eingespielt  = true;
	} else {
		$meldungen[] = 'Plugin ist aktuell (' . WARLEEK_CORE_VERSION . ').';
	}

	$theme  = get_stylesheet();
	$themes = get_site_transient( 'update_themes' );
	if ( $themes && ! empty( $themes->response[ $theme ] ) ) {
		$upgrader = new Theme_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$erfolg   = $upgrader->upgrade( $theme );
		if ( is_wp_error( $erfolg ) || false === $erfolg ) {
			$fehler = is_wp_error( $erfolg ) ? $erfolg->get_error_message() : 'unbekannter Fehler';
			$meldungen[] = 'Theme-Update fehlgeschlagen: ' . $fehler;
		} else {
			$meldungen[] = 'Theme aktualisiert.';
			$eingespielt = true;
		}
	} else {
		$meldungen[] = 'Theme ist aktuell.';
	}

	return array( 'ok' => true, 'msg' => implode( ' ', $meldungen ), 'eingespielt' => $eingespielt );
}

/**
 * Einen Installationsschritt ausführen – nie mit `force`.
 *
 * @param string $slug Schritt.
 * @return array{ok:bool,msg:string}
 */
function warleek_deploy_schritt( $slug ) {
	if ( in_array( $slug, array( 'retire' ), true ) ) {
		return array( 'ok' => true, 'msg' => 'Übersprungen – läuft nur von Hand.' );
	}
	$schritte = warleek_install_steps();
	if ( empty( $schritte[ $slug ]['callback'] ) || ! is_callable( $schritte[ $slug ]['callback'] ) ) {
		return array( 'ok' => false, 'msg' => 'Unbekannter Schritt: ' . $slug );
	}
	try {
		$res = call_user_func( $schritte[ $slug ]['callback'], false );
	} catch ( Throwable $e ) {
		return array( 'ok' => false, 'msg' => 'Abbruch: ' . $e->getMessage() );
	}
	return array(
		'ok'  => ! empty( $res['ok'] ),
		'msg' => (string) ( $res['msg'] ?? '' ),
	);
}

/**
 * Lauf ins Protokoll schreiben (die letzten 20).
 *
 * @param array $stand Laufstand.
 */
function warleek_deploy_protokollieren( $stand ) {
	$log = get_option( WARLEEK_DEPLOY_LOG, array() );
	if ( ! is_array( $log ) ) { $log = array(); }
	array_unshift( $log, array(
		'zeit'     => time(),
		'dauer'    => time() - (int) ( $stand['begonnen'] ?? time() ),
		'version'  => WARLEEK_CORE_VERSION,
		'schritte' => array_values( (array) ( $stand['getan'] ?? array() ) ),
	) );
	update_option( WARLEEK_DEPLOY_LOG, array_slice( $log, 0, 20 ), false );
}

/* ===================================================================== Backend */

/**
 * Abschnitt „Fernauslösung" auf der Installationsseite.
 *
 * Der Klartext-Schlüssel erscheint genau einmal, direkt nach dem Erzeugen. Danach
 * steht in der Datenbank nur noch sein Hash – wer ihn verbummelt, erzeugt einen
 * neuen. Das ist unbequemer als ein nachlesbarer Schlüssel und genau deshalb richtig.
 */
function warleek_deploy_panel() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }

	$neuer = '';
	if ( ! empty( $_POST['warleek_deploy_neu'] ) && check_admin_referer( 'warleek_deploy' ) ) {
		$neuer = warleek_deploy_schluessel_neu();
	}
	if ( ! empty( $_POST['warleek_deploy_aus'] ) && check_admin_referer( 'warleek_deploy' ) ) {
		delete_option( WARLEEK_DEPLOY_OPTION );
		delete_option( WARLEEK_DEPLOY_STAND );
	}

	$konstante = defined( 'WARLEEK_DEPLOY_KEY' ) && '' !== (string) WARLEEK_DEPLOY_KEY;
	$aktiv     = warleek_deploy_aktiv();
	$log       = (array) get_option( WARLEEK_DEPLOY_LOG, array() );
	?>
	<div class="card" style="max-width:none">
		<h2>Fernauslösung</h2>
		<p>Nach einer Veröffentlichung ruft der Build-Rechner diese Seite an; sie holt sich das Update
		und zieht die Inhalte nach. Kein ZIP, kein Klick, keine Wartezeit.
		<strong>„Alte Seiten zurückziehen" läuft dabei nie</strong> – dieser Schritt löscht und leitet um
		und bleibt deshalb Handarbeit. Ebenso wenig wird je etwas überschrieben.</p>

		<p><strong>Endpunkt:</strong> <code>POST <?php echo esc_html( rest_url( 'warleek/v1/deploy' ) ); ?></code><br>
		<strong>Ausweis:</strong> Kopfzeile <code>X-Warleek-Key</code></p>

		<?php if ( $konstante ) : ?>
			<p class="notice notice-success inline" style="padding:8px 12px"><strong>Eingerichtet über die <code>wp-config.php</code>.</strong>
			Das ist der sichere Weg – der Schlüssel liegt außerhalb der Datenbank.</p>
		<?php elseif ( $neuer ) : ?>
			<p class="notice notice-warning inline" style="padding:8px 12px">
				<strong>Einmalige Anzeige – jetzt kopieren:</strong><br>
				<code style="font-size:15px;user-select:all"><?php echo esc_html( $neuer ); ?></code><br>
				Besser noch: in die <code>wp-config.php</code> schreiben und hier wieder abschalten –<br>
				<code>define( 'WARLEEK_DEPLOY_KEY', '<?php echo esc_html( $neuer ); ?>' );</code>
			</p>
		<?php elseif ( $aktiv ) : ?>
			<p>Ein Schlüssel ist hinterlegt (nur als Hash). Verloren? Dann einen neuen erzeugen – der alte gilt danach nicht mehr.</p>
		<?php else : ?>
			<p>Noch nicht eingerichtet. Der Endpunkt antwortet bis dahin mit 503.</p>
		<?php endif; ?>

		<form method="post" style="margin-top:12px">
			<?php wp_nonce_field( 'warleek_deploy' ); ?>
			<button class="button button-primary" name="warleek_deploy_neu" value="1">
				<?php echo $aktiv ? 'Neuen Schlüssel erzeugen' : 'Schlüssel erzeugen'; ?>
			</button>
			<?php if ( $aktiv && ! $konstante ) : ?>
				<button class="button" name="warleek_deploy_aus" value="1">Abschalten</button>
			<?php endif; ?>
		</form>

		<?php if ( $log ) : ?>
			<h3>Letzte Läufe</h3>
			<table class="widefat striped"><thead><tr>
				<th>Wann</th><th>Dauer</th><th>Version</th><th>Schritte</th>
			</tr></thead><tbody>
			<?php foreach ( array_slice( $log, 0, 8 ) as $l ) :
				$fehler = array_filter( (array) $l['schritte'], function ( $s ) { return empty( $s['ok'] ); } ); ?>
				<tr>
					<td><?php echo esc_html( wp_date( 'd.m.Y H:i', (int) $l['zeit'] ) ); ?></td>
					<td><?php echo esc_html( (int) $l['dauer'] ); ?> s</td>
					<td><?php echo esc_html( (string) $l['version'] ); ?></td>
					<td><?php
						echo esc_html( count( (array) $l['schritte'] ) . ' Schritte' );
						if ( $fehler ) {
							echo ' — <strong>' . esc_html( count( $fehler ) ) . ' mit Fehler:</strong> ';
							echo esc_html( implode( ', ', wp_list_pluck( $fehler, 'phase' ) ) );
						}
					?></td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}
add_action( 'warleek_installer_nach_schritten', 'warleek_deploy_panel' );
