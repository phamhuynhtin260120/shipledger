<?php

namespace App\Http\Controllers;

use App\Enums\CaseStatus;
use App\Http\Resources\CaseResource;
use App\Models\LossCase;
use App\Models\Shop;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController extends Controller
{
    private const array RELATIONS = ['shop', 'assignee', 'shipment.order', 'shipment.shop', 'payout'];

    public function index(Request $request, Shop $shop): AnonymousResourceCollection
    {
        $filters = $request->validate(['view' => ['nullable', 'in:active,done']]);
        $done = [CaseStatus::Closed, CaseStatus::Dismissed];

        $cases = $shop->cases()
            ->with(self::RELATIONS)
            ->when(
                ($filters['view'] ?? 'active') === 'active',
                fn ($query) => $query->whereIn('status', CaseStatus::active())->orderByDesc('amount_at_risk'),
                fn ($query) => $query->whereIn('status', $done)->orderByDesc('updated_at'),
            )
            ->orderBy('id')
            ->paginate(20);

        return CaseResource::collection($cases)->additional(['summary' => $this->summary($shop)]);
    }

    public function show(Shop $shop, LossCase $case): CaseResource
    {
        return new CaseResource($case->load([
            ...self::RELATIONS,
            'events' => fn ($events) => $events->with('actor')->orderBy('id'),
        ]));
    }

    /** Nhận việc, đổi trạng thái, ghi chú. */
    public function update(Request $request, Shop $shop, LossCase $case): CaseResource
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'status' => ['nullable', Rule::enum(CaseStatus::class)],
            'note' => ['nullable', 'required_without:status', 'string', 'max:1000'],
        ]);

        $case = $this->lockCurrentVersion($case, $data['version']);
        $next = isset($data['status']) ? CaseStatus::from($data['status']) : null;

        if ($next === null) {
            $case->change([], 'noted', $data['note'], $request->user());

            return $this->show($shop, $case);
        }

        if (! $case->status->canMoveTo($next)) {
            throw ValidationException::withMessages(['status' => 'Không chuyển được sang bước này.']);
        }

        if ($next === CaseStatus::Dismissed) {
            // Báo nhầm làm số tiền nguy cơ biến mất, nên phải là chủ shop và phải nói lý do.
            Gate::authorize('accept-loss', $shop);
            $request->validate(['note' => ['required']]);
        }

        $case->change([
            'status' => $next,
            'auto_resolved' => false,
            'assignee_id' => $case->assignee_id ?? $request->user()->id,
        ], $next->value, $data['note'] ?? null, $request->user());

        return $this->show($shop, $case);
    }

    public function close(Request $request, Shop $shop, LossCase $case): CaseResource
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'recovered_amount' => ['required', 'integer', 'min:0', "max:{$case->amount_at_risk}"],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $case = $this->lockCurrentVersion($case, $data['version']);

        if ($case->status !== CaseStatus::PendingConfirmation) {
            throw ValidationException::withMessages(['status' => 'Vụ việc phải ở bước chờ xác nhận thì mới đóng được.']);
        }

        // Phần không cứu được chính là phần mất. Người dùng chỉ cần nhập một số.
        $lost = $case->amount_at_risk - $data['recovered_amount'];

        if ($lost > 0) {
            Gate::authorize('accept-loss', $shop);
        }

        $case->change([
            'status' => CaseStatus::Closed,
            'recovered_amount' => $data['recovered_amount'],
            'lost_amount' => $lost,
            'closed_at' => now(),
            'closed_by' => $request->user()->id,
        ], 'closed', $data['note'] ?? null, $request->user());

        return $this->show($shop, $case);
    }

    /** Ai lưu sau với bản cũ sẽ nhận 409 kèm nội dung mới nhất, thay vì đè mất việc của người trước. */
    private function lockCurrentVersion(LossCase $case, int $version): LossCase
    {
        $current = LossCase::query()->lockForUpdate()->findOrFail($case->id);

        if ($current->version !== $version) {
            throw new HttpResponseException(response()->json([
                'message' => 'Vụ việc vừa được cập nhật ở nơi khác. Hãy xem lại nội dung mới trước khi sửa.',
                'data' => $this->show($current->shop, $current),
            ], 409));
        }

        return $current;
    }

    /** @return array<string, int|null> */
    private function summary(Shop $shop): array
    {
        $active = $shop->cases()->whereIn('status', CaseStatus::active());

        return [
            'at_risk' => (int) (clone $active)->sum('amount_at_risk'),
            'open_count' => (clone $active)->count(),
            'recovered_this_month' => Gate::allows('view-report', $shop)
                ? (int) $shop->cases()
                    ->where('closed_at', '>=', now($shop->timezone)->startOfMonth()->utc())
                    ->sum('recovered_amount')
                : null,
        ];
    }
}
