<?php
/**
 * Plugin Name:       Celery Shipping – Comunas de Chile y Envíos Personalizados
 * Plugin URI:        https://celeryagency.com
 * Description:       Chilean regions and the 346 communes in the WooCommerce checkout, plus a shipping method that charges per commune with an included weight and a per-extra-kilo surcharge.
 * Version:           1.0.0
 * Author:            Celery Software LLC
 * Author URI:        https://celeryagency.com/
 * License:           GPLv3
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       celery-shipping-cl
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to:   11.1
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CELERY_SHIPPING_CL_VERSION', '1.0.0' );
define( 'CELERY_SHIPPING_CL_FILE', __FILE__ );
define( 'CELERY_SHIPPING_CL_PATH', plugin_dir_path( __FILE__ ) );
define( 'CELERY_SHIPPING_CL_URL', plugin_dir_url( __FILE__ ) );

require_once CELERY_SHIPPING_CL_PATH . 'includes/class-normalizer.php';
require_once CELERY_SHIPPING_CL_PATH . 'includes/class-data.php';
require_once CELERY_SHIPPING_CL_PATH . 'includes/class-settings.php';
require_once CELERY_SHIPPING_CL_PATH . 'includes/class-locale.php';
require_once CELERY_SHIPPING_CL_PATH . 'includes/class-checkout.php';

/**
 * Declara compatibilidad con HPOS y con el checkout de bloques.
 *
 * Lo de bloques es una declaracion de que el plugin no los rompe, no de que
 * pinte el selector de comunas en ellos: ahi la comuna queda como texto libre
 * y la tarifa la encuentra igual gracias a la normalizacion.
 */
add_action(
    'before_woocommerce_init',
    function () {
        if ( class_exists( FeaturesUtil::class ) ) {
            FeaturesUtil::declare_compatibility( 'custom_order_tables', CELERY_SHIPPING_CL_FILE, true );
            FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CELERY_SHIPPING_CL_FILE, true );
        }
    }
);

/**
 * Nota sobre las traducciones (no hay codigo aqui a proposito).
 *
 * Hasta la ronda de arreglo de Plugin Check de 2026-09, aqui vivia
 * load_textdomain(), enganchada a 'init', que llamaba a
 * load_plugin_textdomain( 'celery-shipping-cl', false, ... . '/languages' ).
 * Se quito porque Plugin Check la marca como desaconsejada desde WordPress
 * 4.6: para un plugin alojado en el directorio de wordpress.org, WordPress
 * carga las traducciones el solo, sin que el plugin llame a nada.
 *
 * Ese "las carga solo" tiene una condicion tecnica que vale la pena dejar
 * escrita: WordPress las carga via
 * _load_textdomain_just_in_time() (wp-includes/l10n.php), que solo mira
 * dentro de wp-content/languages/plugins/ -la carpeta donde
 * translate.wordpress.org deja los .mo que traduce la comunidad-. Esa
 * funcion NUNCA mira dentro de languages/ del propio plugin.
 *
 * O sea: mientras este plugin dependa solo de las traducciones de
 * translate.wordpress.org, no hace falta ninguna llamada aqui, y por eso se
 * quito. Pero si en el futuro se decide DISTRIBUIR un .mo propio dentro del
 * ZIP del plugin (en vez de depender de translate.wordpress.org) -por
 * ejemplo para traducciones que aun no llegaron a la plataforma-, ese .mo en
 * languages/ jamas se cargaria sin volver a anadir explicitamente
 * load_plugin_textdomain() aqui, aceptando de nuevo el aviso de Plugin
 * Check a cambio de que esa traduccion funcione.
 */

/**
 * Arranca el plugin cuando WooCommerce esta disponible.
 *
 * @return void
 */
function boot() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', __NAMESPACE__ . '\\notice_sin_woocommerce' );
        return;
    }

    Settings::init();

    if ( Settings::localization_enabled() ) {
        Locale::init();
        Checkout::init();
    }

    if ( Settings::shipping_enabled() ) {
        add_action( 'woocommerce_shipping_init', __NAMESPACE__ . '\\load_shipping_method' );
        add_filter( 'woocommerce_shipping_methods', __NAMESPACE__ . '\\register_shipping_method' );
        add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_admin_assets' );
    }

    add_action( 'admin_notices', __NAMESPACE__ . '\\notice_plugin_incompatible' );

    // Los enlaces de la fila del plugin se registran aqui, dentro de la rama que
    // ya comprobo que WooCommerce esta activo: los dos apuntan a pantallas suyas
    // y sin el llevarian a un 404.
    add_filter(
        'plugin_action_links_' . plugin_basename( CELERY_SHIPPING_CL_FILE ),
        __NAMESPACE__ . '\\plugin_action_links'
    );
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot' );

/**
 * Anade los atajos de configuracion a la fila del plugin.
 *
 * Son dos porque la configuracion vive en dos sitios distintos: la pestana
 * propia enciende y apaga los modulos, pero la tarifa por comuna se configura
 * dentro de una zona de envio.
 *
 * @param array $links Enlaces existentes de la fila.
 * @return array
 */
function plugin_action_links( $links ) {
    $propios = array(
        sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . Settings::TAB_ID ) ),
            esc_html__( 'Settings', 'celery-shipping-cl' )
        ),
        sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ),
            esc_html__( 'Shipping', 'celery-shipping-cl' )
        ),
    );

    return array_merge( $propios, (array) $links );
}

/**
 * Carga la clase del metodo de envio.
 *
 * @return void
 */
function load_shipping_method() {
    require_once CELERY_SHIPPING_CL_PATH . 'includes/class-shipping-method.php';
}

