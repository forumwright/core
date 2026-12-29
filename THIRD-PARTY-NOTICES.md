# Third-party notices

Forumwright includes code from these projects. Their licenses require the notices below to be kept.

## Pull to refresh (frontend/resources/js/pull-to-refresh.js, the `.fw-ptr` styles in frontend/resources/css/app.css)

Ported from **Friends of Flarum's PWA extension** ([FriendsOfFlarum/pwa](https://github.com/FriendsOfFlarum/pwa)),
"feat: add pull-to-refresh for iOS standalone apps" (FriendsOfFlarum/pwa#27) by **Rafał Całka**. Thank you, FoF.
Running on Android and listening to touch moves only at the top of the page come from Flarum core's later version
of the same code ([flarum/framework](https://github.com/flarum/framework), #5338).

```
MIT License

Copyright (c) Friends of Flarum and contributors
Copyright (c) 2019-2024 Stichting Flarum (Flarum Foundation)
Copyright (c) 2014-2019 Toby Zerner

Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated
documentation files (the "Software"), to deal in the Software without restriction, including without limitation
the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to
permit persons to whom the Software is furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all copies or substantial portions of
the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE
WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR
COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR
OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
```

## A few icons

The check mark, the chevron, the reply arrow, the group and the @ sign come from [Lucide](https://lucide.dev), which has them from
[Feather](https://feathericons.com). The other icons are our own.

```
ISC License

Copyright (c) 2026 Lucide Icons and Contributors

Permission to use, copy, modify, and/or distribute this software for any
purpose with or without fee is hereby granted, provided that the above
copyright notice and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES
WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF
MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR
ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES
WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN
ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF
OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.

The icons from Feather: MIT License, Copyright (c) 2013-present Cole Bemis. Its terms are the ones above, under "Pull to refresh".
```

## Scripts, styles and fonts in public/build

Everything built into them, such as TipTap, ProseMirror, Alpine.js, Laravel Echo, Pusher JS, Tailwind CSS and the typefaces, is
listed with its license in `public/build/licenses.md`. The build writes that file from what is really in there.

## Composer packages

Laravel, Livewire, Filament, Laravel Reverb and the rest come with their own license files in `vendor/`.

Signing in with passkeys uses **webauthn-lib** by Florent Morselli and contributors (web-auth/webauthn-lib 5.3.19, MIT) and
what it needs, all under the MIT License: web-auth/cose-lib, spomky-labs/cbor-php, spomky-labs/aes-key-wrap,
symfony/serializer, symfony/property-access, symfony/property-info, symfony/type-info, symfony/polyfill-php81,
phpdocumentor/reflection-docblock, phpdocumentor/reflection-common, phpdocumentor/type-resolver, phpstan/phpdoc-parser,
doctrine/deprecations and webmozart/assert.
