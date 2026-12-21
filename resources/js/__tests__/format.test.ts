import { formatDate, formatNumber, formatRupiah, formatRupiahShort, formatSigned, initials } from '@/lib/format';
import { describe, expect, it } from 'vitest';

describe('format', () => {
    it('memformat rupiah tanpa desimal', () => {
        expect(formatRupiah(1250000)).toBe('Rp 1.250.000');
        expect(formatRupiah(45363.64)).toBe('Rp 45.364');
        expect(formatRupiah(null)).toBe('-');
    });

    it('meringkas rupiah besar untuk kartu statistik', () => {
        expect(formatRupiahShort(39_908_357)).toBe('Rp 39,9 jt');
        expect(formatRupiahShort(1_250_000_000)).toBe('Rp 1,25 M');
        expect(formatRupiahShort(750_000)).toBe('Rp 750.000');
    });

    it('memberi tanda pada jumlah kartu stok', () => {
        expect(formatSigned(5)).toBe('+5');
        expect(formatSigned(-1200)).toBe('−1.200');
        expect(formatSigned(0)).toBe('0');
    });

    it('menerima tanggal saja tanpa bergeser hari', () => {
        expect(formatDate('2026-12-01')).toBe('1 Des 2026');
    });

    it('memformat angka dan inisial', () => {
        expect(formatNumber(10832)).toBe('10.832');
        expect(initials('Rina Kusumawati')).toBe('RK');
    });
});