/**
 * Registra el metodo de envio en WooCommerce.
 *
 * @param array $methods Metodos existentes.
 * @return array
 */
function register_shipping_method( $methods ) {
    $methods['celery_shipping_cl_commune'] = __NAMESPACE__ . '\\Shipping_Method';
    return $methods;
}

/**
 * Encola el CSS y JS del buscador de comunas en la pantalla de ajustes de
 * WooCommerce, donde vive el modal de la zona de envio.
 *
 * No se puede encolar desde dentro de generate_celery_commune_picker_html():
 * WooCommerce pinta ese campo dentro de una respuesta de admin-ajax.php (ver
 * WC_AJAX::shipping_zone_add_method() y
 * WC_AJAX::shipping_zone_methods_save_settings(), que llaman a
 * WC_Shipping_Zone::get_shipping_methods()), y ahi wp_print_footer_scripts()
 * nunca corre: un wp_enqueue_* alli adentro es un no-op silencioso. Encolando
 * aqui, en la carga normal de la pagina de ajustes, el CSS y el JS ya estan
 * disponibles cuando el modal se inserta despues en el DOM via AJAX.
 *
 * @param string $hook Pantalla de administracion actual.
 * @return void
 */
function enqueue_admin_assets( $hook ) {
    if ( 'woocommerce_page_wc-settings' !== $hook ) {
        return;
    }

    // Cada asset usa su propia fecha como version. Durante el desarrollo el
    // plugin puede seguir en 1.0.0 mientras cambian estos archivos; usar solo
    // la version del plugin dejaba al navegador mezclando HTML nuevo con CSS
    // o JS antiguos y rompia el colapso del selector.
    $css_file    = CELERY_SHIPPING_CL_PATH . 'assets/css/admin-commune-picker.css';
    $js_file     = CELERY_SHIPPING_CL_PATH . 'assets/js/admin-commune-picker.js';
    $css_version = is_file( $css_file ) ? (string) filemtime( $css_file ) : CELERY_SHIPPING_CL_VERSION;
    $js_version  = is_file( $js_file ) ? (string) filemtime( $js_file ) : CELERY_SHIPPING_CL_VERSION;

    wp_enqueue_style(
        'celery-cl-commune-picker',
        CELERY_SHIPPING_CL_URL . 'assets/css/admin-commune-picker.css',
        array(),
        $css_version
    );
    wp_enqueue_script(
        'celery-cl-commune-picker',
        CELERY_SHIPPING_CL_URL . 'assets/js/admin-commune-picker.js',
        array( 'jquery' ),
        $js_version,
        true
    );
}

/**
 * Limita los avisos a pantallas relacionadas y usuarios que pueden actuar.
 *
 * @param bool $include_settings Permite tambien los ajustes del plugin/envio.
 * @return bool
 */
function can_show_admin_notice( $include_settings = false ) {
    $screen = get_current_screen();
    if ( ! $screen ) {
        return false;
    }

    if ( 'plugins' === $screen->id ) {
        return current_user_can( 'activate_plugins' );
    }

    if ( ! $include_settings || 'woocommerce_page_wc-settings' !== $screen->id || ! current_user_can( 'manage_woocommerce' ) ) {
        return false;
    }

    // Solo se consulta la pestana para decidir si pintar un aviso; no guarda datos.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

    return Settings::TAB_ID === $tab || ( 'shipping' === $tab && Settings::shipping_enabled() );
}

/**
 * Aviso cuando falta WooCommerce.
 *
 * Es notice-warning y no notice-error a proposito: el plugin no rompe nada por
 * no arrancar, simplemente no hace nada. Ver la nota sobre 'Requires Plugins'
 * en el plugin de Colombia.
 *
 * @return void
 */
function notice_sin_woocommerce() {
    if ( class_exists( 'WooCommerce' ) || ! can_show_admin_notice() ) {
        return;
    }

    echo '<div class="notice notice-warning"><p>';
    echo esc_html__( 'Celery Shipping CL needs WooCommerce to be installed and active.', 'celery-shipping-cl' );
    echo '</p></div>';
}

/**
 * Aviso si hay otro plugin que reemplaza las regiones de Chile.
 *
 * "Comunas de Chile para WooCommerce" mete las 346 comunas en el campo de
 * estado, que es donde nosotros esperamos la region. Con los dos activos el
 * selector dependiente se queda sin regiones que filtrar.
 *
 * @return void
 */
function notice_plugin_incompatible() {
    if ( ! can_show_admin_notice( true ) || ( ! Settings::localization_enabled() && ! Settings::shipping_enabled() ) ) {
        return;
    }

    // is_plugin_active() vive en wp-admin/includes/plugin.php y no siempre esta
    // cargada: en admin-ajax, por ejemplo, no lo esta. Sin esta linea, un fatal.
    if ( ! function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    if ( ! is_plugin_active( 'comunas-de-chile-para-woocommerce/woocommerce-comunas.php' ) ) {
        return;
    }
    echo '<div class="notice notice-warning"><p>';
    if ( Settings::localization_enabled() ) {
        echo esc_html__(
            'Celery Shipping CL: the plugin "Comunas de Chile para WooCommerce" replaces the Chilean regions with communes, which breaks the dependent commune selector. Please keep only one of the two active.',
            'celery-shipping-cl'
        );
    } else {
        echo esc_html__(
            'Celery Shipping CL: the plugin "Comunas de Chile para WooCommerce" replaces the Chilean regions with communes, which can prevent region-based shipping zones from matching. Please keep only one of the two active.',
            'celery-shipping-cl'
        );
    }
    echo '</p></div>';
}
