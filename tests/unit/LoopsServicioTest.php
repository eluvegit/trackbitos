<?php

use App\Libraries\LoopsServicio;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class LoopsServicioTest extends CIUnitTestCase
{
    private static function t(int ...$n): array
    {
        return array_map(static fn ($c) => ['cantidad' => $c, 'fecha' => '2026-01-01'], $n);
    }

    public function testLosHitosSiguenLasCifrasRedondas(): void
    {
        $h = LoopsServicio::hitos(self::t(2600), false);
        $this->assertSame([1, 5, 10, 25, 50, 100, 250, 500, 1000, 2500], array_column($h['hechos'], 'valor'));
        $this->assertSame(5000, $h['siguiente']);

        $h = LoopsServicio::hitos([], false);
        $this->assertSame([0, 1, 0], [$h['total'], $h['siguiente'], $h['pct']]);
    }

    public function testEnHorasLosHitosSonHorasEnteras(): void
    {
        $h = LoopsServicio::hitos(self::t(1490), true);
        $this->assertSame(1500, $h['siguiente']);
        $this->assertSame(98, $h['pct']);
        $this->assertCount(4, LoopsServicio::hitos(self::t(1490, 10), true)['hechos']);
    }

    public function testSeLeeComoSeDice(): void
    {
        $this->assertSame('24 h 50 min', LoopsServicio::cuanto(1490, 'horas'));
        $this->assertSame('25 h', LoopsServicio::cuanto(1500, 'horas'));
        $this->assertSame('0 min', LoopsServicio::cuanto(0, 'horas'));
        $this->assertSame('1 vez', LoopsServicio::cuanto(1, 'veces'));
        $this->assertSame('1 sesión', LoopsServicio::cuanto(1, 'sesiones'));
        $this->assertSame('1.200 correos', LoopsServicio::cuanto(1200, 'correos'));
    }

    public function testLoQueQuedaSeEscribeEnHoras(): void
    {
        $q = $this->getPrivateMethodInvoker(LoopsServicio::class, 'quedan');
        $this->assertSame([1510, 1530, 3000, null], [$q('25:10', 'horas'), $q('25,5', 'horas'), $q('50', 'horas'), $q('', 'horas')]);
        $this->assertSame(340, $q('340', 'correos'));
    }

    public function testElDiaVaDeDoceADoce(): void
    {
        $this->assertSame('2026-12-31', LoopsServicio::dia('2026-12-31 12:00:00'));
        $this->assertSame('2026-12-31', LoopsServicio::dia('2027-01-01 03:00:00'));
        $this->assertSame('2026-12-31', LoopsServicio::dia('2027-01-01 11:59:59'));
        $this->assertSame('2027-01-01', LoopsServicio::dia('2027-01-01 12:00:00'));
        // Sin hora ya es un día: no se mueve.
        $this->assertSame('2027-01-01', LoopsServicio::dia('2027-01-01'));
        $this->assertSame('2027-01-01', LoopsServicio::dia('2027-01-01 00:00:00'));

        // Apuntado de madrugada: sigue siendo «hoy» hasta las 12 y después ya es «ayer».
        $this->assertSame(0, LoopsServicio::dias('2027-01-01 03:00:00', '2027-01-01 11:59:00'));
        $this->assertSame(1, LoopsServicio::dias('2027-01-01 03:00:00', '2027-01-01 12:00:00'));
        $this->assertSame(0, LoopsServicio::dias('2026-12-31', '2027-01-01 03:00:00'));
        $this->assertSame(0, LoopsServicio::dias(date('Y-m-d H:i:s')));
    }
}
