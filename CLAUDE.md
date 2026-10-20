# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this repository is

A boilerplate for admin/HRM-style apps that new projects are built on. It is two separate projects in one tree:

- **Backend** (repo root): Laravel 13 JSON API secured with Passport. It serves no UI except `welcome.blade.php`.
- **Frontend** (`resources/js/frontend/`): a standalone Vuexy 9.2 SPA (Vue 3, Vuetify, Pinia). It has its own `package.json`, `node_modules`, `.env`, lint config and Docker/Bitbucket deploy files. The root `package.json` and `vite.config.js` are the stock Laravel/Tailwind setup and are **not** the admin UI.

Built-in modules: Authentication (email login, SSO, 2FA, login logs, password reset), Authorization (roles and permissions), Organization (company, branch, department, team, designation), Employee, and Configuration (gender).

## Commands

Backend (run from repo root):

```bash
php artisan serve --port=8002              # frontend/.env points VITE_API_BASE_URL at 127.0.0.1:8002/api/v1
php artisan migrate --seed                 # DatabaseSeeder: AccessSeeder, UserSeeder, GenderSeeder
php artisan passport:client --personal     # needed once: login issues tokens via $user->createToken()
php artisan test --compact                                   # all tests
php artisan test --compact tests/Feature/Configaration/GenderTest.php
php artisan test --compact --filter="can create a new gender"
vendor/bin/pint --dirty --format agent
php artisan make:crud Configaration/Gender --path=Configaration   # module scaffolder, see below
```

Local dev uses MySQL (`.env`). Tests run on in-memory SQLite (`phpunit.xml`), so migrations and queries must work on both.

`composer install` pulls `cbg/cit-sso` from a private Bitbucket VCS repo, which needs SSH access.

Frontend (run from `resources/js/frontend/`, Node per `.nvmrc`; install with npm, which uses `package-lock.json`):

```bash
npm install          # postinstall builds iconify icons and runs msw init
npm run dev          # vite on 0.0.0.0:3000
npm run build
npm run lint         # eslint --fix
```

## Backend architecture

### Routing

`routes/api.php` is mounted at `/api/v1` from `bootstrap/app.php` (the `then:` callback), not by Laravel's default api routing.

- Public routes: login, SSO, forgot/reset password, 2FA challenge.
- Everything else sits inside `Route::middleware(['auth:api', 'admin'])`. `admin` is `AuthMiddleware`: it requires an active user and revokes the token of an inactive one.
- Inside that group, routes are grouped by prefix (`organization`, `employee`, `configuration`).
- Route names have no prefix (`gender.index`, `company.active`). Tests call `route()` with these names.

### Layering

Every domain folder is mirrored across all layers:

- `app/Http/Controllers/v1/<Domain>`
- `app/Services/<Domain>`
- `app/Http/Requests/<Domain>`
- `app/Http/Resources/<Domain>`
- `app/Models/<Domain>`
- `database/factories/<Domain>`
- `tests/Feature/<Domain>`

The domain folder `Configaration` is misspelled. Keep using that spelling in PHP namespaces; the URL prefix is `configuration`.

`app/Models/Configaration/Gender.php` is the smallest complete module. Copy its shape:

- **Controller** is thin and gets its service through the constructor. `index` returns `XResource::collection($paginator)`, which uses Laravel's raw `data/links/meta` shape. Every other action returns `successResponse($data, $message, $code)`, which produces `{status, message, data}`. Both helpers live in `app/Helpers/apiResponseHelper.php`.
- **Service** is a `final` class holding all Eloquent logic. Method names follow the pattern `getAllX`, `storeX`, `showX`, `updateX`, `destroyX`, `getAllActiveX`.
  - Each module has a `GET active/<plural>` endpoint that returns `id,name` for dropdowns.
  - Lists use `->dataFilter($request->all())`, a model scope that reads keys such as `search_data`, `is_active`, `company_id` and `branch_id`.
  - Pagination uses `->paginate($data['paginate'] ?? config('app.paginate'))`.
- **Model**: `$guarded = ['id']`, a `casts()` method, and traits from `app/Traits`:
  - `TracksUserActions` fills `created_by`/`updated_by` from the API user and adds `createdBy`/`updatedBy` relations. Services eager-load them as `'createdBy:id,name,image,email'`.
  - `TracksEmployeeActions` does the same with employee IDs.
  - `HasActiveScope` adds an `active()` scope.
