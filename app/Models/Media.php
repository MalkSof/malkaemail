<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * An image for emails. Anyone with its random address can see it.
 *
 * Data classification: Public.
 *
 * @property int $id
 * @property int $team_id
 * @property string $file
 * @property string $original_name
 * @property int $width
 * @property int $height
 * @property int $bytes
 */
#[Fillable(['file', 'original_name', 'width', 'height', 'bytes'])]
class Media extends Model
{
    use BelongsToTeam;

    protected $table = 'media';

    /** Without the final slash. A CDN can take the place of the application. */
    public static function baseUrl(): string
    {
        return config('malka.media_url') ?? rtrim(config()->string('app.url'), '/').'/media';
    }

    public function url(): string
    {
        return self::baseUrl()."/{$this->file}";
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config()->string('filesystems.default'));
    }
}
