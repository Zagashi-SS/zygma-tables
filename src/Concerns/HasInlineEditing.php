<?php

declare(strict_types=1);

namespace Zygma\Tables\Concerns;

use Zygma\Tables\Column;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Editar una celda sin salir de la tabla (LDT-69).
 *
 * La columna declara qué se edita y cómo —`Column::editable()`—, y este trait
 * es el único que escribe. Todo pasa por `updateCell()` —o por
 * `updateGroupCell()` y `pasteCells()`, que comparten sus puertas en
 * `writeCell()`—, y en este orden:
 *
 * 1. La columna existe, es editable y el usuario la ve. El índice llega del
 *    cliente, así que no basta con que la vista no ofrezca editar otra.
 * 2. El permiso, si la columna pide uno, por el Gate de Laravel: así funciona
 *    con Spatie o con Gates propios sin que el núcleo sepa de ninguno.
 * 3. El valor, con las reglas de la columna.
 * 4. La fila, desde `baseQuery()`: el alcance de la edición es el de la tabla
 *    y no el del modelo pelado, por lo mismo que las acciones en LDT-28. Lo
 *    pegado se valida después de este paso y no antes: hasta tener la fila es
 *    texto, y se lee con ella (LDT-118).
 * 5. `saveCell()`, que cada tabla puede reescribir.
 *
 * Los fallos que el usuario puede arreglar —un valor inválido, una fila que
 * ya no está— salen como `ValidationException` con la clave
 * `cells.{fila}.{índice}`: Livewire la convierte sola en un error de su bolsa,
 * y la celda lo enseña sin que el núcleo dependa de ningún aviso. Los que no
 * —una columna no editable, un permiso que no tiene— son `403`: a esos sólo
 * se llega manipulando la petición.
 *
 * Opcional, como `HasSelection`: lo usa la tabla que edita, y la que no, no
 * tiene que declarar `baseQuery()`. Pide un componente de Livewire, porque
 * decide si la tabla se vuelve a pintar y limpia su bolsa de errores.
 */
trait HasInlineEditing
{
    /**
     * No guarda nada: existe para que los errores de las celdas lleguen al
     * navegador (LDT-70).
     *
     * Livewire sólo devuelve los errores cuya clave empieza por una propiedad
     * del componente —`property_exists()`, que vale también para una
     * protegida—, y descarta los demás. Lo que falla no vuelve a pintar la
     * tabla, así que el error de `cells.{fila}.{índice}` no tendría otra forma
     * de llegar a `$wire.$errors`. Protegida para que el navegador no la vea
     * ni la escriba.
     *
     * @var array<never>
     */
    protected array $cells = [];

    /**
     * El universo de la tabla: lo que se lista, y por tanto lo que se puede editar.
     *
     * La misma firma que en `HasSoftDeletes` de la app, así que una tabla que
     * use los dos la declara una sola vez. Abstracta por lo mismo que allí: si
     * falta, se nota al componer la clase y no en producción.
     */
    abstract protected function baseQuery(): Builder;

    /**
     * Guarda el valor de una celda. Devuelve `true` si lo guardó.
     *
     * Nunca devuelve `false`: lo que no se guarda lanza, y lo que lanza dice
     * por qué (regla 9).
     *
     * @throws AuthorizationException si la columna no es editable o falta el permiso
     * @throws ValidationException si el valor no vale o la fila ya no está en la tabla
     */
    public function updateCell(string|int $key, string $index, mixed $value): bool
    {
        $column = $this->editableColumn($index);

        if (($permiso = $column->editPermission()) !== null) {
            Gate::authorize($permiso);
        }

        $campo = "cells.{$key}.{$index}";

        try {
            $this->writeCell($column, [(string) $key], $value);
        } catch (ValidationException $e) {
            // Lo que no se guarda no vuelve a pintar la tabla (LDT-70): la
            // celda se queda abierta con lo escrito, y un render se la
            // llevaría. El error le llega por `$wire.$errors` gracias a
            // `$cells`. Y va a la clave de la celda aunque `saveCell()` lo
            // lance con otra: un error que la celda no busca la dejaría
            // abierta sin decir por qué (regla 9).
            $this->skipRender();

            throw ValidationException::withMessages([$campo => $e->validator->errors()->all()]);
        }

        // Guardado, la tabla se vuelve a pintar (LDT-70): el `@cell` formatea
        // el valor nuevo, lo que `saveCell()` cambió en otras celdas se ve, y
        // la fila que dejó de cumplir el filtro sale, porque lo que se ve es
        // lo que cumple lo que se pidió.
        //
        // Livewire guarda la bolsa de errores entre peticiones: sin esto, el
        // error de un intento anterior seguiría bajo la celda ya corregida.
        $this->resetErrorBag($campo);

        return true;
    }

