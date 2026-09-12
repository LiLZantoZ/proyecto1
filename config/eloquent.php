<?php
// config/eloquent.php
// Arranca Eloquent (el ORM de Laravel) y Blade (su motor de plantillas) como librerías
// sueltas, SIN cambiar el esqueleto del proyecto.
//
// POR QUÉ ASÍ Y NO CON LARAVEL COMPLETO
// Laravel no se "agrega" a una aplicación: es un esqueleto entero, con su propio arranque por
// public/index.php y su router. Este sistema arranca distinto —el navegador entra directo al
// archivo de la vista— y los dos puntos de partida no conviven.
//
// Pero las dos piezas que dan el 90% del beneficio diario, Eloquent y Blade, sí funcionan
// sueltas. Con esto:
//   · las 353 consultas SQL crudas se pueden ir pasando a Eloquent de a un archivo;
//   · las 21 vistas pueden pasar a Blade cuando convenga;
//   · las URLs NO cambian, así que las 94 pruebas siguen pasando todo el tiempo;
//   · y los modelos que se escriban acá sirven TAL CUAL en un Laravel completo más adelante,
//     así que nada de este trabajo se tira si algún día se migra en serio.
//
// Lo carga config/config.php, después de crear $pdo.

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Engines\PhpEngine;
use Illuminate\View\Factory as FabricaVistas;
use Illuminate\View\FileViewFinder;

// -------------------------------------------------------------------------------------
// ELOQUENT
// -------------------------------------------------------------------------------------
// SE LE PASA LA CONEXIÓN QUE YA EXISTE, y esto es lo importante de todo el archivo.
//
// Lo normal en los tutoriales es darle host/usuario/clave a Capsule y dejar que abra su
// propia conexión. Acá eso significaría DOS conexiones a MySQL por cada petición: la de
// $pdo, que usan los 145 archivos que ya están escritos, y la de Eloquent. Con los 100
// usuarios que va a tener el sistema son 200 conexiones simultáneas en vez de 100, y
// max_connections de MySQL viene en 151 por defecto.
//
// Con setPdo() Eloquent usa la misma. Las conexiones de Illuminate son perezosas (crean el
// PDO recién en la primera consulta, a través de un resolver), así que al asignarlo antes de
// cualquier consulta, la suya no se crea nunca.
function arrancarEloquent(PDO $pdo) {
    static $capsula = null;
    if ($capsula !== null) {
        return $capsula;
    }

    $capsula = new Capsule();
    $capsula->addConnection([
        'driver'    => 'mysql',
        'database'  => DB_NAME,
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix'    => '',
    ]);

    $conexion = $capsula->getConnection();
    $conexion->setPdo($pdo);
    $conexion->setReadPdo($pdo);

    // setAsGlobal() es lo que permite escribir Producto::where(...) sin inyectar nada;
    // bootEloquent() engancha los modelos a este resolvedor de conexiones.
    $capsula->setAsGlobal();
    $capsula->bootEloquent();

    return $capsula;
}

// -------------------------------------------------------------------------------------
// BLADE
// -------------------------------------------------------------------------------------
// Devuelve la fábrica de vistas de Blade. Para renderizar conviene usar vista() de más
// abajo, que es el atajo; esta función queda para cuando hace falta el objeto (registrar
// una directiva propia, compartir una variable con todas las plantillas, etc.).
//
// SE ARMA A MANO Y NO CON UN ENVOLTORIO. Primero se probó jenssegers/blade, que es el paquete
// que suele recomendarse para usar Blade fuera de Laravel, y no arranca con illuminate/view 11:
// corta con "Target class [blade.compiler] does not exist" porque espera bindings del contenedor
// que esa versión ya no registra igual. Armarlo directo son estas veinte líneas, no dependen de
// que un tercero siga el ritmo de Laravel, y dejan a la vista qué pieza hace qué.
//
// Las plantillas van en recursos/vistas/ y el PHP ya compilado en almacen/vistas/, que está
// bloqueada por .htaccess y fuera del repositorio: se regenera sola.
function blade() {
    static $fabrica = null;
    if ($fabrica !== null) {
        return $fabrica;
    }

    $plantillas = ROOT_PATH . '/recursos/vistas';
    $cache = ROOT_PATH . '/almacen/vistas';

    if (!is_dir($cache)) {
        mkdir($cache, 0755, true);
    }

    $archivos = new Filesystem();
    $contenedor = new Container();
    $contenedor->instance('files', $archivos);
    $contenedor->instance('events', new Dispatcher($contenedor));

    // El compilador traduce {{ }}, @if, @foreach... a PHP y lo guarda en el caché. Recompila
    // solo cuando la plantilla es más nueva que su versión compilada.
    $compilador = new BladeCompiler($archivos, $cache);

    $motores = new EngineResolver();
    $motores->register('blade', fn() => new CompilerEngine($compilador, $archivos));
    // El motor 'php' permite incluir una plantilla .php suelta desde una Blade, útil durante
    // la transición para reusar trozos de vista que todavía no se migraron.
    $motores->register('php', fn() => new PhpEngine($archivos));

    $fabrica = new FabricaVistas(
        $motores,
        new FileViewFinder($archivos, [$plantillas]),
        $contenedor->make('events')
    );
    $fabrica->setContainer($contenedor);

    return $fabrica;
}

// Renderiza una plantilla de recursos/vistas/ y devuelve el HTML.
//
//   echo vista('trazabilidad.meses-guardados', ['archivos' => $archivos]);
//
// El punto es un separador de carpetas: 'trazabilidad.meses-guardados' es el archivo
// recursos/vistas/trazabilidad/meses-guardados.blade.php.
//
// Existe porque la fábrica de Illuminate expone make() y no render(): sin este atajo, cada
// llamada tendría que ser blade()->make($n, $d)->render(), y ese es justo el tipo de detalle
// que alguien escribe mal una vez y descubre en producción.
function vista($plantilla, array $datos = []) {
    return blade()->make($plantilla, $datos)->render();
}