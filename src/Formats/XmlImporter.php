<?php

declare(strict_types=1);

namespace Peppol\Formats;

use Peppol\Core\InvoiceBase;
use Peppol\Standards\EN16931Invoice;
use Peppol\Models\Address;
use Peppol\Models\ElectronicAddress;
use Peppol\Models\Party;
use Peppol\Models\InvoiceLine;
use Peppol\Models\PaymentInfo;
use Peppol\Models\AttachedDocument;
use Peppol\Models\ExternalDocumentReference;
use Peppol\Models\AllowanceCharge;
use Peppol\Models\VatBreakdown;
use Peppol\Exceptions\ImportWarningException;

/**
 * Importateur XML UBL 2.1
 *
 * Parse un document XML UBL 2.1 (Invoice ou CreditNote) et crée le modèle EN 16931 correspondant.
 *
 * Deux modes d'import :
 *
 *   Mode strict (défaut) :
 *     - Toute donnée invalide (BIC malformé, unitCode inconnu…) lève une exception
 *     - Les totaux sont recalculés depuis les lignes
 *     - La facture est validée avant d'être retournée
 *
 *   Mode lenient (strict=false) :
 *     - Les données invalides sont chargées telles quelles avec un avertissement
 *     - Les totaux globaux et les ventilations TaxSubtotal sont comparés aux valeurs recalculées
 *     - En cas d'écart, les valeurs déclarées dans le XML sont restaurées
 *     - Si des écarts ou anomalies sont détectés, une ImportWarningException est levée
 *       (la facture reste récupérable via $e->getInvoice())
 *     - Si tout est cohérent, la facture est retournée normalement
 *
 * @package Peppol\Formats
 * @version 1.1
 */
class XmlImporter
{
    // =========================================================================
    // Point d'entrée principal
    // =========================================================================

    /**
     * Importe une facture ou une note de crédit depuis un contenu XML UBL 2.1 ou un chemin de fichier
     *
     * En mode strict (défaut) :
     *   Toute donnée invalide lève une \InvalidArgumentException.
     *   Les totaux sont recalculés depuis les lignes.
     *
     * En mode lenient :
     *   Les anomalies (BIC invalide, unitCode non standard…) sont collectées.
     *   Les totaux globaux et ventilations TaxSubtotal déclarés sont comparés
     *   aux valeurs recalculées ; les valeurs XML sont restaurées en cas d'écart.
     *   Si des écarts ou anomalies existent, une ImportWarningException est levée ;
     *   sinon la facture est retournée normalement.
     *
     * @param string      $xmlContent  Contenu XML en chaîne, ou chemin vers un fichier XML
     * @param string|null $targetClass Classe cible à instancier (auto-détectée si null)
     * @param bool        $strict      true = mode strict (défaut), false = mode lenient
     *
     * @return InvoiceBase Facture ou note de crédit importée
     *
     * @throws \InvalidArgumentException     En mode strict si le XML est invalide ou une donnée est incorrecte
     * @throws ImportWarningException        En mode lenient si des écarts ou anomalies sont détectés
     */
    public static function fromUbl(
        string $xmlContent,
        ?string $targetClass = null,
        bool $strict = true
    ): InvoiceBase {
        // Lecture du fichier si chemin fourni
        if (file_exists($xmlContent)) {
            $xmlContent = file_get_contents($xmlContent);
            if ($xmlContent === false) {
                throw new \InvalidArgumentException("Impossible de lire le fichier XML");
            }
        }

        // Chargement du XML avec gestion d'erreurs
        if ($xmlContent === '') {
            throw new \InvalidArgumentException('Le contenu XML est vide');
        }

        libxml_use_internal_errors(true);
        $xml = new \DOMDocument();
        if (!$xml->loadXML($xmlContent)) {
            $errors = libxml_get_errors();
            libxml_clear_errors();
            throw new \InvalidArgumentException("XML invalide: " . ($errors[0]->message ?? 'Erreur inconnue'));
        }

        // Le namespace UBL dépend du type de document : Invoice et CreditNote
        // ont chacun leur namespace de document, mais partagent CAC et CBC.
        $root = $xml->documentElement;
        if (!$root instanceof \DOMElement || !in_array($root->localName, ['Invoice', 'CreditNote'], true)) {
            throw new \InvalidArgumentException('Le document UBL doit avoir une racine Invoice ou CreditNote');
        }
        $isCreditNote = $root->localName === 'CreditNote';
        $expectedNamespace = $isCreditNote
            ? 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2'
            : 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
        if ($root->namespaceURI !== $expectedNamespace) {
            throw new \InvalidArgumentException('Namespace UBL invalide pour le document ' . $root->localName);
        }

        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('ubl', $expectedNamespace);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        // Auto-détection de la classe cible à partir de la racine UBL.
        if ($targetClass === null) {
            $targetClass = $isCreditNote ? \\PeppolCreditNote::class : EN16931Invoice::class;
        }

        // Extraction des données obligatoires. BT-3 porte un nom différent
        // dans Invoice et CreditNote.
        $invoiceNumber = self::getXPathValue($xpath, '/ubl:*/cbc:ID');
        $issueDate = self::getXPathValue($xpath, '/ubl:*/cbc:IssueDate');
        $invoiceTypeCode = self::getXPathValue(
            $xpath,
            $isCreditNote ? '/ubl:*/cbc:CreditNoteTypeCode' : '/ubl:*/cbc:InvoiceTypeCode',
            $isCreditNote ? '381' : '380'
        );
        $currencyCode = self::getXPathValue($xpath, '/ubl:*/cbc:DocumentCurrencyCode', 'EUR');

        if (empty($invoiceNumber) || empty($issueDate)) {
            throw new \InvalidArgumentException(
                "Le XML doit contenir au minimum un numéro de facture (cbc:ID) et une date d'émission (cbc:IssueDate)"
            );
        }

        // Instanciation de la classe cible
        /** @var InvoiceBase $invoice */
        $invoice = new $targetClass($invoiceNumber, $issueDate, $invoiceTypeCode, $currencyCode);

        // Collecteur d'anomalies (mode lenient uniquement)
        $anomalies = [];

        // Chargement des données dans l'ordre logique
        self::loadBasicData($invoice, $xpath, $strict, $anomalies);
        self::loadSeller($invoice, $xpath, $strict, $anomalies);
        self::loadBuyer($invoice, $xpath, $strict, $anomalies);
        self::loadPaymentInfo($invoice, $xpath, $strict, $anomalies);
        self::loadAttachedDocuments($invoice, $xpath);
        self::loadAllowanceCharges($invoice, $xpath, $strict, $anomalies);
        self::loadInvoiceLines($invoice, $xpath, $strict, $anomalies);

        if ($strict) {
            // Mode strict : recalcul et retour direct
            if (!empty($invoice->getInvoiceLines())) {
                $invoice->calculateTotals();
            }
            self::applyImportedExemptionReasonTexts($invoice, $xpath);
        } else {
            // Mode lenient : charge les totaux déclarés pour comparaison
            self::loadDeclaredTotals($invoice, $xpath);
            self::loadDeclaredVatBreakdown($invoice, $xpath, $anomalies);

            $calculationFailed = false;
            if (!empty($invoice->getInvoiceLines())) {
                try {
                    $invoice->calculateTotals();
                } catch (\InvalidArgumentException $e) {
                    // En mode lenient, une ambiguïté d'affectation TVA ne doit
                    // pas empêcher la récupération de la facture.
                    $calculationFailed = true;
                    $anomalies[] = 'Calcul des totaux impossible : ' . $e->getMessage();
                }
            }

            // Le texte BT-120 est indépendant du code BT-121 et doit être
            // réappliqué après le recalcul qui reconstruit les ventilations.
            self::applyImportedExemptionReasonTexts($invoice, $xpath);

            // Les totaux globaux restent vérifiables même si le calcul des
            // ventilations par motif d'exonération a échoué. En revanche, ne
            // comparons pas une ventilation partiellement calculée.
            $warnings = $invoice->checkImportedTotals(!$calculationFailed);

            // Si le calcul a échoué ou si des écarts sont détectés, restaurer
            // les valeurs déclarées par l'émetteur : elles font foi à l'import.
            if ($calculationFailed || !empty($warnings)) {
                $invoice->restoreImportedTotals();
            }

            if (!empty($warnings) || !empty($anomalies)) {
                throw new ImportWarningException($invoice, $warnings, $anomalies);
            }
        }

        return $invoice;
    }


