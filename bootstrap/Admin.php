<?php
/**
 * Admin interface manager for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class for managing WordPress admin interface
 */
class Admin {

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private string $page_hook = '';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Private constructor for singleton pattern
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Get singleton instance
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) { // Yoda.
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize WordPress hooks
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_filter( 'admin_body_class', array( $this, 'add_admin_body_class' ) );
		add_action( 'in_admin_header', array( $this, 'remove_admin_notices' ) );
	}

	/**
	 * Remove all admin notices on our plugin page
	 *
	 * @return void
	 */
	public function remove_admin_notices(): void {
		if ( ! $this->is_admin_page() ) {
			return;
		}

		// Remove all notices from WordPress core and other plugins.
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
	}

	/**
	 * Add admin menu page
	 *
	 * @return void
	 */
	public function add_admin_menu(): void {
		$this->page_hook = add_menu_page(
			__( 'Supercharger AI', 'supercharger' ),       // Page title.
			__( 'Supercharger AI', 'supercharger' ),       // Menu title.
			'manage_options',                                        // Capability.
			'supercharger',                                                  // Menu slug.
			array( $this, 'render_admin_page' ),                     // Callback.
			$this->get_menu_icon(),                                  // Icon.
			100                                                      // Position.
		);
	}

	/**
	 * Get menu icon as data URI
	 *
	 * @return string
	 */
	private function get_menu_icon(): string {
		// SVG icon matching the one used in React app navigation.
		$svg = '<svg fill="none" height="24" viewBox="0 0 24 24" width="24" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><clipPath id="a"><rect height="24" rx="7.5" width="24"/></clipPath><g clip-path="url(#a)"><path d="m24 24h-24v-24h24zm-11.9072-16.35547c-.1957-.22813-.4227-.43756-.6836-.62598-.9331-.67909-2.20878-1.01855-3.82619-1.01855-1.07808.00002-2.01359.15058-2.80664.45117-.79316.30068-1.40566.7364-1.83594 1.30664-.43005.56498-.6419 1.24678-.63672 2.04492-.00515.91227.28448 1.66397.87012 2.25487.5858.5858 1.47826.9874 2.67578 1.2051l2.08398.3965c.49749.0933.86248.2238 1.09571.3896.23315.1607.3531.3752.3584.6446-.00519.3006-.16101.5422-.4668.7236-.30576.1814-.70237.2724-1.18945.2725-.53915 0-.98275-.1147-1.33008-.3428-.3473-.2281-.56257-.5597-.64551-.9951l-3.75586.0937c.14005 1.1818.70001 2.1251 1.67969 2.8301.98497.6998 2.33059 1.0498 4.03613 1.0498 1.06776 0 2.01636-.1663 2.84568-.4981.6524-.265 1.1945-.615 1.6289-1.0468.3047.2909.6439.5487 1.0225.7676.902.5183 1.9835.7773 3.2432.7773 1.1195-.0001 2.0866-.2021 2.9003-.6064.819-.4096 1.4543-.9827 1.9053-1.7188.4561-.7361.702-1.5972.7383-2.582h-3.5537c-.0466.4197-.1579.7778-.334 1.0732-.1762.2903-.4021.5108-.6768.6611-.2695.1504-.581.2256-.9335.2256-.4405 0-.8266-.1217-1.1582-.3652-.3318-.2488-.5908-.6146-.7774-1.0967-.1814-.4872-.2724-1.0832-.2725-1.7881 0-.705.0911-1.2965.2725-1.7734.1866-.48201.4456-.84526.7774-1.08888.3316-.24865.7177-.37298 1.1582-.37304.5443 0 .9853.17415 1.3222.52148.3421.34732.5495.82684.6221 1.43844h3.5537c-.0259-.97965-.2718-1.83283-.7383-2.55855-.4613-.73092-1.1045-1.29615-1.9287-1.69532-.819-.39912-1.7807-.59858-2.8848-.59863-1.2493 0-2.3255.25897-3.2275.77734-.4214.24358-.7969.5332-1.1279.86719zm-4.43948.96094c.33692.00001.63273.05686.88672.1709.25903.10885.46925.26208.62988.45898.16041.1916.25861.41168.29492.66016l1.29396-.03516c.0556-.17079.1232-.34969.207-.54004-.2516.5787-.4149 1.21199-.4922 1.89939-.24-.0676-.49568-.1286-.76755-.1806l-2.30175-.4356c-.50281-.1037-.85282-.241-1.04981-.4121-.19174-.171-.28543-.37323-.28027-.60644-.00518-.30065.14536-.53957.45117-.71582.31104-.17626.68729-.26367 1.12793-.26367zm3.49118.3418c-.0544.10411-.105.21042-.1533.31835.0464-.10252.0962-.20897.1533-.31835.0548-.10432.1128-.20565.1729-.30469-.0599.0991-.1181.20042-.1729.30469zm.2051-.3584c.0552-.08871.1124-.17532.1719-.25977-.0593.08457-.1168.17097-.1719.25977zm.2149-.32032c.0529-.07302.1079-.14407.164-.21386-.056.0699-.1113.14072-.164.21386z" fill="#fbfbff"/></g></svg>';

		// WordPress only renders an admin-menu SVG icon when the data URI is
		// base64-encoded (see wp-admin/menu-header.php).
		return 'data:image/svg+xml;base64,' . call_user_func( 'base64_encode', $svg );
	}

	/**
	 * Render the main admin page
	 *
	 * @return void
	 */
	public function render_admin_page(): void {
		// Ensure user has permission.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'supercharger' ) );
		}

		echo '<div id="supercharger-admin-root" class="supercharger-admin-page"></div>';
	}

	/**
	 * Enqueue admin scripts and styles
	 *
	 * @return void
	 */
	public function enqueue_admin_scripts(): void {
		if ( ! $this->is_admin_page() ) {
			return;
		}

		// Dequeue conflicting WordPress scripts on our page.
		wp_dequeue_script( 'svg-painter' );

		// React app's compiled CSS (single bundle from Vite).
		wp_enqueue_style(
			'supercharger-admin-styles',
			SUPERCHARGER_PLUGIN_URL . 'app/dist/assets/index.css',
			array(),
			SUPERCHARGER_VERSION
		);

		// WP admin chrome overrides for the Supercharger screen (file in assets/admin/).
		wp_enqueue_style(
			'supercharger-admin-page',
			SUPERCHARGER_PLUGIN_URL . 'assets/admin/admin-page.css',
			array(),
			SUPERCHARGER_VERSION
		);

		// Extract JS files.
		wp_enqueue_script(
			'supercharger-admin',
			SUPERCHARGER_PLUGIN_URL . 'app/dist/assets/index.js',
			array(),
			SUPERCHARGER_VERSION,
			true
		);

		// Inline localized data before the React app boots.
		wp_add_inline_script(
			'supercharger-admin',
			'window.superchargerAdmin = ' . wp_json_encode( $this->get_admin_localized_data() ) . ';',
			'before'
		);

		// Load translations for the React admin app.
		$this->inline_script_translations( 'supercharger-admin' );

		// Add type="module" attribute to our admin script.
		add_filter(
			'script_loader_tag',
			function ( $tag, $handle ) {
				if ( 'supercharger-admin' === $handle ) {
					return str_replace( 'src=', 'type="module" src=', $tag );
				}
				return $tag;
			},
			10,
			2
		);
	}

	/**
	 * Injects translations for the React admin app as window.__superchargerI18n.
	 *
	 * @param string $handle Registered script handle.
	 * @return void
	 */
	private function inline_script_translations( string $handle ): void {
		$locale_data = $this->build_js_locale_data( 'supercharger', determine_locale() );

		if ( empty( $locale_data ) ) {
			return;
		}

		wp_add_inline_script(
			$handle,
			'window.__superchargerI18n = ' . wp_json_encode( $locale_data ) . ';',
			'before'
		);
	}

	/**
	 * Builds a Tannin-compatible locale data array from WordPress loaded translation files.
	 *
	 * WP_Translation_Controller (WP 6.5+) stores translation files by locale and domain.
	 * We use Reflection to read protected properties since there is no public API for this.
	 *
	 * @param string $domain Text domain.
	 * @param string $locale Locale code, e.g. "de_DE".
	 * @return array<string, mixed> Locale data keyed by singular string, or empty array if none found.
	 */
	private function build_js_locale_data( string $domain, string $locale ): array {
		$loaded = $this->get_loaded_translation_files( $domain, $locale );

		if ( empty( $loaded ) ) {
			return array();
		}

		$entries      = array();
		$plural_forms = 'nplurals=2; plural=n != 1;';

		foreach ( $loaded as $file ) {
			$file_data = $this->read_translation_file( $file );
			if ( ! empty( $file_data['plural_forms'] ) ) {
				$plural_forms = $file_data['plural_forms'];
			}
			foreach ( $file_data['entries'] as $singular => $translation ) {
				// Tannin reads entry[0] as the singular translation — no empty placeholder needed.
				$entries[ $singular ] = explode( "\0", $translation );
			}
		}

		if ( empty( $entries ) ) {
			return array();
		}

		// The '' key carries the jed1.x header metadata required by @wordpress/i18n / Tannin.
		$entries[''] = array( 'plural-forms' => $plural_forms );

		return $entries;
	}

	/**
	 * Returns loaded translation file objects for a given domain and locale.
	 *
	 * @param string $domain Text domain.
	 * @param string $locale Locale code.
	 * @return array<\WP_Translation_File> Translation file objects, or empty array.
	 */
	private function get_loaded_translation_files( string $domain, string $locale ): array {
		$controller = \WP_Translation_Controller::get_instance();
		$rc         = new \ReflectionClass( $controller );
		$prop       = $rc->getProperty( 'loaded_translations' );

		if ( PHP_VERSION_ID < 80100 ) {
			$prop->setAccessible( true );
		}

		$loaded = $prop->getValue( $controller );

		return $loaded[ $locale ][ $domain ] ?? array();
	}

	/**
	 * Reads headers and entries from a WP_Translation_File via Reflection.
	 *
	 * @param \WP_Translation_File $file Translation file object.
	 * @return array{ plural_forms: string, entries: array<string, string> }
	 */
	private function read_translation_file( \WP_Translation_File $file ): array {
		$rc = new \ReflectionClass( $file );

		$hp = $rc->getProperty( 'headers' );

		if ( PHP_VERSION_ID < 80100 ) {
			$hp->setAccessible( true );
		}

		$headers = $hp->getValue( $file );

		$ep = $rc->getProperty( 'entries' );

		if ( PHP_VERSION_ID < 80100 ) {
			$ep->setAccessible( true );
		}

		return array(
			'plural_forms' => $headers['plural-forms'] ?? '',
			'entries'      => $ep->getValue( $file ),
		);
	}

	/**
	 * Build localized data for the React admin app.
	 *
	 * @return array<string, mixed>
	 */
	private function get_admin_localized_data(): array {
		$current_user = wp_get_current_user();

		return array(
			'apiUrl'      => home_url( 'index.php?rest_route=/supercharger/v1/' ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'pluginUrl'   => SUPERCHARGER_PLUGIN_URL,
			'adminUrl'    => admin_url(),
			'currentUser' => array(
				'id'           => $current_user->ID,
				'login'        => $current_user->user_login,
				'email'        => $current_user->user_email,
				'capabilities' => array_keys( $current_user->allcaps ),
			),
			'modules'     => array(
				'categories' => array(
					'content'    => __( 'Content', 'supercharger' ),
					'engagement' => __( 'Engagement', 'supercharger' ),
					'navigation' => __( 'Navigation', 'supercharger' ),
					'retention'  => __( 'Retention', 'supercharger' ),
				),
			),
			'urls'        => array(
				'terms'   => 'https://codesupply.co/pages/terms-and-conditions/',
				'privacy' => 'https://codesupply.co/pages/privacy-policy/',
				/**
				 * Filters the URL used by every "Upgrade to PRO" / "Get PRO Access"
				 * call-to-action and by the lock icons attached to pro-only fields,
				 * modules and statistics. Centralised here so swapping the landing
				 * page (e.g. for a campaign) is a one-line change.
				 *
				 * @param string $url Upgrade landing page URL.
				 */
				'upgrade' => apply_filters( 'supercharger_upgrade_url', 'https://wpsupercharger.com/#pro' ),
			),
			'newsletter'  => array(
				'subscribed' => (bool) get_option( 'supercharger_newsletter_subscribed', false ),
			),
		);
	}

	/**
	 * Add custom body class for our admin page
	 *
	 * @param string $classes Existing body classes.
	 * @return string Modified body classes.
	 */
	public function add_admin_body_class( string $classes ): string {
		$screen = get_current_screen();

		if ( $screen && $screen->id === $this->page_hook ) {
			$classes .= ' supercharger-admin-page';
		}

		return $classes;
	}

	/**
	 * Check if current page is our admin page
	 *
	 * @return bool
	 */
	public function is_admin_page(): bool {
		$screen = get_current_screen();
		return $screen && $screen->id === $this->page_hook;
	}

	/**
	 * Dequeue conflicting scripts on our admin page
	 *
	 * @return void
	 */
	public function dequeue_conflicting_scripts(): void {
		if ( ! $this->is_admin_page() ) {
			return;
		}

		// Dequeue WordPress scripts that might conflict with React.
		$conflicting_scripts = array(
			'svg-painter',
			'wp-dom-ready',
			'wp-hooks',
			'wp-i18n',
			'wp-polyfill',
		);

		foreach ( $conflicting_scripts as $script ) {
			wp_dequeue_script( $script );
		}
	}
}
