<?php
/**
 * Pestana de ajustes con los dos modulos.
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Pestana propia dentro de WooCommerce > Ajustes.
 */
class Settings {

    const TAB_ID           = 'celery_shipping_cl';
    const OPT_LOCALIZATION = 'celery_cl_enable_localization';
    const OPT_SHIPPING     = 'celery_cl_enable_shipping';
    const OPT_UNINSTALL    = 'celery_cl_uninstall_behavior';

    /**
     * Registra los hooks.
     *
     * @return void
     */
    public static function init() {
        add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
        add_action( 'woocommerce_settings_tabs_' . self::TAB_ID, array( __CLASS__, 'render_settings' ) );
        add_action( 'woocommerce_update_options_' . self::TAB_ID, array( __CLASS__, 'save_settings' ) );
    }

    /**
     * Anade la pestana.
     *
     * @param array $tabs Pestanas existentes.
     * @return array
     */
    public static function add_tab( $tabs ) {
        $tabs[ self::TAB_ID ] = __( 'Celery Shipping CL', 'celery-shipping-cl' );
        return $tabs;
    }

    /**
     * Campos de la pestana.
     *
     * @return array
     */
    private static function get_fields() {
        return array(
            array(
                'title' => __( 'Celery Shipping CL — Modules', 'celery-shipping-cl' ),
                'type'  => 'title',
                'desc'  => __( 'Turn each module on or off independently. You can use only the localization part (regions and communes) alongside any other shipping plugin.', 'celery-shipping-cl' ),
                'id'    => 'celery_cl_modules',
            ),
            array(
                'title'   => __( 'Localization module', 'celery-shipping-cl' ),
                'desc'    => __( 'Chilean regions and communes in the checkout, with a dependent commune selector. Works with any shipping plugin.', 'celery-shipping-cl' ),
                'id'      => self::OPT_LOCALIZATION,
                'type'    => 'checkbox',
                'default' => 'yes',
            ),
            array(
                'title'   => __( 'Commune shipping module', 'celery-shipping-cl' ),
                'desc'    => __( 'Own shipping method with a per-commune rate, a base cost that covers a given weight, and a surcharge per extra kilo. Turn it off if you use another shipping plugin.', 'celery-shipping-cl' ),
                'id'      => self::OPT_SHIPPING,
                'type'    => 'checkbox',
                'default' => 'yes',
            ),
            array(
                'type' => 'sectionend',
                'id'   => 'celery_cl_modules',
            ),
            array(
                'title' => __( 'Celery Shipping CL — Uninstall', 'celery-shipping-cl' ),
                'type'  => 'title',
                'desc'  => __( 'Choose what happens to your data when this plugin is deleted from Plugins > Installed Plugins.', 'celery-shipping-cl' ),
                'id'    => 'celery_cl_uninstall',
            ),
            array(
                'title'         => __( 'When this plugin is deleted', 'celery-shipping-cl' ),
                'id'            => self::OPT_UNINSTALL,
                'type'          => 'radio',
                'default'       => 'keep',
                'options'       => array(
                    'keep' => __( 'Keep my shipping rates', 'celery-shipping-cl' ),
                    'all'  => __( 'Delete everything, including my shipping rates', 'celery-shipping-cl' ),
                ),
                'desc_at_end'   => true,
                /* translators: the two options above are described here, one after the other. */
                'desc'          => __( '<strong>Keep my shipping rates</strong> (default): only this plugin\'s own settings are removed — that includes the two module toggles above, which go back to their default (both enabled) if you reinstall. Your shipping rates themselves are not touched.<br><strong>Delete everything, including my shipping rates</strong>: this cannot be undone. On top of this plugin\'s own settings, it permanently deletes the base cost, included weight, per-extra-kilo surcharge, and commune list of every shipping zone rate created by this plugin. Orders and customer addresses are never touched.', 'celery-shipping-cl' ),
            ),
            array(
                'type' => 'sectionend',
                'id'   => 'celery_cl_uninstall',
            ),
        );
    }

    /**
     * Pinta los campos.
     *
     * @return void
     */
    public static function render_settings() {
        woocommerce_admin_fields( self::get_fields() );
    }

    /**
     * Guarda los campos.
     *
     * @return void
     */
    public static function save_settings() {
        woocommerce_update_options( self::get_fields() );
    }

    /**
     * Esta activo el modulo de localizacion?
     *
     * @return bool
     */
    public static function localization_enabled() {
        return 'yes' === get_option( self::OPT_LOCALIZATION, 'yes' );
    }

    /**
     * Esta activo el modulo de envio?
     *
     * @return bool
     */
    public static function shipping_enabled() {
        return 'yes' === get_option( self::OPT_SHIPPING, 'yes' );
    }
}
