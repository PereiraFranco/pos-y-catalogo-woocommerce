<?php
/**
 * Respaldo automático: un ZIP por semana, guardado en el servidor.
 *
 * El respaldo completo existe desde 1.69.0, pero hay que acordarse de bajarlo.
 * Esto lo deja escrito solo, conserva los últimos y avisa en Reportes cuando
 * hace mucho que no corre.
 *
 * **Lo que guarda son las tablas propias del plugin** —clientes, libro de
 * fiados, gastos, ingresos, cotizaciones e histórico—, no los pedidos: esos son
 * de WooCommerce y los trae cualquier respaldo del sitio.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * El respaldo que corre solo.
 */
class MIPOS_Backup {

	/**
	 * El evento de WP-Cron.
	 */
	const EVENTO = 'mipos_respaldo_semanal';

	/**
	 * La carpeta, dentro de `uploads`.
	 */
	const CARPETA = 'mipos-respaldos';

	/**
	 * Dónde se anota el último que se hizo.
	 */
	const OPCION = 'mipos_ultimo_respaldo';

	/**
	 * Cuántos se conservan. Con uno por semana son dos meses de vuelta atrás.
	 */
	const GUARDAR = 8;

	/**
	 * A los cuántos días sin respaldo se avisa en Reportes.
	 */
	const AVISO_DIAS = 15;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( self::EVENTO, array( __CLASS__, 'correr' ) );
		add_action( 'admin_init', array( __CLASS__, 'asegurar_evento' ) );
		add_action( 'admin_post_mipos_backup_file', array( $this, 'bajar' ) );
	}

	/**
	 * ¿Está encendido?
	 *
	 * @return bool
	 */
	public static function activo() {
		return 'yes' === MIPOS_Settings::get( 'backup_auto', 'yes' );
	}

	/**
	 * Deja el evento programado —o lo quita— según el ajuste.
	 *
	 * Se revisa en cada carga del panel y no solo al activar el plugin: un sitio
	 * restaurado desde un respaldo vuelve con la tabla de opciones vieja y sin
	 * los eventos, y ahí nadie se acuerda de reactivar el plugin.
	 */
	public static function asegurar_evento() {
		// Los ajustes del visitante de la demo son suyos (user meta) y traen el
		// respaldo encendido de fábrica: sin esto, cualquier visita
		// programaría el evento. El respaldo es cosa del administrador.
		if ( MIPOS_Demo::dueno() ) {
			return;
		}

		$programado = wp_next_scheduled( self::EVENTO );

		if ( self::activo() && ! $programado ) {
			// A las 3 de la mañana del día siguiente: a esa hora la tienda está
			// cerrada, aunque WP-Cron de verdad se dispara con la primera visita
			// que haya después.
			wp_schedule_event( self::proxima_madrugada(), 'weekly', self::EVENTO );
			return;
		}

		if ( ! self::activo() && $programado ) {
			wp_unschedule_event( $programado, self::EVENTO );
		}
	}

	/**
	 * Quita el evento. Va en la desactivación del plugin.
	 */
	public static function desprogramar() {
		$programado = wp_next_scheduled( self::EVENTO );

		if ( $programado ) {
			wp_unschedule_event( $programado, self::EVENTO );
		}
	}

	/**
	 * La próxima madrugada, en la hora del sitio.
	 *
	 * @return int Marca de tiempo.
	 */
	private static function proxima_madrugada() {
		$manana = new DateTimeImmutable( 'tomorrow 03:00', wp_timezone() );

		return $manana->getTimestamp();
	}

	/**
	 * La carpeta donde viven los respaldos, creada y tapada.
	 *
	 * **El ZIP lleva teléfonos y deudas de clientes**, así que no puede quedar
	 * colgando de una URL adivinable. Tres capas: `.htaccess` (que no sirve en
	 * nginx), un `index.php` vacío (que tapa el listado del directorio) y un
	 * sufijo al azar en cada nombre de archivo (que es lo que protege cuando lo
	 * anterior no funciona). Y se baja por `admin_post` con nonce, nunca por su
	 * URL directa.
	 *
	 * @return string|WP_Error La ruta, sin crearla.
	 */
	public static function ruta_carpeta() {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'mipos_uploads', $uploads['error'] );
		}

		return trailingslashit( $uploads['basedir'] ) . self::CARPETA;
	}

	/**
	 * La carpeta, creada y tapada. **Escribe**: la usa quien va a guardar algo.
	 *
	 * @return string|WP_Error La ruta.
	 */
	public static function carpeta() {
		$ruta = self::ruta_carpeta();

		if ( is_wp_error( $ruta ) ) {
			return $ruta;
		}

		if ( ! wp_mkdir_p( $ruta ) ) {
			return new WP_Error(
				'mipos_no_carpeta',
				sprintf(
					/* translators: ruta de la carpeta */
					__( 'No se pudo crear la carpeta de respaldos (%s). Revisa los permisos.', 'mipos' ),
					$ruta
				)
			);
		}

		$guardas = array(
			'.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'index.php' => "<?php\n// Silencio.\n",
		);

		foreach ( $guardas as $nombre => $contenido ) {
			$archivo = trailingslashit( $ruta ) . $nombre;

			if ( ! file_exists( $archivo ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $archivo, $contenido );
			}
		}

		return $ruta;
	}

	/**
	 * Hace el respaldo. Es lo que cuelga del evento semanal.
	 *
	 * @return array|WP_Error Lo que quedó anotado.
	 */
	public static function correr() {
		$carpeta = self::carpeta();

		if ( is_wp_error( $carpeta ) ) {
			return $carpeta;
		}

		// El sufijo al azar es la parte que de verdad protege el archivo si el
		// servidor ignora el `.htaccess`.
		$nombre = sprintf( 'mipos-respaldo-%s-%s.zip', wp_date( 'Y-m-d-His' ), wp_generate_password( 10, false, false ) );
		$ruta   = trailingslashit( $carpeta ) . $nombre;

		$filas = MIPOS_Import::build_zip( $ruta );

		if ( is_wp_error( $filas ) ) {
			// El evento de cron **descarta lo que devuelve su callback**: sin esto,
			// un respaldo que falla —sin ZipArchive, sin permisos— no deja rastro
			// en ninguna parte y solo se nota semanas después, por el aviso de
			// atraso. Se guarda el motivo para poder decirlo en Importar.
			self::anotar_error( $filas->get_error_message() );

			return $filas;
		}

		$marca = array(
			'archivo' => $nombre,
			'fecha'   => current_time( 'mysql' ),
			'bytes'   => (int) filesize( $ruta ),
			'filas'   => $filas,
			'error'   => '',
		);

		update_option( self::OPCION, $marca, false );

		self::rotar();

		return $marca;
	}

	/**
	 * Anota por qué falló el último intento, sin perder la marca del anterior.
	 *
	 * @param string $mensaje El motivo.
	 */
	private static function anotar_error( $mensaje ) {
		$marca = get_option( self::OPCION, array() );
		$marca = is_array( $marca ) ? $marca : array();

		$marca['error']       = (string) $mensaje;
		$marca['error_fecha'] = current_time( 'mysql' );

		update_option( self::OPCION, $marca, false );
	}

	/**
	 * Deja solo los últimos, por fecha del archivo.
	 */
	public static function rotar() {
		$archivos = self::archivos();

		if ( count( $archivos ) <= self::GUARDAR ) {
			return;
		}

		foreach ( array_slice( $archivos, self::GUARDAR ) as $viejo ) {
			wp_delete_file( $viejo['ruta'] );
		}
	}

	/**
	 * Los respaldos que hay, del más nuevo al más viejo.
	 *
	 * @return array nombre, ruta, bytes y fecha.
	 */
	public static function archivos() {
		// `ruta_carpeta()` y no `carpeta()`: **listar no crea**. Con `carpeta()`,
		// cada carga de Reportes y de Importar escribía el `.htaccess` y el
		// `index.php` de paso, solo por preguntar qué respaldos hay.
		$carpeta = self::ruta_carpeta();

		if ( is_wp_error( $carpeta ) ) {
			return array();
		}

		$lista = glob( trailingslashit( $carpeta ) . 'mipos-respaldo-*.zip' );
		$out   = array();

		foreach ( (array) $lista as $ruta ) {
			if ( ! is_file( $ruta ) ) {
				continue;
			}

			$out[] = array(
				'nombre' => basename( $ruta ),
				'ruta'   => $ruta,
				'bytes'  => (int) filesize( $ruta ),
				'fecha'  => (int) filemtime( $ruta ),
			);
		}

		usort(
			$out,
			function ( $a, $b ) {
				return $b['fecha'] - $a['fecha'];
			}
		);

		return $out;
	}

	/**
	 * Lo anotado del último respaldo.
	 *
	 * @return array|null
	 */
	public static function ultimo() {
		$marca = get_option( self::OPCION, null );

		return is_array( $marca ) && ! empty( $marca['archivo'] ) ? $marca : null;
	}

	/**
	 * Cuántos días lleva sin hacerse uno. Null si nunca se hizo.
	 *
	 * @return int|null
	 */
	public static function dias_sin_respaldo() {
		$marca = self::ultimo();

		if ( ! $marca ) {
			return null;
		}

		return mipos_days_since( $marca['fecha'] );
	}

	/**
	 * ¿Hay que avisar? Devuelve los días, o 0 si está al día.
	 *
	 * @return int
	 */
	public static function atrasado() {
		if ( ! self::activo() ) {
			return 0;
		}

		$dias = self::dias_sin_respaldo();

		// Nunca se ha hecho uno: se avisa igual, que es el caso en que el aviso
		// más falta hace.
		if ( null === $dias ) {
			return self::AVISO_DIAS + 1;
		}

		return $dias > self::AVISO_DIAS ? $dias : 0;
	}

	/**
	 * La URL firmada para bajar un respaldo.
	 *
	 * @param string $nombre Nombre del archivo.
	 * @return string
	 */
	public static function url( $nombre ) {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=mipos_backup_file&archivo=' . rawurlencode( $nombre ) ),
			'mipos_backup_file'
		);
	}

	/**
	 * Entrega un respaldo guardado.
	 */
	public function bajar() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_backup_file' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pedido = isset( $_GET['archivo'] ) ? wp_unslash( $_GET['archivo'] ) : '';
		$nombre = basename( $pedido );

		// **Lista blanca por forma**, no por lo que venga: solo los nombres que
		// este mismo código escribe. `basename()` solo no basta —`..%2F` ya viene
		// decodificado— pero con el patrón de abajo no queda nada que colar.
		//
		// `\z` y no `$`: en PCRE el `$` **admite un salto de línea al final**, así
		// que `...zip\n` pasaría el patrón. Acá no llegaba a nada —`is_file()` lo
		// rechaza dos líneas más abajo, y PHP no deja meter saltos en `header()`—
		// pero apoyarse en la segunda capa para una lista blanca es al revés.
		if ( ! preg_match( '/^mipos-respaldo-[0-9\-]+-[A-Za-z0-9]+\.zip\z/', $nombre ) ) {
			wp_die( esc_html__( 'Ese respaldo no existe.', 'mipos' ), esc_html__( 'Respaldo', 'mipos' ), array( 'back_link' => true ) );
		}

		$carpeta = self::carpeta();

		if ( is_wp_error( $carpeta ) ) {
			wp_die( esc_html( $carpeta->get_error_message() ), esc_html__( 'Respaldo', 'mipos' ), array( 'back_link' => true ) );
		}

		$ruta = trailingslashit( $carpeta ) . $nombre;

		if ( ! is_file( $ruta ) ) {
			wp_die( esc_html__( 'Ese respaldo ya no está: se conservan los últimos ocho.', 'mipos' ), esc_html__( 'Respaldo', 'mipos' ), array( 'back_link' => true ) );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename=' . $nombre );
		header( 'Content-Length: ' . filesize( $ruta ) );

		readfile( $ruta ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
