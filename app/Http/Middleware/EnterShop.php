<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnterShop
{
    /** Chỉ kiểm tra thành viên, không mở transaction. Dành cho việc phải gọi hãng lâu. */
    public const string MEMBERSHIP_ONLY = self::class.':membership-only';

    public function __construct(private ShopContext $context) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $shopId = $request->route('shop');

        // Người ngoài nhận 404 chứ không phải 403, để không lộ shop nào tồn tại.
        abort_unless(ctype_digit((string) $shopId) && strlen($shopId) <= 18, 404);

        $shop = Shop::query()
            ->whereKey($shopId)
            ->whereHas('members', fn ($members) => $members->where('user_id', $request->user()->id))
            ->firstOrFail();

        $request->route()->setParameter('shop', $shop);

        if ($mode === 'membership-only') {
            return $next($request);
        }

        return $this->context->run(
            $shop,
            fn (): Response => $next($request),
            fn (Response $response): bool => $response->getStatusCode() < 400,
        );
    }
}
