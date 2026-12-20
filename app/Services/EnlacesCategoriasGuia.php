<?php

namespace App\Services;

/**
 * Qué va en cada categoría de enlaces, contado a la IA: la descripción que
 * escribe la persona en Enlaces › Categorías y unos cuantos enlaces que ella
 * misma categorizó (no los provisionales de la IA). Así aprende el criterio
 * real (p. ej. una app de viajes va en Viajes aunque sea una app; algo para
 * aprender inglés va en Inglés aunque esté en castellano).
 *
 * La usan las propuestas de Sin título, el botón de sugerir etiquetas y
 * `enlaces:recategorizar`.
 */
class EnlacesCategoriasGuia
{
    public const EJEMPLOS = 8;

    public const INSTRUCCION = 'Para elegir categoría, lee la guía: la descripción de cada categoría manda; los ejemplos son enlaces que la persona ya colocó y enseñan su criterio. '
        . 'Clasifica por el TEMA o para qué le sirve el enlace, no por el formato ni el idioma: una app o web para viajar va en Viajes, algo para aprender inglés va en Inglés aunque esté en castellano, y solo va en Programación lo que trata de la tecnología en sí. '
        . 'Un enlace puede ir en varias categorías (hasta 3) cuando de verdad encaja en todas, p. ej. una receta para el gimnasio en Cocina y Gimnasio; no añadas una solo por rozar el tema.';

    /** Máximo de categorías que la IA pone a un enlace. */
    public const MAX = 3;

    /**
     * @param bool      $conIds   «[id] Nombre» (para respuestas por id) o solo el nombre
     * @param list<int> $excluir  ids de enlaces que no deben salir como ejemplo
     */
    public static function texto(bool $conIds = true, array $excluir = []): string
    {
        $db   = db_connect();
        $desc = $db->fieldExists('descripcion', 'enlaces_categorias');
        $ia   = $db->fieldExists('titulo_ia', 'enlaces_items');
        $cats = $db->table('enlaces_categorias')->select('id, nombre' . ($desc ? ', descripcion' : ''))
            ->orderBy('nombre')->get()->getResultArray();

        $lineas = [];
        foreach ($cats as $c) {
            $q = $db->table('enlaces_items e')->select('e.titulo')
                ->join('enlaces_item_categorias ic', 'ic.item_id = e.id')
                ->where('ic.categoria_id', $c['id'])
                ->where('e.titulo IS NOT NULL')->where('e.titulo !=', '');
            if ($ia) {
                $q->where('e.titulo_ia', 0);
            }
            if ($excluir) {
                $q->whereNotIn('e.id', array_map('intval', $excluir));
            }
            $ejemplos = array_map(
                static fn ($t) => '«' . mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $t)), 0, 90, '…') . '»',
                array_column($q->orderBy('RAND()')->limit(self::EJEMPLOS)->get()->getResultArray(), 'titulo')
            );

            $l = ($conIds ? '[' . $c['id'] . '] ' : '') . $c['nombre'];
            if ($desc && trim((string) $c['descripcion']) !== '') {
                $l .= ' — ' . trim(preg_replace('/\s+/u', ' ', $c['descripcion']));
            }
            if ($ejemplos) {
                $l .= "\n   Ejemplos suyos: " . implode('; ', $ejemplos);
            }
            $lineas[] = $l;
        }

        return implode("\n", $lineas);
    }
}
