<?php

namespace Forumwright\Content;

/**
 * Colors for code: comments, words of the language, text, numbers, names. The code is read once from start to end. Every
 * step takes at least one character and never goes back, so no code can keep it busy, and each piece is escaped here, so
 * no character can change. It never guesses a language: without one we know, code stays plain.
 *
 * Not tied to articles: add() takes any clean HTML with <pre><code class="language-…"> in it.
 */
final class CodeColors
{
    /** Goes up when the colors change, so copies made before are no longer used. */
    public const VERSION = 1;

    /** What a writer can pick. The names are their own in every language. */
    public const LANGUAGES = [
        'bash' => 'Terminal', 'php' => 'PHP', 'ini' => '.env, INI', 'nginx' => 'nginx', 'apache' => 'Apache', 'yaml' => 'YAML', 'dockerfile' => 'Dockerfile', 'sql' => 'SQL',
        'html' => 'HTML', 'css' => 'CSS', 'javascript' => 'JavaScript', 'typescript' => 'TypeScript', 'json' => 'JSON', 'python' => 'Python', 'diff' => 'Diff',
    ];

    /** Characters of one block, and of all colored blocks together. What's over it stays plain. */
    public const MAX_BLOCK = 20_000;

    public const MAX_TOTAL = 100_000;

    /** What pasted code calls them. */
    private const ALSO = [
        'sh' => 'bash', 'shell' => 'bash', 'shellscript' => 'bash', 'zsh' => 'bash', 'console' => 'bash', 'env' => 'ini', 'dotenv' => 'ini', 'toml' => 'ini', 'conf' => 'nginx', 'apacheconf' => 'apache',
        'yml' => 'yaml', 'docker' => 'dockerfile', 'mysql' => 'sql', 'pgsql' => 'sql', 'xml' => 'html', 'js' => 'javascript', 'jsx' => 'javascript', 'ts' => 'typescript', 'tsx' => 'typescript', 'py' => 'python',
    ];

    // Text in quotes. A quote that's never closed runs to the end (or the end of its line), so nothing is read twice.
    private const DOUBLE = '"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+(?:"|\\\\?\z)';

    private const SINGLE = "'[^'\\\\]*+(?:\\\\.[^'\\\\]*+)*+(?:'|\\\\?\\z)";

    private const TEMPLATE = '`[^`\\\\]*+(?:\\\\.[^`\\\\]*+)*+(?:`|\\\\?\z)';

    private const LINE_DOUBLE = '"[^"\n]*+"?';

    private const LINE_SINGLE = "'[^'\\n]*+'?";

    private const BLOCK_COMMENT = '/\*.*?(?:\*/|\z)';

    private const NUMBER = '\d[\w.]*+%?';

    /** Where a line starts, spaces included. */
    private const LINE = '(?<![^\n])\h*+';

    private const SCRIPT_WORDS = 'async|await|break|case|catch|class|const|continue|default|delete|do|else|export|extends|finally|for|from|function|if|import|in|instanceof|let|new|of|return|static|super|switch|this|throw|try|typeof|var|void|while|yield';

    /** @var array<string, string> */
    private static array $patterns = [];

    /** The language we know this one as, or null: then the code stays plain. */
    public static function language(string $name): ?string
    {
        $name = strtolower($name);
        $name = self::ALSO[$name] ?? $name;

        return isset(self::LANGUAGES[$name]) ? $name : null;
    }

