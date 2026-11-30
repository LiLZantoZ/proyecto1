# Pruebas del Sistema de Bodega Nutrium

221 pruebas automáticas con PHPUnit 11 (`tests/Feature`), que recorren la aplicación por HTTP y
consultan la base directamente.

## Dos formas de correrlas

### 1. Contra una copia aislada (recomendada)

No toca la base real. Hace falta porque algunas pruebas ejecutan acciones de verdad: por ejemplo,
`VaciarPedidosTest` dispara "Vaciar pedidos", que borra los pedidos de toda la bodega.

```bash
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS proyecto_bodega_pruebas CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
```

```bash
DB_NAME=proyecto_bodega_pruebas php scripts/crear_esquema_completo.php
```

```bash
mysql -uroot proyecto_bodega_pruebas < tests/datos_base_pruebas.sql
```

En otra terminal, el servidor de pruebas (desde `C:\xampp\htdocs`):

```bash
DB_NAME=proyecto_bodega_pruebas php -S localhost:8091 -t C:\xampp\htdocs
```

Y la suite, desde la carpeta del proyecto:

```bash
DB_NAME=proyecto_bodega_pruebas TEST_SERVIDOR=http://localhost:8091 php vendor/bin/phpunit
```

Con `TEST_SERVIDOR` definido, `tests/bootstrap.php` exige que la conexión esté en una base de
pruebas y se corta si no lo está.

`tests/datos_base_pruebas.sql` carga datos inventados (4 SKU, 5 posiciones con pasillo y una cuenta
sin acceso) que algunas pruebas leen en vez de crear. En producción siempre existen.

### 2. Contra el XAMPP real (como se diseñó al principio)

```bash
php vendor/bin/phpunit
```

Usa el Apache del puerto 80 y la base `proyecto_bodega`. Los datos de prueba llevan el prefijo
`test_auto_` y se barren al terminar, pero las acciones masivas (vaciar pedidos) son reales.

## Resultado de referencia (2026-10-19, copia aislada)

221 pruebas, 1.420 verificaciones, 0 fallas, 5 omitidas por falta de datos históricos en la copia
(acentos en usuarios, actividad de agosto y septiembre, posiciones ocupadas con pasillo) y la clave
del asistente, 1 sin verificaciones (`BaseUrlTest::test_las_fotos_de_perfil_se_guardan_con_ruta_relativa`,
porque la copia no tiene fotos de perfil).
