<?php

return [
    // Tokens only: the API has no CSRF check, so a browser's login cookie must never open it.
    'guard' => [],
    'stateful' => [],
];
