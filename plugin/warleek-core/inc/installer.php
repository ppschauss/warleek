<?php
/**
 * Warleek — Installer: Inhalte, Medien, Navigation und das benötigte SEO-Plugin per Klick.
 * Alle Schritte sind idempotent; ein zweiter Lauf aktualisiert, statt zu duplizieren.
 *
 * Admin: Warleek → Installation  ·  WP-CLI: wp warleek install [--force]
 *
 * @package warleek-core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Adressform gewöhnlicher Beiträge – der Blog. Eigene Beitragstypen haben ihre eigene. */
const WARLEEK_PERMALINKS = '/blog/%postname%/';

/**
 * Fortschrittsmeldung. Unter WP-CLI direkt ausgegeben, sonst gesammelt –
 * niemals per echo, weil das die JSON-Antwort des Installers zerstören würde.
 *
 * @param string|null $msg Nachricht; null liefert das bisherige Protokoll und leert es.
 * @return array|void
 */
function warleek_log( $msg = null ) {
	static $lines = array();
	if ( null === $msg ) { $out = $lines; $lines = array(); return $out; }
	$msg = rtrim( (string) $msg );
	$lines[] = $msg;
	if ( defined( 'WP_CLI' ) && WP_CLI ) { WP_CLI::log( '  ' . $msg ); }
}

/** Verzeichnis mit _content/ und den Medien (im Plugin gebündelt, überschreibbar per Filter). */
/** WordPress-Pluginfunktionen laden (is_plugin_active etc. sind nur im Admin garantiert). */
function warleek_require_plugin_api() {
	if ( ! function_exists( 'is_plugin_active' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
}

function warleek_content_dir() {
	return apply_filters( 'warleek_content_dir', WARLEEK_CONTENT_DIR );
}
/** Liest eine der gebündelten JSON-Dateien. */
function warleek_content_json( $name ) {
	$file = warleek_content_dir() . '_content/' . $name . '.json';
	if ( ! file_exists( $file ) ) { return array(); }
	$data = json_decode( (string) file_get_contents( $file ), true );
	return is_array( $data ) ? $data : array();
}

/* ------------------------------------------------------------ Medien */
/**
 * Ersetzt die Datei eines vorhandenen Anhangs durch die mitgelieferte Fassung.
 *
 * Die Anhang-ID bleibt erhalten – Beitragsbilder und Bild-URLs in Seitentexten
 * zeigen weiter auf dasselbe Objekt. Ohne Änderung an den Bytes passiert nichts.
 *
 * @param int    $id    Anhang.
 * @param string $datei Quelldatei im Inhaltsordner.
 * @return bool Ob die Datei ersetzt wurde.
 */
function warleek_refresh_media_file( $id, $datei ) {
	$ziel = get_attached_file( $id );
	if ( ! $ziel || ! file_exists( $ziel ) || ! file_exists( $datei ) ) { return false; }
	if ( pathinfo( $ziel, PATHINFO_EXTENSION ) !== pathinfo( $datei, PATHINFO_EXTENSION ) ) { return false; }
	if ( md5_file( $ziel ) === md5_file( $datei ) ) { return false; }
	if ( ! copy( $datei, $ziel ) ) { warleek_log( 'konnte nicht ersetzen: ' . basename( $datei ) ); return false; }
	if ( str_starts_with( (string) get_post_mime_type( $id ), 'image/' ) ) {
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $ziel ) );
	}
	warleek_log( 'Datei ersetzt: ' . basename( $datei ) );
	return true;
}

/**
 * Schreibt die Bildquelle an den Anhang. Fremdes Material – etwa offizielles
 * Pressematerial – wird auf der Seite nur mit dieser Angabe gezeigt.
 *
 * @param int   $id   Anhang-ID.
 * @param array $info Manifest-Eintrag.
 */
function warleek_set_bild_credit( $id, array $info ) {
	$credit = trim( (string) ( $info['credit'] ?? '' ) );
	if ( '' === $credit ) { delete_post_meta( $id, '_warleek_credit' ); return; }
	update_post_meta( $id, '_warleek_credit', sanitize_text_field( $credit ) );
}

/**
 * Importiert alle Manifest-Dateien in die Mediathek (Dedupe über _warleek_asset_key).
 *
 * @param string $assets_dir Inhaltsordner, Standard: der mitgelieferte.
 * @param bool   $force      Vorhandene Dateien durch die mitgelieferte Fassung ersetzen.
 * @param int    $ersetzt    Zählt die ersetzten Dateien (Ausgabeparameter).
 * @return array use-key => attachment-id
 */
function warleek_seed_media( $assets_dir = '', $force = false, &$ersetzt = 0 ) {
	if ( ! $assets_dir ) { $assets_dir = warleek_content_dir(); }
	$map = array();
	if ( ! $assets_dir ) { return $map; }
	$manifest = json_decode( (string) file_get_contents( rtrim( $assets_dir, '/' ) . '/MANIFEST.json' ), true );
	if ( ! is_array( $manifest ) ) { return $map; }
	foreach ( $manifest as $rel => $info ) {
		$file = rtrim( $assets_dir, '/' ) . '/' . ( str_contains( $rel, '/' ) ? $rel : 'img/' . $rel );
		if ( ! file_exists( $file ) ) { warleek_log( "fehlt: $rel" ); continue; }
		if ( str_ends_with( $rel, '.svg' ) ) { continue; } // SVG nicht in die Mediathek (WP blockt SVG standardmäßig)
		$key = $info['use'];
		$q   = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_warleek_asset_key', 'meta_value' => $key, 'no_found_rows' => true ) );
		if ( $q->posts ) {
			$id = (int) $q->posts[0];
			update_post_meta( $id, '_wp_attachment_image_alt', $info['alt'] );
			warleek_set_bild_credit( $id, $info );
			if ( $force && warleek_refresh_media_file( $id, $file ) ) { $ersetzt++; }
			$map[ $key ] = $id; continue;
		}
		$bits = wp_upload_bits( basename( $rel ), null, file_get_contents( $file ) );
		if ( ! empty( $bits['error'] ) ) { warleek_log( "upload-fehler $rel: {$bits['error']}" ); continue; }
		$ft = wp_check_filetype( $bits['file'] );
		$id = wp_insert_attachment( array(
			'post_mime_type' => $ft['type'], 'post_title' => sanitize_text_field( $info['alt'] ), 'post_status' => 'inherit',
			'post_content' => '', 'post_excerpt' => '',
		), $bits['file'] );
		if ( is_wp_error( $id ) ) { warleek_log( "attach-fehler $rel" ); continue; }
		if ( str_starts_with( $ft['type'], 'image/' ) ) {
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $bits['file'] ) );
			update_post_meta( $id, '_wp_attachment_image_alt', $info['alt'] );
		}
		update_post_meta( $id, '_warleek_asset_key', $key );
		warleek_set_bild_credit( $id, $info );
		$map[ $key ] = (int) $id;
		warleek_log( "media: $rel → #$id" );
	}
	return $map;
}
function warleek_img( array $media, $key, $size = 'full' ) {
	if ( empty( $media[ $key ] ) ) { return array(); }
	$id = $media[ $key ];
	// Root-relativ, damit Dev (LAN/Tailscale/Domain) und Prod dieselben Inhalte nutzen können.
	return array( 'id' => $id, 'url' => wp_make_link_relative( wp_get_attachment_image_url( $id, $size ) ), 'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ) );
}

/* ------------------------------------------------------------ Upsert */
function warleek_upsert_post( array $data, $type, $parent = 0, $force = false ) {
	$existing = get_posts( array( 'post_type' => $type, 'name' => $data['post_name'], 'post_parent' => $parent, 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) );

	if ( $existing ) {
		$id = (int) $existing[0];

		// Was jemand bewusst in den Papierkorb gelegt hat, holt der Installer nicht zurück.
		if ( 'trash' === get_post_status( $id ) ) {
			warleek_log( 'übersprungen (im Papierkorb): ' . $data['post_name'] );
			return 0;
		}

		// Veröffentlichungsstatus nicht anfassen: Ein Entwurf bleibt ein Entwurf.
		$data['post_parent'] = $parent;
		$data['post_type']   = $type;
		$data['ID']          = $id;

		// Von Hand bearbeitete Texte nicht überschreiben. Erkennbar daran, dass der
		// aktuelle Inhalt nicht mehr dem entspricht, was der Seed zuletzt geschrieben hat.
		if ( ! $force && isset( $data['post_content'] ) && warleek_seed_behalten(
			$id, '_warleek_seed_hash',
			md5( (string) get_post_field( 'post_content', $id, 'raw' ) ),
			md5( (string) $data['post_content'] )
		) ) {
			unset( $data['post_content'], $data['post_excerpt'] );
			warleek_log( 'Inhalt behalten (im Editor geändert): ' . $data['post_name'] );
		}

		// Titel genauso: Wer eine Seite umbenennt, meint das.
		if ( ! $force && isset( $data['post_title'] ) && warleek_seed_behalten(
			$id, '_warleek_seed_titel',
			md5( (string) get_post_field( 'post_title', $id ) ),
			md5( (string) $data['post_title'] )
		) ) {
			unset( $data['post_title'] );
			warleek_log( 'Titel behalten (im Backend geändert): ' . $data['post_name'] );
		}

		wp_update_post( wp_slash( $data ) );
		if ( isset( $data['post_content'] ) ) {
			// Den zurückgelesenen Wert hashen – WordPress normalisiert beim Speichern.
			update_post_meta( $id, '_warleek_seed_hash', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
		}
		if ( isset( $data['post_title'] ) ) {
			update_post_meta( $id, '_warleek_seed_titel', md5( (string) get_post_field( 'post_title', $id ) ) );
		}
		warleek_log( "update: {$data['post_name']}" );
		return $id;
	}

	$data = array_merge( $data, array( 'post_type' => $type, 'post_status' => 'publish', 'post_parent' => $parent ) );
	$id   = wp_insert_post( wp_slash( $data ) );
	if ( $id && ! is_wp_error( $id ) ) { warleek_seed_frisch( (int) $id ); }
	if ( $id && ! is_wp_error( $id ) && isset( $data['post_content'] ) ) {
		update_post_meta( $id, '_warleek_seed_hash', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
	}
	warleek_log( "create: {$data['post_name']} (#$id)" );
	return (int) $id;
}
function warleek_set_seo( $id, array $seo, $noindex = false, $force = false ) {
	$titel = (string) ( $seo['title'] ?? '' );
	$desc  = (string) ( $seo['description'] ?? '' );

	// Im Backend geänderte Meta-Daten nicht überschreiben – gleiche Regel wie bei
	// den Texten. Erkannt daran, dass der aktuelle Stand nicht mehr dem
	// entspricht, was der Seed zuletzt geschrieben hat.
	$marke = (string) get_post_meta( $id, '_warleek_seed_seo', true );
	$jetzt = warleek_seo_marke(
		(string) get_post_meta( $id, '_warleek_seo_title', true ),
		(string) get_post_meta( $id, '_warleek_seo_desc', true ),
		(bool) get_post_meta( $id, '_warleek_noindex', true )
	);
	if ( ! $force && warleek_seed_behalten( $id, '_warleek_seed_seo', $jetzt, warleek_seo_marke( $titel, $desc, (bool) $noindex ) ) ) {
		warleek_log( 'SEO behalten (im Backend geändert): ' . get_post_field( 'post_name', $id ) );
		return;
	}

	update_post_meta( $id, '_warleek_seo_title', $titel );
	update_post_meta( $id, '_warleek_seo_desc', $desc );
	update_post_meta( $id, '_warleek_noindex', $noindex ? 1 : 0 );
	// RankMath-kompatibel (wird gelesen, sobald das Plugin aktiv ist)
	update_post_meta( $id, 'rank_math_title', $titel );
	update_post_meta( $id, 'rank_math_description', $desc );
	if ( $noindex ) { update_post_meta( $id, 'rank_math_robots', array( 'noindex' ) ); } else { delete_post_meta( $id, 'rank_math_robots' ); }

	update_post_meta( $id, '_warleek_seed_seo', warleek_seo_marke( $titel, $desc, (bool) $noindex ) );
}

/**
 * Soll der Seed diesen Teil in Ruhe lassen?
 *
 * Zwei Fälle, und der zweite ist der wichtige:
 *
 * 1. Es gibt eine Marke vom letzten Seed-Lauf und der jetzige Stand weicht ab
 *    → im Backend geändert, behalten.
 * 2. Es gibt **keine** Marke, weil die Installation älter ist als dieser Schutz.
 *    Dann lässt sich nicht unterscheiden, ob jemand etwas geändert hat oder ob
 *    der Wert noch von einem früheren Seed stammt. Weicht er von dem ab, was wir
 *    schreiben würden, gilt er als bearbeitet – lieber einmal zu vorsichtig als
 *    eine fremde Änderung stillschweigend wegzuwerfen. Die Marke wird dabei
 *    nachgetragen, damit die Entscheidung nur einmal anfällt.
 *
 * @param int    $id       Beitrag.
 * @param string $feld     Meta-Schlüssel der Marke.
 * @param string $jetzt    Fingerabdruck des aktuellen Stands.
 * @param string $geplant  Fingerabdruck dessen, was der Seed schreiben würde.
 * @return bool
 */
/**
 * Beiträge, die dieser Lauf selbst angelegt hat.
 *
 * Nötig, weil der Bearbeitungsschutz sonst gegen sich selbst arbeitet: Felder,
 * die **nach** dem Anlegen geschrieben werden – Datenblatt, Herkunft, SEO –
 * stehen im Moment der Prüfung noch leer, weichen damit vom Plan ab und gelten
 * als „von Hand bearbeitet". Ergebnis: Ein neuer Eintrag blieb bis zum zweiten
 * Seed-Lauf ohne Werte, ohne Quellen und ohne SEO-Felder. Ein Beitrag, der eine
 * Zeile zuvor entstanden ist, kann niemand bearbeitet haben.
 *
 * @param int $id Beitrag vermerken (0 = nur abfragen).
 * @return array<int,bool>
 */
function warleek_seed_frisch( $id = 0 ) {
	static $liste = array();
	if ( $id ) { $liste[ (int) $id ] = true; }
	return $liste;
}

/** Wurde dieser Beitrag in diesem Lauf angelegt? */
function warleek_ist_frisch( $id ) {
	$liste = warleek_seed_frisch();
	return ! empty( $liste[ (int) $id ] );
}

function warleek_seed_behalten( $id, $feld, $jetzt, $geplant ) {
	if ( warleek_ist_frisch( $id ) ) { return false; }
	$marke = (string) get_post_meta( $id, $feld, true );
	if ( $marke ) { return $jetzt !== $marke; }
	if ( $jetzt === $geplant ) { return false; }
	update_post_meta( $id, $feld, $jetzt );   // Stand übernehmen, Entscheidung festhalten
	return true;
}

/** Fingerabdruck der SEO-Felder, um spätere Änderungen zu erkennen. */
function warleek_seo_marke( $titel, $desc, $noindex ) {
	return md5( $titel . "\n" . $desc . "\n" . ( $noindex ? '1' : '0' ) );
}

/* ------------------------------------------------------------ Sections → Blöcke */
function warleek_render_sections( array $sections, array $media, array $site ) {
	$out = '';
	foreach ( $sections as $s ) {
		$out .= warleek_render_section( $s, $media, $site );
	}
	return $out;
}
function warleek_render_section( array $s, array $media, array $site ) {
	switch ( $s['type'] ) {
		case 'section':
			$inner = '';
			foreach ( $s['inner'] ?? array() as $i ) { $inner .= warleek_render_section( $i, $media, $site ); }
			return warleek_build_section( $inner, array( 'eyebrow' => $s['eyebrow'] ?? '', 'h2' => $s['h2'] ?? '', 'text' => $s['text'] ?? '', 'surface' => ! empty( $s['surface'] ) ) );
		case 'prose':      return warleek_html_to_blocks( $s['html'] );
		case 'stats':      return warleek_build_stats( $s['items'] );
		case 'topics':     return warleek_b_group( warleek_b_block( 'topics' ), array( 'layout' => 'default', 'wide_align' => true ) );
		case 'partner':    return warleek_b_group( warleek_b_block( 'partner-grid', array( 'count' => (int) ( $s['count'] ?? 12 ) ) ), array( 'layout' => 'default', 'wide_align' => true ) );
		case 'guidefilter':return warleek_b_group( warleek_b_block( 'guide-filter' ), array( 'layout' => 'default', 'wide_align' => true ) );
		// `reddit` und `discord` bauen dasselbe – der Kanal-Block zeigt ohnehin,
		// was in den Optionen hinterlegt ist. Zwei Namen nur, damit die Seiten
		// lesbar bleiben.
		case 'reddit':
		case 'discord':    return warleek_build_cta( array(
			'eyebrow' => $s['eyebrow'] ?? 'Reddit',
			'h2'      => $s['h2'] ?? 'Fragen zu einem Guide?',
			'text'    => $s['text'] ?? '',
		) ) . warleek_b_group( warleek_b_block( 'chat-buttons', array( 'layout' => $s['layout'] ?? 'row' ) ), array( 'layout' => 'default', 'class' => 'wl-cta__chat' ) );
		case 'patchnotes': return warleek_b_group( warleek_b_block( 'patchnotes-latest', array( 'count' => (int) ( $s['count'] ?? 3 ) ) ), array( 'layout' => 'default', 'wide_align' => true ) );
		case 'guides':
			$ga = array( 'count' => (int) ( $s['count'] ?? 6 ), 'thema' => $s['thema'] ?? '' );
			if ( ! empty( $s['newest'] ) ) { $ga['newest'] = true; }
			return warleek_b_group( warleek_b_block( 'guides-grid', $ga ), array( 'layout' => 'default', 'wide_align' => true ) );
		case 'faq':        return warleek_build_faq( $s['items'], $s['heading'] ?? 'Häufige Fragen' );
		case 'cta':        return warleek_build_cta( $s );
		case 'columns':
			$items = array();
			foreach ( $s['items'] as $it ) { $it['image'] = ! empty( $it['image'] ) ? warleek_img( $media, $it['image'], 'medium_large' ) : array(); $items[] = $it; }
			return warleek_build_columns( $items );
	}
	return '';
}

/* ------------------------------------------------------------ Seiten */
function warleek_seed_pages( array $pages, array $media, array $site, $force = false ) {
	$ids = array();
	// Eltern zuerst
	usort( $pages, function ( $a, $b ) { return ( $a['parent'] ? 1 : 0 ) <=> ( $b['parent'] ? 1 : 0 ); } );
	foreach ( $pages as $p ) {
		$parent  = $p['parent'] ? ( $ids[ $p['parent'] ] ?? 0 ) : 0;
		$content = '';
		if ( ! empty( $p['hero'] ) ) {
			$h = $p['hero'];
			$hero = array(
				'home' => ! empty( $h['home'] ), 'page' => ! empty( $h['page'] ),
				'eyebrow' => $h['eyebrow'] ?? '', 'h1' => $h['h1'], 'lead' => $h['lead'] ?? '',
				'buttons' => $h['buttons'] ?? array(), 'tags' => $h['tags'] ?? array(),
				'image' => ! empty( $h['image'] ) ? warleek_img( $media, $h['image'], 'full' ) : array(),
			);
			if ( ! empty( $h['video'] ) && ! empty( $media['video-hero-mp4'] ) ) {
				$hero['video'] = array( 'id' => $media['video-hero-mp4'], 'url' => wp_make_link_relative( wp_get_attachment_url( $media['video-hero-mp4'] ) ), 'poster' => ! empty( $media['video-hero-poster'] ) ? wp_make_link_relative( wp_get_attachment_image_url( $media['video-hero-poster'], 'full' ) ) : '' );
			}
			$content .= warleek_build_hero( $hero );
		}
		$content .= warleek_render_sections( $p['sections'], $media, $site );
		$id = warleek_upsert_post( array( 'post_title' => $p['title'], 'post_name' => $p['slug'], 'post_content' => $content ), 'page', $parent, $force );
		$ids[ $p['slug'] ] = $id;
		update_post_meta( $id, '_wp_page_template', ( $p['template'] ?? 'page' ) === 'page-hub' ? 'page-hub' : 'default' );
		if ( ! empty( $p['hero']['image'] ) && ! empty( $media[ $p['hero']['image'] ] ) ) { set_post_thumbnail( $id, $media[ $p['hero']['image'] ] ); }
		warleek_set_seo( $id, $p['seo'] ?? array(), ! empty( $p['noindex'] ), $force );
		if ( ! empty( $p['front'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $id );
		}
	}
	return $ids;
}

/* ------------------------------------------------------------ Guides */
/**
 * Herkunftskasten am Ende eines Guides.
 *
 * Steht bewusst in jedem Guide und wird aus den Daten erzeugt, nicht von Hand
 * getippt: Wer eine Zahl liest, soll sehen, woher sie kommt und ob sie im Spiel
 * nachgeprüft wurde. Ohne Angabe gilt „nicht nachgeprüft" – die vorsichtigere
 * Aussage, nicht die schmeichelhaftere.
 *
 * @param array $g Datensatz (Schlüssel `quellen`, `geprueft`, optional `bild`).
 * @return string HTML
 */
function warleek_guide_herkunft( array $g ) {
	$quellen  = array_filter( (array) ( $g['quellen'] ?? array() ) );
	$geprueft = trim( (string) ( $g['geprueft'] ?? '' ) );
	if ( ! $quellen && ! $geprueft ) { return ''; }

	$zeilen = '';
	foreach ( $quellen as $q ) { $zeilen .= '<li>' . wp_kses_post( $q ) . '</li>'; }

	if ( '' === $geprueft || 'nein' === strtolower( $geprueft ) ) {
		$pruef = '<p><strong>Im Spiel nachgeprüft:</strong> nein. Die Angaben stammen aus den genannten Quellen. Wenn dir etwas auffällt, das nicht stimmt, schreib uns – wir korrigieren es und schreiben dazu, was sich geändert hat.</p>';
	} else {
		$pruef = '<p><strong>Im Spiel nachgeprüft:</strong> ' . esc_html( $geprueft ) . '.</p>';
	}

	$bild = trim( (string) ( $g['bild'] ?? '' ) );
	$bild = '' === $bild ? '' : '<p><strong>Bild:</strong> ' . esc_html( $bild ) . '</p>';

	// Für alle, die es genau wissen wollen: derselbe Stand maschinenlesbar.
	$nachweis = '<p class="wl-herkunft__nachweis"><a href="/herkunft.json" rel="nofollow">'
		. 'Quellen und Prüfstand aller Einträge als Datensatz</a></p>';

	return "\n" . '<div class="wl-herkunft"><h2>Woher die Angaben stammen</h2>'
		. ( $zeilen ? '<ul>' . $zeilen . '</ul>' : '' )
		. $pruef . $bild . $nachweis . '</div>' . "\n";
}

/**
 * Veröffentlichungsdatum eines Guides prüfen.
 *
 * Nimmt `Y-m-d` oder `Y-m-d H:i`; ohne Uhrzeit wird 09:00 angenommen. Liegt der
 * Termin in der Vergangenheit, gibt es nichts zu terminieren.
 *
 * @param string $roh Angabe aus dem Kopfblock.
 * @return string Zeitstempel oder leer.
 */
function warleek_guide_termin( $roh ) {
	$roh = trim( (string) $roh );
	if ( '' === $roh ) { return ''; }
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $roh ) ) { $roh .= ' 09:00:00'; }
	elseif ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $roh ) ) { $roh .= ':00'; }
	$zeit = strtotime( $roh );
	if ( ! $zeit || $zeit <= current_time( 'timestamp' ) ) { return ''; }
	return gmdate( 'Y-m-d H:i:s', $zeit );
}

