# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

PHP library (>= 8.0) for generating, importing, and validating electronic invoices compliant with EN 16931, PEPPOL, and the Belgian UBL.BE standard ("facturation électronique belge/européenne"). All documentation (readme.md, docs/, code comments) is in French.

## Commands

```bash
composer install                  # required first — vendor/ is not checked in

# Tests (PHPUnit 10/11, configured in phpunit.xml)
composer test                      # all tests (Unit + Integration)
composer test:unit                  # tests/Unit only
composer test:integration           # tests/Integration only
phpunit --filter InvoiceLineTest     # run a single test class/method
phpunit --testsuite Unit --filter testSomeMethod

# Static analysis
composer phpstan                     # PHPStan level 8 over src/

# CLI validation tool (note: file is bin/validate-Invoice with a capital I;
# composer.json declares the bin as "validate-invoice" — case mismatch)
php bin/validate-Invoice <invoice.xml>
```

CI (`.github/workflows/`) runs composer validate + PHPUnit on PHP 8.1–8.3 with extensions dom, xml, zip.

## Architecture

### Class hierarchy and the namespace quirk

```
Peppol\Core\InvoiceBase          (abstract, src/Core)  — fields, Business Rules validation, XmlExporter hooks
  └─ Peppol\Standards\EN16931Invoice  (src/Standards)  — EN 16931 rules, setSellerFromData/setBuyerFromData helpers
      └─ Peppol\Standards\UblBeInvoice    (src/Standards)  — Belgian rules (VAT modulo 97, BT-10/BT-13, UBL-BE-01 ≥2 attachments)

PeppolInvoice                    (src/PeppolInvoice.php, GLOBAL namespace)  — user-facing façade
```

**Important quirk:** `PeppolInvoice` and `PeppolCreditNote` (src/) declare no `namespace` — they live in the global namespace and are loaded via composer's `"files"` autoload entries, not PSR-4. Always reference them as `\PeppolInvoice` / `\PeppolCreditNote` inside namespaced code. `PeppolInvoice` extends `EN16931Invoice` directly (not `UblBeInvoice`), despite the readme implying a deeper chain.

### Typical usage

```php
$invoice = new \PeppolInvoice();
$invoice->setSellerFromData(...); $invoice->setBuyerFromData(...);
$invoice->addLine($line); $invoice->setTotal(...);
if (!$invoice->isValid()) { print_r($invoice->getValidationErrors()); }
$invoice->saveXml('invoice.xml');
// Import:
$invoice = \PeppolInvoice::fromXml($xml, strict: true);   // throws on anomalies
// Lenient mode collects anomalies instead of failing:
try { $inv = \PeppolInvoice::fromXml($xml, false); }
catch (\Peppol\Exceptions\ImportWarningException $e) {
    $inv = $e->getInvoice();      // partially-validated invoice
    $warnings = $e->getWarnings();
}
```

### Layering (src/)

- **Core/** — `InvoiceBase` (1600 lines: all invoice fields + validation), `InvoiceConstants` (UBL code tables: invoice types 380/381/386/384, VAT categories S/Z/E/AE/K/G, units C62/HUR/DAY/MON/KGM/LTR, payment means 30/48/49/58), `InvoiceValidatorTrait` (Business Rules BR-01…BR-CO-26, UBL-BE-01/10/14/15)
- **Standards/** — `EN16931Invoice`, `UblBeInvoice` (Belgian CustomizationID `urn:cen.eu:en16931:2017#conformant#urn:UBL.BE:1.0.0.20180214`; VAT exemption reason BT-121 required for categories E/AE/K/G/O)
- **Models/** — value objects: `InvoiceLine`, `Party`, `Address`, `ElectronicAddress`, `PaymentInfo`, `VatBreakdown`, `AllowanceCharge`, `AttachedDocument`, `ApplicationResponse`
- **Formats/** — `XmlExporter` / `XmlImporter` (UBL serialization/parsing), `InvoiceHtmlRenderer`, ApplicationResponse exporters/importers

### Validation pipeline

1. **PHP Business Rules** — run by `isValid()`/`getValidationErrors()` on the invoice object; no external deps.

### Belgian specifics

- VAT number: BE + 10 digits, validated by modulo 97; same modulo applies to structured payment references `+++123/4567/89012+++`
- E-address schemes: `0106` (KBO/BCE), `9925` (VAT)
- Intracommunity supply: VAT category `K` + line-level `vatExemptionReason: 'VATEX-EU-IC'`
- UBL.BE requires ≥2 attached documents (UBL-BE-01)

### Test layout

`tests/Unit/`, `tests/Integration/` (registered in phpunit.xml), plus `tests/fixtures/valid-ublbe-invoice.xml`. `tests/InvoiceTestHelpers.php` provides shared fixture builders.