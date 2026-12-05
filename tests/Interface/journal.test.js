import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { usePartieStore } from '@/Stores/partie';

vi.mock('@inertiajs/vue3', () => ({
    router: { reload: vi.fn() },
}));

import { router } from '@inertiajs/vue3';

/**
 * CE TEST EXISTE POUR UN BUG PRECIS, constate en partie de test.
 *
 * Le journal s'enrichissait en direct, l'avis en bas d'écran l'annonçait,
 * mais l'onglet Journal restait figé sur l'état du chargement de la page :
 * il fallait recharger soi-même pour trouver les entrées que l'avis venait
 * d'annoncer. L'événement ne porte que le type et le titre, le contenu se
 * redemande donc au serveur, par un rechargement partiel qui ne touche ni
 * au fil ni au défilement.
 */
describe('le journal se met à jour en direct', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        vi.clearAllMocks();
    });

    it('redemande le journal au serveur quand une entrée arrive', () => {
        const store = usePartieStore();

        store.annoncerLeJournal({
            entrees: [{ type: 'pnj', titre: 'Le prévôt Fougère' }],
        });

        expect(store.journalRecu.entrees).toHaveLength(1);
        expect(router.reload).toHaveBeenCalledWith({
            only: ['journal'],
            preserveScroll: true,
        });
    });

    it('ne recharge rien pour un événement vide', () => {
        const store = usePartieStore();

        store.annoncerLeJournal({ entrees: [] });

        expect(store.journalRecu).toBeNull();
        expect(router.reload).not.toHaveBeenCalled();
    });
});
