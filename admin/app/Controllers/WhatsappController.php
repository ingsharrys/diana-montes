<?php
namespace Controllers;

use Core\Controller;
use Core\Auth;
use Core\Database;
use Core\Session;
use Models\WhatsApp;
use Models\Auditoria;

/**
 * Módulo WhatsApp: métricas (enviados, entregados, leídos, con error,
 * respuestas, bajas), ocasiones de saludo, plantillas y configuración.
 * Ver: dirección y coordinación. Configurar y activar: solo la dirección (y no una cuenta de «solo ver»).
 */
class WhatsappController extends Controller
{
    private function comun(string $pestana, string $titulo): array
    {
        return [
            'titulo'     => $titulo,
            'pestana'    => $pestana,
            'disponible' => (new WhatsApp())->disponible(),
            'configurado' => wa_configurado(),
            'esDireccion' => Auth::tieneRol('direccion'),      // ve todo: pestañas, celulares completos y descargas
            'edita'       => Auth::puedeEditar('direccion'),   // y además puede cambiarlo (no es una cuenta de «solo ver»)
        ];
    }

    public function index(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $dias = (int)($_GET['d'] ?? 30);
        if (!in_array($dias, [7, 30, 90, 0], true)) $dias = 30;
        $wa = new WhatsApp();
        $datos = $this->comun('resumen', 'WhatsApp') + ['dias' => $dias];
        if ($datos['disponible']) {
            $datos += [
                'm'         => $wa->metricas($dias),
                'ocasiones' => $wa->porOcasion($dias),
                'porDia'    => $wa->enviadosPorDia(14),
                'errores'   => $wa->erroresRecientes(),
                'respuestas' => $wa->respuestas(),
            ];
        }
        $this->vista('whatsapp/index', $datos);
    }

    public function ocasiones(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $wa = new WhatsApp();
        $datos = $this->comun('ocasiones', 'WhatsApp · Ocasiones');
        if ($datos['disponible']) {
            // Antes de mostrarlas: las ocasiones de plantillas reemplazadas pasan a la nueva si ya está lista
            if ($cambio = wa_reemplazos_texto(wa_reemplazar_plantillas(Database::conexion(), !Auth::soloVer()))) Auditoria::registrar('wa_plantillas_reemplazadas', $cambio);
            $datos += ['ocasiones' => $wa->ocasiones(), 'plantillas' => $wa->plantillas()];
        }
        $this->vista('whatsapp/ocasiones', $datos);
    }

    public function plantillas(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $datos = $this->comun('plantillas', 'WhatsApp · Plantillas');
        if ($datos['disponible']) {
            // Plantillas reemplazadas: lo que ya se puede cambiar se cambia (también lo hace el cron) y se muestra en qué va el resto
            $reemplazos = wa_reemplazar_plantillas(Database::conexion(), !Auth::soloVer());
            if ($cambio = wa_reemplazos_texto($reemplazos)) Auditoria::registrar('wa_plantillas_reemplazadas', $cambio);
            $datos += ['plantillas' => (new WhatsApp())->plantillas(), 'reemplazos' => $reemplazos, 'cambio' => $cambio];
            if ($datos['esDireccion']) {
                $db = Database::conexion();
                $datos += ['pruebas' => wa_pruebas_recientes($db), 'pruebasListo' => wa_pruebas_listo($db), 'ultima' => Session::get('wa_prueba', [])];
            }
        }
        $datos['borrador'] = Session::get('wa_borrador');
        Session::set('wa_borrador', null);
        $this->vista('whatsapp/plantillas', $datos);
    }

    public function configuracion(): void
    {
        Auth::requerirRol('direccion');
        $db = Database::conexion();
        $this->vista('whatsapp/configuracion', $this->comun('configuracion', 'WhatsApp · Configuración') + [
            'ritmo'    => wa_ritmo($db),
            'cupo'     => (new WhatsApp())->disponible() ? (new WhatsApp())->cupoHoy() : null,
            'webhook'  => APP_URL . '/whatsapp-webhook.php',
            'cron'     => '* * * * * ' . (PHP_BINDIR ? PHP_BINDIR . '/php' : 'php') . ' ' . realpath(__DIR__ . '/../../cron/whatsapp.php')
                          . ' >> ' . dirname(realpath(__DIR__ . '/../../..') ?: '/') . '/logs/whatsapp.log 2>&1',
            'conexion' => Session::get('wa_conexion'),
        ]);
        Session::set('wa_conexion', null);
    }

    /* ================= Acciones (solo dirección) ================= */

    private function accion(string $volver): WhatsApp
    {
        Auth::requerirRol('direccion');
        if (!$this->esPost()) $this->redirigir($volver);
        $this->validarCsrf();
        $wa = new WhatsApp();
        if (!$wa->disponible()) { Session::flash('error', 'Primero pulsa "Actualizar plataforma" en la Vista rápida.'); $this->redirigir($volver); }
        return $wa;
    }

    public function guardarocasion(string $id = '0'): void
    {
        $wa = $this->accion('whatsapp/ocasiones');
        $plantillaId = (int)($_POST['plantilla_id'] ?? 0) ?: null;
        $activa = !empty($_POST['activa']);
        // El saludo de una fecha especial se maneja en Fechas (ahí se respeta si está publicada)
        if (wa_fechas_listo($db = Database::conexion())) {
            $st = $db->prepare('SELECT fecha_especial_id FROM wa_ocasiones WHERE id = :id');
            $st->execute(['id' => (int)$id]);
            if ($fid = $st->fetchColumn()) {
                Session::flash('error', 'Este saludo pertenece a una fecha especial: se configura en Fechas.');
                header('Location: ' . url_con('fechas', ['editar' => (int)$fid]) . '#formulario');
                exit;
            }
        }

        if ($activa) {
            $p = $plantillaId ? $wa->plantilla($plantillaId) : null;
            $problema = match (true) {
                !$p                                 => 'Elige una plantilla antes de activar la ocasión.',
                !$p['compatible']                   => 'Esa plantilla usa un documento o ubicación en el encabezado, botones dinámicos o variables con nombre: no se puede enviar automáticamente.',
                !wa_plantilla_con_archivo($p)       => 'Esa plantilla lleva imagen o video: sube el archivo en la pestaña Plantillas antes de activarla.',
                $p['estado_meta'] !== null && $p['estado_meta'] !== 'APPROVED' => 'Meta aún no aprueba esa plantilla (estado: ' . $p['estado_meta'] . ').',
                count(array_filter(explode(',', (string)$p['variables']))) !== (int)$p['num_variables'] => 'Asigna primero qué dato va en cada variable de la plantilla (pestaña Plantillas).',
                default                             => null,
            };
            if ($problema) { Session::flash('error', $problema); $this->redirigir('whatsapp/ocasiones'); }
        }
        $wa->guardarOcasion((int)$id, $plantillaId, $activa);
        Auditoria::registrar('wa_ocasion_actualizada', "Ocasión #$id " . ($activa ? 'activada' : 'pausada'));
        Session::flash('ok', $activa ? 'Ocasión activada: sus mensajes saldrán automáticamente.' : 'Ocasión guardada (pausada).');
        if ($activa && ($aviso = wa_ocasion_aviso_choque($db, (int)$id))) Session::flash('error', $aviso);
        $this->redirigir('whatsapp/ocasiones');
    }

    public function nuevaocasion(): void
    {
        $wa = $this->accion('whatsapp/ocasiones');
        $nombre = limpiar_texto_catalogo((string)($_POST['nombre'] ?? ''), 100) ?? '';
        $fecha  = (string)($_POST['fecha'] ?? '');
        $regla  = trim((string)($_POST['regla'] ?? ''));
        if ($regla === '' && preg_match('/^\d{4}-(\d{2}-\d{2})$/', $fecha, $m)) $regla = $m[1];
        $genero = in_array($_POST['genero'] ?? '', ['mujer', 'hombre'], true) ? $_POST['genero'] : null;

        if (mb_strlen($nombre) < 3 || !(preg_match('/^\d{2}-\d{2}$/', $regla) || preg_match('/^[1-5]-[0-6]-\d{2}$/', $regla))) {
            Session::flash('error', 'Escribe el nombre de la ocasión y su fecha.');
        } elseif ($wa->crearOcasionFecha($nombre, $regla, $genero)) {
            Auditoria::registrar('wa_ocasion_creada', "$nombre ($regla)");
            Session::flash('ok', 'Ocasión "' . $nombre . '" creada. Asígnale una plantilla y actívala.');
        } else {
            Session::flash('error', 'No se pudo crear la ocasión.');
        }
        $this->redirigir('whatsapp/ocasiones');
    }

    public function sincronizar(): void
    {
        $this->accion('whatsapp/plantillas');
        @set_time_limit(300);   // puede bajar imágenes o videos de ejemplo
        $db = Database::conexion();
        [$n, $error, $archivos] = wa_sincronizar_plantillas($db);
        // Si una plantilla nueva ya quedó aprobada, toma el lugar de la vieja
        $cambio = $error ? '' : wa_reemplazos_texto(wa_reemplazar_plantillas($db));
        if ($error) Session::flash('error', $error);
        else Session::flash('ok', "Se trajeron $n plantillas de Meta."
            . ($archivos['traidos'] ? ' Se tomó de Meta la imagen o el video de: ' . implode(', ', $archivos['traidos']) . '.' : '')
            . ($cambio ? ' ' . $cambio : ''));
        if ($cambio) Auditoria::registrar('wa_plantillas_reemplazadas', $cambio);
        if ($archivos['fallidos']) {
            $motivo = fn(string $v): string => mb_strtolower(mb_substr($v, 0, 1)) . rtrim(mb_substr($v, 1), '.');
            Session::flash('error', 'No pude bajar de Meta la imagen o el video de ' . implode(' · ', array_map(fn($k, $v) => "$k ({$motivo((string)$v)})", array_keys($archivos['fallidos']), $archivos['fallidos']))
                . '. Súbelo con el botón 📎 de esa plantilla.');
        }
        Auditoria::registrar('wa_plantillas_sincronizadas', $error ?: "$n plantillas" . ($archivos['traidos'] ? ' · archivos: ' . implode(', ', $archivos['traidos']) : ''));
        $this->redirigir('whatsapp/plantillas');
    }

