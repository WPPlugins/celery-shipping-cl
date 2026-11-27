/**
 * Selector de comuna dependiente de la region, en el checkout clasico.
 *
 * Se apoya en los eventos de WooCommerce y no en los del DOM a secas, porque
 * el checkout se repinta entero por AJAX cada vez que cambia la direccion: un
 * listener puesto sobre el <select> original se pierde en el primer repintado.
 *
 * LO MAS IMPORTANTE DE ESTE ARCHIVO: aqui NO se dispara nunca un 'change' a
 * secas sobre el campo de comuna. El contenedor del campo lleva la clase
 * 'address-field' y el checkout engancha ahi el recalculo del envio:
 *
 *     // woocommerce/assets/js/frontend/checkout.js
 *     this.$checkout_form.on( 'change', '.address-field select', this.input_changed );
 *
 * Como este archivo se repuebla a si mismo en cada 'updated_checkout', un
 * 'change' propio cerraria el bucle: updated_checkout -> repoblar -> change ->
 * update_checkout -> AJAX -> updated_checkout -> ... Para refrescar el widget
 * de select2/selectWoo se usa 'change.select2', que actualiza solo el widget y
 * no los listeners de WooCommerce. Mismo criterio que el plugin hermano de
 * Colombia (assets/js/city-select.js).
 */
