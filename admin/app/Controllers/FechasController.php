<?php
namespace Controllers;

use Core\Auth;
use Core\Controller;
use Core\Database;
use Core\Session;
use DomainException;
use Models\Auditoria;
use Models\FechaEspecial;

/** CRUD de fechas especiales. Misma convención que HistoriasController. */
class FechasController extends Controller
{
    public function index(): void
    {
        Auth::requerirRol('direccion');
        $m = new FechaEspecial();
        if (!$m->disponible()) {
            $this->vista('fechas/index', ['titulo' => 'Calendario de fechas especiales', 'listo' => false]);
            return;
        }

        $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
        $ambito = isset(FechaEspecial::AMBITOS[$_GET['ambito'] ?? '']) ? (string) $_GET['ambito'] : '';
        $estado = isset(FechaEspecial::ESTADOS[$_GET['estado'] ?? '']) ? (string) $_GET['estado'] : '';
        $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
        $anio = min(2100, max(1900, (int) ($_GET['anio'] ?? date('Y'))));
        $mes = min(12, max(1, (int) ($_GET['mes'] ?? date('n'))));
        $editarId = max(0, (int) ($_GET['editar'] ?? 0));

        $this->vista('fechas/index', [
            'titulo' => 'Calendario de fechas especiales',
            'listo' => true,
            'q' => $q,
            'ambito' => $ambito,
            'estado' => $estado,
            'pagina' => $pagina,
            'anio' => $anio,
            'mes' => $mes,
            'calendario' => $m->calendario($anio, $mes, $ambito, $estado, $q),
            'listado' => $m->listar($q, $ambito, $estado, $pagina),
            'conteo' => $m->conteo(),
            'editar' => $editarId ? $m->obtener($editarId) : null,
            'nuevo' => ($_GET['nuevo'] ?? '') === '1',
            'borrador' => Session::get('fecha_borrador') ?: [],
            // Saludo por WhatsApp de cada fecha (si el módulo de WhatsApp está activo)
            'wa' => wa_fechas_listo($db = Database::conexion()) ? [
                'plantillas' => wa_fechas_plantillas($db),
                'ocasiones'  => wa_fechas_ocasiones($db),
                'audiencias' => wa_fechas_audiencias($db),
            ] : null,
        ]);
        Session::set('fecha_borrador', null);
    }

    /** POST fechas/guardar: crea (id=0) o actualiza. */
    public function guardar(): void
    {
        $this->post();
        $id = max(0, (int) ($_POST['id'] ?? 0));
        try {
            $datos = $this->datos();
            $m = new FechaEspecial();
            $wa = $this->saludoWhatsapp();
            if ($id === 0) {
                $id = $m->crear($datos);
                Auditoria::registrar('fecha_creada', 'Fecha especial #' . $id);
                Session::flash('ok', 'Fecha especial #' . $id . ' guardada como borrador.' . ($wa['enviar'] ? ' El saludo por WhatsApp se enviará cuando la publiques.' : ''));
            } else {
                $m->actualizar($id, $datos);
                Auditoria::registrar('fecha_editada', 'Fecha especial #' . $id);
                Session::flash('ok', 'Fecha especial #' . $id . ' actualizada.');
            }
            if ($wa['disponible']) {
                wa_fecha_sincronizar(Database::conexion(), $m->obtener($id), $wa);
                $this->avisarChoque($id);
            }
            $this->redirigir('fechas');
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Session::set('fecha_borrador', $_POST);
            $params = $id ? ['editar' => $id] : ['nuevo' => 1];
            header('Location: ' . url_con('fechas', $params) . '#formulario');
            exit;
        }
    }

    /** POST fechas/estado: publicar o volver a borrador. */
    public function estado(): void
    {
        $this->post();
        $id = max(0, (int) ($_POST['id'] ?? 0));
        $nuevoEstado = $this->valor('estado');
        try {
            $m = new FechaEspecial();
            $m->cambiarEstado($id, $nuevoEstado);
            // El saludo por WhatsApp solo sale si la fecha está publicada
            if (($f = $m->obtener($id)) && wa_fechas_listo($db = Database::conexion())) {
                wa_fecha_sincronizar($db, $f);
                $this->avisarChoque($id);
            }
            // Solo ASCII en auditoría: evita fallos de collations latin1 previas.
            Auditoria::registrar('fecha_estado', 'Fecha especial #' . $id . ' -> ' . $nuevoEstado);
            Session::flash('ok', 'Fecha especial #' . $id . ': ' . (FechaEspecial::ESTADOS[$nuevoEstado] ?? $nuevoEstado) . '.');
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
        }
        $this->volver();
    }

