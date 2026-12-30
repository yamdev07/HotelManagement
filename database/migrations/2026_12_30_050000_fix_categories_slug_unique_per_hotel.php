<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrige la contrainte d'unicité du slug des catégories.
 *
 * La table categories a été créée avec un unique GLOBAL sur `slug`
 * (categories_slug_unique), puis `hotel_id` a été ajouté plus tard.
 * Résultat : deux hôtels différents ne pouvaient pas avoir une catégorie
 * portant le même nom (ex. "Entrées" -> slug "entrees"), ce qui cassait
 * le multi-tenant. On remplace cet unique global par un unique composite
 * (hotel_id, slug) : le slug doit être unique par hôtel, pas globalement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->indexExists('categories_slug_unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropUnique('categories_slug_unique');
            });
        }

        if (! $this->indexExists('categories_hotel_id_slug_unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unique(['hotel_id', 'slug'], 'categories_hotel_id_slug_unique');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('categories_hotel_id_slug_unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropUnique('categories_hotel_id_slug_unique');
            });
        }

        if (! $this->indexExists('categories_slug_unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unique('slug', 'categories_slug_unique');
            });
        }
    }

    /**
     * Vérifie l'existence d'un index sur la table categories (MySQL / MariaDB).
     */
    private function indexExists(string $name): bool
    {
        return collect(DB::select(
            'SHOW INDEX FROM `categories` WHERE Key_name = ?',
            [$name]
        ))->isNotEmpty();
    }
};
