import { expect, test } from '@playwright/test';
import { login } from './helpers';

test('menu manajer hanya muncul untuk manajer', async ({ page }) => {
    await login(page, 'gudang@inventori.test');
    await expect(page.getByRole('link', { name: 'Laporan' })).toHaveCount(0);
    await page.goto('/reports');
    await expect(page.getByText('403')).toBeVisible();
});

test('password salah menampilkan pesan error', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Email').fill('admin@inventori.test');
    await page.getByLabel('Password').fill('salah');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page.getByText('Email atau password salah.')).toBeVisible();
});

test('manajer membuka laporan dan melihat tautan ekspor CSV', async ({ page }) => {
    await login(page, 'admin@inventori.test');
    await page.getByRole('link', { name: 'Laporan' }).click();
    await expect(page.getByRole('heading', { name: 'Laporan persediaan' })).toBeVisible();
    await expect(page.getByRole('link', { name: /Pergerakan stok \(CSV\)/ })).toHaveAttribute('href', /reports\/movements\.csv/);
});

test('filter stok menipis di daftar barang', async ({ page }) => {
    await login(page, 'purchasing@inventori.test');
    await page.goto('/products');
    await page.getByLabel('Status').selectOption('low');
    await expect(page).toHaveURL(/status=low/);
    await expect(page.locator('tbody tr').first()).toBeVisible();
});
