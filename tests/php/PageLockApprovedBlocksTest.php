<?php
namespace Blueworx\PageLock\Tests;

use PHPUnit\Framework\TestCase;
use Blueworx\PageLock\v1\Lock;

/**
 * The blocks a locked page offers, and what a client may and may not change on
 * a standard WordPress page and on a Spectra page (decision 2 of the Spectra
 * plan): words, links, images, alt text, show/hide, and list items are theirs;
 * buttons, cards and columns are not.
 */
final class PageLockApprovedBlocksTest extends TestCase {

	/** A standard page: a group with a heading, a button row, columns with cards, an image and a list. */
	const STANDARD = '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">'
		. '<!-- wp:heading --><h2>Welcome</h2><!-- /wp:heading -->'
		. '<!-- wp:buttons --><div class="wp-block-buttons">'
		. '<!-- wp:button {"url":"/one"} --><div class="wp-block-button"><a class="wp-block-button__link" href="/one">One</a></div><!-- /wp:button -->'
		. '<!-- wp:button {"url":"/two"} --><div class="wp-block-button"><a class="wp-block-button__link" href="/two">Two</a></div><!-- /wp:button -->'
		. '</div><!-- /wp:buttons -->'
		. '<!-- wp:columns --><div class="wp-block-columns">'
		. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Card A</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
		. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Card B</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
		. '</div><!-- /wp:columns -->'
		. '<!-- wp:image {"id":5} --><figure class="wp-block-image"><img src="a.jpg" alt="Old"/></figure><!-- /wp:image -->'
		. '<!-- wp:list --><ul class="wp-block-list">'
		. '<!-- wp:list-item --><li>First</li><!-- /wp:list-item -->'
		. '<!-- wp:list-item --><li>Second</li><!-- /wp:list-item -->'
		. '</ul><!-- /wp:list -->'
		. '</div><!-- /wp:group -->';

	/** A Spectra page: a container holding a text block, a buttons row, two cards and an icon list. */
	const SPECTRA = '<!-- wp:spectra/container {"spectraId":"c1"} --><div class="spectra-container">'
		. '<!-- wp:spectra/text {"content":"Hello"} --><p>Hello</p><!-- /wp:spectra/text -->'
		. '<!-- wp:spectra/buttons --><div>'
		. '<!-- wp:spectra/button {"url":"/a","label":"A"} /-->'
		. '<!-- wp:spectra/button {"url":"/b","label":"B"} /-->'
		. '</div><!-- /wp:spectra/buttons -->'
		. '<!-- wp:spectra/container {"spectraId":"card1"} --><div><!-- wp:spectra/text {"content":"Card 1"} --><p>Card 1</p><!-- /wp:spectra/text --></div><!-- /wp:spectra/container -->'
		. '<!-- wp:spectra/container {"spectraId":"card2"} --><div><!-- wp:spectra/text {"content":"Card 2"} --><p>Card 2</p><!-- /wp:spectra/text --></div><!-- /wp:spectra/container -->'
		. '<!-- wp:spectra/list --><ul>'
		. self::SPECTRA_ITEM_ONE
		. self::SPECTRA_ITEM_TWO
		. '</ul><!-- /wp:spectra/list -->'
		. '</div><!-- /wp:spectra/container -->';

	/** A real Spectra list item: an icon, and a container holding the words. */
	const SPECTRA_ITEM_ONE = '<!-- wp:spectra/list-child-item --><li><!-- wp:spectra/list-child-icon /--><!-- wp:spectra/container --><div><!-- wp:spectra/content {"text":"One"} --><span>One</span><!-- /wp:spectra/content --></div><!-- /wp:spectra/container --></li><!-- /wp:spectra/list-child-item -->';
	const SPECTRA_ITEM_TWO = '<!-- wp:spectra/list-child-item --><li><!-- wp:spectra/list-child-icon /--><!-- wp:spectra/container --><div><!-- wp:spectra/content {"text":"Two"} --><span>Two</span><!-- /wp:spectra/content --></div><!-- /wp:spectra/container --></li><!-- /wp:spectra/list-child-item -->';

	const HERO_PAGE = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph --></div><!-- /wp:group -->';

	protected function setUp(): void {
		bwpe_stub_reset();
		$GLOBALS['bwpl_removed']       = [];
		$GLOBALS['bwpl_blocks']        = [];
		$GLOBALS['bwpl_revisions']     = [];
		$GLOBALS['bwpl_wpautop_fails'] = [];
	}

	/** Both sample pages, the way the tests below need them. */
	public function sample_pages(): array {
		return [
			'standard page' => [ self::STANDARD ],
			'Spectra page'  => [ self::SPECTRA ],
		];
	}

	// The approved list.

