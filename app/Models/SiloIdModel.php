<?php

namespace App\Models;

use CodeIgniter\Model;

/** IDs de Silo reservados o de baja. La lógica está en SiloIdService. */
class SiloIdModel extends Model
{
    protected $table         = 'silo_ids';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'creado_en';
    protected $updatedField  = 'actualizado_en';
    protected $allowedFields = ['id_negocio', 'estado', 'nombre', 'datos', 'copias', 'motivo', 'baja_en'];
}
