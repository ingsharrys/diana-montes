// Canales oficiales de Diana Montes: misiones con XP, niveles e insignia.
// El progreso queda solo en este navegador (localStorage); si no se puede guardar, igual funciona.
(() => {
    'use strict';

    const CLAVE = 'dm-canales-misiones';
    const MISIONES = ['web', 'facebook', 'instagram', 'compartir'];
    const XP = 25;
    const NIVELES = ['Visitante', 'Explorador', 'Seguidor', 'Conectado', 'Embajador'];
    const reducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const ESTRELLA = '<svg viewBox="0 0 16 16" aria-hidden="true"><path fill="currentColor" d="M8 1.2l1.9 4.1 4.5.5-3.4 3 1 4.4L8 11l-4 2.2 1-4.4-3.4-3 4.5-.5z"/></svg>';

    const $ = (s) => document.querySelector(s);
    const tarjetas = {};
    document.querySelectorAll('[data-mision]').forEach((el) => { tarjetas[el.dataset.mision] = el; });
    const anillo = $('#anillo'), nivelChip = $('#nivel'), nivelTexto = $('#nivel span'), xpEl = $('#xp'), cuenta = $('#cuenta');
    const barra = $('#barra'), relleno = $('#relleno'), premio = $('#premio'), aviso = $('#aviso'), reiniciar = $('#reiniciar');
    if (!anillo || !relleno || !premio) return;

    const leer = () => {
        try {
            const v = JSON.parse(localStorage.getItem(CLAVE) || '[]');
            return new Set(Array.isArray(v) ? v.filter((m) => MISIONES.includes(m)) : []);
        } catch (_) { return new Set(); }
    };
    const guardar = () => { try { localStorage.setItem(CLAVE, JSON.stringify([...hechas])); } catch (_) { /* modo privado: sigue sin guardar */ } };
    let hechas = leer();

    /* ---------- Pintar ---------- */
    let xpMostrado = 0;
    function contarXp(hasta) {
        const desde = xpMostrado;
        xpMostrado = hasta;
        if (reducido || desde === hasta) { xpEl.textContent = hasta; return; }
        const t0 = performance.now(), dur = 850;
        const paso = (t) => {
            const k = Math.min(1, (t - t0) / dur);
            xpEl.textContent = Math.round(desde + (hasta - desde) * (1 - Math.pow(1 - k, 3)));
            if (k < 1) requestAnimationFrame(paso);
        };
        requestAnimationFrame(paso);
    }

    function pintarTarjetas() {
        const siguiente = MISIONES.find((m) => !hechas.has(m));
        MISIONES.forEach((m) => {
            if (!tarjetas[m]) return;
            tarjetas[m].classList.toggle('hecha', hechas.has(m));
            tarjetas[m].classList.toggle('siguiente', m === siguiente);
        });
        premio.classList.toggle('abierto', hechas.size === MISIONES.length);
        reiniciar.hidden = hechas.size === 0;
    }

    function pintarProgreso(n) {
        const avance = n / MISIONES.length;
        anillo.style.setProperty('--p', avance);
        relleno.style.setProperty('--avance', avance);
        barra.setAttribute('aria-valuenow', String(n));
        barra.setAttribute('aria-valuetext', `${n} de ${MISIONES.length} misiones`);
        cuenta.textContent = `${n} de ${MISIONES.length} misiones`;
        nivelTexto.textContent = `Nivel ${n + 1} · ${NIVELES[n]}`;
        contarXp(n * XP);
    }

    /* ---------- Celebrar ---------- */
    let relojAviso = null;
    function avisar(html) {
        aviso.innerHTML = html;   // solo textos fijos de esta página
        aviso.classList.add('ver');
        clearTimeout(relojAviso);
        relojAviso = setTimeout(() => aviso.classList.remove('ver'), 2800);
    }

    function reiniciarAnimacion(el, clase, ms) {
        el.classList.remove(clase);
        void el.offsetWidth;
        el.classList.add(clase);
        setTimeout(() => el.classList.remove(clase), ms);
    }

    function volarXp(tarjeta) {
        if (reducido) return;
        const r = tarjeta.querySelector('.mision-premio').getBoundingClientRect();
        const v = document.createElement('span');
        v.className = 'xp-vuela';
        v.textContent = `+${XP} XP`;
        v.style.left = `${r.left + r.width / 2}px`;
        v.style.top = `${r.top - 8}px`;
        document.body.appendChild(v);
        setTimeout(() => v.remove(), 1200);
    }

    function confeti() {
        if (reducido) return;
        const lienzo = document.createElement('canvas');
        lienzo.className = 'confeti';
        document.body.appendChild(lienzo);
        const ctx = lienzo.getContext('2d');
        const dpr = Math.min(2, window.devicePixelRatio || 1);
        const W = (lienzo.width = innerWidth * dpr), H = (lienzo.height = innerHeight * dpr);
        lienzo.style.width = `${innerWidth}px`;
        lienzo.style.height = `${innerHeight}px`;
        const colores = ['#B42D69', '#E5609A', '#8B3FD9', '#FFC93D', '#1563E0', '#0FA37A', '#F9A23B'];
        const piezas = Array.from({ length: 150 }, () => ({
            x: W / 2 + (Math.random() - 0.5) * W * 0.25,
            y: H * 0.45,
            vx: (Math.random() - 0.5) * 16 * dpr,
            vy: (-Math.random() * 15 - 7) * dpr,
            r: (Math.random() * 6 + 5) * dpr,
            giro: Math.random() * Math.PI,
            vg: (Math.random() - 0.5) * 0.35,
            color: colores[(Math.random() * colores.length) | 0],
            tira: Math.random() < 0.6,
        }));
        const t0 = performance.now();
        let antes = t0;
        const cuadro = (t) => {
            const dt = Math.min(2.5, (t - antes) / 16.7);
            antes = t;
            const vida = (t - t0) / 2600;   // ~2,6 s
            ctx.clearRect(0, 0, W, H);
            ctx.globalAlpha = Math.max(0, 1 - Math.max(0, vida - 0.55) / 0.45);
            for (const p of piezas) {
                p.vx *= 0.985;
                p.vy += 0.38 * dpr * dt;
                p.x += p.vx * dt;
                p.y += p.vy * dt;
                p.giro += p.vg * dt;
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.giro);
                ctx.fillStyle = p.color;
                if (p.tira) ctx.fillRect(-p.r / 2, -p.r / 5, p.r, p.r / 2.5);
                else { ctx.beginPath(); ctx.arc(0, 0, p.r / 3, 0, Math.PI * 2); ctx.fill(); }
                ctx.restore();
            }
            if (vida < 1) requestAnimationFrame(cuadro); else lienzo.remove();
        };
        requestAnimationFrame(cuadro);
    }

    function celebrar(m) {
        const n = hechas.size;
        pintarTarjetas();
        pintarProgreso(n);
        const t = tarjetas[m];
        if (t) { reiniciarAnimacion(t, 'recien', 1200); volarXp(t); }
        reiniciarAnimacion(nivelChip, 'sube', 700);
        if (n === MISIONES.length) {
            setTimeout(() => {
                reiniciarAnimacion(premio, 'recien', 900);
                confeti();
                avisar(`${ESTRELLA}<span>¡Insignia desbloqueada!</span>`);
                premio.scrollIntoView({ behavior: reducido ? 'auto' : 'smooth', block: 'center' });
            }, 450);
        } else {
            avisar(`${ESTRELLA}<span>+${XP} XP · ¡Nivel ${n + 1}: ${NIVELES[n]}!</span>`);
        }
    }

    /* ---------- Completar misiones ---------- */
    const pendientes = [];
    function completar(m) {
        if (hechas.has(m)) return false;
        hechas.add(m);
        guardar();
        // Si la persona se fue a la otra pestaña o a la app, la celebración espera a que vuelva
        setTimeout(() => { if (document.hidden) pendientes.push(m); else celebrar(m); }, 250);
        return true;
    }
    document.addEventListener('visibilitychange', () => {
        if (document.hidden || !pendientes.length) return;
        pendientes.splice(0).forEach((m, i) => setTimeout(() => celebrar(m), 400 + i * 900));
    });

    ['web', 'facebook', 'instagram'].forEach((m) => {
        const a = tarjetas[m];
        if (!a) return;
        a.addEventListener('click', () => completar(m));
        a.addEventListener('auxclick', (e) => { if (e.button === 1) completar(m); });   // clic con la rueda
    });

    // Compartir: el menú del teléfono o, en el computador, copiar el enlace
    const copiar = async (texto) => {
        if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(texto); return true; }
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
    const compartir = tarjetas.compartir, detalle = $('#compartir-detalle');
    if (compartir) compartir.addEventListener('click', async () => {
        const url = window.location.href.split('#')[0];
        if (navigator.share) {
            try {
                await navigator.share({ title: 'Diana Montes · Canales oficiales', text: 'Conecta con Diana Montes: sitio web, Facebook e Instagram.', url });
                completar('compartir');
                return;
            } catch (e) {
                if (e.name === 'AbortError') return;   // cerró el menú sin compartir
            }
        }
        try {
            if (!(await copiar(url))) throw new Error('sin copiar');
            if (detalle) detalle.textContent = 'Enlace copiado ✓ Pégalo en un chat';
            if (!completar('compartir')) avisar(`${ESTRELLA}<span>Enlace copiado</span>`);
        } catch (_) {
            avisar('<span>No se pudo copiar: copia la dirección desde el navegador.</span>');
        }
    });

    reiniciar.addEventListener('click', () => {
        hechas = new Set();
        guardar();
        pintarTarjetas();
        pintarProgreso(0);
        if (detalle) detalle.textContent = 'Invita a alguien a conocer a Diana';
        avisar('<span>Misiones reiniciadas: ¡a jugar de nuevo!</span>');
        window.scrollTo({ top: 0, behavior: reducido ? 'auto' : 'smooth' });
    });

    /* ---------- Al abrir: tarjetas como iban; la barra, el anillo y los XP se llenan ---------- */
    pintarTarjetas();
    pintarProgreso(0);
    if (hechas.size) setTimeout(() => pintarProgreso(hechas.size), reducido ? 0 : 700);
})();
