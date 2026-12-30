<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan nilai 'batal' pada kolom status_pembayaran.
     *
     * Sebelumnya kolom ini hanya mengizinkan 'pending' dan 'lunas', sehingga
     * aksi Tolak pada transaksi pending gagal (data truncated) dan status
     * transaksi tidak pernah berubah menjadi 'batal' (BUG-01 / TC-43).
     */
    public function up(): void
    {
        Schema::table('pemesanans', function (Blueprint $table) {
            $table->enum('status_pembayaran', ['pending', 'lunas', 'batal'])
                ->default('pending')
                ->change();
        });
    }

    public function down(): void
    {
        // Kembalikan transaksi yang dibatalkan menjadi pending agar tidak
        // terpotong saat enum dikembalikan ke nilai semula.
        DB::table('pemesanans')
            ->where('status_pembayaran', 'batal')
            ->update(['status_pembayaran' => 'pending']);

        Schema::table('pemesanans', function (Blueprint $table) {
            $table->enum('status_pembayaran', ['pending', 'lunas'])
                ->default('pending')
                ->change();
        });
    }
};
