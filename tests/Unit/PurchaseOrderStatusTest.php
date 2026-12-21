<?php

use App\Enums\PurchaseOrderStatus as S;

it('mengizinkan alur normal purchase order', function () {
    expect(S::Draft->canTransitionTo(S::Submitted))->toBeTrue()
        ->and(S::Submitted->canTransitionTo(S::Approved))->toBeTrue()
        ->and(S::Approved->canTransitionTo(S::PartiallyReceived))->toBeTrue()
        ->and(S::PartiallyReceived->canTransitionTo(S::Received))->toBeTrue();
});

it('mengizinkan PO dikembalikan ke draf dari status diajukan', function () {
    expect(S::Submitted->canTransitionTo(S::Draft))->toBeTrue();
});

it('menolak lompatan status yang tidak sah', function (S $from, S $to) {
    expect($from->canTransitionTo($to))->toBeFalse();
})->with([
    'draf langsung disetujui' => [S::Draft, S::Approved],
    'draf langsung diterima' => [S::Draft, S::Received],
    'diterima sebagian dibatalkan' => [S::PartiallyReceived, S::Cancelled],
    'diterima lengkap dibuka lagi' => [S::Received, S::Approved],
    'batal dihidupkan lagi' => [S::Cancelled, S::Draft],
]);

it('hanya PO disetujui atau diterima sebagian yang bisa menerima barang', function () {
    $canReceive = array_filter(S::cases(), fn (S $s) => $s->canReceive());

    expect(array_values($canReceive))->toBe([S::Approved, S::PartiallyReceived]);
});

it('hanya draf yang isinya bisa diubah', function () {
    expect(S::Draft->isEditable())->toBeTrue()
        ->and(S::Submitted->isEditable())->toBeFalse()
        ->and(S::Approved->isEditable())->toBeFalse();
});
