<?php

declare(strict_types=1);

namespace Peppol\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Peppol\Formats\XmlExporter;
use Peppol\Models\InvoiceLine;
use Peppol\Tests\InvoiceTestHelpers;

/**
 * Test ciblé de l'export UBL du total de TVA (BG-23 / cac:TaxTotal).
 *
 * Démarche et raison du test :
 *
 * 1. Construire une facture avec deux lignes relevant de deux taux de TVA
 *    différents : 100,00 EUR à 21 % (21,00 EUR de TVA) et 200,00 EUR à
 *    3 % (6,00 EUR de TVA).
 * 2. Calculer les totaux côté modèle. On obtient deux ventilations TVA
 *    (cac:TaxSubtotal) et un total de TVA de 27,00 EUR.
 * 3. Exporter la facture en UBL 2.1 puis interroger le XML par XPath,
 *    avec les namespaces UBL explicitement enregistrés.
 * 4. Vérifier qu'il existe exactement un cac:TaxTotal, qu'il contient
 *    exactement deux cac:TaxSubtotal, et que son cbc:TaxAmount vaut
 *    27,00 EUR. Vérifier aussi les bases et taxes de chaque sous-total.
 *
 * Le point essentiel est la cardinalité : UBL attend un seul cac:TaxTotal
 * au niveau facture, contenant un cbc:TaxAmount global et les différents
 * cac:TaxSubtotal. Le test évite donc de se limiter à vérifier la présence
 * d'un montant de TVA : l'ancien défaut (un cac:TaxTotal par ventilation)
 * aurait satisfait une simple assertion de présence.
 *
 * Ce test porte volontairement sur l'export XML, pas sur le calcul TVA :
 * calculateTotals() est appelé explicitement avant l'export afin de préparer
 * un modèle cohérent. Il ne teste pas le comportement de l'import XML ni
 * la conservation de montants volontairement discordants.
 */
class XmlTaxTotalTest extends TestCase
{
    use InvoiceTestHelpers;

    public function testUneSeuleBaliseTaxTotalContientToutesLesVentilations(): void
    {
        $invoice = new \PeppolInvoice('TEST-TAX-TOTAL-001', '2025-03-15');
        $invoice->setDueDate('2025-04-15');
        $invoice->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $invoice->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));

        $invoice->addInvoiceLine(
            new InvoiceLine('1', 'Article au taux de 21 %', 1.0, 'C62', 100.00, 'S', 21.0)
        );
        $invoice->addInvoiceLine(
            new InvoiceLine('2', 'Article au taux de 3 %', 1.0, 'C62', 200.00, 'S', 3.0)
        );
        $invoice->calculateTotals();

        $xml = (new XmlExporter($invoice))->toUbl21();

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'L’export doit produire un XML bien formé.');

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace(
            'ubl',
            'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2'
        );
        $xpath->registerNamespace(
            'cac',
            'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2'
        );
        $xpath->registerNamespace(
            'cbc',
            'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2'
        );

        $taxTotals = $xpath->query('/ubl:Invoice/cac:TaxTotal');
        $this->assertNotFalse($taxTotals);
        $this->assertCount(
            1,
            $taxTotals,
            'La facture doit contenir un seul cac:TaxTotal, quel que soit le nombre de taux.'
        );

        $taxAmount = $xpath->query('/ubl:Invoice/cac:TaxTotal/cbc:TaxAmount');
        $this->assertNotFalse($taxAmount);
        $this->assertCount(1, $taxAmount, 'Le total global de TVA doit être unique.');
        $this->assertSame('27.00', trim($taxAmount->item(0)->textContent));

        $subtotals = $xpath->query('/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal');
        $this->assertNotFalse($subtotals);
        $this->assertCount(2, $subtotals, 'Chaque taux doit être représenté par un TaxSubtotal.');

        $details = $xpath->query(
            '/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount'
        );
        $this->assertNotFalse($details);
        $this->assertCount(2, $details);
        $this->assertSame('100.00', trim($details->item(0)->textContent));
        $this->assertSame('200.00', trim($details->item(1)->textContent));

        $taxes = $xpath->query(
            '/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount'
        );
        $this->assertNotFalse($taxes);
        $this->assertCount(2, $taxes);
        $this->assertSame('21.00', trim($taxes->item(0)->textContent));
        $this->assertSame('6.00', trim($taxes->item(1)->textContent));
    }
}
