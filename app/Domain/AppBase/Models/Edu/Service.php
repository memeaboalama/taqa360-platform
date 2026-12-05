<?php

namespace Domain\AppBase\Models\Edu;

use App\Support\Enum\StatusEnum;
use Domain\Educator\Models\Educator;
use Domain\Educator\Models\EducatorService;
use Domain\Project\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

class Service extends Model
{
    use SoftDeletes, HasTranslations, HasUuid;

    public $translatable = ['name', 'description', 'scope_of_work', 'duration'];

    protected $fillable = [
        'name',
        'description',
        'scope_of_work',
        'deliverables',
        'exclusions',
        'requirements',
        'benefits',
        'suitable_for',
        'process_steps',
        'duration',
        'pricing_mode',
        'price',
        'request_config',
        'status',
    ];

    protected $casts = [
        'status' => StatusEnum::class,
        'request_config' => 'array',
        'deliverables' => 'array',
        'exclusions' => 'array',
        'requirements' => 'array',
        'benefits' => 'array',
        'suitable_for' => 'array',
        'process_steps' => 'array',
        'price' => 'decimal:2',
    ];

    public function educators()
    {
        return $this->belongsToMany(Educator::class, 'educator_services');
    }

    public function educatorServices()
    {
        return $this->hasMany(EducatorService::class);
    }
}
