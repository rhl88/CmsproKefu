<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 在线客服 · 消息表补充基础字段
 *
 * 为 app_cmspro_kefu_messages 补齐通用基础字段 status（状态）与 update_time（更新时间），
 * 与框架业务表规范（id / status / create_time / update_time）保持一致。
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_kefu_messages';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if (! Schema::hasColumn(self::TABLE, 'status')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unsignedTinyInteger('status')->default(1)->comment('状态：1-正常 0-停用')->after('is_read');
            });
        }

        if (! Schema::hasColumn(self::TABLE, 'update_time')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->timestamp('update_time')->nullable()->comment('更新时间')->after('create_time');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if (Schema::hasColumn(self::TABLE, 'status')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }

        if (Schema::hasColumn(self::TABLE, 'update_time')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('update_time');
            });
        }
    }
};