    /** POST fechas/eliminar. */
    public function eliminar(): void
    {
        $this->post();
        $id = max(0, (int) ($_POST['id'] ?? 0));
        if ((new FechaEspecial())->eliminar($id)) {
            wa_fecha_desenlazar(Database::conexion(), $id);
            Auditoria::registrar('fecha_eliminada', 'Fecha especial #' . $id);
            Session::flash('ok', 'Fecha especial #' . $id . ' eliminada.');
        } else {
            Session::flash('error', 'La fecha especial ya no existe.');
        }
        $this->volver();
    }

    /**
     * Lo que pidió el formulario sobre el saludo por WhatsApp. Si pide enviar sin una
     * plantilla válida, avisa y no guarda nada (para no dejar una fecha "sin saludo" sin saberlo).
     */
    private function saludoWhatsapp(): array
    {
        $db = Database::conexion();
        $disponible = wa_fechas_listo($db) && isset($_POST['wa_form']);
        $enviar = $disponible && ($_POST['wa_enviar'] ?? '') === '1';
        $plantilla = (int)($_POST['wa_plantilla_id'] ?? 0);
        if ($enviar && !in_array($plantilla, array_map(fn($p) => (int)$p['id'], wa_fechas_plantillas($db)), true)) {
            throw new DomainException('Para enviar el saludo por WhatsApp elige una plantilla aprobada.');
        }
        return ['disponible' => $disponible, 'enviar' => $enviar, 'plantilla_id' => $enviar ? $plantilla : null,
                'genero' => in_array($_POST['wa_genero'] ?? '', ['mujer', 'hombre'], true) ? $_POST['wa_genero'] : null];
    }

    /** Avisa si el saludo de la fecha cae el mismo día y al mismo público que otro saludo activo. */
    private function avisarChoque(int $fechaId): void
    {
        $db = Database::conexion();
        $st = $db->prepare('SELECT id FROM wa_ocasiones WHERE fecha_especial_id = :f');
        $st->execute(['f' => $fechaId]);
        if (($oc = (int)$st->fetchColumn()) && ($aviso = wa_ocasion_aviso_choque($db, $oc))) Session::flash('error', $aviso);
    }

    private function post(): void
    {
        Auth::requerirRol('direccion');
        if (!$this->esPost()) $this->redirigir('fechas');
        $this->validarCsrf();
    }

    private function valor(string $campo): string
    {
        $valor = $_POST[$campo] ?? '';
        return is_string($valor) ? trim($valor) : '';
    }

    private function datos(): array
    {
        return [
            'titulo' => $this->valor('titulo'),
            'descripcion' => $this->valor('descripcion'),
            'ambito' => $this->valor('ambito'),
            'categoria' => $this->valor('categoria'),
            'periodicidad' => $this->valor('periodicidad'),
            'dia' => $this->valor('dia'),
            'mes' => $this->valor('mes'),
            'duracion_dias' => $this->valor('duracion_dias'),
            'fecha_inicio' => $this->valor('fecha_inicio'),
            'fecha_fin' => $this->valor('fecha_fin'),
            'fuente_url' => $this->valor('fuente_url'),
            'destacada' => $this->valor('destacada') === '1' ? 1 : 0,
        ];
    }

    /** Vuelve a la página y filtros del listado de origen. */
    private function volver(): void
    {
        $p = [];
        $q = $this->valor('q');
        $ambito = $this->valor('filtro_ambito');
        $estado = $this->valor('filtro_estado');
        if ($q !== '') $p['q'] = mb_substr($q, 0, 100);
        if (isset(FechaEspecial::AMBITOS[$ambito])) $p['ambito'] = $ambito;
        if (isset(FechaEspecial::ESTADOS[$estado])) $p['estado'] = $estado;
        $p['anio'] = min(2100, max(1900, (int) ($this->valor('anio') ?: date('Y'))));
        $p['mes'] = min(12, max(1, (int) ($this->valor('vista_mes') ?: date('n'))));
        $p['pagina'] = max(1, (int) ($this->valor('pagina') ?: 1));
        header('Location: ' . url_con('fechas', $p));
        exit;
    }
}
