# Matrice de couverture UBL / Peppol — PHPPeppol

> **Document de travail prioritaire** — première cartographie pratique du modèle PHP, de l'import XML et de l'export XML.
>
> **Référentiel de départ :** Invoice et CreditNote UBL 2.1 / Peppol BIS Billing 3.0.22-hotfix, état du dépôt inspecté le 2027-01-01. Les PR #7 à #18 sont intégrées à `main`. Les éléments communs sont cartographiés ensemble ; les différences et limites propres aux notes de crédit sont signalées en section 6.  
> **Document complémentaire :** [notes approfondies, anomalies, règles BR et sujets techniques](peppol-coverage-audit.md).

## Objectif et périmètre

Cette matrice sert d'abord à répondre à une question concrète : lorsqu'un champ apparaît dans une facture ou une note de crédit UBL reçue ou à émettre, peut-on le représenter dans le modèle PHPPeppol, le lire à l'import et le réémettre à l'export ?

Le périmètre est volontairement pragmatique :
- les champs courants des factures et notes de crédit, ainsi que ceux susceptibles de provoquer des pertes ou des surprises lors de l'import de documents tiers ;
- les cardinalités lorsqu'elles ont un effet concret sur la conservation des données ;
- les extensions utiles aux échanges belges et les possibilités UBL/Peppol qui méritent d'être connues.

Cette matrice **n'est pas une promesse de couvrir chaque élément facultatif ou spécialisé du tree UBL**. Un champ absent peut être hors de notre usage et ne constitue pas, à lui seul, un défaut à corriger. Les colonnes décrivent l'état constaté ; elles ne constituent pas une liste de travaux approuvés.

Les statuts qualifient la prise en charge fonctionnelle, pas la conformité normative complète :
- **Présent** : modèle, import et export disponibles pour l'usage courant observé.
- **Partiel** : seule une partie du champ, de ses attributs, de ses occurrences ou de ses conditions est conservée.
- **Absent** : aucune prise en charge repérée.
- **À confirmer** : le comportement ou sa couverture de tests mérite une vérification complémentaire.

Les mentions « testé » ne sont indiquées que lorsqu'un test ciblé a été repéré. La présence d'un test de round-trip général ne prouve pas tous les cas de cardinalité et de valeurs.

## 1. En-tête et références du document

