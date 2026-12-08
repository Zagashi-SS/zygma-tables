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

- Search with per-column scope, multi-column sort, filters with chips, and
  pagination, all off one declaration.
- **Per-table page names**, so two tables on one screen never fight over `?page=`.
- **Inline editing as a keyboard grid**: declare `->editable()` and move with the
  arrows, Enter and Tab, paste blocks from a spreadsheet, fill down with Ctrl+D
  and select a range in a column with Shift. Bring your own editor with `@editor`.
- Child rows, row grouping, column groups, a pinned row, and per-column totals
  and aggregates (`counts`, `sums`, `avgs`).
- User-owned view settings: pin, hide, resize and reorder columns, remembered
  per table.
- Row selection with bulk actions, and CSV export.
- Soft deletes and custom "universes" as an opt-in complement, scoped so a row
  you cannot see is a row you cannot touch.
- A card layout below a container width, so the same table reads on a phone.
- Three chrome families you can publish and restyle, or replace entirely.

## Install

```bash
composer require zygma/tables
```

Then two lines in your `resources/css/app.css` (Tailwind 4):

```css
@import "../../vendor/zygma/tables/resources/css/zygma-tables.css";
@source "../../vendor/zygma/tables/resources/views";
```

The first imports the engine's stylesheet through its barrel. Don't import the
partials one by one: the day the package adds one, it will never arrive, and
nothing will fail to tell you. The second lets Tailwind see the classes used in
the package's views. Without it the chrome loses its styles, and the symptom is
misleading: compiled views keep it looking fine until the next clean build.

The chrome paints with semantic tokens (`bg-panel`, `border-line`,
`text-content-muted`, `primary-500`) so it can wear your design system. **If your
app doesn't define them, import the default theme first**, or the chrome comes
out colorless without anything failing:

```css
@import "tailwindcss";
@import "../../vendor/zygma/tables/resources/css/opcionales/tema.css";
@import "../../vendor/zygma/tables/resources/css/zygma-tables.css";
@source "../../vendor/zygma/tables/resources/views";
```

Override any of its `--ui-*` or `--color-primary-*` variables after importing
it. Dark mode follows the `.dark` class on an ancestor, as the theme declares.

That's all. The icons come from `mallardduck/blade-lucide-icons`, which Composer
installs with the package. The cell logic ships as a Livewire asset and loads
once per page, so there is nothing to add to Vite. The tooltip that explains a
cell to fix is yours to mount: the cell carries its reason in `data-tooltip`.
Publish a piece only when you want to own it;
from then on `composer update` won't touch your copy:

```bash
php artisan vendor:publish --tag=zygma-tables-chrome   # the Blade chrome
php artisan vendor:publish --tag=zygma-tables-css      # the stylesheets
php artisan vendor:publish --tag=zygma-tables-lang     # the translations
php artisan vendor:publish --tag=zygma-tables-stubs    # the stubs
```

## Tests

```bash
composer install
vendor/bin/phpunit
```

The suite needs **no database and no seeded data**: Testbench boots a toy
Laravel and SQLite runs in memory. Most tests build a `Builder` and inspect the
resulting SQL, or render a component and inspect its HTML, so a
`composer install` is enough.

The models they run against live in `tests/Fixtures` and are deliberately bare:
no traits, no events, nothing that could change the SQL under test.

## Requirements

PHP 8.5, Laravel 13, Livewire 4, Tailwind 4. Translations ship in English and
Spanish.

## A heads-up before you open a file

**The code comments and the documentation are written in Spanish.** The public
API — class names, methods, translation keys — is in English, so you can use
the package without reading a word of Spanish. But if you plan to contribute,
the reasoning is all in Spanish, and it is dense on purpose: this codebase
explains *why* a decision was made, not what the next line does.

Comments also cite internal ticket numbers, such as `LDT-92`. They point to a
private tracker you cannot open; the comment around each one carries the
reasoning on its own.

## License

MIT.
