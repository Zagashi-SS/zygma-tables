{{--
    Variante «full»: la franja superior, con la ruta a la izquierda y las
    acciones de página a la derecha.

    Aquí no hay filetes: la ruta y las acciones de página son una sola fila
    continua. Dividirla sugería que cada trozo es un control, y no lo son —el
    rastro se lee, no se opera—.
--}}
@props(['breadcrumb' => null])

<div class="flex h-12 shrink-0 items-stretch justify-between border-b border-line bg-canvas">
        {{-- `pl-7` en vez de `pl-4`: con los 12px que el rastro ya trae de suyo, su
         icono cae en la misma vertical que el del encabezado. En la vista de
         página ese sitio lo pone el padding del `main`; aquí, que va a sangre,
         hay que ponerlo a mano. --}}
    <div class="flex min-w-0 items-center py-0 pl-7 pr-4 text-sm text-content-muted [&_nav]:mb-0">
        {{ $breadcrumb }}
    </div>

    <div class="flex shrink-0 items-stretch">
        {{ $slot }}
    </div>
</div>
