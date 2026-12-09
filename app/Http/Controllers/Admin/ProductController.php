<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\DigitalFiles;
use App\Services\ImageStorage;
use App\Support\AdminList;
use App\Support\CsvExport;
use App\Support\Media;
use App\Support\Money;
use App\Support\Slug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function __construct(protected ImageStorage $images) {}

    public const SORTS = [
        'updated' => 'Recently updated',
        'newest' => 'Newest first',
        'name' => 'Name (A–Z)',
        'price_asc' => 'Price (lowest)',
        'price_desc' => 'Price (highest)',
    ];

    public const TAGS = ['featured' => 'Featured', 'new_arrival' => 'New arrival', 'on_sale' => 'On sale', 'variants' => 'Has options', 'digital' => 'Digital'];

    protected function filters(Request $request): array
    {
        $category = (string) $request->query('category');

        return [
            'search' => AdminList::search($request),
            'status' => AdminList::choice($request, 'status', Product::STATUSES),
            'category' => ctype_digit($category) || $category === 'none' ? $category : '',
            'availability' => AdminList::choice($request, 'availability', Product::AVAILABILITY),
            // Old links used ?featured=1.
            'tag' => $request->boolean('featured') ? 'featured' : AdminList::choice($request, 'tag', self::TAGS),
            'sort' => AdminList::sort($request, self::SORTS),
            'per_page' => AdminList::perPage($request),
        ];
    }

    protected function listQuery(array $f)
    {
        $q = Product::query()
            ->search($f['search'])
            ->when($f['status'], fn ($q, $s) => $q->where('status', $s))
            ->when($f['category'] === 'none', fn ($q) => $q->whereNull('category_id'))
            ->when($f['category'] !== '' && $f['category'] !== 'none', fn ($q) => $q->where('category_id', (int) $f['category']))
            ->when($f['availability'], fn ($q, $a) => $q->where('availability', $a));

        match ($f['tag']) {
            'featured' => $q->where('is_featured', true),
            'new_arrival' => $q->where('is_new_arrival', true),
            'on_sale' => $q->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'),
            'variants' => $q->where('has_variants', true),
            'digital' => $q->where('type', 'digital'),
            default => null,
        };
        match ($f['sort']) {
            'newest' => $q->latest()->latest('id'),
            'name' => $q->orderBy('name')->orderBy('id'),
            'price_asc' => $q->orderBy('price')->orderBy('id'),
            'price_desc' => $q->orderByDesc('price')->orderBy('id'),
            default => $q->latest('updated_at')->latest('id'),
        };

        return $q;
    }

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $products = $this->listQuery($filters)
            ->with(['primaryImage', 'category:id,name'])
            ->withCount('variants')
            ->paginate($filters['per_page'])
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'url' => $p->url(),
                'price' => $p->hasPriceRange() ? Money::format($p->price).' – '.Money::format($p->price_max) : Money::format($p->price),
                'compare_at_price' => $p->hasDiscount() && ! $p->hasPriceRange() ? Money::format($p->compare_at_price) : null,
                'variants_count' => $p->has_variants ? $p->variants_count : 0,
                'is_digital' => $p->isDigital(),
                'status' => $p->status,
                'availability' => Product::AVAILABILITY[$p->availability] ?? $p->availability,
                'is_featured' => $p->is_featured,
                'is_new_arrival' => $p->is_new_arrival,
                'category' => $p->category?->name,
                'thumb' => Media::url($p->primaryImage?->path, 'sm'),
                'updated_at' => $p->updated_at?->diffForHumans(),
            ]);

        return Inertia::render('Admin/Products/Index', [
            'products' => $products,
            'filters' => $filters,
            'categories' => Category::query()->ordered()->get(['id', 'name']),
            'statuses' => Product::STATUSES,
            'availabilities' => Product::AVAILABILITY,
            'tags' => self::TAGS,
            'sorts' => self::SORTS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $code = \App\Models\BusinessSetting::current()->currency_code;
        $query = $this->listQuery($filters)->with(['category:id,name', 'variants'])
            ->when(AdminList::ids($request), fn ($q, $ids) => $q->whereIn('id', $ids));

        $rows = (function () use ($query) {
            foreach ($query->lazy(200) as $p) {
                yield [
                    $p->id,
                    $p->name,
                    $p->category?->name ?? '',
                    Product::STATUSES[$p->status] ?? $p->status,
                    CsvExport::amount($p->price),
                    $p->has_variants && $p->price_max !== null ? CsvExport::amount($p->price_max) : '',
                    $p->compare_at_price !== null ? CsvExport::amount($p->compare_at_price) : '',
                    Product::AVAILABILITY[$p->availability] ?? $p->availability,
                    (bool) $p->is_featured,
                    (bool) $p->is_new_arrival,
                    $p->has_variants ? $p->variants->count() : 0,
                    $p->variants->pluck('sku')->filter()->implode('; '),
                    $p->url(),
                    AdminList::localDate($p->updated_at),
                ];
            }
        })();

        return CsvExport::download('products', [
            'ID', 'Name', 'Category', 'Status', "Price ({$code})", "Highest option price ({$code})", "Compare-at price ({$code})", 'Availability', 'Featured', 'New arrival', 'Options', 'SKUs', 'Link', 'Last updated',
        ], $rows);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Products/Form', $this->formProps(new Product([
            'availability' => 'in_stock',
            'status' => Product::STATUS_PUBLISHED,
            // "Add digital product" links straight to a digital product.
            'type' => $request->query('type') === 'digital' ? 'digital' : 'physical',
        ])));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request) {
            $product = new Product($this->attributes($request));
            $product->slug = Slug::unique(Product::class, $request->input('slug') ?: $request->input('name'));
            $product->save();
            $this->syncVariants($product, $request, $this->syncImages($product, $request));
            $this->syncDigitalFiles($product, $request);

            return $product;
        });

        return redirect()->route('admin.products.edit', $product)->with('success', $this->savedMessage('Product created.'));
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('Admin/Products/Form', $this->formProps($product->load(['images', 'variants', 'files'])));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product) {
            $product->fill($this->attributes($request));
            $product->slug = Slug::unique(Product::class, $request->input('slug') ?: $request->input('name'), $product->id);
            $product->save();
            $this->syncVariants($product, $request, $this->syncImages($product, $request));
            $this->syncDigitalFiles($product, $request);
        });

        return back()->with('success', $this->savedMessage('Product saved.'));
    }

    /** Quick actions from the product list: publish/unpublish, feature/unfeature. */
    public function toggle(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'field' => ['required', Rule::in(['status', 'is_featured', 'is_new_arrival'])],
        ]);

        match ($data['field']) {
            'status' => $product->status = $product->isPublished() ? Product::STATUS_DRAFT : Product::STATUS_PUBLISHED,
            'is_featured' => $product->is_featured = ! $product->is_featured,
            'is_new_arrival' => $product->is_new_arrival = ! $product->is_new_arrival,
        };
        $product->save();

        return back()->with('success', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->deleteProduct($product);

        return redirect()->route('admin.products.index')->with('success', 'Product deleted.');
    }

    public const BULK_ACTIONS = ['publish', 'draft', 'feature', 'unfeature', 'new_arrival', 'not_new_arrival', 'availability', 'category', 'delete'];

    /** Bulk actions on the rows ticked in the product list. */
    public function bulk(Request $request): RedirectResponse
    {
        $bulk = AdminList::bulk($request, self::BULK_ACTIONS, ['nullable', 'string', 'max:20']);
        $value = $bulk['value'];

        if ($bulk['action'] === 'availability' && ! array_key_exists((string) $value, Product::AVAILABILITY)) {
            throw ValidationException::withMessages(['value' => 'Choose an availability.']);
        }
        if ($bulk['action'] === 'category' && $value !== 'none' && ! (ctype_digit((string) $value) && Category::query()->whereKey((int) $value)->exists())) {
            throw ValidationException::withMessages(['value' => 'Choose a category.']);
        }

        $products = Product::query()->whereIn('id', $bulk['ids'])->get();

        if ($bulk['action'] === 'delete') {
            $products->each(fn (Product $p) => $this->deleteProduct($p));

            return back()->with('success', AdminList::count($products->count(), 'product').' deleted.');
        }

        DB::transaction(function () use ($products, $bulk, $value) {
            foreach ($products as $p) {
                match ($bulk['action']) {
                    'publish' => $p->status = Product::STATUS_PUBLISHED,
                    'draft' => $p->status = Product::STATUS_DRAFT,
                    'feature' => $p->is_featured = true,
                    'unfeature' => $p->is_featured = false,
                    'new_arrival' => $p->is_new_arrival = true,
                    'not_new_arrival' => $p->is_new_arrival = false,
                    'availability' => $p->availability = $value,
                    'category' => $p->category_id = $value === 'none' ? null : (int) $value,
                };
                // Variable products take availability from their options.
                if ($bulk['action'] === 'availability' && $p->has_variants) {
                    $p->variants()->update(['availability' => $value]);
                }
                $p->save();
            }
        });

        return back()->with('success', AdminList::count($products->count(), 'product').' updated.');
    }

    protected function deleteProduct(Product $product): void
    {
        $paths = $product->images()->pluck('path');
        $files = $product->files()->whereNotNull('path')->pluck('path');
        $product->delete();
        // Remove files only after the database row is gone.
        $paths->each(fn ($path) => $this->images->delete($path));
        $files->each(fn ($path) => app(DigitalFiles::class)->delete($path));
    }

    /**
     * Digital products: rename, remove and add the files and links buyers get.
     * A product switched back to physical keeps its files (unused) in case it's switched again.
     */
    protected function syncDigitalFiles(Product $product, ProductRequest $request): void
    {
        if (! $product->isDigital()) {
            $product->syncDigitalFormats();

            return;
        }

        $removeIds = array_map('intval', $request->input('remove_files', []));
        $product->files()->whereIn('id', $removeIds)->get()->each->delete();

        $order = 0;
        $existing = $product->files()->get()->keyBy('id');
        foreach ($request->validated('files') ?? [] as $row) {
            $file = $existing->get((int) $row['id']);
            if (! $file || in_array($file->id, $removeIds, true)) {
                continue;
            }
            $file->update([
                'name' => $row['name'],
                'url' => $file->isLink() && filled($row['url'] ?? null) ? $row['url'] : $file->url,
                'sort_order' => $order++,
            ]);
        }
        $order = max($order, (int) $product->files()->max('sort_order') + 1);

        $names = $request->input('new_file_names', []);
        foreach ($request->file('new_files', []) as $i => $upload) {
            try {
                $stored = app(DigitalFiles::class)->store($upload);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(["new_files.{$i}" => $e->getMessage()]);
            }
            // If the transaction fails later, don't leave the file behind.
            DB::afterRollBack(fn () => app(DigitalFiles::class)->delete($stored['path']));
            $name = trim((string) ($names[$i] ?? '')) ?: pathinfo($stored['original_name'], PATHINFO_FILENAME);
            $product->files()->create([...$stored, 'kind' => 'file', 'name' => mb_substr($name, 0, 160), 'sort_order' => $order++]);
        }

        foreach ($request->validated('new_links') ?? [] as $link) {
            $product->files()->create(['kind' => 'link', 'name' => $link['name'], 'url' => $link['url'], 'sort_order' => $order++]);
        }

        $product->syncDigitalFormats();
    }

    protected function attributes(ProductRequest $request): array
    {
        $data = $request->safe()->only([
            'name', 'short_description', 'description', 'price', 'compare_at_price', 'category_id',
            'availability', 'status', 'is_featured', 'is_new_arrival', 'seo_title', 'seo_description',
            'type', 'download_limit', 'download_expiry_days',
        ]);

        // Variable products: price and availability come from the variants (worked out after saving them).
        if ($request->hasOptions()) {
            $data['price'] = collect($request->input('variants'))->min(fn ($v) => (float) $v['price']) ?? 0;
            $data['compare_at_price'] = null;
            $data['availability'] ??= 'in_stock';
        }

        return $data;
    }

    /**
     * Save the product's options and variants. Existing variants are matched by
     * id (or, failing that, by their combination of values), so editing keeps
     * their history on past orders; variants no longer listed are deleted.
     *
     * @param  array<int, ProductImage>  $newImages  images uploaded in this request, by upload index
     */
    protected function syncVariants(Product $product, ProductRequest $request, array $newImages): void
    {
        if (! $request->hasOptions()) {
            $product->variants()->delete();
            $product->forceFill(['options' => null, 'has_variants' => false, 'price_max' => null])->save();

            return;
        }

        $options = $request->validated('options');
        $product->forceFill(['options' => $options, 'has_variants' => true])->save();

        // Canonical spelling of each value as written in the options.
        $canonical = collect($options)->map(fn ($o) => collect($o['values'])->mapWithKeys(fn ($v) => [mb_strtolower($v['label']) => $v['label']])->all())->all();
        $comboKey = fn (array $values) => mb_strtolower(implode("\x1f", $values));

        $existing = $product->variants()->get();
        $byId = $existing->keyBy('id');
        $byCombo = $existing->keyBy(fn (ProductVariant $v) => $comboKey($v->values()));
        $imageIds = $product->images()->pluck('id')->all();
        $keep = [];

        foreach ($request->validated('variants') as $i => $row) {
            $values = array_map(fn ($v, $o) => $canonical[$o][mb_strtolower($v)] ?? $v, $row['values'], array_keys($row['values']));
            $variant = ($row['id'] ? $byId->get((int) $row['id']) : null) ?? $byCombo->get($comboKey($values)) ?? new ProductVariant;
            if (in_array($variant->id, $keep, true)) {
                $variant = new ProductVariant;
            }

            [$type, $ref] = array_pad(explode(':', (string) $row['image']), 2, null);
            $imageId = match ($type) {
                'new' => ($newImages[(int) $ref] ?? null)?->id,
                'existing' => in_array((int) $ref, $imageIds, true) ? (int) $ref : null,
                default => null,
            };

            $variant->fill([
                'option1' => $values[0] ?? null,
                'option2' => $values[1] ?? null,
                'option3' => $values[2] ?? null,
                'price' => $row['price'],
                'compare_at_price' => $row['compare_at_price'],
                'sku' => $row['sku'],
                'availability' => $row['availability'],
                'product_image_id' => $imageId,
                'is_enabled' => $row['is_enabled'],
                'sort_order' => $i,
            ]);
            $product->variants()->save($variant);
            $keep[] = $variant->id;
        }

        $product->variants()->whereNotIn('id', $keep)->delete();
        $product->syncFromVariants();
    }

    /**
     * Remove, add and choose the primary image according to the submitted form.
     *
     * @return array<int, ProductImage> the uploaded images, by upload index
     */
    protected function syncImages(Product $product, ProductRequest $request): array
    {
        $removeIds = array_map('intval', $request->input('remove_images', []));
        $removed = $product->images()->whereIn('id', $removeIds)->get();
        foreach ($removed as $image) {
            $image->delete();
            DB::afterCommit(fn () => $this->images->delete($image->path));
        }

        $nextOrder = (int) $product->images()->max('sort_order') + 1;
        $newImages = [];
        foreach ($request->file('images', []) as $index => $file) {
            try {
                $path = $this->images->store($file, 'products');
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(["images.{$index}" => $e->getMessage()]);
            }
            // If the transaction fails later, don't leave orphaned files behind.
            DB::afterRollBack(fn () => $this->images->delete($path));

            $newImages[$index] = $product->images()->create([
                'path' => $path,
                'alt' => $product->name,
                'sort_order' => $nextOrder++,
            ]);
        }

        // Resolve the chosen primary image; fall back to the current one, then the first.
        [$type, $ref] = array_pad(explode(':', (string) $request->input('primary_image')), 2, null);
        $primary = match ($type) {
            'new' => $newImages[(int) $ref] ?? null,
            'existing' => $product->images()->find((int) $ref),
            default => null,
        };
        $primary ??= $product->images()->where('is_primary', true)->first()
            ?? $product->images()->orderBy('sort_order')->first();

        $product->images()->update(['is_primary' => false]);
        $primary?->update(['is_primary' => true]);

        return $newImages;
    }

    protected function formProps(Product $product): array
    {
        return [
            'product' => $product->exists ? [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'url' => $product->url(),
                'short_description' => $product->short_description,
                'description' => $product->description,
                'price' => $product->price,
                'compare_at_price' => $product->compare_at_price,
                'category_id' => $product->category_id,
                'availability' => $product->availability,
                'status' => $product->status,
                'is_featured' => $product->is_featured,
                'is_new_arrival' => $product->is_new_arrival,
                'seo_title' => $product->seo_title,
                'seo_description' => $product->seo_description,
                'options' => $product->optionList(),
                'variants' => $product->has_variants ? $product->variants->map(fn (ProductVariant $v) => [
                    'id' => $v->id,
                    'values' => $v->values(),
                    'price' => $v->price,
                    'compare_at_price' => $v->compare_at_price,
                    'sku' => $v->sku,
                    'availability' => $v->availability,
                    'image' => $v->product_image_id ? 'existing:'.$v->product_image_id : '',
                    'is_enabled' => $v->is_enabled,
                ])->values() : [],
                'images' => $product->images->map(fn (ProductImage $i) => [
                    'id' => $i->id,
                    'url' => Media::url($i->path, 'sm'),
                    'large' => Media::url($i->path),
                    'is_primary' => $i->is_primary,
                ]),
                'type' => $product->type ?: 'physical',
                'download_limit' => $product->download_limit,
                'download_expiry_days' => $product->download_expiry_days,
                'files' => $product->files->map(fn (\App\Models\ProductFile $f) => [
                    'id' => $f->id,
                    'name' => $f->name,
                    'kind' => $f->kind,
                    'url' => $f->isLink() ? $f->url : null,
                    'original_name' => $f->original_name,
                    'format' => $f->format(),
                    'size' => $f->sizeLabel(),
                ])->values(),
            ] : [
                'availability' => $product->availability,
                'status' => $product->status,
                'type' => $product->type ?: 'physical',
            ],
            'types' => Product::TYPES,
            'maxDigitalFiles' => config('catalog.max_digital_files'),
            'maxDigitalUploadMb' => max(1, (int) floor(DigitalFiles::maxUploadKb() / 1024)),
            'categories' => Category::query()->ordered()->get(['id', 'name']),
            'availabilityOptions' => Product::AVAILABILITY,
            'statuses' => Product::STATUSES,
            'maxImages' => config('catalog.max_product_images'),
            'maxUploadMb' => round(config('catalog.max_upload_kb') / 1024),
            'maxVariants' => ProductRequest::MAX_VARIANTS,
        ];
    }
}
