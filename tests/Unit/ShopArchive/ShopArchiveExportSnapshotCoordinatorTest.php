<?php

use App\Ark\ShopArchive\ShopArchiveExportSnapshotCoordinator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('snapshot coordinator detects row count drift inside transaction', function (): void {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        test()->skip('SQLite-only drift simulation.');
    }

    Schema::dropIfExists('psa_drift_probe');
    Schema::create('psa_drift_probe', function ($table): void {
        $table->id();
    });
    DB::table('psa_drift_probe')->insert(['id' => 1]);

    $coordinator = new ShopArchiveExportSnapshotCoordinator;
    DB::transaction(function () use ($coordinator): void {
        $meta = $coordinator->captureSnapshotMeta(['psa_drift_probe']);
        DB::table('psa_drift_probe')->insert(['id' => 2]);

        expect(fn () => $coordinator->assertTableCountsUnchanged($meta['table_row_counts'], ['psa_drift_probe']))
            ->toThrow(\App\Ark\ShopArchive\ShopArchiveException::class, 'drift');
    });

    Schema::dropIfExists('psa_drift_probe');
});