<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Tax\Domain\Enums\CertificateStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['subject_type', 'subject_id', 'number', 'zone_ids', 'class_codes', 'valid_from', 'valid_to', 'status', 'reviewed_by', 'notes'])]
final class TaxExemptionCertificate extends Model
{
    use HasPublicId, LogsActivity, SoftDeletes;

    protected $table = 'tax_exemption_certificates';

    protected $attributes = ['zone_ids' => '[]', 'class_codes' => '[]', 'status' => 'pending'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'zone_ids' => 'array',
            'class_codes' => 'array',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'status' => CertificateStatus::class,
            'reviewed_by' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
