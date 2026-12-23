<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShopMemberController extends Controller
{
    public function index(Shop $shop): JsonResponse
    {
        return response()->json([
            'data' => $shop->members()->with('user')->orderBy('id')->get()->map($this->present(...)),
        ]);
    }

    public function store(Request $request, Shop $shop): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        $user = User::where('email', Str::lower($data['email']))->first();

        if ($user === null) {
            throw ValidationException::withMessages(['email' => 'Người này chưa có tài khoản ShipLedger.']);
        }

        if ($user->roleIn($shop) !== null) {
            throw ValidationException::withMessages(['email' => 'Người này đã ở trong shop.']);
        }

        $member = $shop->members()->create(['user_id' => $user->id, 'role' => $data['role']]);

        return response()->json($this->present($member), 201);
    }

    public function destroy(Shop $shop, ShopMember $member): Response
    {
        // Khóa các dòng chủ shop, để hai người không cùng lúc xóa nhau và bỏ shop vô chủ.
        $owners = $shop->members()->where('role', Role::Owner)->lockForUpdate()->pluck('id');

        if ($member->role === Role::Owner && $owners->count() === 1) {
            throw ValidationException::withMessages(['member' => 'Shop phải còn ít nhất một chủ shop.']);
        }

        $member->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(ShopMember $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->user->name,
            'email' => $member->user->email,
            'role' => $member->role,
        ];
    }
}
