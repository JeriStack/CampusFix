# Contributing to CampusFix

Thank you for your interest in contributing to **CampusFix**! This guide covers our branching workflow, local development setup, coding standards, and pull request process.

Please review our [Code of Conduct](CODE_OF_CONDUCT.md) before participating. To report a security issue, follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

---

## Branching Workflow

CampusFix follows a structured multi-branch workflow:

| Branch | Purpose | PR Target For |
| --- | --- | --- |
| `main` | Production-ready releases (`v2.x`) | Releases promoted from `develop` or urgent hotfixes |
| `develop` | Staging / integration branch | Day-to-day features, bug fixes, security, and UI/UX PRs |
| `release/*` | Major version branches (created when needed) | Large breaking overhauls prior to staging |

### Creating a Working Branch

1. Branch off `develop`:
   ```sh
   git checkout develop
   git pull origin develop
   git checkout -b feat/short-description
   ```
2. Use clear branch prefixes: `feat/`, `fix/`, `docs/`, `refactor/`, `test/`, `chore/`.

---

## Local Development Setup

See [docs/guides/local-setup.md](docs/guides/local-setup.md) for full setup instructions (Docker Compose, PHP built-in server, and XAMPP).

Quick start with Docker:
```sh
cp .env.example .env
# Edit .env to set DB_PASSWORD and MYSQL_ROOT_PASSWORD
docker compose up --build
```

Install development QA tools (PHPStan & PHPUnit):
```sh
composer install
```

---

## Quality Checks Before Opening a PR

Run the full local verification suite before pushing:

```sh
composer validate --strict
composer check
```

This executes:
- **PHP syntax lint** across `config/`, `src/`, `public/`, and `tests/` (`composer lint`)
- **Static analysis & type-checking** via PHPStan level 5 (`composer analyse`)
- **Unit tests** via PHPUnit (`composer test:unit`)

When making database or HTTP changes, also verify the Docker stack builds and serves cleanly:
```sh
docker compose up --build -d
```

---

## Commit & Pull Request Guidelines

- Follow clear, conventional commit subjects (e.g., `feat: ...`, `fix: ...`, `docs: ...`, `refactor: ...`, `ci: ...`).
- Keep PRs focused on a single issue or feature and link the corresponding GitHub Issue (`Closes #123`).
- Include before/after screenshots for UI/UX changes.
- Never commit `.env`, credentials, `vendor/`, or test upload binaries in `public/assets/uploads/`.
- All required CI checks (`Lint, static analysis & unit tests`, `Integration tests (PHP + MySQL)`, and `Production Docker build & smoke check`) must pass before merging.
