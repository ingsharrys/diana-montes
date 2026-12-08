<?php
/**
 * Textos del chat tipo WhatsApp (/conversemos/) y de las respuestas automáticas
 * al "¿Conversamos?". La dirección los cambia en Admin › WhatsApp › Textos del chat.
 *
 * Aquí está el texto original de cada uno; en la tabla conv_textos solo se
 * guardan los que se cambiaron (si se restaura el original, la fila se borra).
 * Las variables entre llaves ({primer}, {zona}…) se reemplazan al mostrarlos.
 */

/** Secciones en el orden de la conversación: clave => [título, explicación]. */
const CONV_TEXTOS_GRUPOS = [
    'whatsapp'     => ['Mensajes por WhatsApp', 'Lo que responde el número de WhatsApp cuando la persona toca Sí o No en el mensaje «¿Conversamos?». El botón abre el chat.'],
    'saludo'       => ['Saludo', 'Lo primero que dice Diana al abrir el chat.'],
    'nombre'       => ['Nombre', ''],
    'celular'      => ['Celular', 'Solo cuando el chat se abre sin enlace personal (por ejemplo, desde un botón fijo en una plantilla): ahí no sabemos su número y hay que preguntarlo.'],
    'cedula'       => ['Cédula', 'Solo en el registro, y solo si la base de Excel no la traía.'],
    'cumple'       => ['Cumpleaños', ''],
    'genero'       => ['Género', 'Las opciones de respuesta son las mismas del formulario de registro.'],
    'zona'         => ['Barrio o vereda', ''],
    'profesion'    => ['Profesión u oficio', ''],
    'autorizacion' => ['Autorización de datos', 'Solo en el registro. Debe quedar claro que pides permiso para guardar y usar sus datos (Ley 1581 de 2012).'],
    'bienvenida'   => ['Bienvenida a la red', 'Solo en el registro, justo después de que autoriza.'],
    'direccion'    => ['Dirección', 'Es opcional: la persona puede saltarla.'],
    'correo'       => ['Correo', 'Es opcional: la persona puede saltarlo.'],
    'sueno'        => ['Lo que sueña para Garzón', ''],
    'despedida'    => ['Despedida', ''],
    'vencido'      => ['Enlace vencido', 'Cuando alguien abre un enlace personal que ya no sirve o no es válido. El botón abre este mismo chat desde cero.'],
];

/**
 * Tipos: msg = mensaje del chat · wa = mensaje por WhatsApp · btn = botón del chat ·
 * wabtn = botón de WhatsApp (máx. 20 letras) · ayuda = texto gris donde la persona escribe.
 */
const CONV_TEXTOS_TIPOS = [
    'msg'   => ['Mensaje', 1000],
    'wa'    => ['Mensaje', 1024],
    'btn'   => ['Botón', 40],
    'wabtn' => ['Botón', 20],
    'ayuda' => ['Texto de ayuda', 60],
];

/**
 * Dónde aparece: r = registro (aún no está en la red) · d = ya está en la red · rd = en los dos ·
 * a = registro sin enlace personal (el chat abierto desde un botón o enlace fijo, sin llave).
 */
const CONV_TEXTOS_DONDE = ['r' => 'Registro', 'd' => 'Ya en la red', 'rd' => 'Registro y ya en la red', 'a' => 'Registro sin enlace personal'];

