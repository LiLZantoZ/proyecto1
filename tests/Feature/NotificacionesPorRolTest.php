<?php
// tests/Feature/NotificacionesPorRolTest.php
//
// La campana es la misma para todos los roles internos, pero su CONTENIDO no.
//
// A quien registra producción no le sirve —ni le corresponde— enterarse de cuántos pedidos
// quedaron sin despachar; a quien arma rutas no le dice nada un producto pendiente de pasar al
// Formato Conciliador. Cada tipo de notificación pide el permiso del módulo del que habla.
//
// Lo que se fija acá:
//   1. Que el filtro realmente filtre, y que no filtre de más.
//   2. Que `asignacion` NUNCA se filtre: Confirmación de Inventario da acceso por asignación a
//      roles sin `modulo_inventario`, así que esconder ese aviso sería esconder justo el que
//      avisa del acceso recién recibido.
//   3. Que ningún tipo en uso quede sin mapear, que es la forma silenciosa de romper esto.

use PHPUnit\Framework\TestCase;

final class NotificacionesPorRolTest extends TestCase {
    private const ROL_ADMINISTRADOR = 6;
    private const ROL_NOTIFICADOR   = 5;
    private const MARCA = 'test_auto_notif_rol';

    private PDO $pdo;
    private array $usuariosCreados = [];

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/modules/notificaciones/model_notificaciones.php';
    }

    protected function tearDown(): void {
        $this->pdo->exec("DELETE FROM notificaciones WHERE mensaje LIKE '%" . self::MARCA . "%'");
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
        // La sesión de PHP de ESTE proceso se usa para tienePermiso(); se deja limpia para no
        // contaminar la prueba siguiente.
        $_SESSION['permisos'] = [];
    }

    private function usuarioDeRol(int $idRol, string $nombre): array {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, $idRol, $nombre);
        $this->usuariosCreados[] = $usuario['id_usuario'];
        return $usuario;
    }

    // Se cargan los permisos del rol en la sesión del proceso de pruebas, que es exactamente lo
    // que hace el login (cargarPermisosEnSesion) y lo que después lee tienePermiso().
    private function comoRol(int $idRol): void {
        require_once dirname(__DIR__, 2) . '/config/permisos.php';
        cargarPermisosEnSesion($this->pdo, $idRol);
    }

    private function sembrar(int $idReceptor, string $tipo): void {
        crearNotificacion($this->pdo, null, $idReceptor, self::MARCA . " aviso de tipo {$tipo}", $tipo);
    }

    private function tiposQueVe(int $idUsuario): array {
        $tipos = array_column(obtenerNotificacionesPersonales($this->pdo, $idUsuario), 'tipo_notificacion');
        sort($tipos);
        return $tipos;
    }

    // -----------------------------------------------------------------------------
    // El filtro
    // -----------------------------------------------------------------------------

    public function test_el_administrador_ve_todos_los_tipos(): void {
        $usuario = $this->usuarioDeRol(self::ROL_ADMINISTRADOR, 'Notif Admin');
        foreach (array_keys(PERMISO_POR_TIPO_NOTIFICACION) as $tipo) {
            $this->sembrar($usuario['id_usuario'], $tipo);
        }

        $this->comoRol(self::ROL_ADMINISTRADOR);

        $esperados = array_keys(PERMISO_POR_TIPO_NOTIFICACION);
        sort($esperados);
        $this->assertSame($esperados, $this->tiposQueVe($usuario['id_usuario']),
            'El Administrador tiene todos los permisos: no se le debería filtrar nada');
    }

    // EL CASO DEL PEDIDO. El Notificador registra producción: los avisos de despacho y de citas no
    // son suyos, aunque alguien se los haya dirigido.
    public function test_el_notificador_no_ve_los_avisos_de_despacho_ni_de_citas(): void {
        $usuario = $this->usuarioDeRol(self::ROL_NOTIFICADOR, 'Notif Notificador');
        foreach (array_keys(PERMISO_POR_TIPO_NOTIFICACION) as $tipo) {
            $this->sembrar($usuario['id_usuario'], $tipo);
        }

        $this->comoRol(self::ROL_NOTIFICADOR);
        $ve = $this->tiposQueVe($usuario['id_usuario']);

        $this->assertNotContains('pedidos_pendientes', $ve,
            'El Notificador no administra despacho: esos avisos no son suyos');
        $this->assertNotContains('cita', $ve,
            'El Notificador no recibe vehículos: las citas no son suyas');

        // Y lo que SÍ es suyo sigue llegando: filtrar de más es tan malo como no filtrar.
        $this->assertContains('producto_nuevo', $ve,
            'El producto pendiente de pasar al conciliador es el trabajo del Notificador');
    }

    // `asignacion` no se filtra NUNCA. Confirmación de Inventario le da acceso a quien tenga una
    // zona asignada aunque no tenga `modulo_inventario`; filtrarla escondería justo el aviso que
    // le dice a la persona que acaba de recibir ese acceso.
    public function test_la_asignacion_de_conteo_le_llega_a_cualquier_rol(): void {
        foreach ([self::ROL_NOTIFICADOR, self::ROL_ADMINISTRADOR] as $idRol) {
            $usuario = $this->usuarioDeRol($idRol, 'Notif Asignacion ' . $idRol);
            $this->sembrar($usuario['id_usuario'], 'asignacion');

            $this->comoRol($idRol);
            $this->assertContains('asignacion', $this->tiposQueVe($usuario['id_usuario']),
                "El rol {$idRol} tiene que enterarse de que le asignaron una zona de conteo");
        }
    }

    // Una notificación vieja sin tipo no puede desaparecer. En SQL `NULL NOT IN (...)` no da
    // verdadero sino NULL, así que sin el `IS NULL OR` del modelo estas filas se perderían.
    public function test_una_notificacion_sin_tipo_sigue_llegando(): void {
        $usuario = $this->usuarioDeRol(self::ROL_NOTIFICADOR, 'Notif Sin Tipo');
        $this->pdo->prepare(
            "INSERT INTO notificaciones (id_usuario_receptor, mensaje, tipo_notificacion)
             VALUES (?, ?, NULL)"
        )->execute([$usuario['id_usuario'], self::MARCA . ' aviso antiguo sin tipo']);

        $this->comoRol(self::ROL_NOTIFICADOR);

        $mensajes = array_column(obtenerNotificacionesPersonales($this->pdo, $usuario['id_usuario']), 'mensaje');
        $this->assertCount(1, $mensajes);
        $this->assertStringContainsString('sin tipo', $mensajes[0]);
    }

    // -----------------------------------------------------------------------------
    // Que el mapa no se quede viejo
    // -----------------------------------------------------------------------------

    // La forma silenciosa de romper esto es agregar un tipo de notificación y olvidarse de decir
    // a qué permiso corresponde: quedaría visible para todo el mundo y nadie se enteraría. Esta
    // prueba mira los tipos que REALMENTE existen en la base.
    public function test_todo_tipo_de_notificacion_en_uso_esta_mapeado(): void {
        $enUso = $this->pdo->query(
            "SELECT DISTINCT tipo_notificacion FROM notificaciones
              WHERE tipo_notificacion IS NOT NULL AND tipo_notificacion <> ''"
        )->fetchAll(PDO::FETCH_COLUMN);

        $sinMapear = array_values(array_diff($enUso, array_keys(PERMISO_POR_TIPO_NOTIFICACION)));

        $this->assertSame([], $sinMapear,
            'Hay tipos de notificación sin permiso asignado en PERMISO_POR_TIPO_NOTIFICACION: '
            . implode(', ', $sinMapear));
    }

    // -----------------------------------------------------------------------------
    // El módulo, para todos los roles internos
    // -----------------------------------------------------------------------------

    public function test_todos_los_roles_internos_tienen_el_modulo_de_notificaciones(): void {
        $sinModulo = $this->pdo->query(
            "SELECT r.nombre_rol FROM roles r
              WHERE r.id_rol <> 7
                AND r.id_rol NOT IN (
                    SELECT rp.id_rol FROM rolespermisos rp
                    JOIN permisos p ON p.id_permiso = rp.id_permiso
                    WHERE p.nombre_permiso = 'modulo_notificaciones'
                )"
        )->fetchAll(PDO::FETCH_COLUMN);

        $this->assertSame([], $sinModulo,
            'Estos roles se quedaron sin la campana: ' . implode(', ', $sinModulo));
    }

    // -----------------------------------------------------------------------------
    // El camino de verdad: un login real y la campana pidiendo por HTTP
    // -----------------------------------------------------------------------------
    // Las pruebas de arriba cargan los permisos en la sesión de ESTE proceso. Eso comprueba el
    // modelo, pero no el camino real: login -> cargarPermisosEnSesion -> petición de la campana ->
    // controlador -> modelo. Si el controlador dejara de cargar permisos.php, tienePermiso()
    // devolvería false para todo, el filtro ocultaría de más y las pruebas de arriba no se
    // enterarían.
    public function test_la_campana_filtra_de_verdad_sobre_una_sesion_iniciada(): void {
        $usuario = $this->usuarioDeRol(self::ROL_NOTIFICADOR, 'Notif Campana HTTP');
        foreach (array_keys(PERMISO_POR_TIPO_NOTIFICACION) as $tipo) {
            $this->sembrar($usuario['id_usuario'], $tipo);
        }

        $cliente = new HttpClient();
        $csrf = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $respuesta = $cliente->get('/modules/notificaciones/controller_notificaciones.php'
                                 . '?accion=obtener_notificaciones_personales');
        $this->assertSame(200, $respuesta->status);

        $tipos = array_column(json_decode($respuesta->body, true) ?: [], 'tipo_notificacion');

        $this->assertNotContains('pedidos_pendientes', $tipos,
            'La campana le entregó al Notificador avisos de despacho');
        $this->assertNotContains('cita', $tipos,
            'La campana le entregó al Notificador avisos de citas');
        $this->assertContains('producto_nuevo', $tipos,
            'La campana le escondió al Notificador lo que sí es su trabajo');
        $this->assertContains('asignacion', $tipos,
            'La asignación de conteo tiene que llegarle a cualquier rol');
    }}