    /**
     * Guarda el valor de una celda combinada en todas las filas que cubre
     * (LDT-107). La celda manda esas claves en vez de una: cambiar el nombre
     * de una persona en una sola de sus filas partiría su grupo.
     *
     * Cada fila pasa por las mismas puertas que `updateCell()`, y si una no
     * pasa no se guarda ninguna. Que el cliente elija las claves no da más
     * poder que editarlas una por una: es lo mismo, con las mismas
     * comprobaciones. Lo que el servidor no comprueba es que sean de verdad un
     * grupo, porque la clave del grupo es de la vista (`row-group`).
     *
     * @param  array<int, string|int>  $keys
     */
    public function updateGroupCell(array $keys, string $index, mixed $value): bool
    {
        $column = $this->editableColumn($index);

        if (! $column->isSharedInRowGroup()) {
            throw new AuthorizationException("La columna «{$index}» no es de un grupo de filas.");
        }

        if (($permiso = $column->editPermission()) !== null) {
            Gate::authorize($permiso);
        }

        $keys = self::cellKeys($keys);

        // El error va a la celda combinada, que es la de la primera fila.
        $campo = "cells.{$keys[0]}.{$index}";

        try {
            $this->writeCell($column, $keys, $value, group: true);
        } catch (ValidationException $e) {
            $this->skipRender();

            throw ValidationException::withMessages([$campo => $e->validator->errors()->all()]);
        }

        $this->resetErrorBag($campo);

        return true;
    }

    /**
     * Pega un bloque copiado de una hoja de cálculo (LDT-118): cada celda, como
     * si se hubiera tecleado y confirmado, y la tabla se vuelve a pintar una
     * vez, al final.
     *
     * La vista decide qué celda recibe cada valor, porque es la que sabe lo
     * que se ve: el orden de las filas, las columnas a la vista y las
     * combinadas. Manda una entrada por celda, de izquierda a derecha y de
     * arriba abajo, y en ese orden se guardan: el Producto de una fila se lee
     * con el Banco que se acaba de pegar a su izquierda.
     *
     * Una celda que no se guarda —un rótulo que no está, una regla que no
     * cumple, una fila que ya no está— se marca con su error, como al
     * teclearla, y no frena a las demás. Las puertas a las que sólo se llega
     * manipulando la petición —una columna que no se edita, un permiso que no
     * tiene— son un 403 antes de guardar nada.
     *
     * Varias claves son una celda combinada (LDT-107), y se guarda en todas
     * sus filas: la vista sólo las manda juntas cuando la celda abarca más de
     * una.
     *
     * Las filas del bloque que no caben llegan aparte, en `$newRows`, y van a
     * las que cree `createRows()`; por defecto ninguna, y la vista avisa de
     * las que sobraron. Devuelve las claves de las filas creadas.
     *
     * @param  array<int, array{keys: array<int, string|int>, index: string, text: string}>  $cells
     * @param  array<int, array<int, array{index: string, text: string}>>  $newRows
     * @return array<int, string>
     */
    public function pasteCells(array $cells, array $newRows = []): array
    {
        $columnas = [];
        $columna = function (string $index) use (&$columnas): Column {
            if (! isset($columnas[$index])) {
                $columnas[$index] = $this->editableColumn($index);

                if (($permiso = $columnas[$index]->editPermission()) !== null) {
                    Gate::authorize($permiso);
                }
            }

            return $columnas[$index];
        };
        $celdas = [];

        foreach ($cells as $celda) {
            $column = $columna((string) ($celda['index'] ?? ''));
            $keys = self::cellKeys((array) ($celda['keys'] ?? []));

            if (count($keys) > 1 && ! $column->isSharedInRowGroup()) {
                throw new AuthorizationException("La columna «{$column->index}» no es de un grupo de filas.");
            }

            $celdas[] = [$column, $keys, (string) ($celda['text'] ?? '')];
        }

        // Las columnas de las filas nuevas pasan las mismas puertas antes de
        // crear nada: un 403 no puede dejar filas en blanco a medias.
        $newRows = array_values(array_map(fn (mixed $fila): array => array_values((array) $fila), $newRows));
        foreach ($newRows as $fila) {
            foreach ($fila as $celda) {
                $columna((string) ($celda['index'] ?? ''));
            }
        }

        $creadas = $newRows === [] ? [] : array_map(strval(...), array_slice(array_values($this->createRows(count($newRows))), 0, count($newRows)));

        foreach ($creadas as $i => $clave) {
            foreach ($newRows[$i] as $celda) {
                $celdas[] = [$columna((string) ($celda['index'] ?? '')), [$clave], (string) ($celda['text'] ?? '')];
            }
        }

        foreach ($celdas as [$column, $keys, $texto]) {
            $campo = "cells.{$keys[0]}.{$column->index}";

            try {
                $this->writeCell($column, $keys, $texto, group: count($keys) > 1, pasted: true);
                $this->resetErrorBag($campo);
            } catch (ValidationException $e) {
                foreach ($e->validator->errors()->all() as $mensaje) {
                    $this->addError($campo, $mensaje);
                }
            }
        }

        return $creadas;
    }

