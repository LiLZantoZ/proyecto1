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
        // La regla cambió de forma cuando las escrituras dejaron de ser del modelo: antes era
        // "no digas que se completó si la herramienta falló"; ahora es más fuerte, porque el
        // modelo directamente no escribe y por lo tanto nunca puede saber que algo se guardó.
        $this->assertStringContainsString('NUNCA declares que algo quedó guardado', $prompt,
            'Se perdió la regla que impide que el bot informe como hecho algo que no hizo');
        $this->assertStringContainsString('NO ESCRIBES EN LA BASE DE DATOS', $prompt,
            'Se perdió la instrucción de que el modelo solo consulta');
        $this->assertStringContainsString('MENÚ DE ACCIONES', $prompt,
            'El modelo tiene que saber a dónde mandar al usuario cuando le piden una escritura');
        $this->assertStringContainsString('PERMISOS', $prompt,
            'Se perdió la instrucción de no rodear las restricciones de permisos');
    }

    // El bot y la pantalla de Programación tienen que contar lo mismo.
    //
    // No es una prueba teórica: la herramienta consultaba `despacho_programacion` a pelo, donde
    // solo hay fila para un pedido que YA se tocó. Un usuario con 7 pedidos esperando vehículo
    // —los que la pantalla le mostraba en ese instante— preguntó "qué pedidos tengo pendientes"
    // y el bot contestó que ninguno. Miraba justo el conjunto contrario.
    //
    // La única forma de que no se vuelvan a separar es que usen las mismas funciones, y eso es
    // lo que se comprueba acá: se calcula lo de la pantalla y se busca ese número en la respuesta
    // del bot.
    public function test_el_bot_cuenta_los_mismos_pedidos_pendientes_que_la_pantalla(): void {
        require_once dirname(__DIR__, 2) . '/modules/despacho/model_despacho.php';

        $grupos = agruparPedidosPorProgramacion(obtenerPedidosDespacho($this->pdo));
        $pendientesEnPantalla = count($grupos['pendientes']['pedidos']);

        $respuesta = herramientaEjecutar($this->pdo, 'consultar_programacion', ['grupo' => 'pendientes']);

        if ($pendientesEnPantalla === 0) {
            // Con cero pendientes hay dos respuestas correctas: "Pendientes: ninguno." cuando hay
            // pedidos pero todos ya tienen programación, y "No hay pedidos cargados…" cuando la
            // tabla está vacía (una base de pruebas recién creada, o antes del corte del día).
            // Lo que no puede pasar es que nombre una cantidad de pedidos pendientes.
            $texto = mb_strtolower($respuesta);
            $this->assertTrue(
                str_contains($texto, 'ninguno') || str_contains($texto, 'no hay pedidos cargados'),
                "Con cero pendientes en pantalla, el bot tiene que decir que no hay ninguno. Dijo: {$respuesta}"
            );
            $this->assertDoesNotMatchRegularExpression('/\b[1-9]\d* pedido\(s\)/', $respuesta,
                'La pantalla no tiene pendientes y el bot nombró una cantidad');
            return;
        }

        $this->assertStringContainsString("{$pendientesEnPantalla} pedido(s)", $respuesta,
            "La pantalla muestra {$pendientesEnPantalla} pedidos pendientes y el bot dice otra cosa. "
            . 'Las dos tienen que salir de obtenerPedidosDespacho() + agruparPedidosPorProgramacion().');
    }

    // ── Acciones por código, no por la IA ───────────────────────────────────────
    //
    // Las cuatro escrituras se le quitaron al modelo: ahora las dispara el usuario desde el menú
    // del widget y las ejecuta PHP. Estas pruebas fijan las dos mitades de esa decisión.

    public function test_el_modelo_ya_no_tiene_herramientas_de_escritura(): void {
        $nombres = array_map(
            fn($h) => $h['function']['name'],
            chatbotObtenerHerramientas()
        );

        // El $_SESSION del setUp tiene TODOS los permisos: si alguna escritura siguiera
        // declarada, acá aparecería.
        $escriturasOfrecidas = array_intersect($nombres, CHATBOT_HERRAMIENTAS_RETIRADAS);
        $this->assertSame([], array_values($escriturasOfrecidas),
            'El modelo volvió a recibir herramientas de escritura. Las escrituras se hacen desde '
            . 'el menú de acciones (acciones_chatbot.php), no las decide la IA.');
    }

    public function test_si_el_modelo_pide_una_escritura_no_se_ejecuta(): void {
        // Puede pedirla igual: las vio en conversaciones viejas que siguen en el historial.
        $respuesta = herramientaEjecutar($this->pdo, 'crear_producto',
            ['sku' => 99999001, 'nombre' => 'test_auto_no_deberia_crearse', 'lote' => 'x']);

        $this->assertStringContainsString('menú de acciones', $respuesta);
        $this->assertSame(0,
            (int) $this->pdo->query("SELECT COUNT(*) FROM productos WHERE Sku = 99999001")->fetchColumn(),
            'El dispatcher del modelo ejecutó una escritura que ya no le corresponde');
    }

    public function test_el_menu_de_acciones_se_recorta_por_permisos(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/acciones_chatbot.php';

        $permisosReales = $_SESSION['permisos'];
        try {
            // Con todos los permisos, las cuatro
            $this->assertCount(4, chatbotAccionesDisponibles());

            // Un rol que solo puede escribir productos ve dos: las de posiciones exigen
            // posiciones_crear / posiciones_eliminar.
            $_SESSION['permisos'] = ['productos_escribir'];
            $this->assertSame(['crear_producto', 'editar_producto'],
                array_keys(chatbotAccionesDisponibles()));

            // Sin ningún permiso de escritura, ninguna
            $_SESSION['permisos'] = ['modulo_productos'];
            $this->assertSame([], chatbotAccionesDisponibles());
        } finally {
            $_SESSION['permisos'] = $permisosReales;
        }
    }

    public function test_ejecutar_una_accion_sin_permiso_no_escribe(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/acciones_chatbot.php';

        $permisosReales = $_SESSION['permisos'];
        $_SESSION['permisos'] = ['modulo_productos'];   // puede mirar, no escribir
        try {
            $resultado = chatbotEjecutarAccion($this->pdo, 'crear_producto', [
                'sku' => 99999002, 'nombre' => 'test_auto_sin_permiso',
                'lote' => 'x', 'estado' => 'Disponible',
            ]);

            $this->assertFalse($resultado['exito']);
            $this->assertStringContainsString('permiso', mb_strtolower($resultado['mensaje']));
            $this->assertSame(0,
                (int) $this->pdo->query("SELECT COUNT(*) FROM productos WHERE Sku = 99999002")->fetchColumn(),
                'Se creó el producto pese a no tener permiso');
        } finally {
            $_SESSION['permisos'] = $permisosReales;
        }
    }

    public function test_una_accion_a_la_que_le_faltan_datos_avisa_y_no_escribe(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/acciones_chatbot.php';

        $resultado = chatbotEjecutarAccion($this->pdo, 'crear_producto', [
            'sku' => 99999003, 'nombre' => '', 'lote' => '', 'estado' => 'Disponible',
        ]);

        $this->assertFalse($resultado['exito']);
        // El mensaje nombra los campos por su ETIQUETA, que es lo que la persona ve en el
        // formulario — no por el nombre interno del campo.
        $this->assertStringContainsString('Nombre', $resultado['mensaje']);
        $this->assertStringContainsString('Lote', $resultado['mensaje']);
        $this->assertSame(0,
            (int) $this->pdo->query("SELECT COUNT(*) FROM productos WHERE Sku = 99999003")->fetchColumn());
    }

    // Los campos del formulario y la validación salen del MISMO catálogo. Si se desincronizaran,
    // el widget pediría un dato que el servidor ignora, o al revés.
    public function test_cada_accion_declara_campos_utilizables(): void {
        require_once dirname(__DIR__, 2) . '/modules/chatbot/acciones_chatbot.php';

        $tiposValidos = ['texto', 'numero', 'fecha', 'lista', 'textarea'];
        foreach (chatbotCatalogoAcciones() as $nombre => $accion) {
            $this->assertNotEmpty($accion['etiqueta'], "«{$nombre}» sin etiqueta");
            $this->assertNotEmpty($accion['permiso'], "«{$nombre}» sin permiso");
            $this->assertNotEmpty($accion['campos'], "«{$nombre}» sin campos");

            foreach ($accion['campos'] as $campo => $def) {
                $this->assertContains($def['tipo'], $tiposValidos,
                    "«{$nombre}.{$campo}» declara un tipo que el widget no sabe dibujar: {$def['tipo']}");
                $this->assertNotEmpty($def['etiqueta'], "«{$nombre}.{$campo}» sin etiqueta");
                if ($def['tipo'] === 'lista') {
                    $this->assertNotEmpty($def['opciones'] ?? [], "«{$nombre}.{$campo}» es lista y no trae opciones");
                }
            }
        }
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
