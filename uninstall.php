<?php
/**
 * Limpieza al desinstalar Celery Shipping CL.
 *
 * WordPress incluye este archivo automaticamente cuando el usuario borra el
 * plugin desde Plugins > Plugins instalados (nunca al solo desactivarlo).
 * No hace falta register_uninstall_hook(): el nombre de archivo basta.
 *
 * Que se borra siempre (sin importar el ajuste del usuario):
 * - Las opciones propias del plugin: los dos interruptores de modulos y el
 *   ajuste de comportamiento de desinstalacion.
 *
 * Que se borra solo si el ajuste de desinstalacion vale 'all':
 * - Cada opcion de instancia de tarifa
 *   (woocommerce_celery_shipping_cl_commune_{instance_id}_settings).
 * - Las filas de wp_woocommerce_shipping_zone_methods cuyo method_id sea
 *   'celery_shipping_cl_commune'.
 * Los pedidos y las direcciones de los clientes no se tocan nunca: este
 * plugin no guarda nada en ellos, solo lee de ahi.
 *
 * La logica vive en funciones globales con prefijo, guardadas detras de
 * function_exists(), para poder incluir este archivo desde una prueba con
 * dobles de get_option()/delete_option()/$wpdb/is_multisite() ya cargados,
 * sin que WordPress dependa de nada distinto a lo que hace hoy.
 *
 * @package CeleryShippingCL
 */

// Guarda obligatoria: sin esta constante, jamas se ejecuta nada de este
// archivo. La define WordPress justo antes de incluirlo.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! function_exists( 'celery_shipping_cl_uninstall_cleanup_site' ) ) {
    /**
     * Limpia los datos del plugin en el sitio actual (el activo en este
     * momento: en multisitio, el que haya dejado switch_to_blog()).
     *
     * @return void
     */
    function celery_shipping_cl_uninstall_cleanup_site() {
        global $wpdb;

        // Se lee ANTES de borrar la propia opcion: es la que decide si el
        // resto de la limpieza (las tarifas) tambien corre.
        $comportamiento = get_option( 'celery_cl_uninstall_behavior', 'keep' );

        // Las opciones propias del plugin se borran siempre.
        delete_option( 'celery_cl_enable_localization' );
        delete_option( 'celery_cl_enable_shipping' );
        delete_option( 'celery_cl_uninstall_behavior' );

        if ( 'all' !== $comportamiento ) {
            // 'keep' (o cualquier valor inesperado): las tarifas quedan
            // intactas. Reinstalar el plugin las recupera tal cual estaban.
            return;
        }

        // A partir de aqui, borrado irreversible de las tarifas.

        // Una opcion por cada instancia de tarifa configurada en cualquier
        // zona de envio. El patron sale de
        // WC_Shipping_Method::get_instance_option_key(): plugin_id
        // ('woocommerce_') + id del metodo + '_' + instance_id + '_settings'.
        $patron_like = $wpdb->esc_like( 'woocommerce_celery_shipping_cl_commune_' ) . '%' . $wpdb->esc_like( '_settings' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No existe una API de WordPress para borrar opciones por patron LIKE (delete_option() solo borra por nombre exacto), y el cacheo no aplica: esto corre en la desinstalacion, no en una lectura.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}options WHERE option_name LIKE %s",
                $patron_like
            )
        );

        // Las filas que registran el metodo dentro de cada zona de envio.
        // El filtro por method_id es lo que evita llevarse por delante las
        // tarifas de flat_rate, free_shipping o cualquier otro plugin.
        //
        // Si existe una funcion de WooCommerce para esto:
        // WC_Shipping_Zone::delete_shipping_method( $instance_id ). No se usa
        // por dos motivos, no porque falte una API:
        // 1. Borra un instance_id a la vez, no "todas las filas con este
        //    method_id": habria que cargar WC_Shipping_Zones::get_zones(),
        //    recorrer cada zona, y dentro de cada una encontrar los metodos
        //    que sean nuestros antes de poder borrar nada.
        // 2. Eso exige que WC_Shipping_Zones y WC_Shipping_Zone esten
        //    cargadas, y en una desinstalacion eso no esta garantizado -es
        //    justo lo que ya reconoce el class_exists( 'WC_Cache_Helper' )
        //    de mas abajo, para esa misma clase de WooCommerce.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- El equivalente de WooCommerce (WC_Shipping_Zone::delete_shipping_method()) exige recorrer zona por zona con las clases de WooCommerce ya cargadas, cosa que la desinstalacion no garantiza; y el cacheo no aplica: esto corre en la desinstalacion, no en una lectura.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id = %s",
                'celery_shipping_cl_commune'
            )
        );

        // Sin esto, WooCommerce podria seguir sirviendo las tarifas borradas
        // desde su cache de envios hasta que algo mas invalide la version.
        if ( class_exists( 'WC_Cache_Helper' ) ) {
            \WC_Cache_Helper::get_transient_version( 'shipping', true );
        }
    }
}

if ( ! function_exists( 'celery_shipping_cl_uninstall_run' ) ) {
    /**
     * Punto de entrada. En multisitio, recorre todos los sitios de la red: el
     * ajuste de desinstalacion es por sitio, asi que get_option() se lee
     * dentro del bucle, sitio por sitio, igual que $wpdb->prefix.
     *
     * @return void
     */
    function celery_shipping_cl_uninstall_run() {
        if ( ! is_multisite() ) {
            celery_shipping_cl_uninstall_cleanup_site();
            return;
        }

        // 'number' => 0 es obligatorio: WP_Site_Query trae 'number' => 100
        // por defecto (includes/class-wp-site-query.php), y sin este
        // parametro una red con mas de 100 sitios se queda, en silencio,
        // sin limpiar el resto.
        $ids_de_sitios = get_sites(
            array(
                'fields'  => 'ids',
                'number'  => 0,
            )
        );

        foreach ( $ids_de_sitios as $id_de_sitio ) {
            switch_to_blog( $id_de_sitio );
            try {
                celery_shipping_cl_uninstall_cleanup_site();
            } finally {
                // Si la limpieza de un sitio revienta, igual hay que volver
                // al sitio principal antes de seguir con el siguiente (o de
                // terminar): dejar $wpdb apuntando a un sitio ajeno seria
                // peor que el error original.
                restore_current_blog();
            }
        }
    }
}

celery_shipping_cl_uninstall_run();