/** clave => [sección, tipo, para qué es, texto original, dónde aparece] */
const CONV_TEXTOS = [
    // Por WhatsApp (antes del chat)
    'wa_conocerte'        => ['whatsapp', 'wa', 'Respuesta al «Sí» de quien aún no está en la red', CONV_TEXTO_CONOCERTE, ''],
    'wa_conocerte_boton'  => ['whatsapp', 'wabtn', 'Botón que abre el chat de registro', CONV_BOTON_CONOCERTE, ''],
    'wa_datos'            => ['whatsapp', 'wa', 'Respuesta al «Sí» de quien ya está en la red', CONV_TEXTO_DATOS, ''],
    'wa_datos_boton'      => ['whatsapp', 'wabtn', 'Botón que abre el chat para confirmar datos', CONV_BOTON, ''],
    'wa_no'               => ['whatsapp', 'wa', 'Respuesta al «No»', CONV_TEXTO_NO, ''],
    // Saludo
    'inicio_abierto'         => ['saludo', 'msg', 'Saludo cuando el chat se abre sin enlace personal (botón o enlace fijo)', '¡Hola! Soy Diana Montes 💜 Qué alegría que quieras conocerme. Son unas preguntas cortitas para que sigamos en contacto.', 'a'],
    'inicio_registro'        => ['saludo', 'msg', 'Saludo a quien se registra', '¡Qué bueno que estés aquí! 💜 Son unas preguntas cortitas para conocerte.', 'r'],
    'inicio_registro_nombre' => ['saludo', 'msg', 'Saludo a quien se registra y ya sabemos su nombre (base de Excel)', '¡Qué bueno que estés aquí, {primer}! 💜 Son unas preguntas cortitas para conocerte.', 'r'],
    'inicio_datos'           => ['saludo', 'msg', 'Saludo a quien ya está en la red', '¡Qué bueno que estés aquí, {primer}! 💜 Son unas preguntas cortitas.', 'd'],
    'otra_vez'               => ['saludo', 'msg', 'Si vuelve a abrir el chat cuando ya completó sus datos', '¡Qué alegría verte otra vez por aquí, {primer}! 💜 Ya tengo tus datos guardados.', 'd'],
    'otra_vez_actualizar'    => ['saludo', 'btn', 'Botón para actualizar sus datos', 'Actualizar mis datos', 'd'],
    'otra_vez_bien'          => ['saludo', 'btn', 'Botón para dejarlos como están', 'Así están bien', 'd'],
    // Nombre
    'nombre_pregunta'      => ['nombre', 'msg', 'Pregunta por el nombre', 'Para empezar, ¿cómo te llamas? Escríbeme tu nombre completo ✍️', 'r'],
    'nombre_gusto'         => ['nombre', 'msg', 'Después de que escribe su nombre', '¡Mucho gusto, {primer}! 🤗', 'r'],
    'nombre_confirmar'     => ['nombre', 'msg', 'Confirmar el nombre que ya tenemos', '¿Tu nombre completo es *{nombre}*?', 'd'],
    'nombre_si'            => ['nombre', 'btn', 'Botón «está bien»', 'Sí, así es', 'd'],
    'nombre_corregir'      => ['nombre', 'btn', 'Botón para corregirlo', 'Corregirlo', 'd'],
    'nombre_corregir_pide' => ['nombre', 'msg', 'Si quiere corregirlo', 'Escríbeme tu nombre completo, por favor ✍️', 'd'],
    'nombre_ayuda'         => ['nombre', 'ayuda', 'Donde escribe el nombre', 'Nombres y apellidos', 'rd'],
    // Celular (solo sin enlace personal)
    'celular_pregunta'    => ['celular', 'msg', 'Pregunta por el celular', '¿Cuál es tu número de WhatsApp, {primer}? 📱 Por ahí te voy a escribir.', 'a'],
    'celular_ayuda'       => ['celular', 'ayuda', 'Donde escribe el celular', '10 dígitos, ej. 3101234567', 'a'],
    'celular_registrado'  => ['celular', 'msg', 'Si ese celular ya está en la red', 'Ese número ya está registrado en la red 💜 Si es de otra persona de tu familia, escribe tu propio número.', 'a'],
    'celular_otro'        => ['celular', 'btn', 'Botón para escribir otro número', 'Escribir otro número', 'a'],
    'celular_soy_yo'      => ['celular', 'btn', 'Botón «es mi número, ya estoy en la red»', 'Es mío, ya estoy en la red', 'a'],
    'celular_ya_estas'    => ['celular', 'msg', 'Si dice que ya está en la red (ahí termina el chat)', '¡Qué alegría tenerte en la red, {primer}! 💜 En tu panel ves y actualizas tus datos: entra a *{sitio}/mi* con tu número de cédula.', 'a'],
    'celular_panel_boton' => ['celular', 'btn', 'Botón que abre su panel', '🔐 Entrar a mi panel', 'a'],
    // Cédula
    'cedula_pregunta'   => ['cedula', 'msg', 'Pregunta por la cédula', '¿Cuál es tu número de cédula? Lo necesito para tu registro en la red.', 'r'],
    'cedula_ayuda'      => ['cedula', 'ayuda', 'Donde escribe la cédula', 'Solo números, sin puntos', 'r'],
    'cedula_registrada' => ['cedula', 'msg', 'Si esa cédula ya está en la red (ahí termina el chat)', '¡Esa cédula ya está registrada en la red! 💜 Gracias por acompañarnos. Si te registraste con otro celular, entra a tu panel en {sitio}/mi', 'r'],
    // Cumpleaños
    'cumple_pregunta' => ['cumple', 'msg', 'Pregunta por el cumpleaños', '¿Cuándo es tu cumpleaños? 🎂 Me encantaría saludarte ese día.', 'rd'],
    'cumple_ok'       => ['cumple', 'msg', 'Después de que lo escribe', '¡Anotado! 🎉', 'rd'],
    // Género
    'genero_pregunta' => ['genero', 'msg', 'Pregunta por el género', '¿Cómo te identificas?', 'rd'],
    // Barrio o vereda
    'zona_sigue'    => ['zona', 'msg', 'Confirmar el barrio que ya tenemos', '¿Sigues viviendo en *{zona}*?', 'd'],
    'zona_sigue_si' => ['zona', 'btn', 'Botón «sí»', 'Sí', 'd'],
    'zona_sigue_no' => ['zona', 'btn', 'Botón «se mudó»', 'Me mudé', 'd'],
    'zona_vives'    => ['zona', 'msg', 'Confirmar el barrio que trae la base de Excel', '¿Vives en *{zona}*?', 'r'],
    'zona_vives_si' => ['zona', 'btn', 'Botón «sí»', 'Sí', 'r'],
    'zona_vives_no' => ['zona', 'btn', 'Botón «no»', 'No, en otro lugar', 'r'],
    'zona_pregunta' => ['zona', 'msg', 'Pregunta por el barrio o vereda', '¿En qué barrio o vereda vives? Escribe el nombre y elígelo de la lista 👇', 'rd'],
    'zona_ayuda'    => ['zona', 'ayuda', 'Donde busca su barrio', 'Escribe tu barrio o vereda…', 'rd'],
    // Profesión
    'profesion_pregunta' => ['profesion', 'msg', 'Pregunta por la profesión u oficio', '¿A qué te dedicas? 💼', 'rd'],
    'profesion_ayuda'    => ['profesion', 'ayuda', 'Donde busca su profesión', 'Escribe tu profesión u oficio…', 'rd'],
    // Autorización
    'autorizacion_intro'    => ['autorizacion', 'msg', 'Explicación antes de pedir la autorización', 'Para guardar tus datos necesito tu autorización 🔒 Los usamos solo para mantenernos en contacto contigo y nunca los compartimos.', 'r'],
    'autorizacion_enlace'   => ['autorizacion', 'btn', 'Botón que abre la política de datos', '📄 Ver la política de datos', 'r'],
    'autorizacion_pregunta' => ['autorizacion', 'msg', 'Pregunta de autorización', '¿Me autorizas a guardar tus datos? (Ley 1581 de 2012)', 'r'],
    'autorizacion_si'       => ['autorizacion', 'btn', 'Botón «autorizo»', 'Sí, autorizo', 'r'],
    'autorizacion_no'       => ['autorizacion', 'btn', 'Botón «no autorizo»', 'No autorizo', 'r'],
    'no_autoriza'           => ['autorizacion', 'msg', 'Si no autoriza', 'Entiendo 💜 Sin tu autorización no puedo guardar tus datos.', 'r'],
    'no_autoriza_2'         => ['autorizacion', 'msg', 'Si no autoriza (segundo mensaje; ahí termina el chat)', 'Si cambias de opinión, abre otra vez el enlace que te envié por WhatsApp. Un abrazo, Diana.', 'r'],
    // Bienvenida
    'bienvenida'         => ['bienvenida', 'msg', 'Bienvenida', '¡{bienvenida} a la red, {primer}! 💜', 'r'],
    'bienvenida_gracias' => ['bienvenida', 'msg', 'Agradecimiento', 'Gracias de corazón por confiarme tus datos. Significa mucho para mí.', 'r'],
    'bienvenida_panel'   => ['bienvenida', 'msg', 'Su panel y su clave', 'Ya tienes tu panel en *{sitio}/mi* 🙌 Tu usuario y tu clave son tu número de cédula. Al entrar por primera vez te pediré crear una clave nueva, solo tuya 🔐', 'r'],
    'bienvenida_sector'  => ['bienvenida', 'msg', 'Cuándo lo vas a visitar', 'Cuando esté por tu sector me comunicaré contigo para escucharte 🤗', 'r'],
    'ya_en_red'          => ['bienvenida', 'msg', 'Si ya estaba en la red (se registró por otro medio)', '¡{primer}, ya haces parte de la red! 💜', 'r'],
    // Dirección
    'direccion_pregunta' => ['direccion', 'msg', 'Pregunta por la dirección', '¿Me compartes tu dirección? 🏡 Así sé dónde encontrarte cuando vaya por tu sector.', 'rd'],
    'direccion_ayuda'    => ['direccion', 'ayuda', 'Donde escribe la dirección', 'Ej. Calle 5 # 8-20, casa azul', 'rd'],
    'direccion_omitir'   => ['direccion', 'btn', 'Botón para no darla', 'Prefiero no decirla', 'rd'],
    // Correo
    'correo_pregunta' => ['correo', 'msg', 'Pregunta por el correo', '¿Tienes correo electrónico? 📧 Es opcional.', 'rd'],
    'correo_ayuda'    => ['correo', 'ayuda', 'Donde escribe el correo', 'tucorreo@gmail.com', 'rd'],
    'correo_omitir'   => ['correo', 'btn', 'Botón para no darlo', 'No tengo', 'rd'],
    // Sueños
    'sueno_intro'    => ['sueno', 'msg', 'Antes de la pregunta', 'Y ahora lo más importante para mí 💜', 'rd'],
    'sueno_pregunta' => ['sueno', 'msg', 'La pregunta', 'Cuéntame, ¿cómo estás y qué sueñas para Garzón?', 'rd'],
    'sueno_ayuda'    => ['sueno', 'ayuda', 'Donde escribe su respuesta', 'Escríbeme lo que quieras…', 'rd'],
    'sueno_omitir'   => ['sueno', 'btn', 'Botón para no responder', 'Ahora no', 'rd'],
    'sueno_gracias'  => ['sueno', 'msg', 'Después de que cuenta', 'Gracias por contármelo. Lo voy a leer con mucho cariño 🙏', 'rd'],
    // Despedida
    'despedida_listo' => ['despedida', 'msg', 'Datos guardados', '¡Listo, {primer}! Ya quedaron guardados tus datos ✅', 'rd'],
    'despedida'       => ['despedida', 'msg', 'Invitación', 'Pronto te escribo para invitarte a nuestro próximo encuentro. Me haría muy feliz verte 💜', 'rd'],
    'despedida_firma' => ['despedida', 'msg', 'Firma', "Un abrazo,\n*Diana Montes*", 'rd'],
    'despedida_boton' => ['despedida', 'btn', 'Botón para volver a WhatsApp', '💬 Volver a WhatsApp', 'rd'],
    'despedida_otra'  => ['despedida', 'btn', 'Botón para registrar a otra persona en el mismo celular', '➕ Registrar a otra persona', 'a'],
    // Enlace vencido
    'vencido_1'     => ['vencido', 'msg', 'Primer mensaje', '¡Hola! 💜', ''],
    'vencido_2'     => ['vencido', 'msg', 'Segundo mensaje', 'Este enlace ya no está activo o no es válido 😕', ''],
    'vencido_3'     => ['vencido', 'msg', 'Tercer mensaje', 'Responde *Sí* a mi mensaje en WhatsApp y te envío uno nuevo. Y si aún no haces parte de la red, puedes sumarte aquí:', ''],
    'vencido_boton' => ['vencido', 'btn', 'Botón para registrarse (abre el chat desde cero)', '💜 Quiero registrarme', ''],
];

