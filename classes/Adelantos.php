<?php

namespace Classes;

/**
 * Qué se puede adelantar en el programa, calculado sin IA. Una actividad solo se adelanta si ya tiene predecesoras que digan qué debe terminar antes,
 * si sus materiales llegan a tiempo y si no tiene restricciones ni submittals pendientes. Lo dudoso (traslapes y actividades sin predecesora)
 * no se aplica: se muestra como sugerencia con los días que ganaría.
 */
class Adelantos
{
    private array $acts;
    private array $rels;
    private array $preds = [];
    private array $fin = [];
    private array $visita = [];
    /** @var array<int, array{inicio: string, dias: int, motivo: string}> */
    public array $adelantar = [];
    /** @var array<int, string> actividades que podrían adelantarse pero algo las detiene */
    public array $detenidas = [];
    /** @var list<array> relaciones cuyo adelanto es tan grande que no frenan nada */
    public array $sinEfecto = [];

    public function __construct(array $ctx, array $rels, private Calendario $cal, private RutaCritica $motor)
    {
        $this->acts = $ctx['actividades'];
        $this->rels = $rels;
        $hoy = $motor->sig($ctx['hoy']);
        foreach ($rels as $r) {
            if (!isset($this->acts[$r['pred']], $this->acts[$r['suc']])) continue;
            // Un adelanto mayor que la propia predecesora no es un traslape: la relación quedó sin efecto y se toma como normal
            $dur = max(1, $this->acts[$r['pred']]['dur']);
            if ((int)$r['retraso'] < 0 && abs((int)$r['retraso']) > $dur) { $this->sinEfecto[] = $r; $r['retraso'] = 0; }
            $this->preds[$r['suc']][] = $r;
        }
        foreach (array_keys($this->acts) as $id) $this->finDe($id, $hoy);
    }

    /** Fin esperado de una actividad; de paso calcula si se puede adelantar */
    private function finDe(int $id, string $hoy): string
    {
        if (isset($this->fin[$id])) return $this->fin[$id];
        $a = $this->acts[$id];
        if (isset($this->visita[$id])) return $a['fin'];   // ciclo: se queda con su fecha
        $this->visita[$id] = true;
        if ($a['progreso'] >= 100) return $this->fin[$id] = $a['fin'];
        if ($a['progreso'] > 0) {   // en proceso: lo que falta, desde hoy, si ya se pasó
            $resta = max(1, (int)ceil($a['dur'] * (100 - $a['progreso']) / 100));
            return $this->fin[$id] = max($a['fin'], $a['fin'] < $hoy ? $this->cal->calcularFechaFin($hoy, $resta) : $a['fin']);
        }
        // Mismo cálculo que el motor: el fin sale de la duración y el calendario, aunque el guardado difiera un día
        $fin = $a['fija'] ? $a['fin'] : ($a['hito'] ? $a['inicio'] : $this->cal->calcularFechaFin($a['inicio'], max(1, $a['dur'])));
        $pred = $this->preds[$id] ?? [];
        if ($a['fija'] || !$pred) {
            if ($a['inicio'] < $hoy && !$a['fija']) $fin = $a['hito'] ? $hoy : $this->cal->calcularFechaFin($hoy, max(1, $a['dur']));
            foreach ($pred as $r) $this->finDe($r['pred'], $hoy);
            return $this->fin[$id] = $fin;
        }
        $antes = $hoy;
        $ultima = null;
        foreach ($pred as $r) {
            $finP = $this->finDe($r['pred'], $hoy);
            $iniP = $this->adelantar[$r['pred']]['inicio'] ?? max($this->acts[$r['pred']]['inicio'], $this->acts[$r['pred']]['progreso'] > 0 ? '' : $hoy);
            $ex = match ($r['tipo']) {
                'SS' => $this->motor->mas($iniP, (int)$r['retraso']),
                'FF', 'SF' => $a['inicio'],   // casos raros: no se adelantan
                default => $this->motor->mas($finP, ($this->acts[$r['pred']]['hito'] ? 0 : 1) + (int)$r['retraso']),
            };
            if ($ex >= $antes) { $antes = $ex; $ultima = $r['pred']; }
        }
        $gana = $antes < $a['inicio'] ? $this->motor->difHab($antes, $a['inicio']) : 0;
        if ($gana >= 2 && ($freno = $this->freno($a, $antes))) { $this->detenidas[$id] = $freno; $gana = 0; }
        if ($gana >= 2) {
            $m = $ultima === null ? 'sus predecesoras ya terminaron' : "su predecesora {$this->acts[$ultima]['codigo']} " . ($this->tipoDe($id, $ultima) === 'SS' ? 'ya habrá empezado' : 'termina el ' . date('d/m/Y', strtotime($this->fin[$ultima])));
            $this->adelantar[$id] = ['inicio' => $antes, 'dias' => $gana, 'motivo' => 'Puede empezar el ' . date('d/m/Y', strtotime($antes)) . ", $gana día(s) hábil(es) antes de lo programado: $m."];
            return $this->fin[$id] = $a['hito'] ? $antes : $this->cal->calcularFechaFin($antes, max(1, $a['dur']));
        }
        $ini = max($a['inicio'], $antes);
        return $this->fin[$id] = $a['hito'] ? $ini : $this->cal->calcularFechaFin($ini, max(1, $a['dur']));
    }

