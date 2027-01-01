<?php

declare(strict_types=1);

namespace Peppol\Formats;

use Peppol\Models\ApplicationResponse;
use Peppol\Models\DocumentResponse;
use Peppol\Models\ResponseStatus;

/** Exportateur XML UBL ApplicationResponse (Invoice Response, MLR et IMR). */
class ApplicationResponseExporter
{
    private const NS_AR = 'urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2';
    private const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public function toXml(ApplicationResponse $ar): string
    {
        $this->validate($ar);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElementNS(self::NS_AR, 'ApplicationResponse');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::NS_CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::NS_CBC);
        $dom->appendChild($root);

        $this->addCbc($dom, $root, 'UBLVersionID', '2.1');
        $this->addCbc($dom, $root, 'CustomizationID', $ar->getCustomizationId());
        $this->addCbc($dom, $root, 'ProfileID', $ar->getProfileId());
        $this->addCbc($dom, $root, 'ID', $ar->getId());
        $this->addCbc($dom, $root, 'IssueDate', $ar->getIssueDate());
        if ($ar->getIssueTime() !== null) {
            $this->addCbc($dom, $root, 'IssueTime', $ar->getIssueTime());
        }
        if ($ar->getNote() !== null) {
            $this->addCbc($dom, $root, 'Note', $ar->getNote());
        }

        $this->addParty($dom, $root, 'SenderParty', $ar->getSenderParty());
        $this->addParty($dom, $root, 'ReceiverParty', $ar->getReceiverParty());

        foreach ($ar->getDocumentResponses() as $documentResponse) {
            $this->addDocumentResponse($dom, $root, $documentResponse);
        }

