<?php
// app/Modelos/Actividad.php

namespace App\Modelos;

// Tabla `historial_actividades`: una fila por cada acción de cada usuario. Es la tabla que más
// crece del sistema (10.470 filas en un mes con 6 personas, unas 175.000 proyectadas con 100),
// así que toda consulta nueva sobre ella va ACOTADA POR FECHA para usar idx_fecha_hora.
class Actividad extends ModeloBodega
{
    protected $table = 'historial_actividades';
    protected $primaryKey = 'id';

    protected $fillable = ['id_usuario', 'modulo', 'accion', 'detalle', 'fecha_hora'];

    // fecha_hora es la única columna de fecha, y no se llama created_at, así que Eloquent no la
    // convierte sola. Declararla acá la devuelve como Carbon en vez de cadena.
    protected $casts = ['fecha_hora' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    // Acota a un rango de fechas [desde, hasta). El límite superior es EXCLUSIVO a propósito:
    // así entra todo el último día sin tener que calcular cuántos días tiene el mes.
    public function scopeEntre($consulta, $desde, $hasta)
    {
        return $consulta->where('fecha_hora', '>=', $desde)
                        ->where('fecha_hora', '<', $hasta);
    }

    // Acota a un mes 'AAAA-MM'. Usa el rango de arriba y NO DATE_FORMAT(fecha_hora, '%Y-%m'),
    // que sería lo obvio de escribir: envolver la columna en una función obliga a MySQL a
    // calcularla fila por fila y descarta idx_fecha_hora, recorriendo la tabla entera.
    public function scopeDelMes($consulta, $mes)
    {
        $primerDia = $mes . '-01';
        return $consulta->entre(
            $primerDia . ' 00:00:00',
            date('Y-m-01 00:00:00', strtotime($primerDia . ' +1 month'))
        );
    }

    // Acota a los últimos N días, contando desde la medianoche de hoy hacia atrás.
    public function scopeUltimosDias($consulta, $dias)
    {
        return $consulta->where('fecha_hora', '>=',
            date('Y-m-d 00:00:00', strtotime('-' . (int) $dias . ' days')));
    }
}
