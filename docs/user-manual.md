# Ideafluxstudio_crm — User Manual (v2.0)

1. **Getting Started**: Log in using your provisioned Owner account. Configure your Business Profile, Tax/GSTIN, and Invoice Defaults under **Settings**.
2. **Dashboard**: Filter KPIs and all 14 Chart.js visualizations across Today, Yesterday, 7/30 Days, This/Previous Month, Quarter, Year, or Custom Range.
3. **Customers**: Track individual and business clients, GSTIN, billing totals, outstanding balances, linked invoices, payments, quotations, and notes.
4. **Leads & Deals**: Manage opportunities in Kanban (drag-and-drop) or List view. Duplicate detection protects against creating duplicate customers during conversion.
5. **Products & Services**: Reusable catalog items with HSN/SAC, default pricing, and tax rates.
6. **Quotations & Invoices**: Server-side GST (CGST+SGST / IGST) and non-GST calculation inside transactions, preserved business snapshots on issued invoices, real PDF download, and print view.
7. **Payments**: Record partial or full payments with idempotency keys and controlled reversal workflows.
8. **Expenses**: Track categories, vendors, and validated receipt uploads.
9. **Reports**: 12 authoritative reports with date filtering, CSV export, and print layouts.
10. **AI Assistant**: Ask questions backed by allowlisted server-side tools. All mutations require explicit Owner approval.
11. **Managers & Permissions**: Owner creates Managers and assigns granular per-module permissions stored in MariaDB/MySQL.
12. **Backup & Restore**: Create SHA-256 verified backups (API keys and secrets excluded) and restore safely with automatic pre-restore recovery backups.
13. **Demo Data & Reset**: Demo records use `is_demo = 1` for safe, exact cleanup without touching real data or the Owner account.
