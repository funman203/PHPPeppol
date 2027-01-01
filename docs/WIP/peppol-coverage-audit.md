# Audit de couverture UBL / Peppol BIS Billing — suivi WIP

> **Statut général :** WIP — cadrage et premières observations effectués ; audit exhaustif non commencé.  
> **Dernière mise à jour :** 2027-01-01  
> **Périmètre initial :** facture UBL 2.1 selon Peppol BIS Billing 3.0.  
> **Règle de travail :** ce document est le journal de référence du chantier. Mettre à jour les statuts, constats, preuves et décisions au fil des travaux, plutôt que de conserver des constats uniquement dans les échanges.

---

## 1. Objectif

Établir une vision vérifiable de la capacité de PHPPeppol à représenter, importer, exporter et valider les informations d'une facture UBL conformément au profil Peppol BIS Billing 3.0.

Le travail doit permettre de répondre, pour chaque élément du tree :

1. L'élément est-il représentable dans le modèle PHP ?
2. La cardinalité du profil est-elle respectée par le modèle (élément absent, unique ou répétable) ?
3. L'importateur lit-il correctement l'élément et ses attributs ?
4. L'exportateur le produit-il au bon endroit, dans le bon ordre et avec les bons attributs ?
5. Le contenu est-il vérifié (format, liste de codes, schemeID, checksum, décimales, etc.) ?
6. Les règles de cohérence EN 16931 / Peppol qui concernent cet élément sont-elles vérifiées ?
7. Existe-t-il des tests démontrant ces comportements ?

Le résultat recherché n'est pas simplement une liste de propriétés PHP. Il doit montrer les écarts entre la norme et chacune des couches de la bibliothèque, avec des preuves permettant de les traiter ensuite.

## 2. Référentiel normatif et périmètre

### 2.1 Référentiel cible

Référence de travail retenue au 2027-01-01 :

- **Peppol BIS Billing 3.0, version 3.0.22** : https://docs.peppol.eu/poacc/billing/3.0/bis/
- **Tree syntaxique de l'Invoice UBL** : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/
- **Règles de validation de la transaction** : section 15 et section 16 du document BIS ci-dessus.
- **Règles EN 16931 liées à UBL** : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- **Listes de codes Peppol** : section 12 du document BIS et les listes de codes officielles référencées par ces pages.

La page du tree consultée porte le libellé « May 2026 Release ». La page de spécification BIS consultée annonce la version 3.0.22. Les liens non versionnés peuvent évoluer : noter la version réellement consultée et la date de consultation lors de chaque mise à jour importante.

**Ne pas utiliser la documentation /upcoming comme référence d'implémentation pour ce chantier** : elle décrit la version 3.1.0 en préparation, et non le périmètre 3.0.22 retenu.

### 2.2 Périmètre fonctionnel

Inclus dans la première passe :

- le document racine Invoice et tous les groupes/éléments du tree Peppol BIS Billing 3.0 ;
- les éléments UBL et attributs associés, y compris les attributs obligatoires ou conditionnels ;
- les règles EN 16931 et Peppol applicables à une Invoice ;
- l'import, l'export, le modèle et la validation PHP existants ;
- les extensions belges lorsque le code les applique, mais identifiées séparément des règles génériques Peppol.

À traiter comme périmètres liés, mais distincts :

- **CreditNote** : la bibliothèque possède également un parcours d'avoir. Après l'audit Invoice, faire une passe parallèle à partir du tree CreditNote (ne pas supposer que le tree Invoice est interchangeable avec celui de CreditNote).
- **UBL.BE** : inventorier les règles nationales et les restrictions propres au profil belge dans une section séparée.
- **ApplicationResponse / DocumentResponse** : ces objets ne font pas partie de la couverture Invoice initiale.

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

## 4. Format de la matrice de couverture

La matrice finale devra couvrir les éléments du tree, pas seulement les propriétés de InvoiceBase.

Colonnes requises :

| Colonne | Contenu |
|---|---|
| Référence | BT / BG si disponible ; sinon identifiant syntaxique UBL |
| Terme | Libellé métier officiel |
| Chemin UBL | Chemin complet cac:/cbc: et attribut éventuel |
| Cardinalité | Cardinalité de l'élément et contexte du groupe parent |
| Modèle PHP | Classe / propriété / méthode ; absent ou cardinalité insuffisante |
| Import | Absent / complet / partiel ; gestion des valeurs invalides |
| Export | Absent / complet / partiel ; ordre et attributs inclus |
| Validation valeur | Aucune / format / liste de codes / checksum / autre contrôle technique |
| Validation métier | Règles BR / PEPPOL / nationales contrôlées |
| Tests | Noms des tests ou fixtures qui démontrent le comportement |
| État | Statut normalisé défini ci-dessous |
| Écart / action | Description précise du manque ou de la décision |

### 4.1 Statuts normalisés

Employer ces statuts dans le document et la matrice :

- **À auditer** : pas encore examiné.
- **Absent** : aucune représentation ou prise en charge trouvée.
- **Partiel** : une partie des informations est représentée, importée, exportée ou validée.
- **Présent non vérifié** : le code semble le prendre en charge, mais l'absence de tests ou l'analyse incomplète empêche de conclure.
- **Couvert et testé** : modèle, import/export et comportement pertinent sont démontrés par des tests.
- **N/A** : élément non applicable au profil ou exclu du périmètre, avec justification.
- **À confirmer** : documentation/code contradictoires ou incertitude sur le comportement réel.

