# Précision décimale et arrondis — contrat d'intégration

> **Référence :** Peppol BIS Billing 3.0.22, état au 2027-01-01.  
> **But :** préciser ce que l'application de facturation doit conserver et ce que PHPPeppol arrondit lors des calculs et de l'export.
>
> Cette note décrit le comportement de la bibliothèque après la correction du formatage XML des nombres sans limite de décimales. Elle ne prétend pas résoudre les limites actuelles de conservation des décimales lors de l'import lenient.

## 1. Règle fondamentale : ne pas appliquer deux décimales à toutes les valeurs numériques

Peppol définit plusieurs types numériques distincts. La limite de deux décimales concerne le type **Amount**, pas tous les nombres exprimés dans une facture.

| Type Peppol | Exemples de champs | Précision autorisée | Consigne pour l'application |
|---|---|---:|---|
| **Amount** | Montants de ligne, remises/majorations, bases et montants TVA, totaux | Maximum 2 décimales | Utiliser une valeur comptable arrondie à deux décimales |
| **Unit Price Amount** | BT-146 — prix unitaire net | Pas de limite de décimales | Conserver la précision du tarif ; ne pas arrondir à deux décimales |
| **Percentage** | Taux TVA, BT-119 et taux des remises/majorations (MultiplierFactorNumeric) | Pas de limite de décimales | Conserver la précision du taux ou du pourcentage |
| **Quantity** | BT-129 — quantité facturée | Pas de limite de décimales | Conserver la précision de la quantité |
| **Quantity** | BT-149 — quantité de base du prix | Pas de limite de décimales | Conserver la valeur si l'application la gère ; la bibliothèque ne la conserve actuellement pas séparément |

Sources : Peppol BIS Billing, §7.2 (types sémantiques), §9 (arrondis), §10.2.2 (montant net de ligne) et règles BR-DEC.

## 2. Où les deux décimales s'appliquent

Les montants de type Amount concernés comprennent notamment :

- les montants de remises et majorations, ainsi que leurs bases ;
- le montant net de chaque ligne (BT-131) et les montants de remise/majoration de ligne ;
- les sommes des lignes, remises et majorations (BT-106 à BT-108) ;
- les totaux HT, TVA et TVAC (BT-109, BT-110, BT-112) ;
- les montants de ventilation TVA (BT-116 et BT-117) ;
- les montants prépayé, d'arrondi et à payer (BT-113 à BT-115).

Les règles BR-DEC imposent un maximum de deux décimales à ces montants. Il ne faut toutefois pas confondre cette limite avec une consigne d'arrondir les prix unitaires, quantités ou pourcentages à deux décimales.

## 3. Règles de calcul et d'arrondi

### Montant net de ligne (BT-131)

Le calcul Peppol repose sur :

(prix unitaire net / quantité de base) × quantité facturée + majorations de ligne − remises de ligne

Le résultat du produit prix/quantité est arrondi à deux décimales. Les montants des remises et majorations de ligne sont eux aussi des Amount arrondis à deux décimales ; ils sont ensuite ajoutés ou soustraits pour obtenir BT-131.

L'application ne doit donc pas arrondir le prix unitaire avant la multiplication. C'est précisément ce qui évite qu'un prix de 0,123456 EUR devienne 0,12 EUR avant d'être multiplié par une quantité.

### Totaux et TVA

Les calculs sont réalisés à partir des montants comptables déjà arrondis :

- BT-106 = somme des montants nets de ligne ;
- BT-107 / BT-108 = sommes des montants de remises / majorations document ;
- BT-109 = BT-106 − BT-107 + BT-108 ;
- BT-116 = base taxable par catégorie et taux ;
- BT-117 = base taxable × taux TVA / 100, arrondi à deux décimales ;
- BT-110 = somme des montants BT-117 ;
- BT-112 = BT-109 + BT-110 ;
- BT-115 = BT-112 − BT-113 + BT-114.

Les totaux issus de ces valeurs déjà arrondies ne nécessitent pas une nouvelle règle d'arrondi indépendante. BT-114 reste optionnel et n'est pas encore représenté dans le modèle actuel.

## 4. Comportement actuel de PHPPeppol

### Valeurs conservées sans arrondi fixe à deux décimales