- **Errors**: throw `App\Exceptions\ApiException($message, $status)` for business errors. `ExceptionHandler::handle` turns exceptions into JSON:
  - validation errors: 422 with `errors`
  - `ModelNotFoundException`: 404
  - other errors with debug off: a generic 500, reported to Sentry and the `slack` log channel

Global helper functions live in `app/Helpers/*.php` and are autoloaded through `composer.json` → `autoload.files`. A new helper file must be added there, followed by `composer dump-autoload`.

### Permissions (RBAC)

- Permissions have slugs like `<module>.access|create|edit|destroy`, grouped by `PermissionGroup`, and are defined in `database/seeders/PermissionSeeder.php`.
- Each user has one `role_id`. The `assign_role` table controls which roles a role may assign.
- Route middleware `permission:<module>` (`PermissionMiddleware`) builds the slug from the HTTP method: GET → `.access`, POST → `.create`, PUT/PATCH → `.edit`, DELETE → `.destroy`. A custom POST route under `permission:gender`, such as `rearrange`, therefore requires `gender.create`.
- `User::check($slug)` reads `getMyPermissions($roleId)`, which is cached **forever** under `role:{id}:permissions`. When role permissions change, clear it by passing `$isClear = true`.
- All helpers in `app/Helpers/accessHelper.php` cache with `rememberForever`.

### Data scoping (multi-company / branch)

On top of the CRUD permissions there are "see everything" slugs: `all.company.access`, `all.branch.access`, `all.department.access` and `all.team.access`. Users without them are limited to:

- companies and branches listed in `user_company_scopes` and `user_branch_scopes`
- departments and teams where their employee is an active superior (`department_superiors`, `team_superiors`)

This is enforced in three places:

- **Global scopes** from the traits `CompanyAccessScope`, `BranchAccessScope` and `CompanyBranchAccessScope`, named `'company'` and `'branch'`. Relations that cross scopes call `->withoutGlobalScope('company')`.
  - These scopes call `auth('api')->user()->check(...)` directly. Querying such models with no authenticated API user (console, queue, seeders) breaks unless you remove the scopes.
- **Guard helpers** that throw a 403 `ApiException`: `isCompanyAccessible`, `isBranchAccessible`, `isCompanyBranchAccessible`, `isDepartmentAccessible` and `isTeamAccessible`.
- **Custom `resolveRouteBinding` with an `accessible()` scope**, for example on `Department`.

### Authentication

- Passport `api` guard. Token lifetimes are set in `AppServiceProvider`.
- Email login: `AuthService::loginWithEmail`. If 2FA is enabled, it returns a challenge token cached for 5 minutes (`two_factor_challenge:`), which is redeemed at `/login/two-factor-challenge`. 2FA uses `pragmarx/google2fa`; secret and recovery codes are encrypted casts on `User`.
- SSO: web route `/login-process` redirects through the `SSO` facade from `cbg/cit-sso` (config in `config/citsso.php`). The SPA then posts to `/login-sso`.
- Every login is recorded in `login_logs` and tied to the token ID, so sessions can be revoked one at a time.
- `PUT employee/employee/{employee}` also passes through `employee.access` (`EmployeeCheckMiddleware`). That route expects an encrypted `token` request field `{uid, ti, id}`, issued as `access_token` in the employee show response and valid for 10 hours.

### Integration settings (third-party credentials)

Admins edit third-party credentials (SMTP, Zoom, Google Meet/Calendar, Slack alerts, CIT SSO) in the portal at Settings > Integrations, so nobody has to edit `.env`.

- `config/integrations.php` is the registry. Each group lists fields that map to a `config()` path, plus a type, `secret`, `required` and an optional `test`. Only paths listed there can be set from the UI.
- Saved values live encrypted in `integration_settings`. `IntegrationSettingService::apply()` runs on boot and before every queued job (`AppServiceProvider`) and writes them over `config()`. A field with no saved value keeps its `.env` value. Secrets are never returned to the browser, only a hint.
- To add an integration, add a group to the registry and keep reading its values with `config()`; no other code changes are needed. For a "Test connection" button, add a method to `IntegrationConnectionTester` and name it in the group's `test` key.
- Permissions: `integration.access` (view) and `integration.edit` (save and test).

