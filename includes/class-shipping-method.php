<?php
/**
 * Metodo de envio "Celery — Envio por Comuna".
 *
 * Se anade dentro de una Zona de envio. Solo aplica cuando la comuna de destino
 * esta en su lista y el paquete no supera el peso maximo.
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Tarifa por comuna con peso incluido y recargo por kilo.
 */
class Shipping_Method extends \WC_Shipping_Method {

    /**
     * Constructor.
     *
     * @param int $instance_id Id de la instancia dentro de la zona.
     */
    public function __construct( $instance_id = 0 ) {
        $this->id                 = 'celery_shipping_cl_commune';
        $this->instance_id        = absint( $instance_id );
        $this->method_title       = __( 'Celery — Commune shipping', 'celery-shipping-cl' );
        $this->method_description = __( 'Rate for specific communes of Chile, with a base cost that covers a given weight and a surcharge per extra kilo.', 'celery-shipping-cl' );
        $this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

        $this->init();
    }

    /**
     * Inicializa los ajustes.
     *
     * @return void
     */
    public function init() {
        $this->init_instance_form_fields();
        $this->init_settings();

        $this->title      = $this->get_option( 'title', __( 'Shipping', 'celery-shipping-cl' ) );
        $this->tax_status = $this->get_option( 'tax_status', 'taxable' );

        add_action(
            'woocommerce_update_options_shipping_' . $this->id,
            array( $this, 'process_admin_options' )
        );
    }

    /**
     * Campos de configuracion de la instancia.
     *
     * @return void
     */
    public function init_instance_form_fields() {
        $unidad = get_option( 'woocommerce_weight_unit', 'kg' );

        $this->instance_form_fields = array(
            'title'           => array(
                'title'       => __( 'Title', 'celery-shipping-cl' ),
                'type'        => 'text',
                'description' => __( 'Name the customer sees at checkout.', 'celery-shipping-cl' ),
                'default'     => __( 'Home delivery', 'celery-shipping-cl' ),
                'desc_tip'    => true,
            ),
            'cost'            => array(
                'title'             => __( 'Base cost (CLP)', 'celery-shipping-cl' ),
                'type'              => 'text',
                'class'             => 'wc-shipping-modal-price',
                'description'       => __( 'Shipping cost, without taxes, that already covers the "Included weight". For example 3990 for the first 5 kg. Leave it empty and the rate is not offered at all; enter 0 to offer free shipping on purpose.', 'celery-shipping-cl' ),
                // Vacio, no '0': ver la nota de calculate_shipping(). Un metodo
                // recien anadido y guardado sin tocar no debe regalar el envio a
                // toda la zona.
                'default'           => '',
                'desc_tip'          => true,
                'sanitize_callback' => array( $this, 'sanitize_cost_field' ),
            ),
            'included_weight' => array(
                /* translators: %s: weight unit, for example kg. */
                'title'             => sprintf( __( 'Included weight (%s)', 'celery-shipping-cl' ), $unidad ),
                'type'              => 'number',
                'description'       => __( 'Weight already covered by the base cost. Above it, the surcharge per extra kilo applies. Use 0 for no included weight: the surcharge then applies from the first kilo. To make the base cost cover any weight, leave "Price per extra kilo" at 0 instead.', 'celery-shipping-cl' ),
                'default'           => '0',
                'desc_tip'          => true,
                'custom_attributes' => array( 'min' => '0', 'step' => '0.01' ),
                'sanitize_callback' => array( $this, 'sanitize_weight_field' ),
            ),
            'extra_kg_cost'   => array(
                'title'             => __( 'Price per extra kilo (CLP)', 'celery-shipping-cl' ),
                'type'              => 'text',
                'class'             => 'wc-shipping-modal-price',
                'description'       => __( 'Cost for every kilo above the included weight, rounded up. Leave it at 0 to charge no surcharge.', 'celery-shipping-cl' ),
                'default'           => '0',
                'desc_tip'          => true,
                'sanitize_callback' => array( $this, 'sanitize_cost_field' ),
            ),
            'communes'        => array(
                'title'       => __( 'Communes', 'celery-shipping-cl' ),
                'type'        => 'celery_commune_picker',
                'description' => __( 'This rate is only offered when the destination commune is on this list. Leave it empty to apply to the whole zone.', 'celery-shipping-cl' ),
                'default'     => array(),
            ),
            'max_weight'      => array(
                /* translators: %s: weight unit, for example kg. */
                'title'             => sprintf( __( 'Maximum weight (%s)', 'celery-shipping-cl' ), $unidad ),
                'type'              => 'number',
                'description'       => __( 'Hard limit: if the order goes above this weight the rate is NOT offered. Useful to force a quote. Use 0 for no limit.', 'celery-shipping-cl' ),
                'default'           => '0',
                'desc_tip'          => true,
                'custom_attributes' => array( 'min' => '0', 'step' => '0.01' ),
                'sanitize_callback' => array( $this, 'sanitize_weight_field' ),
            ),
            'tax_status'      => array(
                'title'   => __( 'Tax status', 'celery-shipping-cl' ),
                'type'    => 'select',
                'default' => 'taxable',
                'options' => array(
                    'taxable' => __( 'Taxable', 'celery-shipping-cl' ),
                    'none'    => _x( 'None', 'Tax status', 'celery-shipping-cl' ),
                ),
            ),
        );
    }

