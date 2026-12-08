@props(['reg', 'target'])
{{-- Gráfica de pesajes (puntos), recta de la GDP (línea) y proyección hasta el peso objetivo (línea punteada) --}}
@php
    $pts = $reg['points'];
    $W = 1100; $H = 260; $L = 46; $R = 12; $T = 14; $B = 30;
    $lastDay = max(array_column($pts, 0)) ?: 1;
    $gdp = $reg['gdp']; $b = $reg['intercept'];
    $targetDay = ($gdp && $gdp > 0 && $b !== null) ? ($target - $b) / $gdp : null;
    $maxDay = $targetDay && $targetDay > $lastDay ? min($targetDay, $lastDay * 4) : $lastDay * 1.2;
    $ws = array_column($pts, 1);
    $minW = floor((min($ws) - 10) / 20) * 20;
    $maxW = ceil((max(max($ws), $target) + 10) / 20) * 20;
    $x = fn ($d) => round($L + ($W - $L - $R) * $d / $maxDay, 1);
    $y = fn ($w) => round($T + ($H - $T - $B) * ($maxW - $w) / max(1, $maxW - $minW), 1);
    $step = max(20, ceil(($maxW - $minW) / 5 / 20) * 20);
@endphp
<svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" font-family="Arial" font-size="11" role="img" aria-label="Gráfica de pesajes">
    @for ($w = $minW; $w <= $maxW; $w += $step)
        <line x1="{{ $L }}" y1="{{ $y($w) }}" x2="{{ $W - $R }}" y2="{{ $y($w) }}" stroke="#e8ece6"/>
        <text x="{{ $L - 6 }}" y="{{ $y($w) + 4 }}" text-anchor="end" fill="#7b8a80">{{ $w }}</text>
    @endfor
    <line x1="{{ $L }}" y1="{{ $y($target) }}" x2="{{ $W - $R }}" y2="{{ $y($target) }}" stroke="#a16207" stroke-dasharray="5 4"/>
    <text x="{{ $W - $R - 4 }}" y="{{ $y($target) - 5 }}" text-anchor="end" fill="#a16207">Objetivo {{ number_format($target, 0) }} kg</text>
    @if ($gdp !== null && $b !== null)
        <line x1="{{ $x(0) }}" y1="{{ $y($b) }}" x2="{{ $x($lastDay) }}" y2="{{ $y($b + $gdp * $lastDay) }}" stroke="#15803d" stroke-width="2.5"/>
        <line x1="{{ $x($lastDay) }}" y1="{{ $y($b + $gdp * $lastDay) }}" x2="{{ $x($maxDay) }}" y2="{{ $y($b + $gdp * $maxDay) }}" stroke="#15803d" stroke-width="2" stroke-dasharray="6 5"/>
    @endif
    @foreach ($pts as [$d, $w, $inWindow])
        <circle cx="{{ $x($d) }}" cy="{{ $y($w) }}" r="5" fill="#fff" stroke="{{ $inWindow ? '#14532d' : '#9aa89f' }}" stroke-width="2.5"/>
    @endforeach
    <text x="{{ ($W + $L) / 2 }}" y="{{ $H - 6 }}" text-anchor="middle" fill="#7b8a80">Días desde el ingreso (0 a {{ round($maxDay) }})</text>
</svg>
<div class="hint">Puntos: pesajes · Línea verde: recta de la regresión (su pendiente es la GDP) · Punteada: proyección hasta el peso objetivo.</div>