    // =========================================================================
    // Données de base
    // =========================================================================

    /**
     * Charge les données de base de la facture depuis le XML
     *
     * Éléments chargés :
     *   - DueDate (BT-9)
     *   - ActualDeliveryDate (BT-72, dans cac:Delivery)
     *   - BuyerReference (BT-10)
     *   - OrderReference/ID (BT-13) et SalesOrderID (BT-14)
     *   - ContractDocumentReference/ID (BT-12)
     *   - DespatchDocumentReference/ID (BT-16)
     *   - ReceiptDocumentReference/ID (BT-15)
     *   - ProjectReference/ID (BT-11)
     *   - AccountingCost (BT-19)
     *   - Note directe de l'Invoice (BT-22, distinct de PaymentTerms)
     *   - BillingReference / InvoiceDocumentReference (BG-3 : BT-25 + BT-26)
     *
     * @param InvoiceBase $invoice
     * @param \DOMXPath   $xpath
     * @param array<string> $anomalies
     */
    private static function loadBasicData(InvoiceBase $invoice, \DOMXPath $xpath, bool $strict, array &$anomalies): void
    {
        // BT-9 — Date d'échéance
        $dueDate = self::getXPathValue($xpath, '//cbc:DueDate');
        if ($dueDate) {
            try {
                $invoice->setDueDate($dueDate);
            } catch (\Exception $e) {
                if ($strict) {
                    throw $e;
                }
                $anomalies[] = sprintf('BT-9 : date d\'échéance invalide « %s » ignorée — %s', $dueDate, $e->getMessage());
            }
        }

        // BT-72 — Date de livraison (dans cac:Delivery)
        $deliveryDate = self::getXPathValue($xpath, '//cac:Delivery/cbc:ActualDeliveryDate');
        if ($deliveryDate) {
            try {
                $invoice->setDeliveryDate($deliveryDate);
            } catch (\Exception $e) {
                if ($strict) {
                    throw $e;
                }
                $anomalies[] = sprintf('BT-72 : date de livraison invalide « %s » ignorée — %s', $deliveryDate, $e->getMessage());
            }
        }

        // BT-10 — Référence acheteur
        $buyerRef = self::getXPathValue($xpath, '/ubl:*/cbc:BuyerReference');
        if ($buyerRef) {
            $invoice->setBuyerReference($buyerRef);
        }

        // BT-13 — Référence commande acheteur
        $orderRef = self::getXPathValue($xpath, '/ubl:*/cac:OrderReference/cbc:ID');
        if ($orderRef) {
            $invoice->setPurchaseOrderReference($orderRef);
        }

        // BT-14 — Référence ordre de vente vendeur
        $salesOrderRef = self::getXPathValue($xpath, '/ubl:*/cac:OrderReference/cbc:SalesOrderID');
        if ($salesOrderRef) {
            $invoice->setSalesOrderReference($salesOrderRef);
        }

        // BT-12 — Référence contrat
        $contractRef = self::getXPathValue($xpath, '//cac:ContractDocumentReference/cbc:ID');
        if ($contractRef) {
            $invoice->setContractReference($contractRef);
        }

        // BT-16 — Référence avis d'expédition
        $despatch = self::getXPathValue($xpath, '//cac:DespatchDocumentReference/cbc:ID');
        if ($despatch) {
            $invoice->setDespatchAdviceReference($despatch);
        }

        // BT-15 — Référence avis de réception
        $receiving = self::getXPathValue($xpath, '//cac:ReceiptDocumentReference/cbc:ID');
        if ($receiving) {
            $invoice->setReceivingAdviceReference($receiving);
        }

        // BT-11 — Référence projet
        $project = self::getXPathValue($xpath, '//cac:ProjectReference/cbc:ID');
        if ($project) {
            $invoice->setProjectReference($project);
        }

        // BT-19 — Référence comptable acheteur
        $accountingCost = self::getXPathValue($xpath, '/ubl:*/cbc:AccountingCost');
        if ($accountingCost) {
            $invoice->setBuyerAccountingReference($accountingCost);
        }

        // BT-22 — Note facture (enfant direct de Invoice, pas dans cac:PaymentTerms)
        $note = self::getXPathValue($xpath, '/ubl:*/cbc:Note');
        if ($note) {
            $invoice->setInvoiceNote($note);
        }

        // BG-3 — Référence facture précédente (BT-25 + BT-26).
        // Lire l'ID et la date dans le même InvoiceDocumentReference :
        // des XPath globaux pourraient associer l'ID du premier groupe à la
        // date d'un groupe suivant.
        $billingReferenceNode = self::queryNodes(
            $xpath,
            '/ubl:*/cac:BillingReference/cac:InvoiceDocumentReference'
        )->item(0);

        if ($billingReferenceNode !== null) {
            $precedingNumber = self::getXPathValue($xpath, 'cbc:ID', null, $billingReferenceNode);
            $precedingDate = self::getXPathValue($xpath, 'cbc:IssueDate', null, $billingReferenceNode);

            if ($precedingNumber !== null && $precedingNumber !== '') {
                try {
                    $invoice->setPrecedingInvoiceReference($precedingNumber, $precedingDate ?: null);
                } catch (\Exception $e) {
                    if ($strict) {
                        throw $e;
                    }
                    $anomalies[] = sprintf('BG-3 : référence facture précédente invalide ignorée — %s', $e->getMessage());
                }
            } elseif (!$strict) {
                $anomalies[] = 'BG-3 : référence facture précédente sans numéro ignorée';
            } else {
                throw new \InvalidArgumentException('BG-3 : le numéro de la facture précédente est absent');
            }
        }

        // BG-14 — Période de facturation en-tête (BT-73 + BT-74)
        $periodStart = self::getXPathValue($xpath, '//ubl:*/cac:InvoicePeriod/cbc:StartDate');
        $periodEnd = self::getXPathValue($xpath, '//ubl:*/cac:InvoicePeriod/cbc:EndDate');
        if ($periodStart !== null || $periodEnd !== null) {
            try {
                $invoice->setInvoicePeriod($periodStart, $periodEnd);
            } catch (\Exception $e) {
                if ($strict) {
                    throw $e;
                }
                $anomalies[] = sprintf('BG-14 : période de facturation en-tête invalide ignorée — %s', $e->getMessage());
            }
        }

        // Détection des éléments racine non reconnus
        $knownInvoiceElements = [
            'UBLVersionID',
            'CustomizationID',
            'ProfileID',
            'ID',
            'IssueDate',
            'DueDate',
            'InvoiceTypeCode',
            'CreditNoteTypeCode',
            'Note',
            'DocumentCurrencyCode',
            'AccountingCost',
            'BuyerReference',
            'InvoicePeriod',
            'OrderReference',
            'BillingReference',
            'DespatchDocumentReference',
            'ReceiptDocumentReference',
            'ContractDocumentReference',
            'AdditionalDocumentReference',
            'ProjectReference',
            'AccountingSupplierParty',
            'AccountingCustomerParty',
            'Delivery',
            'PaymentMeans',
            'PaymentTerms',
            'AllowanceCharge',
            'TaxTotal',
            'LegalMonetaryTotal',
            'InvoiceLine',
            'CreditNoteLine',
        ];
        $rootNode = self::queryNodes($xpath, '/ubl:*')->item(0);
        if ($rootNode !== null) {
            foreach ($rootNode->childNodes as $child) {
                if ($child->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }
                if (!in_array($child->localName, $knownInvoiceElements, true)) {
                    $anomalies[] = sprintf(
                        'Élément racine inattendu « %s » ignoré — non supporté par cette bibliothèque',
                        $child->localName
                    );
                }
            }
        }


    }

