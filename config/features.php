<?php

/*
 | Product switches.
 |
 | AI All-Access is hidden while it is not on sale (owner request 2026-11-30): the menu link, home spotlight, family card,
 | comparison column, plans-page section and /ai-all-access page disappear, and its plans cannot be added to the cart.
 | Existing AI All-Access services keep working in the customer dashboard and admin.
 |
 | To sell it again: change false to true below, then on the server run `php artisan config:cache`.
 */
return [
    'ai_all_access' => false,
];
