<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\DiceRoll;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un de vient de tomber.
 *
 * Diffuse au moment du calcul, donc AVANT la narration qui en decoule : les
 * joueurs voient le resultat brut, puis ce que le MJ en fait. C'est la
 * transparence qu'exigent les regles.
 */
class DiceRolled implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public DiceRoll $jet) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->jet->campaign_id);
    }

    public function broadcastAs(): string
    {
        return 'des.lances';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->jet->loadMissing(['character:id,name', 'turn']);

        return [
            'jet' => [
                'id' => $this->jet->id,
                'tour' => $this->jet->turn?->number,
                'expression' => $this->jet->expression,
                'des' => array_merge(...array_column($this->jet->results, 'resultats')),
                'modificateur' => $this->jet->modifier,
                'total' => $this->jet->total,
                'difficulte' => $this->jet->difficulty,
                'reussi' => $this->jet->estReussi(),
                'critique' => $this->jet->critical_success,
                'echecCritique' => $this->jet->critical_failure,
                'personnage' => $this->jet->character?->name,
                'raison' => $this->jet->reason,
                // Un jet qui arrive apres coup etait SECRET. Le dire est ce
                // qui rend l'honnetete verifiable : la table voit le de, la
                // difficulte, et qu'il avait ete lance plus tot.
                'revele' => $this->jet->secret,
                'date' => $this->jet->created_at->format(DATE_RFC3339_EXTENDED),
            ],
        ];
    }
}
