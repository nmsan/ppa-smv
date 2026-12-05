<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\DocumentKind;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A file that belongs to an event: the poster, a hotel agreement, a
 * quotation, the minutes. Kept on the private disk and only downloaded
 * through the app by those who manage the event.
 *
 * @property string $id
 * @property string $event_id
 * @property string $title
 * @property DocumentKind $kind
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property ?int $uploaded_by
 * @property CarbonImmutable $created_at
 * @property-read ?User $uploader
 */
class EventDocument extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => DocumentKind::class, 'size_bytes' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** "Waters Edge agreement.pdf": the title with the file's own extension, for downloading. */
    public function downloadName(): string
    {
        $extension = pathinfo($this->original_name, PATHINFO_EXTENSION);
        $base = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '', $this->title)) ?: 'document';

        return $extension === '' ? $base : $base.'.'.mb_strtolower($extension);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logOnly(['title', 'kind', 'original_name'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
