# Consra — Multi-Tenant Construction ERP (Foundation)

Core multi-tenant foundation for a Construction ERP built with **Laravel 11**, **PostgreSQL**, **Vue 3 (Inertia)**, and **Filament v3**, with versioned REST APIs for web and future Flutter mobile clients.

---

## Stack

- **Backend**: Laravel 11 (PHP 8.3+), Sanctum, Spatie Laravel Permission (team-scoped)
- **Database**: PostgreSQL (SQLite `:memory:` for fast isolated tests)
- **Admin Panel**: Filament v3 (`/admin`, tenant-scoped by `Company`)
- **Frontend**: Inertia.js + Vue 3
- **Testing**: Pest v3

---

## Core Architecture & Conventions

### 1. Multi-Tenancy (`company_id` Scoping)

- Every tenant-owned model uses `App\Models\Concerns\BelongsToCompany`, which registers `App\Models\Scopes\CompanyScope`.
- `App\Support\Tenancy\TenantContext` (registered as a singleton) holds the active `company_id` and synchronizes Spatie's `PermissionRegistrar::setPermissionsTeamId($companyId)`.
- On `creating`, `BelongsToCompany` automatically populates `company_id` from `TenantContext`.
- **API Requests**: `App\Http\Middleware\SetTenantContext` (`tenant` alias) resolves the company from the authenticated user's `company_id` or `X-Company-ID` header (after verifying membership in `company_user`). Unauthorized `X-Company-ID` returns `403 TENANT_ACCESS_DENIED`.
- **Filament**: `AdminPanelProvider` uses `->tenant(Company::class, slugAttribute: 'slug')` with `ApplyFilamentTenantContext` middleware.
- **Policies**: Every policy uses `App\Policies\Concerns\ChecksTenantAndPermission` to verify both `company_id` ownership and Spatie permission.
- **Rule**: Never call `withoutCompanyScope()` in user-facing controllers or services.

### 2. Company Settings, Multi-Currency, Tax Rates & Ethiopian Calendar

- `Company` automatically provisions a `CompanySetting` and base `ETB` `Currency` on creation:
  - Default currency: `ETB` (multi-currency supported via `currencies` table with `exchange_rate_to_base`).
  - Default fiscal year: `fiscal_year_start_month = 7`, `fiscal_year_start_day = 8` (Hamle 1 / July 8). Use `$companySetting->fiscalYearWindow()`.
  - Calendar display: `gregorian`, `ethiopian`, or `both` (default `both`).
- **Ethiopian Calendar**: `App\Support\Date\EthiopianDate` provides exact JDN-based Gregorian ↔ Ethiopian conversion, Amharic/English month names, and `dualDisplay()`.
  - Carbon macros registered in `AppServiceProvider`: `$date->toEthiopian()` and `$date->formatDual()`.

### 3. Auth, Roles & Permissions

- Uses `spatie/laravel-permission` with `'teams' => true` and `'team_foreign_key' => 'company_id'`.
- Roles are scoped per company via `Database\Seeders\RolesAndPermissionsSeeder::seedForCompany($company)`.
- **Seeded Roles**:
  - `Owner` (full company access)
  - `Project Manager`
  - `Site Engineer`
  - `Foreman`
  - `Quantity Surveyor`
  - `Accountant`
  - `Procurement Officer`
  - `Storekeeper`
  - `HR`
  - `Client` (strictly read-only portal access)

### 4. Audit Logging, Soft Deletes, Attachments & Comments

- **Audit Log**: Apply `App\Models\Concerns\Auditable` to every domain model. Records `created`, `updated`, `deleted`, `restored`, and `force_deleted` events to `audit_logs` with `company_id`, `user_id` (who), `auditable_type`/`auditable_id` (what), `created_at` (when), `old_values`, `new_values`, `ip_address`, `user_agent`, and `url`.
- **Soft Deletes**: Enabled across core models (`Company`, `User`, `CompanySetting`, `Currency`, `TaxRate`, `Attachment`, `Comment`, `ApprovalWorkflow`, `ApprovalRequest`, `DummyExpense`).
- **Attachments**: Apply `App\Models\Concerns\HasAttachments` for polymorphic file uploads (`$model->attachFile($uploadedFile, $collection)`).
- **Comments & Activity Feed**: Apply `App\Models\Concerns\HasComments` for threaded comments (`$model->addComment(...)`) and activity entries (`$model->logActivity(...)`).

### 5. Reusable Approval Workflow Engine

Any model implementing `App\Contracts\Approvable` and using `App\Models\Concerns\HasApprovals` can participate in configurable multi-step approvals:

1. Define an `ApprovalWorkflow` for the `approvable_type` (e.g., `DummyExpense::class`).
2. Add ordered `ApprovalWorkflowStep` records with `role_name`, optional `min_amount` / `max_amount` thresholds, and `allow_self_approval`.
3. Submit a record: `$expense->submitForApproval($user)`.
4. Act on steps via `App\Services\ApprovalService` (`approve`, `reject`, `cancel`) or `/api/v1/approvals/{id}/approve|reject|cancel`.
5. Lifecycle hooks (`onApprovalSubmitted`, `onApprovalCompleted`, `onApprovalRejected`, `onApprovalCancelled`) automatically update the target model.

### 6. API v1 Conventions

- Base prefix: `/api/v1` (`routes/api.php`).
- All endpoints validate input via `FormRequest` classes (`app/Http/Requests/Api/V1/`), serialize via `JsonResource` (`app/Http/Resources/`), and return responses via `App\Support\Api\ApiResponse`.
- **Success Envelope**:
  ```json
  {
    "success": true,
    "message": "OK",
    "data": {},
    "meta": { "current_page": 1, "last_page": 1, "per_page": 25, "total": 1 }
  }
  ```
- **Error Envelope** (handled globally in `bootstrap/app.php` for `/api/*`):
  ```json
  {
    "success": false,
    "message": "The given data was invalid.",
    "code": "VALIDATION_ERROR",
    "errors": {}
  }
  ```

---

## Setup & Testing

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
```

Run the Pest test suite:

```bash
./vendor/bin/pest
```

### Demo Seeded Accounts (`password` for all)

- `owner@abyssinia.test` (Company A — Owner)
- `pm@abyssinia.test` (Company A — Project Manager)
- `accountant@abyssinia.test` (Company A — Accountant)
- `client@abyssinia.test` (Company A — Client, read-only)
- `owner@nile.test` (Company B — Owner)
