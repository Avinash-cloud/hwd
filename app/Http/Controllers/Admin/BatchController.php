<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Services\InventoryService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BatchController extends Controller
{
    public function __construct(
        protected QrCodeService $qrCodeService,
        protected InventoryService $inventoryService
    ) {}

    /**
     * Display consecrated batches with search, status tabs, filtering, and sorting.
     */
    public function index(Request $request): View
    {
        $query = Batch::withCount(['products', 'orders']);

        $currentStatus = $request->get('status', 'all');
        if ($currentStatus && $currentStatus !== 'all' && array_key_exists($currentStatus, Batch::statuses())) {
            $query->where('status', $currentStatus);
        } else {
            $currentStatus = 'all';
        }

        if ($search = trim((string) $request->get('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('batch_number', 'like', "%{$search}%")
                    ->orWhere('sourcing_ghat', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('purity_notes', 'like', "%{$search}%");
            });
        }

        $certificateFilter = $request->get('certificate');
        if ($certificateFilter === 'with') {
            $query->whereNotNull('lab_certificate_path')->where('lab_certificate_path', '!=', '');
        } elseif ($certificateFilter === 'without') {
            $query->where(function ($q): void {
                $q->whereNull('lab_certificate_path')->orWhere('lab_certificate_path', '');
            });
        }

        $sort = $request->get('sort', 'collection_desc');
        match ($sort) {
            'collection_asc' => $query->orderBy('collection_date')->orderBy('id'),
            'packaging_desc' => $query->orderByDesc('packaging_date')->orderByDesc('id'),
            'orders_desc' => $query->orderByDesc('orders_count')->orderByDesc('collection_date'),
            'batch_number' => $query->orderBy('batch_number'),
            default => $query->latest('collection_date')->latest('id'),
        };

        $batches = $query->paginate(15)->withQueryString();

        $counts = [
            'all' => Batch::count(),
            'ready' => Batch::where('status', Batch::STATUS_READY)->count(),
            'dispatched' => Batch::where('status', Batch::STATUS_DISPATCHED)->count(),
            'archived' => Batch::where('status', Batch::STATUS_ARCHIVED)->count(),
        ];

        $activeCheckoutBatchId = Batch::activeCheckoutBatchId();
        $statuses = Batch::statuses();

        return view('admin.batches.index', compact(
            'batches',
            'counts',
            'currentStatus',
            'activeCheckoutBatchId',
            'statuses'
        ));
    }

    /**
     * Show the form for recording a new consecrated batch (with optional clone source).
     */
    public function create(Request $request): View
    {
        $cloneBatch = null;
        if ($request->filled('clone')) {
            $cloneBatch = Batch::find($request->integer('clone'));
        }

        $suggestedBatchNumber = Batch::generateNextBatchNumber();
        $defaultGhat = SiteSetting::get('ghat_location_default', 'Sacred Ganga Ghat, Haridwar, Uttarakhand');
        $statuses = Batch::statuses();

        return view('admin.batches.create', compact(
            'cloneBatch',
            'suggestedBatchNumber',
            'defaultGhat',
            'statuses'
        ));
    }

    /**
     * Store a newly consecrated batch in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateBatch($request);
        $data = $this->prepareBatchData($request, $validated);

        $batch = Batch::create($data);

        return redirect()->route('admin.batches.index')->with(
            'success',
            "Sacred Gangajal Batch {$batch->batch_number} created."
        );
    }

    /**
     * Display detailed batch provenance, QR label tools, linked products, and linked orders.
     */
    public function show(Batch $batch): View
    {
        $batch->loadCount(['products', 'orders']);

        $orders = $batch->orders()
            ->with(['user', 'items'])
            ->latest()
            ->paginate(10, ['*'], 'orders_page')
            ->withQueryString();

        $products = $batch->products()
            ->with('category')
            ->latest('id')
            ->get();

        $availableProducts = Product::where(function ($q) use ($batch): void {
            $q->whereNull('batch_id')->orWhere('batch_id', '!=', $batch->id);
        })
            ->orderByDesc('is_gangajal')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'batch_id', 'is_gangajal', 'volume_ml']);

        $availableOrders = Order::with('user')
            ->where(function ($q) use ($batch): void {
                $q->whereNull('batch_id')->orWhere('batch_id', '!=', $batch->id);
            })
            ->where('order_status', '!=', 'cancelled')
            ->latest()
            ->limit(50)
            ->get(['id', 'order_number', 'user_id', 'order_status', 'batch_id', 'shipping_address', 'created_at']);

        $verificationUrl = $batch->verification_url;
        $qrSvg = $this->qrCodeService->renderSvg($verificationUrl);
        $isActiveCheckoutBatch = Batch::activeCheckoutBatchId() === $batch->id;
        $statuses = Batch::statuses();

        return view('admin.batches.show', compact(
            'batch',
            'orders',
            'products',
            'availableProducts',
            'availableOrders',
            'verificationUrl',
            'qrSvg',
            'isActiveCheckoutBatch',
            'statuses'
        ));
    }

    /**
     * Show the form for editing an existing consecrated batch.
     */
    public function edit(Batch $batch): View
    {
        $batch->loadCount(['products', 'orders']);
        $isActiveCheckoutBatch = Batch::activeCheckoutBatchId() === $batch->id;
        $statuses = Batch::statuses();

        return view('admin.batches.edit', compact('batch', 'isActiveCheckoutBatch', 'statuses'));
    }

    /**
     * Update an existing consecrated batch in storage.
     */
    public function update(Request $request, Batch $batch): RedirectResponse
    {
        $validated = $this->validateBatch($request, $batch);
        $data = $this->prepareBatchData($request, $validated, $batch);

        $batch->update($data);

        return redirect()->route('admin.batches.index')->with(
            'success',
            "Batch {$batch->batch_number} updated successfully."
        );
    }

    /**
     * Soft-delete a batch so it can be restored later without breaking historical orders/products.
     */
    public function destroy(Batch $batch): RedirectResponse
    {
        $batchNumber = $batch->batch_number;
        $batch->delete();

        return redirect()->route('admin.batches.index')->with(
            'success',
            "Batch {$batchNumber} moved to Trash and can be restored anytime."
        );
    }

    /**
     * Quickly update the status of a single batch.
     */
    public function updateStatus(Request $request, Batch $batch): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Batch::statuses()))],
        ]);

        $batch->update(['status' => $validated['status']]);

        return back()->with(
            'success',
            "Batch {$batch->batch_number} status updated to {$batch->status_label}."
        );
    }

    /**
     * Apply bulk status updates or soft deletions to selected batches.
     */
    public function bulkUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'batch_ids' => ['required', 'array', 'min:1'],
            'batch_ids.*' => ['exists:batches,id'],
            'bulk_action' => ['required', Rule::in(['mark_ready', 'mark_dispatched', 'mark_archived', 'delete'])],
        ]);

        $batchIds = $validated['batch_ids'];
        $action = $validated['bulk_action'];

        if ($action === 'delete') {
            $batches = Batch::whereIn('id', $batchIds)->get();
            $deleted = 0;

            foreach ($batches as $batch) {
                $batch->delete();
                $deleted++;
            }

            return back()->with(
                'success',
                "Moved {$deleted} batch(es) to Trash. You can restore them anytime."
            );
        }

        $targetStatus = match ($action) {
            'mark_ready' => Batch::STATUS_READY,
            'mark_dispatched' => Batch::STATUS_DISPATCHED,
            'mark_archived' => Batch::STATUS_ARCHIVED,
        };

        $updated = Batch::whereIn('id', $batchIds)->update(['status' => $targetStatus]);

        return back()->with(
            'success',
            "Updated {$updated} batch(es) to ".(Batch::statuses()[$targetStatus] ?? $targetStatus).'.'
        );
    }

    /**
     * Assign one or more existing orders to this batch.
     */
    public function assignOrders(Request $request, Batch $batch): RedirectResponse
    {
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['exists:orders,id'],
            'mark_batched' => ['nullable', 'boolean'],
        ]);

        $orders = Order::with('items.product')->whereIn('id', $validated['order_ids'])->get();
        $markBatched = $request->boolean('mark_batched');

        foreach ($orders as $order) {
            $updates = ['batch_id' => $batch->id];
            if ($markBatched && in_array($order->order_status, ['new', 'placed', 'confirmed'], true)) {
                $this->inventoryService->syncStatus($order, 'batched');
                $updates['order_status'] = 'batched';
            }
            $order->update($updates);
        }

        return back()->with(
            'success',
            $orders->count()." order(s) assigned to batch {$batch->batch_number}."
        );
    }

    /**
     * Unlink an order from this batch.
     */
    public function unlinkOrder(Batch $batch, Order $order): RedirectResponse
    {
        if ($order->batch_id !== $batch->id) {
            abort(404);
        }

        $order->update(['batch_id' => null]);

        return back()->with('success', "Order #{$order->order_number} unlinked from batch {$batch->batch_number}.");
    }

    /**
     * Assign one or more products to this batch.
     */
    public function assignProducts(Request $request, Batch $batch): RedirectResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['exists:products,id'],
        ]);

        $count = Product::whereIn('id', $validated['product_ids'])->update(['batch_id' => $batch->id]);

        return back()->with('success', "{$count} product(s) assigned to batch {$batch->batch_number}.");
    }

    /**
     * Unlink a product from this batch.
     */
    public function unlinkProduct(Batch $batch, Product $product): RedirectResponse
    {
        if ($product->batch_id !== $batch->id) {
            abort(404);
        }

        $product->update(['batch_id' => null]);

        return back()->with('success', "Product '{$product->name}' unlinked from batch {$batch->batch_number}.");
    }

    /**
     * Download the public traceability QR code for this batch as an SVG file.
     */
    public function downloadQr(Batch $batch): Response
    {
        $svg = $this->qrCodeService->renderRawSvg($batch->verification_url);
        $filename = 'batch-'.Str::slug($batch->batch_number).'-qr.svg';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Show a printable QR verification label for bottles or cartons of this batch.
     */
    public function printQrLabel(Batch $batch): View
    {
        $verificationUrl = $batch->verification_url;
        $qrSvg = $this->qrCodeService->renderSvg($verificationUrl);

        return view('admin.batches.qr-label', compact('batch', 'verificationUrl', 'qrSvg'));
    }

    /**
     * Validate request input for creating or updating a batch.
     *
     * @return array<string, mixed>
     */
    protected function validateBatch(Request $request, ?Batch $batch = null): array
    {
        if ($request->filled('batch_number')) {
            $request->merge(['batch_number' => trim((string) $request->input('batch_number'))]);
        }

        return $request->validate([
            'batch_number' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9\-_.]+$/',
                Rule::unique('batches', 'batch_number')->ignore($batch?->id),
            ],
            'sourcing_ghat' => ['required', 'string', 'max:255'],
            'collection_date' => ['required', 'date'],
            'packaging_date' => ['required', 'date', 'after_or_equal:collection_date'],
            'description' => ['nullable', 'string'],
            'purity_notes' => ['nullable', 'string'],
            'lab_certificate_file' => ['nullable', 'file', 'mimes:pdf,jpeg,png,jpg,webp', 'max:10240'],
            'lab_certificate_path' => ['nullable', 'string', 'max:500'],
            'remove_lab_certificate' => ['nullable', 'boolean'],
            'image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:5120'],
            'image_url' => ['nullable', 'string', 'max:1000'],
            'remove_image' => ['nullable', 'boolean'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'status' => ['required', Rule::in(array_keys(Batch::statuses()))],
        ], [
            'batch_number.regex' => 'Batch code may only contain letters, numbers, hyphens, underscores, and dots.',
            'packaging_date.after_or_equal' => 'Packaging / seal date must be on or after the water collection date.',
        ]);
    }

    /**
     * Process file uploads, removals, and normalize payload for persistence.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function prepareBatchData(Request $request, array $validated, ?Batch $existing = null): array
    {
        // Lab certificate handling
        if ($existing && $request->boolean('remove_lab_certificate')) {
            if (Batch::isPublicDiskPath($existing->lab_certificate_path)) {
                Storage::disk('public')->delete($existing->lab_certificate_path);
            }
            $validated['lab_certificate_path'] = null;
        } elseif ($request->hasFile('lab_certificate_file')) {
            if ($existing && Batch::isPublicDiskPath($existing->lab_certificate_path)) {
                Storage::disk('public')->delete($existing->lab_certificate_path);
            }
            $validated['lab_certificate_path'] = $request->file('lab_certificate_file')->store('batches/certificates', 'public');
        } elseif (array_key_exists('lab_certificate_path', $validated)) {
            $certPath = trim((string) ($validated['lab_certificate_path'] ?? ''));
            if ($certPath !== '') {
                if ($existing && Batch::isPublicDiskPath($existing->lab_certificate_path) && $existing->lab_certificate_path !== $certPath) {
                    Storage::disk('public')->delete($existing->lab_certificate_path);
                }
                $validated['lab_certificate_path'] = $certPath;
            } elseif (! $existing) {
                $validated['lab_certificate_path'] = null;
            } else {
                unset($validated['lab_certificate_path']);
            }
        }

        // Batch cover / ghat photo handling
        if ($existing && $request->boolean('remove_image')) {
            if (Batch::isPublicDiskPath($existing->image)) {
                Storage::disk('public')->delete($existing->image);
            }
            $validated['image'] = null;
        } elseif ($request->hasFile('image_file')) {
            if ($existing && Batch::isPublicDiskPath($existing->image)) {
                Storage::disk('public')->delete($existing->image);
            }
            $validated['image'] = $request->file('image_file')->store('batches/images', 'public');
        } elseif (! empty($validated['image_url']) && ! str_starts_with(trim((string) $validated['image_url']), 'blob:')) {
            $imageUrl = trim((string) $validated['image_url']);
            if ($existing && Batch::isPublicDiskPath($existing->image) && $existing->image !== $imageUrl) {
                Storage::disk('public')->delete($existing->image);
            }
            $validated['image'] = $imageUrl;
        }

        unset(
            $validated['lab_certificate_file'],
            $validated['remove_lab_certificate'],
            $validated['image_file'],
            $validated['image_url'],
            $validated['remove_image']
        );

        return $validated;
    }

    /**
     * Delete locally stored batch image and certificate files if present.
     */
    protected function deleteStoredMedia(Batch $batch): void
    {
        if (Batch::isPublicDiskPath($batch->image)) {
            Storage::disk('public')->delete($batch->image);
        }

        if (Batch::isPublicDiskPath($batch->lab_certificate_path)) {
            Storage::disk('public')->delete($batch->lab_certificate_path);
        }
    }
}
