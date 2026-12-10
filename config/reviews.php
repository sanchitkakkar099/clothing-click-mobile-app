<?php

// Review system settings (can be changed in .env without a release).
return [
    // total alternating chat turns (both users together) that unlock reviews for a pair
    'unlock_turns' => (int) env('REVIEW_UNLOCK_TURNS', 6),
    // days before a one-sided (pending) review is published by the hourly job
    'blind_days' => (int) env('REVIEW_BLIND_DAYS', 7),
    // category average needed for a green / orange colour on the profile
    'green_min' => (float) env('REPUTATION_GREEN_MIN', 2.60),
    'orange_min' => (float) env('REPUTATION_ORANGE_MIN', 2.00),
    // distinct reviewers needed before a category shows a colour (gray until then)
    'min_reviewers' => (int) env('REPUTATION_MIN_REVIEWERS', 5),
];
