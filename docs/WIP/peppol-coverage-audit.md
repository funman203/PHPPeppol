# Notes approfondies sur la couverture UBL / Peppol — PHPPeppol

> **Statut :** document complémentaire, conservant les observations détaillées issues de la première passe du 2027-01-01.  
> **Document de travail prioritaire :** [matrice pratique de couverture UBL](peppol-coverage-matrix.md).  
> **Rôle de ce fichier :** garder les analyses plus approfondies (anomalies, règles BR, listes de codes, TVA, décimales, arrondis, validation XSD/Schematron) pour une sélection ultérieure des sujets réellement utiles.  
> **Important :** les constats et pistes ci-dessous ne constituent pas une liste de corrections approuvées. Une fonctionnalité UBL absente n'est pas automatiquement à ajouter.

---

## 1. Rôle de ces notes

Ce fichier conserve le travail d'analyse détaillé effectué lors de la première passe. Il sert de référence secondaire lorsqu'un besoin concret apparaît, par exemple à la réception d'un XML tiers qui contient un champ peu courant ou présente une incohérence.

La priorité immédiate est la matrice pratique séparée : elle permet de voir rapidement quels champs sont représentés, importés et exportés. Les observations détaillées présentes ici sont à considérer comme un réservoir de pistes, pas comme un engagement à couvrir tout le tree UBL, toutes les règles Peppol ou toutes les options de validation.

En particulier :
- les écarts qui entraînent une perte de données à l'import méritent une attention particulière ;
- les fonctionnalités propres à un cas spécialisé ou jamais rencontré peuvent rester hors périmètre ;
- les règles BR sont des références pour choisir les validations utiles, pas une obligation de réimplémenter intégralement Schematron en PHP ;
- les remarques sur les décimales et les arrondis sont conservées pour une analyse dédiée ;
- toute correction fonctionnelle devra être décidée séparément et préserver le contrat du mode lenient ainsi que la source de vérité des montants importés.

## 2. Référentiel normatif et périmètre

### 2.1 Référentiel cible

Référence de travail retenue au 2027-01-01 :

- **Peppol BIS Billing 3.0.22-hotfix** : version applicable à la date de démarrage de l'audit. Release date 2026-10-28 ; publication annoncée le 2026-11-23 ; date obligatoire depuis le 2026-12-14.
- **Documentation BIS** : https://docs.peppol.eu/poacc/billing/3.0/bis/
- **Tree syntaxique Invoice UBL** : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/
- **Release notes officielles** : https://docs.peppol.eu/poacc/billing/3.0/release-notes/
- **Liste des versions / dates obligatoires OpenPeppol** : https://peppol.org/documentation/technical-documentation/post-award-documentation/
- **Règles de validation EN 16931 liées à UBL** : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- **Listes de codes Peppol** : section 12 du BIS et pages des listes de codes officielles.

**Précision de version importante :** la page du tree actuellement publiée sous le lien non versionné porte toujours le libellé « May 2026 Release » (BIS 3.0.21). Les release notes de 3.0.22-hotfix décrivent uniquement des changements de règles de validation / restrictions de codes de type de facture, sans modification du tree syntaxique. L'audit utilisera donc :
- le tree « May 2026 Release » comme référence structurelle actuellement publiée ;
- les règles et listes de codes de 3.0.22-hotfix comme référence de validation applicable au 2027-01-01.

La version 3.1.0, publiée le 2026-11-23 mais dont l'entrée en application est annoncée au 2027-02-22, reste une version future à la date de cet audit. **Ne pas mélanger ses modifications structurelles ou ses artefacts de validation avec le périmètre 3.0.22-hotfix.** En particulier, les artefacts 1.3.17 annoncés pour 3.1.0 ne doivent pas être considérés comme la référence du présent audit ; le référentiel 3.0.22 repose sur les artefacts 1.3.16, avec le hotfix de règle publié pour 3.0.22.

Les liens non versionnés peuvent évoluer : noter la version réellement consultée et la date de consultation lors de chaque mise à jour importante.

### 2.2 Périmètre pratique retenu

La première cartographie vise les champs utiles aux factures réellement échangées, avec une attention particulière aux documents entrants provenant de logiciels tiers. Elle doit rendre visibles les champs courants, les pertes de données possibles et les limites de cardinalité.

Il n'est pas demandé de prendre en charge chaque élément facultatif ou spécialisé du tree UBL. La présence d'un champ dans la norme ne suffit pas à en faire une exigence d'implémentation. Les besoins liés au droit et aux usages belges sont prioritaires ; les cas internationaux ou très spécialisés seront examinés lorsqu'un besoin concret le justifie.

CreditNote reste un parcours lié mais distinct : ne pas déduire sa couverture de celle d'Invoice. Le modèle PHP est partagé et l'export dispose d'une spécialisation, mais l'import doit être audité séparément pour les éléments racine, le code type, les lignes et les quantités. Les règles UBL.BE seront considérées lorsqu'elles s'appliquent aux échanges visés. ApplicationResponse / DocumentResponse restent hors du périmètre actuel.

### 2.3 Ne pas confondre les niveaux normatifs

Maintenir une séparation explicite entre :

1. **UBL 2.1 syntaxique** : namespaces, noms de balises, types XML, attributs, ordre des éléments et cardinalités imposés par le schéma.
2. **EN 16931 sémantique** : BT/BG, champs requis, listes de codes et règles de cohérence métier.
3. **Peppol BIS Billing 3.0** : restrictions et règles additionnelles du CIUS Peppol.
4. **Règles nationales** : UBL.BE ou autres profils, déclenchés selon le contexte.
5. **Comportement de la bibliothèque** : ses propres contrôles métier ou ergonomiques, qui peuvent être plus stricts ou différents, mais ne doivent pas être présentés comme une règle officielle sans référence.

Le tree Peppol est le référentiel structurel initial, pas une description exhaustive de tous les éléments possibles du standard UBL générique.

## 3. Principes de conception à conserver pendant l'audit

### 3.1 Commentaires des propriétés

Dans un premier temps, **ne pas renommer systématiquement les propriétés PHP** et ne pas réorganiser la hiérarchie des classes. Documenter d'abord la correspondance normative.

Format souhaité pour les propriétés :

    /**
     * BT-109 — Invoice total amount without VAT
     * UBL: cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount
     * Cardinality: 1..1 (dans le groupe obligatoire cac:LegalMonetaryTotal)
     * Type: Amount ; currencyID obligatoire, valeur BT-5
     * Validation: BR-13, BR-CO-13 et règles de décimales applicables
     */

Format souhaité pour une collection :

    /**
     * BG-25 — Invoice line
     * UBL: cac:InvoiceLine
     * Cardinality: 1..n
     *
     * @var array<InvoiceLine>
     */

Adapter les exemples à la règle réellement applicable. Ne pas copier un identifiant BR depuis un ancien commentaire sans le vérifier dans la version de référence.

Chaque commentaire doit distinguer :
- cardinalité du groupe parent ;
- cardinalité de l'élément dans ce groupe ;
- cardinalité de l'attribut ;
- condition d'utilisation éventuelle.

Les marqueurs du tree comme M et O décrivent des attributs obligatoires/optionnels dans leur contexte ; ils ne sont pas à convertir machinalement en une cardinalité 0..1.

### 3.2 Modèle métier et syntaxe XML

Ne pas créer automatiquement une classe PHP pour chaque élément cac: du XML. Les classes existantes Party, Address, InvoiceLine, VatBreakdown, PaymentInfo, AllowanceCharge et AttachedDocument constituent une base à évaluer.

En revanche, la structure actuelle doit être capable d'exprimer les occurrences requises. Une propriété simple ne suffit pas lorsqu'un groupe est répétable dans le profil.

Une évolution vers des sous-objets supplémentaires sera justifiée lorsque :
- le groupe a sa propre identité / ses propres règles ;
- il contient plusieurs sous-éléments ;
- la cardinalité impose plusieurs occurrences ;
- son import/export gagnerait en clarté et en fiabilité.

### 3.3 Compatibilité des API

Tout renommage ultérieur devra considérer au minimum :
- getters / setters publics ;
- paramètres nommés des constructeurs et méthodes ;
- clés retournées par toArray() et jsonSerialize() ;
- consommateurs externes de la bibliothèque ;
- fixtures XML, exemples et documentation.

Les noms de propriétés internes peuvent être harmonisés dans une étape dédiée, après validation de la cartographie normative. Ne pas mélanger renommage et audit initial.

### 3.4 Source de vérité lors des imports

Conserver la distinction déjà établie dans PHPPeppol :

- lors d'une création/calculation depuis les lignes, les lignes et les règles de calcul servent de source ;
- lors d'un import XML tiers en mode lenient, les valeurs déclarées dans le XML doivent rester récupérables et ne doivent pas être silencieusement remplacées par un recalcul ;
- les incohérences doivent être signalées sans perdre la facture récupérable.

Les nouveaux contrôles ne doivent pas détruire cette propriété du mode lenient. Documenter séparément les contrôles qui peuvent être exécutés sans recalcul et ceux qui nécessitent une référence calculée.

## 4. Organisation de la cartographie

La matrice opérationnelle est désormais maintenue dans [peppol-coverage-matrix.md](peppol-coverage-matrix.md). Elle privilégie les colonnes utiles à la décision immédiate : référence BT/BG, chemin UBL, représentation PHP, import, export et constat.

Les anciennes observations plus détaillées restent dans ce fichier, notamment les validations de valeurs, les règles BR, les listes de codes et les types numériques. Elles ne doivent pas être interprétées comme des colonnes à compléter systématiquement pour chaque champ ni comme un objectif de couverture exhaustive.

## 5. Étapes et progression de la première passe — notes historiques

> Les étapes et cases ci-dessous décrivent le travail initialement envisagé et les vérifications déjà effectuées. Elles ne définissent plus le périmètre prioritaire : commencer par la matrice pratique et ne reprendre un approfondissement que lorsqu'il répond à un besoin réel.

### Étape 0 — Cadrage et état initial

**Statut : partiellement terminé**

Travail effectué le 2027-01-01 :
- [x] Référence Peppol BIS Billing 3.0 et tree Invoice identifiée.
- [x] Version cible fixée à 3.0.22 (ne pas confondre avec la future 3.1.0).
- [x] Première inspection de InvoiceBase, InvoiceLine, VatBreakdown, Party, Address, PaymentInfo, AllowanceCharge et AttachedDocument.
- [x] Première inspection de XmlImporter, XmlExporter, InvoiceValidatorTrait, InvoiceConstants et de la configuration Composer.
- [x] Plusieurs écarts structurels et de validation identifiés (voir section 6).
- [ ] Confirmer précisément le commit de référence et refaire l'inventaire si main a évolué avant la poursuite.
- [ ] Recenser tous les fichiers, tests, fixtures et classes spécifiques UBL.BE / CreditNote.

Livrable : ce document de suivi et les premières observations. Ce n'est pas encore la matrice complète.

### Étape 1 — Inventaire exhaustif du tree Invoice

**Statut : inventaire structurel effectué ; correspondance BT détaillée à finaliser**

Travail effectué le 2027-01-01 :
- [x] Parcours du tree Invoice dans l'ordre UBL.
- [x] Recensement des éléments racine, groupes agrégés, principaux éléments enfants et cardinalités.
- [x] Recensement des attributs obligatoires / optionnels signalés par le tree (currencyID, unitCode, schemeID, mimeCode, filename, listID, listVersionID, etc.).
- [x] Identification des principaux groupes répétables et des règles conditionnelles visibles dans le tree.
- [x] Première comparaison visuelle avec les classes PHP et les méthodes d'import/export ; voir sections 10 et 11.
- [ ] Compléter la correspondance BT pour chaque élément terminal, y compris les éléments UBL purement syntaxiques sans BT.
- [ ] Vérifier les conditions et les règles associées sur chaque page détaillée, plutôt que déduire les règles du seul tree.
- [ ] Transformer l'inventaire de section 10 en matrice ligne par ligne avec preuves de tests.

L'inventaire structurel est suffisamment avancé pour commencer le rapprochement avec le code ; il ne constitue pas encore une couverture normative exhaustive. Le tree ne donne pas systématiquement le BT dans chaque ligne, et certaines règles (notamment les attributs ou conditions de groupes) doivent être confirmées sur les pages détaillées ou dans le Schematron.

Livrable courant : section 10, inventaire structurel du tree Invoice. Livrable restant : matrice détaillée BT/BG / UBL / code / test.
  
### Étape 2 — Audit du modèle PHP

**Statut : première passe sur les classes principales effectuée ; mapping exhaustif à faire**

Comparer chaque nœud de l'étape 1 avec les classes :
- src/Core/InvoiceBase.php
- src/Standards/EN16931Invoice.php
- src/Models/InvoiceLine.php
- src/Models/Party.php
- src/Models/Address.php
- src/Models/ElectronicAddress.php
- src/Models/PaymentInfo.php
- src/Models/AllowanceCharge.php
- src/Models/VatBreakdown.php
- src/Models/AttachedDocument.php
- classes auxiliaires éventuellement découvertes dans src/Models.

Vérifier expressément :
- cardinalité réellement représentable ;
- propriétés manquantes ;
- distinction entre identifiant, nom, adresse, contact, référence et code ;
- attributs schemeID, currencyID, unitCode, mimeCode, filename, etc. ;
- présence d'une valeur de texte ET d'un code quand le profil autorise les deux ;
- support des groupes répétables ;
- perte possible d'informations lors de toArray()/jsonSerialize().

Ne pas classer « complet » un groupe si un de ses sous-éléments ou attributs pertinents manque.

Livrable : mapping propriété PHP ↔ BT/BG ↔ chemin UBL, avec les écarts de structure et cardinalité.

### Étape 3 — Audit de l'import XML

**Statut : première passe sur les groupes principaux effectuée ; analyse élément par élément à compléter**

Fichier principal : src/Formats/XmlImporter.php.

Pour chaque nœud de la matrice :
- vérifier que le XPath cible le bon parent et le bon namespace ;
- vérifier la lecture de toutes les occurrences (pas seulement la première) ;
- vérifier les attributs et les valeurs par défaut ;
- vérifier que les éléments inconnus ou non pris en charge ne sont pas ignorés sans trace lorsque cela provoque une perte métier ;
- vérifier les comportements strict et lenient ;
- vérifier les cas où le XML contient plusieurs occurrences, des valeurs incohérentes, des éléments facultatifs absents et des attributs invalides ;
- distinguer « pas encore importé » de « lu puis perdu lors du recalcul / de la construction du modèle ».

Revoir particulièrement la conservation des données déclarées dans le XML :
- les totaux de LegalMonetaryTotal ;
- les TaxTotal / TaxSubtotal ;
- les valeurs qu'un recalcul peut modifier ;
- les informations non utilisées dans le calcul mais nécessaires à un round-trip.

Conserver le comportement de récupération du mode lenient : les anomalies doivent être signalées, mais la facture et les valeurs XML utiles doivent rester accessibles.

Livrable : état d'import par élément, avec tests ou reproduction nécessaires.

### Étape 4 — Audit de l'export XML

**Statut : première passe sur les éléments générés effectuée ; analyse élément par élément à compléter**

Fichier principal : src/Formats/XmlExporter.php et éventuels exporters spécialisés.

Pour chaque élément :
- vérifier présence conditionnelle ;
- vérifier cardinalité et répétitions ;
- vérifier chemin / parent ;
- vérifier ordre UBL ;
- vérifier les attributs obligatoires et leurs valeurs ;
- vérifier les éléments de code et de texte ;
- vérifier les namespaces ;
- vérifier que les valeurs exportées proviennent du bon champ du modèle ;
- vérifier qu'une propriété représentée n'est pas oubliée à l'export.

Vérifier notamment les cas avec plusieurs références, moyens de paiement, documents, remises, ventilations TVA et lignes.

Livrable : état d'export par élément, avec tests XPath ciblés.

### Étape 5 — Audit des validations de valeurs

**Statut : à faire ; premières observations en section 6**

Inventorier chaque champ normalisé et associer :
- source et version du code list ;
- validation de présence ;
- validation syntaxique ;
- validation liste ;
- validation checksum, si applicable ;
- validation contextuelle ;
- test unitaire correspondant.

Inspecter en particulier :
- ISO 4217 (devise et currencyID) ;
- ISO 3166-1 alpha-2 (pays, en tenant compte des exceptions Peppol) ;
- ISO 6523 ICD et CEF EAS (schemeID) ;
- VATEX ;
- UNCL 1001 (type document) ;
- UNCL 4461 (moyens de paiement) ;
- UNCL 5305 (catégories TVA) ;
- UN/ECE Recommendation 20 et extension Recommendation 21 (unitCode) ;
- MIMEMediaType (mimeCode) ;
- identifiants TVA, IBAN, BIC et autres identifiants normalisés utilisés.

Attention : une liste locale codée en dur peut être incomplète ou périmée. Identifier la source officielle et décider si la liste doit être embarquée, versionnée, mise à jour ou fournie par une dépendance.

Livrable : matrice des champs normalisés avec niveau réel de contrôle, version/source et tests.

### Étape 6 — Audit des règles EN 16931 / Peppol / UBL.BE

**Statut : à faire ; un problème de correspondance des règles est déjà relevé en section 6**

Pour chaque règle applicable à Invoice :
1. récupérer son identifiant et son texte dans la version Peppol cible ;
2. identifier les BT/BG et chemins XML concernés ;
3. déterminer si la règle est déjà appliquée dans les méthodes PHP ;
4. déterminer si le contrôle se produit à la construction, au setter, à l'import ou à validate() ;
5. vérifier qu'il s'agit de la même logique que la règle normative, pas d'un contrôle seulement approchant ;
6. trouver ou écrire un test positif et un test négatif ;
7. classer la règle : couverte, partielle, absente, non applicable.

Conserver des familles séparées :
- règles de cardinalité et présence ;
- listes de codes ;
- règles de décimales et types ;
- relations entre champs ;
- calculs et arrondis ;
- règles conditionnelles liées aux parties et au pays ;
- restrictions Peppol ;
- règles UBL.BE.

Ne pas recopier tous les contrôles Schematron en PHP sans réflexion : certains peuvent rester mieux couverts par un validateur XML/Schematron officiel. Décider au cas par cas en tenant compte de la dépendance, de l'environnement d'exécution et du besoin de feedback sur l'objet PHP.

Livrable : registre des règles avec statut, implémentation et test.

### Étape 7 — Stratégie de validation technique (XSD / Schematron / PHP)

**Statut : première vérification du dépôt effectuée ; aucun validateur XSD / Schematron opérationnel confirmé**

La documentation du dépôt contient des traces d'une implémentation Schematron annoncée comme terminée, mais l'inspection de l'arbre Git courant ne confirme pas cette fonctionnalité. Les contrôles effectués le 2027-01-01 sont consignés en section 6.5.

Première conclusion opérationnelle : le dépôt courant expose une validation PHP via InvoiceBase::validate() et des tests structurels XPath sur XML exporté. Il ne faut pas annoncer une validation XSD ou Schematron dans la version actuelle tant qu'une implémentation et son exécution en CI n'ont pas été retrouvées.

À vérifier :
- présence réelle des classes et ressources Schematron ;
- présence et intégration des schémas XSD UBL 2.1 ;
- contenu effectif de la commande CLI de validation ;
- dépendances PHP / extensions requises ;
- suites de tests dédiées ;
- workflows CI qui exécutent réellement ces validations ;
- versions et provenance des règles / artefacts téléchargés ;
- comportement lorsque les fichiers distants ne sont pas disponibles.

Ne pas prendre docs/IMPLEMENTATION_COMPLETE.md pour preuve d'une fonctionnalité active : confronter chacune de ses affirmations au code, à Composer, aux commandes et à la CI.

Objectif de conception :
- validation syntaxique XSD/UBL ;
- validation sémantique EN 16931 ;
- validation Peppol ;
- validation nationale ;
- contrôles métier rapides sur l'objet PHP.

Ces niveaux peuvent être proposés séparément et/ou assemblés dans une validation complète. Préserver la possibilité d'utiliser les contrôles PHP seuls dans les environnements où XSLT / Schematron ne serait pas disponible.

Livrable : décision d'architecture et état réellement exécutable des validateurs.

### Étape 8 — Plan d'implémentation et tests

**Statut : à faire**

