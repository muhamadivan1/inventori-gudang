# Panduan Upload ke GitHub

Panduan ini berisi **158 commit kecil** (umumnya satu file per commit) dengan format [Conventional Commits](https://www.conventionalcommits.org/id/v1.0.0/), disusun berurutan seperti riwayat proyek nyata: fondasi Laravel, skema database, model, service stok, controller, tes, frontend, mode demo, CI/Docker, lalu dokumentasi. Semuanya ada dalam **satu blok** yang bisa disalin sekaligus, dari `git init` sampai push dan tag rilis `v1.0.0`.

## 1. Persiapan (sekali saja)

1. Pastikan Git sudah terpasang: `git --version`.
2. Atur identitas Git bila belum pernah:

    ```bash
    git config --global user.name "Muhamad Ivan Fadilah"
    git config --global user.email "email-anda@contoh.com"
    ```

3. Buat repository **kosong** di GitHub bernama `inventori-gudang` (akun `muhamadivan1`). **Jangan** centang opsi menambah README, .gitignore, atau license karena semuanya sudah ada di proyek.
4. Ekstrak ZIP, lalu buka terminal **di dalam folder `inventori-gudang`**. Di Windows disarankan memakai **Git Bash** (klik kanan di folder → _Open Git Bash here_).
5. Pastikan **tidak ada** folder `.git` di dalamnya (ZIP ini memang tidak menyertakannya). Bila Anda sudah menjalankan `composer install`, `npm ci`, atau membuat `.env`, tidak masalah: `vendor/`, `node_modules/`, `.env`, dan hasil build sudah diabaikan oleh `.gitignore`.

## 2. Salin dan Jalankan Blok Ini

```bash
git init
git branch -M main

git add artisan public/index.php public/.htaccess public/robots.txt bootstrap/app.php bootstrap/providers.php bootstrap/cache/.gitignore app/Http/Controllers/Controller.php
git commit -m "chore: bootstrap laravel 13 application" -m "Fresh Laravel skeleton: artisan entry point, front controller and service providers."

git add composer.json composer.lock
git commit -m "chore: add composer dependencies" -m "Laravel 13, Inertia Laravel v3 and Ziggy. Pest 4, Pint and Faker for development."

git add .editorconfig .gitattributes .gitignore
git commit -m "chore: add editor and git settings"

git add .env.example
git commit -m "chore: add environment example"

git add storage/app/.gitignore storage/app/private/.gitignore storage/app/public/.gitignore storage/framework/.gitignore storage/framework/cache/.gitignore storage/framework/cache/data/.gitignore storage/framework/cache/locks/.gitignore storage/framework/sessions/.gitignore storage/framework/testing/.gitignore storage/framework/views/.gitignore storage/logs/.gitignore database/.gitignore
git commit -m "chore: add storage directory placeholders"

git add config/app.php
git commit -m "chore(config): set Asia/Jakarta timezone and Indonesian locale"

git add config/auth.php config/cache.php config/database.php config/filesystems.php config/logging.php config/mail.php config/queue.php config/services.php config/session.php
git commit -m "chore(config): add framework configuration files"

git add config/inventory.php
git commit -m "feat(config): add inventory settings"

git add lang/id/validation.php
git commit -m "feat(i18n): add Indonesian validation messages"

git add lang/id/auth.php lang/id/pagination.php
git commit -m "feat(i18n): add Indonesian auth and pagination messages"

git add database/migrations/0001_01_01_000000_create_users_table.php
git commit -m "feat(db): add users table with role and active flag"

git add database/migrations/0001_01_01_000001_create_cache_table.php database/migrations/0001_01_01_000002_create_jobs_table.php
git commit -m "chore(db): add cache and jobs tables"

git add database/migrations/2026_12_20_000001_create_notifications_table.php
git commit -m "feat(db): add notifications table"

git add database/migrations/2026_12_21_000010_create_inventory_tables.php
git commit -m "feat(db): add inventory schema" -m "Warehouses, products, per-warehouse stock balances, purchase orders, goods receipts, issues, transfers, stock counts and an append-only stock ledger."

git add app/Enums/Role.php
git commit -m "feat: add role enum"

git add app/Enums/PurchaseOrderStatus.php
git commit -m "feat: model purchase order status as a state machine"

git add app/Enums/OpnameStatus.php
git commit -m "feat: add stock opname status enum"

git add app/Enums/MovementType.php
git commit -m "feat: add stock movement type enum"

git add app/Models/User.php
git commit -m "feat(models): add user model with role helpers"

git add app/Models/Warehouse.php
git commit -m "feat(models): add warehouse model"

git add app/Models/Category.php
git commit -m "feat(models): add category model"

git add app/Models/Supplier.php
git commit -m "feat(models): add supplier model"

git add app/Models/Product.php
git commit -m "feat(models): add product model with stock scopes" -m "Total stock subquery, low-stock scope and reorder suggestion."

git add app/Models/Stock.php
git commit -m "feat(models): add stock balance model"

git add app/Models/StockMovement.php
git commit -m "feat(models): add append-only stock movement model"

git add app/Models/PurchaseOrder.php
git commit -m "feat(models): add purchase order model"

git add app/Models/PurchaseOrderItem.php
git commit -m "feat(models): add purchase order item model"

git add app/Models/GoodsReceipt.php app/Models/GoodsReceiptItem.php
git commit -m "feat(models): add goods receipt models"

git add app/Models/StockIssue.php app/Models/StockIssueItem.php
git commit -m "feat(models): add stock issue models"

git add app/Models/StockTransfer.php app/Models/StockTransferItem.php
git commit -m "feat(models): add stock transfer models"

git add app/Models/StockOpname.php app/Models/StockOpnameItem.php
git commit -m "feat(models): add stock opname models"

git add app/Support/DocumentNumber.php
git commit -m "feat: add monthly document number generator"

git add app/Notifications/InventoryNotification.php
git commit -m "feat: add inventory notification"

git add app/Services/StockService.php
git commit -m "feat: add stock service as the single entry point for stock changes" -m "Locks product then stock rows, rejects negative stock, updates moving average cost and writes every change to the stock ledger."

git add app/Services/PurchaseOrderService.php
git commit -m "feat: add purchase order service" -m "Draft, submit, approve, reject, cancel and partial receipts. Creators cannot approve their own orders."

git add app/Services/StockDocumentService.php
git commit -m "feat: add stock issue and transfer service"

git add app/Services/StockOpnameService.php
git commit -m "feat: add stock opname service" -m "Count, submit and post differences against the stock at posting time."

git add app/Policies/PurchaseOrderPolicy.php
git commit -m "feat(auth): add purchase order policy"

git add app/Policies/StockOpnamePolicy.php
git commit -m "feat(auth): add stock opname policy"

git add app/Http/Middleware/EnsureRole.php
git commit -m "feat(auth): add role middleware"

git add app/Http/Middleware/HandleInertiaRequests.php
git commit -m "feat: share user, notifications and flash messages with inertia"

git add app/Providers/AppServiceProvider.php
git commit -m "feat: register gates, morph map and strict eloquent mode"

git add app/Support/Options.php
git commit -m "feat: add dropdown option helpers"

git add app/Http/Requests/ProductRequest.php
git commit -m "feat: add product form request"

git add app/Http/Requests/SupplierRequest.php
git commit -m "feat: add supplier form request"

git add app/Http/Requests/PurchaseOrderRequest.php
git commit -m "feat: add purchase order form request"

git add app/Http/Requests/StockDocumentRequest.php
git commit -m "feat: add stock document form request"

git add app/Http/Requests/UserRequest.php
git commit -m "feat: add user form request"

git add app/Http/Controllers/Auth/LoginController.php
git commit -m "feat(auth): add rate limited login and logout"

git add app/Http/Controllers/ProfileController.php
git commit -m "feat: add profile and password change"

git add app/Http/Controllers/DashboardController.php
git commit -m "feat: add role based dashboard"

git add app/Http/Controllers/ProductController.php
git commit -m "feat(products): add product list, detail and stock card"

git add app/Http/Controllers/SupplierController.php
git commit -m "feat(suppliers): add supplier management"

git add app/Http/Controllers/PurchaseOrderController.php
git commit -m "feat(purchasing): add purchase order controller"

git add app/Http/Controllers/StockIssueController.php
git commit -m "feat(warehouse): add stock issue controller"

git add app/Http/Controllers/StockTransferController.php
git commit -m "feat(warehouse): add stock transfer controller"

git add app/Http/Controllers/StockOpnameController.php
git commit -m "feat(warehouse): add stock opname controller"

git add app/Http/Controllers/NotificationController.php
git commit -m "feat: add notification inbox"

git add app/Http/Controllers/ReportController.php
git commit -m "feat(reports): add inventory reports and csv exports" -m "Valuation by category, movement summary and top issued items. CSV cells are guarded against formula injection."

git add app/Http/Controllers/Admin/UserController.php
git commit -m "feat(admin): add user management"

git add app/Http/Controllers/Admin/WarehouseController.php
git commit -m "feat(admin): add warehouse management"

git add app/Http/Controllers/Admin/CategoryController.php
git commit -m "feat(admin): add category management"

git add routes/web.php
git commit -m "feat: add web routes"

git add app/Console/Commands/RemindOverduePurchaseOrders.php routes/console.php
git commit -m "feat: remind buyers about overdue purchase orders every weekday"

git add database/factories/UserFactory.php database/factories/SupplierFactory.php database/factories/ProductFactory.php
git commit -m "feat(db): add model factories"

git add database/seeders/DatabaseSeeder.php
git commit -m "feat(db): add seeder that replays 60 days of operations" -m "Uses the same services as the app so stock ledger, average cost and notifications stay consistent. Randomness is seeded and deterministic."

git add phpunit.xml tests/Pest.php tests/TestCase.php
git commit -m "test: configure pest with mysql and stock helpers"

git add tests/Unit/PurchaseOrderStatusTest.php
git commit -m "test: cover purchase order status rules"

git add tests/Unit/ProductReorderTest.php
git commit -m "test: cover reorder suggestion formula"

git add tests/Feature/StockServiceTest.php
git commit -m "test: cover stock service and ledger consistency"

git add tests/Feature/PurchaseOrderFlowTest.php
git commit -m "test: cover the purchase order flow"

git add tests/Feature/StockDocumentTest.php
git commit -m "test: cover stock issues and transfers"

git add tests/Feature/StockOpnameTest.php
git commit -m "test: cover stock opname"

git add tests/Feature/AccessControlTest.php
git commit -m "test: cover role based access control"

git add tests/Feature/AdminTest.php
git commit -m "test: cover admin features"

git add tests/Feature/DashboardAndReportTest.php
git commit -m "test: cover dashboard, reports and reminders"

git add tests/Feature/AuthTest.php
git commit -m "test: cover login, lockout and password change"

git add package.json package-lock.json .npmrc
git commit -m "chore(frontend): add npm dependencies"

git add vite.config.ts tsconfig.json
git commit -m "chore(frontend): configure vite and typescript"

git add eslint.config.js .prettierrc.json .prettierignore
git commit -m "chore(frontend): configure eslint and prettier"

git add resources/css/app.css
git commit -m "feat(ui): add tailwind theme"

git add resources/views/app.blade.php public/favicon.svg
git commit -m "feat(ui): add inertia root view and favicon"

git add resources/js/app.ts resources/js/ziggy.d.ts
git commit -m "feat(ui): bootstrap inertia vue app with ziggy"

git add resources/js/types/index.ts
git commit -m "feat(ui): add shared types"

git add resources/js/lib/format.ts
git commit -m "feat(ui): add rupiah, number and date formatters"

git add resources/js/components/Card.vue resources/js/components/StatCard.vue
git commit -m "feat(ui): add card and stat card components"

git add resources/js/components/PageHeader.vue
git commit -m "feat(ui): add page header component"

git add resources/js/components/Avatar.vue resources/js/components/EmptyState.vue
git commit -m "feat(ui): add avatar and empty state components"

git add resources/js/components/FormField.vue resources/js/components/Modal.vue
git commit -m "feat(ui): add form field and modal components"

git add resources/js/components/Pagination.vue
git commit -m "feat(ui): add pagination component"

git add resources/js/components/StatusBadge.vue
git commit -m "feat(ui): add status badge component"

git add resources/js/components/StockLevel.vue
git commit -m "feat(ui): add stock level indicator"

git add resources/js/components/LineItemsEditor.vue
git commit -m "feat(ui): add line items editor for documents" -m "Shared by purchase orders, issues and transfers, with subtotals and stock warnings."

git add resources/js/layouts/AppLayout.vue
git commit -m "feat(ui): add app layout with role based menu"

git add resources/js/pages/Auth/Login.vue
git commit -m "feat(ui): add login page"

git add resources/js/pages/Error.vue
git commit -m "feat(ui): add error page"

git add resources/js/pages/Dashboard.vue
git commit -m "feat(ui): add dashboard page"

git add resources/js/pages/Products/Index.vue
git commit -m "feat(ui): add product list page"

git add resources/js/pages/Products/Form.vue
git commit -m "feat(ui): add product form page"

git add resources/js/pages/Products/Show.vue
git commit -m "feat(ui): add product detail page with stock card"

git add resources/js/pages/Suppliers/Index.vue
git commit -m "feat(ui): add supplier page"

git add resources/js/pages/PurchaseOrders/Index.vue
git commit -m "feat(ui): add purchase order list page"

git add resources/js/pages/PurchaseOrders/Form.vue
git commit -m "feat(ui): add purchase order form with low stock suggestions"

git add resources/js/pages/PurchaseOrders/Show.vue
git commit -m "feat(ui): add purchase order detail page with approval and receiving"

git add resources/js/pages/Issues/Index.vue resources/js/pages/Issues/Form.vue resources/js/pages/Issues/Show.vue
git commit -m "feat(ui): add stock issue pages"

git add resources/js/pages/Transfers/Index.vue resources/js/pages/Transfers/Form.vue resources/js/pages/Transfers/Show.vue
git commit -m "feat(ui): add stock transfer pages"

git add resources/js/pages/Opnames/Index.vue
git commit -m "feat(ui): add stock opname list page"

git add resources/js/pages/Opnames/Show.vue
git commit -m "feat(ui): add stock opname counting sheet"

git add resources/js/pages/Reports/Index.vue
git commit -m "feat(ui): add reports page"

git add resources/js/pages/Notifications/Index.vue
git commit -m "feat(ui): add notifications page"

git add resources/js/pages/Profile/Edit.vue
git commit -m "feat(ui): add profile page"

git add resources/js/pages/Admin/Users.vue
git commit -m "feat(ui): add user admin page"

git add resources/js/pages/Admin/Warehouses.vue
git commit -m "feat(ui): add warehouse admin page"

git add resources/js/pages/Admin/Categories.vue
git commit -m "feat(ui): add category admin page"

git add vitest.config.ts
git commit -m "test(ui): configure vitest"

git add resources/js/__tests__/format.test.ts
git commit -m "test(ui): cover formatters"

git add resources/js/__tests__/components.test.ts
git commit -m "test(ui): cover badges and line items editor"

git add playwright.config.ts e2e/global-setup.ts e2e/helpers.ts
git commit -m "test(e2e): configure playwright"

git add e2e/purchase-flow.spec.ts
git commit -m "test(e2e): cover purchase order and stock issue flows"

git add e2e/access.spec.ts
git commit -m "test(e2e): cover access and reports"

git add app/Console/Commands/ExportDemoSnapshot.php
git commit -m "feat(demo): add snapshot export command"

git add resources/js/demo/types.ts
git commit -m "feat(demo): add in-memory table types"

git add resources/js/demo/domain.ts
git commit -m "feat(demo): port inventory rules to typescript"

git add resources/js/demo/server.ts
git commit -m "feat(demo): add in-browser server mirroring the laravel controllers"

git add resources/js/demo/snapshot.json
git commit -m "feat(demo): add demo data snapshot"

git add resources/js/demo/ziggy.js resources/js/demo/ziggy.d.ts
git commit -m "feat(demo): add route list for ziggy"

git add resources/js/demo/install.ts resources/js/demo/main.ts
git commit -m "feat(demo): plug the demo server into inertia"

git add resources/js/demo/DemoBar.vue
git commit -m "feat(demo): add demo bar to switch roles and reset data"

git add vite.demo.config.ts demo/index.html demo/fix-encoding.mjs
git commit -m "build(demo): bundle the demo into a single html file"

git add resources/js/__tests__/demo-domain.test.ts
git commit -m "test(demo): check the typescript rules against the php behaviour"

git add .github/workflows/ci.yml
git commit -m "ci: add lint and test pipeline with mysql"

git add .github/workflows/demo-pages.yml
git commit -m "ci: publish the demo to github pages"

git add .github/dependabot.yml
git commit -m "ci: add dependabot"

git add .github/pull_request_template.md .github/ISSUE_TEMPLATE/bug_report.md .github/ISSUE_TEMPLATE/feature_request.md
git commit -m "chore: add pull request and issue templates"

git add Dockerfile .dockerignore
git commit -m "build: add docker image"

git add docker/nginx.conf docker/supervisord.conf docker/entrypoint.sh
git commit -m "build: add nginx, supervisor and entrypoint config"

git add docker-compose.yml
git commit -m "build: add docker compose with mysql"

git add docs/PRD.md
git commit -m "docs: add product requirements document"

git add docs/ARCHITECTURE.md
git commit -m "docs: add architecture overview"

git add docs/adr/0001-monolith-laravel-inertia.md
git commit -m "docs: add adr for laravel inertia monolith"

git add docs/adr/0002-harga-pokok-rata-rata-bergerak.md
git commit -m "docs: add adr for moving average costing"

git add docs/adr/0003-kartu-stok-dan-penguncian-baris.md
git commit -m "docs: add adr for stock ledger and row locking"

git add docs/adr/0004-mode-demo-tanpa-server.md
git commit -m "docs: add adr for serverless demo mode"

git add docs/DATABASE.md
git commit -m "docs: add database documentation"

git add docs/API.md
git commit -m "docs: add route reference"

git add docs/UML.md
git commit -m "docs: add uml diagrams"

git add docs/BPMN.md docs/bpmn/pengadaan-barang-to-be.bpmn docs/bpmn/pengadaan-barang-to-be.png
git commit -m "docs: add bpmn process models"

git add docs/TESTING.md
git commit -m "docs: add testing guide"

git add docs/SECURITY.md
git commit -m "docs: add security and internal controls"

git add docs/DEPLOYMENT.md
git commit -m "docs: add deployment guide"

git add docs/USER_GUIDE.md
git commit -m "docs: add user guide"

git add docs/INTERVIEW_GUIDE.md
git commit -m "docs: add interview guide"

git add docs/screenshots/01-login.png docs/screenshots/02-dashboard.png docs/screenshots/03-barang-stok.png docs/screenshots/04-kartu-stok.png docs/screenshots/05-po-persetujuan.png docs/screenshots/06-buat-po.png docs/screenshots/07-terima-barang.png docs/screenshots/08-stock-opname.png docs/screenshots/09-laporan.png docs/screenshots/10-mobile.png
git commit -m "docs: add screenshots"

git add README.md
git commit -m "docs: add readme"

git add CHANGELOG.md
git commit -m "docs: add changelog"

git add CONTRIBUTING.md
git commit -m "docs: add contributing guide"

git add LICENSE
git commit -m "chore: add mit license"

git add PANDUAN_GITHUB.md
git commit -m "docs: add github commit guide"

git remote add origin https://github.com/muhamadivan1/inventori-gudang.git
git push -u origin main
git tag -a v1.0.0 -m "Inventori Gudang v1.0.0"
git push origin v1.0.0
```

Saat `git push` pertama, GitHub akan meminta login. Gunakan login lewat browser yang muncul atau Personal Access Token sebagai password.

## 3. Setelah Push

1. **Aktifkan demo online**: buka **Settings → Pages → Build and deployment → Source: GitHub Actions**. Lalu buka tab **Actions**, pilih workflow **Demo (GitHub Pages)**, klik **Run workflow**. Setelah selesai, demo tersedia di `https://muhamadivan1.github.io/inventori-gudang/`.
2. Tab **Actions** juga menjalankan workflow **CI** (Pint, ESLint, Prettier, vue-tsc, Pest di MySQL, Vitest, Playwright). Pastikan hijau.
3. Isi bagian **About** repository: deskripsi singkat, tautan demo di atas, dan _topics_ seperti `laravel`, `vue`, `inertiajs`, `mysql`, `inventory-management`, `warehouse-management`, `purchase-order`, `pest`, `playwright`.
4. Buat **Release** dari tag `v1.0.0` dan salin isi `CHANGELOG.md` sebagai catatan rilis.
5. _Pin_ repository ini di profil GitHub agar mudah dilihat perekrut.

## 4. Ringkasan Commit

| No  | Pesan commit                                                           | Jumlah file |
| --- | ---------------------------------------------------------------------- | ----------- |
| 1   | `chore: bootstrap laravel 13 application`                              | 8           |
| 2   | `chore: add composer dependencies`                                     | 2           |
| 3   | `chore: add editor and git settings`                                   | 3           |
| 4   | `chore: add environment example`                                       | 1           |
| 5   | `chore: add storage directory placeholders`                            | 12          |
| 6   | `chore(config): set Asia/Jakarta timezone and Indonesian locale`       | 1           |
| 7   | `chore(config): add framework configuration files`                     | 9           |
| 8   | `feat(config): add inventory settings`                                 | 1           |
| 9   | `feat(i18n): add Indonesian validation messages`                       | 1           |
| 10  | `feat(i18n): add Indonesian auth and pagination messages`              | 2           |
| 11  | `feat(db): add users table with role and active flag`                  | 1           |
| 12  | `chore(db): add cache and jobs tables`                                 | 2           |
| 13  | `feat(db): add notifications table`                                    | 1           |
| 14  | `feat(db): add inventory schema`                                       | 1           |
| 15  | `feat: add role enum`                                                  | 1           |
| 16  | `feat: model purchase order status as a state machine`                 | 1           |
| 17  | `feat: add stock opname status enum`                                   | 1           |
| 18  | `feat: add stock movement type enum`                                   | 1           |
| 19  | `feat(models): add user model with role helpers`                       | 1           |
| 20  | `feat(models): add warehouse model`                                    | 1           |
| 21  | `feat(models): add category model`                                     | 1           |
| 22  | `feat(models): add supplier model`                                     | 1           |
| 23  | `feat(models): add product model with stock scopes`                    | 1           |
| 24  | `feat(models): add stock balance model`                                | 1           |
| 25  | `feat(models): add append-only stock movement model`                   | 1           |
| 26  | `feat(models): add purchase order model`                               | 1           |
| 27  | `feat(models): add purchase order item model`                          | 1           |
| 28  | `feat(models): add goods receipt models`                               | 2           |
| 29  | `feat(models): add stock issue models`                                 | 2           |
| 30  | `feat(models): add stock transfer models`                              | 2           |
| 31  | `feat(models): add stock opname models`                                | 2           |
| 32  | `feat: add monthly document number generator`                          | 1           |
| 33  | `feat: add inventory notification`                                     | 1           |
| 34  | `feat: add stock service as the single entry point for stock changes`  | 1           |
| 35  | `feat: add purchase order service`                                     | 1           |
| 36  | `feat: add stock issue and transfer service`                           | 1           |
| 37  | `feat: add stock opname service`                                       | 1           |
| 38  | `feat(auth): add purchase order policy`                                | 1           |
| 39  | `feat(auth): add stock opname policy`                                  | 1           |
| 40  | `feat(auth): add role middleware`                                      | 1           |
| 41  | `feat: share user, notifications and flash messages with inertia`      | 1           |
| 42  | `feat: register gates, morph map and strict eloquent mode`             | 1           |
| 43  | `feat: add dropdown option helpers`                                    | 1           |
| 44  | `feat: add product form request`                                       | 1           |
| 45  | `feat: add supplier form request`                                      | 1           |
| 46  | `feat: add purchase order form request`                                | 1           |
| 47  | `feat: add stock document form request`                                | 1           |
| 48  | `feat: add user form request`                                          | 1           |
| 49  | `feat(auth): add rate limited login and logout`                        | 1           |
| 50  | `feat: add profile and password change`                                | 1           |
| 51  | `feat: add role based dashboard`                                       | 1           |
| 52  | `feat(products): add product list, detail and stock card`              | 1           |
| 53  | `feat(suppliers): add supplier management`                             | 1           |
| 54  | `feat(purchasing): add purchase order controller`                      | 1           |
| 55  | `feat(warehouse): add stock issue controller`                          | 1           |
| 56  | `feat(warehouse): add stock transfer controller`                       | 1           |
| 57  | `feat(warehouse): add stock opname controller`                         | 1           |
| 58  | `feat: add notification inbox`                                         | 1           |
| 59  | `feat(reports): add inventory reports and csv exports`                 | 1           |
| 60  | `feat(admin): add user management`                                     | 1           |
| 61  | `feat(admin): add warehouse management`                                | 1           |
| 62  | `feat(admin): add category management`                                 | 1           |
| 63  | `feat: add web routes`                                                 | 1           |
| 64  | `feat: remind buyers about overdue purchase orders every weekday`      | 2           |
| 65  | `feat(db): add model factories`                                        | 3           |
| 66  | `feat(db): add seeder that replays 60 days of operations`              | 1           |
| 67  | `test: configure pest with mysql and stock helpers`                    | 3           |
| 68  | `test: cover purchase order status rules`                              | 1           |
| 69  | `test: cover reorder suggestion formula`                               | 1           |
| 70  | `test: cover stock service and ledger consistency`                     | 1           |
| 71  | `test: cover the purchase order flow`                                  | 1           |
| 72  | `test: cover stock issues and transfers`                               | 1           |
| 73  | `test: cover stock opname`                                             | 1           |
| 74  | `test: cover role based access control`                                | 1           |
| 75  | `test: cover admin features`                                           | 1           |
| 76  | `test: cover dashboard, reports and reminders`                         | 1           |
| 77  | `test: cover login, lockout and password change`                       | 1           |
| 78  | `chore(frontend): add npm dependencies`                                | 3           |
| 79  | `chore(frontend): configure vite and typescript`                       | 2           |
| 80  | `chore(frontend): configure eslint and prettier`                       | 3           |
| 81  | `feat(ui): add tailwind theme`                                         | 1           |
| 82  | `feat(ui): add inertia root view and favicon`                          | 2           |
| 83  | `feat(ui): bootstrap inertia vue app with ziggy`                       | 2           |
| 84  | `feat(ui): add shared types`                                           | 1           |
| 85  | `feat(ui): add rupiah, number and date formatters`                     | 1           |
| 86  | `feat(ui): add card and stat card components`                          | 2           |
| 87  | `feat(ui): add page header component`                                  | 1           |
| 88  | `feat(ui): add avatar and empty state components`                      | 2           |
| 89  | `feat(ui): add form field and modal components`                        | 2           |
| 90  | `feat(ui): add pagination component`                                   | 1           |
| 91  | `feat(ui): add status badge component`                                 | 1           |
| 92  | `feat(ui): add stock level indicator`                                  | 1           |
| 93  | `feat(ui): add line items editor for documents`                        | 1           |
| 94  | `feat(ui): add app layout with role based menu`                        | 1           |
| 95  | `feat(ui): add login page`                                             | 1           |
| 96  | `feat(ui): add error page`                                             | 1           |
| 97  | `feat(ui): add dashboard page`                                         | 1           |
| 98  | `feat(ui): add product list page`                                      | 1           |
| 99  | `feat(ui): add product form page`                                      | 1           |
| 100 | `feat(ui): add product detail page with stock card`                    | 1           |
| 101 | `feat(ui): add supplier page`                                          | 1           |
| 102 | `feat(ui): add purchase order list page`                               | 1           |
| 103 | `feat(ui): add purchase order form with low stock suggestions`         | 1           |
| 104 | `feat(ui): add purchase order detail page with approval and receiving` | 1           |
| 105 | `feat(ui): add stock issue pages`                                      | 3           |
| 106 | `feat(ui): add stock transfer pages`                                   | 3           |
| 107 | `feat(ui): add stock opname list page`                                 | 1           |
| 108 | `feat(ui): add stock opname counting sheet`                            | 1           |
| 109 | `feat(ui): add reports page`                                           | 1           |
| 110 | `feat(ui): add notifications page`                                     | 1           |
| 111 | `feat(ui): add profile page`                                           | 1           |
| 112 | `feat(ui): add user admin page`                                        | 1           |
| 113 | `feat(ui): add warehouse admin page`                                   | 1           |
| 114 | `feat(ui): add category admin page`                                    | 1           |
| 115 | `test(ui): configure vitest`                                           | 1           |
| 116 | `test(ui): cover formatters`                                           | 1           |
| 117 | `test(ui): cover badges and line items editor`                         | 1           |
| 118 | `test(e2e): configure playwright`                                      | 3           |
| 119 | `test(e2e): cover purchase order and stock issue flows`                | 1           |
| 120 | `test(e2e): cover access and reports`                                  | 1           |
| 121 | `feat(demo): add snapshot export command`                              | 1           |
| 122 | `feat(demo): add in-memory table types`                                | 1           |
| 123 | `feat(demo): port inventory rules to typescript`                       | 1           |
| 124 | `feat(demo): add in-browser server mirroring the laravel controllers`  | 1           |
| 125 | `feat(demo): add demo data snapshot`                                   | 1           |
| 126 | `feat(demo): add route list for ziggy`                                 | 2           |
| 127 | `feat(demo): plug the demo server into inertia`                        | 2           |
| 128 | `feat(demo): add demo bar to switch roles and reset data`              | 1           |
| 129 | `build(demo): bundle the demo into a single html file`                 | 3           |
| 130 | `test(demo): check the typescript rules against the php behaviour`     | 1           |
| 131 | `ci: add lint and test pipeline with mysql`                            | 1           |
| 132 | `ci: publish the demo to github pages`                                 | 1           |
| 133 | `ci: add dependabot`                                                   | 1           |
| 134 | `chore: add pull request and issue templates`                          | 3           |
| 135 | `build: add docker image`                                              | 2           |
| 136 | `build: add nginx, supervisor and entrypoint config`                   | 3           |
| 137 | `build: add docker compose with mysql`                                 | 1           |
| 138 | `docs: add product requirements document`                              | 1           |
| 139 | `docs: add architecture overview`                                      | 1           |
| 140 | `docs: add adr for laravel inertia monolith`                           | 1           |
| 141 | `docs: add adr for moving average costing`                             | 1           |
| 142 | `docs: add adr for stock ledger and row locking`                       | 1           |
| 143 | `docs: add adr for serverless demo mode`                               | 1           |
| 144 | `docs: add database documentation`                                     | 1           |
| 145 | `docs: add route reference`                                            | 1           |
| 146 | `docs: add uml diagrams`                                               | 1           |
| 147 | `docs: add bpmn process models`                                        | 3           |
| 148 | `docs: add testing guide`                                              | 1           |
| 149 | `docs: add security and internal controls`                             | 1           |
| 150 | `docs: add deployment guide`                                           | 1           |
| 151 | `docs: add user guide`                                                 | 1           |
| 152 | `docs: add interview guide`                                            | 1           |
| 153 | `docs: add screenshots`                                                | 10          |
| 154 | `docs: add readme`                                                     | 1           |
| 155 | `docs: add changelog`                                                  | 1           |
| 156 | `docs: add contributing guide`                                         | 1           |
| 157 | `chore: add mit license`                                               | 1           |
| 158 | `docs: add github commit guide`                                        | 1           |

## 5. Bila Terjadi Masalah

| Pesan                                                 | Solusi                                                                                       |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| `remote origin already exists`                        | `git remote set-url origin https://github.com/muhamadivan1/inventori-gudang.git`             |
| `failed to push some refs` (repo GitHub tidak kosong) | Hapus repo lalu buat ulang tanpa README, atau `git pull --rebase origin main` lalu push lagi |
| `pathspec ... did not match any files`                | Terminal tidak berada di folder root proyek. Jalankan `cd inventori-gudang` dulu             |
| `Author identity unknown`                             | Jalankan langkah 1.2 lalu ulangi blok mulai dari baris `git add` yang gagal                  |
| Halaman Pages 404                                     | Pastikan langkah 3.1 sudah dilakukan dan workflow **Demo (GitHub Pages)** sudah hijau        |

## 6. Alur Kerja Selanjutnya (fitur baru)

```bash
git switch -c feat/retur-pemasok
# ... ubah kode, lalu jalankan pemeriksaan:
vendor/bin/pint && npm run format && npm run lint && npm run typecheck
vendor/bin/pest && npm test
git add .
git commit -m "feat(purchasing): catat retur barang ke pemasok"
git push -u origin feat/retur-pemasok
# buka Pull Request di GitHub, tunggu CI hijau, lalu merge
```
