<?php
/**
 * Custom code snippets: PHP, HTML, CSS and JavaScript (replaces WPCode Lite).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run PHP code outside of any class, so that it sees no plugin internals.
 * The code is passed as an argument without a name to keep its scope empty.
 *
 * @return mixed
 */
function palec_run_snippet() {
	return eval( func_get_arg( 0 ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the purpose of the module; only master accounts can save code.
}

/**
 * Snippets module.
 */
class Palec_Snippets {

	const OPTION_KEY = 'palec_b_complex_snippets';
	const PAGE_SLUG  = 'palec-snippets';
	const SHORTCODE  = 'palec_kod';

	/**
	 * How long after activation any fatal error switches a snippet off.
	 */
	const TRIAL_SECONDS = 3600;

	/**
	 * Lines used by PHP snippets run so far in this request.
	 *
	 * Each snippet is moved down by the lines of the previous ones, so a line number
	 * in an error message tells which snippet it came from.
	 *
	 * @var array<int,array{0:int,1:int}> Snippet ID => first line, last line.
	 */
	private $lines = array();

	/**
	 * Snippets switched off during this request.
	 *
	 * @var array<int,bool>
	 */
	private $stopped = array();

	/**
	 * Whether the fatal error of this request was already dealt with.
	 *
	 * @var bool
	 */
	private $fatal_handled = false;

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		if ( is_admin() ) {
			require_once PALEC_PATH . 'includes/class-snippets-admin.php';
			new Palec_Snippets_Admin();
		}

		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'init', array( $this, 'register_wpcode_shortcode' ), 99 );

		if ( self::is_editor_page() ) {
			return; // A broken snippet must never block the page where it can be fixed.
		}

		// WordPress and the remote monitor react to a fatal error first, usually by sending
		// an e-mail. A warning raised there replaces error_get_last(), so look before that.
		add_filter( 'pre_wp_mail', array( $this, 'catch_fatal_before' ), 0 );
		add_filter( 'wp_php_error_args', array( $this, 'catch_displayed_fatal' ), 0, 2 );
		register_shutdown_function( array( $this, 'catch_fatal' ) );
		add_action( 'plugins_loaded', array( $this, 'run_php' ), 20 );

		add_action( 'wp_head', array( $this, 'print_head' ), 99 );
		add_action( 'wp_body_open', array( $this, 'print_body' ), 1 );
		add_action( 'wp_footer', array( $this, 'print_footer' ), 99 );
	}

	/**
	 * Where a snippet can run. The prefix before "_" is the language.
	 *
	 * @return array<string,string>
	 */
	public static function places() {
		return array(
			'html_head'      => __( 'HTML – hlavička webu (head), např. měřicí kódy', 'palec-b-complex' ),
			'html_body'      => __( 'HTML – hned za začátkem stránky (body)', 'palec-b-complex' ),
			'html_footer'    => __( 'HTML – patička webu', 'palec-b-complex' ),
			'html_shortcode' => __( 'HTML – vložit shortcodem', 'palec-b-complex' ),
			'css_head'       => __( 'CSS – celý web', 'palec-b-complex' ),
			'js_head'        => __( 'JavaScript – hlavička webu', 'palec-b-complex' ),
			'js_footer'      => __( 'JavaScript – patička webu', 'palec-b-complex' ),
			'php_all'        => __( 'PHP – všude', 'palec-b-complex' ),
			'php_front'      => __( 'PHP – jen web (mimo administraci)', 'palec-b-complex' ),
			'php_admin'      => __( 'PHP – jen administrace', 'palec-b-complex' ),
			'php_shortcode'  => __( 'PHP – vložit shortcodem', 'palec-b-complex' ),
		);
	}

	/**
	 * All snippets.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all() {
		$stored = get_option( self::OPTION_KEY, array() );
		$items  = is_array( $stored ) && isset( $stored['items'] ) && is_array( $stored['items'] ) ? $stored['items'] : array();
		$out    = array();
		foreach ( $items as $id => $item ) {
			$out[ (int) $id ] = array_merge( self::blank(), (array) $item );
		}
		return $out;
	}

	/**
	 * Empty snippet.
	 *
	 * @return array<string,mixed>
	 */
	public static function blank() {
		return array(
			'name'      => '',
			'place'     => 'html_head',
			'code'      => '',
			'note'      => '',
			'active'    => 0,
			'activated' => 0,
			'error'     => '',
			'wpcode_id' => 0,
		);
	}

	/**
	 * Create or replace a snippet.
	 *
	 * @param int                 $id   Snippet ID, 0 for a new one.
	 * @param array<string,mixed> $item Snippet.
	 * @return int Snippet ID.
	 */
	public static function save( $id, array $item ) {
		$stored = get_option( self::OPTION_KEY, array() );
		$next   = is_array( $stored ) && isset( $stored['next'] ) ? (int) $stored['next'] : 1;
		$items  = self::all();

		// IDs are never reused: an old shortcode must not print a different code.
		if ( $id < 1 ) {
			$id = $next++;
		}

		$items[ $id ] = array_merge( self::blank(), $item );
		self::store( $items, $next );
		return $id;
	}

	/**
	 * Delete a snippet.
	 *
	 * @param int $id Snippet ID.
	 */
	public static function delete( $id ) {
		$stored = get_option( self::OPTION_KEY, array() );
		$items  = self::all();
		unset( $items[ $id ] );
		self::store( $items, isset( $stored['next'] ) ? (int) $stored['next'] : 1 );
	}

	/**
	 * Write the option.
	 *
	 * @param array $items Snippets.
	 * @param int   $next  Next free ID.
	 */
	private static function store( array $items, $next ) {
		update_option(
			self::OPTION_KEY,
			array(
				'next'  => $next,
				'items' => $items,
			),
			true
		);
	}

	/**
	 * Whether the current request is the snippet editor.
	 *
	 * @return bool
	 */
	private static function is_editor_page() {
		return is_admin()
			&& isset( $GLOBALS['pagenow'], $_GET['page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			&& 'options-general.php' === $GLOBALS['pagenow']
			&& self::PAGE_SLUG === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Active snippets for the given places.
	 *
	 * @param string[] $places Places.
	 * @return array<int,array<string,mixed>>
	 */
	private function active( array $places ) {
		return array_filter(
			self::all(),
			static function ( $item ) use ( $places ) {
				return ! empty( $item['active'] ) && in_array( $item['place'], $places, true );
			}
		);
	}

	/* -------------------------------------------------------------------------
	 * PHP
	 * ---------------------------------------------------------------------- */

	/**
	 * Run PHP snippets.
	 */
	public function run_php() {
		foreach ( $this->active( array( 'php_all', is_admin() ? 'php_admin' : 'php_front' ) ) as $id => $item ) {
			$this->execute( $id, $item['code'] );
		}
	}

	/**
	 * Run one PHP snippet and survive its errors.
	 *
	 * @param int    $id   Snippet ID.
	 * @param string $code Code without the opening tag.
	 */
	private function execute( $id, $code ) {
		if ( isset( $this->stopped[ $id ] ) ) {
			return;
		}

		if ( ! isset( $this->lines[ $id ] ) ) {
			$last               = $this->lines ? max( array_column( $this->lines, 1 ) ) : 0;
			$this->lines[ $id ] = array( $last + 1, $last + 1 + substr_count( $code, "\n" ) );
		}

		try {
			palec_run_snippet( str_repeat( "\n", $this->lines[ $id ][0] - 1 ) . $code );
		} catch ( Throwable $e ) {
			$this->report( $id, $e->getMessage(), $this->locate( (string) $e ) );
		}
	}

	/**
	 * Check for a fatal error before an e-mail is sent.
	 *
	 * @param mixed $value Filtered value, returned unchanged.
	 * @return mixed
	 */
	public function catch_fatal_before( $value ) {
		$this->catch_fatal();
		return $value;
	}

	/**
	 * Fatal error for which WordPress is about to print the error page.
	 *
	 * @param array $args  Arguments, returned unchanged.
	 * @param array $error Error.
	 * @return array
	 */
	public function catch_displayed_fatal( $args, $error ) {
		$this->catch_fatal( $error );
		return $args;
	}

	/**
	 * Find out whether a fatal error came from a snippet.
	 *
	 * @param array|null $error Error, null = the last one.
	 */
	public function catch_fatal( $error = null ) {
		$error = is_array( $error ) ? $error : error_get_last();
		if ( $this->fatal_handled || ! $error || ! $this->lines || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}

		$line = $this->locate( $error['file'] . ':' . $error['line'] . "\n" . $error['message'] );
		foreach ( $this->lines as $id => $range ) {
			if ( $line >= $range[0] && $line <= $range[1] ) {
				$this->fatal_handled = true;
				$this->report( $id, $error['message'], $line );
				return;
			}
		}
	}

	/**
	 * First line of evaluated snippet code mentioned in an error or its stack trace.
	 *
	 * @param string $text Error text.
	 * @return int 0 when none.
	 */
	private function locate( $text ) {
		$pattern = '/' . preg_quote( __FILE__, '/' ) . '\(\d+\) : eval\(\)\'d code[:(](\d+)/';
		return preg_match( $pattern, $text, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * Remember an error and switch the snippet off when it is new or blocks an administrator.
	 *
	 * An older snippet stays on: otherwise a visitor could switch off, for example,
	 * a protective snippet just by sending input that makes it fail.
	 *
	 * @param int    $id      Snippet ID.
	 * @param string $message Error message.
	 * @param int    $line    Line in the shifted code, 0 when unknown.
	 */
	private function report( $id, $message, $line ) {
		$items = self::all();
		if ( ! isset( $items[ $id ] ) ) {
			return;
		}

		$message = trim( strtok( (string) $message, "\n" ) );
		$message = str_replace( array( ABSPATH, wp_normalize_path( ABSPATH ) ), '', $message );
		$message = preg_replace( '/ in \S*class-snippets\.php\(\d+\) : eval\(\)\'d code:\d+$/', '', $message );
		$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 300 ) : substr( $message, 0, 300 );
		if ( $line ) {
			// Not translated: this can run before translations may be loaded.
			$message .= ' (řádek ' . ( $line - $this->lines[ $id ][0] + 1 ) . ')';
		}

		$item    = $items[ $id ];
		$is_new  = time() - (int) $item['activated'] < self::TRIAL_SECONDS;
		$disable = $is_new || ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) );

		if ( $disable ) {
			$this->stopped[ $id ] = true;
			$item['active']       = 0;
		} elseif ( $item['error'] === $message ) {
			return; // Do not write to the database on every visit.
		}

		$item['error'] = $message;
		self::save( $id, $item );
	}

	/* -------------------------------------------------------------------------
	 * HTML, CSS, JavaScript
	 * ---------------------------------------------------------------------- */

	/**
	 * Print head snippets.
	 */
	public function print_head() {
		$this->print_places( array( 'html_head', 'css_head', 'js_head' ) );
	}

	/**
	 * Print snippets after the opening body tag.
	 */
	public function print_body() {
		$this->print_places( array( 'html_body' ) );
	}

	/**
	 * Print footer snippets.
	 */
	public function print_footer() {
		$this->print_places( array( 'html_footer', 'js_footer' ) );
	}

	/**
	 * Print snippets of the given places.
	 *
	 * @param string[] $places Places.
	 */
	private function print_places( array $places ) {
		foreach ( $this->active( $places ) as $id => $item ) {
			$code = $item['code'];
			if ( 0 === strpos( $item['place'], 'css_' ) ) {
				$code = '<style id="palec-kod-' . (int) $id . '">' . "\n" . $code . "\n</style>";
			} elseif ( 0 === strpos( $item['place'], 'js_' ) ) {
				$code = '<script id="palec-kod-' . (int) $id . '">' . "\n" . $code . "\n</script>";
			}
			echo $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- code saved by a master account.
		}
	}

	/**
	 * Shortcode [palec_kod id="3"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts );
		return $this->render( (int) $atts['id'] );
	}

	/**
	 * Keep [wpcode id="..."] in old content working for imported snippets once WPCode is gone.
	 */
	public function register_wpcode_shortcode() {
		if ( ! shortcode_exists( 'wpcode' ) && array_filter( array_column( self::all(), 'wpcode_id' ) ) ) {
			add_shortcode( 'wpcode', array( $this, 'render_wpcode_shortcode' ) );
		}
	}

	/**
	 * Shortcode [wpcode id="123"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_wpcode_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts );
		foreach ( self::all() as $id => $item ) {
			if ( (int) $atts['id'] > 0 && (int) $item['wpcode_id'] === (int) $atts['id'] ) {
				return $this->render( $id );
			}
		}
		return '';
	}

	/**
	 * Output of a shortcode snippet.
	 *
	 * @param int $id Snippet ID.
	 * @return string
	 */
	private function render( $id ) {
		$items = $this->active( array( 'html_shortcode', 'php_shortcode' ) );
		if ( ! isset( $items[ $id ] ) ) {
			return '';
		}
		if ( 'html_shortcode' === $items[ $id ]['place'] ) {
			return $items[ $id ]['code'];
		}

		ob_start();
		$this->execute( $id, $items[ $id ]['code'] );
		return (string) ob_get_clean();
	}
}
