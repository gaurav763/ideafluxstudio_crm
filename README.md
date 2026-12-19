# Ideafluxstudio_crm

Full-stack Business CRM, GST Billing, Analytics, Backup/Restore, and AI-Assisted Management Software built with **PHP 8.3+**, **MariaDB / MySQL**, **HTML5**, **CSS3**, **Vanilla JavaScript**, **Chart.js** (bundled locally), and **Tabler inline SVG icons**.

## Features

- **Authentication & Security**: Shared Owner & Manager login, `password_hash()`/`password_verify()`, DB-backed session revocation, login rate limiting, CSRF protection, PDO prepared statements (`EMULATE_PREPARES=false`), AES-256-GCM encryption at rest for AI API keys, SSRF protection, and protected `/storage`.
- **Owner & Manager RBAC**: Granular per-Manager permissions stored in the database and enforced server-side.
- **Core CRM**: Customers (with 6-tab detail view), Leads & Deals (Kanban drag-and-drop + List + duplicate-aware customer conversion), Products & Services, Tasks & Reminders.
- **Billing & Financials**: Quotations (with conversion to invoice), Invoices (Standard, GST CGST+SGST / IGST, Non-GST, Proforma, Credit Note) with server-side transactional calculations, preserved issue-time snapshots, pure-PHP vector PDF 1.4 downloads, Payments (idempotency & reversal), Expenses (with validated receipt uploads).
- **Dashboard & Reports**: Date-range filters with previous-period comparison, KPI cards, 14 interactive Chart.js visualizations, and 12 exportable/printable reports.
- **AI Assistant**: Multi-provider support (OpenAI, OpenRouter, Anthropic Claude, Google Gemini, Custom OpenAI-compatible) plus a private tool-backed Local Engine, allowlisted backend tools (no arbitrary SQL), scoped memory, versioned system prompt, and Owner-only approval workflow for all mutations.
- **Settings Center**: 15 categories including Business Profile, Invoice Defaults, Appearance & Live Preview, Regional Preferences, Backup & Restore (SHA-256 verified gzip archives excluding secrets), Activity Logs, Demo Data Cleanup (`is_demo = 1`), and a 20-topic searchable Help Manual.

## Quick Setup (XAMPP / LAMP)

1. Clone this repository into your web root (e.g., `htdocs/ideafluxstudio_crm`).
2. Import `database/schema.sql` into MySQL/MariaDB.
3. Configure database credentials via environment variables (`YBT_DB_HOST`, `YBT_DB_NAME`, `YBT_DB_USER`, `YBT_DB_PASS`, `YBT_BASE_PATH`) or update `config/config.php`.
4. Seed initial demo data:
   ```bash
   php database/seed.php
   ```
5. Open `http://localhost/ideafluxstudio_crm/` in your browser.

### Default Demo Accounts (remove via Settings -> Demo Data & Reset for production)
- **Owner:** `owner@ybt.demo` / `Owner@12345`
- **Manager:** `manager@ybt.demo` / `Manager@12345`

## Documentation
- [Installation Guide](docs/installation.md)
- [User Manual](docs/user-manual.md)
- [AI Configuration Guide](docs/ai-configuration.md)
- [Backup & Restore Guide](docs/backup-restore.md)
