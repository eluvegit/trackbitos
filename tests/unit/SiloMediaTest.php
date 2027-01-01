<?php

use App\Services\SiloMedia;
use CodeIgniter\Test\CIUnitTestCase;

/** @internal */
final class SiloMediaTest extends CIUnitTestCase
{
    public function testRango(): void
    {
        $this->assertSame([0, 99], SiloMedia::rango('bytes=0-', 100));
        $this->assertSame([10, 19], SiloMedia::rango('bytes=10-19', 100));
        $this->assertSame([90, 99], SiloMedia::rango('bytes=-10', 100));
        $this->assertSame([5, 99], SiloMedia::rango('bytes=5-900', 100));
        $this->assertSame([0, SiloMedia::TROZO - 1], SiloMedia::rango('bytes=0-', 10 * SiloMedia::TROZO));
        $this->assertFalse(SiloMedia::rango('bytes=100-', 100));
        $this->assertNull(SiloMedia::rango('', 100));
        $this->assertNull(SiloMedia::rango('bytes=0-1,5-6', 100));
    }

    public function testRutaNoSeSaleDeSuCarpeta(): void
    {
        $d = sys_get_temp_dir() . '/silomedia' . uniqid();
        mkdir($d . '/fotos/7', 0777, true);
        file_put_contents($d . '/fotos/7/a..b.jpg.avif', 'x');
        file_put_contents($d . '/fuera.avif', 'x');
        $m = new SiloMedia($d . '/fotos', $d . '/videos');

        $this->assertNotNull($m->ruta('7', 'a..b.jpg', 'foto'));
        $this->assertNull($m->ruta('7', '../../fuera', 'foto'));
        $this->assertNull($m->ruta('..', 'fuera', 'foto'));
        $this->assertNull($m->ruta('7', 'no-esta.jpg', 'foto'));
        $this->assertNull($m->ruta('7', 'a..b.jpg', 'otro'));
    }

    public function testClaveIdaYVuelta(): void
    {
        foreach (['+Año ñ (1), x.mp4', 'a/b.jpg', '??>>.jpg'] as $n) {
            $this->assertSame(['260124', $n, 'foto'], SiloMedia::abrirClave(SiloMedia::clave('260124', $n, 'foto')));
            $this->assertMatchesRegularExpression('/^[\w-]+$/', SiloMedia::clave('260124', $n, 'foto'));
        }
        $this->assertNull(SiloMedia::abrirClave('%%%'));
        $this->assertNull(SiloMedia::abrirClave(''));
    }

    public function testVersionCambiaAlVolverASubirLaCopia(): void
    {
        $d = sys_get_temp_dir() . '/silomedia' . uniqid();
        mkdir($d . '/fotos/7', 0777, true);
        file_put_contents($d . '/fotos/7/a.jpg.avif', 'x');
        $m = new SiloMedia($d . '/fotos', $d . '/videos');

        touch($d . '/fotos/7/a.jpg.avif', 1_700_000_000);
        clearstatcache();
        $antes = $m->version('7', 'a.jpg', 'foto');
        touch($d . '/fotos/7/a.jpg.avif', 1_700_000_100);
        clearstatcache();

        $this->assertNotSame('', $antes);
        $this->assertNotSame($antes, $m->version('7', 'a.jpg', 'foto'));
        $this->assertSame('', $m->version('7', 'no-esta.jpg', 'foto'));
    }

    public function testOrdenaPorFechaYSinFechaAlFinal(): void
    {
        $d = sys_get_temp_dir() . '/silomedia' . uniqid();
        mkdir($d . '/fotos/7', 0777, true);
        foreach (['a', 'b', 'c'] as $n) {
            file_put_contents("{$d}/fotos/7/{$n}.jpg.avif", 'x');
        }
        file_put_contents($d . '/fotos/7/indice.json', '{"b.jpg":{"w":4,"h":3,"f":"2020-01-02T10:00"},"c.jpg":{"w":3,"h":4,"f":"2020-01-01"}}   ');
        $ficheros = array_map(static fn ($n, $i) => ['id' => $i, 'nombre' => $n . '.jpg', 'tipo' => 'foto'], ['a', 'b', 'c'], [1, 2, 3]);

        $r = (new SiloMedia($d . '/fotos', $d . '/videos'))->deLaPieza('7', $ficheros);

        $this->assertSame([3, 2, 1], array_column($r, 'id'));
        $this->assertSame([3, 4], [$r[0]['w'], $r[0]['h']]);
        $this->assertNull($r[2]['fecha']);
    }
}