( function ( $ ) {
	'use strict';

	if ( typeof CeleryShippingCL === 'undefined' ) {
		return;
	}

	var datos = CeleryShippingCL.communes || {};

	/**
	 * Reemplaza un campo por otro con la misma id, name y clases.
	 *
	 * WooCommerce no vuelve a renderizar el campo "city" cuando el cliente
	 * cambia de pais en vivo (solo intercambia el campo "state" entre texto y
	 * select), asi que ese intercambio para "city" hay que hacerlo a mano.
	 *
	 * @param {jQuery} $viejo   Campo actual.
	 * @param {string} tagNuevo 'select' o 'input'.
	 * @return {jQuery} El campo nuevo, ya insertado en el DOM.
	 */
	function intercambiarCampo( $viejo, tagNuevo ) {
		var $nuevo = $( '<' + tagNuevo + '></' + tagNuevo + '>' );

		$nuevo.attr( 'id', $viejo.attr( 'id' ) );
		$nuevo.attr( 'name', $viejo.attr( 'name' ) );
		$nuevo.attr( 'class', $viejo.attr( 'class' ) || '' );

		if ( 'input' === tagNuevo ) {
			$nuevo.attr( 'type', 'text' );
		}

		$viejo.replaceWith( $nuevo );
		return $nuevo;
	}

	/**
	 * Ajusta el campo "city" del grupo al tipo que corresponde a su pais:
	 * select en Chile, texto libre en cualquier otro pais.
	 *
	 * @param {string} grupo 'billing' o 'shipping'.
	 */
	function ajustarTipoDeCampo( grupo ) {
		var $pais   = $( '#' + grupo + '_country' );
		var $comuna = $( '#' + grupo + '_city' );

		if ( ! $comuna.length ) {
			return;
		}

		var esChile = ! $pais.length || 'CL' === $pais.val();

		if ( esChile && ! $comuna.is( 'select' ) ) {
			// De texto libre a select. El texto anterior no se arrastra al
			// campo nuevo: lo recupera repoblar(), que guardo el valor antes
			// de llamar aqui y solo lo vuelve a poner si es una comuna real.
			intercambiarCampo( $comuna, 'select' )
				.addClass( 'celery-cl-commune wc-enhanced-select' );
		} else if ( ! esChile && $comuna.is( 'select' ) ) {
			// De select a texto libre: no arrastrar el nombre de una comuna
			// chilena a un campo que ya no corresponde a Chile.
			intercambiarCampo( $comuna, 'input' )
				.removeClass( 'celery-cl-commune wc-enhanced-select' )
				.val( '' );
		}
	}

	/**
	 * Comunas que corresponden a una region.
	 *
	 * Sin region no se puede acotar la lista, asi que se listan todas, igual
	 * que hace el PHP al pintar el campo (Checkout::group_communes()). Devolver
	 * una lista vacia aqui borraria las opciones que el servidor ya habia
	 * pintado y, con ellas, la comuna guardada del cliente.
	 *
	 * @param {string} region Codigo ISO de la region, por ejemplo 'CL-VS'.
	 * @return {Array} Nombres de comuna.
	 */
	function comunasDe( region ) {
		if ( region && datos[ region ] ) {
			return datos[ region ];
		}

		var todas = [];
		for ( var code in datos ) {
			if ( Object.prototype.hasOwnProperty.call( datos, code ) ) {
				todas = todas.concat( datos[ code ] );
			}
		}
		return todas;
	}

	/**
	 * Comprueba si el select ya tiene exactamente las opciones que tocan.
	 *
	 * Es la guarda que evita reconstruir el campo en cada 'updated_checkout':
	 * sin ella el select se vacia y se rellena una y otra vez, parpadea, y
	 * pierde la seleccion durante el rato en que esta vacio.
	 *
	 * @param {jQuery} $comuna Select de comuna.
	 * @param {Array}  comunas Nombres que deberia listar, sin el placeholder.
	 * @return {boolean} true si no hace falta tocar nada.
	 */
	function mismasOpciones( $comuna, comunas ) {
		var actuales = $comuna.find( 'option' ).map( function () {
			return $( this ).val();
		} ).get();

		// Una opcion mas que comunas: el placeholder, siempre el primero.
		if ( actuales.length !== comunas.length + 1 || '' !== actuales[ 0 ] ) {
			return false;
		}

		for ( var i = 0; i < comunas.length; i++ ) {
			if ( actuales[ i + 1 ] !== comunas[ i ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Repuebla el select de comuna del grupo indicado.
	 *
	 * @param {string} grupo 'billing' o 'shipping'.
	 */
	function repoblar( grupo ) {
		var $comuna = $( '#' + grupo + '_city' );

		if ( ! $comuna.length ) {
			return;
		}

		// La seleccion se lee ANTES de ajustarTipoDeCampo(), que puede
		// sustituir el campo por un <select> recien creado y vacio. En
		// "Mi cuenta > Direcciones" el filtro woocommerce_checkout_fields no
		// se aplica -form-edit-address.php pinta con
		// WC()->countries->get_address_fields()-, asi que ahi el campo llega
		// como <input type="text"> con la comuna guardada dentro: leerlo
		// despues del intercambio daba siempre '' y el JS borraba la comuna
		// que el cliente tenia guardada.
		var elegida = $comuna.val() || '';

		ajustarTipoDeCampo( grupo );

		// El campo puede ser un elemento nuevo tras el intercambio.
		$comuna = $( '#' + grupo + '_city' );

		var $region = $( '#' + grupo + '_state' );
		var $pais   = $( '#' + grupo + '_country' );

		if ( ! $comuna.length || ! $comuna.is( 'select' ) ) {
			return;
		}

		// Fuera de Chile no tocamos nada: el campo es de otro pais.
		if ( $pais.length && 'CL' !== $pais.val() ) {
			return;
		}

		var comunas = comunasDe( $region.val() );

		if ( mismasOpciones( $comuna, comunas ) ) {
			return;
		}

		$comuna.empty().append(
			$( '<option></option>' ).val( '' ).text( CeleryShippingCL.placeholder )
		);

		$.each( comunas, function ( i, nombre ) {
			$comuna.append( $( '<option></option>' ).val( nombre ).text( nombre ) );
		} );

		// Conservar la seleccion si sigue siendo valida en la region cargada.
		if ( elegida && -1 !== $.inArray( elegida, comunas ) ) {
			$comuna.val( elegida );
		}

		// Refrescar el widget de select2/selectWoo SIN disparar el recalculo
		// del checkout: 'change.select2' solo lo escucha el propio widget.
		if ( $comuna.hasClass( 'select2-hidden-accessible' ) ) {
			$comuna.trigger( 'change.select2' );
		}
	}

	function repoblarTodo() {
		repoblar( 'billing' );
		repoblar( 'shipping' );
	}

	$( document.body ).on( 'change', '#billing_state, #billing_country', function () {
		repoblar( 'billing' );
	} );

	$( document.body ).on( 'change', '#shipping_state, #shipping_country', function () {
		repoblar( 'shipping' );
	} );

	// WooCommerce repinta el checkout por AJAX; hay que volver a poblar. La
	// delegacion de arriba sigue viva tras el repintado, asi que aqui no se
	// registra nada nuevo: solo se re-sincronizan las opciones.
	$( document.body ).on( 'updated_checkout country_to_state_changed', repoblarTodo );

	$( repoblarTodo );
} )( jQuery );
