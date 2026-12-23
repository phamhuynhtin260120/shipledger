<?php

namespace App\Models;

use App\Enums\CaseRule;
use App\Enums\CaseStatus;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Vụ việc. Không đặt tên là Case được, vì "case" là từ khóa của PHP. */
#[Unguarded]
class LossCase extends Model
{
    protected $table = 'cases';

    protected $attributes = ['status' => 'open', 'version' => 1, 'auto_resolved' => false];

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<Payout, $this> */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CaseEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CaseEvent::class, 'case_id');
    }

    /**
     * Đổi vụ việc và ghi lịch sử. Mỗi lần đổi, version tăng 1 để phát hiện hai người cùng sửa.
     *
     * @param  array<string, mixed>  $changes
     */
    public function change(array $changes, string $action, ?string $note = null, ?User $actor = null): void
    {
        $this->update([...$changes, 'version' => $this->version + 1]);
        $this->recordEvent($action, $note, $actor);
    }

    public function recordEvent(string $action, ?string $note = null, ?User $actor = null): void
    {
        $this->events()->create([
            'shop_id' => $this->shop_id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'note' => $note,
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rule' => CaseRule::class,
            'status' => CaseStatus::class,
            'auto_resolved' => 'boolean',
            'due_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }
}
