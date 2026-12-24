<?php

namespace App\Commands;

use App\Services\TranscripcionService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class AudioTranscribir extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'audio:transcribir';
    protected $description = 'Transcribe un fichero de audio con Cloudflare y muestra el texto. No guarda nada.';
    protected $usage       = 'audio:transcribir <fichero>';
    protected $arguments   = ['fichero' => 'Ruta del audio (ogg, mp3, m4a, wav...)'];

    public function run(array $params)
    {
        $ruta = $params[0] ?? '';
        if (! is_file($ruta) || ! is_readable($ruta)) {
            CLI::error('Indica un fichero que exista: php spark audio:transcribir nota.ogg');

            return EXIT_ERROR;
        }

        $inicio = microtime(true);
        try {
            $texto = (new TranscripcionService())->transcribir((string) file_get_contents($ruta));
        } catch (\RuntimeException $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write($texto !== '' ? $texto : '(no se ha entendido nada)', 'green');
        CLI::write(sprintf('%.1f s', microtime(true) - $inicio), 'dark_gray');

        return EXIT_SUCCESS;
    }
}
