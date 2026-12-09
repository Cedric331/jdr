<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L'inscription fait desormais accepter les conditions d'utilisation et
 * declarer l'age minimum (quinze ans, l'age du consentement numerique en
 * France). Une case cochee ne se prouve pas : la date, si. Nullable, parce
 * que les comptes anterieurs n'ont rien accepte et que c'est la verite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('cgu_acceptees_at')->nullable()->after('email_verified_at');
            $table->timestamp('age_minimum_declare_at')->nullable()->after('cgu_acceptees_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['cgu_acceptees_at', 'age_minimum_declare_at']);
        });
    }
};
