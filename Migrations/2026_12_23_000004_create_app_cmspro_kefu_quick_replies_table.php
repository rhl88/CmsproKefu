<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 在线客服 · 快捷回复表
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_kefu_quick_replies';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('group_name', 50)->default('常用')->comment('分组名称');
            $table->string('title', 80)->comment('快捷回复标题');
            $table->text('content')->comment('快捷回复正文');
            $table->unsignedInteger('sort')->default(0)->comment('排序值，越小越靠前');
            $table->unsignedInteger('hits')->default(0)->comment('累计使用次数');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：1-启用 0-停用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('group_name');
            $table->index('status');
        });

        $this->commentTable('在线客服快捷回复表');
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