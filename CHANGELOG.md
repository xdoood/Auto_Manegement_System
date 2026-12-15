# Changelog

All notable changes to this project are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and release versions follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-12-15

### Added

- Added a schema-only SQL installer and a command-line administrator setup that generates a unique password for each account it creates.
- Documented local XAMPP installation, role permissions, application architecture, and configuration.

### Changed

- Moved workshop records and account management to MariaDB/MySQL through PDO on the SQL branch.
- Enabled account creation and editing by administrators and vehicle registration by customers.
- Added environment-based application URL and database settings with compatibility for the original local checkout.
- Recorded manager-entered opening inventory balances in the stock ledger while retaining approval for manager adjustments to existing balances.

### Fixed

- Replaced the installation reference to an untracked demo dump with a schema containing no business records.
- Associated sign-in labels with their fields and corrected the incorrect-password message on Profile.

### Security

- Required a CSRF-protected POST request to sign out and removed shared demo credentials from the sign-in screen.
- Denied HTTP access to hidden paths under Apache and disabled directory indexing.

### Known limitations

- The schema installs a fresh database. Existing data requires a separate migration.
- Bootstrap is loaded from a CDN. Public deployments require additional server and authentication hardening.

[Unreleased]: https://github.com/xdoood/Auto_Manegement_System/compare/v1.0.0...mysql-simple
[1.0.0]: https://github.com/xdoood/Auto_Manegement_System/releases/tag/v1.0.0
