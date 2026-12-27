<?php

namespace App\Models;

use CodeIgniter\Model;

class NotaModel extends Model
{
    protected $table         = 'notas';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['texto', 'chat_id', 'message_id', 'task_id', 'tarea_id', 'archivada_at'];
    protected $useTimestamps = true;
}