	public function test_a_client_is_offered_standard_spectra_sureforms_and_site_blocks_only(): void {
		$GLOBALS['bwpl_blocks'] = [
			'core/paragraph', 'core/image', 'core/html', 'core/shortcode', 'core/freeform',
			'spectra/container', 'srfm/form', 'bwx/section-hero', 'blueworx/section-steps',
			'uagb/container', 'surecart/buy-button', 'someplugin/thing',
		];
		$GLOBALS['bwpe_stub']['posts'][1] = [ 'ID' => 1, 'post_type' => 'page', 'post_content' => '' ];
		$GLOBALS['bwpe_stub']['meta'][1][ Lock::META ] = '1';

		$this->assertSame(
			[ 'core/paragraph', 'core/image', 'spectra/container', 'srfm/form', 'bwx/section-hero', 'blueworx/section-steps' ],
			Lock::allowed_blocks( true, (object) [ 'post' => get_post( 1 ) ] )
		);
	}

	public function test_a_site_adds_its_own_block_namespace_with_the_filter(): void {
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_section_namespaces'] = [ 'acme' ];
		$this->assertSame(
			[ 'core/paragraph', 'acme/hero' ],
			Lock::section_blocks( [ 'core/paragraph', 'bwx/section-hero', 'acme/hero', 'other/thing' ] )
		);
	}

	public function test_an_item_of_a_list_the_lock_frees_is_offered_though_its_other_blocks_are_not(): void {
		// The older Spectra is not approved, but a list already built with it can still take items.
		$this->assertSame( [ 'uagb/icon-list-child' ], Lock::section_blocks( [ 'uagb/container', 'uagb/icon-list', 'uagb/icon-list-child' ], '<!-- wp:uagb/icon-list --><!-- /wp:uagb/icon-list -->' ) );
	}

	public function test_an_item_of_an_unapproved_list_is_not_offered_on_a_page_without_that_list(): void {
		$GLOBALS['bwpl_blocks'] = [ 'core/paragraph', 'uagb/icon-list', 'uagb/icon-list-child' ];
		$GLOBALS['bwpe_stub']['meta'][1][ Lock::META ] = '1';
		$offered = static function ( $content ) {
			$GLOBALS['bwpe_stub']['posts'][1] = [ 'ID' => 1, 'post_type' => 'page', 'post_content' => $content ];
			return Lock::allowed_blocks( true, (object) [ 'post' => get_post( 1 ) ] );
		};
		$this->assertSame( [ 'core/paragraph' ], $offered( '' ) );
		$this->assertSame( [ 'core/paragraph', 'uagb/icon-list-child' ], $offered( '<!-- wp:uagb/icon-list {"block_id":"a"} --><!-- /wp:uagb/icon-list -->' ) );
		$this->assertSame( [ 'core/paragraph', 'uagb/icon-list-child' ], $offered( "<!-- wp:group --><div><!-- wp:uagb/icon-list\n{\"block_id\":\"a\"} --><!-- /wp:uagb/icon-list --></div><!-- /wp:group -->" ), 'written over two lines, inside another block' );
	}

	public function test_a_name_with_no_namespace_is_never_offered(): void {
		$this->assertSame( [], Lock::section_blocks( [ 'paragraph', '' ] ) );
	}

	// What a client may change, on both sample pages.

	/** @dataProvider sample_pages */
	public function test_words_links_images_alt_text_and_show_hide_can_change( string $page ): void {
		$new = $page;
		$new = str_replace( array( 'Welcome', 'Hello', 'Card A', 'Card 1' ), array( 'Hi', 'Hi', 'New A', 'New 1' ), $new );
		$new = str_replace( array( '"url":"/one"', 'href="/one"', '"url":"/a"' ), array( '"url":"/new"', 'href="/new"', '"url":"/new"' ), $new );
		$new = str_replace( array( 'src="a.jpg" alt="Old"', '{"id":5}' ), array( 'src="b.jpg" alt="New alt"', '{"id":9}' ), $new );
		$new = str_replace( array( '{"spectraId":"c1"}', '{"spectraId":"card1"}' ), array( '{"spectraId":"c1","responsiveConditions":{"hideOnMobile":true}}', '{"spectraId":"card1","responsiveConditions":{"hideOnTablet":true}}' ), $new );
		$this->assertNotSame( $page, $new );
		$this->assertFalse( Lock::refuses( $page, $new ) );
	}

	/** @dataProvider sample_pages */
	public function test_nothing_changes_nothing_is_refused( string $page ): void {
		$this->assertFalse( Lock::refuses( $page, $page ) );
	}

	/** @dataProvider sample_pages */
	public function test_a_client_cannot_add_a_container_block_to_the_page( string $page ): void {
		$extra = '<!-- wp:paragraph --><p>Sneaked in</p><!-- /wp:paragraph -->';
		$this->assertTrue( Lock::refuses( $page, $page . $extra ) );
		$this->assertTrue( Lock::refuses( $page, $extra . $page ) );
	}

