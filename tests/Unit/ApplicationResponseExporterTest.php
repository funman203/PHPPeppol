<?php

declare(strict_types=1);

namespace Peppol\Tests\Unit;

use Peppol\Formats\ApplicationResponseExporter;
use Peppol\Formats\ApplicationResponseImporter;
use Peppol\Models\ApplicationResponse;
use Peppol\Models\DocumentResponse;
use Peppol\Models\ResponseStatus;
use PHPUnit\Framework\TestCase;

class ApplicationResponseExporterTest extends TestCase
{
    public function testRoundTripPreservesStatusReasonsNotesAndEscapedText(): void
    {
        $response = new ApplicationResponse(
            'IR-001',
            '2026-12-31',
            ApplicationResponse::CUSTOMIZATION_INVOICE_RESPONSE,
            ApplicationResponse::PROFILE_INVOICE_RESPONSE
        );
        $response->setNote('Note <globale> & complément');
        $response->setSenderParty('Société <A> & Co', '0123456789', '0208');

        $document = new DocumentResponse('CA', 'INV-42', 'Acceptation sous réserve');
        $document->setReferenceTypeCode('380');
        $document->setReferenceIssueDate('2026-12-20');
        $document->addStatus(new ResponseStatus('PPD', 'OPStatusReason', 'Paiement partiel', 'Régler le solde', '2027-01-15'));
        $document->addLineResponse('Ligne <incorrecte>', 'RE', '2', 'E001', 'Example', 'Motif de rejet détaillé');
        $response->addDocumentResponse($document);

        $xml = (new ApplicationResponseExporter())->toXml($response);
        self::assertStringContainsString('Société &lt;A&gt; &amp; Co', $xml);
        self::assertStringNotContainsString('&amp;lt;', $xml);

        $imported = ApplicationResponseImporter::fromXml($xml);
        self::assertSame('Note <globale> & complément', $imported->getNote());
        self::assertSame('Société <A> & Co', $imported->getSenderParty()['name']);

        $importedDocument = $imported->getFirstDocumentResponse();
        self::assertNotNull($importedDocument);
        self::assertSame('2026-12-20', $importedDocument->getReferenceIssueDate());
        self::assertSame('PPD', $importedDocument->getStatuses()[0]->getReasonCode());
        self::assertSame('OPStatusReason', $importedDocument->getStatuses()[0]->getReasonCodeListId());
        self::assertSame('Régler le solde', $importedDocument->getStatuses()[0]->getCondition());
        self::assertSame('2027-01-15', $importedDocument->getStatuses()[0]->getEffectiveDate());
        self::assertSame('2', $importedDocument->getLineResponses()[0]['lineId']);
        self::assertSame('E001', $importedDocument->getLineResponses()[0]['reasonCode']);
        self::assertSame('Motif de rejet détaillé', $importedDocument->getLineResponses()[0]['reasonText']);
    }

    public function testLineResponseWithoutLineIdCannotBeExportedAsFakeReference(): void
    {
        $response = new ApplicationResponse(
            'MLR-1',
            '2026-12-31',
            ApplicationResponse::CUSTOMIZATION_MLR,
            ApplicationResponse::PROFILE_MLR
        );
        $document = new DocumentResponse('RE', 'message-id');
        $document->addLineResponse('Diagnostic sans numéro de ligne');
        $response->addDocumentResponse($document);

        $this->expectException(\InvalidArgumentException::class);
        (new ApplicationResponseExporter())->toXml($response);
    }
}
