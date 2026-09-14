<?php
// tests/Feature/ServidorRedLocalTest.php
//
// El servidor en la red local de la bodega corre por http:// (sin certificado) y en modo
// producción (para no mostrarle errores de PHP a los usuarios). Esas dos cosas juntas chocan:
// producción marcaba la cookie de sesión como `secure`, el navegador no la devuelve por HTTP,
// y nadie podía iniciar sesión desde las tablets.
//
// Nada de eso se ve en desarrollo, que es donde corren las demás pruebas. Por eso estas
// levantan un PHP aparte con las variables de entorno de cada escenario: config.php decide todo
// al cargarse, y dentro de este mismo proceso ya está cargado en modo desarrollo.

use PHPUnit\Framework\TestCase;

final class ServidorRedLocalTest extends TestCase {

    // Carga config.php en un proceso nuevo con el entorno pedido y devuelve cómo quedó la
    // cookie de sesión y si se muestran los errores.
    private function cargarConfigCon(array $entorno, bool $conHttps = false): array {
        $raiz = dirname(__DIR__, 2);
        $codigo = ($conHttps ? '$_SERVER["HTTPS"] = "on";' : '')
            . 'require ' . var_export($raiz . '/config/config.php', true) . ';'
            . 'echo json_encode(["secure" => session_get_cookie_params()["secure"],'
            . ' "display_errors" => ini_get("display_errors"), "app_env" => APP_ENV]);';

        // Se hereda el entorno completo y se pisan solo las variables del escenario. En Windows
        // no es opcional: sin SystemRoot, PHP ni siquiera puede abrir el socket de MySQL.
        $env = array_merge(getenv(), $entorno);
        foreach ($entorno as $clave => $valor) {
            if ($valor === null) {
                unset($env[$clave]);
            }
        }

        $proceso = proc_open(
            [PHP_BINARY, '-r', $codigo],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $tuberias,
            $raiz,
            $env
        );
        $salida = stream_get_contents($tuberias[1]);
        $errores = stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        proc_close($proceso);

        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "config.php no cargó en el escenario pedido.\nSalida: {$salida}\nErrores: {$errores}");
        return $datos;
    }

    public function test_en_desarrollo_la_cookie_no_se_fuerza_y_los_errores_se_ven(): void {
        $r = $this->cargarConfigCon(['APP_ENV' => null, 'APP_PERMITIR_HTTP' => null]);

        $this->assertSame('development', $r['app_env']);
        $this->assertFalse($r['secure']);
        $this->assertSame('1', $r['display_errors']);
    }

    // El valor por defecto de producción tiene que seguir siendo el seguro. Un despliegue en
    // internet que se olvide de declarar nada fuerza la cookie como siempre.
    public function test_en_produccion_sin_declarar_nada_la_cookie_sigue_siendo_segura(): void {
        $r = $this->cargarConfigCon(['APP_ENV' => 'production', 'APP_PERMITIR_HTTP' => null]);

        $this->assertTrue($r['secure'],
            'Producción dejó de forzar la cookie segura por defecto: un despliegue en internet '
            . 'mandaría la sesión sin cifrar.');
    }

    // El caso del servidor de la bodega: producción, por HTTP. Si la cookie sale `secure`,
    // el navegador no la devuelve y el login no funciona para nadie.
    public function test_en_produccion_con_http_permitido_se_puede_iniciar_sesion(): void {
        $r = $this->cargarConfigCon(['APP_ENV' => 'production', 'APP_PERMITIR_HTTP' => '1']);

        $this->assertFalse($r['secure'],
            'La cookie de sesión salió marcada como secure en un servidor sin HTTPS: el navegador '
            . 'no la devuelve y nadie puede iniciar sesión desde las tablets.');
        $this->assertSame('0', $r['display_errors'],
            'Permitir HTTP no debe volver a mostrar los errores de PHP: siguen siendo producción.');
    }

    // La excepción solo apaga el FORZADO. Si la conexión de verdad es HTTPS, la cookie tiene
    // que salir segura igual.
    public function test_permitir_http_no_desprotege_una_conexion_que_si_es_https(): void {
        $r = $this->cargarConfigCon(['APP_ENV' => 'production', 'APP_PERMITIR_HTTP' => '1'], true);

        $this->assertTrue($r['secure']);
    }

    // La variable tiene que valer exactamente "1". Cualquier otra cosa ("0", "false", "no")
    // cae al valor seguro, y no al revés.
    public function test_solo_el_valor_exacto_1_permite_http(): void {
        foreach (['0', 'false', 'no', '', 'true'] as $valor) {
            $r = $this->cargarConfigCon(['APP_ENV' => 'production', 'APP_PERMITIR_HTTP' => $valor]);
            $this->assertTrue($r['secure'], "APP_PERMITIR_HTTP=\"{$valor}\" no debería permitir HTTP");
        }
    }

    // Quien escribe solo la dirección del servidor tiene que llegar a la portada. Antes esa
    // carpeta respondía 403.
    public function test_la_raiz_del_proyecto_lleva_a_la_portada(): void {
        $cliente = new HttpClient();
        $r = $cliente->get('/');

        $this->assertSame(302, $r->status, 'La raíz del proyecto no redirige (antes daba 403)');
        $this->assertStringEndsWith('/public/login.php', (string) $r->location);
    }
}
