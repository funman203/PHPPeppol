<?php

declare(strict_types=1);

namespace Peppol\Exceptions;

use Peppol\Core\InvoiceBase;

/**
 * Levée en mode lenient (strict=false) quand l'import réussit mais présente
 * des anomalies : champs invalides chargés tels quels, et/ou écarts entre les
 * totaux et ventilations TVA déclarés dans le XML et les valeurs recalculées
 * depuis les lignes.
 *
 * La facture est toujours récupérable via getInvoice().
 *
 * @package Peppol\Exceptions
 */
class ImportWarningException extends \RuntimeException
{
    private InvoiceBase $invoice;

    /** @var array<string, array{declared: float, calculated: float, diff: float}> */
    private array $warnings;

    /** @var array<string> */
    private array $anomalies;

    /**
     * @param InvoiceBase                                                           $invoice
     * @param array<string, array{declared: float, calculated: float, diff: float}> $warnings
     * @param array<string>                                                         $anomalies
     */
    public function __construct(InvoiceBase $invoice, array $warnings = [], array $anomalies = [])
    {
        $this->invoice   = $invoice;
        $this->warnings  = $warnings;
        $this->anomalies = $anomalies;

        $parts = [];
        if (!empty($warnings)) {
            $parts[] = count($warnings) . ' écart(s) de totaux';
        }
        if (!empty($anomalies)) {
            $parts[] = count($anomalies) . ' anomalie(s) de champs';
        }

        parent::__construct('Import lenient avec ' . implode(', ', $parts) . '.');
    }

    /** Facture importée — toujours utilisable malgré les avertissements. */
    public function getInvoice(): InvoiceBase
    {
        return $this->invoice;
    }

    /**
     * Écarts entre les montants déclarés dans le XML et les montants recalculés.
     * Les clés vatBreakdown.* identifient les écarts de bases ou montants TVA
     * dans les TaxSubtotal.
     */
    /** @return array<string, array{declared: float, calculated: float, diff: float}> */
    public function getWarnings(): array
   {
        return $this->warnings;
    }

    /** Champs invalides qui ont été chargés tels quels (BIC malformé, unitCode inconnu, etc.). */
    /** @return array<string> */
    public function getAnomalies(): array
    {
        return $this->anomalies;
    }
}