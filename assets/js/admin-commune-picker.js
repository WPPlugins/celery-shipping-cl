/**
 * Buscador de comunas del metodo de envio, en el admin.
 *
 * Sin dependencias mas alla de jQuery: WooCommerce abre este campo dentro de un
 * modal, donde no se puede dar por hecho que este cargado nada mas.
 */
( function ( $ ) {
	'use strict';

	/**
	 * Normaliza igual que Normalizer::key() en PHP, para que el buscador
	 * encuentre "nunoa" al escribirlo sin la tilde.
	 *
	 * @param {string} texto Texto a normalizar.
	 * @return {string} Clave normalizada.
	 */
	function clave( texto ) {
		return ( texto || '' )
			.toLowerCase()
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.replace( /[^a-z0-9]+/g, ' ' )
			.trim();
	}

	function actualizarContadores( $picker ) {
		var total = $picker.find( '.celery-cl-communes input:checked' ).length;
		$picker.find( '.celery-cl-selected' ).text( total );

		$picker.find( '.celery-cl-region' ).each( function () {
			var $r = $( this );
			var n  = $r.find( 'input[type=checkbox]:checked' ).not( '.celery-cl-all' ).length;
			$r.find( '.celery-cl-region-count' ).text( n ? '(' + n + ')' : '' );
		} );
	}

	$( document ).on( 'click', '.celery-cl-region-head', function ( e ) {
		// La guarda mira el <label> entero, no solo el <input>: clicar
		// cualquier punto de un label ya marca su casilla por la semantica
		// nativa del HTML, asi que desplegar ademas seria una segunda accion
		// que el comerciante no pidio.
		if ( $( e.target ).closest( 'label' ).length ) {
			return;   // marcar la casilla no despliega
		}

		var $region = $( this ).closest( '.celery-cl-region' );
		var abierta = ! $region.hasClass( 'abierta' );

		$region.toggleClass( 'abierta', abierta );
		$region.children( '.celery-cl-communes' ).toggle( abierta );
	} );

	$( document ).on( 'change', '.celery-cl-all', function () {
		var $region = $( this ).closest( '.celery-cl-region' );

		// OJO: la clase 'oculta' la pone el buscador sobre el <label>, nunca
		// sobre el <input> -ver el handler de '.celery-cl-search'-, asi que
		// hay que filtrar por label y bajar despues al input. Filtrando por
		// input, el .not( '.oculta' ) no descartaba nada y "marcar toda la
		// region" ignoraba el filtro del buscador: buscabas "vina" y te
		// marcaba las 38 comunas de Valparaiso.
		$region.find( '.celery-cl-communes label' ).not( '.oculta' )
			.find( 'input[type=checkbox]' ).prop( 'checked', this.checked );

		actualizarContadores( $region.closest( '.celery-cl-picker' ) );
	} );

	$( document ).on( 'change', '.celery-cl-communes input', function () {
		actualizarContadores( $( this ).closest( '.celery-cl-picker' ) );
	} );

	$( document ).on( 'click', '.celery-cl-clear', function ( e ) {
		e.preventDefault();
		var $picker = $( this ).closest( '.celery-cl-picker' );
		$picker.find( 'input[type=checkbox]' ).prop( 'checked', false );
		actualizarContadores( $picker );
	} );

	$( document ).on( 'input', '.celery-cl-search', function () {
		var $picker = $( this ).closest( '.celery-cl-picker' );
		var q = clave( $( this ).val() );

		if ( ! q ) {
			$picker.find( '.celery-cl-region' )
				.removeClass( 'oculta abierta' )
				.children( '.celery-cl-communes' ).hide();
			$picker.find( '.celery-cl-communes label' ).removeClass( 'oculta' );
			return;
		}

		$picker.find( '.celery-cl-region' ).each( function () {
			var $r = $( this );
			var visibles = 0;

			$r.find( '.celery-cl-communes label' ).each( function () {
				var coincide = -1 !== clave( $( this ).text() ).indexOf( q );
				$( this ).toggleClass( 'oculta', ! coincide );
				if ( coincide ) {
					visibles++;
				}
			} );

			$r.toggleClass( 'oculta', 0 === visibles );
			$r.toggleClass( 'abierta', visibles > 0 );
			$r.children( '.celery-cl-communes' ).toggle( visibles > 0 );
		} );
	} );

	function inicializarContadores() {
		$( '.celery-cl-picker' ).each( function () {
			actualizarContadores( $( this ) );
		} );
	}

	$( inicializarContadores );

	// El campo vive dentro del modal de ajustes de la zona de envio, que
	// WooCommerce inserta por AJAX mucho despues del document.ready: sin este
	// gancho los contadores salian en blanco al abrirlo y el comerciante no
	// veia que acababa de marcar 52 comunas. El evento lo dispara
	// woocommerce/assets/js/admin/backbone-modal.js al terminar de pintar.
	$( document.body ).on( 'wc_backbone_modal_loaded', inicializarContadores );
} )( jQuery );