    /**
     * Filas en blanco al final de la tabla, para las de un bloque pegado que
     * no caben (LDT-118). Devuelve sus claves, en el orden en que se ven.
     *
     * Por defecto ninguna: una hoja de edición no crea filas, y la vista avisa
     * de las que sobraron. La tabla que sí —una captura— lo reescribe con lo
     * que hace su botón de agregar, y autoriza como él: se llama desde el
     * cliente. Puede devolver menos de las que se piden, si pone un tope; las
     * demás también se avisan.
     *
     * @return array<int, string|int>
     */
    protected function createRows(int $count): array
    {
        return [];
    }

    /**
     * Comprueba y guarda una celda: lo que comparten `updateCell()`,
     * `updateGroupCell()` y `pasteCells()`.
     *
     * Lo que el usuario puede arreglar sale como `ValidationException` con la
     * clave `value`, y quien llama la lleva a la de la celda.
     *
     * @param  array<int, string>  $keys  la fila, o las que cubre una celda combinada
     * @param  bool  $group  se guarda con `saveGroupCell()`: todas o ninguna (LDT-107)
     * @param  bool  $pasted  `$value` es texto pegado, y se lee como tecleado (LDT-118)
     */
    private function writeCell(Column $column, array $keys, mixed $value, bool $group = false, bool $pasted = false): void
    {
        // Se valida bajo una clave fija y quien llama mueve los errores a la
        // de la celda. Con `cells.{fila}.{índice}` como ruta del validador, una
        // clave con punto —`1.price`— apuntaría a un sitio sin valor, que las
        // reglas que no son `required` dan por bueno; y MySQL lee `'1.price'`
        // como la fila 1.
        $validar = fn (mixed $valor, ?Model $fila = null) => Validator::make(
            ['value' => $valor],
            ['value' => $column->editRules($fila)],
            attributes: ['value' => $column->label],
        )->validate();

        // Lo tecleado se valida antes de buscar la fila. Lo pegado todavía es
        // texto: se lee y se valida abajo, ya con ella.
        if (! $pasted) {
            $validar($value);
        }

        // Entre pintar la celda y confirmarla pasa tiempo real: otro pudo
        // borrar la fila, o sacarla del alcance. Las dos causas dan el mismo
        // aviso, y a propósito —distinguirlas le confirmaría a quien manda
        // una clave ajena que esa fila existe—. En una combinada, todas o
        // ninguna: guardar en las que siguen y no en la que falta partiría el
        // grupo, que es justo lo que se evita.
        $rows = $this->baseQuery()->whereKey($keys)->get();

        if ($rows->count() !== count($keys)) {
            throw ValidationException::withMessages(['value' => __('zygma-tables::table.cell_row_gone')]);
        }

        // La vista ya la pinta de sólo lectura, pero el método se alcanza
        // desde el payload (LDT-102): el mismo 403 que una columna que no
        // es editable, que es lo que esa celda es en esa fila.
        foreach ($rows as $row) {
            if (! $column->isEditableFor($row)) {
                throw new AuthorizationException("La columna «{$column->index}» no es editable en esa fila.");
            }
        }

        // Con la fila tal como está ahora: en un bloque, con lo que se acaba
        // de pegar a su izquierda (LDT-118).
        if ($pasted) {
            $value = $column->pastedValue((string) $value, $rows->first());
        }

        // Lo pegado, ya leído; y un select con las opciones de cada fila
        // (LDT-105), que no pudo validar su `in:` sin la fila.
        if ($pasted || $column->hasRowOptions()) {
            foreach ($rows as $row) {
                $validar($value, $row);
            }
        }

        $group
            ? $this->saveGroupCell($rows, $column->index, $value)
            : $this->saveCell($rows->first(), $column->index, $value);
    }

