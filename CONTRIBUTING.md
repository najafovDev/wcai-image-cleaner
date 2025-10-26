# Contributing

Thanks for helping improve WCAI Image Cleaner!

## Development Setup
1. Clone the repo and install dev tools:
   ```bash
   composer install
   ```
2. Run coding standards:
   ```bash
   composer lint
   ```

## Branching
- `main`: stable.
- `develop`: active development.
- feature branches: `feature/<topic>`

## Commits
- Conventional commits are recommended:
  - feat:, fix:, docs:, chore:, refactor:, test:, ci:

## Releasing
1. Bump plugin version constant in code.
2. Update `CHANGELOG.md`.
3. Create a tag `vX.Y.Z` and push.
4. GitHub Actions will attach a built ZIP to the release.

## Security
Please see `SECURITY.md`.
