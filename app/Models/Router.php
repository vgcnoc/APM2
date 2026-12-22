<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToCompany;

class Router extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'name',
        'area_id',
        'nas_id',
        'api_port',
        'winbox_port',
        'pic_id',
        'local_backup_enabled',
        'local_backup_hotspot_enabled',
        'local_backup_hotspot_vouchers',
        'local_backup_mode',
        'local_backup_auto_failover',
        'local_backup_last_synced_at',
        'local_backup_last_count',
        'local_backup_hotspot_count',
        'local_backup_last_error',
    ];

    protected $casts = [
        'local_backup_enabled' => 'boolean',
        'local_backup_hotspot_enabled' => 'boolean',
        'local_backup_hotspot_vouchers' => 'boolean',
        'local_backup_auto_failover' => 'boolean',
        'local_backup_last_synced_at' => 'datetime',
        'local_backup_last_count' => 'integer',
        'local_backup_hotspot_count' => 'integer',
    ];

    public function area()
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function pic()
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function nas()
    {
        return $this->belongsTo(\App\Models\Radius\Nas::class, 'nas_id');
    }
}
