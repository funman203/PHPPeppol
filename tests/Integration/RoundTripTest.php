<?php

declare(strict_types=1);

namespace Peppol\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Peppol\Tests\InvoiceTestHelpers;
use Peppol\Models\InvoiceLine;
use Peppol\Models\AllowanceCharge;
use Peppol\Models\PaymentInfo;
use Peppol\Models\ExternalDocumentReference;
use Peppol\Formats\InvoiceHtmlRenderer;
use Peppol\Formats\XmlExporter;

/**
 * Tests d'intégration : round-trip PHP → XML → PHP.
 * Flux : PeppolInvoice → XmlExporter::toUbl21() → PeppolInvoice::fromXml()
 */
class RoundTripTest extends TestCase
{
    use InvoiceTestHelpers;

    // =========================================================================
    // Champs racine
    // =========================================================================

    public function testRoundTripChampsRacine(): void
    {
        $original = $this->buildInvoiceBase();
        $imported = $this->roundTrip($original);

        $this->assertSame($original->getInvoiceNumber(), $imported->getInvoiceNumber(), 'BT-1');
        $this->assertSame($original->getIssueDate(), $imported->getIssueDate(), 'BT-2');
        $this->assertSame($original->getDocumentCurrencyCode(), $imported->getDocumentCurrencyCode(), 'BT-5');
        $this->assertSame($original->getDueDate(), $imported->getDueDate(), 'BT-9');
    }

    // =========================================================================
    // Références document
    // =========================================================================

    public function testRoundTripReferences(): void
    {
        $original = $this->buildInvoiceBase();
        $original->setPurchaseOrderReference('PO-2025-001');
        $original->setSalesOrderReference('SO-555');
        $original->setContractReference('CONTRAT-XY');
        $original->setProjectReference('PROJ-42');
        $original->setBuyerReference('REF-ACHETEUR');
        $original->setPrecedingInvoiceReference('INV-2024-099', '2024-11-15');

        $imported = $this->roundTrip($original);

        $this->assertSame('PO-2025-001', $imported->getPurchaseOrderReference(), 'BT-13');
        $this->assertSame('SO-555', $imported->getSalesOrderReference(), 'BT-14');
        $this->assertSame('CONTRAT-XY', $imported->getContractReference(), 'BT-12');
        $this->assertSame('PROJ-42', $imported->getProjectReference(), 'BT-11');
        $this->assertSame('REF-ACHETEUR', $imported->getBuyerReference(), 'BT-10');
        $this->assertSame('INV-2024-099', $imported->getPrecedingInvoiceNumber(), 'BT-25');
        $this->assertSame('2024-11-15', $imported->getPrecedingInvoiceDate(), 'BT-26');
    }

    public function testImportBillingReferenceKeepsNumberAndDateInSameGroup(): void
    {
        $invoice = $this->buildInvoiceBase();
        $xml = (new XmlExporter($invoice))->toUbl21();

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        $supplierParty = $xpath->query('/ubl:Invoice/cac:AccountingSupplierParty')->item(0);
        $this->assertNotNull($supplierParty);

        // Le premier groupe ne contient volontairement pas de date.
        // La date du second groupe ne doit pas lui être attribuée.
        foreach ([
            ['FIRST-REFERENCE', null],
            ['SECOND-REFERENCE', '2024-12-01'],
        ] as [$number, $date]) {
            $billingReference = $dom->createElementNS(
                'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
                'cac:BillingReference'
            );
            $documentReference = $dom->createElementNS(
                'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
                'cac:InvoiceDocumentReference'
            );
            $documentReference->appendChild($dom->createElementNS(
                'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
                'cbc:ID',
                $number
            ));
            if ($date !== null) {
                $documentReference->appendChild($dom->createElementNS(
                    'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
                    'cbc:IssueDate',
                    $date
                ));
            }
            $billingReference->appendChild($documentReference);
            $supplierParty->parentNode?->insertBefore($billingReference, $supplierParty);
        }

        $imported = \PeppolInvoice::fromXml($dom->saveXML(), strict: true);

        $this->assertSame('FIRST-REFERENCE', $imported->getPrecedingInvoiceNumber());
        $this->assertNull($imported->getPrecedingInvoiceDate());
    }

    // =========================================================================
    // BG-14 — Période de facturation header
    // =========================================================================

