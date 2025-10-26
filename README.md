# WCAI Image Cleaner

AI-powered WordPress/WooCommerce plugin that **scans product images**, flags those containing **watermarks/brand text/labels**, and lets the user **manually delete** flagged images. No automatic deletion, by design.

> Images are sourced from marketplaces (e.g., eBay). The goal is to detect and clean up images that contain brand names or other text overlays before publishing/ads syncing.

## Features
- Queue background **scan jobs** (Action Scheduler).
- **Detect** potential watermarks/text overlays with an AI model.
- **Review & confirm** deletions (no auto-delete).
- **Logs & results** UI with sorting and filters.
- Safe DB schema (jobs, logs, results) with lifecycle hooks on activation/deactivation.
- Planned: Google Merchant resync after deletions.

## Requirements
- PHP 8.0+
- WordPress 6.0+
- WooCommerce 7.0+
- OpenAI API key (for vision analysis) stored via plugin settings.

## Development
This repository is structured as a standard WordPress plugin project. The plugin code lives in `wcai-image-cleaner/`.

### Getting started
```bash
# 1) Install dev deps (PHPCS + WPCS)
composer install

# 2) Lint/coding standards
composer lint
```

### Build a release ZIP
A GitHub Action builds a production ZIP on tags. Locally you can run:
```bash
bash .github/scripts/build-zip.sh
```
The artifact will be created under `./dist/`.

### Versioning
Use semantic versioning. Bump the version constant and tag the repo:
```bash
git tag v0.3.0
git push origin v0.3.0
```

## Configuration
Set your OpenAI API key in **Settings → WCAI Image Cleaner**. The plugin **does not** auto-delete images; it flags them and lets you confirm deletions.

## Security & Privacy
- Images under the local `uploads/` path may be sent to the AI provider for analysis (base64) when opted-in/configured.
- No marketplace credentials are stored by default.
- See [SECURITY.md](SECURITY.md) and [CONTRIBUTING.md](CONTRIBUTING.md) for reporting vulnerabilities.

## Roadmap
- Post-deletion **Google Merchant Center** sync flow.
- Bulk-actions UX and better diff previews.
- Advanced heuristics to reduce false positives.

## License
MIT © 2025 WCAI Team