### `make:crud` scaffolder

`app/Console/Commands/MakeCrudCommand.php` generates the following from `stubs/crud/*.stub`, in the layering above:

- model
- factory
- migration
- service
- request
- resource
- v1 controller
- Pest feature test

The `name` argument sets the model sub-namespace and `--path` sets the folder for the other layers.

It **appends** `apiResource` and `active/...` routes to the end of `routes/api.php`, outside the auth group and without permission middleware. After running it:

1. Move those routes into the right group and add `->middleware('permission:<module>')`.
2. Add the module's permissions to `PermissionSeeder`.
3. Fill in the migration, request rules, resource fields and `dataFilter`.

### Tests

Feature tests are written in Pest. `RefreshDatabase` is applied per file (`uses(RefreshDatabase::class)`), not globally in `tests/Pest.php`.

The standard `beforeEach` (see `tests/Feature/Configaration/GenderTest.php`):

1. seed `PermissionSeeder`
2. `createUser()` (helper in `tests/Pest.php`; `UserFactory` creates a role)
3. sync all permissions to the user's role
4. `cache()->forget("role:{id}:permissions")`
5. `Passport::actingAs($user)`

## Frontend architecture (`resources/js/frontend/src`)

- **Auto-imports** (`vite.config.js`): Vue, Pinia, VueUse, the router and everything exported from `@core/utils`, `@core/composable`, `composables` and `utils` are global. Code calls `$api`, `succesAlert` and `buildQueryParamString` without importing them. Components in `src/components` and `src/@core/components` are auto-registered.
- **Routing**: file-based routes from `src/pages` (unplugin-vue-router). Pages declare `definePage({ meta: { requiresAuth: true, title } })`. The guard in `src/plugins/1.router/index.js` redirects to `/login` when there is no `accessToken` cookie and calls `authStore.authCheck`.
- **Module pattern**, using gender as the template:
  - Page: `pages/configuration/gender/index.vue`. It is thin and only renders when the user has `access` permission.
  - Views: `views/pages/configuration/gender/GenderList.vue` and `GenderForm.vue` (the form is a dialog).
  - Pinia store: `store/features/configuration/Gender.js`.
  - Stores build on `@core/utils/api/ApiCrud.js` (search state, `all()` with refetch rules for store/update/delete, SweetAlert confirm before delete) and `Form.js`/`Errors.js` (post/put/edit, Laravel 422 errors, success messages).
- **HTTP**: `$api` is ofetch (`src/utils/api.js`) and `useApi` is VueUse fetch (`src/composables/useApi.js`). Both send `Authorization: Bearer <accessToken cookie>` to `VITE_API_BASE_URL`. Auth state lives in `src/store/Auth.js` (cookies `userData` and `accessToken`).
- **Permissions**: `src/store/Permission.js` loads `GET /permissions` and maps slugs onto a **hardcoded** per-module `{access, create, edit, delete}` object, where `.destroy` becomes `delete`. A new module must be added there in both the initial state and the mapping. Items in `src/navigation/vertical/index.js` take a `permission` key (a string or an array of module names), which `layouts/components/DefaultLayoutWithVerticalNav.vue` filters on.

## Adding a new module end-to-end

1. `make:crud`, then fix the generated routes and add permissions to `PermissionSeeder`.
2. Fill in the migration, model scopes, request, resource and service.
3. Write the feature test.
4. In the frontend, add a store in `store/features/<domain>/`, List/Form views, an `index.vue` page, a nav item and an entry in `Permission.js`.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.4
- laravel/framework (LARAVEL) - v13
- laravel/passport (PASSPORT) - v13
- laravel/prompts (PROMPTS) - v0
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- pestphp/pest (PEST) - v4
- phpunit/phpunit (PHPUNIT) - v12
- tailwindcss (TAILWINDCSS) - v4

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

## Pest

- This project uses Pest for testing. Create tests: `php artisan make:test --pest {name}`.
- The `{name}` argument should not include the test suite directory. Use `php artisan make:test --pest SomeFeatureTest` instead of `php artisan make:test --pest Feature/SomeFeatureTest`.
- Run tests: `php artisan test --compact` or filter: `php artisan test --compact --filter=testName`.
- Do NOT delete tests without approval.

</laravel-boost-guidelines>
