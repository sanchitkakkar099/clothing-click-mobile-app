<?php

namespace App\Services;

use App\messages;
use App\posts;
use App\review_eligibilities;
use App\reviews;
use App\User;
use App\user_notifications;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Review system: unlocking a user pair, counting chat turns, double-blind publishing and the
 * profile reputation colours. Rules: one review per reviewer -> reviewed user, forever; a review
 * stays pending (hidden) until the other person reviews back or REVIEW_BLIND_DAYS pass.
 */
class ReviewService
{
    const CATEGORIES = ['punctuality', 'communication', 'honesty'];

    /** [low, high] user ids of a pair */
    public static function pair($a, $b)
    {
        $a = (int) $a;
        $b = (int) $b;
        return [min($a, $b), max($a, $b)];
    }

    public static function eligibility($a, $b)
    {
        [$low, $high] = self::pair($a, $b);
        return review_eligibilities::where('user_low_id', $low)->where('user_high_id', $high)->first();
    }

    /** messages between two users, optionally on one listing */
    protected static function pairMessages($a, $b, $postId = null)
    {
        $q = messages::where(function ($q) use ($a, $b) {
            $q->where(function ($w) use ($a, $b) {
                $w->where('sender_user_id', $a)->where('receiver_user_id', $b);
            })->orWhere(function ($w) use ($a, $b) {
                $w->where('sender_user_id', $b)->where('receiver_user_id', $a);
            });
        });
        if ($postId !== null) {
            $q->where('post_id', $postId);
        }
        return $q;
    }

    protected static function hasRateUserCard($a, $b)
    {
        return self::pairMessages($a, $b)->where('type', 'rate_user')->exists();
    }

    protected static function insertSystemMessage($type, $senderId, $receiverId, $postId, $visibleToUserId)
    {
        return messages::forceCreate([
            'sender_user_id' => $senderId,
            'receiver_user_id' => $receiverId,
            'post_id' => $postId,
            'message' => '',
            'type' => $type,
            'is_system' => 1,
            'visible_to_user_id' => $visibleToUserId,
            'is_read' => 1, // never counts as unread
            'is_active' => 1,
            'is_delete' => 0,
            'created_at' => now(),
        ]);
    }

    /**
     * Unlock reviews for a pair (once, ever). The Rate User card goes into the chat of $postId
     * when that chat exists; otherwise it is added when the chat is first created (afterMessage).
     */
    public static function unlockPair($a, $b, $postId, $source)
    {
        [$low, $high] = self::pair($a, $b);
        $row = self::eligibility($a, $b);
        if ($row) {
            return $row; // reuse, never duplicate
        }

        try {
            $row = review_eligibilities::create([
                'user_low_id' => $low,
                'user_high_id' => $high,
                'source' => $source,
                'post_id' => $postId,
                'created_at' => now(),
            ]);
        } catch (QueryException $e) {
            // both users reached the unlock at the same moment: the unique index kept one row
            $row = self::eligibility($a, $b);
            if (!$row) {
                throw $e;
            }
            return $row;
        }

        $chatExists = self::pairMessages($a, $b, $postId)->where('is_system', 0)->exists();
        if ($chatExists && !self::hasRateUserCard($a, $b)) {
            self::insertSystemMessage('rate_user', $a, $b, $postId, null);
        }

        return $row;
    }

    /**
     * After a normal chat message is saved: add a pending Rate User card (sold unlock before any
     * chat), or count turns and unlock at REVIEW_UNLOCK_TURNS. A turn is a run of consecutive
     * messages from the same sender; system messages never count.
     */
    public static function afterMessage($senderId, $receiverId, $postId)
    {
        $row = self::eligibility($senderId, $receiverId);
        if ($row) {
            if ((int) $row->post_id === (int) $postId && !self::hasRateUserCard($senderId, $receiverId)) {
                self::insertSystemMessage('rate_user', $senderId, $receiverId, $postId, null);
            }
            return;
        }

        $senders = self::pairMessages($senderId, $receiverId, $postId)
            ->where('is_system', 0)
            ->orderBy('id')
            ->pluck('sender_user_id');

        $turns = 0;
        $last = null;
        foreach ($senders as $s) {
            if ($s !== $last) {
                $turns++;
                $last = $s;
            }
        }

        if ($turns >= config('reviews.unlock_turns')) {
            self::unlockPair($senderId, $receiverId, $postId, 'chat');
        }
    }

    /**
     * State between the logged-in user and another user. reviewed_role = the role of the other
     * person: the post owner is the seller, anyone else the buyer (unless given).
     */
    public static function reviewStatus($meId, $otherId, $postId = null, $role = null)
    {
        $other = User::find($otherId);
        $mine = reviews::where('review_by', $meId)->where('user_id', $otherId)->value('status');
        $theirs = reviews::where('review_by', $otherId)->where('user_id', $meId)->value('status');

        if (!$role) {
            $post = $postId ? posts::find($postId) : null;
            $role = ($post && (int) $post->user_id === (int) $otherId) ? 'seller' : 'buyer';
        }

        return [
            'is_unlocked' => (bool) self::eligibility($meId, $otherId),
            'other_user_id' => (int) $otherId,
            'other_username' => $other->username ?? '',
            'my_review' => $mine ?: 'none',
            'their_review' => $theirs ?: 'none',
            'reviewed_role' => $role,
        ];
    }

    /** pending -> published (only once; returns false if it was already published) */
    public static function publish(reviews $review)
    {
        $updated = reviews::where('id', $review->id)->where('status', 'pending')
            ->update(['status' => 'published', 'published_at' => now()]);
        if ($updated) {
            $review->status = 'published';
        }
        return (bool) $updated;
    }

