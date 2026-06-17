<?php
/**
 * Plugin Name:       Mundial 2026 — Widgets (El Deportivo)
 * Description:        Fixtures, calendario por fases, grupos, posiciones, resultados, goleadores y contador del Mundial 2026. Solo los componentes de datos (los títulos los pones con tu constructor). Datos de football-data.org (servidor + caché).
 * Version:           3.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            El Deportivo
 * License:           GPLv2 or later
 * Text Domain:       mundial-2026
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'M26_VERSION', '3.2.0' );
define( 'M26_API_BASE', 'https://api.football-data.org/v4' );
define( 'M26_COMP', 'WC' );
define( 'M26_INAUGURAL', '2026-06-11T20:00:00Z' );

/* ============================================================
 * 1) CLIENTE DE API (servidor + caché)
 * ============================================================ */
function m26_api_get( $path ) {
	$token = trim( (string) get_option( 'm26_token', '' ) );
	if ( $token === '' ) { return new WP_Error( 'm26_no_token', __( 'Falta el token de la API. Configúralo en Ajustes → Mundial 2026.', 'mundial-2026' ) ); }
	$cache_min = max( 1, (int) get_option( 'm26_cache', 5 ) );
	$cache_key = 'm26_' . md5( $path );
	$cached = get_transient( $cache_key );
	if ( $cached !== false ) { return $cached; }

	$response = wp_remote_get( M26_API_BASE . $path, array( 'timeout' => 15, 'headers' => array( 'X-Auth-Token' => $token ) ) );
	if ( is_wp_error( $response ) ) { return $response; }
	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code === 429 ) { return new WP_Error( 'm26_rate', __( 'Límite de la API alcanzado. Aumenta la caché.', 'mundial-2026' ) ); }
	if ( $code === 403 ) { return new WP_Error( 'm26_forbidden', __( 'Tu token no tiene acceso al Mundial (WC).', 'mundial-2026' ) ); }
	if ( $code !== 200 || ! is_array( $body ) ) { return new WP_Error( 'm26_http', sprintf( __( 'Error de la API (HTTP %d).', 'mundial-2026' ), $code ) ); }

	set_transient( $cache_key, $body, $cache_min * MINUTE_IN_SECONDS );
	return $body;
}
function m26_get_matches()   { return m26_api_get( '/competitions/' . M26_COMP . '/matches' ); }
function m26_get_standings() { return m26_api_get( '/competitions/' . M26_COMP . '/standings' ); }
function m26_get_scorers()   { return m26_api_get( '/competitions/' . M26_COMP . '/scorers?limit=10' ); }

/* ============================================================
 * 2) HELPERS
 * ============================================================ */
function m26_group_label( $g ) { return $g ? 'Grupo ' . esc_html( str_ireplace( 'GROUP_', '', $g ) ) : ''; }
function m26_stage_label( $s ) {
	$map = array(
		'GROUP_STAGE' => 'Fase de grupos', 'LAST_32' => '16avos', 'ROUND_OF_32' => '16avos',
		'LAST_16' => 'Octavos', 'ROUND_OF_16' => 'Octavos', 'QUARTER_FINALS' => 'Cuartos',
		'SEMI_FINALS' => 'Semifinales', 'THIRD_PLACE' => 'Tercer puesto', 'FINAL' => 'Final',
	);
	return $map[ $s ] ?? ucwords( strtolower( str_replace( '_', ' ', (string) $s ) ) );
}
/** Traduce el nombre de la selección (la API los da en inglés) al español del diseño. */
function m26_es_name( $name ) {
	$key = strtolower( trim( (string) $name ) );
	$map = array(
		'spain'=>'España','germany'=>'Alemania','france'=>'Francia','england'=>'Inglaterra',
		'netherlands'=>'Países Bajos','belgium'=>'Bélgica','portugal'=>'Portugal','italy'=>'Italia',
		'croatia'=>'Croacia','switzerland'=>'Suiza','sweden'=>'Suecia','norway'=>'Noruega',
		'denmark'=>'Dinamarca','poland'=>'Polonia','austria'=>'Austria','scotland'=>'Escocia',
		'turkey'=>'Turquía','türkiye'=>'Turquía','brazil'=>'Brasil','argentina'=>'Argentina',
		'uruguay'=>'Uruguay','colombia'=>'Colombia','ecuador'=>'Ecuador','paraguay'=>'Paraguay',
		'mexico'=>'México','canada'=>'Canadá','united states'=>'Estados Unidos','usa'=>'Estados Unidos',
		'haiti'=>'Haití','panama'=>'Panamá','japan'=>'Japón','south korea'=>'Corea del Sur',
		'korea republic'=>'Corea del Sur','korea, republic of'=>'Corea del Sur','iran'=>'Irán',
		'saudi arabia'=>'Arabia Saudita','qatar'=>'Qatar','iraq'=>'Irak','jordan'=>'Jordania',
		'uzbekistan'=>'Uzbekistán','australia'=>'Australia','new zealand'=>'Nueva Zelanda',
		'morocco'=>'Marruecos','tunisia'=>'Túnez','egypt'=>'Egipto','algeria'=>'Argelia',
		'senegal'=>'Senegal','ghana'=>'Ghana','south africa'=>'Sudáfrica','cape verde'=>'Cabo Verde',
		'cabo verde'=>'Cabo Verde','ivory coast'=>'Costa de Marfil',"côte d'ivoire"=>'Costa de Marfil',
		"cote d'ivoire"=>'Costa de Marfil','curacao'=>'Curazao','curaçao'=>'Curazao',
		'dr congo'=>'RD Congo','congo dr'=>'RD Congo','democratic republic of congo'=>'RD Congo',
		'czechia'=>'Rep. Checa','czech republic'=>'Rep. Checa',
		'bosnia and herzegovina'=>'Bosnia y H.','bosnia-herzegovina'=>'Bosnia y H.','bosnia'=>'Bosnia y H.',
	);
	return $map[ $key ] ?? $name;
}
function m26_team_name( $t ) {
	if ( empty( $t ) ) { return 'Por definir'; }
	$raw = $t['name'] ?? $t['shortName'] ?? 'Por definir';
	return m26_es_name( $raw );
}
function m26_is_co( $t ) { return strpos( strtolower( (string) ( $t['name'] ?? $t['shortName'] ?? '' ) ), 'colombia' ) !== false; }

/** Iniciales para el avatar del goleador (la API no entrega foto). */
function m26_initials( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	$parts = array_values( array_filter( $parts ) );
	if ( empty( $parts ) ) { return '?'; }
	$first = mb_substr( $parts[0], 0, 1 );
	$last  = count( $parts ) > 1 ? mb_substr( end( $parts ), 0, 1 ) : '';
	return mb_strtoupper( $first . $last );
}