function warleek_seed_guides( array $guides, array $media, array $site, $force = false ) {
	foreach ( $site['themen'] as $slug => $t ) {
		$term = term_exists( $slug, 'guide-thema' );
		if ( ! $term ) { $term = wp_insert_term( $t['name'], 'guide-thema', array( 'slug' => $slug, 'description' => $t['desc'] ) ); }
		elseif ( is_array( $term ) ) { wp_update_term( (int) $term['term_id'], 'guide-thema', array( 'name' => $t['name'], 'description' => $t['desc'] ) ); }
	}
	foreach ( $guides as $g ) {
		// Bilder im Fließtext stehen als Asset-Schlüssel – hier werden URLs daraus.
		$content = warleek_html_to_blocks( warleek_resolve_asset_src( $g['html'] . warleek_guide_herkunft( $g ), $media ) );
		$daten = array(
			'post_title'   => $g['title'],
			'post_name'    => $g['slug'],
			'post_content' => $content,
			'post_excerpt' => $g['excerpt'],
			'menu_order'   => (int) ( $g['order'] ?? 0 ),
		);
		// Ein Datum in der Zukunft heißt: terminieren statt sofort veröffentlichen.
		// Bei einem bereits veröffentlichten Guide wird das ignoriert – was draußen
		// ist, holen wir nicht zurück.
		$termin = warleek_guide_termin( $g['datum'] ?? '' );
		if ( $termin ) {
			$da = get_posts( array( 'post_type' => 'guide', 'name' => $g['slug'], 'post_status' => array( 'publish', 'future', 'draft' ), 'posts_per_page' => 1, 'fields' => 'ids' ) );
			if ( ! $da || 'publish' !== get_post_status( (int) $da[0] ) ) {
				$daten['post_status']   = 'future';
				$daten['post_date']     = $termin;
				$daten['post_date_gmt'] = get_gmt_from_date( $termin );
				warleek_log( sprintf( 'geplant für %s: %s', substr( $termin, 0, 16 ), $g['slug'] ) );
			}
		}
		$id = warleek_upsert_post( $daten, 'guide', 0, $force );
		wp_set_object_terms( $id, $g['thema'], 'guide-thema' );
		if ( ! empty( $g['image'] ) && ! empty( $media[ $g['image'] ] ) ) { set_post_thumbnail( $id, $media[ $g['image'] ] ); }
		// Verfassende Rolle (LogisticLeek, MedicLeek …). Nur setzen, wenn im
		// Kopfblock eine steht – eine leere Angabe würde eine vorhandene löschen.
		if ( ! empty( $g['autor'] ) ) { update_post_meta( $id, '_warleek_autor', sanitize_title( $g['autor'] ) ); }
		// Herkunft auch als Meta ablegen, nicht nur im Text: Andere Stellen –
		// der Reddit-Auszug, der Herkunftsnachweis – brauchen sie strukturiert.
		update_post_meta( $id, '_warleek_quellen', array_values( array_filter( (array) ( $g['quellen'] ?? array() ) ) ) );
		update_post_meta( $id, '_warleek_geprueft', (string) ( $g['geprueft'] ?? '' ) );
		warleek_set_seo( $id, $g['seo'] ?? array(), false, $force );
	}
}

/* ----------------------------------------------------------------- Blog */
/**
 * Blogbeiträge anlegen – gewöhnliche WordPress-Beiträge, kein eigener Typ.
 *
 * **Warum `post` und kein CPT.** Guides, Patch Notes und Datenbank sind eigene
 * Typen, weil sie eigene Felder, eigene Archive und eigene Regeln haben. Ein
 * Blog hat das alles nicht – er ist genau das, wofür WordPress `post`
 * mitbringt: datierte Beiträge in Kategorien, mit Feed und Archiv. Ein
 * vierter Typ wäre Arbeit ohne Gegenwert.
 *
 * **Was den Blog von den Guides unterscheidet.** Ein Guide beantwortet eine
 * Frage dauerhaft und wird gepflegt, bis die Antwort nicht mehr stimmt. Ein
 * Beitrag ist ein Standpunkt zu einem Zeitpunkt: Einordnung, Rechnung,
 * Beobachtung. Er wird nicht nachgezogen, sondern bleibt stehen, wie er war.
 *
 * Termine funktionieren wie bei Guides: Ein Datum in der Zukunft heißt
 * `future`, veröffentlicht wird dann von WordPress selbst.
 *
 * @param array $beitraege Aus `content/_content/blog.json`.
 * @param array $media     Medien-Karte (Schlüssel => Anhang-ID).
 * @param bool  $force     Auch überschreiben, was im Backend geändert wurde.
 * @return int Zahl der angelegten oder aktualisierten Beiträge.
 */
function warleek_seed_blog( array $beitraege, array $media, $force = false ) {
	$anzahl = 0;
	foreach ( $beitraege as $b ) {
		$content = warleek_html_to_blocks( warleek_resolve_asset_src( $b['html'] . warleek_guide_herkunft( $b ), $media ) );
		$daten   = array(
			'post_title'   => $b['title'],
			'post_name'    => $b['slug'],
			'post_content' => $content,
			'post_excerpt' => $b['excerpt'],
		);

		$termin = warleek_guide_termin( $b['datum'] ?? '' );
		if ( $termin ) {
			$da = get_posts( array( 'post_type' => 'post', 'name' => $b['slug'], 'post_status' => array( 'publish', 'future', 'draft' ), 'posts_per_page' => 1, 'fields' => 'ids' ) );
			if ( ! $da || 'publish' !== get_post_status( (int) $da[0] ) ) {
				$daten['post_status']   = 'future';
				$daten['post_date']     = $termin;
				$daten['post_date_gmt'] = get_gmt_from_date( $termin );
			}
		}

		$id = warleek_upsert_post( $daten, 'post', 0, $force );
		if ( ! $id ) { continue; }

		// Kategorie aus dem Kopfblock. `category` ist hierarchisch, deshalb
		// wird der Begriff bei Bedarf angelegt – anders als bei Tags würde
		// wp_set_object_terms() ihn sonst nicht finden.
		$kat = sanitize_title( (string) ( $b['thema'] ?? 'blog' ) );
		if ( $kat ) {
			$term = term_exists( $kat, 'category' );
			if ( ! $term ) { $term = wp_insert_term( ucfirst( str_replace( '-', ' ', $kat ) ), 'category', array( 'slug' => $kat ) ); }
			if ( ! is_wp_error( $term ) ) { wp_set_object_terms( $id, (int) $term['term_id'], 'category' ); }
		}

		if ( ! empty( $b['image'] ) && ! empty( $media[ $b['image'] ] ) ) { set_post_thumbnail( $id, $media[ $b['image'] ] ); }
		if ( ! empty( $b['autor'] ) ) { update_post_meta( $id, '_warleek_autor', sanitize_title( $b['autor'] ) ); }
		update_post_meta( $id, '_warleek_quellen', array_values( array_filter( (array) ( $b['quellen'] ?? array() ) ) ) );
		update_post_meta( $id, '_warleek_geprueft', (string) ( $b['geprueft'] ?? '' ) );
		warleek_set_seo( $id, $b['seo'] ?? array(), false, $force );
		$anzahl++;
	}
	return $anzahl;
}

/**
 * Die Seite, unter der die Beiträge erscheinen.
 *
 * WordPress zeigt Beiträge standardmäßig auf der Startseite. Hier ist die
 * Startseite aber eine gebaute Seite, also braucht der Blog eine eigene –
 * `page_for_posts`. Sie bleibt absichtlich **leer**: Ihr Inhalt würde nie
 * angezeigt, und ein Text, den niemand sieht, verwirrt nur den, der ihn im
 * Backend findet.
 */
function warleek_blog_seite() {
	$da = get_posts( array( 'post_type' => 'page', 'name' => 'blog', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) );
	$id = $da ? (int) $da[0] : (int) wp_insert_post( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Blog',
		'post_name'    => 'blog',
		'post_content' => '',
	) );
	if ( $id ) {
		update_option( 'page_for_posts', $id );
		if ( 'page' !== get_option( 'show_on_front' ) ) { update_option( 'show_on_front', 'page' ); }
	}
	return $id;
}

