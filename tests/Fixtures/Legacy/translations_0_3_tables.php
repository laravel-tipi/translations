<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | The package tables exactly as the migrations published by 0.3 created
 | them (integer keys, default table names), for the upgrade test.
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

        $table->unique(['translatable_type', 'translatable_id', 'locale_code', 'attribute'], 'translations_owner_unique');
    });

    Schema::create('translation_states', function (Blueprint $table): void {
        $table->id();
        $table->string('translatable_type');
        $table->unsignedBigInteger('translatable_id');
        $table->string('locale_code', 16);
        $table->string('status')->nullable();
        $table->timestamp('outdated_at')->nullable();
        $table->json('drafts')->nullable();
        $table->json('sources')->nullable();
        $table->timestamps();

        $table->unique(['translatable_type', 'translatable_id', 'locale_code'], 'translation_states_owner_unique');
    });
};
