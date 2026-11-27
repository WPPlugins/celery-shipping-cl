<?php
/**
 * Integracion con el checkout clasico (shortcode).
 *
 * Convierte el campo "Comuna" en un <select> que depende de la region elegida.
 * El JS actualiza las opciones cuando cambia la region, con los datos que se
 * inyectan por wp_localize_script.
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adapta los campos del checkout clasico.
 */
class Checkout {

    /**
     * Registra los hooks.
     *
     * @return void
     */
    public static function init() {
        add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'make_commune_a_select' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
    }

    /**
     * Convierte billing_city y shipping_city en selects, pero solo cuando la
     * direccion de ese grupo es de Chile.
     *
     * WooCommerce arma el formulario una sola vez por carga de pagina y no
     * vuelve a evaluar el "type" del campo cuando el cliente cambia de pais en
     * vivo (solo intercambia el campo "state" entre texto y select). Por eso
     * aqui hay que acertar el pais desde el primer render: convertir el campo
     * para un cliente que no es de Chile lo dejaria con un select obligatorio
     * de una sola opcion vacia, sin forma de escribir su ciudad.
     *
     * @param array $fields Campos del checkout.
     * @return array
     */
    public static function make_commune_a_select( $fields ) {
        foreach ( array( 'billing', 'shipping' ) as $group ) {
            $key = $group . '_city';
            if ( ! isset( $fields[ $group ][ $key ] ) ) {
                continue;
            }

            if ( 'CL' !== self::group_country( $group ) ) {
                continue;
            }

            $fields[ $group ][ $key ]['type']        = 'select';
            $fields[ $group ][ $key ]['options']     = self::commune_options( $group );
            $fields[ $group ][ $key ]['input_class'] = array( 'celery-cl-commune', 'wc-enhanced-select' );
            $fields[ $group ][ $key ]['class']       = self::field_classes(
                isset( $fields[ $group ][ $key ]['class'] ) ? $fields[ $group ][ $key ]['class'] : array()
            );
        }
        return $fields;
    }

    /**
     * Clases del contenedor del campo, conservando las que ya trae.
     *
     * OJO: aqui NO se puede pisar el array. WooCommerce le pone al campo
     * "city" las clases array( 'form-row-wide', 'address-field' ) (ver
     * WC_Countries::get_default_address_fields()), y 'address-field' es la
     * unica por la que el checkout engancha el recalculo del envio al cambiar
     * un <select> de direccion:
     *
     *     // woocommerce/assets/js/frontend/checkout.js
     *     this.$checkout_form.on( 'change', '.address-field select', this.input_changed );
     *
     * Sin esa clase, elegir una comuna no dispara update_checkout y el total
     * de envio se queda con el valor anterior. Por eso se conservan las clases
     * existentes y solo se anaden las que falten.
     *
     * @param array|string $actuales Clases que ya trae el campo.
     * @return array
     */
    private static function field_classes( $actuales ) {
        $clases = array();
        foreach ( (array) $actuales as $clase ) {
            $clase = is_scalar( $clase ) ? trim( (string) $clase ) : '';
            if ( '' !== $clase && ! in_array( $clase, $clases, true ) ) {
                $clases[] = $clase;
            }
        }

        if ( ! in_array( 'address-field', $clases, true ) ) {
            $clases[] = 'address-field';
        }

        // El ancho completo solo se impone si nadie ha decidido otro. Un tema
        // que ponga 'form-row-first' sabe mejor que nosotros como quiere su
        // formulario, y anadirle 'form-row-wide' encima lo descuadraria.
        foreach ( $clases as $clase ) {
            if ( 0 === strpos( $clase, 'form-row-' ) ) {
                return $clases;
            }
        }
        $clases[] = 'form-row-wide';

        return $clases;
    }

    /**
     * Pais de la direccion del grupo indicado ('billing' o 'shipping').
     *
     * WC()->customer puede no existir en ciertos contextos (admin temprano,
     * peticiones que corren antes de que WooCommerce lo inicialice), asi que
     * cualquier ausencia de dato cae al pais base de la tienda.
     *
     * @param string $group 'billing' o 'shipping'.
     * @return string Codigo de pais ISO de dos letras, o cadena vacia si no
     *                hay forma de determinarlo.
     */
    private static function group_country( $group ) {
        $customer = self::get_customer();
        if ( $customer ) {
            $getter  = 'get_' . $group . '_country';
            $country = method_exists( $customer, $getter ) ? $customer->$getter() : '';
            if ( ! empty( $country ) ) {
                return $country;
            }
        }

        if ( function_exists( 'WC' ) && WC() && WC()->countries ) {
            return WC()->countries->get_base_country();
        }

        return '';
    }

    /**
     * Opciones del select de comuna para el grupo indicado.
     *
     * Siempre empieza con el placeholder. Si la direccion guardada tiene una
     * region, solo se listan las comunas de esa region (asi el valor guardado
     * tiene su opcion y sale seleccionado). Si no hay region guardada, se
     * listan todas las comunas de las 16 regiones: el JS acotara la lista en
     * cuanto corra en el navegador.
     *
     * @param string $group 'billing' o 'shipping'.
     * @return array
     */
    private static function commune_options( $group ) {
        $options = array( '' => __( 'Select a commune', 'celery-shipping-cl' ) );

        foreach ( self::group_communes( $group ) as $nombre ) {
            $options[ $nombre ] = $nombre;
        }

        return $options;
    }

    /**
     * Comunas candidatas para el select del grupo indicado.
     *
     * @param string $group 'billing' o 'shipping'.
     * @return array Lista de nombres de comuna.
     */
    private static function group_communes( $group ) {
        $todas = Data::get_all_communes();

        $customer = self::get_customer();
        $region   = '';
        if ( $customer ) {
            $getter = 'get_' . $group . '_state';
            $region = method_exists( $customer, $getter ) ? $customer->$getter() : '';
        }

        if ( $region && isset( $todas[ $region ] ) ) {
            return $todas[ $region ];
        }

        $comunas = array();
        foreach ( $todas as $lista ) {
            $comunas = array_merge( $comunas, $lista );
        }
        return $comunas;
    }

    /**
     * Devuelve WC()->customer, o null si no esta disponible todavia.
     *
     * @return \WC_Customer|null
     */
    private static function get_customer() {
        if ( function_exists( 'WC' ) && WC() && WC()->customer ) {
            return WC()->customer;
        }
        return null;
    }

    /**
     * Encola el JS con las comunas inyectadas.
     *
     * @return void
     */
    public static function enqueue_assets() {
        if ( ! function_exists( 'is_checkout' ) ) {
            return;
        }
        if ( ! is_checkout() && ! is_account_page() && ! is_wc_endpoint_url( 'edit-address' ) ) {
            return;
        }

        wp_enqueue_script(
            'celery-cl-commune-select',
            CELERY_SHIPPING_CL_URL . 'assets/js/commune-select.js',
            array( 'jquery' ),
            CELERY_SHIPPING_CL_VERSION,
            true
        );

        wp_localize_script(
            'celery-cl-commune-select',
            'CeleryShippingCL',
            array(
                'communes'    => Data::get_all_communes(),
                'placeholder' => __( 'Select a commune', 'celery-shipping-cl' ),
            )
        );

        wp_register_style( 'celery-cl-inline', false, array(), CELERY_SHIPPING_CL_VERSION );
        wp_enqueue_style( 'celery-cl-inline' );
        wp_add_inline_style( 'celery-cl-inline', '.celery-cl-commune{min-width:100%;}' );
    }
}
