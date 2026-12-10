<?php

namespace App\Services;

// The reviewer has already reviewed that user (unique review_by + user_id).
class DuplicateReviewException extends \RuntimeException
{
}
