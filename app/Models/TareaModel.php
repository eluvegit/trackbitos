<?php

namespace App\Models;

use CodeIgniter\Model;

class TareaModel extends Model
{
    protected $table          = 'tareas';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['titulo', 'notas', 'nivel', 'hoy_desde', 'estrella', 'orden', 'orden_hoy', 'hecha_at', 'avisar_at', 'avisada_at'];
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true; // «Deshacer» tras borrar
}
