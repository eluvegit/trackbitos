<?php

use App\Services\SiloMedia;
use CodeIgniter\Database\Config as Db;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/** @internal Las fotos de Silo se sirven con sesión y sin abrir la base de datos. */
final class SiloMediaSinBaseTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/silomedia' . uniqid();
        mkdir($this->dir . '/7', 0777, true);
        file_put_contents($this->dir . '/7/+Año (1).jpg.avif', 'contenido');
        $_ENV['silo.rutaFotos'] = $_SERVER['silo.rutaFotos'] = $this->dir;
        putenv('silo.rutaFotos=' . $this->dir);
    }

    private function pedir(array $sesion)
    {
        return $this->withSession($sesion)->get('silo/media/1', ['k' => SiloMedia::clave('7', '+Año (1).jpg', 'foto')]);
    }

    public function testConPermisoNoAbreLaBase(): void
    {
        $r = $this->pedir(['logged_in' => 5, 'silo_media' => 5]);

        $r->assertStatus(200);
        $this->assertSame('contenido', (string) $r->response()->getBody());
        foreach (Db::getConnections() as $c) {
            $this->assertEmpty($c->connID, 'Ha abierto la base de datos');
        }
    }

    public function testSinSesionNoSeVe(): void
    {
        $r = $this->pedir([]);

        $r->assertRedirect();
        $this->assertStringNotContainsString('contenido', (string) $r->response()->getBody());
    }

    public function testElPermisoDeOtroUsuarioNoVale(): void
    {
        try {
            $cuerpo = (string) $this->pedir(['logged_in' => 6, 'silo_media' => 5])->response()->getBody();
        } catch (\Throwable) {
            $cuerpo = '';   // pasa a la comprobación normal, que aquí no tiene tablas
        }
        $this->assertStringNotContainsString('contenido', $cuerpo);
    }
}
