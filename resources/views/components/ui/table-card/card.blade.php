{{--
    Variante «Cerrada»: barra, filtros, datos y pie dentro del mismo borde.

    Las otras tres pieles reparten el chrome en bloques hermanos separados por
    márgenes. Aquí no hay márgenes entre franjas: se tocan y comparten el
    filete, así que la caja se lee como un objeto y no como cuatro.

    De ahí `overflow-hidden`: sin él, la primera y la última franja pintan sus
    esquinas cuadradas sobre las redondeadas de la card y se ve el pico.

    Las franjas de dentro no ponen su borde exterior —lo pone esta caja— y sí el
    de separación entre ellas, siempre el de abajo. Que cada franja se
    responsabilice del suyo es lo que evita el filete doble donde dos se juntan.
--}}
<div {{ $attributes->class(['zygma-table-tarjeta overflow-hidden rounded-xl border border-line bg-panel']) }}>
    {{ $slot }}
</div>
