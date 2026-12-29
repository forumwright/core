<?php

namespace Forumwright\View;

/**
 * The community, drawn as a house in its own color: beside the sign-in form, on every error page, and from up close as the
 * front door of a community that's closed. Day and night, and right to left, are CSS. It asks nothing of the database, the
 * settings or the container: whoever draws it hands over what it shows, so it works on a page where everything else failed.
 *
 * It's drawn on 640 by 640, and street and sky go on past that on every side: give the box around it "overflow: hidden" and
 * a size, and place the drawing in it.
 */
final class House
{
    /** @var list<string> the whole house, as it stands when... */
    public const STATES = ['open', 'shut', 'key', 'rope', 'empty', 'letterbox', 'late', 'kept', 'queue', 'dark', 'paint'];

    /** @var list<string> the front door from up close, when the community is for members, opens soon, or opens today */
    public const DOORS = ['members', 'soon', 'opening'];

    /** For when nobody knows the community's color. */
    public const GRAY = '#5b6b86';

    private const NIGHT = '#12172c';

    /**
     * @param  string  $color  #rrggbb, dark enough for white words (Theme::palette()['light']['accent'])
     * @param  string|null  $logo  the address of a square picture for the sign, or one letter
     * @param  list<string>  $faces  addresses of up to five pictures, for the windows. Only what this visitor may see.
     */
    public static function draw(string $state, string $color, ?string $logo = null, array $faces = []): string
    {
        $state = in_array($state, self::STATES, true) ? $state : 'shut';
        $open = in_array($state, ['open', 'queue'], true);
        $lit = $state !== 'dark';
        $svg = self::street();
        if ($state === 'empty') {
            $svg .= '<g fill="none" stroke="var(--dash)" stroke-width="4" stroke-dasharray="12 11" stroke-linecap="round"><path d="M170 438V128H470V438M156 128L182 96H458L484 128Z"/><path d="M285 438V318a35 33 0 0 1 70 0V438"/>';
            foreach (self::WINDOWS as [$x, $y, $w, $h]) {
                $svg .= "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"4\"/>";
            }
            $svg .= '</g>';
        } else {
            $svg .= self::rect(170, 128, 300, 312, 'var(--w)')
                .($state === 'paint' ? '<path d="M170 128H352V300q-14 22-30 4t-32 10t-34-8t-34 12t-52-8Z" fill="var(--w3)"/>' : '')
                .'<g fill="var(--brk)">';
            foreach ([[178, 146], [212, 262], [262, 150], [352, 262], [410, 268], [448, 148], [176, 300], [208, 312], [430, 302], [404, 314], [176, 408], [198, 424], [440, 416], [414, 426], [268, 206], [360, 214], [174, 226], [452, 232]] as [$x, $y]) {
                $svg .= "<rect x=\"$x\" y=\"$y\" width=\"17\" height=\"7\" rx=\"1.5\"/>";
            }
            $svg .= '</g><path d="M438 128h32v312h-32z" opacity=".12"/>'.self::rect(170, 278, 300, 8, 'var(--trim)').'<path d="M170 286h300v4H170z" opacity=".14"/>'
                .'<path d="M156 128L182 92H458L484 128Z" fill="var(--rf)"/><path d="M156 128L182 92H300L270 128Z" fill="#fff" opacity=".12"/>'
                .self::rect(154, 124, 332, 12, 'var(--trim)', 3).self::rect(400, 58, 30, 42, 'var(--rf)').self::rect(396, 54, 38, 9, 'var(--trim)', 2);
            foreach (self::WINDOWS as $i => $at) {
                $svg .= self::window($at, $faces[$i] ?? null, ! $lit, $state === 'rope');
            }
            $svg .= $state === 'letterbox' ? '' : self::houseDoor($open, $lit);
            if ($logo !== null && $logo !== '') {
                $svg .= self::sign($logo);
            }
            $svg .= $state === 'letterbox' ? '' : self::pot(158).self::pot(484);
        }
        $svg .= self::tree(586, 452, .8).self::happens($state);

        return self::wrap($color, $svg, 'is-'.$state);
    }

