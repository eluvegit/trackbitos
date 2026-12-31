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
}
