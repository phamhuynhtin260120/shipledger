<?php

namespace App\Http\Controllers;

use App\Enums\CaseRule;
use App\Enums\CaseStatus;
use App\Models\LossCase;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** Đã cứu và đã mất tính theo tháng đóng vụ việc. Còn nguy cơ là số của lúc này. */
    public function __invoke(Request $request, Shop $shop): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month']
            ?? now($shop->timezone)->format('Y-m');

        $start = CarbonImmutable::createFromFormat('!Y-m', $month, $shop->timezone);

        $closed = $shop->cases()
            ->where('status', CaseStatus::Closed)
            ->where('closed_at', '>=', $start->utc())
            ->where('closed_at', '<', $start->addMonth()->utc())
            ->selectRaw('rule, count(*) as closed_count, sum(recovered_amount) as recovered, sum(lost_amount) as lost')
            ->groupBy('rule')
            ->get()
            ->keyBy(fn (LossCase $row) => $row->rule->value);

        $atRisk = $shop->cases()
            ->whereIn('status', CaseStatus::active())
            ->selectRaw('rule, sum(amount_at_risk) as amount')
            ->groupBy('rule')
            ->get()
            ->keyBy(fn (LossCase $row) => $row->rule->value);

        $rows = array_map(fn (CaseRule $rule) => [
            'rule' => $rule,
            'closed_count' => (int) ($closed[$rule->value]->closed_count ?? 0),
            'recovered' => (int) ($closed[$rule->value]->recovered ?? 0),
            'lost' => (int) ($closed[$rule->value]->lost ?? 0),
            'at_risk' => (int) ($atRisk[$rule->value]->amount ?? 0),
        ], CaseRule::cases());

        return response()->json([
            'month' => $month,
            'rows' => $rows,
            'total' => [
                'recovered' => array_sum(array_column($rows, 'recovered')),
                'lost' => array_sum(array_column($rows, 'lost')),
                'at_risk' => array_sum(array_column($rows, 'at_risk')),
            ],
        ]);
    }
}
