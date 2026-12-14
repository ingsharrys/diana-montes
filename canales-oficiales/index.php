<?php
/**
 * /canales-oficiales/ — Canales oficiales de Diana Montes, como un juego de misiones:
 * cada canal (sitio web, Facebook, Instagram) y compartir la página dan 25 XP; con
 * cada misión se sube de nivel y al completar las cuatro se desbloquea la insignia
 * «Embajador digital». El progreso queda en el navegador de cada persona.
 */
$version = fn(string $archivo): int => (int)@filemtime(__DIR__ . '/' . $archivo);   // el navegador baja la versión nueva tras cada cambio
$estrella = '<svg viewBox="0 0 16 16" aria-hidden="true"><path fill="currentColor" d="M8 1.2l1.9 4.1 4.5.5-3.4 3 1 4.4L8 11l-4 2.2 1-4.4-3.4-3 4.5-.5z"/></svg>';
$chulo = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="chulo-trazo" d="M3.5 8.5l3 3 6-7"/></svg>';
$misiones = [
    ['web', 'https://dianamontes.com/', 'Visita el sitio web', 'dianamontes.com',
     '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.6 2.8 3.9 5.8 3.9 9s-1.3 6.2-3.9 9c-2.6-2.8-3.9-5.8-3.9-9S9.4 5.8 12 3z"/></svg>'],
    ['facebook', 'https://www.facebook.com/DianaLMontes', 'Sigue a Diana en Facebook', 'Publicaciones y novedades',
     '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.6 21v-7.9h2.65l.4-3.1H13.6V8.04c0-.9.25-1.5 1.53-1.5h1.63V3.78A21.5 21.5 0 0 0 14.38 3.66c-2.36 0-3.98 1.44-3.98 4.09V10H7.74v3.1h2.66V21h3.2z"/></svg>'],
    ['instagram', 'https://www.instagram.com/dianamontescabrera', 'Sigue a Diana en Instagram', 'Fotos, videos e historias',
     '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="3.9"/><circle cx="17.1" cy="6.9" r=".7" fill="currentColor" stroke="none"/></svg>'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Diana Montes · Canales oficiales</title>
    <meta name="description" content="Los canales oficiales de Diana Montes: sitio web, Facebook e Instagram. Completa las misiones y desbloquea tu insignia.">
    <meta name="theme-color" content="#B42D69">
    <meta name="color-scheme" content="light dark">

    <!-- Vista previa al compartir el enlace (WhatsApp, Facebook…) -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Diana Montes">
    <meta property="og:title" content="Diana Montes · Canales oficiales">
    <meta property="og:description" content="Conecta con Diana en su sitio web, Facebook e Instagram. ¡Completa las misiones y desbloquea tu insignia!">
    <meta property="og:url" content="https://dianamontes.com/canales-oficiales/">
    <meta property="og:image" content="https://dianamontes.com/canales-oficiales/diana-montes-compartir.jpg?v=<?= $version('diana-montes-compartir.jpg') ?>">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Diana Montes sonriendo, con blusa blanca">
    <meta name="twitter:card" content="summary_large_image">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

    <link rel="icon" href="../assets/logo/icono-diana.png" type="image/png">
    <link rel="apple-touch-icon" href="../assets/logo/icono-diana.png">

    <link rel="stylesheet" href="./estilos.css?v=<?= $version('estilos.css') ?>">
    <script src="./enlaces.js?v=<?= $version('enlaces.js') ?>" defer></script>
</head>

<body>
    <div class="fondo" aria-hidden="true"><span></span><span></span><span></span></div>

    <main class="pagina">
        <!-- Progreso: foto con anillo, nivel, XP y barra -->
        <section class="tablero" aria-labelledby="titulo" data-anim style="--i:0">
            <div class="tablero-adorno" aria-hidden="true"></div>
            <div class="tablero-cabeza">
                <div class="avatar" id="anillo" style="--p:0">
                    <picture>
                        <source type="image/webp" srcset="./diana-montes.webp?v=<?= $version('diana-montes.webp') ?>">
                        <img class="avatar-foto" src="./diana-montes.jpg?v=<?= $version('diana-montes.jpg') ?>" alt="Diana Montes" width="86" height="86">
                    </picture>
                    <span class="avatar-marca" aria-hidden="true"><img src="../assets/logo/icono-diana.png" alt="" width="14" height="14"></span>
                </div>
                <div class="tablero-nombre">
                    <p class="tablero-rotulo">Canales oficiales</p>
                    <h1 id="titulo">Diana Montes</h1>
                    <p class="nivel" id="nivel"><?= $estrella ?><span>Nivel 1 · Visitante</span></p>
                </div>
            </div>
            <div class="tablero-progreso">
                <div class="tablero-cifras">
                    <span><b id="xp">0</b> / 100 XP</span>
                    <span id="cuenta">0 de 4 misiones</span>
                </div>
                <div class="barra" id="barra" role="progressbar" aria-label="Progreso de las misiones" aria-valuemin="0" aria-valuemax="4" aria-valuenow="0">
                    <span class="barra-relleno" id="relleno"></span>
                    <span class="barra-marcas" aria-hidden="true"><i></i><i></i><i></i></span>
                </div>
            </div>
        </section>

        <!-- Misiones -->
        <section class="misiones" aria-labelledby="misiones-titulo">
            <div class="misiones-cabeza" data-anim style="--i:1">
                <h2 id="misiones-titulo">Tus misiones</h2>
                <p>Conecta con Diana y gana XP 🎯</p>
            </div>

            <?php foreach ($misiones as $i => [$clave, $url, $nombre, $detalle, $icono]): ?>
            <a class="mision mision--<?= $clave ?>" data-mision="<?= $clave ?>" href="<?= $url ?>" target="_blank" rel="noopener noreferrer" data-anim style="--i:<?= 2 + $i ?>">
                <span class="mision-icono" aria-hidden="true"><?= $icono ?></span>
                <span class="mision-texto"><strong><?= $nombre ?></strong><small><?= $detalle ?></small></span>
                <span class="mision-premio" aria-hidden="true">
                    <span class="chip chip-xp"><?= $estrella ?>+25 XP</span>
                    <span class="chip chip-hecha"><?= $chulo ?>Hecha</span>
                </span>
                <span class="sr-only">(se abre en una pestaña nueva; da 25 XP)</span>
            </a>
            <?php endforeach; ?>

            <button type="button" class="mision mision--compartir" data-mision="compartir" id="compartir" data-anim style="--i:5">
                <span class="mision-icono" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3.5M7.5 8L12 3.5 16.5 8"/><path d="M5 13v5.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V13"/></svg></span>
                <span class="mision-texto"><strong>Comparte con un amigo</strong><small id="compartir-detalle">Invita a alguien a conocer a Diana</small></span>
                <span class="mision-premio" aria-hidden="true">
                    <span class="chip chip-xp"><?= $estrella ?>+25 XP</span>
                    <span class="chip chip-hecha"><?= $chulo ?>Hecha</span>
                </span>
            </button>
        </section>

        <!-- Recompensa: se desbloquea con las cuatro misiones -->
        <section class="premio" id="premio" aria-labelledby="premio-titulo" data-anim style="--i:6">
            <div class="premio-insignia" aria-hidden="true">
                <svg viewBox="0 0 48 48"><path d="M16 8h16v9a8 8 0 0 1-16 0V8z" fill="currentColor"/><path d="M16 11H10v3a6 6 0 0 0 6 6M32 11h6v3a6 6 0 0 1-6 6" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"/><path d="M24 25v7M17 39h14l-2-7H19z" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                <span class="premio-candado"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3.5" y="7" width="9" height="6.5" rx="1.5"/><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2"/></svg></span>
            </div>
            <div class="premio-texto">
                <p class="premio-rotulo">Recompensa</p>
                <h2 id="premio-titulo">Insignia Embajador digital</h2>
                <p class="premio-bloqueado">Completa las 4 misiones para desbloquearla.</p>
                <p class="premio-abierto">¡La desbloqueaste! Gracias por acompañar a Diana 💜</p>
            </div>
            <a class="boton-3d premio-cta" href="https://dianamontes.com/#sumate" target="_blank" rel="noopener noreferrer">Súmate al equipo</a>
        </section>

        <footer class="pie" data-anim style="--i:7">
            <picture>
                <source srcset="../assets/logo/logo_diana_blanco.png" media="(prefers-color-scheme: dark)">
                <img src="../assets/logo/logo_diana.png" alt="Diana Montes" width="70" height="24" class="pie-logo" loading="lazy">
            </picture>
            <p>© <?= date('Y') ?> Campaña Diana Montes · Garzón, Huila</p>
            <button type="button" class="reiniciar" id="reiniciar" hidden>Reiniciar misiones</button>
        </footer>
    </main>

    <div class="aviso" id="aviso" role="status" aria-live="polite"></div>
</body>
</html>