    /**
     * @param  string  $words  what the sign on the door says, in the visitor's language
     */
    public static function door(string $state, string $color, string $words = ''): string
    {
        $open = $state === 'opening';
        $soon = $state === 'soon';
        $warm = $soon ? 'var(--off)' : 'var(--warm)';
        $svg = '<path d="M-1200-900h3040v1448h-3040z" fill="var(--w)"/><g fill="var(--brk)">';
        foreach ([[60, 120], [104, 142], [42, 330], [92, 352], [526, 118], [570, 140], [548, 338], [500, 96], [150, 74], [28, 214], [586, 236], [470, 60], [118, 392], [540, 410]] as [$x, $y]) {
            $svg .= "<rect x=\"$x\" y=\"$y\" width=\"38\" height=\"15\" rx=\"3\"/>";
        }
        $svg .= '</g><path d="M-1200 548h3040v900h-3040z" fill="var(--gr)"/>';
        if ($open) {
            $svg .= '<path d="M36 74Q320 150 604 74" fill="none" stroke="var(--iron)" stroke-width="2.5"/>';
            for ($i = 0; $i < 13; $i++) {
                $u = ($i + .5) / 13;
                $svg .= sprintf('<path d="M%.1f %.1fh30l-15 34z" fill="%s"/>', 21 + 568 * $u, 72 + 152 * $u * (1 - $u), ['#e8590c', '#ffd43b', '#2f9e44', '#1c7ed6', '#d6336c'][$i % 5]);
            }
        }
        $svg .= '<path d="M208 548V204a112 112 0 0 1 224 0v344z" fill="var(--trim)"/><path d="M432 548V204c0-20-5-38-14-54 4 12 6 24 6 36v362z" opacity=".1"/>'
            ."<path d=\"M230 204a90 90 0 0 1 180 0z\" fill=\"$warm\"/>".'<path d="M320 204V114M320 204L247 151M320 204L292 118M320 204L348 118M320 204L393 151" stroke="var(--trim)" stroke-width="5"/><path d="M290 204a30 30 0 0 1 60 0z" fill="var(--trim)"/><path d="M226 199h188v9H226z" fill="var(--trim)"/>';
        if ($open) {
            $svg .= '<path d="M230 206h180v328H230z" fill="var(--in)"/><path d="M230 470h180v64H230z" fill="#a85a1a"/><circle cx="320" cy="238" r="58" fill="url(#GW)"/><path d="M320 204v22M230 470h180" stroke="#7d3f10" stroke-width="3"/><path d="M304 240a16 16 0 0 1 32 0z" fill="#d9480f"/>';
            foreach ([[352, 346, '#1c7f45', '#8a5a3c', '#1d1512'], [388, 362, '#7048e8', '#f8dcc4', '#c8622a'], [318, 356, '#d6336c', '#f3c9a5', '#1f1a24']] as [$x, $y, $coat, $skin, $hair]) {
                $svg .= '<path d="M'.($x - 24).' 474c0-52 10-72 24-72s24 20 24 72z" fill="'.$coat.'"/><circle cx="'.$x.'" cy="'.($y + 26).'" r="17" fill="'.$skin.'"/><path d="M'.($x - 18).' '.($y + 25).'c-2-24 38-24 36 0-6-10-28-12-36 0z" fill="'.$hair.'"/>';
            }
            $svg .= '<path d="M230 206l-74 24v330l74-26z" fill="var(--dr)"/><path d="M168 252l50-15v118l-50 17z" fill="var(--warm)" opacity=".85"/><path d="M168 400l50-17v112l-50 19z" fill="var(--dr2)"/>';
        } else {
            $svg .= '<path d="M230 206h180v328H230z" fill="var(--dr)"/>'.self::rect(250, 400, 64, 112, 'var(--dr2)', 5).self::rect(326, 400, 64, 112, 'var(--dr2)', 5).self::rect(250, 226, 140, 138, $warm, 7)
                .'<path d="M320 226v138M250 295h140" stroke="var(--dr2)" stroke-width="7"/>'.self::rect(288, 378, 64, 11, '#e0ab3f', 5.5).'<circle cx="394" cy="386" r="9" fill="#e0ab3f"/>';
            if ($words !== '') { // the sign keeps its size: longer words get smaller
                $size = min(20, round(236 / max(1, mb_strlen($words)), 1));
                [$board, $line, $ink] = $soon ? ['#fff7e2', '#d9a441', '#5b3a06'] : ['var(--c)', '#fff', '#fff'];
                $svg .= '<g'.($soon ? ' transform="rotate(-3 320 300)"' : '').'><path d="M272 268L320 234L368 268" fill="none" stroke="#e0ab3f" stroke-width="3"/><rect x="241" y="266" width="164" height="60" rx="9" opacity=".28"/>'
                    .self::rect(238, 262, 164, 60, $board, 9).'<rect x="243" y="267" width="154" height="50" rx="6" fill="none" stroke="'.$line.'" stroke-opacity=".6" stroke-width="1.5"/>'
                    .'<g class="k"><text x="320" y="299" text-anchor="middle" font-weight="700" font-size="'.$size.'" fill="'.$ink.'">'.self::e($words).'</text></g></g>';
            }
        }
        $svg .= '<path d="M186 534h268v14H186z" fill="var(--gr3)"/><path d="M160 548h320v18H160z" fill="var(--gr2)"/>'.($open ? '<path d="M230 534h180l120 110H190z" fill="var(--spill)"/>' : '').'<path d="M250 552h140l12 12H238z" fill="#7a4a26"/>';
        foreach ([178, 462] as $x) {
            $svg .= '<g transform="translate('.$x.' 0)">'.($soon ? '' : '<circle cy="248" r="104" fill="url(#GW)"/>').'<path d="M-5 205H5v14H-5zM-15 221h30l5 9h-40zM-13 268h26v6h-26z" fill="var(--iron)"/><path d="M-15 230h30l-5 38h-20z" fill="'.($soon ? 'var(--off)' : '#ffe9a8').'"/></g>';
        }
        $svg .= $soon ? '<ellipse cx="150" cy="548" rx="66" ry="8" opacity=".22"/><path d="M96 470h104v76H96z" fill="#c99257"/><path d="M96 470h104v18H96z" fill="#dfae76"/><path d="M140 470h16v76h-16z" fill="#f0d3a8"/><path d="M114 416h72v54h-72z" fill="#b87f45"/><path d="M114 416h72v14h-72z" fill="#d49c60"/>'
            : '<g transform="translate(-277 -468) scale(2.7 2.3)">'.self::pot(158).'</g>';

        return self::wrap($color, $svg.'<g transform="translate(73 -468) scale(2.7 2.3)">'.self::pot(158).'</g>', 'is-'.$state);
    }