| BT/BG | Élément UBL | Modèle PHP | Import XML | Export XML | État / observation |
|---|---|---|---|---|---|
| BT-24 | cbc:CustomizationID | Valeur de configuration de XmlExporter, pas de propriété InvoiceBase | Reconnu mais non conservé dans l'objet | Émis depuis la configuration | **Partiel** — pas de round-trip de la valeur |
| BT-23 | cbc:ProfileID | Valeur de configuration de XmlExporter, pas de propriété InvoiceBase | Reconnu mais non conservé dans l'objet | Émis depuis la configuration | **Partiel** — pas de round-trip de la valeur |
| BT-1 | cbc:ID | InvoiceBase.invoiceNumber | Lu à la création | Émis | **Présent** — test de présence et round-trip racine repérés |
| BT-2 | cbc:IssueDate | InvoiceBase.issueDate | Lu à la création | Émis | **Présent** — validation de date et round-trip racine repérés |
| BT-3 | cbc:InvoiceTypeCode / CreditNoteTypeCode | InvoiceBase.invoiceTypeCode | InvoiceTypeCode lu pour Invoice ; le chemin CreditNote reste à corriger (voir section 6) | Élément adapté par l'exporteur CreditNote spécialisé | **Partiel** — listes de codes et import CreditNote à vérifier séparément |
| BT-5 | cbc:DocumentCurrencyCode | InvoiceBase.documentCurrencyCode | Lu à la création | Émis | **Présent** — couverture des devises à examiner séparément |
| BT-6 | cbc:TaxCurrencyCode | Pas de propriété dédiée | Non lu | Non émis | **Absent** — lié au second TaxTotal / BT-111 |
| BT-7 | cbc:TaxPointDate | Pas de propriété dédiée | Non lu ; relevé comme élément racine inattendu en lenient | Non émis | **Absent** |
| BT-8 | cac:InvoicePeriod/cbc:DescriptionCode | Pas de propriété dédiée | Non lu | Non émis | **Absent** — les dates de période sont prises en charge |
| BT-9 | cbc:DueDate | InvoiceBase.dueDate | Lu | Émis | **Présent** |
| BT-10 | cbc:BuyerReference | InvoiceBase.buyerReference | Lu | Émis | **Présent** — round-trip de références repéré |
| BT-11 | cac:ProjectReference/cbc:ID | InvoiceBase.projectReference | Lu | Émis | **Présent** |
| BT-12 | cac:ContractDocumentReference/cbc:ID | InvoiceBase.contractReference | Lu | Émis | **Présent** |
| BT-13 / BT-14 | cac:OrderReference | InvoiceBase.purchaseOrderReference / salesOrderReference | Lu | Émis | **Présent** — vérifier la sentinelle NA dans le cas particulier sans numéro de commande |
| BG-3 | cac:BillingReference | precedingInvoiceNumber / precedingInvoiceDate, une seule référence | Premier InvoiceDocumentReference traité comme un groupe : ID et date proviennent du même nœud | Une occurrence émise | **Partiel** — association ID/date corrigée (PR #13), mais références supplémentaires non représentables |
| BT-15 / BT-16 | ReceiptDocumentReference / DespatchDocumentReference | receivingAdviceReference / despatchAdviceReference | Lus | Émis | **Présent** pour les occurrences uniques prévues |
| BT-17 | cac:OriginatorDocumentReference/cbc:ID | Pas de propriété dédiée | Non lu | Non émis | **Absent** |
| BT-19 | cbc:AccountingCost | InvoiceBase.buyerAccountingReference | Lu | Émis | **Présent** |
| BT-20 | cac:PaymentTerms/cbc:Note | InvoiceBase.paymentTerms | Lu indépendamment de PaymentMeans et de la présence d'un IBAN | Émis indépendamment | **Présent** — corrigé et couvert par un test de régression dans la PR #7 |
| BT-22 | cbc:Note | InvoiceBase.invoiceNote | Lu | Émis | **Présent** |
| BG-14 | cac:InvoicePeriod | invoicePeriodStartDate / invoicePeriodEndDate | Dates lues | Dates émises | **Partiel** — DescriptionCode / BT-8 non pris en charge |

## 2. Vendeur, acheteur et adresses

| BT/BG | Élément UBL | Modèle PHP | Import XML | Export XML | État / observation |
|---|---|---|---|---|---|
| BT-27 / BT-44 | PartyLegalEntity/RegistrationName | Party.name | Nom légal lu | Nom émis | **Partiel** — distinction avec le nom commercial non conservée |
| BT-28 / BT-45 | PartyName/Name | Pas de propriété distincte | Non lu comme champ séparé | Alimenté avec Party.name | **Partiel** — trading name confondu avec RegistrationName |
| BT-29 / BT-46 | PartyIdentification/ID | Pas de collection dédiée ; `companyId` est scalaire et utilisé comme substitut partiel | **Non lu** : l'import ne consulte pas `cac:PartyIdentification` | Seller : au plus un `PartyIdentification` fabriqué depuis `companyId` ; Buyer : aucun `PartyIdentification` dédié | **Partiel** — les IDs source de ce groupe sont perdus ; répétitions et `schemeID` non préservés |
| BT-30 / BT-47 | PartyLegalEntity/CompanyID | `Party.companyId` | Premier `PartyLegalEntity/CompanyID` lu sans attribut `schemeID` | Émis si présent, sans `schemeID` | **Partiel** — un seul identifiant ; scheme source perdu ; seller exporte aussi la même valeur dans PartyIdentification |
| BT-31 / BT-32 / BT-48 | PartyTaxScheme/CompanyID + TaxScheme/ID | `Party.vatId`, un seul identifiant ; pas de modèle du régime fiscal | Premier `CompanyID` lu sans vérifier/conserver `TaxScheme/ID` ; l'absence de TVA n'empêche plus de construire le vendeur (PR #15) | Seller émet un `PartyTaxScheme` même si VAT nul (CompanyID vide) ; Buyer l'émet seulement si VAT présente ; `TaxScheme/ID` fixé à `VAT` | **Partiel** — occurrences multiples, schemes et identifiants fiscaux autres que TVA perdus ; asymétrie seller/buyer |
| BT-33 | PartyLegalEntity/CompanyLegalForm | `Party.companyLegalForm` | Lu | Émis si présent | **Présent** pour le texte de forme juridique |
| BT-34 / BT-49 | EndpointID | Party.electronicAddress / ElectronicAddress | Lu ; schemeID absent remplacé par 9925 dans le chemin examiné | Émis avec schemeID si l'objet est présent | **Présent avec réserve** — le défaut 9925 peut masquer un attribut source manquant |
| BT-35 / BT-50 | PostalAddress/StreetName | Address.streetName nullable | Lu ; composant absent conservé comme null | Émis uniquement s'il est renseigné | **Présent** — adresse partielle conservée depuis la PR #15 |
| BT-36 / BT-51 | PostalAddress/AdditionalStreetName | Address.additionalStreetName | Non lu dans le chemin examiné | Émis si présent | **Partiel** |
| BT-37 / BT-52 | PostalAddress/CityName | Address.cityName nullable | Lu ; composant absent conservé comme null | Émis uniquement s'il est renseigné | **Présent** — adresse partielle conservée depuis la PR #15 |
| BT-38 / BT-53 | PostalAddress/PostalZone | Address.postalZone nullable | Lu ; composant absent conservé comme null | Émis uniquement s'il est renseigné | **Présent** — adresse partielle conservée depuis la PR #15 |
| BT-39 / BT-54 | PostalAddress/CountrySubentity | Pas de propriété dédiée | Non lu | Non émis | **Absent** |
| BT-40 / BT-55 | PostalAddress/Country/IdentificationCode | Address.countryCode | Lu | Émis | **Présent** — validation actuelle limitée à deux lettres |
| — | PostalAddress/AddressLine/Line | Pas de propriété dédiée | Non lu | Non émis | **Absent** |
| BT-41 à BT-43 / BT-56 à BT-58 | Party/Contact | Party.email et Party.telephone ; pas de contactName structuré | Seul ElectronicMail est lu | Seul ElectronicMail est émis | **Partiel** — nom et téléphone du contact perdus ; la propriété telephone existe mais n'est pas sérialisée |
| BG-10 | cac:PayeeParty | Pas de modèle dédié | Non lu | Non émis | **Absent** |
| BG-11 | cac:TaxRepresentativeParty | Pas de modèle dédié | Non lu | Non émis | **Absent** |

## 3. Livraison, paiement et documents justificatifs

| BT/BG | Élément UBL | Modèle PHP | Import XML | Export XML | État / observation |
|---|---|---|---|---|---|
| BG-13 | cac:Delivery | InvoiceBase.deliveryDate uniquement | ActualDeliveryDate lu | ActualDeliveryDate émis | **Partiel** — DeliveryLocation, adresse de livraison et DeliveryParty non représentés |
| BG-16 | cac:PaymentMeans | paymentInfos[] / PaymentInfo | Chaque bloc est lu indépendamment ; code, référence, IBAN et BIC restent groupés | Tous les blocs représentés sont émis ; compte financier facultatif | **Présent pour les occurrences et champs représentés** — regroupement, moyens sans IBAN et collection corrigés (PR #14) ; cartes et mandats restent hors modèle |
| BT-81 | PaymentMeansCode | PaymentInfo.paymentMeansCode | Lu si le bloc de paiement est traité | Émis | **Présent** pour les moyens pris en charge par PaymentInfo ; liste locale à examiner séparément |
| BT-83 | PaymentID | PaymentInfo.paymentReference | Lu | Émis | **Présent** |
| BG-17 | PayeeFinancialAccount | PaymentInfo.iban / bic | IBAN et BIC lus | IBAN et BIC émis | **Partiel** — nom du compte et autres métadonnées non représentés |
| BG-18 | CardAccount | Pas de modèle dédié | Non lu | Non émis | **Absent** |
| BG-19 | PaymentMandate | Pas de modèle dédié | Non lu | Non émis | **Absent** |
| BT-20 | PaymentTerms/Note | InvoiceBase.paymentTerms | Lu indépendamment de PaymentMeans et de la présence d'un IBAN | Émis indépendamment | **Présent** — corrigé dans la PR #7 |
| BG-24 | cac:AdditionalDocumentReference | attachedDocuments[] / AttachedDocument + externalDocumentReferences[] / ExternalDocumentReference | Les occurrences sont parcourues ; les pièces jointes binaires et les références avec ExternalReference/URI sont chargées séparément | Les pièces jointes binaires et références externes sont réémises | **Présent pour les deux formes principales** — les références externes conservent ID, URI, DocumentTypeCode et DocumentDescription ; pas de téléchargement du document |
| BG-24 / pièce jointe | cac:Attachment/cbc:EmbeddedDocumentBinaryObject | AttachedDocument.content / filename / mimeType | Binaire, nom et type MIME lus | Binaire Base64, nom et type MIME émis | **Présent** pour les pièces jointes embarquées |
| — | ExternalReference/URI | ExternalDocumentReference.id / uri / description / documentType | URI conservée sans téléchargement, avec ID et métadonnées disponibles | Réémise dans Attachment/ExternalReference | **Présent** — prise en charge ajoutée dans la PR #10 |

## 4. Remises, TVA et totaux

| BT/BG | Élément UBL | Modèle PHP | Import XML | Export XML | État / observation |
|---|---|---|---|---|---|
| BG-20 / BG-21 | cac:AllowanceCharge au niveau document | allowanceCharges[] / AllowanceCharge | Occurrences parcourues | Occurrences émises | **Présent** pour la structure principale ; motifs, codes et détails de précision à examiner |
| BG-27 / BG-28 | cac:AllowanceCharge au niveau ligne | InvoiceLine.lineAllowanceCharges[] | Occurrences parcourues | Occurrences émises | **Partiel** — validation récursive des remises/majorations de ligne non assurée |
| BG-29 | cac:Price/cac:AllowanceCharge | Pas de propriété dédiée distincte | Non lu | Non émis | **Absent** — remise sur le prix unitaire, distincte des remises de ligne |
| BT-110 | Premier cac:TaxTotal/cbc:TaxAmount | totalVatAmount | Premier TaxAmount lu | Un TaxAmount global émis | **Présent** pour le scénario standard à une devise |
| BT-111 | Second cac:TaxTotal/cbc:TaxAmount | Pas de propriété dédiée | Non lu | Non émis | **Absent** — nécessite BT-6 et un second TaxTotal sans TaxSubtotal |
| BG-23 | cac:TaxSubtotal[] | vatBreakdown[] / VatBreakdown | Sous-totaux du premier TaxTotal parcourus | Sous-totaux émis dans un seul TaxTotal | **Présent** pour le cas standard ; attributs, catégories et règles contextuelles à examiner |
| BT-116 / BT-117 | TaxableAmount / TaxAmount dans TaxSubtotal | VatBreakdown.baseAmount / taxAmount | Lus puis arrondis à deux décimales par le constructeur VatBreakdown | Émis à deux décimales | **Présent pour le format Amount**, mais la précision excédentaire du XML source est perdue à l'import ; pas de devise distincte conservée |
| BT-118 | TaxCategory/ID | VatBreakdown.category | Lu | Émis | **Présent** pour les catégories locales ; liste et contexte à examiner |
| BT-119 | TaxCategory/Percent | VatBreakdown.vatRate | Lu ; absence convertie en 0 | Toujours émis | **Partiel** — distinction absent/0 perdue ; précision limitée à deux décimales à l'export |
| BT-120 | TaxExemptionReason (texte) | VatBreakdown.exemptionReasonText | Lu puis réappliqué après recalcul des ventilations, en strict et lenient | Texte source exact prioritaire ; repli sur le libellé VATEX si absent | **Présent** — texte libre conservé indépendamment du code BT-121 ; BT-120 seul accepté pour les catégories concernées (PR #8) |
| BT-121 | TaxExemptionReasonCode | VatBreakdown.exemptionReason (code) | Lu | Émis si présent | **Présent** — validation du code non uniforme selon le chemin de construction/import |
| BT-106 | LegalMonetaryTotal/LineExtensionAmount | Total lignes calculé / importedTotals | Lu en mode lenient | Calculé puis émis | **Présent avec réserve** — précision source à examiner |
| BT-107 | LegalMonetaryTotal/AllowanceTotalAmount | InvoiceBase.importedTotals.allowanceTotal | Lu en mode lenient ; comparé séparément à la somme recalculée des remises | Dérivé des remises document | **Présent en import lenient** — écart signalé sous la clé allowanceTotal et valeur déclarée restaurée si incohérence (PR #9) |
| BT-108 | LegalMonetaryTotal/ChargeTotalAmount | InvoiceBase.importedTotals.chargeTotal | Lu en mode lenient ; comparé séparément à la somme recalculée des majorations | Dérivé des majorations document | **Présent en import lenient** — écart signalé sous la clé chargeTotal et valeur déclarée restaurée si incohérence (PR #9) |
| BT-109 | LegalMonetaryTotal/TaxExclusiveAmount | Total HT | Lu en mode lenient | Calculé puis émis | **Présent** — validation arithmétique et conservation source à distinguer |
| BT-112 | LegalMonetaryTotal/TaxInclusiveAmount | Total TVAC | Lu en mode lenient | Calculé puis émis | **Présent** — validation arithmétique et conservation source à distinguer |
| BT-113 | LegalMonetaryTotal/PrepaidAmount | prepaidAmount | Lu et stocké | Émis si positif | **Présent** |
| BT-114 | LegalMonetaryTotal/PayableRoundingAmount | Pas de propriété dédiée | Non lu | Non émis | **Absent** |
| BT-115 | LegalMonetaryTotal/PayableAmount | payableAmount | Lu en mode lenient | Calculé puis émis | **Présent** — la formule complète doit tenir compte de BT-114 si ce champ est ajouté |

## 5. Lignes, articles et prix

| BT/BG | Élément UBL | Modèle PHP | Import XML | Export XML | État / observation |
|---|---|---|---|---|---|
| BG-25 | cac:InvoiceLine[] | invoiceLines[] / InvoiceLine | Toutes les lignes parcourues | Toutes les lignes émises | **Présent** — collection et tests d'intégration existants |
| BT-126 | InvoiceLine/ID | InvoiceLine.id | Lu | Émis | **Présent** |
| BT-127 | InvoiceLine/Note | InvoiceLine.lineNote | Lu | Émis | **Présent** |
| BT-129 / BT-130 | InvoicedQuantity + @unitCode | InvoiceLine.quantity / unitCode | Lus | Émis | **Présent** — code unité et précision à examiner séparément |
| BT-131 | LineExtensionAmount | InvoiceLine.lineAmount | Lu ; le mode lenient peut préserver le montant déclaré en cas d'écart | Émis | **Présent** — attention aux arrondis et à la comparaison avec le calcul |
| BT-132 | OrderLineReference/LineID | InvoiceLine.orderLineReference | Lu | Émis | **Présent** — round-trip de référence de ligne repéré |
| BT-133 | AccountingCost | Pas de propriété dédiée | Non lu | Non émis | **Absent** |
| BG-26 | InvoiceLine/InvoicePeriod | linePeriodStartDate / linePeriodEndDate | Dates lues | Dates émises | **Présent** pour les dates |
| BT-128 | DocumentReference | InvoiceLine.invoicedObjectIdentifier | Premier ID lu ; type 130 utilisé pour l'objet facturé | Émis avec type 130 fixé | **Partiel** — métadonnées et scheme non préservés |
| BG-31 | Item/Name et Description | InvoiceLine.name / description | Lus | Émis | **Présent** |
| BT-155 / BT-156 | BuyersItemIdentification / SellersItemIdentification | InvoiceLine.buyerItemId / sellerItemId | Lus | Émis | **Présent** |
| BT-157 | StandardItemIdentification/ID + @schemeID | InvoiceLine.standardItemId / standardItemSchemeId | Premier ID lu | Un ID émis | **Partiel** — cardinalité et scheme à vérifier |
| BT-158 | CommodityClassification[] | Un `itemClassificationCode` / `itemClassificationListId` | Première occurrence lue ; seul `listID` conservé (défaut `STI`) | Une occurrence émise ; seul `listID` écrit | **Partiel** — cardinalité et autres attributs de code, dont `listVersionID`, non conservés |
| BT-159 | OriginCountry/IdentificationCode | InvoiceLine.originCountryCode | Lu | Émis | **Présent** — validation de la liste des pays à examiner |
| — | AdditionalItemProperty[] | Pas de propriété dédiée (nom, valeur, unité et attributs de propriété) | Non lu | Non émis | **Absent** — les propriétés complémentaires d'article sont perdues à l'import |
| BT-146 | Price/PriceAmount | InvoiceLine.unitPrice | Lu | Émis sans limitation artificielle à deux décimales | **Présent** pour un prix simple — formatage décimal corrigé dans la PR #7 ; la représentation interne reste un float |
| — | Price/BaseQuantity | Pas de propriété dédiée conservant la valeur source | Lu puis intégré au calcul du prix unitaire | Non émis | **Partiel** — la valeur BaseQuantity d'origine est perdue |
| — | Price/AllowanceCharge | Pas de propriété dédiée | Non lu | Non émis | **Absent** — remise sur prix unitaire |

## 6. Notes de crédit (CreditNote) — couverture spécifique

Le modèle métier est largement partagé : PeppolCreditNote hérite de EN16931Invoice, lui-même fondé sur InvoiceBase. Les parties, adresses, paiements, TVA, totaux et la plupart des données de ligne réutilisent donc les mêmes propriétés et traitements. Cela ne signifie pas que l'import et l'export XML sont automatiquement équivalents.

### Différences UBL prises en compte à l'export

CreditNoteXmlExporter spécialise XmlExporter pour écrire la racine CreditNote et son namespace propre, CreditNoteTypeCode, CreditNoteLine et CreditedQuantity à la place des éléments correspondants d'Invoice. PeppolCreditNote utilise le code de type 381 par défaut.

Les règles de signe et les cas de correction doivent néanmoins être vérifiés au niveau du profil et des documents réels ; ne pas déduire qu'un avoir est simplement une facture dont tous les montants sont négatifs.

### Écart important repéré dans l'import

L'import est délégué à XmlImporter::fromUbl(), mais les XPath observés sont encore spécifiques à Invoice pour plusieurs éléments :
- le type de document est lu depuis cbc:InvoiceTypeCode, avec le défaut 380 ;
- les lignes sont recherchées sous cac:InvoiceLine ;
- la quantité est lue depuis cbc:InvoicedQuantity.

Or un CreditNote utilise respectivement cbc:CreditNoteTypeCode, cac:CreditNoteLine et cbc:CreditedQuantity. À la lecture du code, cela expose un risque majeur : l'import d'un avoir peut perdre ses lignes et retomber sur le type 380. Ce constat doit être confirmé par un test d'import dédié et traité dans une PR fonctionnelle distincte ; la PR documentaire ne corrige pas ce comportement.

### Couverture à vérifier spécifiquement pour CreditNote

- import strict et lenient d'un XML CreditNote réel ou d'une fixture représentative ;
- conservation du type de document 381 et des autres codes de type autorisés pour CreditNote ;
- import/export de toutes les lignes, de leur quantité créditée, prix, TVA et remises ;
- références à la facture d'origine (BillingReference) et éventuelles références multiples ;
- comportement des montants et des signes, notamment en présence de lignes négatives ;
- validation des contraintes spécifiques au profil Peppol BIS CreditNote et, lorsqu'elles s'appliquent, UBL.BE.

Tant que ces tests ne sont pas présents, la couverture CreditNote doit être considérée comme partiellement vérifiée, même si l'export dispose d'un exportateur spécialisé et que le modèle est partagé.

## 7. Points d'attention issus de l'import de documents tiers

| Cas rencontré ou possible | Comportement observé | Conséquence pratique |
|---|---|---|
| PartyIdentification / PartyTaxScheme multiples ou avec scheme | L'import lit un CompanyID du premier PartyTaxScheme et un CompanyID de PartyLegalEntity ; il ne lit aucun PartyIdentification ni les schemes de ces identifiants. | Identifiants complémentaires et attributs de schéma perdus sans anomalie ; ne pas confondre BT-29/46, BT-30/47 et BT-31/48. |
| Vendeur sans numéro de TVA | Le vendeur n'est plus abandonné uniquement parce que BT-31 est absent ; le nom reste nécessaire au modèle. | Les autres données du vendeur peuvent être conservées sans TVA ; les identifiants alternatifs ne sont toutefois pas tous modélisés. (PR #15) |
| Acheteur avec adresse postale incomplète | Rue, ville et code postal peuvent être absents (null) ; le code pays reste obligatoire. | L'acheteur et ses autres données peuvent être conservés malgré une adresse partielle. (PR #15) |


Cette liste sert à attirer l'attention sur des cas qui peuvent être rencontrés dans des XML provenant d'autres logiciels. Elle ne signifie pas que chaque cas doit être pris en charge immédiatement.

| Cas rencontré ou possible | Comportement observé | Conséquence pratique |
|---|---|---|
| PaymentTerms sans IBAN exploitable | BT-20 est chargé avant la recherche d'un IBAN et stocké indépendamment dans InvoiceBase.paymentTerms | Pas de perte de BT-20 ; les données PaymentMeans sans IBAN restent non représentées par le modèle actuel |
| Plusieurs BillingReference | Chaque référence est désormais lue comme un groupe ID/date cohérent ; une seule référence reste représentable | Plus de mélange ID/date entre groupes ; les références supplémentaires restent non représentables (PR #13) |
| Plusieurs PaymentMeans ou moyen sans IBAN | Collection de PaymentInfo ; chaque bloc est importé séparément et un IBAN n'est pas requis pour créer le moyen | Les groupes représentés sont conservés sans mélange de champs ; les structures de carte et mandat restent non modélisées (PR #14) |
| AdditionalDocumentReference avec ExternalReference/URI | URI, ID, DocumentTypeCode et DocumentDescription sont conservés dans ExternalDocumentReference ; aucun téléchargement n'est effectué | Référence externe disponible au round-trip et dans le rendu HTML (PR #10) |
| BT-120 texte d'exonération | Le texte source est conservé séparément de BT-121 et réémis tel quel lorsqu'il existe (PR #8) | Pas de perte du libellé source ; BT-120 seul est représentable |
| Price/BaseQuantity | La quantité de base est absorbée dans le prix unitaire | Valeurs et structure source non restituées à l'identique |
| Price/AllowanceCharge | La remise propre au prix unitaire n'est pas prise en charge | Montant net du prix potentiellement différent ou structure non préservée |


| AdditionalItemProperty présent | Aucun modèle ni traitement d'import/export correspondant | Nom, valeur, unité et métadonnées de propriété perdus ; aucune anomalie spécifique relevée |

| Plusieurs CommodityClassification | Première occurrence uniquement ; seul `listID` est conservé | Classifications secondaires et métadonnées complémentaires du code perdues |
| TaxCurrencyCode / deuxième TaxTotal | BT-6 et BT-111 ne sont pas représentés | Cas de devise comptable secondaire non préservé |
| BT-107 / BT-108 déclarés | Les deux montants sont chargés et comparés séparément en mode lenient (PR #9) | Incohérences identifiées indépendamment, sans les confondre avec BT-109 |
| Valeurs avec précision décimale inhabituelle | Les champs de type Amount restent arrondis/émis à deux décimales ; les quantités, prix unitaires et taux sont exportés sans limitation artificielle à deux décimales. Les valeurs internes restent des float et certains constructeurs de montants, dont VatBreakdown, arrondissent à deux décimales. | Risque de perte de précision à l'import ou lors de calculs internes ; le formatage des champs non-Amount a été corrigé dans la PR #7 |

## 8. Comment utiliser cette matrice

Lorsqu'un manque est observé, décider dans cet ordre :

1. Le champ apparaît-il dans les factures belges réellement échangées, ou dans un exemple concret fourni par un partenaire ?
2. La perte est-elle sans conséquence, ou modifie-t-elle une donnée métier, un montant, une référence ou une information nécessaire à la comptabilité ?
3. Est-ce une difficulté de modèle, d'import, d'export ou de validation ?
4. Peut-on corriger le cas sans casser l'API existante, les factures courantes ou la distinction strict/lenient ?
5. Quel test de régression démontre le comportement attendu ?

Les absences facultatives et les règles BR sont à examiner séparément. La matrice ne décide pas qu'une propriété doit être ajoutée ; elle rend visible ce que la bibliothèque préserve aujourd'hui.

## 9. Sujets secondaires conservés dans les notes approfondies

Le document [peppol-coverage-audit.md](peppol-coverage-audit.md) conserve les investigations plus détaillées réalisées pendant la première passe, notamment :

- les écarts de cardinalité et de conservation des données ;
- les règles BR / PEPPOL et validations PHP à comparer ;
- les cas particuliers de catégories TVA et d'exonération ;
- les listes de codes et leur alignement avec le profil ;
- les règles de décimales, les arrondis dans les constructeurs et les pertes de précision lors de l'import/export ;
- l'analyse du mécanisme XSD / Schematron historique et de l'état réel du dépôt.

Ces éléments constituent un réservoir d'observations pour les étapes suivantes. Ils ne sont pas tous à implémenter ; les décisions seront prises en fonction des besoins belges et des factures réellement rencontrées.


## 10. Synthèse de l'audit et priorités de fiabilisation

Cette synthèse classe les constats selon leur impact potentiel sur une facture ou une note de crédit entrante. Elle ne transforme pas les limites recensées en demandes automatiques de développement : les évolutions de modèle restent à confirmer à partir de documents réels et des besoins des applications clientes.

### Priorité 1 — Éviter les pertes silencieuses et vérifier les parcours documentaires

Ces cas méritent une attention avant l'ajout de nouvelles propriétés UBL, car ils peuvent altérer des données métier sans que l'appelant en soit clairement averti.

| Sujet | Risque constaté | Orientation recommandée |
|---|---|---|
| Pièces jointes | Une pièce jointe avec MIME absent/non pris en charge, filename absent ou Base64 invalide peut être ignorée sans anomalie dédiée. | Rendre la perte visible en mode lenient et définir le comportement strict. Ne pas abandonner silencieusement une pièce jointe invalide. |

**Ordre de traitement suggéré :** les corrections des parties, BillingReference et PaymentMeans sont intégrées. Les prochaines vérifications prioritaires concernent les pertes silencieuses de pièces jointes et la couverture spécifique des notes de crédit. Les contrôles currencyID restent une piste de faible priorité, compte tenu de la rareté des factures en devises dans les usages actuels.

### Priorité 2 — Préserver les identifiants et les groupes répétables utiles

| Sujet | Limite | Décision proposée |
|---|---|---|
| PartyIdentification / PartyLegalEntity / PartyTaxScheme | Identifiants de fonctions différentes confondus dans companyId ; schemes et occurrences multiples perdus ; export parfois sémantiquement différent de la source. | Sujet important pour l'interopérabilité, notamment avec des factures étrangères. Examiner des exemples belges, français et luxembourgeois avant de définir une API distincte pour identifiants de partie, numéro légal et identifiants fiscaux. Éviter une collection générique trop abstraite sans cas concret. |
| Plusieurs BillingReference | Une seule référence représentable et exportable, même si l'association ID/date est désormais correcte. | Ajouter une collection uniquement si des factures entrantes réelles en comportent plusieurs. |
| Plusieurs PaymentMeans | Une collection de PaymentInfo est désormais disponible ; cartes et mandats ne sont pas modélisés. | Vérifier les moyens réellement utilisés ; les cartes et mandats peuvent rester hors périmètre sans besoin démontré. |
| CommodityClassification | Une seule classification, sans métadonnées complètes de la liste. | Faible priorité en l'absence de factures métier qui utilisent plusieurs classifications ou listVersionID. |

### Priorité 3 — Limites acceptables tant qu'aucun besoin concret n'apparaît

- **AdditionalItemProperty** : caractéristiques complémentaires propres à un article ; leur sémantique dépend du domaine métier. Ne pas ajouter un modèle générique sans exemple utile.
- **Price/BaseQuantity** : la quantité de base est absorbée dans le prix unitaire. À revoir si des factures utilisent réellement une base autre que 1 et nécessitent un round-trip fidèle.
- **Price/AllowanceCharge** : remise propre au prix unitaire non prise en charge. À traiter sur exemple réel, en vérifiant l'effet sur le prix net et les calculs.
- **BT-114 PayableRoundingAmount** : absent du modèle. À ajouter si des factures entrantes l'utilisent ; ne pas confondre avec l'arrondi général des montants.
- **Contact, adresse étendue, PayeeParty, TaxRepresentativeParty, cartes et mandats** : couverture partielle ou absente, à prioriser selon les documents réellement échangés.
- **BT-6 / BT-111 (devise comptable TVA) et currencyID distinct** : limitations conservées et documentées, mais très faible priorité compte tenu de la rareté des factures en devises dans les usages actuels. Réexaminer uniquement sur réception d'un XML réel qui en dépend.

### Précision et source de vérité des montants

La PR #7 a corrigé le formatage des valeurs décimales non-Amount et documenté les limites du modèle en float. Cela ne garantit pas une représentation décimale exacte arbitraire : certains montants, notamment les ventilations TVA, sont encore arrondis à deux décimales dans le modèle. Toute évolution doit préserver deux règles : les Amount sont exprimés à deux décimales selon le profil ; les prix, quantités et taux ne doivent pas être artificiellement limités à deux décimales. À l'import lenient, les montants déclarés dans le XML doivent rester récupérables même lorsqu'ils diffèrent des montants recalculés.

### Méthode de décision pour les prochaines évolutions

1. Demander ou retrouver un XML réel illustrant le cas, idéalement anonymisé.
2. Déterminer si la donnée est obligatoire, utile ou simplement facultative dans le profil réellement utilisé.
3. Vérifier si le problème est une perte silencieuse, une mauvaise association, une validation trop stricte ou une absence de représentation.
4. Définir séparément le comportement strict et lenient ; le lenient doit préserver la facture et rendre les pertes/anomalies visibles.
5. Ajouter des tests ciblés d'import, d'export et de round-trip, sans modifier la source de vérité des montants importés.
6. Ne faire évoluer l'API publique qu'après avoir défini la représentation nécessaire et les contraintes de compatibilité.

Cette synthèse clôt la première passe de l'audit de couverture. Elle ne constitue pas une autorisation de développer tous les points listés.


## 11. Documents complémentaires : ApplicationResponse

En complément des factures et notes de crédit couvertes par cette matrice, PHPPeppol prend désormais en charge les deux transactions Peppol 3.0 basées sur UBL `ApplicationResponse` (PR #18) :

- **Invoice Response 3.0** : réponse métier à une facture ou une note de crédit, avec son code de réponse, sa référence documentaire et ses motifs éventuels.
- **Message Level Response (MLR) 3.0** : réponse technique au traitement d'un message Peppol, référencée par l'identifiant du message d'origine.

La prise en charge comprend le modèle commun `ApplicationResponse`, l'import XML, l'export XML et `ApplicationResponseHtmlRenderer` (français, néerlandais et anglais). L'import conserve notamment les motifs de statut et les diagnostics par ligne ; les codes de réponse inconnus sont préservés plutôt que supprimés.

Les deux fixtures anonymisées du dépôt couvrent les cas d'acceptation. Un cas synthétique couvre le rejet MLR et ses diagnostics. Il ne remplace pas encore un exemple réel de rejet.

Cette prise en charge est documentée séparément de la matrice BT/BG de Billing : les ApplicationResponse ont leurs propres transactions, identifiants, codes et règles. La présence de l'import/export ne signifie pas que les XML générés sont validés par l'ensemble des schémas XSD et règles Schematron officiels. Cette validation complète reste hors périmètre.
