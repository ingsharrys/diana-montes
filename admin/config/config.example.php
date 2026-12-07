<?php
/**
 * PLANTILLA DE CONFIGURACIÓN — cópiala como  admin/config/config.php  y
 * rellena tus valores reales. El archivo config.php real NO se versiona
 * (está en .gitignore) porque contiene credenciales.
 *
 * Solo hay que AÑADIR el bloque "GOOGLE" al final si vas a usar el
 * ingreso con Google; el resto ya existe en tu servidor.
 */

/* ---------- App ---------- */
define('APP_ENV',  'prod');                 // 'dev' o 'prod'
define('APP_NAME', 'Plataforma Electoral');
define('APP_URL',  'https://tu-dominio.com/admin');   // sin barra final
define('LANDING_URL', 'https://tu-dominio.com');      // landing público

// true si el .htaccess reescribe URLs bonitas; false = usa index.php?url=...
define('USE_REWRITE', true);

/* ---------- Base de datos (MySQL) ---------- */
define('DB_HOST',    'localhost');
define('DB_NAME',    'tu_base');
define('DB_USER',    'tu_usuario');
define('DB_PASS',    'tu_password');
define('DB_CHARSET', 'utf8mb4');

/* ---------- Sesión y seguridad ---------- */
define('SESSION_NAME',      'campana_sess');
define('SESSION_LIFETIME',  60 * 60 * 2);   // 2 horas de inactividad
define('MAX_LOGIN_ATTEMPTS', 5);            // intentos antes de bloquear
define('LOCK_MINUTES',       15);           // minutos de bloqueo

/* ============================================================
   GOOGLE — "Iniciar sesión con Google"
   ------------------------------------------------------------
   Líderes y digitadores ingresan con Google; dirección y
   coordinación siguen entrando con correo y contraseña.

   Cómo obtener las credenciales:
   1. Ve a  https://console.cloud.google.com/apis/credentials
   2. Crea un proyecto (o usa uno existente).
   3. Configura la "Pantalla de consentimiento de OAuth"
      (tipo Externo; agrega tu correo como usuario de prueba
      mientras esté en modo prueba).
   4. Crea "ID de cliente de OAuth" -> tipo "Aplicación web".
   5. En "URIs de redireccionamiento autorizados" agrega EXACTAMENTE
      la misma URL que pongas en GOOGLE_REDIRECT_URI abajo:
         - Con URLs bonitas (USE_REWRITE = true):
             https://tu-dominio.com/admin/auth/callback
         - Sin reescritura (USE_REWRITE = false):
             https://tu-dominio.com/admin/index.php?url=auth/callback
   6. Copia el Client ID y el Client Secret aquí.

   IMPORTANTE: el correo de cada usuario en la tabla `usuarios`
   debe coincidir con el correo de su cuenta de Google.
   ============================================================ */
define('GOOGLE_CLIENT_ID',     '');   // xxxx.apps.googleusercontent.com
define('GOOGLE_CLIENT_SECRET', '');
define('GOOGLE_REDIRECT_URI',  'https://tu-dominio.com/admin/auth/callback');

/* ============================================================
   MAPBOX — mapas del admin (Vista rápida y Mapa)
   ------------------------------------------------------------
   Estilos disponibles en el mapa: Calles, Claro y Satélite.
   Si no se define, el admin usa OpenStreetMap.

   1. En https://account.mapbox.com/access-tokens/ usa (o crea)
      un token PÚBLICO: empieza por  pk.
      NUNCA pongas aquí un token secreto (sk.…): el admin lo
      rechaza porque quedaría visible en el navegador.
   2. Recomendado: en ese token, en "URL restrictions", agrega
      https://dianamontes.com  (así nadie más puede usarlo).
   ============================================================ */
define('MAPBOX_TOKEN', '');   // pk.xxxxxxxx

/* ============================================================
   WHATSAPP (Cloud API de Meta) — saludos automáticos y métricas
   ------------------------------------------------------------
   Paso a paso en el admin: WhatsApp → Configuración.
   Ahí también están la URL del webhook y la línea del cron.
   ============================================================ */
define('WA_PHONE_NUMBER_ID', '');   // Identificador del número (WhatsApp Manager → API)
define('WA_WABA_ID',         '');   // Cuenta de WhatsApp Business (para traer plantillas)
define('WA_TOKEN',           '');   // Token PERMANENTE de un usuario del sistema
define('WA_APP_SECRET',      '');   // Clave secreta de la app (valida la firma del webhook)
define('WA_VERIFY_TOKEN',    '');   // Frase que inventas y pegas también en Meta
// define('WA_APP_ID', '');      // Id de la app (developers.facebook.com). Solo para crear plantillas con imagen o video;
                                    // si no está, la plataforma lo averigua con el token.
// App móvil: plantilla de autenticación para el código de acceso (se crea desde Admin › WhatsApp › Plantillas)
// define('WA_PLANTILLA_OTP', 'codigo_acceso');
// define('WA_PLANTILLA_OTP_IDIOMA', 'es');
// Orígenes extra permitidos para la API de la app (además de los de Capacitor), separados por coma:
// define('API_ORIGENES', '');
define('WA_LIMITE_DIARIO',   250);  // Tope de mensajes por día (según el límite de tu número en Meta)
// Opcionales: WA_HORA_ENVIO (9), WA_HORA_FIN (21), WA_LOTE (60), WA_ZONA_HORARIA ('America/Bogota'), WA_API_VERSION ('v23.0')
