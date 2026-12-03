<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_images', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();
            $table->string('filename');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('camera')->index();
            $table->string('film')->index();
            $table->string('location')->nullable()->index();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->string('medium_path')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();

            $table->index(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_images');
    }
};
