<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('project_documents', function (Blueprint $table): void {
            $table->foreignId('secretary_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('secretary_reviewed_at')->nullable();
            $table->text('secretary_remarks')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('secretary_reviewed_by');
            $table->dropColumn(['secretary_reviewed_at', 'secretary_remarks']);
        });
    }
};
