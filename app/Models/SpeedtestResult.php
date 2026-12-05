<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpeedtestResult extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'client_ip', 'download_mbps', 'upload_mbps', 'ping_ms', 'jitter_ms',
        'data_down_mb', 'data_up_mb', 'user_agent', 'server',
    ];

    protected $casts = [
        'download_mbps' => 'float',
        'upload_mbps'   => 'float',
        'ping_ms'       => 'float',
        'jitter_ms'     => 'float',
        'created_at'    => 'datetime',
    ];
}
