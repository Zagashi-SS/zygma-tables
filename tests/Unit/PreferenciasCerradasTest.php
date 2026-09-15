<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Tests\TestCase;
use Livewire\Attributes\Locked;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * Las preferencias de vista que solo se escriben desde métodos van con
 * `#[Locked]` (LDT-28), y las que se enlazan con `wire:model` no pueden ir.
 *
 * Existe porque el candado se puede perder sin que nada se ponga rojo: al
 * añadir `$groupBy` encima de `$hiddenColumns`, el atributo quedó sobre la
 * propiedad nueva y `$hiddenColumns` pasó a ser escribible desde el cliente.
 * La suite entera siguió verde — ninguna prueba miraba el candado, solo lo que
 * los métodos hacían con la propiedad.
 */
class PreferenciasCerradasTest extends TestCase
{
    private function estaCerrada(string $propiedad): bool
    {
        return (new ReflectionProperty(GroupableTable::class, $propiedad))
            ->getAttributes(Locked::class) !== [];
    }

    public static function cerradas(): array
    {
        return [['hiddenColumns'], ['columnWidths'], ['pinnedColumns'], ['columnOrder'], ['searchIn']];
    }

    #[DataProvider('cerradas')]
    public function test_las_preferencias_que_solo_escriben_los_metodos_van_cerradas(string $propiedad): void
    {
        $this->assertTrue(
            $this->estaCerrada($propiedad),
            "«{$propiedad}» perdió su #[Locked]: el cliente puede escribirla saltándose la comprobación de su método."
        );
    }

    /** `$groupBy` sí se enlaza con `wire:model`, así que el candado la rompería. */
    public function test_el_agrupamiento_queda_abierto_porque_lo_escribe_el_selector(): void
    {
        $this->assertFalse($this->estaCerrada('groupBy'));
    }
}
