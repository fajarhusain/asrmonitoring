<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ReorderRequest;
use App\Models\ReorderSupplier;
use App\Models\ReorderSupplierProduct;
use App\Services\AuditLogger;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ReorderRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isAsr() || ($user->role === Role::Manager && $user->kdmp_id), 403);
        $orders = ReorderRequest::with(['kdmp.kecamatan', 'manager', 'items'])
            ->when($user->role === Role::Manager, fn ($q) => $q->where('kdmp_id', $user->kdmp_id))
            ->when($user->isAsr() && $user->role !== Role::SuperAdmin, fn ($q) => $q->whereHas('kdmp', fn ($k) => $k->whereIn('kecamatan_id', $user->kecamatans()->select('kecamatans.id'))))
            ->latest('id')->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'kdmp' => $o->kdmp->name,
                'kecamatan' => $o->kdmp->kecamatan->name,
                'manager' => $o->manager->name,
                'supplier_name' => $o->supplier_name,
                'reason' => $o->reason,
                'status' => $o->status,
                'po_number' => $o->po_number,
                'received_at' => $o->received_at?->format('Y-m-d\TH:i'),
                'verification_note' => $o->verification_note,
                'wms_reference' => $o->wms_reference,
                'wms_entered_at' => $o->wms_entered_at?->format('Y-m-d H:i'),
                'created_at' => $o->created_at->format('Y-m-d H:i'),
                'items' => $o->items->map(fn ($i) => ['id' => $i->id, 'product_name' => $i->product_name, 'sku' => $i->sku, 'quantity_requested' => $i->quantity_requested,
                    'quantity_received' => $i->quantity_received, 'unit' => $i->unit])->values(),
            ])->values();

        return Inertia::render('Reorders/Index', [
            'orders' => $orders,
            'suppliers' => ReorderSupplier::with(['creator', 'products.creator'])->orderBy('name')->get()->map(fn ($supplier) => [
                'id' => $supplier->id, 'name' => $supplier->name, 'is_active' => $supplier->is_active,
                'created_by' => $supplier->creator?->name, 'created_at' => $supplier->created_at->format('Y-m-d H:i'),
                'products' => $supplier->products->map(fn ($product) => ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'unit' => $product->unit,
                    'is_active' => $product->is_active, 'created_by' => $product->creator?->name])->values(),
            ])->values(),
            'isManager' => $user->role === Role::Manager,
            'isAsr' => $user->isAsr(),
            'maxItems' => 30,
        ]);
    }

    public function store(Request $request, Notifier $notifier, AuditLogger $audit)
    {
        abort_unless($request->user()->role === Role::Manager && $request->user()->kdmp_id, 403);
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:reorder_suppliers,id'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer', 'exists:reorder_supplier_products,id'],
            'items.*.quantity_requested' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);
        $supplier = ReorderSupplier::whereKey($data['supplier_id'])->where('is_active', true)->first();
        if (! $supplier) {
            throw ValidationException::withMessages(['supplier_id' => 'Supplier ini sudah tidak aktif. Pilih supplier aktif dari daftar ASR.']);
        }

        $products = ReorderSupplierProduct::where('supplier_id', $supplier->id)->where('is_active', true)->whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
        if ($products->count() !== count($data['items'])) {
            throw ValidationException::withMessages(['items' => 'Pilih produk aktif milik supplier yang dipilih.']);
        }
        $order = DB::transaction(function () use ($request, $data, $supplier, $products, $audit) {
            $order = ReorderRequest::create([
                'kdmp_id' => $request->user()->kdmp_id,
                'manager_id' => $request->user()->id,
                'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
                'reason' => $data['reason'] ?? null,
                'status' => 'requested',
            ]);
            foreach ($data['items'] as $item) {
                $product = $products[$item['product_id']];
                $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku,
                    'unit' => $product->unit, 'quantity_requested' => $item['quantity_requested']]);
            }
            $audit->log('repeat_order.diajukan', $order, null, ['supplier' => $order->supplier_name, 'items' => count($data['items'])]);

            return $order;
        });

        $notifier->asr('reorder', 'Repeat order menunggu verifikasi', $request->user()->kdmp->name.' mengajukan repeat order dari '.$order->supplier_name.'.', route('reorders.index', [], false), $request->user()->kdmp->kecamatan_id);

        return back()->with('success', 'Permintaan repeat order dikirim ke ASR.');
    }

    public function storeSupplier(Request $request, AuditLogger $audit)
    {
        abort_unless($request->user()->isAsr(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:200', 'unique:reorder_suppliers,name']]);
        $supplier = ReorderSupplier::create(['name' => trim($data['name']), 'created_by' => $request->user()->id]);
        $audit->log('repeat_order.supplier.ditambahkan', $supplier, null, ['name' => $supplier->name]);

        return back()->with('success', 'Supplier ditambahkan ke daftar pilihan manajer.');
    }

    public function setSupplierActive(Request $request, ReorderSupplier $supplier, AuditLogger $audit)
    {
        abort_unless($request->user()->isAsr(), 403);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $before = ['is_active' => $supplier->is_active];
        $supplier->update(['is_active' => $data['is_active']]);
        $audit->log('repeat_order.supplier.status', $supplier, $before, ['is_active' => $supplier->is_active]);

        return back()->with('success', $supplier->is_active ? 'Supplier diaktifkan.' : 'Supplier dinonaktifkan.');
    }

    public function storeSupplierProduct(Request $request, ReorderSupplier $supplier, AuditLogger $audit)
    {
        abort_unless($request->user()->isAsr(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200', Rule::unique('reorder_supplier_products')->where('supplier_id', $supplier->id)],
            'sku' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:40'],
        ]);
        $product = $supplier->products()->create([...$data, 'created_by' => $request->user()->id]);
        $audit->log('repeat_order.produk.ditambahkan', $product, null, ['supplier' => $supplier->name, 'name' => $product->name]);

        return back()->with('success', 'Produk ditambahkan ke katalog supplier.');
    }

    public function updateSupplierProduct(Request $request, ReorderSupplierProduct $product, AuditLogger $audit)
    {
        abort_unless($request->user()->isAsr(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200', Rule::unique('reorder_supplier_products')->where('supplier_id', $product->supplier_id)->ignore($product->id)],
            'sku' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:40'],
        ]);
        $before = $product->only(['name', 'sku', 'unit']);
        $product->update($data);
        $audit->log('repeat_order.produk.diperbarui', $product, $before, $product->only(['name', 'sku', 'unit']));

        return back()->with('success', 'Produk supplier diperbarui.');
    }

    public function setSupplierProductActive(Request $request, ReorderSupplierProduct $product, AuditLogger $audit)
    {
        abort_unless($request->user()->isAsr(), 403);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $before = ['is_active' => $product->is_active];
        $product->update(['is_active' => $data['is_active']]);
        $audit->log('repeat_order.produk.status', $product, $before, ['is_active' => $product->is_active]);

        return back()->with('success', $product->is_active ? 'Produk diaktifkan.' : 'Produk dinonaktifkan.');
    }

    public function updateSupplier(Request $request, ReorderSupplier $supplier, AuditLogger $audit)
    {
        abort_unless($request->user()->isAsr(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:200', 'unique:reorder_suppliers,name,'.$supplier->id]]);
        $before = ['name' => $supplier->name];
        $supplier->update(['name' => trim($data['name'])]);
        $audit->log('repeat_order.supplier.diperbarui', $supplier, $before, ['name' => $supplier->name]);

        return back()->with('success', 'Nama supplier diperbarui.');
    }

    public function decideRequest(Request $request, ReorderRequest $order, Notifier $notifier, AuditLogger $audit)
    {
        $this->authorizeAsr($request, $order);
        abort_unless($order->status === 'requested', 409, 'Permintaan ini sudah diproses.');
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);
        $order->update([
            'status' => $data['decision'],
            'request_verified_by' => $request->user()->id,
            'request_verified_at' => now(),
            'verification_note' => $data['note'] ?? null,
        ]);
        $audit->log('repeat_order.'.$data['decision'], $order, ['status' => 'requested'], ['status' => $data['decision'], 'note' => $data['note'] ?? null]);
        $notifier->managers($order->kdmp_id, 'reorder', $data['decision'] === 'approved' ? 'Repeat order disetujui' : 'Repeat order perlu diperbaiki', $order->supplier_name.($data['note'] ?? '' ? '. '.$data['note'] : ''), route('reorders.index', [], false));

        return back()->with('success', $data['decision'] === 'approved' ? 'Repeat order disetujui.' : 'Permintaan repeat order ditolak.');
    }

    public function reportArrival(Request $request, ReorderRequest $order, Notifier $notifier, AuditLogger $audit)
    {
        $this->authorizeManager($request, $order);
        abort_unless(in_array($order->status, ['approved', 'needs_revision'], true), 409, 'Barang hanya bisa dilaporkan tiba setelah repeat order disetujui.');
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'received_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:reorder_request_items,id'],
            'items.*.quantity_received' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($order, $data, $audit) {
            $items = $order->items()->get()->keyBy('id');
            foreach ($data['items'] as $item) {
                if (! $items->has($item['id'])) {
                    throw ValidationException::withMessages(['items' => 'Ada barang yang bukan bagian dari repeat order ini.']);
                }
                $items[$item['id']]->update(['quantity_received' => $item['quantity_received']]);
            }
            $before = ['status' => $order->status, 'po_number' => $order->po_number];
            $order->update(['po_number' => $data['po_number'], 'received_at' => $data['received_at'], 'status' => 'received', 'verification_note' => null]);
            $audit->log('repeat_order.barang_tiba', $order, $before, ['status' => 'received', 'po_number' => $order->po_number]);
        });
        $notifier->asr('reorder', 'Barang repeat order dilaporkan tiba', $order->kdmp->name.' melaporkan PO '.$order->po_number.' dari '.$order->supplier_name.' telah tiba.', route('reorders.index', [], false), $order->kdmp->kecamatan_id);

        return back()->with('success', 'Kedatangan barang dikirim untuk verifikasi ASR.');
    }

    public function verifyArrival(Request $request, ReorderRequest $order, Notifier $notifier, AuditLogger $audit)
    {
        $this->authorizeAsr($request, $order);
        abort_unless($order->status === 'received', 409, 'Kedatangan barang ini sudah diproses.');
        $data = $request->validate([
            'decision' => ['required', 'in:verified,needs_revision'],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,needs_revision'],
        ]);
        $order->update([
            'status' => $data['decision'],
            'receipt_verified_by' => $request->user()->id,
            'receipt_verified_at' => now(),
            'verification_note' => $data['note'] ?? null,
        ]);
        $audit->log('repeat_order.barang_'.$data['decision'], $order, ['status' => 'received'], ['status' => $data['decision'], 'note' => $data['note'] ?? null]);
        $notifier->managers($order->kdmp_id, 'reorder', $data['decision'] === 'verified' ? 'Kedatangan barang diverifikasi ASR' : 'Data barang tiba perlu diperbaiki', $order->supplier_name.($data['note'] ?? '' ? '. '.$data['note'] : ''), route('reorders.index', [], false));

        return back()->with('success', $data['decision'] === 'verified' ? 'Kedatangan barang diverifikasi.' : 'Permintaan perbaikan dikirim ke manajer.');
    }

    public function markWms(Request $request, ReorderRequest $order, Notifier $notifier, AuditLogger $audit)
    {
        $this->authorizeAsr($request, $order);
        abort_unless($order->status === 'verified', 409, 'Verifikasi barang harus selesai sebelum WMS ditandai.');
        $data = $request->validate(['wms_reference' => ['nullable', 'string', 'max:100']]);
        $order->update(['status' => 'wms_entered', 'wms_reference' => $data['wms_reference'] ?? null, 'wms_entered_by' => $request->user()->id, 'wms_entered_at' => now()]);
        $audit->log('repeat_order.wms_selesai', $order, ['status' => 'verified'], ['status' => 'wms_entered', 'wms_reference' => $order->wms_reference]);
        $notifier->managers($order->kdmp_id, 'reorder', 'Barang sudah masuk WMS', $order->supplier_name.' (PO '.$order->po_number.') sudah dimasukkan ke WMS oleh ASR.', route('reorders.index', [], false));

        return back()->with('success', 'WMS ditandai selesai dan manajer sudah diberi notifikasi.');
    }

    private function authorizeManager(Request $request, ReorderRequest $order): void
    {
        abort_unless($request->user()->role === Role::Manager && $request->user()->kdmp_id === $order->kdmp_id, 403);
    }

    private function authorizeAsr(Request $request, ReorderRequest $order): void
    {
        abort_unless($request->user()->isAsr() && $request->user()->canAccessKecamatan($order->kdmp->kecamatan_id), 403);
    }
}
