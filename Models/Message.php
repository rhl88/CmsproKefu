<?php

namespace App\Apps\CmsproKefu\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 在线客服消息模型
 */
class Message extends BaseModel
{
    protected $table = 'app_cmspro_kefu_messages';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const SENDER_VISITOR = 'visitor';
    public const SENDER_AGENT = 'agent';
    public const SENDER_ROBOT = 'robot';
    public const SENDER_SYSTEM = 'system';

    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';
    public const TYPE_SYSTEM = 'system';

    protected $fillable = [
        'conversation_id', 'sender_type', 'sender_id',
        'msg_type', 'content', 'meta', 'is_read', 'status',
    ];

    protected $casts = [
        'conversation_id' => 'integer',
        'sender_id' => 'integer',
        'is_read' => 'integer',
        'status' => 'integer',
        'meta' => 'array',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}