    // =========================================================================
    // Vendeur (BG-4)
    // =========================================================================

    /**
     * Charge les données du vendeur / fournisseur (BG-4)
     *
     * Données chargées : nom (RegistrationName), TVA (CompanyID), adresse postale,
     * identifiant entreprise (CompanyID dans PartyLegalEntity), email de contact,
     * et adresse électronique (EndpointID avec schemeID).
     *
     * La méthode retourne silencieusement si les données minimales
     * (nom, TVA, adresse) sont manquantes.
     *
     * @param InvoiceBase $invoice
     * @param \DOMXPath   $xpath
     * @param array<string> $anomalies
     */
    private static function loadSeller(InvoiceBase $invoice, \DOMXPath $xpath, bool $strict, array &$anomalies): void
    {
        $basePath = '//cac:AccountingSupplierParty/cac:Party';
        $name = self::getXPathValue($xpath, "{$basePath}/cac:PartyLegalEntity/cbc:RegistrationName");
        if ($name === null || $name === '') {
            if ($strict) {
                throw new \InvalidArgumentException('Nom du vendeur obligatoire (BT-27)');
            }
            $anomalies[] = 'Vendeur : nom obligatoire (BT-27) absent ; partie non représentable par le modèle actuel';
            return;
        }

        $addressPath = "{$basePath}/cac:PostalAddress";
        $streetName = self::getXPathValue($xpath, "{$addressPath}/cbc:StreetName");
        $cityName = self::getXPathValue($xpath, "{$addressPath}/cbc:CityName");
        $postalZone = self::getXPathValue($xpath, "{$addressPath}/cbc:PostalZone");
        $countryCode = self::getXPathValue($xpath, "{$addressPath}/cac:Country/cbc:IdentificationCode", '') ?? '';
        $address = new Address($streetName, $cityName, $postalZone, $countryCode);

        $addressErrors = $address->validate();
        if ($addressErrors !== []) {
            if ($strict) {
                throw new \InvalidArgumentException('Vendeur : ' . implode(', ', $addressErrors));
            }
            foreach ($addressErrors as $error) {
                $anomalies[] = 'Vendeur : adresse postale — ' . $error;
            }
        }

        $vatId = self::getXPathValue($xpath, "{$basePath}/cac:PartyTaxScheme/cbc:CompanyID");
        $companyId = self::getXPathValue($xpath, "{$basePath}/cac:PartyLegalEntity/cbc:CompanyID");
        $email = self::getXPathValue($xpath, "{$basePath}/cac:Contact/cbc:ElectronicMail");

        $electronicAddress = null;
        $endpointId = self::getXPathValue($xpath, "{$basePath}/cbc:EndpointID");
        if ($endpointId) {
            $endpointNode = self::queryNodes($xpath, "{$basePath}/cbc:EndpointID")->item(0);
            $schemeId = ($endpointNode instanceof \DOMElement) ? ($endpointNode->getAttribute('schemeID') ?: '9925') : '9925';
            try {
                $electronicAddress = new ElectronicAddress($schemeId, $endpointId);
            } catch (\Exception $e) {
                if ($strict) {
                    throw $e;
                }
                $anomalies[] = sprintf('Adresse électronique vendeur invalide ignorée — %s', $e->getMessage());
            }
        } elseif ($strict) {
            throw new \InvalidArgumentException('Adresse électronique du vendeur obligatoire (BT-34)');
        } else {
            $anomalies[] = 'Vendeur : adresse électronique obligatoire (BT-34) absente';
        }

        try {
            $seller = new Party($name, $address, $vatId, $companyId, $email, $electronicAddress);
        } catch (\InvalidArgumentException $e) {
            if ($strict) {
                throw $e;
            }
            $anomalies[] = sprintf('Vendeur : donnée invalide — %s', $e->getMessage());
            $seller = new Party($name, $address, null, $companyId, null, $electronicAddress);
        }

        $companyLegalForm = self::getXPathValue($xpath, "{$basePath}/cac:PartyLegalEntity/cbc:CompanyLegalForm");
        if ($companyLegalForm) {
            $seller->setCompanyLegalForm($companyLegalForm);
        }
        $invoice->setSeller($seller);
    }

    // =========================================================================
    // Acheteur (BG-7)
    // =========================================================================

