<?php
/** Piezas que comparten Mis bases, una base por dentro y Contactos: la barra con sus números y qué pasó con cada archivo. */
$nContactos = fn(int $n) => num($n) . ($n === 1 ? ' contacto' : ' contactos');

/** Barra con los números de una base (funcionan, por comprobar, con error). Las cifras van escritas debajo, con su ícono. */
$barraNumeros = function (array $b): string {
    $partes = array_filter([
        ['funciona', $b['funciona'], $b['funciona'] === 1 ? 'funciona' : 'funcionan', '✓'],
        ['comprobar', $b['comprobar'], 'por comprobar', '?'],
        ['error', $b['con_error'], 'con error', '✕'],
    ], fn($p) => $p[1] > 0);
    if (!$partes) return '';
    $barra = $cifras = '';
    foreach ($partes as [$k, $n, $texto, $ico]) {
        $barra .= '<i class="nb-' . $k . '" style="flex-grow:' . $n . '" data-tip="' . num($n) . ' ' . $texto . ' (' . porc($n * 100 / $b['total']) . ')"></i>';
        $cifras .= '<li><span class="nb-ico nb-' . $k . '" aria-hidden="true">' . $ico . '</span><b>' . num($n) . '</b> ' . $texto . '</li>';
    }
    return '<div class="base-barra" aria-hidden="true">' . $barra . '</div><ul class="base-cifras">' . $cifras . '</ul>';
};

/** Qué pasó con las filas de un archivo: "1.816 contactos nuevos de 1.996 filas · 64 repetidos en el archivo…". */
$textoCarga = function (array $r) use ($nContactos): string {
    $n = fn(string $k) => (int)($r[$k] ?? 0);
    $partes = [$n('nuevos') === 1 ? '1 contacto nuevo de ' . num($n('filas')) . ' filas' : num($n('nuevos')) . ' contactos nuevos de ' . num($n('filas')) . ' filas'];
    foreach (['repetidos' => ['repetido en el archivo', 'repetidos en el archivo'], 'ya_existian' => ['ya estaba en tus bases', 'ya estaban en tus bases'], 'depurados' => ['ya lo habías depurado', 'ya los habías depurado'],
              'en_la_red' => ['ya es parte de la red', 'ya son parte de la red'], 'sin_celular' => ['con el celular mal escrito', 'con el celular mal escrito'], 'sin_nombre' => ['sin nombre', 'sin nombre']] as $k => [$uno, $varios]) {
        if ($n($k)) $partes[] = num($n($k)) . ' ' . ($n($k) === 1 ? $uno : $varios);
    }
    return implode(' · ', $partes);
};
