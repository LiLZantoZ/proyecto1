<?php
// tests/Support/HttpClient.php
// Cliente HTTP delgado sobre cURL para las pruebas de Feature: mantiene una cookie-jar
// propia (sesión independiente por prueba) y no sigue redirects automáticamente, porque
// justamente lo que casi todas las pruebas necesitan verificar es A DÓNDE redirige el
// servidor (Location) y con qué código, no el contenido de la página final.

final class HttpResponse {
    public function __construct(
        public readonly int $status,
        public readonly ?string $location,
        public readonly string $body
    ) {}

    // Extrae el valor de un campo hidden <input type="hidden" name="$campo" value="...">
    // del cuerpo de la respuesta — usado para sacar el csrf_token de una página GET.
    public function extraerCampoOculto(string $campo): ?string {
        if (preg_match('/name="' . preg_quote($campo, '/') . '"\s+value="([^"]*)"/', $this->body, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES);
        }
        return null;
    }
}

final class HttpClient {
    private string $cookieJar;

    public function __construct() {
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'bogeda_test_cookies_');
    }

    public function __destruct() {
        if (file_exists($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public function get(string $ruta): HttpResponse {
        return $this->ejecutar('GET', $ruta);
    }

    public function post(string $ruta, array $datos): HttpResponse {
        return $this->ejecutar('POST', $ruta, $datos);
    }

    private function ejecutar(string $metodo, string $ruta, array $datos = []): HttpResponse {
        $ch = curl_init(TEST_BASE_URL . $ruta);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $this->cookieJar,
            CURLOPT_COOKIEFILE     => $this->cookieJar,
            CURLOPT_TIMEOUT        => 10,
        ]);

        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($datos));
        }

        $respuestaCompleta = curl_exec($ch);
        if ($respuestaCompleta === false) {
            throw new RuntimeException('Error de cURL: ' . curl_error($ch));
        }

        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $tamanioHeaders = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headers = substr($respuestaCompleta, 0, $tamanioHeaders);
        $body = substr($respuestaCompleta, $tamanioHeaders);
        curl_close($ch);

        $location = null;
        if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
            $location = trim($m[1]);
        }

        return new HttpResponse($status, $location, $body);
    }
}
?>
