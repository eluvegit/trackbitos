<?php

namespace App\Models;

use CodeIgniter\Model;

class PushSuscripcionModel extends Model
{
    protected $table         = 'push_suscripciones';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['endpoint', 'endpoint_hash', 'p256dh', 'auth', 'dispositivo'];
    protected $useTimestamps = true;
}
