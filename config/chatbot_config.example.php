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
// PROVEEDOR ACTIVO: descomentar UNO de los bloques.
// ─────────────────────────────────────────────────────────────────────────────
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
define('CHATBOT_API_KEY', getenv('CHATBOT_API_KEY') ?: 'PEGA-AQUI-TU-CLAVE-DE-GEMINI');
define('CHATBOT_API_URL', getenv('CHATBOT_API_URL') ?: 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions');
define('CHATBOT_MODELO',  getenv('CHATBOT_MODELO')  ?: 'gemini-2.0-flash');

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
