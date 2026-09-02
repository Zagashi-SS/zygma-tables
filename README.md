# Zygma Tables

Declarative tables for Livewire 4. **The component declares the columns; the
view decides how they look.**

There are no column *types* to learn — no `BooleanColumn`, no `ImageColumn` —
because rendering a boolean or an image is the view's business, not the
engine's. Changing how a cell looks never touches PHP, and changing what gets
queried never touches Blade.

```php
class ProductsTable extends Component
{
    use HasTable;

    protected function columns(): array
    {
        return [
            Column::make('Name', 'name')->sortable()->searchable(),
            Column::make('SKU', 'sku')->searchable(),
            Column::make('Price', 'price')->sortable()->summarize(),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    public function render(): View
    {
        return view('products.table', [
            'headers' => $this->headers(),
            'products' => $this->paginateTable($this->applyTable(Product::query())),
        ]);
    }
}
```

```blade
<x-zygma-table :headers="$headers" :rows="$products" :sort="$sort" striped>
    @cell('price', $row)
        <span class="tabular-nums">{{ money($row->price) }}</span>
    @endcell
</x-zygma-table>
```

`@cell` is a scoped slot: Blade has none, so the block is stored as a closure
and invoked with the row at paint time.

## What you get

- Search, multi-column sort, filters and pagination, all off one declaration.
- **Per-table page names**, so two tables on one screen never fight over `?page=`.
- User-owned view settings: pin, hide, resize and reorder columns, persisted.
- Row selection with bulk actions, and CSV export.
- Soft deletes as an opt-in complement, scoped so a row you cannot see is a row
  you cannot delete.
- Three chrome families you can publish and restyle, or replace entirely.

## Install

```bash
composer require zygma/tables
```

Then publish whatever you want to own:

```bash
php artisan vendor:publish --tag=zygma-tables-chrome   # the Blade chrome
php artisan vendor:publish --tag=zygma-tables-css      # the stylesheets
php artisan vendor:publish --tag=zygma-tables-lang     # the translations
php artisan vendor:publish --tag=zygma-tables-stubs    # the generator stubs
```

## Tests

```bash
composer install
vendor/bin/phpunit
```

63 tests that need **no database and no seeded data**: Testbench boots a toy
Laravel and SQLite runs in memory. Almost none of them execute the query — they
build a `Builder` and inspect the resulting SQL or `orders` — so a
`composer install` is enough.

The models they run against live in `tests/Fixtures` and are deliberately bare:
no traits, no events, nothing that could change the SQL under test.

## Requirements

PHP 8.5, Laravel 13, Livewire 4, Tailwind 4.

## A heads-up before you open a file

**The code comments and the documentation are written in Spanish.** The public
API — class names, methods, translation keys — is in English, so you can use
the package without reading a word of Spanish. But if you plan to contribute,
the reasoning is all in Spanish, and it is dense on purpose: this codebase
explains *why* a decision was made, not what the next line does.

## License

MIT.
