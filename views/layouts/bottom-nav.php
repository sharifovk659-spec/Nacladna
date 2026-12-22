<?php
$bnPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$bnHome     = $bnPath === '/' || str_starts_with($bnPath, '/dashboard');
$bnClients  = str_starts_with($bnPath, '/clients');
$bnInvoices = str_starts_with($bnPath, '/invoices');
$bnReports  = str_starts_with($bnPath, '/reports');
$bnMore     = !$bnHome && !$bnClients && !$bnInvoices && !$bnReports;
?>
<nav class="bottom-nav">
  <a href="/dashboard" class="bn-item <?= $bnHome ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 11L12 3l9 8v10h-6v-7H9v7H3z"/></svg></span>
    <span class="bn-label">Главная</span>
  </a>
  <a href="/clients" class="bn-item <?= $bnClients ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21v-2a8 8 0 0 1 16 0v2"/></svg></span>
    <span class="bn-label">Клиенты</span>
  </a>
  <a href="/invoices" class="bn-item <?= $bnInvoices ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6M9 16h6"/></svg></span>
    <span class="bn-label">Накладные</span>
  </a>
  <a href="/reports" class="bn-item <?= $bnReports ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M4 20V10M10 20V4M16 20V13M22 20H2"/></svg></span>
    <span class="bn-label">Отчёты</span>
  </a>
  <a href="#" id="moreToggle" class="bn-item <?= $bnMore ? 'active' : '' ?>" aria-haspopup="true" aria-expanded="false" aria-controls="sidebar">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M5 5h5v5H5zM14 5h5v5h-5zM5 14h5v5H5zM14 14h5v5h-5z"/></svg></span>
    <span class="bn-label">Ещё</span>
    <span class="support-badge support-badge-corner" data-support-badge hidden></span>
  </a>
  <a href="/invoices/create" class="bn-fab" aria-label="Создать накладную">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
  </a>
</nav>
