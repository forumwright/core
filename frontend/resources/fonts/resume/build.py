# The letters a resume is drawn and saved with (resources/js/resume/paper). Inter comes as it is from Pro's certificate fonts
# (packages/pro/tools/build-certificate-fonts.py): Latin, Greek and Cyrillic, with its kerning. This makes the other two and the
# table of Arabic shapes from @fontsource/ibm-plex-sans-arabic and @fontsource/ibm-plex-sans-hebrew (npm, unpacked into src/).
# Needs Python with fonttools and brotli:  python build.py src
import json, sys, unicodedata
from fontTools import subset
from fontTools.ttLib import TTFont

src = sys.argv[1]


def small(name, script, weight, ranges):
    font = TTFont(f'{src}/{name}/files/{name}-{script}-{weight}-normal.woff2')
    options = subset.Options()
    options.layout_features, options.hinting, options.glyph_names, options.notdef_outline = [], False, False, True
    options.drop_tables += ['GSUB', 'GPOS', 'GDEF', 'gasp', 'STAT', 'DSIG', 'name']  # its name is reserved for the whole font (OFL)
    letters = subset.Subsetter(options)
    letters.populate(unicodes=[c for c in font.getBestCmap() if any(a <= c <= b for a, b in ranges)])
    letters.subset(font)
    font.flavor = None
    font['cmap'].tables = [t for t in font['cmap'].tables if t.format == 4 and t.platformID == 3] or font['cmap'].tables
    font.save(f'{script}-{weight}.ttf')
    return font.getBestCmap()


for weight in (400, 700):
    arabic = small('ibm-plex-sans-arabic', 'arabic', weight, [(0x600, 0x6ff), (0xfb50, 0xfdff), (0xfe70, 0xfefc)])
    small('ibm-plex-sans-hebrew', 'hebrew', weight, [(0x590, 0x5ff), (0xfb1d, 0xfb4f)])

shapes = {}
for c in arabic:
    parts = unicodedata.decomposition(chr(c)).split()
    if len(parts) == 2 and parts[0][0] == '<':
        shapes.setdefault(int(parts[1], 16), {})[parts[0][1:-1]] = c
table = {k: [v.get(s, 0) for s in ('isolated', 'final', 'initial', 'medial')] for k, v in sorted(shapes.items()) if k >= 0x620}
with open('../../js/resume/paper/arabic.js', 'w') as f:
    f.write("// Made by resources/fonts/resume/build.py: each Arabic letter's shapes alone, at the end, at the start and in the middle of a word.\n")
    f.write('export default ' + json.dumps(table, separators=(',', ':')) + ';\n')
