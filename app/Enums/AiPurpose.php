<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Objet d'un appel. Determine le modele par defaut : Sonnet pour ce qui
 * demande de la qualite de recit, Haiku pour les taches simples, Batch pour
 * ce qui n'est pas urgent.
 */
enum AiPurpose: string
{
    case Narration = 'narration';
    case CreationFiche = 'creation_fiche';
    case OuvertureScene = 'ouverture_scene';

    /** L'epilogue, ecrit une seule fois, quand la partie s'acheve. */
    case Conclusion = 'conclusion';

    case Compactage = 'compactage';
    case ResumeScene = 'resume_scene';
    case RecapSeance = 'recap_seance';
    case Image = 'image';

    /** Une synthese vocale OpenAI, comptee en signes et non en tokens. */
    case Voix = 'voix';

    /** Le recap de fin de seance n'est pas urgent : il part en lot. */
    public function passeParLot(): bool
    {
        return $this === self::RecapSeance;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Narration => 'Narration du MJ',
            self::CreationFiche => 'Création de fiche',
            self::OuvertureScene => 'Ouverture de scène',
            self::Conclusion => 'Conclusion de la partie',
            self::Compactage => 'Compactage de mémoire',
            self::ResumeScene => 'Résumé de scène',
            self::RecapSeance => 'Récapitulatif de séance',
            self::Image => 'Image',
            self::Voix => 'Synthèse vocale',
        };
    }
}