function m26_tla( $t ) {
	$tla = strtoupper( (string) ( $t['tla'] ?? '' ) );
	if ( $tla === '' ) {
		$n = preg_replace( '/[^A-Za-z]/', '', (string) ( $t['name'] ?? $t['shortName'] ?? '' ) );
		$tla = strtoupper( substr( $n, 0, 3 ) );
	}
	return $tla ?: '—';
}
function m26_team_color( $tla ) {
	$c = array(
		'MEX'=>'#006847','RSA'=>'#007749','KOR'=>'#0A3160','CZE'=>'#11457E','CAN'=>'#D52B1E','BIH'=>'#002395',
		'QAT'=>'#8A1538','SUI'=>'#D52B1E','BRA'=>'#009B3A','MAR'=>'#C1272D','HAI'=>'#00209F','SCO'=>'#0065BF',
		'USA'=>'#0A3161','PAR'=>'#D52B1E','AUS'=>'#00843D','TUR'=>'#E30A17','GER'=>'#111111','CUW'=>'#002B7F',
		'CIV'=>'#FF8200','ECU'=>'#FFD100','NED'=>'#F36C21','JPN'=>'#BC002D','SWE'=>'#006AA7','TUN'=>'#E70013',
		'BEL'=>'#C8102E','EGY'=>'#CE1126','IRN'=>'#239F40','NZL'=>'#111111','ESP'=>'#C60B1E','CPV'=>'#003893',
		'KSA'=>'#006C35','URU'=>'#0038A8','FRA'=>'#0055A4','SEN'=>'#00853F','IRQ'=>'#007A3D','NOR'=>'#BA0C2F',
		'ARG'=>'#6CACE4','ALG'=>'#006233','AUT'=>'#ED2939','JOR'=>'#007A3D','COL'=>'#FCD116','POR'=>'#DA291C',
		'UZB'=>'#1EB53A','COD'=>'#007FFF','ENG'=>'#0A2342','CRO'=>'#E4002B','GHA'=>'#006B3F','PAN'=>'#C8102E',
	);
	return $c[ $tla ] ?? '#0033A0';
}
function m26_text_on( $hex ) {
	$hex = ltrim( $hex, '#' );
	if ( strlen( $hex ) !== 6 ) { return '#fff'; }
	$r = hexdec( substr( $hex, 0, 2 ) ); $g = hexdec( substr( $hex, 2, 2 ) ); $b = hexdec( substr( $hex, 4, 2 ) );
	return ( ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255 ) > 0.62 ? '#14181F' : '#fff';
}
function m26_badge( $t ) {
	$tla = m26_tla( $t ); $c = m26_team_color( $tla );
	return '<span class="m26-badge" style="background:' . esc_attr( $c ) . ';color:' . esc_attr( m26_text_on( $c ) ) . '">' . esc_html( $tla ) . '</span>';
}

/* --- MAPEO DE SEDES: el API da el nombre del estadio; lo normalizamos a "Estadio · Ciudad" (16 sedes oficiales). --- */
function m26_venue( $raw ) {
	$v = trim( (string) $raw );
	if ( $v === '' ) { return ''; }
	$low = mb_strtolower( $v );
	$map = array(
		'metlife'           => 'MetLife · Nueva Jersey',
		'sofi'              => 'SoFi · Los Ángeles',
		'at&t'              => 'AT&T · Dallas',
		'arlington'         => 'AT&T · Dallas',
		'nrg'               => 'NRG · Houston',
		'arrowhead'         => 'Arrowhead · Kansas City',
		'mercedes'          => 'Mercedes-Benz · Atlanta',
		'hard rock'         => 'Hard Rock · Miami',
		'lincoln financial' => 'Lincoln Financial · Filadelfia',
		'gillette'          => 'Gillette · Boston',
		'foxbor'            => 'Gillette · Boston',
		'levi'              => "Levi's · San Francisco",
		'santa clara'       => "Levi's · San Francisco",
		'lumen'             => 'Lumen · Seattle',
		'azteca'            => 'Azteca · CDMX',
		'banorte'           => 'Azteca · CDMX',
		'akron'             => 'Akron · Guadalajara',
		'bbva'              => 'BBVA · Monterrey',
		'monterrey'         => 'BBVA · Monterrey',
		'bmo'               => 'BMO Field · Toronto',
		'bc place'          => 'BC Place · Vancouver',
		'vancouver'         => 'BC Place · Vancouver',
	);
	foreach ( $map as $k => $disp ) { if ( strpos( $low, $k ) !== false ) { return $disp; } }
	return $v; // si no se reconoce, se muestra tal cual lo da la API.
}

/* --- PREFIJO DE ZONA HORARIA: usa el ajuste manual o lo deduce de la zona configurada en WordPress. --- */
function m26_tz_label() {
	$o = trim( (string) get_option( 'm26_tz_prefix', '' ) );
	if ( $o !== '' ) { return $o; }
	$name = wp_timezone()->getName();
	$map = array(
		'America/Bogota'=>'COL','America/Lima'=>'PER','America/Guayaquil'=>'ECU','America/Caracas'=>'VEN',
		'America/La_Paz'=>'BOL','America/Santiago'=>'CHI','America/Argentina/Buenos_Aires'=>'ARG',
		'America/Sao_Paulo'=>'BRA','America/Mexico_City'=>'MEX','America/Asuncion'=>'PAR','America/Montevideo'=>'URU',
		'America/Panama'=>'PAN','America/New_York'=>'ET','America/Chicago'=>'CT','America/Denver'=>'MT',
		'America/Los_Angeles'=>'PT','Europe/Madrid'=>'ESP','Europe/London'=>'UK',
	);
	if ( isset( $map[ $name ] ) ) { return $map[ $name ]; }
	$abbr = wp_date( 'T' ); // p.ej. "-05" o "CET".
	return is_string( $abbr ) ? $abbr : '';
}
/** Hora local + prefijo de zona horaria. */
function m26_time( $utc ) {
	$t = wp_date( 'g:i a', strtotime( $utc ) );
	$z = m26_tz_label();
	return $z !== '' ? $t . ' ' . $z : $t;
}

function m26_icon( $name ) {
	$p = array(
		'cal'  => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4" fill="none" stroke="currentColor" stroke-width="2"/>',
		'pin'  => '<path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="10" r="2.5" fill="currentColor"/>',
		'clock'=> '<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
		'tv'   => '<rect x="3" y="6" width="18" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 3l4 3 4-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
		'star' => '<path d="M12 3l2.6 5.5 6 .8-4.4 4.2 1.1 6L12 16.9 6.7 19.5l1.1-6L3.4 9.3l6-.8z" fill="currentColor"/>',
	);
	return '<svg class="m26-i" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">' . ( $p[ $name ] ?? '' ) . '</svg>';
}

function m26_notice( $err ) {
	$msg = is_wp_error( $err ) ? $err->get_error_message() : (string) $err;
	$show = current_user_can( 'manage_options' ) ? esc_html( $msg ) : esc_html__( 'Datos no disponibles por ahora.', 'mundial-2026' );
	return m26_styles() . '<div class="m26"><div class="m26-state">' . $show . '</div></div>';
}

/* ============================================================
 * 3) ESTILOS
 * ============================================================ */
