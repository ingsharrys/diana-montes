<?php
/**
 * /canales-oficiales/ — Página de enlaces de Diana Montes (sitio web, Facebook, Instagram).
 * Diseño sobrio tipo Figma: lienzo con cuadrícula de puntos, un "marco" blanco con la
 * información, animación de entrada escalonada y modo oscuro automático.
 */
$version = fn(string $archivo): int => (int)@filemtime(__DIR__ . '/' . $archivo);   // el navegador baja la versión nueva tras cada cambio
$flecha = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 11.5l7-7M5.5 4.5h6v6"/></svg>';
$canales = [
    ['web', 'https://dianamontes.com/', 'Sitio web oficial', 'dianamontes.com',
     '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.6 2.8 3.9 5.8 3.9 9s-1.3 6.2-3.9 9c-2.6-2.8-3.9-5.8-3.9-9S9.4 5.8 12 3z"/></svg>'],
    ['facebook', 'https://www.facebook.com/DianaLMontes', 'Facebook', 'Publicaciones y novedades',
     '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.6 21v-7.9h2.65l.4-3.1H13.6V8.04c0-.9.25-1.5 1.53-1.5h1.63V3.78A21.5 21.5 0 0 0 14.38 3.66c-2.36 0-3.98 1.44-3.98 4.09V10H7.74v3.1h2.66V21h3.2z"/></svg>'],
    ['instagram', 'https://www.instagram.com/dianamontescabrera', 'Instagram', 'Fotos, videos e historias',
     '<svg viewBox="0 0 24 24" fill="none" stroke="url(#ig-degradado)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><defs><linearGradient id="ig-degradado" x1="3" y1="21" x2="21" y2="3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#F58529"/><stop offset=".5" stop-color="#DD2A7B"/><stop offset="1" stop-color="#8134AF"/></linearGradient></defs><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="3.9"/><circle cx="17.1" cy="6.9" r=".6" fill="#8134AF" stroke="none"/></svg>'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Diana Montes · Canales oficiales</title>
    <meta name="description" content="Los canales oficiales de Diana Montes: sitio web, Facebook e Instagram.">
    <meta name="theme-color" content="#F5F5F5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1E1E1E" media="(prefers-color-scheme: dark)">
    <meta name="color-scheme" content="light dark">

    <!-- Vista previa al compartir el enlace (WhatsApp, Facebook…) -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Diana Montes">
    <meta property="og:title" content="Diana Montes · Canales oficiales">
    <meta property="og:description" content="Sitio web, Facebook e Instagram de Diana Montes. Estamos a un clic de distancia.">
    <meta property="og:url" content="https://dianamontes.com/canales-oficiales/">
    <meta property="og:image" content="https://dianamontes.com/img/diana-avatar.jpg">
    <meta property="og:image:width" content="192">
    <meta property="og:image:height" content="192">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="icon" href="../assets/logo/icono-diana.png" type="image/png">
    <link rel="apple-touch-icon" href="../assets/logo/icono-diana.png">

    <link rel="stylesheet" href="./estilos.css?v=<?= $version('estilos.css') ?>">
    <script src="./enlaces.js?v=<?= $version('enlaces.js') ?>" defer></script>
</head>

<body>
    <!-- Lienzo con cuadrícula de puntos (solo decoración) -->
    <div class="lienzo" aria-hidden="true"></div>

    <main class="pagina">
        <div class="envoltura">
            <!-- Rótulo del marco, como en Figma -->
            <p class="marco-rotulo" aria-hidden="true">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"><path d="M5.5 1.5v13M10.5 1.5v13M1.5 5.5h13M1.5 10.5h13"/></svg>
                dianamontes.com
            </p>

            <section class="marco" aria-labelledby="titulo">
                <header class="perfil">
                    <div class="avatar" data-anim style="--i:0">
                        <img src="../img/diana-avatar.jpg" alt="Diana Montes" width="88" height="88" class="avatar-foto">
                        <span class="avatar-marca" aria-hidden="true"><img src="../assets/logo/icono-diana.png" alt="" width="16" height="16"></span>
                    </div>
                    <h1 id="titulo" data-anim style="--i:1">Diana Montes</h1>
                    <p class="insignia-fila" data-anim style="--i:2"><span class="insignia"><span class="insignia-punto" aria-hidden="true"></span>Canales oficiales</span></p>
                    <p class="bio" data-anim style="--i:3">Estamos a un clic de distancia. Elige dónde quieres conocer nuestras historias, actividades y novedades.</p>
                </header>

                <nav class="enlaces" aria-label="Canales oficiales de Diana Montes">
                    <?php foreach ($canales as $i => [$clase, $url, $nombre, $detalle, $icono]): ?>
                    <a class="enlace enlace--<?= $clase ?>" href="<?= $url ?>" target="_blank" rel="noopener noreferrer" data-anim style="--i:<?= 4 + $i ?>">
                        <span class="enlace-icono" aria-hidden="true"><?= $icono ?></span>
                        <span class="enlace-texto">
                            <strong><?= $nombre ?></strong>
                            <small><?= $detalle ?></small>
                        </span>
                        <span class="enlace-flecha" aria-hidden="true"><span class="flecha-sale"><?= $flecha ?></span><span class="flecha-entra"><?= $flecha ?></span></span>
                        <span class="sr-only">(se abre en una pestaña nueva)</span>
                    </a>
                    <?php endforeach; ?>
                </nav>

                <div class="compartir" data-anim style="--i:7">
                    <button type="button" class="boton-compartir" id="compartir">
                        <span class="bc bc-normal">
                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 10V2.5M5 5.5l3-3 3 3"/><path d="M3 9.5v3a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-3"/></svg>
                            Compartir esta página
                        </span>
                        <span class="bc bc-listo" aria-hidden="true">
                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path class="trazo" d="M3.5 8.5l3 3 6-7"/></svg>
                            Enlace copiado
                        </span>
                    </button>
                    <p class="compartir-estado" id="compartir-estado" role="status" aria-live="polite"></p>
                </div>

                <footer class="pie" data-anim style="--i:8">
                    <picture>
                        <source srcset="../assets/logo/logo_diana_blanco.png" media="(prefers-color-scheme: dark)">
                        <img src="../assets/logo/logo_diana.png" alt="Diana Montes" width="70" height="24" class="pie-logo" loading="lazy">
                    </picture>
                    <p>© <?= date('Y') ?> Campaña Diana Montes · Garzón, Huila</p>
                </footer>
            </section>
        </div>
    </main>
</body>
</html>
