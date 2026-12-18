<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_document_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('project_document_folders')->cascadeOnDelete();
            $table->string('name');
            $table->index(['topic_id', 'parent_id']);
            $table->timestamps();
        });

        Schema::table('project_documents', function (Blueprint $table): void {
            $table->foreignId('folder_id')->nullable()->constrained('project_document_folders')->nullOnDelete();
            $table->index(['topic_id', 'folder_id', 'category']);
        });

        Schema::create('project_library_uploads', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('topic_id');
            $table->unsignedBigInteger('user_id');
            $table->uuid('upload_key');
            $table->unsignedBigInteger('folder_id')->nullable();
            $table->char('manifest_hash', 64);
            $table->json('manifest')->nullable();
            $table->json('received')->nullable();
            $table->string('state', 16);
            $table->timestamp('expires_at')->nullable()->index();
            $table->unique(['topic_id', 'upload_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_library_uploads');
        Schema::table('project_documents', function (Blueprint $table): void {
            $table->dropIndex(['topic_id', 'folder_id', 'category']);
            $table->dropConstrainedForeignId('folder_id');
        });
        Schema::dropIfExists('project_document_folders');
    }
};
