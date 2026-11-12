<?php
/**
 * Admin settings screen (WooCommerce → CartPin).
 *
 * @package StickyAddToCartBar
 */

namespace StickyAddToCartBar;

defined( 'ABSPATH' ) || exit;

/**
 * Menu, settings page and saving.
 */
class Admin {

	/**
	 * Menu slug of the settings page.
	 */
	const SLUG = 'cartpin';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_satcbar_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SATCBAR_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability needed to change settings.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters who may change the settings.
		 *
		 * @param string $capability Capability.
		 */
		return apply_filters( 'satcbar_admin_capability', 'manage_woocommerce' );
	}

	/**
	 * Adds the page under the WooCommerce menu.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'CartPin', 'cartpin' ),
			__( 'CartPin', 'cartpin' ),
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings and Get Pro links on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$own = array( '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'cartpin' ) . '</a>' );
		if ( ! Plugin::pro_installed() ) {
			$own[] = '<a href="' . esc_url( Plugin::pro_url( 'plugins-list' ) ) . '" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Get Pro', 'cartpin' ) . '</a>';
		}
		return array_merge( $own, $links );
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab ID.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return $tab ? $url . '#' . $tab : $url;
	}

	/**
	 * Whether the current screen is ours.
	 *
	 * @return bool
	 */
	public static function is_our_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( false !== strpos( $screen->id, self::SLUG ) );
	}

	/**
	 * Loads admin files on our screen only.
	 */
	public static function assets() {
		if ( ! self::is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		add_thickbox(); // "More details" on the More plugins tab opens WordPress's own plugin window.
		wp_enqueue_style( 'satcbar-admin', SATCBAR_URL . 'assets/css/admin.css', array(), SATCBAR_VERSION );
		wp_enqueue_script( 'satcbar-admin', SATCBAR_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), SATCBAR_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'satcbar-admin',
			'window.satcbarAdmin = ' . wp_json_encode(
				array(
					'unsaved'     => __( 'You have unsaved changes.', 'cartpin' ),
					'preview'     => self::preview_data(),
					/**
					 * Filters the tabs that show the live preview beside them.
					 *
					 * @param string[] $tabs Tab IDs.
					 */
					'previewTabs' => array_values( (array) apply_filters( 'satcbar_preview_tabs', array( 'bar', 'style' ) ) ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Tabs on the settings page.
	 *
	 * @return array<string, string> ID => label.
	 */
	public static function tabs() {
		$tabs = array(
			'bar'   => __( 'Bar', 'cartpin' ),
			'style' => __( 'Style', 'cartpin' ),
			'help'  => __( 'Help', 'cartpin' ),
		);
		if ( ! Plugin::pro_installed() ) {
			$tabs['pro'] = __( 'Pro', 'cartpin' );
		}

		/**
		 * Filters the settings tabs. Add-ons add their own.
		 *
		 * @param array $tabs ID => label.
		 */
		$tabs = apply_filters( 'satcbar_admin_tabs', $tabs );

		// Always last: our other free plugins.
		$tabs['more'] = __( 'More plugins', 'cartpin' );
		return $tabs;
	}

	/**
	 * Saves the settings form.
	 */
	public static function save() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'cartpin' ), 403 );
		}
		check_admin_referer( 'satcbar_save' );

		// Cleaned here, then checked field by field in Settings::sanitize().
		$input = isset( $_POST['satcbar'] ) && is_array( $_POST['satcbar'] ) ? map_deep( wp_unslash( $_POST['satcbar'] ), 'sanitize_text_field' ) : array();
		Settings::save( $input );

		/**
		 * Runs after settings are saved. Add-ons save their own fields here.
		 */
		do_action( 'satcbar_settings_saved' );

		$tab = isset( $_POST['satcbar_tab'] ) ? sanitize_key( wp_unslash( $_POST['satcbar_tab'] ) ) : '';
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=' . self::SLUG ) ) . ( $tab ? '#' . $tab : '' ) );
		exit;
	}

	/**
	 * A product to preview the bar with.
	 *
	 * @return \WC_Product|null
	 */
	private static function preview_product() {
		static $found = false;
		if ( false !== $found ) {
			return $found;
		}
		$found = null;
		$ids   = wc_get_products(
			array(
				'status'       => 'publish',
				'limit'        => 10,
				'type'         => array( 'simple', 'variable' ),
				'stock_status' => 'instock',
				'return'       => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! Frontend::can_show_for( $product ) ) {
				continue;
			}
			if ( $product->get_image_id() ) {
				$found = $product;
				break;
			}
			if ( ! $found ) {
				$found = $product;
			}
		}
		return $found;
	}

	/**
	 * Data for the live preview.
	 *
	 * @return array
	 */
	private static function preview_data() {
		$product = self::preview_product();
		$image   = $product && $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_single' ) : '';
		$thumb   = $product && $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_gallery_thumbnail' ) : '';
		return array(
			'css'       => SATCBAR_URL . 'assets/css/bar.css?ver=' . SATCBAR_VERSION,
			'name'      => $product ? wp_strip_all_tags( $product->get_name() ) : __( 'Your product', 'cartpin' ),
			'price'     => $product ? wp_kses_post( $product->get_price_html() ) : wp_kses_post( wc_price( 25 ) ),
			'image'     => $image ? $image : wc_placeholder_img_src( 'woocommerce_single' ),
			'thumb'     => $thumb ? $thumb : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' ),
			'addToCart' => $product ? wp_strip_all_tags( $product->single_add_to_cart_text() ) : __( 'Add to cart', 'cartpin' ),
			'i18n'      => array(
				'quantity'    => __( 'Quantity', 'cartpin' ),
				'shop'        => get_bloginfo( 'name' ),
				'offAll'      => __( 'The bar is switched off.', 'cartpin' ),
				'offPhone'    => __( 'The bar is off on phones.', 'cartpin' ),
				'offComputer' => __( 'The bar is off on computers.', 'cartpin' ),
			),
		);
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$s       = Settings::get();
		$tabs    = self::tabs();
		$product = self::preview_product();
		?>
		<div class="wrap satcbar-admin">
			<h1 class="screen-reader-text"><?php esc_html_e( 'CartPin settings', 'cartpin' ); ?></h1>

			<header class="satcbar-admin__header">
				<div class="satcbar-admin__brand">
					<span class="satcbar-admin__logo" aria-hidden="true"></span>
					<div>
						<div class="satcbar-admin__title"><?php esc_html_e( 'CartPin', 'cartpin' ); ?></div>
						<div class="satcbar-admin__version">
							<?php
							/* translators: %s: version number. */
							echo esc_html( sprintf( __( 'Version %s', 'cartpin' ), SATCBAR_VERSION ) );
							if ( Plugin::is_pro() ) {
								echo ' · <span class="satcbar-admin__pro-badge">' . esc_html__( 'Pro', 'cartpin' ) . '</span>';
							}
							?>
						</div>
					</div>
				</div>
				<div class="satcbar-admin__actions">
					<?php if ( $product ) : ?>
						<a class="button" href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See it on a product', 'cartpin' ); ?></a>
					<?php endif; ?>
					<?php if ( ! Plugin::pro_installed() ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( Plugin::pro_url( 'settings-header' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'cartpin' ); ?></a>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			if ( isset( $_GET['updated'] ) ) :
				?>
				<div class="notice notice-success is-dismissible satcbar-admin__notice"><p><?php esc_html_e( 'Settings saved.', 'cartpin' ); ?></p></div>
			<?php endif; ?>

			<?php
			/**
			 * Add-ons print notices here (licence reminders…).
			 */
			do_action( 'satcbar_admin_notices' );
			?>

			<nav class="satcbar-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'cartpin' ); ?>">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="#<?php echo esc_attr( $id ); ?>" class="satcbar-tabs__tab<?php echo 'pro' === $id ? ' satcbar-tabs__tab--pro' : ''; ?>" role="tab" id="satcbar-tab-<?php echo esc_attr( $id ); ?>" aria-controls="satcbar-panel-<?php echo esc_attr( $id ); ?>" data-satcbar-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="satcbar-admin__layout">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="satcbar-admin__form" data-satcbar-settings>
					<?php // Pressing Enter in a field uses the first submit button in the form, so the first one must be Save. ?>
					<button type="submit" name="submit" value="save" class="satcbar-admin__enter-save" tabindex="-1" aria-hidden="true"></button>
					<input type="hidden" name="action" value="satcbar_save">
					<input type="hidden" name="satcbar_tab" value="" data-satcbar-current-tab>
					<?php wp_nonce_field( 'satcbar_save' ); ?>

					<?php foreach ( $tabs as $id => $label ) : ?>
						<section class="satcbar-panel" id="satcbar-panel-<?php echo esc_attr( $id ); ?>" role="tabpanel" aria-labelledby="satcbar-tab-<?php echo esc_attr( $id ); ?>" data-satcbar-panel="<?php echo esc_attr( $id ); ?>">
							<?php
							$method = 'tab_' . $id;
							if ( method_exists( __CLASS__, $method ) ) {
								self::$method( $s );
							}

							/**
							 * Prints the content of a tab (add-on tabs) or extra cards at the end of a tab.
							 *
							 * @param array $s Settings.
							 */
							do_action( 'satcbar_admin_tab_' . $id, $s );
							?>
						</section>
					<?php endforeach; ?>

					<div class="satcbar-savebar" data-satcbar-savebar>
						<?php submit_button( __( 'Save changes', 'cartpin' ), 'primary large', 'submit', false ); ?>
					</div>
				</form>

				<aside class="satcbar-preview" data-satcbar-preview aria-label="<?php esc_attr_e( 'Live preview', 'cartpin' ); ?>">
					<div class="satcbar-preview__bar">
						<span class="satcbar-preview__title"><?php esc_html_e( 'Live preview', 'cartpin' ); ?></span>
						<div class="satcbar-preview__switch">
							<button type="button" data-satcbar-preview-mode="phone" aria-pressed="true"><?php esc_html_e( 'Phone', 'cartpin' ); ?></button>
							<button type="button" data-satcbar-preview-mode="computer" aria-pressed="false"><?php esc_html_e( 'Computer', 'cartpin' ); ?></button>
						</div>
					</div>
					<div class="satcbar-preview__frame" data-satcbar-preview-frame data-mode="phone">
						<iframe title="<?php esc_attr_e( 'Live preview of the bar', 'cartpin' ); ?>" tabindex="-1" data-satcbar-preview-iframe></iframe>
					</div>
					<p class="satcbar-preview__hint"><?php esc_html_e( 'Changes as you edit. Save to put it live.', 'cartpin' ); ?></p>
				</aside>
			</div>
		</div>
		<?php
	}

	// Tabs.

	/**
	 * Bar tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_bar( array $s ) {
		self::card_start( __( 'Sticky bar', 'cartpin' ), __( 'A slim bar with the product and its Add to cart button. It slides in when shoppers scroll past the real button.', 'cartpin' ) );
		self::toggle( 'enabled', __( 'Show on product pages', 'cartpin' ), $s['enabled'], __( 'Shown on products that can be bought. Never on sold-out products.', 'cartpin' ) );
		self::toggle( 'desktop', __( 'On computers', 'cartpin' ), $s['desktop'] );
		self::toggle( 'mobile', __( 'On phones', 'cartpin' ), $s['mobile'] );
		self::card_end();

		self::card_start( __( 'Where and when', 'cartpin' ) );
		self::choices(
			'position',
			__( 'Position', 'cartpin' ),
			$s['position'],
			array(
				'bottom' => array( __( 'Bottom of the screen', 'cartpin' ), __( 'Recommended. Easy to reach with a thumb.', 'cartpin' ) ),
				'top'    => array( __( 'Top of the screen', 'cartpin' ), __( 'Like a header that follows the shopper.', 'cartpin' ) ),
			)
		);
		self::choices(
			'trigger',
			__( 'Show the bar', 'cartpin' ),
			$s['trigger'],
			array(
				'scroll' => array( __( 'After scrolling past the button', 'cartpin' ), __( 'Recommended. Appears once the real Add to cart button is above the screen.', 'cartpin' ) ),
				'always' => array( __( 'Whenever the button is out of sight', 'cartpin' ), __( 'Also before shoppers reach the real button.', 'cartpin' ) ),
			)
		);
		self::card_end();

		self::card_start( __( 'What the bar shows', 'cartpin' ) );
		self::toggle( 'show_image', __( 'Product picture', 'cartpin' ), $s['show_image'] );
		self::toggle( 'show_price', __( 'Price', 'cartpin' ), $s['show_price'], __( 'Changes to the chosen option\'s price on variable products.', 'cartpin' ) );
		self::toggle( 'show_qty', __( 'Quantity box', 'cartpin' ), $s['show_qty'], __( 'On computers. Phones show only the button to keep the bar small.', 'cartpin' ) );
		self::text( 'button_text', __( 'Button text', 'cartpin' ), $s['button_text'], __( 'Add to cart', 'cartpin' ), __( 'Leave empty to use the same text as your product page button.', 'cartpin' ) );
		self::card_end();
	}

	/**
	 * Style tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_style( array $s ) {
		self::card_start( __( 'Look', 'cartpin' ) );
		self::choices(
			'style',
			__( 'Bar', 'cartpin' ),
			$s['style'],
			array(
				'light' => array( __( 'Light', 'cartpin' ), __( 'White bar with dark text.', 'cartpin' ) ),
				'dark'  => array( __( 'Dark', 'cartpin' ), __( 'Dark bar with light text.', 'cartpin' ) ),
			)
		);
		self::row_start( 'button_color', __( 'Button color', 'cartpin' ) );
		echo '<input type="text" class="satcbar-color" id="satcbar-button_color" name="satcbar[button_color]" value="' . esc_attr( $s['button_color'] ) . '" data-default-color="" data-satcbar-color>';
		self::row_end( __( 'Leave empty to use your theme\'s button style. The text color is picked for you so it is easy to read.', 'cartpin' ) );
		self::card_end();
	}

	/**
	 * Help tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_help( array $s ) {
		self::card_start( __( 'How it works', 'cartpin' ) );
		?>
		<ol class="satcbar-steps">
			<li><?php esc_html_e( 'A shopper opens a product and scrolls down to read more.', 'cartpin' ); ?></li>
			<li><?php esc_html_e( 'When the real Add to cart button leaves the screen, the bar slides in.', 'cartpin' ); ?></li>
			<li><?php esc_html_e( 'The bar\'s button presses your real button, so options, quantity rules and other plugins work as usual. Products with options first take the shopper to the options.', 'cartpin' ); ?></li>
		</ol>
		<?php
		self::card_end();

		self::card_start( __( 'Themes', 'cartpin' ) );
		echo '<p class="satcbar-card__text">' . esc_html__( 'Works with classic themes and block themes that use the normal WooCommerce product form. On Storefront, the theme\'s own sticky bar is switched off while this bar is on.', 'cartpin' ) . '</p>';
		echo '<p class="satcbar-card__text">' . esc_html__( 'Does your theme have its own sticky add to cart? Turn it off in the theme settings so shoppers see only one bar.', 'cartpin' ) . '</p>';
		echo '<p class="satcbar-card__text">' . esc_html__( 'To hide the bar on one product: edit the product, open Product data → Advanced, and tick "Hide the sticky bar on this product".', 'cartpin' ) . '</p>';
		self::card_end();

		self::card_start( __( 'Need help?', 'cartpin' ) );
		echo '<p class="satcbar-card__text">';
		printf(
			/* translators: %s: support email link. */
			esc_html__( 'Email us at %s and we will reply as soon as we can.', 'cartpin' ),
			'<a href="mailto:pluginnest1@gmail.com">pluginnest1@gmail.com</a>'
		);
		echo '</p><p class="satcbar-card__text"><a href="https://wordpress.org/support/plugin/cartpin/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( 'Like the plugin? Please leave a review.', 'cartpin' ) . '</a></p>';
		self::card_end();

		More_Plugins::hire_box();

		self::card_start( __( 'When deleting the plugin', 'cartpin' ) );
		self::toggle( 'delete_data', __( 'Remove settings', 'cartpin' ), $s['delete_data'], __( 'Delete this plugin\'s settings when the plugin is deleted.', 'cartpin' ) );
		self::card_end();
	}

	/**
	 * More plugins tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_more( array $s ) {
		unset( $s );
		More_Plugins::render();
	}

	/**
	 * Pro tab (shown while Pro is not installed).
	 *
	 * @param array $s Settings.
	 */
	private static function tab_pro( array $s ) {
		unset( $s );
		$features = array(
			array( __( 'Add without page reload', 'cartpin' ), __( 'The product goes into the cart in a moment. The bar shows "Added" and a View cart link, and your header cart updates.', 'cartpin' ) ),
			array( __( 'Buy now button', 'cartpin' ), __( 'A second button that adds the product and goes straight to checkout.', 'cartpin' ) ),
			array( __( 'Choose options in the bar', 'cartpin' ), __( 'Size, color and other options right inside the bar.', 'cartpin' ) ),
			array( __( 'Rating, sale badge, stock', 'cartpin' ), __( 'Star rating, "Save 20%" badge and "Only 3 left" when stock is low.', 'cartpin' ) ),
			array( __( 'Full design', 'cartpin' ), __( 'Every color, corners, shadow, size and animation. Hide the bar while shoppers scroll down.', 'cartpin' ) ),
			array( __( 'Choose where it shows', 'cartpin' ), __( 'Only in some categories, or never in some categories.', 'cartpin' ) ),
			array( __( 'Sales report', 'cartpin' ), __( 'Taps, products added and sales that came from the bar.', 'cartpin' ) ),
		);
		?>
		<div class="satcbar-card satcbar-pro">
			<div class="satcbar-pro__intro">
				<h2 class="satcbar-card__title"><?php esc_html_e( 'CartPin Pro', 'cartpin' ); ?></h2>
				<p class="satcbar-card__text"><?php esc_html_e( 'Everything in the free plugin, plus tools that turn more visits into sales.', 'cartpin' ); ?></p>
			</div>
			<ul class="satcbar-pro__list">
				<?php foreach ( $features as $feature ) : ?>
					<li>
						<span class="satcbar-pro__name"><?php echo esc_html( $feature[0] ); ?></span>
						<span class="satcbar-pro__desc"><?php echo esc_html( $feature[1] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( Plugin::pro_url( 'settings-pro-tab' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'cartpin' ); ?></a></p>
		</div>
		<?php
	}

	// Building blocks (public so add-ons can use them).

	/**
	 * HTML attributes from an array.
	 *
	 * @param array $attrs Name => value.
	 * @return string
	 */
	public static function attrs( array $attrs ) {
		$html = '';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
		return $html;
	}

	/**
	 * Prints HTML attributes, each one escaped.
	 *
	 * @param array $attrs Name => value.
	 */
	public static function print_attrs( array $attrs ) {
		foreach ( $attrs as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
	}

	/**
	 * Name attribute for a setting.
	 *
	 * @param string $key   Setting key.
	 * @param string $group Form group (add-ons use their own).
	 * @return string
	 */
	public static function name( $key, $group = 'satcbar' ) {
		return $group . '[' . $key . ']';
	}

	/**
	 * Opens a card.
	 *
	 * @param string $title Title.
	 * @param string $text  Optional intro.
	 * @param array  $attrs Extra attributes.
	 */
	public static function card_start( $title, $text = '', array $attrs = array() ) {
		echo '<div class="satcbar-card"';
		self::print_attrs( $attrs );
		echo '>';
		echo '<h2 class="satcbar-card__title">' . esc_html( $title ) . '</h2>';
		if ( $text ) {
			echo '<p class="satcbar-card__text">' . esc_html( $text ) . '</p>';
		}
	}

	/**
	 * Closes a card.
	 */
	public static function card_end() {
		echo '</div>';
	}

	/**
	 * Row wrapper start.
	 *
	 * @param string $key       Setting key.
	 * @param string $label     Label.
	 * @param array  $attrs     Row attributes.
	 * @param bool   $label_for Whether the label points at an input with the key's ID.
	 */
	public static function row_start( $key, $label, array $attrs = array(), $label_for = true ) {
		echo '<div class="satcbar-row"';
		self::print_attrs( $attrs );
		echo '>';
		if ( $label_for ) {
			echo '<label class="satcbar-row__label" for="' . esc_attr( 'satcbar-' . $key ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo '<div class="satcbar-row__label" id="' . esc_attr( 'satcbar-' . $key . '-label' ) . '">' . esc_html( $label ) . '</div>';
		}
		echo '<div class="satcbar-row__control">';
	}

	/**
	 * Row wrapper end with an optional description.
	 *
	 * @param string $desc Description.
	 */
	public static function row_end( $desc = '' ) {
		if ( $desc ) {
			echo '<p class="satcbar-row__desc">' . esc_html( $desc ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * On/off switch.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param bool   $value Value.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function toggle( $key, $label, $value, $desc = '', array $attrs = array(), $group = 'satcbar' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="hidden" name="' . esc_attr( self::name( $key, $group ) ) . '" value="0">';
		echo '<span class="satcbar-switch"><input type="checkbox" role="switch" id="' . esc_attr( 'satcbar-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="1" ' . checked( (bool) $value, true, false ) . ' data-satcbar-watch="' . esc_attr( $key ) . '"><span class="satcbar-switch__track" aria-hidden="true"></span></span>';
		self::row_end( $desc );
	}

	/**
	 * Text input.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $value       Value.
	 * @param string $placeholder Placeholder (usually the default text).
	 * @param string $desc        Description.
	 * @param array  $attrs       Row attributes.
	 * @param string $group       Form group.
	 */
	public static function text( $key, $label, $value, $placeholder = '', $desc = '', array $attrs = array(), $group = 'satcbar' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="text" class="regular-text" id="' . esc_attr( 'satcbar-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" data-satcbar-watch="' . esc_attr( $key ) . '">';
		self::row_end( $desc );
	}

	/**
	 * Number input.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function number( $key, $label, $value, $min, $max, $desc = '', array $attrs = array(), $group = 'satcbar' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="number" class="small-text" id="' . esc_attr( 'satcbar-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( (string) $value ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" data-satcbar-watch="' . esc_attr( $key ) . '">';
		self::row_end( $desc );
	}

	/**
	 * Dropdown.
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param array  $options Value => label.
	 * @param string $desc    Description.
	 * @param array  $attrs   Row attributes.
	 * @param string $group   Form group.
	 */
	public static function select( $key, $label, $value, array $options, $desc = '', array $attrs = array(), $group = 'satcbar' ) {
		self::row_start( $key, $label, $attrs );
		echo '<select id="' . esc_attr( 'satcbar-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" data-satcbar-watch="' . esc_attr( $key ) . '">';
		foreach ( $options as $option => $text ) {
			echo '<option value="' . esc_attr( $option ) . '" ' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		self::row_end( $desc );
	}

	/**
	 * Choice cards (radio buttons).
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param array  $options Value => array( title, description ).
	 * @param array  $attrs   Row attributes.
	 * @param string $group   Form group.
	 */
	public static function choices( $key, $label, $value, array $options, array $attrs = array(), $group = 'satcbar' ) {
		self::row_start( $key, $label, $attrs, false );
		echo '<div class="satcbar-choices" role="radiogroup" aria-labelledby="' . esc_attr( 'satcbar-' . $key . '-label' ) . '">';
		foreach ( $options as $option => $texts ) {
			$id = 'satcbar-' . $key . '-' . $option;
			echo '<label class="satcbar-choices__item" for="' . esc_attr( $id ) . '">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( $option ) . '" ' . checked( (string) $value, (string) $option, false ) . ' data-satcbar-watch="' . esc_attr( $key ) . '">';
			echo '<span class="satcbar-choices__title">' . esc_html( $texts[0] ) . '</span>';
			if ( ! empty( $texts[1] ) ) {
				echo '<span class="satcbar-choices__desc">' . esc_html( $texts[1] ) . '</span>';
			}
			echo '</label>';
		}
		echo '</div>';
		self::row_end();
	}
}
