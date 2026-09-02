<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * El modelo contra el que se prueban las consultas.
 *
 * En el sandbox estas pruebas usaban `App\Models\User`, que arrastra Spatie,
 * factories y media library. Aquí sólo hace falta algo que sepa dar un
 * `Builder` y tenga las columnas que las pruebas nombran, así que es un modelo
 * pelado: sin traits, sin eventos y sin nada que pueda cambiar el SQL que se
 * está comprobando.
 *
 * `$guarded = []` en vez de `$fillable`: las pruebas crean registros con
 * combinaciones distintas de columnas, y una lista blanca obligaría a
 * mantenerla al añadir un caso.
 */
class User extends Model
{
    protected $table = 'users';

    protected $guarded = [];

    /** El orden por una columna que no es su índice necesita una relación real. */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * El otro lado, para los agregados que se declaran sobre `roles`. Es un
     * `hasMany` sobre la misma clave y no un `belongsTo`: `withCount` necesita
     * poder contar, y contar el lado «uno» de una pertenencia no dice nada.
     */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class, 'id', 'role_id');
    }

    /**
     * La tercera relación existe sólo para que una misma tabla pueda declarar
     * los tres agregados a la vez —cuenta, suma y media— y comprobar que cada
     * uno emite su propia función SQL sin pisarse con los otros.
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(Role::class, 'id', 'role_id');
    }
}
