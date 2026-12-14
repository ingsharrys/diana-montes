
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#FCF9F8">

    <meta name="description" content="Conoce los canales oficiales de Diana Montes. Visita su sitio web, Facebook e Instagram.">

    <title>Diana Montes - Canales Oficiales</title>

    <!-- Tipografía Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" href="../assets/logo/icono-diana.png" type="image/x-icon">
    <link rel="icon" href="../assets/logo/icono-diana.png" type="image/svg+xml">
    <link rel="apple-touch-icon" href="../assets/logo/icono-diana.png">

    <!-- CSS -->
    <link rel="stylesheet" href="./estilos.css?cache=<?php echo rand(10,100); ?>">

    <!-- JavaScript -->
    <script src="./enlaces.js?cache=<?php echo rand(10,100); ?>" defer></script>
</head>

<body>

<main class="page">

    <section class="linkhub"
             aria-labelledby="linkhub-title">

        <!-- IDENTIDAD -->
        <header class="linkhub-header">

            <div class="brand">
                <div class="brand-symbol" aria-hidden="true">
                    <img src="../assets/logo/logo_diana.png" alt="Diana Montes" width="100%" height="auto">
                </div>
            </div>
            <span class="eyebrow">CANALES OFICIALES</span>
            <h1 id="linkhub-title">Conecta con <span>Diana Montes.</span></h1>
            <p class="linkhub-description">Estos son nuestros canales oficiales para consultar información sobre Diana Montes, conocer actividades y comunicarte con el equipo.</p>

        </header>

        <!-- TARJETAS DE ENLACES -->
        <nav class="links-list"
             aria-label="Canales oficiales de Diana Montes">

            <!-- SITIO WEB -->
            <a class="link-card"
               href="https://dianamontes.com/"
               target="_blank"
               rel="noopener noreferrer">

                <span class="link-card-icon">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <circle cx="12" cy="12" r="9"/>
                        <path d="M3 12h18"/>
                        <path d="M12 3c3 3 3 15 0 18"/>
                        <path d="M12 3c-3 3-3 15 0 18"/>
                    </svg>

                </span>

                <span class="link-card-content">
                    <strong>Sitio web oficial</strong>
                    <small>dianamontes.com</small>
                </span>

                <span class="link-card-arrow"
                      aria-hidden="true">
                    ↗
                </span>

                <span class="sr-only">
                    Se abre en una pestaña nueva
                </span>

            </a>


            <!-- FACEBOOK -->
            <a class="link-card"
               href="https://www.facebook.com/DianaLMontes"
               target="_blank"
               rel="noopener noreferrer">

                <span class="link-card-icon">

                    <svg viewBox="0 0 24 24"
                         fill="currentColor"
                         aria-hidden="true">

                        <path d="M14 21v-8h3l.5-4H14V7c0-1.2.4-2 2-2h2V1.4A24 24 0 0 0 15.4 1C12.6 1 11 2.8 11 6v3H8v4h3v8h3z"/>
                    </svg>

                </span>

                <span class="link-card-content">
                    <strong>Facebook</strong>
                    <small>Publicaciones y novedades</small>
                </span>

                <span class="link-card-arrow"
                      aria-hidden="true">
                    ↗
                </span>

                <span class="sr-only">
                    Se abre en una pestaña nueva
                </span>

            </a>


            <!-- INSTAGRAM -->
            <a class="link-card"
               href="https://www.instagram.com/dianamontescabrera"
               target="_blank"
               rel="noopener noreferrer">

                <span class="link-card-icon">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <rect x="3" y="3"
                              width="18" height="18" rx="5"/>

                        <circle cx="12" cy="12" r="4"/>

                        <circle cx="17.5" cy="6.5"
                                r="1" fill="currentColor"
                                stroke="none"/>
                    </svg>

                </span>

                <span class="link-card-content">
                    <strong>Instagram</strong>
                    <small>Fotos, videos e historias</small>
                </span>

                <span class="link-card-arrow"
                      aria-hidden="true">
                    ↗
                </span>

                <span class="sr-only">
                    Se abre en una pestaña nueva
                </span>

            </a>

        </nav>

        <!-- COMPARTIR -->
        <div class="share-area">
            <button type="button" class="share-button" id="share-page">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="18" cy="5" r="3"/>
                    <circle cx="6" cy="12" r="3"/>
                    <circle cx="18" cy="19" r="3"/>
                    <path d="M8.7 10.7l6.6-4.1M8.7 13.3l6.6 4.1"/>
                </svg>Compartir esta página
            </button>
            <p id="share-status" class="share-status" role="status" aria-live="polite"></p>
        </div>

        <!-- PIE -->
        <footer class="linkhub-footer">
            <div class="footer-line"></div>
            <p>© <?= date('Y') ?> Campaña Diana Montes · Garzón, Huila</p>
        </footer>

    </section>

</main>

</body>
</html>
