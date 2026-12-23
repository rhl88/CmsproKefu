<?php

namespace App\Apps\CmsproKefu\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 在线客服会话模型
 *
 * 状态机：robot（机器人接待中）→ waiting（等待人工）→ serving（人工接待中）→ closed（已结束）
 */
class Conversation extends BaseModel
{
    protected $table = 'app_cmspro_kefu_conversations';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    // ── 状态 ──
    /** 机器人接待中 */
    public const STATUS_ROBOT = 'robot';
    /** 等待人工接入（排队） */
    public const STATUS_WAITING = 'waiting';
    /** 人工接待中 */
    public const STATUS_SERVING = 'serving';
    /** 已结束 */
    public const STATUS_CLOSED = 'closed';

    /** 状态中文名映射 */
    public const STATUS_LABELS = [
        self::STATUS_ROBOT => '机器人接待',
        self::STATUS_WAITING => '等待人工',
        self::STATUS_SERVING => '接待中',
        self::STATUS_CLOSED => '已结束',
    ];

    /** 进行中的状态（未结束） */
    public const OPEN_STATUSES = [
        self::STATUS_ROBOT,
        self::STATUS_WAITING,
        self::STATUS_SERVING,
    ];

    /** 进行中的状态（未结束） */
    public const ACTIVE_STATUSES = [
        self::STATUS_ROBOT,
        self::STATUS_WAITING,
        self::STATUS_SERVING,
    ];

    // ── 发送方 ──
    public const SENDER_VISITOR = 'visitor';
    public const SENDER_AGENT = 'agent';
    public const SENDER_ROBOT = 'robot';
    public const SENDER_SYSTEM = 'system';

    public const SENDER_LABELS = [
        self::SENDER_VISITOR => '访客',
        self::SENDER_AGENT => '客服',
        self::SENDER_ROBOT => '机器人',
        self::SENDER_SYSTEM => '系统',
    ];

    // ── 渠道 ──
    public const CHANNEL_WIDGET = 'widget';
    public const CHANNEL_WEB = 'web';

    protected $fillable = [
        'conversation_no', 'channel', 'visitor_token', 'user_id',
        'visitor_name', 'visitor_contact', 'source_url',
        'agent_admin_id', 'status', 'close_reason',
        'last_message_at', 'last_message_preview', 'last_sender_type',
        'visitor_unread', 'agent_unread',
        'rating', 'rating_comment', 'rated_at', 'closed_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'agent_admin_id' => 'integer',
        'visitor_unread' => 'integer',
        'agent_unread' => 'integer',
        'rating' => 'integer',
        'last_message_at' => 'datetime:Y-m-d H:i:s',
        'rated_at' => 'datetime:Y-m-d H:i:s',
        'closed_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    // ── 关联 ──

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_admin_id', 'admin_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    // ── 作用域 ──

    /** 等待人工接入 */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_WAITING);
    }

    /** 人工接待中 */
    public function scopeServing(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SERVING);
    }

    /** 进行中（未结束） */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /** 访客令牌归属 */
    public function scopeOwnedByToken(Builder $query, string $token): Builder
    {
        return $query->where('visitor_token', $token);
    }

    // ── 辅助 ──

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? '未知';
    }

    /** 是否已结束 */
    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    /** 是否进行中 */
    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}