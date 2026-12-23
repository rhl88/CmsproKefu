<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Services\ConversationService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

/**
 * 在线客服 · 数据统计
 */
class StatsController extends Controller
{
    /** 趋势最多展示天数 */
    private const MAX_RANGE_DAYS = 92;

    public function __construct(private readonly ConversationService $conversations)
    {
    }

    /**
     * 统计页面
     */
    public function index()
    {
        return view('cmspro.kefu::Admin.stats.index');
    }

    /**
     * 统计数据
     */
    public function data(Request $request)
    {
        // 支持 date_range（laydate 区间选择器提交「开始 ~ 结束」），兼容旧口径 start_date / end_date
        [$rawStart, $rawEnd] = ConversationController::parseDateRange($request);
        $endDate = $this->normalizeDate($rawEnd, date('Y-m-d'));
        $startDate = $this->normalizeDate($rawStart, date('Y-m-d', strtotime('-6 days')));

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        // 限制范围天数，避免超大范围拖慢查询
        $days = (int) ((strtotime($endDate) - strtotime($startDate)) / 86400) + 1;
        if ($days > self::MAX_RANGE_DAYS) {
            $startDate = date('Y-m-d', strtotime($endDate . ' -' . (self::MAX_RANGE_DAYS - 1) . ' days'));
            $days = self::MAX_RANGE_DAYS;
        }

        $rangeStart = $startDate . ' 00:00:00';
        $rangeEnd = $endDate . ' 23:59:59';

        // ── 汇总 ──
        $base = Conversation::whereBetween('create_time', [$rangeStart, $rangeEnd]);
        $rangeTotal = (clone $base)->count();
        $rangeClosed = Conversation::whereBetween('closed_at', [$rangeStart, $rangeEnd])->count();
        $ratedQuery = Conversation::whereBetween('create_time', [$rangeStart, $rangeEnd])->where('rating', '>', 0);
        $ratingCount = (clone $ratedQuery)->count();
        $ratingAvg = $ratingCount > 0 ? round((float) (clone $ratedQuery)->avg('rating'), 2) : 0.0;

        $overall = $this->conversations->stats();

        $summary = [
            'waiting' => $overall['waiting'],
            'serving' => $overall['serving'],
            'agents_online' => $overall['agents_online'],
            'today_total' => $overall['today_total'],
            'today_closed' => $overall['today_closed'],
            'range_total' => $rangeTotal,
            'range_closed' => $rangeClosed,
            'rating_avg' => $ratingAvg,
            'rating_count' => $ratingCount,
            'rating_rate' => $rangeClosed > 0 ? round(min(100, $ratingCount / $rangeClosed * 100), 1) : 0.0,
        ];

        // ── 评分分布（1~5 星）──
        $ratingRows = Conversation::whereBetween('create_time', [$rangeStart, $rangeEnd])
            ->where('rating', '>', 0)
            ->selectRaw('rating, COUNT(*) as c')
            ->groupBy('rating')
            ->pluck('c', 'rating')
            ->toArray();

        $ratingDistribution = [];
        for ($star = 5; $star >= 1; $star--) {
            $ratingDistribution[] = [
                'rating' => $star,
                'count' => (int) ($ratingRows[$star] ?? 0),
            ];
        }

        // ── 每日趋势 ──
        $createdRows = Conversation::whereBetween('create_time', [$rangeStart, $rangeEnd])
            ->selectRaw('DATE(create_time) as d, COUNT(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd')
            ->toArray();
        $closedRows = Conversation::whereBetween('closed_at', [$rangeStart, $rangeEnd])
            ->selectRaw('DATE(closed_at) as d, COUNT(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd')
            ->toArray();

        $trend = [];
        $cursor = strtotime($startDate);
        $endTs = strtotime($endDate);
        while ($cursor <= $endTs) {
            $d = date('Y-m-d', $cursor);
            $trend[] = [
                'date' => $d,
                'total' => (int) ($createdRows[$d] ?? 0),
                'closed' => (int) ($closedRows[$d] ?? 0),
            ];
            $cursor = strtotime('+1 day', $cursor);
        }

        // ── 按坐席统计 ──
        $agentRows = Conversation::whereBetween('create_time', [$rangeStart, $rangeEnd])
            ->whereNotNull('agent_admin_id')
            ->selectRaw('agent_admin_id, COUNT(*) as total, SUM(CASE WHEN rating > 0 THEN 1 ELSE 0 END) as rated_count, SUM(rating) as rating_sum')
            ->groupBy('agent_admin_id')
            ->get();

        $agentNames = Agent::whereIn('admin_id', $agentRows->pluck('agent_admin_id')->all())
            ->pluck('nickname', 'admin_id')
            ->toArray();

        $byAgent = [];
        foreach ($agentRows as $row) {
            $rated = (int) $row->rated_count;
            $byAgent[] = [
                'agent_admin_id' => (int) $row->agent_admin_id,
                'agent_name' => (string) ($agentNames[$row->agent_admin_id] ?? ('管理员#' . $row->agent_admin_id)),
                'total' => (int) $row->total,
                'rated_count' => $rated,
                'rating_avg' => $rated > 0 ? round((float) $row->rating_sum / $rated, 2) : 0.0,
            ];
        }
        usort($byAgent, fn ($a, $b) => $b['total'] <=> $a['total']);

        return ApiResponse::success([
            'range' => ['start_date' => $startDate, 'end_date' => $endDate, 'days' => $days],
            'summary' => $summary,
            'rating_distribution' => $ratingDistribution,
            'trend' => $trend,
            'by_agent' => $byAgent,
        ]);
    }

    protected function normalizeDate(string $value, string $fallback): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false) {
            return $value;
        }

        return $fallback;
    }
}