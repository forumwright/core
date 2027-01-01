<?php

// Admin → Updates, for a site that runs in our Docker image.
return [
    'new_image' => 'It’s time for a new Docker image. It brings a newer PHP and web server, with their security fixes. When it suits you, run this in the folder with your compose.yaml:',
    'switched_off' => 'One-click updates are switched off here, by FW_CODE=image in the .env file next to your compose.yaml.',
    'no_room' => 'To update with one click, Forumwright has to be able to write to its storage folder. In the folder with your compose.yaml, run:',
];
