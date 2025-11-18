# Sistema di Gestione Autodemolizioni

Sistema completo per la gestione di autodemolizioni, certificati di rottamazione, bonifiche e registri.

## Tecnologie Utilizzate

- PHP
- MySQL
- Composer
- dompdf (per generazione PDF)
- PHPMailer (per invio email)
- FPDF/FPDI (per manipolazione PDF)

## Struttura del Progetto

```
public_html/
├── assets/          # CSS e JavaScript
├── includes/        # File di configurazione e funzioni
├── pages/           # Pagine dell'applicazione
├── templates/       # Template HTML e email
├── uploads/         # File caricati dagli utenti
└── vendor/          # Dipendenze Composer
```

## Installazione

1. Clona il repository
2. Installa le dipendenze con Composer:
   ```bash
   cd public_html
   composer install
   ```
3. Configura i file di configurazione in `includes/`:
   - `config.php` - Configurazione principale
   - `db.php` - Credenziali database
   - `config.email.php` - Configurazione email

## Note Importanti

⚠️ **I file di configurazione con credenziali sensibili sono esclusi dal repository per sicurezza.**

Dopo il clone, è necessario creare manualmente i file:
- `public_html/includes/config.php`
- `public_html/includes/config.production.php`
- `public_html/includes/config.email.php`
- `public_html/includes/db.php`

## Licenza

Proprietario - Autodemolizioni Europa