    private const WINDOWS = [[192, 166, 70, 80], [285, 166, 70, 80], [378, 166, 70, 80], [192, 330, 62, 66], [386, 330, 62, 66]];

    private static function wrap(string $color, string $svg, string $class): string
    {
        static $n = 0; // two on one page: each needs its own names for its lights
        $n++;
        $color = preg_match('/^#[0-9a-f]{6}$/iD', $color) ? strtolower($color) : self::GRAY;
        $lights = '<defs><linearGradient id="SK" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--s1)"/><stop offset="1" stop-color="var(--s2)"/></linearGradient><radialGradient id="GW"><stop offset="0" stop-color="#ffd978" stop-opacity=".75"/><stop offset="1" stop-color="#ffd978" stop-opacity="0"/></radialGradient></defs>';

        return '<style>'.self::css($color).'</style><svg class="fwh '.$class.'" viewBox="0 0 640 640" preserveAspectRatio="xMidYMax meet" aria-hidden="true" focusable="false">'
            .str_replace(['"SK"', '"GW"', '#SK', '#GW'], ['"fwhs'.$n.'"', '"fwhg'.$n.'"', '#fwhs'.$n, '#fwhg'.$n], $lights.$svg).'</svg>';
    }

    /** Worked out here, not with color-mix() or light-dark(): an older phone must not see a black house. */
    private static function css(string $c): string
    {
        $m = fn (int $percent, string $with): string => self::mix($c, $with, $percent / 100);
        $vars = fn (array $set): string => implode('', array_map(fn ($k, $v) => "--$k:$v;", array_keys($set), $set));
        $day = $vars([
            'c' => $c, 'w' => $m(84, '#ffffff'), 'w3' => $m(48, '#ffffff'), 'brk' => $m(84, '#2a0e02'), 'rf' => $m(52, '#1b1420'), 'rf2' => $m(20, '#a79c98'),
            'dr' => $m(40, '#1c2438'), 'dr2' => $m(28, '#111829'), 'far' => $m(16, '#ece5da'), 'far2' => $m(26, '#e6ddd0'), 'trim' => '#fff8ec', 'gl' => '#bfdfee', 'warm' => '#ffd987',
            'off' => '#46556b', 'cur' => '#fffaf0', 'cur2' => '#efe4d2', 'in' => '#ffe2a4', 'lf' => '#37834a', 'lf2' => '#5fae62', 'pot' => '#c8643a', 'pot2' => '#dd7a4d', 'iron' => '#2a2f3c',
            's1' => '#bfe0f3', 's2' => '#fdf1dc', 'hill' => '#bcd9b4', 'gr' => '#e6dccb', 'gr2' => '#cdbfa9', 'gr3' => '#f4ecde', 'rd' => '#b9b4b4', 'fw' => '#fff', 'sun' => '#ffd970', 'spill' => 'rgba(255,226,150,.65)', 'dash' => '#7d6d5a', 'star' => '0', 'cloud' => '.85',
        ]);
        $night = $vars([
            'w' => $m(58, self::NIGHT), 'w3' => $m(55, '#cdb8c8'), 'brk' => $m(42, self::NIGHT), 'rf' => $m(30, '#0c1122'), 'rf2' => '#141c33', 'dr' => $m(34, '#0c1122'), 'dr2' => $m(20, '#090d1a'),
            'far' => '#1d2747', 'far2' => '#243056', 'trim' => '#d8cfca', 'gl' => '#ffd071', 'warm' => '#ffd071', 'off' => '#111828', 'cur' => '#ffe3a3', 'cur2' => '#f3c468', 'in' => '#ffdf96',
            'lf' => '#235a38', 'lf2' => '#3c8750', 'pot' => '#9a4727', 'pot2' => '#b85a34', 'iron' => '#0a0912', 's1' => '#0d1736', 's2' => '#3b3c70', 'hill' => '#1c2c4a', 'gr' => '#2b3350', 'gr2' => '#1c233c',
            'gr3' => '#414a6b', 'rd' => '#151b30', 'fw' => '#4a4a62', 'sun' => '#ffeec2', 'spill' => 'rgba(255,205,110,.36)', 'dash' => '#97a3c9', 'star' => '1', 'cloud' => '0',
        ]);

        // A layer of its own: without it, Chrome on Android put a pink strip over the band above the house, or a piece of the page (2026-12-25).
        return ".fwh{{$day}overflow:visible;will-change:transform;font-family:system-ui,sans-serif}:root[data-theme=dark] .fwh{{$night}}@media(prefers-color-scheme:dark){:root:not([data-theme=light]) .fwh{{$night}}}"
            .'[dir=rtl] .fwh{transform:scaleX(-1)}[dir=rtl] .fwh .k{transform:scaleX(-1);transform-box:fill-box;transform-origin:center}';
    }