    /**
     * Charge les données de l'acheteur / client (BG-7).
     *
     * @param InvoiceBase $invoice
     * @param \DOMXPath $xpath
     * @param array<string> $anomalies
     */
    private static function loadBuyer(InvoiceBase $invoice, \DOMXPath $xpath, bool $strict, array &$anomalies): void
    {
        $basePath = '//cac:AccountingCustomerParty/cac:Party';
        $name = self::getXPathValue($xpath, "{$basePath}/cac:PartyLegalEntity/cbc:RegistrationName");
        if ($name === null || $name === '') {
            if ($strict) {
                throw new \InvalidArgumentException('Nom de l’acheteur obligatoire (BT-44)');
            }
            $anomalies[] = 'Acheteur : nom obligatoire (BT-44) absent ; partie non représentable par le modèle actuel';
            return;
        }

        $addressPath = "{$basePath}/cac:PostalAddress";
        $streetName = self::getXPathValue($xpath, "{$addressPath}/cbc:StreetName", '') ?? '';
        $cityName = self::getXPathValue($xpath, "{$addressPath}/cbc:CityName", '') ?? '';
        $postalZone = self::getXPathValue($xpath, "{$addressPath}/cbc:PostalZone", '') ?? '';
        $countryCode = self::getXPathValue($xpath, "{$addressPath}/cac:Country/cbc:IdentificationCode", '') ?? '';
        $address = new Address($streetName, $cityName, $postalZone, $countryCode);

        $addressErrors = $address->validate();
        if ($addressErrors !== []) {
            if ($strict) {
                throw new \InvalidArgumentException('Acheteur : ' . implode(', ', $addressErrors));
            }
            foreach ($addressErrors as $error) {
                $anomalies[] = 'Acheteur : adresse postale — ' . $error;
            }
        }

        $vatId = self::getXPathValue($xpath, "{$basePath}/cac:PartyTaxScheme/cbc:CompanyID");
        $companyId = self::getXPathValue($xpath, "{$basePath}/cac:PartyLegalEntity/cbc:CompanyID");
        $email = self::getXPathValue($xpath, "{$basePath}/cac:Contact/cbc:ElectronicMail");

        $electronicAddress = null;
        $endpointId = self::getXPathValue($xpath, "{$basePath}/cbc:EndpointID");
        if ($endpointId) {
            $endpointNode = self::queryNodes($xpath, "{$basePath}/cbc:EndpointID")->item(0);
            $schemeId = ($endpointNode instanceof \DOMElement) ? ($endpointNode->getAttribute('schemeID') ?: '9925') : '9925';
            try {
                $electronicAddress = new ElectronicAddress($schemeId, $endpointId);
            } catch (\Exception $e) {
                if ($strict) {
                    throw $e;
                }
                $anomalies[] = sprintf('Adresse électronique acheteur invalide ignorée — %s', $e->getMessage());
            }
        } elseif ($strict) {
            throw new \InvalidArgumentException('Adresse électronique de l’acheteur obligatoire (BT-49)');
        } else {
            $anomalies[] = 'Acheteur : adresse électronique obligatoire (BT-49) absente';
        }

        try {
            $buyer = new Party($name, $address, $vatId, $companyId, $email, $electronicAddress);
        } catch (\InvalidArgumentException $e) {
            if ($strict) {
                throw $e;
            }
            $anomalies[] = sprintf('Acheteur : donnée invalide — %s', $e->getMessage());
            $buyer = new Party($name, $address, null, $companyId, null, $electronicAddress);
        }
        $invoice->setBuyer($buyer);
    }

    // =========================================================================
    // Documents joints (BG-24)
    // =========================================================================

    /**
     * Charge les documents joints (BG-24)
     *
     * Charge les pièces jointes intégrées et les références externes des
     * cac:AdditionalDocumentReference. Les URI externes ne sont jamais téléchargées.
     *
     * @param InvoiceBase $invoice
     * @param \DOMXPath   $xpath
     */
    private static function loadAttachedDocuments(InvoiceBase $invoice, \DOMXPath $xpath): void
    {
        $attachedDocs = self::queryNodes($xpath, '//cac:AdditionalDocumentReference');

        foreach ($attachedDocs as $docNode) {
            $description = self::getXPathValue($xpath, 'cbc:DocumentDescription', null, $docNode);
            $documentType = self::getXPathValue($xpath, 'cbc:DocumentTypeCode', null, $docNode);

            // Référence externe : conserver l'URI telle quelle, sans effectuer de requête réseau.
            $uri = self::getXPathValue(
                $xpath,
                'cac:Attachment/cac:ExternalReference/cbc:URI',
                null,
                $docNode
            );
            if ($uri !== null && $uri !== '') {
                $id = self::getXPathValue($xpath, 'cbc:ID', null, $docNode);
                if ($id !== null && $id !== '') {
                    $invoice->addExternalDocumentReference(
                        new ExternalDocumentReference($id, $uri, $description, $documentType)
                    );
                }
                continue;
            }

            // Pièce jointe intégrée au XML.
            $embeddedDocNode = self::queryNodes(
                $xpath,
                'cac:Attachment/cbc:EmbeddedDocumentBinaryObject',
                $docNode
            )->item(0);

            if (!$embeddedDocNode instanceof \DOMElement) {
                continue;
            }

            $base64Content = trim($embeddedDocNode->nodeValue ?? '');
            $mimeType = $embeddedDocNode->getAttribute('mimeCode');
            $filename = $embeddedDocNode->getAttribute('filename');

            if ($base64Content === '' || $mimeType === '' || $filename === '') {
                continue;
            }

            $fileContent = base64_decode($base64Content, true);
            if ($fileContent === false) {
                continue;
            }

            try {
                $document = new AttachedDocument($filename, $fileContent, $mimeType, $description, $documentType);
                $invoice->attachDocument($document);
            } catch (\Exception $e) {
                // Document invalide (type MIME non supporté, taille…) — on ignore.
            }
        }
    }

    // =========================================================================
    // Informations de paiement (BG-16 / BG-17)
    // =========================================================================

