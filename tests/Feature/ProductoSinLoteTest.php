<?php
// tests/Feature/ProductoSinLoteTest.php
//
// Un producto se puede guardar SIN LOTE, y también se le puede quitar el lote al editarlo.
//
// Esto falló de verdad el 9 de octubre de 2026: agregar un producto sin escribir el lote
// mostraba "Error al procesar la solicitud en la base de datos" y no se guardaba nada. Detrás
// había un 1048 Column 'lote' cannot be null — la columna estaba declarada NOT NULL mientras
// que el módulo entero la trataba como opcional (el formulario sin `required`, el controlador
// sin validarla, describirProducto() con un if (!empty(...)) y los dos modelos convirtiendo la
// cadena vacía en null a propósito).
//
// La prueba mira el MODELO y no la columna. Comprobar que la columna acepta nulos diría que el
// esquema está como se espera, pero no que guardar funcione: una validación nueva en el
// controlador, o un cambio en el modelo, volverían a romperlo sin que la prueba se entere.

use PHPUnit\Framework\TestCase;

final class ProductoSinLoteTest extends TestCase {
    private const MARCA = 'test_auto_sin_lote';

    private PDO $pdo;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/modules/productos/model_productos.php';
    }

    protected function tearDown(): void {
        $this->pdo->exec("DELETE FROM productos WHERE nombre_producto LIKE '%" . self::MARCA . "%'");
    }

    private function productoCreado(): ?array {
        $fila = $this->pdo->query(
            "SELECT * FROM productos WHERE nombre_producto LIKE '%" . self::MARCA . "%' ORDER BY id DESC LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    public function test_se_puede_crear_un_producto_sin_lote(): void {
        $creado = crearProducto(
            $this->pdo, 99999, self::MARCA . ' Mayonesa', '', '2027-01-01', 'Disponible', '100 g'
        );

        $this->assertTrue($creado, 'Guardar un producto sin lote tiene que funcionar');

        $fila = $this->productoCreado();
        $this->assertNotNull($fila, 'El producto no quedó guardado');
        $this->assertNull($fila['lote'], 'Un lote vacío se guarda como nulo, no como cadena vacía');
    }

    // El otro lado del mismo problema: actualizarProducto() hace la misma conversión a null, así
    // que editar un producto para borrarle el lote fallaba igual.
    public function test_se_le_puede_quitar_el_lote_a_un_producto(): void {
        $this->assertTrue(crearProducto(
            $this->pdo, 99999, self::MARCA . ' Mostaza', 'L-0823026', '2027-01-01', 'Disponible', '100 g'
        ));

        $fila = $this->productoCreado();
        $this->assertSame('L-0823026', $fila['lote']);

        $this->assertTrue(actualizarProducto(
            $this->pdo, (int) $fila['id'], 99999, self::MARCA . ' Mostaza', '', '2027-01-01', 'Disponible', '100 g'
        ), 'Quitarle el lote a un producto tiene que funcionar');

        $this->assertNull($this->productoCreado()['lote']);
    }

    // Y lo que sí se escribe tiene que llegar entero: el arreglo no puede haber convertido en
    // opcional algo que se guardaba bien.
    public function test_el_lote_que_se_escribe_se_guarda_tal_cual(): void {
        $this->assertTrue(crearProducto(
            $this->pdo, 99999, self::MARCA . ' Tomate', 'T1 L 0721726', '2027-01-01', 'Disponible', '110 g'
        ));

        $this->assertSame('T1 L 0721726', $this->productoCreado()['lote']);
    }
}
