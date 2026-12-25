#!/bin/sh
# Updates the translation files from the source strings. Run with: npm run i18n
set -e
po=languages/wp-open-builder-es_ES.po
wp i18n make-pot . languages/wp-open-builder.pot --exclude=tests,examples,dist,editor,vendor,vendor-prefixed,node_modules --headers='{"POT-Creation-Date":"","Report-Msgid-Bugs-To":"https://github.com/alejandroyusti/wp-open-builder/issues"}'
[ -f "$po" ] && wp i18n update-po languages/wp-open-builder.pot "$po"
wp i18n make-php languages
