<?php

namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;
    
    class BudgetItem extends Model {
        protected $fillable = [
        'budget_id',
        'value',
        'user_id',
        ];
        
        public function budget(): BelongsTo
        {
        return $this->belongsTo(budget::class);
        }
        
        public function user(): BelongsTo
        {
        return $this->belongsTo(User::class);
        }
    }
