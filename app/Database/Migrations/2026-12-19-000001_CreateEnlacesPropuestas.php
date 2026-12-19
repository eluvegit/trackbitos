<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Propuestas de la IA para los enlaces que llegan sin título (Telegram).
 *
 * La IA escribe el título en `enlaces_items.titulo` y marca `titulo_ia = 1`:
 * así el enlace se usa desde ya en todas partes (listado, búsqueda, Repaso,
 * Descubre) sin esperar a que lo confirmes. «Sin título» sigue listándolo
 * hasta que lo aceptes o lo corrijas (entonces `titulo_ia` vuelve a 0).
 *
 * `enlaces_propuestas`: una fila por enlace al que la IA ya ha propuesto algo
 * (aunque no supiera qué título poner), para no repetirlo, y con qué certeza.
 */
class CreateEnlacesPropuestas extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('titulo_ia', 'enlaces_items')) {
            $this->forge->addColumn('enlaces_items', [
                'titulo_ia' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'null' => false],
            ]);
            $this->db->query('ALTER TABLE enlaces_items ADD INDEX idx_enlaces_items_titulo_ia (titulo_ia)');
        }

        $this->forge->addField([
            'item_id'    => ['type' => 'INT', 'unsigned' => true],
            'titulo'     => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
            // alta | media | baja
            'certeza'    => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => ''],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('item_id', true);
        $this->forge->createTable('enlaces_propuestas', true);
    }

    public function down()
    {
        $this->forge->dropTable('enlaces_propuestas', true);
        if ($this->db->fieldExists('titulo_ia', 'enlaces_items')) {
            $this->forge->dropColumn('enlaces_items', 'titulo_ia');
        }
    }
}
