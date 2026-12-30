<?php

namespace App\Models;

use CodeIgniter\Model;

class NotaModel extends Model
{
    protected $table         = 'notas';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['texto', 'chat_id', 'message_id', 'task_id', 'tarea_id', 'archivada_at', 'fijada_at', 'hecha_at'];
    protected $useTimestamps = true;

    /** #coche, #ideas-2027. Lleva alguna letra (no «#7») y no va pegada a otra cosa (no el ancla de una URL). */
    public const ETIQUETA = '~(?<![\p{L}\p{N}_/&#.=?-])#(?=[\p{N}_-]*\p{L})[\p{L}\p{N}_-]+~u';

    /** Palabras que no ayudan a encontrar nada: solo cuentan si no hay otras. */
    private const VACIAS = ['a', 'al', 'con', 'de', 'del', 'el', 'en', 'la', 'las', 'lo', 'los', 'para', 'por', 'que', 'sobre', 'un', 'una', 'y'];

    /** @return list<string> palabras que hay que encontrar, en cualquier orden */
    public static function terminos(string $q): array
    {
        preg_match_all('/#?[\p{L}\p{N}][\p{L}\p{N}_-]*/u', mb_strtolower($q), $m);
        $palabras = array_values(array_unique($m[0]));

        return array_slice(array_values(array_diff($palabras, self::VACIAS)) ?: $palabras, 0, 8);
    }

    /** Hasta que se lance la migración, las notas funcionan igual pero sin chincheta ni «hecha». */
    public function conEstados(): bool
    {
        return $this->db->fieldExists('hecha_at', $this->table);
    }

    /** Hecha = archivada con su marca; al quitarla vuelve a la lista. */
    public function marcarHecha(int $id, bool $hecha = true): void
    {
        $ahora = $hecha ? date('Y-m-d H:i:s') : null;
        $this->update($id, ['hecha_at' => $ahora, 'archivada_at' => $ahora]);
    }

    public function archivar(int $id): void
    {
        $this->update($id, ['archivada_at' => date('Y-m-d H:i:s')] + ($this->conEstados() ? ['hecha_at' => null] : []));
    }

    public static function enArchivadas(array $nota): bool
    {
        return $nota['archivada_at'] !== null && empty($nota['hecha_at']);
    }

    /** @param 'activas'|'hechas'|'archivadas' $lista */
    public function deLista(string $lista): static
    {
        if ($lista === 'activas') {
            return $this->where('archivada_at IS NULL', null, false);
        }
        if ($lista === 'hechas') {
            return $this->where('hecha_at IS NOT NULL', null, false);
        }
        $this->where('archivada_at IS NOT NULL', null, false);

        return $this->conEstados() ? $this->where('hecha_at IS NULL', null, false) : $this;
    }

    /** Las que contienen todas las palabras, enteras o a medias, archivadas o no. */
    public function buscar(string $q): static
    {
        $terminos = self::terminos($q);
        if ($terminos === []) {
            $this->like('texto', trim($q));
        }
        foreach ($terminos as $t) {
            $this->like('texto', $t);
        }

        return $this;
    }

    /** @return list<string> etiquetas escritas en las notas, de más a menos usada */
    public function etiquetas(int $max = 20): array
    {
        $usos = [];
        foreach ($this->builder()->select('texto')->like('texto', '#')->get()->getResultArray() as $n) {
            preg_match_all(self::ETIQUETA, $n['texto'], $m);
            foreach (array_unique(array_map('mb_strtolower', $m[0])) as $e) {
                $usos[$e] = ($usos[$e] ?? 0) + 1;
            }
        }
        ksort($usos);
        arsort($usos);

        return array_slice(array_map('strval', array_keys($usos)), 0, $max);
    }
}