Ne pas attribuer « Couvert et testé » sur la seule base de l'existence d'une propriété. Vérifier également l'import, l'export, les cardinalités et les attributs associés.

### 4.2 Échelle de validation des valeurs

Pour chaque champ dont le contenu est normalisé, préciser le contrôle réellement effectué :

- **Aucun** : aucune vérification propre au champ.
- **Présence** : non vide / obligatoire contrôlé.
- **Format** : forme syntaxique vérifiée (date, longueur, expression régulière, etc.).
- **Liste** : appartenance à une liste de codes vérifiée.
- **Checksum** : algorithme de contrôle vérifié.
- **Contexte** : validité du code ou de l'identifiant vérifiée en tenant compte d'autres champs.
- **Normatif** : contrôle correspondant à une règle officielle identifiée et testée.

Plusieurs niveaux peuvent être renseignés lorsqu'ils sont indépendants. Toujours préciser la source/version de la liste de codes.

Exemples de distinction à conserver :
- une regex IBAN ne prouve pas la validité du checksum IBAN ;
- deux lettres pour un pays ne prouvent pas l'appartenance à ISO 3166-1 alpha-2 ;
- un code trouvé dans une liste locale n'est conforme que si cette liste correspond à la liste et à la version requises par le profil ;
- le contrôle syntaxique d'un identifiant d'entreprise n'est pas nécessairement un contrôle légal de son existence.

## 5. Étapes du chantier et progression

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

**Statut : à faire**

À partir du tree officiel, parcourir le document dans son ordre XML et inventorier chaque nœud :
- document racine et en-tête ;
- période de facturation ;
- références de commande, facture précédente, contrat, projet, avis et documents justificatifs ;
- vendeur, acheteur, bénéficiaire du paiement (Payee) et représentant fiscal ;
- livraison ;
- moyens et conditions de paiement ;
- remises et majorations au niveau document ;
- totaux TVA et ventilations ;
- totaux monétaires ;
- lignes, périodes de ligne, références, remises/majorations, article, classification, prix et TVA.

Pour chaque nœud :
1. reporter le chemin XML exact ;
2. identifier le BT/BG correspondant ;
3. noter la cardinalité telle qu'exposée par le tree ;
4. noter les attributs et cardinalités propres ;
5. relever les conditions textuelles associées au tree ;
6. noter si l'élément est dans un groupe facultatif ou répétable.

Ne pas commencer par le code PHP : la liste de référence doit être complète avant le rapprochement avec l'implémentation.

Livrable attendu : inventaire exhaustif de tous les nœuds du tree Invoice, intégré à la matrice.

### Étape 2 — Audit du modèle PHP

**Statut : à faire ; premiers constats en section 6**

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

**Statut : à faire**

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

**Statut : à faire**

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

**Statut : à investiguer**

La documentation du dépôt contient des traces d'une implémentation Schematron annoncée comme terminée, mais l'état réel doit être vérifié dans les fichiers actuels avant toute décision.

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
| Texte du motif d'exonération TVA | cbc:TaxExemptionReason | VatBreakdown contient exemptionReason (code) ; pas de propriété texte repérée | Vérifier la distinction code / texte dans importer/exporter |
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

### 6.5 État réel de la validation Schematron : à confirmer

Le dépôt contient docs/IMPLEMENTATION_COMPLETE.md et docs/XSLT_TROUBLESHOOTING.md, qui décrivent une implémentation Schematron comme complète.

Lors de la première inspection du snapshot main :
- Composer exige ext-dom, ext-xml et ext-libxml, mais pas ext-xsl ;
- le fichier bin/validate-Invoice examiné importe la facture et appelle validate() ; ses options visibles portent sur JSON et les couleurs, pas sur --schematron ;
- le code source SchematronValidator annoncé dans les anciens documents n'a pas été retrouvé via les premières recherches de code ;
- la documentation annonce des options / fichiers qui ne correspondent pas au contenu examiné.

**Conclusion provisoire :** les documents Schematron semblent potentiellement obsolètes ou liés à une ancienne version du dépôt. Ne pas affirmer que Schematron est opérationnel ou absent avant un inventaire exhaustif de l'arbre Git, des ressources, des scripts et des workflows. Corriger la documentation seulement après avoir établi l'état réel.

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
| 2027-01-01 | 0 — Cadrage | Référentiel Peppol 3.0.22 identifié ; premières classes, import/export et validations parcourus ; constats préliminaires consignés | Continuer par l'inventaire exhaustif du tree Invoice, puis remplir le mapping sans modifier le code |

---

## 9. Références

- Peppol BIS Billing 3.0.22 : https://docs.peppol.eu/poacc/billing/3.0/bis/
- Tree UBL Invoice : https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/
- Règles EN 16931 liées à UBL : https://docs.peppol.eu/poacc/billing/3.0/rules/ubl-tc434/
- Documentation des listes de codes : chapitre 12 de la spécification Peppol BIS ci-dessus.
- Schémas UBL et namespaces : chapitre 14 de la spécification Peppol BIS ci-dessus.

