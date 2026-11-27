<?php
/**
 * Normalizacion de nombres de comuna.
 *
 * Toda comparacion de comuna pasa por aqui. Se usa tanto al generar los datos
 * (para emparejar fuentes que escriben distinto) como en tiempo de ejecucion
 * (para que una direccion escrita a mano encuentre su tarifa).
 *
 * @package CeleryShippingCL
 */

namespace Celery\ShippingCL;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Convierte un nombre en una clave estable para comparar.
 */
class Normalizer {

    /**
     * Mapa explicito de acentos. Se hace a mano en vez de con
     * iconv(...'ASCII//TRANSLIT') porque esa funcion da resultados distintos
     * segun la libc del sistema, y aqui el resultado tiene que ser identico
     * en el Mac de desarrollo y en el servidor del cliente.
     *
     * @var array
     */
    private static $acentos = array(
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    );

    /**
     * Devuelve la clave normalizada de un texto.
     *
     * @param string $text Texto de entrada.
     * @return string Minusculas, sin tildes, sin puntuacion, espacios colapsados.
     */
    public static function key( $text ) {
        $text = (string) $text;

        // Apostrofo curvo, acento agudo suelto y tilde invertida -> apostrofo recto.
        $text = str_replace( array( "\xE2\x80\x99", "\xC2\xB4", '`' ), "'", $text );

        $text = function_exists( 'mb_strtolower' )
            ? mb_strtolower( $text, 'UTF-8' )
            : strtolower( $text );

        $text = strtr( $text, self::$acentos );

        // Todo lo que no sea letra basica o numero pasa a ser separador.
        $text = preg_replace( '/[^a-z0-9]+/', ' ', $text );

        return trim( $text );
    }
}