/** Los dos botones de una misma pregunta tienen que ser distintos (el chat sabe cuál tocó por su texto). */
const CONV_TEXTOS_PARES = [
    ['otra_vez_actualizar', 'otra_vez_bien'], ['nombre_si', 'nombre_corregir'], ['zona_sigue_si', 'zona_sigue_no'],
    ['zona_vives_si', 'zona_vives_no'], ['autorizacion_si', 'autorizacion_no'], ['celular_otro', 'celular_soy_yo'],
];

/** Variables que se pueden usar: nombre => qué pone. */
const CONV_TEXTOS_VARIABLES = [
    'primer'     => 'su primer nombre',
    'nombre'     => 'su nombre completo',
    'zona'       => 'su barrio o vereda',
    'bienvenida' => '«Bienvenida», «Bienvenido» o «Te doy la bienvenida», según su género',
    'sitio'      => 'la dirección de la página web',
];

/** Mensajes que salen antes de saber el nombre (no pueden usar {primer} ni {nombre}). */
const CONV_TEXTOS_SIN_NOMBRE = ['inicio_abierto', 'inicio_registro', 'nombre_pregunta', 'cedula_registrada', 'vencido_1', 'vencido_2', 'vencido_3'];

/** Mensajes que arma el servidor (no viajan con la página del chat). */
const CONV_TEXTOS_SERVIDOR = ['cedula_registrada', 'celular_registrado'];