        $xml = $dom->saveXML();
        if ($xml === false) {
            throw new \RuntimeException('Échec de la sérialisation XML');
        }
        return $xml;
    }

    public function saveToFile(ApplicationResponse $ar, string $filepath): bool
    {
        try {
            return file_put_contents($filepath, $this->toXml($ar)) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    private function validate(ApplicationResponse $ar): void
    {
        if ($ar->getDocumentResponses() === []) {
            throw new \InvalidArgumentException('Au moins un DocumentResponse est requis');
        }
        foreach ($ar->getDocumentResponses() as $index => $dr) {
            foreach ($dr->getLineResponses() as $lineIndex => $line) {
                if ($line['lineId'] === null || trim($line['lineId']) === '') {
                    throw new \InvalidArgumentException(
                        "DocumentResponse[{$index}] LineResponse[{$lineIndex}] : LineID requis pour l'export UBL"
                    );
                }
            }
        }
    }

    private function addDocumentResponse(\DOMDocument $dom, \DOMElement $parent, DocumentResponse $dr): void
    {
        $drElement = $dom->createElementNS(self::NS_CAC, 'cac:DocumentResponse');
        $response = $dom->createElementNS(self::NS_CAC, 'cac:Response');
        $this->addCbc($dom, $response, 'ResponseCode', $dr->getResponseCode());
        if ($dr->getDescription() !== null) {
            $this->addCbc($dom, $response, 'Description', $dr->getDescription());
        }
        foreach ($dr->getStatuses() as $status) {
            $this->addStatus($dom, $response, $status);
        }
        $drElement->appendChild($response);

        $reference = $dom->createElementNS(self::NS_CAC, 'cac:DocumentReference');
        $this->addCbc($dom, $reference, 'ID', $dr->getReferenceId());
        if ($dr->getReferenceUuid() !== null) {
            $this->addCbc($dom, $reference, 'UUID', $dr->getReferenceUuid());
        }
        if ($dr->getReferenceTypeCode() !== null) {
            $this->addCbc($dom, $reference, 'DocumentTypeCode', $dr->getReferenceTypeCode());
        }
        if ($dr->getReferenceIssueDate() !== null) {
            $this->addCbc($dom, $reference, 'IssueDate', $dr->getReferenceIssueDate());
        }
        $drElement->appendChild($reference);

        foreach ($dr->getLineResponses() as $line) {
            $lineResponse = $dom->createElementNS(self::NS_CAC, 'cac:LineResponse');
            $lineReference = $dom->createElementNS(self::NS_CAC, 'cac:LineReference');
            $lineId = $line['lineId'];
            if ($lineId === null || trim($lineId) === '') {
                throw new \InvalidArgumentException('LineID requis pour exporter un LineResponse');
            }
            $this->addCbc($dom, $lineReference, 'LineID', $lineId);
            $lineResponse->appendChild($lineReference);

            $lineAnswer = $dom->createElementNS(self::NS_CAC, 'cac:Response');
            if ($line['code'] !== null) {
                $this->addCbc($dom, $lineAnswer, 'ResponseCode', $line['code']);
            }
            if ($line['description'] !== '') {
                $this->addCbc($dom, $lineAnswer, 'Description', $line['description']);
            }
            if ($line['reasonCode'] !== null || $line['reasonCodeListId'] !== null || $line['reasonText'] !== null) {
                $status = $dom->createElementNS(self::NS_CAC, 'cac:Status');
                if ($line['reasonCode'] !== null) {
                    $reasonCode = $this->addCbc($dom, $status, 'StatusReasonCode', $line['reasonCode']);
                    if ($line['reasonCodeListId'] !== null) {
                        $reasonCode->setAttribute('listID', $line['reasonCodeListId']);
                    }
                }
                if ($line['reasonText'] !== null) {
                    $this->addCbc($dom, $status, 'StatusReason', $line['reasonText']);
                }
                $lineAnswer->appendChild($status);
            }
            $lineResponse->appendChild($lineAnswer);
            $drElement->appendChild($lineResponse);
        }

        $parent->appendChild($drElement);
    }

    private function addStatus(\DOMDocument $dom, \DOMElement $parent, ResponseStatus $status): void
    {
        $element = $dom->createElementNS(self::NS_CAC, 'cac:Status');
        if ($status->getReasonCode() !== null) {
            $reasonCode = $this->addCbc($dom, $element, 'StatusReasonCode', $status->getReasonCode());
            if ($status->getReasonCodeListId() !== null) {
                $reasonCode->setAttribute('listID', $status->getReasonCodeListId());
            }
        }
        if ($status->getReason() !== null) {
            $this->addCbc($dom, $element, 'StatusReason', $status->getReason());
        }
        if ($status->getCondition() !== null) {
            $this->addCbc($dom, $element, 'Condition', $status->getCondition());
        }
        if ($status->getEffectiveDate() !== null) {
            $this->addCbc($dom, $element, 'EffectiveDate', $status->getEffectiveDate());
        }
        $parent->appendChild($element);
    }

    /** @param array{name: string, endpointId: string|null, endpointScheme: string|null} $partyData */
    private function addParty(\DOMDocument $dom, \DOMElement $parent, string $elementName, array $partyData): void
    {
        if ($partyData['name'] === '' && $partyData['endpointId'] === null) {
            return;
        }
        $party = $dom->createElementNS(self::NS_CAC, 'cac:' . $elementName);
        if ($partyData['endpointId'] !== null) {
            $endpoint = $this->addCbc($dom, $party, 'EndpointID', $partyData['endpointId']);
            if ($partyData['endpointScheme'] !== null) {
                $endpoint->setAttribute('schemeID', $partyData['endpointScheme']);
            }
        }
        if ($partyData['name'] !== '') {
            $partyName = $dom->createElementNS(self::NS_CAC, 'cac:PartyName');
            $this->addCbc($dom, $partyName, 'Name', $partyData['name']);
            $party->appendChild($partyName);
        }
        $parent->appendChild($party);
    }

    private function addCbc(\DOMDocument $dom, \DOMElement $parent, string $name, string $value): \DOMElement
    {
        $element = $dom->createElementNS(self::NS_CBC, 'cbc:' . $name);
        $element->appendChild($dom->createTextNode($value));
        $parent->appendChild($element);
        return $element;
    }
}
