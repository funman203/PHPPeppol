<?php

declare(strict_types=1);

/**
 * Exemple d'import, de création, d'export XML et de rendu HTML des réponses Peppol.
 *
 * Les transactions Invoice Response et Message Level Response utilisent toutes
 * deux le modèle UBL ApplicationResponse. Le CustomizationID/ProfileID distingue
 * leur sémantique.
 */

use Peppol\Formats\ApplicationResponseExporter;
use Peppol\Formats\ApplicationResponseHtmlRenderer;
use Peppol\Formats\ApplicationResponseImporter;
use Peppol\Models\ApplicationResponse;
use Peppol\Models\DocumentResponse;
use Peppol\Models\ResponseStatus;

require_once __DIR__ . '/../vendor/autoload.php';

// -----------------------------------------------------------------------------
// 1. Importer une réponse reçue depuis Peppol
// -----------------------------------------------------------------------------

// Remplacer ce chemin par le fichier XML reçu.
$incomingXml = __DIR__ . '/incoming-response.xml';

if (is_file($incomingXml)) {
    $response = ApplicationResponseImporter::fromXml($incomingXml);

    echo 'Type : ' . ($response->isInvoiceResponse()
        ? 'Invoice Response'
        : ($response->isMlr() ? 'Message Level Response' : 'Autre ApplicationResponse')) . PHP_EOL;

    echo 'Statut : ' . $response->getStatusLabel() . PHP_EOL;

    foreach ($response->getRejectionReasons() as $reason) {
        echo '- ' . $reason . PHP_EOL;
    }

    $renderer = (new ApplicationResponseHtmlRenderer())->setLocale('fr');
    file_put_contents(__DIR__ . '/incoming-response.html', $renderer->renderPage($response));
}

// -----------------------------------------------------------------------------
// 2. Construire une Invoice Response
// -----------------------------------------------------------------------------

$invoiceResponse = new ApplicationResponse(
    'IR-2027-0001',
    date('Y-m-d'),
    ApplicationResponse::CUSTOMIZATION_INVOICE_RESPONSE,
    ApplicationResponse::PROFILE_INVOICE_RESPONSE
);

$invoiceResponse
    ->setSenderParty('Acheteur SA', '0123456789', '0208')
    ->setReceiverParty('Fournisseur SA', '0123456788', '0208');

$invoiceResult = new DocumentResponse('AB', 'INV-2027-0042');
$invoiceResult->setReferenceTypeCode('380');
$invoiceResult->addStatus(new ResponseStatus(
    'NON',
    'OPStatusReason',
    'La facture a bien été reçue.'
));
$invoiceResponse->addDocumentResponse($invoiceResult);

// -----------------------------------------------------------------------------
// 3. Construire un Message Level Response avec diagnostic de rejet
// -----------------------------------------------------------------------------

$mlr = new ApplicationResponse(
    'MLR-2027-0001',
    date('Y-m-d'),
    ApplicationResponse::CUSTOMIZATION_MLR,
    ApplicationResponse::PROFILE_MLR
);

$mlr->setNote('Le message transmis n’a pas pu être traité.');

$mlrResult = new DocumentResponse('RE', 'original-message-uuid');
$mlrResult->setDescription('Le message est rejeté.');
$mlrResult->addLineResponse(
    'Erreur lors du contrôle du document',
    'RE',
    '1',
    'E001',
    'ExampleDiagnostic',
    'Un élément obligatoire est absent.'
);
$mlr->addDocumentResponse($mlrResult);

// -----------------------------------------------------------------------------
// 4. Exporter le XML et produire le rendu HTML
// -----------------------------------------------------------------------------

$exporter = new ApplicationResponseExporter();
$renderer = (new ApplicationResponseHtmlRenderer())->setLocale('fr');

$invoiceXml = $exporter->toXml($invoiceResponse);
$mlrXml = $exporter->toXml($mlr);

file_put_contents(__DIR__ . '/invoice-response.xml', $invoiceXml);
file_put_contents(__DIR__ . '/message-level-response.xml', $mlrXml);

file_put_contents(
    __DIR__ . '/invoice-response.html',
    $renderer->renderPage($invoiceResponse)
);
file_put_contents(
    __DIR__ . '/message-level-response.html',
    $renderer->renderPage($mlr)
);

echo "XML et rendus HTML générés." . PHP_EOL;
