<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mode démo MLM (calcul / sync historique)
    |--------------------------------------------------------------------------
    |
    | true  = phase de démo : recalculate + CommissionHistoryToCommissionsSync autorisés
    | false = production : runtime uniquement, écriture historique bloquée
    |
    */
    'demo_mode_enabled' => env('MLM_DEMO_MODE', false),

    /*
    |--------------------------------------------------------------------------
    | Affichage des commissions (périodes)
    |--------------------------------------------------------------------------
    |
    | Les périodes strictement antérieures à cette valeur (YYYY-MM) sont
    | exclues des écrans admin / caisse / sélecteurs de mois.
    | Les données restent en base (FIFO portefeuille, audit).
    |
    */
    'commissions_display_from' => env('MLM_COMMISSIONS_DISPLAY_FROM', '2026-01'),

    /*
    |--------------------------------------------------------------------------
    | Recalcul des grades après import PV
    |--------------------------------------------------------------------------
    |
    | Budget temps d'un lot (secondes). La file Flex Laravel Cloud coupe
    | les jobs vers 90 s : chaque lot doit rester en dessous, puis enchaîner.
    |
    */
    'rank_recalc_time_budget' => (int) env('MLM_RANK_RECALC_TIME_BUDGET', 70),
];
