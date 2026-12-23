import { Link, Navigate, NavLink, Outlet, useNavigate, useOutletContext, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth, type Role, type ShopSummary } from '../auth';

export const roleNames: Record<Role, string> = { owner: 'Chủ shop', staff: 'Nhân viên', warehouse: 'Kho' };

const menu: { path: string; label: string; roles: Role[] }[] = [
    { path: 'cases', label: 'Hôm nay', roles: ['owner', 'staff'] },
    { path: 'shipments', label: 'Đơn hàng', roles: ['owner', 'staff'] },
    { path: 'payouts', label: 'Đợt tiền về', roles: ['owner', 'staff'] },
    { path: 'returns', label: 'Hàng hoàn', roles: ['owner', 'staff', 'warehouse'] },
    { path: 'report', label: 'Báo cáo', roles: ['owner'] },
    { path: 'settings', label: 'Cài đặt', roles: ['owner'] },
];

export function useShop(): ShopSummary {
    return useOutletContext<ShopSummary>();
}

export default function ShopLayout() {
    const { user, setUser } = useAuth();
    const { shopId } = useParams();
    const navigate = useNavigate();
    const shop = user?.shops.find((item) => item.id === Number(shopId));

    if (!shop) {
        return <Navigate to="/" replace />;
    }

    const logout = async () => {
        await api('POST', '/logout').catch(() => undefined);
        setUser(null);
    };

    return (
        <div className="min-h-screen md:flex">
            <nav
                aria-label="Menu chính"
                className="border-b border-stone-200 bg-white px-4 py-3 md:w-56 md:shrink-0 md:border-r md:border-b-0 md:py-6"
            >
                <Link to={`/shops/${shop.id}`} className="text-lg font-semibold text-emerald-800">
                    ShipLedger
                </Link>

                {user!.shops.length > 1 ? (
                    <select
                        aria-label="Chọn shop"
                        value={shop.id}
                        onChange={(event) => navigate(`/shops/${event.target.value}`)}
                        className="mt-2 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-2"
                    >
                        {user!.shops.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                ) : (
                    <p className="mt-1 font-medium">{shop.name}</p>
                )}
                <p className="text-sm text-stone-600">{roleNames[shop.role]}</p>

                <ul className="mt-3 flex gap-1 overflow-x-auto md:mt-6 md:block md:space-y-1">
                    {menu
                        .filter((item) => item.roles.includes(shop.role))
                        .map((item) => (
                            <li key={item.path}>
                                <NavLink
                                    to={`/shops/${shop.id}/${item.path}`}
                                    className={({ isActive }) =>
                                        `flex min-h-11 items-center rounded-lg px-3 whitespace-nowrap ${isActive ? 'bg-emerald-50 font-semibold text-emerald-900' : 'text-stone-700 hover:bg-stone-100'}`
                                    }
                                >
                                    {item.label}
                                </NavLink>
                            </li>
                        ))}
                    <li>
                        <button
                            type="button"
                            onClick={logout}
                            className="flex min-h-11 items-center rounded-lg px-3 whitespace-nowrap text-stone-700 hover:bg-stone-100"
                        >
                            Đăng xuất
                        </button>
                    </li>
                </ul>
            </nav>

            <main className="min-w-0 flex-1 px-4 py-6 md:px-8">
                <div className="mx-auto max-w-5xl">
                    <Outlet context={shop} />
                </div>
            </main>
        </div>
    );
}
