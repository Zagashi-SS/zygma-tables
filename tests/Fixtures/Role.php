<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * El lado «uno» de la relación, para las pruebas de agregados.
 *
 * En el sandbox esto era el `Role` de Spatie y la relación con usuarios pasaba
 * por una tabla pivote con `model_type`. Aquí es un `hasMany` normal: lo que se
 * comprueba es que `counts()`, `sums()` y `avgs()` emitan el `withCount` y
 * compañía sobre la relación que se les nombra, y eso no depende de cómo esté
 * montada la relación por dentro.
 */
class Role extends Model
{
    protected $table = 'roles';

    protected $guarded = [];

    /**
     * Las pruebas nombran esta relación de dos formas, y las dos existen a
     * propósito: `users` es la que declara `counts()` explícitamente, y
     * `usuarios` la que el motor deriva del índice de la columna cuando no se
     * le dice ninguna. Comprobar que ese segundo camino funciona exige que el
     * modelo tenga una relación con el nombre del índice.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }
}
