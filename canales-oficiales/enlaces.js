
document.addEventListener("DOMContentLoaded", function () {

    const shareButton = document.getElementById("share-page");
    const shareStatus = document.getElementById("share-status");

    if (!shareButton || !shareStatus) return;

    shareButton.addEventListener("click", async function () {

        const url = window.location.href;

        const datos = {
            title: "Diana Montes",
            text: "Conoce los canales oficiales de Diana Montes.",
            url: url
        };

        // Compartir desde celular
        if (navigator.share) {
            try {
                await navigator.share(datos);
                return;
            } catch (error) {

                // Si la persona cancela, no mostrar error
                if (error.name === "AbortError") {
                    return;
                }
            }
        }

        // Copiar enlace
        try {

            if (navigator.clipboard && window.isSecureContext) {

                await navigator.clipboard.writeText(url);

            } else {

                const campo = document.createElement("textarea");

                campo.value = url;
                campo.style.position = "fixed";
                campo.style.left = "-9999px";

                document.body.appendChild(campo);

                campo.select();

                const copiado = document.execCommand("copy");

                campo.remove();

                if (!copiado) {
                    throw new Error("No se pudo copiar");
                }
            }

            shareStatus.textContent =
                "¡Enlace copiado! Ya puedes compartirlo.";

        } catch (error) {

            shareStatus.textContent =
                "No se pudo copiar. Utiliza la dirección del navegador.";

        }

    });

});