    /**
     * Las claves de una celda, sin repetir y como texto. Una celda combinada
     * cubre al menos una fila: sin ninguna, sólo se llega manipulando la
     * petición.
     *
     * @param  array<int, mixed>  $keys
     * @return non-empty-array<int, string>
     */
    private static function cellKeys(array $keys): array
    {
        $keys = array_values(array_unique(array_map(strval(...), $keys)));

        return $keys !== [] ? $keys : throw new AuthorizationException('Una celda cubre al menos una fila.');
    }

    /**
     * Escribe el valor ya validado en todas las filas de un grupo (LDT-107).
     *
     * Por defecto, `saveCell()` en cada una, dentro de una transacción: si una
     * falla a medias, ninguna queda cambiada y el grupo no se parte.
     * Reescríbelo cuando el valor sea de algo que comparten —el nombre de la
     * persona, que vive en su contacto y no en cada cuenta— para escribirlo
     * una vez.
     *
     * @param  Collection<int, Model>  $rows
     */
    protected function saveGroupCell(Collection $rows, string $index, mixed $value): void
    {
        $rows->first()->getConnection()->transaction(function () use ($rows, $index, $value): void {
            foreach ($rows as $row) {
                $this->saveCell($row, $index, $value);
            }
        });
    }

    /**
     * Escribe el valor ya validado en la fila.
     *
     * Por defecto, `update()` respetando `$fillable`. Reescríbelo cuando la
     * celda no sea una columna tal cual —un nombre que se parte en dos, un
     * valor dentro de un arreglo, un cambio que deja rastro en otra tabla—.
     *
     * Para rechazar el valor con un motivo que el usuario pueda arreglar,
     * lanza `ValidationException`: la celda lo enseña, con la clave que sea.
     */
    protected function saveCell(Model $row, string $index, mixed $value): void
    {
        // Sin esto, `update()` descartaría el valor en silencio y la celda
        // diría «guardado» con el dato de antes.
        if (! $row->isFillable($index)) {
            throw new LogicException(
                "La columna «{$index}» es editable, pero ".$row::class.' no la tiene en $fillable. '
                .'Añádela, o reescribe saveCell() si la celda no se guarda tal cual.'
            );
        }

        $row->update([$index => $value]);
    }

    /**
     * La columna declarada con ese índice, si es editable y el usuario la ve.
     *
     * Una columna escondida con `hiddenIf()` cuenta como no editable: si el
     * usuario no puede verla, tampoco puede cambiarla.
     */
    private function editableColumn(string $index): Column
    {
        $column = collect($this->columns())->first(fn (Column $column): bool => $column->index === $index);

        if ($column === null || ! $column->isEditable() || $column->isHidden()) {
            throw new AuthorizationException("La columna «{$index}» no es editable.");
        }

        return $column;
    }
}
