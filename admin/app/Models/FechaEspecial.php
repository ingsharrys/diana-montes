<?php
namespace Models;

use Core\Model;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/** Calendario editorial de conmemoraciones (no agenda de reuniones). */
class FechaEspecial extends Model
{
    public const ESTADOS = ['borrador' => 'Borrador', 'publicado' => 'Publicado'];
    public const AMBITOS = ['colombia' => 'Colombia', 'huila' => 'Huila', 'garzon' => 'Garzón'];
    public const CATEGORIAS = [
        'conmemoracion' => 'Conmemoración',
        'cultural' => 'Cultural',
        'religiosa' => 'Religiosa',
        'institucional' => 'Institucional',
        'festivo' => 'Festivo oficial',
        'otra' => 'Otra',
    ];
    public const PERIODICIDADES = ['anual' => 'Cada año (fecha fija)', 'puntual' => 'Fecha específica (año concreto)'];

    public function disponible(): bool
    {
        return esquema_tiene($this->db, 'fechas_especiales');
    }

    /** @return array{registros:array,total:int,pagina:int,paginas:int} */
    public function listar(string $busqueda = '', string $ambito = '', string $estado = '', int $pagina = 1, int $porPagina = 20): array
    {
        $porPagina = max(1, min(100, $porPagina));
        $condiciones = [];
        $p = [];
        if ($busqueda !== '') {
            $condiciones[] = '(f.titulo LIKE :q1 OR f.descripcion LIKE :q2)';
            $p['q1'] = '%' . $busqueda . '%';
            $p['q2'] = '%' . $busqueda . '%';
        }
        if (isset(self::AMBITOS[$ambito])) {
            $condiciones[] = 'f.ambito = :ambito';
            $p['ambito'] = $ambito;
        }
        if (isset(self::ESTADOS[$estado])) {
            $condiciones[] = 'f.estado = :estado';
            $p['estado'] = $estado;
        }
        $where = $condiciones ? ' WHERE ' . implode(' AND ', $condiciones) : '';
        $total = (int) ($this->consultarUno('SELECT COUNT(*) AS n FROM fechas_especiales f' . $where, $p)['n'] ?? 0);
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);
        $desde = ($pagina - 1) * $porPagina;
        $registros = $this->consultar(
            'SELECT f.* FROM fechas_especiales f' . $where .
            ' ORDER BY f.created_at DESC, f.id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) $desde,
            $p
        );
        return compact('registros', 'total', 'pagina', 'paginas');
    }

    public function conteo(): array
    {
        return $this->db->query('SELECT estado, COUNT(*) FROM fechas_especiales GROUP BY estado')
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function obtener(int $id): ?array
    {
        if ($id <= 0) return null;
        return $this->consultarUno('SELECT * FROM fechas_especiales WHERE id = :id', ['id' => $id]);
    }

    /**
     * Devuelve las fechas del mes como ['2026-12-25' => [evento, ...], ...].
     * Expande aniversarios anuales y tramos de eventos puntuales. Un evento
     * anual que comienza el 29 de febrero solo aparece en años bisiestos.
     */
    public function calendario(int $anio, int $mes, string $ambito = '', string $estado = '', string $busqueda = ''): array
    {
        if ($anio < 1900 || $anio > 2100 || $mes < 1 || $mes > 12) {
            throw new DomainException('Mes o año inválido.');
        }
        $tz = new DateTimeZone('America/Bogota');
        $inicioMes = new DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes), $tz);
        $siguienteMes = $inicioMes->modify('+1 month');
        $ultimoDia = $siguienteMes->modify('-1 day');

        $where = [
            "(periodicidad = 'anual' OR (periodicidad = 'puntual' AND fecha_inicio < :fin_mes AND COALESCE(fecha_fin, fecha_inicio) >= :inicio_mes))"
        ];
        $p = [
            'inicio_mes' => $inicioMes->format('Y-m-d'),
            'fin_mes' => $siguienteMes->format('Y-m-d')
        ];
        if (isset(self::AMBITOS[$ambito])) {
            $where[] = 'ambito = :ambito';
            $p['ambito'] = $ambito;
        }
        if (isset(self::ESTADOS[$estado])) {
            $where[] = 'estado = :estado';
            $p['estado'] = $estado;
        }
        if ($busqueda !== '') {
            $where[] = '(titulo LIKE :busca1 OR descripcion LIKE :busca2)';
            $p['busca1'] = '%' . $busqueda . '%';
            $p['busca2'] = '%' . $busqueda . '%';
        }
        $filas = $this->consultar(
            'SELECT id, titulo, ambito, categoria, periodicidad, mes, dia, duracion_dias, fecha_inicio, fecha_fin, estado, destacada '
            . 'FROM fechas_especiales WHERE ' . implode(' AND ', $where) . ' ORDER BY destacada DESC, titulo ASC',
            $p
        );
        $dias = [];
        foreach ($filas as $fila) {
            $ocurrencias = [];
            if ($fila['periodicidad'] === 'anual') {
                $mesAnual = (int) $fila['mes'];
                $diaAnual = (int) $fila['dia'];
                $duracion = (int) $fila['duracion_dias'];
                foreach ([$anio - 1, $anio] as $y) {
                    if (!checkdate($mesAnual, $diaAnual, $y)) continue;
                    $desde = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $mesAnual, $diaAnual), $tz);
                    $hasta = $desde->modify('+' . max(0, $duracion - 1) . ' days');
                    $ocurrencias[] = [$desde, $hasta];
                }
            } else {
                $desde = new DateTimeImmutable($fila['fecha_inicio'], $tz);
                $hasta = new DateTimeImmutable($fila['fecha_fin'] ?: $fila['fecha_inicio'], $tz);
                $ocurrencias[] = [$desde, $hasta];
            }
            foreach ($ocurrencias as [$desde, $hasta]) {
                if ($desde > $ultimoDia || $hasta < $inicioMes) continue;
                $primer = $desde < $inicioMes ? $inicioMes : $desde;
                $ultimo = $hasta > $ultimoDia ? $ultimoDia : $hasta;
                for ($d = $primer; $d <= $ultimo; $d = $d->modify('+1 day')) {
                    $clave = $d->format('Y-m-d');
                    $dias[$clave][] = [
                        'id' => (int) $fila['id'],
                        'titulo' => $fila['titulo'],
                        'estado' => $fila['estado'],
                        'ambito' => $fila['ambito'],
                        'categoria' => $fila['categoria'],
                        'destacada' => (bool) $fila['destacada'],
                        'es_inicio' => $d == $desde,
                    ];
                }
            }
        }
        ksort($dias);
        return $dias;
    }

    public function crear(array $datos): int
    {
        $d = $this->validar($datos);
        $this->ejecutar(
            "INSERT INTO fechas_especiales
                (titulo, descripcion, ambito, categoria, periodicidad, mes, dia, duracion_dias,
                 fecha_inicio, fecha_fin, fuente_url, destacada, estado)
             VALUES (:titulo, :descripcion, :ambito, :categoria, :periodicidad, :mes, :dia, :duracion_dias,
                     :fecha_inicio, :fecha_fin, :fuente_url, :destacada, 'borrador')",
            $d
        );
        return $this->ultimoId();
    }

    public function actualizar(int $id, array $datos): void
    {
        if (!$this->obtener($id)) throw new DomainException('La fecha especial no existe.');
        $d = $this->validar($datos);
        $d['id'] = $id;
        $this->ejecutar(
            'UPDATE fechas_especiales SET titulo = :titulo, descripcion = :descripcion,
                ambito = :ambito, categoria = :categoria, periodicidad = :periodicidad,
                mes = :mes, dia = :dia, duracion_dias = :duracion_dias,
                fecha_inicio = :fecha_inicio, fecha_fin = :fecha_fin,
                fuente_url = :fuente_url, destacada = :destacada WHERE id = :id',
            $d
        );
    }

    public function cambiarEstado(int $id, string $estado): void
    {
        if (!isset(self::ESTADOS[$estado])) throw new DomainException('Estado no válido.');
        if (!$this->obtener($id)) throw new DomainException('La fecha especial ya no existe.');
        $this->ejecutar('UPDATE fechas_especiales SET estado = :estado WHERE id = :id', [
            'estado' => $estado, 'id' => $id
        ]);
    }

    public function eliminar(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->ejecutar('DELETE FROM fechas_especiales WHERE id = :id', ['id' => $id]) > 0;
    }

    private function validar(array $d): array
    {
        $titulo = trim((string) ($d['titulo'] ?? ''));
        if (mb_strlen($titulo) < 3 || mb_strlen($titulo) > 180) {
            throw new DomainException('El título debe tener entre 3 y 180 caracteres.');
        }
        $descripcion = trim((string) ($d['descripcion'] ?? ''));
        if (mb_strlen($descripcion) > 4000) throw new DomainException('La descripción es demasiado extensa.');
        $ambito = (string) ($d['ambito'] ?? '');
        $categoria = (string) ($d['categoria'] ?? '');
        $periodicidad = (string) ($d['periodicidad'] ?? '');
        if (!isset(self::AMBITOS[$ambito])) throw new DomainException('Selecciona un ámbito válido.');
        if (!isset(self::CATEGORIAS[$categoria])) throw new DomainException('Selecciona una categoría válida.');
        if (!isset(self::PERIODICIDADES[$periodicidad])) throw new DomainException('Selecciona una periodicidad válida.');
        $fuente = trim((string) ($d['fuente_url'] ?? ''));
        if ($fuente !== '' &&
            (mb_strlen($fuente) > 700 || !filter_var($fuente, FILTER_VALIDATE_URL) ||
             strtolower((string) parse_url($fuente, PHP_URL_SCHEME)) !== 'https')) {
            throw new DomainException('La fuente debe ser una dirección HTTPS válida.');
        }
        $mes = $dia = $fechaInicio = $fechaFin = null;
        $duracion = 1;
        if ($periodicidad === 'anual') {
            $mes = (int) ($d['mes'] ?? 0);
            $dia = (int) ($d['dia'] ?? 0);
            $duracion = (int) ($d['duracion_dias'] ?? 1);
            // 2000 es bisiesto; permite crear 29 de febrero.
            if (!checkdate($mes, $dia, 2000)) throw new DomainException('Día y mes incorrectos.');
            if ($duracion < 1 || $duracion > 31) throw new DomainException('La duración anual debe ser de 1 a 31 días.');
        } else {
            $fechaInicio = trim((string) ($d['fecha_inicio'] ?? ''));
            $fechaFin = trim((string) ($d['fecha_fin'] ?? ''));
            if ($fechaFin === '') $fechaFin = $fechaInicio;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio) ||
                !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin) ||
                (int) substr($fechaInicio, 0, 4) < 1900 || (int) substr($fechaFin, 0, 4) > 2100) {
                throw new DomainException('Ingresa fechas entre 1900 y 2100.');
            }
            $tz = new DateTimeZone('America/Bogota');
            $inicioObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaInicio, $tz);
            $finObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaFin, $tz);
            if (!$inicioObj || $inicioObj->format('Y-m-d') !== $fechaInicio ||
                !$finObj || $finObj->format('Y-m-d') !== $fechaFin) {
                throw new DomainException('Ingresa fechas de inicio y fin válidas.');
            }
            if ($finObj < $inicioObj) throw new DomainException('La fecha final no puede ser anterior a la inicial.');
            if ((int) $inicioObj->diff($finObj)->days > 89) {
                throw new DomainException('Una celebración puntual no puede superar 90 días.');
            }
        }
        return [
            'titulo' => $titulo, 'descripcion' => $descripcion !== '' ? $descripcion : null,
            'ambito' => $ambito, 'categoria' => $categoria, 'periodicidad' => $periodicidad,
            'mes' => $mes, 'dia' => $dia, 'duracion_dias' => $duracion,
            'fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin,
            'fuente_url' => $fuente !== '' ? $fuente : null,
            'destacada' => !empty($d['destacada']) ? 1 : 0,
        ];
    }
}
