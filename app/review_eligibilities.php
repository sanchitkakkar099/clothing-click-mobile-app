<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

// Reviews unlocked for one user pair (always stored as the sorted pair).
class review_eligibilities extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_low_id', 'user_high_id', 'source', 'post_id', 'created_at'];

    protected $casts = [
        'user_low_id' => 'integer',
        'user_high_id' => 'integer',
        'post_id' => 'integer',
    ];
}
