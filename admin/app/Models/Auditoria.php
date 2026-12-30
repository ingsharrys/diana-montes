<?php
namespace Models;

use Core\Auth;
use Core\Database;
use Core\Model;

class Auditoria extends Model
{
    /** Registra una acción. Llamar en cada operación sensible (si no se puede anotar, la acción sigue). */
    public static function registrar(string $accion, string $detalle = ''): void
    {
        auditoria_anotar(Database::conexion(), Auth::id(), $accion, $detalle);
    }

    public function recientes(int $limite = 30): array
    {
        return $this->consultar(
            'SELECT a.*, u.nombre AS usuario
             FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id
             ORDER BY a.id DESC LIMIT ' . (int)$limite
        );
    }
}
