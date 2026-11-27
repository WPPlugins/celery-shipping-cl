<?php
/**
 * Acceso a los datos de regiones y comunas de Chile.
 *
 * Las regiones NO viven en este plugin: se leen de WooCommerce, que ya trae las
 * 16 con sus codigos ISO. Asi hay una sola fuente de verdad y las traducciones
 * del core se heredan gratis.
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Carga y cachea los datos de Chile.
 */
class Data {

    /**
     * Cache en memoria de las comunas.
     *
     * @var array|null
     */
    private static $communes = null;

    /**
     * Cache en memoria de los alias.
     *
     * @var array|null
     */
    private static $aliases = null;

    /**
     * Cache en memoria del indice inverso (clave normalizada => nombre canonico).
     *
     * @var array|null
     */
    private static $index = null;

    /**
     * Devuelve las 16 regiones de Chile como array( 'CL-XX' => nombre ).
     *
     * @return array
     */
    public static function get_regions() {
        if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->countries ) {
            return array();
        }
        $states = WC()->countries->get_states( 'CL' );
        return is_array( $states ) ? $states : array();
    }

    /**
     * Devuelve todas las comunas agrupadas por codigo de region.
     *
     * @return array
     */
    public static function get_all_communes() {
        if ( null === self::$communes ) {
            $file = CELERY_SHIPPING_CL_PATH . 'data/communes-cl.php';
            self::$communes = is_readable( $file ) ? (array) include $file : array();
        }
        return self::$communes;
    }

    /**
     * Devuelve la tabla de alias.
     *
     * @return array
     */
    private static function get_aliases() {
        if ( null === self::$aliases ) {
            $file = CELERY_SHIPPING_CL_PATH . 'data/aliases-cl.php';
            self::$aliases = is_readable( $file ) ? (array) include $file : array();
        }
        return self::$aliases;
    }

    /**
     * Construye el indice inverso: clave normalizada => nombre canonico.
     *
     * Se cachea con centinela null y se recorre las comunas una sola vez.
     *
     * @return array
     */
    private static function get_index() {
        if ( null === self::$index ) {
            self::$index = array();
            foreach ( self::get_all_communes() as $lista ) {
                foreach ( $lista as $comuna ) {
                    $key = Normalizer::key( $comuna );
                    if ( '' !== $key ) {
                        self::$index[ $key ] = $comuna;
                    }
                }
            }
        }
        return self::$index;
    }

    /**
     * Resuelve un nombre escrito de cualquier forma al nombre canonico.
     *
     * Cubre tres casos a la vez: tildes y mayusculas, variantes historicas de
     * grafia, y texto escrito a mano en el checkout de bloques.
     *
     * @param string $name Nombre tal cual llega.
     * @return string Nombre canonico, o cadena vacia si no es una comuna.
     */
    public static function canonical( $name ) {
        $key = Normalizer::key( $name );
        if ( '' === $key ) {
            return '';
        }

        $index = self::get_index();
        if ( isset( $index[ $key ] ) ) {
            return $index[ $key ];
        }

        $aliases = self::get_aliases();
        return isset( $aliases[ $key ] ) ? $aliases[ $key ] : '';
    }
}
