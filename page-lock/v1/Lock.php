<?php
/**
 * The page lock.
 *
 * Every page is locked from the moment it is created. On a locked page anyone
 * who is not an administrator — a client, or a connected tool such as Claude —
 * can change words, images, links and list items, but cannot add, move or
 * remove a section, button, card or column. Only an administrator can lock or unlock a page.
 *
 * The lock is one post meta flag that only administrators may write. The
 * server checks every save, wherever it came from: the shape of the page
 * (which blocks, in which order, nested how) has to come back exactly as it
 * went out, with each section in its own place and nothing new outside them. A
 * REST save that breaks that is refused with a message; any other write keeps
 * the content the page had.
 *
 * A page with no blocks yet has no shape to keep, so its first layout can be
 * saved once. After that the shape is fixed.
 *
 * Spectra blocks are also kept as built. Someone who may not change the page
 * can change a Spectra block's words, links, images and what is shown or hidden,
 * but any other setting (colours, spacing, fonts, layout) has to come back as it
 * went out. A setting is style unless it is on the list of content settings, so
 * a setting nobody thought of is kept as built rather than let through.
 *
 * In the block editor, someone who may not change a locked page also gets:
 * only the approved blocks (standard WordPress blocks, Spectra, SureForms and
 * the site's own), no code editor, no add-block button once the page has a
 * layout, the page structure panel open, and no style controls on a Spectra
 * block. That is a courtesy so they are not offered controls that would fail;
 * the server check is the guarantee.
 *
 * @package BlueworxPageLock
 */

namespace Blueworx\PageLock\v1;

/**
 * The lock's hooks and the logic behind them. All static: there is one lock.
 */
final class Lock {

	/** The post meta flag. Kept from the theme's own lock so pages it locked stay locked. */
	const META = '_blueworx_page_lock';

	/** Where a section's id sits, inside the block's metadata. Never stored: see with_ids(). */
	const ID = 'blueworxSection';

	/** What an id looks like: the section's place on the page, such as 2, or 2.0 for the first one inside it. */
	const PLACE = '\d+(?:\.\d+)*';

	/** How a line break standing alone is named in a list of tags. It starts with a character no tag name can, so no tag in a page can pass for it. */
	const STANDALONE_BREAK = '<!br';

	/** How the tags inside an inline SVG start in a list of tags, kept as one piece of text. No tag name can start like this. */
	const SVG_INSIDE = '<!svg ';

	/** Elements that never have an end tag. */
	const VOID = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/** HTML elements a browser calls special: an end tag for something else cannot reach past one. */
	const SPECIAL = 'address|applet|area|article|aside|base|basefont|bgsound|blockquote|body|br|button|caption|center|col|colgroup|dd|details|dir|div|dl|dt|embed|fieldset|figcaption|figure|footer|form|frame|frameset|h1|h2|h3|h4|h5|h6|head|header|hgroup|hr|html|iframe|img|input|keygen|li|link|listing|main|marquee|menu|meta|nav|noembed|noframes|noscript|object|ol|p|param|plaintext|pre|script|search|section|select|source|style|summary|table|tbody|td|template|textarea|tfoot|th|thead|title|tr|track|ul|wbr|xmp';

	/** Elements an end tag does not reach past when it looks for the one it closes. */
	const SCOPE = 'applet|caption|html|table|td|th|marquee|object|template';

	/** The same, for a paragraph (and a button). */
	const SCOPE_BUTTON = self::SCOPE . '|button';

	/** The same, for a list item. */
	const SCOPE_LIST = self::SCOPE . '|ol|ul';

	/** The same, for a table part. */
	const SCOPE_TABLE = 'html|table|template';

	/** Formatting elements: closed wrongly, a browser opens them again with the next words. */
	const FORMATTING = 'a|b|big|code|em|font|i|nobr|s|small|strike|strong|tt|u';

	/** HTML tags that, written inside an SVG or MathML, end it. A font does too when it has a colour, face or size. */
	const BREAKOUT = 'b|big|blockquote|body|br|center|code|dd|div|dl|dt|em|embed|h1|h2|h3|h4|h5|h6|head|hr|i|img|li|listing|menu|meta|nobr|ol|p|pre|ruby|s|small|span|strong|strike|sub|sup|table|tt|u|ul|var';

	/** End tags that close a block when one is open. */
	const BLOCK_END = 'address|article|aside|blockquote|button|center|details|dialog|dir|div|dl|fieldset|figcaption|figure|footer|header|hgroup|listing|main|menu|nav|ol|pre|search|section|summary|ul';

	/** Start tags that close a paragraph that is open. */
	const CLOSES_P = 'address|article|aside|blockquote|center|details|dialog|dir|div|dl|fieldset|figcaption|figure|footer|form|h1|h2|h3|h4|h5|h6|header|hgroup|hr|listing|main|menu|nav|ol|p|plaintext|pre|search|section|summary|table|ul|xmp';

	/** Start tags that do not bring back formatting a browser left open. */
	const NO_RECONSTRUCT = 'address|article|aside|base|basefont|bgsound|blockquote|center|dd|details|dialog|dir|div|dl|dt|fieldset|figcaption|figure|footer|form|frame|frameset|h1|h2|h3|h4|h5|h6|head|header|hgroup|hr|html|body|iframe|li|link|listing|main|menu|meta|nav|noembed|noframes|ol|p|param|plaintext|pre|rb|rp|rt|rtc|script|search|section|source|style|summary|table|template|textarea|title|track|ul';

	/** Start tags a browser ignores inside the body. */
	const IGNORED_START = 'html|head|body|frame|frameset';

	/** Table parts that open with a start tag. */
	const TABLE_PARTS = 'caption|col|colgroup|tbody|td|tfoot|th|thead|tr';

	/** Table parts whose end tag closes them wherever they are open. */
	const TABLE_ENDS = 'td|th|tr|tbody|thead|tfoot|caption|table';

	/** HTML elements that have no end tag, or none a browser waits for. */
	const VOID_ALL = 'area|base|basefont|bgsound|bwplsvg|br|col|embed|frame|hr|img|input|keygen|link|meta|param|source|track|wbr';

	/** Elements a browser closes by itself when something that has to be inside a ruby, list or option starts. */
	const IMPLIED = 'dd|dt|li|optgroup|option|p|rb|rp|rt|rtc';

	/** How many places that hold HTML, one inside the other, a table part's tag is followed out through. */
	const OUTSIDE = 50;

	/** How many HTML elements deep a place that holds HTML is followed. Markup deeper than that is not read. */
	const DEPTH = 200;

	/** Elements that are part of the words they sit in. */
	const INLINE = 'a|abbr|b|bdi|bdo|br|cite|code|del|em|font|i|ins|kbd|mark|q|s|samp|small|span|strike|strong|sub|sup|time|tt|u|var|wbr';

	/** Every element a browser or WordPress knows. Other words in angle brackets are taken out when the page is shown. */
	const ELEMENTS = 'a|abbr|acronym|address|applet|area|article|aside|audio|b|base|basefont|bdi|bdo|bgsound|big|blink|blockquote|body|br|button|canvas|caption|center|cite|code|col|colgroup|content|data|datalist|dd|del|details|dfn|dialog|dir|div|dl|dt|em|embed|fieldset|figcaption|figure|font|footer|form|frame|frameset|h1|h2|h3|h4|h5|h6|head|header|hgroup|hr|html|i|iframe|image|img|input|ins|isindex|kbd|keygen|label|legend|li|link|listing|main|map|mark|marquee|math|menu|menuitem|meta|meter|multicol|nav|nextid|nobr|noembed|noframes|noscript|object|ol|optgroup|option|output|p|param|picture|plaintext|pre|progress|q|rb|rp|rt|rtc|ruby|s|samp|script|search|section|select|shadow|slot|small|source|spacer|span|strike|strong|style|sub|summary|sup|svg|table|tbody|td|template|textarea|tfoot|th|thead|time|title|tr|track|tt|u|ul|var|video|wbr|xmp';

	/** Hides the add-block button, which stays on screen, greyed out, when the editor is locked. */
	const NO_ADD_BUTTON = '.editor-document-tools__inserter-toggle,.edit-post-header-toolbar__inserter-toggle{display:none!important}';

	/** Block namespaces a client is offered on a locked page besides the site's own: standard WordPress blocks, Spectra and SureForms. */
	const APPROVED_NAMESPACES = array( 'core', 'spectra', 'srfm' );

	/** Standard WordPress blocks that run raw code, so a client is never offered them. */
	const REFUSED_BLOCKS = array( 'core/html', 'core/shortcode', 'core/freeform', 'core/missing' );

	/** One whole, well written tag: every quote closed and no angle bracket in a value, so nothing after it can be read as part of it. */
	const PLAIN_TAG = '#</?[a-zA-Z][a-zA-Z0-9:-]*(?:\s+[^\s"\'<>/=]+(?:\s*=\s*(?:"[^"<>]*"|\'[^\'<>]*\'|[^\s"\'<>=`]+))?)*\s*/?>#';

	/** Elements whose content is code or bare text, not markup. */
	const RAW_TEXT = '#</?(?:script|style|textarea|title|xmp|iframe|noembed|noframes|noscript|plaintext)\b|<!--#i';

	/** A title or a part of a formula with nothing but words in it, from its well written start tag to its own end tag. */
	const CLOSED_AGAIN = '#<(math|title|mi|mn|mo|ms|mtext|mspace|mrow|mfrac|msqrt|mroot|mstyle|merror|mpadded|mphantom|msub|msup|msubsup|munder|mover|munderover|mmultiscripts|mtable|mtr|mtd|menclose|semantics|annotation)(?:\s++[^\s"\'<>/=\x00]++(?:\s*+=\s*+(?:"[^"<>\x00]*+"|\'[^\'<>\x00]*+\'|[^\s"\'<>=/`\x00]++))?+)*+\s*+>[^<]*+</\1\s*+>#i';

	/** The namespaces of the site's own blocks, unless the site names them. */
	const OWN_NAMESPACES = array( 'bwx', 'blueworx' );

	/** Blocks that are lists: a client may add, remove and reorder their items. Sites add their own with the `blueworx_page_lock_list_blocks` filter (names), and name the items with `blueworx_page_lock_list_items`. */
	const LIST_BLOCKS = array( 'core/list', 'spectra/list', 'uagb/icon-list' );

	/** The blocks that are the items of each list. */
	const LIST_ITEMS = array(
		'core/list'      => array( 'core/list-item' ),
		'spectra/list'   => array( 'spectra/list-child-item' ),
		'uagb/icon-list' => array( 'uagb/icon-list-child' ),
	);

	/**
	 * What each part of a list item may hold, each block at most once (lines of words may repeat): the item's own icon
	 * and container, the words, and a list inside. Anything else in an item, or a second of any part, is layout, so the
	 * list is then fixed like the rest of the page. An item or part not named here may hold only words.
	 * The `blueworx_page_lock_list_item_parts` filter changes it.
	 */
	const ITEM_PARTS = array(
		'core/list-item'          => array( 'core/list' ),
		'spectra/list-child-item' => array( 'spectra/list-child-icon', 'spectra/container' ),
		'spectra/list-child-icon' => array(),
		'spectra/container'       => array( 'spectra/content', 'spectra/list' ),
		'spectra/content'         => array(),
		'uagb/icon-list-child'    => array(),
	);

	/** Parts of a list item that are lines of words: pressing Enter adds another, so an item may hold more than one. */
	const LINES = array( 'spectra/content' );

	/**
	 * The settings a part may have and still be the plain wrapper Spectra puts in every new item. A part with any other
	 * setting (a colour, a border, padding, a class of its own) is a styled card, and so is layout.
	 */
	const WRAPPER_SETTINGS = array(
		'spectra/container' => array(
			'variationSelected' => array( true, false ),
			'htmlTag'           => array( 'div' ),
			'layout'            => array( array( 'type' => 'default' ) ),
			'className'         => array( 'spectra-no-padding spectra-no-width spectra-no-block-gap spectra-no-position' ),
		),
	);

	/**
	 * The settings of a Spectra block that are not style: its words, links,
	 * images, accessibility text, what is shown or hidden, and what the editor
	 * notes while someone works. Everything else on a Spectra block is style.
	 * Sites add their own through the blueworx_page_lock_content_attributes filter.
	 */
	const CONTENT = array(
		// Words.
		'text',
		'content',
		'title',
		'description',
		'label',
		'caption',
		'heading',
		'prefix',
		'suffix',
		'number',
		'startNumber',
		'endNumber',
		'totalNumber',
		'address',
		'placeholder',
		'dayLabel',
		'daysLabel',
		'hourLabel',
		'hoursLabel',
		'minuteLabel',
		'minutesLabel',
		'secondLabel',
		'secondsLabel',
		'paginationPrevLabel',
		'paginationNextLabel',
		'paginationButtonText',
		'paginationLoadingText',
		// Links.
		'link',
		'linkURL',
		'linkRel',
		'linkTarget',
		'url',
		'target',
		'rel',
		// Images and the words that describe them.
		'alt',
		'id',
		'mediaId',
		'accessibilityLabel',
		'ariaLabel',
		'hoverIconAriaLabel',
		// Show and hide.
		'show',
		'responsiveConditions',
		'UAGHideDesktop',
		'UAGHideTab',
		'UAGHideMob',
		'UAGResponsiveConditions',
		'metadata',
		// What the editor notes while someone works, and a block's own name for itself.
		'isPreview',
		'isActiveInEditor',
		'isVisible',
		'isOpen',
		'currentTab',
		'activeAccordion',
		'variationSelected',
		'classMigrate',
	);

	/**
	 * Content settings shown exactly as typed, so angle brackets in them are words and never markup.
	 */
	const PLAIN_ATTRS = array( 'alt', 'accessibilityLabel', 'ariaLabel', 'hoverIconAriaLabel', 'address', 'prefix', 'suffix' );

	/**
	 * A block's own id, which Spectra's styles are matched to. Its editor fills one
	 * in when it opens a block saved without, so a page written by a tool is not
	 * refused the first time a client saves it; an id the block already has cannot
	 * be replaced, or the styles written for it would no longer match.
	 */
	const FILLED_IN = array( 'block_id', 'spectraId' );

	/**
	 * What Spectra's editor sets by itself, both together, on a container that is in no other Spectra block and was
	 * saved without its root flag. Only those exact values, only there. A save with them goes through, so the words can
	 * be changed, but they are taken off again: full width would stretch a section that was built narrow.
	 */
	const EDITOR_ADDS = array(
		'spectra/container' => array(
			'align'             => 'full',
			'isBlockRootParent' => true,
		),
	);

	/**
	 * Where an item sits in its list, which Spectra's editor writes into the item and its icon by itself and
	 * rewrites for every item after one that comes or goes. It is a count, not a style.
	 */
	const PLACE_NOTES = array(
		'spectra/list-child-item' => array( 'index' ),
		'spectra/list-child-icon' => array( 'itemIndex', 'isNested' ),
	);

	/** Whether a text block is straight on the page, which Spectra's editor fills in when it opens one saved without. */
	const ROOT_FLAG = 'isRootBlock';

	/** What a block in a list may carry when Spectra has just made it. The wrapper's are in WRAPPER_SETTINGS. */
	const NEW_IN_LIST = array(
		'spectra/list'            => array( 'listType' => array( 'unordered' ) ),
		'spectra/list-child-item' => array( 'level' => array( 0 ) ),
		'spectra/list-child-icon' => array( 'level' => array( 0 ) ),
		'spectra/content'         => array( 'tagName' => array( 'span', 'p' ) ),
	);

	/** Attributes that lay out or hide the words they are on, besides class and style. */
	const LAYOUT_ATTRS = array( 'align', 'valign', 'width', 'height', 'hidden', 'bgcolor', 'border' );

	/** Elements in a block's markup that are style whatever they carry: a style element, a script, a stylesheet and a font. */
	const STYLE_TAGS = 'style|script|link|font';

	/** Hides a Spectra block's settings sidebar while one is selected: the page lock's JavaScript sets the class. */
	const HIDE_STYLES = 'body.blueworx-page-lock-hide-styles .block-editor-block-inspector>:not(.block-editor-block-card){display:none!important}';

	/** A block's opening or closing comment, as WordPress's own parser reads it. */
	const DELIMITER = '/<!--[ \t\f\r\n]+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)[ \t\f\r\n]+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}[ \t\f\r\n]+\/?-->).)*+)?}[ \t\f\r\n]+)?(?P<void>\/)?-->/s';

	/**
	 * Web address of the copy's folder, for the editor script.
	 *
	 * @var string
	 */
	private static $url = '';

	/**
	 * Version of the running copy.
	 *
	 * @var string
	 */
	private static $version = '1.2.2';

	/**
	 * True while the lock writes its own flag, so its own guard lets it through.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * The page a revision is being restored to, 0 for none.
	 *
	 * @var int
	 */
	private static $restoring = 0;

	/**
	 * The page whose last save had its content put back, 0 for none.
	 *
	 * @var int
	 */
	private static $dropped = 0;

	/**
	 * The tags, and the whole elements, in each place of the page being saved.
	 *
	 * @var array
	 */
	private static $markup = array();

	/**
	 * Why that save was put back: the message to give.
	 *
	 * @var string
	 */
	private static $dropped_why = '';

