<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitations : l'inscription est fermee, on n'entre que par un lien.
 *
 * Deux usages dans la meme table :
 *  - `campaign_id` vide : invitation a rejoindre la plateforme ;
 *  - `campaign_id` renseigne : invitation a rejoindre une partie precise,
 *    qui vaut aussi inscription si le compte n'existe pas encore.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();

            // Vide pour un lien partageable, renseigne pour une invitation
            // nominative.
            $table->string('email')->nullable();

            $table->foreignId('campaign_id')->nullable()
                ->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->enum('role', ['hote', 'joueur'])->default('joueur');

            // Un lien de partie se partage : il peut servir plusieurs fois.
            $table->unsignedInteger('max_uses')->default(1);
            $table->unsignedInteger('uses')->default(0);

            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            $table->index(['campaign_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
