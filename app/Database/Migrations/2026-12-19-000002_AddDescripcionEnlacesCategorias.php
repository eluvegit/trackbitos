<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Descripción de cada categoría de enlaces, escrita por la persona en
 * Enlaces › Categorías: la IA la lee (junto con ejemplos ya categorizados
 * a mano) para saber qué va en cada una y no elegir solo por el nombre.
 *
 * Deja escritas, si están vacías, las reglas que ya ha dicho la persona.
 */
class AddDescripcionEnlacesCategorias extends Migration
{
    private const INICIALES = [
        'programacion' => 'Todo lo de informática y tecnología: programación, software, IA, automatizaciones, ordenadores, redes, gadgets y trucos de ordenador o móvil. Una app que sirve para otra cosa (viajar, aprender inglés, cocinar…) va en la categoría de esa cosa, no aquí.',
        'conocimiento' => 'Ciencia, historia, cultura general y curiosidades. Nada de informática ni tecnología (eso es Programación).',
        'ingles'       => 'Todo lo que sirve para aprender o mejorar el inglés, aunque el enlace esté en castellano.',
        'viajes'       => 'Destinos, sitios que visitar, consejos y apps o webs para viajar.',
    ];

    public function up()
    {
        if (! $this->db->fieldExists('descripcion', 'enlaces_categorias')) {
            $this->forge->addColumn('enlaces_categorias', [
                'descripcion' => ['type' => 'TEXT', 'null' => true, 'after' => 'slug'],
            ]);
        }
        foreach (self::INICIALES as $slug => $texto) {
            $this->db->table('enlaces_categorias')
                ->where('slug', $slug)
                ->groupStart()->where('descripcion', null)->orWhere('descripcion', '')->groupEnd()
                ->update(['descripcion' => $texto]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('descripcion', 'enlaces_categorias')) {
            $this->forge->dropColumn('enlaces_categorias', 'descripcion');
        }
    }
}