    private function tipoDe(int $suc, int $pred): string
    {
        foreach ($this->preds[$suc] ?? [] as $r) if ($r['pred'] === $pred) return $r['tipo'];
        return 'FS';
    }

    /** Qué impide adelantar la actividad a esa fecha, o '' */
    private function freno(array $a, string $inicio): string
    {
        foreach ($a['restricciones'] as $r) return "tiene una restricción activa ({$r['tipo']}: {$r['descripcion']})";
        if ($a['sin_material']) return '';
        foreach ($a['materiales'] as $m) {
            if ($m['entrega_real']) continue;
            $llega = $m['disponible'] ?: $m['entrega_prog'];
            if (!$llega) return "«{$m['nombre']}» no tiene fecha de entrega";
            if (in_array($m['submittal'], ['enviado', 'rechazado'], true)) return "el submittal de «{$m['nombre']}» no está aprobado";
            if ($llega > $inicio) return "«{$m['nombre']}» llega hasta el " . date('d/m/Y', strtotime($llega));
        }
        return '';
    }

    /** Actividades de obra que no dicen qué debe terminar antes, de la más próxima a la más lejana, con las candidatas a serlo */
    public function sinPredecesora(int $max = 4): array
    {
        $out = [];
        foreach ($this->acts as $id => $a) {
            if ($a['progreso'] > 0 || $a['hito'] || $a['fija'] || !empty($this->preds[$id]) || Programador::clasificar($a) !== 'operativa') continue;
            $cand = array_filter($this->acts, fn($x) => !$x['hito'] && $x['progreso'] < 100 && $x['id'] !== $id && $x['fin'] < $a['inicio'] && VerificaIA::mismoLugar($x['nombre'], $a['nombre']));
            usort($cand, fn($x, $y) => [$x['partida'] !== $a['partida'], $y['fin']] <=> [$y['partida'] !== $a['partida'], $x['fin']]);
            if ($cand) $out[] = ['id' => $id, 'candidatas' => array_column(array_slice($cand, 0, 5), 'id')];
        }
        usort($out, fn($x, $y) => $this->acts[$x['id']]['inicio'] <=> $this->acts[$y['id']]['inicio']);
        return array_slice($out, 0, $max);
    }

    /**
     * Traslapes que sí acortan la obra: empezar una actividad a la mitad de la anterior, uno por uno y respetando sus demás predecesoras,
     * y ver cuántos días hábiles gana la fecha final.
     */
    public function traslapes(array $ctx, int $max = 3): array
    {
        $out = [];
        $fin = $this->finObra();
        foreach ($this->rels as $i => $r) {
            $p = $this->acts[$r['pred']] ?? null;
            $s = $this->acts[$r['suc']] ?? null;
            if (!$p || !$s || $r['tipo'] !== 'FS' || $p['hito'] || $s['hito'] || $s['fija'] || $s['progreso'] > 0 || $p['progreso'] > 0 || $p['dur'] < 6 || $s['dur'] < 4) continue;
            $rels = $this->rels;
            $rels[$i] = ['tipo' => 'SS', 'retraso' => (int)ceil($p['dur'] / 2)] + $r;
            $con = (new self($ctx, $rels, $this->cal, $this->motor))->finObra();
            $gana = $con < $fin ? $this->motor->difHab($con, $fin) : 0;
            if ($gana >= 2) $out[] = ['pred' => $r['pred'], 'suc' => $r['suc'], 'gana' => $gana];
        }
        usort($out, fn($x, $y) => $y['gana'] <=> $x['gana']);
        return array_slice($out, 0, $max);
    }

    public function finObra(): string
    {
        return $this->fin ? max($this->fin) : '';
    }
}
