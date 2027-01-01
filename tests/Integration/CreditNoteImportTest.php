<?php

declare(strict_types=1);

namespace Peppol\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Peppol\Tests\InvoiceTestHelpers;

/**
 * Tests d'intégration de l'import UBL des notes de crédit.
 */
class CreditNoteImportTest extends TestCase
{
    use InvoiceTestHelpers;

    public function testRoundTripCreditNoteImportsCreditNoteSpecificUblElements(): void
    {
        $creditNote = new \PeppolCreditNote('CN-2026-001', '2026-12-15');
        $creditNote->setPrecedingInvoiceReference('INV-2026-042', '2026-11-30');
        $creditNote->setSeller($this->makeParty('Vendeur SA', 'BE0123456789'));
        $creditNote->setBuyer($this->makeParty('Acheteur SPRL', 'BE0987654321'));
        $creditNote->addLine('1', 'Remboursement produit', 2.0, 'C62', -50.00, 'S', 21.0);
        $creditNote->calculateTotals();

        $xml = $creditNote->toXml();
        $this->assertStringContainsString('<CreditNote', $xml);
        $this->assertStringContainsString('<cbc:CreditNoteTypeCode>381</cbc:CreditNoteTypeCode>', $xml);
        $this->assertStringContainsString('<cac:CreditNoteLine>', $xml);
        $this->assertStringContainsString('<cbc:CreditedQuantity', $xml);

        $imported = \PeppolCreditNote::fromXml($xml, strict: true);

        $this->assertInstanceOf(\PeppolCreditNote::class, $imported);
        $this->assertSame('CN-2026-001', $imported->getInvoiceNumber());
        $this->assertSame('381', $imported->getInvoiceTypeCode());
        $this->assertSame('INV-2026-042', $imported->getPrecedingInvoiceNumber());
        $this->assertSame('2026-11-30', $imported->getPrecedingInvoiceDate());
        $this->assertCount(1, $imported->getInvoiceLines());
        $line = $imported->getInvoiceLines()[0];
        $this->assertSame('1', $line->getId());
        $this->assertSame('Remboursement produit', $line->getName());
        $this->assertEqualsWithDelta(2.0, $line->getQuantity(), 0.0001);
        $this->assertEqualsWithDelta(-50.0, $line->getUnitPrice(), 0.0001);
        $this->assertEqualsWithDelta(-100.0, $imported->getTaxExclusiveAmount(), 0.01);
    }
}