    public function testRoundTripInvoicePeriod(): void
    {
        $original = $this->buildInvoiceBase();
        $original->setInvoicePeriod('2025-02-01', '2025-02-28');

        $imported = $this->roundTrip($original);

        $this->assertSame('2025-02-01', $imported->getInvoicePeriodStartDate(), 'BT-73');
        $this->assertSame('2025-02-28', $imported->getInvoicePeriodEndDate(), 'BT-74');
    }

    // =========================================================================
    // Lignes — champs de base
    // =========================================================================

    public function testRoundTripLignesBase(): void
    {
        $original = $this->buildInvoiceBase();
        $line = new InvoiceLine(
            '1', 'Pompe hydraulique HPX-200', 3.0, 'C62', 450.00, 'S', 21.0,
            'Pompe à engrenages haute pression 200 bar'
        );
        $original->addInvoiceLine($line);
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $lines = $imported->getInvoiceLines();

        // La facture de base contient déjà 1 ligne — la nouvelle est en position 1
        $il = null;
        foreach ($lines as $l) {
            if ($l->getId() === '1' && $l->getName() === 'Pompe hydraulique HPX-200') {
                $il = $l;
                break;
            }
        }
        $this->assertNotNull($il, 'Ligne "Pompe hydraulique HPX-200" non trouvée');
        $this->assertSame('1', $il->getId(), 'BT-126');
        $this->assertEqualsWithDelta(3.0, $il->getQuantity(), 0.001, 'BT-129');
        $this->assertSame('C62', $il->getUnitCode(), 'BT-130');
        $this->assertEqualsWithDelta(450.00, $il->getUnitPrice(), 0.01, 'BT-146');
        $this->assertSame('S', $il->getVatCategory(), 'BT-151');
        $this->assertEqualsWithDelta(21.0, $il->getVatRate(), 0.01, 'BT-152');
    }

    public function testRoundTripIdentifiantObjetFactureLigne(): void
    {
        $original = $this->buildInvoiceBase();
        $line = $original->getInvoiceLines()[0];
        $line->setInvoicedObjectIdentifier('OBJ-2025-001');

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        $this->assertSame(
            'OBJ-2025-001',
            $xpath->query('/ubl:Invoice/cac:InvoiceLine/cac:DocumentReference/cbc:ID')->item(0)?->textContent
        );
        $this->assertSame(
            '130',
            $xpath->query('/ubl:Invoice/cac:InvoiceLine/cac:DocumentReference/cbc:DocumentTypeCode')->item(0)?->textContent
        );
    }