    /** @param string $html cleaned HTML, its code still plain */
    public static function add(string $html): string
    {
        $left = self::MAX_TOTAL;

        return (string) preg_replace_callback('~(<pre><code class="language-([a-z]+)">)([^<]*+)(?=</code></pre>)~', function (array $m) use (&$left): string {
            $code = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5);
            $length = mb_strlen($code);
            if (! isset(self::LANGUAGES[$m[2]]) || $length > min($left, self::MAX_BLOCK)) {
                return $m[0];
            }
            $left -= $length;

            return $m[1].(self::color($code, $m[2]) ?? $m[3]);
        }, $html);
    }

    /**
     * Escaped HTML with its colors, or null when it stays plain: the text isn't UTF-8, PCRE gave up, or what came out
     * isn't the same words. PCRE itself moves on one character when a rule takes nothing, so a wrong rule can't stop it
     * either; what it leaves out isn't escaped, and that's caught here.
     */
    private static function color(string $code, string $language): ?string
    {
        // The last two take whatever no rule wanted: a whole word ("don't" is one), or a single character.
        self::$patterns[$language] ??= '~'.implode('|', array_map(fn (array $r): string => '(?:'.$r[1].')'.($r[0] === '' ? '' : '(*MARK:'.$r[0].')'), self::rules($language)))."|\\w++(?:'\\w++)*+|.~su";

        $words = '';
        $html = preg_replace_callback(self::$patterns[$language], function (array $m) use (&$words): string {
            $words .= $m[0];
            $text = htmlspecialchars($m[0], ENT_NOQUOTES);

            return isset($m['MARK']) ? '<span class="fw-c-'.$m['MARK'].'">'.$text.'</span>' : $text;
        }, $code);

        return $words === $code ? $html : null;
    }

    /**
     * What to look for, the first that fits wins: c comment, k word of the language, s text, n number or value, f name of
     * a function, command or type, v variable or setting, d removed (--fw-code-* in article.css). Without a letter it's
     * plain: a name that a rule above looked at in full is passed over in one go, not looked at again from its middle.
     *
     * @return list<array{string, string}>
     */
    private static function rules(string $language): array
    {
        $words = fn (string $list): string => '(?:'.$list.')\b';
        $script = fn (string $more, string $types): array => [
            ['c', '//[^\n]*+|'.self::BLOCK_COMMENT], ['s', self::DOUBLE.'|'.self::SINGLE.'|'.self::TEMPLATE], ['k', $words(self::SCRIPT_WORDS.$more)], ['n', $words('true|false|null|undefined|NaN')],
            ['f', '[\w$]++(?=\()|[A-Z]\w*+'.$types], ['n', self::NUMBER], ['', '[\w$]++'],
        ];

        return match ($language) {
            'bash' => [
                ['c', '(?<![^\s;])#[^\n]*+'], ['s', self::DOUBLE.'|'.self::SINGLE], ['v', '\$\{[^}\n]*+\}?|\$(?:\w++|[@*#?$!-])|\w++(?==)|(?<=\s)--?[a-zA-Z][\w-]*+'],
                ['k', $words('if|then|else|elif|fi|for|in|do|done|while|until|case|esac|function|return|export|local|exit')],
                ['f', '(?:(?<![^\n])|(?<=[|;&(] )|(?<=sudo ))[\w./-]++'], ['n', self::NUMBER],
            ],
            'php' => [
                ['c', '<\?(?:php|=)?|\?>|//[^\n]*+|#(?!\[)[^\n]*+|'.self::BLOCK_COMMENT], ['s', self::DOUBLE.'|'.self::SINGLE], ['v', '\$\w++'],
                ['k', $words('abstract|and|array|as|break|case|catch|class|clone|const|continue|declare|default|do|echo|else|elseif|enum|extends|final|finally|fn|for|foreach|function|global|if|implements|include|include_once|instanceof|insteadof|interface|match|namespace|new|or|print|private|protected|public|readonly|require|require_once|return|static|switch|throw|trait|try|use|while|yield')],
                ['n', $words('true|false|null|TRUE|FALSE|NULL')], ['f', '\w++(?=\()|[A-Z]\w*+|'.$words('bool|int|float|string|void|mixed|never|object|iterable|callable|self|parent')], ['n', self::NUMBER],
            ],
            'ini' => [
                ['c', self::LINE.'[#;][^\n]*+|(?<=\s)#[^\n]*+'], ['k', self::LINE.'\[[^\]\n]*+\]?'], ['v', self::LINE.'[\w.-]++(?=\h*+=)'], ['s', self::LINE_DOUBLE.'|'.self::LINE_SINGLE],
                ['v', '\$\{[^}\n]*+\}?'], ['n', $words('(?i:true|false|null|on|off|yes|no)').'|'.self::NUMBER],
            ],
            'nginx' => [
                ['c', '(?<!\S)#[^\n]*+'], ['s', self::DOUBLE.'|'.self::SINGLE], ['v', '\$\w++'], ['k', self::LINE.'[a-z_]++\b'], ['n', $words('on|off').'|'.self::NUMBER],
            ],
            'apache' => [
                ['c', self::LINE.'#[^\n]*+'], ['s', self::LINE_DOUBLE], ['k', '</?\w++|'.self::LINE.'[A-Za-z]++\b'], ['k', '(?<=["\w*)])>'], ['v', '%\{[^}\n]*+\}?'], ['n', $words('(?i:on|off|all|none)').'|'.self::NUMBER],
            ],
            'yaml' => [
                ['c', '(?<!\S)#[^\n]*+'], ['v', '(?<![\w"\'])[\w./-]++(?=:(?:\s|\z))'], ['s', self::LINE_DOUBLE.'|'.self::LINE_SINGLE], ['n', $words('true|false|null|yes|no|on|off')], ['k', '(?<![^\n])---|(?<=\s)[&*]\w++'], ['n', self::NUMBER.'(?![\w./-])'], ['', '[\w./-]++'],
            ],
            'dockerfile' => [
                ['c', self::LINE.'#[^\n]*+'], ['k', self::LINE.'[A-Z]++\b|'.$words('AS')], ['s', self::DOUBLE.'|'.self::SINGLE], ['v', '\$\{[^}\n]*+\}?|\$\w++|\w++(?==)|(?<=\s)--[a-z][\w-]*+'], ['n', self::NUMBER],
            ],
            'sql' => [
                ['c', '--[^\n]*+|'.self::BLOCK_COMMENT], ['s', self::SINGLE.'|'.self::DOUBLE], ['v', '`[^`\n]*+`?|[@:]\w++'],
                ['k', '(?i:'.$words('select|from|where|and|or|not|in|is|as|on|join|inner|left|right|outer|full|cross|group|order|by|having|limit|offset|union|all|distinct|insert|into|values|update|set|delete|create|alter|drop|table|index|view|database|user|grant|revoke|to|with|primary|foreign|key|references|unique|constraint|default|add|column|case|when|then|else|end|like|between|exists|if|asc|desc|begin|commit|rollback|show|use|privileges|identified|truncate|explain').')'],
                ['n', '(?i:'.$words('null|true|false').')'], ['f', '\w++(?=\()'], ['n', self::NUMBER],
            ],
            'html' => [
                ['c', '<!--.*?(?:-->|\z)|<![^>]*+>?'], ['k', '</?[a-zA-Z][\w:-]*+|/?>'], ['s', '(?<==)(?:"[^"]*+"?|\'[^\']*+\'?)'], ['v', '[\w:@.-]++(?==["\'])'], ['n', '&\#?\w++;'], ['', '[\w:@.-]++'],
            ],
            'css' => [
                ['c', self::BLOCK_COMMENT], ['s', self::DOUBLE.'|'.self::SINGLE], ['v', '--[\w-]++|(?<![\w-])[a-z-]++(?=\s?:[^:;{}]{0,200}+[;}])'], ['k', '@[\w-]++|!important\b'], ['n', '\#[0-9a-fA-F]{3,8}+\b'],
                ['n', '-?\.?'.self::NUMBER], ['f', '[.\#][a-zA-Z_-][\w-]*+|[\w-]++(?=\()'], ['', '[\w-]++'],
            ],
            'javascript' => $script('', ''),
            'typescript' => $script('|abstract|as|declare|enum|implements|interface|keyof|namespace|private|protected|public|readonly|satisfies|type', '|'.$words('any|boolean|never|number|object|string|symbol|unknown')),
            'json' => [['v', '"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"(?=\s{0,20}+:)'], ['s', self::DOUBLE], ['n', $words('true|false|null').'|-?'.self::NUMBER]],
            'python' => [
                ['c', '\#[^\n]*+'], ['s', '""".*?(?:"""|\z)|\'\'\'.*?(?:\'\'\'|\z)|'.self::DOUBLE.'|'.self::SINGLE],
                ['k', $words('and|as|assert|async|await|break|class|continue|def|del|elif|else|except|finally|for|from|global|if|import|in|is|lambda|nonlocal|not|or|pass|raise|return|try|while|with|yield')],
                ['n', $words('True|False|None')], ['f', '@[\w.]++|\w++(?=\()|[A-Z]\w*+'], ['v', 'self\b'], ['n', self::NUMBER],
            ],
            'diff' => [['c', '(?<![^\n])(?:@@|diff |index |--- |\+\+\+ )[^\n]*+'], ['s', '(?<![^\n])\+[^\n]*+'], ['d', '(?<![^\n])-[^\n]*+']],
            default => [],
        };
    }
}
