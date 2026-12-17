<?php
namespace Blueworx\PageLock\Tests;

use PHPUnit\Framework\TestCase;
use Blueworx\PageLock\v1\Lock;

/**
 * A client may change the words, links, images and show/hide of a Spectra
 * block, but not its colours, spacing, fonts or layout. Administrators may
 * change anything.
 */
final class PageLockStylesTest extends TestCase {

	protected function setUp(): void {
		bwpe_stub_reset();
		$GLOBALS['bwpl_removed']       = [];
		$GLOBALS['bwpl_blocks']        = [];
		$GLOBALS['bwpl_revisions']     = [];
		$GLOBALS['bwpl_wpautop_fails'] = [];
		$restoring = new \ReflectionProperty( Lock::class, 'restoring' );
		$restoring->setAccessible( true );
		$restoring->setValue( null, 0 );
	}

	private function page( int $id, string $content, bool $locked = true ): object {
		$GLOBALS['bwpe_stub']['posts'][ $id ] = [ 'ID' => $id, 'post_type' => 'page', 'post_content' => $content ];
		if ( $locked ) {
			$GLOBALS['bwpe_stub']['meta'][ $id ][ Lock::META ] = '1';
		}
		return get_post( $id );
	}

	private function admin(): void {
		$GLOBALS['bwpe_stub']['capabilities'] = [ 'manage_options' ];
	}

	/** A Spectra container holding a Spectra text block and a button. */
	private static function section( array $container = [], array $text = [], array $button = [], string $words = 'Hello' ): string {
		$json = static function ( array $attrs ): string {
			return $attrs ? ' ' . json_encode( $attrs ) : '';
		};
		return '<!-- wp:spectra/container' . $json( $container ) . ' --><div class="wp-block-spectra-container">'
			. '<!-- wp:spectra/content' . $json( $text ) . ' --><p>' . $words . '</p><!-- /wp:spectra/content -->'
			. '<!-- wp:spectra/button' . $json( $button ) . ' --><a>Go</a><!-- /wp:spectra/button -->'
			. '</div><!-- /wp:spectra/container -->';
	}

	private const BUILT = [
		'backgroundColor' => 'primary',
		'style'           => [ 'spacing' => [ 'padding' => [ 'top' => '40px' ] ] ],
		'layout'          => [ 'type' => 'flex' ],
	];

	// Refused.

	public function test_a_changed_background_colour_is_refused(): void {
		$was = self::section( self::BUILT );
		$this->assertTrue( Lock::refuses( $was, self::section( [ 'backgroundColor' => 'secondary' ] + self::BUILT ) ) );
	}

	public function test_a_removed_or_added_style_is_refused(): void {
		$was = self::section( self::BUILT );
		$this->assertTrue( Lock::refuses( $was, self::section( [ 'backgroundColor' => 'primary' ] ) ), 'removed' );
		$this->assertTrue( Lock::refuses( $was, self::section( self::BUILT + [ 'gradient' => 'sunset' ] ) ), 'added' );
		$this->assertTrue( Lock::refuses( self::section(), self::section( [ 'backgroundColor' => 'primary' ] ) ), 'added to a block with no settings' );
	}

	public function test_spacing_fonts_and_layout_are_refused(): void {
		$was = self::section( self::BUILT, [ 'fontSize' => 'large' ] );
		$this->assertTrue( Lock::refuses( $was, self::section( [ 'style' => [ 'spacing' => [ 'padding' => [ 'top' => '80px' ] ] ] ] + self::BUILT, [ 'fontSize' => 'large' ] ) ), 'spacing' );
		$this->assertTrue( Lock::refuses( $was, self::section( self::BUILT, [ 'fontSize' => 'small' ] ) ), 'font size' );
		$this->assertTrue( Lock::refuses( $was, self::section( self::BUILT, [ 'fontSize' => 'large', 'fontFamily' => 'serif' ] ) ), 'font family' );
		$this->assertTrue( Lock::refuses( $was, self::section( [ 'layout' => [ 'type' => 'grid' ] ] + self::BUILT, [ 'fontSize' => 'large' ] ) ), 'layout' );
		$this->assertTrue( Lock::refuses( $was, self::section( [ 'width' => '50%' ] + self::BUILT, [ 'fontSize' => 'large' ] ) ), 'width' );
	}

	public function test_a_style_on_a_block_inside_another_is_refused(): void {
		$was = self::section( self::BUILT, [], [ 'textColor' => 'white' ] );
		$this->assertTrue( Lock::refuses( $was, self::section( self::BUILT, [], [ 'textColor' => 'black' ] ) ) );
	}

	public function test_a_style_in_a_legacy_spectra_block_is_refused(): void {
		$was = '<!-- wp:uagb/container {"backgroundColor":"#fff","block_id":"abc12345"} --><div></div><!-- /wp:uagb/container -->';
		$this->assertTrue( Lock::refuses( $was, '<!-- wp:uagb/container {"backgroundColor":"#000","block_id":"abc12345"} --><div></div><!-- /wp:uagb/container -->' ) );
	}

	// Let through.

	public function test_words_links_and_images_go_through(): void {
		$was = self::section( self::BUILT, [ 'text' => 'One' ], [ 'linkURL' => '/old', 'linkTarget' => '_self', 'text' => 'Go' ] );
		$now = self::section( self::BUILT, [ 'text' => 'Two' ], [ 'linkURL' => '/new', 'linkTarget' => '_blank', 'linkRel' => 'noopener', 'text' => 'Leave' ], 'Different words' );
		$this->assertFalse( Lock::refuses( $was, $now ) );
	}

	public function test_alt_text_and_other_content_settings_go_through(): void {
		$was = '<!-- wp:spectra/icon {"accessibilityLabel":"Old","linkURL":"/a"} --><span></span><!-- /wp:spectra/icon -->';
		$now = '<!-- wp:spectra/icon {"accessibilityLabel":"New","linkURL":"/b","alt":"Alt words"} --><span></span><!-- /wp:spectra/icon -->';
		$this->assertFalse( Lock::refuses( $was, $now ) );
	}