    /**
     * Pinta el campo personalizado de comunas.
     *
     * WooCommerce llama solo a generate_<type>_html para los tipos propios.
     *
     * @param string $key  Clave del campo.
     * @param array  $data Definicion del campo.
     * @return string
     */
    public function generate_celery_commune_picker_html( $key, $data ) {
        // Los campos personalizados deben aportar los valores que espera
        // WC_Settings_API::get_description_html(), igual que los tipos nativos.
        $data = array_merge( array( 'title' => '', 'description' => '', 'desc_tip' => false ), $data );

        $field_key   = $this->get_field_key( $key );
        $seleccion   = (array) $this->get_option( $key, array() );
        $por_region  = Data::get_all_communes();
        $regiones    = Data::get_regions();

        // El CSS y el JS de este campo NO se encolan aqui: WooCommerce pinta
        // este HTML dentro de una respuesta de admin-ajax.php (el modal de
        // ajustes de la zona de envio), donde wp_print_footer_scripts() nunca
        // corre y un wp_enqueue_* aqui adentro es un no-op silencioso. Se
        // encolan en la carga normal de la pagina de ajustes, ver
        // enqueue_admin_assets() en celery-shipping-cl.php.

        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label><?php echo wp_kses_post( $data['title'] ); ?></label>
            </th>
            <td class="forminp">
                <div class="celery-cl-picker" data-field="<?php echo esc_attr( $field_key ); ?>">
                    <input type="text" class="celery-cl-search"
                        placeholder="<?php esc_attr_e( 'Search a commune…', 'celery-shipping-cl' ); ?>" />
                    <p class="celery-cl-count">
                        <span class="celery-cl-selected"><?php echo count( $seleccion ); ?></span>
                        <?php esc_html_e( 'selected', 'celery-shipping-cl' ); ?>
                        <a href="#" class="celery-cl-clear"><?php esc_html_e( 'Clear all', 'celery-shipping-cl' ); ?></a>
                    </p>
                    <div class="celery-cl-list">
                        <?php
                        // Casilla oculta que garantiza que el campo siempre viaje en el
                        // POST, tambien cuando el comerciante desmarca todas las comunas.
                        // Sin ella el navegador no envia nada, WooCommerce pasa null
                        // (WC_Settings_API::get_field_value()) y
                        // validate_celery_commune_picker_field() conservaba la lista
                        // anterior: "Clear all" no se podia guardar nunca. Con esto,
                        // "ninguna marcada" llega como array( '' ), el saneador descarta
                        // la cadena vacia y devuelve array() de verdad.
                        ?>
                        <input type="hidden" name="<?php echo esc_attr( $field_key ); ?>[]" value="" />
                        <?php foreach ( $por_region as $code => $comunas ) : ?>
                            <?php $nombre_region = isset( $regiones[ $code ] ) ? $regiones[ $code ] : $code; ?>
                            <div class="celery-cl-region" data-region="<?php echo esc_attr( $code ); ?>">
                                <?php
                                // Cabecera como <div>, no <p>: dentro del modal de
                                // WooCommerce, "article p" trae margin: 1.5em 0 (ver
                                // .wc-backbone-modal-main en su admin.css), y esa regla
                                // por etiqueta gana por especificidad al margin:0 de esta
                                // hoja. El resultado era una banda en blanco del alto del
                                // margen debajo de cada cabecera. Un <div> no tiene ese
                                // problema porque WooCommerce no estiliza "article div".
                                ?>
                                <div class="celery-cl-region-head">
                                    <span class="celery-cl-toggle">&#9656;</span>
                                    <?php
                                    // El <strong> con el nombre de la region va FUERA del
                                    // <label>. Dentro, clicarlo marcaba las comunas de la
                                    // region entera por la semantica nativa del label,
                                    // cuando lo que el comerciante queria era desplegarla.
                                    // Como el <label> se queda sin texto, la casilla lleva
                                    // su nombre accesible en aria-label.
                                    ?>
                                    <label>
                                        <input type="checkbox" class="celery-cl-all"
                                            aria-label="<?php
                                            /* translators: %s: name of a Chilean region. */
                                            echo esc_attr( sprintf( __( 'Select every commune in %s', 'celery-shipping-cl' ), $nombre_region ) );
                                            ?>" />
                                    </label>
                                    <strong><?php echo esc_html( $nombre_region ); ?></strong>
                                    <span class="celery-cl-region-count"></span>
                                </div>
                                <?php
                                // El estado inicial se conserva tambien en linea como
                                // defensa ante una hoja antigua en cache. Este HTML llega
                                // por AJAX y puede ser mas nuevo que el CSS ya cargado por
                                // el navegador; sin el fallback, todas las comunas quedan
                                // visibles hasta que se purga la cache.
                                ?>
                                <div class="celery-cl-communes" style="display:none;">
                                    <?php foreach ( $comunas as $comuna ) : ?>
                                        <label>
                                            <input type="checkbox"
                                                name="<?php echo esc_attr( $field_key ); ?>[]"
                                                value="<?php echo esc_attr( $comuna ); ?>"
                                                <?php checked( in_array( $comuna, $seleccion, true ) ); ?> />
                                            <?php echo esc_html( $comuna ); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    /**
     * Sanea el valor enviado del campo de comunas.
     *
     * WooCommerce llama solo a validate_<type>_field para los tipos propios.
     *
     * Vaciar la lista de comunas equivale a "aplica a toda la zona", asi que
     * esta funcion nunca la vacia por accidente: un valor que no llega como
     * array -el campo no viajo en el POST, o llego malformado- conserva la
     * lista anterior, y un nombre que no resuelve a una comuna real se
     * descarta con un aviso en vez de desaparecer en silencio.
     *
     * Vaciarla a proposito SI se puede, y ese es justamente el motivo de la
     * casilla oculta que generate_celery_commune_picker_html() emite antes del
     * bucle de regiones: con todas las casillas desmarcadas el valor llega
     * como array( '' ), el bucle de abajo descarta la cadena vacia y la
     * funcion devuelve array(). Sin esa casilla el navegador no enviaba nada,
     * el valor llegaba como null y "Clear all" no se guardaba jamas.
     *
     * @param string $key   Clave del campo.
     * @param mixed  $value Valor enviado.
     * @return array
     */
    public function validate_celery_commune_picker_field( $key, $value ) {
        if ( ! is_array( $value ) ) {
            return (array) $this->get_option( $key, array() );
        }

        $limpio      = array();
        $descartados = array();

        foreach ( $value as $nombre ) {
            $nombre = is_scalar( $nombre ) ? trim( wp_unslash( (string) $nombre ) ) : '';
            if ( '' === $nombre ) {
                continue;   // casilla sin valor real: no cuenta como intento fallido
            }

            // Se guarda siempre la forma canonica, para que la lista no acumule
            // grafias distintas de la misma comuna con el paso del tiempo.
            $canon = Data::canonical( $nombre );
            if ( '' === $canon ) {
                $descartados[] = $nombre;
                continue;
            }
            if ( ! in_array( $canon, $limpio, true ) ) {
                $limpio[] = $canon;
            }
        }

        if ( $descartados ) {
            $this->add_error(
                sprintf(
                    /* translators: %s: comma separated list of names that are not a valid commune. */
                    __( 'These are not valid communes and were not saved: %s', 'celery-shipping-cl' ),
                    implode( ', ', array_map( 'esc_html', $descartados ) )
                )
            );
        }

        return $limpio;
    }

    /**
     * Sanea un campo de precio en CLP, respetando el separador de miles y de
     * decimales que WooCommerce tenga configurados (Ajustes > General >
     * Opciones de moneda), que no siempre son punto y coma.
     *
     * Sigue el mismo criterio que WooCommerce usa para el costo de "Tarifa
     * plana" (ver WC_Shipping_Flat_Rate::sanitize_cost() y
     * Automattic\WooCommerce\Utilities\NumberUtil::sanitize_cost_in_current_locale()),
     * reimplementado aqui sin depender de esa clase: no existe en todas las
     * versiones de WooCommerce que este plugin declara soportar.
     *
     * @param mixed $value Valor enviado por el formulario.
     * @return string
     * @throws \Exception Si el valor no es interpretable como numero.
     */
    public function sanitize_cost_field( $value ) {
        if ( ! is_scalar( $value ) && ! is_null( $value ) ) {
            // Un array (o un objeto) nunca es un monto valido. Se rechaza con
            // una Exception -no se deja que trim() reviente con un TypeError,
            // que WC_Shipping_Method::process_admin_options() no captura (solo
            // atrapa Exception, y TypeError es un Error): eso seria un fatal
            // no capturable al guardar por AJAX.
            throw new \Exception( esc_html( __( 'This field only accepts a single value, not a list.', 'celery-shipping-cl' ) ) );
        }
        $value = is_null( $value ) ? '' : trim( wp_unslash( $value ) );

        $simbolo = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '';
        if ( '' !== $simbolo ) {
            $value = trim( str_replace( array( $simbolo, html_entity_decode( $simbolo, ENT_COMPAT ), wp_kses_normalize_entities( $simbolo ) ), '', $value ) );
        }

        if ( '' === $value ) {
            // Se devuelve vacio, NO '0'. La cadena vacia es un valor con
            // significado propio: en "cost" quiere decir "no ofrezcas esta
            // tarifa" (ver has_cost()), y convertirla en '0' aqui era
            // justamente lo que regalaba el envio a toda la zona. En
            // "extra_kg_cost" da lo mismo, porque (float) '' es 0.0 y el
            // recargo queda igualmente desactivado.
            return '';
        }

        // OJO: no hay atajo aqui para "ya es un is_numeric() valido, se deja
        // igual". is_numeric() en PHP siempre trata el punto como separador
        // decimal, sin importar el idioma del sitio: "3.990" (punto de miles
        // a la chilena) es is_numeric() == true y PHP lo lee como 3,99. Ese
        // atajo fue justamente el bug que esta funcion existe para evitar, asi
        // que todo valor pasa siempre por la interpretacion segun el idioma.
        $decimal = wc_get_price_decimal_separator();
        $miles   = wc_get_price_thousand_separator();

        if ( 1 !== preg_match( sprintf( '/^[0-9\%s\%s]+$/', $miles, $decimal ), $value ) ) {
            throw new \Exception(
                esc_html(
                    sprintf(
                        /* translators: 1: valor invalido ingresado, 2: separador de miles, 3: separador decimal. */
                        __( '"%1$s" is not a valid amount. Use only digits and the thousand (%2$s) and decimal (%3$s) separators.', 'celery-shipping-cl' ),
                        $value,
                        $miles,
                        $decimal
                    )
                )
            );
        }

        // El separador decimal aparece como maximo una vez, y despues del
        // separador de miles si ambos estan presentes.
        if (
            substr_count( $value, $decimal ) > 1 ||
            (
                false !== strpos( $value, $miles ) &&
                false !== strpos( $value, $decimal ) &&
                strpos( $value, $decimal ) <= strpos( $value, $miles )
            )
        ) {
            throw new \Exception(
                esc_html(
                    sprintf(
                        /* translators: %s: valor invalido ingresado por el usuario. */
                        __( '"%s" is not a valid amount: check the position of the thousand and decimal separators.', 'celery-shipping-cl' ),
                        $value
                    )
                )
            );
        }

        $limpio = str_replace( $miles, '', $value );
        $limpio = str_replace( $decimal, '.', $limpio );

        if ( ! is_numeric( $limpio ) ) {
            throw new \Exception(
                esc_html(
                    sprintf(
                        /* translators: %s: valor invalido ingresado por el usuario. */
                        __( '"%s" is not a valid amount.', 'celery-shipping-cl' ),
                        $value
                    )
                )
            );
        }

        return $limpio;
    }

    /**
     * Sanea un campo de peso (kilos, con paso de 0,01).
     *
     * Un valor no numerico se rechaza con un error en vez de convertirse en
     * "0" en silencio, porque 0 tiene un significado propio en estos dos
     * campos (peso incluido nulo, o sin limite de peso) y no deberia
     * alcanzarse por accidente al escribir basura.
     *
     * @param mixed $value Valor enviado por el formulario.
     * @return string
     * @throws \Exception Si el valor no es interpretable como numero.
     */
    public function sanitize_weight_field( $value ) {
        if ( ! is_scalar( $value ) && ! is_null( $value ) ) {
            // Mismo motivo que en sanitize_cost_field(): sin este chequeo, un
            // array revienta trim() con un TypeError que nadie captura.
            throw new \Exception( esc_html( __( 'This field only accepts a single value, not a list.', 'celery-shipping-cl' ) ) );
        }
        $value = is_null( $value ) ? '' : trim( wp_unslash( $value ) );

        if ( '' === $value ) {
            return '0';
        }

        // Los pesos no llevan separador de miles: solo se traduce la coma
        // decimal a punto cuando corresponde al idioma configurado.
        if ( ',' === wc_get_price_decimal_separator() ) {
            $value = str_replace( ',', '.', $value );
        }

        if ( ! is_numeric( $value ) || (float) $value < 0 ) {
            throw new \Exception(
                esc_html(
                    sprintf(
                        /* translators: %s: valor invalido ingresado por el usuario. */
                        __( '"%s" is not a valid weight.', 'celery-shipping-cl' ),
                        $value
                    )
                )
            );
        }

        return $value;
    }

    /**
     * Calcula y anade la tarifa si corresponde.
     *
     * @param array $package Paquete de envio.
     * @return void
     */
    public function calculate_shipping( $package = array() ) {
        if ( ! $this->has_cost() ) {
            return;
        }

        if ( ! $this->rule_applies( $package ) ) {
            return;
        }

        $this->add_rate(
            array(
                'id'      => $this->get_rate_id(),
                'label'   => $this->title,
                'cost'    => $this->calculate_cost( $package ),
                'package' => $package,
            )
        );
    }

    /**
     * Hay un costo configurado?
     *
     * Mismo contrato que "Tarifa plana" de WooCommerce, que con el costo vacio
     * no ofrece tarifa ninguna:
     *
     *     // woocommerce/includes/shipping/flat-rate/class-wc-shipping-flat-rate.php
     *     $has_costs = false;
     *     $cost      = $this->get_option( 'cost' );
     *     if ( '' !== $cost ) { $has_costs = true; ... }
     *     // y solo llama a add_rate() si $has_costs
     *
     * El motivo es la direccion en la que conviene fallar. Con el costo por
     * defecto en '0' -como estaba-, anadir el metodo y guardar sin configurar
     * nada le regalaba el envio a todos los clientes de la zona, y de eso
     * nadie se entera hasta que llega el pedido. Con el costo vacio no hay
     * envio disponible: el comerciante lo ve en su propio checkout y lo
     * corrige.
     *
     * OJO: un '0' escrito a proposito SI ofrece envio gratis. Ese caso es
     * legitimo y no debe romperse.
     *
     * @return bool
     */
    private function has_cost() {
        $cost = $this->get_option( 'cost' );

        if ( is_null( $cost ) || is_array( $cost ) ) {
            return false;
        }

        return '' !== trim( (string) $cost );
    }

    /**
     * Decide si la regla aplica al paquete.
     *
     * @param array $package Paquete de envio.
     * @return bool
     */
    private function rule_applies( $package ) {
        $max = (float) $this->get_option( 'max_weight', 0 );
        if ( $max > 0 && $this->get_package_weight( $package ) > $max ) {
            return false;
        }

        $comunas = (array) $this->get_option( 'communes', array() );
        if ( ! $comunas ) {
            return true;   // lista vacia: aplica a toda la zona
        }

        $destino = isset( $package['destination']['city'] ) ? $package['destination']['city'] : '';
        $canon   = Data::canonical( $destino );

        // Se compara la forma canonica, no la cadena tal cual. Asi una direccion
        // escrita a mano en el checkout de bloques, o guardada hace anos con otra
        // grafia, encuentra su tarifa igual.
        return '' !== $canon && in_array( $canon, $comunas, true );
    }

    /**
     * Costo total: base mas recargo por los kilos que superen el incluido.
     *
     * "Peso incluido" en 0 significa que no hay peso incluido: el recargo
     * aplica desde el primer kilo. Para que el costo base cubra cualquier
     * peso, se deja el precio por kilo en 0 -es el unico corte que existe,
     * para no tener dos campos que puedan significar "sin recargo".
     *
     * @param array $package Paquete de envio.
     * @return float
     */
    private function calculate_cost( $package ) {
        $base     = (float) $this->get_option( 'cost', 0 );
        $incluido = (float) $this->get_option( 'included_weight', 0 );
        $por_kilo = (float) $this->get_option( 'extra_kg_cost', 0 );

        if ( $por_kilo <= 0 ) {
            return $base;
        }

        $peso = $this->get_package_weight( $package );

        // Se redondea a 6 decimales antes de comparar y de aplicar el ceil():
        // sumar floats (0,8 + 0,8 + 0,8) puede dar 2.4000000000000004 en vez
        // de 2.4, y sin este redondeo ese resto de punto flotante se cobraria
        // como un kilo entero de mas.
        $diferencia = round( $peso - $incluido, 6 );
        if ( $diferencia <= 0 ) {
            return $base;
        }

        // Se redondea hacia arriba: 20,1 kg sobre 20 incluidos cobra un kilo entero.
        $extra = (int) ceil( $diferencia );

        return $base + ( $extra * $por_kilo );
    }

    /**
     * Peso total del paquete.
     *
     * @param array $package Paquete de envio.
     * @return float
     */
    private function get_package_weight( $package ) {
        $peso = 0.0;
        if ( empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
            return $peso;
        }
        foreach ( $package['contents'] as $item ) {
            if ( empty( $item['data'] ) || ! is_object( $item['data'] ) ) {
                continue;
            }
            $unidad = (float) $item['data']->get_weight();
            $peso  += $unidad * (int) $item['quantity'];
        }
        return $peso;
    }
}
