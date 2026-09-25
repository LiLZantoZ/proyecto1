<?php
// tests/Feature/CitasTest.php
//
// Módulo de citas de cargue y descargue. Tiene una particularidad que no tiene ningún otro:
// UNA PANTALLA PÚBLICA, sin inicio de sesión, que cualquiera puede alcanzar. Eso cambia qué hay
// que probar — acá no alcanza con que el camino feliz funcione:
//
//   · que la pantalla pública no publique los datos de quien ya reservó;
//   · que dos personas no puedan quedarse con la misma franja (la base lo impide, no el PHP);
//   · que una cita rechazada libere la franja y una confirmada no;
//   · que sin token CSRF no se cree nada;
//   · que una sola dirección de internet no pueda llenar la agenda;
//   · y que la agenda interna siga exigiendo el permiso, pantalla pública o no.

use PHPUnit\Framework\TestCase;

final class CitasTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;
    private const MARCA = 'test_auto_citas';

    private PDO $pdo;
    private array $admin;
    private HttpClient $interno;
    private array $usuariosCreados = [];

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/modules/citas/model_citas.php';

        $this->admin = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Citas Test Admin');
        $this->usuariosCreados[] = $this->admin['id_usuario'];

        $this->interno = new HttpClient();
        $csrf = $this->interno->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $this->interno->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->admin['cedula'],
            'contrasena_usuario' => $this->admin['contrasena'],
            'csrf_token'         => $csrf,
        ]);
    }

    protected function tearDown(): void {
        $this->pdo->exec("DELETE FROM citas WHERE empresa LIKE '%" . self::MARCA . "%'");
        $this->pdo->exec("DELETE FROM notificaciones WHERE mensaje LIKE '%" . self::MARCA . "%'");
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
    }

    // Un día hábil futuro distinto por prueba: el índice único hace que dos pruebas que usen la
    // misma franja choquen entre sí, y entonces fallaría la segunda por un motivo que no es suyo.
    private function diaHabilEn(int $dias): string {
        $fecha = date('Y-m-d', strtotime("+{$dias} days"));
        while (!esDiaHabilDeCitas($fecha)) {
            $fecha = date('Y-m-d', strtotime($fecha . ' +1 day'));
        }
        return $fecha;
    }

    // Una franja de ese día que no esté tomada.
    //
    // Hace falta porque diaHabilEn() puede devolver la MISMA fecha para dos números seguidos:
    // salta el domingo, así que +41 y +42 dan lo mismo cuando el 41 cae domingo. Con la hora
    // fija, esas dos pruebas chocarían contra el índice único y la segunda fallaría por un
    // motivo que no es suyo — y solo algunos días del mes, que es la peor forma de fallar.
    private function horaLibre(string $fecha): string {
        $tomadas = $this->pdo->prepare(
            "SELECT hora FROM citas WHERE fecha = :fecha AND activo = 1"
        );
        $tomadas->execute([':fecha' => $fecha]);
        $ocupadas = $tomadas->fetchAll(PDO::FETCH_COLUMN);

        foreach (franjasDeCitas() as $hora) {
            if (!in_array($hora, $ocupadas, true)) {
                return substr($hora, 0, 5);
            }
        }

        $this->fail("No queda ninguna franja libre el {$fecha}");
    }

    private function datosDeCita(string $fecha, string $hora, array $cambios = []): array {
        return array_merge([
            'fecha'              => $fecha,
            'hora'               => $hora,
            'tipo'               => 'Descargar',
            'producto'           => '20 estibas de atún',
            'nombre_solicitante' => 'Carlos Ruiz',
            'empresa'            => self::MARCA . ' Transportes',
            'telefono'           => '3001234567',
            'placa'              => 'ABC123',
        ], $cambios);
    }

    // ---------------------------------------------------------------------
    // La pantalla pública
    // ---------------------------------------------------------------------

    public function test_la_pantalla_de_agendar_se_ve_sin_iniciar_sesion(): void {
        $externo = new HttpClient();
        $r = $externo->get('/public/agendar_cita.php');

        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('Agenda tu cita', $r->body);
        $this->assertStringContainsString('name="csrf_token"', $r->body,
            'El formulario público tiene que llevar token CSRF igual que el resto del sistema');
    }

    // Lo que ve alguien de afuera al consultar un día es si la franja está libre, y nada más.
    // Quién reservó, de qué empresa y con qué producto es información de la bodega.
    public function test_las_franjas_publicas_no_revelan_quien_reservo(): void {
        $fecha = $this->diaHabilEn(20);
        crearCita($this->pdo, $this->datosDeCita($fecha, '08:00'), '10.0.0.1');

        $externo = new HttpClient();
        $r = $externo->get('/public/agendar_cita.php?accion=franjas&fecha=' . $fecha);
        $datos = json_decode($r->body, true);

        $this->assertIsArray($datos);
        $this->assertCount(9, $datos['franjas'], 'De 07:00 a 16:00 son nueve franjas de una hora');
        $this->assertStringNotContainsString(self::MARCA, $r->body,
            'La consulta pública está publicando los datos de quien reservó');

        foreach ($datos['franjas'] as $franja) {
            $this->assertArrayNotHasKey('cita', $franja);
            $this->assertArrayHasKey('ocupada', $franja);
        }
    }

    public function test_agendar_desde_la_pantalla_publica_crea_la_cita(): void {
        $fecha = $this->diaHabilEn(21);

        $externo = new HttpClient();
        $csrf = $externo->get('/public/agendar_cita.php')->extraerCampoOculto('csrf_token');
        $r = $externo->post('/public/agendar_cita.php',
            $this->datosDeCita($fecha, '09:00') + ['csrf_token' => $csrf]);

        $this->assertSame(200, $r->status);
        $this->assertMatchesRegularExpression('/class="cita-codigo">C-[A-Z0-9]{6}</', $r->body,
            'Al terminar hay que mostrarle el código de su cita');

        $cita = $this->pdo->query(
            "SELECT * FROM citas WHERE empresa LIKE '%" . self::MARCA . "%' AND fecha = '{$fecha}'"
        )->fetch(PDO::FETCH_ASSOC);

        $this->assertNotFalse($cita);
        $this->assertSame('Pendiente', $cita['estado'], 'Una cita nueva nace pendiente de respuesta');
        $this->assertSame('09:00:00', $cita['hora']);
    }

    // Esta pantalla DEBE arrancar la sesión antes de imprimir nada, y la prueba mira la cabecera
    // en vez del resultado final porque así el fallo dice qué se rompió.
    //
    // Si la sesión arranca tarde —en la primera llamada a generarTokenCSRF(), al pintar el campo
    // oculto— las cabeceras ya salieron, PHP la rechaza y no se emite la cookie. El token viaja
    // en el formulario pero no queda guardado en ninguna parte, así que al enviarlo nunca
    // coincide y NADIE puede agendar.
    //
    // Y no se rompe de golpe, sino por tamaño: PHP tiene un búfer de salida de 4.096 bytes, y
    // mientras lo impreso no lo llene la cabecera todavía no salió y la sesión alcanza a
    // arrancar. La pantalla imprimía ~1.700 bytes antes del token y entraba justo; al agregarle
    // el panel y los avisos pasó a ~4.200 y dejó de entrar. Pasó de verdad.
    public function test_la_pantalla_publica_entrega_cookie_de_sesion(): void {
        $ch = curl_init(TEST_BASE_URL . '/public/agendar_cita.php');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
        $respuesta = curl_exec($ch);
        $tamanioCabeceras = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $cabeceras = substr((string) $respuesta, 0, $tamanioCabeceras);

        $this->assertMatchesRegularExpression('/^Set-Cookie:\s*PHPSESSID=/mi', $cabeceras,
            'La pantalla pública no está entregando cookie de sesión: la sesión arranca después '
            . 'de que salieron las cabeceras, y sin sesión el token CSRF no se guarda en ningún '
            . 'lado. Nadie puede agendar.');

        // Y que no quede rastro del intento tardío en la página
        $cuerpo = substr((string) $respuesta, $tamanioCabeceras);
        $this->assertStringNotContainsString('session_start()', $cuerpo,
            'La página está mostrando la advertencia de PHP por arrancar la sesión tarde');
    }

    public function test_sin_token_csrf_no_se_crea_ninguna_cita(): void {
        $fecha = $this->diaHabilEn(22);

        $externo = new HttpClient();
        $externo->get('/public/agendar_cita.php');
        $externo->post('/public/agendar_cita.php', $this->datosDeCita($fecha, '09:00'));

        $cuantas = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM citas WHERE empresa LIKE '%" . self::MARCA . "%' AND fecha = '{$fecha}'"
        )->fetchColumn();

        $this->assertSame(0, $cuantas, 'Se creó una cita sin token CSRF');
    }

    // ---------------------------------------------------------------------
    // Una franja, una cita
    // ---------------------------------------------------------------------

    // La comprobación la hace el índice único de la base, no el PHP: entre consultar si está
    // libre e insertar hay una ventana en la que otra persona puede quedarse con la franja.
    public function test_dos_personas_no_pueden_quedarse_con_la_misma_franja(): void {
        $fecha = $this->diaHabilEn(23);

        $primera = crearCita($this->pdo, $this->datosDeCita($fecha, '10:00'), '10.0.0.1');
        $segunda = crearCita($this->pdo, $this->datosDeCita($fecha, '10:00', [
            'nombre_solicitante' => 'Otra Persona',
        ]), '10.0.0.2');

        $this->assertTrue($primera['exito']);
        $this->assertFalse($segunda['exito'], 'La segunda cita en la misma franja tiene que rechazarse');
        $this->assertArrayHasKey('hora', $segunda['errores']);

        $this->assertSame(1, (int) $this->pdo->query(
            "SELECT COUNT(*) FROM citas WHERE fecha = '{$fecha}' AND hora = '10:00:00' AND activo = 1"
        )->fetchColumn());
    }

    public function test_rechazar_libera_la_franja_y_confirmar_no(): void {
        $fecha = $this->diaHabilEn(24);

        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, '11:00'), '10.0.0.1');
        $idCita = (int) $cita['cita']['id_cita'];

        // Confirmada: la franja sigue ocupada
        $this->assertTrue(gestionarCita($this->pdo, $idCita, 'Confirmada', $this->admin['id_usuario']));
        $this->assertTrue($this->franjaOcupada($fecha, '11:00:00'),
            'Una cita confirmada tiene que seguir ocupando su franja');

        // Rechazada: vuelve a quedar libre y otra persona puede tomarla
        $this->pdo->exec("UPDATE citas SET estado = 'Pendiente', activo = 1 WHERE id_cita = {$idCita}");
        $this->assertTrue(gestionarCita($this->pdo, $idCita, 'Rechazada', $this->admin['id_usuario'], 'Sin muelle'));
        $this->assertFalse($this->franjaOcupada($fecha, '11:00:00'),
            'Al rechazar, la franja tiene que quedar libre para otro vehículo');

        $otra = crearCita($this->pdo, $this->datosDeCita($fecha, '11:00', [
            'nombre_solicitante' => 'Quien Aprovecha',
        ]), '10.0.0.3');
        $this->assertTrue($otra['exito'], 'La franja liberada tiene que poder reservarse de nuevo');

        // Y la rechazada no se borra: queda en el historial
        $rechazada = $this->pdo->query("SELECT estado, motivo_gestion FROM citas WHERE id_cita = {$idCita}")
                               ->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('Rechazada', $rechazada['estado']);
        $this->assertSame('Sin muelle', $rechazada['motivo_gestion']);
    }

    private function franjaOcupada(string $fecha, string $hora): bool {
        foreach (franjasDelDia($this->pdo, $fecha, false) as $franja) {
            if ($franja['hora'] === $hora) {
                return $franja['ocupada'];
            }
        }
        return false;
    }

    // Si dos personas de la bodega abren la agenda a la vez, la segunda en responder no puede
    // pisar lo que ya decidió la primera.
    public function test_una_cita_ya_respondida_no_se_puede_volver_a_responder(): void {
        $fecha = $this->diaHabilEn(25);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, '12:00'), '10.0.0.1');
        $idCita = (int) $cita['cita']['id_cita'];

        $this->assertTrue(gestionarCita($this->pdo, $idCita, 'Confirmada', $this->admin['id_usuario']));
        $this->assertFalse(gestionarCita($this->pdo, $idCita, 'Rechazada', $this->admin['id_usuario']),
            'La segunda respuesta tiene que avisar que ya no se pudo, no cambiar la decisión');

        $this->assertSame('Confirmada', $this->pdo->query(
            "SELECT estado FROM citas WHERE id_cita = {$idCita}")->fetchColumn());
    }

    // ---------------------------------------------------------------------
    // Validación (la pantalla es pública: nada de lo que llega es de fiar)
    // ---------------------------------------------------------------------

    public function test_se_rechazan_las_fechas_y_horas_imposibles(): void {
        $casos = [
            'ayer'                 => ['fecha' => date('Y-m-d', strtotime('-1 day')), 'hora' => '09:00', 'campo' => 'fecha'],
            'dentro de un año'     => ['fecha' => date('Y-m-d', strtotime('+400 days')), 'hora' => '09:00', 'campo' => 'fecha'],
            '31 de febrero'        => ['fecha' => date('Y') + 1 . '-02-31', 'hora' => '09:00', 'campo' => 'fecha'],
            'antes de abrir'       => ['fecha' => $this->diaHabilEn(30), 'hora' => '05:00', 'campo' => 'hora'],
            'después de cerrar'    => ['fecha' => $this->diaHabilEn(30), 'hora' => '20:00', 'campo' => 'hora'],
            'media hora partida'   => ['fecha' => $this->diaHabilEn(30), 'hora' => '09:30', 'campo' => 'hora'],
        ];

        foreach ($casos as $nombre => $caso) {
            [, $errores] = validarDatosDeCita($this->datosDeCita($caso['fecha'], $caso['hora']));
            $this->assertArrayHasKey($caso['campo'], $errores, "Se aceptó una cita «{$nombre}»");
        }
    }

    public function test_el_domingo_no_se_atiende(): void {
        $domingo = date('Y-m-d', strtotime('next sunday'));
        $this->assertFalse(esDiaHabilDeCitas($domingo));

        [, $errores] = validarDatosDeCita($this->datosDeCita($domingo, '09:00'));
        $this->assertArrayHasKey('fecha', $errores);

        // El sábado sí: la bodega recibe, aunque con menos movimiento
        $this->assertTrue(esDiaHabilDeCitas(date('Y-m-d', strtotime('next saturday'))));
    }

    public function test_se_exigen_los_datos_de_contacto(): void {
        $fecha = $this->diaHabilEn(31);

        foreach (['producto', 'nombre_solicitante', 'empresa', 'telefono'] as $campo) {
            [, $errores] = validarDatosDeCita($this->datosDeCita($fecha, '09:00', [$campo => '']));
            $this->assertArrayHasKey($campo, $errores, "Se aceptó una cita sin «{$campo}»");
        }

        // El teléfono tiene que parecer un teléfono
        [, $errores] = validarDatosDeCita($this->datosDeCita($fecha, '09:00', ['telefono' => 'llámame']));
        $this->assertArrayHasKey('telefono', $errores);
    }

    // Sin tope, una sola persona puede reservar todas las franjas de los próximos dos meses.
    public function test_una_misma_direccion_no_puede_llenar_la_agenda(): void {
        $fecha = $this->diaHabilEn(32);
        $ip = '203.0.113.77';
        $horas = ['07:00', '08:00', '09:00', '10:00', '11:00', '12:00'];

        $creadas = 0;
        $ultima = null;
        foreach ($horas as $hora) {
            $ultima = crearCita($this->pdo, $this->datosDeCita($fecha, $hora), $ip);
            if ($ultima['exito']) {
                $creadas++;
            }
        }

        $this->assertSame(CITAS_MAX_POR_IP_DIA, $creadas,
            'El tope por dirección de internet no se está aplicando');
        $this->assertFalse($ultima['exito']);
        $this->assertArrayHasKey('general', $ultima['errores']);
    }

    // ---------------------------------------------------------------------
    // El aviso al personal interno
    // ---------------------------------------------------------------------

    public function test_al_agendar_le_llega_el_aviso_a_quien_recibe_vehiculos(): void {
        $fecha = $this->diaHabilEn(33);

        $conPermiso = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM usuarios u
             JOIN rolespermisos rp ON rp.id_rol = u.id_rol
             JOIN permisos p ON p.id_permiso = rp.id_permiso
             WHERE p.nombre_permiso = 'modulo_citas' AND u.estado = 'Activo'"
        )->fetchColumn();
        $this->assertGreaterThan(0, $conPermiso);

        crearCita($this->pdo, $this->datosDeCita($fecha, '13:00'), '10.0.0.1');

        $avisos = $this->pdo->query(
            "SELECT COUNT(*) FROM notificaciones
             WHERE tipo_notificacion = 'cita' AND mensaje LIKE '%" . self::MARCA . "%'"
        )->fetchColumn();

        $this->assertSame($conPermiso, (int) $avisos,
            'Tiene que llegarle el aviso a cada usuario activo con el permiso del módulo');

        // Y el aviso dice lo que hace falta para decidir sin abrir nada más
        $mensaje = $this->pdo->query(
            "SELECT mensaje FROM notificaciones WHERE tipo_notificacion = 'cita'
             AND mensaje LIKE '%" . self::MARCA . "%' LIMIT 1"
        )->fetchColumn();
        $this->assertStringContainsString('13:00', $mensaje);
        $this->assertStringContainsString('descargar', $mensaje);
    }

    // ---------------------------------------------------------------------
    // La agenda interna sigue siendo interna
    // ---------------------------------------------------------------------

    public function test_la_agenda_interna_exige_permiso(): void {
        $rolSinPermiso = $this->pdo->query(
            "SELECT r.id_rol FROM roles r
             WHERE r.id_rol NOT IN (
                 SELECT rp.id_rol FROM rolespermisos rp
                 JOIN permisos p ON p.id_permiso = rp.id_permiso
                 WHERE p.nombre_permiso = 'modulo_citas'
             ) LIMIT 1"
        )->fetchColumn();

        if ($rolSinPermiso === false) {
            $this->markTestSkipped('Todos los roles tienen acceso a la agenda de citas.');
        }

        $ajeno = TestDataFactory::crearUsuarioPrueba($this->pdo, (int) $rolSinPermiso, 'Citas Sin Permiso');
        $this->usuariosCreados[] = $ajeno['id_usuario'];

        $otro = new HttpClient();
        $csrf = $otro->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $otro->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $ajeno['cedula'],
            'contrasena_usuario' => $ajeno['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $r = $otro->get('/modules/citas/views/citas.php');
        $this->assertStringNotContainsString('Agenda de Citas', $r->body,
            'Un rol sin el permiso entró a la agenda interna');
    }

    public function test_la_agenda_interna_muestra_la_cita_del_dia(): void {
        $fecha = $this->diaHabilEn(34);
        crearCita($this->pdo, $this->datosDeCita($fecha, '14:00'), '10.0.0.1');

        $r = $this->interno->get('/modules/citas/views/citas.php?fecha=' . $fecha);

        $this->assertSame(200, $r->status);
        $this->assertStringContainsString(self::MARCA, $r->body);
        $this->assertStringContainsString('14:00', $r->body);
        $this->assertStringContainsString('Confirmar', $r->body,
            'Una cita pendiente tiene que traer el botón para responderla');
    }

    // ---------------------------------------------------------------------
    // La vista semanal
    // ---------------------------------------------------------------------

    // El domingo es el caso que hay que fijar: si cayera en la semana SIGUIENTE, quien abriera
    // la agenda un domingo vería la semana que viene en vez de la suya, y las citas del sábado
    // anterior parecerían no existir.
    public function test_el_domingo_pertenece_a_la_semana_que_termina_y_no_a_la_siguiente(): void {
        // 2026-09-27 es domingo; su lunes es el 21, no el 28
        $this->assertSame('2026-09-21', lunesDeLaSemana('2026-09-27'));
        $this->assertSame('2026-09-21', lunesDeLaSemana('2026-09-21'));
        $this->assertSame('2026-09-21', lunesDeLaSemana('2026-09-25'));

        // Varios domingos, incluido uno que cruza el cambio de año
        $this->assertSame('2026-09-28', lunesDeLaSemana('2026-10-04'));
        $this->assertSame('2025-12-29', lunesDeLaSemana('2026-01-04'));
    }

    public function test_la_semana_trae_siete_dias_de_lunes_a_domingo(): void {
        $dias = diasDeLaSemana('2026-09-21');

        $this->assertCount(7, $dias);
        $this->assertSame(['LUN', 'MAR', 'MIÉ', 'JUE', 'VIE', 'SÁB', 'DOM'], array_column($dias, 'nombre'));
        $this->assertSame('2026-09-21', $dias[0]['fecha']);
        $this->assertSame('2026-09-27', $dias[6]['fecha']);

        // El domingo se muestra, pero cerrado: una semana a la que le falta un día se lee mal
        $this->assertTrue($dias[5]['habil'], 'El sábado se atiende');
        $this->assertFalse($dias[6]['habil'], 'El domingo no');
    }

    // La agenda muestra la semana entera: es lo que permite contestar "¿cuándo hay un hueco?"
    // sin ir avanzando día por día.
    public function test_la_agenda_muestra_las_citas_de_toda_la_semana(): void {
        $lunes = lunesDeLaSemana($this->diaHabilEn(40));
        $miercoles = date('Y-m-d', strtotime($lunes . ' +2 days'));
        $sabado = date('Y-m-d', strtotime($lunes . ' +5 days'));

        crearCita($this->pdo, $this->datosDeCita($lunes, '07:00', [
            'empresa' => self::MARCA . ' Del Lunes']), '10.0.0.1');
        crearCita($this->pdo, $this->datosDeCita($sabado, '15:00', [
            'empresa' => self::MARCA . ' Del Sabado']), '10.0.0.2');

        // Se entra por un día del medio: igual tiene que verse la semana completa
        $r = $this->interno->get('/modules/citas/views/citas.php?fecha=' . $miercoles);

        $this->assertSame(200, $r->status);
        $this->assertStringContainsString(self::MARCA . ' Del Lunes', $r->body);
        $this->assertStringContainsString(self::MARCA . ' Del Sabado', $r->body);
    }

    public function test_las_citas_de_la_semana_se_ubican_en_su_dia_y_su_hora(): void {
        $lunes = lunesDeLaSemana($this->diaHabilEn(47));
        $martes = date('Y-m-d', strtotime($lunes . ' +1 day'));

        crearCita($this->pdo, $this->datosDeCita($martes, '09:00'), '10.0.0.1');
        $semana = citasDeLaSemana($this->pdo, $lunes);

        $this->assertArrayHasKey($martes, $semana);
        $this->assertArrayHasKey('09:00:00', $semana[$martes]);
        $this->assertStringContainsString(self::MARCA, $semana[$martes]['09:00:00']['empresa']);

        // Y no se cuela en otro día
        $this->assertArrayNotHasKey($lunes, $semana);
    }

    public function test_el_mini_calendario_tiene_seis_semanas_completas(): void {
        $semanas = cuadriculaDelMes('2026-09');

        $this->assertCount(6, $semanas, 'Seis filas cubren cualquier mes sin que se corte');
        foreach ($semanas as $semana) {
            $this->assertCount(7, $semana);
        }

        // Arranca en lunes, aunque el mes empiece otro día
        $this->assertSame('2026-08-31', $semanas[0][0]['fecha']);
        $this->assertTrue($semanas[0][0]['otro_mes'], 'Los días de relleno se marcan como de otro mes');
    }

    public function test_una_fecha_inventada_en_la_url_no_rompe_la_agenda(): void {
        foreach (['no-es-fecha', '2026-13-45', '../../config/config.php', ''] as $basura) {
            $r = $this->interno->get('/modules/citas/views/citas.php?fecha=' . urlencode($basura));
            $this->assertSame(200, $r->status, "La agenda se rompió con «{$basura}»");
            $this->assertStringContainsString('Agenda de Citas', $r->body);
        }
    }

    // ---------------------------------------------------------------------
    // Consulta pública del estado (public/estado_cita.php)
    // ---------------------------------------------------------------------
    // El proveedor no tiene cuenta ni recibe correo: su único hilo con la bodega es el código.
    // Si la respuesta no se puede consultar con él, la decisión se queda adentro del sistema y
    // la persona se entera cuando llega con el camión.

    public function test_el_proveedor_ve_el_rechazo_y_el_motivo_con_su_codigo(): void {
        $fecha = $this->diaHabilEn(41);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $codigo = $cita['cita']['codigo'];

        gestionarCita($this->pdo, (int) $cita['cita']['id_cita'], 'Rechazada',
            $this->admin['id_usuario'], 'Ese día el muelle está en mantenimiento');

        $externo = new HttpClient();
        $r = $externo->get('/public/estado_cita.php?codigo=' . urlencode($codigo));

        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('no fue aprobada', $r->body,
            'La pantalla tiene que decir claramente que la cita no va');
        $this->assertStringContainsString('Ese día el muelle está en mantenimiento', $r->body,
            'El motivo escrito por la bodega es lo que el proveedor viene a buscar');
    }

    public function test_el_proveedor_ve_la_confirmacion_y_la_nota_de_la_bodega(): void {
        $fecha = $this->diaHabilEn(42);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $codigo = $cita['cita']['codigo'];

        gestionarCita($this->pdo, (int) $cita['cita']['id_cita'], 'Confirmada',
            $this->admin['id_usuario'], 'Entra por el muelle 2');

        $externo = new HttpClient();
        $r = $externo->get('/public/estado_cita.php?codigo=' . urlencode($codigo));

        $this->assertStringContainsString('confirmada', mb_strtolower($r->body));
        $this->assertStringContainsString('Entra por el muelle 2', $r->body);
        // Confirmada quiere decir que va a venir, así que le repetimos las reglas de operación.
        $this->assertStringContainsString('Primero Bello', $r->body,
            'A quien tiene cita confirmada hay que recordarle las reglas del viaje');
    }

    // Quien consulta va a escribir el código como pueda: en minúscula, sin el «C-», o con los
    // espacios que le dejó el copiar y pegar. Todas esas formas son el mismo código.
    public function test_el_codigo_se_reconoce_escrito_de_cualquier_forma(): void {
        $fecha = $this->diaHabilEn(43);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $codigo = $cita['cita']['codigo'];          // C-XXXXXX
        $sinPrefijo = substr($codigo, 2);

        $formas = [
            'tal cual'     => $codigo,
            'en minúscula' => mb_strtolower($codigo),
            'sin el C-'    => $sinPrefijo,
            'con espacios' => '  ' . mb_strtolower($sinPrefijo) . ' ',
        ];

        foreach ($formas as $comoLoEscribio => $entrada) {
            $externo = new HttpClient();
            $r = $externo->get('/public/estado_cita.php?codigo=' . urlencode($entrada));
            $this->assertStringContainsString($codigo, $r->body,
                "El código escrito {$comoLoEscribio} no encontró la cita");
        }
    }

    public function test_un_codigo_que_no_existe_no_muestra_ninguna_cita(): void {
        $externo = new HttpClient();

        foreach (['C-ZZZZZZ', 'cualquier cosa', "'; DROP TABLE citas; --", 'C-AB'] as $basura) {
            $r = $externo->get('/public/estado_cita.php?codigo=' . urlencode($basura));
            $this->assertSame(200, $r->status, "La consulta se rompió con «{$basura}»");
            $this->assertStringContainsString('No encontramos', $r->body,
                "«{$basura}» no debería encontrar ninguna cita");
            $this->assertStringNotContainsString('cita-estado-', $r->body,
                "«{$basura}» mostró el cartel de una cita");
        }

        // Y la tabla sigue en pie después del intento de inyección
        $this->assertNotFalse($this->pdo->query('SELECT 1 FROM citas LIMIT 1'));
    }

    // La pantalla es pública y el código es la única llave: no puede devolver nada que la
    // persona no haya escrito ella misma al agendar.
    public function test_la_consulta_no_publica_datos_internos(): void {
        $fecha = $this->diaHabilEn(44);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha), [
            'telefono'      => '3009998877',
            'observaciones' => 'test_auto_citas nota privada del solicitante',
        ]), '10.0.0.1');

        gestionarCita($this->pdo, (int) $cita['cita']['id_cita'], 'Confirmada', $this->admin['id_usuario']);

        $externo = new HttpClient();
        $r = $externo->get('/public/estado_cita.php?codigo=' . urlencode($cita['cita']['codigo']));

        $this->assertStringNotContainsString('3009998877', $r->body,
            'El teléfono no se publica: el código lo puede ver cualquiera que lo tenga escrito al lado');
        $this->assertStringNotContainsString('id_usuario_gestion', $r->body);
        $this->assertStringNotContainsString($this->admin['cedula'], $r->body,
            'Quién respondió la cita es información de la bodega');
    }

    // ---------------------------------------------------------------------
    // El porqué del rechazo es obligatorio
    // ---------------------------------------------------------------------
    // El `required` del formulario lo salta cualquiera con las herramientas del navegador. Sin
    // esta comprobación, el proveedor puede terminar viendo «no fue aprobada» y nada más, que
    // es exactamente lo que esta pantalla vino a evitar.

    public function test_no_se_puede_rechazar_una_cita_sin_explicar_por_que(): void {
        $fecha = $this->diaHabilEn(45);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $idCita = (int) $cita['cita']['id_cita'];

        $csrf = $this->interno->get('/modules/citas/views/citas.php?fecha=' . $fecha)
                              ->extraerCampoOculto('csrf_token');

        $this->interno->post('/modules/citas/controller_citas.php?accion=gestionar', [
            'id_cita'    => $idCita,
            'fecha'      => $fecha,
            'estado'     => 'Rechazada',
            'motivo'     => '   ',
            'csrf_token' => $csrf,
        ]);

        $this->assertSame('Pendiente', $this->pdo->query(
            "SELECT estado FROM citas WHERE id_cita = {$idCita}")->fetchColumn(),
            'Se rechazó una cita sin motivo: el proveedor se quedaría sin saber por qué');
    }

    public function test_confirmar_no_exige_motivo(): void {
        $fecha = $this->diaHabilEn(46);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $idCita = (int) $cita['cita']['id_cita'];

        $csrf = $this->interno->get('/modules/citas/views/citas.php?fecha=' . $fecha)
                              ->extraerCampoOculto('csrf_token');

        $this->interno->post('/modules/citas/controller_citas.php?accion=gestionar', [
            'id_cita'    => $idCita,
            'fecha'      => $fecha,
            'estado'     => 'Confirmada',
            'motivo'     => '',
            'csrf_token' => $csrf,
        ]);

        $this->assertSame('Confirmada', $this->pdo->query(
            "SELECT estado FROM citas WHERE id_cita = {$idCita}")->fetchColumn(),
            'Confirmar es el caso normal y no tiene por qué pedir explicación');
    }

    // El enlace a la consulta tiene que estar en LAS DOS vistas de la pantalla de agendar: el
    // formulario y la confirmación. Quien vuelve días después a ver en qué quedó su cita entra
    // por acá, y si solo estuviera en una de las dos se toparía con la que no lo trae según lo
    // que el navegador le haya guardado.
    public function test_el_enlace_a_la_consulta_sale_siempre(): void {
        $fecha = $this->diaHabilEn(47);

        $externo = new HttpClient();
        $formulario = $externo->get('/public/agendar_cita.php');
        $this->assertStringContainsString('Consulta con tu código', $formulario->body,
            'El formulario tiene que ofrecer la consulta');

        $csrf = $formulario->extraerCampoOculto('csrf_token');
        $confirmacion = $externo->post('/public/agendar_cita.php',
            $this->datosDeCita($fecha, $this->horaLibre($fecha)) + ['csrf_token' => $csrf]);

        $this->assertStringContainsString('Consulta con tu código', $confirmacion->body,
            'La confirmación también tiene que ofrecer la consulta');

        // Y ahí ya sabemos el código, así que el enlace lo lleva puesto: no hay que copiarlo.
        preg_match('/class="cita-codigo">(C-[A-Z0-9]{6})</', $confirmacion->body, $m);
        $this->assertNotEmpty($m, 'No se pudo leer el código de la confirmación');
        $this->assertStringContainsString('estado_cita.php?codigo=' . $m[1], $confirmacion->body,
            'Recién agendada ya sabemos el código: el enlace tiene que ir resuelto');
    }

    // ---------------------------------------------------------------------
    // Buscador por código en la agenda interna
    // ---------------------------------------------------------------------

    // Buscar tiene que encontrar la cita EN CUALQUIER ESTADO. Es lo que se pidió, y además es
    // la razón de ser del buscador: ver más abajo el caso de la cita tapada.
    public function test_el_buscador_encuentra_la_cita_en_cualquier_estado(): void {
        $estados = ['Pendiente' => 48, 'Confirmada' => 49, 'Rechazada' => 50, 'Cancelada' => 51];

        foreach ($estados as $estado => $dias) {
            $fecha = $this->diaHabilEn($dias);
            $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
            $codigo = $cita['cita']['codigo'];

            if ($estado !== 'Pendiente') {
                gestionarCita($this->pdo, (int) $cita['cita']['id_cita'], $estado,
                    $this->admin['id_usuario'], 'motivo de prueba');
            }

            $hallada = buscarCitaPorCodigo($this->pdo, $codigo);
            $this->assertNotNull($hallada, "El buscador no encontró una cita {$estado}");
            $this->assertSame($estado, $hallada['estado']);

            $r = $this->interno->get('/modules/citas/views/citas.php?codigo=' . urlencode($codigo));
            $this->assertSame(200, $r->status);
            $this->assertStringContainsString('id="citas-buscada"', $r->body,
                "La agenda no abrió la ficha de una cita {$estado}");
            $this->assertStringContainsString($codigo, $r->body);
        }
    }

    // EL CASO QUE JUSTIFICA EL BUSCADOR. Una cita rechazada libera su franja, así que otra puede
    // ocuparla; en la cuadrícula solo cabe una por celda y gana la vigente. La rechazada deja de
    // verse por completo, y saltar a su semana no alcanza para encontrarla: hay que traerla por
    // el código.
    public function test_encuentra_una_cita_rechazada_aunque_otra_le_haya_tomado_la_franja(): void {
        $fecha = $this->diaHabilEn(52);
        // La hora se fija en una variable porque las DOS citas tienen que caer en la misma
        // franja: es el choque que la prueba necesita provocar.
        $hora = $this->horaLibre($fecha);

        $primera = crearCita($this->pdo, $this->datosDeCita($fecha, $hora), '10.0.0.1');
        $this->assertTrue($primera['exito']);
        $codigoRechazado = $primera['cita']['codigo'];
        gestionarCita($this->pdo, (int) $primera['cita']['id_cita'], 'Rechazada',
            $this->admin['id_usuario'], 'Ese día no hay muelle');

        $segunda = crearCita($this->pdo, $this->datosDeCita($fecha, $hora, [
            'nombre_solicitante' => 'Quien Aprovecha',
        ]), '10.0.0.3');
        $this->assertTrue($segunda['exito'], 'La franja liberada tenía que poder reservarse');

        // La cuadrícula de esa semana muestra la nueva, no la rechazada
        $celda = citasDeLaSemana($this->pdo, lunesDeLaSemana($fecha))[$fecha][$hora . ':00'];
        $this->assertSame($segunda['cita']['codigo'], $celda['codigo'],
            'En la celda tiene que verse la cita vigente');

        // Y aun así el buscador la trae
        $r = $this->interno->get('/modules/citas/views/citas.php?codigo=' . urlencode($codigoRechazado));
        $this->assertStringContainsString($codigoRechazado, $r->body,
            'Una cita rechazada y tapada por otra solo se puede alcanzar por su código');
        $this->assertStringContainsString('Ese día no hay muelle', $r->body,
            'Con la cita tiene que venir el motivo del rechazo');
    }

    // Buscar abre la agenda en la semana de esa cita, no en la de hoy: si no, la ficha saldría
    // sobre una semana que no tiene nada que ver con lo que se está mirando.
    public function test_buscar_salta_a_la_semana_de_la_cita(): void {
        $fecha = $this->diaHabilEn(53);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');

        $r = $this->interno->get('/modules/citas/views/citas.php?codigo=' . urlencode($cita['cita']['codigo']));

        $this->assertStringContainsString("CITAS_LUNES = '" . lunesDeLaSemana($fecha) . "'", $r->body,
            'La agenda tenía que abrirse en la semana de la cita encontrada');
    }

    // El campo lo llena una persona a mano: lo que escriba mal no puede romper la agenda ni
    // llegar a la base.
    public function test_un_codigo_invalido_en_el_buscador_no_rompe_la_agenda(): void {
        foreach (['C-NOEXIS', 'cualquier cosa', "'; DROP TABLE citas; --", 'C-AB', ''] as $basura) {
            $r = $this->interno->get('/modules/citas/views/citas.php?codigo=' . urlencode($basura));

            $this->assertSame(200, $r->status, "La agenda se rompió con «{$basura}»");
            $this->assertStringContainsString('Agenda de Citas', $r->body);
            $this->assertStringNotContainsString('id="citas-buscada"', $r->body,
                "«{$basura}» abrió la ficha de alguna cita");
        }

        $this->assertNotFalse($this->pdo->query('SELECT 1 FROM citas LIMIT 1'));
    }

    // El buscador está detrás del permiso del módulo, como el resto de la agenda: es la ficha
    // completa de la cita, con teléfono incluido, no la consulta recortada del proveedor.
    public function test_el_buscador_tambien_exige_el_permiso(): void {
        $rolSinPermiso = $this->pdo->query(
            "SELECT r.id_rol FROM roles r
             WHERE r.id_rol NOT IN (
                 SELECT rp.id_rol FROM rolespermisos rp
                 JOIN permisos p ON p.id_permiso = rp.id_permiso
                 WHERE p.nombre_permiso = 'modulo_citas'
             ) LIMIT 1"
        )->fetchColumn();

        if ($rolSinPermiso === false) {
            $this->markTestSkipped('Todos los roles tienen acceso a la agenda de citas.');
        }

        $fecha = $this->diaHabilEn(54);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha), [
            'telefono' => '3005554433',
        ]), '10.0.0.1');

        $ajeno = TestDataFactory::crearUsuarioPrueba($this->pdo, (int) $rolSinPermiso, 'Citas Buscador Sin Permiso');
        $this->usuariosCreados[] = $ajeno['id_usuario'];

        $otro = new HttpClient();
        $csrf = $otro->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $otro->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $ajeno['cedula'],
            'contrasena_usuario' => $ajeno['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $r = $otro->get('/modules/citas/views/citas.php?codigo=' . urlencode($cita['cita']['codigo']));
        $this->assertStringNotContainsString('3005554433', $r->body,
            'Sin el permiso no se puede sacar la ficha completa de una cita buscándola por código');
    }

    // ---------------------------------------------------------------------
    // Listas desplegables de la leyenda
    // ---------------------------------------------------------------------

    public function test_la_leyenda_agrupa_los_codigos_del_mes_por_estado(): void {
        $fecha = $this->diaHabilEn(55);
        $mes = substr($fecha, 0, 7);

        $pendiente = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $confirmada = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $rechazada = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');

        gestionarCita($this->pdo, (int) $confirmada['cita']['id_cita'], 'Confirmada', $this->admin['id_usuario']);
        gestionarCita($this->pdo, (int) $rechazada['cita']['id_cita'], 'Rechazada',
            $this->admin['id_usuario'], 'sin muelle');

        $listas = codigosDelMesPorEstado($this->pdo, $mes);

        $codigos = fn($estado) => array_column($listas[$estado], 'codigo');
        $this->assertContains($pendiente['cita']['codigo'], $codigos('Pendiente'));
        $this->assertContains($confirmada['cita']['codigo'], $codigos('Confirmada'));
        $this->assertContains($rechazada['cita']['codigo'], $codigos('Rechazada'));

        // Y cada una está en UNA sola lista
        $this->assertNotContains($pendiente['cita']['codigo'], $codigos('Confirmada'));
        $this->assertNotContains($confirmada['cita']['codigo'], $codigos('Rechazada'));
    }

    // Una cancelada se ve igual que una rechazada en la cuadrícula —gris y tachada—, así que va
    // en la misma lista. Si cayera fuera de las tres, desaparecería de la leyenda sin que nadie
    // lo note.
    public function test_una_cita_cancelada_aparece_junto_a_las_rechazadas(): void {
        $fecha = $this->diaHabilEn(56);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        gestionarCita($this->pdo, (int) $cita['cita']['id_cita'], 'Cancelada',
            $this->admin['id_usuario'], 'la canceló el proveedor');

        $listas = codigosDelMesPorEstado($this->pdo, substr($fecha, 0, 7));

        $this->assertContains($cita['cita']['codigo'], array_column($listas['Rechazada'], 'codigo'),
            'Una cancelada tiene que poder encontrarse desde la leyenda');
    }

    // La lista es del mes que se está mirando, no de toda la historia. Es una decisión, no un
    // descuido: sin techo crecería hasta volverse inútil, y el rótulo de la pantalla lo dice.
    public function test_la_leyenda_solo_trae_las_citas_del_mes_pedido(): void {
        $fecha = $this->diaHabilEn(57);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');

        $otroMes = date('Y-m', strtotime(substr($fecha, 0, 7) . '-01 +2 months'));
        $listas = codigosDelMesPorEstado($this->pdo, $otroMes);

        foreach ($listas as $estado => $lista) {
            $this->assertNotContains($cita['cita']['codigo'], array_column($lista, 'codigo'),
                "Una cita de otro mes se coló en la lista de {$estado}");
        }
    }

    public function test_un_mes_mal_escrito_no_llega_a_la_base(): void {
        foreach (['no-es-mes', '2026-13', "2026-09'; DROP TABLE citas; --", ''] as $basura) {
            $listas = codigosDelMesPorEstado($this->pdo, $basura);

            $this->assertSame(['Pendiente', 'Confirmada', 'Rechazada'], array_keys($listas),
                "«{$basura}» devolvió algo que no son las tres listas");
            foreach ($listas as $lista) {
                $this->assertSame([], $lista);
            }
        }

        $this->assertNotFalse($this->pdo->query('SELECT 1 FROM citas LIMIT 1'));
    }

    // La leyenda pinta los códigos como enlaces al MISMO camino del buscador. Si alguna vez se
    // separaran, habría dos formas de abrir una cita comportándose distinto.
    public function test_la_leyenda_enlaza_cada_codigo_a_su_cita(): void {
        $fecha = $this->diaHabilEn(58);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $codigo = $cita['cita']['codigo'];

        $r = $this->interno->get('/modules/citas/views/citas.php?fecha=' . $fecha
            . '&mes=' . substr($fecha, 0, 7));

        $this->assertStringContainsString('citas-leyenda-grupo', $r->body,
            'La leyenda tiene que ser desplegable');
        $this->assertStringContainsString('citas.php?codigo=' . urlencode($codigo), $r->body,
            'Cada código de la leyenda tiene que llevar a su cita');

        // Y ese enlace hace lo que promete
        $salto = $this->interno->get('/modules/citas/views/citas.php?codigo=' . urlencode($codigo));
        $this->assertStringContainsString('id="citas-buscada"', $salto->body,
            'Tocar un código de la leyenda tiene que abrir la ficha de esa cita');
        $this->assertStringContainsString("CITAS_LUNES = '" . lunesDeLaSemana($fecha) . "'", $salto->body,
            'Y dejar la agenda en la semana donde cayó');
    }


    // ---------------------------------------------------------------------
    // El contador de pendientes lleva a la cita
    // ---------------------------------------------------------------------
    // Estas pruebas miran la agenda ENTERA, no solo las citas que crean: el contador de la
    // pantalla también las cuenta todas, y comprobarlo sobre un subconjunto dejaría pasar
    // justamente el error que importa.

    // El destino es la cita que llega antes. Se comprueba contra el mínimo real de la tabla y no
    // contra las dos citas que crea la prueba, porque la agenda puede tener otras más tempranas
    // y entonces la respuesta correcta es una de ellas.
    public function test_el_contador_apunta_a_la_pendiente_mas_temprana(): void {
        // Creada al revés a propósito: si ordenara por cuándo se pidió en vez de por cuándo
        // llega, el mínimo de la tabla y lo que devuelve dejarían de coincidir.
        $lejos = $this->diaHabilEn(36);
        $cerca = $this->diaHabilEn(38);
        $this->assertTrue(crearCita($this->pdo, $this->datosDeCita($lejos, $this->horaLibre($lejos)), '10.0.0.1')['exito']);
        $this->assertTrue(crearCita($this->pdo, $this->datosDeCita($cerca, $this->horaLibre($cerca)), '10.0.0.1')['exito']);

        $proxima = proximaCitaPendiente($this->pdo);
        $this->assertNotNull($proxima);

        $masTemprana = $this->pdo->query(
            "SELECT MIN(CONCAT(fecha, ' ', hora)) FROM citas
             WHERE estado = 'Pendiente' AND fecha >= CURDATE()"
        )->fetchColumn();

        $this->assertSame($masTemprana, $proxima['fecha'] . ' ' . $proxima['hora'],
            'El contador tiene que llevar al camión que está por llegar, no a otro');
    }

    // EL NÚMERO Y EL DESTINO TIENEN QUE MIRAR LO MISMO. Si contara unas citas y llevara a otras,
    // diría "3 pendientes" y el clic caería en una cuarta que no está en esa cuenta — o en
    // ninguna, y el contador sería un botón muerto.
    public function test_el_contador_solo_apunta_a_citas_que_esta_contando(): void {
        $fecha = $this->diaHabilEn(26);
        $cita = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $this->assertTrue($cita['exito']);
        gestionarCita($this->pdo, (int) $cita['cita']['id_cita'], 'Confirmada', $this->admin['id_usuario']);

        // Una cita pendiente cuya fecha YA PASÓ: nadie la respondió y el día llegó igual. El
        // contador no la cuenta —filtra por fecha >= hoy— así que tampoco puede ser el destino,
        // o el número y el clic dejarían de hablar de lo mismo.
        //
        // Se inserta a mano porque crearCita() rechaza las fechas pasadas, con razón: esta
        // situación no se llega agendando, se llega dejando pasar el tiempo.
        $ayer = date('Y-m-d', strtotime('-1 day'));
        $vencida = $this->pdo->prepare(
            "INSERT INTO citas (codigo, fecha, hora, tipo, producto, nombre_solicitante,
                                empresa, telefono, placa, estado, activo, ip_solicitante)
             VALUES (:codigo, :fecha, '07:00:00', 'Descargar', 'carga que nadie respondió',
                     'Nadie Respondio', :empresa, '3001112233', 'ZZZ999', 'Pendiente', 1, '10.0.0.9')"
        );
        $codigoVencido = 'C-VENC01';
        $vencida->execute([
            ':codigo'  => $codigoVencido,
            ':fecha'   => $ayer,
            ':empresa' => self::MARCA . ' Vencida',
        ]);

        $proxima = proximaCitaPendiente($this->pdo);
        if ($proxima !== null) {
            $this->assertNotSame($cita['cita']['codigo'], $proxima['codigo'],
                'Una cita ya respondida no puede ser el destino del contador');
            $this->assertNotSame($codigoVencido, $proxima['codigo'],
                'El contador no cuenta las citas cuya fecha pasó, así que tampoco puede llevar a una');
        }

        $cuantas = contarCitasPendientes($this->pdo);
        if ($cuantas > 0) {
            $this->assertNotNull($proxima, "Dice {$cuantas} pendientes pero no lleva a ninguna");
        } else {
            $this->assertNull($proxima, 'Dice cero pendientes pero lleva a una');
        }
    }

    // Responder una y volver a tocar el contador tiene que llevar a otra: es lo que convierte al
    // contador en una fila que se recorre hasta llegar a cero.
    public function test_al_responder_una_baja_la_cuenta_y_cambia_el_destino(): void {
        $fecha = $this->diaHabilEn(28);
        $mia = crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1');
        $this->assertTrue($mia['exito']);
        $codigo = $mia['cita']['codigo'];

        $antes = contarCitasPendientes($this->pdo);

        gestionarCita($this->pdo, (int) $mia['cita']['id_cita'], 'Confirmada', $this->admin['id_usuario']);

        $this->assertSame($antes - 1, contarCitasPendientes($this->pdo),
            'Responder una cita tiene que bajar la cuenta');

        $despues = proximaCitaPendiente($this->pdo);
        if ($despues !== null) {
            $this->assertNotSame($codigo, $despues['codigo'],
                'El contador siguió apuntando a una cita ya respondida');
        }
    }

    // Y en la pantalla: el contador es un enlace al mismo ?codigo=... que ya abre la ficha, así
    // que hereda el salto a la semana y los botones de responder sin repetir nada.
    public function test_la_pantalla_pinta_el_contador_como_enlace_a_esa_cita(): void {
        $fecha = $this->diaHabilEn(39);
        $this->assertTrue(crearCita($this->pdo, $this->datosDeCita($fecha, $this->horaLibre($fecha)), '10.0.0.1')['exito']);

        $proxima = proximaCitaPendiente($this->pdo);
        $this->assertNotNull($proxima);

        $r = $this->interno->get('/modules/citas/views/citas.php');
        $this->assertMatchesRegularExpression(
            '/class="citas-lateral-pendientes"\s+href="[^"]*codigo=' . preg_quote(urlencode($proxima['codigo']), '/') . '"/',
            $r->body,
            'El contador tiene que ser un enlace a la próxima cita sin responder');

        $salto = $this->interno->get('/modules/citas/views/citas.php?codigo=' . urlencode($proxima['codigo']));
        $this->assertStringContainsString('id="citas-buscada"', $salto->body,
            'Ese enlace tiene que abrir la ficha, que es donde están los botones de responder');
        $this->assertStringContainsString("CITAS_LUNES = '" . lunesDeLaSemana($proxima['fecha']) . "'", $salto->body,
            'Y dejar la agenda en la semana de esa cita');
    }
}
