<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 在线客服 · 会话表
 *
 * 状态流转：robot（机器人接待中，仅启用机器人时存在）→ waiting（等待人工）→ serving（人工接待中）→ closed（已结束）
 * 访客身份：visitor_token 浏览器令牌；站内已登录用户额外记录 user_id。
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_kefu_conversations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('conversation_no', 32)->comment('会话编号，格式：KF+年月日+6位流水号');
            $table->string('channel', 20)->default('widget')->comment('渠道：widget-悬浮挂件 web-独立聊天页');
            $table->string('visitor_token', 64)->default('')->comment('访客令牌，浏览器本地生成并持久化');
            $table->unsignedBigInteger('user_id')->nullable()->comment('站内用户ID，关联users表，未登录为空');
            $table->string('visitor_name', 50)->default('')->comment('访客名称（昵称或访客自填）');
            $table->string('visitor_contact', 120)->default('')->comment('访客联系方式（邮箱或手机）');
            $table->string('source_url', 500)->default('')->comment('访客发起会话时所在页面地址');

            $table->unsignedBigInteger('agent_admin_id')->nullable()->comment('接待坐席的管理员ID，关联admin_users表，未分配为空');
            $table->string('status', 20)->default('waiting')->comment('状态：robot-机器人接待 waiting-等待人工 serving-人工接待中 closed-已结束');
            $table->string('close_reason', 20)->default('')->comment('结束原因：visitor-访客结束 agent-客服结束 system-系统超时');

            $table->timestamp('last_message_at')->nullable()->comment('最后一条消息时间');
            $table->string('last_message_preview', 255)->default('')->comment('最后一条消息摘要');
            $table->string('last_sender_type', 10)->default('')->comment('最后一条消息发送方：visitor/agent/robot/system');
            $table->unsignedInteger('visitor_unread')->default(0)->comment('访客未读消息数');
            $table->unsignedInteger('agent_unread')->default(0)->comment('客服未读消息数');

            $table->unsignedTinyInteger('rating')->default(0)->comment('满意度评分：0-未评价 1~5-星级');
            $table->string('rating_comment', 500)->default('')->comment('满意度评价留言');
            $table->timestamp('rated_at')->nullable()->comment('评价时间');
            $table->timestamp('closed_at')->nullable()->comment('结束时间');

            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('conversation_no');
            $table->index('visitor_token');
            $table->index('user_id');
            $table->index('agent_admin_id');
            $table->index('status');
            $table->index('last_message_at');
            $table->index('create_time');
            $table->index(['status', 'last_message_at']);
        });

        $this->commentTable('在线客服会话表');
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }

    private function commentTable(string $comment): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `' . self::TABLE . "` COMMENT '" . $comment . "'");
        }
    }
};