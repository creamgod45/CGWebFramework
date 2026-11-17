<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * 筆記標籤。
 *
 * 表名 note_tag：實體表以模組名開頭，中間表才叫 pivot_note_tag。
 * Eloquent 預設會把 belongsToMany 的中間表猜成 note_note_tag，所以兩邊
 * 的關聯都要明寫 'pivot_note_tag' 與外鍵名。
 */
class NoteTag extends Model
{
    protected $table = 'note_tag';

    protected $fillable = ['name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notes(): BelongsToMany
    {
        return $this->belongsToMany(Note::class, 'pivot_note_tag', 'note_tag_id', 'note_id');
    }
}