    /** Sky, hill, the neighbors and the street. */
    private static function street(): string
    {
        $svg = '<path d="M-1200-1500h3040v2040h-3040z" fill="var(--s1)"/><path d="M-1200-60h3040v520h-3040z" fill="url(#SK)"/>'
            .'<circle cx="548" cy="16" r="34" fill="var(--sun)"/><g opacity="var(--star)"><circle cx="564" cy="6" r="30" fill="var(--s1)"/><g fill="#fff">';
        foreach ([[180, 30], [420, 10], [500, 60], [640, -40], [610, 90], [120, 70], [-60, 70], [700, 30], [-160, 10], [820, 60]] as $i => [$x, $y]) {
            $svg .= "<circle cx=\"$x\" cy=\"$y\" r=\"".(1.4 + $i % 3 * .6).'"/>';
        }
        $svg .= '</g></g><g fill="#fff" opacity="var(--cloud)"><path d="M452 42h104a22 22 0 0 0-22-26a34 34 0 0 0-62-6a24 24 0 0 0-20 32z"/><path d="M-60 100h92a17 17 0 0 0-17-20a26 26 0 0 0-48-4a19 19 0 0 0-27 24z"/></g>'
            .'<path d="M-1200 360Q-700 300-400 370Q-160 300 60 340T420 318T780 336T1240 320T1840 340V460H-1200Z" fill="var(--hill)"/>';
        foreach ([[-190, 128, 236, 'far'], [-52, 132, 190, 'far2'], [544, 134, 212, 'far'], [690, 150, 170, 'far2']] as [$x, $w, $top, $wall]) {
            $svg .= self::rect($x, $top, $w, 440 - $top, "var(--$wall)").'<path d="M'.($x - 9)." {$top}h".($w + 18).'l-14-24h-'.($w - 10).'z" fill="var(--rf2)"/><g fill="var(--fw)">';
            foreach ([.16, .56] as $at) {
                for ($y = $top + 26; $y < 400; $y += 62) {
                    $svg .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="34" rx="2"/>', $x + $w * $at, $y, $w * .26);
                }
            }
            $svg .= '</g>';
        }

        return $svg.'<path d="M-1200 440h3040v60h-3040z" fill="var(--gr)"/><path d="M-1200 440h3040v9h-3040z" fill="var(--gr3)"/><path d="M-1200 482h3040v900h-3040z" fill="var(--rd)"/><path d="M-1200 482h3040v6h-3040z" fill="var(--gr2)"/>'.self::tree(100, 446, 1.05);
    }