	public function test_show_and_hide_go_through(): void {
		$was = self::section( self::BUILT );
		$this->assertFalse( Lock::refuses( $was, self::section( [ 'responsiveConditions' => [ 'hideOnMobile' => true ] ] + self::BUILT ) ), 'by device' );
		$this->assertFalse( Lock::refuses( $was, self::section( [ 'UAGHideDesktop' => true, 'UAGHideTab' => true, 'UAGHideMob' => true ] + self::BUILT ) ), 'legacy' );
		$this->assertFalse( Lock::refuses( $was, self::section( [ 'metadata' => [ 'blockVisibility' => false ] ] + self::BUILT ) ), 'WordPress visibility' );
	}

	public function test_the_editor_noting_which_tab_is_open_is_not_a_style_change(): void {
		$was = '<!-- wp:spectra/tabs {"currentTab":0} --><div></div><!-- /wp:spectra/tabs -->';
		$this->assertFalse( Lock::refuses( $was, '<!-- wp:spectra/tabs {"currentTab":2,"isPreview":false} --><div></div><!-- /wp:spectra/tabs -->' ) );
	}

	public function test_what_spectras_editor_fills_in_when_it_opens_a_block_is_let_through(): void {
		$was = '<!-- wp:spectra/container {"backgroundColor":"primary"} --><div></div><!-- /wp:spectra/container -->';
		$now = '<!-- wp:spectra/container {"align":"full","backgroundColor":"primary","isBlockRootParent":true,"spectraId":"spectra-abc"} --><div></div><!-- /wp:spectra/container -->';
		$this->assertFalse( Lock::refuses( $was, $now ) );
		// Only that value, and only where the block had none.
		$this->assertTrue( Lock::refuses( $was, str_replace( '"full"', '"wide"', $now ) ) );
		$this->assertTrue( Lock::refuses( '<!-- wp:spectra/container {"align":"wide"} --><div></div><!-- /wp:spectra/container -->', '<!-- wp:spectra/container {"align":"full"} --><div></div><!-- /wp:spectra/container -->' ) );
		// It switches the flag on where it was saved off, and never off.
		$this->assertFalse( Lock::refuses( '<!-- wp:spectra/container {"isBlockRootParent":false} --><div></div><!-- /wp:spectra/container -->', '<!-- wp:spectra/container {"isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->' ) );
		$this->assertTrue( Lock::refuses( '<!-- wp:spectra/container {"isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->', '<!-- wp:spectra/container {"isBlockRootParent":false} --><div></div><!-- /wp:spectra/container -->' ) );
	}

	public function test_a_class_or_inline_style_written_into_the_markup_is_refused(): void {
		$was = '<!-- wp:spectra/container {"backgroundColor":"primary"} --><div class="wp-block-spectra-container has-primary-background-color" style="padding-top:40px"><!-- wp:spectra/content --><p>Hi</p><!-- /wp:spectra/content --></div><!-- /wp:spectra/container -->';
		$this->assertTrue( Lock::refuses( $was, str_replace( 'has-primary-background-color', 'has-secondary-background-color', $was ) ), 'class' );
		$this->assertTrue( Lock::refuses( $was, str_replace( '40px', '90px', $was ) ), 'style' );
		$this->assertTrue( Lock::refuses( $was, str_replace( ' style="padding-top:40px"', '', $was ) ), 'style taken off' );
		$text = '<!-- wp:spectra/content --><p class="wp-block-spectra-content">Hi</p><!-- /wp:spectra/content -->';
		$this->assertTrue( Lock::refuses( $text, str_replace( 'wp-block-spectra-content', 'wp-block-spectra-content has-large-font-size', $text ) ), 'class added to a text block' );
		$this->assertTrue( Lock::refuses( $text, str_replace( '<p class', '<p style="color:red" class', $text ) ), 'style added to a text block' );
	}

	public function test_words_links_and_the_order_of_classes_in_the_markup_are_not_a_style_change(): void {
		$was = '<!-- wp:spectra/content --><p class="a b" style="color: red;">Hi</p><!-- /wp:spectra/content -->';
		$now = '<!-- wp:spectra/content --><p class="b a" style="color:red">Hi <strong>there</strong> <a href="/x">link</a> and "class=x" in words</p><!-- /wp:spectra/content -->';
		$this->assertFalse( Lock::refuses( $was, $now ) );
	}

	public function test_a_style_moved_from_one_element_to_another_is_refused(): void {
		$was = '<!-- wp:uagb/info-box --><div class="wrap" style="color:red"><p>Hi</p></div><!-- /wp:uagb/info-box -->';
		$now = '<!-- wp:uagb/info-box --><div class="wrap"><p style="color:red">Hi</p></div><!-- /wp:uagb/info-box -->';
		$this->assertTrue( Lock::refuses( $was, $now ) );
	}

	public function test_unquoted_attributes_are_read(): void {
		$was = '<!-- wp:uagb/info-box --><div class=a style=color:red>Hi</div><!-- /wp:uagb/info-box -->';
		$this->assertTrue( Lock::refuses( $was, str_replace( 'color:red', 'color:blue', $was ) ), 'unquoted style' );
		$this->assertTrue( Lock::refuses( $was, str_replace( 'class=a', 'class=b', $was ) ), 'unquoted class' );
		$this->assertFalse( Lock::refuses( $was, '<!-- wp:uagb/info-box --><div style=color:red class=a>New words</div><!-- /wp:uagb/info-box -->' ) );
	}

	public function test_css_that_differs_only_in_case_or_inside_a_value_is_a_change(): void {
		$was = '<!-- wp:uagb/info-box --><div style="color:var(--Brand-Red)">Hi</div><!-- /wp:uagb/info-box -->';
		$this->assertTrue( Lock::refuses( $was, str_replace( 'Brand-Red', 'brand-red', $was ) ) );
		$was = '<!-- wp:uagb/info-box --><div style="margin:0 4px">Hi</div><!-- /wp:uagb/info-box -->';
		$this->assertTrue( Lock::refuses( $was, str_replace( '0 4px', '04px', $was ) ) );
		$this->assertFalse( Lock::refuses( $was, str_replace( 'margin:0 4px', 'margin :  0   4px ;', $was ) ) );
	}

