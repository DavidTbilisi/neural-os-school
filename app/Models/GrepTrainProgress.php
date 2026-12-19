<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GrepTrainProgress extends Model
{
    protected $table = 'grep_train_progress';

    protected $fillable = ['user_id', 'data', 'exported_at'];

    protected function casts(): array
    {
        // data stays the raw JSON text: decoding to PHP arrays would turn
        // {"0": 100} into [100] and the game would drop it.
        return ['exported_at' => 'datetime'];
    }
}
