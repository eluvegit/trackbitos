<?php

namespace App\Filters;

use CodeIgniter\HTTP\RequestInterface;

/**
 * SoloAdmin para las fotos y vídeos de Silo, sin abrir la base de datos en
 * cada una. Las páginas de la galería, que ya han pasado por SoloAdmin, dejan
 * el permiso apuntado en la sesión; si no está, se comprueba como siempre.
 */
class SoloSiloMedia extends SoloAdmin
{
    private const CLAVE = 'silo_media';

    /** Llamar solo desde páginas con el filtro 'admin'. Al cerrar sesión se borra con el resto. */
    public static function permitir(): void
    {
        session()->set(self::CLAVE, session('logged_in'));
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        $usuario = session('logged_in');
        if ($usuario && session(self::CLAVE) === $usuario) {
            return;
        }

        return parent::before($request, $arguments);
    }
}
