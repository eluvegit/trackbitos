<?php

namespace App\Database\Migrations;

use App\Services\PiezaReceta;
use CodeIgniter\Database\Migration;

/**
 * La receta (exposición, altura de capa y esperas) en campos propios, en la
 * resina y en cada placa. Se rellena leyendo el texto de exposición que ya
 * tenían las placas, que no se toca; la resina toma la de su última placa.
 */
class AddRecetaAResinasYPlacas extends Migration
{
    private const TABLAS = ['piezas_placas' => 'exposicion', 'piezas_resinas' => 'notas'];

    public function up()
    {
        foreach (self::TABLAS as $tabla => $tras) {
            $campos = [];
            foreach (array_keys(PiezaReceta::CAMPOS) as $campo) {
                $campos[$campo] = ['type' => 'DECIMAL', 'constraint' => $campo === 'altura_capa' ? '4,3' : '6,2', 'null' => true, 'after' => $tras];
                $tras = $campo;
            }
            $this->forge->addColumn($tabla, $campos);
        }

        $porResina = [];
        $placas = $this->db->table('piezas_placas')->select('id, exposicion, resina_id')
            ->where('exposicion IS NOT NULL')->orderBy('COALESCE(impresa_en, creado_en)', '', false)->orderBy('id')
            ->get()->getResultArray();
        foreach ($placas as $p) {
            $receta = PiezaReceta::desdeTexto($p['exposicion']);
            if (PiezaReceta::vacia($receta)) {
                continue;
            }
            $this->db->table('piezas_placas')->where('id', $p['id'])->update($receta);
            if ($p['resina_id']) {
                $porResina[(int) $p['resina_id']] = $receta;
            }
        }
        foreach ($porResina as $id => $receta) {
            $this->db->table('piezas_resinas')->where('id', $id)->update($receta);
        }
    }

    public function down()
    {
        foreach (array_keys(self::TABLAS) as $tabla) {
            $this->forge->dropColumn($tabla, array_keys(PiezaReceta::CAMPOS));
        }
    }
}
