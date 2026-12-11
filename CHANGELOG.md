# Changelog

This project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- First version.
- Chat widget as a Symfony UX Stimulus controller (`si-gi--ragflow-bundle--chat`), loaded with AssetMapper or Webpack Encore through `assets/controllers.json`.
- Markdown rendering of answers with marked, sanitized with DOMPurify (tables, nested lists, headings, blockquotes, code blocks). Images and non-HTTP links are blocked. Both libraries are installed by the application.
- `answer` and `error` DOM events dispatched by the widget.
