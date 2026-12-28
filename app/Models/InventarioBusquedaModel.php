<?php

namespace App\Models;

use CodeIgniter\Model;

/** Registro de búsquedas del TPV de inventario. */
class InventarioBusquedaModel extends Model
{
    protected $table         = 'inventario_busquedas';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['texto', 'clave', 'con_ia', 'resultados', 'created_at'];

    /** Sin la migración lanzada, el TPV funciona igual pero sin registro. */
    public function disponible(): bool
    {
        return $this->db->tableExists($this->table);
    }

    /** Misma normalización que el buscador (inventario.js): minúsculas, sin tildes y sin espacios de más. */
    public static function normalizar(string $texto): string
    {
        $texto = \Normalizer::normalize(mb_strtolower($texto), \Normalizer::FORM_D) ?: '';

        return trim(preg_replace(['/[\x{0300}-\x{036f}]/u', '/\s+/u'], ['', ' '], $texto) ?? '');
    }

    /** Cuántas piezas salen al buscar por nombre, SK o partes, con el mismo criterio que inventario.js. */
    public static function contar(string $clave, array $piezas): int
    {
        $palabras = explode(' ', $clave);

        return count(array_filter($piezas, static function (array $p) use ($palabras) {
            $campos = array_map(self::normalizar(...), [$p['nombre'], (string) ($p['sku'] ?? ''), implode(' ', $p['partes'] ?? [])]);
            foreach ($palabras as $palabra) {
                if (! array_filter($campos, static fn (string $c) => str_contains($c, $palabra))) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function anotar(string $texto, int $resultados, bool $conIa = false): int
    {
        return (int) $this->insert([
            'texto'      => $texto,
            'clave'      => self::normalizar($texto),
            'con_ia'     => $conIa ? 1 : 0,
            'resultados' => $resultados,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Últimas búsquedas distintas para la pantalla pública. Solo las hechas por
     * nombre y con resultados: lo que se le escribe a la IA, o lo que no
     * coincide con nada, puede ser cualquier cosa y no se enseña a todos.
     *
     * @return list<string>
     */
    public function recientes(int $cuantas = 8): array
    {
        $filas = $this->select('texto, clave')->where('con_ia', 0)->where('resultados >', 0)
            ->orderBy('id', 'DESC')->findAll(200);

        $textos = [];
        foreach ($filas as $f) {
            $textos[$f['clave']] ??= $f['texto'];
        }

        return array_slice(array_values($textos), 0, $cuantas);
    }

    /** @return list<array{texto:string, clave:string, con_ia:string, veces:string, resultados:string, ultima:string}> */
    public function masBuscadas(int $dias, int $cuantas = 30): array
    {
        $filas = $this->select('clave, con_ia, COUNT(*) AS veces, MAX(id) AS ultimo_id')
            ->where('created_at >=', date('Y-m-d H:i:s', strtotime("-{$dias} days")))
            ->groupBy('clave, con_ia')->orderBy('veces', 'DESC')->orderBy('ultimo_id', 'DESC')->findAll($cuantas);
        if ($filas === []) {
            return [];
        }

        // Texto y resultados, los de la última vez que se buscó
        $ultimas = array_column($this->whereIn('id', array_column($filas, 'ultimo_id'))->findAll(), null, 'id');

        return array_map(static fn (array $f) => $f + [
            'texto'      => $ultimas[$f['ultimo_id']]['texto'],
            'resultados' => $ultimas[$f['ultimo_id']]['resultados'],
            'ultima'     => $ultimas[$f['ultimo_id']]['created_at'],
        ], $filas);
    }

    /** @return list<array> */
    public function ultimas(int $cuantas = 50): array
    {
        return $this->orderBy('id', 'DESC')->findAll($cuantas);
    }
}
