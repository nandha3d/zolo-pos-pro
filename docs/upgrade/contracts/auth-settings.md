# A03 Contract — Authentication, Tenant/Outlet Context, RBAC & Settings

## Authentication Endpoints
- `POST /api/v1/auth/login` (and legacy web `POST /Authentication/loginCheck`):
  - Accepts `{email_address, password, login_type=1, device_name?}` OR `{login_pin, login_type=2, device_name?}`.
  - Legacy MD5 passwords and plaintext 4-digit PINs are verified once in `LegacyPasswordAdapter` and automatically rehashed to Argon2id.
  - Rate-limited (10/min per IP+identifier -> `429`), uniform `401` (`{"message":"Invalid credentials."}`) on bad credentials.
  - Returns `{message, token?, user: {id, full_name, email_address, role, designation, company_id, outlet_id, assigned_outlets, language}, settings}`.
- `POST /api/v1/auth/waiter-login-check` / `POST /waiter-login-check`
- `POST /api/v1/auth/logout` / `POST /Authentication/logOut` / `POST /online_order_logout`
- `GET /api/v1/auth/me`
- `POST /api/v1/auth/select-outlet` (`{outlet_id}` verified against `RbacService::canAccessOutlet`)
- `POST /api/v1/auth/change-password`, `POST /api/v1/auth/change-pin`
- `POST /api/v1/auth/forgot-password/request` & `/complete` (plus `/forgot-password-step-one`, `/forgot-password-step-final`)
- `GET|POST /api/v1/saas/singup` & `GET|POST /singup`, `GET /plan`

## Tenant & Outlet Headers
Authenticated requests may pass `X-Company-Id` (allowed only for Super Admin; rejected with `403` otherwise) and `X-Outlet-Id` (validated against `tbl_users.outlets` and company ownership).

## Protected Management Endpoints
- `/api/v1/users` (`GET, POST, PUT /{id}, POST /{id}/activate, POST /{id}/deactivate, DELETE /{id}`)
- `/api/v1/roles` (`GET, POST, PUT /{id}, DELETE /{id}`)
- `/api/v1/outlets`, `/api/v1/counters`, `/api/v1/areas`, `/api/v1/tables`, `/api/v1/printers`
- `/api/v1/settings` (`GET, PUT`), `/api/v1/settings/tax` (`PUT`), `/api/v1/settings/white-label` (`PUT`), `/api/v1/plugins` (`GET`)