    /**
     * Save a review that already passed validation. Returns the review. Throws
     * DuplicateReviewException when this reviewer already reviewed that user.
     */
    public static function submitReview($reviewerId, array $data)
    {
        $userId = (int) $data['user_id'];
        $publishedTogether = false;
        $theirsWasPending = false;

        $review = DB::transaction(function () use ($reviewerId, $userId, $data, &$publishedTogether, &$theirsWasPending) {
            try {
                $review = reviews::create([
                    'user_id' => $userId,
                    'post_id' => (int) $data['post_id'],
                    'rating' => (int) $data['rating'],
                    'punctuality' => (int) $data['punctuality'],
                    'communication' => (int) $data['communication'],
                    'honesty' => (int) $data['honesty'],
                    'review' => ($data['review'] ?? '') !== '' ? $data['review'] : null,
                    'reviewed_role' => $data['reviewed_role'],
                    'status' => 'pending',
                    'review_by' => $reviewerId,
                ]);
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) == 1062) { // unique (review_by, user_id): double tap
                    throw new DuplicateReviewException();
                }
                throw $e;
            }

            // the other person already reviewed back: both become visible now
            $theirs = reviews::where('review_by', $userId)->where('user_id', $reviewerId)->lockForUpdate()->first();
            if ($theirs) {
                self::publish($review);
                $theirsWasPending = self::publish($theirs);
                $publishedTogether = true;
            }
            return $review;
        });

        $reviewer = User::find($reviewerId);
        $eligibility = self::eligibility($reviewerId, $userId);
        $chatPostId = $eligibility->post_id ?? (int) $data['post_id'];

        // the reviewed user sees a "you've been reviewed" bubble in the chat that holds the card
        self::insertSystemMessage('review_received', $reviewerId, $userId, $chatPostId, $userId);

        $name = $reviewer->username ?? 'Someone';
        self::notify('REVIEW_RECEIVED', $userId, $reviewerId, $chatPostId, "You've been reviewed!",
            "{$name} has left a review for you. Leave your own review to reveal their feedback, or it will be visible in " . config('reviews.blind_days') . ' days.');

        if ($publishedTogether) {
            self::notifyPublished($review);
            if ($theirsWasPending) {
                self::notifyPublished(reviews::where('review_by', $userId)->where('user_id', $reviewerId)->first());
            }
        }

        return $review;
    }

    /** hourly job: publish one-sided reviews older than REVIEW_BLIND_DAYS (safe to run twice) */
    public static function publishDue()
    {
        $count = 0;
        $due = reviews::where('status', 'pending')
            ->where('created_at', '<=', now()->subDays(config('reviews.blind_days')))
            ->orderBy('id')
            ->get();
        foreach ($due as $review) {
            if (self::publish($review)) {
                self::notifyPublished($review);
                $count++;
            }
        }
        return $count;
    }

    protected static function notifyPublished($review)
    {
        if (!$review) {
            return;
        }
        $reviewer = User::find($review->review_by);
        $name = $reviewer->username ?? 'Someone';
        self::notify('REVIEW_PUBLISHED', $review->user_id, $review->review_by, null, 'New feedback is visible',
            "{$name}'s feedback is now on your profile.");
    }

    /**
     * In-app notification + push (when the user allows rating notifications). Never carries stars
     * or category values. Deleted users get nothing.
     */
    public static function notify($type, $toUserId, $fromUserId, $postId, $title, $message)
    {
        $to = User::with('notificationSetting')->find($toUserId);
        if (!$to || (int) $to->is_delete === 1) {
            return;
        }

        user_notifications::create([
            'type' => $type,
            'user_id' => $toUserId,
            'resource_id' => $fromUserId,
            'resource_id_two' => $postId,
            'title' => $title,
            'message' => $message,
        ]);

        if ($to->notificationSetting && (int) $to->notificationSetting->is_rating === 1) {
            $payload = ['type' => $type];
            if ($type === 'REVIEW_RECEIVED') {
                $payload['post_id'] = (string) $postId;
                $payload['sender_id'] = (string) $fromUserId;
            }
            try {
                SendFirebaseNotification($title, $message, getUsersFCMTokens($toUserId), $payload);
            } catch (\Throwable $e) {
                \Log::error('Review push failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Profile colours per category from published reviews that have the category (legacy reviews
     * count toward stars only): gray until REPUTATION_MIN_REVIEWERS distinct reviewers.
     */
    public static function reputation($userId)
    {
        $select = [];
        foreach (self::CATEGORIES as $c) {
            $select[] = "COUNT(DISTINCT CASE WHEN {$c} IS NOT NULL THEN review_by END) AS {$c}_n";
            $select[] = "AVG({$c}) AS {$c}_avg";
        }
        $row = DB::table('reviews')->selectRaw(implode(', ', $select))
            ->where('user_id', $userId)->where('status', 'published')->first();

        $out = [];
        foreach (self::CATEGORIES as $c) {
            $n = (int) ($row->{"{$c}_n"} ?? 0);
            $avg = $row->{"{$c}_avg"} !== null ? (float) $row->{"{$c}_avg"} : null;
            if ($n < config('reviews.min_reviewers') || $avg === null) {
                $out[$c] = 'gray';
            } elseif ($avg >= config('reviews.green_min')) {
                $out[$c] = 'green';
            } elseif ($avg >= config('reviews.orange_min')) {
                $out[$c] = 'orange';
            } else {
                $out[$c] = 'red';
            }
        }
        return $out;
    }
}
