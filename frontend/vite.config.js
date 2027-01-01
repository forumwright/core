import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny, local } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

// Bunny lists every weight as .woff2 and again as .woff, and the later rule wins: browsers took the bigger .woff.
// Every browser that can show the site reads .woff2, so the build keeps only those.
const onlyWoff2 = {
    name: 'fw-only-woff2',
    enforce: 'post',
    generateBundle: {
        order: 'post',
        handler(options, bundle) {
            const strip = (css) => css.replace(/@font-face \{[^}]*format\("woff"\)[^}]*\}\s*/g, '');
            for (const [name, asset] of Object.entries(bundle)) {
                if (name.endsWith('.woff')) {
                    delete bundle[name];
                } else if (/fonts-[^/]+\.css$/.test(name)) {
                    asset.source = strip(String(asset.source));
                } else if (name === 'fonts-manifest.json') {
                    const manifest = JSON.parse(String(asset.source));
                    for (const [alias, css] of Object.entries(manifest.style.familyStyles)) {
                        manifest.style.familyStyles[alias] = strip(css);
                    }
                    for (const { variants } of Object.values(manifest.families)) {
                        for (const variant of Object.values(variants)) {
                            variant.files = variant.files.filter((file) => file.format !== 'woff');
                        }
                    }
                    asset.source = JSON.stringify(manifest);
                }
            }
        },
    },
};

// What others made and this build hands out goes along with its license, in licenses.md: Vite lists the scripts' packages, and this
// adds what it can't see (what only a worker loads, for one). A package without a text, or a font without its line, stops the build: nothing goes out without one.
const licenses = {
    name: 'fw-licenses',
    enforce: 'post',
    generateBundle: {
        order: 'post',
        handler(options, bundle) {
            const read = (file) => readFileSync(file, 'utf8').trim();
            const ours = Object.fromEntries(readdirSync('resources/licenses').map((f) => [f.replace('.md', ''), read(`resources/licenses/${f}`)]));
            const list = String(bundle['licenses.md'].source).split(/^## /m).slice(1).map((part) => {
                const name = part.slice(0, part.indexOf('\n'));
                const text = part.slice(name.length).trim() || ours[name.split(' - ')[0]];
                if (!text) {
                    this.error(`${name} has no license text: put it in resources/licenses/`);
                }
                return [name, text];
            });
            list.push(['tailwindcss (MIT)', read('node_modules/tailwindcss/LICENSE')], ['pdfjs-dist (Apache-2.0)', read('node_modules/pdfjs-dist/LICENSE')], ['@vue/reactivity (MIT)', ours['vue-reactivity']], ['@stablelib/base64, @stablelib/utf8 (MIT)', ours.stablelib]);
            for (const { family } of Object.values(JSON.parse(String(bundle['fonts-manifest.json'].source)).families)) {
                if (!ours.fonts.includes(`- **${family}**: Copyright`)) {
                    this.error(`The font ${family} has no copyright line in resources/licenses/fonts.md`);
                }
            }
            bundle['licenses.md'].source = '# Licenses\n\nThe scripts, styles and fonts in this folder contain work by others, under these licenses.\n\n'
                + [...list, ['Fonts (SIL Open Font License 1.1)', ours.fonts]].map(([name, text]) => `## ${name}\n\n${text}\n`).join('\n');
        },
    },
};

// Every alphabet a font has: a browser only downloads the ones the page's text uses. What a font lacks is said where it's
// picked (Admin\Pages\Appearance and Pro's Studio::FONTS). No preloads: Pro can replace the body font, and a preload would
// download the old one anyway.
const font = (family, weights) => bunny(family, {
    weights,
    subsets: ['latin', 'latin-ext', 'vietnamese', 'cyrillic', 'cyrillic-ext', 'greek', 'greek-ext'],
    preload: false,
});

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/article.css', 'resources/js/app.js', 'resources/js/admin.js', 'resources/js/passkeys.js', 'resources/css/notifications.css', 'resources/css/zone.css', 'resources/css/invites.css', 'resources/css/two-factor.css', 'resources/css/resume.css', 'resources/js/resume/page.js', 'resources/js/resume/make.js', 'resources/css/pages.css', 'resources/css/pages-more.css', 'resources/css/page-editor.css', 'resources/js/page-editor.js', 'resources/css/menu-builder.css', 'resources/js/menu-builder.js', 'resources/js/page-parts.js', 'resources/js/page-writing.js', 'resources/js/here-first.js', 'packages/pro/resources/css/certificates.css', 'packages/pro/resources/js/buy.js', 'packages/pro/resources/js/resume/index.js', 'packages/pro/resources/js/resume/ai.js'].filter((f) => existsSync(f)),
            // The reactions' drawings, for the counts a page shows before any script runs (Vite::asset), and pictures of resumes for the admin.
            assets: ['resources/reactions/*.svg', 'resources/images/resume/*.webp', 'packages/pro/resources/images/resume/*.webp'],
            refresh: true,
            fonts: [
                // Theme font pairings (Settings\Theme::FONTS): a page only downloads the ones it uses.
                font('Instrument Sans', [400, 500, 600, 700]),
                font('Source Serif 4', [400, 600, 700]),
                font('Nunito', [400, 600, 700]),
                // Forumwright Pro's theme editor: more families, each downloaded only where a theme uses it.
                font('Inter', [400, 600, 700]),
                font('Manrope', [400, 600, 700]),
                font('IBM Plex Sans', [400, 600, 700]),
                font('Space Grotesk', [400, 600, 700]),
                font('Lora', [400, 600, 700]),
                font('Merriweather', [400, 700]),
                font('Fraunces', [400, 600, 700]),
                // The page builder's headline faces (Pages\Look::FACES): only a page that picked one downloads it.
                font('Big Shoulders Display', [900]),
                font('Bricolage Grotesque', [800]),
                font('Gabarito', [900]),
                // One file with every weight between 100 and 900 (Pages\Tune): the others come in fixed ones.
                local('Geist', { variants: [{ src: 'resources/fonts/Geist-Variable.woff2', weight: '100 900' }], preload: false }),
            ],
        }),
        tailwindcss(),
        onlyWoff2,
        licenses,
    ],
    worker: { format: 'es' }, // it fetches its bigger parts when it needs them
    // Pro's designs for a resume are a script whose exports make.js uses; without this the build leaves those out.
    build: { license: { fileName: 'licenses.md' }, rolldownOptions: { preserveEntrySignatures: 'exports-only' } },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