function conv_textos_listo(PDO $db): bool
{
    return esquema_tiene($db, 'conv_textos');
}

/** Página web sin https:// (para escribirla en los mensajes). */
function conv_sitio_corto(): string
{
    return (string)preg_replace('#^https?://#', '', rtrim(wa_sitio(), '/'));
}

/** Texto original (el que viene con la plataforma). */
function conv_texto_original(string $clave): string
{
    return (string)(CONV_TEXTOS[$clave][3] ?? '');
}

/** Textos vigentes: los que cambió la dirección y, para el resto, los originales. */
function conv_textos(PDO $db, bool $recargar = false): array
{
    static $cache = null;
    if ($cache !== null && !$recargar) return $cache;
    $t = array_map(fn($x) => $x[3], CONV_TEXTOS);
    try {
        if (conv_textos_listo($db)) {
            foreach ($db->query('SELECT clave, texto FROM conv_textos')->fetchAll(PDO::FETCH_ASSOC) as $f) {
                if (isset($t[$f['clave']]) && trim((string)$f['texto']) !== '') $t[$f['clave']] = (string)$f['texto'];
            }
        }
    } catch (Throwable $e) {
        error_log('[conversemos] textos: ' . $e->getMessage());   // si falla la lectura, el chat sigue con los originales
    }
    return $cache = $t;
}

