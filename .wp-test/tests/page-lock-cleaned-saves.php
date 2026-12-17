<?php
/**
 * Checks the page lock for a login WordPress cleans the HTML of.
 *
 * WordPress cleans everything such a login saves, the whole page and not only
 * what changed. The theme's Client Admin is one. Run by
 * page-lock-cleaned-saves.spec.js against the test site, from the command line
 * only: php page-lock-cleaned-saves.php <path to wp-load.php>. Prints one line
 * of JSON: the checks that failed.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require $argv[1];

$caps = get_role( 'editor' )->capabilities;
unset( $caps['unfiltered_html'] );
add_role( 'bw_test_cleaned', 'Cleaned', $caps );
$made   = wp_insert_user( array( 'user_login' => 'bw-cleaned-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'bw_test_cleaned' ) );
$admin  = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$failed = array();

$as = function ( $user ) {
	wp_set_current_user( $user );
	kses_init();
};
$words = function ( $text, $more = array() ) {
	return '<!-- wp:spectra/content ' . serialize_block_attributes( array( 'text' => $text ) + $more ) . ' /-->';
};
$same = function ( $content ) {
	return serialize_blocks( parse_blocks( $content ) );
};
// A locked page an administrator built, then saved over by the cleaned login: [ status, what is stored, its revision ].
$save = function ( $built, $sent ) use ( $as, $admin, $made ) {
	$as( $admin );
	$id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Cleaned', 'post_content' => $built ) ) );
	update_post_meta( $id, '_blueworx_page_lock', true );
	$as( $made );
	$request = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $id );
	$request->set_param( 'content', $sent );
	$status = rest_do_request( $request )->get_status();
	clean_post_cache( $id );
	$stored    = get_post( $id )->post_content;
	$revisions = wp_get_post_revisions( $id );
	$as( $admin );
	wp_delete_post( $id, true );
	return array( $status, $stored, $revisions ? reset( $revisions )->post_content : $stored );
};

$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24"><path d="M1 1h2" fill="currentColor"/></svg>';
$mark = '<mark style="background-color:rgba(0, 0, 0, 0);color:#ff0000" class="has-inline-color">red</mark>';
$html = '<!-- wp:html --><script>var a = 1;</script><!-- /wp:html -->';

// Only the words change: they are saved, and everything round them stays as built.
$saved = array(
	'a highlighted word'            => $words( "Old $mark word" ),
	'a paragraph beside one'        => $words( "Kept $mark" ) . '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
	'a style ending in a semicolon' => $words( 'Old <span style="color:#ff0000;">x</span>' ),
	'an ampersand in a setting'     => $words( 'Old', array( 'background' => array( 'media' => array( 'url' => 'https://example.test/a.jpg?a=1&b=2' ) ) ) ),
	'custom CSS'                    => $words( 'Old', array( 'spectraCustomCSS' => 'a > b{color:red}' ) ),
	'a drawing in a setting'        => $words( 'Old', array( 'icon' => $svg ) ),
	'a drawing beside the words'    => '<!-- wp:uagb/info-box {"block_id":"a1"} --><div class="b">' . $svg . '<p class="t">Old</p></div><!-- /wp:uagb/info-box -->',
	'custom HTML beside the words'  => $svg . $html . $words( "Old $mark" ),
);
foreach ( $saved as $what => $built ) {
	$want                   = $same( str_replace( 'Old', 'New', $built ) );
	list( $status, $a, $b ) = $save( $built, str_replace( 'Old', 'New', $built ) );
	if ( 200 !== $status || $same( $a ) !== $want || $same( $b ) !== $want ) {
		$failed[] = "$what: $status $a";
	}
}

// What the person adds is still cleaned, or refused.
$css   = 'a > b{}</style><script>evil()</script>';
$never = array(
	'a script in the words'           => array( $words( "Old $mark" ), $words( "New $mark<script>evil()</script>" ) ),
	'an event in the words'           => array( $words( "Old $mark" ), $words( "New $mark<b onclick=\"evil()\">x</b>" ) ),
	'a changed script'                => array( $html . $words( 'Old' ), str_replace( 'a = 1', 'evil()', $html ) . $words( 'New' ) ),
	'a drawing used to break a tag'   => array( $words( "Old $svg" ), $words( 'New <a title="' . $svg . '" onclick="evil()">k</a>' ) ),
	'a setting copied into the words' => array( $words( 'Old', array( 'spectraCustomCSS' => $css ) ), $words( 'New ' . $css, array( 'spectraCustomCSS' => $css ) ) ),
);
foreach ( $never as $what => $pair ) {
	list( , $stored ) = $save( $pair[0], $pair[1] );
	foreach ( parse_blocks( $stored ) as $block ) {
		$shown = ( isset( $block['attrs']['text'] ) ? $block['attrs']['text'] : '' ) . $block['innerHTML'];
		if ( preg_match( '#<script[^>]*>[^<]*evil|<[^>]*\sonclick=#', $shown ) ) {
			$failed[] = "$what: $stored";
		}
	}
}

// A save that cleaning would spoil is refused out loud, not dropped in silence.
list( $status, $stored ) = $save( $words( 'Old <mark style="color:rgba(1, 2, 3, 0.5)">x</mark>' ), $words( 'New <mark  style="color:rgba(1, 2, 3, 0.5)">x</mark>' ) );
if ( 403 !== $status && false === strpos( $stored, 'New' ) ) {
	$failed[] = "dropped in silence: $status $stored";
}

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $made );
remove_role( 'bw_test_cleaned' );
echo wp_json_encode( $failed );
