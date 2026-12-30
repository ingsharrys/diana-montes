<?php
namespace Core;

/**
 * Router minimalista: /controlador/metodo/param1/param2
 * Ej: /simpatizantes/crear  ->  Controllers\SimpatizantesController::crear()
 */
class App
{
    private string $controladorDefecto = 'dashboard';
    private string $metodoDefecto = 'index';

    /** Pantallas que son solo un formulario: una cuenta de «solo ver» no tiene nada que mirar ahí. */
    private const FORMULARIOS = ['simpatizantes/crear', 'tareas/crear', 'usuarios/crear', 'whatsapp/nuevacampana', 'whatsapp/plantillacampana'];

    public function ejecutar(): void
    {
        $url = $this->parsearUrl();

        $nombre = ucfirst(strtolower($url[0] ?? $this->controladorDefecto));
        $clase  = 'Controllers\\' . $nombre . 'Controller';

        if (!class_exists($clase)) {
            $clase = 'Controllers\\' . ucfirst($this->controladorDefecto) . 'Controller';
            $url = [];
        }

        $controlador = new $clase();

        $metodo = $url[1] ?? $this->metodoDefecto;
        if (!method_exists($controlador, $metodo)) {
            $metodo = $this->metodoDefecto;
        }

        // Cuenta de «solo ver»: todo lo que guarda algo llega por POST, así que aquí se detiene completo,
        // también lo de pantallas nuevas. Las vistas, además, no le muestran esos botones ($edita).
        $lectura = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
        $formulario = in_array(strtolower("$nombre/$metodo"), self::FORMULARIOS, true);
        if ((!$lectura || $formulario) && $nombre !== 'Auth' && Auth::soloVer()) {
            $this->rechazarSoloVer(strtolower($nombre), $lectura);
        }

        $params = array_slice($url, 2);
        call_user_func_array([$controlador, $metodo], $params);
    }

    /** Devuelve a la persona a donde estaba (o al inicio de la sección) con el aviso, sin haber cambiado nada. */
    private function rechazarSoloVer(string $seccion, bool $lectura): void
    {
        $msg = 'Tu cuenta es de solo ver: puedes mirar todo, pero no cambiar nada.';
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html')) {   // lo pidió la página por detrás (fetch)
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        Session::flash('error', $msg);
        $antes = (string)($_SERVER['HTTP_REFERER'] ?? '');
        header('Location: ' . (!$lectura && str_starts_with($antes, APP_URL . '/') ? $antes : \url($seccion)));
        exit;
    }

    private function parsearUrl(): array
    {
        $url = trim($_GET['url'] ?? '', '/');
        if ($url === '') return [];
        // Solo caracteres seguros en la ruta
        $url = preg_replace('/[^a-zA-Z0-9\/_-]/', '', $url);
        return explode('/', filter_var($url, FILTER_SANITIZE_URL));
    }
}
