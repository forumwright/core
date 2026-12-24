<?php

// The editor showing itself, once (resources/js/first-look.js and editor-demo.js). The example explains itself while it's
// typed: "Two hashes make a heading" turns into a heading. Say it in your own words, as short as here; what's typed in
// the editor (##, -, /) stays the same in every language.
return [
    'title' => 'Your editor, in ten seconds',
    'title_still' => 'Your editor, step by step',
    'close' => 'Close',
    'again' => 'Play again',
    'try' => 'Try it',
    'your_turn' => 'Your turn.',
    'saved' => 'Draft saved',
    'text' => 'Text', // the first button of the bar

    // What screen readers hear once, when it opens. They keep the cursor in the text.
    'heard' => 'How this editor works: two hash signs and a space make a heading. A dash and a space start a list. Select words for bold, italic, links and more. A slash opens a menu of everything. Your draft saves itself. Escape closes this.',
    'heard_touch' => 'How this editor works: the bar above the keyboard makes lists, bold words and more. Select words first to change them. A slash opens a menu of everything. Your draft saves itself.',

    'keys' => ['space' => 'space', 'drag' => 'drag', 'click' => 'click', 'hold' => 'hold', 'tap' => 'tap'],

    // On a computer.
    'desk' => [
        'heading' => 'Two hashes make a heading',
        'heading_says' => 'A heading, just like that',
        'write_says' => 'Write as you always do',
        'select' => 'Select words to ',
        'select_bold' => 'make them bold',
        'select_says' => 'Drag across words',
        'bar_says' => '…and the bar appears',
        'list' => 'A dash starts a list',
        'list_says' => 'That starts a list',
        'your_turn' => 'Type ## and a space.',
    ],
    // On a phone or tablet, where the bar is above the keyboard.
    'touch' => [
        'list' => 'Tap, and it’s a list',
        'list_says' => 'Tap the list button',
        'write_says' => 'Write as you always do',
        'select' => 'Hold a word, then ',
        'select_bold' => 'tap bold',
        'select_says' => 'Hold a word to select it',
        'bar_says' => '…then tap B in the bar',
        'your_turn' => 'Tap the list button and write.',
    ],
    'menu' => 'And / has everything else',
    'menu_says' => 'The menu of everything',
    'draft_says' => 'Your draft saves itself',
    'items' => ['heading' => 'Heading', 'bullet' => 'Bulleted list', 'checklist' => 'Checklist', 'quote' => 'Quote'],

    // The same as still pictures, for whoever asks their device for less motion.
    'still' => [
        'heading' => 'A heading',
        'heading_how' => 'Two hashes and a space',
        'words' => 'these words',
        'words_how' => 'Select words and the bar appears',
        'words_how_touch' => 'Hold a word, then use the bar',
        'list' => 'A list',
        'list_how' => 'A dash and a space',
        'list_how_touch' => 'Tap the list button',
        'menu_how' => 'The menu of everything',
        'draft' => 'while you type, all by itself.',
    ],
];