	public function test_replacing_an_image_does_not_change_its_style(): void {
		$was = '<!-- wp:uagb/image {"alt":"One"} --><figure class="uag-image-101 wp-image-101 round"><img src="/one.jpg" alt="One"/></figure><!-- /wp:uagb/image -->';
		$now = '<!-- wp:uagb/image {"alt":"Two"} --><figure class="round uag-image-202 wp-image-202"><img src="/two.jpg" alt="Two"/></figure><!-- /wp:uagb/image -->';
		$this->assertFalse( Lock::refuses( $was, $now ) );
		$this->assertTrue( Lock::refuses( $was, str_replace( 'round', 'square', $now ) ) );
	}

	public function test_full_width_is_only_filled_in_on_a_top_level_container(): void {
		$was = '<!-- wp:spectra/container --><div><!-- wp:spectra/container --><div></div><!-- /wp:spectra/container --></div><!-- /wp:spectra/container -->';
		$top = str_replace( '<!-- wp:spectra/container --><div><!--', '<!-- wp:spectra/container {"align":"full"} --><div><!--', $was );
		$this->assertFalse( Lock::refuses( $was, $top ), 'top level' );
		$inner = str_replace( '<!-- wp:spectra/container --><div></div>', '<!-- wp:spectra/container {"align":"full"} --><div></div>', $was );
		$this->assertTrue( Lock::refuses( $was, $inner ), 'nested' );
		$button = '<!-- wp:spectra/button --><a>Go</a><!-- /wp:spectra/button -->';
		$this->assertTrue( Lock::refuses( $button, str_replace( 'button --', 'button {"align":"full"} --', $button ) ), 'another block' );
	}

	public function test_a_block_id_can_be_filled_in_but_not_replaced(): void {
		$none = '<!-- wp:uagb/info-box {"backgroundColor":"#fff"} --><div></div><!-- /wp:uagb/info-box -->';
		$has  = '<!-- wp:uagb/info-box {"backgroundColor":"#fff","block_id":"abc12345"} --><div></div><!-- /wp:uagb/info-box -->';
		$this->assertFalse( Lock::refuses( $none, $has ), 'filled in' );
		$this->assertTrue( Lock::refuses( $has, str_replace( 'abc12345', 'zzz99999', $has ) ), 'replaced' );
		$this->assertTrue( Lock::refuses( $has, $none ), 'taken off' );
	}

	public function test_a_form_save_that_only_changes_a_style_says_so(): void {
		$this->page( 1, self::section( self::BUILT ) );
		Lock::insert_guard( [ 'post_content' => wp_slash( self::section( [ 'backgroundColor' => 'secondary' ] ) ) ], [ 'ID' => 1 ] );
		$this->assertStringContainsString( 'blueworx_page_locked=style', Lock::redirect_post_location( 'https://site.test/post.php?message=1', 1 ) );

		$this->page( 2, self::section( self::BUILT ) );
		Lock::insert_guard( [ 'post_content' => wp_slash( self::section( self::BUILT ) . self::section( self::BUILT ) ) ], [ 'ID' => 2 ] );
		$this->assertStringContainsString( 'blueworx_page_locked=1', Lock::redirect_post_location( 'https://site.test/post.php?message=1', 2 ) );
	}

	public function test_text_inside_one_attribute_is_not_read_as_another(): void {
		$was = '<!-- wp:uagb/image --><figure><img alt="x style=color:red" style="color:blue"/></figure><!-- /wp:uagb/image -->';
		$this->assertTrue( Lock::refuses( $was, str_replace( 'color:blue', 'color:green', $was ) ), 'real style changed' );
		$this->assertFalse( Lock::refuses( $was, str_replace( 'alt="x style=color:red"', 'alt="New alt text class=big"', $was ) ), 'alt text changed' );
	}

	public function test_a_style_moved_between_elements_of_the_same_tag_is_refused(): void {
		$was = '<!-- wp:uagb/info-box --><div class="a"><div>Hi</div></div><!-- /wp:uagb/info-box -->';
		$this->assertTrue( Lock::refuses( $was, '<!-- wp:uagb/info-box --><div><div class="a">Hi</div></div><!-- /wp:uagb/info-box -->' ), 'wrapper to child' );
		$was = '<!-- wp:uagb/info-box --><div><div class="a">One</div><div>Two</div></div><!-- /wp:uagb/info-box -->';
		$this->assertTrue( Lock::refuses( $was, '<!-- wp:uagb/info-box --><div><div>One</div><div class="a">Two</div></div><!-- /wp:uagb/info-box -->' ), 'sibling to sibling' );
		$this->assertFalse( Lock::refuses( $was, '<!-- wp:uagb/info-box --><div><div class="a">One <strong>bold</strong> <a href="/x">link</a></div><div>Two</div></div><!-- /wp:uagb/info-box -->' ), 'words, bold and a link' );
	}

	private static function box( string $inner ): string {
		return '<!-- wp:uagb/info-box -->' . $inner . '<!-- /wp:uagb/info-box -->';
	}

