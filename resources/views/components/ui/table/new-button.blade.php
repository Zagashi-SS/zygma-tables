@props([
    'route',
    'permission',
    'model',
])

{{-- Sin caja alrededor: vive dentro de la barra, que ya coloca y espacia. El
     `<div class="mb-4 flex justify-end">` que traía de cuando iba suelto lo
     subía 7px sobre sus vecinos al centrarse en el grupo. --}}
@can($permission)
    <a href="{{ route($route) }}" wire:navigate
       class="zygma-table-alta inline-flex h-[38px] shrink-0 items-center justify-center gap-2 rounded-lg px-4 text-sm font-medium text-white"
       style="background: linear-gradient(135deg, #f53003 0%, #c0392b 100%);">
        @svg('lucide-plus', 'size-4')
        {{ __('zygma-tables::table.new', ['model' => $model]) }}
    </a>
@endcan
