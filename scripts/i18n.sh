#!/bin/sh
# Updates the translation files from the source strings. Run with: npm run i18n
set -e
po=languages/wp-open-builder-es_ES.po
# It reads the built editor too, which needs more memory than usual.
wpi() { php -d memory_limit=1G "$(command -v wp)" --skip-plugins --skip-themes i18n "$@"; }
wpi make-pot . languages/wp-open-builder.pot --exclude=tests,examples,dist,editor,vendor,vendor-prefixed,node_modules --headers='{"POT-Creation-Date":"","Report-Msgid-Bugs-To":"https://github.com/alejandroyusti/wp-open-builder/issues"}'
[ -f "$po" ] && wpi update-po languages/wp-open-builder.pot "$po"
wpi make-php languages
