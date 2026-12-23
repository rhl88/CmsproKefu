<?php

namespace App\Apps\CmsproKefu\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 在线客服坐席模型
 */
class Agent extends BaseModel
{
    protected $table = 'app_cmspro_kefu_agents';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const STATUS_ONLINE = 'online';
    public const STATUS_BUSY = 'busy';
    public const STATUS_OFFLINE = 'offline';

    public const STATUS_LABELS = [
        self::STATUS_ONLINE => '在线',
        self::STATUS_BUSY => '忙碌',
        self::STATUS_OFFLINE => '离线',
    ];

    protected $fillable = [
        'admin_id', 'nickname', 'avatar', 'status',
        'max_sessions', 'total_sessions', 'last_online_at', 'sort',
    ];

    protected $casts = [
        'admin_id' => 'integer',
        'max_sessions' => 'integer',
        'total_sessions' => 'integer',
        'sort' => 'integer',
        'last_online_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(\App\Models\AdminUser::class, 'admin_id');
    }

    /** 可接单状态（在线且非忙碌） */
    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_ONLINE;
    }
}