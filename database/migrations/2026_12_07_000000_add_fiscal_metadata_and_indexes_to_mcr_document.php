<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('McrDocument', function (Blueprint $table): void {
            $table->string('McrOperationType', 4)->default('0101');
            $table->decimal('McrExportAmount', 18, 6)->default(0);
            $table->string('McrDigestValue', 128)->nullable();
            $table->jsonb('McrPaymentInstallments')->nullable();
            $table->jsonb('McrDetraction')->nullable();

            $table->index('McrPdfPath', 'IX_McrDocument_PdfPath');
            $table->index('McrXmlPath', 'IX_McrDocument_XmlPath');
            $table->index('McrZipPath', 'IX_McrDocument_ZipPath');
            $table->index('McrCdrPath', 'IX_McrDocument_CdrPath');
        });
    }

    public function down(): void
    {
        Schema::table('McrDocument', function (Blueprint $table): void {
            $table->dropIndex('IX_McrDocument_PdfPath');
            $table->dropIndex('IX_McrDocument_XmlPath');
            $table->dropIndex('IX_McrDocument_ZipPath');
            $table->dropIndex('IX_McrDocument_CdrPath');

            $table->dropColumn([
                'McrOperationType',
                'McrExportAmount',
                'McrDigestValue',
                'McrPaymentInstallments',
                'McrDetraction',
            ]);
        });
    }
};