    /**
     * Charge les informations de paiement (BG-16 / BG-17)
     *
     * En mode strict : tout BIC invalide lève une InvalidArgumentException.
     * En mode lenient : le BIC invalide est chargé tel quel via PaymentInfo::withRawBic()
     *   et une anomalie est enregistrée dans $anomalies.
     *
     * Les conditions de paiement (BT-20) sont lues depuis cac:PaymentTerms/cbc:Note
     * et synchronisées dans PaymentInfo et dans la facture via setPaymentTerms().
     *
     * @param InvoiceBase   $invoice
     * @param \DOMXPath     $xpath
     * @param bool          $strict   true = strict, false = lenient
     * @param array<string> $anomalies Collecteur d'anomalies (passé par référence)
     *
     * @throws \InvalidArgumentException En mode strict si les données de paiement sont invalides
     */
    private static function loadPaymentInfo(
        InvoiceBase $invoice,
        \DOMXPath $xpath,
        bool $strict,
        array &$anomalies
    ): void {
        // BT-20 — Conditions de paiement : indépendantes des blocs PaymentMeans.
        $paymentTerms = self::getXPathValue($xpath, '//cac:PaymentTerms/cbc:Note');
        if ($paymentTerms !== null && $paymentTerms !== '') {
            $invoice->setPaymentTerms($paymentTerms);
        }

        // Chaque PaymentMeans est traité comme une unité : ses champs ne doivent
        // jamais être assemblés avec ceux d'un autre bloc.
        $paymentMeansNodes = self::queryNodes($xpath, '/ubl:*/cac:PaymentMeans');
        foreach ($paymentMeansNodes as $paymentMeansNode) {
            $paymentMeansCode = self::getXPathValue($xpath, 'cbc:PaymentMeansCode', null, $paymentMeansNode);
            $paymentRef = self::getXPathValue($xpath, 'cbc:PaymentID', null, $paymentMeansNode);
            $iban = self::getXPathValue($xpath, 'cac:PayeeFinancialAccount/cbc:ID', null, $paymentMeansNode);
            $bic = self::getXPathValue(
                $xpath,
                'cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID',
                null,
                $paymentMeansNode
            );

            if ($paymentMeansCode === null || $paymentMeansCode === '') {
                $message = 'BG-16 : bloc PaymentMeans sans code de moyen de paiement (BT-81).';
                if ($strict) {
                    throw new \InvalidArgumentException($message);
                }
                $anomalies[] = $message;
                continue;
            }

            try {
                $paymentInfo = new PaymentInfo($paymentMeansCode, $iban, $bic, $paymentRef, $paymentTerms);
                $invoice->addPaymentInfo($paymentInfo);
            } catch (\InvalidArgumentException $e) {
                if ($strict) {
                    throw $e;
                }

                // Le mode lenient conserve le BIC brut si c'est la seule donnée invalide.
                try {
                    $paymentInfo = PaymentInfo::withRawBic(
                        $paymentMeansCode,
                        $iban,
                        $bic,
                        $paymentRef,
                        $paymentTerms
                    );
                    $invoice->addPaymentInfo($paymentInfo);
                    $anomalies[] = sprintf(
                        'Paiement : BIC invalide « %s » chargé tel quel — %s',
                        $bic ?? '',
                        $e->getMessage()
                    );
                } catch (\Exception $e2) {
                    $anomalies[] = 'Bloc paiement ignoré : ' . $e2->getMessage();
                }
            }
        }
    }

    // =========================================================================
    // AllowanceCharge au niveau document (BG-20 / BG-21)
    // =========================================================================

    /**
     * Charge les remises et majorations au niveau document (BG-20 / BG-21)
     *
     * Seuls les cac:AllowanceCharge enfants directs de l'élément Invoice sont
     * traités (ceux dans cac:InvoiceLine appartiennent au niveau ligne — BG-28,
     * non encore implémenté).
     *
     * En mode strict : toute AllowanceCharge invalide lève une exception.
     * En mode lenient : les AllowanceCharge invalides sont ignorées avec une anomalie.
     *
     * @param InvoiceBase   $invoice
     * @param \DOMXPath     $xpath
     * @param bool          $strict
     * @param array<string> $anomalies Collecteur d'anomalies (passé par référence)
     *
     * @throws \InvalidArgumentException En mode strict si une AllowanceCharge est invalide
     */
    private static function loadAllowanceCharges(
        InvoiceBase $invoice,
        \DOMXPath $xpath,
        bool $strict,
        array &$anomalies
    ): void {
        // Sélection des AllowanceCharge enfants directs de Invoice (pas ceux des lignes)
        $nodes = self::queryNodes($xpath, '/ubl:*/cac:AllowanceCharge');

        foreach ($nodes as $node) {
            $chargeIndicatorStr = self::getXPathValue($xpath, 'cbc:ChargeIndicator', 'false', $node);
            $chargeIndicator = strtolower(trim($chargeIndicatorStr ?? 'false')) === 'true';

            $amount = (float) self::getXPathValue($xpath, 'cbc:Amount', '0', $node);
            $baseAmount = self::getXPathValue($xpath, 'cbc:BaseAmount', null, $node);
            $percent = self::getXPathValue($xpath, 'cbc:MultiplierFactorNumeric', null, $node);
            $reasonCode = self::getXPathValue($xpath, 'cbc:AllowanceChargeReasonCode', null, $node);
            $reason = self::getXPathValue($xpath, 'cbc:AllowanceChargeReason', null, $node);
            $vatCat = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:ID', 'S', $node);
            $vatRate = (float) self::getXPathValue($xpath, 'cac:TaxCategory/cbc:Percent', '0', $node);

            try {
                $ac = new AllowanceCharge(
                    $chargeIndicator,
                    $amount,
                    $vatCat ?? 'S',
                    $vatRate,
                    $baseAmount !== null ? (float) $baseAmount : null,
                    $percent !== null ? (float) $percent : null,
                    $reasonCode,
                    $reason
                );
                $invoice->addAllowanceCharge($ac);
            } catch (\InvalidArgumentException $e) {
                if ($strict) {
                    throw $e;
                }
                // Mode lenient : on ignore cette AllowanceCharge et on enregistre l'anomalie
                $anomalies[] = sprintf(
                    'AllowanceCharge (%s) ignorée : %s',
                    $chargeIndicator ? 'majoration' : 'remise',
                    $e->getMessage()
                );
            }
        }
    }

    // =========================================================================
    // Lignes de facture (BG-25)
    // =========================================================================