    public function guardarplantilla(string $id = '0'): void
    {
        $wa = $this->accion('whatsapp/plantillas');
        $p = $wa->plantilla((int)$id);
        if (!$p) $this->redirigir('whatsapp/plantillas');
        $campos = [];
        for ($i = 1; $i <= (int)$p['num_variables']; $i++) {
            $campo = (string)($_POST["var$i"] ?? '');
            if (!isset(WA_VARIABLES[$campo])) { Session::flash('error', "Elige qué dato va en la variable {{{$i}}}."); $this->redirigir('whatsapp/plantillas'); }
            $campos[] = $campo;
        }
        $wa->guardarVariables((int)$id, $campos);
        Auditoria::registrar('wa_plantilla_variables', $p['nombre'] . ': ' . implode(',', $campos));
        // Con sus variables, una plantilla nueva ya aprobada toma el lugar de la vieja
        $cambio = wa_reemplazos_texto(wa_reemplazar_plantillas(Database::conexion()));
        if ($cambio) Auditoria::registrar('wa_plantillas_reemplazadas', $cambio);
        Session::flash('ok', 'Variables de "' . $p['nombre'] . '" guardadas.' . ($cambio ? ' ' . $cambio : ''));
        $this->redirigir('whatsapp/plantillas');
    }

