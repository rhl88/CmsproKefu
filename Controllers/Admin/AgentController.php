<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use Illuminate\Http\Request;

/**
 * 在线客服 · 客服坐席管理
 */
class AgentController extends Controller
{
    /**
     * 坐席管理页面
     */
    public function index()
    {
        return view('cmspro.kefu::Admin.agents.index');
    }

    /**
     * 坐席列表
     */
    public function list(Request $request)
    {
        $keyword = trim((string) $request->input('keyword', ''));

        $agents = Agent::orderBy('sort')->orderBy('id')->get();
        $adminMap = AdminUser::whereIn('id', $agents->pluck('admin_id')->all())
            ->get(['id', 'name', 'username', 'avatar'])
            ->keyBy('id');

        $servingCounts = Conversation::serving()
            ->selectRaw('agent_admin_id, COUNT(*) as c')
            ->groupBy('agent_admin_id')
            ->pluck('c', 'agent_admin_id')
            ->toArray();

        $items = $agents->map(function (Agent $a) use ($adminMap, $servingCounts) {
            $admin = $adminMap->get((int) $a->admin_id);
            /** @var AdminUser|null $admin */
            $adminName = $admin ? (string) ($admin->name ?: $admin->username) : '';
            // 日期统一取模型序列化结果（casts 与 serializeDate 已输出 Y-m-d H:i:s），避免手工二次 format
            $serialized = $a->toArray();

            return [
                'id' => (int) $a->id,
                'admin_id' => (int) $a->admin_id,
                'admin_name' => $adminName,
                'admin_username' => $admin ? (string) $admin->username : '',
                'nickname' => (string) $a->nickname,
                'avatar' => (string) $a->avatar,
                'status' => (string) $a->status,
                'status_label' => Agent::STATUS_LABELS[$a->status] ?? '未知',
                'max_sessions' => (int) $a->max_sessions,
                'serving_count' => (int) ($servingCounts[$a->admin_id] ?? 0),
                'total_sessions' => (int) $a->total_sessions,
                'last_online_at' => $serialized['last_online_at'] ?? null,
                'sort' => (int) $a->sort,
                'create_time' => $serialized['create_time'] ?? null,
            ];
        });

        if ($keyword !== '') {
            $kw = mb_strtolower($keyword);
            $items = $items->filter(function ($item) use ($kw) {
                return mb_stripos($item['admin_name'], $kw) !== false
                    || mb_stripos($item['admin_username'], $kw) !== false
                    || mb_stripos($item['nickname'], $kw) !== false;
            })->values();
        }

        // 下拉用：全部管理员
        $allAdmins = AdminUser::orderBy('id')->limit(500)->get(['id', 'name', 'username'])
            ->map(fn (AdminUser $u) => [
                'id' => (int) $u->id,
                'label' => (string) ($u->name ?: $u->username) . '（' . $u->username . '）',
            ])
            ->all();

        return ApiResponse::success([
            'items' => $items->all(),
            'admins' => $allAdmins,
        ]);
    }

    /**
     * 新增坐席
     */
    public function store(Request $request)
    {
        $data = $this->validateInput($request, null);
        if (is_string($data)) {
            return ApiResponse::error(40001, $data);
        }

        if (Agent::where('admin_id', $data['admin_id'])->exists()) {
            return ApiResponse::error(40901, '该管理员已是客服坐席');
        }

        $admin = AdminUser::find($data['admin_id']);
        if (! $admin) {
            return ApiResponse::error(40402, '指定的管理员不存在');
        }

        if ($data['nickname'] === '') {
            $data['nickname'] = (string) ($admin->name ?: $admin->username);
        }

        $agent = Agent::create($data);

        return ApiResponse::success(['agent' => $agent->toArray()], '坐席已添加');
    }

    /**
     * 修改坐席
     */
    public function update($id, Request $request)
    {
        $agent = Agent::find((int) $id);
        if (! $agent) {
            return ApiResponse::error(40401, '坐席不存在');
        }

        $data = $this->validateInput($request, $agent);
        if (is_string($data)) {
            return ApiResponse::error(40001, $data);
        }

        $agent->nickname = $data['nickname'];
        $agent->max_sessions = $data['max_sessions'];
        $agent->status = $data['status'];
        $agent->sort = $data['sort'];
        $agent->save();

        return ApiResponse::success(['agent' => $agent->fresh()->toArray()], '坐席已更新');
    }

    /**
     * 删除坐席
     */
    public function destroy($id)
    {
        $agent = Agent::find((int) $id);
        if (! $agent) {
            return ApiResponse::error(40401, '坐席不存在');
        }

        $serving = Conversation::serving()->where('agent_admin_id', $agent->admin_id)->count();
        if ($serving > 0) {
            return ApiResponse::error(41003, '该客服尚有 ' . $serving . ' 个接待中的会话，请先转接或结束后再删除');
        }

        $agent->delete();

        return ApiResponse::success(null, '坐席已删除');
    }

    /**
     * 校验并整理输入
     *
     * @return array<string,mixed>|string 校验失败返回错误文案
     */
    protected function validateInput(Request $request, ?Agent $existing)
    {
        if ($existing === null) {
            $adminId = (int) $request->input('admin_id', 0);
            if ($adminId <= 0) {
                return '请选择管理员';
            }
        } else {
            $adminId = (int) $existing->admin_id;
        }

        $nickname = trim((string) $request->input('nickname', ''));
        if (mb_strlen($nickname) > 50) {
            return '客服昵称不能超过 50 个字符';
        }

        $maxSessions = (int) $request->input('max_sessions', 3);
        if ($maxSessions < 1 || $maxSessions > 50) {
            return '同时接待上限必须在 1 ~ 50 之间';
        }

        $status = (string) $request->input('status', Agent::STATUS_OFFLINE);
        if (! array_key_exists($status, Agent::STATUS_LABELS)) {
            return '无效的状态';
        }

        $sort = (int) $request->input('sort', 0);
        if ($sort < 0 || $sort > 9999) {
            return '排序值必须在 0 ~ 9999 之间';
        }

        return [
            'admin_id' => $adminId,
            'nickname' => mb_substr($nickname, 0, 50),
            'max_sessions' => $maxSessions,
            'status' => $status,
            'sort' => $sort,
        ];
    }
}