function m26_styles() {
	static $done = false;
	if ( $done ) { return ''; }
	$done = true;
	ob_start(); ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap">
<style id="m26-css">
.m26{--yellow:#FFD100;--co-bg:#FFF8E1;--co-bd:#F4C400;--red:#E4002B;--blue:#0033A0;
--ink:#13171F;--ink-2:#1C232F;--ink-line:rgba(255,255,255,.10);--paper:#fff;--mist:#F1F2F4;
--line:#E6E8EC;--gold:#F4B400;--text:#14181F;--dim:#6B7280;
color:var(--text);font-family:'Inter',system-ui,-apple-system,sans-serif;width:100%;max-width:100%;margin:0;line-height:1.45}
.m26 *{box-sizing:border-box}
.m26 .m26-i{vertical-align:-2px;flex:none}

/* pestañas (contenedor gris, activa = pastilla roja) */
.m26-tabs{display:flex;gap:4px;background:var(--mist);border:1px solid var(--line);border-radius:12px;padding:5px;overflow-x:auto;margin:0 0 16px}
.m26-tab{appearance:none;border:0;background:none;cursor:pointer;font-family:inherit;font-weight:800;font-size:.74rem;letter-spacing:.05em;text-transform:uppercase;color:var(--dim);padding:9px 14px;border-radius:8px;white-space:nowrap;transition:background .15s,color .15s}
.m26-tab:hover{color:var(--text)}
.m26-tab[aria-selected="true"]{background:var(--red);color:#fff}
.m26-tab:focus-visible{outline:2px solid var(--blue);outline-offset:2px}
.m26-pane{display:none}.m26-pane.on{display:block}

/* fixtures en cuadrícula */
.m26-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:14px}
.m26-card{background:var(--paper);border:1px solid var(--line);border-radius:14px;padding:14px 16px;box-shadow:0 1px 2px rgba(16,24,40,.04)}
.m26-card--co{background:var(--co-bg);border-color:var(--co-bd)}
.m26-card-head{display:flex;align-items:center;gap:6px;font-size:.66rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:var(--red);margin:0 0 12px}
.m26-card--co .m26-card-head{color:var(--gold)}
.m26-fixture{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:10px}
.m26-side{display:flex;align-items:center;gap:8px;min-width:0}
.m26-side--away{justify-content:flex-end;text-align:right}
.m26-badge{font-weight:800;font-size:.6rem;letter-spacing:.04em;padding:3px 5px;border-radius:5px;flex:none;line-height:1.1;min-width:34px;text-align:center}
.m26-tn{font-weight:800;font-size:.92rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.m26-mid{display:flex;flex-direction:column;align-items:center;gap:2px;flex:none}
.m26-vs{font-size:.72rem;font-weight:700;color:var(--dim)}
.m26-score{font-weight:900;font-size:1.25rem;letter-spacing:.02em}
.m26-live{font-size:.56rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:#fff;background:var(--red);border-radius:4px;padding:1px 5px}
.m26-ft{font-size:.56rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--dim)}
.m26-card-meta{display:flex;flex-wrap:wrap;gap:6px 16px;border-top:1px solid var(--line);margin-top:12px;padding-top:10px;font-size:.74rem;color:var(--dim)}
.m26-card--co .m26-card-meta{border-top-color:var(--co-bd)}
.m26-card-meta span{display:inline-flex;align-items:center;gap:5px}
.m26-card-meta .m26-i{color:#9AA4B2}

/* grupos / goleadores: panel oscuro (por defecto) */
.m26-dark{background:var(--ink);border-radius:16px;padding:22px}
.m26-groups{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.m26-grp{background:var(--ink-2);border:1px solid var(--ink-line);border-radius:12px;overflow:hidden}
.m26-grp h3{margin:0;font-weight:900;letter-spacing:.02em;text-transform:uppercase;font-size:.95rem;color:#fff;padding:10px 14px;border-bottom:1px solid var(--ink-line)}
.m26-grp--co{border-color:var(--yellow)}
.m26-grp--co h3{background:var(--yellow);color:var(--ink)}
.m26-grp ol{list-style:none;margin:0;padding:0}
.m26-grp li{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:9px;padding:9px 14px;border-bottom:1px solid var(--ink-line);color:#E6E9EF;font-size:.86rem}
.m26-grp li:last-child{border-bottom:0}
.m26-grp li.m26-row-co{background:rgba(255,209,0,.12)}
.m26-grp .pos{font-weight:800;color:#7C8696;font-size:.78rem;width:14px}
.m26-grp .nm{display:flex;align-items:center;gap:8px;min-width:0}
.m26-grp .nm .t{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:700}
.m26-grp .pts{font-weight:900;color:#fff}
.m26-grp li.qual .pos{color:var(--yellow)}
.m26-scorers{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px}
.m26-sc{background:var(--ink-2);border:1px solid var(--ink-line);border-radius:12px;padding:14px;display:flex;gap:12px;align-items:center}
.m26-sc--co{border-color:var(--yellow)}
.m26-sc .rank{font-weight:900;font-size:1.1rem;color:#5C6676;width:24px;text-align:center;flex:none}
.m26-sc.top1 .rank{color:var(--gold)}
.m26-photo{width:46px;height:46px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.95rem;overflow:hidden}
.m26-photo img{width:100%;height:100%;object-fit:cover}
.m26-sc .who{min-width:0;flex:1}
.m26-sc .pname{font-weight:800;color:#fff;font-size:.92rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.m26-sc .pteam{font-size:.72rem;color:#9AA4B2;margin-top:3px;display:flex;align-items:center;gap:6px}
.m26-stats{display:flex;gap:14px;margin-top:8px}
.m26-stats span{display:flex;flex-direction:column;line-height:1}
.m26-stats b{font-weight:800;font-size:.82rem;color:#E6E9EF}
.m26-stats small{font-size:.5rem;font-weight:800;letter-spacing:.08em;color:#7C8696;text-transform:uppercase;margin-top:3px}
.m26-sc .goals{font-weight:900;font-size:1.6rem;color:var(--yellow);line-height:1;flex:none;text-align:center}
.m26-sc .goals small{display:block;font-size:.52rem;font-weight:800;letter-spacing:.1em;color:#7C8696;text-transform:uppercase;margin-top:2px}

/* variante clara (tema="claro") para colocar sobre fondo propio */
.m26-groups.is-light .m26-grp{background:#fff;border-color:var(--line)}
.m26-groups.is-light .m26-grp h3{background:var(--mist);color:var(--text);border-bottom-color:var(--line)}
.m26-groups.is-light .m26-grp--co h3{background:var(--yellow);color:var(--ink)}
.m26-groups.is-light .m26-grp li{color:var(--text);border-bottom-color:var(--line)}
.m26-groups.is-light .m26-grp li.m26-row-co{background:var(--co-bg)}
.m26-groups.is-light .m26-grp .pos{color:var(--dim)}
.m26-groups.is-light .m26-grp .pts{color:var(--text)}
.m26-groups.is-light .m26-grp li.qual .pos{color:var(--text)}
.m26-groups.is-light .m26-grp li.qual{box-shadow:inset 3px 0 0 #14A06B}
.m26-scorers.is-light .m26-sc{background:#fff;border-color:var(--line)}
.m26-scorers.is-light .m26-sc .pname{color:var(--text)}
.m26-scorers.is-light .m26-sc .pteam{color:var(--dim)}
.m26-scorers.is-light .m26-sc .rank{color:var(--dim)}
.m26-scorers.is-light .m26-sc .goals{color:var(--red)}
.m26-scorers.is-light .m26-stats b{color:var(--text)}
.m26-scorers.is-light .m26-stats small{color:var(--dim)}

/* contador */
.m26-count{background:var(--yellow);border-radius:16px;padding:22px;text-align:center}
.m26-count .lbl{font-weight:800;letter-spacing:.08em;text-transform:uppercase;font-size:.74rem;color:var(--red);margin:0 0 12px}
.m26-count .clock{display:flex;justify-content:center;gap:10px;flex-wrap:wrap}
.m26-count .box{background:var(--ink);color:#fff;border-radius:10px;min-width:64px;padding:10px 6px}
.m26-count .num{font-weight:900;font-size:2rem;line-height:1}
.m26-count .cap{font-size:.54rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--yellow);margin-top:4px}

.m26-state{padding:24px;text-align:center;color:var(--dim);border:1px dashed var(--line);border-radius:12px}
.m26-dark .m26-state{color:#9AA4B2;border-color:var(--ink-line)}
.m26-iframe{width:100%;border:0;display:block}

/* botón "cargar más" (solo mobile) */
.m26-more-wrap{display:none;text-align:center;margin-top:14px}
.m26-more{appearance:none;border:0;cursor:pointer;font-family:inherit;font-weight:800;font-size:.74rem;letter-spacing:.05em;text-transform:uppercase;color:#fff;background:var(--red);border-radius:10px;padding:11px 22px;transition:background .15s}
.m26-more:hover{background:#B7001F}
.m26-more:focus-visible{outline:2px solid var(--blue);outline-offset:2px}
.m26-more[hidden]{display:none}

/* filtros del calendario */
.m26-filters{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px;margin:0 0 16px}
.m26-filters .m26-field{display:flex;flex-direction:column;gap:5px;flex:1 1 150px;min-width:120px}
.m26-filters label{font-size:.6rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--dim)}
.m26-filters select,.m26-filters input{appearance:none;font-family:inherit;font-size:.84rem;font-weight:600;color:var(--text);background:var(--paper);border:1px solid var(--line);border-radius:9px;padding:9px 11px;width:100%}
.m26-filters select:focus,.m26-filters input:focus{outline:2px solid var(--blue);outline-offset:1px}
.m26-filter-reset{appearance:none;border:1px solid var(--line);background:var(--mist);cursor:pointer;font-family:inherit;font-weight:800;font-size:.72rem;letter-spacing:.04em;text-transform:uppercase;color:var(--dim);border-radius:9px;padding:10px 14px;white-space:nowrap}
.m26-filter-reset:hover{color:var(--text)}
.m26-filter-reset:focus-visible{outline:2px solid var(--blue);outline-offset:2px}
.m26-empty{padding:22px;text-align:center;color:var(--dim);border:1px dashed var(--line);border-radius:12px}
.m26-empty[hidden]{display:none}

/* paginación del calendario (controlada por JS): 6 en desktop, 4 en mobile, con "Cargar más".
   Sin JS se muestran todos los partidos y no aparece el botón. */
.m26-cal.m26-js .m26-more-wrap{display:block}
.m26-cal.m26-js .m26-cards > .m26-card{display:none}
.m26-cal.m26-js .m26-cards > .m26-card:not([hidden]){display:block}

/* carrusel de grupos (solo mobile) */
.m26-carousel-controls{display:none}
.m26-carousel-nav{display:none}

@media(max-width:480px){
.m26-card{padding:12px 13px}.m26-tn{font-size:.84rem}.m26-dark{padding:16px}
.m26-cards.is-paged > .m26-card:nth-child(n+5){display:none}
.m26-cards.is-paged > .m26-card.m26-shown{display:block}
.m26-more-wrap{display:block}
.m26-groups-carousel .m26-groups{display:flex;grid-template-columns:none;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;scrollbar-width:none;padding:2px 4px;margin:0 -4px}
.m26-groups-carousel .m26-groups::-webkit-scrollbar{display:none}
.m26-groups-carousel .m26-grp{flex:0 0 85%;scroll-snap-align:start}
.m26-carousel-controls{display:flex;gap:8px;margin-top:14px;padding:0 4px;justify-content:flex-start}
.m26-carousel-nav{display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:50%;border:0;cursor:pointer;background:rgba(20,24,31,.85);color:#fff;padding:0;box-shadow:0 2px 6px rgba(0,0,0,.25);transition:background .15s,opacity .15s}
.m26-carousel-nav:hover{background:#14181F}
.m26-carousel-nav:focus-visible{outline:2px solid var(--blue);outline-offset:2px}
.m26-carousel-nav[hidden]{display:none}
.m26-carousel-nav[disabled]{opacity:.35;cursor:default}
.m26-groups-carousel.is-light .m26-carousel-nav{background:#14181F;color:#fff}
.m26-groups-carousel.is-light .m26-carousel-nav:hover{background:#000}
}
</style>
	<?php
	return ob_get_clean();
}

/* ============================================================
 * 4) TARJETA DE PARTIDO
 * ============================================================ */
function m26_match_card( $m ) {
	$home = $m['homeTeam'] ?? array();
	$away = $m['awayTeam'] ?? array();
	$status = $m['status'] ?? '';
	$ft = $m['score']['fullTime'] ?? array( 'home' => null, 'away' => null );
	$live = in_array( $status, array( 'IN_PLAY', 'PAUSED' ), true );
	$finished = ( $status === 'FINISHED' );
	$is_co = m26_is_co( $home ) || m26_is_co( $away );

	$date = isset( $m['utcDate'] ) ? mb_strtoupper( wp_date( 'D j M', strtotime( $m['utcDate'] ) ) ) : '';
	$ctx  = ! empty( $m['group'] ) ? m26_group_label( $m['group'] ) : ( ! empty( $m['stage'] ) ? m26_stage_label( $m['stage'] ) : '' );
	$head = trim( $date . ( $ctx ? ' · ' . $ctx : '' ) );
	$head_icon = $is_co ? m26_icon( 'star' ) : m26_icon( 'cal' );

	if ( $live ) {
		$mid = '<span class="m26-score">' . (int) ( $ft['home'] ?? 0 ) . '–' . (int) ( $ft['away'] ?? 0 ) . '</span><span class="m26-live">En vivo</span>';
	} elseif ( $finished ) {
		$mid = '<span class="m26-score">' . (int) ( $ft['home'] ?? 0 ) . '–' . (int) ( $ft['away'] ?? 0 ) . '</span><span class="m26-ft">Final</span>';
	} else {
		$mid = '<span class="m26-vs">vs</span>';
	}

	$meta = array();
	$venue = m26_venue( $m['venue'] ?? '' );
	if ( $venue !== '' ) { $meta[] = '<span>' . m26_icon( 'pin' ) . esc_html( $venue ) . '</span>'; }
	if ( $is_co && get_option( 'm26_co_tv', '' ) ) { $meta[] = '<span>' . m26_icon( 'tv' ) . esc_html( get_option( 'm26_co_tv' ) ) . '</span>'; }
	if ( ! $finished && isset( $m['utcDate'] ) ) { $meta[] = '<span>' . m26_icon( 'clock' ) . esc_html( m26_time( $m['utcDate'] ) ) . '</span>'; }

	// Atributos para los filtros del calendario (inertes en otros shortcodes).
	$f_co   = trim( ( ! empty( $home['id'] ) ? m26_team_name( $home ) : '' ) . '|' . ( ! empty( $away['id'] ) ? m26_team_name( $away ) : '' ), '|' );
	$f_grp  = ! empty( $m['group'] ) ? str_ireplace( 'GROUP_', '', $m['group'] ) : '';
	$f_date = isset( $m['utcDate'] ) ? wp_date( 'Y-m-d', strtotime( $m['utcDate'] ) ) : '';

	ob_start(); ?>
	<article class="m26-card <?php echo $is_co ? 'm26-card--co' : ''; ?>" data-co="<?php echo esc_attr( $f_co ); ?>" data-grp="<?php echo esc_attr( $f_grp ); ?>" data-date="<?php echo esc_attr( $f_date ); ?>">
		<div class="m26-card-head"><?php echo $head_icon . ' ' . esc_html( $head ); // phpcs:ignore ?></div>
		<div class="m26-fixture">
			<div class="m26-side"><?php echo m26_badge( $home ); // phpcs:ignore ?><span class="m26-tn"><?php echo esc_html( m26_team_name( $home ) ); ?></span></div>
			<div class="m26-mid"><?php echo $mid; // phpcs:ignore ?></div>
			<div class="m26-side m26-side--away"><span class="m26-tn"><?php echo esc_html( m26_team_name( $away ) ); ?></span><?php echo m26_badge( $away ); // phpcs:ignore ?></div>
		</div>
		<?php if ( $meta ) : ?><div class="m26-card-meta"><?php echo implode( '', $meta ); // phpcs:ignore ?></div><?php endif; ?>
	</article>
	<?php
	return ob_get_clean();
}

function m26_render_cards( $matches, $empty = '', $paged = false ) {
	if ( empty( $matches ) ) {
		return '<div class="m26-state">' . esc_html( $empty ?: __( 'No hay partidos para mostrar todavía.', 'mundial-2026' ) ) . '</div>';
	}
	usort( $matches, fn( $a, $b ) => strcmp( $a['utcDate'] ?? '', $b['utcDate'] ?? '' ) );

	// En mobile mostramos máx. 4 por carga; en desktop todos.
	$paged = $paged && count( $matches ) > 4;
	$uid = $paged ? 'cards' . wp_rand( 1000, 9999 ) : '';
	$cls = 'm26-cards' . ( $paged ? ' is-paged' : '' );
	$id  = $paged ? ' id="' . esc_attr( $uid ) . '"' : '';

	$out = '<div class="' . $cls . '"' . $id . '>';
	foreach ( $matches as $m ) { $out .= m26_match_card( $m ); }
	$out .= '</div>';

	if ( $paged ) {
		$out .= '<div class="m26-more-wrap"><button type="button" class="m26-more" data-target="' . esc_attr( $uid ) . '">' . esc_html__( 'Cargar más', 'mundial-2026' ) . '</button></div>';
		static $more_js = false;
		if ( ! $more_js ) {
			$more_js = true;
			$out .= '<script>document.addEventListener("click",function(e){var b=e.target.closest(".m26-more");if(!b)return;var w=document.getElementById(b.dataset.target);if(!w)return;var cards=w.querySelectorAll(".m26-card"),added=0;for(var i=4;i<cards.length&&added<4;i++){if(!cards[i].classList.contains("m26-shown")){cards[i].classList.add("m26-shown");added++}}var left=false;for(var j=4;j<cards.length;j++){if(!cards[j].classList.contains("m26-shown")){left=true;break}}if(!left)b.setAttribute("hidden","")});</script>';
		}
	}
	return $out;
}

/* ============================================================
 * 5) SHORTCODES (solo componentes de datos, sin títulos)
 * ============================================================ */
function m26_sc_partidos( $atts ) {
	$a = shortcode_atts( array( 'limite' => 0, 'jornada' => '' ), $atts, 'mundial_partidos' );
	$data = m26_get_matches();
	if ( is_wp_error( $data ) ) { return m26_notice( $data ); }
	$list = array();
	foreach ( $data['matches'] ?? array() as $m ) {
		if ( in_array( $m['status'] ?? '', array( 'SCHEDULED', 'TIMED', 'IN_PLAY', 'PAUSED' ), true ) ) {
			if ( $a['jornada'] !== '' && (string) ( $m['matchday'] ?? '' ) !== (string) $a['jornada'] ) { continue; }
			$list[] = $m;
		}
	}
	usort( $list, fn( $x, $y ) => strcmp( $x['utcDate'] ?? '', $y['utcDate'] ?? '' ) );
	if ( (int) $a['limite'] > 0 ) { $list = array_slice( $list, 0, (int) $a['limite'] ); }
	return m26_styles() . '<div class="m26">' . m26_render_cards( $list, '', true ) . '</div>';
}
add_shortcode( 'mundial_partidos', 'm26_sc_partidos' );

function m26_sc_resultados( $atts ) {
	$a = shortcode_atts( array( 'limite' => 0 ), $atts, 'mundial_resultados' );
	$data = m26_get_matches();
	if ( is_wp_error( $data ) ) { return m26_notice( $data ); }
	$list = array();
	foreach ( $data['matches'] ?? array() as $m ) { if ( ( $m['status'] ?? '' ) === 'FINISHED' ) { $list[] = $m; } }
	usort( $list, fn( $x, $y ) => strcmp( $y['utcDate'] ?? '', $x['utcDate'] ?? '' ) );
	if ( (int) $a['limite'] > 0 ) { $list = array_slice( $list, 0, (int) $a['limite'] ); }
	$empty = __( 'Aún no hay resultados. El torneo arranca el 11 de junio de 2026.', 'mundial-2026' );
	return m26_styles() . '<div class="m26">' . m26_render_cards( $list, $empty ) . '</div>';
}
add_shortcode( 'mundial_resultados', 'm26_sc_resultados' );

function m26_sc_calendario( $atts ) {
	$data = m26_get_matches();
	if ( is_wp_error( $data ) ) { return m26_notice( $data ); }
	$matches = $data['matches'] ?? array();
	if ( empty( $matches ) ) {
		return m26_styles() . '<div class="m26"><div class="m26-state">' . esc_html__( 'El calendario aparecerá pronto.', 'mundial-2026' ) . '</div></div>';
	}
	$order = array( 'GROUP_STAGE', 'LAST_32', 'ROUND_OF_32', 'LAST_16', 'ROUND_OF_16', 'QUARTER_FINALS', 'SEMI_FINALS', 'THIRD_PLACE', 'FINAL' );
	$byStage = array();
	foreach ( $matches as $m ) { $byStage[ $m['stage'] ?? 'GROUP_STAGE' ][] = $m; }
	uksort( $byStage, function( $x, $y ) use ( $order ) {
		$ix = array_search( $x, $order, true ); $iy = array_search( $y, $order, true );
		return ( $ix === false ? 99 : $ix ) <=> ( $iy === false ? 99 : $iy );
	} );

	// Opciones de los filtros, recopiladas de todos los partidos.
	$teams = array(); $groups = array(); $dates = array();
	foreach ( $matches as $m ) {
		foreach ( array( 'homeTeam', 'awayTeam' ) as $k ) {
			$t = $m[ $k ] ?? array();
			if ( ! empty( $t['id'] ) ) { $teams[ m26_team_name( $t ) ] = true; }
		}
		if ( ! empty( $m['group'] ) ) { $groups[ str_ireplace( 'GROUP_', '', $m['group'] ) ] = true; }
		if ( ! empty( $m['utcDate'] ) ) { $dates[] = wp_date( 'Y-m-d', strtotime( $m['utcDate'] ) ); }
	}
	ksort( $teams ); ksort( $groups );
	$dmin = $dates ? ' min="' . esc_attr( min( $dates ) ) . '"' : '';
	$dmax = $dates ? ' max="' . esc_attr( max( $dates ) ) . '"' : '';

	$uid = 'cal' . wp_rand( 1000, 9999 );

	// Barra de filtros.
	$filters = '<div class="m26-filters">';
	if ( $teams ) {
		$opts = '<option value="">' . esc_html__( 'Todos', 'mundial-2026' ) . '</option>';
		foreach ( array_keys( $teams ) as $tn ) { $opts .= '<option value="' . esc_attr( $tn ) . '">' . esc_html( $tn ) . '</option>'; }
		$filters .= '<div class="m26-field"><label for="' . esc_attr( $uid ) . '-co">' . esc_html__( 'País', 'mundial-2026' ) . '</label><select id="' . esc_attr( $uid ) . '-co" class="m26-filter m26-f-co">' . $opts . '</select></div>'; // phpcs:ignore
	}
	if ( $groups ) {
		$opts = '<option value="">' . esc_html__( 'Todos', 'mundial-2026' ) . '</option>';
		foreach ( array_keys( $groups ) as $g ) { $opts .= '<option value="' . esc_attr( $g ) . '">' . esc_html( 'Grupo ' . $g ) . '</option>'; }
		$filters .= '<div class="m26-field"><label for="' . esc_attr( $uid ) . '-grp">' . esc_html__( 'Grupo', 'mundial-2026' ) . '</label><select id="' . esc_attr( $uid ) . '-grp" class="m26-filter m26-f-grp">' . $opts . '</select></div>'; // phpcs:ignore
	}
	$filters .= '<div class="m26-field"><label for="' . esc_attr( $uid ) . '-from">' . esc_html__( 'Desde', 'mundial-2026' ) . '</label><input type="date" id="' . esc_attr( $uid ) . '-from" class="m26-filter m26-f-from"' . $dmin . $dmax . '></div>'; // phpcs:ignore
	$filters .= '<div class="m26-field"><label for="' . esc_attr( $uid ) . '-to">' . esc_html__( 'Hasta', 'mundial-2026' ) . '</label><input type="date" id="' . esc_attr( $uid ) . '-to" class="m26-filter m26-f-to"' . $dmin . $dmax . '></div>'; // phpcs:ignore
	$filters .= '<button type="button" class="m26-filter-reset m26-f-reset">' . esc_html__( 'Limpiar', 'mundial-2026' ) . '</button>';
	$filters .= '</div>';

	$tabs = ''; $panes = ''; $i = 0;
	foreach ( $byStage as $st => $list ) {
		$tabs  .= sprintf( '<button class="m26-tab" role="tab" aria-selected="%s" data-target="%s-%d">%s</button>', $i === 0 ? 'true' : 'false', $uid, $i, esc_html( m26_stage_label( $st ) ) );
		$pane   = m26_render_cards( $list ) // solo la cuadrícula; la paginación la gestiona el JS del calendario
				. '<div class="m26-empty" hidden>' . esc_html__( 'No hay partidos que coincidan con los filtros.', 'mundial-2026' ) . '</div>'
				. '<div class="m26-more-wrap"><button type="button" class="m26-more">' . esc_html__( 'Cargar más', 'mundial-2026' ) . '</button></div>';
		$panes .= sprintf( '<div class="m26-pane %s" id="%s-%d" role="tabpanel">%s</div>', $i === 0 ? 'on' : '', $uid, $i, $pane );
		$i++;
	}

	// JS único: pestañas + filtros (país/grupo/fechas) + paginación (6 desktop / 4 mobile).
	$js = '';
	static $cal_js = false;
	if ( ! $cal_js ) {
		$cal_js = true;
		$js = '<script>(function(){'
			. 'function ps(){return window.matchMedia("(max-width:480px)").matches?4:6;}'
			. 'function flt(c){function v(s){var e=c.querySelector(s);return e?e.value:"";}return{co:v(".m26-f-co"),grp:v(".m26-f-grp"),from:v(".m26-f-from"),to:v(".m26-f-to")};}'
			. 'function ok(el,f){if(f.co&&(el.getAttribute("data-co")||"").split("|").indexOf(f.co)<0)return false;if(f.grp&&(el.getAttribute("data-grp")||"")!==f.grp)return false;var d=el.getAttribute("data-date")||"";if(f.from&&d&&d<f.from)return false;if(f.to&&d&&d>f.to)return false;return true;}'
			. 'function draw(c){var p=c.querySelector(".m26-pane.on");if(!p)return;var f=flt(c),lim=parseInt(p.getAttribute("data-rev")||ps(),10),sh=0,mt=0;p.querySelectorAll(".m26-card").forEach(function(el){if(ok(el,f)){mt++;if(sh<lim){el.hidden=false;sh++;}else{el.hidden=true;}}else{el.hidden=true;}});var b=p.querySelector(".m26-more");if(b)b.hidden=mt<=sh;var em=p.querySelector(".m26-empty");if(em)em.hidden=mt>0;}'
			. 'function rst(c){c.querySelectorAll(".m26-pane").forEach(function(p){p.setAttribute("data-rev",ps());});}'
			. 'document.addEventListener("click",function(e){'
			.   'var t=e.target.closest(".m26-tab");if(t){var c=t.closest(".m26-cal");c.querySelectorAll(".m26-tab").forEach(function(b){b.setAttribute("aria-selected","false");});t.setAttribute("aria-selected","true");c.querySelectorAll(".m26-pane").forEach(function(p){p.classList.remove("on");});var pn=document.getElementById(t.dataset.target);if(pn){pn.classList.add("on");pn.setAttribute("data-rev",ps());}draw(c);return;}'
			.   'var m=e.target.closest(".m26-more");if(m){var pn=m.closest(".m26-pane"),c=m.closest(".m26-cal");if(pn&&c){pn.setAttribute("data-rev",parseInt(pn.getAttribute("data-rev")||ps(),10)+ps());draw(c);}return;}'
			.   'var r=e.target.closest(".m26-f-reset");if(r){var c=r.closest(".m26-cal");if(c){c.querySelectorAll(".m26-filter").forEach(function(i){i.value="";});rst(c);draw(c);}return;}'
			. '});'
			. 'function onf(e){var i=e.target.closest(".m26-filter");if(!i)return;var c=i.closest(".m26-cal");if(!c)return;rst(c);draw(c);}'
			. 'document.addEventListener("change",onf);document.addEventListener("input",onf);'
			. 'function boot(){document.querySelectorAll(".m26-cal").forEach(function(c){c.classList.add("m26-js");rst(c);draw(c);});}'
			. 'if(document.readyState!=="loading"){boot();}else{document.addEventListener("DOMContentLoaded",boot);}'
			. '})();</script>';
	}
	return m26_styles() . '<div class="m26"><div class="m26-cal">' . $filters . '<div class="m26-tabs" role="tablist">' . $tabs . '</div>' . $panes . '</div></div>' . $js;
}
add_shortcode( 'mundial_calendario', 'm26_sc_calendario' );

/** [mundial_grupos] / [mundial_posiciones grupo="K"] · tema="oscuro" (def) | "claro" */
function m26_sc_grupos( $atts ) {
	$a = shortcode_atts( array( 'grupo' => '', 'tema' => 'claro' ), $atts, 'mundial_grupos' );
	$data = m26_get_standings();
	if ( is_wp_error( $data ) ) { return m26_notice( $data ); }
	$tables = array();
	foreach ( $data['standings'] ?? array() as $s ) { if ( ( $s['type'] ?? 'TOTAL' ) === 'TOTAL' ) { $tables[] = $s; } }
	$dark = ( $a['tema'] !== 'claro' );
	$want = $a['grupo'] !== '' ? 'GROUP_' . strtoupper( $a['grupo'] ) : '';

	if ( empty( $tables ) ) {
		$inner = '<div class="m26-state">' . esc_html__( 'Las tablas se llenan cuando empieza el torneo (11 de junio).', 'mundial-2026' ) . '</div>';
	} else {
		$gid = 'grp' . wp_rand( 1000, 9999 );
		$cards = '';
		$count = 0;
		foreach ( $tables as $s ) {
			$g = $s['group'] ?? '';
			if ( $want !== '' && strcasecmp( $g, $want ) !== 0 ) { continue; }
			$cards .= m26_group_card( $s );
			$count++;
		}
		$groups = '<div class="m26-groups' . ( $dark ? '' : ' is-light' ) . '" id="' . esc_attr( $gid ) . '">' . $cards . '</div>';
		// Solo activamos carrusel cuando hay más de un grupo (en mobile no tiene sentido para 1).
		if ( $count > 1 ) {
			$nav  = '<div class="m26-carousel-controls">';
			$nav .= '<button type="button" class="m26-carousel-nav m26-carousel-nav--prev" data-target="' . esc_attr( $gid ) . '" data-dir="-1" aria-label="' . esc_attr__( 'Anterior', 'mundial-2026' ) . '" disabled><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>';
			$nav .= '<button type="button" class="m26-carousel-nav m26-carousel-nav--next" data-target="' . esc_attr( $gid ) . '" data-dir="1" aria-label="' . esc_attr__( 'Siguiente', 'mundial-2026' ) . '"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>';
			$nav .= '</div>';
			$inner = '<div class="m26-groups-carousel' . ( $dark ? '' : ' is-light' ) . '">' . $groups . $nav . '</div>';
		} else {
			$inner = $groups;
		}
	}
	$wrap = $dark ? '<div class="m26-dark">' . $inner . '</div>' : $inner;

	$js = '';
	static $carousel_js = false;
	if ( ! $carousel_js && ! empty( $tables ) ) {
		$carousel_js = true;
		$js = '<script>(function(){document.addEventListener("click",function(e){var b=e.target.closest(".m26-carousel-nav");if(!b||b.disabled)return;var w=document.getElementById(b.dataset.target);if(!w)return;var card=w.querySelector(".m26-grp");if(!card)return;var step=card.getBoundingClientRect().width+12;w.scrollBy({left:step*(+b.dataset.dir||1),behavior:"smooth"})});function sync(w){var prev=document.querySelector(\'.m26-carousel-nav--prev[data-target="\'+w.id+\'"]\'),next=document.querySelector(\'.m26-carousel-nav--next[data-target="\'+w.id+\'"]\');if(!prev||!next)return;var max=w.scrollWidth-w.clientWidth-1;if(max<=0){prev.disabled=true;next.disabled=true;return}prev.disabled=w.scrollLeft<=2;next.disabled=w.scrollLeft>=max}function init(){document.querySelectorAll(".m26-groups-carousel .m26-groups").forEach(function(w){sync(w);if(!w.dataset.m26Bound){w.dataset.m26Bound="1";w.addEventListener("scroll",function(){sync(w)},{passive:true})}})}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init);else init();window.addEventListener("resize",init);})();</script>';
	}
	return m26_styles() . '<div class="m26">' . $wrap . '</div>' . $js;
}
add_shortcode( 'mundial_grupos', 'm26_sc_grupos' );
add_shortcode( 'mundial_posiciones', 'm26_sc_grupos' );

function m26_group_card( $s ) {
	$g = $s['group'] ?? '';
	$has_co = false;
	foreach ( $s['table'] ?? array() as $r ) { if ( m26_is_co( $r['team'] ?? array() ) ) { $has_co = true; break; } }
	ob_start(); ?>
	<div class="m26-grp <?php echo $has_co ? 'm26-grp--co' : ''; ?>">
		<h3><?php echo $g ? esc_html( m26_group_label( $g ) ) : esc_html__( 'Tabla', 'mundial-2026' ); ?></h3>
		<ol>
		<?php foreach ( $s['table'] ?? array() as $r ) :
			$pos = (int) ( $r['position'] ?? 0 ); $team = $r['team'] ?? array(); $co = m26_is_co( $team ); $qual = $pos <= 2; ?>
			<li class="<?php echo $qual ? 'qual' : ''; ?> <?php echo $co ? 'm26-row-co' : ''; ?>">
				<span class="pos"><?php echo esc_html( $pos ); ?></span>
				<span class="nm"><?php echo m26_badge( $team ); // phpcs:ignore ?><span class="t"><?php echo esc_html( m26_team_name( $team ) ); ?></span></span>
				<span class="pts"><?php echo (int) ( $r['points'] ?? 0 ); ?></span>
			</li>
		<?php endforeach; ?>
		</ol>
	</div>
	<?php
	return ob_get_clean();
}

/** [mundial_goleadores limite="8"] · tema="oscuro" (def) | "claro" */
function m26_sc_goleadores( $atts ) {
	$a = shortcode_atts( array( 'limite' => 8, 'tema' => 'oscuro' ), $atts, 'mundial_goleadores' );
	$data = m26_get_scorers();
	if ( is_wp_error( $data ) ) { return m26_notice( $data ); }
	$scorers = $data['scorers'] ?? array();
	$dark = ( $a['tema'] !== 'claro' );

	if ( empty( $scorers ) ) {
		$inner = '<div class="m26-state">' . esc_html__( 'El torneo aún no comienza: los marcadores arrancan en 0. Se actualiza desde el partido inaugural.', 'mundial-2026' ) . '</div>';
	} else {
		$scorers = array_slice( $scorers, 0, max( 1, (int) $a['limite'] ) );
		$inner = '<div class="m26-scorers' . ( $dark ? '' : ' is-light' ) . '">';
		foreach ( $scorers as $i => $sc ) {
			$player = $sc['player'] ?? array(); $team = $sc['team'] ?? array(); $co = m26_is_co( $team );
			$name = $player['name'] ?? 'Jugador';

			// Foto: la API no la entrega. Avatar con iniciales sobre el color del país,
			// conectable vía filtro 'm26_player_photo' para inyectar fotos reales luego.
			$photo_url = apply_filters( 'm26_player_photo', '', $player, $team );
			$pc = m26_team_color( m26_tla( $team ) );
			if ( $photo_url ) {
				$photo = '<span class="m26-photo"><img src="' . esc_url( $photo_url ) . '" alt="" loading="lazy"></span>';
			} else {
				$photo = '<span class="m26-photo" style="background:' . esc_attr( $pc ) . ';color:' . esc_attr( m26_text_on( $pc ) ) . '">' . esc_html( m26_initials( $name ) ) . '</span>';
			}

			$stats = sprintf(
				'<div class="m26-stats"><span><b>%d</b><small>PJ</small></span><span><b>%d</b><small>Asist</small></span><span><b>%d</b><small>Penal</small></span></div>',
				(int) ( $sc['playedMatches'] ?? 0 ), (int) ( $sc['assists'] ?? 0 ), (int) ( $sc['penalties'] ?? 0 )
			);

			$inner .= sprintf(
				'<div class="m26-sc %s %s"><span class="rank">%dº</span>%s<div class="who"><span class="pname">%s</span><span class="pteam">%s%s</span>%s</div><span class="goals">%d<small>Goles</small></span></div>',
				$i === 0 ? 'top1' : '', $co ? 'm26-sc--co' : '', $i + 1, $photo,
				esc_html( $name ), m26_badge( $team ), esc_html( m26_team_name( $team ) ), $stats, (int) ( $sc['goals'] ?? 0 )
			);
		}
		$inner .= '</div>';
	}
	$wrap = $dark ? '<div class="m26-dark">' . $inner . '</div>' : $inner;
	return m26_styles() . '<div class="m26">' . $wrap . '</div>';
}
add_shortcode( 'mundial_goleadores', 'm26_sc_goleadores' );

/** [mundial_contador] */
function m26_sc_contador( $atts ) {
	$a = shortcode_atts( array( 'fecha' => M26_INAUGURAL, 'titulo' => 'Faltan para el partido inaugural · 11 jun 2026' ), $atts, 'mundial_contador' );
	$uid = 'co' . wp_rand( 1000, 9999 );
	ob_start(); ?>
	<div class="m26"><div class="m26-count" id="<?php echo esc_attr( $uid ); ?>" data-deadline="<?php echo esc_attr( $a['fecha'] ); ?>">
		<p class="lbl"><?php echo esc_html( $a['titulo'] ); ?></p>
		<div class="clock">
			<div class="box"><div class="num" data-d>00</div><div class="cap">Días</div></div>
			<div class="box"><div class="num" data-h>00</div><div class="cap">Horas</div></div>
			<div class="box"><div class="num" data-m>00</div><div class="cap">Min</div></div>
			<div class="box"><div class="num" data-s>00</div><div class="cap">Seg</div></div>
		</div>
	</div></div>
	<script>(function(){var el=document.getElementById("<?php echo esc_js( $uid ); ?>");if(!el)return;var dl=new Date(el.dataset.deadline).getTime();var p=function(n){return String(n).padStart(2,"0")};function t(){var d=dl-Date.now();if(d<0)d=0;el.querySelector("[data-d]").textContent=p(Math.floor(d/864e5));el.querySelector("[data-h]").textContent=p(Math.floor(d/36e5)%24);el.querySelector("[data-m]").textContent=p(Math.floor(d/6e4)%60);el.querySelector("[data-s]").textContent=p(Math.floor(d/1e3)%60)}t();setInterval(t,1000)})();</script>
	<?php
	return m26_styles() . ob_get_clean();
}
add_shortcode( 'mundial_contador', 'm26_sc_contador' );

/** [mundial_iframe tipo="calendario" alto="900"] */
function m26_sc_iframe( $atts ) {
	$a = shortcode_atts( array( 'tipo' => 'calendario', 'alto' => '700', 'grupo' => '', 'limite' => '', 'tema' => '' ), $atts, 'mundial_iframe' );
	$args = array( 'm26_embed' => sanitize_key( $a['tipo'] ) );
	if ( $a['grupo'] !== '' )  { $args['grupo']  = sanitize_text_field( $a['grupo'] ); }
	if ( $a['limite'] !== '' ) { $args['limite'] = (int) $a['limite']; }
	if ( $a['tema'] !== '' )   { $args['tema']   = sanitize_key( $a['tema'] ); }
	$src = add_query_arg( $args, home_url( '/' ) );
	return sprintf( '<iframe class="m26-iframe" src="%s" height="%d" loading="lazy" title="Widget Mundial 2026" style="width:100%%;border:0"></iframe>', esc_url( $src ), (int) $a['alto'] );
}
add_shortcode( 'mundial_iframe', 'm26_sc_iframe' );

/* ============================================================
 * 6) ENDPOINT IFRAME. /?m26_embed=calendario
 * ============================================================ */
add_filter( 'query_vars', function( $vars ) { $vars[] = 'm26_embed'; return $vars; } );
add_action( 'template_redirect', function() {
	$type = get_query_var( 'm26_embed' );
	if ( ! $type ) { return; }
	$grupo  = isset( $_GET['grupo'] ) ? sanitize_text_field( wp_unslash( $_GET['grupo'] ) ) : '';
	$limite = isset( $_GET['limite'] ) ? (int) $_GET['limite'] : 0;
	$tema   = isset( $_GET['tema'] ) ? sanitize_key( wp_unslash( $_GET['tema'] ) ) : '';
	switch ( sanitize_key( $type ) ) {
		case 'resultados': $html = do_shortcode( '[mundial_resultados limite="' . $limite . '"]' ); break;
		case 'calendario': $html = do_shortcode( '[mundial_calendario]' ); break;
		case 'goleadores': $html = do_shortcode( '[mundial_goleadores limite="' . ( $limite ?: 8 ) . '" tema="' . esc_attr( $tema ?: 'oscuro' ) . '"]' ); break;
		case 'contador':   $html = do_shortcode( '[mundial_contador]' ); break;
		case 'posiciones':
		case 'grupos':     $html = do_shortcode( '[mundial_grupos grupo="' . esc_attr( $grupo ) . '" tema="' . esc_attr( $tema ?: 'claro' ) . '"]' ); break;
		case 'partidos':
		default:           $html = do_shortcode( '[mundial_partidos limite="' . $limite . '"]' ); break;
	}
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	?><!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mundial 2026</title><style>body{margin:0;padding:12px;background:#fff}</style></head><body><?php echo $html; // phpcs:ignore ?></body></html><?php
	exit;
} );

/* ============================================================
 * 7) AJUSTES
 * ============================================================ */
add_action( 'admin_menu', function() {
	add_options_page( __( 'Mundial 2026', 'mundial-2026' ), __( 'Mundial 2026', 'mundial-2026' ), 'manage_options', 'mundial-2026', 'm26_settings_page' );
} );
add_action( 'admin_init', function() {
	register_setting( 'm26_settings', 'm26_token', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'm26_settings', 'm26_cache', array( 'sanitize_callback' => 'absint', 'default' => 5 ) );
	register_setting( 'm26_settings', 'm26_co_tv', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => 'Caracol · RCN' ) );
	register_setting( 'm26_settings', 'm26_tz_prefix', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
} );

function m26_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( isset( $_POST['m26_flush'] ) && check_admin_referer( 'm26_flush_cache' ) ) {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_m26_%' OR option_name LIKE '_transient_timeout_m26_%'" );
		echo '<div class="updated notice"><p>' . esc_html__( 'Caché limpiada.', 'mundial-2026' ) . '</p></div>';
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Mundial 2026 — Widgets', 'mundial-2026' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'm26_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="m26_token"><?php esc_html_e( 'Token de la API', 'mundial-2026' ); ?></label></th>
				<td><input name="m26_token" id="m26_token" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'm26_token', '' ) ); ?>" autocomplete="off">
				<p class="description"><?php printf( esc_html__( 'Regístrate gratis en %s.', 'mundial-2026' ), '<a href="https://www.football-data.org/client/register" target="_blank" rel="noopener">football-data.org</a>' ); ?></p></td></tr>
				<tr><th scope="row"><label for="m26_cache"><?php esc_html_e( 'Caché (minutos)', 'mundial-2026' ); ?></label></th>
				<td><input name="m26_cache" id="m26_cache" type="number" min="1" max="60" value="<?php echo esc_attr( get_option( 'm26_cache', 5 ) ); ?>" class="small-text">
				<p class="description"><?php esc_html_e( 'Plan gratis: ~10 peticiones/min. 5 min es seguro.', 'mundial-2026' ); ?></p></td></tr>
				<tr><th scope="row"><label for="m26_tz_prefix"><?php esc_html_e( 'Prefijo de zona horaria', 'mundial-2026' ); ?></label></th>
				<td><input name="m26_tz_prefix" id="m26_tz_prefix" type="text" class="small-text" value="<?php echo esc_attr( get_option( 'm26_tz_prefix', '' ) ); ?>" placeholder="auto">
				<p class="description"><?php printf( esc_html__( 'Se añade junto a la hora (ej.: 9:00 pm COL). Vacío = automático según la zona horaria de WordPress. Detectado ahora: %s', 'mundial-2026' ), '<code>' . esc_html( m26_tz_label() ) . '</code>' ); ?></p></td></tr>
				<tr><th scope="row"><label for="m26_co_tv"><?php esc_html_e( 'Canal de Colombia', 'mundial-2026' ); ?></label></th>
				<td><input name="m26_co_tv" id="m26_co_tv" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'm26_co_tv', 'Caracol · RCN' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Se muestra en las tarjetas de Colombia. Vacío = oculto.', 'mundial-2026' ); ?></p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<form method="post"><?php wp_nonce_field( 'm26_flush_cache' ); ?><input type="hidden" name="m26_flush" value="1"><?php submit_button( __( 'Limpiar caché ahora', 'mundial-2026' ), 'secondary' ); ?></form>
		<hr>
		<h2><?php esc_html_e( 'Shortcodes (solo datos, sin títulos)', 'mundial-2026' ); ?></h2>
		<table class="widefat striped" style="max-width:820px"><tbody>
			<tr><td><code>[mundial_calendario]</code></td><td><?php esc_html_e( 'Fixtures completos con pestañas por fase.', 'mundial-2026' ); ?></td></tr>
			<tr><td><code>[mundial_partidos limite="6"]</code></td><td><?php esc_html_e( 'Próximos partidos.', 'mundial-2026' ); ?></td></tr>
			<tr><td><code>[mundial_resultados limite="10"]</code></td><td><?php esc_html_e( 'Resultados finalizados.', 'mundial-2026' ); ?></td></tr>
			<tr><td><code>[mundial_grupos]</code></td><td><?php esc_html_e( 'Los 12 grupos en cards blancas. Attrs: grupo="K", tema="oscuro".', 'mundial-2026' ); ?></td></tr>
			<tr><td><code>[mundial_goleadores]</code></td><td><?php esc_html_e( 'Bota de Oro. Attr: tema="claro".', 'mundial-2026' ); ?></td></tr>
			<tr><td><code>[mundial_contador]</code></td><td><?php esc_html_e( 'Cuenta regresiva al inaugural.', 'mundial-2026' ); ?></td></tr>
			<tr><td><code>[mundial_iframe tipo="calendario" alto="900"]</code></td><td><?php esc_html_e( 'Cualquiera como iframe.', 'mundial-2026' ); ?></td></tr>
		</tbody></table>
	</div>
	<?php
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=mundial-2026' ) ) . '">' . esc_html__( 'Ajustes', 'mundial-2026' ) . '</a>' );
	return $links;
} );
