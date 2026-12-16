
<aside class="sidebar">
  <div class="sidebar-logo">
    <span class="logo-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V12M12 20V7M20 20V4"/></svg></span>
    <span class="logo-text">SAVFIN</span>
  </div>
  <nav class="sidebar-nav">
    <a href="/dashboard" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/dashboard') || $_SERVER['REQUEST_URI'] === '/' ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/></svg></span> Главная
    </a>
    <a href="/invoices" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/invoices') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h7l4 4v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v4h4"/><path d="M9 13h6M9 17h6M9 9h2"/></svg></span> Накладные
    </a>
    <a href="/clients" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/clients') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1"/><circle cx="10" cy="7" r="4"/><path d="M22 20v-1a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span> Клиенты
    </a>
    <a href="/products" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/products') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8l9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg></span> Товары
    </a>
    <?php if (\App\Middleware\PermissionMiddleware::can('categories.view')): ?>
    <a href="/categories" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/categories') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h18M3 12h18M3 17h18"/></svg></span> Категории
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('warehouses.view')): ?>
    <a href="/warehouses" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/warehouses') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/></svg></span> Склады
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('suppliers.view')): ?>
    <a href="/suppliers" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/suppliers') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 21h14a1 1 0 0 0 1-1V7l-5-5H6a1 1 0 0 0-1 1v17z"/></svg></span> Поставщики
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('purchases.view')): ?>
    <a href="/purchases" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/purchases') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6"/></svg></span> Закупки
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('stock.view')): ?>
    <a href="/stock" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/stock') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="1"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></span> Остатки
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('inventory.view')): ?>
    <a href="/inventory" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/inventory') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span> Инвентаризация
    </a>
    <?php endif; ?>
    <a href="/debts" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/debts') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M9 9.5c0-1.4 1.3-2.5 3-2.5s3 1 3 2.2c0 2.8-6 1.3-6 4.1 0 1.3 1.3 2.2 3 2.2s3-1 3-2.3"/></svg></span> Долги
    </a>
    <a href="/profile" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/profile') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-3.3 3.6-6 8-6s8 2.7 8 6"/></svg></span> Профиль
    </a>
    <?php if (\App\Middleware\PermissionMiddleware::can('employees.view')): ?>
    <a href="/employees" class="nav-item <?= str_starts_with($_SERVER['REQUEST_URI'], '/employees') ? 'active' : '' ?>">
      <span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></span> Сотрудники
    </a>
    <?php endif; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="/subscription" class="sub-status">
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

