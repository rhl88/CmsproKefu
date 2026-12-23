<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Models\QuickReply;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

/**
 * 在线客服 · 快捷回复管理
 */
class QuickReplyController extends Controller
{
    /**
     * 快捷回复管理页面
     */
    public function index()
    {
        return view('cmspro.kefu::Admin.quick-replies.index');
    }

    /**
     * 快捷回复列表
     */
    public function list(Request $request)
    {
        $perPage = max(1, min(100, (int) $request->input('per_page', 20)));
        $page = max(1, (int) $request->input('page', 1));

        $query = QuickReply::query();

        $keyword = trim((string) $request->input('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('content', 'like', $like)
                    ->orWhere('group_name', 'like', $like);
            });
        }

        $status = (string) $request->input('status', '');
        if ($status === '0' || $status === '1') {
            $query->where('status', (int) $status);
        }

        $total = (clone $query)->count();
        $items = $query->orderBy('sort')->orderBy('id')
            ->forPage($page, $perPage)
            ->get();

        // 分组下拉（全部已存在的分组）
        $groups = QuickReply::where('group_name', '!=', '')
            ->select('group_name')
            ->distinct()
            ->orderBy('group_name')
            ->pluck('group_name')
            ->all();

        return ApiResponse::success([
            'items' => $items->map(fn (QuickReply $q) => $this->payload($q))->all(),
            'groups' => $groups,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    /**
     * 新增
     */
    public function store(Request $request)
    {
        $data = $this->validateInput($request);
        if (is_string($data)) {
            return ApiResponse::error(40001, $data);
        }

        $reply = QuickReply::create($data);

        return ApiResponse::success(['item' => $this->payload($reply)], '快捷回复已添加');
    }

    /**
     * 修改
     */
    public function update($id, Request $request)
    {
        $reply = QuickReply::find((int) $id);
        if (! $reply) {
            return ApiResponse::error(40401, '快捷回复不存在');
        }

        $data = $this->validateInput($request);
        if (is_string($data)) {
            return ApiResponse::error(40001, $data);
        }

        $reply->fill($data)->save();

        return ApiResponse::success(['item' => $this->payload($reply->fresh())], '快捷回复已更新');
    }

    /**
     * 删除
     */
    public function destroy($id)
    {
        $reply = QuickReply::find((int) $id);
        if (! $reply) {
            return ApiResponse::error(40401, '快捷回复不存在');
        }

        $reply->delete();

        return ApiResponse::success(null, '快捷回复已删除');
    }

    /**
     * @return array<string, mixed>|string
     */
    protected function validateInput(Request $request)
    {
        $title = trim((string) $request->input('title', ''));
        $content = trim((string) $request->input('content', ''));
        $group = trim((string) $request->input('group_name', ''));
        $sort = (int) $request->input('sort', 0);
        $status = (int) $request->input('status', 1);

        if ($title === '') {
            return '标题不能为空';
        }
        if (mb_strlen($title) > 50) {
            return '标题不能超过 50 个字符';
        }
        if ($content === '') {
            return '回复内容不能为空';
        }
        if (mb_strlen($content) > 1000) {
            return '回复内容不能超过 1000 个字符';
        }
        if (mb_strlen($group) > 30) {
            return '分组名称不能超过 30 个字符';
        }
        if ($sort < 0 || $sort > 9999) {
            return '排序值必须在 0 ~ 9999 之间';
        }
        if ($status !== 0 && $status !== 1) {
            return '状态无效';
        }

        return [
            'title' => $title,
            'content' => $content,
            'group_name' => $group,
            'sort' => $sort,
            'status' => $status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(QuickReply $q): array
    {
        // 日期统一取模型序列化结果（casts 与 serializeDate 已输出 Y-m-d H:i:s），避免手工二次 format
        $serialized = $q->toArray();

        return [
            'id' => (int) $q->id,
            'group_name' => (string) $q->group_name,
            'title' => (string) $q->title,
            'content' => (string) $q->content,
            'sort' => (int) $q->sort,
            'hits' => (int) $q->hits,
            'status' => (int) $q->status,
            'create_time' => $serialized['create_time'] ?? null,
            'update_time' => $serialized['update_time'] ?? null,
        ];
    }
}