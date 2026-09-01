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

    // El proveedor de Claude está implementado pero apagado a propósito. Esta prueba es el
    // seguro: si algún día alguien lo enciende sin querer (o lo deja encendido tras una
    // prueba), la suite avisa — cambiar de proveedor no es un detalle, se empieza a pagar por
    // consulta desde la primera.
    public function test_el_proveedor_de_claude_sigue_desactivado(): void {
        $this->assertFalse(defined('CHATBOT_PROVEEDOR') && CHATBOT_PROVEEDOR === 'anthropic',
            'El proveedor Anthropic está ACTIVO. Se paga por uso desde la primera consulta: '
            . 'si es a propósito, actualizá esta prueba; si no, quitá CHATBOT_PROVEEDOR de '
            . 'config/chatbot_config.php.');
    }

    // Las herramientas se declaran una sola vez, en formato OpenAI, y se traducen al de
    // Anthropic. Si se agrega una con una forma que la traducción no contempla, el error
    // aparecería recién al encender Claude — meses después y sin relación aparente.
    public function test_las_herramientas_se_traducen_bien_al_formato_de_claude(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/model_chatbot.php';
        require_once dirname(__DIR__, 2) . '/modules/chatbot/proveedor_anthropic.php';

        $enFormatoOpenAI = chatbotObtenerHerramientas();
        $enFormatoClaude = _chatbotHerramientasParaAnthropic();

        $this->assertCount(count($enFormatoOpenAI), $enFormatoClaude,
            'La traducción perdió o duplicó herramientas');

        foreach ($enFormatoClaude as $herramienta) {
            $nombre = $herramienta['name'] ?? '(sin nombre)';
            foreach (['name', 'description', 'inputSchema'] as $campo) {
                $this->assertArrayHasKey($campo, $herramienta, "«{$nombre}» quedó sin {$campo}");
            }
            $this->assertArrayHasKey('type', $herramienta['inputSchema'],
                "«{$nombre}»: el inputSchema no declara type");
            // La envoltura del formato de OpenAI no debe sobrevivir a la traducción
            $this->assertArrayNotHasKey('function', $herramienta, "«{$nombre}» conservó la clave 'function'");
            $this->assertArrayNotHasKey('parameters', $herramienta, "«{$nombre}» conservó la clave 'parameters'");
        }
    }

    // El prompt del sistema es uno solo para los dos proveedores. Buena parte de su texto son
    // reglas ganadas a fuerza de errores del bot (no declarar éxito sobre acciones fallidas,
    // no rodear los permisos), así que tener dos copias que se desincronicen sería caro.
    public function test_el_prompt_del_sistema_es_compartido_y_lleva_las_reglas_criticas(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/model_chatbot.php';

        $prompt = chatbotPromptSistema('Ana Pérez', 'Despacho');

        $this->assertStringContainsString('Ana Pérez', $prompt);
        $this->assertStringContainsString('Despacho', $prompt);
        $this->assertStringContainsString('NUNCA declares que una acción se completó', $prompt,
            'Se perdió la regla que impide que el bot informe como hecho algo que falló');
        $this->assertStringContainsString('PERMISOS', $prompt,
            'Se perdió la instrucción de no rodear las restricciones de permisos');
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
