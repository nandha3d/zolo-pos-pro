# A05 Contract — Catalog, Inventory, Procurement & Operations

## Endpoints (All Sanctum + Tenant/Outlet + RBAC Protected)
- Catalog: `/api/v1/catalog/categories`, `/api/v1/catalog/menus`, `PUT /api/v1/catalog/menus/{menuId}/recipe`, `/api/v1/catalog/ingredients`, `POST /api/v1/catalog/ingredients/import`, `/api/v1/catalog/modifiers`, `/api/v1/catalog/units`, `/api/v1/catalog/promotions`, `/api/v1/catalog/delivery-partners`, `/api/v1/catalog/payment-methods`
- Inventory & Procurement: `GET /api/v1/inventory`, `POST /api/v1/inventory/purchases`, `POST /api/v1/inventory/productions`, `POST /api/v1/inventory/transfers`, `POST /api/v1/inventory/transfers/{transferId}/receive`, `POST /api/v1/inventory/wastes`, `POST /api/v1/inventory/adjustments`
- Operations & Finance: `/api/v1/finance/customers`, `POST /api/v1/finance/customer-due-receives`, `/api/v1/finance/suppliers`, `POST /api/v1/finance/supplier-payments`, `POST /api/v1/finance/expenses`, `POST /api/v1/attendance/punch`, `/api/v1/finance/currencies`
