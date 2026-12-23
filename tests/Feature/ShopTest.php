<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Shop;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShopTest extends TestCase
{
    public function test_the_creator_becomes_the_owner(): void
    {
        $user = User::factory()->create();

        $shopId = $this->actingAs($user)->postJson('/api/shops', ['name' => 'Tiệm Trà'])
            ->assertCreated()
            ->json('id');

        $this->assertSame(Role::Owner, $user->roleIn(Shop::findOrFail($shopId)));
    }

    public function test_an_outsider_gets_404(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs(User::factory()->create())->getJson("/api/shops/{$shop->id}")->assertNotFound();
        $this->getJson('/api/shops/abc')->assertNotFound();
    }

    #[TestWith([Role::Staff])]
    #[TestWith([Role::Warehouse])]
    public function test_only_the_owner_manages_the_shop(Role $role): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($this->createMember($shop, $role));

        $this->patchJson("/api/shops/{$shop->id}", ['name' => 'Tên khác'])->assertForbidden();
        $this->getJson("/api/shops/{$shop->id}/members")->assertForbidden();
    }

    public function test_the_owner_adds_and_removes_a_member(): void
    {
        $shop = Shop::factory()->create();
        $friend = User::factory()->create();

        $memberId = $this->actingAs($this->createMember($shop))
            ->postJson("/api/shops/{$shop->id}/members", ['email' => $friend->email, 'role' => 'warehouse'])
            ->assertCreated()
            ->json('id');

        $this->assertSame(Role::Warehouse, $friend->roleIn($shop));

        $this->deleteJson("/api/shops/{$shop->id}/members/{$memberId}")->assertNoContent();
        $this->assertNull($friend->roleIn($shop));
    }

    public function test_the_last_owner_cannot_be_removed(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->createMember($shop);
        $memberId = $shop->members()->value('id');

        $this->actingAs($owner)->deleteJson("/api/shops/{$shop->id}/members/{$memberId}")->assertUnprocessable();

        $this->assertSame(Role::Owner, $owner->roleIn($shop));
    }

    public function test_a_member_of_another_shop_cannot_be_removed(): void
    {
        $shop = Shop::factory()->create();
        $otherShop = Shop::factory()->create();
        $this->createMember($otherShop, Role::Staff);
        $foreignMemberId = $otherShop->members()->value('id');

        $this->actingAs($this->createMember($shop))
            ->deleteJson("/api/shops/{$shop->id}/members/{$foreignMemberId}")
            ->assertNotFound();
    }

    public function test_rules_keep_their_defaults_until_changed(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($this->createMember($shop))
            ->patchJson("/api/shops/{$shop->id}", ['rules' => ['l1_days' => 5]])
            ->assertOk()
            ->assertJsonPath('rules', ['l1_days' => 5, 'l3_tolerance' => 2000, 'l4_days' => 2]);
    }
}
