<?php
/**
 * Etiquetas de los campos de direccion para Chile.
 *
 * OJO: aqui NO se registran estados. WooCommerce ya trae las 16 regiones de
 * Chile con sus codigos ISO ('CL-VS', 'CL-RM', ...) y pisarlas solo traeria
 * problemas: si alguien desactiva el plugin, las direcciones guardadas se
 * quedarian con un codigo que WooCommerce no reconoce.
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Ajusta el locale de direcciones de CL.
 */
class Locale {

    /**
     * Registra los hooks.
     *
     * @return void
     */
    public static function init() {
        add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'country_locale' ) );
    }

    /**
     * Etiquetas y orden de los campos de direccion en Chile.
     *
     * OJO, LO IMPORTANTE: aqui se FUSIONA, no se asigna. Chile si tiene locale
     * propio en WooCommerce (WC_Countries::get_country_locale(), entrada 'CL'):
     *
     *     'CL' => array(
     *         'city'     => array( 'required' => true ),
     *         'postcode' => array(
     *             'required' => false,
     *             // Hidden for stores within Chile.
     *             'hidden'   => 'CL' === $this->get_base_country(),
     *         ),
     *         'state'    => array( 'label' => __( 'Region', 'woocommerce' ) ),
     *     ),
     *
     * Un $locale['CL'] = array( ... ) borraba todo eso. Se perdia sobre todo
     * el 'hidden' del codigo postal, y sin el address-i18n.js deja de
     * ocultarlo: instalar el plugin hacia reaparecer en las tiendas chilenas
     * un campo que el core ya escondia bien.
     *
     * Tampoco se pisa la etiqueta del campo "state". El core ya la pone como
     * __( 'Region', 'woocommerce' ), que en una tienda en es_CL SI viene
     * traducida; la nuestra vive en un dominio que hoy no tiene ningun .po ni
     * .mo, ni traducciones en wordpress.org, asi que el checkout chileno
     * acababa diciendo "Region" en ingles. Heredar la del core era, ademas, el
     * motivo declarado de usar sus regiones.
     *
     * Del campo "state" se conserva solo la prioridad. Sin ella vuelve a la
     * del core (80) y la Region acabaria pintandose DESPUES de la Comuna, que
     * es el campo que depende de ella:
     *
     *     con prioridad:  ... pais > region > direccion > comuna > ...
     *     sin prioridad:  ... pais > direccion > comuna > ... > region
     *
     * El codigo postal existe en Chile (siete digitos) pero el comercio no lo
     * usa, asi que deja de ser obligatorio.
     *
     * @param array $locale Locales por pais.
     * @return array
     */
    public static function country_locale( $locale ) {
        $propio = array(
            'CL' => array(
                'state'    => array(
                    // Solo la prioridad: la etiqueta y la obligatoriedad las
                    // pone el core, y las suyas son mejores que las nuestras.
                    'priority' => 40,
                ),
                'city'     => array(
                    'label'    => __( 'Commune', 'celery-shipping-cl' ),
                    'required' => true,
                    'priority' => 50,
                ),
                'postcode' => array(
                    'required' => false,
                    'priority' => 65,
                ),
            ),
        );

        return array_replace_recursive( (array) $locale, $propio );
    }
}
