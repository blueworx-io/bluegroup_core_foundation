<?php
/**
 * Checks the page lock for a login WordPress cleans the HTML of.
 *
 * WordPress cleans everything such a login saves, the whole page and not only
 * what changed. The theme's Client Admin is one. Run by
 * page-lock-spectra.spec.js against the test site, from the command line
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
// Spectra cleans such a save too, so it has to be on.
if ( ! in_array( 'spectra-blocks/spectra-blocks.php', (array) get_option( 'active_plugins' ), true ) ) {
	$failed[] = 'Spectra Blocks is not active';
}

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
	'a setting Spectra checks'      => $words( 'Old', array( 'htmlAttributes' => array( array( 'attribute' => 'aria-label', 'value' => 'Terms & Conditions' ) ) ) ),
	'custom JavaScript'             => $words( 'Old', array( 'spectraCustomJS' => 'a => a && a.focus()' ) ) . '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
	'CSS on a standard block'       => '<!-- wp:paragraph {"style":{"css":"color:red;"}} --><p>Old</p><!-- /wp:paragraph -->',
	'a script in the same markup'   => '<!-- wp:html --><p>Old</p><script>if (1 < 2) { a("<b>"); }</script><iframe src="https://example.test/map?a=1&b=2"></iframe><!-- /wp:html -->',
	'a script beside a form'        => '<!-- wp:html --><p>Old</p><form><select><option>A</option></select><textarea></textarea></form><script>go()</script><!-- /wp:html -->',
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
	'a tag copied out of a script'    => array( '<!-- wp:html --><script>var t = \'<img src=x onclick="run()">\';</script><!-- /wp:html --><!-- wp:html --><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><script>var t = \'<img src=x onclick="run()">\';</script><!-- /wp:html --><!-- wp:html --><p>New</p><img src=x onclick="run()"><!-- /wp:html -->' ),
	'a tag copied out of a comment'   => array( '<!-- wp:html --><!-- <a href="#" onclick="run()">x</a> --><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><p>New</p><a href="#" onclick="run()">x</a><!-- /wp:html -->' ),
	'a tag copied out of a value'     => array( '<!-- wp:html --><p title="> <b onclick=run()> ">Old</p><!-- /wp:html -->', '<!-- wp:html --><p>New</p><b onclick=run()><!-- /wp:html -->' ),
	'a script read as a formula'      => array( '<!-- wp:html --><script>var t = \'<img src=x onclick="run()">\';</script><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><math><script>var t = \'<img src=x onclick="run()">\';</script></math><p>New</p><!-- /wp:html -->', '#<math>\s*<script#' ),
	'a script moved into a text box'  => array( '<!-- wp:html --><textarea></textarea><script>var t = \'</textarea><img src=x onclick="run()">\';</script><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><textarea><script>var t = \'</textarea><img src=x onclick="run()">\';</script></textarea><p>New</p><!-- /wp:html -->', '#<textarea>\s*<script#' ),
	'a formula left open before one'  => array( '<!-- wp:html --><p>Old</p><!-- /wp:html --><!-- wp:html --><script>var t = \'<img src=x onclick="run()">\';</script><!-- /wp:html -->', '<!-- wp:html --><p>New</p><math><!-- /wp:html --><!-- wp:html --><script>var t = \'<img src=x onclick="run()">\';</script><!-- /wp:html -->', '#<math>#' ),
	'a tag read out of a script'      => array( '<!-- wp:html --><template><b>x</b></template><script>var t = \'</template><img src=x onclick="run()">\';</script><!-- /wp:html --><!-- wp:html --><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><template><b>x</b></template><script>var t = \'</template><img src=x onclick="run()">\';</script><!-- /wp:html --><!-- wp:html --><p>New</p><img src=x onclick="run()"><!-- /wp:html -->' ),
	'a tag copied out of a template'  => array( '<!-- wp:html --><template><b onclick="run()">x</b></template><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><p>New</p><b onclick="run()">x</b><!-- /wp:html -->' ),
	'a tag copied out of a bad tag'   => array( '<!-- wp:html --><!x <b onclick="run()">x</b><p>Old</p><!-- /wp:html -->', '<!-- wp:html --><p>New</p><b onclick="run()">x</b><!-- /wp:html -->' ),
	'a setting copied into the words' => array( $words( 'Old', array( 'spectraCustomCSS' => $css ) ), $words( 'New ' . $css, array( 'spectraCustomCSS' => $css ) ) ),
);
foreach ( $never as $what => $pair ) {
	list( , $stored ) = $save( $pair[0], $pair[1] );
	if ( isset( $pair[2] ) && preg_match( $pair[2], $stored ) ) {
		$failed[] = "$what: $stored";
	}
	foreach ( parse_blocks( $stored ) as $block ) {
		$shown = ( isset( $block['attrs']['text'] ) ? $block['attrs']['text'] : '' ) . $block['innerHTML'];
		$shown = preg_replace( '#<script>var t.*?</script>|<!-- <a.*?-->|title="[^"]*"#', '', $shown );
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

// A small save cannot tie the site up.
$many  = '<!-- wp:html -->' . $svg . '<p>Old</p><!-- /wp:html -->';
$start = microtime( true );
$save( $many, str_replace( 'Old', str_repeat( '<svg x>', 4000 ), $many ) );
if ( microtime( true ) - $start > 20 ) {
	$failed[] = 'slow: ' . round( microtime( true ) - $start ) . ' seconds';
}
$list  = '<!-- wp:list --><ul>' . str_repeat( '<!-- wp:list-item --><li>Old <b>x</b></li><!-- /wp:list-item -->', 1000 ) . '</ul><!-- /wp:list -->';
$start = microtime( true );
$save( $list, str_replace( 'Old', 'New & newer', $list ) );
if ( microtime( true ) - $start > 20 ) {
	$failed[] = 'slow list: ' . round( microtime( true ) - $start ) . ' seconds';
}

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $made );
remove_role( 'bw_test_cleaned' );
echo wp_json_encode( $failed );
