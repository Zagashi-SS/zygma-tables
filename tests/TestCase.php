<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests;

use Zygma\Tables\TablesServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * La base de las pruebas del paquete.
 *
 * Estas pruebas nacieron dentro de una aplicación —el sandbox— y allí se
 * apoyaban en sus modelos, sus migraciones y sus factories. Al bajar al paquete
 * pierden todo eso, así que la aplicación mínima que necesitan se levanta aquí:
 * Testbench arranca un Laravel de juguete, este archivo le registra el
 * proveedor del paquete y le pone dos tablas.
 *
 * ── Por qué SQLite en memoria y no Postgres ──
 *
 * Casi ninguna prueba ejecuta la consulta: construyen un `Builder`, le encadenan
 * lo que el motor añade y miran el SQL o los `orders` resultantes. Para eso da
 * igual el motor de base de datos, y uno en memoria quita la única dependencia
 * externa que quedaba — un `composer install` basta para correrlas.
 *
 * La excepción es `ApplyAggregatesTest`, que sí cuenta filas. Ahí SQLite
 * responde igual que Postgres porque lo que se comprueba es el conteo, no el
 * dialecto.
 */
abstract class TestCase extends Orchestra
{
    /**
     * Livewire va con el paquete en todas: la tabla pone la lógica de sus
     * celdas editables con un bloque de assets de Livewire (LDT-131), y sin el
     * proveedor esa directiva no se compila y el script acaba en el HTML.
     *
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [TablesServiceProvider::class, LivewireServiceProvider::class];
    }

    /** @param  Application  $app */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    /**
     * El esquema va aquí y no en archivos de migración a propósito: son dos
     * tablas que sólo existen para dar de qué agarrarse a un `Builder`, y
     * repartirlas en `database/migrations` obligaría a leer tres archivos para
     * saber qué columnas hay.
     *
     * Las columnas no son arbitrarias — cada una la nombra alguna prueba:
     * `status` y `notas` para los filtros, `profile_id` para el orden que
     * traduce el índice de la vista a otra columna, `price` para los totales.
     */
    protected function defineDatabaseMigrations(): void
    {
        Schema::create('roles', function (Blueprint $tabla): void {
            $tabla->id();
            $tabla->string('name');
            $tabla->timestamps();
        });

        Schema::create('users', function (Blueprint $tabla): void {
            $tabla->id();
            $tabla->string('name');
            $tabla->string('email')->nullable();
            $tabla->string('status')->nullable();
            $tabla->string('sku')->nullable();
            $tabla->text('notas')->nullable();
            $tabla->decimal('price', 10, 2)->nullable();
            $tabla->foreignId('profile_id')->nullable();
            $tabla->foreignId('role_id')->nullable();
            $tabla->timestamps();
        });
    }
}
