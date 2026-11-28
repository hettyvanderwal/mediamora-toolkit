<?php
/**
 * Mediamora Toolkit, de adressen van Mediamora voor meldingen en de
 * formuliertest.
 *
 * MM_MONITOR_ONTVANGER krijgt de meldingen van de Formuliermonitor en van
 * Afsluiten op einddatum. MM_FORMULIERTEST_ONTVANGER krijgt de ene mail per
 * maand waarmee de formuliertest de mailroute test; leeg gezet wordt die
 * mailroute niet getest. Beide per site te overschrijven in wp-config.php,
 * met define( 'MM_MONITOR_ONTVANGER', ... ) of
 * define( 'MM_FORMULIERTEST_ONTVANGER', ... ).
 *
 * MM_MONITOR_ONTVANGER stond tot en met 1.24.0 in de module
 * Formuliermonitor, en bestond dus niet als die module niet laadde. De losse
 * Formuliermonitor definieert hem op dezelfde manier en laadt eerder; dan
 * geldt die.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MM_MONITOR_ONTVANGER' ) ) {
	define( 'MM_MONITOR_ONTVANGER', 'hetty@mediamora.nl' );
}

if ( ! defined( 'MM_FORMULIERTEST_ONTVANGER' ) ) {
	define( 'MM_FORMULIERTEST_ONTVANGER', 'formuliertest@mediamora.nl' );
}
