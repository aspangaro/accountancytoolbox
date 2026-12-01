# CHANGELOG ACCOUNTANCYTOOLBOX FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).`

### [Unreleased]
## Added
- Tableau de bord comptabilité (`index.php`) :
  - Bandeau de sélection d'exercice fiscal (`llx_accounting_fiscalyear`) ou de périodicité personnalisée (dates libres)
  - Tuile « Préparation clôture » calculant le score d'avancement global (`ClosureScoreCalculator`) avec barre de progression, badge de niveau, répartition interne / cabinet et modale explicative détaillée des critères
- Plan de révision des comptes (`revision/revision.php`) :
  - Nouvelle page dédiée aux cabinets comptables, basée sur la balance (`BookKeeping::fetchAllBalance()`), avec comparaison automatique N / N-1 (variation en montant et en pourcentage)
  - Regroupement par classe comptable (1 à 7) avec sous-totaux et compteur d'avancement global et par classe
  - Panneau de révision par compte et par exercice : statuts (`À revoir`, `En cours`, `Point en suspens`, `Revu`), prise de notes persistante, raccourcis clavier (`F1`, `F2`, `F3`, `F4`, `Ctrl+Entrée`) et mode plein écran
  - Nouvelle table SQL dédiée `llx_accountancytoolbox_revision` indexée par `(entity, account_number, fiscal_year)`
- Saisie en masse des écritures (`od_kilometer.php`) :
  - Grille de saisie rapide par lot équilibré avec sélection du journal directement par ligne (héritage automatique du journal de la ligne précédente et gestion par pièce/journal lors de l'enregistrement transactionnel dans `llx_accounting_bookkeeping`)
  - Bouton et popover de raccourcis clavier en haut à droite (`F1`, `F2`, `F7`, `Ctrl+D`, `Ctrl+Suppr`, `Entrée`, `Ctrl+S`, `Échap`) et mode plein écran
- Questionnaire public de déploiement comptable (`public/onboarding.php`) :
  - Adaptation visuelle reprenant le logo société (`MAIN_INFO_SOCIETE_LOGO_SQUARRED` / `MAIN_INFO_SOCIETE_LOGO`) et les constantes d'IHM (`THEME_ELDY_*`, `THEME_ELDY_BORDER_RADIUS`)
  - Internationalisation complète via `$langs->trans(...)`

## Changed
- Tableau de bord comptabilité (`lib/accountancytoolbox.lib.php` / `index.php`) :
  - Réorganisation native de la première ligne de tuiles dans l'ordre : 1) Préparation clôture, 2) À traiter, 3) Configuration à faire
  - Ajout du paramètre optionnel `$closureTileHtml` à `accountancytoolboxGetTiles()` pour injecter la tuile de score directement dans la grille flexbox native Dolibarr
- Plan de révision des comptes (`revision/revision.php`) :
  - Remplacement du bandeau de raccourcis en bas de page par un bouton/popover « Raccourcis (F1) » en haut à droite
  - Positionnement par défaut du panneau de révision en bas de la grille avec sélecteur de disposition (« En bas » / « À droite ») persisté en `localStorage`
- Saisie en masse des écritures (`od_kilometer.php`) :
  - Suppression du bandeau de raccourcis inférieur au profit du bouton « Raccourcis (F1) » en haut à droite et déplacement de la saisie du journal au niveau des lignes d'écritures

### [0.8.0] - 2026-12-01
## Added
- Portail comptable pour le cabinet (fusion du module ComptaPortal dans AccountancyToolbox) :
  - Portail public sécurisé : invitations nominatives, connexion avec mot de passe + code à usage unique par e-mail (OTP), verrouillage après échecs répétés et expiration de session
  - Consultation, recherche multicritère, téléchargement individuel ou par lot (ZIP avec manifeste et empreintes SHA-256), envoi par e-mail et récupération des factures clients / fournisseurs, notes de frais et justificatifs
  - API REST des documents : jeton Bearer nominatif et révocable, lecture seule, limitée en débit et journalisée
  - Journal de sécurité et de transmission : connexions, OTP, téléchargements, appels API et cycle de vie des factures (trigger), adresses IP et navigateurs hachés (RGPD)
  - Administration depuis l'onglet « Cabinet comptable » : coordonnées du cabinet, répartition des missions, activation du portail en un clic (AJAX), invitations, comptes, transmissions et journal d'audit
  - 6 tables SQL dédiées (`llx_accountancytoolbox_portal_*`), 4 permissions dédiées, e-mail d'invitation personnalisé (logo société, bouton, lien de secours, signature de l'émetteur)
- Widget « Portail comptable » sur l'accueil comptabilité (comptes actifs, invitations en attente, transmissions sur 30 jours, raccourcis)

## Changed
- Widget « Chiffre d'affaires » : infobulle au survol du graphique affichant les valeurs du mois pour N et N-1, légende traduite (fr / en)
- Librairie unique `lib/accountancytoolbox.lib.php` (fusion du lib du portail) et navigation latérale unifiée des pages d'administration (motif de la configuration fiscale)
- Clés de langue du portail renommées `ATBPortal*` et regroupées dans un fichier dédié `langs/<lang>/portal.lang` avec traduction anglaise complète
- Page de documentation intégrée (`admin/documentation.php`) : sommaire, 12 sections dont une section « Portail comptable » détaillée
- Conformité PSR-2 des fichiers du portail et double en-tête de copyright (KSI 30 / Alexandre Spangaro)

