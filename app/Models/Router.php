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
        'noc_protocol', 'snmp_port', 'snmp_username', 'snmp_auth_protocol',
        'snmp_auth_password', 'snmp_priv_password', 'snmp_interface',
    ];

    protected $casts = [
        'snmp_auth_password' => 'encrypted',
        'snmp_priv_password' => 'encrypted',
        'snmp_port' => 'integer',
        'local_backup_enabled' => 'boolean',
        'local_backup_hotspot_enabled' => 'boolean',
        'local_backup_hotspot_vouchers' => 'boolean',
        'local_backup_auto_failover' => 'boolean',
        'local_backup_last_synced_at' => 'datetime',
        'local_backup_last_count' => 'integer',
        'local_backup_hotspot_count' => 'integer',
    ];

    protected $hidden = ['snmp_auth_password', 'snmp_priv_password'];

    protected $appends = ['snmp_credentials_configured'];

    public function getSnmpCredentialsConfiguredAttribute(): bool
    {
        return !empty($this->attributes['snmp_auth_password']) && !empty($this->attributes['snmp_priv_password']);
    }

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
