<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 在线客服 · 客服坐席表
 *
 * 坐席绑定一个后台管理员账号（admin_id 唯一），记录在线状态与最大同时接待数。
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_kefu_agents';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('admin_id')->comment('管理员ID，关联admin_users表');
            $table->string('nickname', 50)->default('')->comment('客服显示昵称，留空使用管理员姓名');
            $table->string('avatar', 255)->default('')->comment('客服头像图片地址');
            $table->string('status', 10)->default('offline')->comment('在线状态：online-在线 busy-忙碌 offline-离线');
            $table->unsignedInteger('max_sessions')->default(5)->comment('最大同时接待会话数');
            $table->unsignedInteger('total_sessions')->default(0)->comment('累计接待会话数');
            $table->timestamp('last_online_at')->nullable()->comment('最近上线时间');
            $table->unsignedInteger('sort')->default(0)->comment('排序值，越小越靠前');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('admin_id');
            $table->index('status');
        });

        $this->commentTable('在线客服坐席表');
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