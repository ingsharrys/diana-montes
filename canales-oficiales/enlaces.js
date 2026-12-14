// Canales oficiales de Diana Montes: luz que sigue el puntero y botón para compartir.
(() => {
    'use strict';

    const movimientoReducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const conMouse = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    // Luz muy tenue en la tarjeta, donde está el puntero (solo con mouse y si se permite movimiento)
    if (conMouse && !movimientoReducido) {
        document.querySelectorAll('.enlace').forEach((tarjeta) => {
            tarjeta.addEventListener('pointermove', (e) => {
                const r = tarjeta.getBoundingClientRect();
                tarjeta.style.setProperty('--x', `${e.clientX - r.left}px`);
                tarjeta.style.setProperty('--y', `${e.clientY - r.top}px`);
            });
        });
    }

    const boton = document.getElementById('compartir');
    const estado = document.getElementById('compartir-estado');
    if (!boton || !estado) return;
    let reloj = null;

    // El botón cambia a "Enlace copiado" (con un chulo que se dibuja) y vuelve solo
    const confirmar = () => {
        boton.classList.remove('copiado');
        void boton.offsetWidth;   // reinicia la animación si se pulsa de nuevo
        boton.classList.add('copiado');
        estado.classList.add('sr-only');   // el botón ya lo muestra: el aviso queda solo para lectores de pantalla
        estado.textContent = 'Enlace copiado. Ya puedes compartirlo.';
        clearTimeout(reloj);
        reloj = setTimeout(() => { boton.classList.remove('copiado'); estado.textContent = ''; }, 2600);
    };

    const copiar = async (texto) => {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(texto);
            return true;
        }
        // Sin HTTPS: el método de siempre
        const area = document.createElement('textarea');
        area.value = texto;
        area.setAttribute('readonly', '');
        area.style.cssText = 'position:fixed;opacity:0;pointer-events:none';
        document.body.appendChild(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        return ok;
    };

    boton.addEventListener('click', async () => {
        const enlace = window.location.href.split('#')[0];
        estado.textContent = '';

        // En el celular, el menú para compartir del teléfono
        if (navigator.share) {
            try {
                await navigator.share({
                    title: 'Diana Montes · Canales oficiales',
                    text: 'Sitio web, Facebook e Instagram de Diana Montes.',
                    url: enlace,
                });
                return;
            } catch (error) {
                if (error.name === 'AbortError') return;   // la persona lo cerró
            }
        }

        try {
            if (await copiar(enlace)) { confirmar(); return; }
        } catch (_) { /* sigue abajo */ }
        estado.classList.remove('sr-only');
        estado.textContent = 'No se pudo copiar. Copia la dirección desde la barra del navegador.';
    });
})();