L'exporteur sérialise désormais avec la représentation décimale la plus courte qui restitue le même float PHP, sans notation exponentielle, pour :

- BT-146 — prix unitaire ;
- BT-129 — quantité ;
- les taux TVA exprimés en pourcentage ;
- MultiplierFactorNumeric des remises et majorations.

L'export ne force plus 0,123456 à 0,12, ni 21,123456 à 21,12.

**Limite importante :** le modèle PHP stocke actuellement ces données sous forme de float. L'exporteur préserve donc la valeur numérique représentée par ce float, mais ne peut pas reconstituer à l'identique le texte décimal original ni une précision déjà perdue lors de la conversion en float. Une conservation décimale exacte à toute précision demanderait une évolution ultérieure du modèle vers des chaînes décimales ou un type Decimal.

### Valeurs arrondies par la bibliothèque

Le code actuel arrondit les montants de type Amount à deux décimales aux endroits suivants :

- InvoiceLine::calculate() : produit prix × quantité, sommes des remises/majorations de ligne, montant net de ligne et TVA de ligne ;
- AllowanceCharge::__construct() : montant de remise/majoration et montant de base ;
- VatBreakdown::__construct() et VatBreakdown::addAmount() : base taxable et montant TVA ;
- InvoiceBase::calculateTotals() : sommes, total HT, TVA par ventilation, total TVA, TTC et payable ;
- XmlExporter::addAmountElement() : export des montants comptables avec deux décimales.

Les taux, pourcentages et quantités ne doivent pas subir ce formatage à deux décimales.

## 5. Consignes pour l'application de facturation

Pour éviter de perdre de l'information avant l'appel à PHPPeppol :

1. **Prix unitaire** : conserver le tarif avec la précision issue du calcul ou du tarif fournisseur (par exemple 0,123456). Ne pas le stocker ni l'arrondir systématiquement sur deux décimales.
2. **Quantité** : préserver les décimales utiles (heures, consommations, poids, longueurs, prorata, etc.).
3. **Taux et pourcentages** : ne pas tronquer les taux TVA ni les pourcentages de remise/majoration à deux décimales.
4. **Montants comptables** : calculer et conserver les montants de type Amount à deux décimales, conformément aux règles Peppol.
5. **Calcul de ligne** : multiplier le prix unitaire non arrondi par la quantité, puis arrondir le montant net de ligne à deux décimales selon le calcul Peppol. Ne pas multiplier un prix préalablement arrondi à deux décimales.
6. **Schéma de base de données** : vérifier que les colonnes qui stockent les prix unitaires, quantités et pourcentages ont une échelle suffisante. Si elles sont en DECIMAL(...,2), la précision est déjà perdue avant l'export.

## 6. Limites actuelles à garder en tête pour les imports

Les règles BR-DEC signifient qu'un document Peppol conforme ne devrait pas fournir plus de deux décimales pour les valeurs de type Amount. Toutefois, des XML tiers peuvent être non conformes ou contenir des valeurs inattendues.

En mode lenient, certains constructeurs arrondissent actuellement les montants importés dès leur création, notamment dans AllowanceCharge et VatBreakdown. La valeur numérique source peut donc perdre ses décimales supplémentaires avant qu'un diagnostic spécifique ne soit produit. Le texte XML brut n'est pas conservé.

C'est une limite distincte de l'export du prix unitaire. Elle devra faire l'objet d'un lot dédié : détecter la précision du lexème XML avant conversion, signaler le dépassement BR-DEC, et décider comment garder la valeur source inspectable sans compromettre la récupération de la facture.

## Références

- [Peppol BIS Billing 3.0 — §7.2, Semantic data types](https://docs.peppol.eu/poacc/billing/3.0/bis/)
- [Peppol BIS Billing 3.0 — §9, Rounding](https://docs.peppol.eu/poacc/billing/3.0/bis/)
- [Peppol BIS Billing 3.0 — §10.2.2, Invoice line net amount](https://docs.peppol.eu/poacc/billing/3.0/bis/)
- [Peppol BIS Billing 3.0 — §10.4, Calculation of VAT](https://docs.peppol.eu/poacc/billing/3.0/bis/)
- [Peppol BIS Billing 3.0 — règles BR-DEC](https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/)
