<?php

use App\Libraries\LoopsServicio;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class LoopsServicioTest extends CIUnitTestCase
{
    public function testElCalorSigueAlRitmo(): void
    {
        $this->assertSame('caliente', LoopsServicio::calor(3, 7));
        $this->assertSame('tibio', LoopsServicio::calor(4, 7));
        $this->assertSame('tibio', LoopsServicio::calor(7, 7));
        $this->assertSame('frio', LoopsServicio::calor(8, 7));
    }

    public function testElProgresoValeHaciaArribaYHaciaAbajo(): void
    {
        $this->assertSame(['actual' => 440, 'llegado' => false, 'pct' => 50], LoopsServicio::avance(580, 300, 440, false));
        $this->assertSame(['actual' => 1490, 'llegado' => false, 'pct' => 49], LoopsServicio::avance(0, 3000, 1490, true));
        // Si el pozo se llena más que al empezar, cero, no negativo.
        $this->assertSame(0, LoopsServicio::avance(580, 300, 600, false)['pct']);
        // Meta ya superada al empezar.
        $this->assertTrue(LoopsServicio::avance(280, 300, 280, false)['llegado']);
    }

    public function testLosDiasSonDeCalendario(): void
    {
        $this->assertSame(1, LoopsServicio::dias(date('Y-m-d', strtotime('yesterday')) . ' 23:59:00'));
        $this->assertSame(0, LoopsServicio::dias(date('Y-m-d H:i:s')));
    }
}
