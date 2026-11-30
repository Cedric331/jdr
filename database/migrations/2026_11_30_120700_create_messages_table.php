<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tout ce qui s'ecrit dans une partie.
 *
 * Trois canaux, dont un seul est muet cote IA :
 *  - `public`   : vu de tous, envoye a l'IA ;
 *  - `prive_mj` : reserve au MJ, envoye a l'IA. Porte aussi les questions de
 *    regles (« HJ ») via `meta.hors_fiction`, qui sont balisees comme
 *    hors-fiction dans le prompt et n'avancent pas le temps de jeu ;
 *  - `hors_jeu` : entre joueurs, JAMAIS charge lors de l'assemblage du
 *    prompt. Le filtrage se fait dans ContextBuilder, pas a l'envoi.
 *
 * `compacted` marque les messages deja absorbes dans un resume : ils sortent
 * du bloc « tours recents » sans etre supprimes de l'affichage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turn_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->enum('author_type', ['joueur', 'mj', 'systeme']);
            $table->foreignId('user_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->enum('channel', ['public', 'prive_mj', 'hors_jeu']);

            // Destinataire unique d'une reponse privee du MJ.
            $table->foreignId('recipient_user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->longText('content');

            // `hors_fiction` pour une question de regles, et tout ce qui aide
            // a restituer le message sans alourdir le schema.
            $table->json('meta')->nullable();

            $table->boolean('compacted')->default(false);
            $table->timestamp('hidden_at')->nullable();

            $table->timestamps();

            $table->index(['campaign_id', 'created_at']);
            $table->index(['campaign_id', 'channel', 'compacted']);
            $table->index(['turn_id', 'channel']);
            $table->index('recipient_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
