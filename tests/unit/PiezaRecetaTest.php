<?php

use App\Services\PiezaReceta;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PiezaRecetaTest extends CIUnitTestCase
{
    public function testLeeElTextoDeSiempre(): void
    {
        $r = PiezaReceta::desdeTexto('3,5s 36s 0.5mm TD 2-1.5-3s');
        $this->assertSame([3.5, 36.0, 0.05, 2.0, 1.5, 3.0], array_values($r));
        $this->assertSame('3.5s 36s 0.05mm TD 2-1.5-3s', PiezaReceta::aTexto($r));

        $r = PiezaReceta::desdeTexto('2.5-2.85s 32s 0.5mm');
        $this->assertEqualsWithDelta(2.68, $r['exp_capa'], 0.01);
        $this->assertNull($r['espera_antes']);
        $this->assertTrue(PiezaReceta::vacia(PiezaReceta::desdeTexto('')));
    }

    public function testLasEsperasSumanPorCapa(): void
    {
        $modelo = [
            'sin' => ['mov' => 6.0, 'fijo' => 5.0, 'n' => 10],
            'con' => ['mov' => 4.0, 'fijo' => 5.0, 'n' => 10],
        ];
        $con = PiezaReceta::calcular(600, PiezaReceta::desdeTexto('2s 36s 0.05mm TD 2-1-3s'), $modelo);
        $sin = PiezaReceta::calcular(600, PiezaReceta::desdeTexto('2s 36s 0.05mm'), $modelo);
        $this->assertSame(125, $con['minutos']);
        $this->assertSame(85, $sin['minutos']);
        $this->assertNull(PiezaReceta::calcular(600, PiezaReceta::desdeTexto(null), $modelo)['minutos']);
    }
}