    /**
     * Charge les lignes de facture (BG-25)
     *
     * En mode strict : un unitCode non reconnu dans InvoiceConstants::UNIT_CODES
     *   lève une InvalidArgumentException.
     * En mode lenient : la ligne est créée avec unitCode='C62' (valeur par défaut),
     *   puis le vrai unitCode est injecté via ReflectionProperty pour préserver
     *   la valeur originale. Une anomalie est enregistrée.
     *
     * Les lignes avec quantité <= 0 ou sans ID/nom sont silencieusement ignorées.
     *
     * @param InvoiceBase   $invoice
     * @param \DOMXPath     $xpath
     * @param bool          $strict
     * @param array<string> $anomalies Collecteur d'anomalies (passé par référence)
     *
     * @throws \InvalidArgumentException En mode strict si une ligne est invalide
     */
    private static function loadInvoiceLines(
        InvoiceBase $invoice,
        \DOMXPath $xpath,
        bool $strict,
        array &$anomalies
    ): void {
        // BT-121 est porté par le TaxSubtotal (BG-23), pas par la ligne Peppol.
        // On ne peut l'affecter aux lignes que si une seule raison existe
        // pour le couple catégorie/taux concerné.
        $exemptionReasonsByTax = [];
        $taxSubtotals = self::queryNodes($xpath, '//cac:TaxTotal/cac:TaxSubtotal');
        foreach ($taxSubtotals as $taxSubtotal) {
            $category = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:ID', null, $taxSubtotal);
            $rate = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:Percent', '0', $taxSubtotal);
            $reason = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:TaxExemptionReasonCode', null, $taxSubtotal);
            if ($category !== null && $reason !== null && $reason !== '') {
                $key = $category . '_' . (float) $rate;
                $exemptionReasonsByTax[$key][] = $reason;
            }
        }

        $lines = self::queryNodes($xpath, '//cac:InvoiceLine | //cac:CreditNoteLine');

        foreach ($lines as $lineNode) {
            $lineId = self::getXPathValue($xpath, 'cbc:ID', null, $lineNode);
            $lineName = self::getXPathValue($xpath, 'cac:Item/cbc:Name', null, $lineNode);

            if ($lineId === null || $lineId === '' || !$lineName) {
                continue;
            }

            $quantityNode = (self::queryNodes($xpath, 'cbc:InvoicedQuantity | cbc:CreditedQuantity', $lineNode))->item(0);
            $quantity = $quantityNode ? (float) ($quantityNode->nodeValue ?? '0') : 0;
            $unitCode = ($quantityNode instanceof \DOMElement) ? ($quantityNode->getAttribute('unitCode') ?: 'C62') : 'C62';

            if ($quantity <= 0) {
                continue;
            }

            $unitPrice = (float) self::getXPathValue($xpath, 'cac:Price/cbc:PriceAmount', '0', $lineNode);
            $baseQuantity = (float) self::getXPathValue($xpath, 'cac:Price/cbc:BaseQuantity', '1', $lineNode);
            if ($baseQuantity > 0 && $baseQuantity !== 1.0) {
                $unitPrice = $unitPrice / $baseQuantity;
            }
            $vatCategory = self::getXPathValue($xpath, 'cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'S', $lineNode);
            $vatRate = (float) self::getXPathValue($xpath, 'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', '0', $lineNode);
            $description = self::getXPathValue($xpath, 'cac:Item/cbc:Description', null, $lineNode);
            $vatExemptionReason = null;
            $taxKey = ($vatCategory ?? 'S') . '_' . $vatRate;
            $matchingReasons = array_values(array_unique($exemptionReasonsByTax[$taxKey] ?? []));
            if (count($matchingReasons) === 1) {
                $vatExemptionReason = $matchingReasons[0];
            } elseif (count($matchingReasons) > 1) {
                $message = sprintf(
                    'Ligne %s : plusieurs motifs d\'exonération sont présents pour la catégorie %s à %.2f%% ; le XML Peppol ne permet pas de les rattacher individuellement aux lignes.',
                    $lineId,
                    $vatCategory ?? 'S',
                    $vatRate
                );
                if ($strict) {
                    throw new \InvalidArgumentException($message);
                }
                $anomalies[] = $message;
            }


            // Création de la ligne
            $line = null;
            try {
                $line = new InvoiceLine(
                    $lineId,
                    $lineName,
                    $quantity,
                    $unitCode,
                    $unitPrice,
                    $vatCategory ?? 'S',
                    $vatRate,
                    $description
                );
                if ($vatExemptionReason !== null) {
                    $line->setVatExemptionReason($vatExemptionReason);
                }
            } catch (\InvalidArgumentException $e) {
                if ($strict) {
                    throw $e;
                }
                // Mode lenient : unitCode non standard → injection via Reflection
                try {
                    $line = new InvoiceLine(
                        $lineId,
                        $lineName,
                        $quantity,
                        'C62',
                        $unitPrice,
                        $vatCategory ?? 'S',
                        $vatRate,
                        $description
                    );
                    if ($vatExemptionReason !== null) {
                        $line->setVatExemptionReason($vatExemptionReason);
                    }
                    $ref = new \ReflectionProperty(InvoiceLine::class, 'unitCode');
                    $ref->setAccessible(true);
                    $ref->setValue($line, $unitCode);
                    $anomalies[] = sprintf(
                        'Ligne %s : unitCode non standard « %s » chargé tel quel — %s',
                        $lineId,
                        $unitCode,
                        $e->getMessage()
                    );
                } catch (\Exception $e2) {
                    $anomalies[] = sprintf('Ligne %s ignorée : %s', $lineId, $e2->getMessage());
                }
            }


            if ($line === null) {
                continue;
            }



            // BT-132 — Référence de ligne de commande
            $orderLineRef = self::getXPathValue($xpath, 'cac:OrderLineReference/cbc:LineID', null, $lineNode);
            if ($orderLineRef !== null) {
                $line->setOrderLineReference($orderLineRef);
            }

            // BT-127 — Note de ligne
            $lineNote = self::getXPathValue($xpath, 'cbc:Note', null, $lineNode);
            if ($lineNote !== null) {
                $line->setLineNote($lineNote);
            }

            // BG-26 — Période de facturation de ligne (BT-134 + BT-135)
            $linePeriodStart = self::getXPathValue($xpath, 'cac:InvoicePeriod/cbc:StartDate', null, $lineNode);
            $linePeriodEnd = self::getXPathValue($xpath, 'cac:InvoicePeriod/cbc:EndDate', null, $lineNode);
            if ($linePeriodStart !== null || $linePeriodEnd !== null) {
                try {
                    $line->setLinePeriod($linePeriodStart, $linePeriodEnd);
                } catch (\Exception $e) {
                    if ($strict) {
                        throw $e;
                    }
                    $anomalies[] = sprintf(
                        'Ligne %s — BG-26 : période de facturation invalide ignorée — %s',
                        $lineId,
                        $e->getMessage()
                    );
                }
            }

            // BT-128 — Identifiant objet de ligne (DocumentReference, code 130)
            $lineDocRefId = self::getXPathValue($xpath, 'cac:DocumentReference/cbc:ID', null, $lineNode);
            $lineDocRefType = self::getXPathValue($xpath, 'cac:DocumentReference/cbc:DocumentTypeCode', null, $lineNode);
            if ($lineDocRefId !== null && $lineDocRefType === '130') {
                $line->setInvoicedObjectIdentifier($lineDocRefId);
            } elseif ($lineDocRefId !== null) {
                $anomalies[] = sprintf(
                    'Ligne %s — DocumentReference : code type « %s » invalide (130 attendu)',
                    $lineId,
                    $lineDocRefType ?? '?'
                );
            }


            // BT-155 — Référence article vendeur
            $sellerItemId = self::getXPathValue($xpath, 'cac:Item/cac:SellersItemIdentification/cbc:ID', null, $lineNode);
            if ($sellerItemId !== null) {
                $line->setSellerItemId($sellerItemId);
            }

            // BT-156 — Référence article acheteur
            $buyerItemId = self::getXPathValue($xpath, 'cac:Item/cac:BuyersItemIdentification/cbc:ID', null, $lineNode);
            if ($buyerItemId !== null) {
                $line->setBuyerItemId($buyerItemId);
            }

            // BT-157 — Identifiant standard article (EAN/GTIN)
            $standardItemNodes = self::queryNodes($xpath, 'cac:Item/cac:StandardItemIdentification/cbc:ID', $lineNode);
            if ($standardItemNodes->length > 0) {
                $standardItemNode = $standardItemNodes->item(0);
                $standardItemId = trim($standardItemNode->nodeValue ?? '');
                $standardSchemeId = ($standardItemNode instanceof \DOMElement) ? ($standardItemNode->getAttribute('schemeID') ?: '0160') : '0160';
                if ($standardItemId !== '') {
                    $line->setStandardItemId($standardItemId, $standardSchemeId);
                }
            }

            // BT-158 — Code de classification article
            $classificationNodes = self::queryNodes($xpath, 'cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode', $lineNode);
            if ($classificationNodes->length > 0) {
                $classificationNode = $classificationNodes->item(0);
                $classificationCode = trim($classificationNode->nodeValue ?? '');
                $listId = ($classificationNode instanceof \DOMElement) ? ($classificationNode->getAttribute('listID') ?: 'STI') : 'STI';
                if ($classificationCode !== '') {
                    $line->setItemClassificationCode($classificationCode, $listId);
                }
            }

            // BT-159 — Pays d'origine article
            $originCountry = self::getXPathValue($xpath, 'cac:Item/cac:OriginCountry/cbc:IdentificationCode', null, $lineNode);
            if ($originCountry !== null) {
                $line->setOriginCountryCode($originCountry);
            }

            // BG-28 — Remises et majorations au niveau ligne
            $lineAcs = self::queryNodes($xpath, 'cac:AllowanceCharge', $lineNode);
            foreach ($lineAcs as $lacNode) {
                $lacChargeIndicator = strtolower(
                    (self::getXPathValue($xpath, 'cbc:ChargeIndicator', 'false', $lacNode) ?? 'false')
                ) === 'true';
                $lacAmount = (float) self::getXPathValue($xpath, 'cbc:Amount', '0', $lacNode);
                $lacBase = self::getXPathValue($xpath, 'cbc:BaseAmount', null, $lacNode);
                $lacPercent = self::getXPathValue($xpath, 'cbc:MultiplierFactorNumeric', null, $lacNode);
                $lacReasonCode = self::getXPathValue($xpath, 'cbc:AllowanceChargeReasonCode', null, $lacNode);
                $lacReason = self::getXPathValue($xpath, 'cbc:AllowanceChargeReason', null, $lacNode);
                $lacVatCat = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:ID', 'S', $lacNode);
                $lacVatRate = (float) self::getXPathValue($xpath, 'cac:TaxCategory/cbc:Percent', '0', $lacNode);

                try {
                    $lac = new AllowanceCharge(
                        $lacChargeIndicator,
                        $lacAmount,
                        $lacVatCat ?? 'S',
                        $lacVatRate,
                        $lacBase !== null ? (float) $lacBase : null,
                        $lacPercent !== null ? (float) $lacPercent : null,
                        $lacReasonCode,
                        $lacReason
                    );
                    $line->addAllowanceCharge($lac);
                } catch (\InvalidArgumentException $e) {
                    if ($strict) {
                        throw $e;
                    }
                    $anomalies[] = sprintf(
                        'Ligne %s — AllowanceCharge ignoré : %s',
                        $lineId,
                        $e->getMessage()
                    );
                }
            }

            // BT-131 — Utiliser le montant de ligne déclaré dans le XML
// car il fait foi selon la spec UBL (notamment si BaseQuantity présent)
// Vérification montant déclaré vs recalculé (après chargement BG-28)
            $declaredLineAmount = (float) self::getXPathValue(
                $xpath,
                'cbc:LineExtensionAmount',
                null,
                $lineNode
            );
            if (
                $declaredLineAmount !== 0.0
                && round($declaredLineAmount, 2) !== round($line->getLineAmount(), 2)
            ) {
                if ($strict) {
                    throw new \InvalidArgumentException(sprintf(
                        'Ligne %s : montant déclaré (%.2f) différent du montant recalculé (%.2f).',
                        $lineId,
                        $declaredLineAmount,
                        $line->getLineAmount()
                    ));
                }
                $calculatedAmount = $line->getLineAmount(); // capturer AVANT correction
                try {
                    $refProp = new \ReflectionProperty(InvoiceLine::class, 'lineAmount');
                    $refProp->setAccessible(true);
                    $refProp->setValue($line, $declaredLineAmount);
                    $anomalies[] = sprintf(
                        'Ligne %s : montant recalculé (%.2f) corrigé vers le montant déclaré (%.2f)',
                        $lineId,
                        $calculatedAmount,
                        $declaredLineAmount
                    );
                } catch (\Exception $e) {
                    $anomalies[] = sprintf('Ligne %s : impossible de corriger le montant — %s', $lineId, $e->getMessage());
                }
            }

            // Détection des éléments enfants non reconnus dans la ligne
            $knownLineElements = [
                'ID',
                'Note',
                'InvoicedQuantity',
                'CreditedQuantity',
                'LineExtensionAmount',
                'AccountingCost',
                'InvoicePeriod',
                'OrderLineReference',
                'AllowanceCharge',
                'Item',
                'Price',
                'DocumentReference',
            ];
            foreach ($lineNode->childNodes as $child) {
                if ($child->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }
                if (!in_array($child->localName, $knownLineElements, true)) {
                    $anomalies[] = sprintf(
                        'Ligne %s : élément inattendu « %s » ignoré — non supporté par cette bibliothèque',
                        $lineId,
                        $child->localName
                    );
                }
            }
            $invoice->addInvoiceLine($line);
        }
    }

    // =========================================================================
    // Totaux déclarés (mode lenient uniquement)
    // =========================================================================

    /**
     * Lit et stocke les totaux déclarés dans LegalMonetaryTotal du XML source
     *
     * Ces valeurs sont ensuite comparées aux totaux recalculés depuis les lignes
     * par InvoiceBase::checkImportedTotals().
     *
     * Appelé uniquement en mode lenient, avant calculateTotals().
     * Synchronise également le prépaiement (BT-113) via setPrepaidAmount().
     *
     * @param InvoiceBase $invoice
     * @param \DOMXPath   $xpath
     */
    private static function loadDeclaredTotals(InvoiceBase $invoice, \DOMXPath $xpath): void
    {
        $lineExtension = (float) self::getXPathValue($xpath, '//cac:LegalMonetaryTotal/cbc:LineExtensionAmount', '0');
        $taxExclusive = (float) self::getXPathValue($xpath, '//cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount', '0');
        $taxInclusive = (float) self::getXPathValue($xpath, '//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount', '0');
        $prepaid = (float) self::getXPathValue($xpath, '//cac:LegalMonetaryTotal/cbc:PrepaidAmount', '0');
        $payable = (float) self::getXPathValue($xpath, '//cac:LegalMonetaryTotal/cbc:PayableAmount', '0');
        $taxAmount = (float) self::getXPathValue($xpath, '/ubl:*/cac:TaxTotal/cbc:TaxAmount', '0');
        $allowanceTotal = (float) self::getXPathValue(
            $xpath,
            '//cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount',
            '0'
        );
        $chargeTotal = (float) self::getXPathValue(
            $xpath,
            '//cac:LegalMonetaryTotal/cbc:ChargeTotalAmount',
            '0'
        );

        $invoice->setImportedTotals(
            $lineExtension,
            $taxExclusive,
            $taxInclusive,
            $prepaid,
            $payable,
            $taxAmount,
            $allowanceTotal,
            $chargeTotal
        );
        // Synchronisation du prépaiement pour le calcul correct de payableAmount
        $invoice->setPrepaidAmount($prepaid);
    }


    /**
     * Lit les ventilations TVA déclarées dans les TaxSubtotal du XML source.
     *
     * Elles sont conservées séparément des ventilations recalculées afin de
     * pouvoir les comparer, puis les restaurer en mode lenient si nécessaire.
     *
     * @param InvoiceBase $invoice
     * @param \DOMXPath $xpath
     * @param array<string> $anomalies
     */
    private static function loadDeclaredVatBreakdown(
        InvoiceBase $invoice,
        \DOMXPath $xpath,
        array &$anomalies
    ): void {
        $breakdown = [];
        $seenKeys = [];
        $taxSubtotals = self::queryNodes($xpath, '/ubl:*/cac:TaxTotal/cac:TaxSubtotal');

        foreach ($taxSubtotals as $taxSubtotal) {
            $category = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:ID', null, $taxSubtotal);
            if ($category === null) {
                $anomalies[] = 'Ventilation TVA ignorée : catégorie TVA absente dans TaxSubtotal.';
                continue;
            }

            $rate = (float) self::getXPathValue(
                $xpath,
                'cac:TaxCategory/cbc:Percent',
                '0',
                $taxSubtotal
            );
            $taxableAmountValue = self::getXPathValue(
                $xpath,
                'cbc:TaxableAmount',
                null,
                $taxSubtotal
            );
            $taxAmountValue = self::getXPathValue(
                $xpath,
                'cbc:TaxAmount',
                null,
                $taxSubtotal
            );
            if ($taxableAmountValue === null || $taxAmountValue === null) {
                $anomalies[] = sprintf(
                    'Ventilation TVA %s à %.2f%% : base taxable ou montant TVA absent dans TaxSubtotal.',
                    $category,
                    $rate
                );
            }
            $taxableAmount = (float) ($taxableAmountValue ?? 0);
            $taxAmount = (float) ($taxAmountValue ?? 0);
            $exemptionReason = self::getXPathValue(
                $xpath,
                'cac:TaxCategory/cbc:TaxExemptionReasonCode',
                null,
                $taxSubtotal
            );
            $exemptionReasonText = self::getXPathValue(
                $xpath,
                'cac:TaxCategory/cbc:TaxExemptionReason',
                null,
                $taxSubtotal
            );

            $vat = new VatBreakdown(
                $category,
                $rate,
                $taxableAmount,
                $taxAmount,
                $exemptionReason,
                $exemptionReasonText
            );
            if (isset($seenKeys[$vat->getKey()])) {
                $anomalies[] = sprintf(
                    'Ventilation TVA dupliquée pour la catégorie %s à %.2f%% (motif %s).',
                    $category,
                    $rate,
                    $exemptionReason ?? 'aucun'
                );
            }
            $seenKeys[$vat->getKey()] = true;
            $breakdown[] = $vat;
        }

        $invoice->setImportedVatBreakdown($breakdown);
    }

    /**
     * Réapplique le texte BT-120 aux ventilations recalculées depuis les lignes.
     *
     * BT-120 et BT-121 sont deux données distinctes. Le recalcul reconstruit
     * les VatBreakdown à partir des lignes (qui ne portent que le code BT-121) ;
     * le texte libre doit donc être repris depuis le TaxSubtotal correspondant.
     */
    private static function applyImportedExemptionReasonTexts(
        InvoiceBase $invoice,
        \DOMXPath $xpath
    ): void {
        $breakdowns = $invoice->getVatBreakdown();
        $taxSubtotals = self::queryNodes($xpath, '/ubl:*/cac:TaxTotal/cac:TaxSubtotal');

        foreach ($taxSubtotals as $taxSubtotal) {
            $category = self::getXPathValue($xpath, 'cac:TaxCategory/cbc:ID', null, $taxSubtotal);
            $text = self::getXPathValue(
                $xpath,
                'cac:TaxCategory/cbc:TaxExemptionReason',
                null,
                $taxSubtotal
            );

            if ($category === null || $text === null) {
                continue;
            }

            $rate = (float) self::getXPathValue(
                $xpath,
                'cac:TaxCategory/cbc:Percent',
                '0',
                $taxSubtotal
            );
            $code = self::getXPathValue(
                $xpath,
                'cac:TaxCategory/cbc:TaxExemptionReasonCode',
                null,
                $taxSubtotal
            );
            $key = $category . '_' . $rate . '_' . ($code ?? '');

            if (isset($breakdowns[$key])) {
                $breakdowns[$key]->setExemptionReasonText($text);
            }
        }
    }

    // =========================================================================
    // Helper XPath
    // =========================================================================

    /**
     * Exécute une requête XPath et transforme une expression invalide en exception.
     * @return \DOMNodeList<\DOMNode>
     */
    private static function queryNodes(\DOMXPath $xpath, string $query, ?\DOMNode $contextNode = null): \DOMNodeList
    {
        $nodes = $contextNode !== null ? $xpath->query($query, $contextNode) : $xpath->query($query);
        if ($nodes === false) {
            throw new \RuntimeException(sprintf('Expression XPath invalide : %s', $query));
        }
        // Toutes les expressions utilisées ici ciblent des éléments/attributs,
        // jamais l'axe namespace qui peut produire des DOMNameSpaceNode.
        /** @var \DOMNodeList<\DOMNode> $nodes */
        return $nodes;
    }

    /**
     * Extrait la valeur textuelle du premier nœud correspondant à une requête XPath.
     *
     * Retourne la valeur après trim, ou $default si le nœud n'existe pas
     * ou si la valeur est vide après trim.
     *
     * @param \DOMXPath $xpath Contexte XPath
     * @param string $query Expression XPath
     * @param string|null $default Valeur par défaut
     * @param \DOMNode|null $contextNode Nœud de contexte pour les requêtes relatives
     * @return string|null
     */
    private static function getXPathValue(
        \DOMXPath $xpath,
        string $query,
        ?string $default = null,
        ?\DOMNode $contextNode = null
    ): ?string {
        $nodes = self::queryNodes($xpath, $query, $contextNode);

        if ($nodes->length > 0) {
            $value = trim($nodes->item(0)->nodeValue ?? '');
            return $value !== '' ? $value : $default;
        }

        return $default;
    }
}
