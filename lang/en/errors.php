<?php

return [
    'home' => 'Back to home',
    'portal' => 'Back to my client portal',
    '401' => ['title' => 'Sign-in required', 'description' => 'Sign in to access this page.'],
    '402' => ['title' => 'Payment required', 'description' => 'Contact the team to check the access requirements.'],
    '403' => ['title' => 'Access denied', 'description' => 'Your account does not have permission to access this page.'],
    '404' => ['title' => 'Page not found', 'description' => 'This page may have been moved or removed.'],
    '419' => ['title' => 'Session expired', 'description' => 'Return to the home page and try your action again.'],
    '429' => ['title' => 'Too many attempts', 'description' => 'Wait a moment before trying again.'],
    '500' => ['title' => 'Internal server error', 'description' => 'Something went wrong. Please try again shortly.'],
    '503' => ['title' => 'Service temporarily unavailable', 'description' => 'The service is unavailable right now. Please try again later.'],
    '4xx' => ['title' => 'Request could not be completed', 'description' => 'Check the address or return to the home page.'],
    '5xx' => ['title' => 'Service unavailable', 'description' => 'Please try again shortly.'],
];
