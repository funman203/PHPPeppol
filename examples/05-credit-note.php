<?php

/**
 * Exemple 5 : création d'une note de crédit (avoir)
 *
 * Une note de crédit reprend largement les mêmes données qu'une facture.
 * Cet exemple met en évidence les différences propres à l'avoir :
 * - utilisation de PeppolCreditNote ;
 * - code type 381 par défaut ;
 * - référence à la facture d'origine (BG-3) ;
 * - export UBL CreditNote / CreditNoteLine / CreditedQuantity.
 *
 * Les montants des lignes sont fournis positivement dans le modèle.
 * Il ne faut pas inverser les signes ou passer un prix unitaire négatif :
 * le document UBL CreditNote exprime le crédit au moyen de sa nature
 * documentaire, pas en imposant des prix unitaires négatifs.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Peppol\Models\AttachedDocument;
use Peppol\Models\PaymentInfo;

echo "=== CRÉATION D'UNE NOTE DE CRÉDIT ===\\n\\n";

// ========== CRÉATION DE L'AVOIR ==========

// À la différence de PeppolInvoice (380 par défaut), PeppolCreditNote
// utilise automatiquement le type 381 (Credit note).
$creditNote = new PeppolCreditNote(
    creditNoteNumber: 'AV-2026-001',
    issueDate: '2026-12-15'
);

// ========== RÉFÉRENCE À LA FACTURE D'ORIGINE ==========

// Différence importante : un avoir doit identifier la facture concernée.
// La date d'origine est facultative, mais utile lorsqu'elle est connue.
$creditNote->setPrecedingInvoiceReference(
    invoiceNumber: 'FAC-2026-042',
    issueDate: '2026-11-30'
);

// ========== VENDEUR ET ACHETEUR ==========

// Les parties se définissent exactement comme pour une facture.
$creditNote->setSellerFromData(
    name: 'ACME SPRL',
    vatId: 'BE0477472701',
    streetName: 'Rue de la Loi 123',
    postalZone: '1000',
    cityName: 'Bruxelles',
    countryCode: 'BE',
    companyId: '0477.472.701',
    email: 'facturation@acme.be',
    electronicAddressScheme: '0208',
    electronicAddress: '0477472701'
);

$creditNote->setBuyerFromData(
    name: 'Client SA',
    streetName: 'Avenue Louise 456',
    postalZone: '1050',
    cityName: 'Bruxelles',
    countryCode: 'BE',
    vatId: 'BE0987654321',
    electronicAddressScheme: '9925',
    electronicAddress: 'BE0987654321'
);

// Les références acheteur et les autres données communes restent
// disponibles de la même manière que sur PeppolInvoice.
$creditNote->setBuyerReference('REF-CLIENT-2026-001');

// ========== LIGNES DE L'AVOIR ==========

// Exemple : remboursement de deux unités d'un produit retourné.
// Attention : quantité et prix unitaire restent positifs dans l'API.
// Le modèle de ligne partagé avec les factures refuse les prix négatifs.
$creditNote->addLine(
    id: '1',
    name: 'Remboursement produit',
    quantity: 2.0,
    unitCode: 'C62',
    unitPrice: 50.00,
    vatCategory: 'S',
    vatRate: 21.0,
    description: 'Retour de deux unités - facture FAC-2026-042'
);

// Une deuxième ligne peut utiliser une autre catégorie/taux de TVA,
// exactement comme dans une facture.
$creditNote->addLine(
    id: '2',
    name: 'Remboursement frais de livraison',
    quantity: 1.0,
    unitCode: 'C62',
    unitPrice: 10.00,
    vatCategory: 'S',
    vatRate: 21.0
);

// ========== INFORMATIONS DE REMBOURSEMENT (FACULTATIF) ==========

// Les blocs PaymentMeans sont communs aux deux types de documents.
// À adapter selon le moyen de remboursement réellement utilisé.
$creditNote->setPaymentInfo(new PaymentInfo(
    paymentMeansCode: '30',
    iban: 'BE68539007547034',
    bic: 'GKCCBEBB',
    paymentReference: 'AV-2026-001'
));

// ========== DOCUMENTS JOINTS ==========

// Comme pour une facture, des documents justificatifs peuvent être joints.
// Ces contenus sont fictifs : les remplacer par les vrais fichiers en production.
$creditNote->attachDocument(new AttachedDocument(
    'bon-retour.pdf',
    'Contenu fictif du bon de retour',
    'application/pdf',
    'Bon de retour'
));

$creditNote->attachDocument(new AttachedDocument(
    'note-interne.pdf',
    'Contenu fictif de la note interne',
    'application/pdf',
    'Justificatif du remboursement'
));

// ========== CALCUL ET VALIDATION ==========

$creditNote->calculateTotals();

$errors = $creditNote->getValidationErrors();

if (!empty($errors)) {
    echo "❌ Note de crédit invalide :\\n";
    foreach ($errors as $error) {
        echo " - {$error}\\n";
    }
    exit(1);
}

echo "✅ Note de crédit valide\\n\\n";
$creditNote->display();

// ========== EXPORT XML UBL ==========

$outputDirectory = __DIR__ . '/output';
if (!is_dir($outputDirectory)) {
    mkdir($outputDirectory, 0755, true);
}

$xmlPath = $outputDirectory . '/avoir_AV-2026-001.xml';
if (!$creditNote->saveXml($xmlPath)) {
    throw new RuntimeException("Impossible d'enregistrer le XML : {$xmlPath}");
}

echo "\\nXML UBL exporté : {$xmlPath}\\n";

// ========== DIFFÉRENCES DANS LE XML ==========

// Le contenu métier (vendeur, acheteur, lignes, TVA, totaux...) est largement
// commun. PeppolCreditNote sélectionne toutefois les éléments UBL spécifiques
// à un avoir. On retrouvera notamment :
//   <CreditNote>                    au lieu de <Invoice>
//   <cbc:CreditNoteTypeCode>381</cbc:CreditNoteTypeCode>
//                                    au lieu de InvoiceTypeCode 380
//   <cac:CreditNoteLine>             au lieu de InvoiceLine
//   <cbc:CreditedQuantity>           au lieu de InvoicedQuantity

echo "\\nType de document : " . $creditNote->getInvoiceTypeCode() . " (381 = avoir)\\n";
echo "Référence de la facture d'origine : "
    . $creditNote->getPrecedingInvoiceNumber() . "\\n";
echo sprintf(
    "Montant TTC crédité : %.2f %s\\n",
    $creditNote->getTaxInclusiveAmount(),
    $creditNote->getDocumentCurrencyCode()
);

// ========== IMPORT DE L'AVOIR ==========

// L'import utilise la racine UBL pour détecter le type de document.
// PeppolCreditNote::fromXml() force également explicitement la classe cible.
$importedCreditNote = PeppolCreditNote::fromXml($xmlPath);

echo "\\nAvoir réimporté : " . $importedCreditNote->getInvoiceNumber() . "\\n";
echo "Facture d'origine : " . $importedCreditNote->getPrecedingInvoiceNumber() . "\\n";
