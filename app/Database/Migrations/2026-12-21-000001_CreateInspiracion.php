<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Inspiración: galería de imágenes que llegan por el bot de Telegram (o se
 * suben a mano), clasificadas por la IA, y tableros para montarlas.
 */
class CreateInspiracion extends Migration
{
    /** Provisionales: se editan en Inspiración › Categorías y la IA lee la descripción. */
    private const CATEGORIAS = [
        'Fotografía y luz'      => 'Fotos cuyo interés es la luz, el color, la composición o la edición.',
        'Poses y retrato'       => 'Poses, gestos, retratos, vestuario, peinado o maquillaje de personas.',
        'Vídeo y planos'        => 'Fotogramas, planos de cámara, encuadres de cine, storyboards y transiciones.',
        'Escenarios y props'    => 'Lugares, decorados, localizaciones y objetos para una sesión o un rodaje.',
        'Modelado 3D y figuras' => 'Renders, esculturas digitales, figuras, miniaturas, dioramas e impresión 3D.',
        'Pintura y acabados'    => 'Pintura de figuras o miniaturas, texturas, efectos y acabados de superficie.',
        'Diseño gráfico'        => 'Carteles, tipografía, logotipos, webs, interfaces, packaging e ilustración.',
        'Casa'                  => 'Decoración, muebles, organización, bricolaje y jardín.',
        'Otros'                 => 'Solo si no encaja en ninguna de las demás.',
    ];

    public function up()
    {
        $id = ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true];
        $fk = ['type' => 'INT', 'unsigned' => true];

        $this->forge->addField([
            'id'          => $id,
            'nombre'      => ['type' => 'VARCHAR', 'constraint' => 80],
            'descripcion' => ['type' => 'TEXT', 'null' => true],
            'orden'       => ['type' => 'INT', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('inspiracion_categorias', true);

        $this->forge->addField([
            'id'             => $id,
            // sha256 del fichero: la misma imagen no entra dos veces
            'huella'         => ['type' => 'CHAR', 'constraint' => 64],
            'fichero'        => ['type' => 'VARCHAR', 'constraint' => 90],
            'mini'           => ['type' => 'VARCHAR', 'constraint' => 90],
            'ancho'          => ['type' => 'INT', 'unsigned' => true],
            'alto'           => ['type' => 'INT', 'unsigned' => true],
            'titulo'         => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
            // 1 = lo puso la IA y nadie lo ha confirmado ni corregido
            'titulo_ia'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'descripcion'    => ['type' => 'TEXT', 'null' => true],
            'nota'           => ['type' => 'TEXT', 'null' => true],
            'fuente_url'     => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
            // ',azul,negro,' (nombres de InspiracionServicio::COLORES)
            'colores'        => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => ''],
            'tono'           => ['type' => 'CHAR', 'constraint' => 7, 'default' => '#333333'],
            'favorita'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            // pendiente | lista
            'estado'         => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'pendiente'],
            'intentos'       => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 0],
            // telegram | recuperada | enlace | web
            'origen'         => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'web'],
            // file_unique_id y media_group_id de Telegram
            'telegram_id'    => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'telegram_album' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            // Borrada: se van los ficheros, queda la fila para que «Recuperar» no la traiga otra vez
            'borrada_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('huella');
        $this->forge->addKey('telegram_id');
        $this->forge->addKey('telegram_album');
        $this->forge->addKey(['borrada_at', 'created_at']);
        $this->forge->createTable('inspiracion_imagenes', true);

        $this->forge->addField(['imagen_id' => $fk, 'categoria_id' => $fk]);
        $this->forge->addKey(['imagen_id', 'categoria_id'], true);
        $this->forge->addKey('categoria_id');
        $this->forge->createTable('inspiracion_imagen_categorias', true);

        $this->forge->addField(['imagen_id' => $fk, 'etiqueta' => ['type' => 'VARCHAR', 'constraint' => 60]]);
        $this->forge->addKey(['imagen_id', 'etiqueta'], true);
        $this->forge->addKey('etiqueta');
        $this->forge->createTable('inspiracion_imagen_etiquetas', true);

        $this->forge->addField([
            'id'         => $id,
            'nombre'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('inspiracion_tableros', true);

        // x, y, w en milésimas del ancho del tablero: se ve igual en móvil y en PC
        $this->forge->addField([
            'tablero_id' => $fk,
            'imagen_id'  => $fk,
            'x'          => ['type' => 'INT', 'default' => 0],
            'y'          => ['type' => 'INT', 'default' => 0],
            'w'          => ['type' => 'INT', 'default' => 320],
            'z'          => ['type' => 'INT', 'default' => 0],
        ]);
        $this->forge->addKey(['tablero_id', 'imagen_id'], true);
        $this->forge->addKey('imagen_id');
        $this->forge->createTable('inspiracion_tablero_imagenes', true);

        if ($this->db->table('inspiracion_categorias')->countAllResults() === 0) {
            $orden = 0;
            foreach (self::CATEGORIAS as $nombre => $descripcion) {
                $this->db->table('inspiracion_categorias')->insert(['nombre' => $nombre, 'descripcion' => $descripcion, 'orden' => $orden++]);
            }
        }
    }

    public function down()
    {
        foreach (['tablero_imagenes', 'tableros', 'imagen_etiquetas', 'imagen_categorias', 'imagenes', 'categorias'] as $t) {
            $this->forge->dropTable('inspiracion_' . $t, true);
        }
    }
}
