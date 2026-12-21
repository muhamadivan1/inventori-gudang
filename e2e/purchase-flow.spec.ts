import { expect, test } from '@playwright/test';
import { login, logout } from './helpers';

/**
 * Alur utama end-to-end, persis seperti di kantor:
 * staf pembelian membuat PO → manajer menyetujui → staf gudang menerima barang → stok bertambah.
 */
test('PO dibuat, disetujui, lalu diterima di gudang', async ({ page }) => {
    // 1. Staf pembelian
    await login(page, 'purchasing@inventori.test');
    await page.getByRole('link', { name: 'Buat PO' }).first().click();
    await page.getByLabel('Pemasok', { exact: true }).selectOption({ label: 'CV Sumber Alat Tulis' });
    await page.getByLabel('Gudang tujuan', { exact: true }).selectOption({ label: 'Gudang Utama Bandung' });
    await page.getByRole('button', { name: 'Tambah barang' }).click();
    await page.getByLabel('Barang baris 1').selectOption({ label: 'ATK-010 — Gunting Kertas Besar' });
    await page.getByLabel('Jumlah baris 1').fill('12');
    await page.getByLabel('Harga satuan baris 1').fill('17000');
    await page.getByRole('button', { name: 'Simpan & ajukan' }).click();

    await expect(page.getByText('diajukan untuk persetujuan')).toBeVisible();
    await expect(page.locator('[data-status="submitted"]')).toHaveText('Menunggu Persetujuan');
    const poNumber = (await page.getByRole('heading', { level: 1 }).textContent())!.trim();
    const poUrl = page.url();
    await logout(page);

    // 2. Manajer menyetujui dari daftar tugas di dashboard
    await login(page, 'admin@inventori.test');
    await page
        .getByRole('link', { name: new RegExp(poNumber) })
        .first()
        .click();
    await page.getByRole('button', { name: 'Setujui' }).click();
    await expect(page.locator('[data-status="approved"]')).toHaveText('Disetujui');
    await logout(page);

    // 3. Staf gudang menerima 7 dari 12 (sisanya menyusul)
    await login(page, 'gudang@inventori.test');
    await page.goto(poUrl);
    await page.getByRole('button', { name: 'Terima barang' }).click();
    await page.getByLabel('Jumlah diterima Gunting Kertas Besar').fill('7');
    await page.getByLabel('No. surat jalan pemasok').fill('SJ-E2E-01');
    await page.getByRole('button', { name: 'Simpan penerimaan' }).click();
    await expect(page.locator('[data-status="partially_received"]')).toHaveText('Diterima Sebagian');
    await expect(page.getByText('Surat jalan SJ-E2E-01')).toBeVisible();

    // Kartu stok barang mencatat penerimaan dengan nomor BPB
    await page.getByRole('link', { name: 'Gunting Kertas Besar' }).first().click();
    await expect(page.getByRole('row').filter({ hasText: 'Penerimaan' }).first()).toContainText('+7');
});

test('pengeluaran ditolak bila stok tidak cukup', async ({ page }) => {
    await login(page, 'gudang@inventori.test');
    await page.goto('/issues/create');
    await page.getByLabel('Penerima / divisi').fill('Divisi Keuangan');
    await page.getByLabel('Barang baris 1').selectOption({ index: 1 });
    await page.getByLabel('Jumlah baris 1').fill('99999');
    await expect(page.getByText('Melebihi stok')).toBeVisible(); // peringatan di sisi klien
    await page.getByRole('button', { name: 'Simpan pengeluaran' }).click();
    await expect(page.getByText(/tidak cukup\. Tersedia/)).toBeVisible(); // ditolak server
});
