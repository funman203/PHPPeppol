# Scripts CLI

Ce répertoire contient les outils en ligne de commande pour la bibliothèque Peppol Invoice.

## 📋 Scripts disponibles

### validate-invoice

**Validation de factures UBL/Peppol (règles PHP Business Rules)**

```bash
# Validation PHP
./bin/validate-invoice facture.xml

# Export JSON du rapport
./bin/validate-invoice facture.xml --json > rapport.json

# Aide
./bin/validate-invoice --help
```

**Options** :
- `--json` : Format de sortie JSON
- `--no-color` : Désactive les couleurs
- `-h, --help` : Affiche l'aide

---

## 🚀 Workflow recommandé

```bash
# 1. Installer les dépendances
composer install

# 2. Valider une facture
./bin/validate-invoice facture.xml
```

---

## 🔧 Développement

### Ajouter un nouveau script

1. **Créer le fichier**
   ```bash
   touch bin/mon-script.php
   chmod +x bin/mon-script.php
   ```

2. **Ajouter le shebang**
   ```php
   #!/usr/bin/env php
   <?php
   declare(strict_types=1);

   // Autoload
   require __DIR__ . '/../vendor/autoload.php';

   // Votre code...
   ```

3. **Tester**
   ```bash
   php bin/mon-script.php
   # OU
   ./bin/mon-script.php
   ```

### Bonnes pratiques

- ✅ Toujours utiliser `declare(strict_types=1);`
- ✅ Gérer les arguments avec `$argv`
- ✅ Retourner des codes de sortie appropriés (`exit(0)` ou `exit(1)`)
- ✅ Afficher des messages clairs avec emojis/couleurs
- ✅ Supporter `--help` pour l'aide
- ✅ Gérer les erreurs avec try/catch
- ✅ Vérifier les prérequis (extensions, fichiers)

### Codes de sortie standards

| Code | Signification |
|------|---------------|
| `0` | Succès |
| `1` | Erreur générale |
| `2` | Usage incorrect |
| `255` | Erreur fatale PHP |

---

## 📚 Exemples d'utilisation

### Validation batch

```bash
# Valider tous les XML d'un répertoire
for file in invoices/*.xml; do
    ./bin/validate-invoice "$file" --json >> results.json
done
```

### Intégration CI/CD

```yaml
# .github/workflows/validate.yml
- name: Validate invoices
  run: |
    for file in tests/fixtures/*.xml; do
      php bin/validate-invoice "$file"
    done
```

---

## 🐛 Troubleshooting

### Script non exécutable

```bash
chmod +x bin/validate-invoice
```

### Autoload non trouvé

```bash
# Réinstaller les dépendances
composer install
```

---

## 📖 Documentation

- [Quick Fix Composer](../QUICK_FIX.md)
- [Fix erreur Composer](../FIX_COMPOSER_ERROR.md)

---

**Dernière mise à jour** : 31 décembre 2026