    public function nuevaplantilla(): void
    {
        $wa = $this->accion('whatsapp/plantillas');
        $nombre = strtolower(trim((string)($_POST['nombre'] ?? '')));
        $idioma = trim((string)($_POST['idioma'] ?? 'es')) ?: 'es';
        $cuerpo = trim((string)($_POST['cuerpo'] ?? ''));
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $cuerpo, $m);
        $num = $cuerpo !== '' ? count(array_unique($m[1])) : (int)($_POST['num_variables'] ?? 0);
        if (!preg_match('/^[a-z0-9_]{3,120}$/', $nombre) || !preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $idioma) || $num > 10) {
            Session::flash('error', 'Revisa el nombre (minúsculas, números y _ como en Meta) y el idioma (ej. es o es_CO).');
        } elseif ($wa->crearPlantilla($nombre, $idioma, $num, $cuerpo)) {
            Session::flash('ok', 'Plantilla "' . $nombre . '" agregada. Asigna sus variables.');
        } else {
            Session::flash('error', 'Esa plantilla ya existe.');
        }
        $this->redirigir('whatsapp/plantillas');
    }

    /**
     * Crea una plantilla en Meta desde la plataforma (queda "En revisión").
     * Con una sugerida, además la deja asignada a sus ocasiones.
     */
    public function crearenmeta(): void
    {
        $this->accion('whatsapp/plantillas');
        $db = Database::conexion();
        $nombre    = strtolower(trim((string)($_POST['nombre'] ?? '')));
        $categoria = (string)($_POST['categoria'] ?? '');
        $idioma    = (string)($_POST['idioma'] ?? 'es');
        $cuerpo    = (string)($_POST['cuerpo'] ?? '');
        $campos    = array_values(array_filter(array_map('strval', (array)($_POST['campos'] ?? [])), fn($c) => $c !== ''));
        $sugerida  = WA_PLANTILLAS_SUGERIDAS[$nombre] ?? null;
        $botones = [];
        foreach ((array)($_POST['boton_tipo'] ?? []) as $i => $tipo) {
            $botones[] = ['tipo' => (string)$tipo, 'texto' => (string)($_POST['boton_texto'][$i] ?? ''), 'valor' => (string)($_POST['boton_valor'][$i] ?? '')];
        }
        $extras = ['encabezado' => (string)($_POST['encabezado'] ?? ''), 'pie' => (string)($_POST['pie'] ?? ''), 'botones' => $botones];
        $borrador = ['nombre' => $nombre, 'categoria' => $categoria, 'idioma' => $idioma, 'cuerpo' => $cuerpo, 'campos' => $campos] + $extras;

        // Encabezado con imagen o video: el archivo se guarda (se enviará desde aquí) y va a Meta como ejemplo
        $media = null;
        $tipoCab = (string)($_POST['encabezado_tipo'] ?? '');
        if (isset(WA_MEDIA[$tipoCab])) {
            [$ruta, $urlArchivo, $mime, $error] = wa_media_guardar($_FILES['encabezado_archivo'] ?? [], $tipoCab);
            if ($error) {
                Session::flash('error', $error);
                Session::set('wa_borrador', $borrador + ['encabezado_tipo' => $tipoCab]);
                $this->redirigir('whatsapp/plantillas');
            }
            $media = ['formato' => $tipoCab, 'ruta' => $ruta, 'url' => $urlArchivo, 'mime' => $mime];
        }

        // Las sugeridas pueden traer un botón con enlace personal ({{1}}), que solo usan los envíos automáticos
        $r = wa_crear_plantilla($db, $nombre, $idioma, $categoria, $cuerpo, $campos, $extras, (bool)$sugerida, $media);
        if (!$r['ok'] && $media) wa_media_borrar($media['url']);
        if (!$r['ok']) {
            Session::flash('error', $r['msg']);
            Session::set('wa_borrador', $borrador + ['encabezado_tipo' => $tipoCab]);
            $this->redirigir('whatsapp/plantillas');
        }
        $vinculadas = $sugerida ? wa_vincular_ocasiones($db, $nombre, $idioma, $sugerida[1]) : 0;
        Auditoria::registrar('wa_plantilla_creada', "$nombre ($idioma) · pedida " . $categoria . ' · Meta: ' . $r['categoria'] . ' ' . $r['estado']);
        $cat = WA_CATEGORIAS[$r['categoria']] ?? $r['categoria'];
        Session::flash('ok', 'Plantilla "' . $nombre . '" enviada a Meta: quedó ' . (['APPROVED' => 'APROBADA', 'PENDING' => 'EN REVISIÓN', 'REJECTED' => 'RECHAZADA'][$r['estado']] ?? $r['estado'])
            . ' como ' . strtoupper($cat) . ($r['categoria'] !== $categoria ? ' (Meta la cambió de ' . (WA_CATEGORIAS[$categoria] ?? $categoria) . ')' : '') . '.'
            . ($vinculadas ? " Ya quedó asignada a $vinculadas ocasión" . ($vinculadas === 1 ? '' : 'es') . '; actívala cuando esté aprobada.' : '')
            . ' Pulsa "Traer plantillas de Meta" en unos minutos para ver si la aprobaron.');
        $this->redirigir('whatsapp/plantillas');
    }

    /** POST whatsapp/mediaplantilla/{id}: sube o cambia la imagen o el video que se envía con esa plantilla. */
    public function mediaplantilla(string $id = '0'): void
    {
        // Se sube desde Plantillas o desde Contactos (al elegir la plantilla para invitar)
        $desdeContactos = ($_POST['volver'] ?? '') === 'contactos';
        $volver = function () use ($desdeContactos, $id): void {
            if (!$desdeContactos) $this->redirigir('whatsapp/plantillas');
            Session::set('wa_pl_elegida', (int)$id);
            $this->volverAInvitar();
        };
        $this->accion($desdeContactos ? 'whatsapp/contactos' : 'whatsapp/plantillas');
        $db = Database::conexion();
        $st = $db->prepare('SELECT * FROM wa_plantillas WHERE id = :id');
        $st->execute(['id' => (int)$id]);
        $p = $st->fetch(\PDO::FETCH_ASSOC);
        $media = $p ? wa_media_de_plantilla($p['extras'] ?? null) : null;
        if (!$media) { Session::flash('error', 'Esa plantilla no lleva imagen ni video en el encabezado.'); $volver(); }
        [, $url, , $error] = wa_media_guardar($_FILES['archivo'] ?? [], $media['formato']);
        if ($error) { Session::flash('error', $error); $volver(); }
        $x = json_decode((string)$p['extras'], true) ?: [];
        if (!empty($x['media']) && $x['media'] !== $url) wa_media_borrar($x['media']);
        $x['media'] = $url;
        $db->prepare('UPDATE wa_plantillas SET extras = :x WHERE id = :id')->execute(['x' => wa_extras_json($x), 'id' => (int)$id]);
        Auditoria::registrar('wa_plantilla_archivo', $p['nombre'] . ' · ' . WA_MEDIA[$media['formato']][0]);
        $art = WA_MEDIA[$media['formato']][3];   // "la imagen" / "el video"
        Session::flash('ok', 'Listo: ' . $art . ' de «' . $p['nombre'] . '» es ' . strtok($art, ' ') . ' que llega en cada envío'
            . ' (también a lo que ya está en cola con esta plantilla).');
        $volver();
    }

    /** Crea en Meta, de una vez, todas las plantillas que faltan (incluida la del código de la app). */
    public function creartodas(): void
    {
        $this->accion('whatsapp/plantillas');
        $r = wa_crear_faltantes(Database::conexion());
        if (!$r) { Session::flash('ok', 'No falta ninguna: todas las plantillas ya están creadas en Meta.'); $this->redirigir('whatsapp/plantillas'); }
        $ok = array_filter($r, fn($x) => $x[1]);
        $mal = array_filter($r, fn($x) => !$x[1]);
        Auditoria::registrar('wa_plantillas_todas', count($ok) . ' enviadas, ' . count($mal) . ' con error');
        if ($ok) Session::flash('ok', count($ok) . ' plantilla' . (count($ok) === 1 ? '' : 's') . ' enviada' . (count($ok) === 1 ? '' : 's')
            . ' a Meta (' . implode(', ', array_map(fn($x) => $x[0], $ok)) . '). Quedan en revisión: pulsa "Traer plantillas de Meta" en unos minutos.');
        if ($mal) Session::flash('error', implode(' · ', array_map(fn($x) => $x[0] . ': ' . $x[2], $mal)));
        $this->redirigir('whatsapp/plantillas');
    }

    /** Edita en Meta las plantillas que aún dicen "Diana Lucía Montes" para que digan "Diana Montes". */
    public function actualizarmarca(): void
    {
        $this->accion('whatsapp/plantillas');
        $r = wa_actualizar_marca(Database::conexion());
        if (!$r) { Session::flash('ok', 'Todas las plantillas ya dicen "' . WA_MARCA . '".'); $this->redirigir('whatsapp/plantillas'); }
        $ok = array_filter($r, fn($x) => $x[1]);
        $mal = array_filter($r, fn($x) => !$x[1]);
        Auditoria::registrar('wa_plantillas_marca', count($ok) . ' actualizadas, ' . count($mal) . ' con error');
        if ($ok) Session::flash('ok', count($ok) . ' plantilla' . (count($ok) === 1 ? '' : 's') . ' actualizada' . (count($ok) === 1 ? '' : 's')
            . ' a "' . WA_MARCA . '". Meta las vuelve a revisar: pulsa "Traer plantillas de Meta" en unos minutos.');
        if ($mal) Session::flash('error', implode(' · ', array_map(fn($x) => ($x[0] !== '' ? $x[0] . ': ' : '') . $x[2], $mal)));
        $this->redirigir('whatsapp/plantillas');
    }

    /** Crea en Meta la plantilla de autenticación con la que llegan los códigos de acceso de la app móvil. */
    public function crearotp(): void
    {
        $this->accion('whatsapp/plantillas');
        $r = wa_crear_plantilla_otp(Database::conexion());
        Auditoria::registrar('wa_plantilla_otp', $r['ok'] ? ($r['estado'] ?? '') : $r['msg']);
        Session::flash($r['ok'] ? 'ok' : 'error', $r['ok']
            ? 'Plantilla del código de acceso enviada a Meta (categoría Autenticación). Cuando la aprueben, la app podrá enviar los códigos.'
            : $r['msg']);
        $this->redirigir('whatsapp/plantillas');
    }

    /** Suscribe la app a la cuenta de WhatsApp (para que lleguen entregado/leído/respuestas al webhook). */
    public function suscribir(): void
    {
        Auth::requerirRol('direccion');
        if (!$this->esPost()) $this->redirigir('whatsapp/configuracion');
        $this->validarCsrf();
        [$ok, $error] = wa_suscribir_app();
        Auditoria::registrar('wa_app_suscrita', $ok ? 'ok' : $error);
        Session::flash($ok ? 'ok' : 'error', $ok ? 'Listo: la cuenta de WhatsApp quedó conectada al webhook de la plataforma.' : $error);
        $this->redirigir('whatsapp/configuracion');
    }

    /** Encola los saludos de hoy y envía la cola ahora mismo (sin esperar al cron). */
    public function procesar(): void
    {
        $this->accion('whatsapp');
        $db = Database::conexion();
        $encolados = wa_generar_del_dia($db, new \DateTimeImmutable('today'));
        $r = wa_procesar_cola($db, 60);
        $msg = 'Saludos de hoy encolados: ' . array_sum($encolados) . '. Enviados: ' . $r['enviados']
             . ', con error: ' . $r['errores'] . ', para reintentar: ' . $r['reintentos'] . '.';
        Session::flash($r['detenido'] ? 'error' : 'ok', $msg . ($r['detenido'] ? ' ' . $r['detenido'] : ''));
        Auditoria::registrar('wa_envio_manual', $msg);
        $this->redirigir('whatsapp');
    }

    /** Envía una plantilla de prueba a un celular. Lo que Meta avise después (llegó, o por qué no) se ve en la misma página. */
    public function prueba(): void
    {
        $wa = $this->accion('whatsapp/plantillas');
        $db = Database::conexion();
        $tel = normalizar_celular((string)($_POST['telefono'] ?? ''));
        $nombre = normalizar_nombre((string)($_POST['nombre_prueba'] ?? ''));
        $p = $wa->plantilla((int)($_POST['plantilla_id'] ?? 0));
        if (!preg_match('/^3\d{9}$/', $tel) || !$p) { Session::flash('error', 'Escribe un celular válido (10 dígitos) y elige la plantilla.'); $this->redirigir('whatsapp/plantillas'); }
        if (!wa_configurado()) { Session::flash('error', 'Faltan las credenciales de WhatsApp en config.php.'); $this->redirigir('whatsapp/plantillas'); }
        Session::set('wa_prueba', ['plantilla_id' => (int)$p['id'], 'telefono' => $tel, 'nombre' => $nombre]);   // para repetirla sin escribir todo otra vez

        // Se anota antes de enviarla: el aviso de Meta puede llegar en cualquier momento
        $id = wa_pruebas_listo($db) ? wa_prueba_crear($db, $tel, $p['nombre']) : null;
        // Datos reales de ese celular (en la red o en los contactos); el nombre escrito manda.
        // Si no hay nombre, la variable va en blanco: nunca se inventa uno.
        $valores = wa_valores_prueba($db, $tel, (string)$p['variables'], $nombre);
        $r = wa_enviar_plantilla($tel, $p['nombre'], $p['idioma'], array_pad($valores, (int)$p['num_variables'], ''), wa_media_de_plantilla($p['extras'] ?? null));
        if ($id) wa_prueba_respuesta($db, $id, $r);
        Auditoria::registrar('wa_prueba', $p['nombre'] . ' a ' . enmascarar($tel) . ' · ' . ($r['ok'] ? 'ok' : $r['codigo']));
        if ($id) {
            wa_numero_campana($db, true);
            $this->redirigir('whatsapp/plantillas#prueba');   // ahí se ve en vivo si llegó
        }
        Session::flash($r['ok'] ? 'ok' : 'error', $r['ok']
            ? 'Meta aceptó la prueba para ' . enmascarar($tel) . ', pero eso no asegura que llegue. Para ver aquí si llegó o por qué no, pulsa "Actualizar plataforma" en la Vista rápida.'
            : 'Meta rechazó la prueba (' . $r['codigo'] . '): ' . $r['detalle']);
        $this->redirigir('whatsapp/plantillas');
    }

    /** GET whatsapp/pruebas: las últimas pruebas con lo que Meta ha avisado, para verlas en vivo (JSON con el HTML). */
    public function pruebas(): void
    {
        Auth::requerirRol('direccion');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $pruebas = wa_pruebas_recientes(Database::conexion());
        ob_start();
        require __DIR__ . '/../Views/whatsapp/_pruebas.php';
        echo json_encode(['ok' => true, 'html' => ob_get_clean(), 'vivo' => wa_pruebas_en_vivo($pruebas)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* ======================= Textos del chat tipo WhatsApp ======================= */

    /** Lo que dice Diana en el chat de /conversemos/ y en las respuestas automáticas al "¿Conversamos?". */
    public function chat(): void
    {
        Auth::requerirRol('direccion');
        $db = Database::conexion();
        $datos = $this->comun('chat', 'WhatsApp · Textos del chat');
        if ($datos['disponible']) {
            $datos += [
                'listo'          => conv_textos_listo($db),
                'textos'         => conv_textos($db),
                'cambios'        => conv_textos_cambios($db),
                'plantillaDatos' => conv_plantilla_datos($db),
                'borrador'       => Session::get('chat_borrador') ?: [],   // lo que se envió si no se pudo guardar
                'errores'        => Session::get('chat_errores') ?: [],
            ];
            Session::set('chat_borrador', null);
            Session::set('chat_errores', null);
        }
        $this->vista('whatsapp/chat', $datos);
    }

    /** POST whatsapp/guardarchat: guarda los textos cambiados (si alguno tiene un problema, no guarda ninguno). */
    public function guardarchat(): void
    {
        $this->accion('whatsapp/chat');
        $db = Database::conexion();
        if (!conv_textos_listo($db)) { Session::flash('error', 'Primero pulsa "Actualizar plataforma" en la Vista rápida.'); $this->redirigir('whatsapp/chat'); }
        $enviados = is_array($_POST['textos'] ?? null) ? $_POST['textos'] : [];
        $r = conv_textos_guardar($db, $enviados, Auth::id());
        if ($r['errores']) {
            Session::set('chat_borrador', array_filter($enviados, 'is_string'));
            Session::set('chat_errores', $r['errores']);
            $n = count($r['errores']);
            Session::flash('error', ($n === 1 ? 'Hay un texto por revisar (marcado en rojo).' : "Hay $n textos por revisar (marcados en rojo).") . ' No se guardó ningún cambio.');
            $this->redirigir('whatsapp/chat');
        }
        $n = count($r['cambiados']);
        if ($n) Auditoria::registrar('conv_textos', "Textos del chat: $n cambiados (" . implode(', ', $r['cambiados']) . ')');
        Session::flash('ok', $n ? ($n === 1 ? 'Se guardó 1 texto.' : "Se guardaron $n textos.") . ' Ya lo ve quien abra el chat.' : 'No había cambios por guardar.');
        $this->redirigir('whatsapp/chat');
    }

    /* ======================= Seguimiento de saludos automáticos ======================= */

    /** Filtros del seguimiento (rango por defecto: últimos 30 días). */
    private function filtrosSeguimiento(): array
    {
        $fecha = fn($v, $def) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : $def;
        $f = [
            'desde'   => $fecha($_GET['desde'] ?? null, date('Y-m-d', strtotime('-30 days'))),
            'hasta'   => $fecha($_GET['hasta'] ?? null, date('Y-m-d')),
            'tipo'    => (string)($_GET['tipo'] ?? ''),
            'ocasion' => (int)($_GET['ocasion'] ?? 0),
            'estado'  => (string)($_GET['estado'] ?? ''),
            'q'       => trim(mb_substr((string)($_GET['q'] ?? ''), 0, 60)),
        ];
        if ($f['desde'] > $f['hasta']) [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
        return $f;
    }

    /** Seguimiento de los saludos automáticos: lo que viene, lo que salió persona por persona y el proceso automático. */
    public function seguimiento(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $db = Database::conexion();
        $datos = $this->comun('seguimiento', 'WhatsApp · Seguimiento de saludos');
        if ($datos['disponible']) {
            $f = $this->filtrosSeguimiento();
            $datos += [
                'f'         => $f,
                'proximos'  => wa_seguimiento_proximos($db, 14),
                'historial' => wa_seguimiento_historial($db, $f, 200),
                'porDia'    => wa_seguimiento_por_dia($db, $f),
                'cron'      => wa_seguimiento_cron($db),
                'ocasiones' => $db->query("SELECT id, nombre, tipo FROM wa_ocasiones WHERE clave NOT LIKE '" . WA_CAMPANA_PREFIJO . "%' ORDER BY FIELD(tipo, 'cumpleanos', 'profesion', 'fecha', 'evento'), nombre")->fetchAll(\PDO::FETCH_ASSOC),
            ];
        }
        $this->vista('whatsapp/seguimiento', $datos);
    }

    /** Descarga en CSV (para Excel) de los saludos con los filtros actuales. Solo la dirección. */
    public function seguimientocsv(): void
    {
        Auth::requerirRol('direccion');
        $db = Database::conexion();
        if (!wa_disponible($db)) $this->redirigir('whatsapp/seguimiento');
        $f = $this->filtrosSeguimiento();
        $h = wa_seguimiento_historial($db, $f, 0);
        Auditoria::registrar('wa_seguimiento_csv', $h['total'] . " mensajes ({$f['desde']} a {$f['hasta']})");
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="saludos_whatsapp_' . $f['desde'] . '_a_' . $f['hasta'] . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");   // para que Excel lea las tildes
        fputcsv($out, ['Ocasión', 'Nombre', 'Documento', 'Celular', 'Encolado', 'Enviado', 'Entregado', 'Leído', 'Estado', 'Error'], ';', '"', '');
        foreach ($h['filas'] as $m) {
            fputcsv($out, [$m['ocasion'], $m['nombre'], $m['documento'], $m['telefono'] ?: $m['tel_registro'], $m['creado_at'], $m['enviado_at'],
                           $m['entregado_at'], $m['leido_at'], $m['estado'], trim(($m['error_codigo'] ? '(' . $m['error_codigo'] . ') ' : '') . (string)$m['error_detalle'])], ';', '"', '');
        }
        fclose($out);
        exit;
    }

    /* ======================= Contactos por invitar (bases de Excel) ======================= */

    /** Contactos de bases externas: importar, invitar por tandas y ver quién se unió. */
    public function contactos(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $db = Database::conexion();
        $datos = $this->comun('contactos', 'WhatsApp · Contactos por invitar');
        $datos['listo'] = $datos['disponible'] && wa_contactos_listo($db);
        if ($datos['listo']) {
            $q = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 60));
            $estado = (string)($_GET['estado'] ?? '');
            $where = ['1 = 1' . wa_sql_sin_depurar($db)]; $p = [];   // los depurados se ven en Mis bases
            if ($q !== '') { $where[] = '(c.nombre LIKE :q OR c.telefono LIKE :q2)'; $p['q'] = $p['q2'] = '%' . $q . '%'; }
            $filtros = [
                'por_enviar' => "c.envio_estado = 'pendiente' AND c.baja_at IS NULL AND c.simpatizante_id IS NULL",
                'en_cola' => "c.envio_estado = 'en_cola'", 'enviados' => 'c.enviado_at IS NOT NULL', 'si' => "c.respuesta = 'si'",
                'no' => "c.respuesta = 'no'", 'registrados' => 'c.registrado_at IS NOT NULL', 'bajas' => 'c.baja_at IS NOT NULL', 'errores' => "c.envio_estado = 'error'",
            ];
            if (isset($filtros[$estado])) $where[] = $filtros[$estado];
            $st = $db->prepare('SELECT c.*, z.nombre AS zona_nombre FROM wa_contactos c LEFT JOIN zonas z ON z.id = c.zona_id'
                . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY COALESCE(c.respondio_at, c.enviado_at, c.created_at) DESC, c.id DESC LIMIT 100');
            $st->execute($p);
            $datos += [
                'resumen'    => wa_contactos_resumen($db),
                'listas'     => $db->query("SELECT lista, COUNT(*) AS total, SUM(envio_estado = 'pendiente' AND baja_at IS NULL AND simpatizante_id IS NULL) AS por_enviar
                                            FROM wa_contactos c WHERE 1 = 1" . wa_sql_sin_depurar($db) . " GROUP BY lista ORDER BY MIN(created_at) DESC")->fetchAll(\PDO::FETCH_ASSOC),
                'basesListo' => wa_bases_listo($db),
                'invitarA'   => is_string($_GET['base'] ?? null) ? wa_base_nombre($db, $_GET['base']) : '',
                'plantillas' => wa_contactos_plantillas($db, true),   // con las que aún no tienen su imagen o video
                'ocultas'    => wa_contactos_plantillas_ocultas($db),
                'colaPl'     => wa_contactos_cola_plantillas($db),
                'elegida'    => (int)Session::get('wa_pl_elegida'),
                'lista'      => $st->fetchAll(\PDO::FETCH_ASSOC),
                'q' => $q, 'estado' => $estado,
                'cupo'       => (new WhatsApp())->cupoHoy(),
                'ritmo'      => wa_ritmo($db),
                'importe'    => Session::get('wa_importe'),
                'zonas'      => zonas_listar($db),
                'borrador'   => Session::get('wa_contacto_borrador') ?: [],
            ];
            Session::set('wa_importe', null);
            Session::set('wa_contacto_borrador', null);
            Session::set('wa_pl_elegida', null);
        }
        $this->vista('whatsapp/contactos', $datos);
    }

    /** Plantilla elegida en el formulario de Contactos (o null), recordándola para volver a mostrarla. */
    private function plantillaContactos(\PDO $db): ?array
    {
        $id = (int)($_POST['plantilla_id'] ?? 0);
        Session::set('wa_pl_elegida', $id);
        foreach (wa_contactos_plantillas($db, true) as $p) if ((int)$p['id'] === $id) return $p;
        Session::flash('error', 'Elige una plantilla aprobada que solo use el nombre o el barrio.');
        return null;
    }

    /** Aviso si a la plantilla le falta la imagen o el video (null si está lista para enviar). */
    private function faltaArchivo(array $p): ?string
    {
        if (empty($p['falta_archivo'])) return null;
        $video = (wa_media_de_plantilla($p['extras'] ?? null)['formato'] ?? '') === 'VIDEO';
        return 'A «' . $p['nombre'] . '» le falta ' . ($video ? 'el video: súbelo' : 'la imagen: súbela') . ' con el botón 📎 que sale debajo de la plantilla.';
    }

    /** Vuelve a Contactos, al formulario de invitar. */
    private function volverAInvitar(): void
    {
        header('Location: ' . url('whatsapp/contactos') . '#invitar');
        exit;
    }

    /** POST: sube un Excel (.xlsx) o CSV con contactos. */
    public function importarcontactos(): void
    {
        $this->accion('whatsapp/contactos');
        $db = Database::conexion();
        if (!wa_contactos_listo($db)) { Session::flash('error', 'Primero pulsa "Actualizar plataforma" en la Vista rápida.'); $this->redirigir('whatsapp/contactos'); }
        if (empty($_POST['autorizacion'])) { Session::flash('error', 'Confirma que estas personas autorizaron que la campaña las contacte.'); $this->redirigir('whatsapp/contactos'); }
        $f = $_FILES['archivo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            Session::flash('error', 'No llegó el archivo. Elige el Excel (máximo ' . ini_get('upload_max_filesize') . ').');
            $this->redirigir('whatsapp/contactos');
        }
        if ($f['size'] > 15 * 1024 * 1024) { Session::flash('error', 'El archivo es muy grande (máximo 15 MB).'); $this->redirigir('whatsapp/contactos'); }
        $lista = trim(mb_substr((string)($_POST['lista'] ?? ''), 0, 80)) ?: pathinfo((string)$f['name'], PATHINFO_FILENAME);
        @set_time_limit(300);
        [$filas, $error] = wa_contactos_leer_archivo($f['tmp_name'], (string)$f['name']);
        if ($error) { Session::flash('error', $error); $this->redirigir('whatsapp/contactos'); }
        $r = wa_contactos_importar($db, $filas, $lista, (string)$f['name'], Auth::id());
        if ($r['error']) { Session::flash('error', $r['error']); $this->redirigir('whatsapp/contactos'); }
        Auditoria::registrar('wa_contactos_importados', "Base \"{$r['lista']}\": {$r['nuevos']} nuevos de {$r['filas']} filas");
        Session::set('wa_importe', $r);
        Session::flash($r['nuevos'] ? 'ok' : 'error', $r['nuevos']
            ? ($r['nuevos'] === 1 ? 'Se importó 1 contacto nuevo' : 'Se importaron ' . num($r['nuevos']) . ' contactos nuevos') . ' en la base «' . $r['lista'] . '».'
            : 'No entró ningún contacto nuevo en «' . $r['lista'] . '»: abajo ves por qué.');
        $this->redirigir('whatsapp/contactos');
    }

    /** POST: pone en cola una tanda de invitaciones con la plantilla elegida. */
    public function invitarcontactos(): void
    {
        $this->accion('whatsapp/contactos');
        $db = Database::conexion();
        $plantilla = $this->plantillaContactos($db);
        if (!$plantilla) $this->volverAInvitar();
        if ($falta = $this->faltaArchivo($plantilla)) { Session::flash('error', $falta); $this->volverAInvitar(); }
        $filtros = ['lista' => (string)($_POST['lista'] ?? ''), 'zona_tipo' => (string)($_POST['zona_tipo'] ?? '')];
        $max = max(1, min(50000, (int)($_POST['cantidad'] ?? 200)));
        $n = wa_contactos_encolar($db, $plantilla, $filtros, $max);
        Auditoria::registrar('wa_contactos_invitados', $plantilla['nombre'] . " · $n en cola" . ($filtros['lista'] ? ' · base ' . $filtros['lista'] : ''));
        $cupo = (new WhatsApp())->cupoHoy();
        Session::flash($n ? 'ok' : 'error', $n
            ? num($n) . ' invitaciones en cola con "' . $plantilla['nombre'] . '". ' . wa_ritmo_texto($db)
              . ' (hoy quedan ' . num($cupo['disponible']) . '). El ritmo se cambia en Configuración.'
            : 'No hay contactos por invitar con esos filtros.');
        $this->redirigir('whatsapp/contactos');
    }

    /** POST: agrega un contacto escrito a mano y, si se pide, lo pone en cola para invitarlo. */
    public function agregarcontacto(): void
    {
        $this->accion('whatsapp/contactos');
        $db = Database::conexion();
        $form = array_intersect_key($_POST, array_flip(['nombre', 'telefono', 'documento', 'zona_id', 'direccion', 'lista', 'invitar', 'plantilla_id']));
        $volver = function (string $error) use ($form) {
            Session::flash('error', $error);
            Session::set('wa_contacto_borrador', $form);
            $this->redirigir('whatsapp/contactos');
        };
        if (!wa_contactos_listo($db)) $volver('Primero pulsa "Actualizar plataforma" en la Vista rápida.');
        if (empty($_POST['autorizacion'])) $volver('Confirma que esta persona autorizó que la campaña la contacte.');
        [$id, $error] = wa_contactos_agregar($db, $_POST);
        if ($error) $volver($error);
        $msg = 'Contacto agregado.';
        if (!empty($_POST['invitar'])) {
            $plantilla = null;
            foreach (wa_contactos_plantillas($db) as $p) if ((int)$p['id'] === (int)($_POST['plantilla_id'] ?? 0)) $plantilla = $p;
            $msg = $plantilla && wa_contactos_encolar_uno($db, $id, $plantilla)
                ? 'Contacto agregado y su invitación quedó en cola: sale en los próximos minutos (en el horario de envío).'
                : 'Contacto agregado, pero no se pudo poner en cola: elige una plantilla aprobada.';
        }
        Auditoria::registrar('wa_contacto_agregado', 'Contacto #' . $id . (!empty($_POST['invitar']) ? ' · invitado' : ''));
        Session::flash('ok', $msg);
        $this->redirigir('whatsapp/contactos');
    }

    /** POST: saca de la cola las invitaciones que aún no han salido. */
    public function cancelarcontactos(): void
    {
        $this->accion('whatsapp/contactos');
        $n = wa_contactos_cancelar(Database::conexion());
        Auditoria::registrar('wa_contactos_cancelados', "$n invitaciones sacadas de la cola");
        Session::flash('ok', num($n) . ' invitaciones salieron de la cola: no se enviarán.');
        $this->redirigir('whatsapp/contactos');
    }

    /** POST: cambia la plantilla de las invitaciones en cola; las que faltan salen con la nueva. */
    public function cambiarplantillacola(): void
    {
        $this->accion('whatsapp/contactos');
        $db = Database::conexion();
        $plantilla = $this->plantillaContactos($db);
        if (!$plantilla) $this->volverAInvitar();
        if ($falta = $this->faltaArchivo($plantilla)) { Session::flash('error', $falta); $this->volverAInvitar(); }
        $n = wa_contactos_cambiar_plantilla($db, $plantilla);
        if (!$n) { Session::flash('error', 'No hay invitaciones en cola: ya salieron todas o se cancelaron.'); $this->volverAInvitar(); }
        Auditoria::registrar('wa_contactos_cola_plantilla', num($n) . ' en cola → ' . $plantilla['nombre']);
        $md = wa_media_de_plantilla($plantilla['extras'] ?? null);
        $con = $md ? ($md['formato'] === 'VIDEO' ? ', con su video' : ', con su imagen') : '';
        Session::flash('ok', ($n === 1 ? 'Listo: la invitación que falta saldrá' : 'Listo: las ' . num($n) . ' invitaciones que faltan saldrán')
            . ' con «' . $plantilla['nombre'] . '»' . $con . ', al mismo ritmo. Las que ya salieron no cambian.');
        $this->volverAInvitar();
    }

    /* ======================= Mis bases ======================= */

    /** Las bases subidas, una por una, con sus cifras. Desde aquí se unen. */
    public function bases(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $db = Database::conexion();
        $datos = $this->comun('bases', 'WhatsApp · Mis bases');
        $datos['listo'] = $datos['disponible'] && wa_bases_listo($db);
        if ($datos['listo']) {
            $datos += ['bases' => wa_bases_listar($db), 'previo' => Session::get('wa_unir') ?: []];
            Session::set('wa_unir', null);
        }
        $this->vista('whatsapp/bases', $datos);
    }

    /** Lo que se está mirando de una base: [base, filtro, motivo, búsqueda, página]. Si la base ya no existe, vuelve a Mis bases. */
    private function baseElegida(\PDO $db): array
    {
        $txt = fn(string $k) => is_string($_GET[$k] ?? null) ? trim(mb_substr($_GET[$k], 0, 80)) : '';
        $base = wa_base($db, $txt('b'));
        if (!$base) { Session::flash('error', 'Esa base ya no existe: se le cambió el nombre o se unió con otra.'); $this->redirigir('whatsapp/bases'); }
        $filtro = in_array($txt('f'), ['funciona', 'comprobar', 'error', 'depurados', 'fuera'], true) ? $txt('f') : '';
        return [$base, $filtro, $filtro === 'fuera' && isset(WA_FUERA[$txt('m')]) ? $txt('m') : '', $txt('q'), max(1, (int)$txt('p'))];
    }

    /** Una base por dentro: sus contactos, qué números sirven, los depurados y lo que no entró del archivo. */
    public function base(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $db = Database::conexion();
        $datos = $this->comun('bases', 'WhatsApp · Mis bases');
        if (!$datos['disponible'] || !wa_bases_listo($db)) $this->redirigir('whatsapp/bases');
        [$base, $filtro, $motivo, $q, $pagina] = $this->baseElegida($db);
        $oculto = !$datos['esDireccion'];   // no ve celulares completos: tampoco los encuentra por pedazos
        $datos += [
            'base' => $base, 'filtro' => $filtro, 'motivo' => $motivo, 'q' => $q,
            'lista' => $filtro === 'fuera' ? wa_base_fuera($db, $base['lista'], $motivo, $q, $pagina, $oculto) : wa_base_contactos($db, $base['lista'], $filtro, $q, $pagina, $oculto),
            'borrador' => Session::get('wa_corregir') ?: [],
        ];
        Session::set('wa_corregir', null);
        $this->vista('whatsapp/base', $datos);
    }

    /** Descarga una base (o el grupo que se está mirando) en CSV para Excel. Sirve para volver a subirla. Solo la dirección. */
    public function basecsv(): void
    {
        Auth::requerirRol('direccion');
        $db = Database::conexion();
        if (!wa_bases_listo($db)) $this->redirigir('whatsapp/bases');
        [$base, $filtro, $motivo, $q] = $this->baseElegida($db);
        $r = $filtro === 'fuera' ? wa_base_fuera($db, $base['lista'], $motivo, $q, 0) : wa_base_contactos($db, $base['lista'], $filtro, $q, 0);
        Auditoria::registrar('wa_base_descargada', 'Base "' . $base['lista'] . '"' . ($filtro ? " ($filtro)" : '') . ': ' . $r['total'] . ' filas');
        $nombre = trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(wa_contactos_normal($base['lista']))), '_') ?: 'base';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombre . ($filtro ? "_$filtro" : '') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");   // para que Excel lea las tildes
        // Un texto que empieza por = + - @ Excel lo tomaría como una fórmula
        $fila = fn(array $v) => fputcsv($out, array_map(fn($x) => preg_match('/^[=+\-@\t\r]/', (string)$x) ? "'" . $x : (string)$x, $v), ';', '"', '');
        if ($filtro === 'fuera') {
            $fila(['Nombre', 'Celular', 'Por qué no entró', 'Archivo']);
            foreach ($r['filas'] as $f) $fila([$f['nombre'], $f['telefono'], $f['porque'], $f['archivo']]);
        } else {
            $fila(['Nombre', 'Celular', 'Cédula', 'Ubicación', 'Dirección', 'Zona de origen', 'Estado del número', 'Situación', 'Vino de']);
            foreach ($r['filas'] as $c) {
                $fila([$c['nombre'], $c['telefono'], $c['documento'], $c['zona_nombre'] ?: $c['ubicacion'], $c['direccion'], $c['zona_tipo'],
                       WA_NUMEROS[$c['numero']][0], wa_contacto_situacion($c)[0], $c['lista_origen'] ?: $c['lista']]);
            }
        }
        fclose($out);
        exit;
    }

    /** Permiso y conexión para una acción de Mis bases (solo dirección, POST). */
    private function accionBase(): \PDO
    {
        $this->accion('whatsapp/bases');
        $db = Database::conexion();
        if (!wa_bases_listo($db)) { Session::flash('error', 'Primero pulsa "Actualizar plataforma" en la Vista rápida.'); $this->redirigir('whatsapp/bases'); }
        return $db;
    }

    /** Un texto que llega del formulario. */
    private function texto(string $clave, int $max = 150): string
    {
        return is_string($_POST[$clave] ?? null) ? trim(mb_substr($_POST[$clave], 0, $max)) : '';
    }

    /** Vuelve a la base en la misma vista: con su filtro, búsqueda y página. */
    private function volverABase(string $lista): void
    {
        header('Location: ' . url_con('whatsapp/base', ['b' => $lista, 'f' => $this->texto('f', 20), 'm' => $this->texto('m', 20), 'q' => $this->texto('q', 80), 'p' => $this->texto('p', 6)]));
        exit;
    }

    /** Vuelve a abrir la ventana de corregir con lo que se escribió y qué hay que cambiar. */
    private function corregirOtraVez(string $ruta, string $error, string $lista): void
    {
        Session::set('wa_corregir', ['ruta' => $ruta, 'nombre' => $this->texto('nombre'), 'telefono' => $this->texto('telefono', 40), 'error' => $error]);
        $this->volverABase($lista);
    }

    /** POST: junta las bases marcadas en una sola. */
    public function unirbases(): void
    {
        $db = $this->accionBase();
        $listas = array_values(array_filter((array)($_POST['bases'] ?? []), 'is_string'));
        $nombre = $this->texto('nombre', 80);
        [$n, $error] = wa_bases_unir($db, $listas, $nombre);
        if ($error) {
            Session::flash('error', $error);
            Session::set('wa_unir', ['bases' => $listas, 'nombre' => $nombre]);
            $this->redirigir('whatsapp/bases');
        }
        $nombre = wa_base_nombre($db, $nombre);
        Auditoria::registrar('wa_bases_unidas', count($listas) . ' bases en "' . $nombre . "\": $n contactos");
        Session::flash('ok', 'Listo: las ' . count($listas) . ' bases quedaron en una sola, «' . $nombre . '», con ' . num($n) . ' contactos y ningún número repetido.');
        header('Location: ' . url_con('whatsapp/base', ['b' => $nombre]));
        exit;
    }

    /** POST: devuelve los contactos de una base unida a sus bases originales. */
    public function separarbase(): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        [$origenes, $error] = wa_base_separar($db, $lista);
        if ($error) { Session::flash('error', $error); $this->volverABase($lista); }
        Auditoria::registrar('wa_base_separada', '"' . $lista . '" en ' . count($origenes) . ' bases');
        Session::flash('ok', 'Listo: cada contacto volvió a su base (' . implode(', ', $origenes) . ').');
        $this->redirigir('whatsapp/bases');
    }

    /** POST: cambia el nombre de una base. */
    public function renombrarbase(): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        $nuevo = $this->texto('nombre', 80);
        if ($error = wa_base_renombrar($db, $lista, $nuevo)) { Session::flash('error', $error); $this->volverABase($lista); }
        $nuevo = wa_base_nombre($db, $nuevo);
        Auditoria::registrar('wa_base_renombrada', "\"$lista\" ahora es \"$nuevo\"");
        Session::flash('ok', 'Listo: la base ahora se llama «' . $nuevo . '».');
        $this->volverABase($nuevo);
    }

    /** POST: aparta de la base los números con error (se pueden restaurar). */
    public function depurarbase(): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        $tipos = array_values(array_filter((array)($_POST['tipos'] ?? []), 'is_string'));
        $n = wa_base_depurar($db, $lista, $tipos);
        if ($n) Auditoria::registrar('wa_base_depurada', '"' . $lista . "\": $n números con error apartados");
        Session::flash($n ? 'ok' : 'error', $n
            ? ($n === 1 ? 'Listo: 1 número con error quedó' : 'Listo: ' . num($n) . ' números con error quedaron') . ' fuera de la base. Están en «Depurados», por si necesitas restaurar alguno.'
            : 'Marca qué números quieres depurar.');
        unset($_POST['f'], $_POST['q'], $_POST['p']);
        $this->volverABase($lista);
    }

    /** POST: devuelve a la base todos sus depurados. */
    public function restaurarbase(): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        $n = wa_base_restaurar($db, $lista);
        Auditoria::registrar('wa_base_restaurada', '"' . $lista . "\": $n contactos restaurados");
        Session::flash('ok', $n === 1 ? '1 contacto volvió a la base.' : num($n) . ' contactos volvieron a la base.');
        unset($_POST['f'], $_POST['q'], $_POST['p']);
        $this->volverABase($lista);
    }

    /** POST: deja por invitar otra vez a quienes no les llegó por un motivo que no es su número. */
    public function reintentarbase(): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        $n = wa_base_reintentar($db, $lista);
        Auditoria::registrar('wa_base_reintentar', '"' . $lista . "\": $n contactos por invitar otra vez");
        Session::flash($n ? 'ok' : 'error', $n
            ? ($n === 1 ? '1 contacto quedó' : num($n) . ' contactos quedaron') . ' por invitar otra vez. Aún no se les envía nada: ponlos en cola en «Contactos por invitar».'
            : 'No hay contactos para volver a invitar en esta base.');
        $this->volverABase($lista);
    }

    /** POST: corrige, aparta o restaura a un contacto. */
    public function contactobase(string $id = '0'): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        $que = $this->texto('que', 12);
        if ($que === 'corregir') {
            $error = wa_contacto_corregir($db, (int)$id, $this->texto('nombre'), $this->texto('telefono', 40));
            if ($error) $this->corregirOtraVez('contactobase/' . (int)$id, $error, $lista);
            Auditoria::registrar('wa_contacto_corregido', 'Contacto #' . (int)$id);
            Session::flash('ok', 'Contacto corregido.');
        } elseif ($que === 'restaurar') {
            $ok = wa_contacto_restaurar($db, (int)$id);
            if ($ok) Auditoria::registrar('wa_contacto_restaurado', 'Contacto #' . (int)$id);
            Session::flash($ok ? 'ok' : 'error', $ok ? 'El contacto volvió a la base.' : 'Ese contacto ya no está en Depurados.');
        } elseif ($que === 'quitar') {
            $ok = wa_contactos_depurar($db, [(int)$id], 'manual') > 0;
            if ($ok) Auditoria::registrar('wa_contacto_apartado', 'Contacto #' . (int)$id);
            Session::flash($ok ? 'ok' : 'error', $ok ? 'El contacto quedó en «Depurados»: no recibe mensajes y lo puedes restaurar.' : 'Ese contacto ya no está en la base.');
        }
        $this->volverABase($lista);
    }

    /** POST: corrige y agrega una fila del archivo que no entró, o la descarta. */
    public function filafuera(string $id = '0'): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        if ($this->texto('que', 12) === 'descartar') {
            $ok = wa_fuera_descartar($db, (int)$id);
            Session::flash($ok ? 'ok' : 'error', $ok ? 'Fila descartada.' : 'Esa fila ya no está.');
            $this->volverABase($lista);
        }
        [$contacto, $error] = wa_fuera_corregir($db, (int)$id, $this->texto('nombre'), $this->texto('telefono', 40));
        if ($error) $this->corregirOtraVez('filafuera/' . (int)$id, $error, $lista);
        Auditoria::registrar('wa_contacto_agregado', "Contacto #$contacto · corregido de un archivo");
        Session::flash('ok', 'Corregido: ya está en la base.');
        $this->volverABase($lista);
    }

    /** POST: borra el historial de un archivo subido y sus filas que no entraron (los contactos no se tocan). */
    public function borrarcarga(string $id = '0'): void
    {
        $db = $this->accionBase();
        $lista = wa_base_nombre($db, $this->texto('b', 80));
        $ok = wa_carga_borrar($db, (int)$id);
        if ($ok) Auditoria::registrar('wa_carga_borrada', 'Historial del archivo #' . (int)$id . ' de "' . $lista . '"');
        Session::flash($ok ? 'ok' : 'error', $ok ? 'Se borró el historial de ese archivo. Los contactos siguen igual.' : 'Ese archivo ya no está en el historial.');
        if (!wa_base_existe($db, $lista)) $this->redirigir('whatsapp/bases');
        unset($_POST['f'], $_POST['m'], $_POST['q'], $_POST['p']);
        $this->volverABase($lista);
    }

    /* ================= Envíos masivos ================= */

    /** Lista de envíos masivos con su avance. */
    public function campanas(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $wa = new WhatsApp();
        $datos = $this->comun('campanas', 'WhatsApp · Mensajes masivos');
        $datos['campanasListas'] = $datos['disponible'] && $wa->campanasDisponible();
        if ($datos['campanasListas']) {
            $datos += ['pausaLista' => wa_campana_pausa_lista(Database::conexion()),
                       'enviadosListo' => wa_campana_enviados_listo(Database::conexion()), 'envioCambiado' => (int)Session::flash('envio'),
                       'campanas' => $wa->campanas(), 'respuestas' => $wa->respuestasPorCampana(), 'cupo' => $wa->cupoHoy(),
                       'conversemos' => $wa->conversemosPorCampana(), 'conversaciones' => $wa->conversemosRecientes()];
        }
        $this->vista('whatsapp/campanas', $datos);
    }

    /** Formulario: a quién (filtros con conteo en vivo), qué plantilla y cuándo. */
    public function nuevacampana(): void
    {
        Auth::requerirRol('direccion');
        $wa = new WhatsApp();
        $db = Database::conexion();
        $datos = $this->comun('campanas', 'WhatsApp · Nuevo envío masivo');
        $datos['campanasListas'] = $datos['disponible'] && $wa->campanasDisponible();
        if ($datos['campanasListas']) {
            $cat = new \Models\Catalogo();
            // Desde Mis bases se llega con la base ya elegida
            $base = is_string($_GET['lista'] ?? null) ? wa_base_nombre($db, $_GET['lista']) : '';
            $datos += [
                'plantillas'  => wa_plantillas_para_envio($db),
                'ocultas'     => wa_campana_plantillas_ocultas($db),
                // Bases: registros de la red y contactos subidos (con sus listas)
                'contactosListos' => wa_campana_contactos_listo($db),
                'baseContactos'   => wa_campana_bases_contactos($db),
                'baseRed'         => wa_campana_contar($db, wa_campana_filtros([]))['recibiran'],
                'porDia'          => wa_envios_por_dia($db),
                'zonas'       => $cat->zonas(),
                'lideres'     => $cat->lideres(),
                'puestos'     => $cat->puestos(),
                'profesiones' => $cat->profesiones(),
                'promotores'  => $db->query(
                    "SELECT s.id, s.nombre, COUNT(i.id) AS invitados FROM simpatizantes s JOIN simpatizantes i ON i.referido_por = s.id
                     GROUP BY s.id, s.nombre ORDER BY invitados DESC, s.nombre LIMIT 300")->fetchAll(\PDO::FETCH_ASSOC),
                'previo'      => Session::get('wa_campana_borrador') ?? ($base !== '' ? ['filtros' => ['base' => 'contactos', 'lista' => $base]] : []),
            ];
            Session::set('wa_campana_borrador', null);
        }
        $this->vista('whatsapp/nuevacampana', $datos);
    }

    /** Conteo en vivo de la audiencia (JSON) para el formulario. */
    public function audiencia(): void
    {
        Auth::requerirRol('direccion');
        header('Content-Type: application/json; charset=utf-8');
        $db = Database::conexion();
        if (!wa_campanas_disponible($db)) { echo json_encode(['error' => 'Falta actualizar la plataforma']); exit; }
        $f = wa_campana_filtros($_POST + $_GET);
        echo json_encode(wa_campana_contar($db, $f) + ['resumen' => wa_campana_resumen($db, $f)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Crea el envío: sale ya (al ritmo del tope diario) o queda programado. */
    public function crearcampana(): void
    {
        $wa = $this->accion('whatsapp/nuevacampana');
        $db = Database::conexion();
        if (!$wa->campanasDisponible()) { Session::flash('error', 'Primero pulsa "Actualizar plataforma" en la Vista rápida.'); $this->redirigir('whatsapp/campanas'); }

        $f = wa_campana_filtros($_POST);
        $nombre = trim(preg_replace('/\s+/', ' ', (string)($_POST['nombre'] ?? '')));
        $cuando = (string)($_POST['cuando'] ?? 'ahora');
        $fecha = (string)($_POST['programada_para'] ?? '');
        $volver = function (string $error) use ($f, $nombre, $cuando, $fecha) {
            Session::flash('error', $error);
            Session::set('wa_campana_borrador', ['filtros' => $f, 'nombre' => $nombre, 'cuando' => $cuando, 'programada_para' => $fecha,
                'plantilla_id' => (int)($_POST['plantilla_id'] ?? 0), 'texto' => (string)($_POST['texto'] ?? '')]);
            $this->redirigir('whatsapp/nuevacampana');
        };

        if (mb_strlen($nombre) < 3) $volver('Ponle un nombre al envío (ej. "Invitación cierre de campaña").');
        if ($f['base'] !== 'red' && !wa_campana_contactos_listo($db)) $volver('Para enviar a los contactos subidos, primero pulsa «Actualizar plataforma» en la Vista rápida.');
        [$plantilla, $texto, $error] = $this->mensajeCampana($db, $f['base']);
        if ($error) $volver($error);
        $programada = null;
        if ($cuando === 'programar') {
            $ts = strtotime($fecha);
            $programada = $ts ? date('Y-m-d H:i:00', $ts) : '';
            if ($programada <= wa_campana_ahora()) $volver('Elige una fecha y hora futuras para programar el envío.');
        }
        $conteo = wa_campana_contar($db, $f);
        if ($conteo['recibiran'] === 0) $volver('Con esos filtros no hay nadie que pueda recibir el mensaje.');
        if ((int)($_POST['confirmar_total'] ?? -1) !== $conteo['recibiran'] && wa_campana_es_todos($f)) {
            $volver('Confirma el número de personas antes de enviar a ' . ['red' => 'todos los registros', 'contactos' => 'todos los contactos subidos', 'ambos' => 'todos los registros y contactos'][$f['base']] . '.');
        }

        $id = $wa->crearCampana([
            'nombre' => mb_substr($nombre, 0, 120), 'plantilla_id' => (int)$plantilla['id'], 'texto' => $texto,
            'filtros' => $f, 'resumen' => wa_campana_resumen($db, $f), 'audiencia' => $conteo['recibiran'],
            'programada_para' => $programada, 'creado_por' => Auth::id(),
        ]);
        $encolados = $programada ? 0 : wa_campana_lanzar($db, $id);
        Auditoria::registrar('wa_campana_creada', "#$id $nombre · " . ($programada ? "programada $programada" : "$encolados en cola") . ' · ' . wa_campana_resumen($db, $f));
        $dias = (int)ceil(max(1, $conteo['recibiran']) / wa_envios_por_dia($db));
        Session::flash('ok', $programada
            ? 'Envío programado para el ' . date('d/m/Y \a \l\a\s g:i a', strtotime($programada)) . ' (' . $this->personas($conteo['recibiran']) . ').'
            : number_format($encolados, 0, ',', '.') . ' mensajes en cola. Salen en los próximos minutos'
              . ($dias > 1 ? " y, al ritmo de envío, tardan unos $dias días en salir todos" : '') . '.');
        $this->redirigir('whatsapp/campanas');
    }

    /**
     * La plantilla elegida para un envío masivo y el texto que lleva, ya revisados (envío nuevo y cambio de plantilla).
     * Devuelve [plantilla, texto (null si la plantilla no lo usa), error (null si está bien)].
     */
    private function mensajeCampana(\PDO $db, string $base): array
    {
        $plantilla = null;
        foreach (wa_plantillas_para_envio($db) as $p) if ((int)$p['id'] === (int)($_POST['plantilla_id'] ?? 0)) $plantilla = $p;
        if (!$plantilla) return [null, null, 'Elige una plantilla aprobada por Meta.'];
        if ($base !== 'red' && ($motivo = wa_campana_motivo_no_contactos($plantilla))) {
            return [null, null, 'La plantilla «' . $plantilla['nombre'] . '» ' . $motivo . '. Elige una que solo use el nombre, el barrio o tu mensaje.'];
        }
        if (!in_array('texto_campana', explode(',', (string)$plantilla['variables']), true)) return [$plantilla, null, null];
        $texto = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['texto'] ?? '')));
        if (mb_strlen($texto) < 5) return [null, null, 'Escribe el mensaje que va dentro de la plantilla.'];
        if (mb_strlen($texto) > 700) return [null, null, 'El mensaje no puede pasar de 700 caracteres.'];
        return [$plantilla, $texto, null];
    }

    /** Un envío que todavía se puede pausar, cambiar o reanudar; si no, vuelve a la lista y dice por qué. */
    private function campanaActiva(string $id): array
    {
        $db = Database::conexion();
        $error = !wa_campana_pausa_lista($db) ? 'Para pausar un envío o cambiarle la plantilla, primero pulsa «Actualizar plataforma» en la Vista rápida.' : null;
        $c = $error ? null : wa_campana_activa($db, (int)$id);
        if ($c) return $c;
        Session::flash('error', $error ?? 'Ese envío ya terminó o se canceló: no queda nadie por recibirlo.');
        $this->redirigir('whatsapp/campanas');
    }

    /** "1 persona" o "2.810 personas". */
    private function personas(int $n): string
    {
        return num($n) . ($n === 1 ? ' persona' : ' personas');
    }

    /** POST: pausa un envío; los que faltan esperan hasta reanudarlo. */
    public function pausarcampana(string $id = '0'): void
    {
        $this->accion('whatsapp/campanas');
        $c = $this->campanaActiva($id);
        wa_campana_pausar(Database::conexion(), (int)$c['id']);
        Auditoria::registrar('wa_campana_pausada', "#{$c['id']} {$c['nombre']} · faltan " . num($c['faltan']));
        Session::flash('ok', $c['estado'] === 'programada'
            ? "«{$c['nombre']}» quedó en pausa: no saldrá a su hora hasta que pulses Reanudar."
            : "«{$c['nombre']}» quedó en pausa: ya no sale nada más. " . ($c['faltan'] === 1 ? 'Falta 1 persona' : 'Faltan ' . $this->personas($c['faltan'])) . ' por recibirlo.');
        $this->redirigir(($_POST['volver'] ?? '') === 'plantilla' ? 'whatsapp/plantillacampana/' . (int)$c['id'] : 'whatsapp/campanas');
    }

    /** POST: sigue con los que faltan, con la plantilla que tenga ahora el envío. */
    public function reanudarcampana(string $id = '0'): void
    {
        $this->accion('whatsapp/campanas');
        $db = Database::conexion();
        $c = $this->campanaActiva($id);
        if (!wa_campana_reanudar($db, (int)$c['id'])) {
            Session::flash('error', "«{$c['nombre']}» sigue en pausa: su plantilla ya no se puede enviar (se eliminó, Meta la pausó o le falta la imagen). Elige otra aquí.");
            $this->redirigir('whatsapp/plantillacampana/' . (int)$c['id']);
        }
        Auditoria::registrar('wa_campana_reanudada', "#{$c['id']} {$c['nombre']} · {$c['plantilla']} · faltan " . num($c['faltan']));
        Session::flash('ok', $this->siguienteEnvio($db, $c, (string)$c['plantilla']));
        $this->redirigir('whatsapp/campanas');
    }

    /** Qué pasa ahora con un envío que quedó andando: a cuántos les llega, con qué plantilla y a qué ritmo. */
    private function siguienteEnvio(\PDO $db, array $c, string $plantilla): string
    {
        if ($c['estado'] === 'programada') {
            return (string)$c['programada_para'] > wa_campana_ahora()
                ? "«{$c['nombre']}» sale con «{$plantilla}» el " . date('d/m/Y \a \l\a\s g:i a', strtotime($c['programada_para'])) . '.'
                : "La hora de «{$c['nombre']}» ya pasó: empieza a salir con «{$plantilla}» en los próximos minutos.";
        }
        return "«{$c['nombre']}» sigue: a " . $this->personas($c['faltan']) . ($c['faltan'] === 1 ? ' que falta le llegará' : ' que faltan les llegará') . " «{$plantilla}». "
             . wa_ritmo_texto($db) . '.';
    }

    /** Formulario para cambiarle la plantilla a un envío que aún no termina. */
    public function plantillacampana(string $id = '0'): void
    {
        Auth::requerirRol('direccion');
        $db = Database::conexion();
        $datos = $this->comun('campanas', 'WhatsApp · Cambiar la plantilla');
        if (!$datos['disponible']) $this->redirigir('whatsapp/campanas');
        $datos += ['c' => $this->campanaActiva($id), 'plantillas' => wa_plantillas_para_envio($db), 'ocultas' => wa_campana_plantillas_ocultas($db),
                   'previo' => Session::get('wa_plantilla_borrador') ?? []];
        Session::set('wa_plantilla_borrador', null);
        $this->vista('whatsapp/plantillacampana', $datos);
    }

    /** POST: cambia la plantilla de un envío. Con "seguir" los que faltan salen de una vez con la nueva; si no, queda en pausa. */
    public function cambiarplantillacampana(string $id = '0'): void
    {
        $this->accion('whatsapp/campanas');
        $db = Database::conexion();
        $c = $this->campanaActiva($id);
        [$plantilla, $texto, $error] = $this->mensajeCampana($db, wa_campana_filtros(json_decode((string)$c['filtros'], true) ?: [])['base']);
        if (!$error && (int)$plantilla['id'] === (int)$c['plantilla_id'] && (string)$texto === (string)$c['texto']) {
            $error = 'Esa es la plantilla que ya tiene este envío: elige otra' . ($texto !== null ? ' o cambia el texto' : '') . '.';
        }
        if ($error) {
            Session::flash('error', $error);
            Session::set('wa_plantilla_borrador', ['plantilla_id' => (int)($_POST['plantilla_id'] ?? 0), 'texto' => (string)($_POST['texto'] ?? '')]);
            $this->redirigir('whatsapp/plantillacampana/' . (int)$c['id']);
        }
        $seguir = !empty($_POST['seguir']);
        if (!wa_campana_cambiar_plantilla($db, (int)$c['id'], $plantilla, $texto, $seguir)) {
            Session::flash('error', 'Ese envío terminó o se canceló antes de alcanzar a cambiarlo: no queda nadie por recibirlo.');
            $this->redirigir('whatsapp/campanas');
        }
        $antes = $c['plantilla'] ?? '(eliminada)';
        $c = wa_campana_activa($db, (int)$c['id']) ?? $c;   // mientras se cambiaba pudo salir alguno más
        Auditoria::registrar('wa_campana_plantilla', "#{$c['id']} {$c['nombre']} · $antes → {$plantilla['nombre']} · faltan " . num($c['faltan']) . ($seguir ? '' : ' · en pausa'));
        Session::flash('ok', 'Plantilla cambiada. ' . ($seguir
            ? $this->siguienteEnvio($db, $c, $plantilla['nombre'])
            : "«{$c['nombre']}» queda en pausa: cuando pulses Reanudar, " . ($c['estado'] === 'programada' ? "saldrá con «{$plantilla['nombre']}»."
                : 'a ' . $this->personas($c['faltan']) . ($c['faltan'] === 1 ? ' que falta le llegará' : ' que faltan les llegará') . " «{$plantilla['nombre']}».")));
        $this->redirigir('whatsapp/campanas');
    }

    /** POST: escribe a mano la cifra de «Enviados» de un envío, o vuelve a la que cuenta la plataforma. */
    public function enviadoscampana(string $id = '0'): void
    {
        $this->accion('whatsapp/campanas');
        $db = Database::conexion();
        $listo = wa_campana_enviados_listo($db);
        $c = $listo ? wa_campana_enviados($db, (int)$id) : null;
        $texto  = $this->texto('enviados', 20);
        $volver = !empty($_POST['automatico']) || $texto === '';
        $n      = $volver ? null : wa_cantidad($texto);
        $error  = match (true) {
            !$listo => 'Para cambiar los enviados a mano, primero pulsa «Actualizar plataforma» en la Vista rápida.',
            !$c     => 'Ese envío ya no existe.',
            !$volver && $n === null => 'No se cambiaron los enviados: escribe solo el número, sin letras ni decimales. Por ejemplo: 4738.',
            default => null,
        };
        if ($error) { Session::flash('error', $error); $this->redirigir('whatsapp/campanas'); }

        // Guardar sin tocar el número no lo deja fijo: si el envío va saliendo, sigue subiendo solo
        if ($volver || $n !== wa_cantidad($this->texto('mostrado', 20))) {
            if ($n === $c['sistema']) $n = null;   // es la misma cuenta de la plataforma: no hay nada que escribir a mano
            wa_campana_enviados_poner($db, (int)$c['id'], $n);
            $cifra = fn(?int $x): string => $x === null ? num($c['sistema']) . ' de la plataforma' : num($x) . ' a mano';
            Auditoria::registrar('wa_campana_enviados', "#{$c['id']} {$c['nombre']} · {$cifra($c['enviados_manual'])} → {$cifra($n)}");
            Session::flash('envio', (string)$c['id']);
        }
        $this->redirigir('whatsapp/campanas#envio-' . (int)$c['id']);
    }

    /** Cancela un envío: lo que aún no salió, ya no sale. */
    public function cancelarcampana(string $id = '0'): void
    {
        $this->accion('whatsapp/campanas');
        $n = wa_campana_cancelar(Database::conexion(), (int)$id);
        Auditoria::registrar('wa_campana_cancelada', "#$id · $n mensajes frenados");
        Session::flash('ok', 'Envío cancelado. ' . ($n === 1 ? '1 mensaje que no había salido ya no se enviará.' : num($n) . ' mensajes que no habían salido ya no se enviarán.'));
        $this->redirigir('whatsapp/campanas');
    }

    /** Borra una plantilla en Meta y aquí (p. ej. una rechazada, para crearla de nuevo con el mismo nombre). */
    public function eliminarplantilla(): void
    {
        $this->accion('whatsapp/plantillas');
        $nombre = strtolower(trim((string)($_POST['nombre'] ?? '')));
        if (!preg_match('/^[a-z0-9_]{1,512}$/', $nombre)) $this->redirigir('whatsapp/plantillas');
        [$ok, $error] = wa_eliminar_plantilla(Database::conexion(), $nombre);
        Auditoria::registrar('wa_plantilla_eliminada', $nombre . ($ok ? '' : ' · ' . $error));
        Session::flash($ok ? 'ok' : 'error', $ok ? "Plantilla \"$nombre\" eliminada en Meta y en la plataforma. Meta no deja reutilizar el nombre durante unas semanas: si la creas de nuevo, usa otro nombre." : $error);
        $this->redirigir('whatsapp/plantillas');
    }

    /**
     * Comprueba la conexión con Meta: la cuenta (números con su identificador y
     * si la app está suscrita) y el número configurado (calidad y límite).
     */
    /** GET whatsapp/progreso: estado de los envíos para el panel en vivo (JSON). */
    public function progreso(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        $db = Database::conexion();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!wa_disponible($db)) { echo json_encode(['ok' => false]); exit; }
        echo json_encode(['ok' => true] + wa_progreso($db), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** GET whatsapp/mensaje?tipo=contacto|red&id=N: el mensaje como le llegó a esa persona (JSON). */
    public function mensaje(): void
    {
        Auth::requerirRol('direccion', 'coordinador');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $db = Database::conexion();
        $tipo = ($_GET['tipo'] ?? '') === 'red' ? 'red' : 'contacto';
        $m = wa_disponible($db) ? wa_como_llego($db, $tipo, (int)($_GET['id'] ?? 0)) : null;
        echo json_encode($m ? ['ok' => true] + $m : ['ok' => false, 'msg' => 'No encontré ese mensaje.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * POST whatsapp/enviarvuelta: una vuelta de envío al ritmo configurado, desde el navegador
     * ("Enviar desde esta página"). Sirve si el cron de cPanel no está corriendo cada minuto.
     */
    public function enviarvuelta(): void
    {
        Auth::requerirRol('direccion');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$this->esPost() || !\Core\Csrf::validar()) { http_response_code(419); echo json_encode(['ok' => false, 'msg' => 'La página estuvo abierta mucho tiempo: recárgala.']); exit; }
        $db = Database::conexion();
        if (!wa_disponible($db) || !wa_configurado()) { echo json_encode(['ok' => false, 'msg' => 'WhatsApp no está configurado.']); exit; }
        if (!wa_en_horario($db)) { echo json_encode(['ok' => false, 'msg' => 'Fuera del horario de envío: ' . lcfirst(wa_ritmo_texto($db)) . '.'], JSON_UNESCAPED_UNICODE); exit; }
        $t0 = microtime(true);
        $s = wa_vuelta($db);
        try { wa_cron_registrar($db, $s + ['origen' => 'pagina'], (int)round((microtime(true) - $t0) * 1000)); } catch (\Throwable $e) { /* nunca frena */ }
        echo json_encode(['ok' => true, 'lote' => $s['lote'],
            'enviados' => (int)($s['envio']['enviados'] ?? 0) + (int)($s['contactos']['enviados'] ?? 0),
            'errores'  => (int)($s['envio']['errores'] ?? 0) + (int)($s['contactos']['errores'] ?? 0),
            'detenido' => ($s['envio']['detenido'] ?? null) ?: ($s['contactos']['detenido'] ?? null)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** POST whatsapp/guardarritmo: tope diario, mensajes por minuto y horario de envío. */
    public function guardarritmo(): void
    {
        $volver = in_array($_POST['volver'] ?? '', ['whatsapp/configuracion', 'whatsapp/contactos'], true) ? $_POST['volver'] : 'whatsapp/configuracion';
        $this->accion($volver);
        $db = Database::conexion();
        $tope = (int)($_POST['tope'] ?? 0);
        [$ok, $error] = wa_ritmo_guardar($db, $tope, (int)($_POST['por_minuto'] ?? 0), (int)($_POST['inicio'] ?? -1), (int)($_POST['fin'] ?? -1));
        if (!$ok) { Session::flash('error', $error); $this->redirigir($volver); }
        $r = wa_ritmo($db);
        Auditoria::registrar('wa_ritmo', "Tope {$r['tope']} · {$r['por_minuto']}/min · {$r['inicio']}-{$r['fin']} h");
        // Lo que permite Meta a este número (si pasa de ahí, Meta rechaza los mensajes)
        $aviso = '';
        if (wa_configurado() && wa_cfg('WA_PHONE_NUMBER_ID')) {
            [$http, $j] = wa_api('GET', wa_cfg('WA_PHONE_NUMBER_ID') . '?fields=messaging_limit_tier,quality_rating');
            $limiteMeta = WA_TIERS_META[$j['messaging_limit_tier'] ?? ''] ?? null;
            if ($http === 200 && $limiteMeta && $r['tope'] > $limiteMeta) {
                $aviso = ' Ojo: hoy Meta le permite a tu número escribirle a ' . num($limiteMeta) . ' personas distintas al día (' . $j['messaging_limit_tier']
                       . '); lo que pase de ahí, Meta lo rechaza. Meta sube ese límite solo cuando el número usa buena parte de él con buena calidad.';
            }
        }
        Session::flash('ok', 'Ritmo guardado: ' . lcfirst(wa_ritmo_texto($db)) . '.' . $aviso);
        header('Location: ' . url($volver) . '#ritmo');
        exit;
    }

    public function conexion(): void
    {
        Auth::requerirRol('direccion');
        if (!$this->esPost()) $this->redirigir('whatsapp/configuracion');
        $this->validarCsrf();
        if (!wa_cfg('WA_TOKEN') || (!wa_cfg('WA_WABA_ID') && !wa_cfg('WA_PHONE_NUMBER_ID'))) {
            Session::flash('error', 'Pon al menos WA_TOKEN y WA_WABA_ID en config.php.');
            $this->redirigir('whatsapp/configuracion');
        }
        $info = ['cuenta' => null, 'numero' => null];
        $errores = [];
        if (wa_cfg('WA_WABA_ID')) {
            $info['cuenta'] = wa_info_cuenta();
            if ($info['cuenta']['error']) $errores[] = $info['cuenta']['error'];
        }
        if (wa_cfg('WA_PHONE_NUMBER_ID')) {
            [$http, $j] = wa_api('GET', wa_cfg('WA_PHONE_NUMBER_ID') . '?fields=display_phone_number,verified_name,quality_rating,messaging_limit_tier,name_status');
            if ($http === 200) $info['numero'] = $j;
            else $errores[] = 'El número configurado: ' . ($j['error']['message'] ?? "HTTP $http");
        }
        Session::set('wa_conexion', $info);
        Session::flash($errores ? 'error' : 'ok', $errores ? 'Meta respondió con error: ' . implode(' · ', $errores) : 'Conexión correcta con Meta.');
        $this->redirigir('whatsapp/configuracion');
    }
}
