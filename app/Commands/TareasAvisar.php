<?php

namespace App\Commands;

use App\Libraries\TareasServicio;
use App\Services\TareasBot;
use App\Services\TelegramService;
use App\Services\WebPushService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Pensado para lanzarse cada 5 minutos vía cron (hPanel -> Avanzado -> Cron Jobs):
 * avisa por Telegram y por notificación del móvil de las tareas cuya hora ha llegado.
 */
class TareasAvisar extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'tareas:avisar';
    protected $description = 'Avisa de las tareas cuya hora de recordatorio ha llegado.';

    public function run(array $params)
    {
        $servicio = new TareasServicio();
        $telegram = new TelegramService();
        $push     = new WebPushService();
        $bot      = new TareasBot();
        $fallos   = 0;

        $tareas = $servicio->cogerAvisos();
        foreach ($tareas as $t) {
            $mensaje = $bot->avisoDe($t);
            $llegan  = 0;
            foreach ($telegram->chatIdsAutorizados() as $chatId) {
                $llegan += (int) $telegram->enviarMensaje($chatId, $mensaje['texto'], false, $mensaje['botones']);
            }
            $llegan += $push->enviar([
                'titulo'  => $t['titulo'],
                'texto'   => mb_strimwidth(trim((string) $t['notas']), 0, 180, '…'),
                'url'     => site_url("tareas/{$t['id']}"),
                'tag'     => 'tarea-' . $t['id'],
                'botones' => array_values(array_filter([
                    $t['hoy_desde'] ? null : ['texto' => 'Para hoy', 'url' => site_url("tareas/{$t['id']}/cambiar"), 'datos' => ['hoy' => '1']],
                    ['texto' => 'En 1 hora', 'url' => site_url("tareas/{$t['id']}/posponer"), 'datos' => ['cuanto' => '1h']],
                ])),
            ]);

            if ($llegan === 0) {
                $servicio->soltarAviso((int) $t['id']); // no ha salido por ningún sitio: se reintenta en la próxima
                $fallos++;
            }
        }
        CLI::write(count($tareas) - $fallos . ' aviso(s) enviado(s)' . ($fallos ? ", {$fallos} sin poder enviar." : '.'), $fallos ? 'red' : 'green');

        return $fallos ? 1 : 0;
    }
}
