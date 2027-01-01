<?php

declare(strict_types=1);

namespace Peppol\Models;

/**
 * Réponse associée à un document référencé dans ApplicationResponse (BG-2).
 * Les codes inconnus sont conservés : les listes de codes dépendent de la transaction.
 */
class DocumentResponse
{
    public const STATUS_ACCEPTED = 'AP';
    public const STATUS_REJECTED = 'RE';
    public const STATUS_ACKNOWLEDGED = 'AB';
    public const STATUS_IN_PROCESS = 'IP';
    public const STATUS_UNDER_QUERY = 'UQ';
    public const STATUS_CONDITIONALLY_ACCEPTED = 'CA';
    public const STATUS_PAID = 'PD';

    public const STATUS_LABELS = [
        self::STATUS_ACCEPTED => 'Accepté',
        self::STATUS_REJECTED => 'Rejeté',
        self::STATUS_ACKNOWLEDGED => 'Accusé de réception',
        self::STATUS_IN_PROCESS => 'En cours de traitement',
        self::STATUS_UNDER_QUERY => 'En attente d’informations',
        self::STATUS_CONDITIONALLY_ACCEPTED => 'Accepté sous conditions',
        self::STATUS_PAID => 'Payé',
    ];

    private string $responseCode;
    private ?string $description;
    private string $referenceId;
    private ?string $referenceTypeCode = null;
    private ?string $referenceUuid = null;
    private ?string $referenceIssueDate = null;
    /** @var list<ResponseStatus> */
    private array $statuses = [];
    /** @var list<array{lineId: string|null, code: string|null, description: string, reasonCode: string|null, reasonCodeListId: string|null, reasonText: string|null}> */
    private array $lineResponses = [];

    public function __construct(string $responseCode, string $referenceId, ?string $description = null)
    {
        if (trim($referenceId) === '') {
            throw new \InvalidArgumentException('L\'ID du document référencé ne peut pas être vide');
        }
        $this->responseCode = $responseCode;
        $this->referenceId = $referenceId;
        $this->description = $description;
    }

    public function setReferenceTypeCode(?string $code): static { $this->referenceTypeCode = $code; return $this; }
    public function setReferenceUuid(?string $uuid): static { $this->referenceUuid = $uuid; return $this; }
    public function setReferenceIssueDate(?string $date): static { $this->referenceIssueDate = $date; return $this; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function addStatus(ResponseStatus $status): static
    {
        $this->statuses[] = $status;
        return $this;
    }

    /**
     * Ajoute un diagnostic de ligne. Les deux premiers arguments conservent
     * l'ordre historique (description, code).
     */
    public function addLineResponse(
        string $description,
        ?string $code = null,
        ?string $lineId = null,
        ?string $reasonCode = null,
        ?string $reasonCodeListId = null,
        ?string $reasonText = null
    ): static {
        $this->lineResponses[] = [
            'lineId' => $lineId,
            'code' => $code,
            'description' => $description,
            'reasonCode' => $reasonCode,
            'reasonCodeListId' => $reasonCodeListId,
            'reasonText' => $reasonText,
        ];
        return $this;
    }

    public function getResponseCode(): string { return $this->responseCode; }
    public function getDescription(): ?string { return $this->description; }
    public function getReferenceId(): string { return $this->referenceId; }
    public function getReferenceTypeCode(): ?string { return $this->referenceTypeCode; }
    public function getReferenceUuid(): ?string { return $this->referenceUuid; }
    public function getReferenceIssueDate(): ?string { return $this->referenceIssueDate; }
    /** @return list<ResponseStatus> */
    public function getStatuses(): array { return $this->statuses; }
    /** @return list<array{lineId: string|null, code: string|null, description: string, reasonCode: string|null, reasonCodeListId: string|null, reasonText: string|null}> */
    public function getLineResponses(): array { return $this->lineResponses; }

    public function isAccepted(): bool
    {
        return $this->responseCode === self::STATUS_ACCEPTED;
    }
    public function isConditionallyAccepted(): bool { return $this->responseCode === self::STATUS_CONDITIONALLY_ACCEPTED; }
    public function isPaid(): bool { return $this->responseCode === self::STATUS_PAID; }
    public function isRejected(): bool { return $this->responseCode === self::STATUS_REJECTED; }
    public function isAcknowledged(): bool { return $this->responseCode === self::STATUS_ACKNOWLEDGED; }
    public function isInProcess(): bool { return $this->responseCode === self::STATUS_IN_PROCESS; }
    public function isUnderQuery(): bool { return $this->responseCode === self::STATUS_UNDER_QUERY; }
    public function isPending(): bool
    {
        return in_array($this->responseCode, [self::STATUS_ACKNOWLEDGED, self::STATUS_IN_PROCESS, self::STATUS_UNDER_QUERY], true);
    }
    public function getStatusLabel(): string { return self::STATUS_LABELS[$this->responseCode] ?? $this->responseCode; }

    /** @return list<string> */
    public function getRejectionReasons(): array
    {
        $reasons = [];
        if ($this->description !== null) {
            $reasons[] = $this->description;
        }
        foreach ($this->statuses as $status) {
            if ($status->getReason() !== null) {
                $reasons[] = $status->getReason();
            }
        }
        foreach ($this->lineResponses as $line) {
            $reasons[] = ($line['reasonCode'] !== null ? '[' . $line['reasonCode'] . '] ' : ($line['code'] !== null ? '[' . $line['code'] . '] ' : ''))
                . $line['description'];
            if ($line['reasonText'] !== null) {
                $reasons[] = $line['reasonText'];
            }
        }
        return $reasons;
    }
}
