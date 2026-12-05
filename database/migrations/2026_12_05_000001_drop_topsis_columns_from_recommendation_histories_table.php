<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnsToDrop = array_values(array_filter([
            'top1_topsis_kode',
            'top1_topsis_label',
            'top1_topsis_nama_id',
            'top1_topsis_score',
            'agreement_status',
        ], static fn (string $col): bool => Schema::hasColumn('recommendation_histories', $col)));

        if ($columnsToDrop !== []) {
            Schema::table('recommendation_histories', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        Schema::table('recommendation_histories', function (Blueprint $table): void {
            if (! Schema::hasColumn('recommendation_histories', 'top1_topsis_kode')) {
                $table->string('top1_topsis_kode', 10)->nullable();
            }
            if (! Schema::hasColumn('recommendation_histories', 'top1_topsis_label')) {
                $table->string('top1_topsis_label', 50)->nullable();
            }
            if (! Schema::hasColumn('recommendation_histories', 'top1_topsis_nama_id')) {
                $table->string('top1_topsis_nama_id', 100)->nullable();
            }
            if (! Schema::hasColumn('recommendation_histories', 'top1_topsis_score')) {
                $table->double('top1_topsis_score')->nullable();
            }
            if (! Schema::hasColumn('recommendation_histories', 'agreement_status')) {
                $table->string('agreement_status', 20)->nullable();
            }
        });
    }
};
