<?php
// tests/Feature/EloquentBladeTest.php
//
// Fija la infraestructura de Eloquent y Blade. Lo que se vigila acá no son cálculos sino
// decisiones de montaje, y todas comparten la misma característica: si se rompen, el sistema
// sigue funcionando en desarrollo y falla en producción.
//
//   · Que Eloquent use LA MISMA conexión PDO que el resto del código. Si abre la suya, cada
//     petición usa dos conexiones a MySQL: con 100 usuarios son 200 simultáneas contra un
//     max_connections que viene en 151. En local, con un usuario, no se nota nunca.
//   · Que los modelos no intenten escribir created_at/updated_at, porque ninguna de las 33
//     tablas las tiene.
//   · Que la contraseña y los tokens no salgan al serializar un usuario.
//   · Que los filtros por mes usen un RANGO de fechas y no DATE_FORMAT, que descarta el índice.
//   · Que Blade escape por defecto.

use App\Modelos\Actividad;
use App\Modelos\Rol;
use App\Modelos\Usuario;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;

final class EloquentBladeTest extends TestCase {
    private PDO $pdo;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
    }

    // -----------------------------------------------------------------
    // Montaje de Eloquent
    // -----------------------------------------------------------------

    public function test_eloquent_usa_la_misma_conexion_que_el_resto_del_codigo(): void {
        $pdoDeEloquent = Capsule::connection()->getPdo();

        $this->assertSame($this->pdo, $pdoDeEloquent,
            'Eloquent abrió su propia conexión a MySQL. Con 100 usuarios eso duplica las '
            . 'conexiones simultáneas (200 contra un max_connections de 151 por defecto). '
            . 'Ver setPdo() en config/eloquent.php.');
    }

    public function test_eloquent_y_pdo_ven_lo_mismo(): void {
        $porPdo = (int) $this->pdo->query("SELECT COUNT(*) FROM historial_actividades")->fetchColumn();
        $porEloquent = Actividad::count();

        $this->assertSame($porPdo, $porEloquent);
    }

    // Compartir la conexión tiene una contrapartida: una transacción abierta por un lado la ve
    // el otro. Es lo que se quiere (son la misma sesión de base de datos), pero conviene que
    // esté comprobado y no sea una sorpresa.
    public function test_una_transaccion_abierta_con_pdo_la_ve_eloquent(): void {
        $this->pdo->beginTransaction();
        try {
            $this->assertTrue(Capsule::connection()->getPdo()->inTransaction(),
                'Si Eloquent no viera la transacción, serían dos sesiones distintas de MySQL');
        } finally {
            $this->pdo->rollBack();
        }
    }

    // -----------------------------------------------------------------
    // Convenciones de los modelos
    // -----------------------------------------------------------------

    public function test_los_modelos_no_esperan_created_at_ni_updated_at(): void {
        foreach ([Actividad::class, Usuario::class, Rol::class] as $clase) {
            $modelo = new $clase();
            $this->assertFalse($modelo->usesTimestamps(),
                "{$clase} tiene los timestamps activos, y su tabla no tiene created_at/updated_at: "
                . 'el primer guardado fallaría con "Unknown column".');
        }
    }

    public function test_cada_modelo_declara_su_clave_primaria_real(): void {
        $esperadas = [
            Actividad::class => ['historial_actividades', 'id'],
            Usuario::class   => ['usuarios', 'id_usuario'],
            Rol::class       => ['roles', 'id_rol'],
        ];

        foreach ($esperadas as $clase => [$tabla, $clave]) {
            $modelo = new $clase();
            $this->assertSame($tabla, $modelo->getTable());
            $this->assertSame($clave, $modelo->getKeyName());

            // Y que sea de verdad la clave primaria de la tabla, no lo que creemos
            $real = $this->pdo->query("SHOW KEYS FROM `{$tabla}` WHERE Key_name = 'PRIMARY'")
                              ->fetch(PDO::FETCH_ASSOC);
            $this->assertSame($real['Column_name'], $clave,
                "{$clase} declara «{$clave}» pero la tabla tiene «{$real['Column_name']}»");
        }
    }

    public function test_la_contrasena_no_sale_al_serializar_un_usuario(): void {
        $usuario = Usuario::first();
        $this->assertNotNull($usuario, 'Se necesita al menos un usuario en la base');

        $comoArray = $usuario->toArray();
        $comoJson = json_decode($usuario->toJson(), true);

        foreach (['contrasena_usuario', 'token_recuperacion', 'token_expiracion'] as $secreto) {
            $this->assertArrayNotHasKey($secreto, $comoArray,
                "«{$secreto}» sale en toArray(): cualquier endpoint que devuelva un usuario "
                . 'en JSON estaría publicando eso.');
            $this->assertArrayNotHasKey($secreto, $comoJson);
        }

        // Pero el modelo sí lo tiene disponible para el código que lo necesita (login)
        $this->assertNotEmpty($usuario->contrasena_usuario,
            'Ocultarlo de la serialización no debe ocultarlo del código');
    }

    public function test_las_relaciones_traen_el_rol_del_usuario(): void {
        $usuario = Usuario::with('rol')->whereNotNull('id_rol')->first();
        if ($usuario === null) {
            $this->markTestSkipped('No hay usuarios con rol asignado.');
        }

        $this->assertInstanceOf(Rol::class, $usuario->rol);
        $this->assertNotEmpty($usuario->rol->nombre_rol);
    }

    // -----------------------------------------------------------------
    // Los filtros por fecha tienen que poder usar el índice
    // -----------------------------------------------------------------

    // DATE_FORMAT(fecha_hora, '%Y-%m') = '2026-08' sería lo obvio de escribir y es lo que hay
    // que evitar: envolver la columna en una función obliga a MySQL a calcularla fila por fila,
    // descarta idx_fecha_hora y recorre la tabla entera. Con 175.000 filas por mes se nota.
    public function test_el_filtro_de_mes_se_traduce_a_un_rango_y_no_a_date_format(): void {
        $sql = Actividad::delMes('2026-08')->toSql();

        $this->assertStringNotContainsString('DATE_FORMAT', strtoupper($sql),
            'El filtro de mes está envolviendo la columna en una función: adiós al índice');
        $this->assertStringContainsString('>=', $sql);
        $this->assertStringContainsString('<', $sql);
    }

    // Se comprueba que el índice sea CANDIDATO (possible_keys), no que MySQL lo use (type).
    //
    // La diferencia importa y costó una prueba mal planteada: con el rango bien escrito, MySQL
    // igual puede elegir recorrer la tabla, y tiene razón cuando el mes es casi toda la tabla
    // (hoy agosto son 10.470 de 10.944 filas, el 96%: a esa proporción el escaneo completo
    // sale más barato que el índice más la búsqueda de cada fila). Eso depende de los datos,
    // no del código, y con 2 millones de filas al año la elección se invierte sola.
    //
    // Lo que el código SÍ decide es si el índice puede siquiera considerarse. Medido en esta
    // misma base: con el rango, possible_keys = idx_fecha_hora; con
    // DATE_FORMAT(fecha_hora, '%Y-%m') = '2026-08', possible_keys = NULL. Eso es lo que se fija.
    public function test_el_indice_de_fecha_queda_disponible_para_el_optimizador(): void {
        $consulta = Actividad::delMes('2026-08');

        $stmt = $this->pdo->prepare("EXPLAIN {$consulta->toSql()}");
        $stmt->execute($consulta->getBindings());
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertStringContainsString('idx_fecha_hora', (string) $plan['possible_keys'],
            'MySQL no puede ni considerar el índice de fecha para esta consulta: la columna '
            . 'debe de estar envuelta en una función. Plan: ' . json_encode($plan));
    }

    public function test_el_mes_delimita_de_verdad(): void {
        $agosto = Actividad::delMes('2026-08')->count();
        $septiembre = Actividad::delMes('2026-09')->count();
        $ambos = Actividad::entre('2026-08-01 00:00:00', '2026-10-01 00:00:00')->count();

        $this->assertSame($agosto + $septiembre, $ambos,
            'Los meses se solapan o dejan un hueco: el límite superior tiene que ser exclusivo');
    }

    // -----------------------------------------------------------------
    // Blade
    // -----------------------------------------------------------------

    public function test_blade_escapa_por_defecto(): void {
        $plantilla = ROOT_PATH . '/recursos/vistas/_prueba_escape.blade.php';
        file_put_contents($plantilla, 'escapado: {{ $x }} | crudo: {!! $x !!}');

        try {
            $html = vista('_prueba_escape', ['x' => '<script>alert(1)</script>']);
        } finally {
            unlink($plantilla);
        }

        $this->assertStringContainsString('&lt;script&gt;', $html,
            '{{ }} tiene que escapar solo: es la mitad del motivo para usar Blade');
        $this->assertStringContainsString('<script>alert(1)</script>', $html,
            '{!! !!} tiene que dejar pasar el HTML, para los casos en que se quiere a propósito');
    }

    public function test_el_panel_de_meses_guardados_se_renderiza_con_blade(): void {
        require_once ROOT_PATH . '/config/archivo_trazabilidad.php';

        $html = vista('trazabilidad.meses-guardados', [
            'archivos'   => listarArchivosTrazabilidad(),
            'pendientes' => [],
            'baseUrl'    => BASE_URL,
            'csrf'       => 'token-de-prueba',
        ]);

        $this->assertStringContainsString('Meses guardados', $html);
        $this->assertStringNotContainsString('<?php', $html,
            'Quedó PHP sin compilar en la salida: la plantilla no pasó por Blade');
    }

    public function test_la_plantilla_escapa_los_datos_que_recibe(): void {
        $html = vista('trazabilidad.meses-guardados', [
            'archivos'   => [[
                'mes'      => '2026-08',
                'etiqueta' => '<script>alert(1)</script>',
                'peso'     => '1 KB',
                'generado' => '01/09/2026 03:30',
            ]],
            'pendientes' => [],
            'baseUrl'    => BASE_URL,
            'csrf'       => 'token-de-prueba',
        ]);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html,
            'La plantilla dejó pasar HTML sin escapar');
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    // -----------------------------------------------------------------
    // El módulo migrado sigue devolviendo lo mismo que antes
    // -----------------------------------------------------------------

    public function test_el_modelo_migrado_devuelve_las_mismas_claves_que_antes(): void {
        require_once ROOT_PATH . '/modules/trazabilidad/model_trazabilidad.php';

        $filas = obtenerTrazabilidad($this->pdo, '2026-08');
        if (empty($filas)) {
            $this->markTestSkipped('No hay actividad en 2026-08 para comprobar.');
        }

        // Estas claves las consumen la vista, el controlador y el archivador mensual: si
        // cambian, esas tres pantallas salen vacías sin ningún error.
        $this->assertSame(
            ['id', 'fecha_hora', 'fecha_formateada', 'modulo', 'accion', 'detalle',
             'nombre_usuario', 'nombre_rol'],
            array_keys($filas[0])
        );
    }

    public function test_la_busqueda_paginada_respeta_el_filtro_de_mes(): void {
        require_once ROOT_PATH . '/modules/trazabilidad/model_trazabilidad.php';

        // El riesgo real del constructor de consultas: si los OR de la búsqueda no van
        // agrupados entre paréntesis, se mezclan con el AND del mes y la búsqueda empieza a
        // traer filas de otros meses. Pasa en silencio.
        $resultado = obtenerTrazabilidadPaginada($this->pdo, 'sesion', 1, 50, '2026-09');

        if (empty($resultado['filas'])) {
            $this->markTestSkipped('No hay coincidencias en 2026-09 para comprobar.');
        }

        foreach ($resultado['filas'] as $fila) {
            $this->assertSame('09/2026', substr($fila['fecha_formateada'], 3, 7),
                'Se coló una fila de otro mes: a los OR de la búsqueda les faltan paréntesis');
        }
    }

    public function test_el_total_paginado_coincide_con_las_filas_que_hay(): void {
        require_once ROOT_PATH . '/modules/trazabilidad/model_trazabilidad.php';

        $resultado = obtenerTrazabilidadPaginada($this->pdo, '', 1, 50, '2026-08');
        $real = Actividad::delMes('2026-08')->count();

        $this->assertSame($real, $resultado['total'],
            'El contador de páginas no cuenta lo mismo que la consulta de filas');
    }
}
