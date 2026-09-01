<?php
// PLANTILLA — este archivo SÍ va al repositorio; el real NO.
//
// Para dejar el chatbot andando en una máquina nueva (o en el servidor):
//   1. Copiar este archivo como config/chatbot_config.php
//   2. Reemplazar PEGA-AQUI-TU-CLAVE-... por la clave real
//
// config/chatbot_config.php está en .gitignore justamente para que la clave nunca
// viaje al repositorio. Si algún día aparece en un `git status` como archivo a
// agregar, algo se rompió en el .gitignore: no lo commitees.
//
// Configuración del chatbot con IA.
//
// El código habla el formato de la API de OpenAI, así que sirve cualquier proveedor
// compatible: solo hay que cambiar las tres constantes de abajo, nada de código.
//

// En producción conviene definir las variables de entorno (CHATBOT_API_KEY, etc.)
// en vez de pegar la clave acá.
//
// ─────────────────────────────────────────────────────────────────────────────
// PROVEEDOR ACTIVO:  ★ OPCIÓN C · Claude (Anthropic) ★   — más abajo
//
// Lo único que falta para que funcione es pegar la clave en CHATBOT_ANTHROPIC_API_KEY.
// Comprobalo después con:  php scripts/probar_proveedor_chatbot.php
//
// Las opciones A (Gemini) y B (Groq) quedan documentadas por si hay que volver a ellas.
// Sus notas de límites siguen abajo porque son datos medidos que costó averiguar.
// ─────────────────────────────────────────────────────────────────────────────
//
// ⚠ EL LÍMITE QUE MUERDE ES EL DE PETICIONES POR DÍA (RPD), y es POR MODELO.
//
// Una pregunta de NutriBot NO es una petición: con function calling encadena 2 o 3
// (la primera para decidir qué herramienta usar, y una más por cada ronda de consulta).
//
// Límites reales del plan gratuito, leídos del panel de la cuenta el 2026-09-01
// (https://aistudio.google.com/rate-limit — es el ÚNICO lugar donde Google los publica;
// la documentación ya no trae la tabla y la API no los informa en las cabeceras):
//
//     Modelo                  RPM     TPM      RPD      Preguntas/día aprox.
//     gemini-3.5-flash-lite    15     250K     500      165 - 250      <- el configurado
//     gemini-3.6-flash          5     250K      20        7 - 10
//     gemini-3.7-flash          5     250K      20        7 - 10
//
// Por eso el modelo configurado es el "-lite": 25 veces más cupo diario que los flash, y
// además responde mucho más rápido (2 s contra 40 s en la misma pregunta).
//
// El tope de RPM (15) es el que se siente en ráfaga: son unas 5 preguntas por minuto.
// El de TPM no llega a molestar (cada pregunta ronda los 3.500 tokens).
//
// Si esos números dejan de alcanzar no hay arreglo por código: hay que habilitar facturación
// en https://aistudio.google.com/apikey (se paga por uso y los límites suben varios órdenes
// de magnitud) o cambiar de proveedor. Y conviene volver a mirar el panel de vez en cuando:
// Google ya recortó el RPD de los flash de 250 a 20 sin avisar.
//
// OJO: un 429 por cupo diario NO se reintenta (ver model_chatbot.php). Reintentar gastaría
// más peticiones del mismo cupo agotado, que es exactamente lo contrario de lo que hace falta.
//
// ── OPCIÓN A · Google Gemini (recomendado) ──────────────────────────────────
// Free tier con MUCHO más margen que Groq: ~1.000.000 tokens/minuto contra 8.000.
// Ese es el límite que ahogaba al chatbot, porque cada pregunta con function calling
// encadena 2-3 llamadas y cada una reenvía las definiciones de las herramientas.
// Contra: 15 peticiones por minuto (unas 5-7 preguntas/minuto, de sobra para bodega).
//
// Cómo obtener la clave:
//   1. Entrar a https://aistudio.google.com/apikey con una cuenta de Google
//   2. "Create API key" (gratis, sin tarjeta)
//   3. Pegarla abajo y descomentar el bloque
//
// Para ver qué modelos tiene habilitada la cuenta y sus límites reales:
//   php scripts/probar_proveedor_chatbot.php
//
//define('CHATBOT_API_KEY', getenv('CHATBOT_API_KEY') ?: '');  // sin usar: el proveedor activo es Claude
//efine('CHATBOT_API_URL', getenv('CHATBOT_API_URL') ?: 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions');
//define('CHATBOT_MODELO',  getenv('CHATBOT_MODELO')  ?: 'gemini-3.5-flash-lite');//



// ── OPCIÓN C · Claude (Anthropic) — ★ PROVEEDOR ACTIVO ★ ───────────────────
//
// Claude NO habla el formato de las tres constantes de arriba, así que tiene su propio camino
// en modules/chatbot/proveedor_anthropic.php. Las 23 herramientas y el prompt del sistema son
// los mismos; solo cambia la forma de la petición.
//
define('CHATBOT_PROVEEDOR', 'anthropic');
define('CHATBOT_ANTHROPIC_MODELO', 'claude-haiku-4-5');

