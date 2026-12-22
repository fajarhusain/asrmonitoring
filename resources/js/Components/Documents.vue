<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Field from './Field.vue';

const props = defineProps({ report: Object, editable: Boolean, removable: Boolean, maxKb: Number, types: { type: Array, default: null }, excludeTypes: { type: Array, default: () => [] }, requiredTypes: { type: Array, default: () => [] } });
const busy = ref(null);
const errors = ref({});
const supportingDescription = ref('');
const pickerId = (type) => `attachment-${props.report.id}-${type}`;
const fileInputs = {};
async function chooseFile(type) {
    const input = fileInputs[type];
    if (typeof window.showOpenFilePicker !== 'function') return input?.click();
    const accept = type === 'difference_minutes'
        ? { 'application/pdf': ['.pdf'], 'application/msword': ['.doc'], 'application/vnd.openxmlformats-officedocument.wordprocessingml.document': ['.docx'] }
        : { 'image/jpeg': ['.jpg', '.jpeg'], 'image/png': ['.png'], 'application/pdf': ['.pdf'] };
    try {
        const [handle] = await window.showOpenFilePicker({ multiple: false, types: [{ description: 'Berkas bukti', accept }] });
        await uploadFile(type, await handle.getFile());
    } catch (error) {
        if (error.name !== 'AbortError') errors.value = { [type]: `Pemilih berkas gagal dibuka: ${error.message}` };
    }
}
function upload(type, e) {
    const file = e.target.files[0];
    e.target.value = '';
    if (!file) return;
    uploadFile(type, file);
}
function uploadFile(type, file) {
    if (!file) return;
    const validExtension = type === 'difference_minutes' ? /\.(pdf|docx?)$/i : /\.(jpe?g|png|pdf)$/i;
    if (!validExtension.test(file.name)) return (errors.value = { [type]: type === 'difference_minutes' ? 'Berita acara harus PDF, DOC, atau DOCX.' : 'Berkas harus JPG, JPEG, PNG, atau PDF.' });
    if (file.size > props.maxKb * 1024) return (errors.value = { [type]: `Ukuran berkas maksimal ${Math.round(props.maxKb / 102.4) / 10} MB.` });
    if (type === 'supporting_evidence' && supportingDescription.value.trim().length < 5) return (errors.value = { [type]: 'Isi keterangan bukti minimal 5 karakter.' });
    busy.value = type;
    errors.value = {};
    router.post(`/laporan/${props.report.id}/bukti`, { type, file, ...(type === 'supporting_evidence' ? { description: supportingDescription.value.trim() } : {}) }, {
        forceFormData: true, preserveScroll: true, preserveState: true,
        onSuccess: () => { if (type === 'supporting_evidence') supportingDescription.value = ''; },
        onError: (x) => (errors.value = { [type]: x.file ?? x.type ?? 'Berkas gagal diunggah.' }),
        onFinish: () => (busy.value = null),
    });
}
const remove = (f) => confirm(`Hapus ${f.name}?`) && router.delete(`/bukti/${f.id}`, { preserveScroll: true, preserveState: true });
const size = (b) => (b > 1048576 ? `${(b / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.ceil(b / 1024)} KB`);
const documents = () => props.report.documents.filter((d) => (!props.types || props.types.includes(d.type)) && !props.excludeTypes.includes(d.type)).map((d) => ({
    ...d,
    required: d.required || props.requiredTypes.includes(d.type),
    atSubmit: d.atSubmit || props.requiredTypes.includes(d.type),
}));
</script>
<template>
    <div class="docs">
        <div v-for="d in documents()" :key="d.type" class="doc">
            <div><b>{{ d.label }}</b>
                <div v-if="d.type === 'supporting_evidence'" class="small soft">Opsional. Unggah bukti tambahan yang membantu menjelaskan laporan. Contoh: foto struk, nota, atau bukti transaksi yang menjelaskan selisih.</div>
                <div v-if="!d.files.length" class="small" :class="d.required ? 'neg' : 'soft'">{{ d.required ? (d.atSubmit ? 'Wajib, belum ada' : 'Wajib sebelum disetujui, bisa menyusul') : (d.type === 'supporting_evidence' ? 'Opsional, belum diunggah' : 'Tidak diperlukan untuk laporan ini') }}</div>
            </div>
            <div v-if="d.files.length" class="files"><div v-for="f in d.files" :key="f.id" class="file"><a :href="`/bukti/${f.id}`" target="_blank" rel="noopener">{{ f.name }}</a><span class="soft nowrap">{{ size(f.size) }}</span><button v-if="removable" type="button" class="link neg" @click="remove(f)">Hapus</button><div v-if="f.description" class="small pre" style="flex-basis: 100%"><b>Keterangan:</b> {{ f.description }}</div><a v-if="f.mime?.startsWith('image/')" class="proof-preview" :href="`/bukti/${f.id}`" target="_blank" rel="noopener" :aria-label="`Lihat gambar ${f.name}`"><img :src="`/bukti/${f.id}`" :alt="`Pratinjau ${f.name}`" loading="lazy"></a></div></div>
            <Field v-if="editable && d.type === 'supporting_evidence'" label="Keterangan bukti (wajib saat mengunggah)" hint="Contoh: Foto struk tunai yang menunjukkan nominal Rp496.000." :error="errors[d.type]"><input v-model="supportingDescription" maxlength="1000" placeholder="Jelaskan bukti ini mendukung bagian laporan yang mana"></Field>
            <div v-if="editable" class="upload-control"><button type="button" class="btn slim" :disabled="!!busy" @click="chooseFile(d.type)">{{ busy === d.type ? 'Sedang mengunggah…' : `Unggah/pilih berkas ${d.label}` }}</button><input :id="pickerId(d.type)" :ref="(el) => { if (el) fileInputs[d.type] = el }" type="file" class="file-control" :accept="d.type === 'difference_minutes' ? '.pdf,.doc,.docx' : '.jpg,.jpeg,.png,.pdf'" :disabled="!!busy" :aria-label="`Pilih berkas ${d.label}`" @change="upload(d.type, $event)"></div>
            <span v-else></span>
            <span v-if="errors[d.type]" class="err files" role="alert">{{ errors[d.type] }}</span>
        </div>
    </div>
</template>