/** Un texto con sus variables reemplazadas ({sitio} siempre está disponible). */
function conv_texto(PDO $db, string $clave, array $vars = []): string
{
    return conv_texto_reemplazar(conv_textos($db)[$clave] ?? '', $vars + ['sitio' => conv_sitio_corto()]);
}

function conv_texto_reemplazar(string $texto, array $vars): string
{
    return (string)preg_replace_callback('/\{(\w+)\}/u', fn($m) => array_key_exists($m[1], $vars) ? (string)$vars[$m[1]] : $m[0], $texto);
}

/** Los textos que usa la página del chat (los de WhatsApp y los del servidor no viajan). */
function conv_textos_chat(PDO $db): array
{
    return array_filter(conv_textos($db), fn($k) => CONV_TEXTOS[$k][0] !== 'whatsapp' && !in_array($k, CONV_TEXTOS_SERVIDOR, true), ARRAY_FILTER_USE_KEY);
}

/** Variables que puede llevar un texto (los botones y las ayudas no llevan). */
function conv_texto_variables(string $clave): array
{
    $tipo = CONV_TEXTOS[$clave][1] ?? '';
    if ($tipo === 'wa') return ['sitio'];
    if ($tipo !== 'msg') return [];
    $v = in_array($clave, CONV_TEXTOS_SIN_NOMBRE, true) ? [] : ['primer', 'nombre'];
    if (in_array($clave, ['zona_sigue', 'zona_vives'], true)) $v[] = 'zona';
    if ($clave === 'bienvenida') $v[] = 'bienvenida';
    $v[] = 'sitio';
    return $v;
}

