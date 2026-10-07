<?php

declare(strict_types=1);

namespace Domain\Accounting\Chart;

use InvalidArgumentException;

/**
 * The seeded subsets of the two OHADA charts. Class roots (1 digit) and groups
 * (2 digits) make the hierarchy; the parent of an account is the longest code in
 * the same chart that prefixes it. Admins may add accounts later.
 *
 * TO BE CONFIRMED BY THE ACCOUNTANT: the codes are a proposal (see config/accounting.php).
 */
final class ChartCatalogue
{
    public const CHARTS = [
        'syscohada' => 'SYSCOHADA révisé (2017)',
        'sycebnl' => 'SYCEBNL (entités à but non lucratif)',
    ];

    private const COMMON = [
        '1' => 'Comptes de ressources durables',
        '13' => 'Résultat net de l\'exercice',
        '1300' => 'Résultat de l\'exercice',
        '2' => 'Comptes d\'actif immobilisé',
        '24' => 'Matériel, mobilier',
        '2440' => 'Matériel et mobilier de bureau',
        '4' => 'Comptes de tiers',
        '40' => 'Fournisseurs et comptes rattachés',
        '4011' => 'Fournisseurs',
        '41' => 'Clients / membres et comptes rattachés',
        '4111' => 'Membres - cotisations à recevoir',
        '44' => 'État et collectivités publiques',
        '4471' => 'État, impôts retenus à la source',
        '47' => 'Débiteurs et créditeurs divers',
        '4710' => 'Compte d\'attente - paiements à affecter',
        '5' => 'Comptes de trésorerie',
        '52' => 'Banques',
        '5210' => 'Banques locales',
        '55' => 'Instruments de monnaie électronique',
        '5521' => 'Monnaie électronique - MTN Mobile Money',
        '5522' => 'Monnaie électronique - Orange Money',
        '57' => 'Caisse',
        '5710' => 'Caisse siège',
        '58' => 'Virements internes',
        '5850' => 'Virements de fonds',
        '6' => 'Comptes de charges des activités ordinaires',
        '63' => 'Autres services extérieurs',
        '6310' => 'Frais bancaires et commissions mobile money',
        '6380' => 'Autres charges externes (projets)',
        '66' => 'Charges de personnel',
        '6610' => 'Rémunérations du personnel',
        '7' => 'Comptes de produits des activités ordinaires',
        '70' => 'Ventes / prestations',
        '7090' => 'Rabais, remises et remboursements accordés',
        '8' => 'Comptes des autres charges et produits (HAO)',
    ];

    private const SPECIFIC = [
        'syscohada' => [
            '10' => 'Capital',
            '1010' => 'Capital / fonds propres',
            '47' => 'Débiteurs et créditeurs divers',
            '4770' => 'Produits constatés d\'avance - fonds affectés aux projets',
            '7061' => 'Cotisations des membres',
            '7062' => 'Abonnements aux formules',
            '71' => 'Subventions d\'exploitation',
            '7180' => 'Autres subventions - fonds de projets utilisés',
        ],
        'sycebnl' => [
            '10' => 'Fonds associatifs',
            '1020' => 'Fonds associatifs sans droit de reprise',
            '19' => 'Fonds dédiés',
            '1950' => 'Fonds dédiés sur contributions affectées aux projets',
            '75' => 'Cotisations, dons et autres produits',
            '7561' => 'Cotisations des membres',
            '7068' => 'Abonnements aux formules (prestations)',
            '7590' => 'Report des ressources non utilisées (fonds dédiés)',
        ],
    ];

    /** @return array<string, string> code => name, sorted by code */
    public static function accounts(string $chart): array
    {
        if (! isset(self::CHARTS[$chart])) {
            throw new InvalidArgumentException("Unknown chart {$chart}.");
        }

        $accounts = self::SPECIFIC[$chart] + self::COMMON;
        ksort($accounts, SORT_STRING);

        return $accounts;
    }

    /** Longest other code in $codes that prefixes $code, or null for a class root. */
    public static function parentOf(string $code, array $codes): ?string
    {
        for ($len = strlen($code) - 1; $len >= 1; $len--) {
            $candidate = substr($code, 0, $len);
            if (in_array($candidate, $codes, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /** asset|liability|equity|revenue|expense|mixed by OHADA class. */
    public static function typeOf(string $code): string
    {
        return match ($code[0]) {
            '1' => 'equity',
            '2', '3', '5' => 'asset',
            '4' => 'mixed',
            '6' => 'expense',
            '7' => 'revenue',
            default => 'mixed',
        };
    }
}