    /** @param array{int, int, int, int} $at */
    private static function window(array $at, ?string $face, bool $dark, bool $drawn): string
    {
        [$x, $y, $w, $h] = $at;
        $svg = self::rect($x - 7, $y - 7, $w + 14, $h + 14, 'var(--trim)', 6).self::rect($x, $y, $w, $h, $dark ? 'var(--off)' : 'var(--gl)', 2);
        if ($face !== null) {
            $svg .= '<image href="'.self::e($face)."\" x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" preserveAspectRatio=\"xMidYMid slice\" class=\"k\"/>";
        } elseif ($drawn) {
            $svg .= sprintf('<path d="M%d %dh%.1fq-2 %.1f-%.1f %dh-%.1fz" fill="var(--cur)"/><path d="M%d %dh-%.1fq2 %.1f %.1f %dh%.1fz" fill="var(--cur2)"/>', $x, $y, $w * .56, $h * .5, $w * .26, $h, $w * .3, $x + $w, $y, $w * .56, $h * .5, $w * .26, $h, $w * .3);
        } else {
            $svg .= sprintf('<path d="M%.1f %dv%dM%d %.1fh%d" stroke="var(--trim)" stroke-width="5"/>', $x + $w / 2, $y, $h, $x, $y + $h * .42, $w)
                .($dark ? '' : sprintf('<path d="M%d %dh%.1fl-%.1f %.1fz" fill="#fff" opacity=".2"/>', $x, $y, $w * .5, $w * .5, $h * .55));
        }

        return $svg.self::rect($x - 12, $y + $h + 6, $w + 24, 9, 'var(--trim)', 3).'<rect x="'.($x - 12).'" y="'.($y + $h + 13).'" width="'.($w + 24).'" height="4" opacity=".16"/>';
    }