function warleek_step_blog( $force = false ) {
	$media = (array) get_option( 'warleek_media_map', array() );
	if ( ! $media ) { $media = warleek_seed_media(); update_option( 'warleek_media_map', $media, false ); }
	$beitraege = warleek_content_json( 'blog' );
	if ( ! $beitraege ) { return array( 'ok' => true, 'msg' => 'Keine Beiträge gefunden (content/_content/blog.json fehlt) – übersprungen.' ); }

	$seite  = warleek_blog_seite();
	$anzahl = warleek_seed_blog( $beitraege, $media, (bool) $force );

	$geplant = count( get_posts( array( 'post_type' => 'post', 'post_status' => 'future', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	return array(
		'ok'  => true,
		'msg' => sprintf( '%d Beiträge angelegt bzw. aktualisiert, davon %d terminiert. Blog-Seite: %s',
			$anzahl, $geplant, $seite ? get_permalink( $seite ) : '–' ),
	);
}

/* ------------------------------------------------------------ Navigation */
function warleek_nav_links( array $items ) {
	$out = '';
	foreach ( $items as $it ) {
		// Sondereintrag: Suchfeld im Menü. Im Kopfbereich blendet das Theme es aus,
		// im mobilen Overlay steht es oben – bei 29 Guides oft schneller als jedes Menü.
		if ( 'suche' === ( $it['type'] ?? '' ) ) {
			$out .= '<!-- wp:search {"label":"Suchen","showLabel":false,"placeholder":"Guides durchsuchen …","buttonText":"Suchen","query":{"post_type":"guide"},"className":"wl-nav-search"} /-->';
			continue;
		}
		$a = array( 'label' => $it['label'], 'url' => $it['url'], 'kind' => 'custom' );
		if ( ! empty( $it['children'] ) ) {
			$out .= '<!-- wp:navigation-submenu ' . wp_json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' -->' . warleek_nav_links( $it['children'] ) . '<!-- /wp:navigation-submenu -->';
		} else {
			$out .= '<!-- wp:navigation-link ' . wp_json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->';
		}
	}
	return $out;
}
function warleek_seed_nav( array $nav ) {
	foreach ( array( 'main' => array( 'Hauptmenü', 'warleek_nav_main_id' ), 'footer' => array( 'Footer', 'warleek_nav_footer_id' ) ) as $key => $def ) {
		list( $title, $opt ) = $def;
		$id = (int) get_option( $opt, 0 );
		$data = array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => sanitize_title( $title ), 'post_content' => warleek_nav_links( $nav[ $key ] ) );
		if ( $id && get_post( $id ) ) { $data['ID'] = $id; wp_update_post( wp_slash( $data ) ); warleek_log( "nav update: $title" ); }
		else { $id = wp_insert_post( wp_slash( $data ) ); update_option( $opt, $id ); warleek_log( "nav create: $title (#$id)" ); }
	}
}


/* ------------------------------------------------------------ Datenbank */
/**
 * Termine für die schrittweise Veröffentlichung.
 *
 * Drei Einträge pro Tag, zu leicht ungeraden Uhrzeiten – eine Seite, an der
 * jemand arbeitet, veröffentlicht nicht um Punkt 12 im Dreierpack. Startpunkt
 * ist der morgige Tag, damit nichts rückwirkend erscheint.
 *
 * @param int $anzahl Wie viele Termine gebraucht werden.
 * @return string[] MySQL-Zeitstempel in lokaler Zeit.
 */
function warleek_item_pro_tag() {
	$r   = (array) apply_filters( 'warleek_item_pro_tag', array( 7, 12 ) );
	$min = max( 1, (int) ( $r[0] ?? 5 ) );
	$max = max( $min, (int) ( $r[1] ?? 10 ) );
	return array( $min, $max );
}

/**
 * Veröffentlichungszeiten eines Tages.
 *
 * Zehn Fenster über den Tag verteilt; bei weniger Einträgen wird gleichmäßig
 * ausgedünnt, statt alle am Vormittag zu stapeln.
 *
 * @param int $anzahl Einträge an diesem Tag.
 * @return array Uhrzeiten (H:i:s).
 */
function warleek_item_zeiten( $anzahl ) {
	$pool   = array( '08:40:00', '10:15:00', '11:50:00', '13:20:00', '14:45:00', '16:10:00', '17:35:00', '19:00:00', '20:25:00', '21:50:00' );
	$anzahl = max( 1, min( count( $pool ), (int) $anzahl ) );
	$zeiten = array();
	for ( $k = 0; $k < $anzahl; $k++ ) {
		$zeiten[] = $pool[ (int) round( $k * ( count( $pool ) - 1 ) / max( 1, $anzahl - 1 ) ) ];
	}
	return array_values( array_unique( $zeiten ) );
}

/**
 * Termine für die noch offenen Einträge, ab morgen.
 *
 * Die Zahl je Tag schwankt im eingestellten Bereich – aber fest gewürfelt aus
 * der Tagesnummer, damit ein zweiter Lauf denselben Plan ergibt.
 *
 * @param int $anzahl Zu planende Einträge.
 * @return array Zeitstempel (Y-m-d H:i:s).
 */
function warleek_item_termine( $anzahl ) {
	list( $min, $max ) = warleek_item_pro_tag();
	$termine = array();
	$tag     = 1;
	while ( count( $termine ) < $anzahl ) {
		// Streuung statt Rampe: eine Prüfsumme der Tagesnummer, nicht die Nummer selbst.
		$pro = $min + ( crc32( 'warleek-plan-' . $tag ) % ( $max - $min + 1 ) );
		foreach ( warleek_item_zeiten( $pro ) as $zeit ) {
			if ( count( $termine ) >= $anzahl ) { break; }
			$termine[] = gmdate( 'Y-m-d', strtotime( "+$tag day", current_time( 'timestamp' ) ) ) . ' ' . $zeit;
		}
		$tag++;
	}
	return $termine;
}

/** Kennung des Plans – ändert sie sich, wird die Warteschlange neu verteilt. */
function warleek_item_plan_signatur() {
	return md5( (string) wp_json_encode( array( 'v' => 2, 'pro_tag' => warleek_item_pro_tag() ) ) );
}

/**
 * Reihenfolge der Veröffentlichung: Kategorien abwechseln.
 *
 * Sonst gäbe es zwei Wochen lang nur Sturmgewehre und danach nur Bauwerke.
 */
function warleek_item_reihenfolge( array $items ) {
	$nach_typ = array();
	foreach ( $items as $i ) { $nach_typ[ $i['typ'] ][] = $i; }
	$reihen = array();
	while ( $nach_typ ) {
		foreach ( array_keys( $nach_typ ) as $typ ) {
			$reihen[] = array_shift( $nach_typ[ $typ ] );
			if ( ! $nach_typ[ $typ ] ) { unset( $nach_typ[ $typ ] ); }
		}
	}
	return $reihen;
}

/**
 * Erscheint der Eintrag sofort statt in der Warteschlange?
 *
 * **Zwei Bedeutungen, die nicht dasselbe sind:** `start` heißt „im Spiel ohne
 * Freischaltung verfügbar" und steht so auch im Text des Eintrags. `sofort`
 * heißt nur „nicht terminieren". Season-2-Inhalte sind sofort zu
 * veröffentlichen, aber ganz sicher keine Startausrüstung – als beides über
 * `start` lief, behauptete der T-72 auf seiner Seite, er koste nichts.
 *
 * @param array $e Eintrag aus items.json.
 * @return bool
 */
function warleek_item_sofort( array $e ) {
	return ! empty( $e['start'] )
		|| ! empty( $e['sofort'] )
		|| warleek_item_ersetzt_zurueckgezogenen( (string) $e['slug'] );
}

/**
 * Ersetzt dieser Eintrag einen zurückgezogenen?
 *
 * **Warum das die Warteschlange überspringt.** Als das Spiel die UH-1Y in Z20
 * Lakota umbenannte, zog `retired.json` die alte Adresse zurück und leitete
 * auf die neue um. Die neue war aber ein *neuer* Eintrag und landete damit im
 * Veröffentlichungsplan – fünf bis zehn Einträge pro Tag. Ergebnis: Die
 * Weiterleitung funktionierte und zeigte auf einen 404, tagelang.
 *
 * Ein Eintrag, auf den eine Weiterleitung zeigt, ist kein neuer Inhalt,
 * sondern der Ersatz für einen, der schon draußen war. Er erscheint sofort.
 *
 * @param string $slug Slug des Eintrags.
 * @return bool
 */
function warleek_item_ersetzt_zurueckgezogenen( $slug ) {
	static $ziele = null;
	if ( null === $ziele ) {
		$ziele = array();
		foreach ( (array) warleek_content_json( 'retired' ) as $r ) {
			$ziel = trim( (string) ( $r['redirect'] ?? '' ), '/' );
			if ( str_starts_with( $ziel, 'datenbank/' ) ) { $ziele[ substr( $ziel, 10 ) ] = true; }
		}
	}
	return isset( $ziele[ $slug ] );
}

/**
 * Antwortkasten und FAQ eines Datenbank-Eintrags – aus den Feldern erzeugt.
 *
 * Warum erzeugt und nicht geschrieben: 172 Einträge von Hand mit Direktantworten
 * zu versehen, hieße 172 Gelegenheiten für einen Zahlendreher. Die Felder stehen
 * ohnehin in items.json; der Kasten formuliert sie nur aus.
 *
 * Zwei Grenzen, die bewusst gezogen sind:
 *
 * 1. **Höchstens drei Fragen.** Jede Datenblatt-Zeile als eigene Frage zu
 *    spiegeln, ergäbe fünf fast gleichlautende Paare auf 172 Seiten – sichtbar
 *    getemplatet und für niemanden eine Hilfe. Aufgenommen wird nur, was eine
 *    andere Formulierung liefert als die Tabelle.
 * 2. **Kein grammatisches Geschlecht.** „die AK-74“ gegen „der Ural“ lässt sich
 *    aus den Daten nicht ableiten, und ein falscher Artikel auf 172 Seiten fällt
 *    auf. Die Fragen sind deshalb so gebaut, dass sie ohne Artikel auskommen
 *    („Wie wird X freigeschaltet?“).
 *
 * @param array $e Eintrag aus items.json.
 * @return array{block: string, faq: string}
 */
function warleek_item_aeo( array $e ) {
	$name = (string) $e['title'];
	$f    = (array) ( $e['felder'] ?? array() );
	/*
	 * Gibt einen **Platzhalter** zurück, keinen Wert – aber nur, wenn das Feld
	 * belegt ist. Damit greifen alle Fallunterscheidungen weiter unten
	 * unverändert („gibt es einen Preis?“), und im gespeicherten Beitrag steht
	 * trotzdem `{preis}` statt `$1.200`. Aufgelöst wird beim Ausliefern, siehe
	 * `inc/item-werte.php`. Vorher stand der Preis hier ausgeschrieben und lief
	 * nach jedem Patch dem Datenblatt zwei Absätze weiter unten hinterher.
	 */
	$w    = function ( $key ) use ( $f ) {
		$roh = isset( $f[ $key ] ) ? trim( (string) $f[ $key ] ) : '';
		return '' === $roh ? '' : '{' . $key . '}';
	};

	$rolle   = $w( 'rolle' );
	$preis   = $w( 'preis' );
	$gebuehr = $w( 'freischaltkosten' );
	$frei    = $w( 'freischaltung' );
	$bau     = $w( 'baukosten' );
	$start   = ! empty( $e['start'] );

	/* --- Direktantwort: ein Satzgefüge aus genau den Werten, die da sind --- */
	$satz = $rolle ? sprintf( '%s – %s in WARDOGS.', $name, $rolle ) : sprintf( '%s in WARDOGS.', $name );

	$merkmale = array();
	foreach ( array( 'kaliber' => 'Kaliber %s', 'tempo' => 'Höchstgeschwindigkeit %s', 'sitze' => '%s Sitzplätze' ) as $key => $muster ) {
		$v = $w( $key );
		if ( '' !== $v ) { $merkmale[] = sprintf( $muster, $v ); }
	}
	if ( $merkmale ) { $satz .= ' ' . ucfirst( implode( ', ', $merkmale ) ) . '.'; }

	if ( $start && '' === $preis ) {
		$satz .= ' Von Anfang an verfügbar – ohne Freischaltung und ohne Kosten.';
	} elseif ( $start ) {
		/* Seit Season 2 gibt es Startausrüstung, die pro Leben Geld kostet: Die
		   AK-74 braucht keine Freischaltung mehr, schlägt aber mit $800 zu Buche.
		   „Ohne Kosten" wäre hier falsch. */
		$satz .= ' Von Anfang an freigeschaltet – ohne Gebühr, Preis ' . $preis . '.';
	} else {
		$kosten = array();
		if ( '' !== $preis ) { $kosten[] = 'Preis ' . $preis; }
		if ( '' !== $bau ) { $kosten[] = 'Baukosten ' . $bau; }
		if ( '' !== $frei ) { $kosten[] = 'Freischaltung: ' . $frei; }
		if ( '' !== $gebuehr ) { $kosten[] = 'einmalige Freischaltgebühr ' . $gebuehr; }
		if ( $kosten ) { $satz .= ' ' . ucfirst( implode( ', ', $kosten ) ) . '.'; }
	}
	$satz .= ' Stand: ' . warleek_item_stand( $e ) . ' · Early Access.';

	// Die Überschrift ist absichtlich keine Frage: Sie spiegelt, wie gesucht wird
	// („wardogs ak-74 preis“). Als Question wandert sie deshalb nicht ins FAQPage –
	// warleek_aeo_faq_ld() nimmt nur auf, was auf ein Fragezeichen endet.
	$titel = $name . ' in Wardogs: ' . ( $start ? 'Rolle und Werte' : 'Preis, Freischaltung und Werte' );
	$block = warleek_aeo_antwort_block( esc_html( $titel ), esc_html( $satz ) );

	/* --- Höchstens drei Fragen, jede mit eigener Formulierung --- */
	$paare = array();
	if ( '' !== $preis || '' !== $bau || '' !== $gebuehr || $start ) {
		if ( $start ) {
			$a = sprintf( '%s ist eine Startausrüstung: keine Freischaltung, keine Kosten.', $name );
		} else {
			$teile = array();
			if ( '' !== $preis ) { $teile[] = 'Der Preis liegt bei ' . $preis . '.'; }
			if ( '' !== $bau ) { $teile[] = 'Der Bau kostet ' . $bau . '.'; }
			if ( '' !== $gebuehr ) { $teile[] = 'Dazu kommt einmalig ' . $gebuehr . ' für die Freischaltung.'; }
			$a = implode( ' ', $teile );
		}
		$paare[] = array( sprintf( 'Was kostet %s in Wardogs?', $name ), $a );
	}
	if ( ! $start && '' !== $frei ) {
		// Ohne Präposition: Der Wert kann „Assault 3“ sein oder „mittlerer Hammer“ –
		// ein „über“ davor erzeugt bei der zweiten Form einen falschen Kasus.
		$a = rtrim( $frei, '.' ) . '.';
		$a = mb_strtoupper( mb_substr( $a, 0, 1 ) ) . mb_substr( $a, 1 );   // Satzanfang

		if ( '' !== $gebuehr ) { $a .= ' Die einmalige Gebühr beträgt ' . $gebuehr . '.'; }
		$paare[] = array( sprintf( 'Wie wird %s freigeschaltet?', $name ), $a );
	}
	// Die Rollenfrage nur, wenn die Rolle mehr sagt als die Kategorie. Bei einem
	// Bauwerk mit der Rolle „Bauwerk“ wäre die Antwort eine Tautologie – und 172
	// Seiten mit tautologischen FAQ-Paaren sind Füllmaterial, kein Inhalt.
	if ( '' !== $rolle && ! in_array( mb_strtolower( $rolle ), array( 'bauwerk', 'fahrzeug', 'waffe', 'ausrüstung', 'emplacement', 'wurfwaffe' ), true ) ) {
		$paare[] = array( sprintf( 'Welche Rolle hat %s in Wardogs?', $name ), rtrim( $rolle, '.' ) . '.' );
	}
	/*
	 * Eigene Fragen aus `items.json` hängen hinten an.
	 *
	 * Die drei oben entstehen aus den Feldern und treffen die häufigsten
	 * Suchen („Was kostet die MP5 in Wardogs?“). Was sie nicht können, ist
	 * abwägen: ob sich der Aufpreis gegenüber dem Nachbarn lohnt, wann man das
	 * Ding stehen lässt, warum Season 3 die Stufe verschoben hat. Solche
	 * Fragen stehen als `fragen: [{frage, antwort}]` am Eintrag.
	 *
	 * Reihenfolge mit Absicht: erst die Werte, dann die Einordnung. Wer nach
	 * dem Preis sucht, soll ihn nicht unter einer Abwägung finden.
	 */
	foreach ( (array) ( $e['fragen'] ?? array() ) as $eigen ) {
		$frage   = trim( (string) ( $eigen['frage'] ?? '' ) );
		$antwort = trim( (string) ( $eigen['antwort'] ?? '' ) );
		if ( '' !== $frage && '' !== $antwort ) { $paare[] = array( $frage, $antwort ); }
	}
	$paare = array_slice( $paare, 0, 6 );

	$faq = '';
	if ( $paare ) {
		$faq = '<h2 class="wl-faq-titel">Häufige Fragen</h2>';
		foreach ( $paare as $pa ) {
			$faq .= '<h3 class="wl-faq-frage">' . esc_html( $pa[0] ) . '</h3><p>' . esc_html( $pa[1] ) . '</p>';
		}
	}

	return array( 'block' => $block, 'faq' => $faq );
}

/** Beschreibung, Datenblatt und Querverweise je Eintrag. */
function warleek_item_inhalt( array $e ) {
	// Die Beschreibung steht in items.json und ist je Eintrag geschrieben –
	// Freischaltung, Kosten und wofür man das Ding überhaupt nimmt. Fehlt sie,
	// bleibt wenigstens ein Satz aus den Feldern übrig.
	$text = trim( (string) ( $e['text'] ?? '' ) );
	if ( '' !== $text ) {
		$satz = warleek_md_to_html( $text, false );
	} else {
		$f     = $e['felder'];
		$rolle = $f['rolle'] ?? '';
		$satz  = $rolle ? sprintf( '<p><strong>%s</strong> – %s in WARDOGS.</p>', esc_html( $e['title'] ), esc_html( $rolle ) ) : sprintf( '<p><strong>%s</strong> in WARDOGS.</p>', esc_html( $e['title'] ) );
	}

	$guides = array(
		'waffe'       => array( '/guides/wardogs-waffen-kaufen/' => 'Waffen kaufen: der sinnvolle Pfad', '/guides/wardogs-gewichtsklassen/' => 'Gewichtsklassen', '/guides/wardogs-zeroing/' => 'Zeroing und Ballistik' ),
		'fahrzeug'    => array( '/guides/wardogs-logistik-fahrzeuge/' => 'Welches Fahrzeug für welche Fracht', '/guides/fahrzeuge-ohne-teamkill/' => 'Fahren und fliegen ohne Teamkill', '/guides/wardogs-panzer-knacken/' => 'Panzer knacken' ),
		'emplacement' => array( '/guides/wardogs-flugabwehr/' => 'Flugabwehr bauen und umgehen', '/guides/wardogs-fob-verteidigen/' => 'FOB verteidigen' ),
		'bauwerk'     => array( '/guides/wardogs-support-bauen/' => 'Support und Hammer: was womit', '/guides/fob-bauen-schritt-fuer-schritt/' => 'FOB bauen Schritt für Schritt' ),
	);
	$links = '';
	foreach ( $guides[ $e['typ'] ] ?? array() as $url => $label ) {
		$links .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
	}

	$aeo = warleek_item_aeo( $e );

	return "\n" . $aeo['block'] . "\n" . $satz . "\n"
		. '[warleek_item_stand]' . "\n"
		. '[warleek_datenblatt]' . "\n"
		. '[warleek_item_gruppe]' . "\n"
		. ( $aeo['faq'] ? $aeo['faq'] . "\n" : '' )
		. ( $links ? '<h2>Dazu passend</h2><ul>' . $links . '</ul>' . "\n" : '' )
		. '[warleek_item_verlauf]' . "\n"
		. '[warleek_item_herkunft]' . "\n";
}

/**
 * Stand der Werte eines Eintrags, als Monatsangabe für den Fließtext.
 *
 * Zwei Stellen der Eintragsseite nennen ihn – die Direktantwort oben und der
 * Hinweis unter dem Text –, und sie müssen dasselbe sagen. Vorher stand oben
 * „Oktober 2026" und unten „September 2026", beides hart verdrahtet.
 *
 * Abgeleitet wird er aus den Quellen des Eintrags: Wer die Season-2-Patch-Notes
 * nennt, trägt Werte aus Season 2.
 *
 * @param array $e Eintrag aus items.json.
 * @return string
 */
function warleek_item_stand( array $e ) {
	// Von der juengsten Season abwaerts pruefen: Ein Eintrag traegt oft mehrere
	// Patch Notes als Quelle, und gelten soll die neueste davon.
	$seasons = array(
		'Season 03 Patch Notes' => 'November 2026 (Season 3)',
		'Season 02 Patch Notes' => 'Oktober 2026 (Season 2)',
	);
	foreach ( $seasons as $nadel => $stand ) {
		foreach ( (array) ( $e['quellen'] ?? array() ) as $q ) {
			if ( false !== strpos( (string) $q, $nadel ) ) { return $stand; }
		}
	}
	return 'Oktober 2026';
}

/**
 * Datenbank-Einträge anlegen – neue terminiert, vorhandene nur aktualisiert.
 *
 * Neue Einträge bekommen `future` und einen Termin; was schon veröffentlicht ist,
 * bleibt veröffentlicht. So lässt sich der Schritt beliebig oft laufen, ohne den
 * Plan durcheinanderzubringen.
 */
/**
 * Wertänderungen eines Eintrags festhalten.
 *
 * Ein Early-Access-Spiel ändert Preise und Stufen mit jedem Patch. Ohne
 * Protokoll steht auf der Seite irgendwann eine Zahl, von der niemand mehr
 * weiß, seit wann sie gilt – und die alte ist spurlos weg. Hier wird jede
 * Änderung mit Datum und der zu diesem Zeitpunkt jüngsten Patch Note abgelegt.
 *
 * Die Patch Note ist bewusst als *zeitlich nächste* gekennzeichnet, nicht als
 * Ursache: Wir wissen nur, wann wir den neuen Wert eingespielt haben, nicht,
 * welcher Patch ihn verursacht hat.
 *
 * Beim ersten Anlegen eines Eintrags wird nichts protokolliert – da gibt es
 * keinen alten Wert, nur einen ersten.
 *
 * @param int   $id      Beitrag.
 * @param array $alt     Werte vor dem Schreiben (Feld => Wert).
 * @param array $neu     Werte, die geschrieben werden.
 * @return int Zahl der festgehaltenen Änderungen.
 */
function warleek_item_verlauf_merken( $id, array $alt, array $neu ) {
	$felder = warleek_item_felder();
	$leer   = true;
	foreach ( $alt as $wert ) { if ( '' !== (string) $wert ) { $leer = false; break; } }
	if ( $leer ) { return 0; }   // frisch angelegt: kein Vorher

	$aenderungen = array();
	foreach ( $felder as $key => $def ) {
		$a = (string) ( $alt[ $key ] ?? '' );
		$n = (string) ( $neu[ $key ] ?? '' );
		if ( $a === $n ) { continue; }
		$aenderungen[] = array( 'feld' => $key, 'alt' => $a, 'neu' => $n );
	}
	if ( ! $aenderungen ) { return 0; }

	$patch = get_posts( array( 'post_type' => 'patchnote', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids' ) );

	// Achtung: `(array) ''` ergibt array( '' ), nicht ein leeres Array – ein
	// fehlendes Meta würde sonst als erster, leerer Schritt mitgezählt.
	$verlauf   = get_post_meta( $id, '_warleek_verlauf', true );
	$verlauf   = is_array( $verlauf ) ? array_values( array_filter( $verlauf, 'is_array' ) ) : array();
	$verlauf[] = array(
		'zeit'        => current_time( 'mysql' ),
		'patch'       => $patch ? (int) $patch[0] : 0,
		'aenderungen' => $aenderungen,
	);
	// Nur die jüngsten Einträge behalten – eine Seite ist kein Archiv.
	if ( count( $verlauf ) > 20 ) { $verlauf = array_slice( $verlauf, -20 ); }
	update_post_meta( $id, '_warleek_verlauf', $verlauf );

	/*
	 * Geänderte Werte sind eine Änderung am Beitrag – auch wenn kein Zeichen im
	 * Text anders ist, weil dort nur Platzhalter stehen. Werte liegen als
	 * Meta-Felder, und `update_post_meta()` rührt `post_modified` nicht an.
	 * Ohne diesen Stups zeigten `dateModified`, `article:modified_time` und der
	 * Herkunftsnachweis weiter auf den Tag, an dem der Text entstand – und ein
	 * Preis von gestern sähe für Google ein Jahr alt aus.
	 */
	$jetzt = current_time( 'mysql' );
	wp_update_post( array(
		'ID'                => $id,
		'post_modified'     => $jetzt,
		'post_modified_gmt' => get_gmt_from_date( $jetzt ),
	) );

	warleek_log( sprintf( '%d Wertänderung(en) protokolliert: %s', count( $aenderungen ), get_post_field( 'post_name', $id ) ) );
	return count( $aenderungen );
}

/**
 * Die Vergleichsseiten anlegen: ein Begriff je Gruppe, mit geschriebenem Text.
 *
 * Quelle ist `content/_content/gruppen.json`. Der lange Text steht als
 * Markdown in der Term-Meta und nicht in der Term-Beschreibung – WordPress
 * filtert die je nach Benutzerrecht durch `wp_filter_kses` und macht aus einer
 * Tabelle einen Absatz. Die Beschreibung trägt die kurze Fassung, die in
 * Suchergebnissen landet.
 *
 * Wie bei Guides und Seiten gilt der Seed-Schutz: Was im Backend geändert
 * wurde, bleibt. Erkannt wird das an einem Fingerabdruck des zuletzt
 * eingespielten Textes.
 *
 * @param bool $force Auch überschreiben, was im Backend geändert wurde.
 * @return int Zahl der angelegten oder aktualisierten Gruppen.
 */
function warleek_seed_gruppen( $force = false ) {
	$gruppen = warleek_content_json( 'gruppen' );
	if ( ! $gruppen ) { return 0; }

	$anzahl = 0;
	foreach ( $gruppen as $g ) {
		$slug = sanitize_title( $g['slug'] ?? '' );
		$name = trim( (string) ( $g['name'] ?? '' ) );
		if ( '' === $slug || '' === $name ) { continue; }

		$vorhanden = term_exists( $slug, 'item-gruppe' );
		if ( $vorhanden ) {
			$term_id = (int) $vorhanden['term_id'];
		} else {
			$neu = wp_insert_term( $name, 'item-gruppe', array( 'slug' => $slug ) );
			if ( is_wp_error( $neu ) ) { continue; }
			$term_id = (int) $neu['term_id'];
		}

		$text  = (string) ( $g['text'] ?? '' );
		$marke = md5( $text . "\n" . (string) ( $g['beschreibung'] ?? '' ) . "\n" . (string) ( $g['titel'] ?? '' ) );
		$alt   = (string) get_term_meta( $term_id, '_warleek_gruppe_seed', true );
		$ist   = (string) get_term_meta( $term_id, '_warleek_gruppe_text', true );

		// Unberührt, wenn jemand den Text im Backend angefasst hat: Dann weicht
		// er vom zuletzt eingespielten ab, und der fremde Stand gewinnt.
		$bearbeitet = ( '' !== $ist && '' !== $alt && md5( $ist ) !== $alt );
		if ( $bearbeitet && ! $force ) { continue; }

		wp_update_term( $term_id, 'item-gruppe', array(
			'name'        => $name,
			'description' => wp_strip_all_tags( (string) ( $g['beschreibung'] ?? '' ) ),
		) );
		update_term_meta( $term_id, '_warleek_gruppe_text', $text );
		update_term_meta( $term_id, '_warleek_gruppe_titel', (string) ( $g['titel'] ?? '' ) );
		update_term_meta( $term_id, '_warleek_gruppe_seed', md5( $text ) );
		unset( $marke );
		$anzahl++;
	}
	warleek_log( sprintf( '%d Gruppen angelegt bzw. aktualisiert.', $anzahl ) );
	return $anzahl;
}

function warleek_step_items( $force = false ) {
	$items = warleek_content_json( 'items' );
	$media = (array) get_option( 'warleek_media_map', array() );
	if ( ! $items ) { return array( 'ok' => true, 'msg' => 'Keine items.json gefunden – übersprungen.' ); }

	// Fehlen Bilder, die dieser Schritt gleich zuweisen will, holt er sie selbst.
	// Sonst stehen nach einem Update neue Einträge ohne Bild da, bloß weil jemand
	// den Medien-Schritt nicht angekreuzt hat – und das sieht nach Fehler aus.
	$gebraucht = array();
	foreach ( $items as $e ) {
		$gebraucht[] = 'item-' . $e['slug'];
		if ( ! empty( $e['gruppe'] ) ) { $gebraucht[] = 'item-gruppe-' . $e['gruppe']; }
		$gebraucht[] = 'item-typ-' . $e['typ'];
	}
	$manifest = json_decode( (string) @file_get_contents( rtrim( (string) warleek_content_dir(), '/' ) . '/MANIFEST.json' ), true );
	$bekannt  = is_array( $manifest ) ? array_column( $manifest, 'use' ) : array();
	$fehlend  = array_diff( array_intersect( $gebraucht, $bekannt ), array_keys( $media ) );
	if ( $fehlend ) {
		warleek_log( sprintf( '%d Bilder fehlen in der Mediathek – werden nachgeholt.', count( $fehlend ) ) );
		$media = warleek_seed_media();
		update_option( 'warleek_media_map', $media, false );
	}

	$namen = array(
		'waffe'       => 'Waffen',
		'fahrzeug'    => 'Fahrzeuge',
		'emplacement' => 'Emplacements',
		'bauwerk'     => 'Bauwerke',
		'ausruestung' => 'Ausrüstung',
		'wurfwaffe'   => 'Wurfwaffen',
		'munition'    => 'Munition',
		'anbauteil'   => 'Anbauteile',
	);
	foreach ( $namen as $slug => $name ) {
		if ( ! term_exists( $slug, 'item-typ' ) ) { wp_insert_term( $name, 'item-typ', array( 'slug' => $slug ) ); }
	}

	warleek_seed_gruppen( (bool) $force );

	$reihen = warleek_item_reihenfolge( $items );

	// Einträge mit `start` sind ohne Freischaltung im Spiel verfügbar – sie
	// erscheinen sofort und belegen keinen Platz in der Warteschlange.
	// Der Rest wird terminiert; ändert sich der Plan, wird neu verteilt,
	// aber niemals etwas zurückgenommen, das schon veröffentlicht ist.
	$signatur = warleek_item_plan_signatur();

	$status = array();
	$warten = array();
	foreach ( $reihen as $e ) {
		$da = get_posts( array( 'post_type' => 'item', 'name' => $e['slug'], 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'posts_per_page' => 1, 'fields' => 'ids' ) );
		$id = $da ? (int) $da[0] : 0;
		$status[ $e['slug'] ] = $id ? array( 'id' => $id, 'status' => get_post_status( $id ), 'datum' => get_post_field( 'post_date', $id ) ) : null;
		if ( warleek_item_sofort( $e ) ) { continue; }
		// Alles, was noch wartet, wird gemeinsam neu verteilt – auch das bereits
		// Geplante. Sonst bekämen nachgelieferte Einträge einen eigenen Plan ab
		// morgen und stapelten sich auf die bestehenden Termine.
		if ( ! $id || 'future' === $status[ $e['slug'] ]['status'] ) { $warten[] = $e['slug']; }
	}
	$termine = $warten ? warleek_item_termine( count( $warten ) ) : array();
	$plan    = $warten ? array_combine( $warten, array_slice( $termine, 0, count( $warten ) ) ) : array();

	$neu = 0; $akt = 0; $sofort = 0; $umgeplant = 0; $ohne_bild = 0;
	foreach ( $reihen as $e ) {
		$inhalt = warleek_html_to_blocks( warleek_item_inhalt( $e ) );
		$da     = get_posts( array( 'post_type' => 'item', 'name' => $e['slug'], 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) );

		$daten = array(
			'post_title'   => $e['title'],
			'post_name'    => $e['slug'],
			'post_content' => $inhalt,
			'post_excerpt' => trim( (string) ( $e['felder']['rolle'] ?? '' ) ),
		);

		$vorhanden = $status[ $e['slug'] ] ?? null;
		$jetzt     = current_time( 'mysql' );

		if ( $vorhanden ) {
			$id = (int) $vorhanden['id'];
			$daten['ID'] = $id;
			if ( ! $force && isset( $daten['post_content'] ) && warleek_seed_behalten(
				$id, '_warleek_seed_hash',
				md5( (string) get_post_field( 'post_content', $id, 'raw' ) ),
				md5( (string) $daten['post_content'] )
			) ) {
				unset( $daten['post_content'] );
				warleek_log( 'Inhalt behalten (bearbeitet): ' . $e['slug'] );
			}
			if ( ! $force && isset( $daten['post_title'] ) && warleek_seed_behalten(
				$id, '_warleek_seed_titel',
				md5( (string) get_post_field( 'post_title', $id ) ),
				md5( (string) $daten['post_title'] )
			) ) {
				unset( $daten['post_title'] );
				warleek_log( 'Titel behalten (bearbeitet): ' . $e['slug'] );
			}
			if ( warleek_item_sofort( $e ) && 'future' === $vorhanden['status'] ) {
				$daten['post_status']   = 'publish';
				$daten['post_date']     = $jetzt;
				$daten['post_date_gmt'] = get_gmt_from_date( $jetzt );
				$sofort++;
				warleek_log( 'sofort veröffentlicht (ohne Freischaltung): ' . $e['slug'] );
			} elseif ( isset( $plan[ $e['slug'] ] ) && 'future' === $vorhanden['status'] ) {
				if ( $plan[ $e['slug'] ] !== $vorhanden['datum'] ) { $umgeplant++; }
				$daten['post_status']   = 'future';
				$daten['post_date']     = $plan[ $e['slug'] ];
				$daten['post_date_gmt'] = get_gmt_from_date( $plan[ $e['slug'] ] );
			}
			wp_update_post( wp_slash( $daten ) );
			$akt++;
		} else {
			$termin = warleek_item_sofort( $e ) ? $jetzt : ( $plan[ $e['slug'] ] ?? $jetzt );
			$daten['post_type']     = 'item';
			$daten['post_status']   = warleek_item_sofort( $e ) ? 'publish' : 'future';
			$daten['post_date']     = $termin;
			$daten['post_date_gmt'] = get_gmt_from_date( $termin );
			$id = wp_insert_post( wp_slash( $daten ) );
			if ( is_wp_error( $id ) || ! $id ) { continue; }
			warleek_seed_frisch( (int) $id );
			$neu++;
			if ( ! warleek_item_sofort( $e ) ) {
				warleek_log( sprintf( 'geplant für %s: %s', substr( $termin, 0, 16 ), $e['slug'] ) );
			} else {
				$sofort++;
				warleek_log( 'sofort veröffentlicht (ohne Freischaltung): ' . $e['slug'] );
			}
		}
		if ( isset( $daten['post_content'] ) ) {
			update_post_meta( $id, '_warleek_seed_hash', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
		}
		if ( isset( $daten['post_title'] ) ) {
			update_post_meta( $id, '_warleek_seed_titel', md5( (string) get_post_field( 'post_title', $id ) ) );
		}

		wp_set_object_terms( $id, $e['typ'], 'item-typ' );
		if ( ! empty( $e['gruppe'] ) ) { wp_set_object_terms( $id, $e['gruppe'], 'item-gruppe' ); }

		// Bild in drei Stufen: ein eigenes (`item-<slug>`), sonst das Bild der
		// Gruppe (`item-gruppe-<gruppe>`, etwa alle Scharfschützengewehre), sonst
		// das der Kategorie. Alles optional – ohne Datei bleibt der Eintrag bildlos,
		// was besser ist als ein erfundenes Bild, das den Gegenstand nicht zeigt.
		/*
		 * **Kein Kategoriebild mehr als Rückfallebene.**
		 *
		 * Die `item-typ-*`-Bilder sind Stimmungsbilder, keine
		 * Gegenstandsbilder: `item-typ-munition` zeigt ein gurtgefüttertes
		 * Maschinengewehr und stand damit auf allen elf Kalibern, auch auf
		 * `.45 Colt` – einer Revolverpatrone. `item-typ-wurfwaffe` zeigt eine
		 * aufgerissene Gebäudefassade und stand auf der Blendgranate, die
		 * nichts aufreißt.
		 *
		 * Das ist dieselbe Sorte kleiner Unwahrheit wie ein erfundener Wert:
		 * Die Seite behauptet, das sei der Gegenstand, und es stimmt nicht.
		 * Lieber kein Bild – die Karte zeigt dann einen schlichten Platzhalter
		 * mit der Kategorie, und man sieht auf einen Blick, dass noch eine
		 * Aufnahme fehlt.
		 *
		 * Die Gruppenbilder bleiben: Sie zeigen tatsächlich die Klasse
		 * (Helikopter, LKW, MG, Panzer, Panzerabwehr, Scharfschützengewehre,
		 * Sturmgewehre). Wer das Kategoriebild zurückhaben will, hängt sich an
		 * `warleek_item_bildsuche`.
		 */
		$bildsuche = array( 'item-' . $e['slug'] );
		if ( ! empty( $e['gruppe'] ) ) { $bildsuche[] = 'item-gruppe-' . $e['gruppe']; }
		$bildsuche = (array) apply_filters( 'warleek_item_bildsuche', $bildsuche, $e );
		$gesetzt = false;
		foreach ( $bildsuche as $schluessel ) {
			if ( ! empty( $media[ $schluessel ] ) ) { set_post_thumbnail( $id, (int) $media[ $schluessel ] ); $gesetzt = true; break; }
		}
		if ( ! $gesetzt ) {
			// Ein zuvor gesetztes **Kategoriebild** muss weg, sonst bliebe das
			// falsche Bild genau dort stehen, wo es schon hing. Nur das: Ein
			// von Hand gewähltes Bild wird nicht angefasst.
			$hing = (int) get_post_thumbnail_id( $id );
			$typbilder = array();
			foreach ( $media as $schluessel => $anhang ) {
				if ( str_starts_with( (string) $schluessel, 'item-typ-' ) ) { $typbilder[] = (int) $anhang; }
			}
			if ( $hing && in_array( $hing, $typbilder, true ) ) { delete_post_thumbnail( $id ); }
			$ohne_bild++;
		}
		// Datenblatt: im Backend korrigierte Werte behalten. Wer einen Preis von
		// Hand richtigstellt, soll ihn nicht beim nächsten Update zurückbekommen.
		$ist = array();
		foreach ( warleek_item_felder() as $key => $def ) { $ist[ $key ] = (string) get_post_meta( $id, 'item_' . $key, true ); }
		$geplant = array();
		foreach ( warleek_item_felder() as $key => $def ) { $geplant[ $key ] = (string) ( $e['felder'][ $key ] ?? '' ); }
		$halten = ! $force && warleek_seed_behalten(
			$id, '_warleek_seed_felder',
			md5( (string) wp_json_encode( $ist ) ),
			md5( (string) wp_json_encode( $geplant ) )
		);

		if ( $halten ) {
			warleek_log( 'Werte behalten (bearbeitet): ' . $e['slug'] );
		} else {
			// Vor dem Überschreiben festhalten, was sich ändert – sonst ist der
			// alte Wert weg, und niemand kann nachvollziehen, wann er galt.
			warleek_item_verlauf_merken( $id, $ist, $geplant );
			foreach ( warleek_item_felder() as $key => $def ) {
				$wert = (string) ( $e['felder'][ $key ] ?? '' );
				if ( '' === $wert ) { delete_post_meta( $id, 'item_' . $key ); } else { update_post_meta( $id, 'item_' . $key, $wert ); }
			}
			$neu_ist = array();
			foreach ( warleek_item_felder() as $key => $def ) { $neu_ist[ $key ] = (string) get_post_meta( $id, 'item_' . $key, true ); }
			update_post_meta( $id, '_warleek_seed_felder', md5( (string) wp_json_encode( $neu_ist ) ) );
		}
		// Herkunft und Prüfstand genauso schützen wie die Datenblatt-Werte: Wer im
		// Backend „im Spiel geprüft, 15.10.2026" einträgt, hat etwas getan, das die
		// mitgelieferte Datei nicht wissen kann. Das nächste Update darf diesen
		// Vermerk nicht auf „nein" zurücksetzen.
		$h_ist = array(
			'quellen'  => (string) get_post_meta( $id, '_warleek_quellen', true ),
			'geprueft' => (string) get_post_meta( $id, '_warleek_geprueft', true ),
		);
		$h_plan = array(
			// Zeilenweise, nicht „a | b": Seit den Season-2-Patch-Notes steht ein
			// senkrechter Strich im Quellentext selbst („WARDOGS | Season 02 Patch
			// Notes"), und der Trenner zerlegte die Angabe mitten im Titel.
			'quellen'  => implode( "\n", (array) ( $e['quellen'] ?? array() ) ),
			'geprueft' => (string) ( $e['geprueft'] ?? 'nein' ),
		);
		$h_halten = ! $force && warleek_seed_behalten(
			$id, '_warleek_seed_herkunft',
			md5( (string) wp_json_encode( $h_ist ) ),
			md5( (string) wp_json_encode( $h_plan ) )
		);
		if ( $h_halten ) {
			warleek_log( 'Prüfstand behalten (bearbeitet): ' . $e['slug'] );
		} else {
			update_post_meta( $id, '_warleek_quellen', $h_plan['quellen'] );
			update_post_meta( $id, '_warleek_geprueft', $h_plan['geprueft'] );
			update_post_meta( $id, '_warleek_seed_herkunft', md5( (string) wp_json_encode( $h_plan ) ) );
		}

		$typname = $namen[ $e['typ'] ] ?? '';
		warleek_set_seo( $id, array(
			'title'       => sprintf( 'Wardogs %s – Werte auf Deutsch | Warleek', $e['title'] ),
			'description' => warleek_seo_kuerzen( sprintf(
				'%s in Wardogs: %s%sAlle Werte auf Deutsch, für Spieler in Deutschland, Österreich und der Schweiz.',
				$e['title'],
				$e['felder']['rolle'] ?? $typname,
				! empty( $e['felder']['preis'] ) ? ', ' . warleek_item_wert( 'preis', $e['felder']['preis'] ) . '. ' : '. '
			) ),
		), false, $force );
	}

	// Umbenannte oder gestrichene Einträge aufräumen: nur solche, die wir selbst
	// angelegt haben (`_warleek_seed_hash`), die nicht mehr mitgeliefert werden und
	// noch nicht veröffentlicht sind. Veröffentlichtes und von Hand Angelegtes
	// bleibt unangetastet.
	$aktuelle = array();
	foreach ( $reihen as $e ) { $aktuelle[ $e['slug'] ] = true; }
	$verwaist = 0;
	foreach ( get_posts( array( 'post_type' => 'item', 'post_status' => 'future', 'posts_per_page' => -1 ) ) as $p ) {
		if ( isset( $aktuelle[ $p->post_name ] ) ) { continue; }
		if ( ! get_post_meta( $p->ID, '_warleek_seed_hash', true ) ) { continue; }
		wp_trash_post( $p->ID );
		$verwaist++;
		warleek_log( 'nicht mehr mitgeliefert, in den Papierkorb: ' . $p->post_name );
	}

	update_option( 'warleek_items_plan', $signatur, false );

	list( $min, $max ) = warleek_item_pro_tag();
	$geplant = count( get_posts( array( 'post_type' => 'item', 'post_status' => 'future', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	$live    = count( get_posts( array( 'post_type' => 'item', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	$msg     = sprintf( '%d neu, %d aktualisiert', $neu, $akt );
	if ( $sofort )    { $msg .= sprintf( ', %d sofort veröffentlicht', $sofort ); }
	if ( $umgeplant ) { $msg .= sprintf( ', %d umgeplant', $umgeplant ); }
	if ( $verwaist )  { $msg .= sprintf( ', %d verwaiste zurückgezogen', $verwaist ); }
	if ( $ohne_bild ) { $msg .= sprintf( ', %d ohne Bild', $ohne_bild ); }
	$msg .= sprintf( ' – %d veröffentlicht, %d in der Warteschlange (%d–%d pro Tag).', $live, $geplant, $min, $max );
	return array( 'ok' => true, 'msg' => $msg );
}

/* ===================================================================== Schritte */
/**
 * Alle Installationsschritte in Ausführungsreihenfolge.
 * Jeder Schritt läuft für sich (AJAX) – so gibt es auf Shared Hosting keine Timeouts.
 *
 * @return array slug => array{label, callback, description}
 */
function warleek_install_steps() {
	return array(
		'plugins' => array(
			'label'       => 'SEO-Plugin installieren',
			'description' => 'Installiert und aktiviert Rank Math SEO (Sitemap, Meta-Titel, Schema).',
			'callback'    => 'warleek_step_plugins',
		),
		'media' => array(
			'label'       => 'Bilder & Video in die Mediathek',
			'description' => 'Importiert Key-Visuals, Guide-Bilder, Logo-Varianten, Favicon und den Hero-Loop.',
			'callback'    => 'warleek_step_media',
			'force'       => 'Ersetzt vorhandene Bilddateien durch die mitgelieferte Fassung – gleiche Mediathek-Einträge, neuer Inhalt.',
		),
		'pages' => array(
			'label'       => 'Seiten anlegen',
			'description' => 'Startseite, Partner-Seite, Spiel-Hub mit sechs Themenseiten, About us, Impressum, Datenschutz.',
			'callback'    => 'warleek_step_pages',
			'force'       => 'Setzt alle Seitentexte auf die Auslieferung zurück. Eigene Änderungen gehen verloren.',
		),
		'guides' => array(
			'label'       => 'Guides anlegen',
			'description' => 'Die mitgelieferten Guides samt Themen-Taxonomie.',
			'callback'    => 'warleek_step_guides',
			'force'       => 'Setzt alle Guide-Texte auf die Auslieferung zurück. Eigene Änderungen gehen verloren.',
		),
		'retire' => array(
			'label'       => 'Alte Seiten zurückziehen',
			'description' => 'Verschiebt Seiten, die es nicht mehr gibt, in den Papierkorb und legt eine 301-Weiterleitung auf das neue Ziel an.',
			'callback'    => 'warleek_step_retire',
		),
		'items' => array(
			'label'       => 'Datenbank anlegen',
			'description' => 'Legt Waffen, Fahrzeuge, Emplacements und Bauwerke an. Was im Spiel ohne Freischaltung verfügbar ist, erscheint sofort; der Rest terminiert, fünf bis zehn pro Tag.',
			'callback'    => 'warleek_step_items',
			'force'       => 'Schreibt alle Beschreibungen neu. Veröffentlichungstermine und bereits veröffentlichte Einträge bleiben.',
		),
		'partners' => array(
			'label'       => 'Partner anlegen',
			'description' => 'Legt die mitgelieferten Partner-Einträge an (später im Backend unter „Partner" pflegbar).',
			'callback'    => 'warleek_step_partners',
		),
		'autoren' => array(
			'label'       => 'Autorenrollen anlegen',
			'description' => 'Legt die Redaktionsrollen an, unter denen die Guides erscheinen (AdminLeek, LogisticLeek, MedicLeek …).',
			'callback'    => 'warleek_step_autoren',
			'force'       => 'Überschreibt Beschreibungstexte der Rollen, auch wenn sie im Backend geändert wurden.',
		),
		'nav' => array(
			'label'       => 'Navigation & Startseite',
			'description' => 'Haupt- und Footer-Menü, Startseite, Website-Logo, Favicon, Permalinks.',
			'callback'    => 'warleek_step_nav',
		),
		'blog' => array(
			'label'       => 'Blog anlegen',
			'description' => 'Legt die Blogbeiträge an und richtet die Blog-Seite ein. Beiträge mit künftigem Datum erscheinen von selbst.',
			'callback'    => 'warleek_step_blog',
			'force'       => 'Schreibt alle Beiträge neu. Veröffentlichungstermine und bereits veröffentlichte Beiträge bleiben.',
		),
		'patchnotes' => array(
			'label'       => 'Patch Notes von Steam holen',
			'description' => 'Erster Sync der offiziellen WARDOGS-Updates; danach stündlich automatisch.',
			'callback'    => 'warleek_step_patchnotes',
			'force'       => 'Holt alle Patch Notes neu von Steam, auch unveränderte.',
		),
		'translate' => array(
			'label'       => 'Patch Notes übersetzen',
			'description' => 'Holt die deutsche Fassung samt Kurzfassung über die Claude-API. Ohne API-Schlüssel wird der Schritt übersprungen.',
			'callback'    => 'warleek_step_translate',
			'force'       => 'Übersetzt alle Patch Notes neu – kostet API-Guthaben.',
		),
	);
}

/** Rank Math installieren und aktivieren (idempotent). */
function warleek_step_plugins( $force = false ) {
	warleek_require_plugin_api();
	$slug = 'seo-by-rank-math';
	$file = $slug . '/rank-math.php';
	if ( is_plugin_active( $file ) ) { return array( 'ok' => true, 'msg' => 'Rank Math ist bereits aktiv.' ); }
	// WP-CLI läuft ohne angemeldeten Benutzer – dort greift die Rechteprüfung der Kommandozeile.
	$is_cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! $is_cli && ! current_user_can( 'install_plugins' ) ) { return array( 'ok' => false, 'msg' => 'Keine Berechtigung zum Installieren von Plugins.' ); }
	if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) { return array( 'ok' => false, 'msg' => 'Der Server erlaubt keine Plugin-Installation (DISALLOW_FILE_MODS). Rank Math bitte manuell installieren.' ); }

	if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		if ( ! class_exists( 'WP_Ajax_Upgrader_Skin' ) ) { require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php'; }
		if ( ! function_exists( 'request_filesystem_credentials' ) ) { require_once ABSPATH . 'wp-admin/includes/template.php'; }
		$api = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
		if ( is_wp_error( $api ) ) { return array( 'ok' => false, 'msg' => 'Rank Math konnte nicht geladen werden: ' . $api->get_error_message() ); }
		$skin     = class_exists( 'WP_Ajax_Upgrader_Skin' ) ? new WP_Ajax_Upgrader_Skin() : new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $api->download_link );
		if ( is_wp_error( $result ) || ! $result ) { return array( 'ok' => false, 'msg' => 'Installation fehlgeschlagen. Bitte Rank Math manuell installieren.' ); }
	}
	$activated = activate_plugin( $file, '', false, true ); // silent: keine Aktivierungs-Hooks mit Redirect
	if ( is_wp_error( $activated ) ) { return array( 'ok' => false, 'msg' => 'Aktivierung fehlgeschlagen: ' . $activated->get_error_message() ); }
	// Rank Math nicht in seinen Setup-Assistenten springen lassen – der Nutzer startet ihn selbst.
	delete_transient( '_rank_math_activation_redirect' );
	delete_option( 'rank_math_activate_redirect' );
	return array( 'ok' => true, 'msg' => 'Rank Math installiert und aktiviert.' );
}

function warleek_step_media( $force = false ) {
	$before  = count( (array) get_option( 'warleek_media_map', array() ) );
	$ersetzt = 0;
	$map     = warleek_seed_media( '', (bool) $force, $ersetzt );
	update_option( 'warleek_media_map', $map, false );
	$msg = sprintf( '%d Medien in der Mediathek (%d neu', count( $map ), max( 0, count( $map ) - $before ) );
	$msg .= $force ? sprintf( ', %d ersetzt).', $ersetzt ) : ').';
	return array( 'ok' => (bool) $map, 'msg' => $msg, 'data' => array( 'media' => count( $map ) ) );
}

function warleek_step_pages( $force = false ) {
	$media = (array) get_option( 'warleek_media_map', array() );
	if ( ! $media ) { $media = warleek_seed_media(); update_option( 'warleek_media_map', $media, false ); }
	if ( ! $media ) { return array( 'ok' => false, 'msg' => 'Medien fehlen – bitte zuerst den Medien-Schritt ausführen.' ); }
	$pages = warleek_content_json( 'pages' );
	$site  = warleek_content_json( 'site' );
	if ( ! $pages ) { return array( 'ok' => false, 'msg' => 'Keine Seiteninhalte gefunden (content/_content/pages.json fehlt).' ); }
	$ids = warleek_seed_pages( $pages, $media, $site, $force );
	update_option( 'warleek_page_ids', $ids, false );
	return array( 'ok' => true, 'msg' => sprintf( '%d Seiten angelegt bzw. aktualisiert.', count( $ids ) ) );
}

function warleek_step_guides( $force = false ) {
	$media = (array) get_option( 'warleek_media_map', array() );
	if ( ! $media ) { $media = warleek_seed_media(); update_option( 'warleek_media_map', $media, false ); }
	$guides = warleek_content_json( 'guides' );
	$site   = warleek_content_json( 'site' );
	if ( ! $guides ) { return array( 'ok' => false, 'msg' => 'Keine Guides gefunden (content/_content/guides.json fehlt).' ); }
	warleek_seed_guides( $guides, $media, $site, $force );
	return array( 'ok' => true, 'msg' => sprintf( '%d Guides angelegt bzw. aktualisiert.', count( $guides ) ) );
}

/**
 * Seiten, die es in dieser Version nicht mehr gibt, sauber stilllegen:
 * Papierkorb statt Löschen (nichts geht verloren) plus 301 auf das neue Ziel,
 * damit keine verwaisten, aber crawlbaren Seiten zurückbleiben.
 */
function warleek_step_retire( $force = false ) {
	$retired = warleek_content_json( 'retired' );
	if ( ! $retired ) { return array( 'ok' => true, 'msg' => 'Nichts zurückzuziehen.' ); }
	$map     = (array) get_option( 'warleek_redirects', array() );
	$trashed = 0;
	foreach ( $retired as $r ) {
		$slug   = sanitize_title( $r['slug'] ?? '' );
		if ( ! $slug ) { continue; }
		$target = $r['redirect'] ?? '/';
		/*
		 * Zurückziehen gilt nicht nur für Seiten. Als das Spiel die UH-1Y in
		 * Z20 Lakota umbenannte, entstand ein zweiter Datenbank-Eintrag statt
		 * einer Umbenennung – derselbe Helikopter stand zweimal drin. Der alte
		 * gehört in den Papierkorb und seine Adresse auf den neuen Eintrag.
		 */
		$typ    = sanitize_key( $r['typ'] ?? 'page' );
		$parent = 0;
		if ( ! empty( $r['parent'] ) ) {
			$pp = get_posts( array( 'post_type' => 'page', 'name' => sanitize_title( $r['parent'] ), 'post_status' => 'any', 'posts_per_page' => 1 ) );
			if ( $pp ) { $parent = (int) $pp[0]->ID; }
		}
		$suche = array( 'post_type' => $typ, 'name' => $slug, 'post_status' => 'any', 'posts_per_page' => 1 );
		if ( 'page' === $typ ) { $suche['post_parent'] = $parent; }
		$found = get_posts( $suche );
		if ( $found ) {
			$post = $found[0];

			/*
			 * `"loeschen": true` – endgültig statt Papierkorb, **ohne** Umleitung.
			 *
			 * Gedacht für den Fall, dass dieselbe Adresse gleich wieder gebraucht
			 * wird: Ein Eintrag, der im Backend von Hand angelegt wurde, trägt
			 * keine Seed-Marke und gilt dem Installer deshalb als bearbeitet –
			 * er würde ihn nie überschreiben. Im Papierkorb blockiert er die
			 * Adresse weiter, und der neue Beitrag bekäme eine `-2`. Genau so
			 * sind die neun Dubletten in der Datenbank entstanden. Die
			 * Umleitung bleibt hier aus: Der Schritt `items` legt die Adresse
			 * gleich danach neu an, eine Umleitung zeigte auf sich selbst.
			 */
			if ( ! empty( $r['loeschen'] ) ) {
				wp_delete_post( $post->ID, true );
				$trashed++;
				warleek_log( 'endgültig gelöscht: ' . $slug );
				continue;
			}

			$map[ trailingslashit( wp_make_link_relative( get_permalink( $post ) ) ) ] = $target;
			if ( 'trash' !== $post->post_status ) { wp_trash_post( $post->ID ); $trashed++; warleek_log( 'zurückgezogen: ' . $slug ); }
		}
		// Weiterleitung auch dann hinterlegen, wenn die Seite hier nie existiert hat –
		// externe Links und der Google-Index kennen die alte Adresse trotzdem.
		$map[ '/' . $slug . '/' ] = $target;
		if ( ! empty( $r['parent'] ) ) { $map[ '/' . sanitize_title( $r['parent'] ) . '/' . $slug . '/' ] = $target; }
	}
	update_option( 'warleek_redirects', $map, false );
	return array( 'ok' => true, 'msg' => sprintf( '%d Seiten in den Papierkorb, %d Weiterleitungen hinterlegt.', $trashed, count( $map ) ) );
}

/** Mitgelieferte Partner anlegen (idempotent über den Slug). */
function warleek_step_partners( $force = false ) {
	$partners = warleek_content_json( 'partners' );
	if ( ! $partners ) { return array( 'ok' => true, 'msg' => 'Keine Partner mitgeliefert.' ); }
	$media = (array) get_option( 'warleek_media_map', array() );
	$n     = 0;
	foreach ( $partners as $i => $p ) {
		$id = warleek_upsert_post( array(
			'post_title'   => $p['title'],
			'post_name'    => $p['slug'],
			'post_content' => $p['text'] ?? '',
			'menu_order'   => (int) ( $p['order'] ?? ( $i + 1 ) ),
		), 'partner' );
		if ( ! $id ) { continue; }
		update_post_meta( $id, 'partner_url', esc_url_raw( $p['url'] ?? '' ) );
		update_post_meta( $id, 'partner_platform', sanitize_text_field( $p['platform'] ?? 'discord' ) );
		update_post_meta( $id, 'partner_tag', sanitize_text_field( $p['tag'] ?? '' ) );
		update_post_meta( $id, 'partner_featured', ! empty( $p['featured'] ) );
		$key = $p['image'] ?? 'partner-placeholder';
		if ( ! empty( $media[ $key ] ) ) { set_post_thumbnail( $id, $media[ $key ] ); }
		$n++;
	}
	return array( 'ok' => true, 'msg' => sprintf( '%d Partner angelegt bzw. aktualisiert.', $n ) );
}

/**
 * Redaktionsrollen anlegen (AdminLeek, LogisticLeek …).
 *
 * Bilder sind optional: Eine Rolle ohne Porträt ist besser als ein erzeugtes
 * Gesicht, das es nicht gibt.
 */
function warleek_step_autoren( $force = false ) {
	$autoren = warleek_content_json( 'autoren' );
	if ( ! $autoren ) { return array( 'ok' => true, 'msg' => 'Keine Autorenrollen mitgeliefert.' ); }
	$media = (array) get_option( 'warleek_media_map', array() );
	$n     = 0;
	foreach ( $autoren as $i => $a ) {
		$id = warleek_upsert_post( array(
			'post_title'   => $a['title'],
			'post_name'    => $a['slug'],
			'post_content' => warleek_html_to_blocks( warleek_md_to_html( (string) ( $a['text'] ?? '' ), false ) ),
			'post_excerpt' => (string) ( $a['excerpt'] ?? '' ),
			'menu_order'   => (int) ( $a['order'] ?? ( $i + 1 ) ),
		), 'autor', 0, $force );
		if ( ! $id ) { continue; }
		update_post_meta( $id, 'autor_rolle', sanitize_text_field( $a['rolle'] ?? '' ) );
		update_post_meta( $id, 'autor_schwerpunkt', sanitize_text_field( $a['schwerpunkt'] ?? '' ) );
		$key = $a['image'] ?? ( 'autor-' . $a['slug'] );
		if ( ! empty( $media[ $key ] ) ) { set_post_thumbnail( $id, $media[ $key ] ); }
		$n++;
	}
	return array( 'ok' => true, 'msg' => sprintf( '%d Autorenrollen angelegt bzw. aktualisiert.', $n ) );
}

function warleek_step_nav( $force = false ) {
	$nav   = warleek_content_json( 'nav' );
	$media = (array) get_option( 'warleek_media_map', array() );
	if ( ! $media ) { $media = warleek_seed_media(); update_option( 'warleek_media_map', $media, false ); }
	$site  = warleek_content_json( 'site' );
	if ( $nav ) { warleek_seed_nav( $nav ); }
	if ( ! empty( $site['title'] ) ) { update_option( 'blogname', $site['title'] ); }
	if ( ! empty( $site['tagline'] ) ) { update_option( 'blogdescription', $site['tagline'] ); }
	$front = (int) ( ( (array) get_option( 'warleek_page_ids', array() ) )['startseite'] ?? 0 );
	if ( $front ) { update_option( 'show_on_front', 'page' ); update_option( 'page_on_front', $front ); }
	if ( ! empty( $media['logo-icon-png'] ) ) { update_option( 'site_logo', $media['logo-icon-png'] ); set_theme_mod( 'custom_logo', $media['logo-icon-png'] ); }
	if ( ! empty( $media['favicon'] ) ) { update_option( 'site_icon', $media['favicon'] ); }
	if ( ! empty( $media['og-default'] ) ) { update_option( 'warleek_og_default_id', $media['og-default'] ); }
	/*
	 * Blogbeiträge bekommen ein Präfix, Guides und Datenbank nicht.
	 *
	 * `permalink_structure` gilt nur für gewöhnliche Beiträge – die eigenen
	 * Beitragstypen tragen ihr eigenes `rewrite['slug']` (guides, datenbank,
	 * patch-notes) und sind davon unberührt. Ohne Präfix lägen Beiträge auf
	 * der obersten Ebene und könnten mit Seiten kollidieren: Ein Beitrag mit
	 * dem Slug „community" würde die Seite gleichen Namens verdrängen.
	 *
	 * Nebeneffekt, der uns entgegenkommt: Mit einem festen Präfix baut
	 * WordPress die Rewrite-Regeln nicht mehr „verbose" – Seiten werden
	 * zuerst aufgelöst, und die Mehrdeutigkeit entfällt ganz.
	 */
	if ( WARLEEK_PERMALINKS !== get_option( 'permalink_structure' ) ) {
		update_option( 'permalink_structure', WARLEEK_PERMALINKS );
	}
	update_option( 'timezone_string', get_option( 'timezone_string' ) ?: 'Europe/Berlin' );
	flush_rewrite_rules( false );
	return array( 'ok' => true, 'msg' => 'Menüs, Startseite, Logo, Favicon und Permalinks gesetzt.' );
}

function warleek_step_patchnotes( $force = false ) {
	if ( ! function_exists( 'warleek_sync_patchnotes' ) ) { return array( 'ok' => false, 'msg' => 'Sync-Modul nicht geladen.' ); }
	$r = warleek_sync_patchnotes( (bool) $force );
	if ( $r['error'] ) { return array( 'ok' => false, 'msg' => 'Steam nicht erreichbar: ' . $r['error'] . ' – der stündliche Sync versucht es erneut.' ); }
	return array( 'ok' => true, 'msg' => sprintf( '%d neu, %d aktualisiert, %d unverändert.', $r['created'], $r['updated'], $r['skipped'] ) );
}

/** Nachträglich übersetzen, was beim Sync englisch geblieben ist. */
function warleek_step_translate( $force = false ) {
	if ( ! function_exists( 'warleek_translate_enabled' ) || ! warleek_translate_enabled() ) {
		return array( 'ok' => true, 'msg' => 'Übersprungen – kein API-Schlüssel hinterlegt (Einstellungen → Warleek).' );
	}
	$posts = get_posts( array( 'post_type' => 'patchnote', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC' ) );
	$done = 0; $failed = 0; $skipped = 0; $last = '';
	foreach ( $posts as $post ) {
		$src = get_post_meta( $post->ID, '_warleek_src_html', true );
		if ( ! $src ) { $skipped++; continue; }
		$res = warleek_maybe_translate( get_post_meta( $post->ID, '_warleek_src_title', true ) ?: $post->post_title, $src, $post->ID, $force );
		if ( is_wp_error( $res ) ) {
			if ( 'warleek_tr_budget' === $res->get_error_code() ) { break; }
			$last = $res->get_error_message(); $failed++; warleek_store_translation( $post->ID, null, $last ); continue;
		}
		if ( ! $res ) { $skipped++; continue; }
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_title' => $res['title'], 'post_content' => $res['html'] ) ) );
		warleek_store_translation( $post->ID, $res );
		// Mehr Aufrufe als Stücke heißt: Mindestens ein Stück musste nachgebessert
		// oder geteilt werden. Das kostet Guthaben und gehört ins Protokoll.
		$teile_n = (int) ( $res['teile'] ?? 1 );
		$ruf_n   = (int) ( $res['aufrufe'] ?? $teile_n );
		warleek_log( 'übersetzt: ' . $res['title']
			. ( $teile_n > 1 ? sprintf( ' (%d Stücke', $teile_n ) : '' )
			. ( $teile_n > 1 && $ruf_n > $teile_n ? sprintf( ', %d Anfragen – mit Nachbesserung', $ruf_n ) : '' )
			. ( $teile_n > 1 ? ')' : '' ) );
		$done++;
	}
	return array( 'ok' => 0 === $failed, 'msg' => sprintf( '%d übersetzt, %d unverändert, %d fehlgeschlagen.%s', $done, $skipped, $failed, $last ? ' Zuletzt: ' . $last : '' ) );
}

/** Einen Schritt ausführen (mit Speicher-/Zeitpuffer für Shared Hosting). */
function warleek_run_step( $slug, $force = false ) {
	$steps = warleek_install_steps();
	if ( empty( $steps[ $slug ] ) ) { return array( 'ok' => false, 'msg' => 'Unbekannter Schritt: ' . $slug ); }
	@set_time_limit( 300 );
	wp_raise_memory_limit( 'image' );
	warleek_log();            // Protokoll leeren
	ob_start();               // Sicherheitsnetz: nichts darf in die JSON-Antwort laufen
	try {
		$res = call_user_func( $steps[ $slug ]['callback'], $force );
	} catch ( Throwable $e ) {
		$res = array( 'ok' => false, 'msg' => 'Abbruch: ' . $e->getMessage() );
	}
	$stray = trim( (string) ob_get_clean() );
	if ( $stray && ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) { $res['msg'] = ( $res['msg'] ?? '' ) . ' [Ausgabe: ' . mb_substr( wp_strip_all_tags( $stray ), 0, 200 ) . ']'; }
	$res['details'] = warleek_log();
	$log = (array) get_option( 'warleek_install_log', array() );
	$log[ $slug ] = array( 'time' => time(), 'ok' => ! empty( $res['ok'] ), 'msg' => $res['msg'] ?? '' );
	update_option( 'warleek_install_log', $log, false );
	if ( ! empty( $res['ok'] ) ) { update_option( 'warleek_installed_version', WARLEEK_CORE_VERSION, false ); }
	return $res;
}

/** Kompletter Durchlauf (WP-CLI / Fallback ohne JavaScript). */
function warleek_run_install( $force = false ) {
	$out = array();
	foreach ( array_keys( warleek_install_steps() ) as $slug ) { $out[ $slug ] = warleek_run_step( $slug, $force ); }
	return $out;
}

/** Zählt bereits importierte Warleek-Medien (unabhängig davon, ob die Map-Option existiert). */
function warleek_media_count() {
	$q = new WP_Query( array(
		'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1, 'fields' => 'ids',
		'meta_key' => '_warleek_asset_key', 'meta_compare' => 'EXISTS', 'no_found_rows' => false,
	) );
	return (int) $q->found_posts;
}

/* ===================================================================== Status */
/**
 * Statusübersicht für die Admin-Seite.
 *
 * @return array Liste aus label, ok, detail.
 */
function warleek_install_status() {
	warleek_require_plugin_api();
	$pages   = wp_count_posts( 'page' );
	$guides  = wp_count_posts( 'guide' );
	$notes   = wp_count_posts( 'patchnote' );
	$media   = warleek_media_count();
	$front   = (int) get_option( 'page_on_front' );
	$logo    = (int) get_option( 'site_logo' );
	$sync    = (int) get_option( 'warleek_sync_last_run', 0 );
	$links   = array_filter( array( warleek_opt( 'discord_url' ), warleek_opt( 'whatsapp_url' ), warleek_opt( 'telegram_url' ) ) );
	$rank    = is_plugin_active( 'seo-by-rank-math/rank-math.php' );
	return array(
		array( 'label' => 'Theme „Warleek“ aktiv', 'ok' => 'warleek' === get_template(), 'detail' => 'warleek' === get_template() ? 'aktiv' : 'anderes Theme aktiv' ),
		array( 'label' => 'Rank Math SEO', 'ok' => $rank, 'detail' => $rank ? 'aktiv' : 'nicht installiert' ),
		array( 'label' => 'Bilder & Video', 'ok' => $media >= 20, 'detail' => $media . ' Medien importiert' ),
		array( 'label' => 'Seiten', 'ok' => (int) $pages->publish >= 12, 'detail' => (int) $pages->publish . ' veröffentlicht' ),
		array( 'label' => 'Guides', 'ok' => (int) $guides->publish >= 6, 'detail' => (int) $guides->publish . ' veröffentlicht' ),
		array( 'label' => 'Partner', 'ok' => (int) wp_count_posts( 'partner' )->publish > 0, 'detail' => (int) wp_count_posts( 'partner' )->publish . ' angelegt' ),
		array( 'label' => 'Weiterleitungen', 'ok' => count( (array) get_option( 'warleek_redirects', array() ) ) > 0, 'detail' => count( (array) get_option( 'warleek_redirects', array() ) ) . ' alte URLs' ),
		array( 'label' => 'Patch Notes', 'ok' => (int) $notes->publish > 0, 'detail' => (int) $notes->publish . ' importiert' . ( $sync ? ', zuletzt ' . wp_date( 'd.m.Y H:i', $sync ) : '' ) ),
		array( 'label' => 'Übersetzung', 'ok' => function_exists( 'warleek_translate_enabled' ) && warleek_translate_enabled(), 'detail' => warleek_translated_count() ),
		array( 'label' => 'Startseite & Logo', 'ok' => $front && $logo, 'detail' => $front ? ( $logo ? 'gesetzt' : 'Logo fehlt' ) : 'Startseite fehlt' ),
		array( 'label' => 'Permalinks', 'ok' => WARLEEK_PERMALINKS === get_option( 'permalink_structure' ), 'detail' => get_option( 'permalink_structure' ) ?: 'Standard (Zahlen)' ),
		array( 'label' => 'Chat-Links', 'ok' => count( $links ) > 0, 'detail' => count( $links ) . ' von 3 gesetzt' ),
	);
}

/** Wie viele Patch Notes liegen auf Deutsch vor? */
function warleek_translated_count() {
	if ( ! function_exists( 'warleek_translate_enabled' ) ) { return 'Modul fehlt'; }
	if ( ! warleek_translate_enabled() ) { return 'aus – kein API-Schlüssel'; }
	$all = (int) wp_count_posts( 'patchnote' )->publish;
	$q   = new WP_Query( array( 'post_type' => 'patchnote', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_warleek_tr_hash', 'meta_compare' => 'EXISTS' ) );
	return sprintf( '%d von %d auf Deutsch', (int) $q->found_posts, $all );
}

/* ===================================================================== Admin */
function warleek_admin_menu() {
	$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1c-.6 0-1 .4-1 1v1.2c-1.7.4-3 2-3 3.8v8c0 2.2 1.8 4 4 4s4-1.8 4-4V7c0-1.9-1.3-3.4-3-3.8V2c0-.6-.4-1-1-1zm0 4.5c.8 0 1.5.7 1.5 1.5v3.2c-.5-.3-1-.4-1.5-.4s-1 .1-1.5.4V7c0-.8.7-1.5 1.5-1.5z"/></svg>' );
	add_menu_page( 'Warleek', 'Warleek', 'manage_options', 'warleek', 'warleek_render_admin_page', $icon, 58 );
	add_submenu_page( 'warleek', 'Installation', 'Installation', 'manage_options', 'warleek', 'warleek_render_admin_page' );
	add_submenu_page( 'warleek', 'Guides importieren', 'Guides importieren', 'manage_options', 'warleek-import', 'warleek_render_admin_page' );
	add_submenu_page( 'warleek', 'Verlinkung', 'Verlinkung', 'manage_options', 'warleek-autolink', 'warleek_render_admin_page' );
	add_submenu_page( 'warleek', 'Einstellungen', 'Einstellungen', 'manage_options', 'warleek-settings', 'warleek_render_admin_page' );
}
add_action( 'admin_menu', 'warleek_admin_menu' );

function warleek_admin_assets( $hook ) {
	if ( ! str_contains( (string) $hook, 'warleek' ) ) { return; }
	wp_register_style( 'warleek-admin', false, array(), WARLEEK_CORE_VERSION );
	wp_enqueue_style( 'warleek-admin' );
	wp_add_inline_style( 'warleek-admin', '
		.wl-wrap{max-width:900px}
		.wl-hero-box{background:#0d110f;color:#e6eae4;border-radius:10px;padding:22px 26px;margin:16px 0 22px;border-left:5px solid #9be15d}
		.wl-hero-box h1{color:#eef5e6;margin:0 0 6px;font-size:24px}
		.wl-hero-box p{margin:0;color:#8a938c;max-width:64ch}
		.wl-status{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:8px;margin:0 0 22px}
		.wl-status li{display:flex;gap:10px;align-items:baseline;background:#fff;border:1px solid #dcdcde;border-left:4px solid #dba617;border-radius:6px;padding:10px 12px;margin:0}
		.wl-status li.is-ok{border-left-color:#4a8f2f}
		.wl-status .dashicons{font-size:18px;width:18px;height:18px;color:#dba617}
		.wl-status li.is-ok .dashicons{color:#4a8f2f}
		.wl-status strong{display:block;font-weight:600}
		.wl-status span{color:#646970;font-size:12px}
		.wl-steps{margin:0 0 16px;padding:0;list-style:none}
		.wl-steps li{display:flex;gap:12px;align-items:flex-start;padding:12px 14px;border:1px solid #dcdcde;border-radius:6px;margin-bottom:8px;background:#fff}
		.wl-steps li[data-state="running"]{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}
		.wl-steps li[data-state="done"]{border-color:#4a8f2f;background:#f6fbf4}
		.wl-steps li[data-state="error"]{border-color:#d63638;background:#fcf2f2}
		.wl-steps .wl-ico{width:22px;text-align:center;font-size:18px;line-height:1.4}
		.wl-steps strong{display:block}
		.wl-steps em{font-style:normal;color:#646970;font-size:12px}
		.wl-steps .wl-msg{display:block;margin-top:4px;font-size:12px;color:#1d2327}
		.wl-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:0 0 10px}
		.wl-steps .wl-pick{margin:3px 0 0}
		.wl-steps .wl-force{display:block;margin-top:4px;font-size:12px;color:#8a6d1b}
		.wl-steps li.wl-just .wl-msg::after{content:" · gerade ausgeführt";color:#2271b1}
		.wl-pickbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:0 0 10px}
		.wl-pickbar .wl-count{color:#646970}
		.wl-next{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 18px;margin-top:22px}
		.wl-next ol{margin:8px 0 0 18px}
	' );
}
add_action( 'admin_enqueue_scripts', 'warleek_admin_assets' );

/** Eine Seite, zwei Tabs: Installation und Einstellungen. */
function warleek_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$page     = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'warleek';
	$settings = 'warleek-settings' === $page;
	$import   = 'warleek-import' === $page;
	$autolink = 'warleek-autolink' === $page;
	?>
	<div class="wrap wl-wrap">
		<div class="wl-hero-box">
			<h1>Warleek<?php echo $settings ? ' – Einstellungen' : ( $import ? ' – Guides importieren' : ( $autolink ? ' – Verlinkung' : '' ) ); ?></h1>
			<p><?php
			if ( $settings ) {
				echo 'Discord-Link, Social-Profile und die Übersetzung der Patch Notes. Diese Angaben erscheinen auf der Website und in den Meta-Daten.';
			} elseif ( $import ) {
				echo 'Guides als Markdown-Datei oder als ZIP hochladen. Mit „Nur prüfen" siehst du vorher, was angelegt oder aktualisiert würde.';
			} elseif ( $autolink ) {
				echo 'Gegenstände aus der Datenbank werden im Fließtext automatisch verlinkt. Hier siehst du, wo sie vorkommen – und schaltest einzelne ab.';
			} else {
				echo 'Ein Klick installiert Inhalte, Bilder, Menüs und das SEO-Plugin. Alles ist wiederholbar – ein zweiter Durchlauf aktualisiert, statt Doppelte anzulegen.';
			} ?></p>
		</div>
		<h2 class="nav-tab-wrapper" style="margin-bottom:18px">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=warleek' ) ); ?>" class="nav-tab <?php echo ( $settings || $import || $autolink ) ? '' : 'nav-tab-active'; ?>">Installation</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=warleek-import' ) ); ?>" class="nav-tab <?php echo $import ? 'nav-tab-active' : ''; ?>">Guides importieren</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=warleek-autolink' ) ); ?>" class="nav-tab <?php echo $autolink ? 'nav-tab-active' : ''; ?>">Verlinkung</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=warleek-settings' ) ); ?>" class="nav-tab <?php echo $settings ? 'nav-tab-active' : ''; ?>">Einstellungen</a>
		</h2>
		<?php warleek_render_update_box(); ?>
		<?php
		if ( $settings )     { warleek_render_settings_tab(); }
		elseif ( $import )   { warleek_render_import_tab(); }
		elseif ( $autolink ) { warleek_render_autolink_tab(); }
		else                 { warleek_render_install_tab(); }
		?>
	</div>
	<?php
}

function warleek_render_settings_tab() {
	?>
	<form action="options.php" method="post">
		<?php settings_fields( 'warleek' ); do_settings_sections( 'warleek' ); submit_button(); ?>
	</form>
	<?php
}

function warleek_render_install_tab() {
	$steps  = warleek_install_steps();
	$log    = (array) get_option( 'warleek_install_log', array() );
	$status = warleek_install_status();
	?>
	<h2 style="margin-top:0">Status</h2>
	<ul class="wl-status">
		<?php foreach ( $status as $s ) : ?>
			<li class="<?php echo $s['ok'] ? 'is-ok' : ''; ?>">
				<span class="dashicons dashicons-<?php echo $s['ok'] ? 'yes-alt' : 'warning'; ?>"></span>
				<span><strong><?php echo esc_html( $s['label'] ); ?></strong><span><?php echo esc_html( $s['detail'] ); ?></span></span>
			</li>
		<?php endforeach; ?>
	</ul>

	<h2>Installation</h2>
	<ul class="wl-steps" id="wl-steps">
		<?php foreach ( $steps as $slug => $step ) :
			$done = ! empty( $log[ $slug ]['ok'] ); ?>
			<li data-step="<?php echo esc_attr( $slug ); ?>" data-state="<?php echo $done ? 'done' : 'idle'; ?>">
				<input type="checkbox" class="wl-pick" value="<?php echo esc_attr( $slug ); ?>"
					aria-label="<?php echo esc_attr( $step['label'] ); ?> auswählen">
				<span class="wl-ico"><?php echo $done ? '✓' : '·'; ?></span>
				<span>
					<strong><?php echo esc_html( $step['label'] ); ?></strong>
					<em><?php echo esc_html( $step['description'] ); ?></em>
					<?php if ( ! empty( $step['force'] ) ) : ?>
						<span class="wl-force">Neu einspielen: <?php echo esc_html( $step['force'] ); ?></span>
					<?php endif; ?>
					<span class="wl-msg"><?php echo $done ? esc_html( $log[ $slug ]['msg'] ) : ''; ?></span>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>

	<div class="wl-actions">
		<button type="button" class="button button-primary button-hero" id="wl-run-all">Komplett installieren</button>
		<label><input type="checkbox" id="wl-force"> dabei Inhalte überschreiben</label>
	</div>
	<p class="description">Läuft alle Schritte der Reihe nach. Dauert je nach Server etwa eine Minute – das Fenster bitte offen lassen.</p>

	<h3>Einzelne Schritte</h3>
	<p class="description">Schritte ankreuzen und ausführen – etwa nur „Bilder“ und „Datenbank“, wenn neue Bilder dazugekommen sind.
		<strong>Neu einspielen</strong> überschreibt zusätzlich, was im Backend geändert wurde; der gelbe Hinweis am Schritt sagt, was dabei passiert.</p>
	<div class="wl-pickbar">
		<label><input type="checkbox" id="wl-pick-all"> alle</label>
		<button type="button" class="button button-primary" id="wl-run-sel" disabled>Auswahl ausführen</button>
		<button type="button" class="button" id="wl-run-sel-force" disabled>Auswahl neu einspielen …</button>
		<span class="wl-count" id="wl-count">nichts ausgewählt</span>
	</div>
	<p id="wl-fertig" hidden><strong>Durchlauf beendet.</strong>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=warleek' ) ); ?>">Seite neu laden</a>, um Status und Zählwerte zu aktualisieren.</p>

	<?php
	/**
	 * Platz für Abschnitte, die nach der Schrittliste stehen sollen.
	 * `inc/deploy.php` haengt hier die Fernausloesung ein.
	 */
	do_action( 'warleek_installer_nach_schritten' );
	?>

	<div class="wl-next">
		<strong>Danach noch von Hand:</strong>
		<ol>
			<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=warleek-settings' ) ); ?>">Chat-Links eintragen</a> (Discord, WhatsApp, Telegram) – ohne sie zeigen die Buttons „bald“.</li>
			<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>">Impressum und Datenschutz</a> mit echten Daten füllen (Platzhalter in eckigen Klammern).</li>
			<li>About us: Team-Karten mit Namen, Texten und Bildern ersetzen.</li>
			<li>Rank Math: Setup-Assistent durchlaufen (Sitemap, Search Console).</li>
		</ol>
	</div>

	<script>
	(function () {
		var steps = <?php echo wp_json_encode( array_keys( $steps ) ); ?>;
		var labels = <?php echo wp_json_encode( wp_list_pluck( $steps, 'label' ) ); ?>;
		var nonce = <?php echo wp_json_encode( wp_create_nonce( 'warleek_install' ) ); ?>;
		var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		function el(slug) { return document.querySelector('[data-step="' + slug + '"]'); }
		function setState(slug, state, msg) {
			var li = el(slug); if (!li) return;
			li.dataset.state = state;
			li.querySelector('.wl-ico').textContent = state === 'done' ? '✓' : (state === 'error' ? '✕' : (state === 'running' ? '⟳' : '·'));
			if (msg !== undefined) li.querySelector('.wl-msg').textContent = msg;
		}
		function run(slug, force) {
			setState(slug, 'running', 'läuft …');
			var body = new FormData();
			body.append('action', 'warleek_install_step');
			body.append('step', slug);
			body.append('nonce', nonce);
			if (force) body.append('force', '1');
			return fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) { return r.text(); })
				.then(function (t) {
					var j = null;
					try { j = JSON.parse(t); } catch (e) {}
					if (!j) { setState(slug, 'error', 'Unerwartete Antwort vom Server – Schritt einzeln erneut ausführen.'); return false; }
					var ok = j.success && j.data && j.data.ok;
					setState(slug, ok ? 'done' : 'error', (j.data && j.data.msg) || 'Unbekannter Fehler');
					// Nach einem Teillauf stehen alle Schritte auf „erledigt“ (aus dem Protokoll) –
					// diese Markierung zeigt, welche gerade wirklich gelaufen sind.
					var li = el(slug); if (li) { li.classList.add('wl-just'); }
					return ok;
				})
				.catch(function (e) { setState(slug, 'error', 'Netzwerkfehler: ' + e.message); return false; });
		}
		// Schritte nacheinander, nicht parallel: sie bauen aufeinander auf
		// (Medien liefern die IDs, die Seiten und Datenbank danach verwenden).
		function runReihe(list, force, btn) {
			var busy = Array.prototype.slice.call(document.querySelectorAll('.wl-pickbar button, #wl-run-all'));
			var text = btn.textContent;
			busy.forEach(function (b) { b.disabled = true; });
			btn.textContent = 'Läuft …';
			return list.reduce(function (chain, slug) {
				return chain.then(function () { return run(slug, force); });
			}, Promise.resolve()).then(function () {
				btn.textContent = text;
				busy.forEach(function (b) { b.disabled = false; });
				aktualisiere();
				fertig.hidden = false;
			});
		}

		document.getElementById('wl-run-all').addEventListener('click', function () {
			runReihe(steps, document.getElementById('wl-force').checked, this);
		});

		/* ---- Auswahl ---- */
		var picks = Array.prototype.slice.call(document.querySelectorAll('.wl-pick'));
		var btnSel = document.getElementById('wl-run-sel');
		var btnForce = document.getElementById('wl-run-sel-force');
		var zaehler = document.getElementById('wl-count');
		var alleBox = document.getElementById('wl-pick-all');
		var fertig = document.getElementById('wl-fertig');

		function gewaehlt() {
			// Reihenfolge der Liste, nicht die Klickreihenfolge
			return steps.filter(function (slug) {
				return picks.some(function (c) { return c.value === slug && c.checked; });
			});
		}
		function aktualisiere() {
			var n = gewaehlt().length;
			btnSel.disabled = !n;
			btnForce.disabled = !n;
			zaehler.textContent = n ? (n === 1 ? '1 Schritt ausgewählt' : n + ' Schritte ausgewählt') : 'nichts ausgewählt';
			alleBox.checked = n === picks.length;
			alleBox.indeterminate = n > 0 && n < picks.length;
		}
		picks.forEach(function (c) { c.addEventListener('change', aktualisiere); });
		alleBox.addEventListener('change', function () {
			picks.forEach(function (c) { c.checked = alleBox.checked; });
			aktualisiere();
		});
		btnSel.addEventListener('click', function () { runReihe(gewaehlt(), false, this); });
		btnForce.addEventListener('click', function () {
			var liste = gewaehlt();
			var namen = liste.map(function (s) { return labels[s]; }).join('\n· ');
			if (!window.confirm('Neu einspielen:\n\n· ' + namen + '\n\nDabei werden eigene Änderungen an diesen Inhalten überschrieben. Fortfahren?')) { return; }
			runReihe(liste, true, this);
		});
		aktualisiere();
	})();
	</script>
	<?php
}

/* ------------------------------------------------------ Guide-Import */
/**
 * Hochgeladene Datei verarbeiten.
 *
 * Markdown-Dateien gehen bewusst nicht durch `wp_handle_upload()` – WordPress lehnt
 * unbekannte MIME-Typen ab. Stattdessen prüfen wir Endung, Größe und Herkunft selbst
 * und lesen die Datei direkt aus dem Upload-Zwischenspeicher.
 */
function warleek_handle_import_upload() {
	if ( empty( $_POST['warleek_import'] ) || ! current_user_can( 'manage_options' ) ) { return null; }
	check_admin_referer( 'warleek_import' );
	if ( empty( $_FILES['datei']['tmp_name'] ) || ! is_uploaded_file( $_FILES['datei']['tmp_name'] ) ) {
		return array( 'error' => 'Keine Datei empfangen.' );
	}
	$name = sanitize_file_name( (string) $_FILES['datei']['name'] );
	$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, array( 'md', 'markdown', 'zip' ), true ) ) {
		return array( 'error' => 'Nur .md oder .zip sind erlaubt.' );
	}
	if ( (int) $_FILES['datei']['size'] > WARLEEK_IMPORT_MAX_BYTES ) {
		return array( 'error' => 'Datei ist zu groß (Grenze 20 MB).' );
	}
	$tmpdir = trailingslashit( get_temp_dir() ) . 'warleek-upload-' . wp_generate_password( 8, false );
	wp_mkdir_p( $tmpdir );
	$target = $tmpdir . '/' . $name;
	if ( ! move_uploaded_file( $_FILES['datei']['tmp_name'], $target ) ) {
		return array( 'error' => 'Datei konnte nicht übernommen werden.' );
	}
	$res = warleek_import_guides( $target, array(
		'dry_run' => ! empty( $_POST['dry_run'] ),
		'force'   => ! empty( $_POST['force'] ),
		'thema'   => sanitize_title( (string) ( $_POST['thema'] ?? 'einsteiger' ) ),
		'status'  => ! empty( $_POST['als_entwurf'] ) ? 'draft' : '',
	) );
	warleek_import_cleanup( $res['tmp'] );
	@unlink( $target );
	@rmdir( $tmpdir );
	$res['dry'] = ! empty( $_POST['dry_run'] );
	return $res;
}

function warleek_render_import_tab() {
	$result = warleek_handle_import_upload();
	$themen = warleek_content_json( 'site' )['themen'] ?? array();
	?>
	<?php if ( $result && ! empty( $result['error'] ) ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $result['error'] ); ?></p></div>
	<?php elseif ( $result ) : ?>
		<div class="notice notice-<?php echo $result['failed'] ? 'warning' : 'success'; ?>">
			<p><?php echo esc_html( $result['dry']
				? sprintf( 'Trockenlauf: %d Guides bereit, %d Probleme. Es wurde nichts gespeichert.', $result['ok'], $result['failed'] )
				: sprintf( '%d Guides importiert, %d Probleme.', $result['ok'], $result['failed'] ) ); ?></p>
		</div>
		<table class="widefat striped" style="margin-bottom:22px">
			<thead><tr><th>Datei</th><th>Slug</th><th>Thema</th><th>Aktion</th><th>Wörter</th><th>Hinweise</th></tr></thead>
			<tbody>
			<?php foreach ( $result['rows'] as $r ) : ?>
				<tr>
					<td><code><?php echo esc_html( $r['file'] ); ?></code></td>
					<?php if ( ! empty( $r['error'] ) ) : ?>
						<td colspan="4"><strong style="color:#d63638">Fehler</strong></td>
						<td><?php echo esc_html( $r['error'] ); ?></td>
					<?php else : ?>
						<td><code><?php echo esc_html( $r['slug'] ); ?></code></td>
						<td><?php echo esc_html( $r['thema'] ); ?></td>
						<td><?php echo esc_html( $r['action'] ); ?></td>
						<td><?php echo (int) $r['words']; ?></td>
						<td><?php echo esc_html( $r['warnings'] ? implode( ' · ', $r['warnings'] ) : '–' ); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<form method="post" enctype="multipart/form-data" class="wl-next" style="max-width:640px">
		<?php wp_nonce_field( 'warleek_import' ); ?>
		<input type="hidden" name="warleek_import" value="1">
		<p><label><strong>Datei</strong><br>
			<input type="file" name="datei" accept=".md,.markdown,.zip" required></label><br>
			<span class="description">Eine Markdown-Datei oder ein ZIP mit mehreren Guides (Bilder dürfen mit drin liegen).</span></p>
		<p><label><strong>Thema, falls der Kopfblock keines nennt</strong><br>
			<select name="thema">
				<?php foreach ( $themen as $slug => $t ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $t['name'] ); ?></option>
				<?php endforeach; ?>
			</select></label></p>
		<p><label><input type="checkbox" name="dry_run" value="1" checked> Nur prüfen (nichts speichern)</label></p>
		<p><label><input type="checkbox" name="als_entwurf" value="1"> Als Entwurf anlegen</label></p>
		<p><label><input type="checkbox" name="force" value="1"> Auch von Hand bearbeitete Guides überschreiben</label></p>
		<?php submit_button( 'Importieren' ); ?>
	</form>

	<div class="wl-next">
		<strong>Aufbau einer Guide-Datei</strong>
		<pre style="background:#f6f7f7;padding:12px;overflow:auto">---
title: FOB verteidigen ohne Munition zu verschwenden
slug: fob-verteidigen          (optional, sonst aus dem Dateinamen)
thema: fob                     (optional, sonst aus den Stichwörtern)
tags: [wardogs, fob, bunker]   (optional)
excerpt: Ein Satz für die Karte.
image: fob-verteidigen.webp    (optional, Datei im ZIP)
order: 7                       (optional, steuert die Reihenfolge)
seo_title: …
seo_description: …
---

## Erste Überschrift
Text, **fett**, `Code`, [Links](/guides/), Listen, Tabellen und ```-Blöcke.</pre>
		<p class="description">Unterstützt werden Überschriften, Absätze, Listen (auch Checklisten), Tabellen, Zitate, Code-Blöcke, Bilder und Hinweiskästen über <code>&gt; [!hinweis]</code>. Gleiche Datei erneut hochladen aktualisiert den Guide, statt einen zweiten anzulegen.</p>
		<p class="description">Auf der Kommandozeile: <code>wp warleek import-guides &lt;pfad&gt; [--dry-run] [--thema=technik] [--status=draft]</code></p>
	</div>
	<?php
}

/** AJAX: einen Schritt ausführen. */
function warleek_ajax_install_step() {
	check_ajax_referer( 'warleek_install', 'nonce' );
	// Frisch aktivierte Plugins (z. B. Rank Math) leiten im admin_init auf ihren Assistenten um –
	// das würde HTML statt JSON zurückgeben. Während eines Schritts daher keine Redirects.
	add_filter( 'wp_redirect', '__return_false', 99 );
	if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'ok' => false, 'msg' => 'Keine Berechtigung.' ), 403 ); }
	$slug  = isset( $_POST['step'] ) ? sanitize_key( $_POST['step'] ) : '';
	$force = ! empty( $_POST['force'] );
	$res   = warleek_run_step( $slug, $force );
	wp_send_json_success( $res );
}
add_action( 'wp_ajax_warleek_install_step', 'warleek_ajax_install_step' );