Après les audits uniquement :
1. classer les écarts selon leur impact (perte de données à l'import, XML invalide, cardinalité non représentable, règle métier, validation du contenu, ergonomie) ;
2. proposer des lots indépendants ;
3. commencer par les écarts structurels qui empêchent l'import/export correct ;
4. compléter ensuite les validations de valeurs ;
5. implémenter les règles métier prioritaires ;
6. harmoniser éventuellement les noms des propriétés et méthodes, avec stratégie de compatibilité ;
7. ajouter tests unitaires, tests d'intégration et fixtures ;
8. mettre à jour README, exemples et matrice.

Chaque lot doit indiquer les BT/BG, règles, fichiers, tests et régressions potentielles couverts.

Ne pas fusionner plusieurs catégories de changements dans une même PR si cela complique la revue. Ne pas modifier le comportement du mode lenient sans tests qui démontrent la conservation des données XML.

## 6. Premiers constats relevés le 2027-01-01

**Important :** cette section contient des constats préliminaires sur les fichiers examinés. Ils doivent être confirmés en parcourant le tree complet et en vérifiant les chemins d'import/export avant de devenir des conclusions définitives.

### 6.1 Cardinalités et données probablement non représentables

| Élément du profil | Référence / chemin | État observé dans le modèle | Suite requise |
|---|---|---|---|
| Moyens de paiement | BG-16, cac:PaymentMeans, 0..n | InvoiceBase expose un seul objet PaymentInfo nullable | Vérifier import/export ; probablement passer à une collection sans casser l'API |
| Références de facture précédente | BG-3, cac:BillingReference, 0..n | InvoiceBase expose precedingInvoiceNumber / precedingInvoiceDate, donc une seule référence | Vérifier ajout/import/export ; évaluer une collection |
| Devise comptable TVA | BT-6, cbc:TaxCurrencyCode, 0..1 | Aucune propriété dédiée repérée dans InvoiceBase | Vérifier export / import ; la modéliser avec le total BT-111 |
| Total TVA en devise comptable | BT-111, second TaxTotal, 1..2 au total | Pas de champ dédié repéré ; XmlExporter a été adapté pour un seul TaxTotal standard | Étudier le cas BT-6 sans régression de la correction single TaxTotal |
| Montant d'arrondi à payer | BT-114, cbc:PayableRoundingAmount, 0..1 | Aucune propriété dédiée repérée dans InvoiceBase | Vérifier import / export / calcul |
| Date / code de point de taxation | BT-7 / BT-8 | TaxPointDate / DescriptionCode à vérifier ; aucune propriété dédiée repérée dans le premier inventaire | Vérifier le mapping du groupe InvoicePeriod, qui porte plusieurs éléments temporels dans le tree |
| Payee | BG-10, cac:PayeeParty, 0..1 | InvoiceBase expose seller et buyer ; pas de Payee repéré | Vérifier tout support indirect et les règles BR-17 |
| Représentant fiscal du vendeur | BG-11 / BG-12 | Pas de propriété dédiée repérée dans InvoiceBase | Vérifier UBL.BE et modèles de Party ; déterminer si applicable |
| Sous-entité d'adresse / troisième ligne | cbc:CountrySubentity / cac:AddressLine | Address expose streetName, additionalStreetName, cityName, postalZone, countryCode ; pas de champ dédié repéré pour ces éléments | Vérifier import/export et décider de la représentation |
| Texte du motif d'exonération TVA | cbc:TaxExemptionReason | VatBreakdown contient exemptionReason = code BT-121 ; pas de propriété pour le texte BT-120 | Vérifier la distinction code / texte dans importer/exporter |
| Documents justificatifs externes | cac:AdditionalDocumentReference / cac:ExternalReference | AttachedDocument contient filename, mimeType, content, description, size, documentType | Vérifier URL externe, identifiant/schemeID, métadonnées et cardinalités |

Ne pas traiter cette table comme liste exhaustive. Elle donne des points de départ concrets pour l'audit.

### 6.2 Champs d'en-tête et configuration de profil

Dans XmlExporter, CustomizationID et ProfileID sont produits par la configuration de l'exporteur, alors que le reste de l'en-tête vient en grande partie de InvoiceBase. Vérifier leur correspondance avec BT-24 et BT-23 et déterminer si cette séparation est intentionnelle.

La couverture devra inclure les éléments UBL qui ne sont pas des champs métier librement modifiables, par exemple UBLVersionID et les constantes/configurations propres au profil.

### 6.3 Validation de contenu : limites déjà visibles

Premières observations dans InvoiceValidatorTrait et les classes :

- validateDate vérifie le format et la réalité de la date via DateTime.
- validateEuropeanVat vérifie une forme générale (préfixe de deux lettres et chaîne alphanumérique) ; elle ne vérifie pas les règles nationales ni l'existence réelle du numéro.
- validateCountryCode vérifie deux lettres ; elle ne démontre pas à elle seule l'appartenance à la liste ISO 3166-1 ni les particularités applicables.
- validateIban vérifie la forme générale, mais pas le checksum modulo 97.
- validateBic vérifie la structure de longueur et de caractères, mais pas l'existence / l'état du BIC.
- ElectronicAddress vérifie que le schemeId est dans InvoiceConstants::ELECTRONIC_ADDRESS_SCHEMES ; la complétude et l'actualité de cette liste et les règles Peppol doivent être vérifiées.
- InvoiceConstants contient des listes en dur, notamment des devises, types de facture et catégories TVA ; vérifier leur exhaustivité et leur alignement avec la version des listes utilisées par Peppol 3.0.22.
- La validation d'un code ne garantit pas que son association avec les autres champs est autorisée.

### 6.4 Correspondance des identifiants de règles dans InvoiceBase::validate()

Le commentaire de validate() et plusieurs messages de validation doivent être revus par rapport à la table officielle §16.2. Le code actuel attribue notamment :
- BR-01 au numéro de facture ;
- BR-02 à la date d'émission ;
- BR-03 au code type ;
- BR-04 à la devise ;
- BR-06 à la présence du vendeur ;
- BR-08 à la présence de l'acheteur.

Dans Peppol BIS Billing 3.0.22, la correspondance officielle est notamment :
- BR-01 : Specification identifier (BT-24) ;
- BR-02 : Invoice number (BT-1) ;
- BR-03 : Invoice issue date (BT-2) ;
- BR-04 : Invoice type code (BT-3) ;
- BR-05 : Invoice currency code (BT-5) ;
- BR-06 : Seller name (BT-27) ;
- BR-07 : Buyer name (BT-44) ;
- BR-08 : Seller postal address ;
- BR-09 : Seller country code (BT-40) ;
- BR-10 : Buyer postal address ;
- BR-11 : Buyer country code (BT-55).

La validation actuelle de InvoiceBase ne peut donc pas être considérée comme une implémentation fidèle des BR par simple présence de commentaires. Revoir les règles et leurs conditions ; ne pas corriger les identifiants isolément sans vérifier le test métier correspondant.

Autre point important : le contrôle actuel qui signale BR-CO-13 lorsque taxExclusiveAmount vaut 0 avec des lignes ne vérifie pas la formule BR-CO-13. La règle officielle est :

    BT-109 = somme des BT-131 - BT-107 + BT-108

Il s'agit d'une formule de cohérence des montants. Vérifier séparément le calcul effectué par calculateTotals() et la validation d'un objet dont les montants ont déjà été importés / restaurés.

Règles de calcul à examiner ensemble :
- BR-CO-10 : BT-106 = somme des BT-131 ;
- BR-CO-11 : BT-107 = somme des BT-92 ;
- BR-CO-12 : BT-108 = somme des BT-99 ;
- BR-CO-13 : BT-109 = BT-106 - BT-107 + BT-108 ;
- BR-CO-14 : BT-110 = somme des BT-117 ;
- BR-CO-15 : BT-112 = BT-109 + BT-110 ;
- BR-CO-16 : BT-115 = BT-112 - BT-113 + BT-114 ;
- BR-CO-17 : BT-117 = BT-116 × BT-119 / 100, arrondi à deux décimales.

La liste ci-dessus n'est pas le catalogue complet des règles. Utiliser la table officielle de la version cible pendant l'étape 6.


#### Autres règles métier à vérifier contre la validation PHP

Les contrôles suivants sont des candidats prioritaires, car la règle officielle est simple à exprimer et le code PHP actuel ne semble pas la contrôler :

- **PEPPOL-EN16931-R003** : BT-10 Buyer reference ou BT-13 Purchase order reference doit être présent. Les deux propriétés sont optionnelles et InvoiceBase::validate() ne vérifie pas qu'au moins une existe.
- **PEPPOL-EN16931-R010 / R020** : adresse électronique Buyer BT-49 et Seller BT-34 obligatoires. Party::validate() possède un paramètre requireElectronicAddress, mais InvoiceBase::validate() l'appelle sans argument (false).
- **BR-CO-25 ne s'applique plus à la cible 3.0.22** : cette règle a été retirée des artefacts EN 16931 1.3.16 publiés avec la release 3.0.21, baseline reprise par 3.0.22-hotfix. Ce n'est donc pas un contrôle manquant dans PHPPeppol pour cette version. Ne pas l'ajouter au validateur PHP. La perte possible de BT-20 lors de certains imports reste néanmoins un défaut de conservation des données, indépendant de cette règle.
- **BR-CO-26** : au moins l'un des identifiants Seller BT-29, BT-30 ou BT-31 doit être fourni. L'objet Party possède companyId / vatId, mais cette condition transversale n'est pas vérifiée par InvoiceBase::validate().
- **BR-CO-18** : une facture doit contenir au moins une ventilation TVA BG-23. InvoiceBase::validate() valide les ventilations présentes mais ne vérifie pas explicitement que la collection est non vide.
- **BR-CO-19** : si BG-14 est utilisé, BT-73 (StartDate) ou BT-74 (EndDate) doit être fourni, ou les deux. BT-8 / DescriptionCode ne remplace pas cette exigence ; il est soumis séparément à BR-CO-03 (exclusivité avec BT-7). Le modèle ne possède pas BT-8 / DescriptionCode et ne vérifie pas explicitement la présence d'au moins une date dans un groupe importé. **BR-CO-20** : si BG-26 est utilisé sur une ligne, BT-134 ou BT-135 doit être fourni. setLinePeriod() accepte actuellement null/null et InvoiceLine::validate() ne contrôle pas le groupe.
- **BR-CO-21 / BR-CO-22** : chaque remise / majoration au niveau document doit contenir un motif texte ou un code motif, ou les deux. AllowanceCharge::validate() ne contrôle pas cette présence.
- **BR-CO-23 / BR-CO-24** : chaque remise / majoration au niveau ligne doit contenir un motif texte ou un code motif, ou les deux. InvoiceLine::validate() ne valide pas récursivement lineAllowanceCharges, et AllowanceCharge::validate() ne contrôle pas la présence d'un motif.
- **BR-DEC-xx** : les montants concernés doivent respecter le maximum de deux décimales. Certains constructeurs arrondissent les montants ; il faut vérifier l'ensemble des champs, notamment les montants importés et ceux restaurés du XML.

Les règles PEPPOL-EN16931-R001 / R004 méritent aussi un contrôle :
- R001 exige le Business process BT-23 (ProfileID) ;
- R004 vérifie le format et le préfixe du Specification identifier BT-24 (CustomizationID).
Ces valeurs sont configurées par XmlExporter, mais ne sont pas conservées dans InvoiceBase à l'import et ne sont pas validées comme telles par le modèle.

### 6.5 État réel de la validation XSD / Schematron : première vérification effectuée

**Statut : aucun validateur XSD / Schematron opérationnel confirmé dans le dépôt courant.**

L'ancienne documentation docs/IMPLEMENTATION_COMPLETE.md présente une implémentation Schematron comme achevée, avec des classes de validation, des commandes CLI, des règles EN 16931 / Peppol / UBL.BE et une couverture annoncée à 100 %. Cette documentation ne correspond pas à l'arbre de code observé sur main au début de ce chantier (commit cc15378ca2655b39beac5751f495fb993f938824).

Vérifications effectuées :

| Vérification | Constat observé | Conclusion |
|---|---|---|
| Répertoire src/Validation/ | Absent de l'arbre src/ courant | Aucune classe SchematronValidator trouvée à cet emplacement |
| Ressources XSD / Schematron | Pas de répertoire resources/ à la racine du dépôt | Aucun jeu de schémas ou de règles versionné à cet emplacement |
| composer.json | Pas de dépendance Schematron ; ext-xsl absent des exigences | L'installation ne garantit pas la disponibilité de XSLT |
| bin/validate-Invoice | Options réelles limitées à --json, --no-color, -h/--help ; importe le XML et appelle validate() | Pas d'option Schematron / XSD dans le script inspecté |
| Tests | tests/Unit et tests/Integration seulement ; pas de tests/Schematron | Aucune suite Schematron active trouvée |
| tests/Integration/XmlValidationTest.php | Tests XPath sur les éléments et attributs de l'XML généré | Vérification ciblée de structure, pas validation contre un XSD ni exécution Schematron |
| Workflow .github/workflows/ci.yml | Extensions DOM / libxml / SimpleXML / mbstring ; aucun XSL ; PHPUnit + PHPStan | Pas de validation XSD / Schematron visible dans ce workflow |
| Workflow .github/workflows/tests.yml | Extensions DOM / XML / ZIP ; aucun XSL ; PHPUnit, PHPStan et exemples | Pas de validation XSD / Schematron visible dans ce workflow |
| phpunit.xml actif | Suites Unit et Integration | Pas de suite Schematron active configurée |
| phpunit.xml.old | Contient une ancienne suite Schematron | Fichier historique, pas la configuration PHPUnit active |

La recherche de code du dépôt pour SchematronValidator n'a retrouvé que des références dans la documentation de dépannage ; la recherche de XSLTProcessor n'a pas montré d'implémentation PHP active dans src/. L'ancienne documentation décrit donc au minimum une fonctionnalité qui n'est pas présente dans l'arbre courant.

**À ne pas confondre :**
- InvoiceBase::validate() réalise des contrôles PHP sur l'objet.
- tests/Integration/XmlValidationTest.php vérifie, par XPath, que certains éléments et attributs existent dans un XML produit par l'exporteur.
- Une validation XSD contrôlerait la conformité syntaxique et structurelle au schéma UBL.
- Une validation Schematron appliquerait les règles métier EN 16931, Peppol et éventuellement nationales.

Les deux premiers mécanismes existent. Les deux derniers ne sont pas confirmés dans le dépôt courant.

Conséquence pour la matrice : ne pas marquer les validations XSD ou Schematron comme couvertes. Les cellules correspondantes doivent rester « Absent » ou « À confirmer » jusqu'à l'ajout d'un validateur effectivement exécuté et testé. Les tests XPath existants peuvent être indiqués comme tests de structure ciblés, mais ils ne doivent pas être présentés comme une validation UBL complète.

Suite à donner à l'étape 7 :
1. vérifier s'il existe un historique Git ou une branche non fusionnée contenant réellement l'ancien validateur ;
2. décider si la bibliothèque doit embarquer les XSD / règles ou dépendre d'artefacts officiels installés séparément ;
3. sélectionner des artefacts versionnés correspondant précisément à Peppol BIS Billing 3.0.22-hotfix ;
4. définir les exigences d'exécution (notamment ext-xsl, disponibilité des schémas et stratégie de cache) ;
5. ajouter des tests d'intégration négatifs et positifs qui démontrent qu'une règle XSD ou Schematron est réellement exécutée ;
6. intégrer cette validation dans au moins un job CI sans continue-on-error sur le contrôle de conformité lui-même.

Ne pas supprimer ou réécrire les anciennes documentations dans cette passe : leur contenu doit d'abord être comparé à l'historique, puis corrigé dans un lot documentaire distinct.
### Fichiers ajoutés à l'inspection lors de la passe du 2027-01-01

- tests/Integration/XmlValidationTest.php : tests XPath sur la structure de l'XML exporté ; ce n'est pas un validateur XSD.
- .github/workflows/ci.yml et .github/workflows/tests.yml : aucun job XSD / Schematron et aucune extension XSL installée.
- phpunit.xml et phpunit.xml.old : seule la configuration active compte ; la suite Schematron n'apparaît que dans l'ancien fichier.
- bin/validate-Invoice : aucune option Schematron / XSD présente dans la version examinée.
- Arbre racine, src/ et tests/ : pas de répertoire resources/, pas de src/Validation/ ni de tests/Schematron/ dans l'arbre courant.

## 7. Fichiers du dépôt à examiner

Point d'entrée de l'audit :

- src/Core/InvoiceBase.php
- src/Core/InvoiceValidatorTrait.php
- src/Core/InvoiceConstants.php
- src/Standards/EN16931Invoice.php
- src/Formats/XmlImporter.php
- src/Formats/XmlExporter.php
- src/Models/InvoiceLine.php
- src/Models/Party.php
- src/Models/Address.php
- src/Models/ElectronicAddress.php
- src/Models/PaymentInfo.php
- src/Models/AllowanceCharge.php
- src/Models/VatBreakdown.php
- src/Models/AttachedDocument.php
- src/PeppolInvoice.php
- src/PeppolCreditNote.php
- composer.json
- bin/validate-Invoice
- docs/IMPLEMENTATION_COMPLETE.md
- docs/XSLT_TROUBLESHOOTING.md
- tests/ et .github/workflows/

La liste de modèles est une liste de départ, à compléter avec les classes effectivement rencontrées lors de l'inventaire du tree.

## 8. Méthode de mise à jour de ce document

À chaque session de travail :

1. Lire ce document en premier.
2. Vérifier l'état réel de main et des éventuelles PR liées ; ne pas supposer que le dépôt est resté au même commit.
3. Vérifier que la version normative retenue est toujours celle du chantier (3.0.22). Toute mise à jour du profil doit être décidée explicitement.
4. Mettre à jour la date et les cases de progression.
5. Ajouter des constats uniquement avec une preuve : fichier/méthode/test ou règle/source normative.
6. Séparer clairement les faits confirmés des hypothèses / points à investiguer.
7. Ne pas marquer un élément couvert sans test ou justification vérifiable.
8. Ne pas toucher au comportement de l'import lenient ou à la source de vérité des totaux sans tests de non-régression dédiés.
9. À la fin de chaque étape, inscrire les fichiers consultés, les conclusions, les tests exécutés et les questions restantes.

### Journal des sessions

| Date | Étape | Travail effectué | Résultat / reprise |
|---|---|---|---|
| 2027-01-01 | 0 — Cadrage | Référentiel Peppol 3.0.22-hotfix identifié ; premières classes, import/export et validations parcourus ; constats préliminaires consignés | Continuer par l'inventaire exhaustif du tree Invoice, puis remplir le mapping sans modifier le code |
| 2027-01-01 | 1 à 7 — Première passe | Inventaire structurel du tree Invoice ajouté ; rapprochement initial des classes / importer / exporter ; cardinalités répétables et champs perdus relevés ; état XSD/Schematron vérifié dans le dépôt et la CI | Compléter la matrice détaillée BT par BT et vérifier chaque élément avec les tests / pages normatives |
| 2027-01-01 | 2 à 6 — Détail initial | Matrices des champs racine, Parties/Adresses, Paiements, Lignes/Articles/Prix ajoutées ; validators PHP et règles prioritaires BR / PEPPOL rapprochés | Continuer la couverture leaf-by-leaf et vérifier systématiquement les règles restantes contre les artefacts versionnés |
| 2027-01-01 | 7 — XSD / Schematron | Tests, CI, Composer, CLI et arborescence contrôlés ; aucun validateur XSD / Schematron actif confirmé | Vérifier éventuellement l'historique Git, puis décider d'une stratégie de validation XSD / Schematron réellement exécutable |
| 2027-01-01 | 5 / 6 — TVA | Distinction normative BT-120 (texte) / BT-121 (code) vérifiée ; comportement d'import/export/validation de VatBreakdown documenté, avec écarts BR-CL-22 et règles de catégories | Vérifier la liste VATEX complète et les règles contextuelles ; BR-CO-25 retirée des contrôles cibles 3.0.22 |
| 2027-01-01 | 5 — Listes de codes | Comparaison statique des constantes et du chapitre 12 Peppol 3.0.22 : 17 devises locales, 13 moyens de paiement, 18 schemes EAS, types de facture réduits, MIME non alignés, 119 doublons bruts dans UNIT_CODES ; distinctions VAT category B / A-deviation documentées | Faire le diff exhaustif des listes et définir quelles listes doivent être versionnées / partagées |
| 2027-01-01 | 5 — Unités | Rapprochement de UNIT_CODES avec la règle BR-CL-23 : seuls des codes Rec. 21 non préfixés sont présents pour les unités de paquetage, les codes X requis sont absents ; 119 doublons de clés détectés | Ajouter des tests positifs / négatifs X-prefixed et reconstruire la liste source avant modification |
| 2027-01-01 | 6 — Règles BR | Vérification des pages Peppol 3.0 : BR-CO-18 à 24 et BR-CO-26 détaillées ; BR-CO-19 exige BT-73 ou BT-74 ; BT-8 ne remplace pas ces dates ; BR-29/30 sont les contrôles d'ordre de dates ; corrections aux références BR-31..44 | Continuer le registre des règles de TVA par catégorie, des montants décimaux et des dépendances conditionnelles |
| 2027-01-01 | 6 — TVA catégories | Vérification des règles de catégories : BR-E-10, BR-AE-10, BR-IC-10, BR-G-10, BR-O-10 et interdictions BR-S-10, BR-Z-10, BR-AF-10, BR-AG-10 ; BR-CL-17 inclut aussi B avec BR-B-01/02 | Compléter les règles catégorielles restantes et rapprocher les taux / bases calculés avec le Schematron officiel |
| 2027-01-01 | 6 — TVA par catégorie | Règles représentatives S/Z/E/AE/K/G/O/L/M/B inventoriées ; défaut d'export Percent catégorie O confirmé dans trois contextes ; règles d'exclusivité O-11 à O-14 et contraintes IC identifiées | Vérifier les règles catégorie-par-catégorie restantes et relever les méthodes PHP exactes pour chaque contrôle manquant |
| 2027-01-01 | 5 / 6 — Décimales | BR-DEC-01/02/05/06/09-20/23-28 transcrites ; Amount vs Unit Price Amount / Percentage / Quantity distingués ; arrondis à la construction, contrôles lenient et formatage XML audités ; PriceAmount, VAT rates et MultiplierFactorNumeric tronqués à 2 décimales | Définir les tests et stratégie de validation pré-cast ; aucune correction PHP dans cette PR |
| 2027-01-01 | 0 à 7 — Synthèse de la passe | Sections 10–11.14 complétées avec inventaire du tree, cartographies, règles principales, catégories TVA, code lists, contrôle XSD/Schematron et précision décimale ; PR toujours documentaire | Reprendre par le mapping détaillé leaf-by-leaf et la vérification des règles / attributs contre le référentiel 3.0.22-hotfix |
| 2027-01-01 | 2 à 4 — Tax / Totaux | Correspondance détaillée TaxTotal / TaxSubtotal / LegalMonetaryTotal avec import et export ajoutée en 11.15 ; BT-107 / BT-108 non chargés / comparés, BT-114 absent, BT-6 / BT-111 non gérés, Percent / currencyID / TaxScheme à contrôler | Continuer le mapping détaillé des autres groupes et attributs avec les mêmes colonnes |










---

## 9. Références
- cac:TaxTotal — cardinalité, TaxAmount et TaxSubtotal : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/
- cac:TaxSubtotal — taxable amount / tax amount / TaxCategory : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/cac-TaxSubtotal/
- cac:LegalMonetaryTotal — BT-106 à BT-115 : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-LegalMonetaryTotal/
- BR-CO-18 — at least one VAT breakdown : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-18/
- BR-CO-16 — payable amount formula, including rounding amount: https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-16/
- Peppol BIS §7.2 — sémantique des types Amount, Unit Price Amount, Percentage et Quantity : https://docs.peppol.eu/poacc/billing/3.0/bis/
- Peppol BIS §9 — arrondis comptables et montant net de ligne : https://docs.peppol.eu/poacc/billing/3.0/bis/
- Peppol BIS §10.2.2 — calcul du montant net de ligne et arrondi séparé : https://docs.peppol.eu/poacc/billing/3.0/bis/
- BR-DEC-01/02/05/06/09-20/23-28 — limites de deux décimales sur les Amount ciblés : https://docs.peppol.eu/poacc/billing/3.0/bis/ (section 16.2.1, règles BR-DEC).
- BR-S-05 à BR-S-10 — taux, bases, taxe et motif pour la catégorie S : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-Z-05 à BR-Z-10 — taux nul, taxe et motif pour la catégorie Z : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-E-05 à BR-E-10 — taux nul, taxe et motif pour la catégorie E : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-AE-05 à BR-AE-10 — reverse charge : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-G-05 à BR-G-10 — export outside EU : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-O-05 à BR-O-14 — not subject to VAT, absence de taux et exclusivité : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-IC-11 / BR-IC-12 — date / période et pays de livraison requis pour intra-community supply : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- BR-CL-17 — codes des catégories TVA (inclut B) : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CL-17/
- BR-B-01 — catégorie B réservée aux factures domestiques italiennes : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-B-01/
- BR-B-02 — catégorie B incompatible avec le taux standard S dans la même facture : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-B-02/
- BR-CO-18 — présence d'au moins un VAT Breakdown : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-18/
- BR-CO-19 — présence des dates de période ou BT-8 seul : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-19/
- BR-CO-20 — présence d'une date de période de ligne : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-20/
- BR-CO-21 / BR-CO-22 — raison de remise / majoration document : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-21/
- BR-CO-23 / BR-CO-24 — raison de remise / majoration de ligne : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-23/
- BR-CO-26 — identification du Seller : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-26/
- BR-29 / BR-30 — cohérence des dates de période : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- Peppol BIS Billing version 3.0.22, notamment chapitre 12 Code lists : https://docs.peppol.eu/poacc/billing/3.0/bis/
- ISO 4217 code list du profil Peppol : https://docs.peppol.eu/poacc/billing/3.0/codelist/ISO4217/
- UNCL 5305 VAT categories : https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL5305/
- UNCL 4461 payment means : https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL4461/
- Electronic Address Scheme : https://docs.peppol.eu/poacc/billing/3.0/codelist/eas/
- Release notes Peppol BIS Billing (deltas 3.0.20 / 3.0.21 / 3.0.22-hotfix) : https://docs.peppol.eu/poacc/billing/3.0/release-notes/
- PEPPOL-EN16931-P0112 — restrictions de pays sur 326 / 384 / 389 : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-peppol/PEPPOL-EN16931-P0112/
- Unit of measure : UNECE Recommendation 20 rev. 11 et Recommendation 21 préfixée X, chapitre 11.11 / 12.1.5 : https://docs.peppol.eu/poacc/billing/3.0/bis/
- BR-AF-10 — VAT exemption reason interdit pour IGIC (catégorie L) : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-AF-10/
- BR-AG-10 — VAT exemption reason interdit pour IPSI (catégorie M) : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-AG-10/
- BR-CO-25 — retrait annoncé dans les artefacts EN 16931 1.3.16 de la release 3.0.21 (baseline reprise en 3.0.22-hotfix) : https://docs.peppol.eu/poacc/billing/3.0/release-notes/.
- BT-120 — VAT exemption reason text (November 2026 release): https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/cac-TaxSubtotal/cac-TaxCategory/cbc-TaxExemptionReason/
- BT-121 — VAT exemption reason code / VATEX (November 2026 release): https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/cac-TaxSubtotal/cac-TaxCategory/cbc-TaxExemptionReasonCode/
- Règles VAT exemption (BR-CL-22, BR-S-10, BR-Z-10, BR-E-10, BR-AE-10, BR-IC-10, BR-G-10, BR-O-10): https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- Règles globales EN 16931 : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/ (tenir compte de la baseline 1.3.16 publiée en 3.0.21 et du hotfix P0112 de 3.0.22).
- PEPPOL-EN16931-R003 — buyer reference ou purchase order obligatoire : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-peppol/PEPPOL-EN16931-R003/
- PEPPOL-EN16931-R010 / R020 — endpoints électroniques Buyer / Seller : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-peppol/
- BR-CO-13 — formule du total HT : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-13/
- BR-CO-17 — montant TVA par ventilation : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-17/
- BR-CO-23 / BR-CO-24 — raisons des remises et majorations de ligne : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-23/
- PEPPOL-EN16931-R003 — buyer reference ou commande : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-peppol/PEPPOL-EN16931-R003/
- BR-CO-25 — règle retirée dans la baseline 1.3.16 : voir les release notes officielles Peppol BIS Billing 3.0, section 3.0.21 : https://docs.peppol.eu/poacc/billing/3.0/release-notes/.
- BR-CO-26 — identifiant vendeur requis : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CO-26/
- Détails du groupe Seller Party : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-AccountingSupplierParty/cac-Party/
- Détails du groupe Buyer Party : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-AccountingCustomerParty/cac-Party/
- Adresse postale Seller : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-AccountingSupplierParty/cac-Party/cac-PostalAddress/
- Ligne de facture : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/
- Article : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/cac-Item/
- Prix : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/cac-Price/
- Remise / majoration de ligne (BG-27 / BG-28) : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/cac-AllowanceCharge/
- Référence comptable acheteur au niveau ligne (BT-133) : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/cbc-AccountingCost/
- Moyens de paiement : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-PaymentMeans/
- Règles des remises / majorations de ligne BR-CO-23 / BR-CO-24 : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/

- Peppol BIS Billing 3.0.22-hotfix — release notes : https://docs.peppol.eu/poacc/billing/3.0/release-notes/
- Tree UBL Invoice (page publiée sous « May 2026 Release ») : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/
- OpenPeppol — dates de publication et d'application : https://peppol.org/documentation/technical-documentation/post-award-documentation/
- Règles EN 16931 liées à UBL : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- Détails du groupe cac:PaymentMeans : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-PaymentMeans/
- Détails du groupe cac:BillingReference : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-BillingReference/
- Détails de TaxTotal / TaxSubtotal : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/
- Détails de LegalMonetaryTotal : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-LegalMonetaryTotal/
- Détails de InvoiceLine / Item / Price : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/
- Documentation des listes de codes : chapitre 12 de la spécification Peppol BIS ci-dessus.
- Schémas UBL et namespaces : chapitre 14 de la spécification Peppol BIS ci-dessus.



---

## 10. Inventaire structurel du tree Invoice (première passe)

**Source :** https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/  
**Libellé affiché par la documentation :** Peppol BIS Billing 3.0 — May 2026 Release.  
**Date de consultation :** 2027-01-01.

Les cardinalités ci-dessous sont celles du tree Peppol. La cardinalité d'un enfant est toujours à lire dans le contexte de la présence du parent. Les symboles M/O de la page servent à décrire des attributs et ne sont pas convertis en cardinalités.

### 10.1 Éléments enfants directs de ubl:Invoice

L'ordre ci-dessous suit l'ordre présenté par le tree. Cet ordre est également à vérifier dans l'exporteur, car un document conforme à UBL ne peut pas toujours déplacer librement les éléments.

| Cardinalité | Élément | BT/BG principalement associé | Remarque |
|---:|---|---|---|
| 1..1 | cbc:CustomizationID | BT-24 | Specification identifier |
| 1..1 | cbc:ProfileID | BT-23 | Business process type |
| 1..1 | cbc:ID | BT-1 | Invoice number |
| 1..1 | cbc:IssueDate | BT-2 | Invoice issue date |
| 0..1 | cbc:DueDate | BT-9 | Payment due date |
| 1..1 | cbc:InvoiceTypeCode | BT-3 | Invoice type code |
| 0..1 | cbc:Note | BT-22 | Non répétable, sauf cas particulier lorsque vendeur et acheteur sont allemands |
| 0..1 | cbc:TaxPointDate | BT-7 | VAT point date |
| 1..1 | cbc:DocumentCurrencyCode | BT-5 | Invoice currency code |
| 0..1 | cbc:TaxCurrencyCode | BT-6 | VAT accounting currency code |
| 0..1 | cbc:AccountingCost | BT-19 | Buyer accounting reference |
| 0..1 | cbc:BuyerReference | BT-10 | Buyer reference |
| 0..1 | cac:InvoicePeriod | BG-14 | Période de facturation |
| 0..1 | cac:OrderReference | BT-13 / BT-14 | Purchase order / sales order |
| 0..n | cac:BillingReference | BG-3 | Une ou plusieurs factures précédentes |
| 0..1 | cac:DespatchDocumentReference | BT-16 | Despatch advice reference |
| 0..1 | cac:ReceiptDocumentReference | BT-15 | Receiving advice reference |
| 0..1 | cac:OriginatorDocumentReference | BT-17 | Tender or lot reference |
| 0..1 | cac:ContractDocumentReference | BT-12 | Contract reference |
| 0..n | cac:AdditionalDocumentReference | BG-24 | Supporting documents / invoiced object identifier |
| 0..1 | cac:ProjectReference | BT-11 | Project reference |
| 1..1 | cac:AccountingSupplierParty | BG-4 | Seller |
| 1..1 | cac:AccountingCustomerParty | BG-7 | Buyer |
| 0..1 | cac:PayeeParty | BG-10 | Payee, si différent du seller |
| 0..1 | cac:TaxRepresentativeParty | BG-11 | Seller tax representative |
| 0..1 | cac:Delivery | BG-13 | Delivery information |
| 0..n | cac:PaymentMeans | BG-16 | Plusieurs moyens / instructions de paiement possibles |
| 0..1 | cac:PaymentTerms | BT-20 | Payment terms |
| 0..n | cac:AllowanceCharge | BG-20 / BG-21 | Remises et majorations au niveau document |
| 1..2 | cac:TaxTotal | BT-110 / BT-111 | Deux occurrences conditionnelles si BT-6 est fourni |
| 1..1 | cac:LegalMonetaryTotal | BG-22 | Document totals |
| 1..n | cac:InvoiceLine | BG-25 | Au moins une ligne |

### 10.2 Références, périodes et documents joints

| Groupe / chemin | Cardinalité | Enfants directs et cardinalités | Informations à préserver |
|---|---:|---|---|
| cac:InvoicePeriod | 0..1 | cbc:StartDate 0..1 ; cbc:EndDate 0..1 ; cbc:DescriptionCode 0..1 | Le groupe doit contenir au moins StartDate ou EndDate ; DescriptionCode correspond à BT-8 (VAT point date code) et ne doit pas être présent avec BT-7/cbc:TaxPointDate (BR-CO-03) |
| cac:OrderReference | 0..1 | cbc:ID 1..1 ; cbc:SalesOrderID 0..1 | Si la sales order existe sans purchase order, ID doit contenir la sentinelle NA |
| cac:BillingReference | 0..n | cac:InvoiceDocumentReference 1..1 | Le groupe peut être répété pour plusieurs factures précédentes |
| cac:BillingReference/cac:InvoiceDocumentReference | 1..1 dans chaque groupe | cbc:ID 1..1 ; cbc:IssueDate 0..1 | Date nécessaire lorsque l'identifiant précédent n'est pas unique |
| cac:DespatchDocumentReference | 0..1 | cbc:ID 1..1 | ID obligatoire quand le groupe est présent |
| cac:ReceiptDocumentReference | 0..1 | cbc:ID 1..1 | ID obligatoire quand le groupe est présent |
| cac:OriginatorDocumentReference | 0..1 | cbc:ID 1..1 | Tender / lot ; élément distinct de la référence de contrat |
| cac:ContractDocumentReference | 0..1 | cbc:ID 1..1 | ID obligatoire quand le groupe est présent |
| cac:ProjectReference | 0..1 | cbc:ID 1..1 | ID obligatoire quand le groupe est présent |
| cac:AdditionalDocumentReference | 0..n | cbc:ID 1..1 ; @schemeID optionnel ; cbc:DocumentTypeCode 0..1 ; cbc:DocumentDescription 0..1 ; cac:Attachment 0..1 ; cac:ExternalReference 0..1 | Le groupe couvre un identifiant d'objet, une pièce jointe embarquée ou une référence externe |
| cac:AdditionalDocumentReference/cac:Attachment | 0..1 | cbc:EmbeddedDocumentBinaryObject 0..1 | @mimeCode et @filename obligatoires si l'objet binaire est présent |
| cac:AdditionalDocumentReference/cac:ExternalReference | 0..1 | cbc:URI 1..1 | URL d'un document externe ; ne pas la confondre avec un fichier embarqué |

### 10.3 Parties : vendeur et acheteur

Les deux groupes contiennent un cac:Party obligatoire. Le tree a une structure proche pour les deux parties, mais certaines cardinalités diffèrent.

| Chemin sous cac:Party | Seller | Buyer | Enfants / attributs |
|---|---:|---:|---|
| cbc:EndpointID | 1..1 | 1..1 | @schemeID obligatoire |
| cac:PartyIdentification | 0..n | 0..1 | cbc:ID 1..1 ; @schemeID optionnel |
| cac:PartyName | 0..1 | 0..1 | cbc:Name 1..1 |
| cac:PostalAddress | 1..1 | 1..1 | Structure d'adresse détaillée ci-dessous |
| cac:PartyTaxScheme | 0..2 | 0..1 | cbc:CompanyID 1..1 ; cac:TaxScheme 1..1 contenant cbc:ID 1..1 |
| cac:PartyLegalEntity | 1..1 | 1..1 | cbc:RegistrationName 1..1 ; cbc:CompanyID 0..1 avec @schemeID optionnel ; cbc:CompanyLegalForm 0..1 pour Seller |
| cac:Contact | 0..1 | 0..1 | cbc:Name 0..1 ; cbc:Telephone 0..1 ; cbc:ElectronicMail 0..1 |

Structure de cac:PostalAddress (Seller BT-35 à BT-40, Buyer BT-50 à BT-55) :

- cbc:StreetName : 0..1
- cbc:AdditionalStreetName : 0..1
- cbc:CityName : 0..1
- cbc:PostalZone : 0..1
- cbc:CountrySubentity : 0..1
- cac:AddressLine : 0..1, contenant cbc:Line 1..1
- cac:Country : 1..1, contenant cbc:IdentificationCode 1..1

Points d'attention :
- les sous-éléments de l'adresse sont individuellement optionnels dans le tree ; les obligations métier sont exprimées par les règles de validation et le droit applicable ;
- Seller PartyTaxScheme peut contenir jusqu'à deux identifiants fiscaux, alors que le modèle actuel n'en expose qu'un ;
- PartyIdentification est répétable pour le Seller ;
- la trading name (PartyName) et la legal registration name (PartyLegalEntity/RegistrationName) sont deux notions distinctes.

### 10.4 Payee, représentant fiscal et livraison

**Payee — cac:PayeeParty 0..1**
- cac:PartyIdentification 0..1 : cbc:ID 1..1 ; @schemeID optionnel ;
- cac:PartyName 1..1 : cbc:Name 1..1 ;
- cac:PartyLegalEntity 0..1 : cbc:CompanyID 1..1 ; @schemeID optionnel.

**Représentant fiscal — cac:TaxRepresentativeParty 0..1**
- cac:PartyName 1..1 : cbc:Name 1..1 ;
- cac:PostalAddress 1..1 : mêmes composantes d'adresse que ci-dessus ;
- cac:PartyTaxScheme 1..1 : cbc:CompanyID 1..1 et cac:TaxScheme 1..1 avec cbc:ID 1..1.

**Livraison — cac:Delivery 0..1**
- cbc:ActualDeliveryDate 0..1 ;
- cac:DeliveryLocation 0..1 : cbc:ID 0..1 et @schemeID optionnel ; cac:Address 0..1 avec structure d'adresse ;
- cac:DeliveryParty 0..1 : cac:PartyName 1..1 avec cbc:Name 1..1.

### 10.5 Moyens et conditions de paiement

**cac:PaymentMeans 0..n — BG-16**
- cbc:PaymentMeansCode 1..1 ; attribut @name optionnel ;
- cbc:PaymentID 0..1 ;
- cac:CardAccount 0..1 : cbc:PrimaryAccountNumberID 1..1 ; cbc:NetworkID 1..1 (élément syntaxique) ; cbc:HolderName 0..1 ;
- cac:PayeeFinancialAccount 0..1 : cbc:ID 1..1 ; cbc:Name 0..1 ; cac:FinancialInstitutionBranch 0..1 avec cbc:ID 1..1 ;
- cac:PaymentMandate 0..1 : cbc:ID 0..1 ; cac:PayerFinancialAccount 0..1 avec cbc:ID 1..1.

**cac:PaymentTerms 0..1**
- cbc:Note 1..1, qui porte BT-20.

La répétabilité de PaymentMeans est importante : le modèle ne doit pas limiter arbitrairement une facture à un seul moyen de paiement si la bibliothèque prétend couvrir le tree complet.

### 10.6 Remises et majorations

**cac:AllowanceCharge 0..n — groupes BG-20 / BG-21 au niveau document**
- cbc:ChargeIndicator 1..1 ;
- cbc:AllowanceChargeReasonCode 0..1 ;
- cbc:AllowanceChargeReason 0..1 ;
- cbc:MultiplierFactorNumeric 0..1 ;
- cbc:Amount 1..1 avec @currencyID obligatoire ;
- cbc:BaseAmount 0..1 avec @currencyID obligatoire si présent ;
- cac:TaxCategory 1..1 : cbc:ID 1..1 ; cbc:Percent 0..1 ; cac:TaxScheme 1..1 avec cbc:ID 1..1.

La structure de remise / majoration au niveau ligne est similaire, mais rattachée à chaque InvoiceLine (BG-27 / BG-28 selon le mapping métier) et peut être répétée 0..n. La remise de prix dans cac:Price est un autre objet AllowanceCharge, avec ChargeIndicator fixé à false.

### 10.7 TVA et totaux

**cac:TaxTotal 1..2**
- cbc:TaxAmount 1..1 avec @currencyID obligatoire ;
- cac:TaxSubtotal 0..n.

Si BT-6 (TaxCurrencyCode) est utilisé, le tree précise qu'il faut deux TaxTotal : un avec les ventilations et un second sans TaxSubtotal, qui porte BT-111 en devise comptable. C'est la raison pour laquelle la correction historique « un seul TaxTotal » ne doit pas être interprétée comme une règle universelle sans cette condition.

**cac:TaxSubtotal 0..n — BG-23**
- cbc:TaxableAmount 1..1 avec @currencyID obligatoire ;
- cbc:TaxAmount 1..1 avec @currencyID obligatoire ;
- cac:TaxCategory 1..1 :
  - cbc:ID 1..1 ;
  - cbc:Percent 0..1 ;
  - cbc:TaxExemptionReasonCode 0..1 ;
  - cbc:TaxExemptionReason 0..1 ;
  - cac:TaxScheme 1..1 avec cbc:ID 1..1.

**cac:LegalMonetaryTotal 1..1 — BG-22**
- cbc:LineExtensionAmount 1..1 avec @currencyID obligatoire ;
- cbc:TaxExclusiveAmount 1..1 avec @currencyID obligatoire ;
- cbc:TaxInclusiveAmount 1..1 avec @currencyID obligatoire ;
- cbc:AllowanceTotalAmount 0..1 avec @currencyID obligatoire si présent ;
- cbc:ChargeTotalAmount 0..1 avec @currencyID obligatoire si présent ;
- cbc:PrepaidAmount 0..1 avec @currencyID obligatoire si présent ;
- cbc:PayableRoundingAmount 0..1 avec @currencyID obligatoire si présent ;
- cbc:PayableAmount 1..1 avec @currencyID obligatoire.

### 10.8 Lignes de facture, article et prix

**cac:InvoiceLine 1..n — BG-25**
- cbc:ID 1..1 ;
- cbc:Note 0..1 ;
- cbc:InvoicedQuantity 1..1 avec @unitCode obligatoire ;
- cbc:LineExtensionAmount 1..1 avec @currencyID obligatoire ;
- cbc:AccountingCost 0..1 ;
- cac:InvoicePeriod 0..1 : cbc:StartDate 0..1 ; cbc:EndDate 0..1 ;
- cac:OrderLineReference 0..1 : cbc:LineID 1..1 ;
- cac:DocumentReference 0..1 : cbc:ID 1..1 avec @schemeID optionnel ; cbc:DocumentTypeCode 1..1 (code 130 dans le cas de l'invoiced object identifier) ;
- cac:AllowanceCharge 0..n : mêmes principaux enfants qu'au niveau document, montants avec @currencyID obligatoire ;
- cac:Item 1..1 ;
- cac:Price 1..1.

**cac:Item — BG-31**
- cbc:Description 0..1 ;
- cbc:Name 1..1 ;
- cac:BuyersItemIdentification 0..1 : cbc:ID 1..1 ;
- cac:SellersItemIdentification 0..1 : cbc:ID 1..1 ;
- cac:StandardItemIdentification 0..1 : cbc:ID 1..1 avec @schemeID obligatoire ;
- cac:OriginCountry 0..1 : cbc:IdentificationCode 1..1 ;
- cac:CommodityClassification 0..n : cbc:ItemClassificationCode 1..1 avec @listID obligatoire et @listVersionID optionnel ;
- cac:ClassifiedTaxCategory 1..1 : cbc:ID 1..1 ; cbc:Percent 0..1 ; cac:TaxScheme 1..1 avec cbc:ID 1..1 ;
- cac:AdditionalItemProperty 0..n : cbc:Name 1..1 ; cbc:Value 1..1.

**cac:Price — BG-29**
- cbc:PriceAmount 1..1 avec @currencyID obligatoire ;
- cbc:BaseQuantity 0..1 avec @unitCode optionnel ;
- cac:AllowanceCharge 0..1 (price discount) : cbc:ChargeIndicator 1..1 fixé à false ; cbc:Amount 1..1 avec @currencyID obligatoire ; cbc:BaseAmount 0..1 avec @currencyID obligatoire.

### 10.9 Premières implications de cardinalité

Les cardinalités qui doivent être explicitement testées dans PHPPeppol sont notamment :

- BillingReference : 0..n, alors que le modèle actuel conserve une seule référence de facture précédente ;
- PaymentMeans : 0..n, alors que le modèle expose un seul PaymentInfo ;
- TaxTotal : 1..2, avec la condition liée à BT-6 ;
- InvoiceLine : 1..n, pris en charge par une collection ;
- AdditionalDocumentReference : 0..n, pris en charge pour les documents attachés, mais pas pour toutes les formes (URL externe / identifiants complets) ;
- CommodityClassification : 0..n, alors que InvoiceLine ne contient qu'un seul code de classification ;
- AdditionalItemProperty : 0..n, sans propriété correspondante dans InvoiceLine ;
- Seller PartyIdentification : 0..n, alors que Party ne possède pas une collection d'identifiants.

---

## 11. Première cartographie du modèle, de l'import et de l'export

Cette section est une première passe issue de la lecture du code. Elle ne remplace pas encore la matrice ligne par ligne. « Présent » signifie qu'une partie du chemin existe ; cela ne signifie pas automatiquement que toutes les cardinalités, attributs et conditions sont couverts ou testés.

| Domaine | Modèle PHP | Import XML | Export XML | État provisoire / constat |
|---|---|---|---|---|
| Numéro, date, type, devise (BT-1/2/3/5) | InvoiceBase | Constructeur depuis les valeurs racine | Oui | Présent ; validation et attributs à vérifier |
| CustomizationID / ProfileID (BT-24/23) | Pas de propriété dans InvoiceBase | Pas conservés | Valeurs configurées par XmlExporter | Partiel : export paramétré, pas de round-trip fidèle |
| DueDate, Note, BuyerReference, AccountingCost en-tête | Propriétés InvoiceBase | Oui pour plusieurs champs | Oui pour plusieurs champs | Présent, mais vérifier les cas vides / répétitions / conditions |
| TaxPointDate (BT-7) et TaxCurrencyCode (BT-6) | Absents | Non lus ; éléments non listés dans knownInvoiceElements | Non exportés | Absent |
| InvoicePeriod (BG-14) | Dates StartDate / EndDate | Oui | Oui | Partiel : DescriptionCode / BT-8 absent |
| OrderReference | Deux références scalaires | Premier groupe lu | Un groupe exporté | Présent pour 0..1 ; condition de ID = NA à tester |
| BillingReference (BG-3) | Un numéro + une date | Première référence lue | Une référence exportée | Partiel : tree autorise 0..n |
| OriginatorDocumentReference (BT-17) | Absent | Non lu ; élément absent de la liste connue racine | Non exporté | Absent |
| Despatch / Receipt / Contract / Project references | Champs scalaires | Oui | Oui | Présent pour ces groupes à occurrence unique |
| AdditionalDocumentReference (BG-24) | Tableau AttachedDocument | Embarqué uniquement ; les références externes sont ignorées | Embarqué uniquement | Partiel : ID / schemeID / ExternalReference et DocumentTypeCode à préserver |
| Seller / Buyer | Party | Champs principaux seulement | Champs principaux seulement | Partiel : voir détails ci-dessous |
| Payee / TaxRepresentativeParty | Pas de modèle dédié | Non lus | Non exportés | Absent |
| Adresse | Address | Rue, ville, code postal, pays uniquement | Rue, ville, code postal, pays + AdditionalStreetName | Partiel : CountrySubentity / AddressLine absents |
| Delivery (BG-13) | DeliveryDate uniquement dans InvoiceBase | ActualDeliveryDate uniquement | ActualDeliveryDate uniquement | Partiel : DeliveryLocation, Address et DeliveryParty absents |
| PaymentMeans (BG-16) | Un PaymentInfo | Un bloc et seulement si IBAN trouvé | Un bloc et seulement si IBAN trouvé | Partiel : cardinalité 0..n et comptes / cartes / domiciliations manquants |
| PaymentTerms (BT-20) | paymentTerms | Oui | Oui | Présent ; règles de présence à revoir |
| AllowanceCharge document / ligne | Collections et modèle AllowanceCharge | Oui pour les principaux champs | Oui pour les principaux champs | Présent partiel ; vérifier toutes règles et listes de motifs |
| TaxTotal / TaxSubtotal | totalVatAmount + VatBreakdown | Lit le premier TaxTotal / les sous-totaux directs | Un TaxTotal avec sous-totaux | Partiel : BT-6 / BT-111 non gérés |
| VAT exemption reason | Code uniquement dans VatBreakdown | Code importé ; texte non préservé | Texte reconstruit depuis VATEX | Partiel : BT-120 texte source perdu ; BT-121 code seul conservé |
| LegalMonetaryTotal | Totaux scalaires principaux | Lit les principaux totaux | Émet les principaux totaux | Partiel : PayableRoundingAmount absent |
| InvoiceLine / Item / Price | InvoiceLine riche, mais non exhaustive | Champs principaux et certaines références | Champs principaux et certaines références | Partiel : voir détails ci-dessous |

### 11.1 Parties : pertes et contraintes

- Party ne sépare pas réellement la trading name (PartyName/Name) du nom légal (PartyLegalEntity/RegistrationName) : l'exporteur écrit la même valeur dans les deux et l'importeur lit RegistrationName.
- Seller et Buyer n'ont pas de contact structuré distinct (nom, téléphone et email). Party expose un téléphone, mais l'importeur et l'exporteur actuels ne le chargent / sérialisent pas ; seul l'email est pris en charge dans les chemins examinés.
- Party ne permet qu'un seul vatId et un seul companyId ; les schemes associés aux PartyIdentification et CompanyID ne sont pas préservés.
- L'importeur Seller exige name + vatId et un ensemble street/city/postal/country complet avant de construire Party. Le tree rend plusieurs composants d'adresse individuellement optionnels et autorise des identifiants fiscaux différents ; le code est donc plus restrictif que le profil pour certains cas.
- Le Buyer n'importe pas PartyIdentification ; son companyId est chargé depuis PartyLegalEntity/CompanyID.
- L'exporteur ne représente pas tous les champs d'adresse du tree et ne distingue pas trading name et legal registration name.

### 11.2 Pièces jointes

- Le modèle contient une collection, donc plusieurs documents embarqués sont représentables.
- loadAttachedDocuments ignore tout AdditionalDocumentReference sans EmbeddedDocumentBinaryObject. Une ExternalReference/URI est donc perdue et n'est pas signalée comme anomalie par cette méthode.
- L'exporteur écrit systématiquement cbc:ID = Attachment ; il ne préserve ni l'identifiant source ni son éventuel schemeID.
- AttachedDocument possède documentType et l'importeur le lit, mais addAttachedDocuments n'exporte pas DocumentTypeCode.
- L'exporteur sait produire mimeCode, filename et le binaire Base64 ; l'URI externe reste absente.

### 11.3 Paiement

- InvoiceBase contient un seul PaymentInfo nullable alors que le tree autorise 0..n PaymentMeans.
- L'importeur cherche un IBAN avec getXPathValue (première occurrence) et ignore le bloc si aucun IBAN n'est trouvé ; les paiements par carte ou direct debit ne sont donc pas représentés par ce chemin.
- L'exporteur n'émet PaymentMeans que si PaymentInfo et IBAN sont renseignés.
- CardAccount, PaymentMandate, PayerFinancialAccount et les autres éléments optionnels du tree ne sont pas modélisés dans PaymentInfo.
- Le code BIC dans FinancialInstitutionBranch et l'IBAN dans PayeeFinancialAccount sont des cas particuliers du modèle, et ne couvrent pas toute la structure de PaymentMeans.
- BT-20 (PaymentTerms/Note) est chargé dans loadPaymentInfo() après la vérification d'un IBAN ; une facture qui ne contient que PaymentTerms, ou un PaymentMeans sans IBAN, perd donc les conditions de paiement à l'import.

### 11.4 TVA et totaux

- La propriété importedTotals conserve les principaux totaux de LegalMonetaryTotal et la TVA globale prise depuis le premier TaxTotal.
- loadDeclaredVatBreakdown lit les TaxSubtotal du premier TaxTotal au niveau racine ; c'est cohérent avec le schéma attendu (seul le TaxTotal principal porte les sous-totaux), mais le second TaxTotal BT-111 n'est pas traité.
- VatBreakdown conserve catégorie, taux, base, taxe et code BT-121 ; il ne conserve pas le texte BT-120 original.
- XmlExporter reconstruit le texte BT-120 depuis InvoiceConstants::VAT_EXEMPTION_REASONS, ce qui ne permet pas de round-tripper le texte source BT-120 éventuellement fourni par l'émetteur.
- LegalMonetaryTotal n'a pas de propriété pour PayableRoundingAmount (BT-114).
- Le modèle de taxe actuel est compatible avec le cas standard à un TaxTotal / une devise ; il n'exprime pas encore BT-6 + BT-111.

### 11.5 Lignes, Article et Prix

- InvoiceLine comporte déjà une collection de remises/majorations de ligne et des champs pour note, période, référence de ligne de commande, identifiants seller/buyer, identifiant standard, classification, pays d'origine et identifiant d'objet.
- InvoiceLine ne contient pas de Buyer accounting reference BT-133 (cbc:AccountingCost) au niveau ligne.
- La classification article est stockée dans une seule propriété, alors que CommodityClassification est 0..n ; l'importeur lit la première occurrence uniquement.
- AdditionalItemProperty (nom / valeur, 0..n) n'a pas de représentation dans le modèle, l'import ou l'export.
- listVersionID sur ItemClassificationCode n'est pas stocké ; le listID l'est.
- L'importeur lit Price/BaseQuantity mais divise le prix unitaire par cette quantité de base ; la valeur initiale de BaseQuantity n'est pas stockée. L'exporteur réémet PriceAmount sans BaseQuantity. Le montant économique peut être équivalent dans des cas simples, mais la structure et les valeurs XML ne sont pas conservées.
- La remise de prix dans cac:Price/cac:AllowanceCharge n'est pas importée ; l'exporteur n'émet pas ce groupe. Le modèle permet les AllowanceCharge de ligne (BG-27 pour une remise, BG-28 pour une majoration), mais ce groupe est distinct de la remise de prix de BG-29. Le commentaire de XmlExporter qui ne cite que BG-28 pour toutes les remises/majorations de ligne est donc incomplet.

---


### 11.6 Matrice détaillée initiale des éléments racine

Cette matrice est volontairement limitée aux éléments directs de l'Invoice et à leurs groupes principaux. Elle constitue une première cartographie opérationnelle ; les éléments enfants de chaque groupe et les règles normatives associées restent à détailler.

| Référence | Élément UBL | Modèle PHP | Import XML | Export XML | Validation / tests actuels | État provisoire |
|---|---|---|---|---|---|---|
| BT-24 | cbc:CustomizationID | Pas de propriété InvoiceBase ; valeur configurée sur XmlExporter | Présent dans la liste des éléments connus, mais non conservé | Exporté depuis customizationId | XmlValidationTest::testCustomizationIdPresent vérifie la présence, pas la provenance / valeur importée | Partiel |
| BT-23 | cbc:ProfileID | Pas de propriété InvoiceBase ; valeur configurée sur XmlExporter | Présent dans la liste des éléments connus, mais non conservé | Exporté depuis profileId | XmlValidationTest::testProfileIdPresent vérifie la présence | Partiel |
| BT-1 | cbc:ID | invoiceNumber | Lecture initiale par XPath et constructeur | cbc:ID | testInvoiceNumberPresent ; testRoundTripChampsRacine (BT-1, BT-2, BT-5, BT-9) | Couvert pour l'usage courant ; attributs / contraintes de contenu à approfondir |
| BT-2 | cbc:IssueDate | issueDate | Lecture initiale par XPath et constructeur | cbc:IssueDate | testIssueDateFormatYYYYMMDD ; testRoundTripChampsRacine | Présent ; validation de date dans le constructeur |
| BT-9 | cbc:DueDate | dueDate | loadBasicData() | addDocumentHeader() | Couvert indirectement par les fixtures de round-trip ; cas négatifs / BR exact à compléter | Présent |
| BT-3 | cbc:InvoiceTypeCode | invoiceTypeCode | Lecture initiale par XPath et constructeur | addDocumentHeader() | Pas de test métier dédié identifié | Présent ; liste de codes à vérifier contre la version cible |
| BT-22 | cbc:Note | invoiceNote | loadBasicData() | addDocumentHeader() | Pas de test dédié identifié | Présent |
| BT-7 | cbc:TaxPointDate | Absent | Non lu ; élément racine non reconnu en lenient | Non exporté | Aucun test identifié | Absent |
| BT-5 | cbc:DocumentCurrencyCode | documentCurrencyCode | Lecture initiale par XPath et constructeur | addDocumentHeader() | Tests de montants contrôlent currencyID, pas la couverture générale de BT-5 | Présent ; liste ISO limitée à auditer |
| BT-6 | cbc:TaxCurrencyCode | Absent | Non lu ; élément racine non reconnu en lenient | Non exporté | Aucun test identifié | Absent |
| BT-19 | cbc:AccountingCost | buyerAccountingReference | loadBasicData() | addDocumentHeader() | Aucun test ciblé identifié | Présent |
| BT-10 | cbc:BuyerReference | buyerReference | loadBasicData() | addDocumentHeader() | testRoundTripReferences | Présent |
| BG-14 | cac:InvoicePeriod | invoicePeriodStartDate / invoicePeriodEndDate | loadBasicData() | addInvoicePeriod() | testRoundTripInvoicePeriod | Partiel : DescriptionCode / BT-8 non modélisé |
| BT-13 / BT-14 | cac:OrderReference | purchaseOrderReference / salesOrderReference | loadBasicData() lit le premier ID et le premier SalesOrderID | addOrderReference() | testRoundTripReferences | Partiel : règle de sentinelle NA à vérifier ; pas d'extension de cardinalité nécessaire dans le tree |
| BG-3 | cac:BillingReference | precedingInvoiceNumber / precedingInvoiceDate, une seule référence | loadBasicData() lit la première occurrence | addPrecedingInvoiceReference() émet une seule occurrence | testRoundTripReferences | Partiel : modèle et import/export ne couvrent pas 0..n |
| BT-16 | cac:DespatchDocumentReference | despatchAdviceReference | loadBasicData() | addReferences() | Aucun test ciblé identifié | Présent pour l'occurrence autorisée |
| BT-15 | cac:ReceiptDocumentReference | receivingAdviceReference | loadBasicData() | addReferences() | Aucun test ciblé identifié | Présent pour l'occurrence autorisée |
| BT-17 | cac:OriginatorDocumentReference | Absent | Non lu et non listé dans knownInvoiceElements | Non exporté | Aucun test identifié | Absent |
| BT-12 | cac:ContractDocumentReference | contractReference | loadBasicData() | addReferences() | testRoundTripReferences | Présent pour l'occurrence autorisée |
| BG-24 | cac:AdditionalDocumentReference | attachedDocuments[] / AttachedDocument | Boucle sur les occurrences, mais uniquement si EmbeddedDocumentBinaryObject présent | Boucle sur les documents embarqués | Pas de test couvrant ExternalReference / URI ou conservation de l'ID | Partiel |
| BT-11 | cac:ProjectReference | projectReference | loadBasicData() | addProjectReference() | testRoundTripReferences | Présent pour l'occurrence autorisée |
| BG-4 | cac:AccountingSupplierParty | seller: Party | loadSeller() avec conditions de présence restrictives | addSellerParty() | Tests seller de XmlValidationTest et testRoundTripCompanyLegalForm | Partiel ; le groupe Party est sous-modélisé |
| BG-7 | cac:AccountingCustomerParty | buyer: Party | loadBuyer() avec conditions de présence restrictives | addBuyerParty() | Tests buyer / seller et testRoundTripCompanyLegalForm | Partiel ; le groupe Party est sous-modélisé |
| BG-10 | cac:PayeeParty | Absent | Non lu | Non exporté | Aucun test identifié | Absent |
| BG-11 | cac:TaxRepresentativeParty | Absent | Non lu | Non exporté | Aucun test identifié | Absent |
| BG-13 | cac:Delivery | deliveryDate seulement | loadBasicData() lit ActualDeliveryDate | addDelivery() émet ActualDeliveryDate | Pas de test dédié identifié | Partiel |
| BG-16 | cac:PaymentMeans | paymentInfo: PaymentInfo unique | loadPaymentInfo() lit le premier PaymentMeans et nécessite un IBAN | addPaymentMeans() émet un seul bloc et nécessite un IBAN | testRoundTripPaiementVirement | Partiel : modèle incompatible avec 0..n et cas carte / mandat absents |
| BT-20 | cac:PaymentTerms/cbc:Note | paymentTerms | loadPaymentInfo() lit le premier PaymentTerms/Note seulement après avoir trouvé un IBAN dans PaymentMeans ; si aucun IBAN n'est présent, la méthode retourne avant de charger BT-20 | addPaymentTerms() | Aucun test PaymentTerms identifié ; l'import ne charge le Note qu'après avoir trouvé un IBAN | Partiel |
| BG-20 / BG-21 | cac:AllowanceCharge document | allowanceCharges[] | loadAllowanceCharges() boucle sur les enfants directs | addAllowanceCharges() boucle sur la collection | testRoundTripRemiseDocument et tests de calcul associés | Présent pour la structure principale ; règles de détails à auditer |
| BT-110 / BT-111 | cac:TaxTotal | totalVatAmount + vatBreakdown[] ; pas de deuxième montant TVA en devise comptable | loadDeclaredTotals() lit le premier TaxAmount ; loadDeclaredVatBreakdown() lit les sous-totaux | addTaxTotals() émet exactement un TaxTotal | testUneSeuleBaliseTaxTotalContientToutesLesVentilations ; tests de round-trip TVA | Présent pour le cas standard ; BT-6 / BT-111 absents |
| BG-23 | cac:TaxTotal/cac:TaxSubtotal | vatBreakdown[] / VatBreakdown | loadDeclaredVatBreakdown() boucle sur les TaxSubtotal du premier TaxTotal | addTaxTotals() boucle sur les ventilations | testUneSeuleBaliseTaxTotalContientToutesLesVentilations ; tests lenient de RoundTripTest | Présent pour les ventilations standards ; texte BT-120 non conservé ; le code BT-121 est conservé |
| BG-22 | cac:LegalMonetaryTotal | Totaux scalaires principaux | loadDeclaredTotals() charge les montants principaux | addMonetaryTotals() exporte les montants principaux | testLegalMonetaryTotalObligatoires, testMontantsAvecCurrencyId, tests de calcul | Partiel : BT-114 PayableRoundingAmount absent |
| BG-25 | cac:InvoiceLine | invoiceLines[] / InvoiceLine | loadInvoiceLines() boucle sur les occurrences | addInvoiceLines() boucle sur les occurrences | Tests lignes de XmlValidationTest et nombreux tests RoundTripTest | Partiel : plusieurs enfants et sous-groupes restent manquants |

**Remarque sur les tests :** les noms cités ci-dessus désignent des tests effectivement présents au moment de la première passe. Ils ne démontrent que leur assertion propre ; par exemple un test de présence de TaxTotal ne démontre ni les cardinalités multi-occurences ni la conformité du groupe complet au schéma.

### 11.7 Lacunes de tests déjà identifiées

Créer ultérieurement des tests ciblés pour au minimum :
- plusieurs BillingReference et ordre de sortie UBL ;
- plusieurs PaymentMeans, et PaymentMeans sans IBAN (carte / mandat) ;
- TaxCurrencyCode + deuxième TaxTotal contenant BT-111 et aucun TaxSubtotal ;
- PayableRoundingAmount BT-114 ;
- TaxPointDate BT-7 et InvoicePeriod/DescriptionCode BT-8 ;
- OriginatorDocumentReference BT-17 ;
- PayeeParty BG-10 et TaxRepresentativeParty BG-11 ;
- PartyIdentification répétables, plusieurs PartyTaxScheme du vendeur, PartyName distinct de RegistrationName, contacts nom/téléphone ;
- adresse avec CountrySubentity et AddressLine ;
- AdditionalDocumentReference avec ExternalReference/URI, ID et DocumentTypeCode préservés ;
- CommodityClassification multiple, listVersionID, AdditionalItemProperty ;
- InvoiceLine/AccountingCost ;
- Price/BaseQuantity différent de 1 et Price/AllowanceCharge discount ;
- conservation du texte d'exonération BT-120 importé ;
- import strict et lenient de champs optionnels non reconnus, en particulier la différence de comportement et la remontée des anomalies.



### 11.8 Détail des parties et des adresses

Les deux groupes de parties partagent une partie de la structure, mais le profil n'a pas exactement les mêmes cardinalités côté vendeur et côté acheteur.

| Élément / BT | Cardinalité tree Seller / Buyer | Modèle PHP | Import XML | Export XML | État / point à vérifier |
|---|---|---|---|---|---|
| EndpointID — BT-34 / BT-49 | 1..1 dans les deux Party ; @schemeID requis | Party.electronicAddress / ElectronicAddress(schemeId, identifier) | loadSeller()/loadBuyer() lisent le premier EndpointID ; schemeID absent est remplacé par 9925 au lieu d'être signalé | addSellerParty()/addBuyerParty() émettent EndpointID et schemeID si l'objet est présent | Présent, mais le défaut 9925 masque un attribut obligatoire manquant ; contrôler la liste EAS/version et l'absence d'EndpointID |
| PartyIdentification — BT-29 / BT-46 | Seller 0..n ; Buyer 0..1 | Pas de collection d'identifiants ; Party.companyId est un scalaire | Non lu par loadSeller()/loadBuyer() | Seller : au plus un PartyIdentification, construit à partir de companyId sans schemeID ; Buyer : non exporté | Partiel ; plusieurs identifiants et leurs schemes sont perdus |
| PartyName — BT-28 / BT-45 | 0..1 dans les deux Party ; Name 1..1 | Pas de propriété de trading name distincte | L'importeur lit PartyLegalEntity/RegistrationName et ignore PartyName/Name | L'exporteur écrit Party.getName() dans PartyName/Name et RegistrationName | Partiel ; trading name et legal registration name sont confondus |
| PostalAddress — BG-5 / BG-8 | 1..1 dans les deux Party | Party.address: Address | loadSeller()/loadBuyer() exigent StreetName, CityName, PostalZone et Country/IdentificationCode ; sinon la partie entière est ignorée | addPostalAddress() émet StreetName, AdditionalStreetName éventuel, CityName, PostalZone et Country | Partiel ; composants supplémentaires absents et constructeur plus strict que le tree |
| PartyTaxScheme — BT-31 / BT-32 / BT-48 | Seller 0..2 ; Buyer 0..1 | Party.vatId, un seul identifiant fiscal | Un seul CompanyID lu dans le premier PartyTaxScheme | Seller : un seul PartyTaxScheme émis même si vatId est null ; Buyer : émis si vatId présent | Partiel ; second identifiant fiscal Seller et distinction VAT / tax registration non représentés |
| PartyLegalEntity — BT-27 / BT-30 / BT-33 ; BT-44 / BT-47 | 1..1 dans les deux Party | Party.name, companyId, companyLegalForm | RegistrationName lu ; CompanyID lu ; CompanyLegalForm seulement côté Seller | RegistrationName émis depuis Party.name ; CompanyID si présent ; CompanyLegalForm côté Seller | Partiel ; RegistrationName est confondu avec le trading name et les schemes de CompanyID ne sont pas conservés |
| Contact — BG-6 / BG-9 ; BT-41 à BT-43 / BT-56 à BT-58 | 0..1 dans les deux Party ; Name, Telephone et ElectronicMail 0..1 | Party.email et Party.telephone ; aucun contactName | loadSeller()/loadBuyer() ne lisent que ElectronicMail | addSellerParty()/addBuyerParty() ne produisent que ElectronicMail | Partiel ; nom du contact et téléphone perdus ; propriété telephone inutilisée dans l'export |

#### Adresse postale : validation réellement appliquée

- Address::__construct() exige StreetName, CityName, PostalZone et CountryCode non vides.
- Address::validate() exige également ces quatre valeurs et valide CountryCode par une expression régulière à deux lettres.
- Le tree présente StreetName, AdditionalStreetName, CityName, PostalZone et CountrySubentity comme des enfants individuellement optionnels, mais exige Country dans le groupe PostalAddress. Les règles Peppol imposent la présence du groupe postal address et d'un Country ; les composants exacts qui suffisent à identifier l'adresse peuvent dépendre des règles légales applicables.
- Le modèle n'a ni CountrySubentity ni cac:AddressLine/cbc:Line. L'importeur ne les lit pas et l'exporteur ne les émet pas.
- La règle de format « deux lettres » ne prouve pas l'appartenance à la liste ISO 3166-1 alpha-2 ni les éventuelles restrictions du profil.
- La validation InvoiceBase appelle Party::validate() sans activer requireVat ni requireElectronicAddress. Ces arguments optionnels existent, mais le chemin de validation de base ne rend donc pas ces deux contrôles obligatoires à lui seul.

#### Parties : tests et règles à ajouter

Les tests présents contrôlent notamment l'existence du nom légal Seller, la présence du EndpointID et de son schemeID à l'export, et l'export de CompanyLegalForm. Ils ne démontrent pas le round-trip des trading names, PartyIdentification, schemes d'identification, contacts complets, deuxième PartyTaxScheme ou des adresses avec CountrySubentity / AddressLine.

Règles officielles à relier dans l'étape 6 :
- BR-08 / BR-09 pour l'adresse Seller et son pays ;
- BR-10 / BR-11 pour l'adresse Buyer et son pays ;
- BR-CO-26 pour la présence d'au moins un identifiant approprié du Seller parmi BT-29, BT-30 et BT-31 ;
- PEPPOL-EN16931-R220 / R225 pour AccountingSupplierParty et son PostalAddress ;
- PEPPOL-EN16931-R210 / R215 pour AccountingCustomerParty et son PostalAddress.

Ces règles ne doivent pas être considérées comme couvertes au seul motif qu'un objet Party est présent ou que son champ name n'est pas vide.

### 11.9 Paiements : structure normative et couverture actuelle

| Élément | Cardinalité et BT/BG | Représentation actuelle | Conclusion |
|---|---|---|---|
| PaymentMeans — BG-16 | 0..n ; PaymentMeansCode BT-81 1..1 ; PaymentID BT-83 0..1 | Un seul PaymentInfo ; paymentMeansCode, paymentReference | Cardinalité non couverte |
| CardAccount — BG-18 | 0..1 ; PrimaryAccountNumberID BT-87, NetworkID syntaxique obligatoire, HolderName BT-88 optionnel | Absent | Paiement par carte non représentable |
| PayeeFinancialAccount — BG-17 | 0..1 ; ID BT-84 1..1, Name BT-85 0..1, FinancialInstitutionBranch/BIC BT-86 optionnel | PaymentInfo.iban et bic | Partiel : Name / attributs de compte et schemes absents |
| PaymentMandate — BG-19 | 0..1 ; ID BT-89 et PayerFinancialAccount | Absent | Prélèvement direct non représentable |
| PaymentTerms — BT-20 | PaymentTerms 0..1 ; Note 1..1 si le groupe est présent | InvoiceBase.paymentTerms | Champ modélisé, mais import conditionné à la présence d'un IBAN dans PaymentMeans |

Le validateur PaymentInfo :
- vérifie que paymentMeansCode appartient à InvoiceConstants::PAYMENT_MEANS_CODES ;
- vérifie le format général IBAN et BIC ;
- signale IBAN manquant pour certains codes de virement, mais son commentaire qualifie le contrôle de « recommandé » ;
- ne valide pas le checksum IBAN, l'existence BIC ou les contraintes contextuelles complètes des groupes BG-17 / BG-18 / BG-19.

La prise en charge actuelle correspond essentiellement à un virement bancaire avec IBAN et éventuellement BIC. Le fait que le code de moyen de paiement soit dans une liste ne suffit pas à valider que la structure de paiement correspondante est présente ni correcte.

### 11.10 Lignes, article, classification et prix : détail des écarts

| Élément / BT-BG | Cardinalité du tree | Modèle PHP | Import / Export | Écart principal |
|---|---:|---|---|---|
| InvoiceLine ID, Note, Quantity, LineExtensionAmount | ID 1..1 ; Note 0..1 ; Quantity 1..1 + @unitCode ; LineExtensionAmount 1..1 + @currencyID | id, lineNote, quantity, unitCode, lineAmount | Import / export principaux présents | Attributs obligatoires à vérifier ; montants et unités ne sont pas validés par XSD dans la CI |
| BT-133 — cbc:AccountingCost | 0..1 | Absent | Non importé ; non exporté | Absent |
| BG-26 — InvoicePeriod | 0..1 ; StartDate et EndDate 0..1 | linePeriodStartDate / linePeriodEndDate | Import / export des deux dates | DescriptionCode non applicable au niveau ligne ; les règles UBL interdisent l'élément à cet endroit |
| BT-132 — OrderLineReference | 0..1 ; LineID 1..1 si présent | orderLineReference | Import / export présents | Présent, testRoundTripLigneNoteEtReference |
| BT-128 — DocumentReference | 0..1 ; ID et DocumentTypeCode requis pour l'invoiced object identifier | invoicedObjectIdentifier | Import du premier ID seulement ; accepte le type 130 ; export avec type 130 fixé | Partiel ; scheme / autres métadonnées et cardinalité non conservés |
| BG-27 / BG-28 — Line Allowance / Charge | 0..n ; ChargeIndicator 1..1 ; Amount 1..1 ; Reason / ReasonCode optionnels individuellement, mais raison ou code exigé par règles | lineAllowanceCharges[] de type AllowanceCharge | Boucle import/export présente | Modèle de valeur présent ; la validation de InvoiceLine ne valide pas récursivement la collection ; les raisons requises selon ChargeIndicator ne sont pas vérifiées |
| BG-31 — Item | 1..1 ; Name 1..1 ; Description 0..1 | name, description | Import / export présents | Trading / legal item name sont corrects ; plusieurs groupes enfants non pris en charge |
| BT-155 / BT-156 — Sellers / Buyers Item ID | chacun 0..1 | sellerItemId / buyerItemId | Import / export présents | Présent |
| BT-157 — Standard item ID | 0..1 ; cbc:ID 1..1 + @schemeID obligatoire | standardItemId / standardItemSchemeId | Premier ID importé ; un ID exporté | Partiel ; répétitions / scheme à vérifier |
| BT-158 — CommodityClassification | 0..n ; ItemClassificationCode 1..1 + @listID obligatoire ; @listVersionID optionnel | Un seul itemClassificationCode / itemClassificationListId | Première occurrence seulement à l'import ; une seule exportée ; listVersionID ignoré | Cardinalité et listVersionID non couverts |
| BT-159 — OriginCountry | 0..1 ; IdentificationCode 1..1 | originCountryCode | Import / export présents | Validation pays à vérifier |
| AdditionalItemProperty | 0..n ; Name 1..1, Value 1..1 | Absent | Non importé ; non exporté | Absent |
| BT-146 — PriceAmount | 1..1 ; @currencyID obligatoire | unitPrice | PriceAmount lu et émis | Présent pour prix simple |
| BaseQuantity | 0..1 ; @unitCode optionnel | Non conservée | Import lu, puis divisé dans unitPrice ; non exporté | Valeur source et round-trip structurel perdus |
| Price/AllowanceCharge — price discount | 0..1 ; ChargeIndicator 1..1 = false | Absent du modèle ; distinct des remises BG-27 | Non importé ; non exporté | Absent |

Note sur la validation : InvoiceLine::validate() vérifie ID, nom, quantité positive, appartenance de unitCode à une liste locale, prix non négatif, catégorie TVA et éventuellement un taux standard dans une liste fournie. Il ne valide pas les attributs XML (currencyID / unitCode), ne vérifie pas toutes les règles de détail de l'Item et n'appelle pas la validation des AllowanceCharge de ligne.

Règles officielles importantes pour les BG-27 / BG-28 :
- BR-CO-23 : une remise de ligne doit avoir une raison ou un code raison ;
- BR-CO-24 : une majoration de ligne doit avoir une raison ou un code raison ;
- la même structure UBL cac:AllowanceCharge représente BG-27 lorsque ChargeIndicator=false et BG-28 lorsque ChargeIndicator=true.



### 11.11 Inventaire initial des validations PHP par rapport aux règles

Cette section distingue quatre comportements qui ne doivent pas être confondus :

- **Calcul** : le code produit une valeur à partir des autres champs.
- **Validation d'objet** : le code vérifie qu'une valeur déjà présente respecte une condition.
- **Comparaison d'import** : le mode lenient compare les valeurs XML déclarées avec un calcul de référence et produit des warnings.
- **Validation normative complète** : le contrôle reproduit effectivement la règle officielle, dans son contexte, avec des tests démontrant le résultat.

| Sujet | Contrôle PHP observé | Règles à comparer | Évaluation initiale |
|---|---|---|---|
| BT-1 / BT-2 / BT-3 / BT-5 | Numéro non vide, date valide, code type et devise recherchés dans des listes locales | BR-01 à BR-05 ; F001 pour les dates ; listes de codes applicables | Contrôles présents mais identifiants BR commentés décalés ; exhaustivité et version des listes à vérifier |
| BT-27 / BT-44 Seller / Buyer name | Party::validate() exige Party.name non vide | BR-06 / BR-07 | Présence du nom vérifiée dans la représentation actuelle, mais le mapping PartyName / RegistrationName reste incomplet |
| BG-5 / BG-8 adresse postale | Address::validate() exige rue, ville, code postal et vérifie deux lettres pour le pays | BR-08 à BR-11, BR-09 / BR-11 country code | Contrôle plus strict que la cardinalité des composants du tree ; pas de validation d'appartenance ISO 3166-1 |
| BT-34 / BT-49 adresse électronique | ElectronicAddress vérifie schemeID dans une liste et identifiant non vide ; Party.validate() peut exiger l'adresse avec un argument | PEPPOL-EN16931-R010 / R020 et règles SchemeID | Validation présente au niveau objet, mais InvoiceBase ne demande pas requireElectronicAddress=true |
| BT-29 / BT-30 / BT-31 identifiants Seller | companyId / vatId peuvent être présents et leur format partiellement contrôlé | BR-CO-26, BR-CL-11, règles nationales d'identification | Absence de règle transversale « au moins un identifiant vendeur » ; pas de schemeID conservé/validé pour tous les identifiants |
| BT-10 / BT-13 référence acheteur ou commande | Champs indépendants, tous deux optionnels | PEPPOL-EN16931-R003 | La condition « au moins l'un des deux » n'est pas validée |
| BT-9 / BT-20 échéance / conditions | Date d'échéance vérifiée si elle est définie ; conditions de paiement champ texte | Pas de BR-CO-25 dans EN 16931 1.3.16 / Peppol 3.0.22 | Pas de contrôle conditionnel attendu pour cette version ; BT-20 est néanmoins perdu dans certains imports sans IBAN (défaut de conservation des données, cf. section 11.6) |
| BG-20 / BG-21 AllowanceCharge document | AllowanceCharge::validate() contrôle montant non négatif, catégorie, présence de base si pourcentage et cohérence base × taux | BR-CO-21 / BR-CO-22 ; BR-31/32/33 et BR-36/37/38 ; BR-DEC-01/02/05/06 | Contrôles métier partiels ; raisons obligatoires et limites décimales non garanties |
| BG-27 / BG-28 AllowanceCharge ligne | InvoiceLine contient une collection, mais InvoiceLine::validate() ne l'inspecte pas | BR-CO-23 / BR-CO-24 ; BR-41 à BR-44 | Les montants et raisons requis ne sont pas validés récursivement ; validation de liste des codes motif également absente |
| BG-23 TaxSubtotal / BT-120 / BT-121 | VatBreakdown stocke le code BT-121 ; le texte BT-120 n'est pas représenté ; l'import ignore TaxExemptionReason et l'export reconstruit le texte | BR-CL-22 ; BR-*-10 selon catégorie | Validation de code seulement dans le setter InvoiceLine ; pas de contrôle général dans VatBreakdown ; règles de présence/interdiction/correspondance incomplètes |
| BT-110 / BT-112 / BT-115 totaux | calculateTotals() calcule TVA globale, TTC et payable ; validate() ne vérifie que taxExclusiveAmount != 0 quand des lignes existent | BR-CO-14 / BR-CO-15 / BR-CO-16 | Les calculs existent, mais validate() ne vérifie pas ces formules sur les valeurs actives |
| BT-109 total HT | calculateTotals() applique somme lignes - remises + majorations ; validate() utilise le code BR-CO-13 pour un simple test sentinelle | BR-CO-10 à BR-CO-13 | Le calcul est présent ; la validation normative de la formule ne l'est pas |
| Totaux lors de l'import lenient | checkImportedTotals() compare plusieurs totaux XML globaux et ventilations aux résultats recalculés | BR-CO-10 à BR-CO-17 selon les champs chargés | Mécanisme de warning utile mais différent d'une validation Schematron ; certains champs (BT-107 / 108, BT-114) ne sont pas chargés individuellement |
| Codes normalisés | validateKeyExists()/validateInList() utilisent InvoiceConstants | Listes de codes du profil 3.0.22-hotfix | Chaque liste doit être comparée à sa source et à sa version ; appartenance à une liste ne prouve pas la cohérence contextuelle |

#### Formules de totaux : calcul vs validation

calculateTotals() applique actuellement :
- BT-106 = somme des montants nets des lignes ;
- BT-109 = BT-106 - BT-107 + BT-108 ;
- BT-117 calculé par ventilation depuis BT-116 × BT-119 / 100, avec arrondi à deux décimales ;
- BT-110 = somme des montants de TVA des ventilations calculées ;
- BT-112 = BT-109 + BT-110 ;
- BT-115 = BT-112 - BT-113.

Mais :
- InvoiceBase::validate() n'effectue pas de contrôle arithmétique complet de ces relations ; il rejette uniquement le cas où taxExclusiveAmount vaut 0 avec des lignes.
- BR-CO-16 prévoit également BT-114 (Payable rounding amount), qui n'est pas modélisé et n'est pas intégré dans calculateTotals().
- checkImportedTotals() vérifie certains montants globaux en lenient, mais ce contrôle n'est pas utilisé comme validateur strict et n'est pas un remplacement de Schematron.
- checkImportedTotals() regroupe ses bases dans vatByRate par catégorie + taux, tandis que calculateTotals() sépare les ventilations par catégorie + taux + motif d'exonération. Pour plusieurs motifs d'exonération à même catégorie / taux, l'arrondi au niveau des groupes peut différer. Ajouter un test de non-régression avec des montants fractionnaires et plusieurs VATEX avant de décider s'il faut harmoniser les deux chemins.
- La comparaison lenient ne charge pas séparément BT-107 et BT-108 déclarés ; elle compare surtout les montants globaux résultants.

#### Règles à considérer pour une implémentation PHP prioritaire

Une fois les mappings confirmés, les premiers contrôles PHP candidats sont :
1. Référence acheteur ou commande présente (PEPPOL-EN16931-R003).
2. EndpointID vendeur et acheteur requis, avec schemeID valide (PEPPOL-EN16931-R010 / R020 et règles SchemeID).
3. Au moins un identifiant vendeur (BR-CO-26), avec validation du schemeID lorsqu'il existe.
4. Compléter la comparaison des code lists à partir de la section 11.13 ; ne pas modifier les constantes avant validation des versions officielles.
5. Raison ou code raison sur chaque AllowanceCharge document et ligne (BR-CO-21 à BR-CO-24).
6. Vérification des relations des totaux actifs, incluant BT-114 lorsque ce champ sera modélisé.
7. Mutual exclusion BT-7 / BT-8, ainsi que code list UNCL2005 du BT-8.
8. Validation de schemeID et des codes/listes à partir de référentiels versionnés et complets.

Ces candidats doivent être testés séparément des validations de confort déjà présentes. Il faudra également décider quelles règles nationales ou dépendantes du pays sont implémentées en PHP et lesquelles restent dans le Schematron officiel.




### 11.11.1 Périodes, remises / majorations et règles BR-CO-18 à BR-CO-26

Les règles ci-dessous ont été vérifiées sur les pages officielles Peppol BIS Billing 3.0 « May 2026 Release », qui fournit le socle normatif repris par la version 3.0.22-hotfix pour ces règles. Elles doivent être rapprochées des changements de version dans le cadre de l'audit final.

| Règle | Exigence normative exacte | Implémentation PHP observée | Évaluation |
|---|---|---|---|
| BR-CO-18 | Une Invoice doit contenir au moins un TaxSubtotal (BG-23) : existence de cac:TaxTotal/cac:TaxSubtotal | InvoiceBase::validate() valide les ventilations présentes mais ne vérifie pas explicitement que la collection en contient au moins une | Contrôle explicite absent. calculateTotals() crée normalement une ventilation par ligne / catégorie, mais cela ne remplace pas une validation des valeurs actives ou importées |
| BR-CO-19 | Si BG-14 est utilisé, BT-73 (StartDate) ou BT-74 (EndDate) doit exister, ou les deux | setInvoicePeriod(?string $startDate, ?string $endDate) accepte null/null ; pas de BT-8 / DescriptionCode dans le modèle ; l'export omet InvoicePeriod si les deux dates sont nulles | La voie d'API actuelle ne produit pas de groupe vide à l'export, mais le modèle accepte un état vide. L'importeur ne lit pas DescriptionCode et ne remonte pas explicitement de warning si le groupe source n'a pas de date ; BT-8 reste perdu |
| BR-CO-20 | Si BG-26 / InvoiceLine/InvoicePeriod est utilisé, BT-134 ou BT-135 doit exister | InvoiceLine::setLinePeriod() accepte null/null ; InvoiceLine::validate() ne contrôle pas les dates de période ; exporteur omet le groupe si les deux dates sont nulles | Pas de contrôle d'objet explicite. L'exporteur évite le groupe vide, mais l'import d'un groupe présent sans date n'est pas conservé comme anomalie dédiée |
| BR-CO-21 | Chaque remise document (BG-20) doit contenir BT-97 ou BT-98, ou les deux | AllowanceCharge::validate() ne contrôle ni reason ni reasonCode | Contrôle absent |
| BR-CO-22 | Chaque majoration document (BG-21) doit contenir BT-104 ou BT-105, ou les deux | Même validateur AllowanceCharge ; aucune obligation de motif | Contrôle absent |
| BR-CO-23 | Chaque remise de ligne (BG-27, ChargeIndicator=false) doit contenir BT-139 ou BT-140, ou les deux | InvoiceLine::validate() n'appelle pas validate() sur lineAllowanceCharges ; AllowanceCharge::validate() n'exige pas de motif | Contrôle absent à deux niveaux : absence de validation récursive et absence de règle dans AllowanceCharge |
| BR-CO-24 | Chaque majoration de ligne (BG-28, ChargeIndicator=true) doit contenir BT-144 ou BT-145, ou les deux | Même absence de validation récursive et d'obligation de motif | Contrôle absent |
| BR-CO-26 | Seller doit avoir au moins un BT-29, BT-30 ou BT-31. Un PartyIdentification avec schemeID=SEPA ne satisfait pas à lui seul la règle | Party expose un companyId et un vatId simples, sans collection d'identifiants / schemes ; InvoiceBase::validate() appelle Party::validate() sans imposer l'un de ces identifiants | Contrôle absent et modèle partiellement insuffisant pour reproduire exactement la condition, notamment l'exception SEPA |

#### Attention aux familles d'identifiants de règles

Les règles BR-CO-21 à BR-CO-24 sont les règles de cohérence communes portant sur l'obligation de motif. Dans le tableau de règles UBL, des règles de cardinalité / présence voisines utilisent aussi les identifiants BR-31 à BR-44 :
- BR-31 / BR-32 : montant et catégorie TVA d'une remise document ;
- BR-33 : motif ou code motif d'une remise document ;
- BR-36 / BR-37 : montant et catégorie TVA d'une majoration document ;
- BR-38 : motif ou code motif d'une majoration document ;
- BR-41 / BR-42 : montant et motif d'une remise de ligne ;
- BR-43 / BR-44 : montant et motif d'une majoration de ligne.

Ne pas transformer ces identifiants en BR-CO-33, etc. : ce sont des familles de règles distinctes dans les tables officielles. L'audit final devra garder les deux références lorsqu'elles sont toutes deux pertinentes, et vérifier leurs tests exacts.

Autres règles de période à rattacher :
- BR-CO-03 : BT-7 (cbc:TaxPointDate) et BT-8 (cac:InvoicePeriod/cbc:DescriptionCode) sont mutuellement exclusifs. Le modèle n'a pas de BT-8 ; vérifier que l'importeur détecte / signale le cas où les deux éléments sont présents.
- BR-29 : si BT-73 et BT-74 sont tous deux présents, BT-74 doit être supérieur ou égal à BT-73. Le setter InvoiceBase vérifie actuellement cette relation.
- BR-30 : si BT-134 et BT-135 sont tous deux présents, BT-135 doit être supérieur ou égal à BT-134. Le setter InvoiceLine vérifie actuellement cette relation, mais sa validation de date est moins stricte que validateDate() (elle ne vérifie pas le round-trip exact du format).

Tests à prévoir :
- BG-14 contenant uniquement DescriptionCode (support futur BT-8) ;
- BG-14 vide importé depuis XML ;
- BG-26 vide importé depuis XML ;
- périodes avec seulement StartDate, seulement EndDate, puis les deux ;
- remise document sans raison, avec raison texte seule, code seul, puis les deux ;
- majoration document dans les mêmes variantes ;
- remise et majoration ligne dans les mêmes variantes, en vérifiant que InvoiceLine::validate() agrège bien les erreurs des enfants ;
- VAT breakdown vide avec des totaux actifs non nuls ;
- Seller avec uniquement PartyIdentification@schemeID=SEPA, puis avec un identifiant éligible BT-29 / BT-30 / BT-31.


### 11.12 Motifs d'exonération TVA : distinction BT-120 / BT-121

Le vocabulaire normatif est le suivant :

- **BT-120 — VAT exemption reason text** : élément cbc:TaxExemptionReason, texte explicatif.
- **BT-121 — VAT exemption reason code** : élément cbc:TaxExemptionReasonCode, code de la liste CEF VATEX.
- Les deux éléments se trouvent sous cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory, et non dans InvoiceLine.
- BR-CL-22 contrôle que le code BT-121 appartienne à la liste CEF VATEX.
- Les règles de catégorie déterminent si un texte ou code est requis, interdit, ou doit exprimer le motif approprié.

Références détaillées :
- BT-120 : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/cac-TaxSubtotal/cac-TaxCategory/cbc-TaxExemptionReason/
- BT-121 : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-TaxTotal/cac-TaxSubtotal/cac-TaxCategory/cbc-TaxExemptionReasonCode/
- BR-CL-22 et les règles de catégorie : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/

#### Comportement PHP observé

1. InvoiceLine::setVatExemptionReason() accepte uniquement les catégories E, AE, K, G, O et vérifie que le code est une clé de InvoiceConstants::VAT_EXEMPTION_REASONS.
2. Ce setter est un helper de construction de ligne ; le modèle stocke le code sur la ligne pour le calcul de la ventilation, mais l'export UBL le place ensuite au niveau TaxSubtotal conformément à Peppol.
3. VatBreakdown ne contient qu'un champ exemptionReason, qui représente le code BT-121. Il n'existe pas de propriété séparée pour le texte BT-120.
4. XmlImporter::loadDeclaredVatBreakdown() lit cbc:TaxExemptionReasonCode, mais ne lit pas cbc:TaxExemptionReason. Un XML qui fournit uniquement BT-120 perd donc cette information au modèle.
5. XmlExporter::addTaxTotals() écrit le code BT-121 lorsqu'il est présent et reconstruit BT-120 à partir de InvoiceConstants::VAT_EXEMPTION_REASONS. Ce texte généré n'est pas le texte original fourni par le système source.
6. VatBreakdown::requiresExemptionReason() retourne true pour E, AE, K, G, O. VatBreakdown::validate() exige donc un code BT-121 pour ces catégories, même si les règles Peppol de base acceptent un code BT-121 ou un texte BT-120. Le modèle est ainsi plus restrictif qu'une facture Peppol valide contenant seulement un texte BT-120.
7. VatBreakdown::validate() ne vérifie pas que BT-121 appartient à la liste VATEX. Le constructeur et setExemptionReason() de VatBreakdown ne font pas non plus ce contrôle. Un code importé invalide peut donc ne pas être détecté par cette validation. Le contrôle de liste est réalisé uniquement par InvoiceLine::setVatExemptionReason() lors de la construction / modification d'une ligne, pas sur les ventilations importées existantes.
8. Le contrôle requiresExemptionReason() ne vérifie pas l'interdiction d'un code ou texte d'exonération pour S (standard), Z (zero rated), L (IGIC) et M (IPSI), ni la correspondance sémantique du code au contexte de catégorie (par exemple VATEX-EU-G pour export). La validation actuelle ne rejette pas non plus une raison attachée à la catégorie B si le modèle était étendu pour la prendre en charge. Ces aspects relèvent des règles BR-S-10, BR-Z-10, BR-AF-10, BR-AG-10, BR-E-10, BR-AE-10, BR-IC-10, BR-G-10, BR-O-10 et BR-CL-22.

#### Version de la liste VATEX : attention à ne pas mélanger 3.0.22 et 3.1.0

L'audit cible Peppol BIS Billing **3.0.22-hotfix**. Les release notes permettent de distinguer les changements :
- **3.0.20 (novembre 2025)** : ajout de VATEX-EU-135-1 à la liste VATEX. Ce code doit donc déjà être présent dans le périmètre actuel 3.0.22.
- **3.0.21 (mai 2026)** : le tableau de changements de listes ne signale aucune modification VATEX.
- **3.0.22-hotfix (octobre 2026)** : seule la règle P0112 relative aux types de facture et aux pays est modifiée ; aucun changement VATEX n'est annoncé.
- **3.1.0 (novembre 2026)** : les release notes prévoient 18 codes VATEX-ES pour l'usage domestique en Espagne ; ces ajouts ne font pas partie de la cible 3.0.22.

Premier comptage du tableau InvoiceConstants::VAT_EXEMPTION_REASONS : **88 codes**, dont VATEX-EU-135-1 et aucun VATEX-ES. La présence de VATEX-EU-135-1 est cohérente avec l'ajout 3.0.20 ; elle ne prouve pas à elle seule que les 88 entrées correspondent exactement à la liste 3.0.22. Le contrôle exhaustif, dans les deux sens, reste à effectuer avant de marquer BR-CL-22 comme complètement couvert. Ne pas ajouter les codes VATEX-ES de 3.1.0 dans ce chantier sans décision explicite de prendre aussi en charge cette version.

Références :
- Release notes BIS Billing 3.0 : https://docs.peppol.eu/poacc/billing/3.0/release-notes/
- Liste VATEX publiée pour le profil 3.0 : https://docs.peppol.eu/poacc/billing/3.0/codelist/vatex/


#### État normatif à refléter dans la matrice

| Règle | Exigence Peppol | Couverture PHP actuelle |
|---|---|---|
| BR-CL-22 | BT-121 doit appartenir à la liste CEF VATEX | Contrôle disponible sur InvoiceLine setter seulement ; pas garanti sur VatBreakdown et valeurs importées |
| BR-S-10 / BR-Z-10 / BR-AF-10 / BR-AG-10 | Aucun BT-120 ni BT-121 pour les catégories S / Z / L (IGIC) / M (IPSI) | Pas de contrôle négatif identifié dans VatBreakdown::validate() pour les ventilations construites ou importées |
| BR-E-10 | Pour catégorie E, BT-120 ou BT-121 requis | Le modèle exige BT-121 uniquement : trop restrictif si BT-120 seul |
| BR-AE-10 / BR-IC-10 / BR-G-10 / BR-O-10 | Le texte ou code doit exprimer le motif correspondant à la catégorie | Pas de validation contextuelle identifiée |
| Round-trip du contenu | Conserver le BT-120 source lorsqu'il est fourni, et le BT-121 lorsqu'il est fourni | BT-121 seulement ; BT-120 source perdu et reconstruit depuis une constante |

#### Catégorie B — Split payment italien (A-deviation)

La liste locale VAT_CATEGORIES ne comprend pas B, mais la liste normative BR-CL-17 inclut explicitement B aux côtés des autres catégories UNCL5305. Le profil a donc un cas d'usage supplémentaire conditionnel, même si B ne figure pas dans la Table 14 générale.

Règles contextuelles :
- **BR-B-01** : une facture contenant la catégorie B doit être domestique italienne ; le test vérifie que les codes pays présents sont IT.
- **BR-B-02** : dès qu'une ligne, remise ou majoration utilise B, aucune ligne, remise ou majoration de la même facture ne peut utiliser S (taux standard).

Comportement PHP actuel :
- InvoiceConstants::VAT_CATEGORIES ne contient pas B.
- InvoiceLine::setVatCategory() rejette donc B.
- AllowanceCharge vérifie également l'appartenance à VAT_CATEGORIES et rejette B.
- Il n'existe pas de validation contextuelle du pays IT ni d'interdiction de mélanger B et S.

Conclusion : B est un cas Peppol autorisé sous condition, pas une simple extension privée à exclure. Le modèle devrait pouvoir le représenter si la bibliothèque vise la couverture de toutes les factures Peppol 3.0.22 ; l'acceptation doit être encadrée par BR-B-01 / BR-B-02. La mise en œuvre doit aussi vérifier comment classifier l'Invoice lorsque des pays multiples sont présents.

Références :
- BR-CL-17 : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-CL-17/
- BR-B-01 : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-B-01/
- BR-B-02 : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/BR-B-02/

Tests futurs à ajouter :
- import / export d'un TaxSubtotal contenant uniquement BT-120 ;
- import / export d'un TaxSubtotal contenant uniquement BT-121 ;
- import / export avec les deux éléments présents ;
- rejet / warning pour BT-121 invalide (BR-CL-22), y compris sur ventilation importée ;
- catégorie S ou Z avec BT-120 / BT-121 présent (BR-S-10 / BR-Z-10) ;
- catégorie E, AE, K, G, O avec motif manquant ;
- catégorie G avec motif code / texte ne correspondant pas à l'export, catégorie K avec motif autre que supply, etc. ;
- vérifier le comportement du mode lenient pour conserver les valeurs sources BT-120 et BT-121 même si elles sont invalides.

La correction éventuelle doit être conçue de façon à préserver le principe d'import lenient : les valeurs déclarées dans le XML restent récupérables, les incohérences deviennent des warnings et aucun texte source n'est remplacé silencieusement.




### 11.12.1 Règles VAT par catégorie : taux, bases, montants et contexte

Les règles par catégorie ne se limitent pas à la présence d'un motif. Elles vérifient également :
- que la catégorie utilisée sur les lignes / allowances / charges apparaît dans le breakdown ;
- que les taux sont strictement positifs, égaux à zéro ou absents selon la catégorie ;
- que la base BT-116 correspond à la somme des lignes et des remises/majorations de cette catégorie et de ce taux ;
- que la taxe BT-117 est nulle ou correspond à la base × taux ;
- que certains identifiants de vendeur/acheteur sont présents ou interdits ;
- que certains groupes ne peuvent pas coexister.

#### Synthèse des règles à traiter

| Catégorie | Règles représentatives | Exigence principale | Couverture PHP actuelle |
|---|---|---|---|
| S — Standard rate | BR-S-01 à BR-S-10 | Breakdown S présent ; identifiant TVA vendeur requis selon les cas ; taux ligne / allowance / charge > 0 ; base et taxe cohérentes ; aucun BT-120 / BT-121 | Pas de vérification transversale du breakdown / base par catégorie dans validate() ; InvoiceLine et AllowanceCharge n'imposent pas rate > 0 ; VatBreakdown n'interdit pas les motifs |
| Z — Zero rated | BR-Z-01 à BR-Z-10 | Breakdown Z présent ; identifiant vendeur requis selon les cas ; taux ligne / allowance / charge = 0 ; base cohérente ; taxe = 0 ; aucun BT-120 / BT-121 | Pas de règle de taux = 0 sur ligne / allowance / charge ; pas de règle de base ; VatBreakdown accepte un taux ou montant TVA cohérent non nul et n'interdit pas les motifs |
| E — Exempt from VAT | BR-E-01 à BR-E-10 | Breakdown E ; exigences d'identification ; taux ligne / allowance / charge = 0 ; base cohérente ; taxe = 0 ; BT-120 ou BT-121 requis | Modèle exige BT-121 uniquement ; taux non nul non interdit sur ligne / allowance / charge / ventilation ; base non vérifiée par catégorie |
| AE — Reverse charge | BR-AE-01 à BR-AE-10 | Breakdown AE ; Seller / Buyer identifiers requis selon les cas ; taux ligne / allowance / charge = 0 ; base cohérente ; taxe = 0 ; texte ou code signifiant reverse charge | Modèle exige BT-121 uniquement ; aucune validation des identifiants Seller/Buyer contextuels ; taux non nul possible |
| K — Intra-community supply | BR-IC-01 à BR-IC-12 | Breakdown K ; identifiants Seller et Buyer ; taux = 0 ; base cohérente ; taxe = 0 ; motif intra-communautaire ; BT-72 ou BG-14 présent ; BT-80 / pays de livraison présent | Modèle exige BT-121 uniquement ; pas de vérification contextuelle des IDs, date / période ou pays de livraison ; le groupe DeliveryLocation / BT-80 n'est pas modélisé |
| G — Export outside EU | BR-G-01 à BR-G-10 | Breakdown G ; Seller VAT ID ou tax representative ; taux = 0 ; base cohérente ; taxe = 0 ; motif export | Modèle exige BT-121 uniquement ; pas de contrôle du tax representative ni des IDs requis ; taux non nul possible |
| O — Not subject to VAT | BR-O-01 à BR-O-14 | Breakdown O unique et exclusif ; taux absent sur ligne / allowance / charge ; taxe = 0 ; motif requis ; pas de certains identifiants TVA vendeur/acheteur ; aucun autre type de catégorie dans la facture | Aucun contrôle de ces contraintes croisées ; l'exporteur émet toujours Percent sur ligne et allowance / charge, ce qui contredit BR-O-05/06/07 ; un breakdown O peut coexister avec d'autres catégories dans le modèle ; l'import de seller actuellement décrit en section 11.8 exige aussi un VAT ID, alors que BR-O-02/03/04 interdisent précisément certains VAT IDs lorsque la catégorie O est utilisée. |
| L — IGIC | BR-AF-10 | Aucun texte ni code d'exonération BT-120 / BT-121 | VatBreakdown ne rejette pas les motifs présents pour L |
| M — IPSI | BR-AG-10 | Aucun texte ni code d'exonération BT-120 / BT-121 | VatBreakdown ne rejette pas les motifs présents pour M |
| B — Split payment | BR-CL-17, BR-B-01, BR-B-02 | Code B accepté par BR-CL-17, mais facture domestique italienne uniquement et aucun mélange avec catégorie S | B rejeté par VAT_CATEGORIES ; les deux règles contextuelles ne sont pas implémentées |

Cette table est un résumé des règles les plus structurantes, pas la liste exhaustive des règles par catégorie. Les règles exactes et leurs conditions doivent rester dans le registre final.

#### Défaut d'export vérifié pour la catégorie O

Le code courant de src/Formats/XmlExporter.php émet systématiquement cbc:Percent dans trois contextes :
- addInvoiceLines() : cac:Item/cac:ClassifiedTaxCategory/cbc:Percent ;
- addAllowanceCharges() : cac:AllowanceCharge/cac:TaxCategory/cbc:Percent ;
- addInvoiceLines() pour chaque allowance / charge de ligne : cac:InvoiceLine/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent.

Or, BR-O-05, BR-O-06 et BR-O-07 exigent explicitement l'absence de Percent dans ces trois contextes lorsque la catégorie est O. La valeur 0.00 ne suffit pas : l'élément doit être absent.

Le modèle stocke vatRate comme float non nullable dans InvoiceLine et AllowanceCharge. Il ne distingue donc pas naturellement un taux égal à zéro d'un élément de taux absent.

Le problème existe également à l'import :
- loadInvoiceLines() lit ClassifiedTaxCategory/Percent avec une valeur de repli 0 lorsqu'il est absent ;
- loadAllowanceCharges() applique également un taux par défaut 0 si TaxCategory/Percent est absent ;
- lors d'un round-trip, addInvoiceLines() et addAllowanceCharges() réémettent systématiquement Percent = 0.00.

Ainsi une facture O conforme (où BT-152 / BT-96 / BT-103 sont absents) est transformée en XML qui contient ces éléments interdits. L'information de présence / absence est perdue par le modèle, pas seulement par l'exporteur.

L'exporteur devra omettre Percent pour la catégorie O dans les trois contextes concernés ; pour un round-trip fidèle, il faut aussi réfléchir à la représentation de l'absence (nullable float ou indicateur de présence) et au comportement du validateur. Ce point doit être couvert par des tests XPath négatifs et des tests de round-trip avant toute correction.

Le TaxSubtotal de catégorie O doit aussi être vérifié contre BR-O-08 / BR-O-09 / BR-O-10 et les règles de cardinalité exclusives BR-O-11 à BR-O-14. Ne pas extrapoler BR-O-05/06/07 à cac:TaxSubtotal sans règle explicite.

#### Calculer les valeurs ne remplace pas leur validation

calculateTotals() construit les ventilations et leurs valeurs à partir du modèle. La méthode validate() vérifie ensuite chaque VatBreakdown individuellement, mais ne reconstitue pas les sommes par catégorie / taux pour vérifier les règles BR-S-08, BR-Z-08, BR-E-08, BR-AE-08, BR-IC-08 et BR-G-08.

checkImportedTotals() compare certains breakdowns XML aux valeurs calculées pendant l'import lenient. Ce mécanisme de warning n'est pas une validation complète de l'objet actif :
- il ne remplace pas les contrôles d'exclusivité O-11 à O-14 ;
- il ne vérifie pas toutes les obligations d'identifiants Seller/Buyer ;
- il ne vérifie pas les taux absents / nuls / strictement positifs par catégorie ;
- le recalcul peut échouer ou être partiel, et le mode lenient doit conserver les valeurs XML déclarées.

#### Cas de test à ajouter plus tard

- Catégorie O sur une ligne : importer un XML sans Item/ClassifiedTaxCategory/Percent, puis vérifier que le round-trip ne crée pas l'élément.
- Catégorie O sur une remise / majoration document : importer sans TaxCategory/Percent puis vérifier l'absence au round-trip.
- Catégorie O sur une remise / majoration de ligne : importer sans TaxCategory/Percent puis vérifier l'absence au round-trip.
- Catégorie O avec BT-120 ou BT-121 absent / présent ; motif requis dans le breakdown.
- Catégorie O avec un deuxième breakdown ou une ligne / allowance / charge non-O : l'export ou validate() doit détecter BR-O-11 à BR-O-14.
- Catégories S, Z, E, AE, K, G avec taux positif / nul selon la règle exacte, sur ligne, allowance et charge.
- Catégories E, AE, K, G, O avec motif code seul, texte seul, les deux, aucun.
- Catégories S, Z, L, M avec BT-120 / BT-121 présents (doivent être rejetés).
- Catégorie B dans facture italienne avec uniquement B, puis B + S, et pays non-IT.
- Catégorie K sans BT-72 / BG-14, puis sans BT-80.
- Catégories AE / G / K avec identifiants Seller/Buyer manquants.
- Import lenient : conserver les valeurs déclarées même si les règles de catégorie échouent, puis signaler les anomalies.


### 11.13 Audit initial des listes de codes et des champs normalisés

**Statut : première comparaison statique effectuée ; ce n'est pas encore une comparaison exhaustive de chaque clé.**

Sources principales : chapitre 12 de Peppol BIS Billing 3.0.22, release notes 3.0.21 / 3.0.22-hotfix, ainsi que les pages de codelist officielles. Il faut prendre garde à la différence entre :
- la liste UN/CEFACT ou ISO de base ;
- le sous-ensemble spécifiquement retenu par Peppol BIS ;
- les restrictions contextuelles (pays, profil, catégorie de TVA, etc.).

Une liste PHP qui contient certains codes officiels n'est pas nécessairement conforme : elle peut omettre des valeurs valides, accepter des valeurs retirées, mélanger deux listes différentes ou ne pas appliquer les restrictions contextuelles.

| Champ / usage | Référence Peppol 3.0.22 | Implémentation PHP actuelle | Contrôle effectué | Premier constat |
|---|---|---|---|---|
| BT-3 — InvoiceTypeCode | Table 10, subset UNTDID 1001 D.16B ; BR-CL-01, P0100/P0101 et P0112 | INVOICE_TYPE_CODES : 6 clés (380, 381, 386, 384, 383, 389) | setInvoiceTypeCode() vérifie uniquement l'appartenance à cette liste | **Sous-ensemble local nettement incomplet et mélange de types Invoice/CreditNote** : Table 10 contient bien plus de types, dont 326 ; 381 est un type de CreditNote (Table 11), pas de facture ; le fait qu'il soit présent dans la constante commune révèle que les sous-ensembles Invoice et CreditNote ne sont pas séparés. Les restrictions P0112 sur 326, 384 et 389 sont contextuelles et ne sont pas contrôlées par cette simple liste. |
| BT-5 / BT-6 et @currencyID | ISO 4217 alpha-3 ; BR-CL-03 / BR-CL-04 / BR-CL-05 | CURRENCY_CODES : 17 valeurs | setDocumentCurrencyCode() vérifie l'appartenance à la liste | **Liste beaucoup trop réduite** : la norme demande le jeu de valeurs ISO 4217 utilisé par le profil, pas une sélection de 17 devises. BGN a été retiré du jeu Peppol en 3.0.21 et reste accepté localement ; HRK est également absent de la liste vérifiée par BR-CL-04 mais reste accepté ; XCG a été ajouté en 3.0.21 mais n'est pas présent localement. Une comparaison complète à la liste de BR-CL-03/04/05 est nécessaire. |
| BT-151 / BT-95 / BT-102 / BT-118 — VAT category | BR-CL-17 / BR-CL-18 ; subset UNCL5305 D.16B ; Table 14 + règles d'exception B | VAT_CATEGORIES : 9 codes locaux (S, Z, E, AE, K, G, O, L, M) ; le code B est absent | InvoiceLine::setVatCategory() et les contrôles d'AllowanceCharge rejettent B | **Couverture partielle** : Table 14 expose les neuf catégories courantes, mais BR-CL-17 autorise également B. Les règles BR-B-01 et BR-B-02 restreignent ce code au contexte d'une facture domestique italienne et interdisent de le mélanger au code S. Le modèle rejette actuellement ce cas Peppol valide ; l'ajout de B doit être accompagné des deux contrôles contextuels, pas d'un simple ajout dans la liste. |
| BT-81 — PaymentMeansCode | BR-CL-16 ; UNCL4461 D.16B, liste complète | PAYMENT_MEANS_CODES : 13 codes | PaymentInfo::setPaymentMeansCode() et validate() contrôlent l'appartenance | **Liste trop réduite** : la liste officielle inclut notamment 69 (Transfer Advice) et 98 (JP, Electronically Recorded Monetary Claims), absents des 13 valeurs locales. Le code 69 a été ajouté aux listes Peppol précédemment ; la table D.16B actuelle contient également 98. La validation rejette donc des codes valides du référentiel. |
| BT-34 / BT-49 — Endpoint schemeID | BR-CL-25 ; CEF Electronic Address Scheme (EAS) | ELECTRONIC_ADDRESS_SCHEMES : 18 codes | ElectronicAddress::setSchemeId() vérifie l'appartenance | **Liste trop réduite et périmée** : l'EAS Peppol comprend bien davantage de codes ; 0037 figure encore dans le tableau PHP alors qu'il a été retiré lors de la release 3.0.21. En conséquence le modèle peut rejeter des schemes valides et accepter un scheme supprimé. EAS est distinct de la liste ICD ISO 6523. |
| BT-130 / BT-149 — unitCode | BR-CL-23 ; UNECE Recommendation 20 rev. 11 (2015) et Recommendation 21 avec préfixe X | UNIT_CODES : 284 entrées textuelles dans le tableau source, mais seulement 165 clés uniques ; UNIT_CODES_SHORT est destiné à l'affichage | InvoiceLine::setUnitCode() contrôle UNIT_CODES | **Écart concret** : le commentaire source annonce Recommendation 20 rev. 16 (2021), alors que Peppol 3.0.22 référence Rec. 20 rev. 11 et les codes Rec. 21 préfixés par X. Le tableau comporte 119 occurrences de clés en doublon (284 déclarations pour 165 clés PHP effectives). Il contient des codes de paquetage Rec. 21 non préfixés (ex. BX, PK, PX, BG) et ne contient aucun des codes préfixés attendus testés (XBG, XBX, XCT, XCY, XBA, XPK, XPX, XRL, XSA, XST). Le code PHP accepte donc certains codes sous leur forme non conforme et rejette les formes Peppol préfixées. UNIT_CODES_SHORT est utilisé pour l'affichage compact par InvoiceHtmlRenderer, pas pour valider les documents. |
| BT-125-1 — mimeCode de pièce jointe | BR-CL-24 ; subset IANA Media Types, Table 16 | SUPPORTED_MIME_TYPES : 12 valeurs | AttachedDocument::setMimeType() et validate() vérifient l'appartenance | **Différence avec la liste du profil** : Peppol 3.0.22 indique six types (PDF, PNG, JPEG, CSV, XLSX, ODS). Le tableau local accepte notamment GIF, XML, ZIP, TXT et XLS non présents dans cette liste, mais rejette application/vnd.oasis.opendocument.spreadsheet, qui y figure. À aligner sur le profil, ou à documenter explicitement comme extension hors profil. |
| BT-40 / BT-55 / BT-159 — country code | ISO 3166-1 alpha-2 ; BR-CL-14 / BR-CL-15 | validateCountryCode() | Expression régulière à deux lettres majuscules | **Format seulement** : deux lettres ne prouvent pas que le code existe dans ISO 3166-1. Contrôle de liste manquant. |
| schemeID d'identifiants d'organisation / article | ISO 6523 ICD ; BR-CL-10 / BR-CL-11 / BR-CL-21 / BR-CL-26 | Pas de liste ICD dédiée ; plusieurs attributs schemeID ne sont pas modélisés | Aucun contrôle de liste complet identifié | Ne pas réutiliser EAS pour ICD : ce sont deux listes différentes. L'absence de schemeID dans PartyIdentification / CompanyID et son contrôle est déjà un écart de modèle et de validation. |
| BT-158 — ItemClassificationCode/@listID | UNCL7143 D.16B ; BR-CL-13 | itemClassificationListId, un seul code scalaire | Pas de validation de liste repérée | La valeur est conservée mais son appartenance à UNCL7143 n'est pas contrôlée ; la répétabilité de CommodityClassification est un écart distinct. |
| BT-97 / BT-98 et BT-104 / BT-105 — allowance / charge reason codes | UNCL5189 / UNCL7161 D.16B ; BR-CL-19 / BR-CL-20 | AllowanceCharge.reasonCode, chaîne nullable | AllowanceCharge::validate() ne vérifie que montant, catégorie TVA et cohérence base/taux | Aucun contrôle de la liste de codes ni de la distinction entre la liste des motifs de remise et celle des motifs de majoration n'a été identifié. |
| BT-8 — VAT point date code | Subset UNCL2005 D.16B ; BR-CL-06 | Pas de propriété InvoicePeriod DescriptionCode | Pas d'import / export ni de validation | Élément absent du modèle ; pas de contrôle de liste. |
| BT-121 — VAT exemption reason code | CEF VATEX ; BR-CL-22 | VAT_EXEMPTION_REASONS : 88 codes | Vérifié dans InvoiceLine::setVatExemptionReason(), pas dans VatBreakdown::validate() | Le code est validé sur le chemin setter de ligne mais pas sur toutes les ventilations construites / importées. Comparaison exacte des 88 codes à l'artefact 3.0.22 toujours nécessaire (voir 11.12). |

#### Listes de codes à garder distinctes

- **EAS** : schemeID des adresses électroniques Peppol (BT-34 / BT-49).
- **ICD** : schemeID d'identifiants d'organisations / personnes / articles (par exemple PartyIdentification, CompanyID, StandardItemIdentification).
- **ISO 4217** : codes devise et currencyID ; ne pas confondre avec une liste de devises commerciales choisies localement.
- **UNCL 1001** : types de documents, avec des sous-ensembles différents pour Invoice et CreditNote.
- **UNCL 4461** : moyens de paiement ; la liste du profil renvoie au code list D.16B complet.
- **UNCL 5305** : catégories de taxe ; le profil Peppol sélectionne son propre sous-ensemble (Table 14).
- **UNCL 7143** : schémas de classification article, distincts des codes de classification eux-mêmes.
- **UNCL 5189 / 7161** : raisons de remise et de majoration, listes différentes.
- **UNCL 2005** : date de point de taxation.
- **IANA Media Types** : le profil ne retient qu'un sous-ensemble explicite pour les pièces jointes.
- **UNECE Rec. 20 / Rec. 21** : unités ; les codes Rec. 21 sont préfixés par X.

#### Priorités de suite pour les listes

1. Comparer les tableaux ISO4217, EAS et VATEX de InvoiceConstants aux codelists effectives de 3.0.22, dans les deux sens (entrées manquantes et entrées indûment présentes).
2. Remplacer la sélection locale de moyens de paiement par une validation basée sur la liste UNCL4461 D.16B complète ou par une constante versionnée correspondante.
3. Séparer InvoiceTypeCode et CreditNoteTypeCode, compléter les valeurs Table 10 / Table 11 et ajouter les contrôles contextuels P0100/P0101/P0112.
4. Mettre la validation des MIME types en cohérence avec la Table 16 du profil.
5. Reconstituer la liste d'unités conforme à Rec. 20 rev. 11 + Rec. 21 préfixée X ; retirer les codes Rec. 21 non préfixés, ajouter leurs codes X, supprimer les doublons de clés et mettre à jour la source documentaire.
6. Ajouter les listes manquantes et contrôles ICD, UNCL7143, UNCL5189, UNCL7161 et UNCL2005 au fur et à mesure de la modélisation de leurs champs.
7. Étendre validateCountryCode() à une validation réelle ISO 3166-1, en tenant compte des codes permis par Peppol et des exceptions éventuelles.
8. Ajouter la catégorie B au modèle de façon conditionnelle pour le split payment italien, avec les règles BR-B-01 / BR-B-02.

**Aucune de ces listes n'est modifiée dans cette PR** : ce bloc documente uniquement les résultats de l'audit et prépare des changements séparés.



### 11.14 Précision décimale, arrondis et types numériques

**Référence :** Peppol BIS Billing 3.0.22, §7.2 (Semantic data types), §9 (Rounding), §10 (Calculation) et règles BR-DEC-01 à BR-DEC-28.  
**Statut :** première analyse détaillée effectuée ; écarts d'import / export et de validation identifiés. Aucune modification PHP dans cette PR.

#### 11.14.1 Quatre types numériques à distinguer

Le profil Peppol ne traite pas toutes les valeurs numériques comme des montants monétaires.

| Type sémantique | Exemples de champs | Précision du profil | Traitement à appliquer |
|---|---|---|---|
| Amount | montants de lignes, remises, taxes, totaux, montants payés | Maximum 2 décimales | Contrôler la précision de la valeur déclarée ; calculer / arrondir les montants issus de formules selon les règles §9/§10 |
| Unit Price Amount | BT-146 PriceAmount, prix unitaire | Aucune limite du nombre de décimales | Conserver la précision ; ne pas appliquer number_format(..., 2) |
| Percentage | BT-119, BT-96, BT-103, BT-152, BT-94, BT-101, BT-138 et BT-143 | Aucune limite du nombre de décimales | Conserver la valeur et sa précision ; les contraintes de domaine (zéro / positif / plage) sont des règles distinctes |
| Quantity | BT-129 InvoicedQuantity et BaseQuantity BT-149 | Aucune limite du nombre de décimales | Conserver la précision ; ne pas afficher / exporter systématiquement deux décimales |

La liste exacte des champs doit être vérifiée dans le mapping BT de l'étape 1 avant de propager cette distinction à chaque propriété. En particulier, ne pas déduire qu'un champ est un Amount simplement parce qu'il est stocké en float.

Le standard décrit :
- Amount : valeur monétaire flottante jusqu'à deux chiffres fractionnaires ;
- Unit Price Amount : aucune restriction sur le nombre de décimales ;
- Percentage : aucune restriction ;
- Quantity : aucune restriction.

#### 11.14.2 Règles BR-DEC applicables à la cible 3.0.22

Les règles officielles limitant à deux décimales sont ciblées. Il ne faut ni les étendre à toutes les valeurs float, ni oublier les champs moins visibles :

| Règle | BT | Champ | Maximum |
|---|---|---|---:|
| BR-DEC-01 | BT-92 | Document level allowance amount | 2 |
| BR-DEC-02 | BT-93 | Document level allowance base amount | 2 |
| BR-DEC-05 | BT-99 | Document level charge amount | 2 |
| BR-DEC-06 | BT-100 | Document level charge base amount | 2 |
| BR-DEC-09 | BT-106 | Sum of invoice line net amounts | 2 |
| BR-DEC-10 | BT-107 | Sum of allowances on document level | 2 |
| BR-DEC-11 | BT-108 | Sum of charges on document level | 2 |
| BR-DEC-12 | BT-109 | Invoice total amount without VAT | 2 |
| BR-DEC-13 | BT-110 | Invoice total VAT amount | 2 |
| BR-DEC-14 | BT-112 | Invoice total amount with VAT | 2 |
| BR-DEC-15 | BT-111 | Invoice total VAT amount in accounting currency | 2 |
| BR-DEC-16 | BT-113 | Paid amount | 2 |
| BR-DEC-17 | BT-114 | Rounding amount | 2 |
| BR-DEC-18 | BT-115 | Amount due for payment | 2 |
| BR-DEC-19 | BT-116 | VAT category taxable amount | 2 |
| BR-DEC-20 | BT-117 | VAT category tax amount | 2 |
| BR-DEC-23 | BT-131 | Invoice line net amount | 2 |
| BR-DEC-24 | BT-136 | Invoice line allowance amount | 2 |
| BR-DEC-25 | BT-137 | Invoice line allowance base amount | 2 |
| BR-DEC-27 | BT-141 | Invoice line charge amount | 2 |
| BR-DEC-28 | BT-142 | Invoice line charge base amount | 2 |

Les règles ne définissent pas de contrôle BR-DEC analogue pour BT-146 Unit Price Amount, BT-129 Quantity, BT-119 VAT rate ou MultiplierFactorNumeric : ces champs relèvent des types sémantiques sans limite de décimales.

La liste ci-dessus ne signifie pas que tous ces éléments sont représentés par le modèle actuel. BT-111 et BT-114 sont absents ; plusieurs montants de ligne et totaux ont une représentation partielle ou reconstruite.

#### 11.14.3 Comportement des classes PHP

| Classe / champ | Comportement constaté | Conséquence |
|---|---|---|
| InvoiceLine.quantity | Stocké tel quel après contrôle > 0 ; pas d'arrondi dans le modèle | Conforme au type Quantity, mais l'export et les rendus doivent conserver cette précision |
| InvoiceLine.unitPrice | Stocké tel quel après contrôle >= 0 ; pas d'arrondi dans le modèle | Conforme au type Unit Price Amount dans le modèle |
| InvoiceLine.vatRate | Stocké tel quel ; contrôle de catégorie et du signe / zéro seulement pour certaines catégories | Aucune limite de précision appliquée, ce qui est approprié pour Percentage ; les règles de catégorie restent incomplètes |
| InvoiceLine.calculate() | round(quantity × unitPrice, 2), puis addition / soustraction des remises et majorations arrondies à 2, et round du BT-131 final à 2 | L'arrondi du BT-131 est aligné avec §9 et §10.2.2 ; les composantes de ligne sont arrondies séparément selon la spec |
| AllowanceCharge.amount | Le constructeur affecte round(amount, 2) | Les valeurs >2 décimales sont normalisées silencieusement, au lieu d'être identifiées comme violation BR-DEC |
| AllowanceCharge.baseAmount | Le constructeur affecte round(baseAmount, 2) | Même problème pour BT-93 / BT-100 / BT-137 / BT-142 |
| AllowanceCharge.multiplierFactorNumeric | Stocké tel quel après contrôle 0..100 | Correct pour le type Percentage ; l'export doit préserver plus de deux décimales |
| AllowanceCharge.vatRate | Stocké tel quel | Correct du point de vue du nombre de décimales ; règles de catégorie à valider séparément |
| VatBreakdown.taxableAmount | Le constructeur arrondit à deux décimales ; addAmount() arrondit aussi le cumul | Les valeurs source BT-116 dépassant deux décimales sont perdues dès la création de l'objet |
| VatBreakdown.taxAmount | Le constructeur arrondit à deux décimales ; addAmount() arrondit aussi ; setTaxAmount() stocke la valeur reçue directement | Les objets importés perdent la précision déclarée dans le constructeur, mais une affectation ultérieure peut contourner la normalisation |
| VatBreakdown.rate | Stocké tel quel | Type Percentage ; pas de limite de décimales à appliquer |
| InvoiceBase.prepaidAmount | setPrepaidAmount() stocke directement la valeur, sans contrôle de précision ni arrondi | BT-113 peut contenir plus de deux décimales dans l'objet ; l'export la tronque ensuite à deux |
| Totaux calculés dans InvoiceBase | Les sommes, BT-109, BT-110, BT-112 et BT-115 sont arrondis à deux décimales | Les formules sont en grande partie alignées sur les montants comptables ; PayableRoundingAmount BT-114 reste absent du modèle et du calcul |
| InvoiceBase.importedTotals | Les valeurs XML sont converties en float et stockées telles quelles | Le conteneur conserve le nombre numérique avant restauration, mais pas le lexème XML original ni son nombre exact de décimales |

#### 11.14.4 Comportement de l'import XML

L'importeur ne vérifie pas actuellement le nombre de décimales des valeurs XML avant conversion en float.

1. **Remises / majorations document et ligne** : loadAllowanceCharges() et la boucle des AllowanceCharge de loadInvoiceLines() convertissent Amount et BaseAmount en float, puis construisent un AllowanceCharge. Le constructeur arrondit immédiatement Amount / BaseAmount à deux décimales. Aucune anomalie de précision BR-DEC n'est créée.
2. **Ventilations TVA** : loadDeclaredVatBreakdown() convertit TaxableAmount / TaxAmount en float, puis construit VatBreakdown. Le constructeur arrondit BT-116 / BT-117 avant que setImportedVatBreakdown() ne sauvegarde les ventilations déclarées. La valeur XML originale excédant deux décimales est donc déjà perdue au moment où le mécanisme de conservation lenient la reçoit.
3. **Montant net de ligne** : loadInvoiceLines() compare round(declaredLineAmount, 2) et round(line->getLineAmount(), 2). Une différence due uniquement à une troisième décimale peut disparaître dans cette comparaison ; aucun warning BR-DEC n'est ajouté. En mode lenient, la Reflection ne restaure le BT-131 source que si les valeurs diffèrent après cet arrondi.
4. **Totaux de l'en-tête** : loadDeclaredTotals() convertit les champs en float. checkImportedTotals() calcule ensuite round(abs(declared - calcValue), 2). Un écart inférieur à un demi-centime peut devenir 0.00 et ne déclencher aucun warning ; cette comparaison d'écart n'est pas un contrôle du nombre de décimales déclaré.
5. Le chemin strict ne dispose pas non plus de contrôle lexical / BR-DEC explicite avant les conversions en float ; certains montants sont donc normalisés par les constructeurs sans que le strict mode lève une erreur.

Conséquence particulière pour le mode lenient : le mécanisme introduit pour préserver les totaux et ventilations déclarés ne peut pas préserver fidèlement une valeur monétaire XML avec trop de décimales si son constructeur l'a déjà arrondie. Il ne signale pas nécessairement cette anomalie non plus. Le futur contrôle de précision doit donc être exécuté avant normalisation et ne doit pas être confondu avec le warning sur l'écart arithmétique.

#### 11.14.5 Comportement de l'export XML

| Élément exporté | Méthode / format actuel | Conformité du formatage |
|---|---|---|
| BT-131, BT-92, BT-93, BT-99, BT-100, BT-107 à BT-117 et autres Amount exportés via addAmountElement() | number_format(amount, 2, '.', '') | Deux décimales : adapté aux Amount si la valeur source a été préalablement contrôlée ; sinon le formatage masque une valeur interne hors précision |
| BT-146 — PriceAmount | Appel à addAmountElement() | **Erreur** : Unit Price Amount n'a pas de limite à deux décimales ; un prix 0.123456 est exporté 0.12 et peut changer le calcul de ligne |
| BT-119 — VAT rate sur TaxSubtotal | number_format(rate, 2, '.', '') | **Erreur** : Percentage n'a pas de limite à deux décimales ; taux à précision supérieure tronqué |
| BT-152 — VAT rate dans ClassifiedTaxCategory | number_format(rate, 2, '.', '') | **Erreur** : même perte de précision pour le taux de ligne |
| BT-96 / BT-103 — VAT rate des remises / majorations | number_format(rate, 2, '.', '') | **Erreur** : même perte de précision pour le taux TVA des groupes AllowanceCharge |
| MultiplierFactorNumeric | number_format(multiplierFactorNumeric, 2, '.', '') au niveau document et ligne | **Erreur** : Percentage sans limite décimale ; un facteur 12.3456 est exporté 12.35 |
| BT-129 — InvoicedQuantity | (string) quantity | Pas de formatage fixe à deux décimales dans XmlExporter ; ce comportement conserve normalement la précision du float, sous réserve de la représentation PHP |
| BT-149 — BaseQuantity | Non modélisé / non exporté | Écart structurel déjà recensé en section 11.10 ; ne pas compenser en arrondissant le prix unitaire |

**Important :** l'appel à addAmountElement() est correct pour les champs de type Amount, mais incorrect pour BT-146. Il faudra soit un helper distinct pour Unit Price Amount, soit un paramètre explicitant le type sémantique ; ne pas changer globalement addAmountElement(), car les autres usages ont bien besoin du format monétaire à deux décimales.

Pour les pourcentages, supprimer le formatage fixe à deux décimales ou appliquer un formatage qui supprime uniquement les zéros non significatifs, sans perdre les chiffres significatifs du float. Le choix technique devra également tenir compte de la représentation des nombres PHP et de la nécessité d'un round-trip stable.

#### 11.14.6 Tests manquants et stratégie recommandée

Aucun test ciblant BR-DEC-01…28, la précision de Unit Price Amount ou la précision des pourcentages n'a été retrouvé dans la première passe des tests Unit / Integration et de RoundTripTest.php.

Tests à ajouter dans un lot fonctionnel ultérieur :

- **Montants valides** : accepter et round-tripper 1, 1.2 et 1.23 pour les champs Amount.
- **BR-DEC positifs/négatifs** : vérifier chacun des groupes de montants listés en 11.14.2 avec une valeur à trois décimales ; strict doit rejeter / signaler la violation, lenient doit produire une anomalie tout en gardant la valeur source récupérable conformément au contrat de récupération défini.
- **AllowanceCharge** : injecter Amount et BaseAmount avec trois décimales, vérifier qu'aucun arrondi silencieux ne se produit avant le diagnostic.
- **TaxSubtotal** : injecter TaxableAmount et TaxAmount avec trois décimales, vérifier que les valeurs déclarées restent inspectables après ImportWarningException.
- **InvoiceLine** : injecter LineExtensionAmount avec trois décimales et vérifier que la comparaison ne se contente pas d'arrondir les deux côtés avant de conclure.
- **Totaux** : déclarer BT-106/107/108/109/110/112/113/114/115 avec trop de décimales ; ne pas laisser checkImportedTotals() masquer la violation au moyen d'un diff arrondi.
- **Unit Price Amount** : exporter et réimporter des valeurs comme 0.123456 et 123.456789, en contrôlant la valeur textuelle de cbc:PriceAmount et le montant net de ligne.
- **Percentage** : exporter / réimporter des taux 5.5555 ou 21.125 pour BT-119 / BT-152 et des MultiplierFactorNumeric 12.3456 ; aucun de ces champs ne doit être tronqué à deux décimales.
- **Quantity** : quantité 1.2345 ; vérifier que l'XML et les calculs conservent la précision.
- **Lenient** : un dépassement de précision doit être distingué d'un écart de calcul. Préserver la valeur XML brute / numérique autant que possible et émettre un warning dédié, sans remplacer silencieusement le contenu source.

Recommandation d'architecture à étudier avant de coder :
- valider la chaîne XML brute / le nombre de décimales avant cast float ;
- ne pas utiliser uniquement float si la conservation exacte des décimales est nécessaire (une représentation décimale string ou un objet Decimal peut être nécessaire) ;
- séparer les méthodes d'export Amount et Unit Price Amount ;
- préserver la pleine précision des types Percentage et Quantity ;
- conserver des tests distincts pour le calcul / arrondi des montants calculés et la validation de la précision des valeurs déclarées.



### 11.15 TaxTotal, TaxSubtotal et LegalMonetaryTotal : mapping détaillé

Cette section complète la matrice racine 11.6 avec les chemins précis et les limites observées dans les méthodes d'import / export.

#### 11.15.1 TaxTotal — BG-23 et BT-110 / BT-111

| Élément | Rôle normatif / cardinalité | Import (XmlImporter) | Export (XmlExporter) | Écart |
|---|---|---|---|---|
| cac:TaxTotal | 1..2 ; premier groupe avec breakdown, second seulement lorsque BT-6 est présent | loadDeclaredTotals() lit le premier /ubl:Invoice/cac:TaxTotal/cbc:TaxAmount ; le XPath des sous-totaux sélectionne les TaxSubtotal enfants des TaxTotal racine | addTaxTotals() émet un seul TaxTotal et retourne immédiatement si la collection VAT breakdown est vide | BT-6 / deuxième TaxTotal absent ; absence de breakdown non empêchée par exporter lui-même (validate() devrait garantir BR-CO-18) |
| cbc:TaxAmount | 1..1 dans chaque TaxTotal ; BT-110 premier total, BT-111 second total | Premier TaxAmount seulement stocké dans importedTotals.taxAmount ; aucune propriété BT-111 | Un seul TaxAmount émis depuis getTotalVatAmount(), toujours en DocumentCurrencyCode BT-5 | BT-111 absent ; aucune conservation / comparaison de TaxAmount comptable |
| cac:TaxSubtotal | 0..n syntaxiquement dans le premier TaxTotal ; au moins un requis par BR-CO-18 ; aucun dans le second TaxTotal BT-111 | loadDeclaredVatBreakdown() parcourt les TaxSubtotal racine et crée VatBreakdown pour chaque occurrence | Boucle sur getVatBreakdown() et crée un TaxSubtotal par ventilation | Couverture du cas standard ; absence de groupe vide non contrôlée à l'objet ; plusieurs motifs sont conservés dans le modèle actuel |
| cbc:TaxableAmount | 1..1, Amount, @currencyID obligatoire, BT-116 | Lu ; absent déclenche une anomalie lenient et valeur 0 par défaut ; constructeur VatBreakdown arrondit immédiatement à 2 décimales | Émis à 2 décimales via number_format ; currencyID forcé à BT-5 | Précision excessive source perdue avant le warning (11.14) ; le currencyID source n'est pas conservé / comparé |
| cbc:TaxAmount dans TaxSubtotal | 1..1, Amount, @currencyID obligatoire, BT-117 | Lu ; absent déclenche anomalie lenient et valeur 0 ; constructeur arrondit à 2 décimales | Émis à 2 décimales ; currencyID forcé à BT-5 | Même perte de précision ; l'attribut source n'est pas validé / préservé |
| cac:TaxCategory/cbc:ID | 1..1, BT-118, liste UNCL5305 / profil | Lu ; catégorie manquante -> anomalie et TaxSubtotal ignoré | Émis depuis VatBreakdown.category | Code list / contexte pas validés de façon complète ; catégorie B n'est pas modélisée |
| cac:TaxCategory/cbc:Percent | 0..1, BT-119, Percentage ; présence dépend de la catégorie | Lu avec défaut 0 si absent ; distinction absent vs 0 perdue | Toujours émis avec 2 décimales | Troncature décimale incorrecte ; élément interdit pour catégorie O dans les règles BR-O-05/06/07 ; absence source non préservée |
| cbc:TaxExemptionReason | 0..1, texte BT-120 | Non lu | Reconstruit depuis le dictionnaire VATEX lorsque BT-121 est présent | Texte original perdu ; BT-120 seul non représentable |
| cbc:TaxExemptionReasonCode | 0..1, code BT-121 | Lu | Émis si le code est non nul | VATEX n'est validé que sur le setter InvoiceLine, pas sur VatBreakdown / ventilations importées |
| cac:TaxScheme/cbc:ID | 1..1, valeur VAT pour ce profil | Pas contrôlé par loadDeclaredVatBreakdown() | Valeur constante VAT émise | L'import peut accepter un TaxScheme différent de VAT sans anomalie spécifique ; à ajouter à la vérification syntaxique / normative |

**Remarque sur plusieurs TaxTotal :** l'XPath /ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal peut parcourir plusieurs occurrences, mais la spec réserve le second TaxTotal au montant BT-111 sans TaxSubtotal. Il faut donc gérer séparément les deux montants TaxAmount ; ne pas agréger les TaxSubtotal du premier et du second comme s'il s'agissait du même total. Le modèle actuel ne conserve pas l'association TaxTotal / devise.

#### 11.15.2 LegalMonetaryTotal — BG-22

| Élément | BT | Import lenient | Export | Écart / validation |
|---|---|---|---|---|
| cbc:LineExtensionAmount | BT-106 | Lu dans loadDeclaredTotals() ; stocké en importedTotals.lineExtension | Toujours émis via addAmountElement() à 2 décimales | Comparé à la somme des BT-131 par checkImportedTotals() ; BR-DEC-09 à contrôler sur le XML brut |
| cbc:TaxExclusiveAmount | BT-109 | Lu / stocké | Toujours émis | Comparé au recalcul ; règle de formule BR-CO-13 faite par calculateTotals() mais pas vérifiée par validate() sur la valeur active |
| cbc:TaxInclusiveAmount | BT-112 | Lu / stocké | Toujours émis | Comparé au recalcul ; validation d'objet arithmétique complète absente |
| cbc:AllowanceTotalAmount | BT-107 | Non lu explicitement ; le montant recalculé est dérivé de la collection AllowanceCharge | Émis uniquement si getSumOfAllowances() > 0 | Valeur XML déclarée non préservée / non comparée. Une facture tierce peut déclarer une somme différente sans warning ciblé BT-107, même si d'autres totaux sont comparés |
| cbc:ChargeTotalAmount | BT-108 | Non lu explicitement ; recalculé depuis les AllowanceCharge | Émis uniquement si getSumOfCharges() > 0 | Même problème pour BT-108 |
| cbc:PrepaidAmount | BT-113 | Lu / stocké dans importedTotals.prepaid et setPrepaidAmount() synchronise l'objet | Émis uniquement si prepaidAmount > 0 | Comparaison indirecte via le calcul payable ; précision BR-DEC-16 à vérifier avant cast |
| cbc:PayableRoundingAmount | BT-114 | Non lu | Non exporté | Absent du modèle ; non pris en compte dans BT-115 / BR-CO-16 |
| cbc:PayableAmount | BT-115 | Lu / stocké | Toujours émis | Comparé au payable recalculé ; formule utilisée dans calculateTotals() n'intègre pas BT-114 |

loadDeclaredTotals() n'est appelé qu'en mode lenient. Le strict mode ne compare pas les totaux déclarés : il recalcule depuis les lignes et retourne l'objet (voir aussi section 12.3). L'import lenient ne sauvegarde pas le lexème XML brut ; il convertit les nombres en float. Les valeurs sont donc récupérables numériquement uniquement lorsqu'aucun constructeur intermédiaire ne les arrondit.

#### 11.15.3 Points de contrôle à prévoir pour ces groupes

1. **BR-CO-18** : validate() doit vérifier la présence d'au moins une ventilation BG-23, et non seulement valider celles qui existent.
2. **BT-6 / BT-111** : modéliser le second total et sa devise distincte, en gardant la première TVA ventilée en BT-5.
3. **BT-107 / BT-108** : charger les sommes déclarées séparément en mode lenient et les comparer aux sommes recalculées depuis les AllowanceCharge ; le warning ne doit pas être dilué dans l'écart de BT-109.
4. **BT-114** : ajouter le champ dans le modèle, import/export et formule BT-115 = BT-112 - BT-113 + BT-114.
5. **currencyID** : ne pas considérer qu'une valeur numérique correcte est suffisante ; vérifier que chaque montant utilise BT-5, ou BT-6 pour BT-111, et signaler les erreurs d'attribut / devise.
6. **TaxScheme** : valider le code VAT lorsque le profil l'impose.
7. **TaxCategory Percent** : conserver l'absence de Percent distincte de la valeur zéro pour catégorie O ; ne pas tronquer les pourcentages à deux décimales.
8. **BT-120 / BT-121** : conserver le texte et le code séparément, et contrôler le code VATEX quelle que soit la voie d'entrée (setter, constructeur ou import).
9. **Mode lenient** : faire les contrôles de présence, attributs et précision avant normalisation / calcul ; préserver les valeurs XML et ajouter des warnings sans les remplacer.

Tests à ajouter :
- TaxTotal avec un seul breakdown, plusieurs breakdowns et un TaxTotal absent.
- Deux TaxTotal avec BT-6 : premier avec TaxSubtotal et BT-110, second sans TaxSubtotal et BT-111 en devise comptable.
- TaxScheme ID != VAT ; cbc:Percent absent / présent sur O.
- TaxableAmount / TaxAmount avec currencyID incorrect ou absent.
- LegalMonetaryTotal avec BT-107 / BT-108 déclarés différents de la somme des AllowanceCharge.
- BT-114 positif, négatif et zéro ; vérifier la formule de BT-115.
- Import lenient avec BT-107 / BT-108 / BT-114 manquants, valeurs incohérentes et précision illégale ; le document source doit rester consultable.


## 12. Observations précises sur l'importateur / exportateur

### 12.1 Répétitions : getXPathValue ne récupère que la première occurrence

getXPathValue retourne nodes->item(0). Les méthodes qui utilisent cette fonction pour un groupe 0..n ne traitent donc pas l'ensemble des occurrences.

Cas identifiés :
- BillingReference : une seule InvoiceDocumentReference lue, première occurrence ;
- PaymentMeans : une seule valeur / un seul PaymentInfo ;
- PartyIdentification et PartyTaxScheme : lecture d'une valeur scalarisée, pas de collection ;
- plusieurs classifications / valeurs de groupe : plusieurs occurrences ne sont pas parcourues dans tous les cas.

À distinguer des groupes pour lesquels le code boucle réellement :
- InvoiceLine ;
- AllowanceCharge de document ;
- AllowanceCharge de ligne ;
- AdditionalDocumentReference, mais uniquement pour les pièces jointes embarquées ;
- TaxSubtotal du premier TaxTotal.

### 12.2 Éléments reconnus mais non préservés

- CustomizationID / ProfileID sont dans la liste knownInvoiceElements, mais ne sont pas chargés dans l'objet InvoiceBase.
- TaxPointDate, TaxCurrencyCode et OriginatorDocumentReference ne sont pas dans cette liste : ils sont ajoutés aux anomalies de l'import lenient comme éléments racine inattendus.
- Certains enfants de groupes sont reconnus au niveau structurel, mais ne sont pas lus (par exemple AccountingCost au niveau InvoiceLine, et certaines données de Item / Price).
- Un AdditionalDocumentReference sans contenu binaire est simplement ignoré ; ExternalReference/URI n'est pas préservé ni signalé comme anomalie.
- L'identifiant de document joint est réécrit en « Attachment » à l'export ; le texte source n'est pas conservé.

### 12.3 Différence entre strict et lenient à confirmer / corriger plus tard

Dans fromUbl(), la collecte des anomalies de certains éléments inattendus n'est pas systématiquement convertie en exception dans le chemin strict. Le chemin strict recalcule les totaux puis retourne l'objet ; les anomalies accumulées par la détection d'éléments inconnus ne semblent pas être utilisées pour interrompre ou avertir le consommateur.

Par ailleurs, la documentation de classe de XmlImporter indique que le mode strict valide la facture avant retour, mais le chemin fromUbl() examiné appelle calculateTotals() et retourne l'objet sans appel explicite à InvoiceBase::validate(). Vérifier si une validation est effectuée ailleurs dans le flux réel ; sinon, corriger la documentation ou le comportement dans une étape dédiée, avec tests.

Ne pas corriger ce point dans le seul cadre de l'inventaire sans analyse du contrat strict/lenient et de compatibilité.

### 12.4 Montants de ligne et prix de base

L'importeur :
- lit cbc:LineExtensionAmount déclaré ;
- reconstruit l'objet InvoiceLine depuis quantité, unité, prix et taxe ;
- lit BaseQuantity puis normalise unitPrice en divisant par la quantité de base ;
- compare le montant de ligne déclaré au montant recalculé ;
- en mode lenient, corrige lineAmount par Reflection pour préserver le montant XML déclaré en cas d'écart.

L'exporteur :
- réémet PriceAmount à partir de getUnitPrice() ;
- n'émet pas BaseQuantity ;
- n'émet pas la remise de prix de cac:Price.

Il faut ajouter des tests de round-trip couvrant BaseQuantity différent de 1 et une remise de prix, pour décider si le modèle actuel préserve une représentation suffisamment fidèle ou seulement le résultat arithmétique.

---

## 13. Mise à jour de progression au 2027-01-01

| Étape | Progression | État de reprise |
|---|---|---|
| 0 — Cadrage | Effectué | Référentiel 3.0.22-hotfix, tree et périmètre distingués |
| 1 — Inventaire tree | Inventaire structurel du tree Invoice effectué ; cartographie des éléments racine et groupes principaux ajoutée en sections 10–11 | Compléter les chemins BT leaf-by-leaf et vérifier toutes les conditions / cardinalités dans les pages détaillées |
| 2 — Modèle PHP | Première passe des classes et des principaux groupes effectuée ; mapping détaillé TaxTotal / TaxSubtotal / LegalMonetaryTotal ajouté en 11.15 | Terminer le mapping de AdditionalDocumentReference, références, éléments enfants restants et attributs currencyID, unitCode, schemeID, mimeCode |
| 3 — Import XML | Première passe root + groupes Party / Payment / InvoiceLine / Tax / LegalMonetaryTotal effectuée ; chargement lenient, valeurs non préservées et champs ignorés détaillés en 11.15 | Compléter Documents et attributs ; précision pré-cast et tests strict / lenient sur champs inconnus |
| 4 — Export XML | Première passe root + groupes Party / Payment / InvoiceLine / Tax / LegalMonetaryTotal effectuée ; champs absents et devise du TaxTotal détaillés en 11.15 | Compléter ordre UBL, documents externes, attributs et tous les éléments enfants de chaque groupe |
| 5 — Validation des valeurs | Matrices des listes (11.13) et de la précision numérique (11.14) ajoutées ; écarts identifiés sur devises, UNCL 1001/4461, EAS, unités, MIME, VATEX et décimales | Effectuer les diffs exhaustifs des artefacts versionnés ; compléter ISO3166, ICD, motifs, codes de classification et checksums |
| 6 — Règles EN 16931 / Peppol / UBL.BE | Matrices des règles de calcul, périodes, AllowanceCharge, Seller, catégories TVA et BR-DEC ajoutées en 11.11–11.14 | Compléter les règles restantes (listes, contexte, pays, décimales) et vérifier chaque identifiant / assertion avec le Schematron officiel 3.0.22 |
| 7 — XSD / Schematron / PHP | Première vérification du dépôt effectuée : pas de validateur XSD/Schematron actif confirmé ; seuls validate() PHP et des tests XPath sont présents | Décider de l'architecture et du référentiel d'artefacts ; éventuellement vérifier l'historique Git |
| 8 — Plan d'implémentation | Non commencé | Attendre la fin de l'audit |

### Fichiers réellement examinés pendant cette passe

- src/Core/InvoiceBase.php : propriétés, setters, getters, toArray(), validate(), calcul et restauration des totaux.
- src/Core/InvoiceValidatorTrait.php : validations de date, TVA, pays, IBAN, BIC, listes et montants.
- src/Core/InvoiceConstants.php : listes de codes utilisées par le modèle.
- src/Models/InvoiceLine.php, Party.php, Address.php, PaymentInfo.php, AllowanceCharge.php, AttachedDocument.php, VatBreakdown.php et ElectronicAddress.php.
- src/Formats/XmlImporter.php : fromUbl(), loadBasicData(), loadSeller(), loadBuyer(), loadAttachedDocuments(), loadPaymentInfo(), loadAllowanceCharges(), loadInvoiceLines(), loadDeclaredTotals(), loadDeclaredVatBreakdown() et getXPathValue().
- src/Formats/XmlExporter.php : en-tête, périodes, références, documents joints, parties, adresse, livraison, paiement, allowances/charges, TaxTotal, LegalMonetaryTotal et InvoiceLine.
- tests/Integration/RoundTripTest.php (15 tests), tests/Integration/XmlValidationTest.php, tests/Unit/InvoiceLineTest.php et tests/Unit/AllowanceChargeTest.php : inventaire initial des scénarios existants et recherche de tests décimaux.
- composer.json, bin/validate-Invoice, phpunit.xml, phpunit.xml.old, docs/IMPLEMENTATION_COMPLETE.md, docs/XSLT_TROUBLESHOOTING.md, tests/Integration/XmlValidationTest.php, .github/workflows/ci.yml et .github/workflows/tests.yml.

### Reprise immédiate

La prochaine session doit poursuivre l'audit documentaire sans modifier le code. Les sections 10 et 11.6–11.15 contiennent l'inventaire du tree, les matrices d'import/export, les groupes complexes, les règles principales, les code lists, les décimales et les totaux TVA / monétaires. La couverture n'est pas encore exhaustive. Priorités :

1. Terminer le mapping leaf-by-leaf en partant de la section 10 : TaxTotal / TaxSubtotal / LegalMonetaryTotal sont détaillés en 11.15 ; poursuivre AdditionalDocumentReference et les autres groupes avec les mêmes colonnes BT, propriété PHP, import, export, validation et tests.
2. Confirmer les observations des sections 11.6–11.15 par références de code et tests existants ; vérifier en particulier les mappings des règles BR-DEC, les chemins d'import de tous les attributs numériques, les éléments UBL connus mais non conservés et les totaux BT-107 / BT-108 non comparés.
3. Compléter les matrices d'import/export des groupes restants et vérifier les écarts de cardinalité : BillingReference, PaymentMeans, TaxTotal / BT-6 / BT-111, PartyIdentification, PartyTaxScheme, CommodityClassification, AdditionalItemProperty et AdditionalDocumentReference.
4. Après le mapping détaillé, construire une checklist de validations de référence, en distinguant règles couvertes par PHP, règles couvertes seulement par Schematron (actuellement absent du dépôt), validations partielles et absences. Ne pas implémenter les corrections tant que l'audit et la revue des impacts sur le mode lenient ne sont pas terminés.


---

## 14. Mise à jour après intégration des PR #7 à #12 (2027-01-01)

Les observations historiques des sections précédentes sont conservées pour retracer l'audit initial. Les points ci-dessous les remplacent lorsqu'ils décrivent un défaut désormais corrigé.

| Sujet | État actuel dans le code intégré à `main` | Conséquence pour la suite |
|---|---|---|
| BT-20 — PaymentTerms/Note | Corrigé dans PR #7 : chargé avant toute recherche d'IBAN et conservé dans `InvoiceBase.paymentTerms`. | Ne plus considérer l'absence d'IBAN comme une cause de perte de BT-20. |
| BT-120 — TaxExemptionReason | Corrigé dans PR #8 : `VatBreakdown.exemptionReasonText` conserve le texte source indépendamment du code BT-121 ; import strict et lenient ; export prioritaire du texte conservé ; BT-120 seul accepté dans les cas prévus. | Les anciens constats de perte du texte BT-120 sont historiques. |
| BT-107 / BT-108 — totaux remises/majorations | Corrigé dans PR #9 : import explicite des deux valeurs déclarées en mode lenient, comparaison indépendante et restauration des montants déclarés si incohérents. | Les anciennes lignes disant que ces montants ne sont pas chargés/comparés sont obsolètes. |
| BG-24 — références documentaires externes | Corrigé dans PR #10 : modèle `ExternalDocumentReference`, conservation de l'ID, de l'URI, du type et de la description ; aucun téléchargement ; import/export et rendu HTML. | Le cas ExternalReference/URI n'est plus absent. La référence externe est distincte d'une pièce jointe binaire. |
| BT-20 / précision décimale | PR #7 corrige le formatage export des prix unitaires, pourcentages et quantités afin de ne pas les tronquer artificiellement à deux décimales ; les Amount restent à deux décimales. Les limites du stockage en float et l'arrondi de certains constructeurs de montants demeurent. | Se reporter à `docs/WIP/decimal-precision-and-rounding.md` ; ne pas présenter la correction comme une prise en charge de décimales arbitraires exactes. |
| PHPStan | PR #11 rend PHPStan niveau 8 bloquant dans les deux workflows ; PR #12 met PHPStan à 2.4.x avec Bleeding Edge, sans relâcher le niveau ni les contrôles CI. | La migration PHPStan est terminée ; PR #12 est fusionnée. |

### 14.1 État confirmé des groupes de cardinalité

La lecture du code de `main` confirme que plusieurs écarts de cardinalité relevés dans l'audit initial subsistent :

- **BG-3 BillingReference** : `InvoiceBase` expose toujours une seule référence précédente (`precedingInvoiceNumber` / `precedingInvoiceDate`) ; l'import lit les premières valeurs globales et l'exporteur émet une seule occurrence. L'analyse détaillée de 14.5 relève en plus un risque de dissociation entre l'ID et la date.
- **BG-16 PaymentMeans** : `InvoiceBase` expose un seul `PaymentInfo`. L'import charge BT-20 indépendamment, mais extrait les champs des PaymentMeans par recherches XPath globales distinctes ; l'export n'émet le bloc que si un IBAN est présent. Les moyens multiples et les moyens sans compte ne sont pas préservés. Voir l'analyse détaillée de 14.5.
- **PartyIdentification / PartyTaxScheme** : `Party` ne possède pas de collection d'identifiants ni de collection de régimes fiscaux. L'export construit au plus un `PartyIdentification` depuis `companyId` et un `PartyTaxScheme` depuis `vatId`. Les attributs `schemeID` ne sont pas conservés pour ces identifiants.
- **CommodityClassification** : `InvoiceLine` ne possède qu'un seul code et un seul `listID` ; l'import prend le premier `ItemClassificationCode`, l'export n'en émet qu'un. `listVersionID` n'est pas conservé.
- **AdditionalItemProperty** : aucune propriété dédiée ni chemin d'import/export n'a été repéré dans `InvoiceLine` / `XmlImporter` / `XmlExporter`.

Ces écarts sont des constats de couverture, pas des demandes automatiques de développement. Ils doivent être rapprochés d'exemples réels de factures entrantes et des usages belges avant de décider d'une évolution.

### 14.2 Priorité de poursuite

1. Vérifier précisément le comportement d'import/export des attributs `currencyID`, `unitCode`, `schemeID`, `mimeCode` : lesquels sont ignorés, remplacés par défaut ou validés, et dans quels chemins strict / lenient.
2. Poursuivre l'analyse des groupes de cardinalité qui restent à examiner : `PartyIdentification`, `PartyTaxScheme`, `CommodityClassification`, `AdditionalItemProperty`. Les constats détaillés pour `BillingReference` et `PaymentMeans` figurent en 14.5.
3. Distinguer les pertes silencieuses des données qui déclenchent déjà une anomalie en mode lenient ; ne pas modifier le contrat strict/lenient sans tests dédiés.
4. Garder les limitations BT-6 / BT-111 (devise comptable TVA) documentées comme non prises en charge ; le cas reste rare pour les factures émises par l'utilisateur, mais peut être rencontré à l'import.

Aucun changement fonctionnel n'est introduit par cette mise à jour documentaire.


### 14.3 Attributs XML : premiers constats vérifiés dans le code

| Attribut | Lecture à l'import | Écriture à l'export | Conséquence / limite |
|---|---|---|---|
| `currencyID` | Aucun contrôle de l'attribut n'a été repéré dans `XmlImporter` pour les montants de facture, lignes, TVA ou totaux. Les valeurs sont lues comme nombres puis converties en `float`. | Les helpers `addAmountElement()` et `addDecimalAmountElement()` écrivent systématiquement le code BT-5 (`DocumentCurrencyCode`). | Un XML dont un montant porte une devise différente ou un attribut manquant n'est pas diagnostiqué à cet endroit ; au round-trip, l'attribut est normalisé vers BT-5. Cela ne prend pas en charge BT-6 / BT-111. |
| `unitCode` | Lu sur `InvoicedQuantity`. S'il est absent, l'import applique `C62`. Un code inconnu provoque une exception en strict ; en lenient, la ligne est conservée avec le code source via Reflection et une anomalie est ajoutée. | Réémis depuis `InvoiceLine.unitCode`. | Le code source est conservé en lenient même s'il n'appartient pas à la liste locale ; l'absence est remplacée par `C62`, donc n'est pas distinguable après import. |
| `schemeID` | Pour `EndpointID`, lu mais remplacé par défaut par `9925` lorsqu'il manque ; un scheme inconnu est rejeté en strict et signalé/ignoré en lenient. Pour `PartyIdentification` et `PartyLegalEntity/CompanyID`, aucun scheme n'est chargé dans le modèle. Pour `StandardItemIdentification`, l'import utilise un défaut `0160` plutôt que de conserver l'attribut source. | Le scheme de `EndpointID` est émis depuis `ElectronicAddress`. Le `PartyIdentification` seller est construit depuis `companyId` sans schemeID ; `CompanyID` est également émis sans attribut. Le scheme de StandardItemIdentification est émis depuis la propriété dédiée, initialisée par défaut. | Risque de perte ou de réinterprétation des schemes source, surtout pour les identifiants d'organisation et d'article. |
| `mimeCode` | Lu sur `EmbeddedDocumentBinaryObject`. S'il manque, ou si le type n'est pas dans la liste locale, le document est ignoré ; l'exception de construction est interceptée sans anomalie, en strict comme en lenient. | Émis depuis `AttachedDocument.mimeType`. | Une pièce jointe peut disparaître silencieusement à l'import si son MIME n'est pas accepté localement ou si filename/contenu manque. |
| `filename` | Lu avec le binaire ; absence ou contenu Base64 invalide entraîne l'abandon silencieux de la pièce jointe. | Émis depuis `AttachedDocument.filename`. | Même risque de perte silencieuse ; pas de warning dédié repéré. |
| `listID` / `listVersionID` | Pour `CommodityClassification/ItemClassificationCode`, `listID` est lu avec défaut `STI`; `listVersionID` n'est pas conservé. | `listID` est émis ; `listVersionID` n'est pas émis. | Le code et le listID du premier élément sont conservés, mais pas la version de liste ni les classifications répétées. |

**Portée de ces constats :** il s'agit de la lecture des chemins d'import/export actuels, pas d'une validation exhaustive de tous les attributs UBL. En particulier, l'absence de lecture de `currencyID` signifie que le mode lenient ne peut actuellement pas signaler une devise incohérente si le montant numérique reste plausible.

### 14.4 Point d'attention sur le mode lenient

Les comportements ne sont pas uniformes :

- `unitCode` inconnu : la ligne est conservée et une anomalie est ajoutée ;
- `schemeID` invalide sur `EndpointID` : l'adresse électronique est ignorée avec anomalie ;
- pièce jointe invalide (MIME, filename, Base64 ou contenu) : elle est ignorée sans anomalie dédiée ;
- `currencyID` incohérent : aucun contrôle spécifique repéré ;
- les éléments de cardinalité non représentés (BillingReference, PaymentMeans, identifiants multiples, CommodityClassification supplémentaires) sont susceptibles d'être ignorés au-delà de la première occurrence, sans anomalie dédiée.

Cela confirme qu'une prochaine évolution de l'import ne doit pas seulement ajouter des propriétés : elle doit décider, cas par cas, quelles données inconnues/incohérentes doivent être conservées, signalées dans `ImportWarningException` ou rejetées en mode strict. Aucune modification fonctionnelle n'est proposée ici.


### 14.5 Analyse détaillée de BG-3 BillingReference et BG-16 PaymentMeans

#### BG-3 — Références de factures précédentes

**Modèle**

- `InvoiceBase` ne stocke que deux propriétés scalaires : `precedingInvoiceNumber` et `precedingInvoiceDate`.
- L'API publique `setPrecedingInvoiceReference()` ne peut donc représenter qu'une seule référence.
- `XmlExporter::addPrecedingInvoiceReference()` émet au maximum un `cac:BillingReference/cac:InvoiceDocumentReference`.

**Import**

- `XmlImporter::loadBasicData()` utilise `getXPathValue()` sur l'ensemble du document pour obtenir le premier `InvoiceDocumentReference/ID`, puis exécute une deuxième recherche globale pour le premier `InvoiceDocumentReference/IssueDate`.
- Ces deux recherches ne sont pas relatives au même nœud `BillingReference`. Si la première référence contient un ID mais pas de date, et qu'une deuxième référence possède une date, cette date peut être associée au premier ID.
- Les occurrences suivantes ne sont pas parcourues comme des groupes complets et aucune anomalie n'est ajoutée pour signaler leur omission.
- Le comportement de cardinalité est identique en strict et en lenient. En revanche, si le couple retenu est invalide, le strict lève l'exception et le lenient ajoute une anomalie ; il ne tente pas de récupérer une référence suivante.

**Tests repérés**

Les tests d'intégration actuels couvrent le round-trip général, mais aucun test ciblé n'a été repéré pour plusieurs `BillingReference`, pour une référence sans date suivie d'une référence avec date, ni pour la conservation de l'ordre des références.

**Conséquence**

Il ne s'agit pas seulement d'une limite à une occurrence : l'import peut construire un couple numéro/date qui n'existait pas comme tel dans le XML source. Il faut donc considérer le risque d'association erronée comme distinct de la simple perte des références supplémentaires.

#### BG-16 — Moyens de paiement

**Modèle**

- `InvoiceBase` contient un unique `?PaymentInfo`.
- `PaymentInfo` représente un code de moyen, un IBAN facultatif, un BIC facultatif et une référence de paiement facultative.
- Le constructeur accepte un `IBAN=null`. La validation considère l'IBAN comme recommandé pour les codes de virement courants, pas comme une obligation structurelle universelle.
- Les détails propres aux cartes et aux mandats ne sont pas représentés par ce modèle.

**Import**

- BT-20 est correctement chargé indépendamment du traitement de BG-16 depuis la correction PR #7.
- Pour BG-16, `loadPaymentInfo()` extrait séparément, au moyen de recherches XPath globales, le premier IBAN trouvé, le premier `PaymentMeansCode`, le premier `PaymentID` et le premier BIC.
- Les requêtes ne sont pas relatives à une occurrence précise de `cac:PaymentMeans`. En présence de plusieurs blocs, les valeurs facultatives manquantes dans le premier bloc peuvent donc être récupérées dans un bloc ultérieur et mélangées avec les champs du premier.
- Si aucun IBAN n'est trouvé, la méthode quitte immédiatement : aucun `PaymentInfo` n'est créé, même si un `PaymentMeansCode` est présent. Aucun avertissement ou anomalie n'est ajouté pour cette absence.
- Si plusieurs blocs contiennent des IBAN, seul le premier IBAN est retenu ; les autres moyens de paiement ne sont pas conservés.
- Ces limites de cardinalité et de regroupement sont identiques en strict et en lenient. Le lenient ajoute une anomalie pour un BIC invalide lorsqu'il peut conserver le reste, mais ne signale pas les occurrences ignorées ni le cas où aucun IBAN n'est présent.

**Export**

- `addPaymentMeans()` n'émet rien si `PaymentInfo` est absent ou si son IBAN est nul/vide.
- Bien que le modèle accepte un `PaymentInfo` sans IBAN, l'export supprime donc ce moyen de paiement.
- Un seul bloc est émis ; il n'existe pas de collection de moyens de paiement.

**Tests repérés**

Les tests couvrent un virement avec IBAN/BIC et BT-20 sans PaymentMeans. Aucun test ciblé n'a été repéré pour un moyen sans IBAN, plusieurs moyens, des champs répartis entre plusieurs blocs, ou un moyen de paiement non bancaire.

#### Conclusion et pistes, sans décision d'implémentation

Les deux groupes méritent une évolution du modèle si des factures entrantes réelles utilisent plusieurs occurrences :

1. Pour BG-3, une collection de références serait nécessaire pour préserver le nombre et l'ordre des groupes. L'import devrait lire chaque groupe comme une unité, afin de garder l'ID et la date associés. Une API scalaire existante pourrait être conservée pour compatibilité, mais il faudrait définir sa sémantique face à une collection.
2. Pour BG-16, une collection de moyens de paiement serait nécessaire pour une prise en charge complète des occurrences. Chaque `PaymentMeans` devrait être lu à partir de son propre nœud, sans requêtes globales indépendantes. Les données de compte devraient rester facultatives selon le type de moyen.
3. Dans les deux cas, le mode lenient devrait au minimum signaler les éléments non représentables plutôt que de les ignorer silencieusement. La politique stricte devra être décidée à partir des contraintes Peppol effectivement applicables, et non de la seule structure UBL générique.
4. Avant de modifier l'API, rechercher des exemples réels de factures entrantes comportant plusieurs références ou plusieurs moyens de paiement. La prise en charge des cartes et mandats peut rester hors périmètre si aucun besoin métier ne la justifie.

Aucun changement fonctionnel n'est introduit par cette analyse.

### 14.6 Analyse détaillée de PartyIdentification, PartyTaxScheme et PartyLegalEntity

#### Modèle PHP

- `Party` expose un seul `vatId` et un seul `companyId` ; il n'existe ni collection d'identifiants de partie ni collection de régimes fiscaux.
- `companyId` sert de substitut partiel à BT-29/BT-46 et représente également BT-30/BT-47. Ces notions UBL sont distinctes et peuvent porter des identifiants différents.
- Le modèle ne conserve pas les attributs `schemeID` de `PartyIdentification/ID` et `PartyLegalEntity/CompanyID`, ni l'identifiant du `TaxScheme` associé à `PartyTaxScheme`.
- Le nom commercial (`PartyName`) n'est pas distinct du nom légal (`PartyLegalEntity/RegistrationName`) ; ce point est déjà signalé dans la matrice.

#### Import

- Pour le vendeur, `loadSeller()` lit le premier `PartyLegalEntity/RegistrationName` et le premier `PartyTaxScheme/CompanyID`. Si l'un des deux est absent, la méthode quitte immédiatement et ne construit pas le vendeur. Cela peut faire perdre toute la partie alors que le XML contient une adresse, un EndpointID ou d'autres identifiants. Le départ anticipé ne produit pas d'anomalie spécifique en mode lenient.
- Pour l'acheteur, le nom est nécessaire ; la méthode quitte également si l'adresse ne fournit pas simultanément rue, ville, code postal et pays. Les données restantes de l'acheteur ne sont alors pas conservées, sans anomalie dédiée.
- Le numéro légal est lu exclusivement depuis le premier `PartyLegalEntity/CompanyID`. Les occurrences `PartyIdentification/ID` ne sont pas lues. Il n'existe pas de fusion explicite entre ces deux groupes.
- Le premier `PartyTaxScheme/CompanyID` est lu par XPath, sans parcourir chaque groupe ni vérifier le `cac:TaxScheme/cbc:ID` associé. En présence de plusieurs régimes fiscaux, les autres valeurs sont perdues.
- Pour `EndpointID`, le `schemeID` est conservé dans `ElectronicAddress`, avec le défaut historique `9925` si l'attribut est absent. Cette exception ne s'étend pas aux autres identifiants de partie.
- Les comportements d'omission et de cardinalité décrits ci-dessus sont identiques en strict et en lenient ; aucune anomalie n'est ajoutée pour les occurrences non représentées ou les retours anticipés liés aux données manquantes.

#### Export

- Le vendeur produit un `PartyIdentification` depuis `companyId`, puis produit également un `PartyLegalEntity/CompanyID` depuis cette même propriété. Aucun `schemeID` n'est écrit sur ces identifiants.
- L'acheteur écrit `companyId` dans `PartyLegalEntity/CompanyID`, mais n'écrit pas de `PartyIdentification` correspondant.
- Le vendeur écrit toujours un `PartyTaxScheme`, avec `CompanyID` vide si `vatId` est nul ; l'acheteur n'écrit ce groupe que si `vatId` est présent. Les deux chemins fixent `TaxScheme/ID` à `VAT`.
- L'export ne peut donc pas restituer plusieurs identifiants ou plusieurs régimes fiscaux, et peut changer la sémantique d'un identifiant en le plaçant dans un groupe différent.

#### Tests repérés et conséquences

Les tests de round-trip existants couvrent les valeurs usuelles (TVA, companyId, EndpointID) mais aucun test ciblé n'a été repéré pour : plusieurs PartyIdentification, des schemes non standards, plusieurs PartyTaxScheme, un TaxScheme différent de VAT, un vendeur sans VAT, ou un acheteur avec adresse incomplète.

Les écarts ne se limitent pas à la cardinalité : l'usage de `companyId` comme identifiant générique peut confondre des données qui ont des fonctions distinctes. Une évolution de modèle éventuelle devrait séparer au minimum les identifiants de partie, l'identifiant d'enregistrement légal et les identifiants fiscaux, chacun avec son scheme/code et sa cardinalité. Il n'est toutefois pas nécessaire d'introduire immédiatement toutes les collections UBL facultatives : il faut d'abord examiner des factures entrantes réelles, notamment françaises et luxembourgeoises, et décider quels identifiants sont utiles à conserver.

Aucune modification fonctionnelle n'est proposée ici. Les comportements de retour anticipé et les pertes silencieuses doivent être considérés comme des candidats à des tests dédiés, particulièrement en mode lenient.

### 14.7 Analyse détaillée de CommodityClassification et AdditionalItemProperty

#### BG-32 — CommodityClassification (BT-158)

- Le modèle `InvoiceLine` ne possède qu'un seul `itemClassificationCode` et un seul `itemClassificationListId`.
- L'import XPath récupère les occurrences `cac:CommodityClassification/cbc:ItemClassificationCode`, mais ne traite que le premier nœud.
- Le texte du code et l'attribut `listID` sont conservés. Si `listID` est absent ou vide, la valeur `STI` est utilisée par défaut.
- Les autres attributs éventuels du code, notamment `listVersionID`, `listAgencyID`, `listAgencyName` et `listName`, ne sont pas représentés dans le modèle.
- L'export ne produit qu'un seul groupe `CommodityClassification` et écrit uniquement `listID` sur `ItemClassificationCode`.
- Les occurrences supplémentaires et les attributs non modélisés sont donc perdus sans anomalie spécifique.

#### BG-31 — AdditionalItemProperty

- Aucun champ ou objet correspondant à `cac:AdditionalItemProperty` n'a été repéré dans `InvoiceLine`.
- L'import ne lit pas les propriétés complémentaires d'article.
- L'export ne les produit pas.
- Les noms et valeurs de propriété, ainsi que les éventuelles unités et métadonnées associées, ne peuvent donc pas être conservés lors d'un import puis d'un export.
- Aucun avertissement spécifique n'est émis pour cette perte.

#### Évaluation

La limitation de `CommodityClassification` est circonscrite : elle concerne les factures contenant plusieurs classifications ou des métadonnées de listes qui dépassent `listID`. Il n'est pas nécessaire de la corriger si les applications utilisatrices n'exploitent qu'une classification par article.

L'absence de `AdditionalItemProperty` est plus large, mais ce groupe sert à transporter des caractéristiques complémentaires propres aux articles. Son utilité dépend fortement du domaine métier et des factures entrantes. Avant d'ajouter un modèle générique de propriétés, il serait préférable de collecter quelques exemples réels et de vérifier si ces informations ont une valeur opérationnelle pour les applications qui utilisent la bibliothèque.

Aucune modification fonctionnelle n'est proposée à ce stade. Les deux cas doivent rester documentés comme pertes silencieuses potentielles en import strict comme en import lenient.


### 14.8 Synthèse transversale et ordre de priorité — état historique

Cette synthèse décrit l'état constaté avant les corrections des PR #13 à #15. Les constats sur BillingReference, PaymentMeans et les adresses partielles sont désormais supersédés par les sections de mise à jour ci-dessous et par la matrice principale. Elle est conservée comme trace de l'audit initial, pas comme liste actuelle de travaux.

La première passe met en évidence une distinction essentielle : les absences de champs facultatifs ne présentent pas toutes le même risque. Les problèmes les plus importants sont ceux qui peuvent rendre l'objet importé incomplet ou lui attribuer des données qui ne correspondent pas au même groupe XML.

#### A. À traiter en premier : fiabilité de l'import

1. **Vendeur et acheteur omis entièrement** : les conditions de retour anticipé de loadSeller() et loadBuyer() sont trop globales. Une TVA absente ou une adresse partielle ne devrait pas entraîner la perte de tous les autres attributs de la partie. Construire ce qui est disponible et signaler séparément les données manquantes.
2. **BillingReference** : les recherches globales indépendantes de l'ID et de la date peuvent associer deux éléments issus de références différentes. Lire chaque InvoiceDocumentReference comme un groupe indivisible. C'est un défaut de cohérence, même avant d'envisager une collection complète.
3. **PaymentMeans** : les champs extraits par XPath global peuvent provenir de blocs différents. Lire chaque PaymentMeans indépendamment ; ne pas imposer un IBAN à tout moyen de paiement représentable.
4. **currencyID** : les attributs des montants ne sont pas contrôlés. Un montant portant une devise différente de BT-5 risque d'être importé puis réémis dans la devise du document. Ce risque est documenté, mais les factures en devises étrangères étant extrêmement rares dans les usages actuels, ce point n'est pas prioritaire et ne justifie pas un chantier sans XML réel concerné.
5. **Pièces jointes** : les échecs de lecture (MIME, nom de fichier ou Base64) peuvent entraîner une omission silencieuse. Le mode lenient doit signaler la pièce jointe ignorée ; le comportement strict doit être défini et testé.

Ces points peuvent être traités en améliorant l'import et les anomalies sans nécessairement introduire immédiatement de grandes collections dans l'API publique.

#### B. À confirmer avec des factures réelles : évolution du modèle

- **Identifiants de partie** : séparer PartyIdentification, PartyLegalEntity/CompanyID et PartyTaxScheme/CompanyID, avec leurs schemes. C'est probablement le sujet de modèle le plus important pour l'interopérabilité entre logiciels et pays, mais il faut examiner des factures belges, françaises et luxembourgeoises avant de figer les classes et méthodes publiques.
- **BillingReference[]** : collection nécessaire pour conserver plusieurs références et leur ordre si ce cas est rencontré. Conserver éventuellement les méthodes scalaires historiques comme façade de compatibilité.
- **PaymentMeans[]** : collection nécessaire pour préserver plusieurs moyens. Les cartes et mandats peuvent rester non pris en charge si les flux réels n'en ont pas l'usage.
- **CommodityClassification[]** : collection et métadonnées de liste seulement si des factures réelles en ont besoin.

#### C. Acceptable en l'état, sous surveillance

- AdditionalItemProperty, Price/BaseQuantity, Price/AllowanceCharge, PayableRoundingAmount, contacts complets, adresse étendue, PayeeParty, TaxRepresentativeParty, cartes et mandats : ne pas implémenter par simple recherche de parité avec le tree UBL. Exiger un exemple réel ou un besoin métier.
- BT-6 / BT-111 : la devise comptable TVA reste une limitation assumée pour les factures émises par les applications actuelles. Elle demeure un risque possible à l'import, mais ne justifie pas à elle seule une évolution immédiate.
- Précision numérique : la PR #7 a corrigé le formatage des champs non-Amount et documenté les limites du float. Elle ne fournit pas une représentation décimale arbitraire exacte. Préserver la distinction entre Amount à deux décimales, prix/quantités/taux à précision adaptée, et valeurs déclarées dans le XML lors d'un import lenient.

#### D. Règle de conduite pour les corrections

Pour chaque cas : partir d'un XML réel anonymisé ; identifier la donnée perdue ou altérée ; définir le comportement strict et lenient ; ajouter un test ciblé ; vérifier le round-trip ; préserver les totaux déclarés à l'import lenient. Une correction de fiabilité de l'import peut précéder une refonte du modèle, mais elle ne doit pas masquer les données non représentables : celles-ci doivent être conservées ou signalées explicitement.

Cette synthèse termine la première passe d'analyse. Les priorités proposées sont des recommandations de fiabilisation, pas des changements fonctionnels déjà approuvés.


### 14.9 Mise à jour après intégration des PR #13 à #15 et prise en compte des notes de crédit

#### Corrections désormais intégrées

- **BG-3 BillingReference (PR #13)** : l'import lit désormais l'ID et la date depuis le même InvoiceDocumentReference. Le modèle reste limité à une seule référence ; les occurrences supplémentaires ne sont pas encore représentables.
- **BG-16 PaymentMeans (PR #14)** : InvoiceBase expose désormais une collection de PaymentInfo. Chaque PaymentMeans est importé comme un groupe cohérent et réémis séparément ; l'IBAN n'est plus une condition générale de représentation. Les cartes et mandats restent hors modèle.
- **Parties et adresses (PR #15)** : le vendeur n'est plus abandonné uniquement en l'absence de TVA. Rue, ville et code postal peuvent être null ; le code pays reste obligatoire. L'export et le rendu HTML tiennent compte de ces valeurs nullables.

Les descriptions historiques des sections 14.5 et 14.6 doivent donc être lues comme l'état avant correction. La matrice de couverture constitue désormais la référence synthétique à jour.

#### Périmètre CreditNote : modèle partagé, syntaxe distincte

PeppolCreditNote hérite de EN16931Invoice et réutilise InvoiceBase. Les setters métier et une grande partie des règles de calcul sont donc communs. L'export est spécialisé par CreditNoteXmlExporter, qui remplace la racine UBL, le type de document, le groupe de lignes et l'élément de quantité :

- Invoice / InvoiceTypeCode / InvoiceLine / InvoicedQuantity ;
- CreditNote / CreditNoteTypeCode / CreditNoteLine / CreditedQuantity.

Il ne faut pas conclure de cette réutilisation que la couverture de CreditNote est identique à celle d'Invoice. La lecture statique de XmlImporter révèle au moins trois XPath encore spécifiques à Invoice :

1. Le code de type est lu depuis cbc:InvoiceTypeCode, avec 380 comme valeur par défaut. Pour un CreditNote, le code se trouve dans cbc:CreditNoteTypeCode ; la classe PeppolCreditNote attend 381 par défaut, mais l'importeur lui transmet explicitement la valeur extraite ou le fallback 380.
2. Les lignes sont recherchées avec cac:InvoiceLine, alors que le document CreditNote contient cac:CreditNoteLine.
3. La quantité est lue depuis cbc:InvoicedQuantity, alors que CreditNote utilise cbc:CreditedQuantity.

Ces différences constituent un risque fonctionnel important à confirmer par un test ciblé : l'import d'un avoir pourrait ne pas charger ses lignes et utiliser un code type incorrect. Ce n'est pas corrigé dans la PR documentaire ; une correction fonctionnelle séparée devra adapter l'importeur sans casser le parcours Invoice.

#### Vérifications CreditNote à planifier

- Ajouter des fixtures UBL CreditNote et des tests d'import strict/lenient, puis vérifier le nombre de lignes, les quantités créditées et le code type.
- Vérifier les lignes, prix, TVA, remises/majorations, totaux déclarés et leur source de vérité en mode lenient.
- Tester l'export puis le round-trip CreditNote, y compris les signes et les valeurs négatives utilisées par les applications.
- Vérifier les références à la facture d'origine, les codes de type autorisés et les règles Peppol BIS / UBL.BE applicables aux notes de crédit.
- Garder distinctes les conclusions sur Invoice et CreditNote dans les tests et dans la matrice ; une classe partagée ne prouve pas une syntaxe identique.

#### Priorités révisées

Les corrections des PR #13 à #15 ferment les problèmes de regroupement et de construction des parties identifiés lors de la première passe. Les prochains sujets à examiner sont la couverture d'import CreditNote et les pertes silencieuses de pièces jointes. Les contrôles currencyID / devises étrangères restent documentés mais ne sont pas prioritaires compte tenu de leur rareté dans les flux actuels.



---

## 14. Prise en charge des réponses Peppol (ApplicationResponse)

La PR #18 étend PHPPeppol au-delà des documents de facturation Invoice et CreditNote, avec la prise en charge des deux transactions Peppol 3.0 qui utilisent la racine UBL `ApplicationResponse` :

- **Invoice Response 3.0** (`urn:fdc:peppol.eu:poacc:trns:invoice_response:3`) : réponse métier liée à une facture ou à une note de crédit.
- **Message Level Response 3.0** (`urn:fdc:peppol.eu:poacc:trns:mlr:3`) : réponse technique au traitement d'un message Peppol, dont la référence vise l'identifiant du message d'origine et non le numéro de facture.

Le modèle commun `ApplicationResponse` distingue ces transactions de l'ancien profil IMR. La prise en charge fonctionnelle inclut :

- import des deux types de messages depuis UBL ;
- conservation des références documentaires et des informations de statut, dont les codes et textes de motif ;
- conservation des diagnostics par ligne, notamment l'identifiant de ligne, le code, la description et les raisons associées ;
- préservation des codes de réponse inconnus afin d'éviter une perte silencieuse lors de l'import ;
- export XML et rendu HTML avec libellés français, néerlandais et anglais ;
- un exemple d'utilisation couvrant l'import, la création, l'export et le rendu.

### Couverture de tests et limites connues

Les fixtures anonymisées `tests/fixtures/InvoiceResponse/accepted.xml` et `tests/fixtures/MessageLevelResponse/accepted.xml` couvrent les cas d'acceptation. Le rejet MLR et ses diagnostics sont couverts par un cas synthétique ; aucun exemple réel de rejet n'était disponible au moment de l'implémentation. Il restera utile de compléter les tests lorsqu'un message de rejet réel pourra être anonymisé, ainsi qu'avec des cas plus variés de réponses conditionnelles, de paiements et de réponses multiples.

L'export XML et le rendu HTML sont implémentés, mais la bibliothèque ne réalise pas une validation complète des documents générés par les XSD et règles Schematron Peppol officiels. Cette validation normative complète reste hors périmètre, comme pour le reste de l'audit.

Ces transactions constituent une famille documentaire distincte : leurs champs ne sont donc pas ajoutés aux tableaux BT/BG de la matrice Invoice/CreditNote. Leur prise en charge est décrite ici pour garder une vue d'ensemble des formats Peppol gérés par la bibliothèque.
