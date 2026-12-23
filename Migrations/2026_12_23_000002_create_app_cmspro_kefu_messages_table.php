<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 在线客服 · 消息表
 *
 * sender_type：visitor-访客 agent-客服 robot-AI机器人 system-系统提示
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_kefu_messages';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('conversation_id')->comment('会话ID，关联app_cmspro_kefu_conversations表');
            $table->string('sender_type', 10)->default('visitor')->comment('发送方类型：visitor-访客 agent-客服 robot-AI机器人 system-系统');
            $table->unsignedBigInteger('sender_id')->nullable()->comment('发送方ID，客服发送时为管理员ID，其余为空');
            $table->string('msg_type', 10)->default('text')->comment('消息类型：text-文本 image-图片 system-系统提示');
            $table->text('content')->comment('消息内容，文本为正文，图片为地址');
            $table->text('meta')->nullable()->comment('扩展信息JSON，如图片原始信息、机器人检索来源等');
            $table->unsignedTinyInteger('is_read')->default(0)->comment('是否已读：0-未读 1-已读');
            $table->timestamp('create_time')->nullable()->comment('创建时间');

            $table->index('conversation_id');
            $table->index(['conversation_id', 'id']);
            $table->index('create_time');
        });

        $this->commentTable('在线客服消息表');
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