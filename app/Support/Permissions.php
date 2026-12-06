<?php

namespace App\Support;

/**
 * Noms des permissions de l'application (Spatie), en un seul endroit : contrôleurs, modèles, routes
 * (« 'can:' . Permissions::VOIR_OEV ») et seeder des rôles (RolePermissionSeeder). Les vues Blade (@can)
 * gardent le nom en clair : un nom modifié ici doit l'être aussi là-bas.
 */
final class Permissions
{
    // Utilisateurs, rapports et administration
    public const VOIR_UTILISATEURS = 'voir utilisateurs';
    public const CREER_UTILISATEURS = 'créer utilisateurs';
    public const MODIFIER_UTILISATEURS = 'modifier utilisateurs';
    public const SUPPRIMER_UTILISATEURS = 'supprimer utilisateurs';
    public const VOIR_RAPPORTS = 'voir rapports';
    public const GERER_PARAMETRES = 'gérer paramètres';
    public const GERER_ROLES = 'gérer rôles';

    // Circuit du dossier enfant : DP (constituer) → DR (valider) → niveau central (intégrer)
    public const VOIR_OEV = 'voir OEV';
    public const CONSTITUER_DOSSIERS = 'constituer dossiers';
    public const VALIDER_DOSSIERS = 'valider dossiers';
    public const INTEGRER_OEV = 'intégrer OEV';

    // Plaintes des usagers : niveau central (consultation et extraction)
    public const VOIR_PLAINTES = 'voir plaintes';

    // Parrainage : sessions et répertoire des parrains gérés par le niveau central, consultés par tous ;
    // appuis des partenaires enregistrés par le DP (sa province) et le niveau central
    public const VOIR_PARRAINAGE = 'voir parrainage';
    public const GERER_SESSIONS_PARRAINAGE = 'gérer sessions parrainage';
    public const GERER_PARRAINS = 'gérer parrains';
    public const ENREGISTRER_APPUIS = 'enregistrer appuis';

    /**
     * Règle d'accès (Gate, définie dans AppServiceProvider), pas une permission enregistrée : sessions de
     * parrainage (liste, fiche, sélection) réservées au niveau central. Le DR et le DP n'en voient que ce qui
     * concerne leur zone, dans « Listes validées » et le paiement de leurs établissements.
     */
    public const CONSULTER_SESSIONS = 'consulter sessions parrainage';

    /**
     * Règle d'accès (Gate) : suivi des appuis des parrains par le DP (sa province) et le DR (sa région), qui
     * constatent que l'enfant a reçu l'appui. Les appuis eux-mêmes sont enregistrés par la DGFE seule.
     */
    public const CONSTATER_APPUIS = 'constater appuis';

    // Suivi de fin d'année des parrainés : le DP (sa province) et le niveau central
    public const SUIVRE_PARRAINAGES = 'suivre parrainages';

    // Journal d'audit : administrateurs (superAdmin et administrateur reçoivent toutes les permissions)
    public const VOIR_JOURNAL = 'voir journal';
}
