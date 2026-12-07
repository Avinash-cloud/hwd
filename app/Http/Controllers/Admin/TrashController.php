<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Blog;
use App\Models\BulkOrderInquiry;
use App\Models\Category;
use App\Models\ContactInquiry;
use App\Models\Coupon;
use App\Models\GalleryItem;
use App\Models\Membership;
use App\Models\MetaTrackingEvent;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Slider;
use App\Models\User;
use App\Models\WaterCollectionLead;
use App\Models\WaterCollectionPackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class TrashController extends Controller
{
    /**
     * Registry of all soft-deletable admin resources.
     *
     * @return array<string, array{label: string, model: class-string<Model>, search: list<string>}>
     */
    public static function registry(): array
    {
        return [
            'orders' => [
                'label' => 'Orders',
                'model' => Order::class,
                'search' => ['order_number', 'guest_email', 'tracking_number'],
            ],
            'batches' => [
                'label' => 'Batches',
                'model' => Batch::class,
                'search' => ['batch_number', 'sourcing_ghat', 'description'],
            ],
            'products' => [
                'label' => 'Products',
                'model' => Product::class,
                'search' => ['name', 'sku', 'slug'],
            ],
            'product_variants' => [
                'label' => 'Product Variants',
                'model' => ProductVariant::class,
                'search' => ['name', 'sku'],
            ],
            'categories' => [
                'label' => 'Categories',
                'model' => Category::class,
                'search' => ['name', 'slug'],
            ],
            'sliders' => [
                'label' => 'Hero Sliders',
                'model' => Slider::class,
                'search' => ['title', 'subtitle'],
            ],
            'blogs' => [
                'label' => 'Blogs & Articles',
                'model' => Blog::class,
                'search' => ['title', 'author_name', 'category'],
            ],
            'gallery' => [
                'label' => 'Sacred Gallery',
                'model' => GalleryItem::class,
                'search' => ['title', 'location', 'category'],
            ],
            'memberships' => [
                'label' => 'Memberships',
                'model' => Membership::class,
                'search' => ['invoice_number', 'payment_id', 'payment_method'],
            ],
            'coupons' => [
                'label' => 'Coupons',
                'model' => Coupon::class,
                'search' => ['code', 'name'],
            ],
            'contact_inquiries' => [
                'label' => 'Contact Inquiries',
                'model' => ContactInquiry::class,
                'search' => ['name', 'email', 'subject'],
            ],
            'bulk_inquiries' => [
                'label' => 'Bulk Inquiries',
                'model' => BulkOrderInquiry::class,
                'search' => ['name', 'email', 'phone', 'product_name'],
            ],
            'water_leads' => [
                'label' => 'Water Collection Leads',
                'model' => WaterCollectionLead::class,
                'search' => ['lead_number', 'name', 'mobile', 'hotel_or_dharamshala'],
            ],
            'water_packages' => [
                'label' => 'Water Packages',
                'model' => WaterCollectionPackage::class,
                'search' => ['name', 'container_type'],
            ],
            'reviews' => [
                'label' => 'Product Reviews',
                'model' => Review::class,
                'search' => ['title', 'comment'],
            ],
            'meta_events' => [
                'label' => 'Meta CAPI Events',
                'model' => MetaTrackingEvent::class,
                'search' => ['event_id', 'event_name', 'fbtrace_id'],
            ],
            'users' => [
                'label' => 'Users & Admin Staff',
                'model' => User::class,
                'search' => ['name', 'email', 'phone'],
            ],
        ];
    }

    /**
     * Count all currently soft-deleted records across admin tables.
     */
    public static function totalTrashedCount(): int
    {
        $total = 0;

        foreach (static::registry() as $config) {
            $modelClass = $config['model'];
            if (! static::modelHasSoftDeletesTable($modelClass)) {
                continue;
            }
            $total += $modelClass::onlyTrashed()->count();
        }

        return $total;
    }

    /**
     * Display soft-deleted records across all admin resources with filtering and search.
     */
    public function index(Request $request): View
    {
        $registry = static::registry();
        $currentType = (string) $request->get('type', 'all');
        if ($currentType !== 'all' && ! array_key_exists($currentType, $registry)) {
            $currentType = 'all';
        }

        $search = trim((string) $request->get('search', ''));
        $counts = ['all' => 0];
        $items = collect();

        foreach ($registry as $key => $config) {
            $modelClass = $config['model'];
            if (! static::modelHasSoftDeletesTable($modelClass)) {
                $counts[$key] = 0;

                continue;
            }

            $typeCount = $modelClass::onlyTrashed()->count();
            $counts[$key] = $typeCount;
            $counts['all'] += $typeCount;

            if ($currentType !== 'all' && $currentType !== $key) {
                continue;
            }

            $query = $modelClass::onlyTrashed()->latest('deleted_at');
            if ($search !== '') {
                $searchColumns = $config['search'];
                $query->where(function ($q) use ($searchColumns, $search): void {
                    foreach ($searchColumns as $index => $column) {
                        if ($index === 0) {
                            $q->where($column, 'like', "%{$search}%");
                        } else {
                            $q->orWhere($column, 'like', "%{$search}%");
                        }
                    }
                });
            }

            $records = $query->get();
            foreach ($records as $record) {
                $items->push($this->presentRecord($key, $config['label'], $record));
            }
        }

        $sorted = $items->sortByDesc('deleted_at_timestamp')->values();
        $perPage = 20;
        $page = max(1, (int) $request->integer('page', 1));
        $paginated = new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.trash.index', [
            'items' => $paginated,
            'counts' => $counts,
            'registry' => $registry,
            'currentType' => $currentType,
            'search' => $search,
        ]);
    }

    /**
     * Restore a single soft-deleted record from the database.
     */
    public function restore(string $type, int $id): RedirectResponse
    {
        $config = $this->resolveResource($type);
        $modelClass = $config['model'];
        $record = $modelClass::onlyTrashed()->findOrFail($id);

        $record->restore();
        $this->afterRestore($record);

        $presentation = $this->presentRecord($type, $config['label'], $record);

        return back()->with(
            'success',
            "{$config['label']} record '{$presentation['title']}' restored successfully."
        );
    }

    /**
     * Restore all soft-deleted records for a given type (or across all types).
     */
    public function restoreAll(Request $request): RedirectResponse
    {
        $type = (string) $request->input('type', 'all');
        $registry = static::registry();
        $targetKeys = ($type !== 'all' && array_key_exists($type, $registry))
            ? [$type]
            : array_keys($registry);

        $restoredCount = 0;

        foreach ($targetKeys as $key) {
            $modelClass = $registry[$key]['model'];
            if (! static::modelHasSoftDeletesTable($modelClass)) {
                continue;
            }

            $records = $modelClass::onlyTrashed()->get();
            foreach ($records as $record) {
                $record->restore();
                $this->afterRestore($record);
                $restoredCount++;
            }
        }

        return back()->with(
            'success',
            "Restored {$restoredCount} deleted record(s) from Trash."
        );
    }

    /**
     * Permanently remove a soft-deleted record from the database and clean up stored media.
     */
    public function forceDelete(Request $request, string $type, int $id): RedirectResponse
    {
        $config = $this->resolveResource($type);
        $modelClass = $config['model'];
        $record = $modelClass::onlyTrashed()->findOrFail($id);

        if ($record instanceof User && $request->user()?->id === $record->id) {
            return back()->with('error', 'You cannot permanently delete your own administrative account.');
        }

        $presentation = $this->presentRecord($type, $config['label'], $record);
        $this->performForceDelete($record);

        return back()->with(
            'success',
            "{$config['label']} record '{$presentation['title']}' permanently deleted."
        );
    }

    /**
     * Permanently purge all soft-deleted records for a given type (or all types).
     */
    public function empty(Request $request): RedirectResponse
    {
        $type = (string) $request->input('type', 'all');
        $registry = static::registry();
        $targetKeys = ($type !== 'all' && array_key_exists($type, $registry))
            ? [$type]
            : array_keys($registry);

        $deletedCount = 0;

        foreach ($targetKeys as $key) {
            $modelClass = $registry[$key]['model'];
            if (! static::modelHasSoftDeletesTable($modelClass)) {
                continue;
            }

            $records = $modelClass::onlyTrashed()->get();
            foreach ($records as $record) {
                if ($record instanceof User && $request->user()?->id === $record->id) {
                    continue;
                }
                $this->performForceDelete($record);
                $deletedCount++;
            }
        }

        return back()->with(
            'success',
            "Permanently deleted {$deletedCount} record(s) from Trash."
        );
    }

    /**
     * Resolve resource metadata or abort with 404.
     *
     * @return array{label: string, model: class-string<Model>, search: list<string>}
     */
    protected function resolveResource(string $type): array
    {
        $registry = static::registry();
        if (! array_key_exists($type, $registry)) {
            abort(404);
        }

        $config = $registry[$type];
        if (! static::modelHasSoftDeletesTable($config['model'])) {
            abort(404);
        }

        return $config;
    }

    /**
     * Check whether the model's table exists and contains a deleted_at column.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected static function modelHasSoftDeletesTable(string $modelClass): bool
    {
        try {
            $table = (new $modelClass)->getTable();

            return Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Run domain side effects after restoring a record.
     */
    protected function afterRestore(Model $record): void
    {
        if ($record instanceof Review) {
            $record->product?->recalculateRating();
        }
    }

    /**
     * Clean up stored media / pivot relations and permanently delete a trashed model.
     */
    protected function performForceDelete(Model $record): void
    {
        if ($record instanceof Batch) {
            $this->deletePublicFile($record->image);
            if (is_array($record->gallery)) {
                foreach ($record->gallery as $item) {
                    $this->deletePublicFile(is_string($item) ? $item : null);
                }
            }
            $this->deletePublicFile($record->lab_certificate_path);
        } elseif ($record instanceof Category) {
            $record->children()->withTrashed()->update(['parent_id' => null]);
            $this->deletePublicFile($record->image);
        } elseif ($record instanceof Product) {
            $this->deletePublicFile($record->image);
            if (is_array($record->gallery)) {
                foreach ($record->gallery as $item) {
                    $this->deletePublicFile(is_string($item) ? $item : null);
                }
            }
            $this->deletePublicFile($record->video_url);
            if (Product::hasCategoryProductTable()) {
                $record->categories()->detach();
            }
        } elseif ($record instanceof Blog || $record instanceof GalleryItem) {
            $this->deletePublicFile($record->image);
        } elseif ($record instanceof Slider) {
            $this->deletePublicFile($record->image);
            $this->deletePublicFile($record->tablet_image);
            $this->deletePublicFile($record->mobile_image);
            $this->deletePublicFile($record->right_image);
            $this->deletePublicFile($record->video_file);
        } elseif ($record instanceof User) {
            $record->roles()->detach();
        }

        $record->forceDelete();
    }

    /**
     * Delete a file stored on the public disk when applicable.
     */
    protected function deletePublicFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $trimmed = trim($path);
        if (
            $trimmed !== ''
            && ! str_starts_with($trimmed, 'http://')
            && ! str_starts_with($trimmed, 'https://')
            && ! str_starts_with($trimmed, '/')
            && Storage::disk('public')->exists($trimmed)
        ) {
            Storage::disk('public')->delete($trimmed);
        }
    }

    /**
     * Format a trashed model into a uniform array for the Trash view.
     *
     * @return array{type: string, label: string, id: int, title: string, subtitle: string, deleted_at: mixed, deleted_at_timestamp: int}
     */
    protected function presentRecord(string $type, string $label, Model $record): array
    {
        [$title, $subtitle] = match (true) {
            $record instanceof Order => [
                "#{$record->order_number}",
                trim(($record->customer_name ?? 'Devotee').' · ₹'.number_format((float) $record->total_amount, 2)),
            ],
            $record instanceof Batch => [
                "Batch #{$record->batch_number}",
                (string) $record->sourcing_ghat,
            ],
            $record instanceof Product => [
                (string) $record->name,
                trim(($record->sku ? "SKU: {$record->sku} · " : '').'₹'.number_format((float) $record->price, 2)),
            ],
            $record instanceof ProductVariant => [
                (string) $record->name,
                trim(($record->sku ? "SKU: {$record->sku} · " : '').'₹'.number_format((float) $record->price, 2)),
            ],
            $record instanceof Category => [
                (string) $record->name,
                "Slug: {$record->slug}",
            ],
            $record instanceof Slider => [
                strip_tags((string) ($record->title ?: "Slide #{$record->id}")),
                (string) ($record->subtitle ?: ucfirst((string) $record->media_type).' slide'),
            ],
            $record instanceof Blog => [
                (string) $record->title,
                "{$record->category} · {$record->author_name}",
            ],
            $record instanceof GalleryItem => [
                (string) $record->title,
                "{$record->category} · {$record->location}",
            ],
            $record instanceof Membership => [
                $record->resolved_invoice_number,
                trim(($record->user?->name ?? "User #{$record->user_id}").' · ₹'.number_format((float) $record->fee_paid, 2)),
            ],
            $record instanceof Coupon => [
                (string) $record->code,
                (string) ($record->name ?: ucfirst((string) $record->discount_type)),
            ],
            $record instanceof ContactInquiry => [
                (string) ($record->subject ?: "Inquiry #{$record->id}"),
                "{$record->name} ({$record->email})",
            ],
            $record instanceof BulkOrderInquiry => [
                "{$record->product_name} ({$record->quantity} units)",
                "{$record->name} · {$record->phone}",
            ],
            $record instanceof WaterCollectionLead => [
                "#{$record->lead_number}",
                "{$record->name} · {$record->hotel_or_dharamshala}",
            ],
            $record instanceof WaterCollectionPackage => [
                (string) $record->name,
                "{$record->quantity_litres} {$record->unit} · ₹".number_format((float) $record->price, 2),
            ],
            $record instanceof Review => [
                (string) ($record->title ?: "Review #{$record->id} ({$record->rating}/5)"),
                trim(($record->user?->name ?? "User #{$record->user_id}").' · '.($record->product?->name ?? "Product #{$record->product_id}")),
            ],
            $record instanceof MetaTrackingEvent => [
                "{$record->event_name} ({$record->event_id})",
                strtoupper((string) $record->status),
            ],
            $record instanceof User => [
                "{$record->name} (".($record->is_admin ? 'Admin' : 'Customer').')',
                (string) $record->email,
            ],
            default => [
                "#{$record->getKey()}",
                $label,
            ],
        };

        return [
            'type' => $type,
            'label' => $label,
            'id' => (int) $record->getKey(),
            'title' => $title,
            'subtitle' => $subtitle,
            'deleted_at' => $record->deleted_at,
            'deleted_at_timestamp' => $record->deleted_at ? (int) $record->deleted_at->timestamp : 0,
        ];
    }
}
