<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * What hosting used at the end of a day, or so far today.
 *
 * @property int $id
 * @property int $service_id
 * @property string $day Y-m-d
 * @property int|null $disk_mb
 * @property int|null $bandwidth_mb since the first of the month
 */
#[Fillable(['service_id', 'day', 'disk_mb', 'bandwidth_mb'])]
class ServiceUsageDay extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['disk_mb' => 'integer', 'bandwidth_mb' => 'integer'];
    }
}
