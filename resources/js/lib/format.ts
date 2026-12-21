/** Utilitas format tanggal & angka (zona waktu WIB, bahasa Indonesia). */
const TZ = 'Asia/Jakarta';

const dateTime = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: TZ });
const dateOnly = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: TZ });
const shortDay = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', timeZone: TZ });
const relative = new Intl.RelativeTimeFormat('id-ID', { numeric: 'auto' });
const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
const number = new Intl.NumberFormat('id-ID');

export const formatDateTime = (iso?: string | null) => (iso ? dateTime.format(new Date(iso)) : '-');

/** Menerima "2026-12-14" (tanggal saja) maupun ISO lengkap. */
export const formatDate = (value?: string | null) => {
    if (!value) return '-';
    return dateOnly.format(new Date(value.length === 10 ? `${value}T12:00:00+07:00` : value));
};

export const formatShortDay = (isoDate: string) => shortDay.format(new Date(`${isoDate}T12:00:00+07:00`));

/** 1250000 -> "Rp 1.250.000" (tanpa desimal; harga pokok desimal dibulatkan untuk tampilan). */
export const formatRupiah = (value: number | null | undefined) => (value === null || value === undefined ? '-' : rupiah.format(value).replace(/\s/g, ' '));

/** Versi ringkas untuk kartu statistik: 1.250.000.000 -> "Rp 1,25 M" */
export function formatRupiahShort(value: number): string {
    const abs = Math.abs(value);
    if (abs >= 1e9) return `Rp ${(value / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 2 })} M`;
    if (abs >= 1e6) return `Rp ${(value / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
    return formatRupiah(value);
}

export const formatNumber = (value: number | null | undefined) => (value === null || value === undefined ? '-' : number.format(value));

/** Jumlah bertanda untuk kartu stok: 5 -> "+5", -3 -> "−3" */
export const formatSigned = (value: number) => (value > 0 ? `+${number.format(value)}` : value < 0 ? `−${number.format(Math.abs(value))}` : '0');

/** "5 menit lalu", "kemarin", "3 hari lalu" */
export function timeAgo(iso: string, now = new Date()): string {
    const diff = (new Date(iso).getTime() - now.getTime()) / 1000;
    const steps: [Intl.RelativeTimeFormatUnit, number][] = [
        ['second', 60],
        ['minute', 60],
        ['hour', 24],
        ['day', 7],
        ['week', 4.35],
        ['month', 12],
    ];
    let value = diff;
    for (const [unit, size] of steps) {
        if (Math.abs(value) < size) return relative.format(Math.round(value), unit);
        value /= size;
    }
    return relative.format(Math.round(value), 'year');
}

export const initials = (name: string) =>
    name
        .split(' ')
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase();
