<?php

namespace App\Commands;

use App\Libraries\RedEnlaces;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class EnlacesRedImportar extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'enlaces:red-importar';
    protected $description = 'Carga la red inicial de Enlaces › Descubre (fichas, temas, grupos, cruces y frentes). No toca tus enlaces.';
    protected $usage       = 'enlaces:red-importar [--forzar]';
    protected $options     = ['--forzar' => 'Rehace la red aunque ya esté cargada (pierde cambios a mano; respeta las marcas).'];

    public function run(array $params)
    {
        try {
            $r = (new RedEnlaces())->importar(APPPATH . 'Database/Data/enlaces_red.json', CLI::getOption('forzar') !== null);
            CLI::write("Red cargada: {$r['fichas']} enlaces, {$r['temas']} temas, {$r['grupos']} grupos, {$r['cruces']} cruces. Saltados por no coincidir: {$r['saltados']}.", 'green');
        } catch (\Throwable $e) {
            CLI::error($e->getMessage());
        }
    }
}
