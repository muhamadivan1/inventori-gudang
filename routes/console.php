<?php

use Illuminate\Support\Facades\Schedule;

// Jalankan scheduler di server: * * * * * php artisan schedule:run
// Setiap pagi hari kerja, ingatkan pembuat PO yang barangnya sudah lewat tanggal perkiraan tiba
Schedule::command('purchase-orders:remind-overdue')->weekdays()->dailyAt('07:30');