	public function test_buttons_cards_and_columns_cannot_be_added_moved_or_removed_on_a_standard_page(): void {
		$page   = self::STANDARD;
		$button = '<!-- wp:button {"url":"/two"} --><div class="wp-block-button"><a class="wp-block-button__link" href="/two">Two</a></div><!-- /wp:button -->';
		$column = '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Card B</p><!-- /wp:paragraph --></div><!-- /wp:column -->';
		// A third button, a third column.
		$this->assertTrue( Lock::refuses( $page, str_replace( $button, $button . $button, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $column, $column . $column, $page ) ) );
		// A button, a column removed.
		$this->assertTrue( Lock::refuses( $page, str_replace( $button, '', $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $column, '', $page ) ) );
		// A card's contents removed, or a block added inside a card.
		$this->assertTrue( Lock::refuses( $page, str_replace( '<!-- wp:paragraph --><p>Card A</p><!-- /wp:paragraph -->', '', $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( 'Card A</p><!-- /wp:paragraph -->', 'Card A</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>More</p><!-- /wp:paragraph -->', $page ) ) );
		// The two buttons swapped round.
		$one  = '<!-- wp:button {"url":"/one"} --><div class="wp-block-button"><a class="wp-block-button__link" href="/one">One</a></div><!-- /wp:button -->';
		$swap = str_replace( array( $one, $button ), array( 'ONE', 'TWO' ), $page );
		$swap = str_replace( array( 'ONE', 'TWO' ), array( $button, $one ), $swap );
		$this->assertTrue( Lock::refuses( $page, $swap ) );
	}

	public function test_buttons_and_cards_cannot_be_added_moved_or_removed_on_a_spectra_page(): void {
		$page   = self::SPECTRA;
		$button = '<!-- wp:spectra/button {"url":"/b","label":"B"} /-->';
		$card   = '<!-- wp:spectra/container {"spectraId":"card2"} --><div><!-- wp:spectra/text {"content":"Card 2"} --><p>Card 2</p><!-- /wp:spectra/text --></div><!-- /wp:spectra/container -->';
		$this->assertTrue( Lock::refuses( $page, str_replace( $button, $button . $button, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $card, $card . $card, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $button, '', $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $card, '', $page ) ) );
		// A card moved up above its sibling.
		$one  = '<!-- wp:spectra/container {"spectraId":"card1"} --><div><!-- wp:spectra/text {"content":"Card 1"} --><p>Card 1</p><!-- /wp:spectra/text --></div><!-- /wp:spectra/container -->';
		$swap = str_replace( $one . $card, $card . $one, $page );
		$this->assertNotSame( $page, $swap );
		$this->assertTrue( Lock::refuses( $page, $swap ) );
	}

	// List items.

	public function test_list_items_can_be_added_removed_and_reordered_on_a_standard_page(): void {
		$page = self::STANDARD;
		$item = '<!-- wp:list-item --><li>Second</li><!-- /wp:list-item -->';
		$this->assertFalse( Lock::refuses( $page, str_replace( $item, $item . '<!-- wp:list-item --><li>Third</li><!-- /wp:list-item -->', $page ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( $item, '', $page ) ) );
		$first = '<!-- wp:list-item --><li>First</li><!-- /wp:list-item -->';
		$this->assertFalse( Lock::refuses( $page, str_replace( $first . $item, $item . $first, $page ) ) );
		// Nested items stay inside the list too.
		$nested = '<!-- wp:list-item --><li>Second<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Sub</li><!-- /wp:list-item --></ul><!-- /wp:list --></li><!-- /wp:list-item -->';
		$this->assertFalse( Lock::refuses( $page, str_replace( $item, $nested, $page ) ) );
	}

	public function test_list_items_can_be_added_and_removed_on_a_spectra_page(): void {
		$page = self::SPECTRA;
		$item = self::SPECTRA_ITEM_TWO;
		$this->assertFalse( Lock::refuses( $page, str_replace( $item, $item . str_replace( 'Two', 'Three', $item ), $page ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( $item, '', $page ) ) );
	}

	public function test_a_list_itself_cannot_be_added_moved_or_removed(): void {
		$page = self::STANDARD;
		$list = substr( $page, strpos( $page, '<!-- wp:list -->' ), strpos( $page, '<!-- /wp:list -->' ) + strlen( '<!-- /wp:list -->' ) - strpos( $page, '<!-- wp:list -->' ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $list, '', $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $list, $list . $list, $page ) ) );
	}

	public function test_a_site_can_name_its_own_list_blocks(): void {
		$page = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$more = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$this->assertTrue( Lock::refuses( $page, $more ) );
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks'] = [ 'core/list', 'bwx/faq' ];
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_items']  = [ 'bwx/faq' => [ 'bwx/faq-item' ] ];
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_item_parts'] = [ 'bwx/faq-item' => [] ];
		$this->assertFalse( Lock::refuses( $page, $more ) );
	}

	public function test_a_site_can_take_a_built_in_list_off_by_name(): void {
		$item = '<!-- wp:list-item --><li>Second</li><!-- /wp:list-item -->';
		$page = self::STANDARD;
		$more = str_replace( $item, $item . $item, $page );
		$this->assertFalse( Lock::refuses( $page, $more ) );
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks'] = array_values( array_diff( Lock::LIST_BLOCKS, [ 'core/list' ] ) );
		$this->assertTrue( Lock::refuses( $page, $more ) );
	}

	public function test_a_list_name_on_its_own_keeps_the_built_in_rules_for_that_list(): void {
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks'] = [ 'core/list', 'bwx/faq' ];
		$item = '<!-- wp:list-item --><li>Second</li><!-- /wp:list-item -->';
		$page = self::STANDARD;
		$this->assertFalse( Lock::refuses( $page, str_replace( $item, $item . $item, $page ) ) );
		$button = '<!-- wp:button --><div class="wp-block-button"><a>Sneaky</a></div><!-- /wp:button -->';
		$this->assertTrue( Lock::refuses( $page, str_replace( $item, $item . $button, $page ) ) );
	}
	/** A Spectra list holding a button as well as its items: the button is layout, not a list item. */
	const SPECTRA_LIST = '<!-- wp:spectra/container --><div>'
		. '<!-- wp:spectra/list --><ul>'
		. self::SPECTRA_ITEM_ONE
		. '<!-- wp:spectra/button {"label":"A"} /-->'
		. '<!-- wp:spectra/button {"label":"B"} /-->'
		. self::SPECTRA_ITEM_TWO
		. '</ul><!-- /wp:spectra/list --></div><!-- /wp:spectra/container -->';

	public function test_a_list_holding_a_button_is_fixed_like_the_rest_of_the_page(): void {
		$page = self::SPECTRA_LIST;
		$a    = '<!-- wp:spectra/button {"label":"A"} /-->';
		$b    = '<!-- wp:spectra/button {"label":"B"} /-->';
		$this->assertTrue( Lock::refuses( $page, str_replace( $a, $a . $a, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $a, '', $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $a . $b, $b . $a, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $a, $a . '<!-- wp:spectra/container /-->', $page ) ) );
		// Items round it come and go with it fixed too: the list is layout now.
		$this->assertTrue( Lock::refuses( $page, str_replace( self::SPECTRA_ITEM_TWO, '', $page ) ) );
		// Its words can still change.
		$this->assertFalse( Lock::refuses( $page, str_replace( array( '"label":"A"', '"text":"One"', '<span>One</span>' ), array( '"label":"New"', '"text":"1"', '<span>1</span>' ), $page ) ) );
	}
	public function test_a_block_hidden_inside_a_new_list_item_is_still_refused(): void {
		$page = self::STANDARD;
		$item = '<!-- wp:list-item --><li>Second</li><!-- /wp:list-item -->';
		$with = '<!-- wp:list-item --><li>Second<!-- wp:button --><div class="wp-block-button"><a>Sneaky</a></div><!-- /wp:button --></li><!-- /wp:list-item -->';
		$this->assertTrue( Lock::refuses( $page, str_replace( $item, $with, $page ) ) );
	}

	public function test_a_list_item_outside_a_list_is_not_free(): void {
		$item = '<!-- wp:list-item --><li>Loose</li><!-- /wp:list-item -->';
		$this->assertTrue( Lock::refuses( self::HERO_PAGE, self::HERO_PAGE . $item ) );
	}

	public function test_list_items_get_no_ids_and_saving_takes_the_ids_off_again(): void {
		$read = Lock::with_ids( self::STANDARD );
		$this->assertStringNotContainsString( 'blueworxSection":"0.4.0', $read );
		$this->assertStringContainsString( 'blueworxSection":"0.4', $read );
		$this->assertSame( self::STANDARD, Lock::without_ids( $read ) );
	}

	public function test_a_client_who_read_the_ids_can_still_change_list_items(): void {
		$read = Lock::with_ids( self::STANDARD );
		$item = '<!-- wp:list-item --><li>Second</li><!-- /wp:list-item -->';
		$this->assertFalse( Lock::refuses( $read, str_replace( $item, $item . $item, $read ) ) );
		$this->assertTrue( Lock::refuses( $read, str_replace( '<!-- wp:heading', '<!-- wp:heading --><h2>Extra</h2><!-- /wp:heading --><!-- wp:heading', $read ) ) );
	}

	public function test_ids_an_older_copy_gave_list_items_are_still_taken_off_on_save(): void {
		$old = str_replace(
			array( '<!-- wp:list-item -->', '<!-- wp:list-item -->' ),
			array( '<!-- wp:list-item {"metadata":{"blueworxSection":"0.4.0"}} -->', '<!-- wp:list-item {"metadata":{"blueworxSection":"0.4.1"}} -->' ),
			self::STANDARD
		);
		$this->assertStringContainsString( '0.4.0', $old );
		$clean = Lock::without_ids( $old );
		$this->assertStringNotContainsString( 'blueworxSection', $clean );
		$this->assertSame( self::STANDARD, $clean );
	}

	/** Buttons inside a Spectra list item's container: they are layout, at any depth. */
	const SPECTRA_BUTTONS_IN_ITEM = '<!-- wp:spectra/list --><ul><!-- wp:spectra/list-child-item --><li><!-- wp:spectra/list-child-icon /--><!-- wp:spectra/container --><div>'
		. '<!-- wp:spectra/button {"label":"A"} /--><!-- wp:spectra/button {"label":"B"} /-->'
		. '</div><!-- /wp:spectra/container --></li><!-- /wp:spectra/list-child-item --></ul><!-- /wp:spectra/list -->';

	public function test_buttons_swapped_inside_a_spectra_list_item_are_refused(): void {
		$page = self::SPECTRA_BUTTONS_IN_ITEM;
		$a    = '<!-- wp:spectra/button {"label":"A"} /-->';
		$b    = '<!-- wp:spectra/button {"label":"B"} /-->';
		$this->assertTrue( Lock::refuses( $page, str_replace( $a . $b, $b . $a, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $b, $b . $b, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $b, '', $page ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( '"label":"A"', '"label":"Changed"', $page ) ) );
	}

	public function test_a_layout_block_swapped_at_a_deeper_level_inside_a_list_is_refused(): void {
		$wrap = function ( $inner ) {
			return '<!-- wp:list --><ul><!-- wp:list-item --><li><!-- wp:group --><div>' . $inner . '</div><!-- /wp:group --></li><!-- /wp:list-item --></ul><!-- /wp:list -->';
		};
		$a = '<!-- wp:button {"url":"/a"} --><div><a href="/a">A</a></div><!-- /wp:button -->';
		$b = '<!-- wp:button {"url":"/b"} --><div><a href="/b">B</a></div><!-- /wp:button -->';
		$this->assertTrue( Lock::refuses( $wrap( $a . $b ), $wrap( $b . $a ) ) );
		$this->assertFalse( Lock::refuses( $wrap( $a . $b ), $wrap( str_replace( 'A</a>', 'New</a>', $a ) . $b ) ) );
	}

	public function test_a_new_spectra_item_brings_its_icon_and_container_and_nothing_else(): void {
		$page = self::SPECTRA;
		$two  = self::SPECTRA_ITEM_TWO;
		$this->assertFalse( Lock::refuses( $page, str_replace( $two, $two . self::SPECTRA_ITEM_ONE, $page ) ) );
		// A button, or a second container (a card, a column), inside an item is layout.
		$button = str_replace( '</div><!-- /wp:spectra/container --></li>', '<!-- wp:spectra/button /--></div><!-- /wp:spectra/container --></li>', self::SPECTRA_ITEM_ONE );
		$card   = str_replace( '</li>', '<!-- wp:spectra/container --><div></div><!-- /wp:spectra/container --></li>', self::SPECTRA_ITEM_ONE );
		$deep   = str_replace( '</div><!-- /wp:spectra/container --></li>', '<!-- wp:spectra/container --><div></div><!-- /wp:spectra/container --></div><!-- /wp:spectra/container --></li>', self::SPECTRA_ITEM_ONE );
		foreach ( array( $button, $card, $deep ) as $bad ) {
			$this->assertTrue( Lock::refuses( $page, str_replace( $two, $two . $bad, $page ) ) );
		}
	}

	public function test_a_button_moved_to_another_list_item_is_refused(): void {
		$btn  = '<!-- wp:button {"url":"/a"} --><div><a href="/a">A</a></div><!-- /wp:button -->';
		$page = function ( $first, $second ) {
			return '<!-- wp:list --><ul><!-- wp:list-item --><li>One' . $first . '</li><!-- /wp:list-item --><!-- wp:list-item --><li>Two' . $second . '</li><!-- /wp:list-item --></ul><!-- /wp:list -->';
		};
		$this->assertTrue( Lock::refuses( $page( $btn, '' ), $page( '', $btn ) ) );
	}

	public function test_an_item_can_move_between_nested_lists(): void {
		$item = function ( $text ) {
			return '<!-- wp:list-item --><li>' . $text . '</li><!-- /wp:list-item -->';
		};
		$list = function ( $items ) {
			return '<!-- wp:list --><ul>' . $items . '</ul><!-- /wp:list -->';
		};
		$page = function ( $a, $b ) use ( $item, $list ) {
			return $list( '<!-- wp:list-item --><li>Top' . $list( $a ) . '</li><!-- /wp:list-item -->' . '<!-- wp:list-item --><li>Other' . $list( $b ) . '</li><!-- /wp:list-item -->' );
		};
		$this->assertFalse( Lock::refuses( $page( $item( 'x' ) . $item( 'y' ), $item( 'z' ) ), $page( $item( 'x' ), $item( 'y' ) . $item( 'z' ) ) ) );
		$this->assertFalse( Lock::refuses( $page( $item( 'x' ), $item( 'y' ) ), $page( $item( 'y' ), $item( 'x' ) ) ) );
	}
	public function test_the_ids_of_a_list_holding_a_button_are_kept(): void {
		$read = Lock::with_ids( self::SPECTRA_LIST );
		$this->assertStringContainsString( 'blueworxSection":"0.0.2"', $read );
		$this->assertSame( self::SPECTRA_LIST, Lock::without_ids( $read ) );
	}

	public function test_a_spectra_list_may_hold_a_sublist_beside_its_items(): void {
		$sub  = '<!-- wp:spectra/list --><ul>' . self::SPECTRA_ITEM_ONE . '</ul><!-- /wp:spectra/list -->';
		$page = '<!-- wp:spectra/list --><ul>' . self::SPECTRA_ITEM_ONE . $sub . '</ul><!-- /wp:spectra/list -->';
		$this->assertFalse( Lock::refuses( $page, str_replace( self::SPECTRA_ITEM_ONE . $sub, self::SPECTRA_ITEM_ONE . self::SPECTRA_ITEM_TWO . $sub, $page ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( $sub, $sub . $sub, $page ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( $sub, '', $page ) ) );
	}

	public function test_a_spectra_item_may_hold_more_than_one_line_of_text(): void {
		$page  = '<!-- wp:spectra/list --><ul>' . self::SPECTRA_ITEM_ONE . '</ul><!-- /wp:spectra/list -->';
		$extra = '<!-- wp:spectra/content {"text":"More"} --><span>More</span><!-- /wp:spectra/content -->';
		$two   = str_replace( '</div><!-- /wp:spectra/container -->', $extra . '</div><!-- /wp:spectra/container -->', $page );
		$this->assertFalse( Lock::refuses( $page, $two ) );
		$this->assertFalse( Lock::refuses( $two, $page ) );
		// A new item added to a list whose item already holds two lines.
		$more = str_replace( '</ul>', self::SPECTRA_ITEM_TWO . '</ul>', $two );
		$this->assertNotSame( $two, $more );
		$this->assertFalse( Lock::refuses( $two, $more ) );
	}

	/** A Spectra list item whose container carries settings of its own. */
	private function spectra_item( string $text, string $settings = '', string $extra = '' ): string {
		$settings = '' === $settings ? '' : ' ' . $settings;
		return '<!-- wp:spectra/list-child-item --><li><!-- wp:spectra/list-child-icon /--><!-- wp:spectra/container' . $settings . ' --><div><!-- wp:spectra/content {"text":"' . $text . '"} --><span>' . $text . '</span><!-- /wp:spectra/content --></div><!-- /wp:spectra/container -->' . $extra . '</li><!-- /wp:spectra/list-child-item -->';
	}

	private function spectra_list( string $items ): string {
		return '<!-- wp:spectra/list --><ul>' . $items . '</ul><!-- /wp:spectra/list -->';
	}

	public function test_the_plain_wrapper_spectra_gives_a_new_item_keeps_the_list_free(): void {
		$converted = '{"variationSelected":true,"htmlTag":"div","layout":{"type":"default"},"className":"spectra-no-padding spectra-no-width spectra-no-block-gap spectra-no-position"}';
		foreach ( array( '', '{"variationSelected":true}', $converted ) as $settings ) {
			$page = $this->spectra_list( $this->spectra_item( 'One', $settings ) . $this->spectra_item( 'Two', $settings ) );
			$this->assertFalse( Lock::refuses( $page, $this->spectra_list( $this->spectra_item( 'One', $settings ) ) ), $settings );
		}
	}

	public function test_a_styled_card_as_an_items_only_container_cannot_be_removed(): void {
		foreach ( array( '{"backgroundColor":"accent"}', '{"style":{"spacing":{"padding":"20px"}}}', '{"variationSelected":true,"className":"my-card"}', '{"htmlTag":"a","linkURL":"/x"}' ) as $settings ) {
			$card = $this->spectra_item( 'Card', $settings );
			$page = $this->spectra_list( $this->spectra_item( 'One' ) . $card );
			$this->assertTrue( Lock::refuses( $page, $this->spectra_list( $this->spectra_item( 'One' ) ) ), $settings );
			// Its words can still change.
			$this->assertFalse( Lock::refuses( $page, str_replace( 'Card', 'New', $page ) ), $settings );
		}
	}

	public function test_spectra_cards_cannot_trade_places_with_their_items(): void {
		$card = function ( $text ) {
			return '<!-- wp:spectra/container {"backgroundColor":"accent"} --><div><!-- wp:spectra/content {"text":"' . $text . '"} --><span>' . $text . '</span><!-- /wp:spectra/content --></div><!-- /wp:spectra/container -->';
		};
		$one  = $this->spectra_item( 'One', '', $card( 'Card A' ) );
		$two  = $this->spectra_item( 'Two', '', $card( 'Card B' ) );
		$page = $this->spectra_list( $one . $two );
		$this->assertTrue( Lock::refuses( $page, $this->spectra_list( $two . $one ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( 'Card A', 'Card C', $page ) ) );
	}

	public function test_a_site_naming_only_its_list_and_items_can_change_the_items(): void {
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks'] = [ 'core/list', 'bwx/faq' ];
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_items']  = [ 'bwx/faq' => [ 'bwx/faq-item' ] ];
		$page = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$more = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$this->assertFalse( Lock::refuses( $page, $more ) );
		// An item with no parts named still may not hold a block.
		$this->assertTrue( Lock::refuses( $page, '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item --><!-- wp:button /--><!-- /wp:bwx/faq-item --></div><!-- /wp:bwx/faq -->' ) );
	}

	public function test_button_words_and_links_can_change_in_place_when_ids_say_so(): void {
		$before = $this->buttons_in_items( 'a', 'b' );
		$this->assertFalse( Lock::refuses( $before, Lock::with_ids( $this->buttons_in_items( 'b', 'a' ) ) ) );
		// The same buttons carried, with their ids, to each other's place.
		$read = Lock::with_ids( $before );
		preg_match_all( '#<!-- wp:button .*?<!-- /wp:button -->#', $read, $found );
		$this->assertCount( 2, $found[0] );
		$moved = str_replace( array( $found[0][0], $found[0][1] ), array( 'FIRST', 'SECOND' ), $read );
		$moved = str_replace( array( 'FIRST', 'SECOND' ), array( $found[0][1], $found[0][0] ), $moved );
		$this->assertTrue( Lock::refuses( $before, $moved ) );
	}

	public function test_plain_lists_inside_layout_in_an_item_can_trade_their_entries(): void {
		$item = function ( $text ) {
			return '<!-- wp:list-item --><li>' . $text . '</li><!-- /wp:list-item -->';
		};
		$list = function ( $items ) {
			return '<!-- wp:list --><ul>' . $items . '</ul><!-- /wp:list -->';
		};
		$page = function ( $a, $b ) use ( $list ) {
			$group = function ( $inner ) {
				return '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
			};
			return $list( '<!-- wp:list-item --><li>Same' . $group( $list( $a ) ) . '</li><!-- /wp:list-item --><!-- wp:list-item --><li>Same' . $group( $list( $b ) ) . '</li><!-- /wp:list-item -->' );
		};
		$was = $page( $item( 'x' ), $item( 'y' ) );
		$now = $page( $item( 'y' ), $item( 'x' ) );
		// The ids the lock hands out say the groups stayed put. Without them this reads the same as the groups trading places.
		$this->assertFalse( Lock::refuses( $was, Lock::with_ids( $now ) ), 'with ids' );
		$this->assertTrue( Lock::refuses( $was, $now ), 'without ids' );
	}

	public function test_a_spectra_item_keeps_one_marker(): void {
		$page = $this->spectra_list( $this->spectra_item( 'One' ) );
		$two  = str_replace( '<!-- wp:spectra/list-child-icon /-->', '<!-- wp:spectra/list-child-icon /--><!-- wp:spectra/list-child-icon /-->', $page );
		$this->assertTrue( Lock::refuses( $page, $two ) );
	}

	/** Two items holding a button each, with their words in place. */
	private function buttons_in_items( string $first, string $second ): string {
		$btn = function ( $label ) {
			return '<!-- wp:button {"url":"/' . $label . '"} --><div><a href="/' . $label . '">' . $label . '</a></div><!-- /wp:button -->';
		};
		return '<!-- wp:list --><ul><!-- wp:list-item --><li>One' . $btn( $first ) . '</li><!-- /wp:list-item --><!-- wp:list-item --><li>Two' . $btn( $second ) . '</li><!-- /wp:list-item --></ul><!-- /wp:list -->';
	}

	public function test_buttons_swapped_between_items_without_ids_are_refused(): void {
		$this->assertTrue( Lock::refuses( $this->buttons_in_items( 'a', 'b' ), $this->buttons_in_items( 'b', 'a' ) ) );
		$this->assertFalse( Lock::refuses( $this->buttons_in_items( 'a', 'b' ), $this->buttons_in_items( 'a', 'c' ) ) );
	}

	public function test_nested_lists_in_a_list_that_holds_a_button_can_trade_their_items(): void {
		$item = function ( $text ) {
			return '<!-- wp:list-item --><li>' . $text . '</li><!-- /wp:list-item -->';
		};
		$list = function ( $items ) {
			return '<!-- wp:list --><ul>' . $items . '</ul><!-- /wp:list -->';
		};
		$btn  = '<!-- wp:button {"url":"/a"} --><div><a href="/a">A</a></div><!-- /wp:button -->';
		$page = function ( $a, $b ) use ( $list, $btn ) {
			return $list( '<!-- wp:list-item --><li>Same' . $list( $a ) . '</li><!-- /wp:list-item --><!-- wp:list-item --><li>Same' . $list( $b ) . '</li><!-- /wp:list-item --><!-- wp:list-item --><li>Card' . $btn . '</li><!-- /wp:list-item -->' );
		};
		$this->assertFalse( Lock::refuses( $page( $item( 'x' ), $item( 'y' ) ), $page( $item( 'y' ), $item( 'x' ) ) ) );
	}

	public function test_a_list_given_as_list_and_items_in_the_filter_works(): void {
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks']     = [ 'bwx/faq' => [ 'bwx/faq-item' ] ];
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_item_parts'] = [ 'bwx/faq-item' => [] ];
		$page = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$more = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$this->assertFalse( Lock::refuses( $page, $more ) );
	}

	/** Spectra's editor gives every block an id, the wrapper in a list item included: that does not make it a card. */
	public function test_list_items_saved_by_spectras_editor_can_come_and_go(): void {
		$item = static function ( string $id, string $words, string $wrapper = '' ): string {
			return '<!-- wp:spectra/list-child-item {"index":1,"spectraId":"i' . $id . '"} --><!-- wp:spectra/list-child-icon {"itemIndex":1,"spectraId":"c' . $id . '"} /-->'
				. '<!-- wp:spectra/container {"variationSelected":true,"spectraId":"w' . $id . '"' . $wrapper . '} --><!-- wp:spectra/content {"text":"' . $words . '","spectraId":"t' . $id . '"} /--><!-- /wp:spectra/container --><!-- /wp:spectra/list-child-item -->';
		};
		$page = static function ( string $items ): string {
			return '<!-- wp:spectra/list {"spectraId":"l"} -->' . $items . '<!-- /wp:spectra/list -->';
		};
		$two = $page( $item( '1', 'One' ) . $item( '2', 'Two' ) );
		$this->assertFalse( Lock::refuses( $two, $page( $item( '1', 'One' ) . $item( '2', 'Two' ) . $item( '3', 'Three' ) ) ), 'added' );
		$this->assertFalse( Lock::refuses( $two, $page( $item( '2', 'Two' ) ) ), 'removed' );

		$card = $page( $item( '1', 'One' ) . $item( '2', 'Two', ',"backgroundColor":"primary"' ) );
		$this->assertTrue( Lock::refuses( $card, $page( $item( '1', 'One' ) ) ), 'a styled card stays locked' );
	}

	public function test_columns_that_differ_only_in_their_lists_cannot_trade_places(): void {
		$column = static function ( string ...$entries ): string {
			$items = '';
			foreach ( $entries as $entry ) {
				$items .= '<!-- wp:list-item --><li>' . $entry . '</li><!-- /wp:list-item -->';
			}
			return '<!-- wp:column --><div class="wp-block-column"><!-- wp:list --><ul class="wp-block-list">' . $items . '</ul><!-- /wp:list --></div><!-- /wp:column -->';
		};
		$row = static function ( string $columns ): string {
			return '<!-- wp:columns --><div class="wp-block-columns">' . $columns . '</div><!-- /wp:columns -->';
		};
		$was = $row( $column( 'A', 'B' ) . $column( 'C', 'D' ) );
		$this->assertTrue( Lock::refuses( $was, $row( $column( 'C', 'D' ) . $column( 'A', 'B' ) ) ), 'swapped' );
		$this->assertFalse( Lock::refuses( $was, $row( $column( 'A' ) . $column( 'C', 'D', 'E' ) ) ), 'entries added and removed' );
	}

	public function test_the_wrapper_in_a_list_item_can_be_hidden_on_mobile(): void {
		$list = static function ( string $wrapper ): string {
			return '<!-- wp:spectra/list --><!-- wp:spectra/list-child-item --><!-- wp:spectra/container {"variationSelected":true' . $wrapper . '} --><!-- wp:spectra/content {"text":"One"} /--><!-- /wp:spectra/container --><!-- /wp:spectra/list-child-item --><!-- /wp:spectra/list -->';
		};
		$hidden = $list( ',"responsiveConditions":{"hideOnMobile":true}' );
		$this->assertFalse( Lock::refuses( $list( '' ), $hidden ), 'hidden' );
		$this->assertFalse( Lock::refuses( $hidden, $list( '' ) ), 'shown again' );
	}

	public function test_columns_cannot_trade_places_while_a_list_entry_is_edited(): void {
		$page = static function ( array ...$columns ): string {
			$out = '';
			foreach ( $columns as $column ) {
				$out .= '<!-- wp:column {"width":"' . $column[0] . '"} --><div class="wp-block-column" style="flex-basis:' . $column[0] . '"><!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>' . $column[1] . '</li><!-- /wp:list-item --></ul><!-- /wp:list --></div><!-- /wp:column -->';
			}
			return '<!-- wp:columns --><div class="wp-block-columns">' . $out . '</div><!-- /wp:columns -->';
		};
		$was = $page( array( '30%', 'A' ), array( '70%', 'B' ) );
		$this->assertTrue( Lock::refuses( $was, $page( array( '70%', 'B, edited' ), array( '30%', 'A' ) ) ), 'swapped and edited' );
		$this->assertFalse( Lock::refuses( $was, $page( array( '30%', 'B' ), array( '70%', 'A, edited' ) ) ), 'only words' );
	}
}
