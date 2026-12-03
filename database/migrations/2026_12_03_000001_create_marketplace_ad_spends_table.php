<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_ad_spends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_id')->constrained('marketplaces')->cascadeOnDelete();
            $table->date('bulan');
            $table->decimal('jumlah', 15, 2);
            $table->timestamps();
            $table->unique(['marketplace_id', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_ad_spends');
    }
};
