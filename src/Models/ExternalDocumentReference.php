<?php

declare(strict_types=1);

namespace Peppol\Models;

/**
 * Référence vers un document externe associé à la facture (BG-24).
 *
 * Le document n'est pas téléchargé : seule son URI est conservée.
 */
class ExternalDocumentReference
{
    public function __construct(
        private string $id,
        private string $uri,
        private ?string $description = null,
        private ?string $documentType = null
    ) {
        if (trim($this->id) === '') {
            throw new \InvalidArgumentException("L'identifiant du document externe ne peut pas être vide.");
        }
        if (trim($this->uri) === '') {
            throw new \InvalidArgumentException("L'URI du document externe ne peut pas être vide.");
        }
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getDocumentType(): ?string
    {
        return $this->documentType;
    }

    /**
     * @return array{id: string, uri: string, description: ?string, documentType: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uri' => $this->uri,
            'description' => $this->description,
            'documentType' => $this->documentType,
        ];
    }
}
