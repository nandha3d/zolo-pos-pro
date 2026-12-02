<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Reports\ReportRegistry;
use Illuminate\Support\Facades\Route;

/**
 * Central server-side navigation registry derived from the verified
 * legacy-to-modern feature manifest and tenant RBAC policies.
 */
final class NavigationRegistry
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly ReportRegistry $reports,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(?ZoloUser $user): array
    {
        $sections = [];

        foreach ($this->definitions() as $section) {
            $entries = [];
            foreach ($section['entries'] as $entry) {
                if (isset($entry['children'])) {
                    $visibleChildren = [];
                    $groupActive = false;

                    foreach ($entry['children'] as $child) {
                        if (! $this->isPermitted($user, $child)) {
                            continue;
                        }
                        $active = $this->isActive($child);
                        if ($active) {
                            $groupActive = true;
                        }
                        $visibleChildren[] = $this->resolveItem($child, $active);
                    }

                    if ($visibleChildren === []) {
                        continue;
                    }

                    $entries[] = [
                        'id' => $entry['id'],
                        'type' => 'group',
                        'label' => $entry['label'],
                        'icon' => $entry['icon'],
                        'active' => $groupActive,
                        'children' => $visibleChildren,
                    ];
                } else {
                    if (! $this->isPermitted($user, $entry)) {
                        continue;
                    }
                    $entries[] = $this->resolveItem($entry, $this->isActive($entry));
                }
            }

            if ($entries !== []) {
                $sections[] = [
                    'id' => $section['id'],
                    'heading' => $section['heading'],
                    'entries' => $entries,
                ];
            }
        }

        return $sections;
    }

    /**
     * Returns every declared internal named route required by the registry.
     *
     * @return array<int, array{id: string, route: string, params: array<string, mixed>}>
     */
    public function allDeclaredRoutes(): array
    {
        $routes = [];
        foreach ($this->definitions() as $section) {
            foreach ($section['entries'] as $entry) {
                if (isset($entry['children'])) {
                    foreach ($entry['children'] as $child) {
                        $routes[] = [
                            'id' => $child['id'],
                            'route' => $child['route'],
                            'params' => $child['params'] ?? [],
                        ];
                    }
                } else {
                    $routes[] = [
                        'id' => $entry['id'],
                        'route' => $entry['route'],
                        'params' => $entry['params'] ?? [],
                    ];
                }
            }
        }

        return $routes;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isPermitted(?ZoloUser $user, array $item): bool
    {
        if (! Route::has($item['route'])) {
            return false;
        }
        if ($item['route'] === 'reports') {
            return $user instanceof ZoloUser && $this->reports->visible($user) !== [];
        }
        if (isset($item['params']['reportKey'])) {
            return $user instanceof ZoloUser && $this->reports->allows($user, $item['params']['reportKey']);
        }
        if ($item['route'] === 'catalog') {
            return $user instanceof ZoloUser && $this->policy->accessModule($user, 234, 'view')
                && $this->policy->accessModule($user, 229, 'view');
        }
        if (! isset($item['module_id'])) {
            return true;
        }
        if (! $user instanceof ZoloUser) {
            return false;
        }

        return $this->policy->accessModule(
            $user,
            (int) $item['module_id'],
            (string) ($item['action'] ?? 'view')
        );
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isActive(array $item): bool
    {
        $patterns = $item['active'] ?? [$item['route']];
        foreach ($patterns as $pattern) {
            if (request()->routeIs($pattern)) {
                if (isset($item['params']['reportKey'])) {
                    return request()->route('reportKey') === $item['params']['reportKey'];
                }

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function resolveItem(array $item, bool $active): array
    {
        $routeName = (string) $item['route'];
        $params = $item['params'] ?? [];
        $url = route($routeName, $params);

        return [
            'id' => $item['id'],
            'type' => 'link',
            'label' => $item['label'],
            'icon' => $item['icon'],
            'route' => $routeName,
            'url' => $url,
            'active' => $active,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            [
                'id' => 'common',
                'heading' => 'COMMON USAGES',
                'entries' => [
                    [
                        'id' => 'home',
                        'label' => 'Home',
                        'icon' => 'home',
                        'route' => 'home',
                        'active' => ['home'],
                    ],
                    [
                        'id' => 'dashboard',
                        'label' => 'Dashboard',
                        'icon' => 'dashboard',
                        'route' => 'dashboard',
                        'active' => ['dashboard', 'legacy.dashboard'],
                    ],
                    [
                        'id' => 'outlets_group',
                        'label' => 'Outlets & Tables',
                        'icon' => 'shop',
                        'children' => [
                            ['id' => 'outlets_list', 'label' => 'Outlets', 'icon' => 'shop', 'route' => 'outlets', 'module_id' => 67, 'action' => 'view'],
                            ['id' => 'tables_list', 'label' => 'Areas & Tables', 'icon' => 'table', 'route' => 'tables'],
                        ],
                    ],
                    [
                        'id' => 'panels_group',
                        'label' => 'Panel',
                        'icon' => 'display',
                        'children' => [
                            ['id' => 'pos_terminal', 'label' => 'POS Terminal', 'icon' => 'cart', 'route' => 'pos', 'module_id' => 73, 'action' => 'pos_1', 'active' => ['pos', 'legacy.pos']],
                            ['id' => 'kitchen_panel', 'label' => 'Kitchen Display', 'icon' => 'kitchen', 'route' => 'kitchen', 'active' => ['kitchen', 'legacy.kitchen']],
                            ['id' => 'bar_panel', 'label' => 'Bar Display', 'icon' => 'kitchen', 'route' => 'bar', 'active' => ['bar', 'legacy.bar']],
                            ['id' => 'waiter_panel', 'label' => 'Waiter Panel', 'icon' => 'user', 'route' => 'waiter', 'active' => ['waiter', 'legacy.waiter']],
                            ['id' => 'customer_display', 'label' => 'Customer Display', 'icon' => 'display', 'route' => 'customer-display'],
                            ['id' => 'online_order', 'label' => 'Online Order Menu', 'icon' => 'globe', 'route' => 'online-order'],
                        ],
                    ],
                    [
                        'id' => 'settings_group',
                        'label' => 'Settings',
                        'icon' => 'settings',
                        'children' => [
                            ['id' => 'general_settings', 'label' => 'General & ZATCA', 'icon' => 'sliders', 'route' => 'settings', 'module_id' => 31, 'action' => 'view', 'active' => ['settings', 'legacy.settings']],
                            ['id' => 'cash_register', 'label' => 'Cash Register', 'icon' => 'wallet', 'route' => 'register'],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'item_stock',
                'heading' => 'ITEM / STOCK',
                'entries' => [
                    [
                        'id' => 'item_group',
                        'label' => 'Item & Catalog',
                        'icon' => 'box',
                        'children' => [
                            ['id' => 'catalog_menus', 'label' => 'Menus & Categories', 'icon' => 'tag', 'route' => 'catalog'],
                        ],
                    ],
                    [
                        'id' => 'stock_group',
                        'label' => 'Stock & Inventory',
                        'icon' => 'box',
                        'children' => [
                            ['id' => 'inventory_stock', 'label' => 'Ingredients & Alerts', 'icon' => 'warning', 'route' => 'inventory', 'module_id' => 129],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'sale_customer',
                'heading' => 'SALE / CUSTOMER',
                'entries' => [
                    [
                        'id' => 'sale_group',
                        'label' => 'Sale',
                        'icon' => 'sales',
                        'children' => [
                            ['id' => 'sale_pos', 'label' => 'POS Terminal', 'icon' => 'cart', 'route' => 'pos', 'module_id' => 73, 'action' => 'pos_1'],
                            ['id' => 'sale_history', 'label' => 'Sale History', 'icon' => 'sales', 'route' => 'sales', 'active' => ['sales', 'legacy.sales']],
                        ],
                    ],
                    [
                        'id' => 'customer_group',
                        'label' => 'Customers & Dues',
                        'icon' => 'people',
                        'children' => [
                            ['id' => 'customers_list', 'label' => 'Customer Master & Dues', 'icon' => 'people', 'route' => 'customers.index', 'module_id' => 249, 'action' => 'view'],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'purchase_expense',
                'heading' => 'PURCHASE / EXPENSE',
                'entries' => [
                    [
                        'id' => 'suppliers_group',
                        'label' => 'Suppliers',
                        'icon' => 'truck',
                        'children' => [
                            ['id' => 'suppliers_list', 'label' => 'Supplier Directory', 'icon' => 'truck', 'route' => 'suppliers.index', 'module_id' => 244, 'action' => 'view', 'active' => ['suppliers.*']],
                        ],
                    ],
                    [
                        'id' => 'purchase_group',
                        'label' => 'Purchase',
                        'icon' => 'box',
                        'children' => [
                            ['id' => 'purchases_list', 'label' => 'Purchase Orders', 'icon' => 'box', 'route' => 'purchases.index', 'module_id' => 106, 'action' => 'view', 'active' => ['purchases.*']],
                        ],
                    ],
                    [
                        'id' => 'expense_group',
                        'label' => 'Expense',
                        'icon' => 'wallet',
                        'children' => [
                            ['id' => 'expenses_list', 'label' => 'Expense Ledger', 'icon' => 'wallet', 'route' => 'expenses.index', 'module_id' => 142, 'action' => 'view'],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'reports_section',
                'heading' => 'REPORTS & ANALYTICS',
                'entries' => [
                    [
                        'id' => 'reports_group',
                        'label' => 'Reports',
                        'icon' => 'chart',
                        'children' => [
                            ['id' => 'reports_all', 'label' => 'Report Explorer', 'icon' => 'chart', 'route' => 'reports', 'active' => ['reports', 'reports.*']],
                            ['id' => 'reports_z', 'label' => 'Z-Report', 'icon' => 'sales', 'route' => 'reports.show', 'params' => ['reportKey' => 'z-report'], 'active' => ['reports.show']],
                            ['id' => 'reports_pl', 'label' => 'Profit & Loss', 'icon' => 'chart', 'route' => 'reports.show', 'params' => ['reportKey' => 'profit-loss'], 'active' => ['reports.show']],
                            ['id' => 'reports_vat', 'label' => 'VAT & Tax Report', 'icon' => 'sales', 'route' => 'reports.show', 'params' => ['reportKey' => 'vat'], 'active' => ['reports.show']],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'staff_saas',
                'heading' => 'STAFF & SAAS',
                'entries' => [
                    [
                        'id' => 'staff_group',
                        'label' => 'Staff & Access',
                        'icon' => 'people',
                        'children' => [
                            ['id' => 'users_list', 'label' => 'Staff & Users', 'icon' => 'people', 'route' => 'users', 'module_id' => 291, 'action' => 'view'],
                        ],
                    ],
                    [
                        'id' => 'saas_group',
                        'label' => 'Subscription & Devices',
                        'icon' => 'shield',
                        'children' => [
                            ['id' => 'subscription_plan', 'label' => 'Subscription Plan', 'icon' => 'lock', 'route' => 'subscription'],
                            ['id' => 'pos_devices', 'label' => 'Devices & Print Bridge', 'icon' => 'print', 'route' => 'devices'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