### [0.7.0] - 2026-11-24
## Added
- Audit comptable et révision :
  - Audit du plan comptable (conformité aux référentiels PCG / Associations et gestion enrichie des comptes)
  - Audit des comptes par défaut, de la situation comptable et du Grand Livre / FEC avec panneau de correction assistée
  - Audit des factures clients (doublons, risques de double encaissement, avoirs à émettre, expéditions non facturées, avoirs dormants)
  - Audit des factures fournisseurs (doublons, risques de double règlement, avoirs à réclamer, avoirs dormants)
  - Configuration dédiée dans l'administration pour activer ou désactiver chaque point de contrôle individuellement
- Balance âgée fournisseurs : nouvelle page dédiée avec synthèse des alertes d'audit fournisseurs
- Module TVA dédié (`tva/`) : déclaration de TVA, gestion des taux sur notes de frais et suivi des seuils de franchise
- Rapports financiers : ajout des états de synthèse (Bilan, Compte de résultat et Soldes Intermédiaires de Gestion - SIG)
- Nettoyage des lignes bancaires (`bank_statements_cleaner.php`) : outil de nettoyage contrôlée des rapprochements
- Onboarding cabinet comptable : génération d'un lien public sécurisé permettant au cabinet de renseigner ses coordonnées et préférences de paramétrage avant validation

## Changed
- Version minimale requise de Dolibarr portée à la v19.0 (support de la clôture annuelle comptable)
- Échéances fiscales : prise en compte de la répartition des missions entre l'entreprise et le cabinet comptable
- Administration : refonte de la configuration fiscale France (régime, liasse applicable, réintégrations fiscales) avec navigation latérale unifiée
- Tableau de bord comptabilité : améliorations visuelles et ajout des indicateurs synthétiques d'audit
- Documentation intégrée : enrichissement des guides sur les tâches planifiées (Cron) et la renumérotation des tiers

### [0.6.0] - 2026-11-06
## Added
- Nouvelle page index pour la comptabilité style dashboard
- Ajout d'un widget d'affichage du CA avec comparatif N-1
- Outil d'anonymisation / pseudonymisation du FEC

## Removed
- Outil de chargement des fichiers bancaires en lien avec le module de suivi bancaire (Isolé dans un module spécifique)

### [0.5.0] - 2026-10-11
## Added
- Balance âgée clients : nouvelle page (menu Facturation > Factures clients) avec tranches Non échu / 1-30 j / 31-60 j / 61-90 j / > 90 j, détail par facture, sous-total par tiers et total général
  - Filtre par date de référence et par tiers
  - Option pour exclure les factures non échues
  - Nombre de factures affiché dans le titre
  - Export CSV et PDF (paysage) depuis les boutons en haut à droite
  - Nouvelle permission « Lire la balance âgée clients »
- Capital social : gestion des actionnaires et de la répartition du capital (liste, fiche, notes, documents, événements) avec permissions lecture / écriture dédiées
- Échéances fiscales : pages « À venir » et « Historique », action « Marquer comme réalisé » avec permission dédiée
- Charges / produits constatés d'avance (PCA / CCA) : page de gestion, activable dans la configuration, avec permissions lecture / création
- Renumérotation des comptes tiers (clients / fournisseurs)
- Seuils de TVA : page de suivi dans l'administration
- Paramètres fiscaux France : page de configuration dédiée
- Widgets (boxes) pour le tableau de bord comptabilité :
  - Écritures déséquilibrées
  - Échéances fiscales
  - Doublons
  - Factures en retard
  - Clients à relancer
  - Graphique de la balance âgée
- Tâches planifiées (cron) :
  - Validation automatique des liaisons comptables (factures clients, fournisseurs, notes de frais)
  - Écriture automatique des transferts en comptabilité
- API REST : endpoint des journaux comptables
- Administration : onglets Paramètres, Paramètres fiscaux, Seuils TVA, PCA/CCA, Cron, API, Support et Documentation
- Administration : nouvel onglet Documentation complet

### [0.2.1] - 2026-05-02
## Fixed
- Corrections warning + décalage colonne sur la page de renumérotation des tiers

### [0.2.0] - 2026-03-13
## Added
- Ajout page support dans admin
- Chargement des données bancaires : ajout d'une page de chargement des données bancaires permettant d'importer vos relevés bancaires par glisser-déposer (CFONB / OFX / CSV) avec détection des doublons.
  - Attention : Nécessite le module de suivi bancaire (avec ou sans clé d'utilisation)
  - Menu import bancaire réagit à la présence du module

## Changed
- Diverses corrections
- MAJ langues

## [0.1.3] - 2025-12-11
- liste rénumérotage : ajout de la gestion des codes clients/fournisseurs

## [0.1.2] - 2025-11-20
- Correction liste renumérotage

## [0.1.0] - 2024-01-01
Initial version
