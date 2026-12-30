<?php
namespace Core;

/**
 * Estado de autenticación y autorización por roles.
 * Roles: direccion, coordinador, lider, digitador
 */
class Auth
{
    public static function ingresar(array $usuario): void
    {
        Session::regenerar(); // evita fijación de sesión
        Session::set('usuario', [
            'id'     => (int)$usuario['id'],
            'nombre' => $usuario['nombre'],
            'rol'    => $usuario['rol'],
        ]);
    }

    public static function salir(): void { Session::destruir(); }

    public static function usuario(): ?array { return Session::get('usuario'); }

    public static function id(): ?int { return self::usuario()['id'] ?? null; }

    public static function verificado(): bool { return self::usuario() !== null; }

    public static function tieneRol(string ...$roles): bool
    {
        $u = self::usuario();
        return $u !== null && in_array($u['rol'], $roles, true);
    }

    /**
     * ¿Es una cuenta de «solo ver»? Mira todo lo de su rol, pero no cambia nada.
     * Se lee de la base en cada petición: al ponerlo o quitarlo vale de inmediato,
     * sin que la persona vuelva a entrar. Hasta «Actualizar plataforma» nadie lo es.
     */
    public static function soloVer(): bool
    {
        static $cuentas = [];
        $id = self::id();
        if ($id === null) return false;
        if (!isset($cuentas[$id])) {
            $st = Database::conexion()->prepare('SELECT * FROM usuarios WHERE id = :id');
            $st->execute(['id' => $id]);
            $cuentas[$id] = !empty($st->fetch()['solo_ver']);
        }
        return $cuentas[$id];
    }

    /** ¿Puede cambiar cosas? Con roles, además debe tener alguno de ellos. */
    public static function puedeEditar(string ...$roles): bool
    {
        return (!$roles || self::tieneRol(...$roles)) && !self::soloVer();
    }

    /** Corta la petición si no hay sesión iniciada. */
    public static function requerir(): void
    {
        if (!self::verificado()) {
            header('Location: ' . \url('auth/login'));
            exit;
        }
    }

    /** Corta la petición si el rol no está autorizado. */
    public static function requerirRol(string ...$roles): void
    {
        self::requerir();
        if (!self::tieneRol(...$roles)) {
            http_response_code(403);
            die('403 — No tienes permisos para esta sección. El intento quedó registrado.');
        }
    }
}
