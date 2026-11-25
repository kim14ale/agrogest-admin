@props(['label', 'kind' => 'class'])
{{-- Etiqueta de color para la clasificación del IEE o la recomendación del Core --}}
@php
    $colors = [
        'Eficiente' => 'success', 'Normal' => 'warning', 'Bajo rendimiento' => 'danger',
        'Continuar engorde' => 'primary', 'Listo para venta' => 'success', 'Vender ahora' => 'danger',
        'Bloqueado por retiro' => 'secondary', 'No disponible' => 'light',
    ];
    $c = $colors[$label] ?? 'light';
@endphp
<span class="badge rounded-pill text-bg-{{ $c }} {{ $c === 'light' ? 'border' : '' }}">{{ $label }}</span>
