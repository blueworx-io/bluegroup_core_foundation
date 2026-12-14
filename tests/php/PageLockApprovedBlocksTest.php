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
		$new = str_replace( array( '{"spectraId":"c1"}', '{"spectraId":"card1"}' ), array( '{"spectraId":"c1","hideOnMobile":true}', '{"spectraId":"card1","hideOnTablet":true}' ), $new );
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
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks'] = [ 'bwx/faq' => [ 'bwx/faq-item' ] ];
		$this->assertFalse( Lock::refuses( $page, $more ) );
	}

	/** A Spectra list holding a button as well as its items: the button is layout, not a list item. */
	const SPECTRA_LIST = '<!-- wp:spectra/container --><div>'
		. '<!-- wp:spectra/list --><ul>'
		. self::SPECTRA_ITEM_ONE
		. '<!-- wp:spectra/button {"label":"A"} /-->'
		. '<!-- wp:spectra/button {"label":"B"} /-->'
		. self::SPECTRA_ITEM_TWO
		. '</ul><!-- /wp:spectra/list --></div><!-- /wp:spectra/container -->';

	public function test_a_button_or_layout_block_inside_a_list_cannot_be_added_moved_or_removed(): void {
		$page = self::SPECTRA_LIST;
		$a    = '<!-- wp:spectra/button {"label":"A"} /-->';
		$b    = '<!-- wp:spectra/button {"label":"B"} /-->';
		$this->assertTrue( Lock::refuses( $page, str_replace( $a, $a . $a, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $a, '', $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $a . $b, $b . $a, $page ) ) );
		$this->assertTrue( Lock::refuses( $page, str_replace( $a, $a . '<!-- wp:spectra/container /-->', $page ) ) );
		// Its words can change, and so can the items round it.
		$this->assertFalse( Lock::refuses( $page, str_replace( array( '"label":"A"', '"text":"One"', '<span>One</span>' ), array( '"label":"New"', '"text":"1"', '<span>1</span>' ), $page ) ) );
		$this->assertFalse( Lock::refuses( $page, str_replace( self::SPECTRA_ITEM_TWO, '', $page ) ) );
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
		$page = self::SPECTRA_LIST;
		$more = str_replace( self::SPECTRA_ITEM_TWO, self::SPECTRA_ITEM_TWO . self::SPECTRA_ITEM_ONE, $page );
		$this->assertFalse( Lock::refuses( $page, $more ) );
		$smuggled = str_replace( '</div><!-- /wp:spectra/container --></li>', '<!-- wp:spectra/button /--></div><!-- /wp:spectra/container --></li>', self::SPECTRA_ITEM_ONE );
		$this->assertTrue( Lock::refuses( $page, str_replace( self::SPECTRA_ITEM_TWO, self::SPECTRA_ITEM_TWO . $smuggled, $page ) ) );
	}

	public function test_a_site_that_gave_a_bare_list_name_keeps_its_list(): void {
		$GLOBALS['bwpe_stub']['filters']['blueworx_page_lock_list_blocks'] = [ 'bwx/faq' ];
		$page = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$more = '<!-- wp:bwx/faq --><div><!-- wp:bwx/faq-item /--><!-- wp:bwx/faq-item /--></div><!-- /wp:bwx/faq -->';
		$this->assertFalse( Lock::refuses( $page, $more ) );
	}
}