function conv_texto_max(string $clave): int
{
    return (int)(CONV_TEXTOS_TIPOS[CONV_TEXTOS[$clave][1] ?? 'msg'][1] ?? 1000);
}

/** Limpia lo que se escribió: saltos de línea uniformes; botones y ayudas en una sola línea. */
function conv_texto_limpiar(string $clave, string $texto): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $texto);
    $t = (string)preg_replace('/[ \t]+\n/u', "\n", $t);
    if (in_array(CONV_TEXTOS[$clave][1] ?? '', ['btn', 'wabtn', 'ayuda'], true)) $t = (string)preg_replace('/\s+/u', ' ', $t);
    else $t = (string)preg_replace("/\n{3,}/", "\n\n", $t);   // a lo sumo una línea en blanco
    return trim($t);
}

/** Qué tiene de malo un texto (null si está bien). */
function conv_texto_error(string $clave, string $texto): ?string
{
    if (!isset(CONV_TEXTOS[$clave])) return 'Texto desconocido.';
    if ($texto === '') return 'No puede quedar vacío. Si quieres volver al texto de antes, usa «Restaurar el original».';
    $max = conv_texto_max($clave);
    if (mb_strlen($texto) > $max) return 'Puede tener máximo ' . $max . ' caracteres (tiene ' . mb_strlen($texto) . ').';
    $permitidas = conv_texto_variables($clave);
    preg_match_all('/\{([^{}]*)\}/u', $texto, $m);
    foreach (array_unique($m[1]) as $v) {
        if (in_array($v, $permitidas, true)) continue;
        if (!$permitidas) return 'Aquí no se pueden usar variables como {' . $v . '}.';
        return '{' . $v . '} no se puede usar aquí. Puedes usar: ' . implode(', ', array_map(fn($x) => '{' . $x . '}', $permitidas)) . '.';
    }
    return null;
}

/**
 * Guarda los textos enviados desde el admin. Si alguno tiene un problema no guarda
 * ninguno. Devuelve ['cambiados' => [claves], 'errores' => [clave => mensaje]].
 */