    private static function houseDoor(bool $open, bool $lit): string
    {
        $light = $lit ? 'var(--warm)' : 'var(--off)';
        $svg = self::rect(276, 306, 88, 134, 'var(--trim)', 6).'<path d="M276 312a44 42 0 0 1 88 0z" fill="var(--trim)"/><path d="M285 312a35 33 0 0 1 70 0z" fill="'.$light.'"/><path d="M320 279v33M296 288l16 22M344 288l-16 22" stroke="var(--trim)" stroke-width="4"/>'
            .($open ? self::rect(285, 318, 70, 122, 'var(--in)').'<path d="M285 318l-34 12v118l34-8z" fill="var(--dr)"/><path d="M279 330l-22 8v42l22-5zM279 386l-22 6v42l22-7z" fill="var(--dr2)"/><circle cx="259" cy="388" r="4" fill="#ffd166"/>'
                : self::rect(285, 318, 70, 122, 'var(--dr)').self::rect(294, 327, 52, 42, $light, 3).'<path d="M320 327v42M294 348h52" stroke="var(--dr2)" stroke-width="3"/>'.self::rect(293, 394, 24, 38, 'var(--dr2)', 3).self::rect(323, 394, 24, 38, 'var(--dr2)', 3).self::rect(304, 377, 32, 9, '#ffd166', 3).'<circle cx="346" cy="384" r="4.5" fill="#ffd166"/>');
        foreach ([268.5, 371.5] as $x) {
            $svg .= "<g transform=\"translate($x 0)\">".($lit ? '<circle cy="350" r="38" fill="url(#GW)"/>' : '').'<path d="M-2 331h4v7h-4zM-7 337H7l2 4H-9zM-6 361H6v3H-6z" fill="var(--iron)"/><path d="M-7 341H7l-2 20H-5z" fill="'.($lit ? '#ffe9a8' : 'var(--off)').'"/></g>';
        }

        return $svg.self::rect(262, 436, 116, 9, 'var(--gr3)', 2).self::rect(254, 444, 132, 9, 'var(--gr2)', 2).($open ? '<path d="M285 453h70l64 60H220z" fill="var(--spill)"/>' : '');
    }

    /** What hangs over the street: the community's logo, or the first letter of its name. */
    private static function sign(string $logo): string
    {
        $one = mb_strlen($logo) <= 2;

        return '<path d="M470 262h66M470 284l24-22M492 264v12M526 264v12" fill="none" stroke="#39414f" stroke-width="5" stroke-linecap="round"/>'.self::rect(478, 274, 62, 62, '#fff', 14)
            .'<g class="k">'.($one ? self::rect(482, 278, 54, 54, 'var(--c)', 11).'<text x="509" y="316" text-anchor="middle" font-size="31" font-weight="700" fill="#fff">'.self::e($logo).'</text>'
                : '<image href="'.self::e($logo).'" x="482" y="278" width="54" height="54" preserveAspectRatio="xMidYMid slice" style="clip-path:inset(0 round 11px)"/>').'</g>';
    }

    private static function pot(int $x): string
    {
        return "<g transform=\"translate($x 0)\"><path d=\"M-2 392h4v30h-4z\" fill=\"#6b4a2f\"/><circle cy=\"402\" r=\"16\" fill=\"var(--lf)\"/><circle cy=\"379\" r=\"11\" fill=\"var(--lf)\"/><path d=\"M-16 402a16 16 0 0 1 26-13q-18 3-18 23a16 16 0 0 1-8-10zM-11 379a11 11 0 0 1 18-9q-12 2-12 16a11 11 0 0 1-6-7z\" fill=\"var(--lf2)\"/><path d=\"M-14 421h28l-3 21h-22z\" fill=\"var(--pot)\"/><path d=\"M-16 417h32v6h-32z\" fill=\"var(--pot2)\"/></g>";
    }

