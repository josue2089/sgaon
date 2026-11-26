{{-- Encabezado de página: un solo h1, subtítulo opcional y acciones. #453 / #559
     title y subtitle aceptan texto (atributo) o HTML/Blade (<x-slot:title>, <x-slot:subtitle>).
     <x-slot:actions class="..."> agrega clases al contenedor de acciones. --}}
@props(['title' => null, 'subtitle' => null])
<div {{ $attributes->class(['module-head']) }}>
    <div>
        <h1 class="page-title">{{ $title }}</h1>
        @if(filled((string) $subtitle))
            <p class="page-subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div {{ $actions->attributes->class(['form-actions']) }}>{{ $actions }}</div>
    @endisset
</div>
