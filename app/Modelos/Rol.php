<?php
// app/Modelos/Rol.php

namespace App\Modelos;

// Tabla `roles`. Los roles son fijos (Administrador, Empleado, Control De Almacenamiento,
// Despacho, Notificador) y los permisos de cada uno viven en `rolespermisos`.
class Rol extends ModeloBodega
{
    protected $table = 'roles';
    protected $primaryKey = 'id_rol';

    protected $fillable = ['nombre_rol', 'descripcion'];

    public function usuarios()
    {
        return $this->hasMany(Usuario::class, 'id_rol', 'id_rol');
    }
}
