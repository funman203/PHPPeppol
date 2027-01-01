<?php

declare(strict_types=1);

namespace Peppol\\Models;

/** Clarification UBL cac:Status associée à une réponse. */
class ResponseStatus
{
    public function __construct(
        private ?string $reasonCode = null,
        private ?string $reasonCodeListId = null,
        private ?string $reason = null,
        private ?string $condition = null,
        private ?string $effectiveDate = null
    ) {}

    public function getReasonCode(): ?string { return $this->reasonCode; }
    public function getReasonCodeListId(): ?string { return $this->reasonCodeListId; }
    public function getReason(): ?string { return $this->reason; }
    public function getCondition(): ?string { return $this->condition; }
    public function getEffectiveDate(): ?string { return $this->effectiveDate; }
}
