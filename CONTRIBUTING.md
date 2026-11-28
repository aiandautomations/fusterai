# Contributing to FusterAI

Thanks for helping improve FusterAI! Bug reports, documentation fixes and pull requests are all welcome.

## Getting set up

Follow the [Installation Guide](docs/installation.md) (Docker or manual), then load demo data:

```bash
php artisan fusterai:install --demo   # login: admin@fusterai.com / password
composer run dev                      # web server, Horizon, Reverb, scheduler, Vite
```

## Making a change

1. Fork the repo and create a branch: `git checkout -b feat/your-feature`
2. Follow the existing structure: thin controllers, business logic in `app/Services`, authorization in Policies, validation in Form Requests.
3. Keep every query scoped to the current workspace.
4. Write tests for new behaviour (Pest, in `tests/`).
5. Run the checks before pushing:

```bash
composer test                 # Pest test suite
vendor/bin/pint               # PHP formatting
composer analyse              # PHPStan
npm run lint && npm run typecheck && npm run format:check
```

6. Open a pull request against `main` describing what changed and why.

## Commit messages

We use [Conventional Commits](https://www.conventionalcommits.org/):

```
feat:     new feature
fix:      bug fix
docs:     documentation only
refactor: code change without feature/fix
test:     adding or updating tests
chore:    maintenance (deps, config, CI)
```

## Building a module

To add functionality without changing core code, build a module. See the [Module Development Guide](docs/modules.md).

## Reporting security issues

Please do not open public issues for security problems. See [SECURITY.md](SECURITY.md).
