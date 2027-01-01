<?php

declare(strict_types=1);

namespace Peppol\Tests\Unit;

use Peppol\Formats\ApplicationResponseHtmlRenderer;
use Peppol\Formats\ApplicationResponseImporter;
use Peppol\Models\ApplicationResponse;
use Peppol\Models\DocumentResponse;
use Peppol\Models\ResponseStatus;
use PHPUnit\Framework\TestCase;

class ApplicationResponseHtmlRendererTest extends TestCase
{
    public function testRendersInvoiceResponseDetailsAndEscapesContent(): void
    {
        $response = new ApplicationResponse(
            'IR-<001>',
            '2026-12-31',
            ApplicationResponse::CUSTOMIZATION_INVOICE_RESPONSE,
            ApplicationResponse::PROFILE_INVOICE_RESPONSE
        );
        $response->setSenderParty('Société <A>', '0123456789', '0208');
        $response->setReceiverParty('Société B', '0123456788', '0208');
        $document = new DocumentResponse('AB', 'INV-123', 'Réception confirmée');
        $document->setReferenceTypeCode('380');
        $document->addStatus(new ResponseStatus('NON', 'OPStatusReason', 'Document bien reçu.'));
        $response->addDocumentResponse($document);

        $renderer = new ApplicationResponseHtmlRenderer();
        $html = $renderer->render($response);

        self::assertStringContainsString('RÉPONSE À LA FACTURE', $html);
        self::assertStringContainsString('IR-&lt;001&gt;', $html);
        self::assertStringContainsString('Société &lt;A&gt;', $html);
        self::assertStringContainsString('OPStatusReason', $html);
        self::assertStringContainsString('Document bien reçu.', $html);
        self::assertStringContainsString('INV-123', $html);
        self::assertStringNotContainsString('Société <A>', $html);
    }

    public function testRendersMlrLineDiagnosticsAndFullPage(): void
    {
        $response = ApplicationResponseImporter::fromXml(__DIR__ . '/../fixtures/MessageLevelResponse/accepted.xml');
        $document = $response->getFirstDocumentResponse();
        self::assertNotNull($document);
        $document->addLineResponse('Champ invalide', 'RE', '4', 'E001', 'Example');

        $renderer = (new ApplicationResponseHtmlRenderer())->setLocale('en');
        $html = $renderer->render($response);
        self::assertStringContainsString('MESSAGE LEVEL RESPONSE', $html);
        self::assertStringContainsString('Line diagnostics', $html);
        self::assertStringContainsString('E001', $html);

        $page = $renderer->renderPage($response);
        self::assertStringContainsString('<!DOCTYPE html>', $page);
        self::assertStringContainsString('<style>', $page);
        self::assertStringContainsString('<html lang="en">', $page);
    }

    public function testRejectsUnsupportedLocale(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ApplicationResponseHtmlRenderer())->setLocale('de');
    }
}
