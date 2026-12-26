<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Hogar: cuánto se tarda en cada tarea.
 * - hogar_tareas_logs.segundos: lo que llevó esa vez (NULL = no se midió).
 * - hogar_tareas.minutos_estimados: a ojo, solo cuenta mientras no haya medidas.
 * - hogar_tareas.empezada_at: cronómetro en marcha (en BD: aguanta cerrar el móvil).
 */
class AddTiemposHogar extends Migration
{
    public function up()
    {
        $this->forge->addColumn('hogar_tareas_logs', [
            'segundos' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addColumn('hogar_tareas', [
            'minutos_estimados' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
            'empezada_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('hogar_tareas_logs', 'segundos');
        $this->forge->dropColumn('hogar_tareas', ['minutos_estimados', 'empezada_at']);
    }
}
