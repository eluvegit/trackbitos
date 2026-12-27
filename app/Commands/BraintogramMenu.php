<?php

namespace App\Commands;

use App\Services\TelegramService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Se lanza a mano una vez, y otra cada vez que cambie TelegramService::COMANDOS. */
class BraintogramMenu extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'braintogram:menu';
    protected $description = 'Registra los comandos del botón «Menú» del bot y comprueba que lleguen los botones de los mensajes.';

    public function run(array $params)
    {
        $telegram = new TelegramService();
        $chats    = $telegram->chatIdsAutorizados();
        if (!$chats) {
            CLI::error('braintogram.chatIdsAutorizados no está configurado.');

            return 1;
        }

        $fallos = 0;
        foreach ($chats as $chatId) {
            $error = $telegram->registrarMenu($chatId);
            if ($error !== null) {
                $fallos++;
                CLI::error("Chat {$chatId}: {$error}");
            }
        }
        CLI::write('Menú registrado en ' . (count($chats) - $fallos) . ' de ' . count($chats) . ' chat(s).', $fallos ? 'yellow' : 'green');

        CLI::write($telegram->asegurarBotones());

        return $fallos ? 1 : 0;
    }
}
