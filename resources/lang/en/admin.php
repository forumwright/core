<?php

return [
    'icon_invalid' => 'The icon needs to be a PNG, JPEG or WebP picture, at least 192 by 192 (512 by 512 looks best).',
    // Forumwright Pro: a key that has to end before the day it carries, after a refund for example
    'pro_ends' => 'Ends :day',
    'pro_ends_early' => 'This key ends early, on :day. What your members made stays.',
    'pro_ended' => 'Your key ended on :day. What your members made is still here.',
    'restore_own_only' => 'Restore only backups you made yourself. A backup brings its own owners, settings and list of extensions.',
    'restore_no_room' => 'Nothing was changed. That backup’s data takes :needs MB once it’s unpacked, and this disk has :free MB free. Make some room, then restore it again.',
    // Backups, in a database without a table prefix that another program uses too
    'restore_strangers' => '{1} Nothing was changed. Forumwright didn’t make this table in its database: :tables. A restore would delete it. Move it to another database first or, if it is Forumwright’s, tick “These belong to Forumwright, too”.|[2,*] Nothing was changed. Forumwright didn’t make these tables in its database: :tables. A restore would delete them. Move them to another database first or, if they are Forumwright’s, tick “These belong to Forumwright, too”.',
    'backup_strangers' => '{1} This database has a table that Forumwright didn’t make: :tables. It’s in every backup, with everything in it. A restore would delete it, so a restore stops and asks first.|[2,*] This database has tables that Forumwright didn’t make: :tables. They’re in every backup, with everything in them. A restore would delete them, so a restore stops and asks first.',
    'backup_strangers_do' => 'Does another program use this database too? Then give one of the two a database of its own. Forumwright’s tables have no prefix here, so nothing tells them apart.',
    'backup_ours_too' => 'These belong to Forumwright, too',
    'backup_ours_too_help' => 'A restore deletes them and puts back what the backup has of them. Tables that no extension here can build again stay gone.',
];
