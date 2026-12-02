<?php

namespace App\Models\Setting\EducationalSettings;

use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name_school
 * @property string|null $distrit
 * @property string|null $location
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property string|null $logo_path
 * @property string|null $report_logo_path
 * @property-read string|null $logo_url
 * @property-read string|null $report_logo_url
 * @property int $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'name_school', 'distrit', 'location', 'address', 'phone',
    'email', 'website', 'logo_path', 'report_logo_path', 'status',
])]
class School extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 1;
    }

    public function getLogoUrlAttribute(): ?string
    {
        return MediaStorage::url($this->logo_path);
    }

    public function getReportLogoUrlAttribute(): ?string
    {
        return MediaStorage::url($this->report_logo_path);
    }
}
