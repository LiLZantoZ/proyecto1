<?php
// tests/Feature/ChatbotHerramientasTest.php
//
// Ejecuta TODAS las herramientas de lectura de NutriBot contra la base real.
//
// POR QUÉ HACE FALTA. Casi todas atrapan la PDOException y devuelven un texto tipo "la tabla no
// está disponible". Es lo correcto de cara al usuario —el bot no se cae— pero significa que un
// nombre de columna equivocado NO produce ningún error visible: la herramienta simplemente no
// funciona nunca, y el modelo le contesta al usuario que ese dato no está disponible. Así
// estuvieron `consultar_conciliador` (pedía `id_formato`, la columna es `id`) y
// `consultar_notificaciones` (pedía `id_notificacion`, es `id`).
//
// Peor todavía fue `consultar_movimientos`: buscaba el producto por `productos.id` y los
// movimientos con ese mismo número, pero `movimientos.id_producto` guarda el SKU. Nunca devolvió
// un movimiento y nunca dio error — respondía "no hay movimientos registrados".
//
// Esta prueba no comprueba que la respuesta sea la correcta; comprueba que la herramienta
// EJECUTE de verdad contra el esquema que hay. Es lo que ninguna otra estaba mirando.

use PHPUnit\Framework\TestCase;

final class ChatbotHerramientasTest extends TestCase {
    private PDO $pdo;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;

        require_once dirname(__DIR__, 2) . '/modules/chatbot/herramientas_chatbot.php';

        // Se simula la sesión de un Administrador: todos los permisos y sin tipo de despacho,
        // para que ninguna herramienta se corte antes de llegar a su consulta.
        $_SESSION['permisos'] = $this->pdo->query("SELECT nombre_permiso FROM permisos")
                                          ->fetchAll(PDO::FETCH_COLUMN);
        $_SESSION['usuario_id'] = (int) $this->pdo->query("SELECT id_usuario FROM usuarios LIMIT 1")->fetchColumn();
        $_SESSION['tipo_despacho'] = null;
    }

    // Cada herramienta con unos parámetros válidos, tomados de la propia base para que no
    // dependan de datos concretos.
    private function casos(): array {
        $primero = function (string $sql) {
            $valor = $this->pdo->query($sql)->fetchColumn();
            return $valor === false ? null : $valor;
        };

        return [
            'buscar_productos'             => ['termino' => 'a'],
            'detalle_producto'             => ['id_producto' => (int) $primero("SELECT id FROM productos LIMIT 1")],
            'productos_por_estado'         => ['estado' => 'Disponible'],
            'productos_por_vencer'         => ['dias' => 3650],
            'buscar_catalogo_sku'          => ['termino' => 'a'],
            'consultar_posicion'           => ['ubicacion' => (string) $primero("SELECT ubicacion FROM posiciones LIMIT 1")],
            'posiciones_disponibles'       => [],
            'consultar_movimientos'        => ['sku' => (string) $primero("SELECT id_producto FROM movimientos LIMIT 1")],
            'consultar_actividad_reciente' => [],
            'consultar_conciliador'        => [],
            'consultar_usuarios'           => [],
            'consultar_pedidos_corte'      => [],
            'consultar_vehiculos'          => [],
            'consultar_programacion'       => ['solo_pendientes' => false],
            'consultar_picking'            => ['id_vehiculo' => (int) $primero("SELECT id_vehiculo FROM despacho_vehiculos LIMIT 1")],
            'buscar_clientes_despacho'     => ['termino' => 'a'],
            'resumen_despacho'             => [],
            'estadisticas_sistema'         => [],
            'consultar_notificaciones'     => [],
        ];
    }

    public function test_todas_las_herramientas_de_lectura_ejecutan_contra_el_esquema_real(): void {
        // Frases con las que una herramienta avisa que no pudo consultar. En una base con datos
        // no deberían aparecer nunca: si aparecen, es un nombre de tabla o de columna equivocado.
        $señalesDeFallo = ['no está disponible', 'no disponible', 'Error al consultar', 'no existe. El módulo'];

        $fallando = [];
        foreach ($this->casos() as $herramienta => $params) {
            $salida = herramientaEjecutar($this->pdo, $herramienta, $params);

            foreach ($señalesDeFallo as $senal) {
                if (stripos($salida, $senal) !== false) {
                    $fallando[] = $herramienta . '  ->  ' . strtok($salida, "\n");
                    break;
                }
            }
        }

        $this->assertSame([], $fallando,
            "Estas herramientas del chatbot no pudieron consultar la base:\n  " . implode("\n  ", $fallando));
    }

    public function test_todas_las_herramientas_declaradas_tienen_permiso_y_ejecutor(): void {
        // Las tres listas tienen que coincidir: la definición que se le manda al modelo, el mapa
        // de permisos y el switch que despacha. Si una herramienta nueva se agrega solo a la
        // definición, el modelo la ofrece y el dispatcher la rechaza; y si solo se agrega al
        // switch, nunca se le ofrece al modelo.
        $_SESSION['permisos'] = $this->pdo->query("SELECT nombre_permiso FROM permisos")
                                          ->fetchAll(PDO::FETCH_COLUMN);

        foreach (chatbotObtenerHerramientas() as $definicion) {
            $nombre = $definicion['function']['name'];

            $this->assertArrayHasKey($nombre, CHATBOT_PERMISOS_HERRAMIENTAS,
                "La herramienta «{$nombre}» se le ofrece al modelo pero no está en el mapa de "
                . "permisos, así que herramientaEjecutar() la va a rechazar siempre");

            $respuesta = herramientaEjecutar($this->pdo, $nombre, []);
            $this->assertStringNotContainsString('no reconocida', $respuesta,
                "La herramienta «{$nombre}» se le ofrece al modelo pero no tiene ejecutor");
        }
    }
}
