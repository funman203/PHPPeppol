<?php

declare(strict_types=1);

namespace Peppol\Formats;

use Peppol\Models\ApplicationResponse;
use Peppol\Models\DocumentResponse;
use Peppol\Models\ResponseStatus;

/** Importateur UBL ApplicationResponse pour Invoice Response et MLR. */
class ApplicationResponseImporter
{
    private const NS_AR = 'urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2';
    private const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public static function fromXml(string $xmlContent): ApplicationResponse
    {
        if (!str_starts_with(ltrim($xmlContent), '<') && is_file($xmlContent)) {
            $file = file_get_contents($xmlContent);
            if ($file === false) {
                throw new \InvalidArgumentException('Impossible de lire le fichier XML');
            }
            $xmlContent = $file;
        }
        if (trim($xmlContent) === '') {
            throw new \InvalidArgumentException('Le contenu XML est vide');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            if (!$dom->loadXML($xmlContent, LIBXML_NONET)) {
                $errors = libxml_get_errors();
                throw new \InvalidArgumentException('XML invalide : ' . trim($errors[0]->message ?? 'Erreur inconnue'));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $dom->documentElement;
        if ($root === null || $root->localName !== 'ApplicationResponse' || $root->namespaceURI !== self::NS_AR) {
            throw new \InvalidArgumentException('Le document doit être un UBL ApplicationResponse dans le namespace attendu');
        }

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ar', self::NS_AR);
        $xpath->registerNamespace('cac', self::NS_CAC);
        $xpath->registerNamespace('cbc', self::NS_CBC);

        $id = self::value($xpath, '/ar:ApplicationResponse/cbc:ID');
        $date = self::value($xpath, '/ar:ApplicationResponse/cbc:IssueDate');
        $customization = self::value($xpath, '/ar:ApplicationResponse/cbc:CustomizationID');
        $profile = self::value($xpath, '/ar:ApplicationResponse/cbc:ProfileID');
        if ($id === null || $date === null || $customization === null || $profile === null) {
            throw new \InvalidArgumentException('ApplicationResponse invalide : ID, IssueDate, CustomizationID et ProfileID sont requis');
        }

        $ar = new ApplicationResponse($id, $date, $customization, $profile);
        $ar->setIssueTime(self::value($xpath, '/ar:ApplicationResponse/cbc:IssueTime'));
        $ar->setNote(self::value($xpath, '/ar:ApplicationResponse/cbc:Note'));
        self::loadParty($xpath, $ar, 'SenderParty', 'setSenderParty');
        self::loadParty($xpath, $ar, 'ReceiverParty', 'setReceiverParty');

        $nodes = $xpath->query('/ar:ApplicationResponse/cac:DocumentResponse');
        if ($nodes === false || $nodes->length === 0) {
            throw new \InvalidArgumentException('ApplicationResponse invalide : au moins un cac:DocumentResponse est requis');
        }
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $ar->addDocumentResponse(self::parseDocumentResponse($xpath, $node));
            }
        }
        return $ar;
    }

    private static function parseDocumentResponse(\DOMXPath $xpath, \DOMElement $node): DocumentResponse
    {
        $code = self::value($xpath, 'cac:Response/cbc:ResponseCode', $node);
        $reference = self::value($xpath, 'cac:DocumentReference/cbc:ID', $node);
        if ($code === null || $reference === null) {
            throw new \InvalidArgumentException('DocumentResponse incomplet : ResponseCode et DocumentReference/ID sont requis');
        }

        $dr = new DocumentResponse($code, $reference, self::value($xpath, 'cac:Response/cbc:Description', $node));
        $dr->setReferenceTypeCode(self::value($xpath, 'cac:DocumentReference/cbc:DocumentTypeCode', $node));
        $dr->setReferenceUuid(self::value($xpath, 'cac:DocumentReference/cbc:UUID', $node));
        $dr->setReferenceIssueDate(self::value($xpath, 'cac:DocumentReference/cbc:IssueDate', $node));

        $statusNodes = $xpath->query('cac:Response/cac:Status', $node);
        if ($statusNodes !== false) {
            foreach ($statusNodes as $statusNode) {
                if (!$statusNode instanceof \DOMElement) {
                    continue;
                }
                $reasonCodeNode = self::node($xpath, 'cbc:StatusReasonCode', $statusNode);
                $dr->addStatus(new ResponseStatus(
                    self::value($xpath, 'cbc:StatusReasonCode', $statusNode),
                    $reasonCodeNode instanceof \DOMElement ? ($reasonCodeNode->getAttribute('listID') ?: null) : null,
                    self::value($xpath, 'cbc:StatusReason', $statusNode),
                    self::value($xpath, 'cbc:Condition', $statusNode),
                    self::value($xpath, 'cbc:EffectiveDate', $statusNode)
                ));
            }
        }

        $lineNodes = $xpath->query('cac:LineResponse', $node);
        if ($lineNodes !== false) {
            foreach ($lineNodes as $lineNode) {
                if (!$lineNode instanceof \DOMElement) {
                    continue;
                }
                $lineId = self::value($xpath, 'cac:LineReference/cbc:LineID', $lineNode);
                $lineCode = self::value($xpath, 'cac:Response/cbc:ResponseCode', $lineNode);
                $lineDescription = self::value($xpath, 'cac:Response/cbc:Description', $lineNode);
                $reasonNode = self::node($xpath, 'cac:Response/cac:Status/cbc:StatusReasonCode', $lineNode);
                $reasonCode = self::value($xpath, 'cac:Response/cac:Status/cbc:StatusReasonCode', $lineNode);
                $reasonText = self::value($xpath, 'cac:Response/cac:Status/cbc:StatusReason', $lineNode);
                if ($lineCode !== null || $lineDescription !== null || $reasonCode !== null || $reasonText !== null || $lineId !== null) {
                    $dr->addLineResponse(
                        $lineDescription ?? $reasonText ?? '',
                        $lineCode,
                        $lineId,
                        $reasonCode,
                        $reasonNode instanceof \DOMElement ? ($reasonNode->getAttribute('listID') ?: null) : null,
                        $reasonText
                    );
                }
            }
        }
        return $dr;
    }

    private static function loadParty(\DOMXPath $xpath, ApplicationResponse $ar, string $element, string $setter): void
    {
        $base = '/ar:ApplicationResponse/cac:' . $element;
        $name = self::value($xpath, $base . '/cac:PartyName/cbc:Name')
            ?? self::value($xpath, $base . '/cac:PartyLegalEntity/cbc:RegistrationName')
            ?? '';
        $endpoint = self::node($xpath, $base . '/cbc:EndpointID');
        $endpointId = $endpoint?->nodeValue;
        $scheme = $endpoint instanceof \DOMElement ? ($endpoint->getAttribute('schemeID') ?: null) : null;
        if ($name !== '' || $endpointId !== null) {
            $ar->$setter(trim($name), $endpointId !== null ? trim($endpointId) : null, $scheme);
        }
    }

    private static function value(\DOMXPath $xpath, string $query, ?\DOMNode $context = null): ?string
    {
        $node = self::node($xpath, $query, $context);
        if ($node === null) {
            return null;
        }
        $value = trim($node->nodeValue ?? '');
        return $value !== '' ? $value : null;
    }

    private static function node(\DOMXPath $xpath, string $query, ?\DOMNode $context = null): \DOMNode|\DOMNameSpaceNode|null
    {
        $nodes = $xpath->query($query, $context);
        return $nodes !== false ? $nodes->item(0) : null;
    }
}
