const number = new Intl.NumberFormat('id-ID');
export const num = (v) => (v == null ? '-' : number.format(v));
export const rp = (v) => (v == null ? '-' : `${v < 0 ? '-' : ''}Rp${number.format(Math.abs(v))}`);

/** Angka ringkas untuk sumbu grafik. */
export const compact = (v) => {
    for (const [size, unit] of [[1e12, 'T'], [1e9, 'M'], [1e6, 'jt'], [1e3, 'rb']]) {
        if (Math.abs(v) >= size) return `${(v / size).toLocaleString('id-ID', { maximumFractionDigits: 1 })} ${unit}`;
    }
    return number.format(v);
};

// Tanggal dari server sudah dalam WIB; jangan digeser oleh zona waktu peramban.
const parse = (s) => {
    const [d, t = '00:00'] = s.replace('T', ' ').split(' ');
    const [y, m, day] = d.split('-').map(Number);
    const [h, i] = t.split(':').map(Number);
    return new Date(y, m - 1, day, h, i);
};
export const date = (s) => (s ? parse(s).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');
export const longDate = (s) => (s ? parse(s).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : '-');
export const dateTime = (s) => (s ? `${date(s)}, ${s.slice(11, 16).replace(':', '.')}` : '-');

export const STATUS = {
    draft: ['Draft', 'neutral'],
    submitted: ['Menunggu verifikasi', 'info'],
    revision: ['Perlu revisi', 'warn'],
    rejected: ['Ditolak', 'bad'],
    approved: ['Terverifikasi', 'good'],
    match: ['Sesuai', 'good'],
    waiting: ['Belum jatuh tempo', 'info'],
    difference: ['Selisih', 'bad'],
    no_policy: ['Kebijakan belum diatur', 'neutral'],
    missing: ['Belum lapor', 'bad'],
    upcoming: ['Shift berjalan', 'neutral'],
};

export const clean = (o) => Object.fromEntries(Object.entries(o).filter(([, v]) => v !== null && v !== '' && v !== undefined));
export const query = (o) => new URLSearchParams(clean(o)).toString();
