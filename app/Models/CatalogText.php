<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for catalog_text in main_new_v2.sqlite.
 *
 * Exactly one row per catalog_vehicle. Contains LLM-generated display copy
 * and editorial summaries. use_case_tags_json is a JSON array of short tags
 * (e.g. ["family", "offroad", "towing"]).
 *
 * @property int         $vehicle_id
 * @property string      $display_title       Human-readable title, e.g. "2017–2020 Alfa Romeo Stelvio Quadrifoglio"
 * @property string      $short_summary       1–2 sentence overview
 * @property string|null $market_summary      Market positioning paragraph
 * @property string|null $powertrain_summary  Engine / drivetrain paragraph
 * @property string|null $body_summary        Body / practicality paragraph
 * @property string      $use_case_tags_json  JSON array of use-case tags
 * @property string|null $search_keywords     Comma-separated SEO keywords
 */
class CatalogText extends Model
{
    protected $connection = 'vehicles_sqlite';

    protected $table = 'catalog_text';

    public $timestamps = false;

    protected $primaryKey = 'vehicle_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $casts = [
        'vehicle_id'      => 'integer',
        'use_case_tags_json' => 'array',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }
}
