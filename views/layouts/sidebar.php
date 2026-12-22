
<?php
$sbPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
function sb_active(string $path, string $prefix): string
{
    return str_starts_with($path, $prefix) ? 'active' : '';
}
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-logo">
    <span class="logo-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V12M12 20V7M20 20V4"/></svg></span>
    <span class="logo-text">SAVFIN</span>
    <button type="button" class="sidebar-close" aria-label="Закрыть меню">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
  <nav class="sidebar-nav">
    <a href="/dashboard" class="nav-item <?= $sbPath === '/' || sb_active($sbPath, '/dashboard') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11L12 3l9 8v10h-6v-7H9v7H3z"/></svg></span> Главная
    </a>
    <?php if (\App\Middleware\PermissionMiddleware::can('clients.view')): ?>
    <a href="/clients" class="nav-item <?= sb_active($sbPath, '/clients') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21v-2a8 8 0 0 1 16 0v2"/></svg></span> Клиенты
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('invoices.view')): ?>
    <a href="/invoices" class="nav-item <?= sb_active($sbPath, '/invoices') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6M9 16h6"/></svg></span> Накладные
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('reports.view')): ?>
    <a href="/reports" class="nav-item <?= sb_active($sbPath, '/reports') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M10 20V4M16 20V13M22 20H2"/></svg></span> Отчёты
    </a>
    <?php endif; ?>

    <div class="nav-group-label">Торговля</div>
    <?php if (\App\Middleware\PermissionMiddleware::can('products.view')): ?>
    <a href="/products" class="nav-item <?= sb_active($sbPath, '/products') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8l9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg></span> Товары
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('categories.view')): ?>
    <a href="/categories" class="nav-item <?= sb_active($sbPath, '/categories') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h18M3 12h18M3 17h18"/></svg></span> Категории
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('warehouses.view')): ?>
    <a href="/warehouses" class="nav-item <?= sb_active($sbPath, '/warehouses') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/></svg></span> Склады
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('stock.view')): ?>
    <a href="/stock" class="nav-item <?= sb_active($sbPath, '/stock') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="1"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></span> Остатки
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('purchases.view')): ?>
    <a href="/purchases" class="nav-item <?= sb_active($sbPath, '/purchases') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6"/></svg></span> Закупки
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('suppliers.view')): ?>
    <a href="/suppliers" class="nav-item <?= sb_active($sbPath, '/suppliers') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 21h14a1 1 0 0 0 1-1V7l-5-5H6a1 1 0 0 0-1 1v17z"/></svg></span> Поставщики
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('inventory.view')): ?>
    <a href="/inventory" class="nav-item <?= sb_active($sbPath, '/inventory') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span> Инвентаризация
    </a>
    <?php endif; ?>

    <div class="nav-group-label">Финансы</div>
    <a href="/debts" class="nav-item <?= sb_active($sbPath, '/debts') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M9 9.5c0-1.4 1.3-2.5 3-2.5s3 1 3 2.2c0 2.8-6 1.3-6 4.1 0 1.3 1.3 2.2 3 2.2s3-1 3-2.3"/></svg></span> Долги
    </a>

    <?php if (\App\Middleware\PermissionMiddleware::can('reports.view')): ?>
    <a href="/reports/aging" class="nav-item <?= sb_active($sbPath, '/reports/aging') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span> Возраст долгов
    </a>
    <a href="/reports/breakdown" class="nav-item <?= sb_active($sbPath, '/reports/breakdown') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg></span> Продажи по разрезам
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('finance.view')): ?>
    <a href="/finance" class="nav-item <?= sb_active($sbPath, '/finance') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="13" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span> Касса
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('expenses.view')): ?>
    <a href="/expenses" class="nav-item <?= sb_active($sbPath, '/expenses') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 14h6"/></svg></span> Расходы
    </a>
    <?php endif; ?>

    <div class="nav-group-label">Управление</div>
    <?php if (\App\Middleware\PermissionMiddleware::can('employees.view')): ?>
    <a href="/employees" class="nav-item <?= sb_active($sbPath, '/employees') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></span> Сотрудники
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('agents.view')): ?>
    <a href="/agents" class="nav-item <?= sb_active($sbPath, '/agents') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10"/></svg></span> Агенты
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('settings.view')): ?>
    <a href="/settings" class="nav-item <?= sb_active($sbPath, '/settings') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1.04 1.56V21a2 2 0 0 1-4 0v-.09A1.7 1.7 0 0 0 8.96 19a1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.7 1.7 0 0 0 .34-1.87 1.7 1.7 0 0 0-1.56-1.04H3a2 2 0 0 1 0-4h.09A1.7 1.7 0 0 0 4.6 8.4a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.7 1.7 0 0 0 1.87.34H9a1.7 1.7 0 0 0 1-1.56V2a2 2 0 0 1 4 0v.09a1.7 1.7 0 0 0 1.04 1.56 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.7 1.7 0 0 0-.34 1.87V9c.26.45.72.76 1.04 1H21a2 2 0 0 1 0 4h-.09a1.7 1.7 0 0 0-1.5 1z"/></svg></span> Настройки
    </a>
    <?php endif; ?>
    <?php if (($_SESSION['company_role'] ?? '') !== 'sales_agent'): ?>
    <a href="/support" class="nav-item <?= sb_active($sbPath, '/support') ?>">
      <span class="nav-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7M12 17h.01"/></svg></span> Поддержка
      <span class="support-badge" data-support-badge hidden></span>
    </a>
    <?php endif; ?>
    <a href="/profile" class="nav-item <?= sb_active($sbPath, '/profile') ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-3.3 3.6-6 8-6s8 2.7 8 6"/></svg></span> Профиль
    </a>
  </nav>
  <div class="sidebar-footer">
    <a <?= \App\Middleware\PermissionMiddleware::can('subscription.view') ? 'href="/subscription"' : '' ?> class="sub-status">
      <?php
      $subStatus = $_SESSION['sub_status'] ?? 'unknown';
      echo match($subStatus) {
        'trial'  => '<span class="badge badge-trial">Пробный</span>',
        'active' => '<span class="badge badge-active">Активен</span>',
        default  => '<span class="badge badge-expired">Истёк</span>',
      };
      ?>
    </a>
  </div>
</aside>

