<?php

declare(strict_types=1);

namespace Peppol\Models;

use Peppol\Core\InvoiceBase;

/**
 * @phpstan-consistent-constructor
 *
 * Modèle commun des transactions Peppol Invoice Response et Message Level Response.
 *
 * Les deux transactions utilisent le même agrégat UBL ApplicationResponse. Leur
 * sémantique est déterminée par CustomizationID/ProfileID, pas par la forme PHP.
 */
class ApplicationResponse
{
    public const CUSTOMIZATION_MLR = 'urn:fdc:peppol.eu:poacc:trns:mlr:3';
    public const CUSTOMIZATION_IMR = 'urn:fdc:peppol.eu:poacc:trns:invoice_message_response:3';
    public const CUSTOMIZATION_INVOICE_RESPONSE = 'urn:fdc:peppol.eu:poacc:trns:invoice_response:3';
    public const PROFILE_INVOICE_RESPONSE = 'urn:fdc:peppol.eu:poacc:bis:invoice_response:3';
    public const PROFILE_MLR = 'urn:fdc:peppol.eu:poacc:bis:mlr:3';
    public const PROFILE_IMR = 'urn:fdc:peppol.eu:poacc:bis:invoice_message_response:3';

    private string $id;
    private string $issueDate;
    private ?string $issueTime = null;
    private string $customizationId;
    private string $profileId;
    private ?string $note = null;

    /** @var array{name: string, endpointId: string|null, endpointScheme: string|null} */
    private array $senderParty = ['name' => '', 'endpointId' => null, 'endpointScheme' => null];
    /** @var array{name: string, endpointId: string|null, endpointScheme: string|null} */
    private array $receiverParty = ['name' => '', 'endpointId' => null, 'endpointScheme' => null];
    /** @var list<DocumentResponse> */
    private array $documentResponses = [];

    public function __construct(
        string $id,
        string $issueDate,
        string $customizationId = self::CUSTOMIZATION_IMR,
        string $profileId = self::PROFILE_IMR
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('L\'ID de l\'ApplicationResponse ne peut pas être vide');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $issueDate);
        if ($date === false || $date->format('Y-m-d') !== $issueDate) {
            throw new \InvalidArgumentException('Format de date invalide (YYYY-MM-DD attendu)');
        }
        $this->id = $id;
        $this->issueDate = $issueDate;
        $this->customizationId = $customizationId;
        $this->profileId = $profileId;
    }

    public static function createImrForInvoice(
        InvoiceBase $invoice,
        string $responseCode,
        ?string $description = null
    ): static {
        $ar = new static(
            'AR-' . $invoice->getInvoiceNumber(),
            date('Y-m-d'),
            self::CUSTOMIZATION_IMR,
            self::PROFILE_IMR
        );
        $ar->setIssueTime(date('H:i:s'));
        $dr = new DocumentResponse($responseCode, $invoice->getInvoiceNumber(), $description);
        $dr->setReferenceTypeCode($invoice->getInvoiceTypeCode());
        $ar->addDocumentResponse($dr);
        return $ar;
    }

    public function setIssueTime(?string $time): static { $this->issueTime = $time; return $this; }
    public function setNote(?string $note): static { $this->note = $note; return $this; }

    public function setSenderParty(string $name, ?string $endpointId = null, ?string $endpointScheme = null): static
    {
        $this->senderParty = compact('name', 'endpointId', 'endpointScheme');
        return $this;
    }

    public function setReceiverParty(string $name, ?string $endpointId = null, ?string $endpointScheme = null): static
    {
        $this->receiverParty = compact('name', 'endpointId', 'endpointScheme');
        return $this;
    }

    public function addDocumentResponse(DocumentResponse $response): static
    {
        $this->documentResponses[] = $response;
        return $this;
    }

    public function getId(): string { return $this->id; }
    public function getIssueDate(): string { return $this->issueDate; }
    public function getIssueTime(): ?string { return $this->issueTime; }
    public function getCustomizationId(): string { return $this->customizationId; }
    public function getProfileId(): string { return $this->profileId; }
    public function getNote(): ?string { return $this->note; }
    /** @return array{name: string, endpointId: string|null, endpointScheme: string|null} */
    public function getSenderParty(): array { return $this->senderParty; }
    /** @return array{name: string, endpointId: string|null, endpointScheme: string|null} */
    public function getReceiverParty(): array { return $this->receiverParty; }
    /** @return list<DocumentResponse> */
    public function getDocumentResponses(): array { return $this->documentResponses; }
    public function getFirstDocumentResponse(): ?DocumentResponse { return $this->documentResponses[0] ?? null; }

    public function isMlr(): bool { return $this->customizationId === self::CUSTOMIZATION_MLR; }
    public function isInvoiceResponse(): bool
    {
        return $this->customizationId === self::CUSTOMIZATION_INVOICE_RESPONSE;
    }
    /** Backward-compatible name for the previous generic invoice-response check. */
    public function isImr(): bool
    {
        return $this->customizationId === self::CUSTOMIZATION_IMR || $this->isInvoiceResponse();
    }

    public function isAccepted(): bool { return $this->getFirstDocumentResponse()?->isAccepted() ?? false; }
    public function isRejected(): bool { return $this->getFirstDocumentResponse()?->isRejected() ?? false; }
    public function isPending(): bool { return $this->getFirstDocumentResponse()?->isPending() ?? false; }
    public function getStatusLabel(): string { return $this->getFirstDocumentResponse()?->getStatusLabel() ?? 'Inconnu'; }

    /** @return list<string> */
    public function getRejectionReasons(): array
    {
        $reasons = [];
        foreach ($this->documentResponses as $response) {
            array_push($reasons, ...$response->getRejectionReasons());
        }
        return $reasons;
    }

    /** @return list<string> */
    public function matchesInvoice(
        string $invoiceNumber,
        ?string $sellerVatId = null,
        ?string $buyerVatId = null
    ): array {
        $issues = [];
        foreach ($this->documentResponses as $dr) {
            if ($dr->getReferenceId() !== $invoiceNumber) {
                $issues[] = sprintf(
                    'DocumentResponse référence « %s » mais la facture attendue est « %s »',
                    $dr->getReferenceId(),
                    $invoiceNumber
                );
            }
        }
        if ($sellerVatId !== null && $this->receiverParty['endpointId'] !== null) {
            $issues = array_merge($issues, $this->comparePartyEndpoint(
                'ReceiverParty', $this->receiverParty['endpointId'], $sellerVatId, 'vendeur'
            ));
        }
        if ($buyerVatId !== null && $this->senderParty['endpointId'] !== null) {
            $issues = array_merge($issues, $this->comparePartyEndpoint(
                'SenderParty', $this->senderParty['endpointId'], $buyerVatId, 'acheteur'
            ));
        }
        return $issues;
    }

    /** @return list<string> */
    private function comparePartyEndpoint(string $party, string $actual, string $expected, string $role): array
    {
        $actualClean = preg_replace('/[^0-9]/', '', $actual) ?? '';
        $expectedClean = preg_replace('/[^0-9]/', '', $expected) ?? '';
        if ($actualClean !== '' && $expectedClean !== ''
            && !str_contains($actualClean, $expectedClean)
            && !str_contains($expectedClean, $actualClean)) {
            return [sprintf('%s (« %s ») ne correspond pas au %s attendu (« %s »)', $party, $actual, $role, $expected)];
        }
        return [];
    }
}
