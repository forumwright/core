<?php

return [
    // The page where the owner arranges the menu and the footer (Admin → Appearance → Menu). resources/js/menu-builder.js draws it.
    'ed' => [
        'needs_js' => 'Arranging the menu needs JavaScript. The menu itself works without it.',
        'what' => 'What you arrange', 'menu' => 'Menu', 'footer' => 'Footer', 'changed' => 'changed',

        // The line at the top: live or not
        'live' => 'Everything is live', 'live_line' => 'Visitors see exactly this.', 'live_now' => 'It’s live', 'not_live' => 'Not live yet', 'only_you' => 'Only you see this until you put it live.',
        'new_one' => 'One new link.', 'new_many' => ':n new links.', 'change_one' => 'One change.', 'change_many' => ':n changes.', 'not_kept' => 'Not kept yet',
        'undo' => 'Undo', 'redo' => 'Do it again', 'put_live' => 'Put it live', 'throw' => 'Throw my changes away',
        'throw_title' => 'Throw your changes away?', 'throw_words' => 'The menu and the footer go back to what everybody sees now.', 'throw_yes' => 'Throw away', 'thrown' => 'Back to what’s live.',
        'undone' => 'Undone', 'redone' => 'Done again', 'is_live' => 'It’s live. Everybody sees it now.', 'no_answer' => 'That didn’t reach the server. It’s tried again with your next change.', 'not_put' => 'That didn’t reach the server. Nothing is live yet. Try again.',
        'moved_title' => ':by changed the menu, too', 'moved_words' => 'While you were at it, the draft moved on. Look at theirs, or go on with yours, which replaces it. Either way, Undo brings the other one back.', 'moved_theirs' => 'Look at theirs', 'moved_mine' => 'Go on with mine',
        'draft_of' => 'You’re looking at a draft. :by changed it last.', 'needs_name' => 'Give this one a name first.', 'needs_address' => 'Give this one an address first.', 'leave' => 'Leave it', 'close' => 'Close', 'cancel' => 'Cancel', 'changes' => 'Your changes',

        // How it will look
        'as' => 'See it as', 'width' => 'Width', 'computer' => 'Computer', 'small_computer' => 'Small computer', 'phone' => 'Phone', 'see_light' => 'See it light', 'see_dark' => 'See it dark', 'picture_menu' => 'The menu as it will look', 'picture_footer' => 'The footer as it will look',

        // The list
        'your_menu' => 'Your menu', 'your_footer' => 'Your footer', 'menu_line' => 'Top to bottom is start to end.', 'footer_line' => 'Each heading is a column. Links on their own stand in the line at the bottom.',
        'add' => 'Add a link', 'add_group' => 'A new group', 'add_column' => 'A new column', 'add_heading' => 'A heading in “:in”', 'add_line' => 'A thin line in “:in”', 'new_group' => 'New group', 'new_column' => 'New column', 'new_heading' => 'New heading',
        'none' => 'Nothing in here yet', 'none_line' => 'Add the first link.', 'own_page' => 'Its own page, always first', 'fold' => 'The links under :name', 'fold_line' => 'At :at pixels, the rest goes under “More”', 'fold_and' => ' and ',
        'handle' => 'Move :name. The arrow keys move it: right puts it under the one above, left takes it out.', 'up' => 'Move :name up', 'down' => 'Move :name down', 'link_one' => '1 link', 'link_many' => ':n links',
        'placed' => ':name, :n of :of', 'placed_in' => ':name, :n of :of, under :in', 'as_far' => 'That’s as far as it goes.', 'has_links' => 'It has links of its own, so it can’t go under another.', 'under' => 'Under :name',
        'reset' => 'Back to the beginning', 'reset_menu' => 'Back to Forumwright’s own menu?', 'reset_footer' => 'Back to one line?', 'reset_menu_words' => 'Your groups, names and icons go. Nobody sees it until you put it live, and “Earlier menus” still has the ones from before.',
        'reset_footer_words' => 'Your columns, links and words go, and “Privacy” and “Powered by Forumwright” stay. Nobody sees it until you put it live, and “Earlier menus” still has the ones from before.', 'reset_yes' => 'Go back', 'reset_done' => 'That’s the one Forumwright came with. Put it live, or undo.',
        'earlier' => 'Earlier menus', 'earlier_words' => 'The last 20 that were live, menu and footer together. One comes back as a draft, so you see it first.', 'earlier_first' => 'Before that', 'earlier_ours' => 'Forumwright · the one it came with', 'earlier_live' => 'Live', 'earlier_look' => 'Look at it', 'earlier_done' => 'This is an earlier one. Put it live, or undo.',

        // Labels on a link
        'is_new' => 'New', 'is_hidden' => 'Hidden', 'is_button' => 'Looks like a button', 'is_wide' => 'Wide panel', 'is_empty' => 'Empty, so nobody sees it', 'some_roles' => 'Some roles',
        'line' => 'A thin line', 'line_line' => 'Between two links', 'heading' => 'Heading', 'column' => 'A column', 'group' => 'A group', 'from' => 'From “:by”', 'renamed' => ':kind: :name',
        'kinds' => ['place' => 'A page', 'page' => 'A page you built', 'tag' => 'A tag', 'group' => 'A group', 'course' => 'A course', 'section' => 'A part of the knowledge base', 'article' => 'An article', 'ext' => 'From an extension', 'url' => 'A web address', 'website' => 'On your website'],

        // The picked one
        'picked' => 'The picked link', 'pick' => 'Pick a link to change it', 'pick_line' => 'Its name, its address, and who sees it. Or add a new one.', 'name' => 'Name', 'address' => 'Address', 'address_line' => 'Starts with https:// or, on your own site, with /.',
        'line_about' => 'It parts two sets of links.', 'heading_about' => 'A word without a page of its own.', 'new_from' => 'New from the extension “:by”.', 'new_from_line' => 'It joined at the end by itself. Move it where you like.',
        'name_same' => 'The same in every language.', 'name_yours' => 'Your word, the same in every language. Empty the field, and “:name” is back.', 'name_ours' => 'Our word, shown in each reader’s language.', 'name_ext' => 'The extension’s word, in each reader’s language.', 'name_own' => 'Its own name. Rename it where it lives, and the menu follows.',
        'first_group' => 'First line of its group', 'first_column' => 'First line of its column', 'first_group_line' => 'Pressing “:name” opens the group. This line goes to the page itself.', 'first_column_line' => 'It stands under “:name” and goes to the page itself.',
        'about' => 'One line about it', 'about_hint' => 'What’s there?', 'about_own' => 'Empty: its own description.', 'about_line' => 'Shown in the wide panel.',
        'where' => 'Where it stands', 'two_levels' => 'It has links of its own, so it can’t go under another. Two levels is all there is.',
        'panel' => 'How its group opens', 'panel_list' => 'A list', 'panel_wide' => 'A wide panel', 'panel_columns' => 'Each heading starts a column. Four at most.', 'panel_many' => 'More than six links read better in a wide panel.',
        'who' => 'Who sees it', 'who_other' => 'Another group …', 'who_only' => 'anyway, because nobody else may open it.', 'who_link' => 'This hides the link, not the page.', 'who_find' => 'Which group sees it?', 'who_find_hint' => 'Part of its name', 'who_group' => 'Group: :name',
        'ruled' => ['place' => 'Who may open it is set under Roles.', 'page' => 'Who may open it is set on the page.', 'tag' => 'Who may open it is set at the tag.', 'group' => 'Who may open it is set in the group.', 'course' => 'Who may open it is set in the course.', 'section' => 'Who may open it is set at that part of the knowledge base.', 'ext' => 'Who may open it is set by the extension.'],
        'more' => 'Icon and more', 'more_foot' => 'More', 'room' => 'When there’s no room', 'room_first' => 'Goes first', 'room_place' => 'By its place', 'room_last' => 'Stays longest',
        'tab' => 'Open in a new tab', 'tab_line' => 'Marked with a small arrow, and said to screen readers.', 'button' => 'Looks like a button', 'button_line' => 'One link can. It never goes under “More”.', 'icon' => 'Icon',
        'hide' => 'Hide it', 'show' => 'Show it', 'out' => 'Take it out', 'is_out' => '“:name” is out. Undo brings it back.', 'said_hidden' => 'Hidden', 'said_shown' => 'Shown',
        'privacy_hide' => 'Hide “:name” in the footer?', 'privacy_out' => 'Take “:name” out of the footer?', 'privacy_words' => 'In many countries this page has to be easy to find. The page itself stays where it is.',

        // Beside the footer's links
        'beside' => 'Beside your links', 'beside_line' => 'Leave out what you don’t need.', 'logo' => 'Your logo', 'logo_line' => 'From Appearance, light and dark.', 'logo_none' => 'Your community’s name, until you add a logo under Appearance.',
        'words' => 'A few words', 'words_line' => 'What this place is, or how to reach you. Email and web addresses become links.', 'last' => 'Last line', 'last_line' => 'Your company, an address, a copyright. :year becomes this year, and next year by itself.', 'same_footer' => 'The same footer stands under your built pages on :sites.',

        // Adding a link
        'kind' => 'What kind of link', 'in' => 'On my site', 'in_line' => 'A page, a group or an article', 'in_line_website' => 'A page, a group or an article, here or on your website', 'web' => 'A web address', 'web_line' => 'Any other site',
        'look_for' => 'What are you looking for?', 'look_hint' => 'Like “Groups”', 'yours' => 'Your community', 'website' => 'Your website', 'wait' => 'One moment …', 'nothing' => 'Nothing here is called “:q”.', 'more_there' => 'There are more. Type part of the name.', 'not_in' => 'Not in here? Give its web address', 'use_address' => 'Use :address as a web address',
        'no_search' => 'The search didn’t answer. Try again.', 'other_one' => 'Another one', 'address_hint' => 'example.com/page', 'name_hint' => 'What people read', 'follows' => 'That’s “:name” on your own site, so the link follows it when it’s renamed or moved.',
        'where_to' => 'Where should it stand?', 'in_menu' => 'In the menu', 'in_footer' => 'In the footer', 'where_menu' => 'Where in the menu', 'where_footer' => 'Where in the footer', 'alone_menu' => 'On its own, at the end', 'alone_footer' => 'In the line at the bottom', 'under_group' => 'Under “:name”', 'new_group_to' => 'In a new group …', 'new_column_to' => 'In a new column …',
        'group_name' => 'Name of the new group', 'column_name' => 'Name of the new column', 'there' => 'It’s there already.', 'there_in' => 'It’s there already, under “:name”.', 'go' => 'Add it', 'go_both' => 'Add to both',
        'added_menu' => '“:name” is in the menu. Put it live when you’re done.', 'added_footer' => '“:name” is in the footer. Put it live when you’re done.', 'added_both' => '“:name” is in the menu and in the footer. Put it live when you’re done.',
    ],
];
