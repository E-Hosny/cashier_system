<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Offer;
use App\Models\OfferRule;
use App\Models\OfferRuleProduct;
use App\Models\OfferUnitPrice;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OfferController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        $offers = Offer::query()
            ->withCount(['rules', 'unitPrices'])
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Offer $offer) => [
                'id' => $offer->id,
                'name' => $offer->name,
                'description' => $offer->description,
                'kind' => $offer->kind ?: Offer::KIND_BUNDLE,
                'offer_price' => $offer->offer_price !== null ? (float) $offer->offer_price : null,
                'min_quantity' => $offer->min_quantity !== null ? (int) $offer->min_quantity : null,
                'is_active' => $offer->is_active,
                'priority' => (int) $offer->priority,
                'starts_at' => optional($offer->starts_at)?->format('Y-m-d\TH:i'),
                'ends_at' => optional($offer->ends_at)?->format('Y-m-d\TH:i'),
                'rules_count' => (int) $offer->rules_count,
                'unit_prices_count' => (int) $offer->unit_prices_count,
            ]);

        return Inertia::render('Admin/Offers/Index', [
            'offers' => $offers,
        ]);
    }

    public function create()
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        return Inertia::render('Admin/Offers/Form', [
            'offer' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        $data = $this->validateOffer($request);

        DB::transaction(function () use ($data) {
            $offer = Offer::create($data['offer']);
            if (($data['offer']['kind'] ?? Offer::KIND_BUNDLE) === Offer::KIND_UNIT_PRICE) {
                $this->syncUnitPrices($offer, $data['unit_prices']);
            } else {
                $this->syncRules($offer, $data['rules']);
            }
        });

        return redirect()->route('admin.offers.index')->with('success', 'تم إنشاء العرض بنجاح');
    }

    public function edit(Offer $offer)
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        $offer->load(['rules.products.product:id,name', 'unitPrices.product:id,name', 'category:id,name']);

        return Inertia::render('Admin/Offers/Form', [
            'offer' => [
                'id' => $offer->id,
                'name' => $offer->name,
                'description' => $offer->description,
                'kind' => $offer->kind ?: Offer::KIND_BUNDLE,
                'offer_price' => $offer->offer_price !== null ? (float) $offer->offer_price : null,
                'min_quantity' => $offer->min_quantity !== null ? (int) $offer->min_quantity : 2,
                'category_id' => $offer->category_id,
                'is_active' => $offer->is_active,
                'priority' => (int) $offer->priority,
                'starts_at' => optional($offer->starts_at)?->format('Y-m-d\TH:i'),
                'ends_at' => optional($offer->ends_at)?->format('Y-m-d\TH:i'),
                'rules' => $offer->rules->map(fn (OfferRule $rule) => [
                    'slot_index' => $rule->slot_index,
                    'rule_type' => $rule->rule_type,
                    'quantity' => (int) $rule->quantity,
                    'category_id' => $rule->category_id,
                    'size' => $rule->size,
                    'products' => $rule->products->map(fn ($rp) => [
                        'product_id' => $rp->product_id,
                        'product_name' => optional($rp->product)->name,
                        'quantity' => (int) $rp->quantity,
                        'size' => $rp->size,
                    ])->values()->all(),
                ])->values()->all(),
                'unit_prices' => $offer->unitPrices->map(fn (OfferUnitPrice $row) => [
                    'product_id' => $row->product_id,
                    'product_name' => optional($row->product)->name,
                    'category_id' => $row->category_id,
                    'size' => $row->size,
                    'unit_price' => (float) $row->unit_price,
                ])->values()->all(),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, Offer $offer)
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        $data = $this->validateOffer($request);

        DB::transaction(function () use ($offer, $data) {
            $offer->update($data['offer']);
            $offer->rules()->each(function (OfferRule $rule) {
                $rule->products()->delete();
                $rule->delete();
            });
            $offer->unitPrices()->delete();

            if (($data['offer']['kind'] ?? Offer::KIND_BUNDLE) === Offer::KIND_UNIT_PRICE) {
                $this->syncUnitPrices($offer, $data['unit_prices']);
            } else {
                $this->syncRules($offer, $data['rules']);
            }
        });

        return redirect()->route('admin.offers.index')->with('success', 'تم تحديث العرض بنجاح');
    }

    public function destroy(Offer $offer)
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        $offer->delete();

        return redirect()->route('admin.offers.index')->with('success', 'تم حذف العرض');
    }

    public function toggle(Offer $offer)
    {
        abort_unless(auth()->user()?->canAny(['offers.view', 'offers.manage']), 403);

        $offer->update(['is_active' => ! $offer->is_active]);

        return back()->with('success', $offer->is_active ? 'تم تفعيل العرض' : 'تم إيقاف العرض');
    }

    private function formOptions(): array
    {
        return [
            'categories' => Category::forProducts()->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()
                ->where('type', 'finished')
                ->published()
                ->orderBy('name')
                ->get(['id', 'name', 'category_id', 'size_variants']),
        ];
    }

    private function validateOffer(Request $request): array
    {
        $kind = $request->input('kind', Offer::KIND_BUNDLE);

        if ($kind === Offer::KIND_UNIT_PRICE) {
            return $this->validateUnitPriceOffer($request);
        }

        return $this->validateBundleOffer($request);
    }

    private function validateBundleOffer(Request $request): array
    {
        $validated = $request->validate([
            'kind' => 'nullable|in:bundle,unit_price',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'offer_price' => 'required|numeric|min:0',
            'is_active' => 'boolean',
            'priority' => 'integer|min:0|max:999',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'rules' => 'required|array|min:1',
            'rules.*.rule_type' => 'required|in:fixed_products,category_pick,product_pick',
            'rules.*.quantity' => 'required|integer|min:1|max:50',
            'rules.*.category_id' => 'nullable|integer|exists:categories,id',
            'rules.*.size' => 'nullable|string|max:64',
            'rules.*.products' => 'nullable|array',
            'rules.*.products.*.product_id' => 'required|integer|exists:products,id',
            'rules.*.products.*.quantity' => 'nullable|integer|min:1|max:50',
            'rules.*.products.*.size' => 'nullable|string|max:64',
        ]);

        foreach ($validated['rules'] as $index => $rule) {
            if ($rule['rule_type'] === Offer::RULE_CATEGORY_PICK && empty($rule['category_id'])) {
                throw ValidationException::withMessages([
                    "rules.{$index}.category_id" => 'يجب اختيار فئة لهذا الشرط.',
                ]);
            }
            if ($rule['rule_type'] === Offer::RULE_CATEGORY_PICK && ! empty($rule['category_id'])) {
                $categorySizes = $this->sizesForCategory((int) $rule['category_id']);
                if (! empty($categorySizes) && empty($rule['size'])) {
                    throw ValidationException::withMessages([
                        "rules.{$index}.size" => 'يجب اختيار حجم لهذا الشرط لأن منتجات الفئة لها أحجام.',
                    ]);
                }
                if (! empty($rule['size']) && ! empty($categorySizes) && ! in_array($rule['size'], $categorySizes, true)) {
                    throw ValidationException::withMessages([
                        "rules.{$index}.size" => 'الحجم المحدد غير متاح لمنتجات هذه الفئة.',
                    ]);
                }
            }
            if (in_array($rule['rule_type'], [Offer::RULE_FIXED_PRODUCTS, Offer::RULE_PRODUCT_PICK], true)
                && empty($rule['products'])) {
                throw ValidationException::withMessages([
                    "rules.{$index}.products" => 'يجب اختيار منتج واحد على الأقل.',
                ]);
            }

            if (in_array($rule['rule_type'], [Offer::RULE_FIXED_PRODUCTS, Offer::RULE_PRODUCT_PICK], true)) {
                foreach ($rule['products'] ?? [] as $productIndex => $productRow) {
                    $product = Product::query()->find($productRow['product_id'] ?? null);
                    if (! $product) {
                        continue;
                    }
                    $availableSizes = $product->available_sizes;
                    if (! empty($availableSizes) && empty($productRow['size'])) {
                        throw ValidationException::withMessages([
                            "rules.{$index}.products.{$productIndex}.size" => 'يجب اختيار حجم للمنتج «'.$product->name.'».',
                        ]);
                    }
                    if (! empty($productRow['size']) && ! empty($availableSizes) && ! in_array($productRow['size'], $availableSizes, true)) {
                        throw ValidationException::withMessages([
                            "rules.{$index}.products.{$productIndex}.size" => 'الحجم المحدد غير متاح لهذا المنتج.',
                        ]);
                    }
                }
            }
        }

        return [
            'offer' => [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'kind' => Offer::KIND_BUNDLE,
                'offer_price' => $validated['offer_price'],
                'min_quantity' => null,
                'category_id' => null,
                'is_active' => $validated['is_active'] ?? true,
                'priority' => $validated['priority'] ?? 0,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
            ],
            'rules' => $validated['rules'],
            'unit_prices' => [],
        ];
    }

    private function validateUnitPriceOffer(Request $request): array
    {
        $validated = $request->validate([
            'kind' => 'required|in:unit_price',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'min_quantity' => 'required|integer|min:2|max:50',
            'is_active' => 'boolean',
            'priority' => 'integer|min:0|max:999',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'unit_prices' => 'required|array|min:1',
            'unit_prices.*.product_id' => 'nullable|integer|exists:products,id',
            'unit_prices.*.category_id' => 'nullable|integer|exists:categories,id',
            'unit_prices.*.size' => 'nullable|string|max:64',
            'unit_prices.*.unit_price' => 'required|numeric|min:0',
        ]);

        $unitPrices = collect($validated['unit_prices'])->map(function ($row) {
            $productId = $row['product_id'] ?? null;
            $categoryId = $row['category_id'] ?? null;

            if (! empty($productId) && ! empty($categoryId)) {
                throw ValidationException::withMessages([
                    'unit_prices' => 'كل صف سعر إما لمنتج أو لفئة، وليس الاثنين معاً.',
                ]);
            }

            return [
                'product_id' => $productId ?: null,
                'category_id' => empty($productId) ? ($categoryId ?: null) : null,
                'size' => $this->normalizeSize($row['size'] ?? null),
                'unit_price' => round((float) $row['unit_price'], 2),
            ];
        })->values();

        $productIds = $unitPrices->pluck('product_id')->filter()->unique()->values()->all();
        $categoryIds = $unitPrices
            ->filter(fn ($row) => empty($row['product_id']))
            ->pluck('category_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $hasProductRows = $productIds !== [];
        $hasCategoryRows = $categoryIds !== [];

        if (! $hasProductRows && ! $hasCategoryRows) {
            throw ValidationException::withMessages([
                'unit_prices' => 'أضف منتجات محددة و/أو فئة واحدة على الأقل مع أسعارها.',
            ]);
        }

        $orphanCategoryRows = $unitPrices->contains(
            fn ($row) => empty($row['product_id']) && empty($row['category_id'])
        );
        if ($orphanCategoryRows) {
            throw ValidationException::withMessages([
                'unit_prices' => 'أسعار الفئة يجب أن ترتبط بفئة محددة.',
            ]);
        }

        foreach ($categoryIds as $categoryId) {
            $this->assertCategoryUnitPricesComplete(
                (int) $categoryId,
                $unitPrices->where('category_id', $categoryId)->whereNull('product_id')->values()->all()
            );
        }

        if ($hasProductRows) {
            $this->assertProductUnitPricesComplete($productIds, $unitPrices->all());
        }

        return [
            'offer' => [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'kind' => Offer::KIND_UNIT_PRICE,
                'offer_price' => null,
                'min_quantity' => (int) $validated['min_quantity'],
                'category_id' => null,
                'is_active' => $validated['is_active'] ?? true,
                'priority' => $validated['priority'] ?? 0,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
            ],
            'rules' => [],
            'unit_prices' => $unitPrices->all(),
        ];
    }

    /**
     * @param  list<int>  $productIds
     * @param  list<array{product_id:?int,size:?string,unit_price:float}>  $unitPrices
     */
    private function assertProductUnitPricesComplete(array $productIds, array $unitPrices): void
    {
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');
        $grouped = collect($unitPrices)->groupBy(fn ($row) => (string) $row['product_id']);

        foreach ($productIds as $productId) {
            $product = $products->get($productId);
            if (! $product) {
                throw ValidationException::withMessages([
                    'unit_prices' => 'أحد المنتجات المحددة غير موجود.',
                ]);
            }

            $rows = $grouped->get((string) $productId, collect());
            $sizes = $product->available_sizes;
            if ($sizes === []) {
                $hasNull = $rows->contains(fn ($row) => empty($row['size']));
                if (! $hasNull) {
                    throw ValidationException::withMessages([
                        'unit_prices' => 'حدد سعر العرض للمنتج «'.$product->name.'».',
                    ]);
                }
                if ($rows->count() !== 1) {
                    throw ValidationException::withMessages([
                        'unit_prices' => 'المنتج «'.$product->name.'» بدون أحجام — سعر واحد فقط.',
                    ]);
                }

                continue;
            }

            foreach ($sizes as $size) {
                $found = $rows->first(fn ($row) => ($row['size'] ?? null) === $size);
                if (! $found) {
                    throw ValidationException::withMessages([
                        'unit_prices' => 'يجب تحديد سعر لكل حجم للمنتج «'.$product->name.'» (ناقص: '.$size.').',
                    ]);
                }
            }

            $extra = $rows->first(fn ($row) => ! in_array($row['size'] ?? null, $sizes, true));
            if ($extra) {
                throw ValidationException::withMessages([
                    'unit_prices' => 'حجم غير صالح للمنتج «'.$product->name.'».',
                ]);
            }
        }
    }

    /**
     * @param  list<array{product_id:?int,size:?string,unit_price:float}>  $unitPrices
     */
    private function assertCategoryUnitPricesComplete(int $categoryId, array $unitPrices): void
    {
        $requiredSizes = $this->sizesForCategory($categoryId);
        $needsNullSize = $this->categoryHasSizelessProducts($categoryId);
        $rows = collect($unitPrices);

        if ($requiredSizes === [] && ! $needsNullSize) {
            $needsNullSize = true;
        }

        foreach ($requiredSizes as $size) {
            $found = $rows->first(fn ($row) => ($row['size'] ?? null) === $size);
            if (! $found) {
                throw ValidationException::withMessages([
                    'unit_prices' => 'يجب تحديد سعر لكل حجم في الفئة (ناقص: '.$size.').',
                ]);
            }
        }

        if ($needsNullSize) {
            $hasNull = $rows->contains(fn ($row) => empty($row['size']));
            if (! $hasNull) {
                throw ValidationException::withMessages([
                    'unit_prices' => 'حدد سعراً للمنتجات بدون حجم في هذه الفئة.',
                ]);
            }
        }
    }

    private function categoryHasSizelessProducts(int $categoryId): bool
    {
        return Product::query()
            ->where('type', 'finished')
            ->where('category_id', $categoryId)
            ->get(['size_variants'])
            ->contains(fn (Product $product) => empty($product->available_sizes));
    }

    private function syncRules(Offer $offer, array $rules): void
    {
        foreach ($rules as $index => $ruleData) {
            $rule = $offer->rules()->create([
                'slot_index' => $index,
                'rule_type' => $ruleData['rule_type'],
                'quantity' => $ruleData['rule_type'] === Offer::RULE_FIXED_PRODUCTS
                    ? collect($ruleData['products'] ?? [])->sum('quantity')
                    : (int) $ruleData['quantity'],
                'category_id' => $ruleData['rule_type'] === Offer::RULE_CATEGORY_PICK
                    ? ($ruleData['category_id'] ?? null)
                    : null,
                'size' => $ruleData['rule_type'] === Offer::RULE_CATEGORY_PICK
                    ? ($this->normalizeSize($ruleData['size'] ?? null))
                    : null,
            ]);

            if (in_array($ruleData['rule_type'], [Offer::RULE_FIXED_PRODUCTS, Offer::RULE_PRODUCT_PICK], true)) {
                foreach ($ruleData['products'] ?? [] as $productRow) {
                    OfferRuleProduct::create([
                        'offer_rule_id' => $rule->id,
                        'product_id' => $productRow['product_id'],
                        'quantity' => $ruleData['rule_type'] === Offer::RULE_PRODUCT_PICK
                            ? 1
                            : (int) ($productRow['quantity'] ?? 1),
                        'size' => $this->normalizeSize($productRow['size'] ?? null),
                    ]);
                }
            }
        }
    }

    /**
     * @param  list<array{product_id:?int,category_id:?int,size:?string,unit_price:float}>  $unitPrices
     */
    private function syncUnitPrices(Offer $offer, array $unitPrices): void
    {
        foreach ($unitPrices as $row) {
            OfferUnitPrice::create([
                'offer_id' => $offer->id,
                'product_id' => $row['product_id'] ?: null,
                'category_id' => empty($row['product_id']) ? ($row['category_id'] ?: null) : null,
                'size' => $this->normalizeSize($row['size'] ?? null),
                'unit_price' => $row['unit_price'],
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function sizesForCategory(int $categoryId): array
    {
        return Product::query()
            ->where('type', 'finished')
            ->where('category_id', $categoryId)
            ->get(['size_variants'])
            ->flatMap(fn (Product $product) => $product->available_sizes)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeSize(mixed $size): ?string
    {
        if ($size === null || $size === '' || $size === false) {
            return null;
        }

        return (string) $size;
    }
}
