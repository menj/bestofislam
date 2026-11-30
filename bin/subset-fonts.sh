#!/bin/sh
# Subsets the Latin text fonts in assets/fonts to the scripts the site uses:
# Latin with its extensions (transliteration: ā ḥ ṣ ʿ ʾ, and Vietnamese
# names), Greek, punctuation, arrows, box drawing and the Egyptological
# alef. Cyrillic and other scripts are dropped; the browser falls back to a
# system font for any stray character. The Arabic fonts in assets/fonts/scripts
# are left alone. Needs fonttools with brotli:  pip install fonttools brotli
# Run from the theme root:  sh bin/subset-fonts.sh   (1.166.0)
set -e
U="U+0000-02FF,U+0300-036F,U+0370-03FF,U+1E00-1EFF,U+1F00-1FFF,U+2000-206F,U+2070-209F,U+20A0-20CF,U+2100-214F,U+2150-218F,U+2190-21FF,U+2200-22FF,U+2500-257F,U+25A0-25FF,U+A720-A7FF,U+FB00-FB06,U+FFFD"
for f in assets/fonts/eb-garamond/*.woff2 assets/fonts/platypi/*.woff2 assets/fonts/vollkorn/*.woff2 assets/fonts/ysabeau-office/*.woff2; do
	pyftsubset "$f" --unicodes="$U" --layout-features='*' --flavor=woff2 --output-file="$f.tmp"
	mv "$f.tmp" "$f"
done
