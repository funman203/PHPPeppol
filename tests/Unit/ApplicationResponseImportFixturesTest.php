<?php

declare(strict_types=1);

namespace Peppol\Tests\Unit;

use Peppol\Formats\ApplicationResponseImporter;
use Peppol\Models\ApplicationResponse;
use PHPUnit\Framework\TestCase;

class ApplicationResponseImportFixturesTest extends TestCase
{
    public function testImportsInvoiceResponseAcceptedFixtureAndStatusReason(): void
    {
        $response = ApplicationResponseImporter::fromXml(__DIR__ . '/../fixtures/InvoiceResponse/accepted.xml');

        self::assertTrue($response->isInvoiceResponse());
        self::assertFalse($response->isImr());
        self::assertFalse($response->isMlr());
        self::assertSame(ApplicationResponse::PROFILE_INVOICE_RESPONSE, $response->getProfileId());
        self::assertSame('MSG-001', $response->getId());
        self::assertSame('0123456789', $response->getSenderParty()['endpointId']);
        self::assertSame('0123456788', $response->getReceiverParty()['endpointId']);

        $document = $response->getFirstDocumentResponse();
        self::assertNotNull($document);
        self::assertSame('AB', $document->getResponseCode());
        self::assertSame('F0123', $document->getReferenceId());
        self::assertSame('380', $document->getReferenceTypeCode());
        self::assertCount(1, $document->getStatuses());
        self::assertSame('NON', $document->getStatuses()[0]->getReasonCode());
        self::assertSame('OPStatusReason', $document->getStatuses()[0]->getReasonCodeListId());
        self::assertSame('The document has been successfully received.', $document->getStatuses()[0]->getReason());
    }

    public function testImportsMessageLevelResponseFixture(): void
    {
        $response = ApplicationResponseImporter::fromXml(__DIR__ . '/../fixtures/MessageLevelResponse/accepted.xml');

        self::assertTrue($response->isMlr());
        self::assertFalse($response->isInvoiceResponse());
        self::assertSame(ApplicationResponse::PROFILE_MLR, $response->getProfileId());
        self::assertSame('00:00:00', $response->getIssueTime());

        $document = $response->getFirstDocumentResponse();
        self::assertNotNull($document);
        self::assertSame('AP', $document->getResponseCode());
        self::assertSame('1a1230a1-a1b2-1234-87ed-123456aa7890', $document->getReferenceId());
        self::assertNull($document->getReferenceTypeCode());
    }

    public function testImportsRejectedMlrLineDiagnosticAndKeepsUnknownCodes(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
 xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
 xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
 <cbc:CustomizationID>urn:fdc:peppol.eu:poacc:trns:mlr:3</cbc:CustomizationID>
 <cbc:ProfileID>urn:fdc:peppol.eu:poacc:bis:mlr:3</cbc:ProfileID>
 <cbc:ID>MLR-REJECTED-1</cbc:ID><cbc:IssueDate>2026-12-31</cbc:IssueDate>
 <cbc:Note>Diagnostic global</cbc:Note>
 <cac:DocumentResponse>
  <cac:Response><cbc:ResponseCode>RE</cbc:ResponseCode><cbc:Description>Message rejeté</cbc:Description></cac:Response>
  <cac:DocumentReference><cbc:ID>message-uuid-1</cbc:ID></cac:DocumentReference>
  <cac:LineResponse>
   <cac:LineReference><cbc:LineID>1</cbc:LineID></cac:LineReference>
   <cac:Response><cbc:ResponseCode>ZZ</cbc:ResponseCode><cbc:Description>Diagnostic technique</cbc:Description>
    <cac:Status><cbc:StatusReasonCode listID="Example">E001</cbc:StatusReasonCode><cbc:StatusReason>Champ obligatoire absent</cbc:StatusReason></cac:Status>
   </cac:Response>
  </cac:LineResponse>
 </cac:DocumentResponse>
</ApplicationResponse>
XML;
        $response = ApplicationResponseImporter::fromXml($xml);
        self::assertSame('Diagnostic global', $response->getNote());
        $document = $response->getFirstDocumentResponse();
        self::assertNotNull($document);
        self::assertTrue($document->isRejected());
        self::assertSame('ZZ', $document->getLineResponses()[0]['code']);
        self::assertSame('1', $document->getLineResponses()[0]['lineId']);
        self::assertSame('E001', $document->getLineResponses()[0]['reasonCode']);
        self::assertSame('Example', $document->getLineResponses()[0]['reasonCodeListId']);
        self::assertStringContainsString('E001', implode(' ', $document->getRejectionReasons()));
    }

    public function testInvoiceResponseStatusCodesAreNotDiscarded(): void
    {
        $xml = <<<'XML'
<ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
 xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
 xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
 <cbc:CustomizationID>urn:fdc:peppol.eu:poacc:trns:invoice_response:3</cbc:CustomizationID>
 <cbc:ProfileID>urn:fdc:peppol.eu:poacc:bis:invoice_response:3</cbc:ProfileID>
 <cbc:ID>IR-1</cbc:ID><cbc:IssueDate>2026-12-31</cbc:IssueDate>
 <cac:DocumentResponse><cac:Response><cbc:ResponseCode>CA</cbc:ResponseCode></cac:Response>
 <cac:DocumentReference><cbc:ID>INV-1</cbc:ID></cac:DocumentReference></cac:DocumentResponse>
</ApplicationResponse>
XML;
        $response = ApplicationResponseImporter::fromXml($xml);
        self::assertTrue($response->isInvoiceResponse());
        self::assertFalse($response->isAccepted());
        self::assertTrue($response->getFirstDocumentResponse()?->isConditionallyAccepted());
        self::assertSame('Accepté sous conditions', $response->getStatusLabel());
    }

    public function testRejectsApplicationResponseInWrongNamespace(): void
    {
        $xml = '<ApplicationResponse xmlns="urn:wrong"><cbc:ID xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">x</cbc:ID></ApplicationResponse>';
        $this->expectException(\InvalidArgumentException::class);
        ApplicationResponseImporter::fromXml($xml);
    }
}
