<?php
// tests/Feature/BaseUrlTest.php
//
// BASE_URL es la ruta de la aplicación dentro del dominio. La usan 71 archivos para armar
// enlaces, el action de los formularios, las rutas de las imágenes y las redirecciones — o sea
// que si queda mal, no falla una pantalla: fallan todas a la vez, y solo en el servidor.
//
// Estas pruebas cubren las dos formas de romperlo:
//   1. Que normalizarBaseUrl() devuelva algo raro para un valor de entorno mal escrito.
//   2. Que alguien escriba '/proyecto_bogeda' a mano en un enlace. Eso funciona perfecto en
//      desarrollo y se rompe únicamente al desplegar, que es el peor momento para enterarse.

use PHPUnit\Framework\TestCase;

final class BaseUrlTest extends TestCase {

    public function test_normalizar_base_url_acepta_las_formas_razonables(): void {
        // Subcarpeta, se escriba como se escriba
        $this->assertSame('/proyecto_bogeda', normalizarBaseUrl('/proyecto_bogeda'));
        $this->assertSame('/proyecto_bogeda', normalizarBaseUrl('proyecto_bogeda'));
        $this->assertSame('/proyecto_bogeda', normalizarBaseUrl('/proyecto_bogeda/'));
        $this->assertSame('/proyecto_bogeda', normalizarBaseUrl('  /proyecto_bogeda/  '));
        $this->assertSame('/bodega', normalizarBaseUrl('bodega/'));

        // Raíz del dominio: el caso normal en producción. Tiene que quedar la cadena VACÍA,
        // porque los enlaces se arman como BASE_URL . '/modules/...' y una barra suelta dejaría
        // '//modules/...'.
        $this->assertSame('', normalizarBaseUrl(''));
        $this->assertSame('', normalizarBaseUrl('/'));
        $this->assertSame('', normalizarBaseUrl('   '));
    }

    public function test_base_url_nunca_termina_en_barra(): void {
        // Si terminara en barra, cada enlace del sistema saldría con doble barra.
        $this->assertNotSame('/', substr(BASE_URL, -1),
            'BASE_URL no debe terminar en barra: los enlaces se arman como BASE_URL . "/..."');

        if (BASE_URL !== '') {
            $this->assertSame('/', BASE_URL[0], 'Si BASE_URL no está vacía, debe empezar con barra');
        }
    }

    public function test_ninguna_vista_escribe_la_ruta_del_proyecto_a_mano(): void {
        // Escribir '/proyecto_bogeda' en un enlace funciona en desarrollo y se rompe en el
        // servidor, donde la aplicación cuelga de otra ruta. La única mención legítima es la de
        // config.php, que es justamente donde se decide el valor.
        $raiz = dirname(__DIR__, 2);
        $sospechosos = [];

        foreach (['modules', 'public', 'assets'] as $carpeta) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz . '/' . $carpeta));
            foreach ($it as $archivo) {
                if (!$archivo->isFile()) { continue; }
                if (!in_array($archivo->getExtension(), ['php', 'js', 'css'], true)) { continue; }

                foreach (file($archivo->getPathname()) as $numero => $linea) {
                    if (strpos($linea, 'proyecto_bogeda') === false) { continue; }
                    // Los comentarios sí pueden nombrar la carpeta (rutas de disco, ejemplos)
                    $limpia = ltrim($linea);
                    if (str_starts_with($limpia, '//') || str_starts_with($limpia, '*')
                        || str_starts_with($limpia, '/*') || str_starts_with($limpia, '#')) {
                        continue;
                    }
                    $sospechosos[] = str_replace($raiz . DIRECTORY_SEPARATOR, '', $archivo->getPathname())
                                   . ':' . ($numero + 1) . '  ' . trim($linea);
                }
            }
        }

        $this->assertSame([], $sospechosos,
            "Estas líneas escriben la ruta del proyecto a mano en vez de usar BASE_URL:\n  "
            . implode("\n  ", $sospechosos));
    }

    public function test_las_fotos_de_perfil_se_guardan_con_ruta_relativa(): void {
        // La ruta de la foto es un DATO en la base, así que no puede llevar adentro la ruta de
        // instalación del sitio: servida desde otra ruta, esa foto apunta a una carpeta que no
        // existe. Se guarda relativa a la raíz del proyecto ('public/assets/...') y
        // rutaImagenPerfil() le antepone BASE_URL al mostrarla.
        //
        // Antes NO era así: "Editar Perfil" guardaba '/proyecto_bogeda/public/assets/...', y una
        // de las filas quedó incluso con la carpeta en MAYÚSCULAS — que en Windows resuelve
        // igual y en Linux no. crear_esquema_completo.php normaliza lo que haya quedado viejo.
        global $pdo;
        $rutas = $pdo->query(
            "SELECT imagen_url_Usuario FROM usuarios
             WHERE imagen_url_Usuario IS NOT NULL AND imagen_url_Usuario <> ''"
        )->fetchAll(PDO::FETCH_COLUMN);

        foreach ($rutas as $ruta) {
            // Una URL externa completa es válida: no depende de dónde esté instalado el sitio.
            if (str_starts_with($ruta, 'http://') || str_starts_with($ruta, 'https://')) {
                continue;
            }
            $this->assertStringStartsNotWith('/', $ruta,
                "La foto de perfil «{$ruta}» está guardada con ruta absoluta: lleva la ruta de "
                . "instalación dentro del dato y se rompe al mover el sitio de lugar");
        }
    }

    public function test_los_enlaces_de_una_pantalla_real_salen_con_base_url(): void {
        // Comprobación de punta a punta: lo que el servidor manda de verdad al navegador.
        $cliente = new HttpClient();
        $cuerpo = $cliente->get('/public/login.php')->body;

        // El formulario de login y las hojas de estilo son los dos que romperían el acceso
        // al sistema si BASE_URL quedara mal.
        $this->assertStringContainsString('href="' . BASE_URL . '/assets/css/partes/01-base.css', $cuerpo);
        $this->assertStringContainsString(BASE_URL . '/modules/login/auth.php', $cuerpo);

        // Y ninguna ruta con doble barra, que es el síntoma de una BASE_URL terminada en '/'
        $this->assertStringNotContainsString('href="//assets', $cuerpo);
        $this->assertStringNotContainsString('href="//modules', $cuerpo);
    }
}
