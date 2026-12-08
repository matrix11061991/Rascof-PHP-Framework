<?php
/**
 * Vos propres fonctions utilitaires (chargées automatiquement).
 */

/** Exemple : formate une date ISO en date française. */
function date_fr(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '';
}
