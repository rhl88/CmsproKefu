<?php

namespace App\Apps\CmsproKefu\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * 在线客服快捷回复模型
 */
class QuickReply extends BaseModel
{
    protected $table = 'app_cmspro_kefu_quick_replies';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'group_name', 'title', 'content', 'sort', 'hits', 'status',
    ];

    protected $casts = [
        'sort' => 'integer',
        'hits' => 'integer',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('status', 1);
    }
}