# Contributing

Issues and pull requests are welcome in English or Spanish. Before a large change, open an issue, because the main decisions are already written in [docs/adr](docs/adr).

*Puedes escribir en español o en inglés. Antes de un cambio grande, abre un issue: las decisiones principales ya están en [docs/adr](docs/adr).*

## Set up

You need Docker, Node.js 24 or newer, and Google Chrome for the browser tests. PHP and Composer run inside Docker.

```sh
git config core.hooksPath .githooks
npm install
npm run env start
npm run composer install
```

The site opens at `http://localhost:8893`, with user `admin` and password `password`. Activate WP Open Builder from the Plugins screen.

On Windows, clone the project inside WSL. Installing the PHP libraries through a Windows folder takes many minutes instead of seconds.

## Check your change

| Command | What it checks |
|---|---|
| `npm run test:php` | PHP tests with a real WordPress and database |
| `npm run test:browser` | The plugin in a real browser |
| `npm run typecheck` | TypeScript |
| `npm run composer lint` | WordPress coding and security rules |
| `npm run composer analyse` | PHP types |
| `npm run check:privacy` | Keys and personal data |

GitHub runs all of them on every supported version of WordPress and PHP.

## Rules

- Code, comments and commits are in English. The interface is in English and Spanish: after changing a text, run `npm run i18n` and translate it in `languages`.
- Use the noreply email that GitHub gives you. This repository is public, and a check rejects real addresses.
- Every bug fix comes with a test that would have caught it.
- Do not copy code from other builders. Contributions are published under GPL-2.0-or-later.
