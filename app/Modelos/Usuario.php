<?php
// app/Modelos/Usuario.php

namespace App\Modelos;

// Tabla `usuarios`.
class Usuario extends ModeloBodega
{
    protected $table = 'usuarios';
    protected $primaryKey = 'id_usuario';

    protected $fillable = [
        'nombre_usuario', 'cedula_usuario', 'contrasena_usuario', 'estado',
        'id_rol', 'imagen_url_Usuario', 'nombreCompleto', 'telefono_usuario',
        'tipo_despacho',
    ];

    // La contraseña y los tokens de recuperación NUNCA salen en un toArray() ni en un
    // json_encode() del modelo. Sin esto, cualquier endpoint que devuelva un usuario en JSON
    // estaría publicando el hash y el token de recuperación de esa cuenta.
    protected $hidden = ['contrasena_usuario', 'token_recuperacion', 'token_expiracion'];

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol', 'id_rol');
    }

    public function actividades()
    {
        return $this->hasMany(Actividad::class, 'id_usuario', 'id_usuario');
    }

    // Nombre para mostrar, con el mismo criterio que usan las 40 consultas que ya existen:
    // el nombre completo si está, el de usuario si no.
    public function getNombreParaMostrarAttribute()
    {
        return $this->nombreCompleto ?: $this->nombre_usuario;
    }
}