    public function testRoundTripLigneNoteEtReference(): void
    {
        $original = new \PeppolInvoice('INV-NOTE-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));

        $line = new InvoiceLine('1', 'Service maintenance', 1.0, 'C62', 200.00, 'S', 21.0);
        $line->setLineNote('Intervention du 15/01/2025 - Ticket #4521');
        $line->setOrderLineReference('PO-LINE-3');
        $original->addInvoiceLine($line);
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $il = $imported->getInvoiceLines()[0];

        $this->assertSame('Intervention du 15/01/2025 - Ticket #4521', $il->getLineNote(), 'BT-127');
        $this->assertSame('PO-LINE-3', $il->getOrderLineReference(), 'BT-132');
    }

    public function testRoundTripLignePeriode(): void
    {
        $original = new \PeppolInvoice('INV-PERIOD-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));

        $line = new InvoiceLine('1', 'Abonnement mensuel', 1.0, 'C62', 99.00, 'S', 21.0);
        $line->setLinePeriod('2025-03-01', '2025-03-31');
        $original->addInvoiceLine($line);
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $il = $imported->getInvoiceLines()[0];

        $this->assertSame('2025-03-01', $il->getLinePeriodStartDate(), 'BT-134');
        $this->assertSame('2025-03-31', $il->getLinePeriodEndDate(), 'BT-135');
    }

    // =========================================================================
    // BT-155/156/157/158/159
    // =========================================================================

    public function testRoundTripIdentifiantsArticle(): void
    {
        $original = new \PeppolInvoice('INV-IDS-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));

        $line = new InvoiceLine('1', 'Vérin hydraulique V-40', 2.0, 'C62', 320.00, 'S', 21.0);
        $line->setSellerItemId('VERIN-V40')
             ->setBuyerItemId('ART-BUYER-999')
             ->setStandardItemId('3700000040001', '0160')
             ->setItemClassificationCode('23152000', 'STI')
             ->setOriginCountryCode('DE');
        $original->addInvoiceLine($line);
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $il = $imported->getInvoiceLines()[0];

        $this->assertSame('VERIN-V40', $il->getSellerItemId(), 'BT-155');
        $this->assertSame('ART-BUYER-999', $il->getBuyerItemId(), 'BT-156');
        $this->assertSame('3700000040001', $il->getStandardItemId(), 'BT-157');
        $this->assertSame('0160', $il->getStandardItemSchemeId(), 'BT-157 schemeID');
        $this->assertSame('23152000', $il->getItemClassificationCode(), 'BT-158');
        $this->assertSame('DE', $il->getOriginCountryCode(), 'BT-159');
    }

    // =========================================================================
    // BT-33 — Capital social
    // =========================================================================

    public function testRoundTripCompanyLegalForm(): void
    {
        $original = $this->buildInvoiceBase();
        $original->getSeller()->setCompanyLegalForm('SA au capital de 125 000 EUR');

        $imported = $this->roundTrip($original);

        $this->assertSame(
            'SA au capital de 125 000 EUR',
            $imported->getSeller()->getCompanyLegalForm(),
            'BT-33'
        );
    }

    // =========================================================================
    // Remises et majorations
    // =========================================================================

    public function testRoundTripRemiseDocument(): void
    {
        $original = $this->buildInvoiceBase();
        $original->addAllowanceCharge(
            AllowanceCharge::createAllowance(
                amount: 50.00,
                vatCategory: 'S',
                vatRate: 21.0,
                reason: 'Remise fidélité'
            )
        );
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $allowances = array_values(array_filter(
            $imported->getAllowanceCharges(),
            fn($ac) => $ac->isAllowance()
        ));

        $this->assertCount(1, $allowances);
        $this->assertEqualsWithDelta(50.00, $allowances[0]->getAmount(), 0.01);
        $this->assertSame('Remise fidélité', $allowances[0]->getReason());
    }

    public function testRoundTripRemiseLigne(): void
    {
        $original = new \PeppolInvoice('INV-DISC-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));

        $line = new InvoiceLine('1', 'Article avec remise', 10.0, 'C62', 100.00, 'S', 21.0);
        $line->addAllowanceCharge(
            AllowanceCharge::createAllowance(amount: 50.00, vatCategory: 'S', vatRate: 21.0, reason: 'Remise volume')
        );
        $original->addInvoiceLine($line);
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        // 10×100 - 50 = 950
        $this->assertEqualsWithDelta(950.00, $imported->getInvoiceLines()[0]->getLineAmount(), 0.01);
    }

    // =========================================================================
    // Totaux
    // =========================================================================

    public function testRoundTripTotauxCoherents(): void
    {
        $original = new \PeppolInvoice('INV-TOT-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));

        $original->addInvoiceLine(new InvoiceLine('1', 'Art 1', 5.0, 'C62', 100.00, 'S', 21.0));
        $original->addInvoiceLine(new InvoiceLine('2', 'Art 2', 2.0, 'C62', 250.00, 'S', 21.0));
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $imported->calculateTotals();

        // 5×100 + 2×250 = 500 + 500 = 1000 HT
        $this->assertEqualsWithDelta(1000.00, $imported->getTaxExclusiveAmount(), 0.01, 'HT');
        $this->assertEqualsWithDelta(210.00, $imported->getTotalVatAmount(), 0.01, 'TVA');
        $this->assertEqualsWithDelta(1210.00, $imported->getTaxInclusiveAmount(), 0.01, 'TTC');
    }

    // =========================================================================
    // Paiement
    // =========================================================================

    public function testRoundTripPaiementVirement(): void
    {
        $original = $this->buildInvoiceBase();
        $payment = new PaymentInfo('30', 'BE71096123456769', 'GKCCBEBB', 'INV-2025-001');
        $original->setPaymentInfo($payment);

        $imported = $this->roundTrip($original);
        $pi = $imported->getPaymentInfo();

        $this->assertNotNull($pi);
        $this->assertSame('BE71096123456769', $pi->getIban());
        $this->assertSame('GKCCBEBB', $pi->getBic());
    }

    public function testRoundTripMultiplePaymentMeansKeepTheirFieldsGrouped(): void
    {
        $original = $this->buildInvoiceBase();
        // Le premier bloc n'a pas de compte bancaire ; le second en possède un.
        // Un import par XPath globaux aurait mélangé le code/référence du premier
        // bloc avec l'IBAN/BIC du second.
        $original->addPaymentInfo(new PaymentInfo('48', null, null, 'REF-CARD'));
        $original->addPaymentInfo(new PaymentInfo('30', 'BE71096123456769', 'GKCCBEBB', 'REF-BANK'));

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        $means = $xpath->query('/ubl:Invoice/cac:PaymentMeans');
        $this->assertCount(2, $means);
        $this->assertSame('48', $xpath->query('cbc:PaymentMeansCode', $means->item(0))->item(0)?->textContent);
        $this->assertSame('REF-CARD', $xpath->query('cbc:PaymentID', $means->item(0))->item(0)?->textContent);
        $this->assertSame(0, $xpath->query('cac:PayeeFinancialAccount', $means->item(0))->length);
        $this->assertSame('30', $xpath->query('cbc:PaymentMeansCode', $means->item(1))->item(0)?->textContent);
        $this->assertSame('REF-BANK', $xpath->query('cbc:PaymentID', $means->item(1))->item(0)?->textContent);
        $this->assertSame('BE71096123456769', $xpath->query('cac:PayeeFinancialAccount/cbc:ID', $means->item(1))->item(0)?->textContent);

        $imported = \PeppolInvoice::fromXml($xml, strict: true);
        $this->assertCount(2, $imported->getPaymentInfos());
        $this->assertSame('48', $imported->getPaymentInfos()[0]->getPaymentMeansCode());
        $this->assertSame('REF-CARD', $imported->getPaymentInfos()[0]->getPaymentReference());
        $this->assertNull($imported->getPaymentInfos()[0]->getIban());
        $this->assertSame('30', $imported->getPaymentInfos()[1]->getPaymentMeansCode());
        $this->assertSame('REF-BANK', $imported->getPaymentInfos()[1]->getPaymentReference());
        $this->assertSame('BE71096123456769', $imported->getPaymentInfos()[1]->getIban());
    }

    public function testRoundTripPaymentTermsWithoutPaymentMeans(): void
    {
        $original = $this->buildInvoiceBase();
        $original->setPaymentTerms('Paiement à 30 jours fin de mois');

        $imported = $this->roundTrip($original);

        $this->assertNull($imported->getPaymentInfo());
        $this->assertSame('Paiement à 30 jours fin de mois', $imported->getPaymentTerms());
    }

    public function testRoundTripPrecisionDesNombresSansLimiteDeDecimales(): void
    {
        $original = $this->buildInvoiceBase();
        $line = new InvoiceLine(
            '2',
            'Prestation avec précision tarifaire',
            100.12345,
            'C62',
            0.123456,
            'S',
            21.123456
        );
        $original->addInvoiceLine($line);
        $original->addAllowanceCharge(
            AllowanceCharge::createAllowance(
                amount: 1.23,
                vatCategory: 'S',
                vatRate: 21.123456,
                baseAmount: 10.00,
                multiplierFactorNumeric: 12.345678,
                reason: 'Remise de test'
            )
        );
        $original->calculateTotals();

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        $this->assertSame(
            '100.12345',
            $xpath->query('/ubl:Invoice/cac:InvoiceLine[cbc:ID="2"]/cbc:InvoicedQuantity')->item(0)?->textContent,
            'BT-129 doit conserver ses décimales.'
        );
        $this->assertSame(
            '0.123456',
            $xpath->query('/ubl:Invoice/cac:InvoiceLine[cbc:ID="2"]/cac:Price/cbc:PriceAmount')->item(0)?->textContent,
            'BT-146 ne doit pas être arrondi à deux décimales.'
        );
        $this->assertSame(
            '21.123456',
            $xpath->query('/ubl:Invoice/cac:InvoiceLine[cbc:ID="2"]/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent')->item(0)?->textContent,
            'Le taux de TVA ne doit pas être arrondi à deux décimales.'
        );
        $this->assertSame(
            '12.345678',
            $xpath->query('/ubl:Invoice/cac:AllowanceCharge/cbc:MultiplierFactorNumeric')->item(0)?->textContent,
            'Le pourcentage de remise ne doit pas être arrondi à deux décimales.'
        );
        $this->assertSame(
            '21.123456',
            $xpath->query('/ubl:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent')->item(0)?->textContent,
            'Le taux de TVA de la remise ne doit pas être arrondi à deux décimales.'
        );

        $imported = \PeppolInvoice::fromXml($xml, strict: false);
        $importedLine = array_values(array_filter(
            $imported->getInvoiceLines(),
            static fn(InvoiceLine $candidate) => $candidate->getId() === '2'
        ))[0];

        $this->assertEqualsWithDelta(100.12345, $importedLine->getQuantity(), 0.0000001);
        $this->assertEqualsWithDelta(0.123456, $importedLine->getUnitPrice(), 0.0000001);
        $this->assertEqualsWithDelta(21.123456, $importedLine->getVatRate(), 0.0000001);
        $this->assertEqualsWithDelta(
            12.345678,
            $imported->getAllowanceCharges()[0]->getMultiplierFactorNumeric(),
            0.0000001
        );
    }

    public function testRoundTripMotifExonerationLigne(): void
    {
        $original = new \PeppolInvoice('INV-EXEMPT-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $original->addLine(
            id: '1', name: 'Livraison intracommunautaire', quantity: 1.0,
            unitCode: 'C62', unitPrice: 100.00, vatCategory: 'K', vatRate: 0.0,
            vatExemptionReason: 'VATEX-EU-IC'
        );
        $original->calculateTotals();

        $imported = $this->roundTrip($original);
        $this->assertSame('VATEX-EU-IC', $imported->getInvoiceLines()[0]->getVatExemptionReason());
        $this->assertSame('VATEX-EU-IC', array_values($imported->getVatBreakdown())[0]->getExemptionReason());
    }

    public function testRoundTripTexteMotifExonerationPersonnalise(): void
    {
        $original = new \PeppolInvoice('INV-EXEMPT-TEXT-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $original->addLine(
            id: '1',
            name: 'Livraison intracommunautaire',
            quantity: 1.0,
            unitCode: 'C62',
            unitPrice: 100.00,
            vatCategory: 'K',
            vatRate: 0.0,
            vatExemptionReason: 'VATEX-EU-IC'
        );
        $original->calculateTotals();

        $customText = 'Exonération selon le régime intracommunautaire — texte fourni par le système source.';
        $breakdown = array_values($original->getVatBreakdown())[0];
        $breakdown->setExemptionReasonText($customText);

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        $this->assertSame(
            $customText,
            $xpath->query('//cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReason')->item(0)?->textContent
        );

        // Le mode strict recalcule les montants, mais doit conserver BT-120.
        $strictImport = \PeppolInvoice::fromXml($xml);
        $this->assertSame(
            $customText,
            array_values($strictImport->getVatBreakdown())[0]->getExemptionReasonText()
        );

        // Le mode lenient doit également préserver le texte, même sans avertissement.
        $lenientImport = \PeppolInvoice::fromXml($xml, strict: false);
        $this->assertSame(
            $customText,
            array_values($lenientImport->getVatBreakdown())[0]->getExemptionReasonText()
        );

        // BT-120 peut aussi être utilisé seul, sans code BT-121.
        $textOnly = new \PeppolInvoice('INV-EXEMPT-TEXT-ONLY-001', '2025-03-15');
        $textOnly->setDueDate('2025-04-15');
        $textOnly->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $textOnly->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $textOnly->addLine(
            id: '1',
            name: 'Opération exonérée',
            quantity: 1.0,
            unitCode: 'C62',
            unitPrice: 100.00,
            vatCategory: 'E',
            vatRate: 0.0
        );
        $textOnly->calculateTotals();
        $textOnlyReason = 'Exonération décrite en texte libre, sans code VATEX.';
        array_values($textOnly->getVatBreakdown())[0]->setExemptionReasonText($textOnlyReason);

        $textOnlyXml = (new XmlExporter($textOnly))->toUbl21();
        $textOnlyImport = \PeppolInvoice::fromXml($textOnlyXml);
        $textOnlyVat = array_values($textOnlyImport->getVatBreakdown())[0];

        $this->assertNull($textOnlyVat->getExemptionReason());
        $this->assertSame($textOnlyReason, $textOnlyVat->getExemptionReasonText());
        $this->assertSame([], $textOnlyVat->validate());
    }


    public function testImportLenientDetectsAllowanceAndChargeTotalMismatchIndependently(): void
    {
        $original = new \PeppolInvoice('INV-ALLOWANCE-CHARGE-TOTALS-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $original->addInvoiceLine(new InvoiceLine('1', 'Prestation', 1.0, 'C62', 100.00, 'S', 21.0));
        $original->addAllowanceCharge(AllowanceCharge::createAllowance(10.00, 'S', 21.0));
        $original->addAllowanceCharge(AllowanceCharge::createCharge(5.00, 'S', 21.0));
        $original->calculateTotals();

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        // Les deux montants déclarés sont modifiés en sens opposé :
        // le montant HT reste identique, mais BT-107 et BT-108 sont faux.
        $allowanceTotal = $xpath->query(
            '/ubl:Invoice/cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount'
        )->item(0);
        $chargeTotal = $xpath->query(
            '/ubl:Invoice/cac:LegalMonetaryTotal/cbc:ChargeTotalAmount'
        )->item(0);
        $this->assertNotNull($allowanceTotal);
        $this->assertNotNull($chargeTotal);
        $allowanceTotal->nodeValue = '8.00';
        $chargeTotal->nodeValue = '7.00';

        try {
            \PeppolInvoice::fromXml($dom->saveXML(), strict: false);
            $this->fail('Les totaux BT-107 et BT-108 incohérents doivent déclencher ImportWarningException.');
        } catch (\Peppol\Exceptions\ImportWarningException $e) {
            $imported = $e->getInvoice();

            $this->assertArrayHasKey('allowanceTotal', $e->getWarnings());
            $this->assertArrayHasKey('chargeTotal', $e->getWarnings());
            $this->assertArrayNotHasKey('taxExclusive', $e->getWarnings());
            $this->assertArrayNotHasKey('taxInclusive', $e->getWarnings());
            $this->assertArrayNotHasKey('payable', $e->getWarnings());

            // Les valeurs déclarées sont restaurées, même si les détails BG-20/BG-21
            // indiquent respectivement 10 EUR et 5 EUR.
            $this->assertEqualsWithDelta(8.00, $imported->getSumOfAllowances(), 0.001);
            $this->assertEqualsWithDelta(7.00, $imported->getSumOfCharges(), 0.001);
            $this->assertEqualsWithDelta(95.00, $imported->getTaxExclusiveAmount(), 0.001);
            $importedTotals = $imported->getImportedTotals();
            $this->assertNotNull($importedTotals);
            $this->assertEqualsWithDelta(8.00, $importedTotals['allowanceTotal'], 0.001);
            $this->assertEqualsWithDelta(7.00, $importedTotals['chargeTotal'], 0.001);
        }
    }

    public function testImportLenientPreserveDeclaredVatBreakdownWhenInconsistent(): void
    {
        $original = new \PeppolInvoice('INV-VAT-IMPORT-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $original->addInvoiceLine(new InvoiceLine('1', 'Prestation', 1.0, 'C62', 100.00, 'S', 21.0));
        $original->calculateTotals();

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        // Le XML déclare une base et une TVA différentes de celles des lignes.
        $taxableAmount = $xpath->query('/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount')->item(0);
        $taxAmount = $xpath->query('/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount')->item(0);
        $this->assertNotNull($taxableAmount);
        $this->assertNotNull($taxAmount);
        $taxableAmount->nodeValue = '90.00';
        $taxAmount->nodeValue = '18.90';

        try {
            \PeppolInvoice::fromXml($dom->saveXML(), strict: false);
            $this->fail('Une incohérence de ventilation TVA doit déclencher ImportWarningException.');
        } catch (\Peppol\Exceptions\ImportWarningException $e) {
            $imported = $e->getInvoice();

            $this->assertArrayHasKey('vatBreakdown.S_21_.taxableAmount', $e->getWarnings());
            $this->assertArrayHasKey('vatBreakdown.S_21_.taxAmount', $e->getWarnings());

            $breakdown = array_values($imported->getVatBreakdown());
            $this->assertCount(1, $breakdown);
            $this->assertEqualsWithDelta(90.00, $breakdown[0]->getTaxableAmount(), 0.001);
            $this->assertEqualsWithDelta(18.90, $breakdown[0]->getTaxAmount(), 0.001);

            // Le total global déclaré reste lui aussi celui du XML.
            $this->assertEqualsWithDelta(21.00, $imported->getTotalVatAmount(), 0.001);
        }
    }

    public function testImportLenientKeepsInvoiceWhenDocumentChargeHasNoMatchingExemptLine(): void
    {
        $original = new \PeppolInvoice('INV-EXEMPT-CHARGE-001', '2025-03-15');
        $original->setDueDate('2025-04-15');
        $original->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $original->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $original->addLine(
            id: '1',
            name: 'Prestation taxable',
            quantity: 1.0,
            unitCode: 'C62',
            unitPrice: 100.00,
            vatCategory: 'S',
            vatRate: 21.0
        );
        $original->calculateTotals();

        $xml = (new XmlExporter($original))->toUbl21();
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        // Le XML déclare une majoration exonérée sans ligne de cette catégorie.
        // calculateTotals() ne peut donc pas lui associer de ventilation issue des lignes.
        $taxTotal = $xpath->query('/ubl:Invoice/cac:TaxTotal')->item(0);
        $this->assertNotNull($taxTotal);

        $cacNs = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
        $cbcNs = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

        $subtotal = $dom->createElementNS($cacNs, 'cac:TaxSubtotal');
        $taxableAmount = $dom->createElementNS($cbcNs, 'cbc:TaxableAmount', '10.00');
        $taxableAmount->setAttribute('currencyID', 'EUR');
        $subtotal->appendChild($taxableAmount);
        $taxAmount = $dom->createElementNS($cbcNs, 'cbc:TaxAmount', '0.00');
        $taxAmount->setAttribute('currencyID', 'EUR');
        $subtotal->appendChild($taxAmount);
        $taxCategory = $dom->createElementNS($cacNs, 'cac:TaxCategory');
        $taxCategory->appendChild($dom->createElementNS($cbcNs, 'cbc:ID', 'E'));
        $taxCategory->appendChild($dom->createElementNS($cbcNs, 'cbc:Percent', '0.00'));
        $taxCategory->appendChild($dom->createElementNS($cbcNs, 'cbc:TaxExemptionReasonCode', 'VATEX-EU-132-1Q'));
        $subtotal->appendChild($taxCategory);
        $taxTotal->appendChild($subtotal);

        // Le montant de la majoration porte le total HT à 110 EUR.
        foreach ([
            '/ubl:Invoice/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount',
            '/ubl:Invoice/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount',
            '/ubl:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount',
        ] as $query) {
            $node = $xpath->query($query)->item(0);
            $this->assertNotNull($node);
            $node->nodeValue = $query === '/ubl:Invoice/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount'
                ? '110.00'
                : '131.00';
        }

        $charge = $dom->createElementNS($cacNs, 'cac:AllowanceCharge');
        $charge->appendChild($dom->createElementNS($cbcNs, 'cbc:ChargeIndicator', 'true'));
        $amount = $dom->createElementNS($cbcNs, 'cbc:Amount', '10.00');
        $amount->setAttribute('currencyID', 'EUR');
        $charge->appendChild($amount);
        $charge->appendChild($dom->createElementNS($cbcNs, 'cbc:AllowanceChargeReason', 'Majoration exonérée'));
        $chargeCategory = $dom->createElementNS($cacNs, 'cac:TaxCategory');
        $chargeCategory->appendChild($dom->createElementNS($cbcNs, 'cbc:ID', 'E'));
        $chargeCategory->appendChild($dom->createElementNS($cbcNs, 'cbc:Percent', '0.00'));
        $chargeCategory->appendChild($dom->createElementNS($cbcNs, 'cbc:TaxExemptionReasonCode', 'VATEX-EU-132-1Q'));
        $charge->appendChild($chargeCategory);
        $taxTotal->parentNode->insertBefore($charge, $taxTotal);

        // Le total BT-108 doit accompagner la majoration ajoutée au document.
        $legalMonetaryTotal = $xpath->query('/ubl:Invoice/cac:LegalMonetaryTotal')->item(0);
        $this->assertNotNull($legalMonetaryTotal);
        $declaredChargeTotal = $dom->createElementNS($cbcNs, 'cbc:ChargeTotalAmount', '10.00');
        $declaredChargeTotal->setAttribute('currencyID', 'EUR');
        $legalMonetaryTotal->appendChild($declaredChargeTotal);

        try {
            \PeppolInvoice::fromXml($dom->saveXML(), strict: false);
            $this->fail('Une majoration sans ligne de même catégorie doit être signalée en mode lenient.');
        } catch (\Peppol\Exceptions\ImportWarningException $e) {
            $imported = $e->getInvoice();

            $this->assertSame([], $e->getWarnings(), 'Les ventilations partielles ne doivent pas être comparées.');
            $this->assertCount(1, $e->getAnomalies());
            $this->assertStringContainsString(
                'Impossible d\'associer l\'AllowanceCharge document',
                $e->getAnomalies()[0]
            );

            $this->assertEqualsWithDelta(110.00, $imported->getTaxExclusiveAmount(), 0.001);
            $this->assertEqualsWithDelta(131.00, $imported->getTaxInclusiveAmount(), 0.001);
            $this->assertEqualsWithDelta(10.00, $imported->toArray()['totals']['sumOfCharges'], 0.001);
            $this->assertCount(1, $imported->getAllowanceCharges());

            $breakdown = array_values($imported->getVatBreakdown());
            $this->assertCount(2, $breakdown);
            $breakdownByCategory = [];
            foreach ($breakdown as $vat) {
                $breakdownByCategory[$vat->getCategory()] = $vat;
            }
            $this->assertEqualsWithDelta(100.00, $breakdownByCategory['S']->getTaxableAmount(), 0.001);
            $this->assertEqualsWithDelta(21.00, $breakdownByCategory['S']->getTaxAmount(), 0.001);
            $this->assertEqualsWithDelta(10.00, $breakdownByCategory['E']->getTaxableAmount(), 0.001);
            $this->assertEqualsWithDelta(0.00, $breakdownByCategory['E']->getTaxAmount(), 0.001);
            $this->assertSame('VATEX-EU-132-1Q', $breakdownByCategory['E']->getExemptionReason());
            $this->assertEqualsWithDelta(21.00, $imported->getTotalVatAmount(), 0.001);
        }
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    public function testImportPreservesSellerWithoutVatAndPartialPostalAddress(): void
    {
        $invoice = $this->buildInvoiceBase();
        $invoice->setSeller(new \Peppol\Models\Party(
            'Vendeur sans TVA SA',
            new \Peppol\Models\Address('', 'Liège', '', 'BE'),
            null,
            '0123456789',
            null,
            new \Peppol\Models\ElectronicAddress('0208', '0123456789')
        ));

        $xml = (new XmlExporter($invoice))->toUbl21();
        $imported = \PeppolInvoice::fromXml($xml, strict: true);

        $seller = $imported->getSeller();
        $this->assertSame('Vendeur sans TVA SA', $seller->getName());
        $this->assertNull($seller->getVatId());
        $this->assertSame('0123456789', $seller->getCompanyId());
        $this->assertNull($seller->getAddress()->getStreetName());
        $this->assertSame('Liège', $seller->getAddress()->getCityName());
        $this->assertNull($seller->getAddress()->getPostalZone());
        $this->assertSame('BE', $seller->getAddress()->getCountryCode());
    }

    private function buildInvoiceBase(): \PeppolInvoice
    {
        $invoice = new \PeppolInvoice('INV-TEST-001', '2025-03-15', '380', 'EUR');
        $invoice->setDueDate('2025-04-15');
        $invoice->setSeller($this->makeParty(
            'Hydraulique Industrielle SA', 'BE0123456789',
            "Rue de l'Industrie 42", 'Liège', '4000', 'BE'
        ));
        $invoice->setBuyer($this->makeParty(
            'Garage Dupont SPRL', 'BE0987654321',
            'Chaussée de Namur 15', 'Namur', '5000', 'BE'
        ));
        $invoice->addInvoiceLine(new InvoiceLine('1', 'Prestation standard', 1.0, 'C62', 100.00, 'S', 21.0));
        $invoice->calculateTotals();
        return $invoice;
    }

    private function roundTrip(\PeppolInvoice $invoice): \PeppolInvoice
    {
        $exporter = new XmlExporter($invoice);
        $xml = $exporter->toUbl21();

        $this->assertNotEmpty($xml);
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'XML mal formé');

        $imported = \PeppolInvoice::fromXml($xml, strict: false);
        $this->assertInstanceOf(\PeppolInvoice::class, $imported);
        return $imported;
    }

    public function testRoundTripExternalDocumentReferenceAndHtmlLink(): void
    {
        $uri = 'https://example.be/documents/justificatif.pdf?ref=123&lang=fr';
        $invoice = $this->buildInvoiceBase();
        $invoice->addExternalDocumentReference(
            new ExternalDocumentReference('JUSTIF-123', $uri, 'Justificatif de livraison', '130')
        );

        $xml = (new XmlExporter($invoice))->toUbl21();
        $this->assertStringContainsString('cac:ExternalReference', $xml);
        $this->assertStringContainsString('cbc:URI', $xml);

        $imported = $this->roundTrip($invoice);
        $references = $imported->getExternalDocumentReferences();

        $this->assertCount(1, $references);
        $this->assertSame($uri, $references[0]->getUri());
        $this->assertSame('JUSTIF-123', $references[0]->getId());
        $this->assertSame('Justificatif de livraison', $references[0]->getDescription());
        $this->assertSame('130', $references[0]->getDocumentType());

        $html = (new InvoiceHtmlRenderer())->render($imported);
        $this->assertStringContainsString('href="https://example.be/documents/justificatif.pdf?ref=123&amp;lang=fr"', $html);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $html);
    }
}
