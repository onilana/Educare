<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignment_submission_uploads', function (Blueprint $table): void {
            $table->string('disk')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assignment_submission_uploads', function (Blueprint $table): void {
            $table->dropColumn('disk');
        });
    }
};
