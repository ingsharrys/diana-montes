// Canales oficiales de Diana Montes: efectos opcionales y compartir.
(() => {
    'use strict';

    const compartir = document.getElementById('share-page');
    const estado = document.getElementById('share-status');

    // Brillo sutil que sigue el puntero, solo en equipos con mouse.
    const punteroPreciso = window.matchMedia &&
        window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const movimientoReducido = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (punteroPreciso && !movimientoReducido) {
        document.querySelectorAll('.link-card').forEach((tarjeta) => {
            tarjeta.addEventListener('pointermove', (evento) => {
                const area = tarjeta.getBoundingClientRect();
                tarjeta.style.setProperty('--pointer-x', `${evento.clientX - area.left}px`);
                tarjeta.style.setProperty('--pointer-y', `${evento.clientY - area.top}px`);
            });
            tarjeta.addEventListener('pointerleave', () => {
                tarjeta.style.setProperty('--pointer-x', '50%');
                tarjeta.style.setProperty('--pointer-y', '50%');
            });
        });
    }

    if (!compartir || !estado) return;

    compartir.addEventListener('click', async () => {
        const enlace = window.location.href;
        estado.textContent = '';

        if (navigator.share) {
            try {
                await navigator.share({
                    title: 'Canales oficiales de Diana Montes',
                    text: 'Encuentra aquí el sitio web, Facebook e Instagram de Diana Montes.',
                    url: enlace
                });
                return;
            } catch (error) {
                if (error.name === 'AbortError') return;
                // Si falló la función nativa, intentar copiar el enlace.
            }
        }

        try {
            if (!navigator.clipboard || !window.isSecureContext) {
                throw new Error('Portapapeles no disponible');
            }
            await navigator.clipboard.writeText(enlace);
            estado.textContent = '¡Enlace copiado! Ya puedes compartirlo.';
        } catch (_) {
            // Funciona también cuando la página se abre sin HTTPS.
            const auxiliar = document.createElement('textarea');
            auxiliar.value = enlace;
            auxiliar.setAttribute('readonly', '');
            auxiliar.style.position = 'fixed';
            auxiliar.style.opacity = '0';
            auxiliar.style.pointerEvents = 'none';
            document.body.appendChild(auxiliar);
            auxiliar.select();
            const copiado = document.execCommand('copy');
            auxiliar.remove();
            estado.textContent = copiado
                ? '¡Enlace copiado! Ya puedes compartirlo.'
                : 'No se pudo copiar. Copia la dirección desde tu navegador.';
        }
    });
})();
