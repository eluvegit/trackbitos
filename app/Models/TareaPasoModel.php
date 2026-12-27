<?php

namespace App\Models;

use CodeIgniter\Model;

class TareaPasoModel extends Model
{
    protected $table         = 'tareas_pasos';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['tarea_id', 'texto', 'orden', 'hecho_at'];
    protected $useTimestamps = true;
}
