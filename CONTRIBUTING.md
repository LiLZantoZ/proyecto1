# Cómo trabajar en este proyecto

Guía corta de dos cosas: **cómo escribir un commit** y **qué no debe entrar al repositorio**.

---

## Mensajes de commit

### Por qué importa

El historial es la única memoria del proyecto que sobrevive a todo. Cuando algo se
rompa en producción, la pregunta va a ser *"¿qué cambió?"* — y ahí un mensaje como
`20/08/2026` no sirve de nada. La fecha ya la guarda git; lo que falta es **qué** y
**por qué**.

### La forma

```
<área>: <qué cambió, en presente y en una línea>

<por qué, si no es obvio — opcional>
```

**Ejemplos buenos:**

```
despacho: exigir Formato A antes de marcar un pedido como despachado

Sin el control registrado el pedido salía de la lista sin ningún respaldo
de auditoría. El botón queda bloqueado y el servidor lo revalida.
```

```
posiciones: agregar botón "Llevar a Picking"
usuarios: guardar tipo de despacho (Nacionales / Locales)
css: unificar el estilo de los dos botones rojos del modal de detalles
fix: el buscador de Programación mostraba los kg con otro formato
```

**Ejemplos que no sirven:** `20/08/2026` · `cambios` · `afinando detalles` ·
`funciones terminadas` · `arreglos varios`

### Áreas de este proyecto

`despacho` · `posiciones` · `productos` · `usuarios` · `inventario` · `tienda` ·
`trazabilidad` · `rendimiento` · `notificaciones` · `login` · `css` · `config` ·
`scripts` · `tests`

Y dos prefijos sueltos: `fix:` para corregir algo que estaba mal, y `docs:` para
documentación.

### Tres reglas

1. **Un commit, un cambio.** Si el mensaje necesita un "y", probablemente son dos
   commits. Así se puede revertir uno sin arrastrar el otro.
2. **En presente y en imperativo**: "agregar", no "agregué" ni "agregado".
3. **Que compile y pase las pruebas.** Antes de commitear: `composer test`.

---

## Qué no entra al repositorio

Está en `.gitignore`, pero lo importante en una línea: **al repo va lo que hace
falta para reconstruir el sistema; los datos no.**

No entran: respaldos de la base (`backups/*.sql`), fotos que suben los usuarios,
`vendor/` (se reconstruye con `composer install`), `logs/`, la caché de PHPUnit,
la configuración de tu editor ni ningún archivo con credenciales.

Sí entran: `composer.json` y `composer.lock` — con esos dos, cualquiera reproduce
exactamente las mismas versiones de las librerías.

### Si algo ya se commiteó por error

Agregarlo al `.gitignore` **no lo saca**: git sigue rastreando lo que ya está
adentro. Hay que dejar de rastrearlo a mano:

```bash
git rm --cached backups/backup_2026-08-11_150012.sql
git commit -m "backups: sacar del repositorio el volcado de la base"
```

Eso lo quita de los commits **futuros**. Si el archivo tenía datos sensibles y ya
se subió a GitHub, **sigue estando en el historial** y en cualquier copia que
alguien haya clonado: hay que reescribir el historial (`git filter-repo`) y, si
eran credenciales, cambiarlas.

---

## Antes de subir a producción

Repaso corto, porque el proyecto tiene un par de trampas conocidas:

- `composer install --no-dev --optimize-autoloader` — sin eso viajan ~10 MB de
  librerías de pruebas.
- `almacen/vistas/` tiene que ser escribible por el usuario de Apache: ahí Blade
  guarda las plantillas compiladas. La carpeta se crea sola si su padre es
  escribible, pero en algunos hostings compartidos no lo es, y ahí la primera
  plantilla que se renderice falla.
- `APP_ENV=production` en el panel del hosting. Si no, los errores de PHP se
  muestran en pantalla al usuario.
- Revisar `BASE_URL` en `config/config.php`: está fijo en `/proyecto_bogeda`. Si
  el sitio queda en la raíz del dominio, hay que dejarlo vacío.
- Subir **todos** los `.htaccess`, incluidos los de `config/`, `scripts/`,
  `logs/`, `backups/` y `uploads/`. Muchos clientes FTP ocultan los archivos que
  empiezan con punto, y son la protección de esas carpetas.
- `scripts/crear_tablas_despacho.php` es idempotente: se puede correr en el
  servidor para montar o actualizar el esquema del módulo Despacho.
