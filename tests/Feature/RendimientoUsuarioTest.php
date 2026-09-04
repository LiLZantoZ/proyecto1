<?php
// tests/Feature/RendimientoUsuarioTest.php
//
// Panel "Cómo trabaja" (detalle de una persona) y la jornada real de la tabla por rol.
//
// Lo que se fija acá son las decisiones que hacen que estos números signifiquen algo:
//
//   - la jornada es de la PRIMERA a la ÚLTIMA acción del día, no el tramo entre logins;
//   - los días de un solo clic no entran al promedio de jornada;
//   - la comparación es contra el MISMO rol, y contra nadie si la persona es la única activa;
//   - el ritmo se compara por acciones POR DÍA ACTIVO, no por acciones totales.
//
// El caso que originó la mitad de esto está en los datos reales: un día con "07:36 -> 07:46"
// entre logins y 111 acciones registradas hasta las 08:02. Leyendo solo los logins, ese día
// parece de diez minutos.

use PHPUnit\Framework\TestCase;

final class RendimientoUsuarioTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;
    private const ROL_ELEVADOR = 3;
    private const MARCA = 'test_auto_detalle_usuario';

    private PDO $pdo;
    private array $usuario;
    private HttpClient $cliente;
    private array $creados = [];
    private array $rolesCreados = [];

    // Las pruebas de comparación necesitan un rol donde se sepa EXACTAMENTE quién está
    // activo. Usar uno de los reales (Despacho, por ejemplo) haría que el resultado dependa
    // de la actividad que haya en la base ese día. Por eso se crea uno desechable.
    private function crearRolDesechable(string $nombre): int {
        $id = (int) $this->pdo->query("SELECT COALESCE(MAX(id_rol), 0) + 1 FROM roles")->fetchColumn();
        $this->pdo->prepare("INSERT INTO roles (id_rol, nombre_rol, descripcion) VALUES (:id, :nombre, 'Rol de prueba automática')")
                  ->execute([':id' => $id, ':nombre' => 'test_auto_' . $nombre . '_' . $id]);
        $this->rolesCreados[] = $id;
        return $id;
    }

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/modules/rendimiento/model_rendimiento.php';

        $this->usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Detalle Usuario Test');
        $this->creados[] = $this->usuario['id_usuario'];

        $this->cliente = new HttpClient();
        $csrf = $this->cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $this->cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => $this->usuario['contrasena'],
            'csrf_token'         => $csrf,
        ]);
    }

    protected function tearDown(): void {
        $this->pdo->prepare("DELETE FROM historial_actividades WHERE detalle LIKE :marca")
                  ->execute([':marca' => '%' . self::MARCA . '%']);
        foreach ($this->creados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
        foreach ($this->rolesCreados as $idRol) {
            $this->pdo->prepare("DELETE FROM roles WHERE id_rol = :id")->execute([':id' => $idRol]);
        }
    }

    private function accion($idUsuario, string $fechaHora, string $modulo, string $accion, string $etiqueta = ''): void {
        $this->pdo->prepare(
            "INSERT INTO historial_actividades (id_usuario, modulo, accion, detalle, fecha_hora)
             VALUES (:id, :modulo, :accion, :detalle, :fecha)"
        )->execute([
            ':id'      => $idUsuario,
            ':modulo'  => $modulo,
            ':accion'  => $accion,
            ':detalle' => self::MARCA . ' ' . $etiqueta,
            ':fecha'   => $fechaHora,
        ]);
    }

    private function hace(int $dias): string {
        return date('Y-m-d', strtotime("-{$dias} days"));
    }

    // ---------------------------------------------------------------------
    // La jornada real contra el tramo entre logins
    // ---------------------------------------------------------------------

    // El caso exacto de la base: entró a las 07:36, volvió a entrar a las 07:46 y siguió
    // trabajando hasta las 08:02 sin desconectarse. El tramo entre logins dice 10 minutos;
    // la jornada dice 26 y, sobre todo, dice que hubo trabajo.
    public function test_la_jornada_va_de_la_primera_a_la_ultima_accion_y_no_entre_logins(): void {
        $elevador = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ELEVADOR, 'Detalle Jornada Test');
        $this->creados[] = $elevador['id_usuario'];
        $id = $elevador['id_usuario'];
        $dia = $this->hace(3);

        $this->accion($id, "{$dia} 07:36:00", 'Login', 'Inició sesión', 'login temprano');
        $this->accion($id, "{$dia} 07:46:00", 'Login', 'Inició sesión', 'segundo login');
        $this->accion($id, "{$dia} 08:02:00", 'Posiciones', 'Consultó las estadísticas de ocupación', 'ultima accion');

        $reporte = obtenerReporteElevador($this->pdo, $id, 7);
        $fila = null;
        foreach ($reporte as $r) {
            if ($r['dia'] === $dia) { $fila = $r; }
        }
        $this->assertNotNull($fila, "No apareció el día {$dia} en el reporte");

        $this->assertSame("{$dia} 07:46:00", $fila['ultimo_login'],
            'La columna de login sigue mostrando el último inicio de sesión');
        $this->assertSame("{$dia} 08:02:00", $fila['fin_jornada'],
            'La jornada tiene que terminar en la última acción, no en el último login');
        $this->assertSame(26, (int) $fila['minutos_jornada']);
        $this->assertSame(3, (int) $fila['acciones_dia'],
            'El día tiene que decir cuántas acciones hubo, para que un día sin estibas no '
            . 'parezca un día perdido');
    }

    public function test_el_reporte_del_notificador_tambien_trae_la_jornada(): void {
        $dia = $this->hace(4);
        $id = $this->usuario['id_usuario'];

        $this->accion($id, "{$dia} 09:00:00", 'Login', 'Inició sesión', 'notif login');
        $this->accion($id, "{$dia} 17:30:00", 'Formato_conciliador', 'Registró un producto', 'notif fin');

        $reporte = obtenerReporteNotificador($this->pdo, $id, 7);
        $fila = null;
        foreach ($reporte as $r) {
            if ($r['dia'] === $dia) { $fila = $r; }
        }
        $this->assertNotNull($fila);

        $this->assertSame(510, (int) $fila['minutos_jornada'], 'De 09:00 a 17:30 son 8h30m');
        $this->assertSame(2, (int) $fila['acciones_dia']);
    }

    // ---------------------------------------------------------------------
    // Resumen de jornada del panel
    // ---------------------------------------------------------------------

    // Un día en que alguien entró, miró una pantalla y se fue dura 0 minutos. Meterlo al
    // promedio hunde la cifra sin que eso signifique que trabajó menos ese mes: significa
    // que ese día no usó el sistema.
    public function test_los_dias_de_un_solo_clic_no_entran_al_promedio_de_jornada(): void {
        $solo = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Detalle Promedio Test');
        $this->creados[] = $solo['id_usuario'];
        $id = $solo['id_usuario'];

        // Dos días de 2 horas y uno de un único registro
        $this->accion($id, $this->hace(5) . ' 08:00:00', 'Posiciones', 'Acción A', 'jornada 1 ini');
        $this->accion($id, $this->hace(5) . ' 10:00:00', 'Posiciones', 'Acción B', 'jornada 1 fin');
        $this->accion($id, $this->hace(4) . ' 08:00:00', 'Posiciones', 'Acción A', 'jornada 2 ini');
        $this->accion($id, $this->hace(4) . ' 10:00:00', 'Posiciones', 'Acción B', 'jornada 2 fin');
        $this->accion($id, $this->hace(3) . ' 09:00:00', 'Login', 'Inició sesión', 'solo un clic');

        $j = obtenerResumenJornadaUsuario($this->pdo, $id, 30);

        $this->assertSame(3, $j['dias_activos'], 'Los tres días cuentan como días con actividad');
        $this->assertSame(2, $j['dias_con_jornada'], 'Pero solo dos tienen jornada medible');
        $this->assertSame(120, $j['jornada_promedio_min'],
            'El promedio son las dos jornadas de 2 h; con el día de un clic adentro darían 80 min');
        $this->assertSame(5, $j['total_acciones']);
        $this->assertSame(2, $j['promedio_por_dia'], '5 acciones en 3 días activos, redondeado');
    }

    public function test_el_dia_mas_movido_es_el_de_mas_acciones(): void {
        $solo = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Detalle Pico Test');
        $this->creados[] = $solo['id_usuario'];
        $id = $solo['id_usuario'];

        for ($i = 0; $i < 2; $i++) {
            $this->accion($id, $this->hace(6) . ' 09:0' . $i . ':00', 'Posiciones', 'Acción', 'flojo');
        }
        for ($i = 0; $i < 7; $i++) {
            $this->accion($id, $this->hace(2) . ' 09:0' . $i . ':00', 'Posiciones', 'Acción', 'movido');
        }

        $j = obtenerResumenJornadaUsuario($this->pdo, $id, 30);

        $this->assertSame($this->hace(2), $j['dia_mas_movido']['dia']);
        $this->assertSame(7, (int) $j['dia_mas_movido']['acciones']);
    }

    // ---------------------------------------------------------------------
    // Comparación con el mismo rol
    // ---------------------------------------------------------------------

    public function test_sin_nadie_mas_activo_en_su_rol_no_se_inventa_una_comparacion(): void {
        // Rol con un solo usuario activo: el recién creado, que no tiene actividad de otros
        $rolSolo = $this->crearRolDesechable('solitario');
        $solo = TestDataFactory::crearUsuarioPrueba($this->pdo, $rolSolo, 'Detalle Rol Solitario');
        $this->creados[] = $solo['id_usuario'];
        $this->accion($solo['id_usuario'], $this->hace(1) . ' 09:00:00', 'Posiciones', 'Acción', 'solitario');

        $c = obtenerComparativaConSuRol($this->pdo, $solo['id_usuario'], 30);

        $this->assertSame(0, $c['companeros_activos']);
        $this->assertNull($c['diferencia_pct'],
            'Con una sola persona activa en el rol, decir "0%" sería inventar una referencia');
        $this->assertNull($c['ritmo_companeros']);
    }

    // El ritmo se compara por acciones POR DÍA ACTIVO. Quien estuvo de vacaciones media
    // ventana no es menos productivo: trabajó menos días.
    public function test_la_comparacion_usa_el_ritmo_por_dia_y_no_las_acciones_totales(): void {
        $rol = $this->crearRolDesechable('ritmo');
        $constante = TestDataFactory::crearUsuarioPrueba($this->pdo, $rol, 'Detalle Ritmo Constante');
        $intenso   = TestDataFactory::crearUsuarioPrueba($this->pdo, $rol, 'Detalle Ritmo Intenso');
        $this->creados[] = $constante['id_usuario'];
        $this->creados[] = $intenso['id_usuario'];

        // El constante: 4 días × 5 acciones = 20 en total, ritmo 5/día
        for ($dia = 1; $dia <= 4; $dia++) {
            for ($i = 0; $i < 5; $i++) {
                $this->accion($constante['id_usuario'], $this->hace($dia) . " 09:0{$i}:00", 'Posiciones', 'Acción', 'constante');
            }
        }
        // El intenso: 1 día × 10 acciones = 10 en total (LA MITAD), pero ritmo 10/día
        for ($i = 0; $i < 10; $i++) {
            $this->accion($intenso['id_usuario'], $this->hace(1) . " 10:0{$i}:00", 'Posiciones', 'Acción', 'intenso');
        }

        $c = obtenerComparativaConSuRol($this->pdo, $intenso['id_usuario'], 30);

        $this->assertSame(1, $c['companeros_activos']);
        $this->assertSame(10, $c['ritmo_propio']);
        $this->assertSame(5, $c['ritmo_companeros']);
        $this->assertSame(100, $c['diferencia_pct'],
            'Con la mitad de acciones totales pero el doble de ritmo diario, tiene que salir +100%');
    }

    public function test_la_comparacion_ignora_a_los_de_otro_rol(): void {
        $mismoRol = $this->crearRolDesechable('propio');
        $mirado = TestDataFactory::crearUsuarioPrueba($this->pdo, $mismoRol, 'Detalle Rol Propio');
        $ajeno  = TestDataFactory::crearUsuarioPrueba($this->pdo, $this->crearRolDesechable('ajeno'), 'Detalle Rol Ajeno');
        $this->creados[] = $mirado['id_usuario'];
        $this->creados[] = $ajeno['id_usuario'];

        $this->accion($mirado['id_usuario'], $this->hace(1) . ' 09:00:00', 'Posiciones', 'Acción', 'propio');
        for ($i = 0; $i < 50; $i++) {
            $this->accion($ajeno['id_usuario'], $this->hace(1) . " 09:0" . ($i % 10) . ":00", 'Posiciones', 'Acción', 'ajeno');
        }

        $c = obtenerComparativaConSuRol($this->pdo, $mirado['id_usuario'], 30);

        $this->assertSame(0, $c['companeros_activos'],
            'Alguien de otro rol no puede entrar en la comparación: no hace el mismo trabajo');
        $this->assertNull($c['diferencia_pct']);
    }

    // ---------------------------------------------------------------------
    // Estructura del panel
    // ---------------------------------------------------------------------

    public function test_las_horas_y_los_dias_del_usuario_vienen_completos(): void {
        $a = obtenerAnalisisUsuario($this->pdo, $this->usuario['id_usuario'], 90);

        $this->assertCount(24, $a['por_hora']);
        $this->assertSame(0, $a['por_hora'][0]['hora']);
        $this->assertSame('23:00', $a['por_hora'][23]['etiqueta']);

        $this->assertCount(7, $a['por_dia_semana']);
        $this->assertSame(
            ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'],
            array_column($a['por_dia_semana'], 'etiqueta')
        );
    }

    public function test_lo_que_hace_el_usuario_solo_cuenta_lo_suyo(): void {
        $otro = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Detalle Otro Test');
        $this->creados[] = $otro['id_usuario'];

        $this->accion($this->usuario['id_usuario'], $this->hace(1) . ' 09:00:00', 'Pruebas', 'Acción propia y única', 'mia');
        for ($i = 0; $i < 20; $i++) {
            $this->accion($otro['id_usuario'], $this->hace(1) . " 09:0" . ($i % 10) . ":00", 'Pruebas', 'Acción del otro', 'ajena');
        }

        $top = obtenerTopAccionesUsuario($this->pdo, $this->usuario['id_usuario'], 30, 8);
        $acciones = array_column($top, 'accion');

        $this->assertContains('Acción propia y única', $acciones);
        $this->assertNotContains('Acción del otro', $acciones,
            'El detalle de una persona no puede traer lo que hizo otra');
    }

    // ---------------------------------------------------------------------
    // Por HTTP
    // ---------------------------------------------------------------------

    public function test_el_endpoint_responde_con_todas_sus_secciones(): void {
        $r = $this->cliente->get('/modules/rendimiento/controller_rendimiento.php'
            . '?accion=analisis_usuario&id_usuario=' . $this->usuario['id_usuario'] . '&dias=90');

        $this->assertSame(200, $r->status);
        $datos = json_decode($r->body, true);
        $this->assertIsArray($datos, 'La respuesta no es JSON válido: ' . substr($r->body, 0, 200));

        foreach (['dias', 'jornada', 'por_hora', 'por_dia_semana', 'top_acciones', 'comparativa_rol'] as $seccion) {
            $this->assertArrayHasKey($seccion, $datos, "Falta la sección «{$seccion}»");
        }
        $this->assertSame(90, $datos['dias']);
    }

    public function test_sin_usuario_el_endpoint_avisa_en_vez_de_devolver_el_sistema_entero(): void {
        $r = $this->cliente->get('/modules/rendimiento/controller_rendimiento.php?accion=analisis_usuario&dias=90');
        $datos = json_decode($r->body, true);

        $this->assertArrayHasKey('error', $datos);
        $this->assertArrayNotHasKey('jornada', $datos);
    }

    public function test_una_ventana_inventada_cae_al_periodo_por_defecto(): void {
        foreach (['7', 'abc', '-1'] as $basura) {
            $r = $this->cliente->get('/modules/rendimiento/controller_rendimiento.php'
                . '?accion=analisis_usuario&id_usuario=' . $this->usuario['id_usuario']
                . '&dias=' . urlencode($basura));
            $datos = json_decode($r->body, true);

            $this->assertSame(RENDIMIENTO_VENTANA_POR_DEFECTO, $datos['dias'] ?? null);
        }
    }

    public function test_sin_permiso_de_rendimiento_no_se_ve_el_detalle_de_nadie(): void {
        $rolSinPermiso = $this->pdo->query(
            "SELECT r.id_rol FROM roles r
             WHERE r.id_rol NOT IN (
                 SELECT rp.id_rol FROM rolespermisos rp
                 JOIN permisos p ON p.id_permiso = rp.id_permiso
                 WHERE p.nombre_permiso = 'modulo_rendimiento'
             ) LIMIT 1"
        )->fetchColumn();

        if ($rolSinPermiso === false) {
            $this->markTestSkipped('Todos los roles tienen acceso a Rendimiento.');
        }

        $ajeno = TestDataFactory::crearUsuarioPrueba($this->pdo, (int) $rolSinPermiso, 'Detalle Sin Permiso');
        $this->creados[] = $ajeno['id_usuario'];

        $otro = new HttpClient();
        $csrf = $otro->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $otro->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $ajeno['cedula'],
            'contrasena_usuario' => $ajeno['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $r = $otro->get('/modules/rendimiento/controller_rendimiento.php'
            . '?accion=analisis_usuario&id_usuario=' . $this->usuario['id_usuario'] . '&dias=90');
        $datos = json_decode($r->body, true);

        $this->assertArrayNotHasKey('jornada', is_array($datos) ? $datos : [],
            'Un rol sin acceso a Rendimiento se llevó el detalle de otra persona');
    }
}
