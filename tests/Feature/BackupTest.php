<?php
// tests/Feature/BackupTest.php
//
// El respaldo es lo único del sistema que no avisa cuando está mal: falla de madrugada en el
// cron, o produce un archivo que parece correcto y solo se descubre roto el día que hay que
// restaurarlo. Por eso tiene pruebas propias.
//
// Las dos que hay acá corresponden a dos fallas REALES que tenía:
//
//   1. Armaba el volcado entero en una variable en memoria. Con 10 MB no se notaba; con unos
//      pocos GB se cae por falta de memoria.
//   2. No declaraba la codificación. El archivo llevaba UTF-8 correcto, pero al restaurarlo el
//      cliente de MySQL lo leía con SU charset por defecto —latin1 en muchas instalaciones— y
//      cada acento salía roto. Lo peor del caso: las filas están todas y los conteos cuadran,
//      así que el respaldo parece bueno. Lo único que cambia son las tildes de miles de nombres.

use PHPUnit\Framework\TestCase;

final class BackupTest extends TestCase {
    private PDO $pdo;
    private ?string $archivoGenerado = null;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/config/backup_db.php';
    }

    protected function tearDown(): void {
        // El respaldo de la prueba no se queda ocupando disco
        if ($this->archivoGenerado && file_exists($this->archivoGenerado)) {
            unlink($this->archivoGenerado);
        }
    }

    public function test_el_respaldo_declara_utf8mb4(): void {
        $this->archivoGenerado = generarBackupBD($this->pdo);
        $cabecera = file_get_contents($this->archivoGenerado, false, null, 0, 300);

        $this->assertStringContainsString('SET NAMES utf8mb4', $cabecera,
            'Sin esta línea, al restaurar se rompen todos los acentos y eñes: el cliente de MySQL '
            . 'lee el archivo con su charset por defecto y los vuelve a codificar.');
    }

    public function test_los_acentos_se_guardan_como_utf8_correcto(): void {
        // Se busca un texto con eñe o tilde que exista de verdad en la base
        $conAcento = $this->pdo->query(
            "SELECT nombreCompleto FROM usuarios
             WHERE nombreCompleto REGEXP '[áéíóúñÁÉÍÓÚÑ]' LIMIT 1"
        )->fetchColumn();

        if ($conAcento === false) {
            $this->markTestSkipped('No hay ningún texto con acentos en usuarios para comprobar.');
        }

        $this->archivoGenerado = generarBackupBD($this->pdo);
        $contenido = file_get_contents($this->archivoGenerado);

        // El texto tiene que estar tal cual, en UTF-8. Si apareciera doblemente codificado
        // ("PatiÃ±o") esta comparación falla, que es justo lo que hay que detectar.
        $this->assertStringContainsString($conAcento, $contenido,
            "«{$conAcento}» no aparece con su codificación correcta en el respaldo");
    }

    // Esta es la prueba que impide volver al fetchAll(). No mide un número exacto —depende de la
    // máquina— sino que el consumo NO crezca con el tamaño de la base: escribiendo a medida que
    // se lee, la memoria queda plana.
    public function test_el_respaldo_no_carga_la_base_entera_en_memoria(): void {
        $pesoDatos = (int) $this->pdo->query(
            "SELECT COALESCE(SUM(data_length), 0) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()"
        )->fetchColumn();

        // SE MIDE EL PICO, no la diferencia entre antes y después. Lo que se quiere detectar
        // —el volcado entero juntado en una variable— es una variable local de generarBackupBD:
        // cuando la función devuelve ya se liberó, y un antes/después da cero. Medido así, esta
        // prueba pasaba con el respaldo roto.
        //
        // Tampoco vale memory_get_usage(true): informa lo que PHP ya le pidió al sistema, y
        // PHPUnit arranca con bastante reservado, así que el búfer entra adentro sin que la
        // cifra se mueva.
        $antes = memory_get_usage();
        memory_reset_peak_usage();
        $this->archivoGenerado = generarBackupBD($this->pdo);
        $usada = memory_get_peak_usage() - $antes;

        $this->assertGreaterThan(0, filesize($this->archivoGenerado), 'El respaldo salió vacío');

        // El límite es FIJO y no depende de $pesoDatos a propósito: lo que se vigila es
        // justamente que el consumo no acompañe al tamaño de la base. Escribiendo a medida que
        // se lee, el pico real ronda los 0,3 MB con una base de 6 MB; los 4 MB de acá son puro
        // margen. Antes el límite era max(4 MB, tamaño de los datos), que crecía con la base y
        // por lo tanto dejaba pasar exactamente lo que tenía que atajar.
        $this->assertLessThan(4 * 1024 * 1024,
            $usada,
            'El respaldo está acumulando los datos en memoria en vez de escribirlos a medida '
            . 'que los lee. Con una base grande eso lo mata por falta de memoria.');
    }

    public function test_el_respaldo_incluye_estructura_y_datos_de_todas_las_tablas(): void {
        $this->archivoGenerado = generarBackupBD($this->pdo);
        $contenido = file_get_contents($this->archivoGenerado);

        $tablas = $this->pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertNotEmpty($tablas);

        foreach ($tablas as $tabla) {
            $this->assertStringContainsString("CREATE TABLE `{$tabla}`", $contenido,
                "Falta la estructura de «{$tabla}» en el respaldo");

            // Si la tabla tiene filas, tiene que haber al menos un INSERT suyo
            $filas = (int) $this->pdo->query("SELECT COUNT(*) FROM `{$tabla}`")->fetchColumn();
            if ($filas > 0) {
                $this->assertStringContainsString("INSERT INTO `{$tabla}`", $contenido,
                    "«{$tabla}» tiene {$filas} fila(s) y el respaldo no trae ningún INSERT suyo");
            }
        }
    }
}