function conv_textos_guardar(PDO $db, array $enviados, ?int $usuarioId): array
{
    $actuales = conv_textos($db, true);
    $limpios = [];
    $errores = [];
    foreach (CONV_TEXTOS as $clave => $_) {
        if (!isset($enviados[$clave]) || !is_string($enviados[$clave])) continue;
        $t = conv_texto_limpiar($clave, $enviados[$clave]);
        if ($e = conv_texto_error($clave, $t)) { $errores[$clave] = $e; continue; }
        $limpios[$clave] = $t;
    }
    foreach (CONV_TEXTOS_PARES as [$a, $b]) {
        $ta = $limpios[$a] ?? $actuales[$a];
        $tb = $limpios[$b] ?? $actuales[$b];
        if (!isset($errores[$a], $errores[$b]) && mb_strtolower($ta) === mb_strtolower($tb)) {
            $errores[$b] = 'Tiene que ser distinto del otro botón de la misma pregunta («' . $ta . '»).';
        }
    }
    if ($errores) return ['cambiados' => [], 'errores' => $errores];

    $cambiados = [];
    $guardar = $db->prepare('INSERT INTO conv_textos (clave, texto, usuario_id) VALUES (:c, :t, :u)
                             ON DUPLICATE KEY UPDATE texto = VALUES(texto), usuario_id = VALUES(usuario_id)');
    $borrar = $db->prepare('DELETE FROM conv_textos WHERE clave = :c');
    foreach ($limpios as $clave => $t) {
        if ($t === $actuales[$clave]) continue;
        $cambiados[] = $clave;
        if ($t === conv_texto_original($clave)) $borrar->execute(['c' => $clave]);   // volvió al original
        else $guardar->execute(['c' => $clave, 't' => $t, 'u' => $usuarioId]);
    }
    conv_textos($db, true);
    return ['cambiados' => $cambiados, 'errores' => []];
}

/** Quién y cuándo cambió cada texto: [clave => ['fecha' => ..., 'autor' => ...]]. */
function conv_textos_cambios(PDO $db): array
{
    if (!conv_textos_listo($db)) return [];
    $filas = $db->query('SELECT t.clave, t.updated_at AS fecha, u.nombre AS autor FROM conv_textos t
                         LEFT JOIN usuarios u ON u.id = t.usuario_id')->fetchAll(PDO::FETCH_ASSOC);
    return array_column($filas, null, 'clave');
}

/**
 * Conversaciones de ejemplo para la vista previa del admin, en el orden en que
 * salen. Pasos: [b, clave] Diana · [u, texto o @clave] la persona · [ayuda, clave] ·
 * [botones, [claves], elegido] · [opciones, [textos], elegido] · [enlace, clave] ·
 * [wa, clave, botón] mensaje de WhatsApp · [nota, texto] situación.
 */
function conv_textos_flujos(): array
{
    $generos = array_values(GENEROS);
    $final = [
        ['b', 'direccion_pregunta'], ['botones', ['direccion_omitir'], -1], ['ayuda', 'direccion_ayuda'], ['u', 'Calle 5 # 8-20'],
        ['b', 'correo_pregunta'], ['botones', ['correo_omitir'], 0], ['ayuda', 'correo_ayuda'], ['u', '@correo_omitir'],
        ['b', 'sueno_intro'], ['b', 'sueno_pregunta'], ['botones', ['sueno_omitir'], -1], ['ayuda', 'sueno_ayuda'],
        ['u', 'Que los jóvenes tengan más oportunidades aquí en Garzón.'], ['b', 'sueno_gracias'],
        ['b', 'despedida_listo'], ['b', 'despedida'], ['b', 'despedida_firma'], ['enlace', 'despedida_boton'],
    ];
    $nombre = [['b', 'nombre_pregunta'], ['ayuda', 'nombre_ayuda'], ['u', 'Ana María Pérez'], ['b', 'nombre_gusto']];
    // Del registro, lo que sigue después del nombre (y del celular, si se pidió)
    $registro = [
        ['b', 'cedula_pregunta'], ['ayuda', 'cedula_ayuda'], ['u', '1075123456'],
        ['b', 'cumple_pregunta'], ['u', '12 de mayo de 1990'], ['b', 'cumple_ok'],
        ['b', 'genero_pregunta'], ['opciones', $generos, 0], ['u', $generos[0]],
        ['b', 'zona_pregunta'], ['ayuda', 'zona_ayuda'], ['u', 'Centro'],
        ['b', 'profesion_pregunta'], ['ayuda', 'profesion_ayuda'], ['u', 'Docente'],
        ['b', 'autorizacion_intro'], ['enlace', 'autorizacion_enlace'],
        ['b', 'autorizacion_pregunta'], ['botones', ['autorizacion_si', 'autorizacion_no'], 0], ['u', '@autorizacion_si'],
        ['b', 'bienvenida'], ['b', 'bienvenida_gracias'], ['b', 'bienvenida_panel'], ['b', 'bienvenida_sector'],
    ];
    return [
        'registro' => ['Registro nuevo', 'Quien aún no está en la red toca el botón de WhatsApp y se registra aquí.',
            array_merge([['b', 'inicio_registro']], $nombre, $registro, $final)],
        'abierto' => ['Sin enlace personal', 'Quien abre el chat desde un botón o enlace fijo (sin su llave personal) se registra desde cero: también se le pregunta el celular.',
            array_merge([['b', 'inicio_abierto']], $nombre,
                [['b', 'celular_pregunta'], ['ayuda', 'celular_ayuda'], ['u', '3101234567']],
                $registro, $final, [['enlace', 'despedida_otra']])],
        'datos' => ['Ya en la red', 'Quien ya está registrado confirma sus datos: solo se le pregunta lo que falta.', array_merge([
            ['b', 'inicio_datos'],
            ['b', 'nombre_confirmar'], ['botones', ['nombre_si', 'nombre_corregir'], 0], ['u', '@nombre_si'],
            ['b', 'cumple_pregunta'], ['u', '12 de mayo de 1990'], ['b', 'cumple_ok'],
            ['b', 'zona_sigue'], ['botones', ['zona_sigue_si', 'zona_sigue_no'], 0], ['u', '@zona_sigue_si'],
            ['b', 'profesion_pregunta'], ['ayuda', 'profesion_ayuda'], ['u', 'Docente'],
            ['b', 'genero_pregunta'], ['opciones', $generos, 0], ['u', $generos[0]],
        ], $final)],
        'otros' => ['Otros casos', 'Mensajes que solo salen en algunas situaciones.', [
            ['nota', 'Vuelve a abrir el chat cuando ya completó sus datos'],
            ['b', 'otra_vez'], ['botones', ['otra_vez_actualizar', 'otra_vez_bien'], -1],
            ['nota', 'Quiere corregir su nombre'],
            ['u', '@nombre_corregir'], ['b', 'nombre_corregir_pide'], ['ayuda', 'nombre_ayuda'],
            ['nota', 'Viene de la base de Excel, que ya trae su nombre y su barrio'],
            ['b', 'inicio_registro_nombre'], ['b', 'zona_vives'], ['botones', ['zona_vives_si', 'zona_vives_no'], -1],
            ['nota', 'Su cédula ya está registrada en la red'],
            ['b', 'cedula_registrada'],
            ['nota', 'Sin enlace personal: el celular que escribe ya está en la red'],
            ['b', 'celular_registrado'], ['botones', ['celular_otro', 'celular_soy_yo'], 1], ['u', '@celular_soy_yo'],
            ['b', 'celular_ya_estas'], ['enlace', 'celular_panel_boton'],
            ['nota', 'No autoriza el tratamiento de datos'],
            ['u', '@autorizacion_no'], ['b', 'no_autoriza'], ['b', 'no_autoriza_2'],
            ['nota', 'Ya estaba en la red (se registró por otro medio)'],
            ['b', 'ya_en_red'],
            ['nota', 'El enlace personal venció o no es válido (el botón abre el chat desde cero)'],
            ['b', 'vencido_1'], ['b', 'vencido_2'], ['b', 'vencido_3'], ['enlace', 'vencido_boton'],
        ]],
        'whatsapp' => ['Por WhatsApp', 'Respuestas automáticas en WhatsApp a los botones Sí / No del mensaje «¿Conversamos?».', [
            ['nota', 'Toca «Sí» y aún no está en la red'],
            ['wa', 'wa_conocerte', 'wa_conocerte_boton'],
            ['nota', 'Toca «Sí» y ya está en la red'],
            ['wa', 'wa_datos', 'wa_datos_boton'],
            ['nota', 'Toca «No»'],
            ['wa', 'wa_no', null],
        ]],
    ];
}
