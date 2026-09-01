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

    // El proveedor activo tiene que estar completo. Media configuración —proveedor puesto pero
    // sin modelo, o al revés— no da un error claro: da una llamada a la API que falla con un
    // mensaje del proveedor que no menciona la configuración.
    public function test_el_proveedor_configurado_esta_completo(): void {
        // Hay que cargar model_chatbot.php explícitamente: es quien incluye chatbot_config.php.
        // Sin esto, ninguna de las constantes está definida y la prueba mide el aire — que es
        // exactamente lo que hacía la versión anterior de esta comprobación, pasando siempre
        // sin llegar a mirar la configuración.
        require_once dirname(__DIR__, 2) . '/modules/chatbot/model_chatbot.php';

        if (defined('CHATBOT_CONFIG_FALTANTE')) {
            $this->markTestSkipped('No hay config/chatbot_config.php en esta instalación.');
        }

        $esAnthropic = defined('CHATBOT_PROVEEDOR') && CHATBOT_PROVEEDOR === 'anthropic';

        if ($esAnthropic) {
            $this->assertTrue(defined('CHATBOT_ANTHROPIC_MODELO') && CHATBOT_ANTHROPIC_MODELO !== '',
                'CHATBOT_PROVEEDOR es anthropic pero falta CHATBOT_ANTHROPIC_MODELO');
            return;
        }

        // Camino compatible con OpenAI (Gemini, Groq y similares)
        foreach (['CHATBOT_API_KEY', 'CHATBOT_API_URL', 'CHATBOT_MODELO'] as $constante) {
            $this->assertTrue(defined($constante), "Falta {$constante} en config/chatbot_config.php");
        }
    }

    // El texto de relleno que trae la configuración en el lugar de la clave NO puede tomarse por
    // una clave: si se enviara a Anthropic, la respuesta sería un error de autenticación que no
    // dice nada sobre lo que de verdad pasa (que nadie la reemplazó todavía).
    public function test_la_clave_de_relleno_no_se_toma_por_una_clave(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/model_chatbot.php';
        require_once dirname(__DIR__, 2) . '/modules/chatbot/proveedor_anthropic.php';

        if (!defined('CHATBOT_ANTHROPIC_API_KEY')
            || CHATBOT_ANTHROPIC_API_KEY !== CHATBOT_ANTHROPIC_CLAVE_DE_RELLENO) {
            $this->markTestSkipped('La clave ya fue reemplazada por una real.');
        }

        $anterior = getenv('ANTHROPIC_API_KEY');
        putenv('ANTHROPIC_API_KEY');
        $clave = _chatbotAnthropicClave();
        if ($anterior !== false) { putenv('ANTHROPIC_API_KEY=' . $anterior); }

        $this->assertSame('', $clave,
            'El texto de relleno se está tratando como una clave válida');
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

    // ── Control de presupuesto ──────────────────────────────────────────────────
    //
    // Con un proveedor que cobra por uso, este freno es lo que separa "gastó de más" de "gastó
    // hasta que alguien lo notó". Se prueba de verdad —insertando gasto y comprobando que el
    // chatbot deja de llamar— y no solo mirando que la función exista.

    public function test_el_costo_por_modelo_se_calcula_bien(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/proveedor_anthropic.php';

        // Haiku 4.5: $1 por millón de entrada, $5 de salida
        $this->assertEqualsWithDelta(0.0125,
            _chatbotAnthropicCosto('claude-haiku-4-5', 9000, 700), 0.0001);
        // Opus 5: $5 / $25 — cinco veces más caro
        $this->assertEqualsWithDelta(0.0625,
            _chatbotAnthropicCosto('claude-opus-5', 9000, 700), 0.0001);

        // Un modelo que no esté en la tabla de precios se cobra a la tarifa MÁS CARA conocida.
        // Equivocarse cobrando de más hace que el freno salte antes de tiempo; al revés, dejaría
        // pasar gasto real sin contarlo, que es el error que importa evitar.
        $this->assertEqualsWithDelta(
            _chatbotAnthropicCosto('claude-opus-5', 9000, 700),
            _chatbotAnthropicCosto('un-modelo-que-no-existe', 9000, 700), 0.0001);
    }

    public function test_el_chatbot_corta_cuando_se_agota_el_presupuesto(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/model_chatbot.php';
        require_once dirname(__DIR__, 2) . '/modules/chatbot/proveedor_anthropic.php';

        if (!defined('CHATBOT_PRESUPUESTO_USD') || CHATBOT_PRESUPUESTO_USD <= 0) {
            $this->markTestSkipped('No hay presupuesto configurado.');
        }

        $gastoPrevio = chatbotAnthropicGastoAcumulado($this->pdo);

        // Se agota el presupuesto a propósito. El importe lleva una marca reconocible en los
        // tokens para poder borrar exactamente esta fila y nada más.
        $this->pdo->prepare(
            "INSERT INTO chatbot_uso (modelo, tokens_entrada, tokens_salida, costo_usd)
             VALUES ('test_auto_modelo', 1, 1, :costo)"
        )->execute([':costo' => CHATBOT_PRESUPUESTO_USD + 1]);

        try {
            $respuesta = chatbotEnviarMensajeAnthropic(
                $this->pdo, 'cuantos productos hay', [], 'Prueba', 'Administrador'
            );

            $this->assertStringContainsString('presupuesto', mb_strtolower($respuesta),
                'Con el presupuesto agotado el chatbot debe cortar y decirlo');
            // Lo importante: que NO haya llamado a la API. Si hubiera llamado, habría anotado
            // uso nuevo — y además habría gastado dinero real en una prueba.
            $this->assertEqualsWithDelta(
                $gastoPrevio + CHATBOT_PRESUPUESTO_USD + 1,
                chatbotAnthropicGastoAcumulado($this->pdo), 0.0001,
                'Se registró gasto nuevo: el chatbot llamó a la API pese a no tener presupuesto');
        } finally {
            $this->pdo->exec("DELETE FROM chatbot_uso WHERE modelo = 'test_auto_modelo'");
        }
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