    private static function tree(int $x, int $y, float $scale): string
    {
        return "<g transform=\"translate($x $y) scale($scale)\"><path d=\"M-6 0L-4-74h8L6 0z\" fill=\"#7a5636\"/><g fill=\"var(--lf)\"><circle cy=\"-104\" r=\"40\"/><circle cx=\"-26\" cy=\"-82\" r=\"28\"/><circle cx=\"27\" cy=\"-80\" r=\"27\"/></g><g fill=\"var(--lf2)\"><circle cx=\"-12\" cy=\"-112\" r=\"25\"/><circle cx=\"-32\" cy=\"-88\" r=\"14\"/></g></g>";
    }

    private static function happens(string $state): string
    {
        $ladder = fn (int $x): string => "<g transform=\"translate($x 470) rotate(10)\" fill=\"none\" stroke-linecap=\"round\"><path d=\"M0 0V-230M42 0V-230\" stroke=\"#c98a3f\" stroke-width=\"8\"/><path d=\"M0-34H42M0-68H42M0-102H42M0-136H42M0-170H42M0-204H42\" stroke=\"#e0a75c\" stroke-width=\"7\"/></g>";
        $key = 'M-27 0H-104M-88 2v22M-66 2v16';

        return match ($state) {
            'key' => "<circle cx=\"320\" cy=\"404\" r=\"86\" fill=\"#ffd166\" opacity=\".22\"/><g transform=\"translate(398 384) rotate(-28)\" fill=\"none\" stroke-linecap=\"round\"><circle r=\"25\" stroke=\"#9a6a00\" stroke-width=\"13\"/><path d=\"$key\" stroke=\"#9a6a00\" stroke-width=\"13\"/><circle r=\"25\" stroke=\"#ffc52e\" stroke-width=\"9\"/><path d=\"$key\" stroke=\"#ffc52e\" stroke-width=\"9\"/></g>",
            'rope' => implode('', array_map(fn (int $x): string => "<g transform=\"translate($x 0)\"><ellipse cy=\"478\" rx=\"20\" ry=\"6\" opacity=\".2\"/><path d=\"M-4 408h8v66h-8z\" fill=\"#d9a520\"/><path d=\"M-17 478a17 9 0 0 1 34 0z\" fill=\"#b8860b\"/><circle cy=\"403\" r=\"9\" fill=\"#ffd166\"/></g>", [236, 404]))
                .'<g fill="none" stroke-linecap="round"><path d="M242 418Q320 478 398 418" stroke="#7e1322" stroke-width="13"/><path d="M242 416Q320 475 398 416" stroke="#c0273c" stroke-width="9"/></g>',
            'empty' => '<path d="M314 366h12v82h-12z" fill="#8a5a30"/><g transform="rotate(-4 320 344)">'.self::rect(250, 312, 140, 66, 'var(--trim)', 10).self::rect(257, 319, 126, 52, 'var(--c)', 6).'<text class="k" x="320" y="359" text-anchor="middle" font-size="39" font-weight="700" fill="#fff">404</text></g><path d="M206 440q-3-16-10-20M210 440q1-18 8-24M424 440q-3-16-10-20M428 440q1-18 8-24" fill="none" stroke="var(--lf)" stroke-width="5" stroke-linecap="round"/>',
            'letterbox' => self::rect(272, 318, 96, 122, 'var(--w3)').self::rect(280, 352, 80, 34, '#39414f', 6).self::rect(290, 364, 60, 8, '#0d1220', 4).'<g transform="translate(320 404) rotate(-9)">'.self::rect(-42, -28, 84, 56, '#fff', 5).'<path d="M-40-25L0 6L40-25" fill="none" stroke="#c3cad6" stroke-width="5"/><circle cy="6" r="9" fill="var(--c)"/></g>',
            'late', 'kept' => '<g transform="translate(320 222)"><circle r="54" fill="#39414f"/><circle r="46" fill="#fff"/><path d="M0-41v6M0 41v-6M41 0h-6M-41 0h6M0 0V-26M0 0L20 12" stroke="#1c2330" stroke-width="5" stroke-linecap="round"/><circle r="5" fill="var(--c)"/></g>'.($state === 'late' ? '' : '<g transform="translate(398 452) rotate(-7)">'.self::rect(-44, -30, 88, 58, '#fff', 5).'<path d="M-26-12H26M-26 2H26M-26 16H4" stroke="#aeb7c6" stroke-width="5" stroke-linecap="round"/><circle cx="34" cy="-24" r="14" fill="#1a8f52"/><path d="M28-24l5 5l8-9" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></g>'),
            'queue' => implode('', array_map(fn (array $p): string => "<g transform=\"translate($p[0] $p[1]) scale($p[4])\"><ellipse cy=\"2\" rx=\"24\" ry=\"5\" opacity=\".2\"/><path d=\"M-15 0L-18-58Q-18-84 0-84T18-58L15 0H3L0-34L-3 0Z\" fill=\"$p[2]\"/><path d=\"M4-83Q18-80 18-58L15 0H3L0-34Q10-54 4-83Z\" opacity=\".15\"/><path d=\"M-6-92H6v14H-6z\" fill=\"#c99872\"/><circle cx=\"14\" cy=\"-98\" r=\"4\" fill=\"#c99872\"/><circle cy=\"-100\" r=\"15\" fill=\"$p[3]\"/></g>",
                [[254, 486, '#2b9c93', '#2a1d1a', 1.1], [206, 494, '#d0573b', '#e2b04a', .98], [158, 490, '#5b5fc7', '#8b8f99', 1.12], [110, 496, '#c99a1c', '#6b3a1f', 1.04]])),
            'dark' => $ladder(388).'<g transform="translate(228 470)"><ellipse cy="4" rx="58" ry="8" opacity=".22"/><path d="M-22-38V-54H22V-38" fill="none" stroke="#39414f" stroke-width="8"/>'.self::rect(-48, -40, 96, 42, '#c0273c', 7).self::rect(-48, -40, 96, 15, '#e0485d', 7).self::rect(-9, -32, 18, 14, '#ffd166', 3).'</g><path d="M170 160Q128 172 124 226" fill="none" stroke="#39414f" stroke-width="5"/><path d="M132 224l-22 30h15l-6 28l24-36h-15l8-22z" fill="#ffc52e"/>',
            'paint' => $ladder(372).'<g transform="translate(236 474)"><ellipse cy="3" rx="36" ry="7" opacity=".22"/><path d="M-26-42H26L21 0H-21Z" fill="#dfe5ee"/><path d="M4-42H26L21 0H8Z" fill="#b9c3d1"/><ellipse cy="-42" rx="26" ry="8" fill="var(--w3)"/><path d="M-22-39q4 24 10 6q4 16 9 2z" fill="var(--w3)"/></g>',
            default => '',
        };
    }

    private static function rect(float $x, float $y, float $w, float $h, string $fill, float $round = 0): string
    {
        return "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" fill=\"$fill\"".($round > 0 ? " rx=\"$round\"" : '').'/>';
    }

    private static function mix(string $a, string $b, float $part): string
    {
        [$x, $y] = array_map(fn (string $hex): array => array_map(hexdec(...), str_split(substr($hex, 1), 2)), [$a, $b]);

        return vsprintf('#%02x%02x%02x', array_map(fn ($p, $q): int => (int) round($p * $part + $q * (1 - $part)), $x, $y));
    }

    private static function e(string $words): string
    {
        return htmlspecialchars($words, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
