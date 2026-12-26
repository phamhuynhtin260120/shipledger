import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider, useAuth, type Role } from './auth';
import HealthBanner from './components/HealthBanner';
import ShopLayout, { useShop } from './components/ShopLayout';
import AuthPage from './pages/AuthPage';
import CasePage from './pages/CasePage';
import CasesPage from './pages/CasesPage';
import CreateShipmentPage from './pages/CreateShipmentPage';
import CreateShopPage from './pages/CreateShopPage';
import PayoutPage from './pages/PayoutPage';
import PayoutsPage from './pages/PayoutsPage';
import ReportPage from './pages/ReportPage';
import ReturnsPage from './pages/ReturnsPage';
import SettingsPage from './pages/SettingsPage';
import ShipmentPage from './pages/ShipmentPage';
import ShipmentsPage from './pages/ShipmentsPage';

const homeByRole: Record<Role, string> = { owner: 'cases', staff: 'cases', warehouse: 'returns' };

function ShopHome() {
    return <Navigate to={homeByRole[useShop().role]} replace />;
}

function Pages() {
    const { user } = useAuth();

    if (!user) {
        return (
            <Routes>
                <Route path="/register" element={<AuthPage key="register" mode="register" />} />
                <Route path="/login" element={<AuthPage key="login" mode="login" />} />
                <Route path="*" element={<Navigate to="/login" replace />} />
            </Routes>
        );
    }

    const home = user.shops.length > 0 ? `/shops/${user.shops[0].id}` : '/shops/new';

    return (
        <Routes>
            <Route path="/shops/new" element={<CreateShopPage />} />
            <Route path="/shops/:shopId" element={<ShopLayout />}>
                <Route index element={<ShopHome />} />
                <Route path="cases" element={<CasesPage />} />
                <Route path="cases/:caseId" element={<CasePage />} />
                <Route path="returns" element={<ReturnsPage />} />
                <Route path="shipments" element={<ShipmentsPage />} />
                <Route path="shipments/new" element={<CreateShipmentPage />} />
                <Route path="shipments/:shipmentId" element={<ShipmentPage />} />
                <Route path="payouts" element={<PayoutsPage />} />
                <Route path="payouts/:payoutId" element={<PayoutPage />} />
                <Route path="report" element={<ReportPage />} />
                <Route path="settings" element={<SettingsPage />} />
            </Route>
            <Route path="*" element={<Navigate to={home} replace />} />
        </Routes>
    );
}

export default function App() {
    return (
        <BrowserRouter>
            <HealthBanner />
            <AuthProvider>
                <Pages />
            </AuthProvider>
        </BrowserRouter>
    );
}