	public function test_formatting_round_a_styled_word_is_not_a_style_change(): void {
		$was = self::box( '<p class="x">Hello <mark style="color:red" class="has-inline-color">red</mark></p>' );
		$this->assertFalse( Lock::refuses( $was, self::box( '<p class="x">Hello <strong><mark style="color:red" class="has-inline-color">red</mark></strong></p>' ) ), 'bold' );
		$this->assertFalse( Lock::refuses( $was, self::box( '<p class="x">Hello <a href="/x"><mark style="color:red" class="has-inline-color">red</mark></a></p>' ) ), 'link' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<p class="x">Hello <mark style="color:blue" class="has-inline-color">red</mark></p>' ) ), 'colour' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<p class="x">Hello red</p>' ) ), 'colour removed' );
		$this->assertTrue( Lock::refuses( self::box( '<p class="x">Hello</p>' ), self::box( '<p class="x">Hello <mark style="color:red">red</mark></p>' ) ), 'colour added' );
	}

	public function test_a_plain_link_added_before_a_styled_one_is_not_a_style_change(): void {
		$was = self::box( '<p>See <a class="btn" href="/a">A</a></p>' );
		$this->assertFalse( Lock::refuses( $was, self::box( '<p>See <a href="/b">B</a> <a class="btn" href="/a">A</a></p>' ) ) );
		$this->assertTrue( Lock::refuses( $was, self::box( '<p>See <a href="/a">A</a></p>' ) ), 'class taken off' );
	}

	public function test_a_comment_cannot_hide_a_class_taken_off(): void {
		$was = self::box( '<div class="a"><div>Hi</div></div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<!--<div class="a">--><div><div>Hi</div></div>' ) ) );
		$this->assertTrue( Lock::refuses( $was, self::box( '<!----><div><div>Hi</div></div>' ) ) );
		$this->assertTrue( Lock::refuses( $was, self::box( '<!--><div class="b"><div>Hi</div></div>' ) ), 'abrupt comment' );
	}

	public function test_a_slash_on_an_element_that_is_not_void_is_a_change(): void {
		$was = self::box( '<div class="a"></div><div>Hi</div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div class="a"/><div>Hi</div>' ) ) );
		$this->assertFalse( Lock::refuses( self::box( '<img class="a" src="/x"/>' ), self::box( '<img class="a" src="/y">' ) ), 'void element' );
	}

	public function test_text_in_a_script_or_textarea_is_not_markup(): void {
		$was = self::box( '<div class="a"><textarea>Hi</textarea></div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div><textarea><div class="a"></textarea></div>' ) ) );
		$this->assertFalse( Lock::refuses( $was, self::box( '<div class="a"><textarea><div class="b"></textarea></div>' ) ) );
	}

	public function test_a_quote_inside_a_value_does_not_end_it_early(): void {
		$was = self::box( '<div title=\'say "hi" class="x"\' class="a">Hi</div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div title=\'say "hi" class="x"\' class="b">Hi</div>' ) ) );
		$this->assertFalse( Lock::refuses( $was, self::box( '<div title=\'say "bye"\' class="a">New words</div>' ) ) );
	}

	public function test_a_comment_or_cdata_inside_an_svg_cannot_hide_a_class_taken_off(): void {
		$was = self::box( '<div class="a">X</div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<svg><style><!--</style></svg><div class="a">X</div>--></style></svg>' ) ), 'comment' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<svg><![CDATA[></svg><div class="a">X</div>]]></svg>' ) ), 'cdata' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<math><mi>x</mi></math><div class="a">X</div>' ) ), 'math added' );
	}

	public function test_words_beside_an_svg_icon_can_change_but_its_tags_cannot(): void {
		$was = self::box( '<div class="a"><svg viewBox="0 0 1 1"><path d="M0 0"/></svg><p>Hello</p></div>' );
		$this->assertFalse( Lock::refuses( $was, self::box( '<div class="a"><svg viewBox="0 0 1 1"><path d="M0 0"/></svg><p>New words & more</p></div>' ) ), 'words' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div><svg viewBox="0 0 1 1"><path d="M0 0"/></svg><p>Hello</p></div>' ) ), 'class' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div class="a"><svg viewBox="0 0 1 1"><path d="M0 0 1 1"/></svg><p>Hello</p></div>' ) ), 'icon' );
		// A bracket in the words is shown as a bracket: it is words.
		$this->assertFalse( Lock::refuses( $was, self::box( '<div class="a"><svg viewBox="0 0 1 1"><path d="M0 0"/></svg><p>Hello <</p></div>' ) ), 'stray bracket' );
	}

	public function test_links_images_and_bold_can_change_in_a_block_with_an_icon(): void {
		$icon = '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>';
		$was  = self::box( '<div class="a">' . $icon . '<a class="btn" href="/a">Go</a><img class="i" src="/x.jpg" alt="Old"/><p>Hello</p></div>' );
		$this->assertFalse( Lock::refuses( $was, str_replace( 'href="/a"', 'href="/b"', $was ) ), 'link' );
		$this->assertFalse( Lock::refuses( $was, str_replace( array( 'src="/x.jpg"', 'alt="Old"' ), array( 'src="/y.jpg"', 'alt="New"' ), $was ) ), 'image' );
		$this->assertFalse( Lock::refuses( $was, str_replace( '<p>Hello</p>', '<p>Hello <strong>bold</strong> <a href="/z">link</a></p>', $was ) ), 'bold and a link' );
		$this->assertTrue( Lock::refuses( $was, str_replace( 'class="btn"', 'class="big"', $was ) ), 'class' );
		$this->assertTrue( Lock::refuses( $was, str_replace( $icon, '', $was ) ), 'icon removed' );
		$this->assertTrue( Lock::refuses( $was, str_replace( '<p>Hello</p>', '<p>Hello</p>' . $icon, $was ) ), 'icon added' );
	}

	public function test_a_bracket_inside_a_value_or_comment_near_an_icon_cannot_hide_a_change(): void {
		$icon = '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>';
		$was  = self::box( $icon . '<a href="/" aria-label="Next >" class="btn">Go</a>' );
		$this->assertTrue( Lock::refuses( $was, str_replace( 'class="btn"', 'class="x" style="color:red"', $was ) ), 'attribute' );
		$was = self::box( $icon . '<!-- a > b --><div class="a">X</div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( $icon . '<!-- a > b <div class="a">X</div>-->' ) ), 'comment' );
		$was = self::box( '<svg><style>.a{fill:red}</style><path d="M0 0"/></svg><p>Hi</p>' );
		$this->assertTrue( Lock::refuses( $was, str_replace( 'fill:red', 'fill:blue', $was ) ), 'css inside the icon' );
	}

	public function test_misnested_or_unclosed_tags_cannot_move_a_style(): void {
		$was = self::box( '<div class="w"><a class="L" href="/"><div class="c">x</div></a></div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div class="w"><a class="L" href="/"><div class="c">x</a></div></div>' ) ), 'misnested' );
		$was = self::box( '<p><b class="x">a</b></p><p>b</p>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<p><b class="x">a</p><p>b</p>' ) ), 'unclosed bold' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<p><b class="x">a</b><p>b</p>' ) ), 'paragraph closed by the next' );
		$this->assertTrue( Lock::refuses( self::box( '<div class="a">X</div>' ), self::box( '<body class="dark"><div class="a">X</div>' ) ), 'body' );
		$this->assertFalse( Lock::refuses( $was, self::box( '<p><b class="x">new</b></p><p>words</p>' ) ), 'words' );
	}

	public function test_a_style_element_stylesheet_or_font_added_is_a_change(): void {
		$was = self::box( '<div class="a">X</div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<style>.wp-block-spectra-container{background:#000}</style><div class="a">X</div>' ) ), 'style' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<link rel="stylesheet" href="/x.css"><div class="a">X</div>' ) ), 'stylesheet' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div class="a"><font color="red">X</font></div>' ) ), 'font' );
		$was = self::box( '<style>.a{color:red}</style><div class="a">X</div>' );
		$this->assertTrue( Lock::refuses( $was, str_replace( 'color:red', 'color:blue', $was ) ), 'css changed' );
		$this->assertFalse( Lock::refuses( $was, str_replace( '>X<', '>Y<', $was ) ), 'words' );
	}

	public function test_moving_something_out_of_a_styled_inline_element_is_a_change(): void {
		$was = self::box( '<p><a class="btn" href="/"><span class="lbl">Go</span></a></p>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<p><a class="btn" href="/"></a><span class="lbl">Go</span></p>' ) ) );
		$was = self::box( '<div class="w"><a class="L" href="/"><div class="c">x</div></a></div>' );
		$this->assertTrue( Lock::refuses( $was, self::box( '<div class="w"><a class="L" href="/"></a><div class="c">x</div></div>' ) ) );
		$this->assertFalse( Lock::refuses( $was, self::box( '<div class="w"><a class="L" href="/b"><div class="c">y</div></a></div>' ) ), 'link and words' );
	}

	public function test_the_order_of_settings_does_not_matter(): void {
		$was = self::section( [ 'backgroundColor' => 'primary', 'layout' => [ 'type' => 'flex', 'gap' => '1' ] ] );
		$now = self::section( [ 'layout' => [ 'gap' => '1', 'type' => 'flex' ], 'backgroundColor' => 'primary' ] );
		$this->assertFalse( Lock::refuses( $was, $now ) );
	}

	public function test_the_ids_the_lock_hands_out_are_not_a_style_change(): void {
		$was = self::section( self::BUILT );
		$this->assertFalse( Lock::refuses( $was, Lock::with_ids( $was ) ) );
	}

	public function test_a_page_with_no_layout_yet_takes_its_styles_once(): void {
		$this->assertFalse( Lock::refuses( '', self::section( self::BUILT ) ) );
	}

	public function test_our_own_section_blocks_keep_their_settings_free(): void {
		$was = '<!-- wp:bwx/section-hero {"heading":"Hello","align":"left"} /-->';
		$this->assertFalse( Lock::refuses( $was, '<!-- wp:bwx/section-hero {"heading":"New","align":"right"} /-->' ) );
	}

	public function test_core_blocks_are_not_checked_for_style(): void {
		$was = '<!-- wp:spectra/container --><div><!-- wp:paragraph {"textColor":"a"} --><p>Hi</p><!-- /wp:paragraph --></div><!-- /wp:spectra/container -->';
		$this->assertFalse( Lock::refuses( $was, str_replace( '"a"', '"b"', $was ) ) );
	}

	public function test_a_site_can_name_more_content_settings_and_more_blocks(): void {
		$was = '<!-- wp:spectra/countdown {"endDateTime":"2027-01-01","timerType":"date"} --><div></div><!-- /wp:spectra/countdown -->';
		$now = '<!-- wp:spectra/countdown {"endDateTime":"2027-02-01","timerType":"evergreen"} --><div></div><!-- /wp:spectra/countdown -->';
		$this->assertTrue( Lock::refuses( $was, $now ) );
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_content_attributes'] = [ 'endDateTime', 'timerType' ];
		$this->assertFalse( Lock::refuses( $was, $now ) );

		$other_was = '<!-- wp:acme/box {"colour":"red"} --><div></div><!-- /wp:acme/box -->';
		$other_now = '<!-- wp:acme/box {"colour":"blue"} --><div></div><!-- /wp:acme/box -->';
		$this->assertFalse( Lock::refuses( $other_was, $other_now ) );
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_style_namespaces'] = [ 'acme' ];
		$this->assertTrue( Lock::refuses( $other_was, $other_now ) );
	}

	// Saves.

	public function test_rest_refuses_a_style_change_with_its_own_message(): void {
		$this->page( 1, self::section( self::BUILT ) );
		$result = Lock::rest_guard( (object) [ 'ID' => 1, 'post_content' => self::section( [ 'backgroundColor' => 'secondary' ] + self::BUILT ) ] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'blueworx_page_locked', $result->errors );
		$this->assertSame( Lock::style_message(), $result->errors['blueworx_page_locked'][0] );
		$this->assertNotSame( Lock::message(), Lock::style_message() );
	}

	public function test_rest_keeps_the_section_message_for_a_moved_section(): void {
		$this->page( 1, self::section( self::BUILT ) );
		$result = Lock::rest_guard( (object) [ 'ID' => 1, 'post_content' => self::section( self::BUILT ) . self::section( self::BUILT ) ] );
		$this->assertSame( Lock::message(), $result->errors['blueworx_page_locked'][0] );
	}

	public function test_rest_lets_words_through(): void {
		$this->page( 1, self::section( self::BUILT ) );
		$prepared = (object) [ 'ID' => 1, 'post_content' => self::section( self::BUILT, [], [], 'New words' ) ];
		$this->assertSame( $prepared, Lock::rest_guard( $prepared ) );
	}

	public function test_an_administrator_can_change_styles(): void {
		$this->page( 1, self::section( self::BUILT ) );
		$this->admin();
		$prepared = (object) [ 'ID' => 1, 'post_content' => self::section( [ 'backgroundColor' => 'secondary' ] ) ];
		$this->assertSame( $prepared, Lock::rest_guard( $prepared ) );
	}

	public function test_an_unlocked_page_takes_style_changes(): void {
		$this->page( 1, self::section( self::BUILT ), false );
		$prepared = (object) [ 'ID' => 1, 'post_content' => self::section( [ 'backgroundColor' => 'secondary' ] ) ];
		$this->assertSame( $prepared, Lock::rest_guard( $prepared ) );
	}

	public function test_other_saves_keep_the_styles(): void {
		$was = self::section( self::BUILT );
		$this->page( 1, $was );
		$data = Lock::insert_guard( [ 'post_content' => wp_slash( self::section( [ 'backgroundColor' => 'secondary' ] ) ), 'post_title' => 'New title' ], [ 'ID' => 1 ] );
		$this->assertSame( $was, wp_unslash( $data['post_content'] ) );
		$this->assertSame( 'New title', $data['post_title'] );
	}

	// Revisions.

	private function revisions( string ...$contents ): void {
		$GLOBALS['bwpl_revisions'] = [];
		foreach ( $contents as $i => $content ) {
			$id = 50 + $i;
			$GLOBALS['bwpl_revisions'][ $id ] = (object) [ 'ID' => $id, 'post_type' => 'revision', 'post_parent' => 1, 'post_name' => '1-revision-v1', 'post_content' => $content ];
		}
	}

	public function test_restoring_a_revision_with_other_styles_is_refused_out_loud(): void {
		$this->page( 1, self::section( self::BUILT ) );
		$this->revisions( self::section( [ 'backgroundColor' => 'secondary' ] + self::BUILT ), self::section( self::BUILT, [], [], 'Old words' ) );
		$_REQUEST = [ 'action' => 'restore', 'revision' => '50' ];
		try {
			Lock::check_restore();
			$this->fail( 'the restore went ahead' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( Lock::style_message(), $e->getMessage() );
		}
		// Only its words differ: nothing to say.
		$_REQUEST['revision'] = '51';
		Lock::check_restore();
	}

	public function test_a_save_with_other_styles_is_not_excused_as_a_restore(): void {
		$was = self::section( self::BUILT );
		$old = self::section( [ 'backgroundColor' => 'secondary' ] + self::BUILT );
		$this->page( 1, $was );
		$this->revisions( $old );
		$result = Lock::rest_guard( (object) [ 'ID' => 1, 'post_content' => $old ] );
		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	// The editor.

	public function test_a_client_has_the_style_controls_hidden_on_spectra_blocks(): void {
		$post = $this->page( 1, self::section( self::BUILT ) );
		$this->assertSame( [ 'spectra', 'uagb', 'spectra-pro' ], Lock::style_namespaces() );
		$this->assertTrue( Lock::hides_style_controls( $post ) );
	}

	public function test_an_administrator_keeps_the_style_controls(): void {
		$post = $this->page( 1, self::section( self::BUILT ) );
		$this->admin();
		$this->assertFalse( Lock::hides_style_controls( $post ) );
	}

	public function test_a_page_with_no_layout_yet_keeps_the_style_controls_until_it_has_one(): void {
		$post = $this->page( 1, '' );
		$this->assertFalse( Lock::hides_style_controls( $post ) );
	}

	public function test_an_unlocked_page_keeps_the_style_controls(): void {
		$post = $this->page( 1, self::section( self::BUILT ), false );
		$this->assertFalse( Lock::hides_style_controls( $post ) );
	}

	// Formatting inside a text setting.

	private static function text( string $text, array $more = [] ): string {
		return '<!-- wp:spectra/container {"spectraId":"c"} --><!-- wp:spectra/content ' . json_encode( [ 'text' => $text, 'spectraId' => 't' ] + $more ) . ' /--><!-- /wp:spectra/container -->';
	}

	public function test_a_colour_put_on_words_inside_a_text_setting_is_refused(): void {
		$red = '<mark style="color:red" class="has-inline-color">World</mark>';
		$was = self::text( 'Hello World' );
		$this->assertTrue( Lock::refuses( $was, self::text( 'Hello ' . $red ) ), 'added' );
		$this->assertTrue( Lock::refuses( self::text( 'Hello ' . $red ), self::text( 'Hello ' . str_replace( 'red', 'blue', $red ) ) ), 'changed' );
		$this->assertTrue( Lock::refuses( self::text( 'Hello ' . $red ), self::text( $red . ' ' . $red ) ), 'used twice' );
	}

	public function test_words_links_and_bold_inside_a_text_setting_go_through(): void {
		$red = '<mark style="color:red" class="has-inline-color">World</mark>';
		$was = self::text( 'Hello ' . $red );
		$this->assertFalse( Lock::refuses( $was, self::text( '<strong>Hi</strong> <a href="/x">there</a> ' . str_replace( 'World', 'Moon', $red ) ) ) );
		$this->assertFalse( Lock::refuses( $was, self::text( 'The coloured word is deleted' ) ) );
	}

	public function test_the_flag_spectra_fills_in_on_text_is_let_through_where_it_is_true(): void {
		$this->assertFalse( Lock::refuses( self::text( 'A' ), self::text( 'B', [ 'isRootBlock' => false ] ) ), 'inside a container' );
		$this->assertTrue( Lock::refuses( self::text( 'A' ), self::text( 'B', [ 'isRootBlock' => true ] ) ), 'not true there' );
		$top = '<!-- wp:spectra/content {"text":"A"} /-->';
		$this->assertFalse( Lock::refuses( $top, '<!-- wp:spectra/content {"text":"A","isRootBlock":true} /-->' ), 'straight on the page' );
	}

	public function test_an_id_filled_in_cannot_be_one_a_block_that_looks_different_has(): void {
		$was = '<!-- wp:spectra/button {"spectraId":"a","width":"1"} /--><!-- wp:spectra/button /--><!-- wp:spectra/button /-->';
		$this->assertTrue( Lock::refuses( $was, str_replace( '<!-- wp:spectra/button /--><!-- wp:spectra/button /-->', '<!-- wp:spectra/button {"spectraId":"a"} /--><!-- wp:spectra/button /-->', $was ) ) );
		$this->assertFalse( Lock::refuses( $was, str_replace( '<!-- wp:spectra/button /-->', '<!-- wp:spectra/button {"spectraId":"b"} /-->', $was ) ), 'two that look the same' );
	}

	public function test_a_style_moved_between_wrappers_of_the_same_tag_is_refused(): void {
		$this->assertTrue( Lock::refuses(
			self::box( '<section><p class="big">A</p></section><section><p>B</p></section>' ),
			self::box( '<section><p>A</p></section><section><p class="big">B</p></section>' )
		) );
	}

	public function test_a_colour_cannot_be_stretched_over_more_of_the_same_words(): void {
		$was = self::text( 'Hello <mark style="color:red">big</mark> World' );
		$this->assertTrue( Lock::refuses( $was, self::text( 'Hello <mark style="color:red">big World</mark>' ) ), 'stretched' );
		$this->assertTrue( Lock::refuses( $was, self::text( '<mark style="color:red">Hello</mark> big World' ) ), 'moved' );
		$this->assertTrue( Lock::refuses( $was, self::text( 'Hello big World' ) ), 'taken off' );
		$this->assertFalse( Lock::refuses( $was, self::text( '<strong>Hello</strong> <mark style="color:red"><em>big</em></mark> <a href="/x">World</a>' ) ), 'bold, italics and a link' );
		$this->assertFalse( Lock::refuses( $was, self::text( 'Hello <mark style="color:red">small</mark> World' ) ), 'new words' );
		$class_first = self::text( 'Hello <mark class="has-inline-color" style="color:red">big</mark> World' );
		$style_first = self::text( '<strong>Hello</strong> <mark style="color:red" class="has-inline-color">big</mark> World' );
		$this->assertFalse( Lock::refuses( $class_first, $style_first ), 'the same colour, written in another order' );
	}

	// What Spectra's editor adds is let through, but not kept where it changes the look.

	/** What is stored after a client saves $now over $was. */
	private function stored( string $was, string $now ): string {
		$this->page( 7, $was );
		$data = Lock::insert_guard( [ 'post_content' => wp_slash( $now ), 'post_type' => 'page' ], [ 'ID' => 7 ] );
		return wp_unslash( $data['post_content'] );
	}

	public function test_full_width_spectras_editor_adds_is_not_kept(): void {
		$was = '<!-- wp:spectra/container {"backgroundColor":"primary"} --><!-- wp:spectra/content {"text":"Old"} /--><!-- /wp:spectra/container -->';
		$now = '<!-- wp:spectra/container {"align":"full","backgroundColor":"primary","isBlockRootParent":true} --><!-- wp:spectra/content {"text":"New"} /--><!-- /wp:spectra/container -->';
		$this->assertFalse( Lock::refuses( $was, $now ), 'the words can still be saved' );
		$this->assertSame( str_replace( 'Old', 'New', $was ), $this->stored( $was, $now ) );
	}

	public function test_full_width_is_taken_off_a_container_saved_with_no_settings(): void {
		$was = '<!-- wp:spectra/container --><div></div><!-- /wp:spectra/container -->';
		$now = '<!-- wp:spectra/container {"align":"full","isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->';
		$this->assertSame( $was, $this->stored( $was, $now ) );
	}

	public function test_a_container_that_was_already_full_width_stays_so(): void {
		$was = '<!-- wp:spectra/container {"align":"full","isBlockRootParent":true} --><!-- wp:spectra/content {"text":"Old"} /--><!-- /wp:spectra/container -->';
		$now = str_replace( 'Old', 'New', $was );
		$this->assertSame( $now, $this->stored( $was, $now ) );
	}

	public function test_full_width_set_by_hand_on_a_container_that_has_its_root_flag_is_refused(): void {
		// Spectra only adds the width together with the flag, so on its own it was chosen.
		$was = '<!-- wp:spectra/container {"isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->';
		$this->assertTrue( Lock::refuses( $was, str_replace( '{', '{"align":"full",', $was ) ) );
	}

	public function test_a_container_inside_a_standard_group_is_filled_in_too_and_not_kept(): void {
		$was = '<!-- wp:group --><div class="wp-block-group"><!-- wp:spectra/container --><!-- wp:spectra/content {"text":"Old"} /--><!-- /wp:spectra/container --></div><!-- /wp:group -->';
		$now = str_replace( [ '<!-- wp:spectra/container --><!-- wp:spectra/content', 'Old' ], [ '<!-- wp:spectra/container {"align":"full","isBlockRootParent":true} --><!-- wp:spectra/content', 'New' ], $was );
		$this->assertFalse( Lock::refuses( $was, $now ) );
		$this->assertSame( str_replace( 'Old', 'New', $was ), $this->stored( $was, $now ) );
	}

	public function test_an_administrators_full_width_is_kept(): void {
		$this->admin();
		$now = '<!-- wp:spectra/container {"align":"full","isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->';
		$this->assertSame( $now, $this->stored( '<!-- wp:spectra/container --><div></div><!-- /wp:spectra/container -->', $now ) );
	}

	public function test_a_width_stays_where_the_site_lets_clients_choose_one(): void {
		$was = '<!-- wp:spectra/container --><div></div><!-- /wp:spectra/container -->';
		$now = '<!-- wp:spectra/container {"align":"full","isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->';
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_content_attributes'] = [ 'text', 'align' ];
		$this->assertStringContainsString( '"align":"full"', $this->stored( $was, $now ), 'width named as content' );
		unset( $GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_content_attributes'] );
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_style_namespaces'] = [ 'uagb' ];
		$this->assertSame( $now, $this->stored( $was, $now ), 'Spectra not style locked' );
	}

	public function test_the_added_width_comes_off_however_the_settings_are_written(): void {
		$was = '<!-- wp:spectra/container {"a":1.0} --><div></div><!-- /wp:spectra/container -->';
		foreach ( [ '{"a":1.0,"\u0061lign":"full","isBlockRootParent":true}', '{"align":"full","a":1.0,"align":"full","isBlockRootParent":true}' ] as $attrs ) {
			$stored = $this->stored( $was, '<!-- wp:spectra/container ' . $attrs . ' --><div></div><!-- /wp:spectra/container -->' );
			$this->assertSame( $was, $stored, $attrs );
		}
	}

	public function test_taking_the_added_width_off_never_harms_the_other_settings(): void {
		$was    = '<!-- wp:spectra/container {"a":"C:\\\\","b":"--<&>\\u0022"} --><div></div><!-- /wp:spectra/container -->';
		$now    = '<!-- wp:spectra/container {"a":"C:\\\\","b":"--<&>\\u0022","align":"full","align":"full","isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->';
		$stored = $this->stored( $was, $now );
		preg_match( '/({.*}) -->/', $stored, $attrs );
		$this->assertSame( [ 'a' => 'C:\\', 'b' => '--<&>"' ], json_decode( $attrs[1], true ), $stored );
		$huge = '<!-- wp:spectra/container {"a":1e999,"align":"full","align":"full","isBlockRootParent":true} --><div></div><!-- /wp:spectra/container -->';
		$this->assertStringContainsString( '"a":1e999', $this->stored( '<!-- wp:spectra/container {"a":1e999} --><div></div><!-- /wp:spectra/container -->', $huge ), 'a number too big to write out' );
	}

	public function test_a_container_saved_with_its_root_flag_off_can_still_have_its_words_changed(): void {
		$page = static function ( $attrs, $words ) {
			return '<!-- wp:spectra/container ' . $attrs . ' --><!-- wp:spectra/content {"text":"' . $words . '"} /--><!-- /wp:spectra/container -->';
		};
		$was = $page( '{"isBlockRootParent":false}', 'Old' );
		$now = $page( '{"isBlockRootParent":true,"align":"full"}', 'New' );
		$this->assertFalse( Lock::refuses( $was, $now ) );
		$this->assertSame( $page( '{"isBlockRootParent":false}', 'New' ), $this->stored( $was, $now ), 'width and flag off again' );
		$this->assertSame( $page( '{"isBlockRootParent":false}', 'New' ), $this->stored( $was, $page( '{"isBlockRootParent":true}', 'New' ) ), 'flag alone' );
		$inner = '<!-- wp:spectra/container --><!-- wp:spectra/container {"isBlockRootParent":%s} --><!-- /wp:spectra/container --><!-- /wp:spectra/container -->';
		$this->assertTrue( Lock::refuses( sprintf( $inner, 'false' ), sprintf( $inner, 'true' ) ), 'not inside another Spectra block' );
	}

	// Layout written into the words.

	public function test_a_tag_left_unfinished_still_counts(): void {
		foreach ( [ 'One two <h2 ', 'One two <h2', 'One two <h2 title=\u0022a', "One two <h2 title='a", 'One two <span style=\u0022color:red\u0022 ' ] as $words ) {
			$this->assertTrue( Lock::refuses( '<!-- wp:spectra/content {"text":"One two"} /-->', '<!-- wp:spectra/content {"text":"' . $words . '"} /-->' ), $words );
		}
		$this->assertFalse( Lock::refuses( self::text( 'One two' ), self::text( 'One < two' ) ), 'a lone bracket' );
	}

	public function test_a_badly_written_tag_counts_as_the_tag_wordpress_makes_of_it(): void {
		foreach ( [ 'One <h2"x>two', 'One <h2:x>two', 'One <h2=>two', 'One < h2>two', 'One <b title="x>y <h2>two', "One <h\x002>two", 'One <span"x style="color:red">two', 'One <b style="color:red>two', "One <!--\n> <h2 style=\"color:red\">two" ] as $words ) {
			$this->assertTrue( Lock::refuses( self::text( 'One two' ), self::text( $words ) ), $words );
		}
	}

	public function test_angle_brackets_round_words_that_are_no_element_are_only_words(): void {
		foreach ( [ 'Back <- here', 'a <-> b', 'Takes <3-5 days>', 'I <3 you' ] as $words ) {
			$this->assertFalse( Lock::refuses( self::text( 'One two' ), self::text( $words ) ), $words );
		}
		$this->assertFalse( Lock::refuses( '<!-- wp:spectra-pro/field {"placeholder":"Name","label":"Name"} /-->', '<!-- wp:spectra-pro/field {"placeholder":"Name <first last>","label":"Name <yours>"} /-->' ) );
	}

	public function test_layout_elements_cannot_be_written_into_a_text_setting(): void {
		$was = self::text( 'One two' );
		foreach ( [ '<div>One</div> two', '<h2>One</h2> two', 'One<hr> two', '<table><tr><td>One</td></tr></table> two', '<ul><li>One</li></ul> two', 'One <span hidden>two</span>' ] as $words ) {
			$this->assertTrue( Lock::refuses( $was, self::text( $words ) ), $words );
		}
	}

	public function test_formatting_links_and_line_breaks_in_a_text_setting_still_go_through(): void {
		$this->assertFalse( Lock::refuses( self::text( 'One two' ), self::text( '<strong>One</strong><br><em>two</em> <a href="/x" target="_blank" rel="noopener">three</a> <sup>4</sup> <code>five</code>' ) ) );
	}

	public function test_angle_brackets_in_a_label_or_alt_text_are_only_words(): void {
		// A label or alt text is shown as typed, so angle brackets in it are only words.
		foreach ( [ 'ariaLabel', 'hoverIconAriaLabel', 'accessibilityLabel', 'alt', 'address', 'prefix', 'suffix' ] as $key ) {
			$label = static function ( $words ) use ( $key ) {
				return '<!-- wp:spectra/button ' . json_encode( [ $key => $words ] ) . ' /-->';
			};
			$this->assertFalse( Lock::refuses( $label( 'Press Enter' ), $label( 'Press <Enter> in the <table>' ) ), $key );
		}
	}

	public function test_layout_already_in_a_text_setting_stays_where_it_is(): void {
		$was = self::text( '<h2>One</h2>two' );
		$this->assertFalse( Lock::refuses( $was, self::text( '<h2>One more</h2>two' ) ), 'words in it' );
		$this->assertFalse( Lock::refuses( $was, self::text( 'One two three' ) ), 'taken out with its words' );
		$this->assertTrue( Lock::refuses( $was, self::text( '<h2>Onetwo</h2>' ) ), 'stretched over the same words' );
	}
}
