<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import { dateTime } from '../../format';

const props = defineProps({ orders: Array, suppliers: Array, isManager: Boolean, isAsr: Boolean, maxItems: Number });
const creating = ref(false);
const supplierPanelOpen = ref(false);
const arrivalId = ref(null);
const orderForm = useForm({ supplier_id: '', reason: '', items: [blankItem()] });
const arrivalForm = useForm({ po_number: '', supplier_name: '', received_at: localNow(), items: [] });
const decisionForm = useForm({ decision: '', note: '' });
const wmsForm = useForm({ wms_reference: '' });
const supplierForm = useForm({ name: '' });
const supplierEditForm = useForm({ name: '' });
const productForm = useForm({ name: '', sku: '', unit: 'pcs' });
const productEditForm = useForm({ name: '', sku: '', unit: '' });
const supplierSearch = ref('');
const editingSupplierId = ref(null);
const openSupplierId = ref(null);
const productSupplierId = ref(null);
const editingProductId = ref(null);

function blankItem() {
    return { product_id: null, quantity_requested: 1 };
}
function localNow() {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    return now.toISOString().slice(0, 16);
}
const labels = {
    requested: 'Menunggu persetujuan ASR', approved: 'Disetujui · menunggu barang tiba', received: 'Barang tiba · menunggu verifikasi ASR',
    needs_revision: 'Perlu perbaikan data barang tiba', verified: 'Terverifikasi · menunggu input WMS', wms_entered: 'Selesai · sudah masuk WMS', rejected: 'Repeat order ditolak',
};
const filteredSuppliers = computed(() => props.suppliers.filter((supplier) => supplier.name.toLowerCase().includes(supplierSearch.value.toLowerCase())));
const supplierProducts = computed(() => props.suppliers.find((supplier) => String(supplier.id) === String(orderForm.supplier_id))?.products.filter((product) => product.is_active) ?? []);
const addItem = () => orderForm.items.push(blankItem());
function changeOrderSupplier() {
    orderForm.items.forEach((item) => { item.product_id = null; });
}
const submitOrder = () => orderForm.post('/pesanan-ulang', { preserveScroll: true, onSuccess: () => { creating.value = false; orderForm.reset(); orderForm.items = [blankItem()]; } });
function openArrival(order) {
    arrivalId.value = order.id;
    arrivalForm.clearErrors();
    arrivalForm.po_number = order.po_number ?? '';
    arrivalForm.supplier_name = order.supplier_name;
    arrivalForm.received_at = localNow();
    arrivalForm.items = order.items.map((item) => ({ id: item.id, quantity_received: item.quantity_received ?? item.quantity_requested }));
}
const reportArrival = () => arrivalForm.post(`/pesanan-ulang/${arrivalId.value}/barang-tiba`, { preserveScroll: true, onSuccess: () => { arrivalId.value = null; arrivalForm.reset(); } });
function decideRequest(order, decision) {
    decisionForm.decision = decision;
    decisionForm.post(`/pesanan-ulang/${order.id}/keputusan`, { preserveScroll: true, onSuccess: () => decisionForm.reset() });
}
function verifyArrival(order, decision) {
    decisionForm.decision = decision;
    decisionForm.post(`/pesanan-ulang/${order.id}/verifikasi-barang`, { preserveScroll: true, onSuccess: () => decisionForm.reset() });
}
function markWms(order) {
    wmsForm.post(`/pesanan-ulang/${order.id}/wms`, { preserveScroll: true, onSuccess: () => wmsForm.reset() });
}
const submitSupplier = () => supplierForm.post('/pesanan-ulang/supplier', { preserveScroll: true, onSuccess: () => supplierForm.reset() });
function toggleSupplier(supplier) {
    router.post(`/pesanan-ulang/supplier/${supplier.id}/status`, { is_active: !supplier.is_active }, { preserveScroll: true });
}
function editSupplier(supplier) {
    editingSupplierId.value = supplier.id;
    supplierEditForm.clearErrors();
    supplierEditForm.name = supplier.name;
}
const saveSupplier = () => supplierEditForm.post(`/pesanan-ulang/supplier/${editingSupplierId.value}`, { preserveScroll: true, onSuccess: () => { editingSupplierId.value = null; supplierEditForm.reset(); } });
function manageProducts(supplier) {
    openSupplierId.value = openSupplierId.value === supplier.id ? null : supplier.id;
    productSupplierId.value = supplier.id;
    productForm.reset();
    productForm.unit = 'pcs';
    productForm.clearErrors();
    editingProductId.value = null;
}
const submitProduct = () => productForm.post(`/pesanan-ulang/supplier/${productSupplierId.value}/produk`, { preserveScroll: true, onSuccess: () => { productForm.reset(); productForm.unit = 'pcs'; } });
function editProduct(product) {
    editingProductId.value = product.id;
    productEditForm.clearErrors();
    productEditForm.name = product.name;
    productEditForm.sku = product.sku ?? '';
    productEditForm.unit = product.unit;
}
const saveProduct = () => productEditForm.post(`/pesanan-ulang/produk/${editingProductId.value}`, { preserveScroll: true, onSuccess: () => { editingProductId.value = null; productEditForm.reset(); } });
function toggleProduct(product) {
    router.post(`/pesanan-ulang/produk/${product.id}/status`, { is_active: !product.is_active }, { preserveScroll: true });
}
</script>
<template>
    <Head title="Repeat order barang" />
    <div class="head"><div><h1>Repeat order barang</h1><p class="soft">Permintaan barang hampir habis, penerimaan barang, verifikasi ASR, dan status input WMS.</p></div><button v-if="isManager" type="button" class="btn primary" @click="creating = true">Ajukan repeat order</button></div>

    <section v-if="isAsr" class="card stack" style="gap: 12px; margin-bottom: 20px">
        <header style="margin-bottom: 0"><div><h2>Daftar supplier</h2><p class="soft small">Kelola pilihan supplier dan produk untuk manajer.</p></div><button type="button" class="btn slim" :aria-expanded="supplierPanelOpen" @click="supplierPanelOpen = !supplierPanelOpen">{{ supplierPanelOpen ? 'Tutup daftar supplier' : 'Kelola supplier' }}</button></header>
        <div v-if="supplierPanelOpen" class="stack" style="gap: 12px">
        <p class="soft small">Menonaktifkan supplier tidak menghapus riwayat order.</p>
        <div class="grid" style="grid-template-columns: minmax(220px, 1fr) minmax(220px, 1fr); align-items: end">
            <form class="row" @submit.prevent="submitSupplier"><Field label="Tambah supplier" :error="supplierForm.errors.name"><input v-model="supplierForm.name" maxlength="200" placeholder="Nama supplier" required></Field><button class="btn primary" :disabled="supplierForm.processing">Tambah</button></form>
            <Field label="Cari supplier"><input v-model="supplierSearch" type="search" placeholder="Ketik nama supplier"></Field>
        </div>
        <div v-if="filteredSuppliers.length" class="scroll"><table>
            <thead><tr><th>Nama supplier</th><th>Ditambahkan</th><th>Produk aktif</th><th>Status</th><th class="n">Kelola</th></tr></thead>
            <tbody><template v-for="supplier in filteredSuppliers" :key="supplier.id">
                <tr>
                    <td><template v-if="editingSupplierId === supplier.id"><form class="row" @submit.prevent="saveSupplier"><Field label="Nama supplier baru" :error="supplierEditForm.errors.name"><input v-model="supplierEditForm.name" maxlength="200" required></Field><button class="btn slim primary" :disabled="supplierEditForm.processing">Simpan</button><button type="button" class="btn slim" @click="editingSupplierId = null">Batal</button></form></template><template v-else><b>{{ supplier.name }}</b><div v-if="supplier.created_by" class="soft small">oleh {{ supplier.created_by }}</div></template></td>
                    <td class="small">{{ dateTime(supplier.created_at) }}</td><td class="n">{{ supplier.products.filter((product) => product.is_active).length }}</td><td><span class="badge" :class="supplier.is_active ? 'good' : 'warn'">{{ supplier.is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td class="n"><div class="row" style="justify-content: flex-end"><button type="button" class="link small" @click="editSupplier(supplier)">Ubah</button><button type="button" class="link small" @click="manageProducts(supplier)">{{ openSupplierId === supplier.id ? 'Tutup produk' : 'Kelola produk' }}</button><button type="button" class="link small" :class="supplier.is_active ? 'neg' : ''" @click="toggleSupplier(supplier)">{{ supplier.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></div></td>
                </tr>
                <tr v-if="openSupplierId === supplier.id"><td colspan="5"><div class="stack" style="gap: 12px; padding: 4px">
                    <h3>Produk {{ supplier.name }}</h3>
                    <form class="grid" @submit.prevent="submitProduct"><Field label="Nama produk" :error="productForm.errors.name"><input v-model="productForm.name" maxlength="200" required></Field><Field label="SKU / kode" :error="productForm.errors.sku"><input v-model="productForm.sku" maxlength="100"></Field><Field label="Satuan" :error="productForm.errors.unit"><input v-model="productForm.unit" maxlength="40" placeholder="pcs, dus, kg" required></Field><button class="btn primary" :disabled="productForm.processing">Tambah produk</button></form>
                    <div v-if="supplier.products.length" class="scroll"><table><thead><tr><th>Nama produk</th><th>SKU / kode</th><th>Satuan</th><th>Status</th><th></th></tr></thead><tbody><tr v-for="product in supplier.products" :key="product.id">
                        <template v-if="editingProductId === product.id"><td colspan="5"><form class="grid" @submit.prevent="saveProduct"><Field label="Nama produk" :error="productEditForm.errors.name"><input v-model="productEditForm.name" maxlength="200" required></Field><Field label="SKU / kode" :error="productEditForm.errors.sku"><input v-model="productEditForm.sku" maxlength="100"></Field><Field label="Satuan" :error="productEditForm.errors.unit"><input v-model="productEditForm.unit" maxlength="40" required></Field><div class="row"><button class="btn slim primary" :disabled="productEditForm.processing">Simpan</button><button type="button" class="btn slim" @click="editingProductId = null">Batal</button></div></form></td></template>
                        <template v-else><td><b>{{ product.name }}</b><div v-if="product.created_by" class="soft small">oleh {{ product.created_by }}</div></td><td>{{ product.sku || '—' }}</td><td>{{ product.unit }}</td><td><span class="badge" :class="product.is_active ? 'good' : 'warn'">{{ product.is_active ? 'Aktif' : 'Nonaktif' }}</span></td><td class="n"><div class="row" style="justify-content: flex-end"><button type="button" class="link small" @click="editProduct(product)">Ubah</button><button type="button" class="link small" @click="toggleProduct(product)">{{ product.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></div></td></template>
                    </tr></tbody></table></div><p v-else class="soft small">Belum ada produk di supplier ini.</p>
                </div></td></tr>
            </template></tbody>
        </table></div>
        <p v-else class="empty">{{ supplierSearch ? 'Supplier tidak ditemukan.' : 'Belum ada supplier.' }}</p>
        </div>
    </section>

    <section v-if="!orders.length" class="card empty">Belum ada permintaan repeat order.</section>
    <div v-else class="stack">
        <section v-for="order in orders" :key="order.id" class="card stack reorder-card" style="gap: 14px">
            <header><div><h2>{{ order.kdmp }}<span v-if="isAsr" class="soft"> · {{ order.kecamatan }}</span></h2><p class="soft small">Diajukan {{ order.manager }}, {{ dateTime(order.created_at) }} · {{ order.supplier_name }}</p></div><span class="badge" :class="order.status === 'wms_entered' ? 'good' : ['rejected', 'needs_revision'].includes(order.status) ? 'warn' : 'info'">{{ labels[order.status] }}</span></header>
            <p v-if="order.reason" class="pre">{{ order.reason }}</p>
            <div class="scroll"><table><thead><tr><th>Barang</th><th>SKU / kode</th><th class="n">Diminta</th><th class="n">Diterima</th><th>Satuan</th></tr></thead><tbody>
                <tr v-for="item in order.items" :key="item.id"><td>{{ item.product_name }}</td><td>{{ item.sku || '—' }}</td><td class="n">{{ item.quantity_requested }}</td><td class="n">{{ item.quantity_received ?? '—' }}</td><td>{{ item.unit }}</td></tr>
            </tbody></table></div>
            <dl class="lines"><div v-if="order.po_number"><dt>No. PO</dt><dd>{{ order.po_number }}</dd></div><div v-if="order.received_at"><dt>Barang tiba</dt><dd>{{ dateTime(order.received_at) }}</dd></div><div v-if="order.wms_reference"><dt>Referensi WMS</dt><dd>{{ order.wms_reference }}</dd></div><div v-if="order.wms_entered_at"><dt>WMS selesai</dt><dd>{{ dateTime(order.wms_entered_at) }}</dd></div></dl>
            <p v-if="order.verification_note" class="note warn">Catatan ASR: {{ order.verification_note }}</p>

            <div v-if="isManager && ['approved', 'needs_revision'].includes(order.status)">
                <button v-if="arrivalId !== order.id" type="button" class="btn primary slim" @click="openArrival(order)">Laporkan barang tiba</button>
                <form v-else class="stack" style="gap: 12px" @submit.prevent="reportArrival">
                    <h3>Data barang tiba</h3>
                    <div class="grid"><Field label="Nomor PO" :error="arrivalForm.errors.po_number"><input v-model="arrivalForm.po_number" maxlength="100" required></Field><Field label="Supplier"><input :value="order.supplier_name" readonly></Field><Field label="Waktu barang tiba" :error="arrivalForm.errors.received_at"><input v-model="arrivalForm.received_at" type="datetime-local" required></Field></div>
                    <div class="scroll"><table><thead><tr><th>Identitas barang</th><th class="n">Jumlah diminta</th><th>Jumlah diterima</th><th>Satuan</th></tr></thead><tbody><tr v-for="(item, i) in order.items" :key="item.id"><td>{{ item.product_name }}<div class="soft small">{{ item.sku || 'Tanpa SKU' }}</div></td><td class="n">{{ item.quantity_requested }}</td><td><input v-model.number="arrivalForm.items[i].quantity_received" type="number" min="0" required></td><td>{{ item.unit }}</td></tr></tbody></table></div>
                    <p v-if="arrivalForm.errors.items" class="err">{{ arrivalForm.errors.items }}</p>
                    <div class="row"><button class="btn primary" :disabled="arrivalForm.processing">Kirim barang tiba ke ASR</button><button type="button" class="btn" @click="arrivalId = null">Batal</button></div>
                </form>
            </div>

            <div v-if="isAsr && order.status === 'requested'" class="stack" style="gap: 8px">
                <Field label="Catatan (wajib jika ditolak)" :error="decisionForm.errors.note"><textarea v-model="decisionForm.note" maxlength="2000"></textarea></Field>
                <div class="row"><button type="button" class="btn primary" :disabled="decisionForm.processing" @click="decideRequest(order, 'approved')">Setujui repeat order</button><button type="button" class="btn danger" :disabled="decisionForm.processing" @click="decideRequest(order, 'rejected')">Tolak</button></div>
            </div>
            <div v-if="isAsr && order.status === 'received'" class="stack" style="gap: 8px">
                <Field label="Catatan (wajib jika perlu perbaikan)" :error="decisionForm.errors.note"><textarea v-model="decisionForm.note" maxlength="2000"></textarea></Field>
                <div class="row"><button type="button" class="btn primary" :disabled="decisionForm.processing" @click="verifyArrival(order, 'verified')">Verifikasi barang tiba</button><button type="button" class="btn" :disabled="decisionForm.processing" @click="verifyArrival(order, 'needs_revision')">Minta perbaikan</button></div>
            </div>
            <form v-if="isAsr && order.status === 'verified'" class="row" @submit.prevent="markWms(order)">
                <Field label="Referensi WMS (opsional)" :error="wmsForm.errors.wms_reference"><input v-model="wmsForm.wms_reference" maxlength="100"></Field>
                <button class="btn primary" :disabled="wmsForm.processing">Tandai sudah masuk WMS</button>
            </form>
        </section>
    </div>

    <dialog :open="creating" class="reorder-dialog" @click.self="creating = false"><form class="stack" @submit.prevent="submitOrder">
        <header><div><h2>Ajukan repeat order</h2><p class="soft small">Masukkan barang yang stoknya hampir habis. ASR akan memeriksa permintaan.</p></div></header>
        <Field label="Supplier dari daftar ASR" :error="orderForm.errors.supplier_id"><select v-model="orderForm.supplier_id" required @change="changeOrderSupplier"><option value="" disabled>Pilih supplier</option><option v-for="supplier in props.suppliers.filter((item) => item.is_active)" :key="supplier.id" :value="supplier.id">{{ supplier.name }}</option></select></Field>
        <p v-if="!props.suppliers.some((supplier) => supplier.is_active)" class="note warn">Belum ada supplier aktif. Minta ASR menambahkan supplier terlebih dahulu.</p>
        <p v-else-if="orderForm.supplier_id && !supplierProducts.length" class="note warn">Belum ada produk aktif untuk supplier ini. Minta ASR menambahkan produk terlebih dahulu.</p>
        <Field label="Alasan / catatan" :error="orderForm.errors.reason"><textarea v-model="orderForm.reason" maxlength="2000" placeholder="Contoh: stok tinggal untuk 2 hari"></textarea></Field>
        <div class="stack" style="gap: 10px"><header><h3>Barang yang dipesan</h3><button type="button" class="btn slim" :disabled="orderForm.items.length >= maxItems" @click="addItem">Tambah barang</button></header>
            <div v-for="(item, i) in orderForm.items" :key="i" class="item"><div class="grid"><Field label="Produk dari katalog ASR" :error="orderForm.errors[`items.${i}.product_id`]"><select v-model.number="item.product_id" required><option :value="null" disabled>Pilih produk</option><option v-for="product in supplierProducts" :key="product.id" :value="product.id">{{ product.name }}{{ product.sku ? ` · ${product.sku}` : '' }}</option></select></Field><Field label="Jumlah" :error="orderForm.errors[`items.${i}.quantity_requested`]"><input v-model.number="item.quantity_requested" type="number" min="1" required></Field></div><p v-if="supplierProducts.find((product) => product.id === item.product_id)" class="soft small">SKU: {{ supplierProducts.find((product) => product.id === item.product_id).sku || '—' }} · Satuan: {{ supplierProducts.find((product) => product.id === item.product_id).unit }}</p><button v-if="orderForm.items.length > 1" type="button" class="link neg small" @click="orderForm.items.splice(i, 1)">Hapus barang</button></div>
        </div>
        <p v-if="orderForm.errors.items" class="err">{{ orderForm.errors.items }}</p>
        <div class="row"><button class="btn primary" :disabled="orderForm.processing || !props.suppliers.some((supplier) => supplier.is_active) || !supplierProducts.length || orderForm.items.some((item) => !item.product_id)">Kirim permintaan</button><button type="button" class="btn" @click="creating = false">Batal</button></div>
    </form></dialog>
</template>