	/**
	 * Adds every hook.
	 *
	 * @param string $url     Web address of the copy's folder.
	 * @param string $version Version of the running copy.
	 * @return void
	 */
	public static function boot( $url, $version ) {
		self::$url     = (string) $url;
		self::$version = (string) $version;

		self::retire_theme_lock();

		add_action( 'init', array( self::class, 'register_meta' ) );
		add_filter( 'register_block_type_args', array( self::class, 'room_for_ids' ) );
		add_action( 'init', array( self::class, 'register_rest_guards' ), 20 );
		add_filter( 'add_post_metadata', array( self::class, 'guard_meta' ), 10, 3 );
		add_filter( 'update_post_metadata', array( self::class, 'guard_meta' ), 10, 3 );
		add_filter( 'delete_post_metadata', array( self::class, 'guard_meta' ), 10, 3 );
		// First of all: Spectra drops a setting here when it is not exactly as stored, so it has to be put back before that.
		add_filter( 'wp_insert_post_data', array( self::class, 'put_back' ), 1, 3 );
		add_filter( 'wp_insert_post_data', array( self::class, 'insert_guard' ), 10, 2 );
		// Spectra compares a page with what is stored, but a copy of one with nothing, so it drops the setting whatever it says.
		add_filter( 'wp_insert_post_data', array( self::class, 'put_back_in_copy' ), 20, 3 );
		add_action( 'wp_insert_post', array( self::class, 'lock_new_page' ), 10, 3 );
		add_action( 'load-revision.php', array( self::class, 'check_restore' ) );
		add_filter( 'redirect_post_location', array( self::class, 'redirect_post_location' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_filter( 'removable_query_args', array( self::class, 'removable_query_args' ) );
		add_filter( 'block_editor_settings_all', array( self::class, 'editor_settings' ), 10, 2 );
		add_filter( 'allowed_block_types_all', array( self::class, 'allowed_blocks' ), 10, 2 );
		add_filter( 'display_post_states', array( self::class, 'post_state' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
	}

	/**
	 * Switches off the lock the theme carried before this shared copy existed.
	 *
	 * Until a site's theme is updated to carry this copy, it still runs its own,
	 * and two locks would show two panels. Both read the same flag, so turning
	 * the old one off changes nothing for pages already locked. Remove this once
	 * every theme carries the shared copy.
	 *
	 * @return void
	 */
	public static function retire_theme_lock() {
		if ( ! function_exists( 'blueworx_page_lock_shape' ) ) {
			return;
		}
		remove_action( 'init', 'blueworx_page_lock_register_meta' );
		remove_filter( 'add_post_metadata', 'blueworx_page_lock_guard_meta', 10 );
		remove_filter( 'update_post_metadata', 'blueworx_page_lock_guard_meta', 10 );
		remove_filter( 'delete_post_metadata', 'blueworx_page_lock_guard_meta', 10 );
		remove_filter( 'wp_insert_post_data', 'blueworx_page_lock_insert_guard', 10 );
		remove_filter( 'block_editor_settings_all', 'blueworx_page_lock_editor_settings', 10 );
		remove_filter( 'display_post_states', 'blueworx_page_lock_post_state', 10 );
		remove_action( 'enqueue_block_editor_assets', 'blueworx_page_lock_editor_assets' );
		// The theme adds its REST guard on init, so it can only come off after.
		add_action(
			'init',
			function () {
				foreach ( Lock::post_types() as $type ) {
					remove_filter( 'rest_pre_insert_' . $type, 'blueworx_page_lock_rest_guard', 10 );
				}
			},
			11
		);
	}

	/**
	 * The post types the lock covers. Pages, unless a site adds its own.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return array_values( (array) apply_filters( 'blueworx_page_lock_post_types', array( 'page' ) ) );
	}

	/**
	 * Whether a post type is covered.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	public static function covers( $type ) {
		return in_array( (string) $type, self::post_types(), true );
	}

	/**
	 * Whether the current user may lock and unlock pages: administrators.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return (bool) current_user_can( apply_filters( 'blueworx_page_lock_capability', 'manage_options' ) );
	}

	/**
	 * Whether a post is locked.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_locked( $post_id ) {
		return (bool) get_post_meta( (int) $post_id, self::META, true );
	}

	/**
	 * Reads post content into its blocks, the way WordPress's own parser does.
	 *
	 * Each block is [ name, attrs, html, children, at, length ]: its settings as
	 * written, the pieces of markup of its own around its children, and where its
	 * opening comment sits. The page itself comes back as the outermost block, so
	 * its html is whatever is outside every section.
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private static function read( $content ) {
		$content = (string) $content;
		$root    = self::node( '', '', 0, 0 );
		$stack   = array( &$root );
		$from    = 0;

		preg_match_all( self::DELIMITER, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		foreach ( $matches as $m ) {
			$depth   = count( $stack ) - 1;
			$at      = $m[0][1];
			$length  = strlen( $m[0][0] );
			// A marker that closes itself is a section, even with a slash in front of its name: WordPress reads it that way.
			$closing = '' !== $m['closer'][0] && empty( $m['void'][0] );

			// WordPress reads no blocks after a closing comment that closes nothing.
			if ( $closing && 0 === $depth ) {
				break;
			}

			$piece = count( $stack[ $depth ]['html'] ) - 1;

			$stack[ $depth ]['html'][ $piece ] .= substr( $content, $from, $at - $from );

			$from = $at + $length;

			if ( $closing ) {
				array_pop( $stack );
				continue;
			}

			$name  = ( '' === $m['namespace'][0] ? 'core/' : $m['namespace'][0] ) . $m['name'][0];
			$attrs = isset( $m['attrs'] ) ? rtrim( $m['attrs'][0] ) : '';

			$stack[ $depth ]['html'][]     = '';
			$stack[ $depth ]['children'][] = self::node( $name, $attrs, $at, $length );

			if ( empty( $m['void'][0] ) ) {
				$index   = count( $stack[ $depth ]['children'] ) - 1;
				$stack[] = &$stack[ $depth ]['children'][ $index ];
			}
		}

		$last  = count( $stack ) - 1;
		$piece = count( $stack[ $last ]['html'] ) - 1;

		$stack[ $last ]['html'][ $piece ] .= substr( $content, $from );

		return $root;
	}

	/**
	 * An empty block for read() to fill.
	 *
	 * @param string $name   Block name.
	 * @param string $attrs  Settings, as written.
	 * @param int    $at     Where its opening comment starts.
	 * @param int    $length How long that comment is.
	 * @return array
	 */
	private static function node( $name, $attrs, $at, $length ) {
		return array(
			'name'     => $name,
			'attrs'    => $attrs,
			'html'     => array( '' ),
			'children' => array(),
			'at'       => $at,
			'length'   => $length,
		);
	}

	/**
	 * The shape of a block tree: which blocks, in which order, nested how.
	 *
	 * Returns a nested list of [ block name, children ]. Text, markup and
	 * attributes are ignored, because a locked page is still a page somebody may
	 * write on.
	 *
	 * @param string $content Post content.
	 * @return array<int, array{0: string, 1: array}>
	 */
	public static function shape( $content ) {
		return self::outline( self::read( $content ) );
	}

	/**
	 * The lists, each with the blocks that are its items.
	 *
	 * The `blueworx_page_lock_list_blocks` filter takes list names, or list =>
	 * items; the `blueworx_page_lock_list_items` filter adds items by list.
	 *
	 * @return array<string, string[]>
	 */
	private static function lists() {
		$items = (array) apply_filters( 'blueworx_page_lock_list_items', self::LIST_ITEMS );
		$out   = array();
		foreach ( (array) apply_filters( 'blueworx_page_lock_list_blocks', self::LIST_BLOCKS ) as $key => $value ) {
			$name         = is_int( $key ) ? (string) $value : (string) $key;
			$own          = is_int( $key ) ? array() : (array) $value;
			$out[ $name ] = array_merge( $own, isset( $items[ $name ] ) ? (array) $items[ $name ] : array() );
		}
		return $out;
	}

	/**
	 * Whether a block is a list whose items a client may add and remove.
	 *
	 * @param string $name Block name.
	 * @return bool
	 */
	private static function is_list( $name ) {
		return '' !== $name && array_key_exists( $name, self::lists() );
	}

	/**
	 * Whether a block is an item of the list it sits in.
	 *
	 * @param string $list Name of the list block.
	 * @param string $name Name of the block inside it.
	 * @return bool
	 */
	private static function is_item( $list, $name ) {
		$lists = self::lists();
		return isset( $lists[ $list ] ) && in_array( $name, $lists[ $list ], true );
	}

	/**
	 * Whether a block is a list holding nothing but plain items.
	 *
	 * Such a list is only words: its items can come and go, and so it keeps no
	 * shape to compare. A list with anything else in it, a button or a second
	 * container in an item, is layout, and is fixed like any other block. A
	 * list inside a list is fine, as long as it is plain too.
	 *
	 * @param array $node Block from read().
	 * @return bool
	 */
	private static function plain( $node ) {
		if ( ! self::is_list( $node['name'] ) ) {
			return false;
		}
		foreach ( $node['children'] as $child ) {
			if ( self::is_list( $child['name'] ) ? ! self::plain( $child ) : ! ( self::is_item( $node['name'], $child['name'] ) && self::plain_part( $child ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether an item of a list, or something inside one, holds only what an item may.
	 *
	 * Blocks that can hold others (a container, a list) appear once; words and
	 * icons may repeat, since a new line of text is a new block.
	 *
	 * @param array $node Block from read().
	 * @return bool
	 */
	private static function plain_part( $node ) {
		foreach ( self::parts_of( $node ) as $i => $part ) {
			$child = $node['children'][ $i ];
			if ( ! $part || ( self::is_list( $child['name'] ) ? ! self::plain( $child ) : ! self::plain_part( $child ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Which children of a list item, or of a part of one, are parts it may hold.
	 *
	 * Each part comes once, but for lines of words, and a part Spectra gives every
	 * new item counts only while it has the settings it came with. A child that is
	 * not a part is layout.
	 *
	 * @param array $node Block from read(): an item, or a part of one.
	 * @return bool[] By child's place: whether it is a part.
	 */
	private static function parts_of( $node ) {
		$parts = (array) apply_filters( 'blueworx_page_lock_list_item_parts', self::ITEM_PARTS );
		$may   = isset( $parts[ $node['name'] ] ) ? (array) $parts[ $node['name'] ] : array();
		$seen  = array();
		$out   = array();
		foreach ( $node['children'] as $i => $child ) {
			$name      = $child['name'];
			$out[ $i ] = in_array( $name, $may, true ) && ( ! isset( $seen[ $name ] ) || in_array( $name, self::LINES, true ) ) && self::unstyled( $child );
			if ( $out[ $i ] ) {
				$seen[ $name ] = true;
			}
		}
		return $out;
	}

	/**
	 * Whether a part has only the settings Spectra gives it in a new item.
	 *
	 * @param array $node Block from read().
	 * @return bool
	 */
	private static function unstyled( $node ) {
		if ( ! isset( self::WRAPPER_SETTINGS[ $node['name'] ] ) || '' === $node['attrs'] ) {
			return true;
		}
		$allowed  = self::WRAPPER_SETTINGS[ $node['name'] ];
		$settings = json_decode( $node['attrs'], true );
		if ( ! is_array( $settings ) ) {
			return false;
		}
		foreach ( $settings as $key => $value ) {
			// An id, which the editor gives every block, and show or hide say nothing about its style.
			if ( in_array( $key, array( 'metadata', 'spectraId', 'block_id', 'responsiveConditions' ), true ) ) {
				continue;
			}
			if ( ! isset( $allowed[ $key ] ) || ! in_array( self::sorted( $value ), array_map( array( self::class, 'sorted' ), $allowed[ $key ] ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The shape of one block's children.
	 *
	 * @param array $node Block from read().
	 * @return array<int, array{0: string, 1: array}>
	 */
	private static function outline( $node ) {
		$out = array();
		// A list of plain items is words, so it keeps no shape of its own.
		if ( self::plain( $node ) ) {
			return $out;
		}
		foreach ( $node['children'] as $child ) {
			$out[] = array( $child['name'], self::outline( $child ) );
		}
		return $out;
	}

	/**
	 * Whether a save from $before to $after must be refused on a locked page.
	 *
	 * A page with no blocks yet may be given its first layout.
	 *
	 * @param string $before Content as saved.
	 * @param string $after  Content being saved.
	 * @return bool
	 */
	public static function refuses( $before, $after ) {
		return '' !== self::reason( $before, $after );
	}

	/**
	 * Why a save from $before to $after must be refused: the message to give, or ''.
	 *
	 * Sections that moved, came or went come first; a Spectra block's style is
	 * only looked at when the sections are all where they were.
	 *
	 * @param string $before Content as saved.
	 * @param string $after  Content being saved.
	 * @return string
	 */
	private static function reason( $before, $after ) {
		$was = self::read( $before );
		$now = self::read( $after );
		if ( self::relays( $was, $now ) || ( $was['children'] && self::moves( $was, $now, $was, '' ) ) ) {
			return self::message();
		}
		return self::restyles( $was, $now ) ? self::style_message() : '';
	}

	/**
	 * The namespaces of the blocks whose style a locked page keeps as built.
	 *
	 * @return string[]
	 */
	public static function style_namespaces() {
		return array_values( (array) apply_filters( 'blueworx_page_lock_style_namespaces', array( 'spectra', 'uagb', 'spectra-pro' ) ) );
	}

	/**
	 * The settings of those blocks that may change: words, links, images and show or hide.
	 *
	 * @return string[]
	 */
	public static function content_attributes() {
		return array_values( (array) apply_filters( 'blueworx_page_lock_content_attributes', self::CONTENT ) );
	}

	/**
	 * Whether a Spectra block's style, or any block inside one, is not as it was saved.
	 *
	 * Blocks are matched by where they sit, which is the same on both sides once
	 * the sections have been checked. A page with no blocks yet has no style to keep.
	 *
	 * @param array $was Page as saved.
	 * @param array $now Page being saved.
	 * @return bool
	 */
	private static function restyles( $was, $now ) {
		if ( ! $was['children'] ) {
			return false;
		}
		// Spectra's styles are matched to a block's id, so a second block may only have an id if it looks the same:
		// the editor's Duplicate leaves a copied list item with the ids of the first.
		$content = self::content_attributes();
		$had     = array_count_values( self::own_ids( self::inside( $was ) ) );
		$looks   = array();
		foreach ( self::inside( $now ) as $node ) {
			foreach ( self::own_ids( array( $node ) ) as $id ) {
				$looks[ $id ][] = array( $node['name'], self::look_in_list( $node, $content ) );
			}
		}
		foreach ( $looks as $id => $blocks ) {
			if ( count( $blocks ) > max( 1, isset( $had[ $id ] ) ? $had[ $id ] : 0 ) && array_keys( $blocks, $blocks[0], true ) !== array_keys( $blocks ) ) {
				return true;
			}
		}
		return self::restyled( $was, $now, self::style_namespaces(), $content, true, true );
	}

	/**
	 * Whether the style of any block under a block has changed.
	 *
	 * @param array    $was        Block as saved.
	 * @param array    $now        Block being saved.
	 * @param string[] $namespaces Namespaces whose style is kept.
	 * @param string[] $content    Settings that may change.
	 * @param bool     $top        Whether the blocks are straight on the page.
	 * @param bool     $clear      Whether the blocks are in no Spectra block.
	 * @return bool
	 */
	private static function restyled( $was, $now, $namespaces, $content, $top = false, $clear = false ) {
		foreach ( $now['children'] as $i => $child ) {
			if ( ! isset( $was['children'][ $i ] ) ) {
				continue;
			}
			$old = $was['children'][ $i ];
			if ( $old['name'] === $child['name'] && in_array( strstr( $child['name'], '/', true ), $namespaces, true ) ) {
				$may    = self::may_change( $child['name'], $content );
				$before = self::styles_of( $old['attrs'], $may );
				$after  = self::styles_of( $child['attrs'], $may );
				if ( is_array( $before ) && is_array( $after ) ) {
					$fills = self::FILLED_IN;
					$adds  = array();
					if ( $clear && isset( self::EDITOR_ADDS[ $child['name'] ] ) && empty( $before['isBlockRootParent'] ) ) {
						$adds = self::EDITOR_ADDS[ $child['name'] ];
					}
					foreach ( $after as $key => $value ) {
						if ( array_key_exists( $key, $before ) ) {
							// Its editor switches the flag on, too, where it was saved switched off.
							if ( 'isBlockRootParent' === $key && isset( $adds[ $key ] ) && true === $value && false === $before[ $key ] ) {
								$after[ $key ] = false;
							}
							continue;
						}
						if ( ( in_array( $key, $fills, true ) && is_string( $value ) && '' !== $value ) || ( array_key_exists( $key, $adds ) && $adds[ $key ] === $value ) || ( self::ROOT_FLAG === $key && $top === $value ) ) {
							unset( $after[ $key ] );
						}
					}
				}
				// The markup a block saved carries its style too, so its classes and inline styles have to be the same.
				if ( $before !== $after || self::looks_of( $old['html'] ) !== self::looks_of( $child['html'] ) ) {
					return true;
				}
				if ( self::recolours_words( $old['attrs'], $child['attrs'], $content ) ) {
					return true;
				}
				// Words can go, and a coloured word with them, but no colour can be put on others.
				$had = array_count_values( self::text_styles( $old['attrs'], $content ) );
				foreach ( array_count_values( self::text_styles( $child['attrs'], $content ) ) as $style => $count ) {
					if ( $count > ( isset( $had[ $style ] ) ? $had[ $style ] : 0 ) ) {
						return true;
					}
				}
			}
			// The items of a list of plain items come and go, so they are not matched by where they sit.
			$changed = self::plain( $old ) && self::plain( $child )
				? self::restyles_items( $old, $child, $namespaces, $content )
				: self::restyled( $old, $child, $namespaces, $content, false, $clear && ! self::is_spectra( $child['name'] ) );
			if ( $changed ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a block is one of Spectra's, the way Spectra's editor tells.
	 *
	 * @param string $name Block name.
	 * @return bool
	 */
	private static function is_spectra( $name ) {
		return false !== strpos( $name, 'spectra' );
	}

	/**
	 * Content without what Spectra's editor added to its containers by opening the page.
	 *
	 * Only for a save that was let through, so the sections are where they were
	 * and a container is matched by its place.
	 *
	 * @param string $before Content as saved.
	 * @param string $after  Content being saved.
	 * @return string
	 */
	private static function without_additions( $before, $after ) {
		$was = array();
		$now = array();
		self::list_ids( self::read( $before ), '', $was );
		self::list_ids( self::read( $after ), '', $now );
		$added      = array();
		$off        = array();
		$namespaces = self::style_namespaces();
		$content    = self::content_attributes();
		foreach ( $now as $id => $node ) {
			$id = (string) $id;
			if ( ! in_array( strstr( $node['name'], '/', true ), $namespaces, true ) ) {
				continue;
			}
			if ( ! isset( self::EDITOR_ADDS[ $node['name'] ], $was[ $id ] ) || $was[ $id ]['name'] !== $node['name'] ) {
				continue;
			}
			for ( $at = strrpos( $id, '.' ); false !== $at; $at = strrpos( substr( $id, 0, $at ), '.' ) ) {
				if ( self::is_spectra( $now[ substr( $id, 0, $at ) ]['name'] ) ) {
					continue 2;
				}
			}
			$added[ $id ] = array_diff_key( self::EDITOR_ADDS[ $node['name'] ], (array) json_decode( $was[ $id ]['attrs'], true ), array_flip( self::may_change( $node['name'], $content ) ) );
			$settings     = (array) json_decode( $was[ $id ]['attrs'], true );
			$off[ $id ]   = isset( $settings['isBlockRootParent'] ) && false === $settings['isBlockRootParent'];
		}
		return self::each_block(
			$after,
			function ( $attrs, $id ) use ( $added, $off ) {
				foreach ( isset( $added[ $id ] ) ? $added[ $id ] : array() as $key => $value ) {
					$settings = json_decode( $attrs );
					if ( ! is_object( $settings ) || ! isset( $settings->{$key} ) || $settings->{$key} !== $value ) {
						continue;
					}
					unset( $settings->{$key} );
					$one   = '"' . $key . '"\s*:\s*' . preg_quote( json_encode( $value ), '/' );
					$attrs = get_object_vars( $settings ) ? self::rewritten( $attrs, ',\s*' . $one . '|' . $one . '\s*,\s*', '', $settings ) : '';
				}
				// Saved with its root flag off, which its editor switches on: off again, or the section would be given a page's width.
				$settings = empty( $off[ $id ] ) ? null : json_decode( $attrs );
				if ( is_object( $settings ) && isset( $settings->isBlockRootParent ) && true === $settings->isBlockRootParent ) {
					$settings->isBlockRootParent = false;
					$attrs                       = self::rewritten( $attrs, '"isBlockRootParent"\s*:\s*true', '"isBlockRootParent":false', $settings );
				}
				return $attrs;
			}
		);
	}

	/**
	 * Whether the items of a list of plain items bring in a style the list did not have.
	 *
	 * A client may add, remove and reorder these items, so each block in the list
	 * has to look like a block of its kind that was already in it, or the way
	 * Spectra makes a new one. Giving an item the look of another is let through,
	 * since taking it off and adding a copy of the other comes to the same.
	 *
	 * @param array    $was        List as saved.
	 * @param array    $now        List being saved.
	 * @param string[] $namespaces Namespaces whose style is kept.
	 * @param string[] $content    Settings that may change.
	 * @return bool
	 */
	private static function restyles_items( $was, $now, $namespaces, $content ) {
		$words = array();
		$known = array( $was['name'] => array( self::look_in_list( $was, $content ) ) );
		foreach ( self::inside( $was ) as $node ) {
			$known[ $node['name'] ][] = self::look_in_list( $node, $content );
			$words                    = array_merge( $words, self::text_styles( $node['attrs'], $content ) );
		}
		return self::brings_style( $now, $known, $words, $namespaces, $content );
	}

	/**
	 * Whether anything in a list looks like nothing that was in it, nor like a new block.
	 *
	 * @param array    $list       List being saved, or an item or part of one.
	 * @param array[]  $known      Looks the list had, by block name.
	 * @param string[] $words      Styles its words had.
	 * @param string[] $namespaces Namespaces whose style is kept.
	 * @param string[] $content    Settings that may change.
	 * @param array    $nearest    The list the block sits in, when it is not a list itself.
	 * @return bool
	 */
	private static function brings_style( $list, $known, $words, $namespaces, $content, $nearest = array() ) {
		$nearest = self::is_list( $list['name'] ) ? $list : $nearest;
		foreach ( $list['children'] as $node ) {
			if ( in_array( strstr( $node['name'], '/', true ), $namespaces, true ) ) {
				$look = self::look_in_list( $node, $content );
				$seen = isset( $known[ $node['name'] ] ) && in_array( $look, $known[ $node['name'] ], true );
				if ( ( ! $seen && ! self::looks_new( $node, $look, $nearest ) ) || array_diff( self::text_styles( $node['attrs'], $content ), $words ) ) {
					return true;
				}
			}
			if ( self::brings_style( $node, $known, $words, $namespaces, $content, $nearest ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a text setting has the same words as before, but other words of it styled.
	 *
	 * @param string   $was     Settings as saved.
	 * @param string   $now     Settings being saved.
	 * @param string[] $content Settings that may change.
	 * @return bool
	 */
	private static function recolours_words( $was, $now, $content ) {
		$was = (array) json_decode( $was, true );
		$now = (array) json_decode( $now, true );
		foreach ( array_diff( $content, self::PLAIN_ATTRS ) as $key ) {
			if ( ! isset( $was[ $key ], $now[ $key ] ) || ! is_string( $was[ $key ] ) || ! is_string( $now[ $key ] ) || $was[ $key ] === $now[ $key ] ) {
				continue;
			}
			$before = self::styled_letters( $was[ $key ] );
			$after  = self::styled_letters( $now[ $key ] );
			if ( $before[0] === $after[0] && $before[1] !== $after[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The words of some text, and the styles on each letter of them.
	 *
	 * @param string $html Text with its formatting.
	 * @return array{0: string, 1: string[]}
	 */
	private static function styled_letters( $html ) {
		$words   = '';
		$letters = array();
		$open    = array();
		foreach ( preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE ) as $piece ) {
			$tokens = self::html_tokens( $piece );
			if ( ! $tokens ) {
				$on = implode( ' ', array_filter( array_column( $open, 1 ), 'strlen' ) );
				foreach ( str_split( $piece ) as $letter ) {
					if ( '' !== trim( $letter ) ) {
						$words    .= $letter;
						$letters[] = $on;
					}
				}
				continue;
			}
			$name = $tokens[0]['name'];
			if ( ! $tokens[0]['end'] ) {
				if ( ! in_array( $name, explode( '|', self::VOID_ALL ), true ) ) {
					$style  = self::look_of_words( $tokens[0] );
					$open[] = array( $name, null === $style ? '' : $name . json_encode( $style ) );
				}
				continue;
			}
			for ( $at = count( $open ) - 1; $at >= 0; $at-- ) {
				if ( $open[ $at ][0] === $name ) {
					array_splice( $open, $at, 1 );
					break;
				}
			}
		}
		return array( $words, $letters );
	}

	/**
	 * The styles put on words inside a block's text settings: a colour, a font, a class.
	 *
	 * Spectra keeps its words in a setting, with their formatting. Bold, italics
	 * and links carry no style and are not listed.
	 *
	 * @param string   $attrs   Settings, as written, or ''.
	 * @param string[] $content Settings that may change.
	 * @return string[]
	 */
	private static function text_styles( $attrs, $content ) {
		$out  = array();
		$text = array_intersect_key( (array) json_decode( $attrs, true ), array_flip( array_diff( $content, self::PLAIN_ATTRS ) ) );
		unset( $text['metadata'] );
		foreach ( $text as $value ) {
			if ( ! is_string( $value ) || false === strpos( $value, '<' ) ) {
				continue;
			}
			foreach ( array_merge( self::html_tokens( $value ), self::mended_tokens( $value ) ) as $token ) {
				$style = self::look_of_words( $token );
				if ( ! $token['end'] && null !== $style ) {
					$out[] = $token['name'] . ' ' . json_encode( $style ) . ( isset( $token['text'] ) ? $token['text'] : '' );
				}
			}
		}
		return $out;
	}

	/**
	 * The tags WordPress makes of some markup when it cleans it up to show it.
	 *
	 * A badly written tag (one left unfinished, or with a stray mark in its name)
	 * is nothing much to a browser, but wp_kses() writes it out as a proper one.
	 *
	 * @param string $html Markup.
	 * @return array[] Start tags, as from html_tokens().
	 */
	private static function mended_tokens( $html ) {
		$out  = array();
		$html = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $html );
		preg_match_all( '%<!--.*?(?:-->|$)|</[^a-zA-Z][^>]*>|<![^>]*>|<[^>]*(?:>|$)%', $html, $pieces );
		foreach ( $pieces[0] as $piece ) {
			if ( ! preg_match( '/^<\s*([a-zA-Z0-9-]+)([^>]*)>?$/', $piece, $tag ) ) {
				continue;
			}
			$tokens = self::html_tokens( '<' . $tag[1] . ' ' . $tag[2] . '>' );
			$out[]  = $tokens ? $tokens[0] : array(
				'end'   => false,
				'name'  => strtolower( $tag[1] ),
				// Its quotes do not match up, so what it says of style is taken whole.
				'attrs' => preg_match( '/class|style/i', $tag[2] ) ? array( 'style' => $tag[2] ) : array(),
				'slash' => false,
			);
		}
		return $out;
	}

	/**
	 * What an element written into some words does to how they look or are laid out.
	 *
	 * Bold, italics, links and line breaks do nothing to it. Anything that is not
	 * part of a line of words (a heading, a table, a rule) does by being there.
	 *
	 * @param array $token Start tag from html_tokens().
	 * @return array|null The attributes that count, or null when it does nothing.
	 */
	private static function look_of_words( $token ) {
		$whole = isset( self::words( self::STYLE_TAGS . '|svg|math' )[ $token['name'] ] );
		$style = $whole ? $token['attrs'] : array_intersect_key( $token['attrs'], array( 'class' => 1, 'style' => 1 ) );
		$style = $whole ? $style : array_filter( $style, 'strlen' );
		$style = $style + array_intersect_key( $token['attrs'], array_flip( self::LAYOUT_ATTRS ) );
		ksort( $style );
		$name  = $token['name'];
		$only  = isset( self::words( self::INLINE )[ $name ] ) || ( ! preg_match( '/^[a-z].*-/', $name ) && ! isset( self::words( self::ELEMENTS )[ $name ] ) );
		return $style || $whole || ! $only ? $style : null;
	}

	/**
	 * Every block inside a block, at any depth.
	 *
	 * @param array $node Block from read().
	 * @return array[]
	 */
	private static function inside( $node ) {
		$out = array();
		foreach ( $node['children'] as $child ) {
			$out[] = $child;
			$out   = array_merge( $out, self::inside( $child ) );
		}
		return $out;
	}

	/**
	 * The ids Spectra gave some blocks.
	 *
	 * @param array[] $nodes Blocks from read().
	 * @return string[]
	 */
	private static function own_ids( $nodes ) {
		$out = array();
		foreach ( $nodes as $node ) {
			$settings = (array) json_decode( $node['attrs'], true );
			foreach ( self::FILLED_IN as $key ) {
				if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
					$out[] = $settings[ $key ];
				}
			}
		}
		return $out;
	}

	/**
	 * How a block in a list looks: its style settings and the styles in its markup, but for its own id.
	 *
	 * @param array    $node    Block from read().
	 * @param string[] $content Settings that may change.
	 * @return array
	 */
	private static function look_in_list( $node, $content ) {
		$html = $node['html'];
		foreach ( self::own_ids( array( $node ) ) as $id ) {
			// The older Spectra blocks write their id into their class.
			$html = preg_replace( '/(?<![\w-])uagb-block-' . preg_quote( $id, '/' ) . '(?![\w-])/', 'uagb-block-own', $html );
		}
		$styles = self::styles_of( $node['attrs'], array_merge( self::may_change( $node['name'], $content ), self::FILLED_IN ) );
		// Nothing in a list is straight on the page, so the flag only says what is already so.
		if ( is_array( $styles ) && isset( $styles[ self::ROOT_FLAG ] ) && false === $styles[ self::ROOT_FLAG ] ) {
			unset( $styles[ self::ROOT_FLAG ] );
		}
		return array( $styles, self::looks_of( $html ) );
	}

	/**
	 * Whether a block in a list is as Spectra makes a new one, with no style of its own.
	 *
	 * @param array $node Block from read().
	 * @param array $look From look_in_list().
	 * @param array $list The list it sits in, as saved now. A new icon takes its turn and direction from it.
	 * @return bool
	 */
	private static function looks_new( $node, $look, $list ) {
		if ( $look[1] || ! is_array( $look[0] ) ) {
			return false;
		}
		if ( isset( self::WRAPPER_SETTINGS[ $node['name'] ] ) ) {
			return self::unstyled( $node );
		}
		$may = isset( self::NEW_IN_LIST[ $node['name'] ] ) ? self::NEW_IN_LIST[ $node['name'] ] : array();
		if ( 'spectra/list-child-icon' === $node['name'] ) {
			$settings          = (array) json_decode( $list['attrs'], true );
			$may['flipForRTL'] = array( isset( $settings['flipForRTL'] ) ? $settings['flipForRTL'] : false );
			if ( isset( $settings['rotation'] ) ) {
				$may['rotation'] = array( $settings['rotation'] );
			}
		}
		foreach ( $look[0] as $key => $value ) {
			if ( ! isset( $may[ $key ] ) || ! in_array( $value, $may[ $key ], true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The settings of a block that may change: its content, and what Spectra's editor counts by itself.
	 *
	 * @param string   $name    Block name.
	 * @param string[] $content Settings that may change on any block.
	 * @return string[]
	 */
	private static function may_change( $name, $content ) {
		return isset( self::PLACE_NOTES[ $name ] ) ? array_merge( $content, self::PLACE_NOTES[ $name ] ) : $content;
	}

	/**
	 * The tags in some markup, read the way a browser reads them.
	 *
	 * Comments, and the text of elements that hold only text (a script, a style, a
	 * textarea), are not markup and are passed over. An attribute's value ends where
	 * its quote ends, so text inside one value is never another attribute, and the
	 * first of an attribute written twice is the one that counts. A slash before the
	 * closing bracket is noted, but changes nothing for a browser, which ignores it
	 * on any element that is not void.
	 *
	 * @param string $html Markup.
	 * @return array<int, array{end: bool, name: string, attrs: array<string,string>, slash: bool}>
	 */
	private static function html_tokens( $html ) {
		$out   = array();
		$at    = 0;
		$len   = strlen( $html );
		$space = "[ \t\n\f\r]";
		$raw   = array( 'script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'plaintext' );

		while ( $at < $len ) {
			$lt = strpos( $html, '<', $at );
			if ( false === $lt ) {
				break;
			}
			$next = isset( $html[ $lt + 1 ] ) ? $html[ $lt + 1 ] : '';

			if ( '!' === $next && '--' === substr( $html, $lt + 2, 2 ) ) {
				if ( '>' === substr( $html, $lt + 4, 1 ) ) {
					$at = $lt + 5;
				} elseif ( '->' === substr( $html, $lt + 4, 2 ) ) {
					$at = $lt + 6;
				} else {
					preg_match( '/--!?>/', $html, $end, PREG_OFFSET_CAPTURE, $lt + 4 );
					$at = $end ? $end[0][1] + strlen( $end[0][0] ) : $len;
				}
				continue;
			}
			if ( '!' === $next || '?' === $next || ( '/' === $next && ! preg_match( '/\G<\/[a-zA-Z]/', $html, $none, 0, $lt ) ) ) {
				// Not a tag: a browser reads these as a comment up to the next bracket, or nothing at all for "</>".
				$close = strpos( $html, '>', $lt + 2 );
				$at    = false === $close ? $len : $close + 1;
				continue;
			}
			if ( ! preg_match( '/\G<(\/?)([a-zA-Z][^ \t\n\f\r\/>]*)/', $html, $m, 0, $lt ) ) {
				$at = $lt + 1;
				continue;
			}

			$pos   = $lt + strlen( $m[0] );
			$attrs = array();
			$slash = false;
			$done  = false;
			while ( $pos < $len ) {
				preg_match( '/\G(?:' . $space . '|\/)*/', $html, $skip, 0, $pos );
				$pos  += strlen( $skip[0] );
				$slash = false !== strpos( $skip[0], '/' );
				if ( $pos >= $len ) {
					break;
				}
				if ( '>' === $html[ $pos ] ) {
					$pos++;
					$done = true;
					break;
				}
				preg_match( '/\G[^ \t\n\f\r\/>][^ \t\n\f\r\/>=]*/', $html, $name, 0, $pos );
				$pos  += strlen( $name[0] );
				$slash = false;
				$value = '';
				preg_match( '/\G' . $space . '*/', $html, $skip, 0, $pos );
				if ( '=' === substr( $html, $pos + strlen( $skip[0] ), 1 ) ) {
					$pos += strlen( $skip[0] ) + 1;
					preg_match( '/\G' . $space . '*/', $html, $skip, 0, $pos );
					$pos  += strlen( $skip[0] );
					$quote = isset( $html[ $pos ] ) ? $html[ $pos ] : '';
					if ( '"' === $quote || "'" === $quote ) {
						$close = strpos( $html, $quote, $pos + 1 );
						if ( false === $close ) {
							$pos = $len;
							break;
						}
						$value = substr( $html, $pos + 1, $close - $pos - 1 );
						$pos   = $close + 1;
					} else {
						preg_match( '/\G[^ \t\n\f\r>]*/', $html, $bare, 0, $pos );
						$value = $bare[0];
						$pos  += strlen( $bare[0] );
					}
				}
				$key = strtolower( $name[0] );
				if ( ! isset( $attrs[ $key ] ) ) {
					$attrs[ $key ] = $value;
				}
			}
			$at = $pos;
			if ( ! $done ) {
				// A tag the markup ends inside is dropped by a browser.
				break;
			}

			$tag = strtolower( $m[2] );
			if ( '' === $m[1] ) {
				$out[] = array(
					'end'   => false,
					'name'  => $tag,
					'attrs' => $attrs,
					'slash' => $slash,
				);
				if ( in_array( $tag, $raw, true ) ) {
					// What follows is text, up to this element's end tag. It is kept, for a style or script whose text is the style.
					$from = $at;
					if ( 'plaintext' !== $tag && preg_match( '/<\/' . preg_quote( $tag, '/' ) . '(?=[ \t\n\f\r\/>])/i', $html, $end, PREG_OFFSET_CAPTURE, $at ) ) {
						$at = $end[0][1];
					} else {
						$at = $len;
					}
					$out[ count( $out ) - 1 ]['text'] = substr( $html, $from, $at - $from );
				}
			} else {
				$out[] = array(
					'end'   => true,
					'name'  => $tag,
					'attrs' => array(),
					'slash' => false,
				);
			}
		}
		return $out;
	}

	/**
	 * Whether a browser would build these tags into exactly the elements they are written as.
	 *
	 * Every end tag has to close the element opened last, and every element has to
	 * be closed. A tag a browser would close something for by itself (a paragraph
	 * before a block, a list item before the next, a link inside a link), move out of
	 * a table or a select, or take for the page's own (a body tag) makes the markup
	 * untidy. The block editor always writes tidy markup.
	 *
	 * @param array $tokens From html_tokens().
	 * @return bool
	 */
	private static function tidy( $tokens ) {
		$void  = self::words( self::VOID_ALL );
		$stack = array();
		foreach ( $tokens as $token ) {
			$name = $token['name'];
			if ( $token['end'] ) {
				if ( ! $stack || end( $stack ) !== $name ) {
					return false;
				}
				array_pop( $stack );
				continue;
			}
			$top = $stack ? end( $stack ) : '';
			if ( isset( self::words( self::IGNORED_START . '|image|isindex|plaintext|template|select' )[ $name ] ) ) {
				return false;
			}
			// A start tag that closes a paragraph still open.
			if ( in_array( 'p', $stack, true ) && isset( self::words( self::CLOSES_P . '|li|dd|dt' )[ $name ] ) ) {
				return false;
			}
			// A list item still open in the same list, or a definition in the same dl.
			$same = array(
				'li' => array( 'li', 'ul|ol|menu' ),
				'dd' => array( 'dd|dt', 'dl' ),
				'dt' => array( 'dd|dt', 'dl' ),
			);
			if ( isset( $same[ $name ] ) ) {
				for ( $i = count( $stack ) - 1; $i >= 0 && ! isset( self::words( $same[ $name ][1] )[ $stack[ $i ] ] ); $i-- ) {
					if ( isset( self::words( $same[ $name ][0] )[ $stack[ $i ] ] ) ) {
						return false;
					}
				}
			}
			// A heading straight inside a heading, an option inside an option, ruby text inside ruby text.
			$closes = array(
				'h1|h2|h3|h4|h5|h6' => 'h1|h2|h3|h4|h5|h6',
				'option|optgroup'   => 'option',
				'rb|rp|rt|rtc'      => 'rb|rp|rt|rtc',
			);
			foreach ( $closes as $starts => $open ) {
				if ( isset( self::words( $starts )[ $name ] ) && isset( self::words( $open )[ $top ] ) ) {
					return false;
				}
			}
			if ( isset( self::words( 'a|button|form|nobr' )[ $name ] ) && in_array( $name, $stack, true ) ) {
				return false;
			}
			// Inside a table only its own parts may start, and its parts only inside a table: anything else a browser moves.
			$parts = array(
				'table'    => 'caption|colgroup|col|tbody|thead|tfoot|tr|td|th|script|style',
				'tbody'    => 'tr|td|th|script|style',
				'thead'    => 'tr|td|th|script|style',
				'tfoot'    => 'tr|td|th|script|style',
				'tr'       => 'td|th|script|style',
				'colgroup' => 'col',
			);
			if ( isset( $parts[ $top ] ) && ! isset( self::words( $parts[ $top ] )[ $name ] ) ) {
				return false;
			}
			if ( isset( self::words( self::TABLE_PARTS )[ $name ] ) && ! ( isset( $parts[ $top ] ) && isset( self::words( $parts[ $top ] )[ $name ] ) ) ) {
				return false;
			}
			if ( ! isset( $void[ $name ] ) ) {
				$stack[] = $name;
			}
		}
		return ! $stack;
	}

	/**
	 * The classes and inline style of each element written in a block's own markup, in the order they come.
	 *
	 * An element is listed with the block-level tags, and the styled inline ones, it sits inside and its place
	 * among the elements of its kind beside it, so a style moved to another element,
	 * even of the same tag, is a change. Links, bold text and other inline tags have
	 * no place of their own unless they carry a class or style, so words, links and
	 * images can change freely round a styled word. Elements with neither class nor
	 * style are left out. A slash written on an element that is not void is listed,
	 * since it can make the markup after it part of that element in a reader that
	 * counts it. Only formatting that cannot change the result is ignored: the order
	 * of classes, spaces around the colons and semicolons of a style, and the class
	 * WordPress and Spectra give an image for the file it shows.
	 *
	 * @param string[] $pieces Pieces of markup from read(), the block's own, around its children.
	 * @return string[]
	 */
	private static function looks_of( $pieces ) {
		$html = implode( '', $pieces );

		// A browser reads an SVG by other rules (comments, CDATA, text elements all differ). Each one is set aside
		// where a browser ends it, and kept exactly as written: an icon is part of the design. Our mark for where
		// one stood gets a dash added wherever the page writes it itself, so the page cannot pass for one.
		$svgs   = array();
		$deep   = false;
		$masked = self::set_aside_svgs( str_ireplace( 'bwplsv', 'bwplsv-', $html ), $svgs, $deep );
		if ( $deep || preg_match( '/<(?:svg|math)(?![a-z0-9])/i', $masked ) ) {
			// Too deep to follow, an SVG that never ends, or MathML: the markup has to stay exactly as it was.
			return array( 'unreadable', trim( $html ) );
		}
		$tokens = self::html_tokens( $masked );
		if ( ! self::tidy( $tokens ) ) {
			// Tags a browser would close, move or rebuild by itself: every tag has to stay as it was, and only words may change.
			$out = array( 'untidy' );
			foreach ( $tokens as $token ) {
				$attrs = $token['attrs'];
				ksort( $attrs );
				$out[] = ( $token['end'] ? '</' : '<' ) . $token['name'] . ( $attrs ? ' ' . json_encode( $attrs ) : '' ) . ( $token['slash'] ? '/' : '' )
					. ( 'bwplsvg' === $token['name'] && $svgs ? ' ' . array_shift( $svgs ) : '' )
					. ( isset( $token['text'] ) ? ' ' . $token['text'] : '' );
			}
			return $out;
		}

		$out    = array();
		$void   = explode( '|', self::VOID_ALL );
		$inline = explode( '|', self::INLINE );
		$stack  = array(
			array(
				'tag'   => '',
				'block' => true,
				'shows' => true,
				'seen'  => array(),
			),
		);

		foreach ( $tokens as $token ) {
			$name = $token['name'];

			if ( $token['end'] ) {
				// The markup is tidy, so an end tag closes the element open last.
				array_pop( $stack );
				continue;
			}

			$is_block = ! in_array( $name, $inline, true ) && 'bwplsvg' !== $name;
			// An icon, a style or script element, a stylesheet and a font are style however they are written.
			$whole = '';
			if ( 'bwplsvg' === $name ) {
				$whole = (string) array_shift( $svgs );
			} elseif ( isset( self::words( self::STYLE_TAGS )[ $name ] ) ) {
				$attrs = $token['attrs'];
				ksort( $attrs );
				$whole = json_encode( $attrs ) . ( isset( $token['text'] ) ? $token['text'] : '' );
			}
			$class    = '';
			$style    = '';
			if ( isset( $token['attrs']['class'] ) ) {
				$classes = preg_split( '/\s+/', trim( $token['attrs']['class'] ), -1, PREG_SPLIT_NO_EMPTY );
				$classes = array_filter(
					$classes,
					function ( $one ) {
						return ! preg_match( '/^(?:wp-image|uag-image)-\d+$/', $one );
					}
				);
				sort( $classes );
				$class = implode( ' ', $classes );
			}
			if ( isset( $token['attrs']['style'] ) ) {
				$style = rtrim( trim( preg_replace( '/\s*([:;])\s*/', '$1', preg_replace( '/\s+/', ' ', $token['attrs']['style'] ) ) ), ';' );
			}
			if ( '' !== $whole ) {
				$style .= '|' . $whole;
			}
			$styled = '' !== $class || '' !== $style;
			$shows  = $is_block || $styled;

			// The nearest block-level element it sits in keeps the count.
			$home = count( $stack ) - 1;
			while ( ! $stack[ $home ]['block'] ) {
				$home--;
			}
			$key = $is_block ? $name : 'inline ' . $name;
			if ( $is_block || $styled ) {
				$place = isset( $stack[ $home ]['seen'][ $key ] ) ? $stack[ $home ]['seen'][ $key ] : 0;

				$stack[ $home ]['seen'][ $key ] = $place + 1;
			}

			if ( $styled ) {
				$path = array();
				foreach ( $stack as $frame ) {
					if ( $frame['shows'] && '' !== $frame['tag'] ) {
						$path[] = $frame['tag'];
					}
				}
				$path[] = $name;
				$mark   = ! in_array( $name, $void, true ) && $token['slash'] ? '/' : '';
				$out[]  = implode( '>', $path ) . '#' . $place . $mark . '|' . $class . '|' . $style;
			}

			if ( ! in_array( $name, $void, true ) ) {
				$stack[] = array(
					// Which of the elements of its kind it is, so a style moved to the same place in another shows.
					'tag'   => $is_block ? $name . '#' . $place : $name,
					'block' => $is_block,
					'shows' => $shows,
					'seen'  => array(),
				);
			}
		}
		return $out;
	}

	/**
	 * A block's settings without the ones that may change, in one order.
	 *
	 * Settings that cannot be read stand for themselves: they have to be the same text.
	 *
	 * @param string   $attrs   Settings, as written, or ''.
	 * @param string[] $content Settings that may change.
	 * @return array|string
	 */
	private static function styles_of( $attrs, $content ) {
		if ( '' === trim( $attrs ) ) {
			return array();
		}
		$settings = json_decode( $attrs, true );
		if ( ! is_array( $settings ) ) {
			return trim( $attrs );
		}
		return self::sorted( array_diff_key( $settings, array_flip( $content ) ) );
	}

	/**
	 * Whether the sections, or the elements outside them, are not the same ones.
	 *
	 * @param array $was Page as saved.
	 * @param array $now Page being saved.
	 * @return bool
	 */
	private static function relays( $was, $now ) {
		if ( ! $was['children'] ) {
			return false;
		}
		if ( self::outline( $now ) !== self::outline( $was ) ) {
			return true;
		}
		foreach ( $now['html'] as $i => $html ) {
			$old      = $was['html'][ $i ];
			$elements = self::elements( $html, true );
			$before   = self::elements( $old, true );
			$plain    = self::elements( $old, false );
			// As it is saved, or as the block editor redraws it by opening the page.
			if ( false !== $elements && ( $before === $elements || $plain === $elements ) ) {
				continue;
			}
			// Words typed beside a break standing alone inside an SVG make it part of the words, but it is still there.
			// Read with every break inside an SVG counted, the layout is then the same.
			$every = self::elements( $html, true, true );
			if ( false !== $every && self::elements( $old, true, true ) === $every ) {
				continue;
			}
			// Markup that could not be read says nothing about its elements, so it has to be the same text.
			if ( ( false === $elements || false === $before || false === $plain ) && trim( $old ) === trim( $html ) ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * Markup with line breaks inside words taken as words, so they cannot end a
	 * paragraph, and breaks standing alone taken as elements.
	 *
	 * @param string $html Markup from outside the sections.
	 * @return string|null Null when it could not be worked on.
	 */
	private static function as_words( $html ) {
		// A tag runs to its closing bracket, so a "<br" written inside a quoted attribute is not a line break.
		// Read the way the tag reader reads, so what is written inside a textarea (or a comment) is text and left alone.
		$safe  = '';
		$taken = 0;
		$pos   = 0;
		$state = self::fresh_state( $html );
		while ( true ) {
			$token = self::next_token( $html, $pos, self::is_foreign( $state ) );
			if ( null === $token ) {
				break;
			}
			$pos = $token['next'];
			self::track( $state, $token );
			if ( 'tag' !== $token['kind'] || null === $token['name'] ) {
				continue;
			}
			$tag = substr( $html, $token['start'], $token['end'] - $token['start'] );
			if ( false === strpos( $tag, '"' ) && false === strpos( $tag, "'" ) ) {
				continue;
			}
			$tag = preg_replace_callback(
				'#"[^"]*+"|\'[^\']*+\'#',
				function ( $quoted ) {
					return strtr( $quoted[0], array( '<' => '&lt;', '>' => '&gt;' ) );
				},
				$tag
			);
			if ( null === $tag ) {
				return null;
			}
			$safe .= substr( $html, $taken, $token['start'] - $taken ) . $tag;
			$taken = $token['end'];
		}
		$html = $safe . substr( $html, $taken );
		$edge = '<(?!/?(?:' . self::INLINE . ')\b)[^>]*>';
		$html = preg_replace_callback(
			'#(^|' . $edge . ')((?:\s*<br\b[^>]*>)+)(?=\s*(?:$|' . $edge . '))#i',
			function ( $m ) {
				return $m[1] . str_repeat( '<hr class="bwplbr">', preg_match_all( '#<br#i', $m[2] ) );
			},
			$html
		);
		return null === $html ? null : preg_replace( '#<br\b[^>]*>#i', ' . ', $html );
	}

	/**
	 * The elements outside the sections in one piece of markup.
	 *
	 * Large inline SVGs are set aside first, before anything else reads the
	 * markup, so what is written inside one (a description, an unfinished tag
	 * example, a comment) can neither be mistaken for markup nor damaged by the
	 * tidying of the words round it.
	 *
	 * @param string $html  Markup from outside the sections.
	 * @param bool   $words Whether line breaks are read as the editor does, inside words.
	 * @param bool   $every Whether every line break inside an SVG counts as an element, not only those standing alone.
	 * @return string[]|false The elements, or false when the markup could not be read.
	 */
	private static function elements( $html, $words, $every = false ) {
		// The marks put on a break standing alone, and where an SVG stood, are ours: the same words written in the page
		// are not them. Each one the page has gets a dash after it, so no two different names come to read the same.
		$html   = str_ireplace( array( 'bwplbr', 'bwplsv' ), array( 'bwplbr-', 'bwplsv-' ), $html );
		$svgs   = array();
		$deep   = false;
		$masked = self::without_raw_text( self::set_aside_svgs( $html, $svgs, $deep ) );
		if ( $deep ) {
			// Too many elements open to follow what an SVG sits in, so what it closes cannot be known.
			return false;
		}
		return self::structure( $words ? self::as_words( $masked ) : $masked, $svgs, $every );
	}

	/**
	 * The elements in some markup, in order.
	 *
	 * Links and formatting inside words are left out, as they are part of the
	 * words. Paragraph tags are put round plain words first, as the block editor
	 * does itself just by opening the page.
	 *
	 * @param string|null $html Markup from outside the sections with its SVGs set aside, or null when it could not be cleaned up.
	 * @param string[]    $svgs  The SVGs that were set aside, in order.
	 * @param bool        $every Whether every line break inside an SVG counts as an element.
	 * @return string[]|false The elements, or false when the markup could not be read.
	 */
	private static function structure( $html, $svgs = array(), $every = false ) {
		if ( null === $html ) {
			return false;
		}
		$bare = preg_replace( '/<!--.*?-->/s', '', $html );
		if ( null === $bare ) {
			return false;
		}
		if ( '' === trim( $bare ) ) {
			return array();
		}
		// A large inline SVG is more than WordPress can work on, and it hands back nothing, which must not read as no
		// elements. The words round it are tidied as they are anywhere else, and its own tags are put back where it stood.
		$html = strtolower( wpautop( $bare ) );
		if ( '' === trim( $html ) ) {
			return false;
		}
		$names = self::tag_names( $html );
		if ( false === $names ) {
			return false;
		}
		$out  = array();
		$next = 0;
		foreach ( $names as $name ) {
			if ( '<bwplsvg' === $name && isset( $svgs[ $next ] ) ) {
				$inside = self::svg_tag_names( $svgs[ $next ], $every );
				++$next;
				if ( false === $inside ) {
					return false;
				}
				$out[] = $inside;
				continue;
			}
			$out[] = $name;
		}
		return array_values( preg_grep( '#^</?(?:' . self::INLINE . ')$#', $out, PREG_GREP_INVERT ) );
	}

	/**
	 * Markup with each inline SVG taken out and a marker left in its place.
	 *
	 * Found by position, not by a pattern, so a very large SVG cannot run PHP's
	 * regex engine out of steps. Comments, CDATA, processing instructions and
	 * whole tags are passed over as they come, so an SVG tag written inside one
	 * of them is not an SVG. One that never closes is left as it is.
	 *
	 * @param string   $html Markup from outside the sections.
	 * @param string[] $svgs Filled with each SVG taken out, in order.
	 * @param bool     $deep Set when the markup is too deep to follow.
	 * @return string
	 */
	private static function set_aside_svgs( $html, &$svgs, &$deep ) {
		$out   = '';
		$taken = 0;
		$pos   = 0;
		$start = 0;
		$stack = self::fresh_state( $html );
		while ( true ) {
			$token = self::next_token( $html, $pos, self::is_foreign( $stack ) );
			if ( ! is_array( $token ) ) {
				break;
			}
			$pos    = $token['next'];
			$before = $stack['svg'];
			// A tag that starts HTML again ends the SVG it was in, and is not part of it.
			$left = self::track( $stack, $token );
			if ( 0 === $before && $stack['svg'] > 0 ) {
				$start = $token['start'];
			} elseif ( $before > 0 && 0 === $stack['svg'] ) {
				$end    = $left ? $token['start'] : $token['end'];
				$svgs[] = substr( $html, $start, $end - $start );
				$out   .= substr( $html, $taken, $start - $taken ) . '<bwplsvg/>';
				$taken  = $end;
			}
		}
		$deep = $stack['bad'];
		return $out . substr( $html, $taken );
	}

	/**
	 * Markup with what is written inside a textarea, script, style and the like taken out.
	 *
	 * It is text, not markup, so nothing that reads the markup after this (the comment
	 * and line break clean-up, WordPress's own tidying) can take part of it for a tag
	 * and cut away the real closing tag.
	 *
	 * @param string $html Markup from outside the sections, with its SVGs set aside.
	 * @return string
	 */
	private static function without_raw_text( $html ) {
		$out   = '';
		$taken = 0;
		$pos   = 0;
		$state = self::fresh_state( $html );
		while ( true ) {
			$token = self::next_token( $html, $pos, self::is_foreign( $state ) );
			if ( null === $token ) {
				break;
			}
			$pos = $token['next'];
			self::track( $state, $token );
			if ( 'tag' === $token['kind'] && null !== $token['name'] && $token['next'] > $token['end'] ) {
				$out  .= substr( $html, $taken, $token['end'] - $taken );
				$taken = $token['next'];
			}
		}
		return $taken ? $out . substr( $html, $taken ) : $html;
	}

	/**
	 * A fresh record of what is being read, for track().
	 *
	 * Markup with no SVG or MathML in it has nothing to track: what is open in HTML only matters
	 * to an SVG or MathML that is open too. Such markup is passed over, which keeps ordinary pages quick.
	 *
	 * @param string $markup The markup that is going to be read.
	 * @return array
	 */
	private static function fresh_state( $markup ) {
		// The page itself is the first place that holds HTML: what is open in it can close an SVG that was left open.
		$page = self::new_place( '' );
		return array(
			'open'   => array( $page ),
			'names'  => array( '' => array( 0 ) ),
			'svg'    => 0,
			'busy'   => array(),
			'places' => array( 0 ),
			'bad'    => false,
			'idle'   => false === stripos( $markup, '<svg' ) && false === stripos( $markup, '<math' ),
		);
	}

	/**
	 * A place that holds HTML (an SVG's foreignObject, desc and title, or one of MathML's text elements).
	 *
	 * It keeps the HTML elements open inside it, as a browser's own list of open elements does ('s': name and
	 * number, innermost last), how many of each name ('c'), which of them are still open ('live'), and the
	 * formatting elements a browser would bring back with the next words ('f', false for a marker).
	 *
	 * @param string $name The element's name.
	 * @return array
	 */
	private static function new_place( $name ) {
		return array(
			'name' => $name,
			'kind' => 'html',
			's'    => array(),
			'c'    => array(),
			'f'    => array(),
			'live' => array(),
			'id'   => 0,
			'form' => false,
			'over' => false,
		);
	}

	/**
	 * A list of names written with bars as a set to look names up in.
	 *
	 * @param string $list Names with a bar between them.
	 * @return array The names as keys.
	 */
	private static function words( $list ) {
		static $sets = array();
		if ( ! isset( $sets[ $list ] ) ) {
			$sets[ $list ] = array_flip( explode( '|', $list ) );
		}
		return $sets[ $list ];
	}

	/**
	 * Keeps track of which kind of markup is being read, as a browser does: inside an
	 * SVG or MathML the rules for those apply, and HTML starts again inside the
	 * places that hold HTML (an SVG's foreignObject, desc and title, and MathML's text).
	 *
	 * Only the SVG, MathML and those places are kept, so a long run of other tags costs
	 * nothing and a deeply nested SVG is not walked again for each tag. What is open
	 * inside a place that holds HTML follows a browser's rules (see html_start() and html_end()).
	 *
	 * @param array $state From fresh_state().
	 * @param array $token A token from next_token().
	 * @return bool Whether the tag started HTML again, so it ended the SVG or MathML it was in and is not part of it.
	 */
	private static function track( &$state, $token ) {
		if ( $state['idle'] ) {
			return false;
		}
		$count = count( $state['open'] );
		if ( $token['chars'] && $count && 'html' === $state['open'][ $count - 1 ]['kind'] && $state['open'][ $count - 1 ]['f'] ) {
			// Words (even a space) bring back the formatting a browser left open, so what follows is not straight inside the place.
			self::words_in( $state['open'][ $count - 1 ], $token['chars'] );
			self::sync( $state, $count - 1 );
		}
		if ( null === $token['name'] ) {
			return false;
		}
		return $token['close'] ? self::track_end( $state, $token['name'] ) : self::track_start( $state, $token );
	}

	/**
	 * Reads a start tag for track().
	 *
	 * @param array $state From fresh_state().
	 * @param array $token A token from next_token().
	 * @return bool Whether it started HTML again, ending the SVG or MathML it was in.
	 */
	private static function track_start( &$state, $token ) {
		$name = $token['name'];
		$left = false;
		$last = count( $state['open'] ) - 1;
		if ( $last >= 0 && 'html' !== $state['open'][ $last ]['kind'] && $token['breaks'] ) {
			// Like a browser, HTML written inside an SVG or MathML ends it, up to the nearest place that holds HTML.
			self::pop_foreign( $state );
			$last = count( $state['open'] ) - 1;
			$left = true;
		}
		$kind = $last >= 0 ? $state['open'][ $last ]['kind'] : 'none';
		$root = 'svg' === $name || 'math' === $name;
		// MathML's annotation-xml holds HTML when its encoding says so; otherwise it is a MathML element that only lets an svg tag start a real SVG.
		$note = 'math' === $kind && 'annotation-xml' === $name;
		$text = ( 'svg' === $kind && in_array( $name, array( 'foreignobject', 'desc', 'title' ), true ) )
			|| ( 'math' === $kind && in_array( $name, array( 'mi', 'mo', 'mn', 'ms', 'mtext' ), true ) )
			|| ( $note && ! empty( $token['html_enc'] ) );
		if ( $root && 'html' === $kind ) {
			self::reconstruct( $state['open'][ $last ] );
			self::sync( $state, $last );
		}
		if ( $root || $text || $note ) {
			if ( ! $token['self'] ) {
				// Inside an SVG or MathML an svg or math tag is one more element of theirs, not the start of the other
				// (an svg tag straight inside MathML's annotation-xml is the exception: it is a real SVG).
				$ns = $name;
				if ( 'svg' === $kind || 'math' === $kind ) {
					$ns = 'svg' === $name && 'annotation-xml' === $state['open'][ $last ]['name'] ? 'svg' : $kind;
				}
				self::push_entry( $state, $name, $root ? $ns : ( $text ? 'html' : 'math' ) );
			}
			return $left;
		}
		if ( 'html' === $kind && ( 'mglyph' === $name || 'malignmark' === $name ) && ! $state['open'][ $last ]['s'] && isset( self::words( 'mi|mo|mn|ms|mtext' )[ $state['open'][ $last ]['name'] ] ) ) {
			// Straight inside MathML's text elements these two stay MathML, unlike every other tag there.
			if ( ! $token['self'] ) {
				self::push_entry( $state, $name, 'math' );
			}
			return $left;
		}
		if ( 'math' === $kind ) {
			// Every MathML element is kept, so what is current is known (an svg tag only starts a real SVG straight inside annotation-xml).
			if ( ! $token['self'] ) {
				self::push_entry( $state, $name, 'math' );
			}
			return $left;
		}
		if ( 'html' === $kind && ! self::table_outside( $state, $last, $name ) ) {
			self::html_start( $state['open'][ $last ], $name );
			self::sync( $state, $last );
		}
		return $left;
	}

	/**
	 * A table part's start tag written in a place that holds HTML which is itself inside a table (a cell, a row):
	 * a browser reads it by the table's rules, so it closes the cell or row, and the place with it.
	 *
	 * @param array  $state From fresh_state().
	 * @param int    $last  Where the innermost place is.
	 * @param string $name  The tag's name.
	 * @return bool Whether it was read in a place further out.
	 */
	private static function table_outside( &$state, $last, $name ) {
		if ( ! isset( self::words( self::TABLE_PARTS . '|table' )[ $name ] ) || '' !== self::table_mode( $state['open'][ $last ] ) ) {
			return false;
		}
		for ( $k = count( $state['places'] ) - 2; $k >= 0 && $k >= count( $state['places'] ) - 2 - self::OUTSIDE; $k-- ) {
			$at   = $state['places'][ $k ];
			$mode = self::table_mode( $state['open'][ $at ] );
			if ( '' === $mode ) {
				continue;
			}
			if ( 'table' === $name ) {
				// A table in a cell is a table in the cell. Anywhere else in a table it closes the table first.
				if ( 'cell' === $mode ) {
					return false;
				}
				$table = self::el_near( $state['open'][ $at ], 'table' );
				if ( $table < 0 ) {
					return false;
				}
				self::pop_to( $state, $at + 1 );
				self::el_pop_to( $state['open'][ $at ], $table );
				if ( 'caption' === $mode ) {
					self::clear_formatting( $state['open'][ $at ] );
				}
				self::html_start( $state['open'][ $at ], 'table' );
				self::sync( $state, $at );
				return true;
			}
			$copy   = $state['open'][ $at ];
			$before = $copy['s'];
			self::table_start( $copy, $name );
			if ( $copy['s'] !== $before ) {
				self::pop_to( $state, $at + 1 );
				$state['open'][ $at ] = $copy;
				self::sync( $state, $at );
			}
			return true;
		}
		return false;
	}

	/**
	 * Reads an end tag for track(), as a browser does: in an SVG or MathML it closes the element it names,
	 * and in HTML it follows the HTML rules, so the SVG or MathML round it stays open until its own end.
	 *
	 * @param array  $state From fresh_state().
	 * @param string $name  The tag's name.
	 * @return bool Whether it is an HTML tag that ended the SVG or MathML it was in, so it is not part of it.
	 */
	private static function track_end( &$state, $name ) {
		$last = count( $state['open'] ) - 1;
		if ( 'br' === $name || 'p' === $name ) {
			// These two end tags are HTML wherever they are: they end the SVG or MathML they are in, as a start tag of HTML does.
			$left = false;
			if ( $last >= 0 && 'html' !== $state['open'][ $last ]['kind'] ) {
				self::pop_foreign( $state );
				$last = count( $state['open'] ) - 1;
				$left = true;
			}
			if ( $last >= 0 ) {
				self::html_end( $state['open'][ $last ], $name );
				self::sync( $state, $last );
			}
			return $left;
		}
		if ( isset( self::words( self::TABLE_ENDS )[ $name ] ) ) {
			return self::table_end( $state, $name );
		}
		$busy  = $state['busy'] ? $state['busy'][ count( $state['busy'] ) - 1 ] : -1;
		$match = empty( $state['names'][ $name ] ) ? -1 : $state['names'][ $name ][ count( $state['names'][ $name ] ) - 1 ];
		if ( $match > $busy ) {
			// An SVG or MathML element of that name is open, with nothing HTML open above it.
			self::pop_to( $state, $match );
			return false;
		}
		if ( $busy < 0 || $state['places'][ count( $state['places'] ) - 1 ] !== $busy ) {
			// Nothing HTML is open that it could close, or another place that holds HTML stands in the way.
			return false;
		}
		$closed = self::html_end( $state['open'][ $busy ], $name );
		self::sync( $state, $busy );
		if ( $closed ) {
			// An SVG or MathML element opened inside the HTML is closed with it, and the tag is the page's, not the SVG's.
			self::pop_to( $state, $busy + 1 );
		}
		return $closed;
	}

	/**
	 * A table part's end tag: it closes that part (and what is open in it) wherever it is open, even outside
	 * the place it is written in, as a browser's table rules do not stop at an SVG's or MathML's HTML places.
	 *
	 * @param array  $state From fresh_state().
	 * @param string $name  The tag's name.
	 * @return bool Whether it closed something.
	 */
	private static function table_end( &$state, $name ) {
		for ( $k = count( $state['places'] ) - 1; $k >= 0 && $k >= count( $state['places'] ) - 1 - self::OUTSIDE; $k-- ) {
			$at = $state['places'][ $k ];
			for ( $i = count( $state['open'][ $at ]['s'] ) - 1; $i >= 0; $i-- ) {
				$here = $state['open'][ $at ]['s'][ $i ][0];
				if ( $here === $name ) {
					self::pop_to( $state, $at + 1 );
					self::el_pop_to( $state['open'][ $at ], $i );
					if ( 'td' === $name || 'th' === $name || 'caption' === $name ) {
						self::clear_formatting( $state['open'][ $at ] );
					}
					self::sync( $state, $at );
					return true;
				}
				if ( isset( self::words( self::SCOPE_TABLE )[ $here ] ) ) {
					return false;
				}
			}
		}
		return false;
	}

	/**
	 * Opens an SVG, MathML or a place that holds HTML.
	 *
	 * @param array  $state From fresh_state().
	 * @param string $name  Its name.
	 * @param string $kind  'svg', 'math', or 'html' for a place that holds HTML.
	 * @return void
	 */
	private static function push_entry( &$state, $name, $kind ) {
		$index = count( $state['open'] );
		if ( 'html' === $kind ) {
			$entry             = self::new_place( $name );
			$state['places'][] = $index;
		} else {
			$entry = array(
				'name' => $name,
				'kind' => $kind,
			);
		}
		$state['open'][]           = $entry;
		$state['names'][ $name ][] = $index;
		if ( 'svg' === $kind ) {
			++$state['svg'];
		}
	}

	/**
	 * Closes the open elements from one place in the list to the end.
	 *
	 * @param array $state From fresh_state().
	 * @param int   $from  Where to start.
	 * @return void
	 */
	private static function pop_to( &$state, $from ) {
		for ( $at = count( $state['open'] ) - 1; $at >= $from; $at-- ) {
			$gone = array_pop( $state['open'] );
			array_pop( $state['names'][ $gone['name'] ] );
			if ( 'svg' === $gone['kind'] ) {
				--$state['svg'];
			}
			if ( 'html' === $gone['kind'] ) {
				array_pop( $state['places'] );
				if ( $state['busy'] && $state['busy'][ count( $state['busy'] ) - 1 ] === $at ) {
					array_pop( $state['busy'] );
				}
			}
		}
	}

	/**
	 * Closes the SVG and MathML elements open above the nearest place that holds HTML (or all of them).
	 *
	 * @param array $state From fresh_state().
	 * @return void
	 */
	private static function pop_foreign( &$state ) {
		self::pop_to( $state, $state['places'] ? $state['places'][ count( $state['places'] ) - 1 ] + 1 : 0 );
	}

	/**
	 * Notes whether a place that holds HTML has HTML open in it (and whether it is too deep to follow).
	 *
	 * @param array $state From fresh_state().
	 * @param int   $at    Where the place is in the open elements.
	 * @return void
	 */
	private static function sync( &$state, $at ) {
		$busy = count( $state['busy'] );
		$last = $busy ? $state['busy'][ $busy - 1 ] : -1;
		if ( $state['open'][ $at ]['s'] && $last !== $at ) {
			$state['busy'][] = $at;
		} elseif ( ! $state['open'][ $at ]['s'] && $last === $at ) {
			array_pop( $state['busy'] );
		}
		if ( $state['open'][ $at ]['over'] ) {
			$state['bad'] = true;
		}
	}

	/**
	 * How the next token is to be read.
	 *
	 * Inside an SVG or MathML it is read by their rules (true). Inside a place that holds
	 * HTML it is read by HTML rules (false), except that CDATA still counts straight
	 * inside the place, where the element round it is the SVG's or MathML's ("mixed"; "pending" when
	 * words before the token would bring formatting back, and then it is not).
	 *
	 * @param array $state From fresh_state().
	 * @return bool|string
	 */
	private static function is_foreign( $state ) {
		$top = $state['open'][ count( $state['open'] ) - 1 ];
		if ( 'html' !== $top['kind'] ) {
			return true;
		}
		if ( '' === $top['name'] ) {
			return false;
		}
		if ( ! empty( $top['s'] ) ) {
			return false;
		}
		// Straight inside the place, unless words come first and bring back formatting a browser left open.
		return $top['f'] && false !== $top['f'][ count( $top['f'] ) - 1 ] ? 'pending' : 'mixed';
	}

	/**
	 * Words written inside a place that holds HTML: the formatting a browser left open comes back first.
	 *
	 * @param array $place The place.
	 * @param int   $chars 1 for only spaces, 2 for other words.
	 * @return void
	 */
	private static function words_in( &$place, $chars ) {
		$inside = $place['s'] ? $place['s'][ count( $place['s'] ) - 1 ][0] : '';
		if ( 1 === $chars && isset( self::words( 'table|tbody|thead|tfoot|tr' )[ $inside ] ) ) {
			return;
		}
		self::reconstruct( $place );
	}

	/**
	 * Opens an HTML element inside a place that holds HTML.
	 *
	 * @param array  $place The place.
	 * @param string $name  The element's name.
	 * @return int Its number, or 0 when the place is too deep to follow.
	 */
	private static function el_push( &$place, $name ) {
		if ( count( $place['s'] ) >= self::DEPTH ) {
			$place['over'] = true;
			return 0;
		}
		$id                   = ++$place['id'];
		$place['s'][]         = array( $name, $id );
		$place['c'][ $name ]  = ( isset( $place['c'][ $name ] ) ? $place['c'][ $name ] : 0 ) + 1;
		$place['live'][ $id ] = true;
		return $id;
	}

	/**
	 * Closes the HTML elements from one place in the list to the end.
	 *
	 * @param array $place The place.
	 * @param int   $from  Where to start.
	 * @return void
	 */
	private static function el_pop_to( &$place, $from ) {
		for ( $at = count( $place['s'] ) - 1; $at >= $from; $at-- ) {
			$gone = array_pop( $place['s'] );
			--$place['c'][ $gone[0] ];
			unset( $place['live'][ $gone[1] ] );
		}
	}

	/**
	 * Where an HTML element is open, looking from the innermost out, unless something a browser's end tags do not reach past is in the way.
	 *
	 * @param array  $place  The place.
	 * @param string $name   The element's name.
	 * @param string $limits The names that stop the search, with a bar between them.
	 * @return int Where it is, or -1.
	 */
	private static function el_scope( $place, $name, $limits = self::SCOPE ) {
		if ( empty( $place['c'][ $name ] ) ) {
			return -1;
		}
		$limits = self::words( $limits );
		for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
			$here = $place['s'][ $at ][0];
			if ( $here === $name ) {
				return $at;
			}
			if ( isset( $limits[ $here ] ) ) {
				return -1;
			}
		}
		return -1;
	}

	/**
	 * Clears a place's formatting list back to its last marker.
	 *
	 * @param array $place The place.
	 * @return void
	 */
	private static function clear_formatting( &$place ) {
		while ( $place['f'] ) {
			if ( false === array_pop( $place['f'] ) ) {
				break;
			}
		}
	}

	/**
	 * Brings back the formatting elements a browser had to close but still counts as open (a bold left open when its paragraph ended).
	 *
	 * @param array $place The place.
	 * @return void
	 */
	private static function reconstruct( &$place ) {
		$count = count( $place['f'] );
		if ( 0 === $count ) {
			return;
		}
		$last = $place['f'][ $count - 1 ];
		if ( false === $last || ! empty( $place['live'][ $last[1] ] ) ) {
			return;
		}
		$from = $count - 1;
		while ( $from > 0 ) {
			$before = $place['f'][ $from - 1 ];
			if ( false === $before || ! empty( $place['live'][ $before[1] ] ) ) {
				break;
			}
			--$from;
		}
		for ( $at = $from; $at < $count; $at++ ) {
			$name              = $place['f'][ $at ][0];
			$place['f'][ $at ] = array( $name, self::el_push( $place, $name ) );
		}
	}

	/**
	 * Opens a formatting element and notes it in the formatting list (a browser keeps no more than three alike).
	 *
	 * @param array  $place The place.
	 * @param string $name  Its name.
	 * @return void
	 */
	private static function open_formatting( &$place, $name ) {
		$id    = self::el_push( $place, $name );
		$alike = array();
		for ( $at = count( $place['f'] ) - 1; $at >= 0 && false !== $place['f'][ $at ]; $at-- ) {
			if ( $place['f'][ $at ][0] === $name ) {
				$alike[] = $at;
			}
		}
		if ( count( $alike ) >= 3 ) {
			array_splice( $place['f'], $alike[ count( $alike ) - 1 ], 1 );
		}
		$place['f'][] = array( $name, $id );
	}

	/**
	 * An HTML start tag inside a place that holds HTML, as a browser reads it: what it closes, what it brings back, and what it opens.
	 *
	 * @param array  $place The place.
	 * @param string $name  The tag's name.
	 * @return void
	 */
	private static function html_start( &$place, $name ) {
		$top = $place['s'] ? $place['s'][ count( $place['s'] ) - 1 ][0] : '';
		if ( isset( self::words( self::IGNORED_START )[ $name ] ) ) {
			return;
		}
		if ( isset( self::words( self::TABLE_PARTS )[ $name ] ) ) {
			self::table_start( $place, $name );
			return;
		}
		if ( 'a' === $name ) {
			// Another link starts, so the one still open is closed first.
			for ( $at = count( $place['f'] ) - 1; $at >= 0 && false !== $place['f'][ $at ]; $at-- ) {
				if ( 'a' === $place['f'][ $at ][0] ) {
					$id = $place['f'][ $at ][1];
					self::adopt( $place, 'a' );
					self::drop( $place, $id );
					break;
				}
			}
		} elseif ( 'button' === $name ) {
			$at = self::el_scope( $place, 'button' );
			if ( $at >= 0 ) {
				self::el_pop_to( $place, $at );
			}
		} elseif ( 'nobr' === $name ) {
			self::reconstruct( $place );
			if ( self::el_scope( $place, 'nobr' ) >= 0 ) {
				self::adopt( $place, 'nobr' );
			}
		} elseif ( ( 'option' === $name || 'optgroup' === $name ) && 'option' === $top ) {
			self::el_pop_to( $place, count( $place['s'] ) - 1 );
		}
		if ( 'table' === $name ) {
			$mode = self::table_mode( $place );
			if ( '' !== $mode && 'cell' !== $mode ) {
				// A table started in a table (not in one of its cells) closes it first.
				self::el_pop_to( $place, self::el_near( $place, 'table' ) );
				if ( 'caption' === $mode ) {
					self::clear_formatting( $place );
				}
			}
		}
		if ( ! isset( self::words( self::NO_RECONSTRUCT )[ $name ] ) ) {
			self::reconstruct( $place );
		}
		if ( 'li' === $name ) {
			self::close_item( $place, array( 'li' ) );
		} elseif ( 'dd' === $name || 'dt' === $name ) {
			self::close_item( $place, array( 'dd', 'dt' ) );
		}
		if ( isset( self::words( self::CLOSES_P )[ $name ] ) || 'li' === $name || 'dd' === $name || 'dt' === $name ) {
			$at = self::el_scope( $place, 'p', self::SCOPE_BUTTON );
			if ( $at >= 0 ) {
				self::el_pop_to( $place, $at );
			}
		}
		if ( self::is_heading( $name ) && $place['s'] && self::is_heading( $place['s'][ count( $place['s'] ) - 1 ][0] ) ) {
			self::el_pop_to( $place, count( $place['s'] ) - 1 );
		}
		if ( 'form' === $name ) {
			if ( $place['form'] ) {
				return;
			}
			$place['form'] = true;
		}
		if ( isset( self::words( 'rb|rtc|rp|rt' )[ $name ] ) && self::el_scope( $place, 'ruby' ) >= 0 ) {
			$except = 'rp' === $name || 'rt' === $name ? array( 'rtc' ) : array();
			while ( $place['s'] ) {
				$inside = $place['s'][ count( $place['s'] ) - 1 ][0];
				if ( ! isset( self::words( self::IMPLIED )[ $inside ] ) || in_array( $inside, $except, true ) ) {
					break;
				}
				self::el_pop_to( $place, count( $place['s'] ) - 1 );
			}
		}
		if ( isset( self::words( self::VOID_ALL )[ $name ] ) ) {
			return;
		}
		if ( isset( self::words( self::FORMATTING )[ $name ] ) ) {
			self::open_formatting( $place, $name );
			return;
		}
		// A marker keeps what is outside from coming back inside (not kept for what is too deep to follow).
		if ( self::el_push( $place, $name ) && isset( self::words( 'applet|marquee|object|template' )[ $name ] ) ) {
			$place['f'][] = false;
		}
	}

	/**
	 * Whether a name is one of the six headings.
	 *
	 * @param string $name A tag name.
	 * @return bool
	 */
	private static function is_heading( $name ) {
		return 2 === strlen( $name ) && 'h' === $name[0] && $name[1] >= '1' && $name[1] <= '6';
	}

	/**
	 * A list item (or definition) start tag closes the one still open before it, unless another list or block stands between.
	 *
	 * @param array    $place The place.
	 * @param string[] $names What it closes.
	 * @return void
	 */
	private static function close_item( &$place, $names ) {
		for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
			$here = $place['s'][ $at ][0];
			if ( in_array( $here, $names, true ) ) {
				self::el_pop_to( $place, $at );
				return;
			}
			if ( isset( self::words( self::SPECIAL )[ $here ] ) && ! in_array( $here, array( 'address', 'div', 'p' ), true ) ) {
				return;
			}
		}
	}

	/**
	 * What a browser is doing with a table part, by what is open: inside a cell, a row, a table body, a caption,
	 * a column group or just the table. Empty outside a table.
	 *
	 * @param array $place The place.
	 * @return string
	 */
	private static function table_mode( $place ) {
		$modes = array(
			'td'       => 'cell',
			'th'       => 'cell',
			'tr'       => 'row',
			'tbody'    => 'body',
			'thead'    => 'body',
			'tfoot'    => 'body',
			'caption'  => 'caption',
			'colgroup' => 'colgroup',
			'table'    => 'table',
		);
		for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
			$here = $place['s'][ $at ][0];
			if ( isset( $modes[ $here ] ) ) {
				return $modes[ $here ];
			}
			if ( 'template' === $here ) {
				return '';
			}
		}
		return '';
	}

	/**
	 * Where the innermost of some elements is open, looking out from the innermost, unless the table's own limits come first.
	 *
	 * @param array  $place The place.
	 * @param string $names Names with a bar between them.
	 * @return int Where it is, or -1.
	 */
	private static function el_near( $place, $names ) {
		$names = self::words( $names );
		for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
			$here = $place['s'][ $at ][0];
			if ( isset( $names[ $here ] ) ) {
				return $at;
			}
			if ( isset( self::words( self::SCOPE_TABLE )[ $here ] ) ) {
				return -1;
			}
		}
		return -1;
	}

	/**
	 * A table part's start tag, as a browser reads it: it closes what has to be closed first (the cell, row or
	 * table body it is not in) and opens what has to be open round it (a table body, a row), or does nothing outside a table.
	 *
	 * @param array  $place The place.
	 * @param string $name  The tag's name.
	 * @return void
	 */
	private static function table_start( &$place, $name ) {
		$cell = 'td' === $name || 'th' === $name;
		for ( $round = 0; $round < 8; $round++ ) {
			$mode = self::table_mode( $place );
			if ( '' === $mode || 'col' === $name ) {
				return;
			}
			if ( 'cell' === $mode ) {
				$at = self::el_near( $place, 'td|th' );
				if ( $at < 0 ) {
					return;
				}
				self::el_pop_to( $place, $at );
				self::clear_formatting( $place );
			} elseif ( 'row' === $mode ) {
				if ( $cell ) {
					self::el_pop_to( $place, self::el_near( $place, 'tr' ) + 1 );
					if ( self::el_push( $place, $name ) ) {
						$place['f'][] = false;
					}
					return;
				}
				$at = self::el_near( $place, 'tr' );
				if ( $at < 0 ) {
					return;
				}
				self::el_pop_to( $place, $at );
			} elseif ( 'body' === $mode ) {
				if ( 'tr' === $name || $cell ) {
					self::el_pop_to( $place, self::el_near( $place, 'tbody|thead|tfoot' ) + 1 );
					self::el_push( $place, 'tr' );
					if ( 'tr' === $name ) {
						return;
					}
					continue;
				}
				$at = self::el_near( $place, 'tbody|thead|tfoot' );
				if ( $at < 0 ) {
					return;
				}
				self::el_pop_to( $place, $at );
			} elseif ( 'caption' === $mode ) {
				self::el_pop_to( $place, self::el_near( $place, 'caption' ) );
				self::clear_formatting( $place );
			} elseif ( 'colgroup' === $mode ) {
				self::el_pop_to( $place, self::el_near( $place, 'colgroup' ) );
			} else {
				self::el_pop_to( $place, self::el_near( $place, 'table' ) + 1 );
				if ( 'td' === $name || 'th' === $name || 'tr' === $name ) {
					self::el_push( $place, 'tbody' );
					continue;
				}
				if ( self::el_push( $place, $name ) && 'caption' === $name ) {
					$place['f'][] = false;
				}
				return;
			}
		}
	}

	/**
	 * An HTML end tag inside a place that holds HTML, as a browser reads it.
	 *
	 * @param array  $place The place.
	 * @param string $name  The tag's name.
	 * @return bool Whether it closed something, and everything opened after it.
	 */
	private static function html_end( &$place, $name ) {
		if ( 'p' === $name ) {
			$at = self::el_scope( $place, 'p', self::SCOPE_BUTTON );
			if ( $at >= 0 ) {
				self::el_pop_to( $place, $at );
			}
			return $at >= 0;
		}
		if ( 'br' === $name ) {
			self::reconstruct( $place );
			return false;
		}
		if ( isset( self::words( self::BLOCK_END )[ $name ] ) || isset( self::words( 'dd|dt|li|applet|marquee|object' )[ $name ] ) ) {
			$at = self::el_scope( $place, $name, 'li' === $name ? self::SCOPE_LIST : self::SCOPE );
			if ( $at < 0 ) {
				return false;
			}
			self::el_pop_to( $place, $at );
			if ( isset( self::words( 'applet|marquee|object' )[ $name ] ) ) {
				self::clear_formatting( $place );
			}
			return true;
		}
		if ( self::is_heading( $name ) ) {
			for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
				$here = $place['s'][ $at ][0];
				if ( self::is_heading( $here ) ) {
					self::el_pop_to( $place, $at );
					return true;
				}
				if ( isset( self::words( self::SCOPE )[ $here ] ) ) {
					return false;
				}
			}
			return false;
		}
		if ( 'form' === $name ) {
			$place['form'] = false;
			$at            = self::el_scope( $place, 'form' );
			if ( $at >= 0 ) {
				self::drop( $place, $place['s'][ $at ][1] );
			}
			return false;
		}
		if ( isset( self::words( 'body|html|head|colgroup|frameset' )[ $name ] ) ) {
			return false;
		}
		if ( isset( self::words( self::FORMATTING )[ $name ] ) ) {
			return self::adopt( $place, $name );
		}
		return self::any_other_end( $place, $name );
	}

	/**
	 * Any other end tag: it closes the element it names and what is open inside it, unless an element
	 * that a browser's end tags do not reach past stands in the way, and then it does nothing.
	 *
	 * @param array  $place The place.
	 * @param string $name  The tag's name.
	 * @return bool Whether it closed something.
	 */
	private static function any_other_end( &$place, $name ) {
		if ( empty( $place['c'][ $name ] ) ) {
			return false;
		}
		for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
			$here = $place['s'][ $at ][0];
			if ( $here === $name ) {
				self::el_pop_to( $place, $at );
				return true;
			}
			if ( isset( self::words( self::SPECIAL )[ $here ] ) ) {
				return false;
			}
		}
		return false;
	}

	/**
	 * Takes an element out of the open elements and the formatting list, wherever it is.
	 *
	 * @param array $place The place.
	 * @param int   $id    Its number.
	 * @return void
	 */
	private static function drop( &$place, $id ) {
		foreach ( $place['f'] as $at => $entry ) {
			if ( false !== $entry && $entry[1] === $id ) {
				array_splice( $place['f'], $at, 1 );
				break;
			}
		}
		foreach ( $place['s'] as $at => $entry ) {
			if ( $entry[1] === $id ) {
				array_splice( $place['s'], $at, 1 );
				--$place['c'][ $entry[0] ];
				unset( $place['live'][ $id ] );
				break;
			}
		}
	}

	/**
	 * The end tag of a formatting element (bold, italic, a link and the like), as a browser reads it.
	 *
	 * When a block is open inside the formatting, the block stays open and the formatting is opened
	 * again inside it, rather than being closed with it.
	 *
	 * @param array  $place The place.
	 * @param string $name  The tag's name.
	 * @return bool Whether it closed something, and everything opened after it.
	 */
	private static function adopt( &$place, $name ) {
		for ( $round = 0; $round < 8; $round++ ) {
			$entry = -1;
			for ( $at = count( $place['f'] ) - 1; $at >= 0 && false !== $place['f'][ $at ]; $at-- ) {
				if ( $place['f'][ $at ][0] === $name ) {
					$entry = $at;
					break;
				}
			}
			if ( $entry < 0 ) {
				return $round > 0 || self::any_other_end( $place, $name );
			}
			$id  = $place['f'][ $entry ][1];
			$pos = -1;
			for ( $at = count( $place['s'] ) - 1; $at >= 0; $at-- ) {
				if ( $place['s'][ $at ][1] === $id ) {
					$pos = $at;
					break;
				}
				if ( isset( self::words( self::SCOPE )[ $place['s'][ $at ][0] ] ) ) {
					break;
				}
			}
			if ( $pos < 0 ) {
				if ( empty( $place['live'][ $id ] ) ) {
					array_splice( $place['f'], $entry, 1 );
				}
				return $round > 0;
			}
			$block = -1;
			for ( $at = $pos + 1; $at < count( $place['s'] ); $at++ ) {
				if ( isset( self::words( self::SPECIAL )[ $place['s'][ $at ][0] ] ) ) {
					$block = $at;
					break;
				}
			}
			if ( $block < 0 ) {
				self::el_pop_to( $place, $pos );
				array_splice( $place['f'], $entry, 1 );
				return true;
			}
			self::move_formatting( $place, $entry, $pos, $block );
		}
		return true;
	}

	/**
	 * One round of reading a formatting end tag with a block open inside it: what is between them that is not
	 * formatting closes, the formatting between them is opened again, and the formatting itself is opened again after the block.
	 *
	 * @param array $place The place.
	 * @param int   $entry Where the element is in the formatting list.
	 * @param int   $pos   Where it is in the open elements.
	 * @param int   $block Where the block is in the open elements.
	 * @return void
	 */
	private static function move_formatting( &$place, $entry, $pos, $block ) {
		$name    = $place['s'][ $pos ][0];
		$old     = $place['s'][ $pos ][1];
		$counter = 0;
		$after   = $old;
		$between = array();
		for ( $at = $block - 1; $at > $pos; $at-- ) {
			$node = $place['s'][ $at ];
			++$counter;
			$found = -1;
			foreach ( $place['f'] as $k => $kept ) {
				if ( false !== $kept && $kept[1] === $node[1] ) {
					$found = $k;
					break;
				}
			}
			if ( $found >= 0 && $counter > 3 ) {
				array_splice( $place['f'], $found, 1 );
				$found = -1;
			}
			unset( $place['live'][ $node[1] ] );
			if ( $found < 0 ) {
				continue;
			}
			$new                   = ++$place['id'];
			$place['live'][ $new ] = true;
			$place['f'][ $found ]  = array( $node[0], $new );
			$between[ $at ]        = array( $node[0], $new );
			$after                 = $new;
		}
		ksort( $between );
		$stack   = array_slice( $place['s'], 0, $pos );
		$stack   = array_merge( $stack, array_values( $between ) );
		$stack[] = $place['s'][ $block ];
		$clone   = ++$place['id'];
		$stack[] = array( $name, $clone );
		for ( $at = $block + 1; $at < count( $place['s'] ); $at++ ) {
			$stack[] = $place['s'][ $at ];
		}
		unset( $place['live'][ $old ] );
		$place['live'][ $clone ] = true;
		$place['s']              = $stack;
		// Opened again where the last formatting element opened again stands, or where it stood.
		if ( $after === $old ) {
			$place['f'][ $entry ] = array( $name, $clone );
		} else {
			array_splice( $place['f'], $entry, 1 );
			foreach ( $place['f'] as $k => $kept ) {
				if ( false !== $kept && $kept[1] === $after ) {
					array_splice( $place['f'], $k + 1, 0, array( array( $name, $clone ) ) );
					break;
				}
			}
		}
		$place['c'] = array();
		foreach ( $place['s'] as $kept ) {
			$place['c'][ $kept[0] ] = ( isset( $place['c'][ $kept[0] ] ) ? $place['c'][ $kept[0] ] : 0 ) + 1;
		}
	}


	/**
	 * The tags inside one SVG, in order, as one piece of text.
	 *
	 * Comments, CDATA and processing instructions are not tags, whatever they say.
	 * Tags that are part of words are left out, as they are outside an SVG. Line breaks
	 * standing alone between elements count as elements, as they do outside an SVG
	 * (inside a foreignObject they change the spacing), and they are kept even when
	 * the editor would drop them, as it does not touch an SVG.
	 *
	 * Read as it comes, keeping only the tag before a run of breaks and the one after
	 * and the names in one piece of text, so a very large SVG does not have to be held
	 * tag by tag.
	 *
	 * @param string $svg   The SVG's markup.
	 * @param bool   $every Whether every line break counts as an element, wherever it stands.
	 * @return string|false The names, or false when the SVG could not be read.
	 */
	private static function svg_tag_names( $svg, $every = false ) {
		$names  = '';
		$state  = self::fresh_state( $svg );
		$inline = array_flip( explode( '|', self::INLINE ) );
		$pos    = 0;
		$prev   = null;
		$run    = 0;
		$first  = null;
		$last   = null;
		$before = null;
		while ( true ) {
			$token = self::next_token( $svg, $pos, self::is_foreign( $state ) );
			if ( null === $token ) {
				break;
			}
			if ( $token['bad'] ) {
				return false;
			}
			$pos = $token['next'];
			self::track( $state, $token );
			$joins = $run > 0 && self::is_break( $token ) && self::blank_between( $svg, $last, $token );
			if ( $run > 0 && ! $joins ) {
				// A run of breaks with only space between them, read once from its first break.
				$names .= self::break_names( $svg, $every, $run, array( $before, $first, $last, $token ) );
				$prev   = $last;
				$run    = 0;
			}
			if ( null === $token['name'] ) {
				$prev = $token;
				continue;
			}
			if ( self::is_break( $token ) ) {
				if ( $joins ) {
					++$run;
					$last = $token;
				} else {
					$run    = 1;
					$first  = $token;
					$last   = $token;
					$before = $prev;
				}
				continue;
			}
			if ( ! isset( $inline[ $token['name'] ] ) ) {
				$names .= ( $token['close'] ? '</' : '<' ) . $token['name'] . ' ';
			}
			$prev = $token;
		}
		if ( $run > 0 ) {
			$names .= self::break_names( $svg, $every, $run, array( $before, $first, $last, null ) );
		}
		return $state['bad'] ? false : self::SVG_INSIDE . $names;
	}

	/**
	 * The names for a run of line breaks inside an SVG: only those standing alone count.
	 *
	 * Standing alone between two elements (or comments), a break is an element of its own.
	 *
	 * @param string $svg    The SVG's markup.
	 * @param bool   $every  Whether every break counts as an element.
	 * @param int    $run    How many breaks.
	 * @param array  $around The token before the run (or null), its first and last break, and the token after it (or null).
	 * @return string
	 */
	private static function break_names( $svg, $every, $run, $around ) {
		list( $before, $first, $last, $after ) = $around;
		$inline = '#^(?:' . self::INLINE . ')$#';
		$alone  = $every || ( null !== $before && self::blank_between( $svg, $before, $first )
			&& ( null === $after || self::blank_between( $svg, $last, $after ) )
			&& self::is_edge( $before, $inline ) && ( null === $after || self::is_edge( $after, $inline ) ) );
		return $alone ? str_repeat( self::STANDALONE_BREAK . ' ', $run ) : '';
	}

	/**
	 * Whether a token is an opening line break.
	 *
	 * @param array $token A token from next_token().
	 * @return bool
	 */
	private static function is_break( $token ) {
		return 'br' === $token['name'] && ! $token['close'];
	}

	/**
	 * Whether only space lies between two tokens.
	 *
	 * @param string $html  Markup.
	 * @param array  $first The earlier token.
	 * @param array  $next  The later token.
	 * @return bool
	 */
	private static function blank_between( $html, $first, $next ) {
		return '' === trim( substr( $html, $first['end'], $next['start'] - $first['end'] ) );
	}

	/**
	 * Whether a token separates elements: any tag that is not part of words, a
	 * comment, or a processing instruction. CDATA is words.
	 *
	 * @param array  $token  A token from next_token().
	 * @param string $inline Pattern for the tags that are part of words.
	 * @return bool
	 */
	private static function is_edge( $token, $inline ) {
		if ( null !== $token['name'] ) {
			return ! preg_match( $inline, $token['name'] );
		}
		return 'cdata' !== $token['kind'];
	}

	/**
	 * The next tag in some markup, or the next comment, CDATA section or
	 * processing instruction, which are passed over whole.
	 *
	 * What is inside a textarea, script or style is text, so it is passed over too.
	 * Something that never ends is reported as bad and only its opening is passed over,
	 * so one stray "<?" cannot hide the markup after it.
	 *
	 * Like a browser, a processing instruction ends at the first closing bracket, and
	 * CDATA only counts as CDATA inside an SVG; elsewhere it ends there too.
	 *
	 * @param string      $html    Markup.
	 * @param int         $from    Where to start looking.
	 * @param bool|string $foreign True inside an SVG or MathML, "mixed" straight inside a place there that holds HTML (CDATA still counts; "pending" when words before the token bring formatting back, and then it does not), false in HTML.
	 * @return array|null Null at the end. Otherwise its start, end, where to carry on from (next), its kind, lowercase tag name (null when it is not a tag), whether it closes or closes itself, and whether it is bad.
	 */
	private static function next_token( $html, $from, $foreign = false ) {
		if ( ! preg_match( '#<!--|<!\[CDATA\[|<\?|</?[a-z]#i', $html, $found, PREG_OFFSET_CAPTURE, $from ) ) {
			return null;
		}
		$start = $found[0][1];
		$open  = $found[0][0];
		// Words written before it: 1 when only spaces, 2 for anything else.
		$gap   = $start - $from;
		$chars = $gap > 0 ? ( strspn( $html, " \t\n\r\f", $from, $gap ) === $gap ? 1 : 2 ) : 0;
		if ( 'pending' === $foreign ) {
			$foreign = $chars ? false : 'mixed';
		}
		$kinds = array(
			'<!--'      => array( '-->', 'comment' ),
			'<![CDATA[' => array( true === $foreign || 'mixed' === $foreign ? ']]>' : '>', 'cdata' ),
			'<?'        => array( '>', 'instruction' ),
		);
		$key = strtoupper( $open ) === '<![CDATA[' ? '<![CDATA[' : $open;
		if ( isset( $kinds[ $key ] ) ) {
			$end = strpos( $html, $kinds[ $key ][0], $start + strlen( $open ) );
			$bad = false === $end;
			$end = $bad ? $start + strlen( $open ) : $end + strlen( $kinds[ $key ][0] );
			if ( 'cdata' === $kinds[ $key ][1] && ! $bad && ( true === $foreign || 'mixed' === $foreign ) && $end - $start > 12 ) {
				// Real CDATA is words.
				$chars = 2;
			}
			return array(
				'start'  => $start,
				'end'    => $end,
				'next'   => $end,
				'kind'   => $kinds[ $key ][1],
				'name'   => null,
				'close'  => false,
				'self'   => false,
				'bad'    => $bad,
				'breaks' => false,
				'chars'  => $chars,
			);
		}
		// A tag runs to its closing bracket, and what a quoted attribute says is not part of the markup.
		if ( ! preg_match( '#</?([a-z][a-z0-9-]*+)(?:"[^"]*+"|\'[^\']*+\'|[^>"\']++)*+>#iA', $html, $tag, 0, $start ) ) {
			return array(
				'start'  => $start,
				'end'    => $start + 1,
				'next'   => $start + 1,
				'kind'   => 'tag',
				'name'   => null,
				'close'  => false,
				'self'   => false,
				'bad'    => true,
				'breaks' => false,
				'chars'  => $chars,
			);
		}
		$name  = strtolower( $tag[1] );
		$end   = $start + strlen( $tag[0] );
		$close = '</' === substr( $tag[0], 0, 2 );
		$self  = '/>' === substr( $tag[0], -2 );
		$next  = $end;
		// Outside an SVG a slash does not close these, so what follows is still text; inside one only these three hold text.
		$raw = true === $foreign ? array( 'script', 'style' ) : array( 'textarea', 'script', 'style', 'title', 'xmp', 'iframe', 'noembed', 'noframes' );
		if ( ! $close && ( ! $self || true !== $foreign ) && in_array( $name, $raw, true ) ) {
			// Its end is its own closing tag, not one that only starts with the same letters.
			$next = preg_match( '#</' . $name . '(?=[\s/>])#i', $html, $raw, PREG_OFFSET_CAPTURE, $end ) ? $raw[0][1] : $end;
		}
		return array(
			'start'    => $start,
			'end'      => $end,
			'next'     => $next,
			'kind'     => 'tag',
			'name'     => $name,
			'close'    => $close,
			'self'     => $self,
			'bad'      => false,
			'breaks'   => ! $close && self::breaks_out( $name, $tag[0] ),
			'html_enc' => ! $close && 'annotation-xml' === $name && self::html_encoding( $tag[0] ),
			'chars'    => $chars,
		);
	}

	/**
	 * Whether an annotation-xml tag says its content is HTML (the first encoding attribute counts, as in a browser).
	 *
	 * @param string $tag The whole tag.
	 * @return bool
	 */
	private static function html_encoding( $tag ) {
		if ( ! preg_match_all( '#[\s/]+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]*)))?#', substr( $tag, 15 ), $found, PREG_SET_ORDER ) ) {
			return false;
		}
		foreach ( $found as $attr ) {
			if ( 'encoding' !== strtolower( $attr[1] ) ) {
				continue;
			}
			$value = '';
			for ( $i = 2; $i <= 4; $i++ ) {
				if ( isset( $attr[ $i ] ) && '' !== $attr[ $i ] ) {
					$value = $attr[ $i ];
					break;
				}
			}
			// A browser reads character references in the value first ("text&#47;html"), each one once.
			$value = (string) preg_replace_callback(
				'/&(?:#(x[0-9a-f]+|[0-9]+);?|([a-z][a-z0-9]*);)/i',
				function ( $ref ) {
					return html_entity_decode( isset( $ref[2] ) ? $ref[0] : '&#' . $ref[1] . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				},
				$value
			);
			return in_array( strtolower( $value ), array( 'text/html', 'application/xhtml+xml' ), true );
		}
		return false;
	}
	/**
	 * Whether a start tag starts HTML again inside an SVG or MathML, ending it.
	 *
	 * @param string $name The tag's lowercase name.
	 * @param string $tag  The whole tag.
	 * @return bool
	 */
	private static function breaks_out( $name, $tag ) {
		if ( isset( self::words( self::BREAKOUT )[ $name ] ) ) {
			return true;
		}
		// A font does when it has a colour, face or size.
		return 'font' === $name && 1 === preg_match( '#[\s/](?:color|face|size)(?=[\s=/>])#i', (string) preg_replace( '#"[^"]*+"|\'[^\']*+\'#', '', $tag ) );
	}

	/**
	 * The names of the tags in some markup, in order.
	 *
	 * A comment nobody closed would hide the sections after it, so its opening is
	 * listed too. Read like the SVG finder reads: a tag runs to its closing bracket,
	 * what a quoted attribute says is not part of the markup, and what is inside a
	 * textarea (or script, style and the like) is text, not tags.
	 *
	 * @param string $html Markup.
	 * @return string[]|false The names, or false when the markup could not be read.
	 */
	private static function tag_names( $html ) {
		$names  = array();
		$pos    = 0;
		$marker = '<hr class="bwplbr"';
		$state = self::fresh_state( $html );
		while ( true ) {
			$token = self::next_token( $html, $pos, self::is_foreign( $state ) );
			if ( null === $token ) {
				break;
			}
			$pos = $token['next'];
			self::track( $state, $token );
			if ( 'comment' === $token['kind'] ) {
				if ( $token['bad'] ) {
					$names[] = '<!--';
				}
				continue;
			}
			if ( 'tag' !== $token['kind'] ) {
				continue;
			}
			if ( null === $token['name'] ) {
				// A tag that never ends is still a tag.
				if ( preg_match( '#</?[a-z][a-z0-9-]*#', $html, $name, 0, $token['start'] ) ) {
					$names[] = $name[0];
				}
				continue;
			}
			// A break standing alone, which as_words() turned into a marked rule, is not the same element as a real rule.
			$names[] = substr( $html, $token['start'], strlen( $marker ) ) === $marker ? self::STANDALONE_BREAK : ( $token['close'] ? '</' : '<' ) . $token['name'];
		}
		return $state['bad'] ? false : $names;
	}

	/**
	 * Whether sections of one type have changed places.
	 *
	 * A section that came back with its id has to be where it was. One without
	 * an id, from an editor still open since the first layout was saved or from
	 * something that dropped it, is only known by its words, so it counts as moved when whole sections
	 * have traded places word for word. Any other edit is taken as words. An id
	 * that is somehow saved in the page says nothing about where it was read.
	 *
	 * @param array  $was  Block as saved.
	 * @param array  $now  Block being saved, of the same shape.
	 * @param array  $page The whole page as saved.
	 * @param string $path Id of the block, '' for the page.
	 * @return bool
	 */
	private static function moves( $was, $now, $page, $path ) {
		// A list of plain items is words: items come and go and have no place of their own.
		if ( self::plain( $now ) ) {
			return false;
		}
		$unknown = array();
		$listed  = self::is_list( $now['name'] );
		foreach ( $now['children'] as $i => $child ) {
			$here = '' === $path ? (string) $i : $path . '.' . $i;
			$id   = self::id_of( $child );
			if ( '' === $id || ! self::has_id( $page, $id ) || self::id_of( $was['children'][ $i ] ) === $id ) {
				// The items of a list that holds layout are read by what they hold, below, not by their words.
				if ( ! ( $listed && self::is_item( $now['name'], $child['name'] ) ) ) {
					$unknown[ $child['name'] ][] = $i;
				}
			} elseif ( $id !== $here ) {
				return true;
			}
			if ( self::moves( $was['children'][ $i ], $child, $page, $here ) ) {
				return true;
			}
		}
		foreach ( $unknown as $slots ) {
			if ( self::trades_places( $was, $now, $slots ) ) {
				return true;
			}
		}
		// A list that holds layout: a button or card may not trade places with another, even in another item.
		// One whose id says it is where it was is in place, whatever its words now are.
		if ( $listed ) {
			$old = array();
			$new = array();
			self::layout_in( $was, $old, $path );
			self::layout_in( $now, $new, $path );
			// A wrapper given settings of its own has become a card, or the other way round.
			if ( array_keys( $old ) !== array_keys( $new ) ) {
				return true;
			}
			$slots = array();
			foreach ( $new as $here => $node ) {
				$id = self::id_of( $node );
				if ( '' !== $id && $id === (string) $here && self::has_id( $page, $id ) && self::id_of( $old[ $here ] ) !== $id ) {
					continue;
				}
				$slots[ $node['name'] ][] = $here;
			}
			foreach ( $slots as $same ) {
				if ( self::trades_places( array( 'children' => $old ), array( 'children' => $new ), $same ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Every block of layout inside a list, at any depth, by its id: not its items
	 * or the parts they bring with them, and not a list of plain items.
	 *
	 * @param array   $node Block from read().
	 * @param array[] $out  Filled with id => block.
	 * @param string  $path Id of the block.
	 * @param bool    $part Whether the block is an item of a list or a part of one.
	 * @return void
	 */
	private static function layout_in( $node, &$out, $path, $part = false ) {
		$parts = $part ? self::parts_of( $node ) : array();
		foreach ( $node['children'] as $i => $child ) {
			$here = '' === $path ? (string) $i : $path . '.' . $i;
			if ( self::is_list( $child['name'] ) ) {
				if ( ! self::plain( $child ) ) {
					self::layout_in( $child, $out, $here );
				}
				continue;
			}
			$inside = self::is_list( $node['name'] ) ? self::is_item( $node['name'], $child['name'] ) : ! empty( $parts[ $i ] );
			if ( ! $inside ) {
				$out[ $here ] = $child;
			}
			self::layout_in( $child, $out, $here, $inside );
		}
	}

	/**
	 * Whether any of these children have traded places word for word.
	 *
	 * Each changed place is followed back to the place its section came from;
	 * places left once the dead ends are gone form a loop, which is a move. A
	 * section copied over another, or rewritten, always leaves a dead end.
	 *
	 * Looked at twice: with the entries of plain lists, for sections that differ
	 * only there, and without, for sections moved while an entry was edited.
	 *
	 * @param array $was   Block as saved.
	 * @param array $now   Block being saved, of the same shape.
	 * @param int[] $slots Places of the children to compare.
	 * @return bool
	 */
	private static function trades_places( $was, $now, $slots ) {
		return self::loops( $was, $now, $slots, true ) || self::loops( $was, $now, $slots, false );
	}

	/**
	 * Whether the changed places among these children form a loop.
	 *
	 * @param array $was     Block as saved.
	 * @param array $now     Block being saved, of the same shape.
	 * @param int[] $slots   Places of the children to compare.
	 * @param bool  $entries Whether the entries of plain lists count.
	 * @return bool
	 */
	private static function loops( $was, $now, $slots, $entries ) {
		$old = array();
		$new = array();
		foreach ( $slots as $i ) {
			$before = self::fingerprint( $was['children'][ $i ], $entries );
			$after  = self::fingerprint( $now['children'][ $i ], $entries );
			if ( $before !== $after ) {
				$old[ $i ] = $before;
				$new[ $i ] = $after;
			}
		}
		do {
			$left = count( $new );
			foreach ( $new as $i => $after ) {
				if ( ! in_array( $after, $old, true ) ) {
					unset( $new[ $i ], $old[ $i ] );
				}
			}
		} while ( count( $new ) < $left );
		return array() !== $new;
	}

	/**
	 * Everything in a block but its id, so two copies of it compare equal.
	 *
	 * @param array $node    Block from read().
	 * @param bool  $entries Whether to count the entries of plain lists.
	 * @return string
	 */
	private static function fingerprint( $node, $entries = true ) {
		$skip  = ! $entries && self::plain( $node );
		$parts = array();
		foreach ( $skip ? array() : $node['children'] as $child ) {
			$parts[] = self::fingerprint( $child, $entries );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- compared here and thrown away.
		return serialize(
			array(
				$node['name'],
				self::sorted( (array) json_decode( self::unmark( $node['attrs'] ), true ) ),
				$skip ? array() : array_map( 'trim', $node['html'] ),
				$parts,
			)
		);
	}

	/**
	 * Settings with their keys in one order, however they were written.
	 *
	 * @param mixed $value Decoded settings.
	 * @return mixed
	 */
	private static function sorted( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );
		return array_map( array( self::class, 'sorted' ), $value );
	}

	/**
	 * The id the lock gave a block, or ''.
	 *
	 * @param array $node Block from read().
	 * @return string
	 */
	private static function id_of( $node ) {
		$attrs = json_decode( $node['attrs'] );
		$id    = isset( $attrs->metadata->{self::ID} ) ? $attrs->metadata->{self::ID} : '';
		return is_string( $id ) && preg_match( '/^' . self::PLACE . '$/D', $id ) ? $id : '';
	}

	/**
	 * Whether an id names a block on the page.
	 *
	 * @param array  $page Page as saved.
	 * @param string $id   Id.
	 * @return bool
	 */
	private static function has_id( $page, $id ) {
		foreach ( explode( '.', $id ) as $i ) {
			if ( ! isset( $page['children'][ $i ] ) ) {
				return false;
			}
			$page = $page['children'][ $i ];
		}
		return true;
	}

	/**
	 * Content with an id on every section: where it sits in the saved page.
	 *
	 * Nothing is stored. A locked page's sections never move, so their places are
	 * ids that every page already has, whenever it was saved. They are given out
	 * as the page is read and taken off again as it is saved.
	 *
	 * @param string $content Post content as saved.
	 * @return string
	 */
	public static function with_ids( $content ) {
		// The items of a plain list come and go, so they are given no id; any an older copy gave are still taken off.
		return self::each_block( $content, array( self::class, 'mark' ), false );
	}

	/**
	 * Content with every section's id taken off.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function without_ids( $content ) {
		return self::each_block( $content, array( self::class, 'unmark' ) );
	}

	/**
	 * Content with each block's settings changed.
	 *
	 * @param string   $content Post content.
	 * @param callable $change  Given the settings as written and the block's id.
	 * @param bool     $inside_lists Whether to change the blocks inside lists too.
	 * @return string
	 */
	private static function each_block( $content, $change, $inside_lists = true ) {
		$ids = array();
		self::list_ids( self::read( $content ), '', $ids, $inside_lists );
		// Last first, so the places of those before it stay right.
		foreach ( array_reverse( $ids, true ) as $id => $node ) {
			$attrs = call_user_func( $change, $node['attrs'], (string) $id );
			if ( $attrs === $node['attrs'] ) {
				continue;
			}
			$comment = substr( $content, $node['at'], $node['length'] );
			if ( '' === $node['attrs'] ) {
				$comment = preg_replace( '#\s+(/?-->)$#', ' ' . $attrs . ' $1', $comment );
			} elseif ( '' === $attrs ) {
				$comment = preg_replace( '#\s*' . preg_quote( $node['attrs'], '#' ) . '#', '', $comment );
			} else {
				$comment = str_replace( $node['attrs'], $attrs, $comment );
			}
			$content = substr_replace( $content, $comment, $node['at'], $node['length'] );
		}
		return $content;
	}

	/**
	 * Lists every block under a block by its id, in the order they are written.
	 *
	 * @param array  $node Block from read().
	 * @param string $path Id of the block, '' for the page.
	 * @param array  $ids  Filled with id => block.
	 * @param bool   $inside_lists Whether to list the blocks inside lists too.
	 * @return void
	 */
	private static function list_ids( $node, $path, &$ids, $inside_lists = true ) {
		if ( ! $inside_lists && self::plain( $node ) ) {
			return;
		}
		foreach ( $node['children'] as $i => $child ) {
			$id         = '' === $path ? (string) $i : $path . '.' . $i;
			$ids[ $id ] = $child;
			self::list_ids( $child, $id, $ids, $inside_lists );
		}
	}

	/**
	 * A block's settings with its id added, or as they are where it cannot be.
	 *
	 * @param string $attrs Settings, as written, or ''.
	 * @param string $id    Id.
	 * @return string
	 */
	private static function mark( $attrs, $id ) {
		$mark     = '"' . self::ID . '":"' . $id . '"';
		$settings = json_decode( $attrs );
		if ( '' === $attrs ) {
			return '{"metadata":{' . $mark . '}}';
		}
		if ( ! is_object( $settings ) ) {
			return $attrs;
		}
		if ( ! get_object_vars( $settings ) ) {
			return '{"metadata":{' . $mark . '}}';
		}
		if ( ! property_exists( $settings, 'metadata' ) ) {
			return substr( $attrs, 0, -1 ) . ',"metadata":{' . $mark . '}}';
		}
		if ( ! is_object( $settings->metadata ) || ! get_object_vars( $settings->metadata ) ) {
			return $attrs;
		}
		$settings->metadata = (object) array_merge( array( self::ID => $id ), get_object_vars( $settings->metadata ) );
		return self::rewrite( $attrs, '"metadata"\s*:\s*\{', '$0' . $mark . ',', $settings );
	}

	/**
	 * A block's settings with its id taken off.
	 *
	 * @param string $attrs Settings, as written, or ''.
	 * @return string
	 */
	private static function unmark( $attrs ) {
		if ( '' === self::id_of( array( 'attrs' => $attrs ) ) ) {
			return $attrs;
		}
		$settings = json_decode( $attrs );
		$mark     = '"' . self::ID . '"\s*:\s*"' . self::PLACE . '"';
		unset( $settings->metadata->{self::ID} );
		if ( ! get_object_vars( $settings->metadata ) ) {
			unset( $settings->metadata );
			$mark = '"metadata"\s*:\s*\{\s*' . $mark . '\s*\}';
		}
		$attrs = self::rewrite( $attrs, ',\s*' . $mark . '|' . $mark . '(?:\s*,\s*)?', '', $settings );
		return get_object_vars( $settings ) ? $attrs : '';
	}

	/**
	 * Settings with the one change made that gives the settings wanted.
	 *
	 * The text is changed rather than written out again, so everything else in it
	 * stays exactly as it was saved, and only where the result is what was meant:
	 * the same words can turn up again inside a list.
	 *
	 * @param string $attrs   Settings, as written.
	 * @param string $pattern What to replace.
	 * @param string $with    What to put there.
	 * @param object $wanted  The settings that should come out.
	 * @return string
	 */
	private static function rewrite( $attrs, $pattern, $with, $wanted ) {
		preg_match_all( '/' . $pattern . '/', $attrs, $matches, PREG_OFFSET_CAPTURE );
		foreach ( $matches[0] as $match ) {
			$out = substr_replace( $attrs, str_replace( '$0', $match[0], $with ), $match[1], strlen( $match[0] ) );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- compared here and thrown away.
			if ( serialize( json_decode( $out ) ) === serialize( $wanted ) ) {
				return $out;
			}
		}
		return $attrs;
	}

	/**
	 * As rewrite(), but settings written twice or in another way are written out again, as WordPress does it.
	 *
	 * @param string $attrs   Settings, as written.
	 * @param string $pattern What to replace.
	 * @param string $with    What to put there.
	 * @param object $wanted  The settings that should come out.
	 * @return string
	 */
	private static function rewritten( $attrs, $pattern, $with, $wanted ) {
		$out = self::rewrite( $attrs, $pattern, $with, $wanted );
		if ( $out !== $attrs ) {
			return $out;
		}
		$json = json_encode( $wanted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
		return false === $json ? $attrs : strtr(
			$json,
			array(
				'\\\\' => '\\u005c',
				'--'   => '\\u002d\\u002d',
				'<'    => '\\u003c',
				'>'    => '\\u003e',
				'&'    => '\\u0026',
				'\\"'  => '\\u0022',
			)
		);
	}

	/**
	 * Whether a save by the current user must keep this post's shape.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function applies( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! self::covers( get_post_type( $post_id ) ) ) {
			return false;
		}
		return self::is_locked( $post_id ) && ! self::can_manage();
	}

	/**
	 * Whether a locked page already has its layout, so nothing can be added.
	 *
	 * @param object $post The post.
	 * @return bool
	 */
	public static function frozen( $post ) {
		return self::applies( $post->ID ) && array() !== self::shape( $post->post_content );
	}

	/**
	 * The message given when a save would change a locked page's sections.
	 *
	 * @return string
	 */
	public static function message() {
		return __( 'This page is locked. You can change its words, images and links, but not add, move or remove sections. Ask an administrator to unlock it.', 'blueworx-page-lock' );
	}

	/**
	 * The message given when a save would change a Spectra block's style on a locked page.
	 *
	 * @return string
	 */
	public static function style_message() {
		return __( 'This page is locked. You can change its words, images, links and what is shown or hidden, but not its colours, spacing, fonts or layout. Ask an administrator to change those.', 'blueworx-page-lock' );
	}

	/**
	 * Whether someone is kept from changing the style of Spectra blocks on this page.
	 *
	 * Only once the page has its layout: until the first layout is saved, its
	 * styles can still be set.
	 *
	 * @param object $post The post.
	 * @return bool
	 */
	public static function hides_style_controls( $post ) {
		return self::frozen( $post );
	}

	/**
	 * Registers the flag as post meta that only administrators can write.
	 *
	 * @return void
	 */
	public static function register_meta() {
		foreach ( self::post_types() as $type ) {
			register_post_meta(
				$type,
				self::META,
				array(
					'type'          => 'boolean',
					'single'        => true,
					'default'       => false,
					'show_in_rest'  => true,
					'auth_callback' => array( self::class, 'can_manage' ),
				)
			);
		}
	}

	/**
	 * Adds the REST guard and the section ids for every covered post type.
	 *
	 * @return void
	 */
	public static function register_rest_guards() {
		foreach ( self::post_types() as $type ) {
			add_filter( 'rest_pre_insert_' . $type, array( self::class, 'rest_guard' ) );
			add_filter( 'rest_prepare_' . $type, array( self::class, 'rest_ids' ), 10, 2 );
		}
	}

	/**
	 * Stops anyone but an administrator writing the flag, whatever the route.
	 *
	 * @param null|bool $check    Whether to short-circuit.
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 * @return null|bool
	 */
	public static function guard_meta( $check, $post_id, $meta_key ) {
		if ( self::META !== $meta_key || self::$writing || self::can_manage() ) {
			return $check;
		}
		return false;
	}

	/**
	 * Locks a page as it is created, by whoever creates it.
	 *
	 * @param int    $post_id Post ID.
	 * @param object $post    The post.
	 * @param bool   $update  Whether this is an update.
	 * @return void
	 */
	public static function lock_new_page( $post_id, $post, $update ) {
		if ( $update || ! $post || ! self::covers( $post->post_type ) ) {
			return;
		}
		if ( ! apply_filters( 'blueworx_page_lock_new_pages', true, $post ) ) {
			return;
		}
		self::$writing = true;
		update_post_meta( (int) $post_id, self::META, true );
		self::$writing = false;
	}

	/**
	 * Why a save was refused: cleaned for this login, it would have changed the design.
	 *
	 * @return string
	 */
	public static function cleaned_message() {
		return __( 'This page is locked, and part of its design uses code that your login may not save. Your change was not saved. Please ask an administrator to make it.', 'blueworx-page-lock' );
	}

	/**
	 * Whether a save puts back one of the page's own revisions.
	 *
	 * Revisions have no ids, so one that swaps words between two sections of a
	 * type looks like a move. It is let through as long as the sections are the
	 * same ones.
	 *
	 * @param object $post    The page as saved.
	 * @param string $content Content being saved.
	 * @return bool
	 */
	private static function restores( $post, $content ) {
		$now = self::read( $content );
		$was = self::read( $post->post_content );
		if ( self::relays( $was, $now ) || self::restyles( $was, $now ) || self::without_ids( $content ) !== $content ) {
			return false;
		}
		if ( self::$restoring === (int) $post->ID ) {
			return true;
		}
		foreach ( wp_get_post_revisions( $post->ID, array( 'check_enabled' => false ) ) as $revision ) {
			// An autosave holds whatever was typed, checked or not.
			if ( ! wp_is_post_autosave( $revision ) && self::fingerprint( self::read( $revision->post_content ) ) === self::fingerprint( $now ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Refuses, with the message, to restore a revision with other sections.
	 *
	 * WordPress's restore link says it worked whatever a save does, so it has to
	 * be stopped before it starts.
	 *
	 * @return void
	 */
	public static function check_restore() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only reads; WordPress checks the link itself.
		if ( ! isset( $_REQUEST['action'], $_REQUEST['revision'] ) || 'restore' !== $_REQUEST['action'] ) {
			return;
		}
		$id       = (int) $_REQUEST['revision'];
		$revision = wp_get_post_revision( $id );
		// phpcs:enable
		// Someone who may not edit the page is not shown what a revision holds: WordPress says no itself.
		if ( ! $revision || ! self::applies( $revision->post_parent ) || ! current_user_can( 'edit_post', $revision->post_parent ) ) {
			return;
		}
		$post = get_post( $revision->post_parent );
		$was  = self::read( $post->post_content );
		$now  = self::read( $revision->post_content );
		$why  = self::relays( $was, $now ) ? self::message() : '';
		// An autosave holds whatever was typed, so its sections have to be where they were saved.
		if ( '' === $why && wp_is_post_autosave( $revision ) ) {
			$why = self::reason( $post->post_content, $revision->post_content );
		}
		// A revision cannot bring back styles the page does not have now.
		if ( '' === $why && self::restyles( $was, $now ) ) {
			$why = self::style_message();
		}
		if ( '' === $why && self::spoils( $post, $revision->post_content ) ) {
			$why = self::cleaned_message();
		}
		if ( '' !== $why ) {
			wp_die( esc_html( $why ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		self::$restoring = (int) $post->ID;
	}

	/**
	 * Refuses a REST save that would change a locked page's sections.
	 *
	 * @param object|\WP_Error $prepared The post as prepared for the database.
	 * @return object|\WP_Error
	 */
	public static function rest_guard( $prepared ) {
		if ( is_wp_error( $prepared ) || empty( $prepared->ID ) || ! isset( $prepared->post_content ) ) {
			return $prepared;
		}
		if ( ! self::applies( $prepared->ID ) ) {
			return $prepared;
		}
		$existing = get_post( $prepared->ID );
		$why      = $existing ? self::reason( $existing->post_content, $prepared->post_content ) : '';
		if ( '' !== $why && ! self::restores( $existing, $prepared->post_content ) ) {
			return new \WP_Error( 'blueworx_page_locked', $why, array( 'status' => 403 ) );
		}
		// What is stored is cleaned first for a login that may not save raw HTML. Say so now if that would
		// be put back, because insert_guard() cannot, and the save would look as if it had worked.
		if ( $existing ) {
			$stored = self::as_stored( $existing, $prepared->post_content );
			if ( $stored !== $prepared->post_content && ( self::spoils( $existing, $prepared->post_content ) || ( self::refuses( $existing->post_content, $stored ) && ! self::restores( $existing, $stored ) ) ) ) {
				return new \WP_Error( 'blueworx_page_locked', self::cleaned_message(), array( 'status' => 403 ) );
			}
		}
		return $prepared;
	}

	/**
	 * What WordPress will store of some content, once it has cleaned it for the
	 * person saving and the page's own markup has been put back.
	 *
	 * @param object $post    The page as saved.
	 * @param string $content Content being saved.
	 * @return string
	 */
	private static function as_stored( $post, $content ) {
		return self::as_built( $post->post_content, $content, self::cleaned( $post, $content ) );
	}

	/**
	 * Cleaned content with the parts of the page the person did not touch put back as built.
	 *
	 * WordPress runs wp_kses() over everything a login without `unfiltered_html`
	 * saves, the whole page and not only what changed. That rewrites styles an
	 * administrator built (a highlight's transparent background, an SVG, custom
	 * CSS), which would change the design, or be refused as a change of it.
	 *
	 * Only what is already on the page is put back, in the same setting or
	 * markup of the same kind of block. Anything the person wrote stays cleaned.
	 *
	 * @param string $built Content as saved now.
	 * @param string $sent  Content as sent.
	 * @param string $clean The same content after WordPress cleaned it.
	 * @return string
	 */
	private static function as_built( $built, $sent, $clean ) {
		if ( $sent === $clean || ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_block' ) || ! function_exists( 'wp_kses_post' ) || self::opens_more( $built, $sent ) ) {
			return $clean;
		}
		$known        = array();
		self::$markup = array();
		self::list_parts( self::page_of( $built ), $known );
		$page = self::block_as_built( self::page_of( $sent ), self::page_of( $clean ), $known );
		if ( null === $page ) {
			return $clean;
		}
		$out = '';
		foreach ( self::pieces( $page ) as $i => $piece ) {
			$out .= $piece . ( isset( $page['innerBlocks'][ $i ] ) ? serialize_block( $page['innerBlocks'][ $i ] ) : '' );
		}
		return $out;
	}

	/**
	 * Whether the content opens an element that changes how the markup after it is read, and the page does not.
	 *
	 * A formula left open in one block, say, runs on into the next, where a
	 * script would stop being one and the text in it would become markup.
	 *
	 * @param string $built Content as saved now.
	 * @param string $sent  Content as sent.
	 * @return bool
	 */
	private static function opens_more( $built, $sent ) {
		$was = self::opened( $built );
		$now = self::opened( $sent );
		if ( null === $was || null === $now ) {
			return true;
		}
		foreach ( $now as $name => $count ) {
			$before = isset( $was[ $name ] ) ? $was[ $name ] : array( 0, 0 );
			if ( $count[0] > $before[0] || $count[0] - $count[1] > $before[0] - $before[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * How often the content opens and closes each element that changes how the markup after it is read.
	 *
	 * A formula or a title that is plainly closed again in the same piece of
	 * markup is left out: nothing after it is read differently.
	 *
	 * @param string $content Post content.
	 * @return array|null Element => array( opened, closed ), or null when it cannot be told.
	 */
	private static function opened( $content ) {
		$texts = array();
		self::list_texts( self::page_of( $content ), $texts );
		$count = array();
		foreach ( $texts as $text ) {
			if ( false === strpos( $text, '<' ) && false === stripos( $text, 'u003c' ) ) {
				continue;
			}
			if ( false !== strpos( $text, "\0" ) ) {
				return null;
			}
			// From the inside out. What is taken out leaves a mark, or the text on either side could join up into a tag.
			for ( $depth = 0, $taken = 1; $taken && $depth < 40; $depth++ ) {
				$text = preg_replace( self::CLOSED_AGAIN, "\0", $text, -1, $taken );
				if ( null === $text ) {
					return null;
				}
			}
			$text = strtr( $text, array( '\\u003c' => '<', '\\u003e' => '>', '\\u002f' => '/', '\\/' => '/' ) );
			// Cleaning makes a tag of a badly written start (<math"), but not of a badly written end.
			if ( false === preg_match_all( '#<(/?)(math|template|select|textarea|title|xmp|noembed|noframes|noscript|plaintext)\b([\s/>]?)#i', $text, $found, PREG_SET_ORDER ) ) {
				return null;
			}
			foreach ( $found as $tag ) {
				if ( '' !== $tag[1] && '' === $tag[3] ) {
					continue;
				}
				$name = strtolower( $tag[2] );
				if ( ! isset( $count[ $name ] ) ) {
					$count[ $name ] = array( 0, 0 );
				}
				++$count[ $name ][ '' === $tag[1] ? 0 : 1 ];
			}
		}
		return $count;
	}

	/**
	 * Lists every piece of text in a block: its own markup, its settings and their names.
	 *
	 * @param array    $block Block, as from parse_blocks().
	 * @param string[] $texts Filled in.
	 * @return void
	 */
	private static function list_texts( $block, &$texts ) {
		foreach ( self::pieces( $block ) as $piece ) {
			$texts[] = $piece;
		}
		$left = array( $block['attrs'] );
		while ( $left ) {
			foreach ( (array) array_pop( $left ) as $key => $value ) {
				$texts[] = (string) $key;
				if ( is_array( $value ) ) {
					$left[] = $value;
				} elseif ( is_string( $value ) ) {
					$texts[] = $value;
				}
			}
		}
		foreach ( $block['innerBlocks'] as $child ) {
			self::list_texts( $child, $texts );
		}
	}

	/**
	 * Whether a save would lose parts of the page's design to the cleaning, because they cannot safely be put back.
	 *
	 * @param object $post    The page as saved.
	 * @param string $content Content being saved, before it is cleaned.
	 * @return bool
	 */
	private static function spoils( $post, $content ) {
		if ( ! function_exists( 'parse_blocks' ) || ! self::opens_more( $post->post_content, $content ) ) {
			return false;
		}
		return self::cleaned( $post, $post->post_content ) !== $post->post_content;
	}

	/**
	 * Some content as WordPress cleans it for the person saving.
	 *
	 * @param object $post    The page as saved.
	 * @param string $content Content.
	 * @return string
	 */
	private static function cleaned( $post, $content ) {
		if ( ! function_exists( 'sanitize_post_field' ) ) {
			return $content;
		}
		return wp_unslash( sanitize_post_field( 'post_content', wp_slash( $content ), (int) $post->ID, 'db' ) );
	}

	/**
	 * A page as one block around its sections, with whatever is outside them as its own markup.
	 *
	 * @param string $content Post content.
	 * @return array Block, as from parse_blocks().
	 */
	private static function page_of( $content ) {
		$page = array(
			'blockName'    => null,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerContent' => array(),
		);
		foreach ( parse_blocks( $content ) as $block ) {
			if ( null === $block['blockName'] ) {
				$page['innerContent'][] = $block['innerHTML'];
			} else {
				$page['innerContent'][] = null;
				$page['innerBlocks'][]  = $block;
			}
		}
		return $page;
	}

	/**
	 * A block's own markup: what is before each child, then what is after the last.
	 *
	 * WordPress leaves a piece out when it is empty, so cleaning one away would
	 * otherwise move the rest along.
	 *
	 * @param array $block Block, as from parse_blocks().
	 * @return string[] Always one more than it has children.
	 */
	private static function pieces( $block ) {
		$out = array( '' );
		foreach ( $block['innerContent'] as $piece ) {
			if ( is_string( $piece ) ) {
				$out[ count( $out ) - 1 ] .= $piece;
			} else {
				$out[] = '';
			}
		}
		return $out;
	}

	/**
	 * Lists every setting and piece of markup in a block, by the kind of block and the place in it.
	 *
	 * @param array $block Block, as from parse_blocks().
	 * @param array $known Filled in: place => values.
	 * @return void
	 */
	private static function list_parts( $block, &$known ) {
		$name = (string) $block['blockName'];
		self::list_values( $block['attrs'], $name . ' @', $known );
		foreach ( self::pieces( $block ) as $piece ) {
			// Markup that opens a script or the like before a child block would make code of the child's words.
			if ( ! $block['innerBlocks'] || ! preg_match( self::RAW_TEXT, $piece ) ) {
				$known[ $name ][] = $piece;
			}
		}
		foreach ( $block['innerBlocks'] as $child ) {
			self::list_parts( $child, $known );
		}
	}

	/**
	 * Lists a setting and everything inside it.
	 *
	 * @param mixed  $value Setting.
	 * @param string $place Where it is. The items of a list share a place.
	 * @param array  $known Filled in: place => values.
	 * @return void
	 */
	private static function list_values( $value, $place, &$known ) {
		$known[ $place ][] = $value;
		foreach ( is_array( $value ) ? $value : array() as $key => $inner ) {
			self::list_values( $inner, $place . '/' . ( is_int( $key ) ? '*' : $key ), $known );
		}
	}

	/**
	 * A cleaned block with the parts already on the page put back, or null when
	 * the cleaning changed which blocks there are.
	 *
	 * @param array $sent  Block as sent.
	 * @param array $clean Block as cleaned.
	 * @param array $known From list_parts().
	 * @return array|null
	 */
	private static function block_as_built( $sent, $clean, $known ) {
		if ( $sent['blockName'] !== $clean['blockName'] || count( $sent['innerBlocks'] ) !== count( $clean['innerBlocks'] ) ) {
			return null;
		}
		$name           = (string) $clean['blockName'];
		$clean['attrs'] = self::value_as_built( $sent['attrs'], $clean['attrs'], $name . ' @', $known );
		$from           = self::pieces( $sent );
		$inside         = array();
		foreach ( self::pieces( $clean ) as $i => $piece ) {
			if ( $i ) {
				$inside[] = null;
			}
			$inside[] = self::value_as_built( $from[ $i ], $piece, $name, $known );
		}
		$clean['innerContent'] = $inside;
		foreach ( $clean['innerBlocks'] as $i => $child ) {
			$child = self::block_as_built( $sent['innerBlocks'][ $i ], $child, $known );
			if ( null === $child ) {
				return null;
			}
			$clean['innerBlocks'][ $i ] = $child;
		}
		return $clean;
	}

	/**
	 * A cleaned setting or piece of markup, with what is already on the page put back.
	 *
	 * @param mixed  $sent  As sent.
	 * @param mixed  $clean As cleaned.
	 * @param string $place Where it is.
	 * @param array  $known From list_parts().
	 * @return mixed
	 */
	private static function value_as_built( $sent, $clean, $place, $known ) {
		if ( $sent === $clean ) {
			return $clean;
		}
		$here = isset( $known[ $place ] ) ? $known[ $place ] : array();
		if ( in_array( $sent, $here, true ) ) {
			return $sent;
		}
		if ( is_array( $sent ) && is_array( $clean ) ) {
			$out = array();
			foreach ( $sent as $key => $value ) {
				$at = $place . '/' . ( is_int( $key ) ? '*' : $key );
				if ( array_key_exists( $key, $clean ) ) {
					$out[ $key ] = self::value_as_built( $value, $clean[ $key ], $at, $known );
				} elseif ( isset( $known[ $at ] ) && in_array( $value, $known[ $at ], true ) ) {
					// Cleaning took it out, or wrote its name another way.
					$out[ $key ] = $value;
					unset( $clean[ wp_kses_post( (string) $key ) ] );
				}
			}
			return $out + $clean;
		}
		return is_string( $sent ) && is_string( $clean ) ? self::words_as_built( $sent, $clean, $here, $place ) : $clean;
	}

	/**
	 * Cleaned words, with the tags and drawings round them put back as the page has them.
	 *
	 * Each one is swapped for a word nobody could have typed, the rest is
	 * cleaned, and the word is swapped back, so nothing new gets past WordPress.
	 *
	 * @param string  $sent  Markup as sent.
	 * @param string  $clean The same, cleaned.
	 * @param mixed[] $here  What the page has in the same place.
	 * @param string  $place That place.
	 * @return string
	 */
	private static function words_as_built( $sent, $clean, $here, $place ) {
		// Cleaned by something other than wp_kses(), so there is no telling what must stay out.
		if ( false === strpos( $sent, '<' ) || wp_kses_post( $sent ) !== $clean ) {
			return $clean;
		}
		// Read once for each place, or a page where hundreds of blocks change would read itself hundreds of times.
		if ( ! isset( self::$markup[ $place ] ) ) {
			$tags   = array();
			$whole  = array();
			$orders = array();
			foreach ( array_unique( array_filter( $here, 'is_string' ) ) as $value ) {
				if ( false !== strpos( $value, '<' ) ) {
					self::list_markup( $value, $tags, $whole );
					$orders[ self::order_of( $value ) ] = true;
				}
			}
			self::$markup[ $place ] = array( $tags, $whole, $orders );
		}
		list( $tags, $whole, $orders ) = self::$markup[ $place ];
		// Inside some elements a script is not read as a script, so what is only text in it could start to count:
		// they have to come in the order the page has them, or not be there.
		if ( $whole && ! isset( $orders[ self::order_of( $sent ) ] ) && '' !== self::order_of( strtr( $sent, array_fill_keys( array_keys( $whole ), '' ) ) ) ) {
			$whole = array();
		}
		$word   = 'bwpl' . bin2hex( random_bytes( 12 ) ) . 'x';
		$kept   = array();
		$keep   = function ( $part ) use ( $word, &$kept ) {
			$key          = $word . count( $kept ) . 'x';
			$kept[ $key ] = $part;
			return $key;
		};
		$pieces = wp_html_split( $sent );
		$out    = '';
		$at     = 0;
		$skip   = 0;
		$ends   = $whole ? array_flip( self::ends_of( $pieces ) ) : array();
		foreach ( $pieces as $piece ) {
			$from = $at;
			$at  += strlen( $piece );
			if ( $from < $skip ) {
				continue;
			}
			if ( $whole && preg_match( '#^<(?:svg|script|style|iframe)\b#i', $piece ) ) {
				foreach ( $whole as $part => $yes ) {
					if ( isset( $ends[ $from + strlen( $part ) ] ) && 0 === substr_compare( $sent, $part, $from, strlen( $part ) ) ) {
						$out .= $keep( $part );
						$skip = $from + strlen( $part );
						continue 2;
					}
				}
			}
			$out .= isset( $tags[ $piece ] ) ? $keep( $piece ) : $piece;
		}
		if ( ! $kept ) {
			return $clean;
		}
		$pieces = wp_html_split( wp_kses_post( $out ) );
		foreach ( $pieces as $i => $piece ) {
			// Only ever between tags, never inside one.
			if ( '' !== $piece && '<' !== $piece[0] ) {
				$pieces[ $i ] = strtr( $piece, $kept );
			}
		}
		$out = implode( '', $pieces );
		return false === strpos( $out, $word ) ? $out : $clean;
	}

	/**
	 * The tags in some markup that change how what is in or after them is read, in order.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function order_of( $html ) {
		preg_match_all( '#</?(?:math|svg|template|select|script|style|iframe|textarea|title|xmp|noembed|noframes|noscript|plaintext)\b#i', $html, $found );
		return strtolower( implode( ' ', $found[0] ) );
	}

	/**
	 * Where each piece of some markup ends.
	 *
	 * @param string[] $pieces Pieces, in order.
	 * @return int[]
	 */
	private static function ends_of( $pieces ) {
		$at  = 0;
		$out = array();
		foreach ( $pieces as $piece ) {
			$at   += strlen( $piece );
			$out[] = $at;
		}
		return $out;
	}

	/**
	 * Lists the tags in some markup, and its drawings, scripts, styles and frames whole.
	 *
	 * Only what a browser reads as markup. A tag written inside a script, a
	 * comment or a quoted value does nothing there, so it is not listed: put
	 * back somewhere else, it would start to. Reading stops at anything that
	 * does not end.
	 *
	 * @param string $html  Markup on the page.
	 * @param array  $tags  Filled in: tag => true.
	 * @param array  $whole Filled in: element, from its start tag to its end tag => true.
	 * @return void
	 */
	private static function list_markup( $html, &$tags, &$whole ) {
		$at = 0;
		while ( true ) {
			$token = self::next_token( $html, $at );
			if ( null === $token || $token['bad'] ) {
				return;
			}
			// A browser reads "<!" or "</" before anything but a tag's name as a comment, up to the next bracket.
			if ( 1 === preg_match( '#<!|</[^a-z]#i', substr( $html, $at, $token['start'] - $at ), $odd, PREG_OFFSET_CAPTURE ) ) {
				$end = strpos( $html, '>', $at + $odd[0][1] + 2 );
				if ( false === $end ) {
					return;
				}
				$at = $end + 1;
				continue;
			}
			$at = $token['end'];
			if ( null === $token['name'] ) {
				continue;
			}
			$name = $token['name'];
			$tag  = substr( $html, $token['start'], $token['end'] - $token['start'] );
			if ( preg_match( self::RAW_TEXT, $tag ) || 'svg' === $name ) {
				if ( $token['close'] ) {
					continue;
				}
				if ( 1 !== preg_match( '#</' . $name . '(?:\s[^<>]*)?>#i', $html, $end, PREG_OFFSET_CAPTURE, $at ) ) {
					return;
				}
				$at   = $end[0][1] + strlen( $end[0][0] );
				$part = substr( $html, $token['start'], $at - $token['start'] );
				if ( 'svg' === $name ? self::is_plain_svg( $part ) : in_array( $name, array( 'script', 'style', 'iframe' ), true ) ) {
					$whole[ $part ] = true;
				}
				continue;
			}
			if ( 'template' === $name ) {
				// Nothing in one is on the page until a script puts it there, and where it ends is not worth the risk of guessing.
				return;
			}
			// A drawing's or a formula's own tags only mean anything inside it.
			if ( 'math' !== $name && 1 === preg_match( self::PLAIN_TAG, $tag, $plain ) && $plain[0] === $tag ) {
				$tags[ $tag ] = true;
			}
		}
	}

	/**
	 * Whether a drawing is nothing but well written tags and words, with no drawing, comment, script or style in it.
	 *
	 * @param string $svg From its start tag to its end tag.
	 * @return bool
	 */
	private static function is_plain_svg( $svg ) {
		if ( false !== stripos( $svg, '<svg', 4 ) || 1 === preg_match( '#<(?:script|style|foreignObject)\b|<!#i', $svg ) ) {
			return false;
		}
		$left = preg_replace( self::PLAIN_TAG, '', $svg );
		return is_string( $left ) && false === strpbrk( $left, '<>' );
	}

	/**
	 * Lets a block hold its id on WordPress before 6.5, which is when WordPress
	 * gave every block metadata itself.
	 *
	 * @param array $args Block type settings.
	 * @return array
	 */
	public static function room_for_ids( $args ) {
		$attributes = isset( $args['attributes'] ) && is_array( $args['attributes'] ) ? $args['attributes'] : array();
		if ( ! isset( $attributes['metadata'] ) ) {
			$attributes['metadata'] = array( 'type' => 'object' );
			$args['attributes']     = $attributes;
		}
		return $args;
	}

	/**
	 * Gives whoever the lock holds the ids of the sections they are reading.
	 *
	 * @param object $response The response.
	 * @param object $post     The post.
	 * @return object
	 */
	public static function rest_ids( $response, $post ) {
		$data = $response->get_data();
		if ( isset( $data['content']['raw'] ) && self::applies( $post->ID ) ) {
			$data['content']['raw'] = self::with_ids( $data['content']['raw'] );
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Puts back what cleaning changed of a locked page that the person did not touch.
	 *
	 * @param array $data    Slashed post data about to be written, cleaned.
	 * @param array $postarr The full post array, including ID.
	 * @param array $sent    The same, slashed, before WordPress cleaned it.
	 * @return array
	 */
	public static function put_back( $data, $postarr, $sent = array() ) {
		if ( ! isset( $data['post_content'], $sent['post_content'] ) || $sent['post_content'] === $data['post_content'] ) {
			return $data;
		}
		$page_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		// A copy of a locked page (a revision or an autosave) is cleaned the same way, so it is put right the same way.
		if ( isset( $data['post_type'], $data['post_parent'] ) && 'revision' === $data['post_type'] ) {
			$page_id = (int) $data['post_parent'];
		}
		$page = $page_id && self::applies( $page_id ) ? get_post( $page_id ) : null;
		if ( $page && $page_id === ( isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0 ) && self::spoils( $page, wp_unslash( $sent['post_content'] ) ) ) {
			$data['post_content'] = wp_slash( $page->post_content );
			self::$dropped        = $page_id;
			self::$dropped_why    = self::cleaned_message();
			return $data;
		}
		if ( $page ) {
			$data['post_content'] = wp_slash( self::as_built( $page->post_content, wp_unslash( $sent['post_content'] ), wp_unslash( $data['post_content'] ) ) );
		}
		return $data;
	}

	/**
	 * The same again for a copy of a locked page, once Spectra has been over it.
	 *
	 * @param array $data    Slashed post data about to be written, cleaned.
	 * @param array $postarr The full post array, including ID.
	 * @param array $sent    The same, slashed, before WordPress cleaned it.
	 * @return array
	 */
	public static function put_back_in_copy( $data, $postarr, $sent = array() ) {
		return isset( $data['post_type'] ) && 'revision' === $data['post_type'] ? self::put_back( $data, $postarr, $sent ) : $data;
	}

	/**
	 * Keeps a locked page's content on any save that is not REST, and takes the
	 * section ids off any page as it is saved.
	 *
	 * There is no way to refuse from here with a message, so the content stays
	 * as it was and the rest of the save (title, excerpt) goes through.
	 *
	 * @param array $data    Slashed post data about to be written.
	 * @param array $postarr The full post array, including ID.
	 * @return array
	 */
	public static function insert_guard( $data, $postarr ) {
		$post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( ! isset( $data['post_content'] ) ) {
			return $data;
		}
		$content = wp_unslash( $data['post_content'] );
		if ( $post_id && self::applies( $post_id ) ) {
			$existing = get_post( $post_id );
			$why      = $existing ? self::reason( $existing->post_content, $content ) : '';
			if ( '' !== $why && ! self::restores( $existing, $content ) ) {
				$data['post_content'] = wp_slash( $existing->post_content );
				self::$dropped        = $post_id;
				self::$dropped_why    = $why;
				return $data;
			}
		}
		if ( $post_id && ! empty( $existing ) ) {
			$kept = self::without_additions( $existing->post_content, $content );
			if ( $kept !== $content ) {
				$content              = $kept;
				$data['post_content'] = wp_slash( $kept );
			}
		}
		$type = isset( $data['post_type'] ) ? $data['post_type'] : '';
		if ( 'revision' === $type && ! empty( $data['post_parent'] ) ) {
			$type = get_post_type( $data['post_parent'] );
		}
		// An autosave is not the live page, and without ids a restore cannot tell sections that traded words from ones that moved.
		$autosave = 'revision' === ( isset( $data['post_type'] ) ? $data['post_type'] : '' ) && ! empty( $data['post_name'] ) && preg_match( '/^\d+-autosave-v\d+$/', $data['post_name'] );
		if ( self::covers( $type ) && ! $autosave ) {
			$saved = self::without_ids( $content );
			if ( $saved !== $content ) {
				$data['post_content'] = wp_slash( $saved );
			}
		}
		return $data;
	}

	/**
	 * Sends a person whose edit was put back to a page that says so, not to
	 * "Page updated".
	 *
	 * @param string $location Where the save sends the browser.
	 * @param int    $post_id  Post ID.
	 * @return string
	 */
	public static function redirect_post_location( $location, $post_id ) {
		if ( self::$dropped && self::$dropped === (int) $post_id ) {
			self::$dropped = 0;
			// 'style' says the sections were fine and a Spectra block's style was not, 'code' that cleaning would have changed the design.
			$why      = array(
				self::style_message()   => 'style',
				self::cleaned_message() => 'code',
			);
			$location = add_query_arg( 'blueworx_page_locked', isset( $why[ self::$dropped_why ] ) ? $why[ self::$dropped_why ] : '1', remove_query_arg( 'message', $location ) );
		}
		return $location;
	}

	/**
	 * Lets WordPress take the warning off the address, as it does for its own save messages.
	 *
	 * @param string[] $args Query arguments WordPress removes from the address.
	 * @return string[]
	 */
	public static function removable_query_args( $args ) {
		$args   = (array) $args;
		$args[] = 'blueworx_page_locked';
		return $args;
	}

	/**
	 * Says why the content was not saved, on the page a refused save sends the person to.
	 *
	 * @return void
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( empty( $_GET['blueworx_page_locked'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$message = 'style' === $_GET['blueworx_page_locked'] ? self::style_message() : self::message();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$message = 'code' === $_GET['blueworx_page_locked'] ? self::cleaned_message() : $message;
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Locks the editor for anyone who may not change the page.
	 *
	 * @param array  $settings Editor settings.
	 * @param object $context  Editor context.
	 * @return array
	 */
	public static function editor_settings( $settings, $context ) {
		if ( empty( $context->post ) || ! self::applies( $context->post->ID ) ) {
			return $settings;
		}
		$settings['codeEditingEnabled'] = false;
		$settings['canLockBlocks']      = false;
		if ( self::frozen( $context->post ) ) {
			$settings['templateLock'] = 'all';
		}
		return $settings;
	}

	/**
	 * The blocks a client is offered on a locked page: the approved list.
	 *
	 * Standard WordPress blocks (not the ones that run raw code), Spectra,
	 * SureForms, and the site's own blocks. The site's own namespaces are
	 * `bwx` and `blueworx` unless the site names them with the
	 * `blueworx_page_lock_section_namespaces` filter. The items of a list the lock
	 * frees are offered whatever their namespace, or nobody could add one, but
	 * only on a page that already has that list.
	 *
	 * @param string[] $names   Every registered block name.
	 * @param string   $content The page's content.
	 * @return string[]
	 */
	public static function section_blocks( $names, $content = '' ) {
		$own        = apply_filters( 'blueworx_page_lock_section_namespaces', self::OWN_NAMESPACES );
		$namespaces = array_merge( self::APPROVED_NAMESPACES, (array) $own );
		$on_page    = array_column( self::inside( self::read( (string) $content ) ), 'name' );
		$items      = array_merge( array(), ...array_values( array_intersect_key( self::lists(), array_flip( $on_page ) ) ) );
		$out        = array();
		foreach ( (array) $names as $name ) {
			$name      = (string) $name;
			$namespace = strstr( $name, '/', true );
			if ( false !== $namespace && ( in_array( $namespace, $namespaces, true ) || in_array( $name, $items, true ) ) && ! in_array( $name, self::REFUSED_BLOCKS, true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Offers only the approved blocks on a locked page.
	 *
	 * @param bool|string[] $allowed Allowed block names, or true for all.
	 * @param object        $context Editor context.
	 * @return bool|string[]
	 */
	public static function allowed_blocks( $allowed, $context ) {
		if ( false === $allowed || empty( $context->post ) || ! self::applies( $context->post->ID ) ) {
			return $allowed;
		}
		$names    = array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() );
		$approved = self::section_blocks( $names, $context->post->post_content );
		if ( is_array( $allowed ) ) {
			$approved = array_values( array_intersect( $approved, $allowed ) );
		}
		return $approved;
	}

	/**
	 * Marks locked pages in the Pages list.
	 *
	 * @param string[] $states Post states.
	 * @param object   $post   The post.
	 * @return string[]
	 */
	public static function post_state( $states, $post ) {
		if ( $post && self::covers( $post->post_type ) && self::is_locked( $post->ID ) ) {
			$states['blueworx_page_lock'] = __( 'Locked', 'blueworx-page-lock' );
		}
		return $states;
	}

	/**
	 * Adds the Page lock panel and the client view to the block editor.
	 *
	 * @return void
	 */
	public static function editor_assets() {
		$post = get_post();
		if ( ! $post || ! self::covers( $post->post_type ) || '' === self::$url ) {
			return;
		}

		wp_enqueue_script(
			'blueworx-page-lock',
			self::$url . 'v1/page-lock.js',
			array( 'wp-plugins', 'wp-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-hooks', 'wp-block-editor', 'wp-blocks', 'wp-i18n' ),
			self::$version,
			true
		);
		wp_localize_script(
			'blueworx-page-lock',
			'blueworxPageLock',
			array(
				'metaKey'      => self::META,
				'canManage'    => self::can_manage(),
				'openListView' => self::applies( $post->ID ),
				// The page has no layout yet: lock the editor once its first one is saved.
				'noAddButton'  => self::NO_ADD_BUTTON,
				// A Spectra block's style controls would only fail, so they are not shown.
				'hideStyles'   => self::hides_style_controls( $post ),
				'lockOnSave'   => self::applies( $post->ID ) && ! self::frozen( $post ),
				'styleBlocks'  => self::style_namespaces(),
				'contentAttrs' => self::content_attributes(),
				'hideStylesCss' => self::HIDE_STYLES,
				'copy'         => array(
					'title'    => __( 'Page lock', 'blueworx-page-lock' ),
					'label'    => __( 'Locked', 'blueworx-page-lock' ),
					'help'     => __( 'Everyone else can change the words, images and links on this page, but not add, move or remove sections.', 'blueworx-page-lock' ),
					'unlocked' => __( 'Anyone who can edit this page can change its sections.', 'blueworx-page-lock' ),
					'locked'   => __( 'This page is locked. You can change its words, images and links, but not add, move or remove sections.', 'blueworx-page-lock' ),
					'address'     => __( 'Map address', 'blueworx-page-lock' ),
					'readerLabel' => __( 'Label for screen readers', 'blueworx-page-lock' ),
					'hoverLabel'  => __( 'Label for screen readers on hover', 'blueworx-page-lock' ),
					'visibility'  => __( 'Show or hide', 'blueworx-page-lock' ),
					'hideDesktop' => __( 'Hide on desktop', 'blueworx-page-lock' ),
					'hideTablet'  => __( 'Hide on tablet', 'blueworx-page-lock' ),
					'hideMobile'  => __( 'Hide on mobile', 'blueworx-page-lock' ),
				),
			)
		);

		// A button that never works is clutter, so it goes.
		if ( self::frozen( $post ) ) {
			wp_register_style( 'blueworx-page-lock', false, array(), self::$version );
			wp_enqueue_style( 'blueworx-page-lock' );
			wp_add_inline_style( 'blueworx-page-lock', self::NO_ADD_BUTTON . self::HIDE_STYLES );
		}
	}
}