// ▼▼▼ PEGÁ TU CLAVE DE CLAUDE ACÁ (reemplazá el texto entre comillas) ▼▼▼
//     Se saca de https://console.anthropic.com — empieza por sk-ant-
//     Mejor todavía: dejá esta línea como está y definí la variable de entorno
//     ANTHROPIC_API_KEY, así la clave no vive dentro de un archivo del proyecto.
define('CHATBOT_ANTHROPIC_API_KEY', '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');

// Solo si la API responde 400 pidiendo 'anthropic-workspace-id'. Pasa cuando la clave está
// vinculada a una identidad (creada desde una cuenta de usuario y no de servicio): ahí cada
// petición tiene que decir en qué espacio de trabajo actúa.
// El id está en console.anthropic.com → Settings → Workspaces, con forma wrkspc_...
// Si la clave no lo necesita, dejá esta línea tal cual: no se envía nada.
define('CHATBOT_ANTHROPIC_WORKSPACE_ID', 'wrkspc_01QzXAJmgC9cozgnxJUAju95');

// ── PRESUPUESTO ────────────────────────────────────────────────────────────
// Tope de gasto en dólares para el chatbot. El proveedor lleva la cuenta en la tabla
// chatbot_uso y CORTA al llegar acá, antes de hacer la llamada.
//
// OJO: NO es un límite duro. Solo cuenta lo que gasta ESTE código; si alguien usa la
// misma clave desde otro lado, acá no se ve. El freno de verdad está en
// console.anthropic.com → Settings → Billing, y hay que ponerlo igual.
//
// Con claude-haiku-4-5 cada pregunta cuesta ~define('CHATBOT_ANTHROPIC_WORKSPACE_ID', 'wrkspc_01QzXAJmgC9cozgnxJUAju95');,0125, así que  dan ~400 preguntas.
// Para ver cuánto va gastado:  php scripts/gasto_chatbot.php
// Poner 0 desactiva el control (no recomendado con un proveedor que cobra por uso).
define('CHATBOT_PRESUPUESTO_USD', 5.00);
//
// Si preferís la variable de entorno: definí ANTHROPIC_API_KEY y dejá la constante de arriba
// con el texto de relleno — el código mira primero la constante y, si es el relleno o está
// vacía, usa la variable de entorno. Después de definirla hay que REINICIAR APACHE.
//
// La clave se saca de https://console.anthropic.com — es un producto DISTINTO de la suscripción
// Claude Pro/Max, que no da acceso a la API y no descuenta nada de esto.
//
// OJO: acá NO hay plan gratuito. Se paga por uso desde la primera consulta. Precios por millón
// de tokens (referencia de junio de 2026, confirmar en la consola):
//
//     Modelo             Entrada   Salida    Costo aprox. con 20 preguntas/día
//     claude-opus-5      $5        $25       ~$37 / mes
//     claude-sonnet-5    $2        $10       ~$15 / mes
//     claude-haiku-4-5   $1        $5        ~$7  / mes
//
// (Cada pregunta encadena 2-3 llamadas y cada una reenvía las definiciones de las herramientas,
// unos 9.000 tokens de entrada y 700 de salida en total.)

// ── OPCIÓN B · Groq (en uso) ────────────────────────────────────────────────
// Gratis y rápido, pero con dos topes que ahogan el function calling:
//   - 8.000 tokens por MINUTO
//   - 200.000 tokens por DÍA  ← el que muerde de verdad
// Como cada pregunta gasta ~3.500 tokens (las herramientas se reenvían en cada
// llamada y una pregunta encadena 2-3), el tope diario da apenas ~55 preguntas.
// Verificado: los topes son de la CUENTA, no del modelo, así que cambiar de modelo
// dentro de Groq no evita los 429. Clave en https://console.groq.com
// define('CHATBOT_API_KEY',  getenv('CHATBOT_API_KEY') ?: 'PEGA-AQUI-TU-CLAVE-DE-GROQ');
// define('CHATBOT_API_URL',  getenv('CHATBOT_API_URL') ?: 'https://api.groq.com/openai/v1/chat/completions');
// define('CHATBOT_MODELO',   getenv('CHATBOT_MODELO')  ?: 'qwen/qwen3.8-27b');

// Límite de mensajes de historial que se envían como contexto al modelo.
// Más mensajes = más contexto pero más tokens por solicitud.
//
// Con Groq (8.000 tokens/minuto) conviene mantenerlo bajo: las definiciones de las
// herramientas ya ocupan ~2.100 tokens en CADA llamada y una pregunta dispara varias.
// Con Gemini se puede subir a 20 sin problema.
define('CHATBOT_LIMITE_HISTORIAL', 8);
