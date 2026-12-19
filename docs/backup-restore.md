# Backup & Restore Guide

- Navigate to **Settings -> Backup & Restore**.
- Backups are stored privately inside `storage/backups/` with SHA-256 checksums.
- Production secrets, `.app.key`, password hashes, and encrypted API keys are strictly excluded from downloadable backups.
- Before any restore executes, the system verifies the archive checksum and automatically creates a `recovery` backup.
- Downloads are served strictly through authenticated `download.php?type=backup&id=...` with path traversal protection.
