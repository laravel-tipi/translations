<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | The shared translations table of 0.4 (integer keys, the default table
 | name), as its schema declared it, for the upgrade test.
 */
return static function (): void {
    Schema::create('translations', function (Blueprint $table): void {
        $table->id();
        $table->string('translatable_type');
        $table->unsignedBigInteger('translatable_id');
        $table->string('locale_code', 16);
        $table->string('attribute', 64);
        $table->json('value');
        $table->timestamps();

        $table->unique(['translatable_type', 'translatable_id', 'locale_code', 'attribute'], 'tipi_translations_owner_unique');
    });
};
